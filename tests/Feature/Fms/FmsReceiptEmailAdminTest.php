<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsOutboxDetail;
use App\Livewire\Admin\FmsReceiptEmailPanel;
use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\FmsTindakanAdmin;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Fms\FmsReceiptEmailActions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\Feature\Fms\Concerns\MengamatiEmailPembeli;
use Tests\TestCase;

/**
 * L-8 email (C7): "Kirim ulang email" di halaman rincian outbox. Tombol ada di komponen ANAK FmsReceiptEmailPanel (tes lama mengunci metode dan
 * properti publik FmsOutboxDetail persis), layanannya FmsReceiptEmailActions. Dibuktikan: hanya admin (juga bila peran dicabut di tengah sesi),
 * catatan wajib dan dibersihkan, tiap transisi sah dan tiap penolakan tanpa efek samping, tercatat di riwayat, SATU email per klik, tanpa data
 * pembeli di panel, dan `FmsTindakanAdmin::AKSI` tetap empat nilai.
 */
class FmsReceiptEmailAdminTest extends TestCase
{
    use MembuatBarisEmailKwitansi;
    use MengamatiEmailPembeli;
    use RefreshDatabase;

    private const NAMA = 'Zulkarnain Sangat Rahasia';

    private const EMAIL = 'zulkarnain-rahasia@contoh.test';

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

    private function pembeliRahasia(): User
    {
        $pembeli = $this->makeUser('student');
        $pembeli->forceFill(['name' => self::NAMA, 'email' => self::EMAIL])->save();

        return $pembeli;
    }

    /** Pembelian lunas lewat alur nyata, outbox terkirim, baris email kwitansi dibuat planner. @return array{0: Transaction, 1: FmsOutbox, 2: User} */
    private function penjualanTerkirim(?User $pembeli = null, bool $kirimEmail = true): array
    {
        $pembeli ??= $this->pembeliRahasia();
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse(['title' => 'Kelas Uji Admin']));
        $this->pay($trx->code, '150000.00')->assertOk();
        $this->kirimOutbox();

        if ($kirimEmail) {
            $this->jalankan();
        }

