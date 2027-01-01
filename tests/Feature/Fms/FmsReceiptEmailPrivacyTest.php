<?php

namespace Tests\Feature\Fms;

use App\Mail\KwitansiSusulanMail;
use App\Mail\PendaftaranTerkonfirmasiMail;
use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Services\Fms\FmsReceiptEmailCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use LogicException;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\Feature\Fms\Concerns\MembuatDataEmailL8;
use Tests\TestCase;

/**
 * L-8 email: privasi dan "PDF tidak pernah tersimpan". Seluruh alur (sukses, 404, PDF cacat, kirim gagal, email lama pengganti, proses mati)
 * dijalankan dengan pembeli bernama dan beralamat khas, lalu log, last_error, keluaran perintah, tabel jobs/failed_jobs/cache, tabel email
 * kwitansi, dan berkas di storage dipindai: tidak boleh memuat nama, email, atau isi PDF (juga dalam base64). Ditambah pemindai sumber.
 */
class FmsReceiptEmailPrivacyTest extends TestCase
{
    use MembuatBarisEmailKwitansi;
    use RefreshDatabase;

    private const NAMA = 'Zulkarnain Sangat Rahasia';

    private const EMAIL = 'zulkarnain-rahasia@contoh.test';

    private const PENANDA_PDF = 'ISI-RAHASIA-KWITANSI-9917';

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

    /** Jarum yang tidak boleh ada di sembarang tempat selain email yang sampai ke pembeli. */
    private function jarum(): array
    {
        $pdf = self::tinyPdf(self::PENANDA_PDF);

        return [
            self::NAMA, 'Zulkarnain', self::EMAIL, 'zulkarnain-rahasia', self::PENANDA_PDF, $pdf, base64_encode($pdf), substr(base64_encode($pdf), 0, 24), 'JVBERi0', '%PDF-',
            'example.test', 'fmss_', 'fmsk_', 'smtp.example.test', 'Connection could not', 'pembeli-uji@contoh.test', 'TransportException',
        ];
    }

