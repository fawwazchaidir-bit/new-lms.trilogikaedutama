<?php

namespace Tests\Feature\Fms;

use App\Services\Fms\FmsReceiptEmailBackoff;
use App\Services\Fms\FmsReceiptEmailCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\TestCase;

/**
 * L-8 email (tinjauan TSU-05 dan TSU-07): dua keadaan di sekitar tenggat 15 menit.
 *
 *  - TSU-05: percobaan PDF yang gagal tidak boleh ikut menentukan jeda gagal-kirim email. `attempts` naik dengan klaim; sesudah tiga
 *    percobaan PDF 404, satu gangguan SMTP sesaat tepat di tenggat dulu memakai jeda percobaan ke-4 (2 jam). Kini gagal kirim email
 *    PERTAMA sesudah fase PDF memulai hitungan email dari satu (jeda 1 menit), dan hitungan berlanjut normal sesudahnya.
 *  - TSU-07: endpoint PDF yang lambat membuat tiap baris yang lewat tenggat menunggu timeout 20 detik sendiri (sekitar tiga email
 *    konfirmasi per menit). Kini sesudah satu timeout pada eksekusi itu, baris lain yang SUDAH lewat tenggat langsung mendapat konfirmasi
 *    tanpa lampiran tanpa meminta PDF lagi; baris yang belum lewat tenggat dan baris kwitansi susulan tetap mencoba.
 */