        return [$trx->fresh(), $this->saleRow($trx, 'produksi')->fresh(), $pembeli];
    }

    private function baris(Transaction $trx): FmsReceiptEmail
    {
        return FmsReceiptEmail::where('transaction_id', $trx->id)->firstOrFail();
    }

    private function panel(User $admin, FmsOutbox|int $outbox)
    {
        return Livewire::actingAs($admin)->test(FmsReceiptEmailPanel::class, ['outbox' => $outbox instanceof FmsOutbox ? $outbox->id : $outbox]);
    }

    private function riwayat(?FmsOutbox $outbox = null)
    {
        return FmsTindakanAdmin::where('aksi', FmsTindakanAdmin::AKSI_KIRIM_ULANG_EMAIL)->when($outbox, fn ($q) => $q->where('outbox_id', $outbox->id))->orderBy('id')->get();
    }

    // ---------------------------------------------------------------------------------------------------- satu email per klik

    public function test_kirim_ulang_dari_admin_tercatat_di_riwayat_dan_satu_email_per_klik(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox, $pembeli] = $this->penjualanTerkirim();
        $this->assertSame('terkirim', $this->baris($trx)->status);
        $this->assertCount(1, $this->emailUntuk($pembeli));

        $this->maju(120);
        $panel = $this->panel($admin, $outbox)->set('catatan', 'Pembeli melapor email tidak masuk.')->call('kirimUlangEmail');

        $panel->assertHasNoErrors();
        $this->assertTrue($panel->get('pesanOk'));
        $this->assertSame('ok', $panel->get('pesanKode'));
        $baris = $this->baris($trx);
        $this->assertSame('konfirmasi_terkirim', $baris->status);
        $this->assertNull($baris->receipt_sent_at);
        $this->assertSame(0, (int) $baris->attempts);
        $this->assertNull($baris->last_error);
        $this->assertCount(1, $this->emailUntuk($pembeli), 'tombol hanya menjadwalkan: tidak ada email dikirim di dalam permintaan Livewire');

        $riwayat = $this->riwayat($outbox);
        $this->assertCount(1, $riwayat);
        $this->assertSame($admin->id, (int) $riwayat[0]->user_id);
        $this->assertSame('terkirim', $riwayat[0]->dari_status);
        $this->assertSame('konfirmasi_terkirim', $riwayat[0]->ke_status);
        $this->assertSame('Pembeli melapor email tidak masuk.', $riwayat[0]->catatan);
        $this->assertSame($trx->id, (int) $riwayat[0]->transaction_id);
        $this->assertSame('', $panel->get('catatan'), 'formulir dikosongkan sesudah berhasil');

        // Cron berikutnya: satu email kwitansi (KwitansiSusulanMail) dengan PDF; email konfirmasi tidak diulang.
        $this->jalankan();
        $email = $this->emailUntuk($pembeli);
        $this->assertCount(2, $email);
        $nomor = (string) $this->fmsNomor($trx->id);
        $this->assertSame("Kwitansi {$nomor} – Kelas Uji Admin", $email[1]->getSubject());
        $this->assertSame(self::tinyPdf(), $this->lampiranPdf($email[1])[0]['isi']);
        $this->assertSame('terkirim', $this->baris($trx)->status);
        $this->assertSame([], array_filter($this->subjekUntuk($pembeli), fn ($s) => str_contains($s, 'Bukti Pembayaran') || str_starts_with($s, 'Selamat Bergabung')));

        // Diulang oleh cron: tidak ada lagi.
        $this->jalankan();
        $this->assertCount(2, $this->emailUntuk($pembeli));
    }

    public function test_klik_ganda_sebelum_cron_tetap_satu_email_tetapi_tiap_klik_tercatat(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox, $pembeli] = $this->penjualanTerkirim();

        $this->maju(60);
        $this->panel($admin, $outbox)->set('catatan', 'Klik pertama oleh admin.')->call('kirimUlangEmail')->assertHasNoErrors();
        $this->panel($admin, $outbox)->set('catatan', 'Klik kedua oleh admin.')->call('kirimUlangEmail')->assertHasNoErrors();

        $this->assertCount(2, $this->riwayat($outbox), 'tiap klik yang berhasil dicatat');
        $this->assertSame(['terkirim', 'konfirmasi_terkirim'], $this->riwayat($outbox)->pluck('dari_status')->all());

        $this->jalankan();
        $this->jalankan();

        $this->assertCount(2, $this->emailUntuk($pembeli), 'satu email awal + SATU email kwitansi ulang, bukan dua');
    }

    public function test_klik_lagi_sesudah_terkirim_menghasilkan_satu_email_lagi(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox, $pembeli] = $this->penjualanTerkirim();

        foreach ([1, 2] as $putaran) {
            $this->maju(120);
            $this->panel($admin, $outbox)->set('catatan', "Kirim ulang putaran {$putaran}.")->call('kirimUlangEmail')->assertHasNoErrors();
            $this->jalankan();
            $this->assertCount(1 + $putaran, $this->emailUntuk($pembeli));
        }

        $this->assertCount(2, $this->riwayat($outbox));
    }

    // ---------------------------------------------------------------------------------------------------- transisi

    public function test_gagal_tanpa_konfirmasi_menjadi_menunggu_dan_email_gabungan_terkirim(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox, $pembeli] = $this->penjualanTerkirim(kirimEmail: false);
        $this->baris($trx)->forceFill(['status' => 'gagal', 'last_error' => 'KELAS_HILANG', 'attempts' => 3])->save();

        $this->panel($admin, $outbox)->set('catatan', 'Kelas sudah dipulihkan admin.')->call('kirimUlangEmail')->assertHasNoErrors();

        $baris = $this->baris($trx);
        $this->assertSame('menunggu', $baris->status);
        $this->assertSame(0, (int) $baris->attempts);
        $this->assertNull($baris->last_error);
        $this->assertSame('gagal', $this->riwayat($outbox)[0]->dari_status);
        $this->assertSame('KELAS_HILANG', $this->riwayat($outbox)[0]->alasan_sebelum);

        $this->jalankan();

        $email = $this->emailUntuk($pembeli);
        $this->assertCount(1, $email);
        $this->assertStringStartsWith('Pendaftaran terkonfirmasi', (string) $email[0]->getSubject());
        $this->assertCount(1, $this->lampiranPdf($email[0]));
    }

    public function test_gagal_sesudah_konfirmasi_menjadi_konfirmasi_terkirim_dan_hanya_kwitansi_menyusul(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox, $pembeli] = $this->penjualanTerkirim(kirimEmail: false);
        $this->baris($trx)->forceFill(['status' => 'gagal', 'confirmation_sent_at' => now()->subHour(), 'last_error' => 'PERCOBAAN_HABIS', 'attempts' => 6])->save();

        $this->panel($admin, $outbox)->set('catatan', 'FMS sudah pulih, kirim kwitansinya.')->call('kirimUlangEmail')->assertHasNoErrors();

        $this->assertSame('konfirmasi_terkirim', $this->baris($trx)->status);
        $this->jalankan();

        $email = $this->emailUntuk($pembeli);
        $this->assertCount(1, $email, 'konfirmasi tidak dikirim lagi: hanya kwitansi');
        $this->assertStringStartsWith('Kwitansi ', (string) $email[0]->getSubject());
    }

    public function test_konfirmasi_terkirim_menunggu_lama_dijadwalkan_ulang_sekarang(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox, $pembeli] = $this->penjualanTerkirim(kirimEmail: false);
        $this->baris($trx)->forceFill(['status' => 'konfirmasi_terkirim', 'confirmation_sent_at' => now()->subHour(), 'attempts' => 4, 'next_attempt_at' => now()->addHours(12), 'last_error' => 'FMS_5XX'])->save();

        $this->panel($admin, $outbox)->set('catatan', 'Jangan menunggu 12 jam, FMS sudah hidup.')->call('kirimUlangEmail')->assertHasNoErrors();

        $baris = $this->baris($trx);
        $this->assertSame('konfirmasi_terkirim', $baris->status);
        $this->assertSame(0, (int) $baris->attempts);
        $this->assertTrue($baris->next_attempt_at->lessThanOrEqualTo(now()));
        $this->jalankan();
        $this->assertCount(1, $this->emailUntuk($pembeli));
        $this->assertSame('terkirim', $this->baris($trx)->status);
    }

    public function test_kirim_ulang_mengosongkan_penanda_pengumuman_finance_agar_kegagalan_baru_diumumkan(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim();
        $this->baris($trx)->forceFill(['finance_notified_at' => now()->subDay()])->save();

        $this->panel($admin, $outbox)->set('catatan', 'Kirim ulang untuk pembeli.')->call('kirimUlangEmail')->assertHasNoErrors();

        $this->assertNull($this->baris($trx)->finance_notified_at);
    }

    // ---------------------------------------------------------------------------------------------------- penolakan tanpa efek samping

    /** @return array<string, array{0: string, 1: string}> */
    public static function statusTidakSah(): array
    {
        return [
            'menunggu' => ['menunggu', 'status_tidak_sah'],
            'dilewati' => ['dilewati', 'status_tidak_sah'],
        ];
    }

    #[DataProvider('statusTidakSah')]
    public function test_status_tidak_sah_ditolak_tanpa_efek_samping(string $status, string $kode): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim(kirimEmail: false);
        $this->baris($trx)->forceFill(['status' => $status])->save();
        $sebelum = $this->baris($trx)->getAttributes();

        $panel = $this->panel($admin, $outbox)->set('catatan', 'Percobaan yang harus ditolak.')->call('kirimUlangEmail');

        $this->assertFalse($panel->get('pesanOk'));
        $this->assertSame($kode, $panel->get('pesanKode'));
        $this->assertSame($sebelum, $this->baris($trx)->getAttributes(), 'baris tidak berubah sama sekali');
        $this->assertCount(0, $this->riwayat());
        $this->assertSame(0, DB::table('fms_tindakan_admin')->count());
    }

    public function test_outbox_belum_terkirim_ditolak_karena_tidak_ada_nomor_kwitansi(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim(kirimEmail: false);
        FmsOutbox::whereKey($outbox->id)->update(['status' => 'menunggu', 'receipt_number' => null, 'sent_at' => null]);
        $this->baris($trx)->forceFill(['status' => 'gagal'])->save();

        $service = app(FmsReceiptEmailActions::class)->resend($outbox->id, $admin, 'Mencoba kirim ulang padahal belum ada nomor.');

        $this->assertFalse($service->ok);
        $this->assertSame('outbox_belum_terkirim', $service->code);
        $this->assertSame('gagal', $this->baris($trx)->status);
        $this->assertSame(0, DB::table('fms_tindakan_admin')->count());
    }

    public function test_baris_outbox_target_lain_ditolak_bukan_target_kwitansi(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, , ] = $this->penjualanTerkirim();
        $staging = $this->saleRow($trx, 'staging')->fresh();

        $hasil = app(FmsReceiptEmailActions::class)->resend($staging->id, $admin, 'Dari baris staging, harus ditolak.');

        $this->assertFalse($hasil->ok);
        $this->assertSame('bukan_target_kwitansi', $hasil->code);
        $this->assertStringContainsString('produksi', $hasil->message);
        $this->assertSame('terkirim', $this->baris($trx)->status);
        $this->assertSame(0, DB::table('fms_tindakan_admin')->count());
    }

    public function test_entri_tinjauan_internal_dan_baris_tidak_ada_ditolak(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim();
        $review = FmsOutbox::create([
            'transaction_id' => $trx->id, 'target' => 'produksi', 'kind' => FmsOutbox::KIND_REVIEW, 'dedupe_key' => 'review:uji', 'status' => 'perlu_ditinjau',
            'order_id' => $trx->code, 'gross_amount' => 150000, 'attempts' => 0,
        ]);
        $layanan = app(FmsReceiptEmailActions::class);

        $this->assertSame('bukan_penjualan', $layanan->resend($review->id, $admin, 'Entri tinjauan bukan penjualan.')->code);
        $this->assertSame('tidak_ditemukan', $layanan->resend(999999, $admin, 'Baris outbox yang tidak ada.')->code);
        $this->assertSame('terkirim', $this->baris($trx)->status);
        $this->assertSame(0, DB::table('fms_tindakan_admin')->count());
        $this->assertNotNull($outbox);
    }

    public function test_transaksi_tanpa_baris_email_ditolak_email_belum_ada(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim();
        FmsReceiptEmail::where('transaction_id', $trx->id)->delete();

        $hasil = app(FmsReceiptEmailActions::class)->resend($outbox->id, $admin, 'Transaksi tanpa baris email kwitansi.');

        $this->assertSame('email_belum_ada', $hasil->code);
        $this->assertSame(0, DB::table('fms_tindakan_admin')->count());
    }

    public function test_sakelar_mati_atau_jalur_belum_siap_ditolak_dan_tidak_menjadwalkan_apa_pun(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim();
        config(['services.fms_receipt_email.enabled' => false]);
        $sebelum = $this->baris($trx)->getAttributes();

        $hasil = app(FmsReceiptEmailActions::class)->resend($outbox->id, $admin, 'Sakelar sedang dimatikan pemilik.');

        $this->assertFalse($hasil->ok);
        $this->assertSame('fitur_tidak_siap', $hasil->code);
        $this->assertStringContainsString('SAKELAR_MATI', $hasil->message);
        $this->assertSame($sebelum, $this->baris($trx)->getAttributes());
        $this->assertSame(0, DB::table('fms_tindakan_admin')->count());
    }

    public function test_sewa_cron_yang_masih_berlaku_ditolak_sedang_diproses_dan_sewa_habis_diizinkan(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim();
        $this->baris($trx)->forceFill(['locked_until' => now()->addMinutes(2)])->save();

        $ditolak = app(FmsReceiptEmailActions::class)->resend($outbox->id, $admin, 'Cron sedang memproses baris ini.');
        $this->assertSame('sedang_diproses', $ditolak->code);
        $this->assertSame('terkirim', $this->baris($trx)->status);

        $this->maju(300);
        $diizinkan = app(FmsReceiptEmailActions::class)->resend($outbox->id, $admin, 'Sewa cron sudah habis.');
        $this->assertTrue($diizinkan->ok, $diizinkan->message);
        $this->assertSame('konfirmasi_terkirim', $this->baris($trx)->status);
    }

    // ---------------------------------------------------------------------------------------------------- catatan

    public function test_catatan_wajib_dan_dibatasi_dan_penolakannya_tanpa_efek_samping(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim();

        foreach (['', '    ', 'abcd', str_repeat('a', 501)] as $catatan) {
            $this->panel($admin, $outbox)->set('catatan', $catatan)->call('kirimUlangEmail')->assertHasErrors('catatan');
        }

        $this->assertSame('terkirim', $this->baris($trx)->status);
        $this->assertSame(0, DB::table('fms_tindakan_admin')->count());

        $hasil = app(FmsReceiptEmailActions::class)->resend($outbox->id, $admin, '   ');
        $this->assertSame('catatan_kosong', $hasil->code);
        $this->assertSame('catatan_terlalu_panjang', app(FmsReceiptEmailActions::class)->resend($outbox->id, $admin, str_repeat('b', 501))->code);
        $this->assertSame(0, DB::table('fms_tindakan_admin')->count());
    }

    public function test_email_npwp_dan_telepon_di_catatan_disamarkan_sebelum_disimpan(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim();

        $this->panel($admin, $outbox)->set('catatan', 'Pembeli budi@contoh.test telepon 081234567890 NPWP 12.345.678.9-012.345 melapor.')->call('kirimUlangEmail')->assertHasNoErrors();

        $catatan = (string) $this->riwayat($outbox)[0]->catatan;
        $this->assertStringContainsString('[email]', $catatan);
        $this->assertStringContainsString('[telepon]', $catatan);
        $this->assertStringContainsString('[npwp]', $catatan);
        $this->assertStringNotContainsString('budi@contoh.test', $catatan);
        $this->assertStringNotContainsString('081234567890', $catatan);
    }

    // ---------------------------------------------------------------------------------------------------- hanya admin

    public function test_hanya_admin_boleh_memuat_panel_dan_memanggil_tindakan(): void
    {
        [$trx, $outbox] = $this->penjualanTerkirim();

        foreach (['student', 'instructor'] as $peran) {
            Livewire::actingAs($this->makeUser($peran))->test(FmsReceiptEmailPanel::class, ['outbox' => $outbox->id])->assertForbidden();
        }

        $this->assertSame('terkirim', $this->baris($trx)->status);
        $this->assertSame(0, DB::table('fms_tindakan_admin')->count());
    }

    public function test_peran_admin_dicabut_di_tengah_sesi_ditolak_403_tanpa_efek(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim();
        $panel = $this->panel($admin, $outbox)->set('catatan', 'Admin ini akan dicabut perannya.');

        $admin->syncRoles(['student']);
        $panel->call('kirimUlangEmail')->assertForbidden();

        $this->assertSame('terkirim', $this->baris($trx)->status);
        $this->assertSame(0, DB::table('fms_tindakan_admin')->count());
    }

    public function test_layanan_membaca_ulang_aktor_dan_menolak_bukan_admin_tanpa_efek(): void
    {
        [$trx, $outbox] = $this->penjualanTerkirim();
        $peserta = $this->makeUser('student');
        $this->expectException(AuthorizationException::class);

        try {
            app(FmsReceiptEmailActions::class)->resend($outbox->id, $peserta, 'Peserta mencoba lewat layanan.');
        } finally {
            $this->assertSame('terkirim', $this->baris($trx)->status);
            $this->assertSame(0, DB::table('fms_tindakan_admin')->count());
        }
    }

    public function test_aktor_yang_perannya_dicabut_sesudah_objek_dibuat_ditolak_layanan(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim();
        $basi = User::find($admin->id); // instans yang masih "admin" di memori
        $admin->syncRoles(['student']);

        try {
            app(FmsReceiptEmailActions::class)->resend($outbox->id, $basi, 'Instans model yang basi tidak boleh lolos.');
            $this->fail('seharusnya AuthorizationException');
        } catch (AuthorizationException) {
            $this->assertSame('terkirim', $this->baris($trx)->status);
            $this->assertSame(0, DB::table('fms_tindakan_admin')->count());
        }
    }

    public function test_id_baris_tidak_dapat_diubah_klien_dan_aksi_tanpa_parameter(): void
    {
        $admin = $this->makeUser('admin');
        [, $outbox] = $this->penjualanTerkirim();

        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        $this->panel($admin, $outbox)->set('outboxId', 12345);
    }

    // ---------------------------------------------------------------------------------------------------- tampilan tanpa data pembeli

    public function test_panel_menampilkan_status_tanpa_data_pembeli_payload_atau_isi_pdf(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim();
        $nomor = (string) $this->fmsNomor($trx->id);

        $panel = $this->panel($admin, $outbox);
        $panel->assertSee('Email konfirmasi dan kwitansi')
            ->assertSee('terkirim')
            ->assertSee($nomor)
            ->assertSee('Kirim ulang email')
            ->assertSeeHtml('data-receipt-email-status="terkirim"');

        $html = $panel->html();
        $snapshot = json_encode($panel->snapshot, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('outboxId', (string) $snapshot, 'prasyarat: snapshot Livewire memang berisi properti komponen');

        foreach ([self::NAMA, 'Zulkarnain', self::EMAIL, 'zulkarnain-rahasia', 'payload', 'JVBERi0', '%PDF', 'pdfBase64', 'Kelas Uji Admin'] as $jarum) {
            $this->assertStringNotContainsString($jarum, $html, "panel tidak boleh memuat {$jarum}");
            $this->assertStringNotContainsString($jarum, (string) $snapshot, "snapshot Livewire tidak boleh memuat {$jarum}");
        }
    }

    public function test_panel_menampilkan_kode_galat_dan_alasan_tombol_tidak_ada_pada_baris_menunggu(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim(kirimEmail: false);

        $this->panel($admin, $outbox)->assertSee('menunggu')->assertDontSee('Kirim ulang email')->assertSeeHtml('data-receipt-email-no-resend');

        $this->baris($trx)->forceFill(['status' => 'gagal', 'last_error' => 'FMS_403_IZIN', 'attempts' => 6])->save();
        $this->panel($admin, $outbox)->assertSee('FMS_403_IZIN')->assertSee('Kirim ulang email');
    }

    public function test_panel_menjelaskan_bila_jalur_belum_siap_dan_menyembunyikan_tombol(): void
    {
        $admin = $this->makeUser('admin');
        [, $outbox] = $this->penjualanTerkirim();
        config(['fms.send_targets' => ['staging']]);

        $this->panel($admin, $outbox)->assertSee('TARGET_TIDAK_JELAS')->assertDontSeeHtml('data-action="kirim_ulang_email"')->assertSeeHtml('data-receipt-email-problem="TARGET_TIDAK_JELAS"');
    }

    public function test_panel_aman_dimuat_tanpa_data_dan_kosong_bila_tidak_ada_baris_email(): void
    {
        $admin = $this->makeUser('admin');

        // Seperti tes struktur komponen admin: id 1 tanpa data apa pun.
        $this->panel($admin, 1)->assertOk()->assertDontSee('Email konfirmasi dan kwitansi');
        $this->panel($admin, 0)->assertOk()->assertDontSee('Email konfirmasi dan kwitansi');

        // Baris outbox ada, baris email tidak ada (transaksi tidak pernah masuk jalur kwitansi): panel kosong.
        $trx = $this->queueSale();
        FmsReceiptEmail::where('transaction_id', $trx->id)->delete();
        $this->panel($admin, $this->saleRow($trx, 'produksi'))->assertOk()->assertDontSee('Email konfirmasi dan kwitansi');
    }

    public function test_panel_dan_tombol_tersembunyi_bagi_transaksi_yang_dilewati(): void
    {
        $admin = $this->makeUser('admin');
        $pembeli = $this->pembeliRahasia();
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse(['price' => 6000000]));
        $this->pay($trx->code, '6000000.00')->assertOk();
        $this->assertSame('dilewati', $this->baris($trx)->status);

        $this->panel($admin, $this->saleRow($trx, 'produksi'))->assertSee('dilewati')->assertSee('DILEWATI_OUTBOX_OVER_LIMIT')->assertDontSeeHtml('data-action="kirim_ulang_email"');
    }

    // ---------------------------------------------------------------------------------------------------- halaman rincian dan riwayat

    public function test_halaman_rincian_menyematkan_panel_dan_riwayat_memakai_label_kirim_ulang_email(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim();

        $this->actingAs($admin)->get(route('admin.fms-outbox.show', $outbox->id))->assertOk()
            ->assertSee('data-fms-receipt-email-panel', false)
            ->assertSee('Email konfirmasi dan kwitansi')
            ->assertSee('Kirim ulang email');

        $this->panel($admin, $outbox)->set('catatan', 'Pembeli melapor email tidak masuk.')->call('kirimUlangEmail')->assertHasNoErrors();

        // Induk memuat ulang: riwayat tindakan induk memakai label "Kirim ulang email" (bukan kode mentah).
        $induk = Livewire::actingAs($admin)->test(FmsOutboxDetail::class, ['outbox' => $outbox->id]);
        $induk->assertSeeHtml('data-history-action="kirim_ulang_email"')->assertSee('Kirim ulang email')->assertDontSee('kirim_ulang_email</td>', false);
        $html = $induk->html();
        $this->assertStringNotContainsString(self::EMAIL, $html);
        $this->assertStringNotContainsString(self::NAMA, $html);
    }

    public function test_halaman_rincian_baris_tanpa_baris_email_tetap_seperti_sebelumnya(): void
    {
        $admin = $this->makeUser('admin');
        config(['services.fms_receipt_email.enabled' => false]);
        $trx = $this->queueSale();
        $outbox = $this->saleRow($trx, 'produksi');

        $this->actingAs($admin)->get(route('admin.fms-outbox.show', $outbox->id))->assertOk()
            ->assertDontSee('Email konfirmasi dan kwitansi')
            ->assertDontSee('Kirim ulang email');
    }

    public function test_aksi_riwayat_baru_di_luar_daftar_aksi_tombol_dan_label_terpisah(): void
    {
        $this->assertSame(['lepas', 'tutup', 'coba_lagi', 'kirim_ulang'], FmsTindakanAdmin::AKSI, 'AKSI tetap empat nilai (tombol outbox)');
        $this->assertSame('kirim_ulang_email', FmsTindakanAdmin::AKSI_KIRIM_ULANG_EMAIL);
        $this->assertNotContains(FmsTindakanAdmin::AKSI_KIRIM_ULANG_EMAIL, FmsTindakanAdmin::AKSI);
        $this->assertArrayNotHasKey(FmsTindakanAdmin::AKSI_KIRIM_ULANG_EMAIL, FmsTindakanAdmin::LABEL);
        $this->assertSame('Kirim ulang email', FmsTindakanAdmin::LABEL_KIRIM_ULANG_EMAIL);
        $this->assertLessThanOrEqual(20, strlen(FmsTindakanAdmin::AKSI_KIRIM_ULANG_EMAIL), 'muat kolom aksi varchar(20)');
        $this->assertLessThanOrEqual(20, strlen(FmsReceiptEmail::STATUS_CONFIRMED), 'status L-8 muat kolom dari_status varchar(20)');
    }

    public function test_tindakan_admin_outbox_lama_tidak_menerima_aksi_email(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(\App\Services\Fms\FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG_EMAIL, 1, $this->makeUser('admin'), 'Aksi email tidak masuk tabel transisi outbox.');
    }

    public function test_aksi_tidak_menyentuh_outbox_transaksi_dan_enrollment_dan_tidak_memanggil_fms(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox, $pembeli] = $this->penjualanTerkirim();
        $outboxSebelum = DB::table('fms_outbox')->orderBy('id')->get()->toJson();
        $trxSebelum = DB::table('transactions')->orderBy('id')->get()->toJson();
        $enrollSebelum = DB::table('enrollments')->orderBy('id')->get()->toJson();
        $permintaan = count($this->fmsRequests);

        $this->panel($admin, $outbox)->set('catatan', 'Tidak boleh menyentuh tabel lain.')->call('kirimUlangEmail')->assertHasNoErrors();

        $this->assertSame($outboxSebelum, DB::table('fms_outbox')->orderBy('id')->get()->toJson());
        $this->assertSame($trxSebelum, DB::table('transactions')->orderBy('id')->get()->toJson());
        $this->assertSame($enrollSebelum, DB::table('enrollments')->orderBy('id')->get()->toJson());
        $this->assertSame($permintaan, count($this->fmsRequests), 'tombol tidak memanggil FMS');
        $this->assertNotNull($pembeli);
        $this->assertSame(0, DB::table('jobs')->count());
        Artisan::call('fms:send-receipt-email');
        $this->assertSame(0, DB::table('jobs')->count());
    }
}
