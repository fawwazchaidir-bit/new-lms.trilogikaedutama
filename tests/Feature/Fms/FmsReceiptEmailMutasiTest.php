<?php

namespace Tests\Feature\Fms;

use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\User;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\PaymentInvoiceNotification;
use App\Services\CheckoutService;
use App\Services\Fms\FmsReceiptEmailCodes;
use App\Services\Fms\FmsReceiptEmailPlanner;
use App\Services\Fms\FmsReceiptEmailSender;
use App\Services\Fms\FmsReceiptPdfResult;
use App\Services\Fms\FmsReceiptPdfVerifier;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\TestCase;

/**
 * L-8 email: tes pembunuh mutan. Audit mutasi (satu-per-satu pada kode produksi L-8) menemukan perilaku yang tidak dikunci tes mana pun;
 * tiap tes di sini membunuh mutan tertentu (sebutkan di komentar) dan lulus pada kode asli di MariaDB dan MySQL 8.
 *
 * Teknik balapan: sesudahKlaim() menjalankan penutup TEPAT SEKALI segera sesudah UPDATE klaim baris selesai dan sebelum perintah membaca
 * ulang outbox atau menulis penanda, mensimulasikan proses lain atau admin yang mengubah keadaan di jendela itu. Pada permintaan PDF
 * keadaan diubah lewat $fmsPdfOverride (jendela antara klaim dan penanda).
 */
