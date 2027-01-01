<?php

namespace Tests\Feature\Fms;

use App\Mail\FmsReviewSummaryMail;
use App\Models\FmsReceiptEmail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mime\Email;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\Feature\Fms\Concerns\MengamatiEmailPembeli;
use Tests\TestCase;

/**
 * L-8 email (C8): baris email kwitansi yang `gagal` (atau KIRIM_TIDAK_PASTI) ikut masuk email ringkasan finance yang sudah ada (`fms:notify-review`).
 * Hanya hitungan per kode galat dan tanggal tertua: tanpa nama, email, kode transaksi, atau nominal. Satu kejadian = satu pengumuman, jeda anti-banjir
 * dibagi dengan dua bagian lain, email gagal melepas klaim, dan sakelar mati = nol kueri tambahan. Subjek lama utuh bila tidak ada baris gagal.
 */
class FmsReceiptEmailFinanceSummaryTest extends TestCase
{
    use MembuatBarisEmailKwitansi;
    use MengamatiEmailPembeli;
    use RefreshDatabase;

    private const ALAMAT = 'finance.uji@example.test';

    private const NAMA = 'Zulkarnain Sangat Rahasia';

    private const EMAIL = 'zulkarnain-rahasia@contoh.test';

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

    /** @return array{0: int, 1: string} */
    private function notify(array $opsi = []): array
    {
        $kode = Artisan::call('fms:notify-review', $opsi);

        return [$kode, Artisan::output()];
    }

    /** @return list<Email> email ringkasan finance yang sampai ke transport */
    private function ringkasan(): array
    {
        return array_values(array_filter($this->emailTerkirim, fn (Email $e) => str_starts_with((string) $e->getSubject(), 'Outbox FMS')));
    }

    /** Baris email kwitansi dengan keadaan yang diminta (transaksi sungguhan, tanpa melewati planner). */
    private function baris(array $atribut, ?User $pembeli = null): FmsReceiptEmail
    {
        [, $baris] = $this->lunasDenganBaris(kirimOutbox: false, pembeli: $pembeli, baris: $atribut);

        return $baris;
    }

    private function pembeliRahasia(): User
    {
        $pembeli = $this->makeUser('student');
        $pembeli->forceFill(['name' => self::NAMA, 'email' => self::EMAIL])->save();

        return $pembeli;
    }

    // ---------------------------------------------------------------------------------------------------- isi email

    public function test_baris_gagal_masuk_email_ringkasan_hanya_hitungan_per_kode_dan_tanggal_tertua_tanpa_data_pembeli(): void
    {
        $this->baris(['status' => 'gagal', 'last_error' => 'PERCOBAAN_HABIS', 'attempts' => 6], $this->pembeliRahasia());
        $this->maju(3600);
        $this->baris(['status' => 'gagal', 'last_error' => 'PERCOBAAN_HABIS', 'attempts' => 6]);
        $this->baris(['status' => 'gagal', 'last_error' => 'FMS_403_IZIN', 'attempts' => 6]);
        // Bukan kegagalan yang diumumkan: konfirmasi terkirim dengan keterangan PDF, terkirim, dilewati, menunggu.
        $this->baris(['status' => 'konfirmasi_terkirim', 'last_error' => 'FMS_404_BELUM_ADA']);
        $this->baris(['status' => 'terkirim']);
        $this->baris(['status' => 'dilewati', 'last_error' => 'DILEWATI_TANDA_D3']);
        $this->baris(['status' => 'menunggu']);

        [$kode, $keluaran] = $this->notify();

        $this->assertSame(0, $kode);
        $email = $this->ringkasan();
        $this->assertCount(1, $email);
        $this->assertSame('Outbox FMS: 3 email kwitansi gagal', $email[0]->getSubject());

        $html = (string) $email[0]->getHtmlBody();
        $this->assertStringContainsString('3 email kwitansi gagal', $html);
        $this->assertStringContainsString('PERCOBAAN_HABIS', $html);
        $this->assertStringContainsString('FMS_403_IZIN', $html);
        $this->assertStringContainsString('Enam percobaan habis', $html);
        $this->assertStringContainsString('Kunci FMS tidak punya izin baca kwitansi', $html);
        $this->assertStringContainsString('13 Jan 2027, 10:00 WIB', $html, 'tanggal tertua WIB: baris pertama dibuat 03.00 UTC = 10.00 WIB');
        $this->assertStringContainsString('Akses kelas pembeli tidak terpengaruh', $html);
        $this->assertStringNotContainsString('FMS_404_BELUM_ADA', $html);
        $this->assertStringNotContainsString('DILEWATI_TANDA_D3', $html);

        $teks = $html.(string) $email[0]->getTextBody().$keluaran;
        foreach ([self::NAMA, 'Zulkarnain', self::EMAIL, 'zulkarnain-rahasia', 'TRX-', '150.000', '150000', 'JVBERi0', '%PDF'] as $jarum) {
            $this->assertStringNotContainsString($jarum, $teks, "ringkasan finance tidak boleh memuat {$jarum}");
        }

        $this->assertStringContainsString('Email kwitansi gagal yang belum diumumkan: 3.', $keluaran);
        $this->assertStringContainsString('email kwitansi gagal FMS_403_IZIN: 1', $keluaran);
        $this->assertStringContainsString('email kwitansi gagal PERCOBAAN_HABIS: 2', $keluaran);
        $this->assertStringContainsString('3 email kwitansi gagal', $keluaran);

        // Hanya tiga baris yang ditandai; yang lain tidak disentuh.
        $this->assertSame(3, FmsReceiptEmail::whereNotNull('finance_notified_at')->count());
        $this->assertSame(['gagal'], FmsReceiptEmail::whereNotNull('finance_notified_at')->pluck('status')->unique()->values()->all());
    }

