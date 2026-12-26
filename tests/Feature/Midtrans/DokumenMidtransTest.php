<?php

namespace Tests\Feature\Midtrans;

use App\Models\Transaction;
use App\Support\MidtransWebhookHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-17 (2.4): dokumen "Pengaturan dashboard Midtrans" (docs/ops/MIDTRANS-DASHBOARD.md) dan dokumen utama L-17.
 *
 * Tidak ada dashboard Midtrans dan cPanel di sini, jadi yang dikunci adalah apa yang BISA dikunci:
 *  - isi yang diminta instruksi (dua alamat Notification URL, Test notification URL, View notification history, langkah bila
 *    webhook mati), dan penandaan jujur untuk yang belum terverifikasi;
 *  - dua kueri SELECT pra-rilis untuk pemilik BENAR-BENAR DIJALANKAN di database uji (MariaDB maupun MySQL 8) dan hasilnya
 *    harus sama dengan Transaction::isLmsCode(): dokumen dan kode tidak boleh saling menyimpang;
 *  - teks contoh di dokumen sama dengan teks yang dibangun kode;
 *  - tidak ada alamat email nyata, rahasia, atau kueri yang mengubah data.
 */
class DokumenMidtransTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const DASHBOARD = 'docs/ops/MIDTRANS-DASHBOARD.md';

    private const DOKUMEN_UTAMA = 'docs/paket-e/L17-NOTIFIKASI-MIDTRANS-JARING-PENGAMAN.md';

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function baca(string $jalur): string
    {
        $isi = file_get_contents(base_path($jalur));
        $this->assertIsString($isi, $jalur);

        return $isi;
    }

    /** @return list<string> isi blok ```sql di dokumen dasbor, berurutan (kueri A lalu B) */
    private function kueri(): array
    {
        preg_match_all('/```sql\R(.*?)\R```/s', $this->baca(self::DASHBOARD), $m);

        return $m[1];
    }

    // ------------------------------------------------------------------ Isi yang diminta instruksi 2.4

    public function test_dokumen_dasbor_memuat_dua_alamat_notification_url_dalam_satu_baris_dipisah_koma(): void
    {
        $doc = $this->baca(self::DASHBOARD);

        $this->assertStringStartsWith('# Pengaturan dashboard Midtrans', $doc);
        $this->assertStringContainsString(
            'https://trilogikaedutama.id/api/payments/midtrans/notification,https://lms.trilogikaedutama.id/api/midtrans/callback',
            $doc,
            'dua alamat, satu baris, dipisah koma tanpa spasi'
        );
        $this->assertStringContainsString('Settings → Payment → Notification URL', $doc);
        $this->assertStringContainsString('akun dipakai bersama', mb_strtolower($doc));
        $this->assertStringContainsString('website utama', $doc);
    }

    public function test_alamat_lms_di_dokumen_sama_dengan_rute_callback(): void
    {
        $this->assertSame('/api/midtrans/callback', parse_url(route('midtrans.callback'), PHP_URL_PATH));
        $this->assertStringContainsString('lms.trilogikaedutama.id'.parse_url(route('midtrans.callback'), PHP_URL_PATH), $this->baca(self::DASHBOARD));
        // Teks kotak kuning (instruksi) menunjuk alamat yang sama.
        $this->assertStringContainsString('https://lms.trilogikaedutama.id/api/midtrans/callback', MidtransWebhookHealth::TEKS_PERINGATAN);
    }

    public function test_arti_test_notification_url_dan_cara_membaca_riwayat_notifikasi(): void
    {
        $doc = $this->baca(self::DASHBOARD);

        $this->assertStringContainsString('## 2. Test notification URL', $doc);
        $this->assertStringContainsString('payment_notif_test_', $doc);
        $this->assertStringContainsString('hijau (HTTP 200)', $doc);
        $this->assertStringContainsString('Ignored: not an LMS order', $doc);

        $this->assertStringContainsString('View notification history', $doc);
        foreach (['**200**', '**403**', '**404**', '**503**', '**500**'] as $kode) {
            $this->assertStringContainsString($kode, $doc, "riwayat notifikasi: arti jawaban {$kode} dijelaskan");
        }
        foreach (['Invalid signature', 'Transaction not found', 'Status check failed', 'Internal error'] as $isi) {
            $this->assertStringContainsString($isi, $doc, 'isi jawaban nyata LMS ada di dokumen');
        }
    }

    public function test_langkah_bila_webhook_mati_sync_per_transaksi_dan_rekonsiliasi(): void
    {
        $doc = $this->baca(self::DASHBOARD);
        $bagian = substr($doc, (int) strpos($doc, '## 4. Bila webhook mati'));
        $bagian = substr($bagian, 0, (int) strpos($bagian, '## 5. '));

        $this->assertStringContainsString('Sync Midtrans', $bagian);
        $this->assertStringContainsString('transactions:reconcile --days=60', $bagian);
        $this->assertStringContainsString('--execute --yes', $bagian);
        $this->assertStringContainsString('dry-run', $bagian);
        $this->assertStringContainsString('docs/ops/CRON-CPANEL.md', $bagian);
        $this->assertStringContainsString('midtrans:check', $bagian);

        // Opsi yang disebut di dokumen ada di perintahnya.
        $definisi = Artisan::all()['transactions:reconcile']->getDefinition();
        foreach (['days', 'execute', 'yes', 'limit', 'ringkas'] as $opsi) {
            $this->assertTrue($definisi->hasOption($opsi), $opsi);
        }
        $this->assertArrayHasKey('midtrans:check', Artisan::all());
    }

    public function test_perbaikan_tinjauan_tertulis_log_mirip_kode_lms_izin_tulis_dan_zona_waktu(): void
    {
        $doc = $this->baca(self::DASHBOARD);

        // R3: tidak ada karakter order_id di luar daftar putih yang dicatat; R2: yang mirip kode LMS dicatat WARNING.
        $this->assertStringContainsString('tidak ada satu karakter pun dari `order_id` website utama yang dicatat', $doc);
        $this->assertStringContainsString('order_id mirip kode LMS tetapi bentuknya tidak dikenal, diabaikan', $doc);
        $this->assertStringContainsString('walau `LOG_LEVEL=warning`', $doc);
        // Z3: izin tulis yang salah meniru webhook mati; Z2: zona waktu.
        $this->assertStringContainsString('Izin tulis salah meniru webhook mati', $doc);
        $this->assertStringContainsString('midtrans.penanda_webhook_gagal', $doc);
        $this->assertStringContainsString('`APP_TIMEZONE`', $doc);
        $this->assertStringContainsString('`CACHE_STORE` produksi', $doc);
    }

    public function test_yang_belum_diverifikasi_ditandai_jujur_dan_tanpa_klaim_dasbor_terverifikasi(): void
    {
        $doc = $this->baca(self::DASHBOARD);

        $this->assertStringContainsString('## 8. Yang belum diverifikasi', $doc);
        $bagian8 = substr($doc, (int) strpos($doc, '## 8. '));
        foreach (['dashboard Midtrans', 'dua alamat dipisah koma', 'pengulangan notifikasi', 'Server Key', 'flock', 'LOG_LEVEL', 'SMTP'] as $butir) {
            $this->assertStringContainsString($butir, $bagian8, "belum diverifikasi: {$butir}");
        }
        $this->assertGreaterThanOrEqual(5, substr_count($doc, 'belum diverifikasi'), 'penandaan tersebar di tempat klaimnya, bukan hanya di akhir');
    }

    public function test_dokumen_tanpa_alamat_email_rahasia_atau_baris_cron_fms(): void
    {
        foreach ([self::DASHBOARD, self::DOKUMEN_UTAMA] as $jalur) {
            $doc = $this->baca($jalur);

            $this->assertDoesNotMatchRegularExpression('/[A-Za-z0-9._%+-]+@(?!example\.test|contoh\.test)[A-Za-z0-9.-]+\.[a-z]{2,}/i', $doc, "{$jalur}: alamat email nyata");
            $this->assertDoesNotMatchRegularExpression('/(?:Mid-server-|SB-Mid-server-|Mid-client-|SB-Mid-client-)[A-Za-z0-9]{6,}/', $doc, "{$jalur}: kunci Midtrans");
            $this->assertDoesNotMatchRegularExpression('/MIDTRANS_SERVER_KEY=\S+/', $doc, "{$jalur}: nilai kunci");
        }

        // Tes dokumen FMS menghitung baris cron berawalan "artisan fms:" di CRON-CPANEL.md; dokumen dasbor tidak ikut menambah.
        $this->assertStringNotContainsString('artisan fms:', $this->baca(self::DASHBOARD));
    }

    public function test_rujukan_silang_dari_cron_dan_sop_menunjuk_dokumen_dasbor_yang_ada(): void
    {
        $this->assertFileExists(base_path(self::DASHBOARD));
        $this->assertStringContainsString('docs/ops/MIDTRANS-DASHBOARD.md', $this->baca('docs/ops/CRON-CPANEL.md'));
        $this->assertStringContainsString('docs/ops/MIDTRANS-DASHBOARD.md', $this->baca('docs/SOP-RILIS-CPANEL.md'));
        $this->assertStringContainsString('docs/ops/MIDTRANS-DASHBOARD.md', $this->baca(self::DOKUMEN_UTAMA));

        // Setiap jalur docs/... yang disebut dokumen dasbor dan dokumen utama benar-benar ada.
        foreach ([self::DASHBOARD, self::DOKUMEN_UTAMA] as $jalur) {
            preg_match_all('#`(docs/[A-Za-z0-9_./-]+\.md)`#', $this->baca($jalur), $m);
            foreach (array_unique($m[1]) as $rujukan) {
                $this->assertFileExists(base_path($rujukan), "{$jalur} menyebut {$rujukan}");
            }
        }
    }

    // ------------------------------------------------------------------ Teks contoh di dokumen = teks yang dibangun kode

    public function test_baris_indikator_contoh_di_dokumen_sama_dengan_teks_yang_dibangun_kode(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-26 03:28:00', 'UTC'));

        $teks = MidtransWebhookHealth::teks(\Carbon\CarbonImmutable::parse('2026-12-26 03:23:00', 'UTC'));

        $this->assertSame('Notifikasi Midtrans terakhir diterima: 26 Des 2026 10:23 WIB (5 menit lalu)', $teks);
        $this->assertStringContainsString($teks, $this->baca(self::DASHBOARD), 'contoh di dokumen dasbor');
    }

    public function test_lokasi_penanda_di_dokumen_sama_dengan_konstanta_kode(): void
    {
        $this->assertSame('midtrans/webhook-terakhir.txt', MidtransWebhookHealth::PATH);
        $this->assertSame('private', basename(config('filesystems.disks.local.root')), 'disk local = storage/app/private');
        $this->assertStringContainsString('storage/app/private/midtrans/webhook-terakhir.txt', $this->baca(self::DASHBOARD));
    }

    // ------------------------------------------------------------------ Kueri pra-rilis: hanya SELECT, dan jalan di database uji

    public function test_dokumen_memuat_dua_kueri_dan_keduanya_hanya_membaca(): void
    {
        $kueri = $this->kueri();

        $this->assertCount(2, $kueri, 'kueri A (hitung per bentuk) dan kueri B (daftar yang tidak cocok)');
        foreach ($kueri as $sql) {
            $this->assertMatchesRegularExpression('/^\s*SELECT\b/i', $sql);
            $this->assertDoesNotMatchRegularExpression('/\b(INSERT|UPDATE|DELETE|REPLACE|DROP|ALTER|TRUNCATE|CREATE|GRANT|RENAME|CALL|LOAD|SET)\b/i', $sql, 'kueri pemilik tidak boleh mengubah apa pun');
            $this->assertSame(1, substr_count($sql, ';'), 'satu pernyataan, satu titik koma di akhir');
            $this->assertStringContainsString('utf8mb4_bin', $sql, 'huruf kecil harus terdeteksi (kolom tidak membedakan huruf besar/kecil)');
        }
    }

    /** Kode uji: [kode, bentuk yang diharapkan kueri A, harus dikenali webhook]. */
    private function kodeUji(): array
    {
        return [
            [Transaction::generateCode('TRX'), '1 ULID', true],
            [Transaction::generateCode('BDL'), '1 ULID', true],
            ['TRX-1793278988-474', '2 format lama', true],
            ['BDL-1793278988-1', '2 format lama', true],
            ['TRX-1793278988-474-P1793279000', '3 format lama + rantai promo', true],
            ['BDL-1793278988-101-P1793279000-P1793279042', '3 format lama + rantai promo', true],
            ['TRX-TANPA-BUKU-1', '4 cocok pola LMS tetapi bentuk tak dikenal (periksa)', true],
            ['ORD-20261226-00123', '9 TIDAK COCOK pola LMS (webhook akan mengabaikannya)', false],
            ['trx-01m9qfj5ascg3r8n36b96af6dp', '9 TIDAK COCOK pola LMS (webhook akan mengabaikannya)', false],
            ['TRX-'.str_repeat('A', 47), '9 TIDAK COCOK pola LMS (webhook akan mengabaikannya)', false],
            ['6f1a0c1e-8b7d-4c1e-9a3b-0d6f5e4c3b2a', '9 TIDAK COCOK pola LMS (webhook akan mengabaikannya)', false],
        ];
    }

    private function buatTransaksi(string $kode): void
    {
        Transaction::create([
            'user_id' => $this->makeUser('student')->id,
            'course_id' => $this->makeCourse(null, ['price' => 100000])->id,
            'code' => $kode,
            'original_amount' => 100000, 'amount' => 100000, 'discount_amount' => 0,
            'status' => 'pending', 'snap_token' => 'tok-test',
        ]);
    }

    public function test_kueri_a_menghitung_per_bentuk_dan_sama_dengan_pola_di_kode(): void
    {
        foreach ($this->kodeUji() as [$kode]) {
            $this->buatTransaksi($kode);
        }
        // Tiap transaksi otomatis tercatat di transaction_codes (buku kode), jadi kedua tabel diperiksa kueri.
        $this->assertSame(count($this->kodeUji()), DB::table('transaction_codes')->count());

        $hasil = collect(DB::select($this->kueri()[0]));

        $diharapkan = collect($this->kodeUji())->countBy(fn ($k) => $k[1])->all();
        foreach (['transactions', 'transaction_codes'] as $sumber) {
            $perBentuk = $hasil->where('sumber', $sumber)->mapWithKeys(fn ($r) => [$r->bentuk => (int) $r->jumlah])->all();
            $this->assertEquals($diharapkan, $perBentuk, "kueri A pada {$sumber}");
        }

        // Dokumen dan kode sepakat: "bukan bentuk 9" persis sama dengan Transaction::isLmsCode().
        foreach ($this->kodeUji() as [$kode, $bentuk, $dikenali]) {
            $this->assertSame($dikenali, Transaction::isLmsCode($kode), $kode);
            $this->assertSame($dikenali, ! str_starts_with($bentuk, '9'), "kueri A dan isLmsCode() harus sepakat untuk {$kode}");
        }
    }

    public function test_kueri_b_mendaftar_hanya_kode_yang_tidak_cocok_di_kedua_tabel(): void
    {
        foreach ($this->kodeUji() as [$kode]) {
            $this->buatTransaksi($kode);
        }

        $baris = DB::select($this->kueri()[1]);
        $tidakCocok = collect($this->kodeUji())->filter(fn ($k) => ! $k[2])->map(fn ($k) => $k[0])->sort()->values()->all();

        $this->assertCount(count($tidakCocok) * 2, $baris, 'tiap kode tidak cocok muncul sekali per tabel');
        foreach (['transactions', 'transaction_codes'] as $sumber) {
            $kode = collect($baris)->where('sumber', $sumber)->pluck('code')->sort()->values()->all();
            $this->assertEquals($tidakCocok, $kode, $sumber);
        }
    }

    public function test_kueri_b_kosong_dan_kueri_a_tanpa_baris_9_bila_semua_kode_dikenali(): void
    {
        foreach ($this->kodeUji() as [$kode, , $dikenali]) {
            if ($dikenali) {
                $this->buatTransaksi($kode);
            }
        }

        $this->assertSame([], DB::select($this->kueri()[1]), 'kueri B kosong = aman dirilis');
        $this->assertSame(0, collect(DB::select($this->kueri()[0]))->filter(fn ($r) => str_starts_with($r->bentuk, '9'))->count());
    }

    public function test_kueri_tidak_mengubah_data(): void
    {
        $this->buatTransaksi(Transaction::generateCode('TRX'));
        $sebelum = md5(DB::table('transactions')->get()->toJson().DB::table('transaction_codes')->get()->toJson());

        DB::select($this->kueri()[0]);
        DB::select($this->kueri()[1]);

        $this->assertSame($sebelum, md5(DB::table('transactions')->get()->toJson().DB::table('transaction_codes')->get()->toJson()));
    }

    // ------------------------------------------------------------------ Dokumen utama L-17

    public function test_dokumen_utama_memuat_bagian_yang_diminta_dan_usulan_berurutan(): void
    {
        $doc = $this->baca(self::DOKUMEN_UTAMA);

        foreach ([
            '## 1. Ringkasan', 'Keputusan', 'Usulan', 'Tes lama yang diubah', 'Matriks HTTP', 'Membalik', 'Langkah rilis',
            'SELECT', 'Tidak dapat diverifikasi', 'Kriteria',
        ] as $judul) {
            $this->assertStringContainsString($judul, $doc, "dokumen utama memuat: {$judul}");
        }

        // Nomor usulan S berurutan tanpa lubang (S1, S2, ...), tiap nomor muncul di tabel usulan.
        preg_match_all('/^\| S(\d+) \|/m', $doc, $m);
        $nomor = array_map('intval', $m[1]);
        $this->assertNotEmpty($nomor);
        $this->assertSame(range(1, max($nomor)), $nomor, 'S1..Sn berurutan tanpa lubang');
    }
}
