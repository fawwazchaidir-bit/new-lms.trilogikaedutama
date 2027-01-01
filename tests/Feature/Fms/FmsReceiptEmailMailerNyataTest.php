<?php

namespace Tests\Feature\Fms;

use App\Models\FmsReceiptEmail;
use App\Models\User;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\PaymentInvoiceNotification;
use App\Services\Fms\FmsReceiptEmailCodes;
use App\Services\Fms\FmsReceiptEmailEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\Feature\Security\PostsWebEnroll;
use Tests\TestCase;

/**
 * L-8 email (tinjauan TSU-04): mailer 'log' (bawaan config/mail.php DAN .env.example) tidak mengirim apa pun dan MENULIS seluruh pesan MIME,
 * termasuk lampiran PDF base64 dan alamat pembeli, ke storage/logs/laravel.log, sementara baris ditandai `terkirim`. Server staging yang
 * disalin dari .env.example akan melanggar aturan "PDF tidak pernah ke log" dan pembeli tidak menerima apa pun. Kini 'log', 'array', dan
 * gabungan (failover atau roundrobin) yang memuatnya adalah masalah global MAILER_TIDAK_NYATA: pembeli mendapat email lama dan baris yang
 * berjalan dikuras ke jalur lama, tanpa permintaan ke FMS. Lingkungan 'testing' dikecualikan (phpunit.xml memakai MAIL_MAILER=array), jadi tes
 * ini mengganti lingkungan menjadi 'production'.
 */
class FmsReceiptEmailMailerNyataTest extends TestCase
{
    use MembuatBarisEmailKwitansi;
    use PostsWebEnroll;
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

    private function lingkungan(string $nama): void
    {
        $this->app->detectEnvironment(fn () => $nama);
    }

    /** Kanal setiap notifikasi $kelas yang dikirim ke $pengguna, berurutan. @return list<list<string>> */
    private function kanal(User $pengguna, string $kelas): array
    {
        return Notification::sent($pengguna, $kelas)->map(fn ($notifikasi) => $notifikasi->via($pengguna))->values()->all();
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>, 2: bool}> */
    public static function mailer(): array
    {
        return [
            'smtp' => ['smtp', [], true],
            'sendmail' => ['sendmail', [], true],
            'ses' => ['ses', [], true],
            'log' => ['log', [], false],
            'array' => ['array', [], false],
            'failover bawaan config (smtp lalu log)' => ['failover', [], false],
            'roundrobin bawaan config (ses dan postmark)' => ['roundrobin', [], true],
            'failover dua smtp' => ['gabungan', ['mail.mailers.gabungan' => ['transport' => 'failover', 'mailers' => ['smtp', 'sendmail']]], true],
            'roundrobin memuat array' => ['gabungan', ['mail.mailers.gabungan' => ['transport' => 'roundrobin', 'mailers' => ['smtp', 'array']]], false],
            'gabungan kosong' => ['gabungan', ['mail.mailers.gabungan' => ['transport' => 'failover', 'mailers' => []]], false],
            'gabungan memuat mailer tak terdefinisi' => ['gabungan', ['mail.mailers.gabungan' => ['transport' => 'failover', 'mailers' => ['smtp', 'tidak-ada']]], false],
            'gabungan yang memanggil dirinya sendiri' => ['gabungan', ['mail.mailers.gabungan' => ['transport' => 'failover', 'mailers' => ['gabungan']]], false],
            'mailer tidak terdefinisi' => ['tidak-ada', [], false],
            'transport kustom' => ['kustom', ['mail.mailers.kustom' => ['transport' => 'kustom-perusahaan']], true],
        ];
    }

    /** @param  array<string, mixed>  $tambahan */
    #[DataProvider('mailer')]
    public function test_hanya_mailer_yang_benar_benar_mengirim_dianggap_nyata(string $nama, array $tambahan, bool $nyata): void
    {
        $this->lingkungan('production');
        config(['mail.default' => $nama] + $tambahan);

        $this->assertSame($nyata, FmsReceiptEmailEligibility::mailerIsReal());
        $this->assertSame($nyata ? null : FmsReceiptEmailCodes::WHY_MAILER_NOT_REAL, FmsReceiptEmailEligibility::globalProblem());
    }

