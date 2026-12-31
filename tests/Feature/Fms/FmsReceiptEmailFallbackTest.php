<?php

namespace Tests\Feature\Fms;

use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\User;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\PaymentInvoiceNotification;
use App\Services\Fms\FmsReceiptEmailLegacyFallback;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\TestCase;

/**
 * L-8 email (L8-4): email lama pengganti. Transaksi yang tidak jadi diurus jalur kwitansi FMS (baris outbox pindah ke perlu_ditinjau atau
 * ditutup, sakelar dimatikan, FMS belum siap) mendapat email lama SEKALI: kanal EMAIL saja (notifikasi dalam aplikasi sudah dibuat saat
 * lunas), lewat antrean seperti jalur lama, dan tidak pernah dobel. Notification::fake (dipasang pembantu tes) merekam kanal.
 */
class FmsReceiptEmailFallbackTest extends TestCase
{
    use MembuatBarisEmailKwitansi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKwitansi();
    }

    protected function tearDown(): void
    {
        $this->bersihkanKwitansi();
        parent::tearDown();
    }

    /** Berapa kali notifikasi ini dikirim HANYA lewat kanal email (ciri email lama pengganti; pelunasan nyata memakai dua kanal). */
    private function kiriman(User $penerima, string $kelas, array $kanal = ['mail']): int
    {
        return Notification::sent($penerima, $kelas, fn ($n, array $channels) => $channels === $kanal)->count();
    }

    private function pembeliDari(int $userId): User
    {
        return User::findOrFail($userId);
    }

    // ---------------------------------------------------------------------------------------------------- outbox berubah

    public function test_baris_pindah_ke_perlu_ditinjau_setelah_lunas_email_lama_terkirim_sekali_dan_baris_dilewati(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris(kirimOutbox: false);
        $pembeli = $this->pembeliDari($trx->user_id);
        FmsOutbox::where('transaction_id', $trx->id)->update(['status' => 'perlu_ditinjau', 'alasan_kode' => 'NEEDS_REVIEW']);

        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame(1, $laporan->legacyFallback);
        $this->assertSame('dilewati', $baris->status);
        $this->assertSame('DILEWATI_OUTBOX_PERLU_DITINJAU', $baris->last_error);
        $this->assertNotNull($baris->fallback_sent_at);
        $this->assertNull($baris->locked_until);
        $this->assertSame(1, $this->kiriman($pembeli, PaymentInvoiceNotification::class), 'Bukti Pembayaran lama sekali');
        $this->assertSame(1, $this->kiriman($pembeli, NewEnrollmentNotification::class), 'Selamat Bergabung lama sekali');
        $this->assertSame(1, $this->kiriman($pembeli, PaymentInvoiceNotification::class, ['database']), 'notifikasi dalam aplikasi: satu, dibuat saat lunas oleh planner, tidak digandakan oleh email lama pengganti');
        $this->assertSame([], $this->emailTerkirim, 'email baru L-8 tidak dikirim');

        // Eksekusi berikutnya (bahkan berkali-kali): tidak ada email lama kedua.
        for ($i = 0; $i < 3; $i++) {
            $this->maju(600);
            $this->jalankan();
        }

        $this->assertSame(1, $this->kiriman($pembeli, PaymentInvoiceNotification::class));
        $this->assertSame(1, $this->kiriman($pembeli, NewEnrollmentNotification::class));
    }

    public static function statusOutboxDilewati(): array
    {
        return [
            'ditutup' => [['status' => 'ditutup'], 'DILEWATI_OUTBOX_DITUTUP'],
            'perlu ditinjau tanpa alasan' => [['status' => 'perlu_ditinjau', 'alasan_kode' => null], 'DILEWATI_OUTBOX_PERLU_DITINJAU'],
            'baris outbox hilang' => [null, 'DILEWATI_TANPA_OUTBOX'],
        ];
    }

    #[DataProvider('statusOutboxDilewati')]
    public function test_outbox_ditutup_perlu_ditinjau_atau_hilang_mengeluarkan_baris_ke_email_lama(?array $ubah, string $kode): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $pembeli = $this->pembeliDari($trx->user_id);

        $ubah === null ? FmsOutbox::where('transaction_id', $trx->id)->delete() : FmsOutbox::where('transaction_id', $trx->id)->update($ubah);

        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->legacyFallback);
        $this->assertSame($kode, $this->segar($baris)->last_error);
        $this->assertSame('dilewati', $this->segar($baris)->status);
        $this->assertSame(1, $this->kiriman($pembeli, PaymentInvoiceNotification::class));
        $this->assertSame(1, $this->kiriman($pembeli, NewEnrollmentNotification::class));
        $this->assertSame([], $this->fmsGetRequests(), 'tanpa permintaan ke FMS');
    }

    public function test_outbox_terkirim_tidak_berbalik_dan_baris_perlu_ditinjau_target_lain_tidak_berpengaruh(): void
    {
        $this->enableReceiptEmail(['staging', 'produksi']);
        [$trx] = $this->lunasDenganBaris();
        FmsOutbox::where('transaction_id', $trx->id)->where('target', 'staging')->update(['status' => 'perlu_ditinjau', 'alasan_kode' => 'OVER_LIMIT']);

        $laporan = $this->jalankan();

        $this->assertSame(0, $laporan->legacyFallback);
        $this->assertSame(1, $laporan->sentCombined);
    }

    public function test_sesudah_konfirmasi_terkirim_baris_dikeluarkan_hanya_bukti_pembayaran_tanpa_selamat_bergabung_kedua(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $pembeli = $this->pembeliDari($trx->user_id);
        $this->fmsPdfOverride[$trx->id] = self::skenario404();
        $this->maju(900);
        $this->jalankan();
        $this->assertSame('konfirmasi_terkirim', $this->segar($baris)->status);
        $this->assertCount(1, $this->emailTerkirim);

        FmsOutbox::where('transaction_id', $trx->id)->update(['status' => 'ditutup']);
        $this->maju(60);
        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->legacyFallback);
        $this->assertSame('dilewati', $this->segar($baris)->status);
        $this->assertSame(1, $this->kiriman($pembeli, PaymentInvoiceNotification::class), 'hanya Bukti Pembayaran');
        $this->assertSame(0, $this->kiriman($pembeli, NewEnrollmentNotification::class), 'pembeli sudah menerima konfirmasi: tanpa "Selamat Bergabung" kedua');
        $this->assertCount(1, $this->emailTerkirim, 'tidak ada email L-8 tambahan');
    }

    // ---------------------------------------------------------------------------------------------------- jalur belum siap

    public static function jalurBelumSiap(): array
    {
        return [
            'sakelar dimatikan' => ['SAKELAR_MATI', fn () => config(['services.fms_receipt_email.enabled' => false])],
            'sync dimatikan' => ['SYNC_MATI', fn () => config(['fms.sync_enabled' => false])],
            'mode bayangan' => ['TARGET_TIDAK_JELAS', fn () => config(['fms.send_targets' => ['staging']])],
            'kredensial target hilang' => ['KREDENSIAL_TIDAK_SIAP', fn () => config(['fms.connections.produksi' => ['url' => null, 'key_id' => null, 'secret' => null]])],
        ];
    }

    #[DataProvider('jalurBelumSiap')]
    public function test_sakelar_dimatikan_saat_baris_berjalan_dikuras_sekali_tanpa_jaringan(string $alasan, \Closure $matikan): void
    {
        [$trx1, $menunggu] = $this->lunasDenganBaris();
        [$trx2, $konfirmasi] = $this->lunasDenganBaris(baris: ['status' => 'konfirmasi_terkirim', 'confirmation_sent_at' => now()]);
        $permintaanSebelum = count($this->fmsRequests);
        $matikan();

        $laporan = $this->jalankan();

        $this->assertSame($alasan, $laporan->problem);
        $this->assertSame(2, $laporan->legacyFallback);
        $this->assertSame($permintaanSebelum, count($this->fmsRequests), 'nol permintaan jaringan');
        $this->assertSame([], $this->emailTerkirim, 'email kwitansi baru TIDAK dikirim saat jalur belum siap');

        foreach ([$menunggu, $konfirmasi] as $baris) {
            $this->assertSame('dilewati', $this->segar($baris)->status);
            $this->assertSame('DILEWATI_'.$alasan, $this->segar($baris)->last_error);
        }

        $pembeli1 = $this->pembeliDari($trx1->user_id);
        $pembeli2 = $this->pembeliDari($trx2->user_id);
        $this->assertSame(1, $this->kiriman($pembeli1, PaymentInvoiceNotification::class));
        $this->assertSame(1, $this->kiriman($pembeli1, NewEnrollmentNotification::class), 'dari menunggu: dua email lama');
        $this->assertSame(1, $this->kiriman($pembeli2, PaymentInvoiceNotification::class));
        $this->assertSame(0, $this->kiriman($pembeli2, NewEnrollmentNotification::class), 'dari konfirmasi_terkirim: hanya Bukti Pembayaran');

        // Sekali saja: eksekusi berikutnya tidak mengulang apa pun.
        $this->maju(120);
        $kedua = $this->jalankan();
        $this->assertSame(0, $kedua->legacyFallback);
        $this->assertSame(1, $this->kiriman($pembeli1, PaymentInvoiceNotification::class));
        $this->assertSame(1, $this->kiriman($pembeli2, PaymentInvoiceNotification::class));
    }

    public function test_sakelar_mati_tanpa_baris_berjalan_tidak_menulis_dan_tidak_meminta_apa_pun(): void
    {
        config(['services.fms_receipt_email.enabled' => false]);

        $laporan = $this->jalankan();

        $this->assertFalse($laporan->noteworthy());
        $this->assertSame(0, FmsReceiptEmail::count());
        $this->assertSame([], $this->fmsRequests);
    }

    // ---------------------------------------------------------------------------------------------------- sekali saja

    public function test_hanya_pemenang_transisi_yang_memasukkan_email_lama_walau_dipanggil_dua_kali(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris(kirimOutbox: false);
        $pembeli = $this->pembeliDari($trx->user_id);
        $fallback = app(FmsReceiptEmailLegacyFallback::class);

        $pertama = $fallback->skip($baris, 'DILEWATI_UJI', true);
        $kedua = $fallback->skip($baris, 'DILEWATI_UJI', true);
        $ketiga = $fallback->skip($this->segar($baris), 'DILEWATI_UJI', true);

        $this->assertTrue($pertama);
        $this->assertFalse($kedua, 'proses yang kalah mendapat 0 baris dan tidak berbuat apa-apa');
        $this->assertFalse($ketiga);
        $this->assertSame(1, $this->kiriman($pembeli, PaymentInvoiceNotification::class));
        $this->assertSame(1, $this->kiriman($pembeli, NewEnrollmentNotification::class));
    }

    public function test_baris_yang_sudah_terkirim_atau_ditandai_tidak_dapat_dikeluarkan(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris(baris: ['status' => 'terkirim', 'confirmation_sent_at' => now(), 'receipt_sent_at' => now()]);
        $fallback = app(FmsReceiptEmailLegacyFallback::class);

        $this->assertFalse($fallback->skip($baris, 'DILEWATI_UJI', true), 'terkirim adalah final');
        $this->assertSame(0, $this->kiriman($this->pembeliDari($trx->user_id), PaymentInvoiceNotification::class));

        [, $terputus] = $this->lunasDenganBaris(baris: ['confirmation_sent_at' => now()]);
        $this->assertFalse($fallback->skip($terputus, 'DILEWATI_UJI', true), 'penanda terisi: email mungkin sudah keluar, jangan menambah email lama');
    }

    public function test_sewa_proses_lain_menahan_pengeluaran_baris(): void
    {
        [, $baris] = $this->lunasDenganBaris(baris: ['locked_until' => now()->addMinute()]);

        $this->assertFalse(app(FmsReceiptEmailLegacyFallback::class)->skip($baris, 'DILEWATI_UJI', true));
        $this->assertSame('menunggu', $this->segar($baris)->status);
    }

    public function test_transaksi_hilang_dikeluarkan_tanpa_email_dan_tanpa_galat(): void
    {
        FmsOutbox::create([
            'transaction_id' => 987655, 'target' => 'produksi', 'kind' => 'sale', 'dedupe_key' => 'sale', 'status' => 'perlu_ditinjau',
            'alasan_kode' => 'OVER_LIMIT', 'order_id' => 'TRX-HILANG-2', 'gross_amount' => 150000,
        ]);
        $baris = FmsReceiptEmail::create(['transaction_id' => 987655, 'next_attempt_at' => now()]);

        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->legacyFallback);
        $this->assertSame('dilewati', $this->segar($baris)->status);
        Notification::assertNothingSentTo($this->makeUser('student'));
        $this->assertSame([], $this->emailTerkirim);
    }

    // ---------------------------------------------------------------------------------------------------- enrollment_ids

    public function test_enrollment_ids_kosong_perpanjangan_hanya_bukti_pembayaran(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris(kirimOutbox: false, baris: ['enrollment_ids' => '[]']);
        FmsOutbox::where('transaction_id', $trx->id)->update(['status' => 'ditutup']);

        $this->jalankan();

        $pembeli = $this->pembeliDari($trx->user_id);
        $this->assertSame(1, $this->kiriman($pembeli, PaymentInvoiceNotification::class));
        $this->assertSame(0, $this->kiriman($pembeli, NewEnrollmentNotification::class), 'perpanjangan akses aktif tidak mendapat "Selamat Bergabung" (seperti jalur lama)');
        $this->assertSame('dilewati', $this->segar($baris)->status);
    }

    public function test_enrollment_ids_terdaftar_hanya_milik_pembeli_dan_id_asing_diabaikan(): void
    {
        [$trx] = $this->lunasDenganBaris(kirimOutbox: false);
        $milik = Enrollment::where('user_id', $trx->user_id)->firstOrFail();
        $orangLain = $this->makeUser('student');
        $asing = $this->enroll($orangLain, $this->fmsCourse());
        FmsReceiptEmail::where('transaction_id', $trx->id)->update(['enrollment_ids' => json_encode([$milik->id, $asing->id, 987654])]);
        FmsOutbox::where('transaction_id', $trx->id)->update(['status' => 'ditutup']);

        $this->jalankan();

        $pembeli = $this->pembeliDari($trx->user_id);
        $this->assertSame(1, $this->kiriman($pembeli, NewEnrollmentNotification::class), 'hanya enrollment milik pembeli');
        $this->assertSame(0, $this->kiriman($orangLain, NewEnrollmentNotification::class));
    }

    public function test_enrollment_ids_tidak_diketahui_memakai_semua_kursus_paket(): void
    {
        $pembeli = $this->makeUser('student');
        $kursus = [$this->fmsCourse(), $this->fmsCourse(), $this->fmsCourse()];
        $paket = $this->fmsBundle($kursus, 450000, 'paket-fallback');
        $trx = $this->checkoutBundle($pembeli, $paket);
        $this->pay($trx->code, '450000.00')->assertOk();
        $baris = $this->barisUntuk($trx);
        $this->assertNull($baris->enrollmentIds(), 'prasyarat: tidak diketahui');
        FmsOutbox::where('transaction_id', $trx->id)->update(['status' => 'ditutup']);

        $this->jalankan();

        $this->assertSame(3, $this->kiriman($pembeli, NewEnrollmentNotification::class), 'satu per kursus paket, seperti jalur lama');
        $this->assertSame(1, $this->kiriman($pembeli, PaymentInvoiceNotification::class));
    }

    public function test_antrean_email_lama_tidak_membawa_pdf_dan_hanya_merujuk_model(): void
    {
        [$trx] = $this->lunasDenganBaris(kirimOutbox: false);
        FmsOutbox::where('transaction_id', $trx->id)->update(['status' => 'ditutup']);

        $this->jalankan();

        $pembeli = $this->pembeliDari($trx->user_id);
        $semua = Notification::sent($pembeli, PaymentInvoiceNotification::class, fn ($n, $ch) => $ch === ['mail'])
            ->merge(Notification::sent($pembeli, NewEnrollmentNotification::class, fn ($n, $ch) => $ch === ['mail']));
        $this->assertCount(2, $semua);

        foreach ($semua as $notifikasi) {
            $serial = serialize($notifikasi);
            $this->assertStringNotContainsString('%PDF', $serial);
            $this->assertStringNotContainsString('JVBER', $serial);
            $this->assertSame(['mail'], $notifikasi->kanal);
        }

        $this->assertSame(0, DB::table('jobs')->count(), 'Notification::fake: tidak ada job nyata');
    }
}
