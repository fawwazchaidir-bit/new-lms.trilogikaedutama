<?php

namespace Tests\Feature\Fms;

use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * L-8 email: harness pratinjau (docs/paket-e/harness-l8/render-l8.php) tidak boleh membusuk. Dijalankan sebagai proses terpisah (ia mem-boot
 * aplikasi sendiri dengan sqlite :memory: tanpa tabel dan storage sementara), jadi sekaligus membuktikan kedua email dapat dirender dari
 * kode repo TANPA satu pun kueri DB dan TANPA jaringan. Pola yang sama dengan EmailBahasaIndonesiaTest (Process ke PHP_BINARY).
 */
class EmailL8HarnessTest extends TestCase
{
    public function test_render_l8_menghasilkan_empat_html_teks_dan_eml_tanpa_db(): void
    {
        $keluaran = sys_get_temp_dir().'/l8-harness-uji-'.bin2hex(random_bytes(4));

        try {
            $proses = new Process([PHP_BINARY, base_path('docs/paket-e/harness-l8/render-l8.php'), $keluaran], base_path());
            $proses->setTimeout(120);
            $proses->run();

            $this->assertSame(0, $proses->getExitCode(), $proses->getErrorOutput().$proses->getOutput());

            foreach (['pendaftaran-terkonfirmasi', 'pendaftaran-terkonfirmasi-tanpa-lampiran', 'pendaftaran-terkonfirmasi-bundel', 'kwitansi-susulan'] as $nama) {
                foreach (['html', 'txt', 'eml'] as $ekstensi) {
                    $this->assertFileExists("$keluaran/$nama.$ekstensi");
                }
                $this->assertStringContainsString('<html lang="id"', (string) file_get_contents("$keluaran/$nama.html"));
                $this->assertStringContainsString('src="img/logo-trilogika.png"', (string) file_get_contents("$keluaran/$nama.html"), 'Gambar dari jalur relatif untuk pratinjau lokal.');
            }
            foreach (['logo-trilogika.png', 'centang-lunas.png', 'ikon-pdf.png'] as $gambar) {
                $this->assertFileExists("$keluaran/img/$gambar");
            }
            $this->assertStringContainsString('Kwitansi-KW-LMS-2027-000123.pdf', $proses->getOutput());
        } finally {
            foreach (glob("$keluaran/img/*") ?: [] as $berkas) {
                @unlink($berkas);
            }
            @rmdir("$keluaran/img");
            foreach (glob("$keluaran/*") ?: [] as $berkas) {
                @unlink($berkas);
            }
            @rmdir($keluaran);
        }
    }

    public function test_render_l8_varian_membuat_surat_uji_tekanan_untuk_gerbang_lebar(): void
    {
        $keluaran = sys_get_temp_dir().'/l8-harness-varian-'.bin2hex(random_bytes(4));

        try {
            $proses = new Process([PHP_BINARY, base_path('docs/paket-e/harness-l8/render-l8.php'), $keluaran, '--varian'], base_path());
            $proses->setTimeout(120);
            $proses->run();

            $this->assertSame(0, $proses->getExitCode(), $proses->getErrorOutput().$proses->getOutput());

            foreach (['v-email-48', 'v-email-48-akun-baru', 'v-email-90', 'v-judul-108', 'v-nomor-80', 'v-nomor-19', 'v-nomor-20', 'v-nomor-22', 'v-susulan-nomor-22', 'v-url-panjang', 'v-paket-judul-108', 'v-paket-40', 'v-susulan-nomor-80', 'v-susulan-judul-108', 'v-gabungan-ekstrem', 'v-susulan-ekstrem'] as $nama) {
                $this->assertFileExists("$keluaran/$nama.html");
            }
            $this->assertStringContainsString('muhammad.fadhlurrahman.nugroho@dinas.contoh.test', (string) file_get_contents("$keluaran/v-email-48.html"));
            $this->assertStringContainsString(str_repeat('Pelatihan', 12), (string) file_get_contents("$keluaran/v-judul-108.html"));
            $this->assertStringContainsString('KW-LMS-2027-'.str_repeat('0123456789', 6).'01234567', (string) file_get_contents("$keluaran/v-nomor-80.html"));
            // Jendela 19 sampai 22 karakter (R2E-1): dulu lolos dari ambang nowrap dan meluap di 320 px tanpa <style>.
            $this->assertStringContainsString('<strong style="display:inline-block;">KW-LMS-2027-0000001</strong>', (string) file_get_contents("$keluaran/v-nomor-19.html"));
            $this->assertStringContainsString('<strong style="display:inline-block;">KW-LMS-2027-00000123</strong>', (string) file_get_contents("$keluaran/v-nomor-20.html"));
            $this->assertStringContainsString('<strong style="display:inline-block;">KW-LMS-2027-0000123456</strong>', (string) file_get_contents("$keluaran/v-nomor-22.html"));
            $this->assertStringContainsString('<strong style="display:inline-block;">KW-LMS-2027-0000123456</strong>', (string) file_get_contents("$keluaran/v-susulan-nomor-22.html"));
        } finally {
            foreach (glob("$keluaran/img/*") ?: [] as $berkas) {
                @unlink($berkas);
            }
            @rmdir("$keluaran/img");
            foreach (glob("$keluaran/*") ?: [] as $berkas) {
                @unlink($berkas);
            }
            @rmdir($keluaran);
        }
    }

    public function test_harness_tidak_memakai_jalur_scratchpad_atau_jalur_mesin_tertentu(): void
    {
        foreach (glob(base_path('docs/paket-e/harness-l8/*')) ?: [] as $berkas) {
            if (! is_file($berkas)) {
                continue;
            }
            $isi = (string) file_get_contents($berkas);

            $this->assertStringNotContainsString('scratchpad', $isi, basename($berkas));
            $this->assertStringNotContainsString('/home/user', $isi, basename($berkas));
        }
    }
}