    public function test_kirim_tidak_pasti_ikut_diumumkan_walau_statusnya_sudah_maju(): void
    {
        $this->baris(['status' => 'terkirim', 'last_error' => 'KIRIM_TIDAK_PASTI']);
        $this->baris(['status' => 'konfirmasi_terkirim', 'last_error' => 'KIRIM_TIDAK_PASTI']);

        $this->notify();

        $email = $this->ringkasan();
        $this->assertCount(1, $email);
        $this->assertSame('Outbox FMS: 2 email kwitansi gagal', $email[0]->getSubject());
        $this->assertStringContainsString('KIRIM_TIDAK_PASTI', (string) $email[0]->getHtmlBody());
        $this->assertStringContainsString('tidak dikirim ulang', (string) $email[0]->getHtmlBody());
    }

    public function test_kode_di_luar_daftar_tertutup_tidak_pernah_masuk_email(): void
    {
        $this->baris(['status' => 'gagal', 'last_error' => 'pembeli@contoh.test gagal <b>x</b>']);

        $this->notify();

        $html = (string) $this->ringkasan()[0]->getHtmlBody();
        $this->assertStringContainsString('TIDAK_DIKENAL', $html);
        $this->assertStringNotContainsString('pembeli@contoh.test', $html);
        $this->assertStringNotContainsString('<b>x</b>', $html);
    }

    public function test_email_ringkasan_gabungan_dengan_baris_perlu_ditinjau_punya_dua_bagian_dan_subjek_gabungan(): void
    {
        $pembeli = $this->makeUser('student');
        $atasBatas = $this->checkoutCourse($pembeli, $this->fmsCourse(['price' => 6000000]));
        $this->pay($atasBatas->code, '6000000.00')->assertOk(); // outbox perlu_ditinjau OVER_LIMIT
        $this->baris(['status' => 'gagal', 'last_error' => 'SMTP_GAGAL']);

        $this->notify();

        $email = $this->ringkasan();
        $this->assertCount(1, $email, 'satu eksekusi, satu cap, satu email');
        $this->assertSame('Outbox FMS: 2 baris perlu ditinjau, 1 email kwitansi gagal', $email[0]->getSubject());
        $html = (string) $email[0]->getHtmlBody();
        $this->assertStringContainsString('OVER_LIMIT', $html);
        $this->assertStringContainsString('SMTP_GAGAL', $html);
        $this->assertStringContainsString('Server surat menolak', $html);
    }

