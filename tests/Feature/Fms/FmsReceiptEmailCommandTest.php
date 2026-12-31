<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\User;
use App\Services\Fms\FmsReceiptEmailBackoff;
use App\Services\Fms\FmsReceiptEmailCodes;
use App\Services\Fms\FmsReceiptEmailSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\TestCase;

/**
 * L-8 email (L8-2): perintah fms:send-receipt-email dan kelas kerjanya. Transaksi dilunasi lewat alur NYATA (webhook Midtrans palsu),
 * outbox dikirim ke FMS tiruan oleh pengirim sungguhan, dan email dikirim lewat Mailer SUNGGUHAN dengan transport uji yang merekam pesan MIME
 * (lampiran dari memori ikut teruji). Waktu dibekukan dan dimajukan; tidak ada jaringan. Berjalan di MariaDB dan MySQL 8.
 */
class FmsReceiptEmailCommandTest extends TestCase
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

    private function pembeli(string $nama = 'Pembeli Uji Kwitansi', string $email = 'pembeli-uji@contoh.test'): User
    {
        $pembeli = $this->makeUser('student');
        $pembeli->forceFill(['name' => $nama, 'email' => $email])->save();

        return $pembeli;
    }

    /** @return list<array{nama: string, isi: string}> */
    private function pdfDi(Email $email): array
    {
        return array_map(fn (array $l) => ['nama' => $l['nama'], 'isi' => $l['isi']], $this->lampiranPdf($email));
    }

    /** Isi tabel sebagai array biasa (stdClass dibandingkan menurut identitas objek, bukan nilai). @return list<array<string, mixed>> */
    private function salinTabel(string $tabel): array
    {
        return DB::table($tabel)->orderBy('id')->get()->map(fn ($baris) => (array) $baris)->all();
    }

    private function jumlahJob(): int
    {
        return DB::table('jobs')->count() + DB::table('failed_jobs')->count();
    }

    // ---------------------------------------------------------------------------------------------------- jalan baik

    public function test_pembelian_lunas_sampai_email_gabungan_dengan_pdf_terlampir_dan_tidak_terulang(): void
    {
        $pembeli = $this->pembeli();
        [$trx, $baris] = $this->lunasDenganBaris(pembeli: $pembeli);
        $nomor = $this->outboxKwitansi($trx)->receipt_number;
        $this->assertSame('KW-LMS-2027-000001', $nomor);

        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->sentCombined);
        $this->assertSame(0, $laporan->sentConfirmation + $laporan->sentFollowUp + $laporan->failed + $laporan->retryScheduled);
        $this->assertCount(1, $this->emailTerkirim);

        $email = $this->emailTerkirim[0];
        $this->assertStringStartsWith('Pendaftaran terkonfirmasi – ', (string) $email->getSubject());
        $this->assertSame('pembeli-uji@contoh.test', $email->getTo()[0]->getAddress());
        $this->assertSame([['nama' => 'Kwitansi-KW-LMS-2027-000001.pdf', 'isi' => self::tinyPdf()]], $this->pdfDi($email), 'tepat satu lampiran: PDF dari FMS, byte persis');
        $this->assertSame('application/pdf', $this->lampiranPdf($email)[0]['mime']);
        $this->assertStringContainsString($nomor, (string) $email->getHtmlBody(), 'nomor kwitansi tampil di badan email');

        $baris = $this->segar($baris);
        $this->assertSame('terkirim', $baris->status);
        $this->assertNotNull($baris->confirmation_sent_at);
        $this->assertNotNull($baris->receipt_sent_at);
        $this->assertSame($nomor, $baris->receipt_number);
        $this->assertSame(1, $baris->attempts);
        $this->assertNull($baris->last_error);
        $this->assertNull($baris->locked_until);
        $this->assertNull($baris->next_attempt_at);

        // Satu GET bertanda tangan ke target kwitansi.
        $this->assertCount(1, $this->fmsGetRequests());
        $this->assertSame('produksi', $this->fmsGetRequests()[0]['target']);
        $this->assertSignedGetFor($this->fmsGetRequests()[0]['request'], 'produksi', $trx->id);

        // Tidak terulang pada eksekusi berikutnya (dan sesudah waktu berlalu).
        $this->maju(7200);
        $kedua = $this->jalankan();
        $this->assertFalse($kedua->noteworthy());
        $this->assertCount(1, $this->emailTerkirim);
        $this->assertCount(1, $this->fmsGetRequests());
        $this->assertSame(0, $this->jumlahJob(), 'email sinkron: tidak ada job antrean');
    }

    public function test_menunggu_outbox_belum_terkirim_sebelum_tenggat_tidak_ada_kerja_dan_tidak_ada_permintaan(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris(kirimOutbox: false);

        $this->maju(600);
        $laporan = $this->jalankan();

        $this->assertFalse($laporan->noteworthy());
        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame([], $this->fmsRequests, 'tidak ada permintaan ke FMS');
        $this->assertSame(0, $this->segar($baris)->attempts, 'menunggu outbox bukan percobaan');
        $this->assertSame('menunggu', $this->segar($baris)->status);
    }

    public function test_outbox_menjadi_terkirim_lalu_baris_dikerjakan_pada_eksekusi_berikutnya(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris(kirimOutbox: false);
        $this->jalankan();
        $this->assertCount(0, $this->emailTerkirim);

        $this->maju(60);
        $this->kirimOutbox();
        $this->assertSame('terkirim', $this->outboxKwitansi($trx)->status);
        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->sentCombined);
        $this->assertCount(1, $this->emailTerkirim);
    }

    public function test_hanya_target_kwitansi_dipakai_nomor_staging_tidak_pernah_menjadi_kwitansi_pembeli(): void
    {
        $this->enableReceiptEmail(['staging', 'produksi']);
        [$trx] = $this->lunasDenganBaris();
        $this->assertSame('KW-LMS-2027-000001', $this->outboxKwitansi($trx, 'staging')->receipt_number);
        $this->assertSame('KW-LMS-2027-000002', $this->outboxKwitansi($trx, 'produksi')->receipt_number);

        $this->jalankan();

        $this->assertCount(1, $this->emailTerkirim);
        $this->assertSame('Kwitansi-KW-LMS-2027-000002.pdf', $this->lampiranPdf($this->emailTerkirim[0])[0]['nama'], 'nomor produksi, bukan staging');
        $this->assertSame(['produksi'], array_values(array_unique(array_column($this->fmsGetRequests(), 'target'))));
        $this->assertSame('KW-LMS-2027-000002', $this->segar(FmsReceiptEmail::first())->receipt_number);
    }

    public function test_baris_produksi_belum_terkirim_staging_terkirim_tidak_cukup(): void
    {
        $this->enableReceiptEmail(['staging']);
        $trx = $this->queueSale();
        $this->kirimOutbox();
        $this->assertSame('terkirim', $this->outboxKwitansi($trx, 'staging')->status);

        $this->enableReceiptEmail(['produksi']);
        $this->assertSame('menunggu', $this->outboxKwitansi($trx, 'produksi')->status, 'produksi belum dikirim');
        $baris = $this->barisUntuk($trx);

        $laporan = $this->jalankan();

        $this->assertFalse($laporan->noteworthy());
        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame([], $this->fmsGetRequests(), 'nomor staging tidak dipakai menggantikan produksi');
        $this->assertSame('menunggu', $this->segar($baris)->status);
    }

    public function test_server_staging_lms_memakai_baris_dan_nomor_staging(): void
    {
        $this->siapkanKwitansi(['staging'], ['staging']);
        [$trx] = $this->lunasDenganBaris();

        $this->jalankan();

        $this->assertCount(1, $this->emailTerkirim);
        $this->assertSame('staging', $this->fmsGetRequests()[0]['target']);
        $this->assertSignedGetFor($this->fmsGetRequests()[0]['request'], 'staging', $trx->id);
    }

    public function test_nomor_seri_kontrak_fms_v2_juga_diterima_tanpa_validasi_pola(): void
    {
        $this->seriKwitansi = 'LMS-2027-';
        [$trx] = $this->lunasDenganBaris();

        $this->jalankan();

        $this->assertCount(1, $this->emailTerkirim);
        $this->assertSame('Kwitansi-LMS-2027-000001.pdf', $this->lampiranPdf($this->emailTerkirim[0])[0]['nama']);
    }

    // ---------------------------------------------------------------------------------------------------- PDF 404 dan backoff

    public function test_pdf_404_baris_tetap_menunggu_dengan_backoff_dijepit_tenggat_lalu_satu_konfirmasi_tanpa_email_ganda(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $this->fmsPdfOverride[$trx->id] = self::skenario404();
        $awal = now()->copy();

        // Percobaan 1: gagal, ulang 1 menit.
        $laporan = $this->jalankan();
        $baris = $this->segar($baris);
        $this->assertSame(1, $laporan->retryScheduled);
        $this->assertSame('menunggu', $baris->status);
        $this->assertSame(1, $baris->attempts);
        $this->assertSame('FMS_404_BELUM_ADA', $baris->last_error);
        $this->assertEquals($awal->copy()->addSeconds(60), $baris->next_attempt_at);
        $this->assertNull($baris->confirmation_sent_at);

        // Sebelum jadwal: tidak ada permintaan baru.
        $this->maju(30);
        $this->jalankan();
        $this->assertCount(1, $this->fmsGetRequests());

        // Percobaan 2: ulang 5 menit.
        $this->maju(30);
        $this->jalankan();
        $baris = $this->segar($baris);
        $this->assertSame(2, $baris->attempts);
        $this->assertEquals($awal->copy()->addSeconds(60 + 300), $baris->next_attempt_at);

        // Percobaan 3: backoff 30 menit DIJEPIT ke tenggat (created_at + 900 detik), bukan melompatinya.
        $this->maju(300);
        $this->jalankan();
        $baris = $this->segar($baris);
        $this->assertSame(3, $baris->attempts);
        $this->assertEquals($awal->copy()->addSeconds(900), $baris->next_attempt_at, 'dijepit ke menit ke-15');
        $this->assertSame([], $this->emailTerkirim, 'sampai di sini tidak ada email apa pun');

        // Tenggat: PDF dicoba sekali lagi (masih 404), lalu SATU email konfirmasi tanpa lampiran.
        $this->maju(540);
        $this->assertEquals($awal->copy()->addSeconds(900), now());
        $laporan = $this->jalankan();
        $baris = $this->segar($baris);
        $this->assertSame(1, $laporan->sentConfirmation);
        $this->assertCount(4, $this->fmsGetRequests());
        $this->assertCount(1, $this->emailTerkirim);
        $this->assertSame([], $this->lampiranPdf($this->emailTerkirim[0]), 'tanpa lampiran');
        $this->assertStringContainsString('Kwitansi resmi akan kami kirim dalam email terpisah.', (string) $this->emailTerkirim[0]->getHtmlBody());
        $this->assertSame('konfirmasi_terkirim', $baris->status);
        $this->assertNotNull($baris->confirmation_sent_at);
        $this->assertNull($baris->receipt_sent_at);
        $this->assertSame(0, $baris->attempts, 'fase susulan memulai jadwalnya sendiri');
        $this->assertEquals($awal->copy()->addSeconds(960), $baris->next_attempt_at);
        $this->assertSame('FMS_404_BELUM_ADA', $baris->last_error, 'alasan tanpa lampiran dipertahankan sebagai keterangan');

        // Sesudahnya tidak ada konfirmasi kedua, apa pun yang terjadi; kwitansi susulan terus dicoba dengan jadwal baku, lalu gagal.
        $selisih = [];
        $terakhir = $baris->next_attempt_at->copy();

        for ($i = 0; $i < 12 && $this->segar($baris)->status === 'konfirmasi_terkirim'; $i++) {
            Carbon::setTestNow($this->segar($baris)->next_attempt_at);
            $this->jalankan();
            $sekarang = $this->segar($baris);

            if ($sekarang->next_attempt_at !== null) {
                $selisih[] = (int) $sekarang->next_attempt_at->diffInSeconds(now(), true);
            }
        }

        $this->assertSame(FmsReceiptEmailBackoff::DELAYS[0], $selisih[0]);
        $this->assertSame(array_slice(FmsReceiptEmailBackoff::DELAYS, 0, 4), array_slice($selisih, 0, 4), 'jeda baku 1m, 5m, 30m, 2j');
        $akhir = $this->segar($baris);
        $this->assertSame('gagal', $akhir->status, 'enam percobaan susulan habis');
        $this->assertSame('FMS_404_BELUM_ADA', $akhir->last_error);
        $this->assertCount(1, $this->emailTerkirim, 'tetap SATU email konfirmasi, tanpa email ganda');
        $this->assertNull($akhir->finance_notified_at);
        $this->assertSame(0, $this->jumlahJob());
        $this->assertTrue($terakhir->greaterThan($awal));
    }

    #[DataProvider('pdfBermasalah')]
    public function test_pdf_rusak_terlalu_besar_atau_nomor_beda_tidak_dikirim_dan_kode_galat_tercatat(string $skenario, string $kode): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $this->fmsPdfOverride[$trx->id] = is_callable([self::class, $skenario]) && (new \ReflectionMethod($this, $skenario))->isStatic()
            ? self::$skenario(...)()
            : $this->{$skenario}();

        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame(1, $laporan->retryScheduled, $kode);
        $this->assertSame([], $this->emailTerkirim, 'PDF yang tidak lolos tidak pernah dikirim');
        $this->assertSame('menunggu', $baris->status);
        $this->assertSame($kode, $baris->last_error);
        $this->assertTrue(FmsReceiptEmailCodes::isValid($baris->last_error));
        $this->assertNull($baris->confirmation_sent_at);
        $this->assertNull($baris->receipt_sent_at);
        $this->assertNull($baris->receipt_number);

        // Tenggat terlewati: konfirmasi tanpa lampiran, kode galat tetap sebagai keterangan, PDF yang rusak tetap tidak dikirim.
        $this->maju(900);
        $this->jalankan();
        $this->assertCount(1, $this->emailTerkirim);
        $this->assertSame([], $this->lampiranPdf($this->emailTerkirim[0]));
        $this->assertSame($kode, $this->segar($baris)->last_error);
    }

    public static function pdfBermasalah(): array
    {
        return [
            'nomor beda' => ['skenarioNomorBeda', 'NOMOR_TIDAK_COCOK'],
            'base64 rusak' => ['skenarioBase64Rusak', 'PDF_BASE64_RUSAK'],
            'bukan pdf' => ['skenarioBukanPdf', 'PDF_BUKAN_PDF'],
            'lebih dari 2 MiB' => ['skenarioTerlaluBesar', 'PDF_TERLALU_BESAR'],
            'base64 raksasa' => ['skenarioBase64Raksasa', 'PDF_TERLALU_BESAR'],
            'json rusak' => ['skenarioJsonRusak', 'FMS_RESPONS_TIDAK_SAH'],
            'tanpa bidang' => ['skenarioTanpaBidang', 'FMS_RESPONS_TIDAK_SAH'],
            'fms 503' => ['skenario5xx', 'FMS_5XX'],
            'fms timeout' => ['skenarioTimeout', 'FMS_TIMEOUT'],
            '401 sementara' => ['skenario401Skew', 'FMS_401_SEMENTARA'],
            '401 kredensial' => ['skenario401Auth', 'FMS_401_AUTH'],
            '403 tanpa izin baca' => ['skenario403Izin', 'FMS_403_IZIN'],
        ];
    }

    public function test_outbox_gagal_menunggu_tindakan_admin_sebelum_tenggat_lalu_konfirmasi_tanpa_lampiran(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris(kirimOutbox: false);
        FmsOutbox::where('transaction_id', $trx->id)->update(['status' => 'gagal']);

        $this->maju(600);
        $this->assertFalse($this->jalankan()->noteworthy(), 'gagal = konfigurasi FMS rusak, menunggu "Coba lagi" admin: tidak dilewati dan tidak ada kerja');
        $this->assertSame([], $this->emailTerkirim);

        $this->maju(300);
        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->sentConfirmation, 'pembeli tidak dibiarkan tanpa email: konfirmasi tanpa lampiran di menit ke-15');
        $this->assertSame([], $this->lampiranPdf($this->emailTerkirim[0]));
        $this->assertSame('konfirmasi_terkirim', $this->segar($baris)->status);
        $this->assertSame([], $this->fmsRequests, 'tidak ada permintaan ke FMS');
    }

    public function test_jawaban_403_pada_get_pdf_tidak_menahan_target_outbox_dan_tidak_menulis_outbox(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $this->fmsPdfOverride[$trx->id] = self::skenario403Izin();
        $outboxSebelum = $this->salinTabel('fms_outbox');

        $laporan = $this->jalankan();

        $this->assertSame('FMS_403_IZIN', $this->segar($baris)->last_error);
        $this->assertSame(1, $laporan->retryScheduled);
        $this->assertSame($outboxSebelum, $this->salinTabel('fms_outbox'), 'GET tidak pernah menulis fms_outbox');

        // Pengiriman penjualan berikutnya tetap berjalan: tidak ada penahanan target akibat 403 pada GET.
        $lain = $this->queueSale();
        $this->kirimOutbox();
        $this->assertSame('terkirim', $this->outboxKwitansi($lain)->status);
        $this->assertSame(0, FmsOutbox::where('status', 'gagal')->count());
    }

    // ---------------------------------------------------------------------------------------------------- FMS mati

    public function test_fms_mati_20_menit_konfirmasi_tanpa_lampiran_di_menit_ke_15_lalu_kwitansi_susulan_setelah_fms_hidup(): void
    {
        $this->fmsMode = 'timeout';
        [$trx, $baris] = $this->lunasDenganBaris(kirimOutbox: false);
        $awal = now()->copy();

        // Menit 0 sampai 14: FMS mati, outbox belum terkirim. Tidak ada email dan tidak ada permintaan GET.
        for ($menit = 0; $menit < 15; $menit++) {
            Carbon::setTestNow($awal->copy()->addMinutes($menit));
            $this->kirimOutbox();
            $this->jalankan();
        }

        Carbon::setTestNow($awal->copy()->addSeconds(899));
        $this->jalankan();
        $this->assertSame([], $this->emailTerkirim, 'sebelum menit ke-15 tidak ada email');
        $this->assertSame([], $this->fmsGetRequests());
        $this->assertSame('menunggu', $this->outboxKwitansi($trx)->status, 'outbox belum terkirim: FMS mati');

        // Menit ke-15: email konfirmasi TANPA lampiran (batas tunggu 15 menit).
        Carbon::setTestNow($awal->copy()->addMinutes(15));
        $laporan = $this->jalankan();
        $this->assertSame(1, $laporan->sentConfirmation);
        $this->assertCount(1, $this->emailTerkirim);
        $this->assertSame([], $this->lampiranPdf($this->emailTerkirim[0]));
        $this->assertStringStartsWith('Pendaftaran terkonfirmasi – ', (string) $this->emailTerkirim[0]->getSubject());
        $this->assertSame('konfirmasi_terkirim', $this->segar($baris)->status);

        // Menit 16 sampai 20: FMS masih mati; kwitansi belum ada, email tidak bertambah.
        for ($menit = 16; $menit <= 20; $menit++) {
            Carbon::setTestNow($awal->copy()->addMinutes($menit));
            $this->kirimOutbox();
            $this->jalankan();
        }

        $this->assertCount(1, $this->emailTerkirim);

        // FMS hidup: outbox terkirim (jeda pengirim outbox sendiri dilewati), lalu SATU email kwitansi susulan.
        $this->fmsMode = null;
        Carbon::setTestNow($awal->copy()->addMinutes(21));
        FmsOutbox::where('transaction_id', $trx->id)->update(['next_attempt_at' => null]);
        $this->kirimOutbox();
        $this->assertSame('terkirim', $this->outboxKwitansi($trx)->status);
        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->sentFollowUp);
        $this->assertCount(2, $this->emailTerkirim);
        $susulan = $this->emailTerkirim[1];
        $this->assertStringStartsWith('Kwitansi KW-LMS-2027-000001 – ', (string) $susulan->getSubject());
        $this->assertSame([['nama' => 'Kwitansi-KW-LMS-2027-000001.pdf', 'isi' => self::tinyPdf()]], $this->pdfDi($susulan));
        $baris = $this->segar($baris);
        $this->assertSame('terkirim', $baris->status);
        $this->assertNotNull($baris->confirmation_sent_at);
        $this->assertNotNull($baris->receipt_sent_at);
        $this->assertSame('KW-LMS-2027-000001', $baris->receipt_number);

        // Sesudah itu tidak ada email lagi.
        $this->maju(86400);
        $this->jalankan();
        $this->assertCount(2, $this->emailTerkirim);
        $this->assertSame(0, $this->jumlahJob());
    }

    public function test_fms_pdf_mati_outbox_sudah_terkirim_konfirmasi_menit_ke_15_lalu_susulan_saat_pdf_hidup(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $this->fmsPdfOverride[$trx->id] = self::skenarioTimeout();
        $awal = now()->copy();

        for ($menit = 0; $menit < 15; $menit++) {
            Carbon::setTestNow($awal->copy()->addMinutes($menit));
            $this->jalankan();
        }

        $this->assertSame([], $this->emailTerkirim);

        Carbon::setTestNow($awal->copy()->addMinutes(15));
        $this->jalankan();
        $this->assertCount(1, $this->emailTerkirim);
        $this->assertSame([], $this->lampiranPdf($this->emailTerkirim[0]));
        $this->assertSame('FMS_TIMEOUT', $this->segar($baris)->last_error);

        unset($this->fmsPdfOverride[$trx->id]);
        Carbon::setTestNow($awal->copy()->addMinutes(17));
        $this->jalankan();

        $this->assertCount(2, $this->emailTerkirim);
        $this->assertCount(1, $this->lampiranPdf($this->emailTerkirim[1]));
        $this->assertSame('terkirim', $this->segar($baris)->status);
        $this->assertNull($this->segar($baris)->last_error);
    }

    public function test_konfirmasi_dan_kwitansi_susulan_satu_satu_walau_dijalankan_berulang(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $this->fmsPdfOverride[$trx->id] = self::skenario404();
        $this->maju(900);
        $this->jalankan();
        unset($this->fmsPdfOverride[$trx->id]);
        $this->maju(60);

        for ($i = 0; $i < 5; $i++) {
            $this->jalankan();
            $this->maju(60);
        }

        $this->assertCount(1, $this->emailDenganSubjek('Pendaftaran terkonfirmasi'));
        $this->assertCount(1, $this->emailDenganSubjek('Kwitansi KW-LMS-'));
        $this->assertCount(2, $this->emailTerkirim);
        $this->assertSame('terkirim', $this->segar($baris)->status);
    }

    // ---------------------------------------------------------------------------------------------------- outbox tanpa nomor

    public function test_baris_tanpa_nomor_kwitansi_di_outbox_tidak_diambil_sebelum_tenggat_dan_tanpa_pdf_sesudahnya(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        FmsOutbox::where('transaction_id', $trx->id)->update(['receipt_number' => null]);

        $this->jalankan();
        $this->assertSame([], $this->fmsGetRequests(), 'tidak ada nomor: tidak ada yang dapat dicocokkan, tidak ada GET');
        $this->assertSame(0, $this->segar($baris)->attempts);

        $this->maju(900);
        $this->jalankan();
        $this->assertSame([], $this->fmsGetRequests());
        $this->assertCount(1, $this->emailTerkirim, 'sesudah tenggat pembeli tetap mendapat konfirmasi');
        $this->assertSame([], $this->lampiranPdf($this->emailTerkirim[0]));

        $this->maju(7200);
        $this->jalankan();
        $this->assertSame([], $this->fmsGetRequests(), 'susulan menunggu nomor');
        $this->assertCount(1, $this->emailTerkirim);
        $this->assertSame('konfirmasi_terkirim', $this->segar($baris)->status);
    }

    // ---------------------------------------------------------------------------------------------------- opsi

    #[DataProvider('opsiTidakSah')]
    public function test_opsi_tidak_sah_ditolak_tanpa_menyentuh_data(string $opsi, string $nilai): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $sebelum = $this->segar($baris)->toArray();
        $log = [];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Log\Events\MessageLogged::class, function ($e) use (&$log) {
            $log[] = $e->message.' '.json_encode($e->context);
        });

        $kode = Artisan::call('fms:send-receipt-email', ["--{$opsi}" => $nilai]);

        $this->assertSame(1, $kode, "{$opsi}={$nilai} harus ditolak");
        $this->assertStringContainsString("--{$opsi} harus bilangan bulat", Artisan::output());
        $this->assertSame($sebelum, $this->segar($baris)->toArray(), 'data tidak tersentuh');
        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame([], $this->fmsGetRequests());
        $this->assertNotEmpty(array_filter($log, fn ($l) => str_contains($l, 'fms.receipt_email_invalid_option')), 'dicatat di log aplikasi (cron membuang keluaran)');
    }

    public static function opsiTidakSah(): array
    {
        $kasus = [];

        foreach (['0', '-1', '101', '1000', 'abc', '1.5', ' ', '1e2', '00', '5 '] as $nilai) {
            $kasus["limit '$nilai'"] = ['limit', $nilai];
        }

        foreach (['0', '59', '7201', '99999', 'x', '60.5', '-60', '1', ''] as $nilai) {
            $kasus["detik '$nilai'"] = ['detik', $nilai];
        }

        return $kasus;
    }

    #[DataProvider('opsiSah')]
    public function test_opsi_sah_diterima(array $opsi): void
    {
        $kode = Artisan::call('fms:send-receipt-email', $opsi);

        $this->assertSame(0, $kode);
    }

    public static function opsiSah(): array
    {
        return [
            'limit 1' => [['--limit' => '1']],
            'limit 100' => [['--limit' => '100']],
            'detik 60' => [['--detik' => '60']],
            'detik 7200' => [['--detik' => '7200']],
            'semua' => [['--limit' => '5', '--detik' => '600', '--dry-run' => true]],
            'tanpa opsi' => [[]],
        ];
    }

    public function test_limit_membatasi_baris_yang_dikerjakan_per_eksekusi(): void
    {
        $baris = [];

        foreach (range(1, 3) as $i) {
            [, $b] = $this->lunasDenganBaris(pembeli: $this->pembeli("Pembeli $i", "pembeli-$i@contoh.test"));
            $baris[] = $b;
        }

        $this->assertSame(0, Artisan::call('fms:send-receipt-email', ['--limit' => '2']));
        $this->assertCount(2, $this->emailTerkirim);

        $this->assertSame(0, Artisan::call('fms:send-receipt-email', ['--limit' => '2']));
        $this->assertCount(3, $this->emailTerkirim);
        $this->assertSame(['terkirim', 'terkirim', 'terkirim'], array_map(fn ($b) => $this->segar($b)->status, $baris));
    }

    public function test_opsi_detik_mengubah_batas_tunggu_pdf(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $this->fmsPdfOverride[$trx->id] = self::skenario404();

        $this->maju(120);
        Artisan::call('fms:send-receipt-email', ['--detik' => '120']);

        $this->assertCount(1, $this->emailTerkirim, 'batas tunggu 120 detik sudah terlewati: konfirmasi tanpa lampiran');
        $this->assertSame('konfirmasi_terkirim', $this->segar($baris)->status);
    }

    public function test_keluaran_perintah_hanya_hitungan_dan_tenang_bila_tidak_ada_pekerjaan(): void
    {
        $this->assertSame(0, Artisan::call('fms:send-receipt-email'));
        $this->assertSame('', trim(Artisan::output()), 'eksekusi sehat tanpa pekerjaan tidak mencetak apa pun');

        $pembeli = $this->pembeli('Nama Rahasia Pembeli', 'rahasia-pembeli@contoh.test');
        $this->lunasDenganBaris(pembeli: $pembeli);

        $this->assertSame(0, Artisan::call('fms:send-receipt-email'));
        $keluaran = Artisan::output();
        $this->assertStringContainsString('gabungan 1', $keluaran);

        foreach (['Nama Rahasia', 'rahasia-pembeli', 'KW-LMS', 'example.test', '%PDF', 'JVBER'] as $jarum) {
            $this->assertStringNotContainsString($jarum, $keluaran, 'keluaran tidak memuat data pembeli, nomor, host, atau PDF');
        }
    }

    // ---------------------------------------------------------------------------------------------------- dry-run

    public function test_dry_run_tidak_mengubah_apa_pun_tidak_mengirim_dan_tidak_meminta(): void
    {
        [$trx1] = $this->lunasDenganBaris();
        [$trx2, $siapDilewati] = $this->lunasDenganBaris();
        FmsOutbox::where('transaction_id', $trx2->id)->update(['status' => 'perlu_ditinjau', 'alasan_kode' => 'OVER_LIMIT']);
        [, $terputus] = $this->lunasDenganBaris(baris: ['confirmation_sent_at' => now(), 'locked_until' => now()->subMinute()]);
        $tabelSebelum = [
            $this->salinTabel('fms_receipt_emails'),
            $this->salinTabel('fms_outbox'),
            $this->salinTabel('transactions'),
            $this->salinTabel('enrollments'),
        ];
        $permintaanSebelum = count($this->fmsRequests);

        $kode = Artisan::call('fms:send-receipt-email', ['--dry-run' => true]);
        $keluaran = Artisan::output();

        $this->assertSame(0, $kode);
        $this->assertStringContainsString('[DRY-RUN]', $keluaran);
        $this->assertStringContainsString('Baris aktif: 3', $keluaran);
        $this->assertStringContainsString('Akan dimajukan tanpa kirim ulang (penanda terputus): 1', $keluaran);
        $this->assertStringContainsString('Akan dikeluarkan ke email lama: 1', $keluaran);
        $this->assertStringContainsString('Akan dikerjakan pada eksekusi ini: 1', $keluaran);
        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame($permintaanSebelum, count($this->fmsRequests), 'nol permintaan ke FMS');
        $this->assertSame($tabelSebelum, [
            $this->salinTabel('fms_receipt_emails'),
            $this->salinTabel('fms_outbox'),
            $this->salinTabel('transactions'),
            $this->salinTabel('enrollments'),
        ], 'tidak ada perubahan baris di tabel mana pun');
        $this->assertSame('menunggu', $this->segar($siapDilewati)->status);
        $this->assertNull($this->segar($terputus)->last_error);
        $this->assertSame(0, $this->jumlahJob());
        $this->assertNotNull($trx1);
    }

    public function test_dry_run_tetap_berjalan_walau_kunci_dipegang_proses_lain_karena_hanya_membaca(): void
    {
        $this->lunasDenganBaris();
        $kunci = Cache::lock(FmsReceiptEmailSender::LOCK_KEY, 55);
        $this->assertTrue($kunci->get());

        try {
            $laporan = $this->jalankan(dryRun: true);
        } finally {
            $kunci->release();
        }

        $this->assertFalse($laporan->overlapped);
        $this->assertSame(1, $laporan->wouldWork);
    }

    // ---------------------------------------------------------------------------------------------------- kunci cache

    public function test_tumpang_tindih_kunci_cache_eksekusi_kedua_tidak_mengerjakan_apa_pun(): void
    {
        [, $baris] = $this->lunasDenganBaris();
        $kunci = Cache::lock(FmsReceiptEmailSender::LOCK_KEY, 55);
        $this->assertTrue($kunci->get(), 'eksekusi pertama memegang kunci');

        $laporan = $this->jalankan();

        $this->assertTrue($laporan->overlapped);
        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame([], $this->fmsGetRequests());
        $this->assertSame(0, $this->segar($baris)->attempts);

        $this->assertSame(0, Artisan::call('fms:send-receipt-email'));
        $this->assertStringContainsString('masih berjalan', Artisan::output());

        $kunci->release();
        $this->assertSame(1, $this->jalankan()->sentCombined);
    }

    public function test_kunci_dilepas_sesudah_eksekusi_walau_ada_galat_di_tengah(): void
    {
        $this->lunasDenganBaris();
        $this->emailGagalSisa = 5;

        $this->jalankan();

        $kunci = Cache::lock(FmsReceiptEmailSender::LOCK_KEY, 55);
        $this->assertTrue($kunci->get(), 'kunci sudah dilepas');
        $kunci->release();
    }

    public function test_kunci_kedaluwarsa_sendiri_dalam_55_detik(): void
    {
        $this->assertSame(55, FmsReceiptEmailSender::LOCK_SECONDS);
        $this->assertLessThan(60, FmsReceiptEmailSender::LOCK_SECONDS, 'di bawah selang cron satu menit');
        $this->assertSame(180, FmsReceiptEmailSender::LEASE_SECONDS);
    }

    // ---------------------------------------------------------------------------------------------------- pemutus dan waktu

    public function test_perintah_berhenti_setelah_tiga_kegagalan_transport_beruntun(): void
    {
        $baris = [];

        foreach (range(1, 5) as $i) {
            [, $b] = $this->lunasDenganBaris(pembeli: $this->pembeli("Pembeli $i", "pembeli-$i@contoh.test"));
            $baris[] = $b;
        }

        $this->fmsMode = 503;
        $laporan = $this->jalankan();

        $this->assertTrue($laporan->breakerTripped);
        $this->assertSame(3, $laporan->retryScheduled);
        $this->assertCount(3, $this->fmsGetRequests(), 'tiga permintaan, lalu berhenti');
        $this->assertSame([1, 1, 1, 0, 0], array_map(fn ($b) => $this->segar($b)->attempts, $baris), 'baris lain tidak dibakar percobaannya');
        $this->assertSame([], $this->emailTerkirim);

        // FMS pulih: sisa baris dikerjakan pada eksekusi berikutnya.
        $this->fmsMode = null;
        $this->maju(60);
        $this->jalankan();
        $this->assertCount(5, $this->emailTerkirim);
    }

    public function test_kegagalan_non_transport_tidak_menghitung_pemutus(): void
    {
        foreach (range(1, 4) as $i) {
            [$trx] = $this->lunasDenganBaris(pembeli: $this->pembeli("Pembeli $i", "pembeli-$i@contoh.test"));
            $this->fmsPdfOverride[$trx->id] = self::skenario404();
        }

        $laporan = $this->jalankan();

        $this->assertFalse($laporan->breakerTripped, '404 bukan masalah transport');
        $this->assertSame(4, $laporan->retryScheduled);
        $this->assertCount(4, $this->fmsGetRequests());
    }

    public function test_batas_waktu_eksekusi_menghentikan_pemulaian_baris_baru(): void
    {
        [, $baris] = $this->lunasDenganBaris();

        $laporan = $this->jalankan(anggaranWaktu: 0);

        $this->assertTrue($laporan->timeBudgetReached);
        $this->assertSame(0, $this->segar($baris)->attempts);
        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame(45, FmsReceiptEmailSender::TIME_BUDGET_SECONDS);
        $this->assertSame(3, FmsReceiptEmailSender::BREAKER_THRESHOLD);
    }

    // ---------------------------------------------------------------------------------------------------- tamu dan bundel

    public function test_pembeli_tamu_baru_email_l8_memuat_petunjuk_masuk_dan_tidak_membuat_token_atur_password(): void
    {
        $pembeli = $this->pembeli('Tamu Baru', 'tamu-baru@contoh.test');
        DB::table('users')->where('id', $pembeli->id)->update(['created_via' => 'guest_checkout']);
        [, $baris] = $this->lunasDenganBaris(pembeli: $pembeli);
        $tokenSebelum = DB::table('password_reset_tokens')->count();

        $this->jalankan();

        $this->assertCount(1, $this->emailTerkirim);
        $html = (string) $this->emailTerkirim[0]->getHtmlBody();
        $this->assertStringContainsString('dibuat otomatis', $html, 'kalimat khusus akun checkout tamu');
        $this->assertStringNotContainsString('reset-password', $html, 'tanpa tautan token atur password');
        $this->assertStringNotContainsString('/password/reset/', $html);
        $this->assertSame($tokenSebelum, DB::table('password_reset_tokens')->count(), 'tidak membuat token baru yang menghapus token lama pembeli');
        $this->assertSame('terkirim', $this->segar($baris)->status);
    }

    public function test_pembeli_tamu_yang_membeli_lagi_tidak_dikabari_akun_dibuat_otomatis(): void
    {
        $pembeli = $this->pembeli('Tamu Lama', 'tamu-lama@contoh.test');
        DB::table('users')->where('id', $pembeli->id)->update(['created_via' => 'guest_checkout']);
        $this->lunasDenganBaris(pembeli: $pembeli);
        $this->lunasDenganBaris(pembeli: $pembeli);

        $this->jalankan();

        $this->assertCount(2, $this->emailTerkirim);
        $this->assertStringContainsString('dibuat otomatis', (string) $this->emailTerkirim[0]->getHtmlBody());
        $this->assertStringNotContainsString('dibuat otomatis', (string) $this->emailTerkirim[1]->getHtmlBody(), 'pembelian kedua: bukan akun baru');
    }

    public function test_bundel_satu_email_dengan_semua_kelas_dan_satu_pdf(): void
    {
        $pembeli = $this->pembeli();
        $kursus = [$this->fmsCourse(['title' => 'Kelas Paket Satu']), $this->fmsCourse(['title' => 'Kelas Paket Dua']), $this->fmsCourse(['title' => 'Kelas Paket Tiga'])];
        $paket = $this->fmsBundle($kursus, 450000, 'paket-tiga-kelas');
        $trx = $this->checkoutBundle($pembeli, $paket);
        $this->pay($trx->code, '450000.00')->assertOk();
        $this->kirimOutbox();
        $this->barisUntuk($trx);

        $this->jalankan();

        $this->assertCount(1, $this->emailTerkirim, 'satu transaksi, satu email, walau tiga kelas');
        $email = $this->emailTerkirim[0];
        $html = (string) $email->getHtmlBody();
        $this->assertStringContainsString('Paket Uji', (string) $email->getSubject(), 'subjek memakai judul paket');

        foreach (['Kelas Paket Satu', 'Kelas Paket Dua', 'Kelas Paket Tiga'] as $judul) {
            $this->assertStringContainsString($judul, $html);
        }

        $this->assertCount(1, $this->lampiranPdf($email), 'satu kwitansi FMS per transaksi, jadi satu PDF');
        $this->assertStringContainsString('Rp 450.000', $html, 'nominal dari baris outbox (rupiah bulat)');
        $this->assertCount(1, $this->fmsGetRequests());
    }

    public function test_tanggal_bayar_tampil_wib_dan_tenggat_tidak_bergantung_zona_waktu_uji(): void
    {
        // Instan yang sama (13 Jan 2027 03.00 UTC = 10.00 WIB), dibekukan dalam zona Asia/Jakarta: logika tenggat memakai selisih detik.
        Carbon::setTestNow(Carbon::parse('2027-01-13 10:00:00', 'Asia/Jakarta'));
        [$trx, $baris] = $this->lunasDenganBaris(kirimOutbox: false);
        $this->maju(899);
        $this->jalankan();
        $this->assertSame([], $this->emailTerkirim, 'menit ke-15 belum tiba');

        $this->maju(1);
        $this->jalankan();

        $this->assertCount(1, $this->emailTerkirim);
        $this->assertStringContainsString('13 Januari 2027, 10:00 WIB', (string) $this->emailTerkirim[0]->getHtmlBody());
        $this->assertSame('konfirmasi_terkirim', $this->segar($baris)->status);
        $this->assertNotNull($trx);
    }

    // ---------------------------------------------------------------------------------------------------- data hilang

    public function test_transaksi_hilang_tidak_melempar_dan_tidak_mengirim_apa_pun(): void
    {
        FmsOutbox::create([
            'transaction_id' => 987654, 'target' => 'produksi', 'kind' => 'sale', 'dedupe_key' => 'sale', 'status' => 'terkirim',
            'order_id' => 'TRX-HILANG-1', 'receipt_number' => 'KW-LMS-2027-000900', 'gross_amount' => 150000, 'sent_at' => now(),
        ]);
        $baris = FmsReceiptEmail::create(['transaction_id' => 987654, 'next_attempt_at' => now()]);

        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->skippedSilently);
        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame('dilewati', $this->segar($baris)->status);
        $this->assertSame('TRANSAKSI_HILANG', $this->segar($baris)->last_error);
        $this->assertSame([], $this->fmsGetRequests());
    }

    public function test_transaksi_tidak_lagi_lunas_dilewati_tanpa_email(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        DB::table('transactions')->where('id', $trx->id)->update(['status' => 'pending']);

        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->skippedSilently);
        $this->assertSame('TRANSAKSI_TIDAK_LUNAS', $this->segar($baris)->last_error);
        $this->assertSame('dilewati', $this->segar($baris)->status);
        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame([], $this->fmsGetRequests());
    }

    public function test_pengguna_hilang_dan_email_tidak_sah_menjadi_gagal_dengan_kode_tanpa_melempar(): void
    {
        [$trx1, $baris1] = $this->lunasDenganBaris();
        [$trx2, $baris2] = $this->lunasDenganBaris(pembeli: $this->pembeli('Pembeli Dua', 'pembeli-dua@contoh.test'));

        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        DB::table('users')->where('id', $trx1->user_id)->delete();
        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
        DB::table('users')->where('id', $trx2->user_id)->update(['email' => 'bukan-email']);

        $laporan = $this->jalankan();

        $this->assertSame(2, $laporan->failed);
        $this->assertSame('PENGGUNA_HILANG', $this->segar($baris1)->last_error);
        $this->assertSame('EMAIL_TIDAK_SAH', $this->segar($baris2)->last_error);
        $this->assertSame(['gagal', 'gagal'], [$this->segar($baris1)->status, $this->segar($baris2)->status]);
        $this->assertSame([], $this->emailTerkirim);
    }

    public function test_kursus_hilang_saat_kirim_menjadi_gagal_dengan_kode_dan_akses_tidak_disentuh(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        DB::table('enrollments')->where('user_id', $trx->user_id)->delete();
        $enrollmentSebelum = $this->salinTabel('enrollments');

        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->failed);
        $this->assertSame('KELAS_HILANG', $this->segar($baris)->last_error);
        $this->assertSame('gagal', $this->segar($baris)->status);
        $this->assertSame([], $this->emailTerkirim, 'tidak ada email palsu "Anda resmi terdaftar" tanpa akses');
        $this->assertSame($enrollmentSebelum, $this->salinTabel('enrollments'), 'akses kelas tidak ditunda atau dicabut');
    }

    // ---------------------------------------------------------------------------------------------------- hanya membaca

    public function test_perintah_hanya_menulis_tabel_email_kwitansi_tidak_outbox_transaksi_atau_akses(): void
    {
        [$a] = $this->lunasDenganBaris();
        [$b] = $this->lunasDenganBaris(pembeli: $this->pembeli('Pembeli Dua', 'pembeli-dua@contoh.test'));
        [$c] = $this->lunasDenganBaris(pembeli: $this->pembeli('Pembeli Tiga', 'pembeli-tiga@contoh.test'));
        $this->fmsPdfOverride[$b->id] = self::skenario404();
        FmsOutbox::where('transaction_id', $c->id)->update(['status' => 'perlu_ditinjau', 'alasan_kode' => 'OVER_LIMIT']);

        $snapshot = fn () => [
            $this->salinTabel('fms_outbox'),
            $this->salinTabel('transactions'),
            $this->salinTabel('transaction_codes'),
            $this->salinTabel('enrollments'),
            $this->salinTabel('fms_tindakan_admin'),
            $this->salinTabel('users'),
        ];
        $sebelum = $snapshot();

        $this->jalankan();
        $this->maju(900);
        $this->jalankan();
        $this->maju(7200);
        $this->jalankan();

        $this->assertSame($sebelum, $snapshot(), 'outbox, transaksi (needs_review_at), kode, enrollment, riwayat tindakan, dan pengguna tidak berubah');
        $this->assertNotNull($a);
    }

    public function test_transaksi_lunas_sebelum_sakelar_menyala_tidak_pernah_mendapat_email_massal(): void
    {
        // Dilunasi SAAT sakelar masih mati (planner tidak membuat baris), baru sesudah itu sakelar dinyalakan.
        config(['services.fms_receipt_email.enabled' => false]);
        $this->queueSale();
        $this->queueSale();
        $this->kirimOutbox();
        config(['services.fms_receipt_email.enabled' => true]);

        $laporan = $this->jalankan();
        $this->maju(86400);
        $this->jalankan();

        $this->assertFalse($laporan->noteworthy());
        $this->assertSame(0, FmsReceiptEmail::count(), 'perintah tidak pernah memindai transaksi dan tidak membuat baris');
        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame([], $this->fmsGetRequests());
    }

    public function test_backfill_outbox_tidak_membuat_baris_email_kwitansi(): void
    {
        // Dilunasi saat sakelar mati: tidak ada baris email. Backfill outbox sesudahnya tidak boleh membuatnya (hanya planner saat lunas).
        config(['services.fms_receipt_email.enabled' => false]);
        $this->queueSale();
        $this->queueSale();
        config(['services.fms_receipt_email.enabled' => true]);
        FmsOutbox::query()->delete();
        $this->assertSame(0, FmsReceiptEmail::count());

        $this->assertSame(0, Artisan::call('fms:outbox-backfill', ['--apply' => true]));

        $this->assertGreaterThan(0, FmsOutbox::count(), 'prasyarat: backfill menulis baris outbox');
        $this->assertSame(0, FmsReceiptEmail::count());
    }

    public function test_tabel_belum_ada_perintah_mencetak_petunjuk_migrasi_dan_berhasil(): void
    {
        $migrasi = require base_path('database/migrations/2026_12_31_100000_create_receipt_emails_table.php');

        try {
            $migrasi->down();

            $this->assertSame(0, Artisan::call('fms:send-receipt-email'));
            $this->assertStringContainsString('php artisan migrate', Artisan::output());
            $this->assertTrue($this->jalankan()->tableMissing);
            $this->assertSame([], $this->fmsRequests);
        } finally {
            $migrasi->up();
        }
    }

    public function test_perintah_tidak_terdaftar_di_jadwal_laravel(): void
    {
        $this->assertStringNotContainsString('fms:send-receipt-email', (string) file_get_contents(base_path('routes/console.php')));

        $terjadwal = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($e) => (string) $e->command)->implode("\n");
        $this->assertStringNotContainsString('fms:send-receipt-email', $terjadwal);
    }
}