class FmsReceiptEmailMutasiTest extends TestCase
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

    private function pembeli(string $nama = 'Pembeli Uji Mutasi', string $email = 'pembeli-mutasi@contoh.test'): User
    {
        $pembeli = $this->makeUser('student');
        $pembeli->forceFill(['name' => $nama, 'email' => $email])->save();

        return $pembeli;
    }

    /** Jalankan $aksi tepat sekali, segera sesudah UPDATE klaim baris (attempts + 1) selesai. */
    private function sesudahKlaim(\Closure $aksi): void
    {
        $sudah = false;

        DB::listen(function ($kueri) use (&$sudah, $aksi) {
            if (! $sudah && str_starts_with($kueri->sql, 'update `fms_receipt_emails`') && str_contains($kueri->sql, '`attempts` = attempts + 1')) {
                $sudah = true;
                $aksi();
            }
        });
    }

    private function kiriman(User $penerima, string $kelas): int
    {
        return Notification::sent($penerima, $kelas, fn ($n, array $channels) => $channels === ['mail'])->count();
    }

    // ---------------------------------------------------------------------------------------------------- sakelar mati (P06)

    public function test_sakelar_mati_pelunasan_dan_planner_tidak_menulis_log_l8_apa_pun(): void
    {
        config(['services.fms_receipt_email.enabled' => false]);
        $trx = $this->checkoutCourse($this->makeUser('student'), $this->fmsCourse());
        $this->loggedLines = [];

        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->assertFalse(app(FmsReceiptEmailPlanner::class)->plan($trx->fresh()));

        $logL8 = array_values(array_filter($this->loggedLines, fn (string $baris) => str_contains($baris, 'fms.receipt_email')));
        $this->assertSame([], $logL8, 'sakelar mati: perilaku persis seperti sebelum paket, termasuk tanpa satu baris log pun');
    }

    // ---------------------------------------------------------------------------------------------------- catatan enrollment (P10)

    public function test_catatan_enrollment_hanya_diisi_sekali_dan_pelunasan_ulang_tidak_menimpanya(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $ids = Enrollment::where('user_id', $trx->user_id)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertNotSame([], $ids, 'prasyarat: pelunasan membuat enrollment');
        $planner = app(FmsReceiptEmailPlanner::class);

        $planner->recordNewEnrollments($trx, Enrollment::whereIn('id', $ids)->orderBy('id')->get()->all());
        $this->assertSame($ids, $this->segar($baris)->enrollmentIds());

        // Pelunasan ulang (admin menurunkan lalu melunasi lagi, atau perpanjangan): tidak ada enrollment baru. Daftar pertama harus tetap,
        // kalau tidak email lama pengganti menyangka "perpanjangan" dan pembeli tidak pernah menerima "Selamat Bergabung".
        $planner->recordNewEnrollments($trx, []);
        $this->assertSame($ids, $this->segar($baris)->enrollmentIds(), 'tidak ditimpa');
    }

    // ---------------------------------------------------------------------------------------------------- verifikator (V02)

    public function test_nomor_diharapkan_kosong_tidak_pernah_cocok_walau_nomor_pada_respons_juga_kosong(): void
    {
        $hasil = new FmsReceiptPdfResult(FmsReceiptPdfResult::OK, 200, null, '', 'RECEIPT', base64_encode(self::tinyPdf()));

        $verifikasi = (new FmsReceiptPdfVerifier)->verify($hasil, '');

        $this->assertFalse($verifikasi->ok, 'baris outbox tanpa nomor kwitansi tidak boleh cocok dengan PDF mana pun');
        $this->assertSame(FmsReceiptEmailCodes::NUMBER_MISMATCH, $verifikasi->code);
    }

    // ---------------------------------------------------------------------------------------------------- pengaman putaran macet (K11)

    public function test_pengaman_putaran_macet_tepat_di_klaim_kesebelas_bukan_sepuluh_dan_bukan_seribu(): void
    {
        $this->assertSame(10, FmsReceiptEmailSender::MAX_ATTEMPTS_GUARD, 'ambang dikunci sebagai angka, bukan lewat konstanta itu sendiri');

        [, $macet] = $this->lunasDenganBaris(pembeli: $this->pembeli('Pembeli Macet', 'macet@contoh.test'), baris: ['attempts' => 10]);
        [, $masihBoleh] = $this->lunasDenganBaris(pembeli: $this->pembeli('Pembeli Boleh', 'boleh@contoh.test'), baris: ['attempts' => 9]);

        $laporan = $this->jalankan();

        $macet = $this->segar($macet);
        $this->assertSame('gagal', $macet->status, 'klaim ke-11 menjadikan baris gagal tanpa mengirim');
        $this->assertSame('PERCOBAAN_HABIS', $macet->last_error);
        $this->assertSame(1, $laporan->failed);
        $this->assertSame('terkirim', $this->segar($masihBoleh)->status, 'klaim ke-10 masih boleh mengirim');
        $this->assertCount(1, $this->emailTerkirim);
        $this->assertCount(1, $this->fmsGetRequests(), 'baris yang macet tidak sempat meminta PDF');
    }

    public function test_tanpa_opsi_limit_satu_eksekusi_mengerjakan_paling_banyak_sepuluh_baris(): void
    {
        $this->assertSame(10, FmsReceiptEmailSender::DEFAULT_LIMIT, 'ambang dikunci sebagai angka, bukan lewat konstanta itu sendiri');
        $baris = [];

        foreach (range(1, 12) as $i) {
            [, $b] = $this->lunasDenganBaris(pembeli: $this->pembeli("Pembeli $i", "batas-$i@contoh.test"));
            $baris[$i] = $b;
        }

        $laporan = $this->jalankan();

        $this->assertSame(10, $laporan->sentCombined, 'kuota bawaan sepuluh baris per eksekusi (cron tiap menit; email sinkron)');
        $this->assertCount(10, $this->emailTerkirim);
        $this->assertSame(['menunggu', 'menunggu'], [$this->segar($baris[11])->status, $this->segar($baris[12])->status], 'sisanya menunggu eksekusi berikutnya');

        $this->maju(60);
        $this->assertSame(2, $this->jalankan()->sentCombined);
    }

    // ---------------------------------------------------------------------------------------------------- pemutus (K14)

    public function test_pemutus_hanya_menghitung_kegagalan_beruntun_keberhasilan_mengatur_ulang_hitungan(): void
    {
        $baris = [];

        foreach (range(1, 6) as $i) {
            [$trx, $b] = $this->lunasDenganBaris(pembeli: $this->pembeli("Pembeli $i", "mutasi-$i@contoh.test"));
            $baris[$i] = $b;

            if ($i % 2 === 1) {
                $this->fmsPdfOverride[$trx->id] = self::skenario5xx(503);
            }
        }

        $laporan = $this->jalankan();

        $this->assertFalse($laporan->breakerTripped, 'gagal, sukses, gagal, sukses, gagal, sukses: tidak pernah tiga gagal beruntun');
        $this->assertSame(3, $laporan->retryScheduled);
        $this->assertSame(3, $laporan->sentCombined);
        $this->assertCount(6, $this->fmsGetRequests(), 'keenam baris dikerjakan');
        $this->assertSame(['menunggu', 'terkirim', 'menunggu', 'terkirim', 'menunggu', 'terkirim'], array_map(fn ($b) => $this->segar($b)->status, array_values($baris)));
    }

    // ---------------------------------------------------------------------------------------------------- driver cache tanpa kunci (K16)

    public function test_driver_cache_tanpa_dukungan_kunci_tetap_menjalankan_perintah_dan_sewa_baris_melindungi(): void
    {
        Cache::extend('tanpa-kunci-uji', fn () => Cache::repository(new TokoCacheTanpaKunciUji));
        config(['cache.stores.tanpa-kunci-uji' => ['driver' => 'tanpa-kunci-uji'], 'cache.default' => 'tanpa-kunci-uji']);
        Cache::forgetDriver('tanpa-kunci-uji');
        [, $baris] = $this->lunasDenganBaris();

        $laporan = $this->jalankan();

        $this->assertFalse($laporan->overlapped, 'tanpa kunci cache perintah tetap jalan (sewa dan penanda baris yang melindungi)');
        $this->assertSame(1, $laporan->sentCombined);
        $this->assertSame('terkirim', $this->segar($baris)->status);
        $this->assertCount(1, $this->emailTerkirim);
    }

    // ---------------------------------------------------------------------------------------------------- penanda bersyarat (D04, D05)

    public function test_sewa_diambil_alih_antara_klaim_dan_penanda_membatalkan_kirim(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();

        // Di tengah permintaan PDF proses lain mengambil alih baris (sewanya diganti): penanda bersyarat sewa harus gagal.
        $this->fmsPdfOverride[$trx->id] = function ($request, string $nomor) use ($baris) {
            DB::table('fms_receipt_emails')->where('id', $baris->id)->update(['locked_until' => now()->addMinutes(30)]);

            return $this->fmsPdfResponse($nomor);
        };

        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame([], $this->emailTerkirim, 'sewa bukan milik proses ini: tidak ada email');
        $this->assertSame(1, $laporan->skippedLocked);
        $this->assertSame('menunggu', $baris->status);
        $this->assertNull($baris->confirmation_sent_at);
        $this->assertNull($baris->receipt_sent_at);
    }

    public static function penandaTerisiDiTengah(): array
    {
        return [
            'penanda konfirmasi' => ['confirmation_sent_at'],
            'penanda kwitansi' => ['receipt_sent_at'],
        ];
    }

    #[DataProvider('penandaTerisiDiTengah')]
    public function test_gabungan_penanda_terisi_antara_klaim_dan_penanda_tidak_mengirim(string $kolom): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $this->fmsPdfOverride[$trx->id] = function ($request, string $nomor) use ($baris, $kolom) {
            DB::table('fms_receipt_emails')->where('id', $baris->id)->update([$kolom => now()->subMinutes(5)]);

            return $this->fmsPdfResponse($nomor);
        };

        $laporan = $this->jalankan();

        $this->assertSame([], $this->emailTerkirim, 'penanda sudah terisi (email mungkin sudah keluar): tidak boleh mengirim lagi');
        $this->assertSame(1, $laporan->skippedLocked);
        $this->assertSame(0, $laporan->sentCombined);
    }

    public function test_konfirmasi_penanda_terisi_antara_klaim_dan_penanda_tidak_mengirim(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris(kirimOutbox: false);
        $this->maju(FmsReceiptEmailSender::DEFAULT_WAIT_SECONDS + 1);
        // Nilai penanda SENGAJA berbeda dari "sekarang": UPDATE ke nilai yang sama mengembalikan 0 baris, dan itu akan menyamarkan syarat penanda kosong.
        $this->sesudahKlaim(fn () => DB::table('fms_receipt_emails')->where('id', $baris->id)->update(['confirmation_sent_at' => now()->subMinutes(5)]));

        $laporan = $this->jalankan();

        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame(1, $laporan->skippedLocked);
        $this->assertSame(0, $laporan->sentConfirmation);
    }

    public function test_susulan_penanda_kwitansi_terisi_antara_klaim_dan_penanda_tidak_mengirim(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris(baris: ['status' => 'konfirmasi_terkirim', 'confirmation_sent_at' => now()]);
        $this->fmsPdfOverride[$trx->id] = function ($request, string $nomor) use ($baris) {
            DB::table('fms_receipt_emails')->where('id', $baris->id)->update(['receipt_sent_at' => now()->subMinutes(5)]);

            return $this->fmsPdfResponse($nomor);
        };

        $laporan = $this->jalankan();

        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame(1, $laporan->skippedLocked);
        $this->assertSame(0, $laporan->sentFollowUp);
    }

    public function test_sapuan_terputus_tidak_menimpa_baris_yang_statusnya_berubah_sejak_dibaca(): void
    {
        [, $baris] = $this->lunasDenganBaris(baris: ['confirmation_sent_at' => now()->subMinutes(10), 'locked_until' => now()->subMinutes(5), 'attempts' => 1]);
        $sudah = false;

        // Sapuan membaca baris sebagai "menunggu dengan penanda konfirmasi". Sebelum UPDATE-nya, proses lain sudah memajukannya dan
        // susulannya ikut ditandai: UPDATE sapuan ini harus mengenai 0 baris (bersyarat status yang dibaca), bukan menimpa hasil proses lain.
        DB::listen(function ($kueri) use (&$sudah, $baris) {
            if (! $sudah && str_starts_with($kueri->sql, 'select * from `fms_receipt_emails`') && str_contains($kueri->sql, 'limit 100')) {
                $sudah = true;
                DB::table('fms_receipt_emails')->where('id', $baris->id)->update(['status' => 'konfirmasi_terkirim', 'receipt_sent_at' => now()->subMinute(), 'last_error' => null]);
            }
        });

        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertTrue($sudah, 'prasyarat: sapuan membaca baris terputus');
        $this->assertSame(0, $laporan->recovered);
        $this->assertSame('konfirmasi_terkirim', $baris->status);
        $this->assertNull($baris->last_error, 'hasil proses lain tidak ditimpa');
        $this->assertSame([], $this->emailTerkirim);
    }

    // ---------------------------------------------------------------------------------------------------- konfirmasi tanpa lampiran (D07)

    public function test_konfirmasi_tanpa_lampiran_tidak_menyebut_nomor_kwitansi_yang_lampirannya_belum_ada(): void
    {
        [$trx] = $this->lunasDenganBaris();
        $nomor = $this->outboxKwitansi($trx)->receipt_number;
        $this->assertNotEmpty($nomor, 'prasyarat: outbox terkirim dan bernomor, tetapi PDF-nya belum ada di FMS');
        $this->fmsPdfOverride[$trx->id] = self::skenario404();
        $this->maju(FmsReceiptEmailSender::DEFAULT_WAIT_SECONDS + 1);

        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->sentConfirmation);
        $email = $this->emailTerkirim[0];
        $this->assertSame([], $this->lampiranPdf($email), 'tanpa lampiran');
        $this->assertStringNotContainsString($nomor, (string) $email->getHtmlBody(), 'nomor baru tampil pada email yang membawa PDF-nya');
        $this->assertStringNotContainsString($nomor, (string) $email->getTextBody());
        $this->assertStringContainsString('Menyusul', (string) $email->getHtmlBody());
        $this->assertStringContainsString('akan kami kirim dalam email terpisah', (string) $email->getTextBody());

        // Kwitansi susulan membawa nomor dan PDF-nya.
        unset($this->fmsPdfOverride[$trx->id]);
        $this->maju(60);
        $this->assertSame(1, $this->jalankan()->sentFollowUp);
        $susulan = $this->emailTerkirim[1];
        $this->assertStringContainsString($nomor, (string) $susulan->getHtmlBody());
        $this->assertCount(1, $this->lampiranPdf($susulan));
    }

    // ---------------------------------------------------------------------------------------------------- outbox berubah di tengah (D18, D23, D28, D38)

    public function test_outbox_kembali_gagal_antara_kandidat_dan_klaim_tidak_mengirim_konfirmasi_sebelum_tenggat(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $this->sesudahKlaim(fn () => FmsOutbox::where('transaction_id', $trx->id)->update(['status' => 'gagal']));

        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame([], $this->emailTerkirim, 'belum lewat tenggat 15 menit: tidak ada email konfirmasi tanpa lampiran');
        $this->assertSame([], $this->fmsGetRequests());
        $this->assertSame(1, $laporan->released);
        $this->assertSame('menunggu', $baris->status);
        $this->assertSame(0, $baris->attempts, 'sewa dilepas tanpa percobaan');
        $this->assertNull($baris->locked_until);
    }

    public function test_outbox_menjadi_perlu_ditinjau_antara_kandidat_dan_klaim_dikeluarkan_ke_email_lama_sekali(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $pembeli = User::findOrFail($trx->user_id);
        $this->sesudahKlaim(fn () => FmsOutbox::where('transaction_id', $trx->id)->update(['status' => 'perlu_ditinjau', 'alasan_kode' => 'NEEDS_REVIEW']));

        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame(1, $laporan->legacyFallback);
        $this->assertSame('dilewati', $baris->status);
        $this->assertSame('DILEWATI_OUTBOX_PERLU_DITINJAU', $baris->last_error);
        $this->assertNotNull($baris->fallback_sent_at);
        $this->assertNull($baris->locked_until, 'sewa milik proses ini dilepas sesudah baris dilewati');
        $this->assertNull($baris->next_attempt_at);
        $this->assertSame([], $this->emailTerkirim, 'email L-8 tidak dikirim');
        $this->assertSame([], $this->fmsGetRequests());
        $this->assertSame(1, $this->kiriman($pembeli, PaymentInvoiceNotification::class), 'Bukti Pembayaran lama sekali');
        $this->assertSame(1, $this->kiriman($pembeli, NewEnrollmentNotification::class), 'Selamat Bergabung lama sekali');
    }

    public function test_susulan_outbox_kehilangan_nomor_antara_kandidat_dan_klaim_melepas_sewa_tanpa_permintaan_ke_fms(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris(baris: ['status' => 'konfirmasi_terkirim', 'confirmation_sent_at' => now()]);
        $this->sesudahKlaim(fn () => FmsOutbox::where('transaction_id', $trx->id)->update(['receipt_number' => null]));

        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame([], $this->fmsGetRequests(), 'tanpa nomor kwitansi tidak ada yang dapat dicocokkan: tidak meminta PDF');
        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame(1, $laporan->released);
        $this->assertSame('konfirmasi_terkirim', $baris->status);
        $this->assertSame(0, $baris->attempts);
        $this->assertNull($baris->last_error);
        $this->assertNull($baris->locked_until);
    }

    // ---------------------------------------------------------------------------------------------------- pengumuman finance (D21)

    public function test_gagal_final_mengosongkan_penanda_finance_supaya_kejadian_baru_diumumkan_lagi(): void
    {
        $pembeli = $this->pembeli();
        [, $baris] = $this->lunasDenganBaris(pembeli: $pembeli, baris: ['finance_notified_at' => now()->subDay()]);
        DB::table('users')->where('id', $pembeli->id)->update(['email' => 'bukan-alamat-email']);

        $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame('gagal', $baris->status);
        $this->assertSame('EMAIL_TIDAK_SAH', $baris->last_error);
        $this->assertNull($baris->finance_notified_at, 'satu kejadian gagal = satu pengumuman: kejadian baru harus diumumkan lagi');
        $this->assertSame([], $this->emailTerkirim);
    }

    public function test_percobaan_keenam_yang_gagal_mengosongkan_penanda_finance(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris(baris: ['attempts' => 5, 'finance_notified_at' => now()->subDay()]);
        $this->fmsPdfOverride[$trx->id] = self::skenario404();

        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame(1, $laporan->failed);
        $this->assertSame('gagal', $baris->status);
        $this->assertSame('FMS_404_BELUM_ADA', $baris->last_error);
        $this->assertNull($baris->finance_notified_at);
        $this->assertEquals(now(), $baris->last_attempt_at, 'klaim mencatat waktu percobaan terakhir');
        $this->assertSame(6, $baris->attempts);
    }

    public function test_sapuan_baris_terputus_mengosongkan_penanda_finance_dan_mengatur_ulang_percobaan(): void
    {
        [, $baris] = $this->lunasDenganBaris(baris: [
            'confirmation_sent_at' => now()->subMinutes(10), 'locked_until' => now()->subMinutes(5), 'attempts' => 4, 'finance_notified_at' => now()->subDay(),
        ]);

        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame(1, $laporan->recovered);
        $this->assertSame('KIRIM_TIDAK_PASTI', $baris->last_error);
        $this->assertSame(0, $baris->attempts, 'fase susulan mulai dari nol');
        $this->assertNull($baris->finance_notified_at, 'KIRIM_TIDAK_PASTI adalah kejadian baru: diumumkan ke finance lagi');
        $this->assertSame([], $this->emailTerkirim);
    }

    // ---------------------------------------------------------------------------------------------------- kandidat tidak menyita kuota (D32, D34)

    public function test_outbox_terkirim_tanpa_nomor_tidak_menyita_kuota_baris_siap(): void
    {
        [$tanpaNomor, $barisTanpaNomor] = $this->lunasDenganBaris(pembeli: $this->pembeli('Tanpa Nomor', 'tanpa-nomor@contoh.test'));
        FmsOutbox::where('transaction_id', $tanpaNomor->id)->update(['receipt_number' => null]);
        [, $siap] = $this->lunasDenganBaris(pembeli: $this->pembeli('Siap Kirim', 'siap@contoh.test'));

        $laporan = $this->jalankan(limit: 1);

        $this->assertSame(1, $laporan->sentCombined, 'kuota satu baris dipakai baris yang siap, bukan yang belum punya nomor kwitansi');
        $this->assertSame('terkirim', $this->segar($siap)->status);
        $this->assertSame(0, $this->segar($barisTanpaNomor)->attempts, 'baris tanpa nomor tidak disentuh');
    }

    public function test_baris_konfirmasi_yang_menunggu_outbox_tidak_menyita_kuota_baris_siap(): void
    {
        [$menungguOutbox, $barisMenunggu] = $this->lunasDenganBaris(
            kirimOutbox: false,
            pembeli: $this->pembeli('Menunggu Outbox', 'menunggu-outbox@contoh.test'),
            baris: ['status' => 'konfirmasi_terkirim', 'confirmation_sent_at' => now()],
        );
        $this->maju(FmsReceiptEmailSender::DEFAULT_WAIT_SECONDS + 100);
        [, $siap] = $this->lunasDenganBaris(pembeli: $this->pembeli('Siap Kirim', 'siap2@contoh.test'));
        // lunasDenganBaris() mengirim SEMUA outbox yang menunggu: kembalikan outbox baris pertama ke keadaan "belum terkirim".
        FmsOutbox::where('transaction_id', $menungguOutbox->id)->update(['status' => 'menunggu', 'receipt_number' => null, 'sent_at' => null]);

        $laporan = $this->jalankan(limit: 1);

        $this->assertSame(1, $laporan->sentCombined, 'konfirmasi yang menunggu outbox bukan kandidat walau umurnya sudah lewat tenggat');
        $this->assertSame('terkirim', $this->segar($siap)->status);
        $this->assertSame(0, $this->segar($barisMenunggu)->attempts);
        $this->assertSame(0, $laporan->released);
    }

    // ---------------------------------------------------------------------------------------------------- memo CheckoutService (C08)

    public function test_memo_keputusan_jalur_email_dibuang_sesudah_pelunasan(): void
    {
        $service = app(CheckoutService::class);
        $trx = $this->checkoutCourse($this->makeUser('student'), $this->fmsCourse());

        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame(1, FmsReceiptEmail::where('transaction_id', $trx->id)->count(), 'prasyarat: jalur kwitansi dipakai');
        $memo = (new ReflectionProperty(CheckoutService::class, 'jalurKwitansi'))->getValue($service);
        $this->assertSame([], $memo, 'proses panjang (transactions:reconcile) tidak boleh menimbun kunci per transaksi');
    }

    // ---------------------------------------------------------------------------------------------------- email lama pengganti (F10, F11, F16)

    public function test_email_lama_tanpa_daftar_enrollment_tidak_menyapa_enrollment_yang_aksesnya_dicabut(): void
    {
        [$trx] = $this->lunasDenganBaris(kirimOutbox: false);
        $pembeli = User::findOrFail($trx->user_id);
        Enrollment::where('user_id', $trx->user_id)->update(['status' => 'cancelled']);
        FmsOutbox::where('transaction_id', $trx->id)->update(['status' => 'ditutup']);

        $this->jalankan();

        $this->assertSame(1, $this->kiriman($pembeli, PaymentInvoiceNotification::class));
        $this->assertSame(0, $this->kiriman($pembeli, NewEnrollmentNotification::class), 'akses dicabut: "Selamat Bergabung" tidak masuk akal');
    }

    public function test_email_lama_tidak_menyapa_enrollment_lama_yang_tidak_ada_di_daftar_enrollment_ids(): void
    {
        [$trx] = $this->lunasDenganBaris(kirimOutbox: false);
        $pembeli = User::findOrFail($trx->user_id);
        $lama = $this->enroll($pembeli, $this->fmsCourse());
        $baru = Enrollment::where('user_id', $trx->user_id)->where('id', '!=', $lama->id)->firstOrFail();
        FmsReceiptEmail::where('transaction_id', $trx->id)->update(['enrollment_ids' => json_encode([$baru->id])]);
        FmsOutbox::where('transaction_id', $trx->id)->update(['status' => 'ditutup']);

        $this->jalankan();

        $this->assertSame(1, $this->kiriman($pembeli, NewEnrollmentNotification::class), 'hanya enrollment yang dibuat pelunasan ini, bukan enrollment lama pembeli');
    }

    public function test_email_lama_tidak_dikirim_untuk_transaksi_yang_belum_lunas(): void
    {
        $pembeli = $this->makeUser('student');
        $belumLunas = $this->pendingTransaction($pembeli, $this->fmsCourse());
        $baris = FmsReceiptEmail::create(['transaction_id' => $belumLunas->id, 'status' => 'menunggu', 'next_attempt_at' => now()]);
        config(['services.fms_receipt_email.enabled' => false]);

        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->legacyFallback, 'baris dikuras karena sakelar mati');
        $this->assertSame('dilewati', $this->segar($baris)->status);
        $this->assertSame(0, $this->kiriman($pembeli, PaymentInvoiceNotification::class), 'transaksi belum lunas: tidak ada Bukti Pembayaran');
        $this->assertSame(0, $this->kiriman($pembeli, NewEnrollmentNotification::class));
    }
}