    public function test_subjek_lama_utuh_bila_tidak_ada_email_kwitansi_dan_gabungan_bila_ada(): void
    {
        $dasar = fn (array $holds = [], array $receipt = [], int $total = 3) => (new FmsReviewSummaryMail(['OVER_LIMIT' => $total], ['produksi' => $total], 0, $total, null, 'https://lms.example.test/admin/fms-outbox', $holds, $receipt))->envelope()->subject;

        // Tanpa email kwitansi: persis seperti sebelum paket ini (tiga bentuk lama).
        $this->assertSame('Outbox FMS: 3 baris perlu ditinjau', $dasar());
        $this->assertSame('Outbox FMS: 0 baris perlu ditinjau', $dasar(total: 0));
        $this->assertSame('Outbox FMS: 3 baris perlu ditinjau, 1 target ditahan', $dasar(['produksi' => 'KREDENSIAL_DITOLAK']));
        $this->assertSame('Outbox FMS: 1 target ditahan', $dasar(['produksi' => 'KREDENSIAL_DITOLAK'], total: 0));

        // Dengan email kwitansi.
        $this->assertSame('Outbox FMS: 3 baris perlu ditinjau, 4 email kwitansi gagal', $dasar(receipt: ['SMTP_GAGAL' => 1, 'PERCOBAAN_HABIS' => 3]));
        $this->assertSame('Outbox FMS: 4 email kwitansi gagal', $dasar(receipt: ['SMTP_GAGAL' => 1, 'PERCOBAAN_HABIS' => 3], total: 0));
        $this->assertSame('Outbox FMS: 1 target ditahan, 2 email kwitansi gagal', $dasar(['produksi' => 'URL_TARGET_SALAH'], ['FMS_403_IZIN' => 2], total: 0));
        $this->assertSame('Outbox FMS: 3 baris perlu ditinjau, 1 target ditahan, 2 email kwitansi gagal', $dasar(['produksi' => 'URL_TARGET_SALAH'], ['FMS_403_IZIN' => 2]));
    }

    public function test_konstruktor_tujuh_argumen_lama_tetap_berlaku_dan_tidak_memuat_bagian_kwitansi(): void
    {
        $mail = new FmsReviewSummaryMail(['OVER_LIMIT' => 2], ['staging' => 2], 0, 2, null, 'https://lms.example.test/admin/fms-outbox');

        $this->assertSame([], $mail->receiptFailed);
        $this->assertNull($mail->receiptOldest);
        $this->assertStringNotContainsString('email kwitansi gagal', $mail->render());
        $this->assertSame('Outbox FMS: 2 baris perlu ditinjau', $mail->envelope()->subject);
    }

    // ---------------------------------------------------------------------------------------------------- klaim dan jeda

    public function test_satu_kejadian_satu_pengumuman_dan_kejadian_baru_diumumkan_lagi(): void
    {
        $baris = $this->baris(['status' => 'gagal', 'last_error' => 'PERCOBAAN_HABIS']);

        $this->notify();
        $this->assertCount(1, $this->ringkasan());
        $this->assertNotNull($baris->fresh()->finance_notified_at);

        // Eksekusi berikutnya (juga sesudah jeda): tidak ada pengumuman ulang untuk kejadian yang sama.
        $this->maju(7200);
        [, $keluaran] = $this->notify();
        $this->maju(7200);
        $this->notify();
        $this->assertCount(1, $this->ringkasan());
        $this->assertStringNotContainsString('Email kwitansi gagal', $keluaran);

        // Admin mengirim ulang dan gagal lagi: penanda dikosongkan (pengirim melakukannya saat baris menjadi gagal baru): diumumkan lagi.
        FmsReceiptEmail::whereKey($baris->id)->update(['finance_notified_at' => null]);
        $this->maju(7200);
        $this->notify();
        $this->assertCount(2, $this->ringkasan());
    }