    public function test_lingkungan_testing_dikecualikan_karena_phpunit_memakai_mailer_array(): void
    {
        $this->assertTrue($this->app->environment('testing'));
        config(['mail.default' => 'log']);
        $this->assertTrue(FmsReceiptEmailEligibility::mailerIsReal());
        $this->assertNull(FmsReceiptEmailEligibility::globalProblem());

        foreach (['local', 'staging', 'production'] as $lingkungan) {
            $this->lingkungan($lingkungan);
            $this->assertFalse(FmsReceiptEmailEligibility::mailerIsReal(), $lingkungan.': log tidak nyata di luar testing');
        }
    }

    public function test_urutan_masalah_global_sakelar_lalu_sync_lalu_mailer_dan_ketiganya_nol_kueri(): void
    {
        $this->lingkungan('production');
        config(['mail.default' => 'log']);
        $kueri = 0;
        DB::listen(function () use (&$kueri) {
            $kueri++;
        });

        config(['services.fms_receipt_email.enabled' => false, 'fms.sync_enabled' => false]);
        $this->assertSame('SAKELAR_MATI', FmsReceiptEmailEligibility::globalProblem());

        config(['services.fms_receipt_email.enabled' => true]);
        $this->assertSame('SYNC_MATI', FmsReceiptEmailEligibility::globalProblem());

        config(['fms.sync_enabled' => true]);
        $this->assertSame('MAILER_TIDAK_NYATA', FmsReceiptEmailEligibility::globalProblem());

        $this->assertSame(0, $kueri, 'pemeriksaan mailer hanya membaca config: tidak menambah kueri pada jalur sakelar mati atau sync mati');

        config(['mail.default' => 'smtp']);
        $this->assertNull(FmsReceiptEmailEligibility::globalProblem());
    }

    public function test_pelunasan_dengan_mailer_log_tetap_mengirim_dua_email_lama_tanpa_baris_dan_mencatat_kodenya(): void
    {
        $this->lingkungan('production');
        config(['mail.default' => 'log']);

        $pembeli = $this->makeUser('student');
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame(0, FmsReceiptEmail::count(), 'tidak ada baris: pembeli diurus jalur lama');
        $this->assertSame([['mail', 'database']], $this->kanal($pembeli, PaymentInvoiceNotification::class));
        $this->assertSame([['mail', 'database']], $this->kanal($pembeli, NewEnrollmentNotification::class));
        $this->assertNotEmpty(array_filter($this->loggedLines, fn (string $baris) => str_contains($baris, 'fms.receipt_email_not_ready') && str_contains($baris, 'MAILER_TIDAK_NYATA')));
    }

    public function test_baris_yang_sudah_berjalan_dikuras_ke_email_lama_tanpa_permintaan_fms_dan_tanpa_email_baru(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $this->lingkungan('production');
        config(['mail.default' => 'log']);
        $permintaan = count($this->fmsRequests);

        $laporan = $this->jalankan();

        $this->assertSame(FmsReceiptEmailCodes::WHY_MAILER_NOT_REAL, $laporan->problem);
        $this->assertSame(1, $laporan->legacyFallback);
        $this->assertSame(0, $laporan->sent(), 'tidak ada email kwitansi baru: PDF tidak pernah diambil apalagi ditulis ke log');
        $this->assertSame($permintaan, count($this->fmsRequests), 'nol permintaan jaringan, termasuk GET PDF');
        $this->assertSame([], $this->fmsGetRequests());
        $this->assertSame('dilewati', $this->segar($baris)->status);
        $this->assertSame('DILEWATI_MAILER_TIDAK_NYATA', $this->segar($baris)->last_error);
        $this->assertTrue(FmsReceiptEmailCodes::isValid($this->segar($baris)->last_error));
        $this->assertSame(1, Notification::sent($trx->user, PaymentInvoiceNotification::class, fn ($n, array $kanal) => $kanal === ['mail'])->count(), 'Bukti Pembayaran lama lewat kanal email saja');
        $this->assertSame(1, Notification::sent($trx->user, NewEnrollmentNotification::class, fn ($n, array $kanal) => $kanal === ['mail'])->count(), 'dan Selamat Bergabung');
        $this->assertSame([], $this->emailTerkirim);
    }

    public function test_mailer_yang_nyata_tidak_mengubah_apa_pun(): void
    {
        $this->lingkungan('production');
        config(['mail.default' => 'smtp']);
        [, $baris] = $this->lunasDenganBaris();

        // Hanya masalah yang tersisa (transport uji tidak terpasang di mailer smtp): perintah melaporkan jalur siap dan mencoba mengirim.
        $laporan = $this->jalankan(dryRun: true);

        $this->assertNull($laporan->problem);
        $this->assertSame(1, $laporan->wouldWork);
        $this->assertSame('menunggu', $this->segar($baris)->status);
    }
}