/**
 * Toko cache minimal TANPA dukungan kunci (tidak mengimplementasikan LockProvider): meniru driver cache yang tidak dapat membuat kunci.
 */
final class TokoCacheTanpaKunciUji implements Store
{
    /** @var array<string, mixed> */
    private array $isi = [];

    public function get($key): mixed
    {
        return $this->isi[$key] ?? null;
    }

    public function many(array $keys): array
    {
        return array_map(fn ($key) => $this->isi[$key] ?? null, array_combine($keys, $keys));
    }

    public function put($key, $value, $seconds): bool
    {
        $this->isi[$key] = $value;

        return true;
    }

    public function putMany(array $values, $seconds): bool
    {
        $this->isi = array_merge($this->isi, $values);

        return true;
    }

    public function increment($key, $value = 1): int
    {
        return $this->isi[$key] = ((int) ($this->isi[$key] ?? 0)) + $value;
    }

    public function decrement($key, $value = 1): int
    {
        return $this->isi[$key] = ((int) ($this->isi[$key] ?? 0)) - $value;
    }

    public function forever($key, $value): bool
    {
        $this->isi[$key] = $value;

        return true;
    }

    public function forget($key): bool
    {
        unset($this->isi[$key]);

        return true;
    }

    public function flush(): bool
    {
        $this->isi = [];

        return true;
    }

    public function getPrefix(): string
    {
        return '';
    }
}