    public function test_jeda_anti_banjir_dibagi_dengan_bagian_lain_dan_baris_baru_masuk_email_berikutnya(): void
    {
        $this->baris(['status' => 'gagal', 'last_error' => 'SMTP_GAGAL']);
        $this->notify();
        $this->assertCount(1, $this->ringkasan());

        $this->maju(600);
        $this->baris(['status' => 'gagal', 'last_error' => 'KELAS_HILANG']);
        [, $ditunda] = $this->notify();
        $this->assertCount(1, $this->ringkasan(), 'masih dalam jeda 60 menit: ditunda');
        $this->assertStringContainsString('Ditunda', $ditunda);
        $this->assertSame(1, FmsReceiptEmail::whereNull('finance_notified_at')->where('status', 'gagal')->count(), 'baris baru tetap baru');

        $this->maju(3600);
        $this->notify();
        $email = $this->ringkasan();
        $this->assertCount(2, $email);
        $this->assertSame('Outbox FMS: 1 email kwitansi gagal', $email[1]->getSubject());
        $this->assertStringContainsString('KELAS_HILANG', (string) $email[1]->getHtmlBody());
    }

    public function test_baris_perlu_ditinjau_yang_baru_diumumkan_menunda_email_kwitansi_dalam_jeda_yang_sama(): void
    {
        $pembeli = $this->makeUser('student');
        $this->pay($this->checkoutCourse($pembeli, $this->fmsCourse(['price' => 6000000]))->code, '6000000.00')->assertOk();
        $this->notify();
        $this->assertCount(1, $this->ringkasan());

        $this->maju(1200);
        $this->baris(['status' => 'gagal', 'last_error' => 'SMTP_GAGAL']);
        $this->notify();
        $this->assertCount(1, $this->ringkasan(), 'penanda baris outbox ikut menentukan jeda');

        $this->maju(3000);
        $this->notify();
        $this->assertCount(2, $this->ringkasan());
    }

    public function test_email_ringkasan_gagal_melepas_klaim_baris_kwitansi_dan_dicoba_lagi(): void
    {
        $baris = $this->baris(['status' => 'gagal', 'last_error' => 'PERCOBAAN_HABIS']);
        $this->emailGagalSisa = 1;

        [$kode, $keluaran] = $this->notify();

        $this->assertSame(0, $kode, 'kegagalan email tidak menggagalkan perintah');
        $this->assertStringContainsString('Email GAGAL dikirim', $keluaran);
        $this->assertSame([], $this->ringkasan());
        $this->assertNull($baris->fresh()->finance_notified_at, 'klaim dilepas');

        $this->notify();
        $this->assertCount(1, $this->ringkasan());
        $this->assertNotNull($baris->fresh()->finance_notified_at);
    }

    public function test_klaim_hanya_menandai_baris_yang_masih_gagal_dan_tidak_menimpa_penanda_lama(): void
    {
        $lama = $this->baris(['status' => 'gagal', 'last_error' => 'SMTP_GAGAL', 'finance_notified_at' => Carbon::parse('2027-01-01 00:00:00', 'UTC')]);
        $baru = $this->baris(['status' => 'gagal', 'last_error' => 'SMTP_GAGAL']);

        $this->notify();

        $this->assertSame('2027-01-01 00:00:00', $lama->fresh()->finance_notified_at->format('Y-m-d H:i:s'));
        $this->assertSame(now()->format('Y-m-d H:i:s'), $baru->fresh()->finance_notified_at->format('Y-m-d H:i:s'));
        $this->assertStringContainsString('1 email kwitansi gagal', (string) $this->ringkasan()[0]->getHtmlBody());
    }

    // ---------------------------------------------------------------------------------------------------- mati

    public function test_sakelar_mati_bagian_kwitansi_tidak_dihitung_nol_kueri_dan_baris_tidak_ditandai(): void
    {
        $baris = $this->baris(['status' => 'gagal', 'last_error' => 'PERCOBAAN_HABIS']);
        config(['services.fms_receipt_email.enabled' => false]);

        $kueri = [];
        DB::listen(function ($q) use (&$kueri) {
            $kueri[] = $q->sql;
        });
        [, $keluaran] = $this->notify();

        $this->assertSame([], array_values(array_filter($kueri, fn (string $s) => str_contains($s, 'fms_receipt_emails'))), 'sakelar mati: nol kueri ke tabel email kwitansi');
        $this->assertSame([], $this->ringkasan());
        $this->assertNull($baris->fresh()->finance_notified_at);
        $this->assertStringNotContainsString('kwitansi', $keluaran);
    }

