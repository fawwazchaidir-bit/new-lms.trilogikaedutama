<?php

namespace Tests\Feature\Fms;

use App\Models\FmsReceiptEmail;
use App\Services\Fms\FmsReceiptEmailCodes;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mime\RawMessage;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\Feature\Fms\Concerns\StreamSmtpSkrip;
use Tests\Feature\Fms\Concerns\TransportUjiL8;
use Tests\TestCase;

/**
 * L-8 email (tinjauan TSU-02): kegagalan SMTP yang AMBIGU tidak boleh mengirim email berulang. Sebelumnya semua galat transport dianggap
 * "belum terkirim": penanda dikembalikan dan baris dijadwalkan ulang, jadi koneksi yang putus sesudah isi pesan diterima server (timeout
 * pemindai lampiran) menghasilkan sampai enam salinan (terukur dengan server SMTP tiruan: tiga pesan lengkap untuk tiga percobaan).
 *
 * Aturannya (FmsReceiptEmailSender::mayHaveBeenAccepted): galat transport yang datang SESUDAH baris akhir data "." ditulis, tanpa balasan
 * 4xx/5xx eksplisit, berarti server MUNGKIN sudah menerima; baris dimajukan tanpa kirim ulang (KIRIM_TIDAK_PASTI), sama seperti proses yang
 * mati di antara penanda dan hasil. Galat sebelum isi pesan dan penolakan eksplisit tetap dijadwalkan ulang (aman: server tidak menerima).
 *
 * Bagian pertama memakai SmtpTransport Symfony SUNGGUHAN dengan aliran berskrip (galat dan log debug dibuat Symfony sendiri), sehingga
 * tes ini juga menjaga asumsi format log debug bila Symfony diperbarui. Bagian kedua memeriksa tiap kelas galat lewat transport tiruan.
 */
class FmsReceiptEmailKirimTidakPastiTest extends TestCase
{
    use MembuatBarisEmailKwitansi;
    use RefreshDatabase;

    /** @var list<StreamSmtpSkrip> aliran yang dibuat tiap kali mailer dibangun ulang (satu per eksekusi perintah). */
    private array $aliran = [];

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

    private const SUKSES = ['220 siap', '250 halo', '250 pengirim ok', '250 penerima ok', '354 kirim data', '250 antre'];

    private const PUTUS_SESUDAH_DATA = ['220 siap', '250 halo', '250 pengirim ok', '250 penerima ok', '354 kirim data'];

    /**
     * Pasang SmtpTransport sungguhan dengan aliran berskrip: eksekusi ke-n memakai skrip ke-n (skrip terakhir dipakai seterusnya).
     *
     * @param  list<string>  ...$skrip
     */
    private function pasangSmtp(array ...$skrip): void
    {
        $this->aliran = [];

        Mail::extend('uji-l8', function () use ($skrip) {
            $stream = new StreamSmtpSkrip($skrip[min(count($this->aliran), count($skrip) - 1)]);
            $this->aliran[] = $stream;

            return new SmtpTransport($stream);
        });

        config(['mail.mailers.uji-l8' => ['transport' => 'uji-l8'], 'mail.default' => 'uji-l8']);
        Mail::forgetMailers();
    }

    /** Satu eksekusi perintah dengan mailer baru (satu proses cron = satu koneksi SMTP). */
    private function jalankanDenganMailerBaru(): \App\Services\Fms\FmsReceiptEmailReport
    {
        Mail::forgetMailers();

        return $this->jalankan();
    }

    /** Berapa kali server menerima pesan LENGKAP (terminator akhir data sampai). */
    private function pesanLengkapDiServer(): int
    {
        return count(array_filter($this->aliran, fn (StreamSmtpSkrip $s) => $s->pesanLengkapTiba()));
    }

    /** Berapa kali server membalas 250 sesudah isi pesan (benar-benar menerima). */
    private function pesanDiterimaServer(): int
    {
        return count(array_filter($this->aliran, fn (StreamSmtpSkrip $s) => $s->serverMenerima()));
    }

    // ---------------------------------------------------------------------------------------------------- SmtpTransport sungguhan