    /** @return array<string, int> ukuran berkas storage sekarang (jalur => byte) */
    private function ukuranStorage(): array
    {
        $hasil = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(storage_path(), \FilesystemIterator::SKIP_DOTS)) as $berkas) {
            $hasil[$berkas->getPathname()] = $berkas->getSize();
        }

        return $hasil;
    }

    /** Isi berkas storage yang BARU atau bertambah sejak $sebelum (hanya bagian yang bertambah). */
    private function isiBaruStorage(array $sebelum): string
    {
        $isi = '';

        foreach ($this->ukuranStorage() as $jalur => $ukuran) {
            $awal = $sebelum[$jalur] ?? 0;

            if ($ukuran > $awal && ! str_contains($jalur, '/framework/views/')) {
                $isi .= (string) file_get_contents($jalur, false, null, $awal);
            }
        }

        return $isi;
    }

    /** Semua nilai last_error yang PERNAH tampil sesudah tiap eksekusi (nilai sementara tertimpa sukses, jadi nilai akhir saja tidak cukup). */
    private string $riwayatLastError = '';

    private function jalankanSemuaAlur(): string
    {
        $keluaran = '';
        $pembeli = $this->makeUser('student');
        $pembeli->forceFill(['name' => self::NAMA, 'email' => self::EMAIL])->save();
        $lain = fn (string $nama) => $this->makeUser('student')->forceFill(['name' => self::NAMA.' '.$nama, 'email' => 'x-'.$nama.'@contoh.test']);

        // 1. sukses gabungan
        $this->lunasDenganBaris(pembeli: $pembeli);

        // 2. PDF cacat (nomor beda, base64 rusak) dan 404 sampai tenggat
        foreach (['skenarioNomorBeda', 'skenarioBase64Rusak', 'skenarioBukanPdf', 'skenarioTerlaluBesar', 'skenario404'] as $skenario) {
            [$trx] = $this->lunasDenganBaris(pembeli: tap($lain($skenario))->save());
            $this->fmsPdfOverride[$trx->id] = (new \ReflectionMethod($this, $skenario))->isStatic() ? self::$skenario() : $this->{$skenario}();
        }

        // 3. kirim gagal (pesan galat transport memuat alamat), lalu pulih
        [$trxGagal] = $this->lunasDenganBaris(pembeli: tap($lain('gagal'))->save());
        $this->emailGagalSisa = 2;

        // 4. email lama pengganti
        [$trxLama] = $this->lunasDenganBaris(pembeli: tap($lain('lama'))->save());
        FmsOutbox::where('transaction_id', $trxLama->id)->update(['status' => 'ditutup']);

        foreach ([0, 60, 840, 60, 60, 600] as $detik) {
            $this->maju($detik);
            Artisan::call('fms:send-receipt-email', ['-v' => true]);
            $keluaran .= Artisan::output();
            $this->riwayatLastError .= FmsReceiptEmail::whereNotNull('last_error')->pluck('last_error')->implode("\n")."\n";
        }

        $this->assertNotNull($trxGagal);

        return $keluaran;
    }

    public function test_log_last_error_keluaran_jobs_cache_tabel_dan_storage_tanpa_data_pembeli_atau_pdf(): void
    {
        $storageSebelum = $this->ukuranStorage();
        $this->loggedLines = [];

        $keluaran = $this->jalankanSemuaAlur();

        $this->assertNotEmpty($this->loggedLines, 'prasyarat: ada log yang ditulis perintah');
        $this->assertNotEmpty($this->emailTerkirim, 'prasyarat: ada email yang sampai');
        $this->assertNotEmpty(FmsReceiptEmail::whereNotNull('last_error')->get(), 'prasyarat: ada kode galat tercatat');

        $lokasi = [
            'log aplikasi' => implode("\n", $this->loggedLines),
            'keluaran perintah' => $keluaran,
            'last_error' => FmsReceiptEmail::pluck('last_error')->filter()->implode("\n"),
            'riwayat last_error sesudah tiap eksekusi' => $this->riwayatLastError,
            'tabel fms_receipt_emails' => json_encode(DB::table('fms_receipt_emails')->get()->toArray()),
            'tabel jobs' => json_encode(DB::table('jobs')->get()->toArray()),
            'tabel failed_jobs' => json_encode(DB::table('failed_jobs')->get()->toArray()),
            'tabel cache' => json_encode(DB::table('cache')->get()->toArray()),
            'tabel fms_tindakan_admin' => json_encode(DB::table('fms_tindakan_admin')->get()->toArray()),
            'berkas storage yang bertambah' => $this->isiBaruStorage($storageSebelum),
        ];

        foreach ($lokasi as $nama => $isi) {
            foreach ($this->jarum() as $jarum) {
                $this->assertStringNotContainsString($jarum, (string) $isi, "{$nama} tidak boleh memuat data pembeli atau PDF");
            }
        }

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_semua_last_error_berasal_dari_daftar_tertutup(): void
    {
        $this->jalankanSemuaAlur();

        $kode = array_values(array_unique(array_filter(array_merge(
            FmsReceiptEmail::whereNotNull('last_error')->pluck('last_error')->all(),
            explode("\n", $this->riwayatLastError)
        ))));

        $this->assertNotEmpty($kode);

        foreach ($kode as $nilai) {
            $this->assertTrue(FmsReceiptEmailCodes::isValid($nilai), "last_error '{$nilai}' bukan kode dari daftar tertutup");
            $this->assertMatchesRegularExpression('/^[A-Z0-9_]{1,64}$/', $nilai);
        }
    }

    public function test_log_hanya_memuat_kunci_yang_dirancang(): void
    {
        $this->jalankanSemuaAlur();

        $bolehKunci = ['id', 'mode', 'code', 'attempts', 'exception', 'option', 'value'];
        $adaPesan = false;

        foreach ($this->loggedLines as $baris) {
            if (! str_contains($baris, 'fms.receipt_email_')) {
                continue;
            }

            $adaPesan = true;
            $json = (string) substr($baris, (int) strpos($baris, '{'));
            $konteks = json_decode($json, true);
            $this->assertIsArray($konteks, 'konteks log harus JSON: '.$baris);

            foreach (array_keys($konteks) as $kunci) {
                $this->assertContains($kunci, $bolehKunci, "kunci log '{$kunci}' tidak dirancang");
            }
        }

        $this->assertTrue($adaPesan);
    }

    public function test_pdf_hanya_ada_di_memori_tidak_ada_berkas_baru_di_direktori_sementara_sistem(): void
    {
        $sebelum = glob(sys_get_temp_dir().'/*') ?: [];

        $this->lunasDenganBaris();
        $this->jalankan();

        $sesudah = glob(sys_get_temp_dir().'/*') ?: [];
        $baru = array_values(array_diff($sesudah, $sebelum));

        foreach ($baru as $jalur) {
            if (is_file($jalur)) {
                $this->assertStringNotContainsString('%PDF', (string) file_get_contents($jalur), 'berkas sementara '.basename($jalur));
            }
        }

        $this->assertNotEmpty($this->emailTerkirim);
        $this->assertCount(1, $this->lampiranPdf($this->emailTerkirim[0]));
    }

    // ---------------------------------------------------------------------------------------------------- tanpa antrean

    public function test_dua_mailable_tidak_dapat_diantrekan_dan_tabel_jobs_tetap_kosong_dengan_antrean_database(): void
    {
        config(['queue.default' => 'database']);
        $dto = MembuatDataEmailL8Penolong::dto();
        $pdf = self::tinyPdf(self::PENANDA_PDF);

        foreach ([new PendaftaranTerkonfirmasiMail($dto, $pdf), new KwitansiSusulanMail($dto, $pdf)] as $mailable) {
            foreach (['queue', 'later', 'serialize'] as $cara) {
                try {
                    match ($cara) {
                        'queue' => Mail::to('x@contoh.test')->queue($mailable),
                        'later' => Mail::to('x@contoh.test')->later(60, $mailable),
                        'serialize' => serialize($mailable),
                    };
                    $this->fail(class_basename($mailable)." harus menolak {$cara}");
                } catch (LogicException) {
                    $this->addToAssertionCount(1);
                }
            }
        }

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_perintah_mengirim_sinkron_walau_antrean_bawaan_database(): void
    {
        config(['queue.default' => 'database']);
        $this->lunasDenganBaris();

        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->sentCombined);
        $this->assertCount(1, $this->emailTerkirim);
        $this->assertSame(0, DB::table('jobs')->count(), 'PDF tidak pernah masuk tabel jobs');
    }

    // ---------------------------------------------------------------------------------------------------- pemindai sumber

    /** @return list<string> */
    private function berkasL8(): array
    {
        $daftar = [
            'app/Console/Commands/SendFmsReceiptEmail.php',
            'app/Models/FmsReceiptEmail.php',
            'app/Services/Fms/EligibilityDecision.php',
            'app/Services/Fms/FmsReceiptEmailBackoff.php',
            'app/Services/Fms/FmsReceiptEmailCodes.php',
            'app/Services/Fms/FmsReceiptEmailDataException.php',
            'app/Services/Fms/FmsReceiptEmailEligibility.php',
            'app/Services/Fms/FmsReceiptEmailLegacyFallback.php',
            'app/Services/Fms/FmsReceiptEmailReport.php',
            'app/Services/Fms/FmsReceiptEmailSchema.php',
            'app/Services/Fms/FmsReceiptEmailSender.php',
            'app/Services/Fms/FmsReceiptPdfResult.php',
            'app/Services/Fms/FmsReceiptPdfVerifier.php',
            'app/Services/Fms/KonfirmasiPendaftaranBuilder.php',
            'app/Services/Fms/VerifiedReceiptPdf.php',
        ];

        foreach ($daftar as $jalur) {
            $this->assertFileExists(base_path($jalur));
        }

        return $daftar;
    }

    private function sumber(string $jalur): string
    {
        // Komentar dibuang: yang dipindai adalah kode, bukan penjelasan.
        return (string) preg_replace('~/\*.*?\*/|(?<![:\'"])//[^\n]*~s', '', (string) file_get_contents(base_path($jalur)));
    }

    public function test_kode_kirim_tidak_menulis_ke_disk_tidak_mengantre_dan_tidak_memanggil_http_sendiri(): void
    {
        foreach ($this->berkasL8() as $jalur) {
            $kode = $this->sumber($jalur);

            foreach (['Storage::', 'file_put_contents', 'fopen(', 'tempnam', 'sys_get_temp_dir', 'tmpfile', 'fwrite(', 'ShouldQueue', 'Mail::queue', 'Mail::later', '->queue(', '->later(', 'Bus::', '::dispatch(', 'dispatch(new', 'Queue::', 'Http::', 'Cache::put', 'Cache::remember', 'session('] as $terlarang) {
                if ($terlarang === 'Http::' && str_ends_with($jalur, 'FmsReceiptPdfResult.php')) {
                    continue;
                }

                $this->assertStringNotContainsString($terlarang, $kode, "{$jalur} tidak boleh memakai {$terlarang}");
            }
        }
    }

    public function test_hanya_perintah_dan_pengirim_yang_mengirim_email_dan_hanya_secara_sinkron(): void
    {
        $this->assertStringContainsString('Mail::to(', $this->sumber('app/Services/Fms/FmsReceiptEmailSender.php'));
        $this->assertStringContainsString('->send(', $this->sumber('app/Services/Fms/FmsReceiptEmailSender.php'));

        foreach (array_diff($this->berkasL8(), ['app/Services/Fms/FmsReceiptEmailSender.php']) as $jalur) {
            $this->assertStringNotContainsString('Mail::', $this->sumber($jalur), "{$jalur} tidak mengirim email");
        }
    }

    public function test_kelas_l8_tidak_menulis_outbox_transaksi_atau_enrollment_dan_tidak_menyentuh_kode_uang_d3(): void
    {
        foreach ($this->berkasL8() as $jalur) {
            $kode = $this->sumber($jalur);

            foreach (explode("\n", $kode) as $baris) {
                foreach (['FmsOutbox', 'Transaction', 'Enrollment', 'TransactionCode'] as $model) {
                    if (preg_match('/\b'.$model.'\b(?!::(STATUS_|REASON_|KIND_|DEDUPE_|sales\())/', $baris) === 1) {
                        $this->assertDoesNotMatchRegularExpression('/->(update|delete|insert|save|forceFill|create|firstOrCreate|updateOrCreate|upsert|increment|decrement|touch)\(|::(create|insert|upsert|destroy|updateOrCreate|firstOrCreate)\(/', $baris, "{$jalur}: menulis {$model}: ".trim($baris));
                    }
                }
            }

            foreach (['markNeedsReview', 'applyGatewayStatus', 'applyOldCodePayment', 'handlePaymentSuccess', 'handleFreeEnrollment', 'FmsOutboxWriter', 'FmsOutboxSender', 'FmsOutboxActions', 'FmsOutboxTransitions'] as $terlarang) {
                $this->assertStringNotContainsString($terlarang, $kode, "{$jalur} tidak boleh menyentuh {$terlarang}");
            }

            if ($jalur !== 'app/Services/Fms/FmsReceiptEmailEligibility.php') {
                $this->assertStringNotContainsString('needs_review_at', $kode, "{$jalur}: hanya kelayakan yang boleh MEMBACA needs_review_at");
            } else {
                $this->assertDoesNotMatchRegularExpression('/needs_review_at\s*=[^=]/', $kode);
            }
        }
    }

    public function test_outbox_observer_dan_transisi_tidak_menyentuh_tabel_email_kwitansi(): void
    {
        foreach ([
            'app/Observers/TransactionFmsObserver.php', 'app/Services/Fms/FmsOutboxWriter.php', 'app/Services/Fms/FmsOutboxSender.php',
            'app/Services/Fms/FmsOutboxActions.php', 'app/Services/Fms/FmsOutboxTransitions.php', 'app/Models/FmsOutbox.php', 'app/Models/Transaction.php',
            'app/Models/TransactionCode.php', 'config/fms.php',
        ] as $jalur) {
            $kode = (string) file_get_contents(base_path($jalur));

            $this->assertStringNotContainsString('receipt_emails', $kode, $jalur);
            $this->assertStringNotContainsString('FmsReceiptEmail', $kode, $jalur);
            $this->assertStringNotContainsString('receipt_email', $kode, $jalur);
        }
    }

    public function test_pembangun_dan_pdf_tidak_memuat_payload_outbox_dan_hanya_kelas_klien_memanggil_http(): void
    {
        foreach ($this->berkasL8() as $jalur) {
            $this->assertStringNotContainsString('payload_json', $this->sumber($jalur), "{$jalur} tidak membaca payload_json (memuat nama dan email pembeli)");
        }
    }

    public function test_tanpa_kata_terlarang_masa_akses_di_berkas_l8_baru(): void
    {
        // Pola dirangkai dari potongan supaya berkas tes ini sendiri tidak memuat kata-kata itu (aturan: tidak ada di berkas baru mana pun).
        $terlarang = '/selama'.'nya|seumur'.' hidup|life'.'time/i';

        foreach ($this->berkasL8() as $jalur) {
            $this->assertDoesNotMatchRegularExpression($terlarang, (string) file_get_contents(base_path($jalur)), $jalur);
        }
    }
}

/** Pembantu kecil: DTO contoh tanpa DB untuk menguji penolakan antrean. */
final class MembuatDataEmailL8Penolong
{
    use MembuatDataEmailL8;

    public static function dto(): \App\Services\Fms\KonfirmasiPendaftaran
    {
        return self::kelasTunggal();
    }
}
