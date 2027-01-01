<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Services\Fms\FmsReceiptEmailBackoff;
use App\Services\Fms\FmsReceiptEmailReport;
use App\Services\Fms\FmsReceiptEmailSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Log\Events\MessageLogged;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\TestCase;

/**
 * L-8 email (L8-2): paling banyak SATU email konfirmasi dan SATU email kwitansi per transaksi walau dua proses berjalan serentak, proses
 * mati di tengah, atau pengiriman melempar galat. Klaim atomik (UPDATE yang mengubah kolom), sewa 180 detik, penanda kirim bersyarat
 * sewa, dan kueri kandidat yang tidak pernah mengambil baris dengan penanda terisi. Dibuktikan di MariaDB dan MySQL 8.
 */
class FmsReceiptEmailConcurrencyTest extends TestCase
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

    private function klaim(int $id): bool
    {
        $metode = new ReflectionMethod(FmsReceiptEmailSender::class, 'claim');
        $sekarang = now();

        return $metode->invoke(app(FmsReceiptEmailSender::class), $id, $sekarang, $sekarang->copy()->addSeconds(FmsReceiptEmailSender::LEASE_SECONDS));
    }

    // ---------------------------------------------------------------------------------------------------- klaim atomik

    public function test_balapan_dua_klaim_hanya_satu_menang_dan_sewa_menutup_klaim_berikutnya(): void
    {
        [, $baris] = $this->lunasDenganBaris();

        $this->assertTrue($this->klaim($baris->id), 'klaim pertama menang (UPDATE mengubah attempts, locked_until, last_attempt_at)');
        $this->assertFalse($this->klaim($baris->id), 'klaim kedua saat sewa berlaku: 0 baris');
        $this->assertFalse($this->klaim($baris->id));

        $diklaim = $this->segar($baris);
        $this->assertSame(1, $diklaim->attempts, 'hanya pemenang yang menaikkan attempts');
        $this->assertEquals(now()->addSeconds(180), $diklaim->locked_until);

        // Sewa habis: baris dapat diklaim lagi (proses sebelumnya dianggap mati sebelum menandai).
        $this->maju(181);
        $this->assertTrue($this->klaim($baris->id));
        $this->assertSame(2, $this->segar($baris)->attempts);
    }

    public function test_klaim_menolak_baris_yang_belum_waktunya_sudah_ditandai_atau_final(): void
    {
        [, $belumWaktunya] = $this->lunasDenganBaris(baris: ['next_attempt_at' => now()->addMinutes(5)]);
        [, $ditandai] = $this->lunasDenganBaris(baris: ['confirmation_sent_at' => now()]);
        [, $ditandaiSusulan] = $this->lunasDenganBaris(baris: ['status' => 'konfirmasi_terkirim', 'confirmation_sent_at' => now(), 'receipt_sent_at' => now()]);
        [, $final] = $this->lunasDenganBaris(baris: ['status' => 'terkirim']);
        [, $gagal] = $this->lunasDenganBaris(baris: ['status' => 'gagal']);
        [, $dilewati] = $this->lunasDenganBaris(baris: ['status' => 'dilewati']);

        foreach ([$belumWaktunya, $ditandai, $ditandaiSusulan, $final, $gagal, $dilewati] as $baris) {
            $this->assertFalse($this->klaim($baris->id), 'status '.$baris->status.' tidak boleh diklaim');
            $this->assertSame(0, $this->segar($baris)->attempts);
        }

        $this->assertFalse($this->klaim(987654), 'baris tidak ada');
    }

    public function test_klaim_membaca_jumlah_baris_terdampak_yang_dapat_dipercaya_di_kedua_mesin(): void
    {
        [, $baris] = $this->lunasDenganBaris();
        $sekarang = now();
        $lease = $sekarang->copy()->addSeconds(180);

        $kondisi = fn () => FmsReceiptEmail::query()->whereKey($baris->id)->active()->belumDikirim()->sewaBebas($sekarang)
            ->update(['locked_until' => $lease, 'last_attempt_at' => $sekarang, 'attempts' => DB::raw('attempts + 1')]);

        $this->assertSame(1, $kondisi());
        $this->assertSame(0, $kondisi(), 'sewa sudah berlaku: kondisi tidak cocok');

        // UPDATE ke nilai yang sama mengembalikan 0 di MariaDB dan MySQL 8 (jumlah baris DITEMUKAN tidak dihitung): itu sebabnya klaim
        // selalu mengubah attempts. Bila kolom yang sama dituliskan ulang, hasilnya 0 walau barisnya cocok.
        $sama = FmsReceiptEmail::query()->whereKey($baris->id)->update(['locked_until' => $lease]);
        $this->assertSame(0, $sama, 'UPDATE nilai yang sama = 0 baris terdampak (prasyarat desain klaim)');
    }

    // ---------------------------------------------------------------------------------------------------- kueri kandidat

    /**
     * Sebelas baris contoh (rancangan T9, diukur ulang di MariaDB DAN MySQL 8): kueri kandidat memilih yang benar-benar harus dikerjakan.
     * Dua cacat rancangan awal yang dijaga di sini: baris dengan penanda terputus TIDAK ikut terpilih untuk dikirim ulang, dan baris
     * konfirmasi_terkirim yang outbox-nya ditutup ikut terjaring untuk dikeluarkan.
     */
    public function test_kueri_kandidat_memilih_baris_yang_tepat_dan_hasilnya_sama_di_kedua_mesin(): void
    {
        // Semua transaksi dibuat dan dikirim dulu; baru sesudahnya keadaan tiap baris diatur (pengirim outbox mengirim ulang baris menunggu).
        $trx = [];
        $k = [];

        for ($i = 1; $i <= 11; $i++) {
            [$trx[$i], $baris] = $this->lunasDenganBaris();
            $k[$i] = $baris->id;
        }

        $outbox = fn (int $n, array $nilai) => FmsOutbox::where('transaction_id', $trx[$n]->id)->where('target', 'produksi')->update($nilai);
        $email = fn (int $n, array $nilai) => DB::table('fms_receipt_emails')->where('id', $k[$n])->update($nilai);
        $lama = now()->subMinutes(20)->toDateTimeString();

        $email(2, ['next_attempt_at' => now()->subMinute()]);                                                          // jatuh tempo -> kerja
        $outbox(3, ['status' => 'menunggu', 'receipt_number' => null, 'sent_at' => null]);                             // menunggu outbox, baru -> tidak dipilih
        $outbox(4, ['status' => 'perlu_ditinjau', 'alasan_kode' => 'OVER_LIMIT']);                                     // -> email lama
        $outbox(5, ['status' => 'ditutup']);                                                                           // -> email lama
        $outbox(6, ['status' => 'menunggu', 'receipt_number' => null, 'sent_at' => null]);                             // outbox menunggu dan lewat tenggat -> kerja (konfirmasi)
        $email(6, ['created_at' => $lama]);
        $email(7, ['locked_until' => now()->addMinute()]);                                                             // disewa proses lain -> tidak dipilih
        FmsOutbox::where('transaction_id', $trx[8]->id)->where('target', 'produksi')->delete();                        // tanpa baris outbox target -> email lama
        $email(9, ['confirmation_sent_at' => now()->subMinutes(10), 'locked_until' => now()->subMinutes(5)]);          // penanda terputus -> hanya dimajukan
        $email(10, ['status' => 'konfirmasi_terkirim', 'confirmation_sent_at' => now()]);                              // T9: konfirmasi terkirim + outbox ditutup -> email lama
        $outbox(10, ['status' => 'ditutup']);
        $email(11, ['next_attempt_at' => now()->addMinutes(5)]);                                                       // belum waktunya -> tidak dipilih

        $kering = $this->jalankan(dryRun: true);
        $this->assertSame(3, $kering->wouldWork, 'baris 1, 2, dan 6');
        $this->assertSame(4, $kering->wouldLegacy, 'baris 4, 5, 8, dan 10');
        $this->assertSame(1, $kering->wouldRecover, 'baris 9');
        $this->assertSame(11, $kering->activeTotal);

        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->recovered);
        $this->assertSame(4, $laporan->legacyFallback);
        $this->assertSame(2, $laporan->sentCombined, 'baris 1 dan 2');
        $this->assertSame(1, $laporan->sentConfirmation, 'baris 6');

        $status = fn (int $nomor) => FmsReceiptEmail::find($k[$nomor])->status;
        $this->assertSame(['terkirim', 'terkirim', 'menunggu'], [$status(1), $status(2), $status(3)]);
        $this->assertSame(['dilewati', 'dilewati', 'konfirmasi_terkirim', 'menunggu'], [$status(4), $status(5), $status(6), $status(7)]);
        $this->assertSame(['dilewati', 'konfirmasi_terkirim', 'dilewati', 'menunggu'], [$status(8), $status(9), $status(10), $status(11)]);
        $this->assertSame('KIRIM_TIDAK_PASTI', FmsReceiptEmail::find($k[9])->last_error);
        $this->assertCount(3, $this->emailTerkirim, 'baris 9 tidak dikirim ulang; baris 3, 7, dan 11 tidak disentuh');
        $this->assertSame([0, 0, 0], [FmsReceiptEmail::find($k[3])->attempts, FmsReceiptEmail::find($k[7])->attempts, FmsReceiptEmail::find($k[11])->attempts]);
    }

    // ---------------------------------------------------------------------------------------------------- tepat sekali

    public function test_dua_proses_serentak_hanya_satu_yang_mengirim_walau_kunci_cache_tidak_melindungi(): void
    {
        [, $baris] = $this->lunasDenganBaris();
        $laporanKedua = null;
        $sedang = false;

        // Proses kedua berjalan di TENGAH pengiriman proses pertama (sesudah penanda ditulis, sebelum transport menerima), dengan kunci
        // cache dibuang (kunci kedaluwarsa atau driver tanpa kunci): yang melindungi hanya sewa dan penanda pada baris.
        $this->emailHook = function () use (&$laporanKedua, &$sedang) {
            if ($sedang) {
                return;
            }

            $sedang = true;
            Cache::lock(FmsReceiptEmailSender::LOCK_KEY)->forceRelease();
            $laporanKedua = $this->jalankan();
        };

        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->sentCombined);
        $this->assertInstanceOf(FmsReceiptEmailReport::class, $laporanKedua);
        $this->assertFalse($laporanKedua->noteworthy(), 'proses kedua tidak menemukan apa pun untuk dikerjakan');
        $this->assertSame(1, $this->emailPercobaan, 'transport hanya menerima satu kali');
        $this->assertCount(1, $this->emailTerkirim);
        $this->assertCount(1, $this->fmsGetRequests());
        $this->assertSame('terkirim', $this->segar($baris)->status);
    }

    public function test_sewa_kedaluwarsa_di_tengah_kirim_tidak_menggandakan_dan_sapuan_menyelesaikan_status(): void
    {
        [, $baris] = $this->lunasDenganBaris();
        $laporanKedua = null;
        $sedang = false;

        // SMTP sangat lambat: sewa 180 detik habis sebelum proses pertama selesai, lalu proses kedua datang.
        $this->emailHook = function () use (&$laporanKedua, &$sedang) {
            if ($sedang) {
                return;
            }

            $sedang = true;
            $this->maju(FmsReceiptEmailSender::LEASE_SECONDS + 1);
            Cache::lock(FmsReceiptEmailSender::LOCK_KEY)->forceRelease();
            $laporanKedua = $this->jalankan();
        };

        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame(1, $laporan->sentCombined, 'proses pertama tetap mengirim satu kali');
        $this->assertSame(1, $laporanKedua->recovered, 'proses kedua hanya memajukan status (penanda terisi, sewa habis), tanpa kirim');
        $this->assertSame(0, $laporanKedua->sent());
        $this->assertSame(1, $this->emailPercobaan);
        $this->assertCount(1, $this->emailTerkirim, 'tidak ada email ganda');
        $this->assertSame('terkirim', $baris->status);
        $this->assertSame('KIRIM_TIDAK_PASTI', $baris->last_error, 'penyelesaian oleh sapuan dicatat tidak pasti');
        $this->assertNull($baris->locked_until);
    }

    // ---------------------------------------------------------------------------------------------------- proses mati

    public static function keadaanTerputus(): array
    {
        return [
            'mati sesudah penanda konfirmasi' => [['status' => 'menunggu', 'confirmation_sent_at' => true], 'konfirmasi_terkirim', 60],
            'mati sesudah penanda gabungan' => [['status' => 'menunggu', 'confirmation_sent_at' => true, 'receipt_sent_at' => true, 'receipt_number' => 'KW-LMS-2027-000001'], 'terkirim', null],
            'mati sesudah penanda susulan' => [['status' => 'konfirmasi_terkirim', 'confirmation_sent_at' => true, 'receipt_sent_at' => true, 'receipt_number' => 'KW-LMS-2027-000001'], 'terkirim', null],
        ];
    }

    #[DataProvider('keadaanTerputus')]
    public function test_proses_mati_di_antara_penanda_dan_kirim_tidak_mengirim_ulang_dan_menandai_kirim_tidak_pasti(array $keadaan, string $statusBaru, ?int $jedaDetik): void
    {
        $atribut = array_map(fn ($nilai) => $nilai === true ? now()->subMinutes(10) : $nilai, $keadaan) + ['attempts' => 1, 'locked_until' => now()->subMinutes(5), 'next_attempt_at' => now()->subMinutes(5)];
        [, $baris] = $this->lunasDenganBaris(baris: $atribut);

        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame(1, $laporan->recovered);
        $this->assertSame($statusBaru, $baris->status);
        $this->assertSame('KIRIM_TIDAK_PASTI', $baris->last_error);
        $this->assertNull($baris->locked_until);
        $this->assertSame(0, $baris->attempts);
        $this->assertNull($baris->finance_notified_at, 'satu kejadian = satu pengumuman di email ringkasan finance');
        $this->assertSame([], $this->emailTerkirim, 'status dimajukan TANPA kirim ulang: nol atau satu email, tidak pernah dua');
        $this->assertSame($jedaDetik === null ? null : now()->addSeconds($jedaDetik)->toDateTimeString(), $baris->next_attempt_at?->toDateTimeString());
    }

    public function test_sesudah_penanda_terputus_dimajukan_kwitansi_susulan_tetap_terkirim_sekali(): void
    {
        [, $baris] = $this->lunasDenganBaris(baris: ['confirmation_sent_at' => now()->subMinutes(10), 'locked_until' => now()->subMinutes(5), 'attempts' => 1]);

        $this->jalankan();
        $this->assertSame([], $this->emailTerkirim);

        $this->maju(60);
        $this->jalankan();
        $this->maju(600);
        $this->jalankan();

        $this->assertCount(1, $this->emailTerkirim, 'hanya kwitansi susulan; konfirmasi yang tidak pasti tidak dikirim ulang');
        $this->assertStringStartsWith('Kwitansi KW-LMS-', (string) $this->emailTerkirim[0]->getSubject());
        $this->assertSame('terkirim', $this->segar($baris)->status);
    }

    public function test_sewa_masih_berlaku_baris_terputus_tidak_disentuh(): void
    {
        [, $baris] = $this->lunasDenganBaris(baris: ['confirmation_sent_at' => now(), 'locked_until' => now()->addMinutes(2), 'attempts' => 1]);

        $laporan = $this->jalankan();

        $this->assertFalse($laporan->noteworthy(), 'proses lain masih bekerja (SMTP berjalan): jangan diganggu');
        $this->assertSame('menunggu', $this->segar($baris)->status);
        $this->assertNull($this->segar($baris)->last_error);
    }

    public function test_restart_sesudah_sewa_kedaluwarsa_mengerjakan_baris_lagi(): void
    {
        // Proses mati sesudah klaim, sebelum penanda (W1): tidak ada email, penanda kosong; sewa habis lalu baris dikerjakan lagi.
        [, $baris] = $this->lunasDenganBaris(baris: ['attempts' => 1, 'locked_until' => now()->subSeconds(1), 'last_attempt_at' => now()->subMinutes(4)]);

        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->sentCombined);
        $this->assertCount(1, $this->emailTerkirim);
        $this->assertSame(2, $this->segar($baris)->attempts, 'percobaan yang mati tetap terhitung');
    }

    public function test_sewa_yang_belum_habis_menunda_baris_sampai_proses_lain_selesai(): void
    {
        [, $baris] = $this->lunasDenganBaris(baris: ['attempts' => 1, 'locked_until' => now()->addSeconds(30)]);

        $this->assertFalse($this->jalankan()->noteworthy());
        $this->assertSame([], $this->emailTerkirim);

        $this->maju(31);
        $this->assertSame(1, $this->jalankan()->sentCombined);
        $this->assertNotNull($baris);
    }

    // ---------------------------------------------------------------------------------------------------- kirim melempar

    public function test_kirim_melempar_galat_mengembalikan_penanda_dan_menjadwalkan_backoff_lalu_terkirim_sekali(): void
    {
        $log = [];
        Event::listen(MessageLogged::class, function ($e) use (&$log) {
            $log[] = $e->level.' '.$e->message.' '.json_encode($e->context);
        });
        [, $baris] = $this->lunasDenganBaris();
        $this->emailGagalSisa = 1;

        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame(1, $laporan->retryScheduled);
        $this->assertSame(1, $this->emailPercobaan);
        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame('menunggu', $baris->status);
        $this->assertNull($baris->confirmation_sent_at, 'penanda dikembalikan: kirim ulang sah');
        $this->assertNull($baris->receipt_sent_at);
        $this->assertNull($baris->receipt_number);
        $this->assertSame('SMTP_GAGAL', $baris->last_error);
        $this->assertSame(1, $baris->attempts);
        $this->assertNull($baris->locked_until);
        $this->assertEquals(now()->addSeconds(60), $baris->next_attempt_at);

        // Pesan galat transport (memuat host dan alamat penerima) tidak ikut tersimpan atau tercatat.
        $semuaLog = implode("\n", $log);
        foreach (['smtp.example.test', 'pembeli-uji@contoh.test', 'Connection could not'] as $jarum) {
            $this->assertStringNotContainsString($jarum, $semuaLog.json_encode($baris->toArray()));
        }
        $this->assertStringContainsString('fms.receipt_email_failed', $semuaLog);

        // Sebelum jadwal: tidak dicoba lagi. Sesudahnya: terkirim, dan hanya SATU email yang sampai.
        $this->jalankan();
        $this->assertSame(1, $this->emailPercobaan);
        $this->maju(60);
        $this->assertSame(1, $this->jalankan()->sentCombined);
        $this->assertSame(2, $this->emailPercobaan);
        $this->assertCount(1, $this->emailTerkirim);
        $this->assertSame('terkirim', $this->segar($baris)->status);
        $this->assertNull($this->segar($baris)->last_error, 'sukses mengosongkan kode galat');
    }

    public function test_enam_percobaan_kirim_gagal_pada_fase_susulan_mengikuti_jeda_baku_lalu_gagal_dan_tidak_menjadi_ganda(): void
    {
        [, $baris] = $this->lunasDenganBaris(baris: ['status' => 'konfirmasi_terkirim', 'confirmation_sent_at' => now()]);
        $this->emailGagalSisa = 99;
        $selisih = [];

        for ($i = 1; $i <= 6; $i++) {
            $sekarang = $this->segar($baris);
            Carbon::setTestNow($sekarang->next_attempt_at ?? now());
            $laporan = $this->jalankan();
            $baris = $this->segar($baris);

            $this->assertSame($i, $baris->attempts);
            $this->assertSame('SMTP_GAGAL', $baris->last_error);
            $this->assertNull($baris->receipt_sent_at, 'penanda dikembalikan tiap kali');

            if ($i < 6) {
                $this->assertSame('konfirmasi_terkirim', $baris->status);
                $selisih[] = (int) $baris->next_attempt_at->diffInSeconds(now(), true);
                $this->assertSame(1, $laporan->retryScheduled);
            } else {
                $this->assertSame(1, $laporan->failed);
            }
        }

        $this->assertSame(FmsReceiptEmailBackoff::DELAYS, $selisih, '1 menit, 5 menit, 30 menit, 2 jam, 12 jam');
        $this->assertSame('gagal', $baris->status);
        $this->assertNull($baris->next_attempt_at);
        $this->assertNull($baris->finance_notified_at, 'siap diumumkan di email ringkasan finance');
        $this->assertSame(6, $this->emailPercobaan);
        $this->assertSame([], $this->emailTerkirim);

        // Baris gagal tidak dikerjakan lagi.
        $this->maju(86400 * 3);
        $this->emailGagalSisa = 0;
        $this->assertFalse($this->jalankan()->noteworthy());
        $this->assertSame(6, $this->emailPercobaan);
    }

    public function test_kirim_gagal_pada_fase_gabungan_dijepit_tenggat_dan_tidak_melompati_menit_ke_15(): void
    {
        [, $baris] = $this->lunasDenganBaris();
        $awal = now()->copy();
        $this->emailGagalSisa = 3;

        foreach ([60, 360, 900] as $detikKeJadwal) {
            $this->jalankan();
            $baris = $this->segar($baris);
            $this->assertEquals($awal->copy()->addSeconds($detikKeJadwal), $baris->next_attempt_at, 'jadwal '.$detikKeJadwal);
            Carbon::setTestNow($baris->next_attempt_at);
        }

        // Percobaan keempat tepat di tenggat (SMTP pulih): email gabungan masih mungkin karena PDF sudah ada.
        $this->assertSame(1, $this->jalankan()->sentCombined);
        $this->assertSame('terkirim', $this->segar($baris)->status);
    }

    public function test_putaran_macet_lebih_dari_sepuluh_klaim_menjadi_gagal_tanpa_mengirim(): void
    {
        [, $baris] = $this->lunasDenganBaris(baris: ['attempts' => FmsReceiptEmailSender::MAX_ATTEMPTS_GUARD]);

        $laporan = $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame(1, $laporan->failed);
        $this->assertSame('gagal', $baris->status);
        $this->assertSame('PERCOBAAN_HABIS', $baris->last_error);
        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame([], $this->fmsGetRequests());
    }

    // ---------------------------------------------------------------------------------------------------- galat tak terduga

    public function test_galat_tak_terduga_pada_satu_baris_tidak_menghentikan_baris_lain_dan_pesannya_tidak_dicatat(): void
    {
        $log = [];
        Event::listen(MessageLogged::class, function ($e) use (&$log) {
            $log[] = $e->level.' '.$e->message.' '.json_encode($e->context);
        });
        [, $pertama] = $this->lunasDenganBaris();
        [, $kedua] = $this->lunasDenganBaris();

        // Basis data "gagal" tepat sekali saat baris pertama memuat transaksinya (mis. deadlock); pesannya sengaja memuat data pembeli.
        $sudah = false;
        DB::listen(function ($kueri) use (&$sudah) {
            if (! $sudah && str_contains($kueri->sql, 'from `transactions`') && str_contains($kueri->sql, 'limit 1')) {
                $sudah = true;

                throw new \RuntimeException('Deadlock found untuk pembeli-rahasia@contoh.test');
            }
        });

        $laporan = $this->jalankan();

        $this->assertSame(1, $laporan->errors);
        $this->assertSame(1, $laporan->sentCombined, 'baris kedua tetap dikerjakan');
        $this->assertTrue($laporan->noteworthy());
        $this->assertCount(1, $this->emailTerkirim);
        $this->assertSame(['menunggu', 'terkirim'], [$this->segar($pertama)->status, $this->segar($kedua)->status]);
        $this->assertSame(1, $this->segar($pertama)->attempts, 'percobaan yang macet tetap terhitung');
        $this->assertNotNull($this->segar($pertama)->locked_until, 'sewa dibiarkan habis sendiri');

        $semuaLog = implode("\n", $log);
        $this->assertStringContainsString('fms.receipt_email_row_error', $semuaLog);
        $this->assertStringContainsString('RuntimeException', $semuaLog);
        $this->assertStringNotContainsString('pembeli-rahasia', $semuaLog.json_encode($this->segar($pertama)->toArray()));
        $this->assertStringNotContainsString('Deadlock', $semuaLog);

        // Sesudah sewa habis baris yang macet dikerjakan lagi dan terkirim sekali.
        $this->maju(FmsReceiptEmailSender::LEASE_SECONDS + 1);
        $this->assertSame(1, $this->jalankan()->sentCombined);
        $this->assertCount(2, $this->emailTerkirim);
    }

    // ---------------------------------------------------------------------------------------------------- sewa dilepas tanpa percobaan

    public function test_outbox_ternyata_belum_terkirim_pada_fase_susulan_melepas_sewa_tanpa_percobaan(): void
    {
        [$trx, $baris] = $this->lunasDenganBaris(baris: ['status' => 'konfirmasi_terkirim', 'confirmation_sent_at' => now()]);
        // Kandidat dipilih karena outbox terkirim; sebelum diklaim outbox dikembalikan ke menunggu (mis. dikoreksi admin).
        FmsOutbox::where('transaction_id', $trx->id)->update(['status' => 'menunggu', 'receipt_number' => null]);

        $laporan = $this->jalankan();

        $this->assertFalse($laporan->noteworthy(), 'bukan kandidat: tidak ada klaim sama sekali');
        $this->assertSame(0, $this->segar($baris)->attempts);

        // Jalur lepas (klaim sudah terjadi, lalu outbox ternyata belum bernomor): percobaan yang dinaikkan klaim dikembalikan.
        $sender = app(FmsReceiptEmailSender::class);
        $this->assertTrue($this->klaim($baris->id));
        $lepas = new ReflectionMethod($sender, 'release');
        $lease = $this->segar($baris)->locked_until;
        $lepas->invoke($sender, $this->segar($baris), $lease, new FmsReceiptEmailReport);

        $akhir = $this->segar($baris);
        $this->assertNull($akhir->locked_until);
        $this->assertSame(0, $akhir->attempts);
    }
}