    public function test_koneksi_putus_sesudah_isi_pesan_diterima_tidak_mengirim_ulang_dan_menandai_kirim_tidak_pasti(): void
    {
        [, $baris] = $this->lunasDenganBaris();
        $this->pasangSmtp(self::PUTUS_SESUDAH_DATA);

        $laporan = $this->jalankanDenganMailerBaru();
        $baris = $this->segar($baris);

        $this->assertSame(1, $laporan->recovered, 'dimajukan tanpa kirim ulang');
        $this->assertSame(0, $laporan->retryScheduled);
        $this->assertSame(0, $laporan->sentCombined, 'tidak ada hasil sukses yang dilaporkan: server tidak membalas');
        $this->assertSame('terkirim', $baris->status);
        $this->assertSame(FmsReceiptEmailCodes::MAIL_UNCERTAIN, $baris->last_error);
        $this->assertNotNull($baris->confirmation_sent_at, 'penanda dipertahankan');
        $this->assertNotNull($baris->receipt_sent_at);
        $this->assertNotNull($baris->receipt_number);
        $this->assertSame(0, $baris->attempts);
        $this->assertNull($baris->next_attempt_at);
        $this->assertNull($baris->locked_until);
        $this->assertNull($baris->finance_notified_at, 'siap diumumkan di email ringkasan finance');
        $this->assertSame(1, $this->pesanLengkapDiServer());

        // Eksekusi berikutnya (menit demi menit, lalu berhari-hari) tidak membuka koneksi lagi: tetap SATU pesan di server.
        foreach ([60, 300, 86400] as $detik) {
            $this->maju($detik);
            $this->assertFalse($this->jalankanDenganMailerBaru()->noteworthy());
        }

        $this->assertCount(1, $this->aliran, 'tidak ada koneksi SMTP kedua');
        $this->assertSame(1, $this->pesanLengkapDiServer());
        $this->assertSame('terkirim', $this->segar($baris)->status);
    }

    public function test_perilaku_lama_terbukti_tiga_percobaan_tiga_pesan_lengkap_kini_hanya_satu(): void
    {
        // Pengulangan skenario tinjauan: server menutup koneksi tanpa balasan sesudah membaca isi pesan, tiga eksekusi berturut-turut
        // (jadwal dipercepat). Dulu: baris tetap menunggu, tiga pesan lengkap sampai ke server. Kini: satu.
        [, $baris] = $this->lunasDenganBaris();
        $this->pasangSmtp(self::PUTUS_SESUDAH_DATA);

        for ($i = 1; $i <= 3; $i++) {
            $this->maju(7200);
            $this->jalankanDenganMailerBaru();
        }

        $this->assertSame(1, $this->pesanLengkapDiServer(), 'satu pesan lengkap untuk tiga eksekusi');
        $this->assertSame('terkirim', $this->segar($baris)->status);
        $this->assertSame(FmsReceiptEmailCodes::MAIL_UNCERTAIN, $this->segar($baris)->last_error);
    }

    public function test_putus_sebelum_isi_pesan_dijadwalkan_ulang_dan_hanya_satu_pesan_sampai(): void
    {
        [, $baris] = $this->lunasDenganBaris();
        // Server memutus koneksi saat RCPT TO: isi pesan tidak pernah ditulis (perintah DATA pun belum).
        $this->pasangSmtp(['220 siap', '250 halo', '250 pengirim ok'], self::SUKSES);

        $laporan = $this->jalankanDenganMailerBaru();
        $baris = $this->segar($baris);

        $this->assertSame(1, $laporan->retryScheduled);
        $this->assertSame(0, $laporan->recovered);
        $this->assertSame('menunggu', $baris->status);
        $this->assertSame(FmsReceiptEmailCodes::MAIL_TRANSPORT, $baris->last_error);
        $this->assertNull($baris->confirmation_sent_at, 'penanda dikembalikan: kirim ulang sah');
        $this->assertNull($baris->receipt_sent_at);
        $this->assertFalse($this->aliran[0]->perintahDataDikirim());
        $this->assertSame(0, $this->pesanLengkapDiServer());

        $this->maju(60);
        $this->assertSame(1, $this->jalankanDenganMailerBaru()->sentCombined);
        $this->assertSame('terkirim', $this->segar($baris)->status);
        $this->assertNull($this->segar($baris)->last_error);
        $this->assertSame(1, $this->pesanLengkapDiServer());
        $this->assertCount(2, $this->aliran);
    }