    public function test_alamat_finance_kosong_tetap_mati_dan_tidak_menandai_baris_kwitansi(): void
    {
        $baris = $this->baris(['status' => 'gagal', 'last_error' => 'PERCOBAAN_HABIS']);
        config(['fms.review_notify_email' => '']);

        [$kode, $keluaran] = $this->notify();

        $this->assertSame(0, $kode);
        $this->assertStringContainsString('Email ringkasan MATI', $keluaran);
        $this->assertSame([], $this->ringkasan());
        $this->assertNull($baris->fresh()->finance_notified_at);
    }

    public function test_dry_run_menghitung_tanpa_mengirim_dan_tanpa_menandai(): void
    {
        $baris = $this->baris(['status' => 'gagal', 'last_error' => 'FMS_403_IZIN']);

        [, $keluaran] = $this->notify(['--dry-run' => true]);

        $this->assertStringContainsString('[DRY-RUN]', $keluaran);
        $this->assertStringContainsString('Email kwitansi gagal yang belum diumumkan: 1.', $keluaran);
        $this->assertStringContainsString('email kwitansi gagal FMS_403_IZIN: 1', $keluaran);
        $this->assertSame([], $this->ringkasan());
        $this->assertNull($baris->fresh()->finance_notified_at);
    }

    public function test_keluaran_lama_tidak_berubah_bila_tidak_ada_baris_kwitansi(): void
    {
        [, $keluaran] = $this->notify(['-v' => true]);

        $this->assertStringContainsString('Baris perlu ditinjau yang belum diberi tahu: 0.', $keluaran);
        $this->assertStringContainsString('Tidak ada yang akan dikirim: tidak ada baris baru.', $keluaran);
        $this->assertStringNotContainsString('kwitansi', $keluaran);
        $this->assertSame([], $this->ringkasan());
    }

    // ---------------------------------------------------------------------------------------------------- dari kegagalan nyata

    public function test_kegagalan_nyata_enam_percobaan_pdf_ditolak_izin_menjadi_gagal_lalu_diumumkan_ke_finance_tanpa_data_pembeli(): void
    {
        $pembeli = $this->pembeliRahasia();
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk();
        $this->kirimOutbox();
        $this->fmsPdfOverride[$trx->id] = self::skenario403Izin();

        for ($putaran = 0; $putaran < 9; $putaran++) {
            $this->maju(13 * 3600);
            $this->jalankan();
        }

        $baris = FmsReceiptEmail::where('transaction_id', $trx->id)->firstOrFail();
        $this->assertSame('gagal', $baris->status);
        $this->assertSame('FMS_403_IZIN', $baris->last_error);
        $this->assertNull($baris->finance_notified_at);
        $this->assertCount(1, $this->emailUntuk($pembeli), 'pembeli hanya menerima email konfirmasi tanpa lampiran (kwitansi tidak pernah menyusul)');

        $this->notify();

        $email = $this->ringkasan();
        $this->assertCount(1, $email);
        $this->assertSame('Outbox FMS: 1 email kwitansi gagal', $email[0]->getSubject());
        $isi = (string) $email[0]->getHtmlBody().(string) $email[0]->getTextBody();
        $this->assertStringContainsString('FMS_403_IZIN', $isi);
        foreach ([self::NAMA, self::EMAIL, 'zulkarnain', $trx->code, '150000'] as $jarum) {
            $this->assertStringNotContainsString($jarum, $isi, "ringkasan finance tidak boleh memuat {$jarum}");
        }
    }

    public function test_sumber_notifier_dan_perintah_tetap_tanpa_jaringan_dan_tanpa_data_pembeli(): void
    {
        $sumber = (string) file_get_contents(app_path('Services/Fms/FmsReviewNotifier.php')).(string) file_get_contents(app_path('Console/Commands/NotifyFmsReview.php')).(string) file_get_contents(app_path('Mail/FmsReviewSummaryMail.php'));

        $this->assertDoesNotMatchRegularExpression('/Http::|FmsClient|FmsConfig::connection|fms\.connections/', $sumber, 'tanpa jaringan dan tanpa kredensial');
        $this->assertStringNotContainsString('payload_json', $sumber);
        $this->assertStringNotContainsString('->user', $sumber);
        $this->assertStringNotContainsString('receipt_number', $sumber, 'nomor kwitansi tidak masuk ringkasan finance');
    }
}