class FmsReceiptEmailFaseKirimDanTimeoutTest extends TestCase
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

    // ---------------------------------------------------------------------------------------------------- TSU-05

    public function test_gangguan_smtp_sesaat_tepat_di_tenggat_menunda_satu_menit_bukan_dua_jam(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $this->fmsPdfOverride[$trx->id] = self::skenario404();
        $tenggat = $baris->created_at->copy()->addSeconds(900);

        // Fase PDF: percobaan di menit 0, 1, dan 6; sesudahnya jadwal dijepit ke tenggat (menit 15).
        $this->jalankan();
        $this->maju(60);
        $this->jalankan();
        $this->maju(300);
        $this->jalankan();
        $baris = $this->segar($baris);
        $this->assertSame(3, $baris->attempts);
        $this->assertSame(FmsReceiptEmailCodes::FMS_NOT_FOUND, $baris->last_error);
        $this->assertEquals($tenggat, $baris->next_attempt_at);

        // Tenggat tiba, PDF masih 404: konfirmasi tanpa lampiran, tetapi SMTP gagal sekali.
        Carbon::setTestNow($tenggat);
        $this->emailGagalSisa = 1;
        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame(1, $laporan->retryScheduled);
        $this->assertSame(FmsReceiptEmailCodes::MAIL_TRANSPORT, $baris->last_error);
        $this->assertSame(1, $baris->attempts, 'hitungan email mulai dari satu, tidak mewarisi tiga percobaan PDF');
        $this->assertEquals(now()->addSeconds(FmsReceiptEmailBackoff::DELAYS[0]), $baris->next_attempt_at, 'satu menit, bukan 2 jam');
        $this->assertNull($baris->confirmation_sent_at, 'penanda dikembalikan');

        // Satu menit kemudian email konfirmasi keluar (satu-satunya).
        $this->maju(60);
        $this->assertSame(1, $this->jalankan()->sentConfirmation);
        $this->assertSame('konfirmasi_terkirim', $this->segar($baris)->status);
        $this->assertCount(1, $this->emailDenganSubjek(''), 'satu email konfirmasi saja');
    }

    public function test_hitungan_email_berlanjut_normal_sesudah_gagal_pertama(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $this->fmsPdfOverride[$trx->id] = self::skenario404();
        $tenggat = $baris->created_at->copy()->addSeconds(900);

        foreach ([0, 60, 300] as $detik) {
            $this->maju($detik);
            $this->jalankan();
        }

        Carbon::setTestNow($tenggat);
        $this->emailGagalSisa = 99;
        $jeda = [];

        for ($i = 1; $i <= 6; $i++) {
            $this->jalankan();
            $baris = $this->segar($baris);
            $this->assertSame($i, $baris->attempts, 'percobaan email ke-'.$i);

            if ($i < 6) {
                $jeda[] = (int) $baris->next_attempt_at->diffInSeconds(now(), true);
                Carbon::setTestNow($baris->next_attempt_at);
            }
        }

        $this->assertSame(FmsReceiptEmailBackoff::DELAYS, $jeda, '1 menit, 5 menit, 30 menit, 2 jam, 12 jam: jadwal baku mulai dari gagal email pertama');
        $this->assertSame('gagal', $baris->status);
        $this->assertSame(6, $this->emailPercobaan, 'enam percobaan email sesudah tenggat, tidak lebih');
    }

    public function test_gabungan_yang_gagal_kirim_sesudah_pdf_gagal_juga_mulai_dari_satu(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        $this->fmsPdfOverride[$trx->id] = self::skenario5xx();

        $this->jalankan();
        $this->maju(60);
        $this->jalankan();
        $this->assertSame(2, $this->segar($baris)->attempts);

        // FMS pulih tepat sebelum tenggat, tetapi SMTP gagal sekali: PDF ada, email gabungan gagal.
        unset($this->fmsPdfOverride[$trx->id]);
        $this->maju(300);
        $this->emailGagalSisa = 1;
        $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame(1, $baris->attempts);
        $this->assertSame(FmsReceiptEmailCodes::MAIL_TRANSPORT, $baris->last_error);
        $this->assertEquals(now()->addSeconds(60), $baris->next_attempt_at);
    }

    // ---------------------------------------------------------------------------------------------------- TSU-07

    public function test_sesudah_satu_timeout_baris_lain_yang_lewat_tenggat_tidak_menunggu_pdf_lagi(): void
    {
        $baris = [];

        for ($i = 0; $i < 4; $i++) {
            [$trx, $baris[$i]] = $this->lunasDenganBaris();
            $this->fmsPdfOverride[$trx->id] = self::skenarioTimeout();
        }

        $this->maju(901);
        $laporan = $this->jalankan();

        $this->assertSame(4, $laporan->sentConfirmation, 'semua baris lewat tenggat mendapat konfirmasi tanpa lampiran dalam satu eksekusi');
        $this->assertFalse($laporan->breakerTripped);
        $this->assertCount(1, $this->fmsGetRequests(), 'hanya baris pertama yang meminta PDF (timeout 20 detik sekali, bukan empat kali)');

        foreach ($baris as $b) {
            $segar = $this->segar($b);
            $this->assertSame('konfirmasi_terkirim', $segar->status);
            $this->assertSame(FmsReceiptEmailCodes::FMS_TIMEOUT, $segar->last_error, 'keterangan mengapa tanpa lampiran');
            $this->assertNull($segar->receipt_sent_at, 'kwitansi menyusul sebagai email terpisah');
        }
    }

    public function test_baris_yang_belum_lewat_tenggat_tetap_mencoba_pdf_walau_ada_timeout_di_eksekusi_itu(): void
    {
        [$trxLama, $lama] = $this->lunasDenganBaris();
        $this->maju(901);
        [$trxBaru, $baru] = $this->lunasDenganBaris();
        $this->fmsPdfOverride[$trxLama->id] = self::skenarioTimeout();
        $this->fmsPdfOverride[$trxBaru->id] = self::skenarioTimeout();

        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->sentConfirmation, 'baris lama: konfirmasi tanpa lampiran');
        $this->assertSame(1, $laporan->retryScheduled, 'baris baru: dijadwalkan ulang');
        $this->assertCount(2, $this->fmsGetRequests(), 'baris baru belum lewat tenggat: tetap meminta PDF (belum ada yang dikorbankan)');
        $this->assertSame('menunggu', $this->segar($baru)->status);
        $this->assertSame(FmsReceiptEmailCodes::FMS_TIMEOUT, $this->segar($baru)->last_error);
        $this->assertSame('konfirmasi_terkirim', $this->segar($lama)->status);
    }

    public function test_pdf_yang_gagal_bukan_timeout_tidak_melewati_pengambilan_pdf_baris_lain(): void
    {
        $baris = [];

        for ($i = 0; $i < 3; $i++) {
            [$trx, $baris[$i]] = $this->lunasDenganBaris();
            $this->fmsPdfOverride[$trx->id] = self::skenario5xx();
        }

        $this->maju(901);
        $laporan = $this->jalankan();

        $this->assertSame(3, $laporan->sentConfirmation);
        $this->assertCount(3, $this->fmsGetRequests(), 'galat 5xx bukan timeout: tiap baris tetap mencoba PDF-nya sendiri (perilaku sebelumnya)');
    }

    public function test_pelompatan_hanya_berlaku_satu_eksekusi_dan_pdf_menyusul_sesudah_endpoint_pulih(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris();
        [$trx2, $baris2] = $this->lunasDenganBaris();
        $this->fmsPdfOverride[$trx->id] = self::skenarioTimeout();
        $this->fmsPdfOverride[$trx2->id] = self::skenarioTimeout();

        $this->maju(901);
        $this->assertSame(2, $this->jalankan()->sentConfirmation);
        $this->assertCount(1, $this->fmsGetRequests());

        // Endpoint pulih: eksekusi berikutnya mengambil PDF kedua baris dan mengirim kwitansi susulan (bukan konfirmasi ulang).
        unset($this->fmsPdfOverride[$trx->id], $this->fmsPdfOverride[$trx2->id]);
        $this->maju(60);
        $laporan = $this->jalankan();

        $this->assertSame(2, $laporan->sentFollowUp);
        $this->assertSame(0, $laporan->sentConfirmation);
        $this->assertSame('terkirim', $this->segar($baris)->status);
        $this->assertSame('terkirim', $this->segar($baris2)->status);
        $this->assertCount(3, $this->fmsGetRequests(), 'satu GET yang timeout, dua GET sukses');
    }

    public function test_kwitansi_susulan_tidak_dilompati_karena_timeout_pada_eksekusi_yang_sama(): void
    {
        // Baris susulan (konfirmasi sudah terkirim) bukan email yang ditunggu pembeli di tenggat: tetap mengikuti jadwal backoff-nya.
        [$trxA, $a] = $this->lunasDenganBaris();
        [$trxB, $b] = $this->lunasDenganBaris(baris: ['status' => 'konfirmasi_terkirim', 'confirmation_sent_at' => now()]);
        $this->maju(901);
        $this->fmsPdfOverride[$trxA->id] = self::skenarioTimeout();
        $this->fmsPdfOverride[$trxB->id] = self::skenarioTimeout();

        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->sentConfirmation);
        $this->assertSame(1, $laporan->retryScheduled, 'baris susulan: gagal PDF dijadwalkan ulang seperti biasa');
        $this->assertCount(2, $this->fmsGetRequests());
        $this->assertSame(FmsReceiptEmailCodes::FMS_TIMEOUT, $this->segar($b)->last_error);
    }
}