    public function test_penolakan_451_sesudah_data_dijadwalkan_ulang_dan_hanya_satu_pesan_diterima_server(): void
    {
        [, $baris] = $this->lunasDenganBaris();
        // Server membaca isi pesan lalu menolaknya secara eksplisit (451): pesan PASTI tidak diterima, jadi kirim ulang aman.
        $this->pasangSmtp([...array_slice(self::PUTUS_SESUDAH_DATA, 0, 5), '451 4.3.0 coba lagi nanti'], self::SUKSES);

        $laporan = $this->jalankanDenganMailerBaru();
        $baris = $this->segar($baris);

        $this->assertSame(1, $laporan->retryScheduled, 'penolakan eksplisit 451: server pasti tidak menerima');
        $this->assertSame(0, $laporan->recovered);
        $this->assertSame('menunggu', $baris->status);
        $this->assertSame(FmsReceiptEmailCodes::MAIL_TRANSPORT, $baris->last_error);
        $this->assertNull($baris->confirmation_sent_at);
        $this->assertSame(0, $this->pesanDiterimaServer());

        $this->maju(60);
        $this->assertSame(1, $this->jalankanDenganMailerBaru()->sentCombined);
        $this->assertSame('terkirim', $this->segar($baris)->status);
        $this->assertCount(2, $this->aliran);
        $this->assertSame(1, $this->pesanDiterimaServer(), 'hanya satu pesan yang benar-benar diterima server');
    }

    public function test_penolakan_permanen_5xx_sesudah_data_dijadwalkan_ulang_seperti_semula(): void
    {
        [, $baris] = $this->lunasDenganBaris();
        $this->pasangSmtp([...array_slice(self::PUTUS_SESUDAH_DATA, 0, 5), '554 5.7.1 ditolak sebagai spam']);

        $laporan = $this->jalankanDenganMailerBaru();

        $this->assertSame(1, $laporan->retryScheduled);
        $this->assertSame('menunggu', $this->segar($baris)->status);
        $this->assertSame(FmsReceiptEmailCodes::MAIL_TRANSPORT, $this->segar($baris)->last_error);
    }

    public function test_sukses_penuh_tetap_terkirim_dan_mengosongkan_kode_galat(): void
    {
        [, $baris] = $this->lunasDenganBaris();
        $this->pasangSmtp(self::SUKSES);

        $laporan = $this->jalankanDenganMailerBaru();

        $this->assertSame(1, $laporan->sentCombined);
        $this->assertSame(0, $laporan->recovered);
        $this->assertSame('terkirim', $this->segar($baris)->status);
        $this->assertNull($this->segar($baris)->last_error);
        $this->assertSame(1, $this->pesanLengkapDiServer());
    }

    public function test_konfirmasi_tanpa_lampiran_yang_tidak_pasti_tetap_disusul_kwitansi_sebagai_email_terpisah(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $this->fmsPdfOverride[$trx->id] = self::skenario404();
        $this->pasangSmtp(self::PUTUS_SESUDAH_DATA, self::SUKSES);

        // Tenggat 15 menit terlewati dan PDF belum ada: konfirmasi tanpa lampiran; koneksi putus sesudah isi pesan.
        $this->maju(901);
        $laporan = $this->jalankanDenganMailerBaru();
        $baris = $this->segar($baris);

        $this->assertSame(1, $laporan->recovered);
        $this->assertSame('konfirmasi_terkirim', $baris->status);
        $this->assertSame(FmsReceiptEmailCodes::MAIL_UNCERTAIN, $baris->last_error);
        $this->assertNotNull($baris->confirmation_sent_at);
        $this->assertNull($baris->receipt_sent_at);
        $this->assertEquals(now()->addSeconds(60), $baris->next_attempt_at, 'kwitansi susulan tetap dijadwalkan');
        $this->assertStringNotContainsString('application/pdf', $this->aliran[0]->tertulis);

        // PDF akhirnya ada: kwitansi susulan terkirim sebagai email kedua (jenis berbeda, bukan salinan konfirmasi).
        unset($this->fmsPdfOverride[$trx->id]);
        $this->maju(60);
        $this->assertSame(1, $this->jalankanDenganMailerBaru()->sentFollowUp);
        $this->assertSame('terkirim', $this->segar($baris)->status);
        $this->assertNull($this->segar($baris)->last_error);
        $this->assertStringContainsString('application/pdf', $this->aliran[1]->tertulis);
        $this->assertSame(2, $this->pesanLengkapDiServer());
    }

