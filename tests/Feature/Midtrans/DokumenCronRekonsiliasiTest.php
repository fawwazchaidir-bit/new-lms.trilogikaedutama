<?php

namespace Tests\Feature\Midtrans;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * L-17 (2.2.3): baris cron rekonsiliasi per jam didokumentasikan di docs/ops/CRON-CPANEL.md bagian 14 (BELUM dipasang;
 * dipasang ops saat rilis). Tidak ada cPanel di sini, jadi bentuk baris diperiksa sebagai teks, dan opsinya dicocokkan dengan
 * definisi perintah supaya dokumen dan kode tidak bisa saling menyimpang tanpa tes gagal.
 */
class DokumenCronRekonsiliasiTest extends TestCase
{
    private const CRON_DOC = 'docs/ops/CRON-CPANEL.md';

    private const BARIS_CRON = '23 * * * * /usr/bin/flock -n "$HOME/.lms-reconcile.lock" /usr/local/bin/ea-php82 <APP>/artisan transactions:reconcile --execute --yes --days=3 --limit=100 --ringkas >> ~/lms-reconcile.log 2>&1';

    private function dokumen(): string
    {
        $isi = file_get_contents(base_path(self::CRON_DOC));
        $this->assertIsString($isi);

        return $isi;
    }

    /** Bagian 14 sampai akhir berkas (bagian terakhir). */
    private function bagian14(): string
    {
        $doc = $this->dokumen();
        $mulai = strpos($doc, '## 14. Rekonsiliasi Midtrans per jam');
        $this->assertNotFalse($mulai, 'bagian 14 ada');

        return substr($doc, $mulai);
    }

    public function test_baris_cron_persis_seperti_instruksi_ada_di_bagian_14_dan_belum_dipasang(): void
    {
        $bagian = $this->bagian14();

        $this->assertStringContainsString(self::BARIS_CRON, $bagian);
        $this->assertSame(1, substr_count($this->dokumen(), self::BARIS_CRON), 'satu baris saja di seluruh dokumen');
        $this->assertStringContainsString('BELUM dipasang', $bagian);
        $this->assertStringContainsString('Dipasang ops saat rilis', $bagian);
    }

    public function test_berkas_kunci_unik_dan_berbeda_dari_baris_flock_lain(): void
    {
        $doc = $this->dokumen();

        preg_match_all('#^\S+\s+\S+\s+\S+\s+\S+\s+\S+\s+/usr/bin/flock -n "\$HOME/(\.[a-z-]+\.lock)"#m', $doc, $m);
        $kunci = $m[1];

        $this->assertContains('.lms-reconcile.lock', $kunci);
        $this->assertSame(count($kunci), count(array_unique($kunci)), 'kunci bersama membuat satu perintah menghalangi yang lain');
        $this->assertSame(1, count(array_keys($kunci, '.lms-reconcile.lock', true)));
        $this->assertStringNotContainsString('/tmp/', self::BARIS_CRON, 'berkas kunci di $HOME, bukan /tmp bersama');
    }

    public function test_opsi_di_baris_cron_ada_di_perintah_dan_tidak_memakai_schedule_run(): void
    {
        $definisi = Artisan::all()['transactions:reconcile']->getDefinition();

        preg_match_all('/--([a-z-]+)(?:=\S+)?/', self::BARIS_CRON, $opsi);
        foreach ($opsi[1] as $nama) {
            $this->assertTrue($definisi->hasOption($nama), "opsi --{$nama} di baris cron harus ada di transactions:reconcile");
        }
        $this->assertEqualsCanonicalizing(['execute', 'yes', 'days', 'limit', 'ringkas'], $opsi[1]);

        // Nilai --limit di dokumen harus diterima perintah (maksimum 500), dan --days=3 sama dengan nama di dokumen.
        $this->assertStringContainsString('--days=3', self::BARIS_CRON);
        $this->assertStringNotContainsString('schedule:run', self::BARIS_CRON);

        // Bagian 14 tidak pernah menyuruh memasang schedule:run: tiap baris cron di bagian itu bukan schedule:run.
        foreach (preg_split('/\R/', $this->bagian14()) as $baris) {
            if (preg_match('/^(?:[0-9*\/,-]+\s+){5}/', $baris)) {
                $this->assertStringNotContainsString('schedule:run', $baris, $baris);
                $this->assertStringNotContainsString('queue:work', $baris, $baris);
            }
        }
        $this->assertMatchesRegularExpression('/\*\*Bukan\*\* `schedule:run`|\*\*bukan\*\* `schedule:run`/', $this->bagian14());
    }

    public function test_cara_memeriksa_tanpa_menulis_dan_rotasi_log_ada(): void
    {
        $bagian = $this->bagian14();

        // Tanpa --execute: dry-run satu baris dan tabel lengkap.
        $this->assertStringContainsString('/usr/local/bin/ea-php82 <APP>/artisan transactions:reconcile --days=3 --limit=100 --ringkas', $bagian);
        $this->assertStringContainsString('mode=dry-run', $bagian);
        foreach (preg_split('/\R/', $bagian) as $baris) {
            if (str_contains($baris, 'transactions:reconcile --days=3') && str_starts_with(trim($baris), '/usr/local/bin/ea-php82')) {
                $this->assertStringNotContainsString('--execute', $baris, 'perintah pemeriksaan tidak boleh menulis');
            }
        }

        // Rotasi mengikuti pola bagian 9 (tail, cat ke berkas yang sama, bukan mv).
        $this->assertStringContainsString('tail -n 1000 "$HOME/lms-reconcile.log" > "$HOME/lms-reconcile.log.tmp" && cat "$HOME/lms-reconcile.log.tmp" > "$HOME/lms-reconcile.log" && rm -f "$HOME/lms-reconcile.log.tmp"', $bagian);
        $this->assertStringContainsString('jangan dengan `mv`', $bagian);
    }

