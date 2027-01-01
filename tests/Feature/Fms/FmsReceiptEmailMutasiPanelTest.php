<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsReceiptEmailPanel;
use App\Mail\FmsReviewSummaryMail;
use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\FmsTindakanAdmin;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Fms\FmsReceiptEmailActions;
use App\Services\Fms\FmsReceiptEmailLegacyFallback;
use App\Services\Fms\FmsReceiptEmailSchema;
use App\Services\Fms\FmsReceiptEmailSender;
use App\Services\Fms\FmsReviewNotifier;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\Feature\Fms\Concerns\MengamatiEmailPembeli;
use Tests\TestCase;

/**
 * L-8 email: tes pembunuh mutan untuk panel "Kirim ulang email", ringkasan finance, dan model baris email. Audit mutasi menemukan perilaku
 * yang tidak dikunci tes mana pun; tiap tes menyebut mutan yang dibunuhnya dan lulus pada kode asli di MariaDB dan MySQL 8.
 */
class FmsReceiptEmailMutasiPanelTest extends TestCase
{
    use MembuatBarisEmailKwitansi;
    use MengamatiEmailPembeli;
    use RefreshDatabase;

    private const ALAMAT = 'finance.uji@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKwitansi();
        config(['fms.review_notify_email' => self::ALAMAT, 'fms.review_notify_interval' => 60]);
    }

    protected function tearDown(): void
    {
        $this->bersihkanKwitansi();
        parent::tearDown();
    }

    /** Pembelian lunas lewat alur nyata, outbox terkirim, email dikirim cron. @return array{0: Transaction, 1: FmsOutbox, 2: User} */
    private function penjualanTerkirim(): array
    {
        $pembeli = $this->makeUser('student');
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse(['title' => 'Kelas Uji Mutasi']));
        $this->pay($trx->code, '150000.00')->assertOk();
        $this->kirimOutbox();
        $this->jalankan();

        return [$trx->fresh(), $this->saleRow($trx, 'produksi')->fresh(), $pembeli];
    }

    private function panel(User $admin, FmsOutbox $outbox)
    {
        return Livewire::actingAs($admin)->test(FmsReceiptEmailPanel::class, ['outbox' => $outbox->id]);
    }

    /** Baris email kwitansi dengan keadaan yang diminta (transaksi sungguhan, tanpa melewati planner). */
    private function barisGagal(array $atribut = []): FmsReceiptEmail
    {
        [, $baris] = $this->lunasDenganBaris(kirimOutbox: false, pembeli: $this->makeUser('student'), baris: $atribut + ['status' => 'gagal', 'last_error' => 'PERCOBAAN_HABIS', 'attempts' => 6]);

        return $baris;
    }

    // ---------------------------------------------------------------------------------------------------- layanan admin (A03, A07)

    public function test_layanan_menolak_aktor_yang_perannya_dicabut_walau_objek_pengguna_masih_memuat_peran_admin(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim();
        $basi = User::find($admin->id);
        $this->assertTrue($basi->hasRole('admin'), 'prasyarat: objek memuat peran admin di memori (relasi roles sudah termuat)');
        $admin->syncRoles(['student']);

        try {
            app(FmsReceiptEmailActions::class)->resend($outbox->id, $basi, 'Objek pengguna yang basi tidak boleh lolos.');
            $this->fail('seharusnya AuthorizationException: peran dibaca ulang dari database');
        } catch (AuthorizationException) {
            $this->assertSame('terkirim', FmsReceiptEmail::where('transaction_id', $trx->id)->value('status'));
            $this->assertSame(0, DB::table('fms_tindakan_admin')->count());
        }
    }

    public function test_baris_email_dikunci_for_update_saat_kirim_ulang(): void
    {
        $admin = $this->makeUser('admin');
        [, $outbox] = $this->penjualanTerkirim();
        $kueri = [];
        DB::listen(function ($q) use (&$kueri) {
            $kueri[] = $q->sql;
        });

        $this->maju(60);
        $hasil = app(FmsReceiptEmailActions::class)->resend($outbox->id, $admin, 'Pembeli melapor email tidak masuk.');

        $this->assertTrue($hasil->ok);
        $terkunci = array_filter($kueri, fn (string $sql) => str_contains($sql, 'from `fms_receipt_emails`') && str_contains($sql, 'for update'));
        $this->assertNotEmpty($terkunci, 'status yang dipakai memutuskan adalah status terbaru: baris email dibaca dengan kunci (klik ganda atau dua admin serentak)');
    }

    // ---------------------------------------------------------------------------------------------------- panel (A05, A21, A23, A24)

    public function test_catatan_kosong_ditolak_validasi_panel_tanpa_memanggil_layanan(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim();

        $panel = $this->panel($admin, $outbox)->set('catatan', '')->call('kirimUlangEmail');

        $panel->assertHasErrors(['catatan']);
        $this->assertSame('', $panel->get('pesan'), 'galat tampil di bawah kolom catatan, bukan sebagai pesan hasil layanan (layanan tidak dipanggil)');
        $this->assertSame('', $panel->get('pesanKode'));
        $this->assertSame('terkirim', FmsReceiptEmail::where('transaction_id', $trx->id)->value('status'));
        $this->assertSame(0, DB::table('fms_tindakan_admin')->count());
    }

    public function test_riwayat_panel_hanya_memuat_kirim_ulang_email_bukan_tindakan_outbox_lain(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $outbox] = $this->penjualanTerkirim();
        FmsTindakanAdmin::create([
            'outbox_id' => $outbox->id, 'transaction_id' => $trx->id, 'user_id' => $admin->id, 'aksi' => FmsTindakanAdmin::AKSI_TUTUP,
            'dari_status' => 'perlu_ditinjau', 'ke_status' => 'ditutup', 'alasan_sebelum' => null, 'catatan' => 'CATATAN-TUTUP-OUTBOX-SAJA', 'persetujuan_periode' => false,
        ]);

        $this->maju(60);
        $panel = $this->panel($admin, $outbox)->set('catatan', 'Pembeli melapor email tidak masuk.')->call('kirimUlangEmail');

        $panel->assertSee('Pembeli melapor email tidak masuk.');
        $panel->assertDontSee('CATATAN-TUTUP-OUTBOX-SAJA');
        $panel->assertSeeHtml('data-receipt-email-history-item');
    }

    public function test_panel_kosong_untuk_entri_tinjauan_internal_walau_transaksinya_punya_baris_email(): void
    {
        $admin = $this->makeUser('admin');
        [, $outbox] = $this->penjualanTerkirim();
        FmsOutbox::where('id', $outbox->id)->update(['kind' => 'review']);

        $panel = $this->panel($admin, $outbox);

        $panel->assertDontSeeHtml('data-section="receipt-email"');
        $panel->assertDontSeeHtml('data-receipt-email-status');
    }

    public function test_panel_dan_layanan_tidak_memuat_payload_outbox(): void
    {
        $admin = $this->makeUser('admin');
        [, $outbox] = $this->penjualanTerkirim();
        $kueri = [];
        DB::listen(function ($q) use (&$kueri) {
            $kueri[] = $q->sql;
        });

        $this->maju(60);
        $this->panel($admin, $outbox)->set('catatan', 'Pembeli melapor email tidak masuk.')->call('kirimUlangEmail');

        $outboxSemuaKolom = array_filter($kueri, fn (string $sql) => str_contains($sql, 'from `fms_outbox`') && (str_contains($sql, 'select *') || str_contains($sql, 'payload_json')));
        $this->assertSame([], array_values($outboxSemuaKolom), 'payload_json (nama dan email pembeli) tidak pernah dimuat: kolom dipilih eksplisit');
    }

    // ---------------------------------------------------------------------------------------------------- ringkasan finance (N03, N04, N09, N12)

    public function test_tabel_email_kwitansi_belum_ada_bagian_finance_dilewati_tanpa_galat(): void
    {
        $migrasi = require base_path('database/migrations/2026_12_31_100000_create_receipt_emails_table.php');

        try {
            $migrasi->down();
            $this->assertFalse(FmsReceiptEmailSchema::ready());

            $laporan = app(FmsReviewNotifier::class)->run();

            $this->assertSame(0, $laporan->receiptPending, 'sakelar menyala tetapi migrasi belum dijalankan: bagian ini dilewati, bukan galat');
            $this->assertSame([], $laporan->receiptFailed);
        } finally {
            $migrasi->up();
        }

        $this->assertTrue(FmsReceiptEmailSchema::ready());
    }

    public function test_klaim_finance_tidak_menimpa_baris_yang_diumumkan_proses_lain_di_tengah(): void
    {
        $pertama = $this->barisGagal();
        $kedua = $this->barisGagal();
        $sudah = false;

        // Proses finance lain mengklaim baris pertama sesudah daftar id dibaca dan sebelum UPDATE klaim: UPDATE bersyarat "belum diumumkan".
        DB::listen(function ($q) use (&$sudah, $pertama) {
            if (! $sudah && str_starts_with($q->sql, 'select `id` from `fms_receipt_emails`')) {
                $sudah = true;
                DB::table('fms_receipt_emails')->where('id', $pertama->id)->update(['finance_notified_at' => '2027-01-13 02:00:00']);
            }
        });

        $laporan = app(FmsReviewNotifier::class)->run();

        $this->assertTrue($sudah, 'prasyarat: klaim membaca daftar id');
        $this->assertSame(1, $laporan->receiptNotified, 'hanya baris yang belum diklaim proses lain');
        $this->assertSame(['PERCOBAAN_HABIS' => 1], $laporan->receiptFailed);
        $this->assertSame('2027-01-13 02:00:00', $this->segarMentah($pertama), 'pengumuman proses lain tidak ditimpa');
        $this->assertNotSame('2027-01-13 02:00:00', $this->segarMentah($kedua));
    }

    public function test_kode_galat_di_luar_daftar_tertutup_disamarkan_di_laporan_dan_di_email(): void
    {
        $this->barisGagal(['last_error' => 'pembeli-rahasia@contoh.test']);

        $laporan = app(FmsReviewNotifier::class)->run();

        $this->assertSame(['TIDAK_DIKENAL' => 1], $laporan->receiptFailed, 'tidak ada teks bebas yang masuk ke laporan');
        $email = array_values(array_filter($this->emailTerkirim, fn ($e) => str_starts_with((string) $e->getSubject(), 'Outbox FMS')));
        $this->assertCount(1, $email);
        $isi = (string) $email[0]->getHtmlBody().(string) $email[0]->getTextBody();
        $this->assertStringContainsString('TIDAK_DIKENAL', $isi);
        $this->assertStringNotContainsString('pembeli-rahasia', $isi);
    }

    public function test_mailable_ringkasan_menyamarkan_kode_di_luar_daftar_walau_dibuat_langsung(): void
    {
        $surat = new FmsReviewSummaryMail(
            byReason: [], byTarget: [], internalReviews: 0, total: 0, oldest: null, url: 'https://lms.contoh.test/admin/fms-outbox',
            receiptFailed: ['pembeli-rahasia@contoh.test' => 2, 'PERCOBAAN_HABIS' => 1], receiptOldest: now(),
        );

        $html = $surat->render();

        $this->assertStringContainsString('TIDAK_DIKENAL', $html);
        $this->assertStringContainsString('PERCOBAAN_HABIS', $html);
        $this->assertStringNotContainsString('pembeli-rahasia', $html);
        $this->assertSame('Outbox FMS: 3 email kwitansi gagal', $surat->envelope()->subject);
    }

    private function segarMentah(FmsReceiptEmail $baris): ?string
    {
        $nilai = DB::table('fms_receipt_emails')->where('id', $baris->id)->value('finance_notified_at');

        return $nilai === null ? null : (string) $nilai;
    }

    // ---------------------------------------------------------------------------------------------------- model baris email (MD04, MD08)

    public function test_sewa_yang_berakhir_tepat_sekarang_masih_berlaku_sampai_terlewati_untuk_klaim_dan_email_lama(): void
    {
        [, $baris] = $this->lunasDenganBaris(baris: ['locked_until' => now()]);
        $klaim = new ReflectionMethod(FmsReceiptEmailSender::class, 'claim');
        $sekarang = now();
        $sewa = $sekarang->copy()->addSeconds(FmsReceiptEmailSender::LEASE_SECONDS);

        $this->assertFalse($klaim->invoke(app(FmsReceiptEmailSender::class), $baris->id, $sekarang, $sewa), 'sewa baru dianggap habis sesudah lewat, bukan tepat pada batasnya');
        $this->assertFalse(app(FmsReceiptEmailLegacyFallback::class)->skip($baris, 'DILEWATI_UJI', true), 'email lama pengganti juga menghormati sewa yang belum lewat');
        $this->assertSame(0, $this->segar($baris)->attempts);

        $this->maju(1);
        $this->assertTrue($klaim->invoke(app(FmsReceiptEmailSender::class), $baris->id, now(), now()->addSeconds(FmsReceiptEmailSender::LEASE_SECONDS)));
    }

    public function test_baris_terputus_adalah_kebalikan_belum_dikirim_untuk_dua_status_aktif(): void
    {
        $baris = fn (string $status, bool $konfirmasi, bool $kwitansi) => new FmsReceiptEmail([
            'status' => $status,
            'confirmation_sent_at' => $konfirmasi ? now() : null,
            'receipt_sent_at' => $kwitansi ? now() : null,
        ]);

        $this->assertTrue($baris('menunggu', true, false)->isInterrupted());
        $this->assertFalse($baris('menunggu', false, false)->isInterrupted());
        $this->assertTrue($baris('konfirmasi_terkirim', true, true)->isInterrupted(), 'susulan: penanda kwitansi terisi tetapi status belum maju');
        $this->assertFalse($baris('konfirmasi_terkirim', true, false)->isInterrupted());
        $this->assertFalse($baris('terkirim', true, true)->isInterrupted(), 'status final bukan terputus');

        $this->assertTrue($baris('menunggu', false, false)->isActive());
        $this->assertTrue($baris('konfirmasi_terkirim', true, false)->isActive());
        $this->assertFalse($baris('gagal', true, false)->isActive());
        $this->assertFalse($baris('dilewati', false, false)->isActive());
    }
}