    public function test_kwitansi_susulan_yang_tidak_pasti_menjadi_terkirim_dan_tidak_diulang(): void
    {
        [, $baris] = $this->lunasDenganBaris(baris: ['status' => 'konfirmasi_terkirim', 'confirmation_sent_at' => now()]);
        $this->pasangSmtp(self::PUTUS_SESUDAH_DATA);

        $laporan = $this->jalankanDenganMailerBaru();
        $baris = $this->segar($baris);

        $this->assertSame(1, $laporan->recovered);
        $this->assertSame('terkirim', $baris->status);
        $this->assertSame(FmsReceiptEmailCodes::MAIL_UNCERTAIN, $baris->last_error);
        $this->assertNotNull($baris->receipt_sent_at);

        $this->maju(86400);
        $this->jalankanDenganMailerBaru();
        $this->assertCount(1, $this->aliran);
        $this->assertSame(1, $this->pesanLengkapDiServer());
    }

    public function test_log_dan_kolom_baris_tidak_memuat_alamat_host_atau_isi_debug_smtp(): void
    {
        $log = [];
        Event::listen(MessageLogged::class, function ($e) use (&$log) {
            $log[] = $e->level.' '.$e->message.' '.json_encode($e->context);
        });
        [$trx, $baris] = $this->lunasDenganBaris();
        $this->pasangSmtp(self::PUTUS_SESUDAH_DATA);

        $this->jalankanDenganMailerBaru();

        $semua = implode("\n", $log).json_encode($this->segar($baris)->toArray());
        foreach (['smtp-skrip.example.test', (string) $trx->user->email, 'RCPT TO', 'MAIL FROM', 'closed unexpectedly', 'Connection to'] as $jarum) {
            $this->assertStringNotContainsString($jarum, $semua, $jarum);
        }
        $this->assertStringContainsString('fms.receipt_email_failed', $semua);
        $this->assertStringContainsString(FmsReceiptEmailCodes::MAIL_UNCERTAIN, $semua);
    }

    // ---------------------------------------------------------------------------------------------------- tiap kelas galat

    /** @return array<string, array{0: Closure(): \Throwable, 1: bool}> */
    public static function kelasGalat(): array
    {
        $debug = fn (string ...$baris) => implode('', array_map(fn (string $b) => '[2027-01-13T03:00:00.000000+00:00] '.$b."\n", $baris));
        $sebelumData = ['< 220 siap', '> HELO lms.example.test', '< 250 halo', '> MAIL FROM:<noreply@example.test>', '< 250 ok', '> RCPT TO:<pembeli@contoh.test>'];
        $sesudahData = [...$sebelumData, '< 250 ok', '> DATA', '< 354 kirim data', '> .'];

        $dengan = function (TransportException $e, array $baris) use ($debug): TransportException {
            $e->appendDebug($debug(...$baris));

            return $e;
        };

        return [
            'koneksi ditutup tanpa balasan sesudah data' => [fn () => $dengan(new TransportException('Connection to "smtp.example.test:25" has been closed unexpectedly.'), $sesudahData), true],
            'habis waktu menunggu balasan sesudah data' => [fn () => $dengan(new TransportException('Connection to "smtp.example.test:25" timed out.'), $sesudahData), true],
            'tidak dapat membaca balasan sesudah data' => [fn () => $dengan(new TransportException('Unable to read from connection to "smtp.example.test:25": '), $sesudahData), true],
            'balasan kosong sesudah data (soket sudah tertutup)' => [fn () => $dengan(new UnexpectedResponseException('Expected response code "250" but got empty code.', 0), $sesudahData), true],
            'kode 2xx selain 250 sesudah data' => [fn () => $dengan(new UnexpectedResponseException('Expected response code "250" but got code "252", with message "252 ok".', 252), $sesudahData), true],
            'ditolak 451 sesudah data' => [fn () => $dengan(new UnexpectedResponseException('Expected response code "250" but got code "451", with message "451 nanti".', 451), $sesudahData), false],
            'ditolak 554 sesudah data' => [fn () => $dengan(new UnexpectedResponseException('Expected response code "250" but got code "554", with message "554 spam".', 554), $sesudahData), false],
            'koneksi putus saat RCPT TO' => [fn () => $dengan(new TransportException('Connection to "smtp.example.test:25" has been closed unexpectedly.'), $sebelumData), false],
            'DATA ditolak' => [fn () => $dengan(new UnexpectedResponseException('Expected response code "354" but got code "554", with message "554 no".', 554), [...$sebelumData, '< 250 ok', '> DATA', '< 554 no']), false],
            'gagal menulis sebelum terminator' => [fn () => $dengan(new TransportException('Unable to write bytes on the wire.'), [...$sebelumData, '< 250 ok', '> DATA', '< 354 kirim data']), false],
            'tanpa log debug sama sekali' => [fn () => new TransportException('Connection could not be established with host "smtp.example.test:25": gagal'), false],
            'galat non-transport (render atau alamat)' => [fn () => new \RuntimeException('galat render'), false],
        ];
    }