    public function test_alasan_per_jam_penerima_email_dan_batas_yang_belum_terverifikasi_tertulis(): void
    {
        $bagian = $this->bagian14();

        $this->assertStringContainsString('Webhook adalah jalur utama', $bagian);
        $this->assertStringContainsString('jaring pengaman', $bagian);
        $this->assertStringContainsString('RECONCILE_NOTIFY_EMAIL', $bagian);
        $this->assertStringContainsString('FMS_REVIEW_NOTIFY_EMAIL', $bagian);
        $this->assertStringContainsString('tanpa email', $bagian);
        $this->assertStringContainsString('Paling banyak satu peringatan per kode per kategori per hari', $bagian);
        $this->assertStringContainsString('Belum diverifikasi di cPanel produksi', $bagian, 'flock dan jalur PHP belum bisa diverifikasi dari sini');
        $this->assertStringContainsString('tanpa nama, email, user_id, atau nominal pembeli', $bagian);
        $this->assertStringContainsString('Yang lebih tua dari 3 hari tidak diperiksa cron', $bagian);
    }

    public function test_perbaikan_tinjauan_tertulis_urutan_terpotong_cache_penerima_dan_email_gagal(): void
    {
        $bagian = $this->bagian14();

        // R1 dan R-5: urutan terbaru dulu pada --ringkas, dan yang terpotong adalah yang TERTUA.
        $this->assertStringContainsString('urut **terbaru dulu**', $bagian);
        $this->assertStringContainsString('yang TERTUA (bukan yang terbaru) tidak diperiksa', $bagian);
        // R-2: store cache harus persisten antar proses.
        $this->assertStringContainsString('`CACHE_STORE` harus persisten antar proses', $bagian);
        $this->assertStringContainsString('`array`', $bagian);
        $this->assertStringContainsString('`null`', $bagian);
        // R-4: satu alamat saja, nilai tidak sah dicatat.
        $this->assertStringContainsString('hanya mendukung **SATU alamat**', $bagian);
        $this->assertStringContainsString('midtrans.reconcile.penerima_tidak_sah', $bagian);
        // R-3: penerima belum ada, dan email yang gagal untuk lunas-cocok-diterapkan.
        $this->assertStringContainsString('isi alamat **sebelum** memasang cron', $bagian);
        $this->assertStringContainsString('midtrans.reconcile.email_gagal_tidak_diulang', $bagian);

        $env = (string) file_get_contents(base_path('.env.example'));
        $this->assertStringContainsString('HANYA SATU alamat', $env);
        $this->assertStringContainsString('CACHE_STORE harus database atau file', $env);
    }

    public function test_bagian_14_tanpa_alamat_email_tanpa_rahasia_dan_tanpa_baris_cron_fms(): void
    {
        $bagian = $this->bagian14();

        $this->assertDoesNotMatchRegularExpression('/[A-Za-z0-9._%+-]+@(?!example\.test|contoh\.test)[A-Za-z0-9.-]+\.[a-z]{2,}/i', $bagian, 'alamat email nyata');
        $this->assertStringNotContainsString('artisan fms:', $bagian, 'tes dokumen FMS menghitung baris cron berawalan artisan fms:');
        $this->assertDoesNotMatchRegularExpression('/MIDTRANS_SERVER_KEY=\S+|Mid-server-\w{4,}|SB-Mid-server-\w{4,}/', $bagian);
    }

    public function test_ringkasan_larangan_dan_tabel_bagian_1_menyebut_rekonsiliasi(): void
    {
        $doc = $this->dokumen();

        $mulai = strpos($doc, '## 12. Ringkasan larangan');
        $selesai = strpos($doc, '## 13. ', $mulai);
        $larangan = substr($doc, $mulai, $selesai - $mulai);
        $this->assertStringContainsString('Rekonsiliasi Midtrans (bagian 14)', $larangan);
        $this->assertStringContainsString('bukan** `schedule:run`', $larangan);

        $bagian1 = substr($doc, 0, strpos($doc, '## 2. '));
        $this->assertStringContainsString('Rekonsiliasi Midtrans per jam (L-17)', $bagian1);
        $this->assertStringContainsString('Belum dipasang, sengaja', $bagian1);
    }

    public function test_bagian_lain_dan_baris_worker_tidak_berubah(): void
    {
        $doc = $this->dokumen();

        $this->assertStringContainsString('* * * * * /usr/local/bin/ea-php82 <APP>/artisan queue:work --stop-when-empty --max-jobs=1 --max-time=50 --tries=3 >> ~/queue-cron.log 2>&1', $doc);
        preg_match_all('/^(?:[0-9*\/,-]+\s+){5}.*artisan fms:[a-z-]+.*$/m', $doc, $fms);
        $this->assertCount(3, $fms[0], 'baris cron FMS tetap tiga (dikunci tes FMS)');
    }
}