    /** Transport tiruan yang melempar galat pada percobaan pertama dan menerima pada percobaan berikutnya. */
    private function pasangGalatSekali(Closure $galat): void
    {
        $percobaan = 0;
        $this->emailTerkirim = [];
        $this->emailPercobaan = 0;

        Mail::extend('uji-l8', fn () => new TransportUjiL8(function (RawMessage $message, ?Envelope $envelope) use (&$percobaan, $galat) {
            $this->emailPercobaan++;

            if ($percobaan++ === 0) {
                throw $galat();
            }

            $this->emailTerkirim[] = $message;

            return new SentMessage($message, $envelope ?? Envelope::create($message));
        }));

        config(['mail.mailers.uji-l8' => ['transport' => 'uji-l8'], 'mail.default' => 'uji-l8']);
        Mail::forgetMailers();
    }

    #[DataProvider('kelasGalat')]
    public function test_klasifikasi_galat_menentukan_kirim_ulang_atau_kirim_tidak_pasti(Closure $galat, bool $tidakPasti): void
    {
        [, $baris] = $this->lunasDenganBaris();
        $this->pasangGalatSekali($galat);

        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        if ($tidakPasti) {
            $this->assertSame(1, $laporan->recovered);
            $this->assertSame(0, $laporan->retryScheduled);
            $this->assertSame('terkirim', $baris->status);
            $this->assertSame(FmsReceiptEmailCodes::MAIL_UNCERTAIN, $baris->last_error);
            $this->assertNotNull($baris->receipt_sent_at);

            $this->maju(7200);
            $this->jalankan();
            $this->assertSame(1, $this->emailPercobaan, 'tidak pernah dikirim ulang');
            $this->assertSame([], $this->emailTerkirim);

            return;
        }

        $this->assertSame(1, $laporan->retryScheduled);
        $this->assertSame(0, $laporan->recovered);
        $this->assertSame('menunggu', $baris->status);
        $this->assertContains($baris->last_error, [FmsReceiptEmailCodes::MAIL_TRANSPORT, FmsReceiptEmailCodes::MAIL_ERROR]);
        $this->assertNull($baris->confirmation_sent_at, 'penanda dikembalikan');
        $this->assertNull($baris->receipt_sent_at);

        $this->maju(60);
        $this->assertSame(1, $this->jalankan()->sentCombined);
        $this->assertSame(2, $this->emailPercobaan);
        $this->assertCount(1, $this->emailTerkirim);
    }

    public function test_hasil_tidak_pasti_hanya_berlaku_bila_sewa_masih_milik_proses_ini(): void
    {
        // Proses lain mengambil alih baris di tengah kirim: hasil proses ini tidak menimpa keadaannya (sapuan pemulihan yang memutuskan).
        [, $baris] = $this->lunasDenganBaris();
        $this->emailHook = null;
        $galat = self::kelasGalat()['koneksi ditutup tanpa balasan sesudah data'][0];
        $this->pasangGalatSekali(function () use ($baris, $galat) {
            // Sewa diganti sebelum galat sampai ke pengirim.
            FmsReceiptEmail::query()->whereKey($baris->id)->update(['locked_until' => now()->addMinutes(10), 'attempts' => 7]);

            return $galat();
        });

        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame(0, $laporan->recovered, 'tidak menimpa: sewa sudah bukan milik proses ini');
        $this->assertSame(7, $baris->attempts);
        $this->assertSame('menunggu', $baris->status);
        $this->assertNull($baris->last_error);
    }
}
