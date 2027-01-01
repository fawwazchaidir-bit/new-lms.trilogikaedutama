<?php

namespace Tests\Feature\Fms;

use App\Support\EmailBrand;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * L-8 email: tiga gambar email (logo, centang lunas, ikon PDF) dan cara memuatnya.
 *
 * Gambar dimuat lewat URL absolut (bukan CID): Mailable::render() tidak punya $message->embed(), CID menambah bagian MIME yang di sebagian klien
 * tampak sebagai lampiran (mengganggu pada email yang memang membawa satu lampiran penting, PDF kwitansi), dan berkas dilayani dari public/
 * yang sudah ikut paket rilis. Tes ini menjaga berkasnya (ada, PNG sah, dimensi, berat) dan URL-nya (https absolut, bukan localhost).
 */
class EmailL8AsetTest extends TestCase
{
    /** berkas => [lebar, tinggi]. Ukuran piksel = dua kali ukuran tampil (retina): logo 56 px, centang 56 px, ikon 44 px. */
    private const DIMENSI = [
        'logo-trilogika.png' => [192, 192],
        'centang-lunas.png' => [112, 112],
        'ikon-pdf.png' => [88, 88],
    ];

    private const BATAS_BYTE = 20480;

    protected function tearDown(): void
    {
        URL::forceRootUrl(null);
        URL::forceScheme(null);

        parent::tearDown();
    }

    public function test_daftar_aset_email_sama_dengan_isi_direktori_public_img_email(): void
    {
        $this->assertSame(array_keys(self::DIMENSI), EmailBrand::BERKAS_ASET);

        $ada = array_map('basename', glob(public_path('img/email/*')) ?: []);
        sort($ada);
        $diharapkan = EmailBrand::BERKAS_ASET;
        sort($diharapkan);

        $this->assertSame($diharapkan, $ada, 'public/img/email hanya berisi tiga PNG email (tanpa berkas liar).');
    }

    public function test_tiga_berkas_adalah_png_sah(): void
    {
        foreach (EmailBrand::BERKAS_ASET as $berkas) {
            $jalur = public_path('img/email/'.$berkas);

            $this->assertFileExists($jalur, $berkas);
            $this->assertSame("\x89PNG\r\n\x1a\n", (string) file_get_contents($jalur, false, null, 0, 8), "$berkas bukan PNG (tanda tangan berkas).");

            $info = getimagesize($jalur);
            $this->assertNotFalse($info, "$berkas tidak terbaca sebagai gambar.");
            $this->assertSame(IMAGETYPE_PNG, $info[2], $berkas);
        }
    }

    public function test_dimensi_piksel_tepat(): void
    {
        foreach (self::DIMENSI as $berkas => [$lebar, $tinggi]) {
            $info = getimagesize(public_path('img/email/'.$berkas));

            $this->assertSame([$lebar, $tinggi], [$info[0], $info[1]], $berkas);
        }
    }

    public function test_berat_setiap_berkas_dan_seluruhnya_di_bawah_20_kb(): void
    {
        $jumlah = 0;
        foreach (EmailBrand::BERKAS_ASET as $berkas) {
            $byte = (int) filesize(public_path('img/email/'.$berkas));
            $jumlah += $byte;

            $this->assertGreaterThan(0, $byte, $berkas);
            $this->assertLessThan(self::BATAS_BYTE, $byte, "$berkas harus ringan (email dibuka di jaringan seluler).");
        }

        $this->assertLessThan(self::BATAS_BYTE, $jumlah, 'Ketiga gambar bersama-sama pun di bawah 20 KB.');
    }

    public function test_url_aset_bawaan_berbasis_app_url_https_tanpa_localhost(): void
    {
        // AppServiceProvider::forceCanonicalUrl() berjalan saat boot; di tes APP_URL bawaan http://localhost sengaja dilewati, jadi
        // keadaan produksi (APP_URL https) dipasang manual seperti yang dilakukan provider itu.
        config(['app.url' => 'https://lms.contoh.test', 'email_brand.aset_url' => null]);
        URL::forceRootUrl('https://lms.contoh.test');
        URL::forceScheme('https');

        foreach (EmailBrand::BERKAS_ASET as $berkas) {
            $url = EmailBrand::aset($berkas);

            $this->assertSame('https://lms.contoh.test/img/email/'.$berkas, $url);
            $this->assertStringNotContainsString('localhost', $url);
        }
    }

    public function test_aset_url_kosong_memakai_asset_dan_nilai_terisi_menimpanya(): void
    {
        URL::forceRootUrl('https://lms.contoh.test');
        URL::forceScheme('https');

        config(['email_brand.aset_url' => '']);
        $this->assertSame(asset('img/email').'/logo-trilogika.png', EmailBrand::aset('logo-trilogika.png'));

        config(['email_brand.aset_url' => 'https://cdn.contoh.test/email/']);
        $this->assertSame('https://cdn.contoh.test/email/logo-trilogika.png', EmailBrand::aset('logo-trilogika.png'));
        $this->assertSame('https://cdn.contoh.test/email/ikon-pdf.png', EmailBrand::aset('/ikon-pdf.png'), 'Garis miring ganda dirapikan.');

        config(['email_brand.aset_url' => 'img']);
        $this->assertSame('img/centang-lunas.png', EmailBrand::aset('centang-lunas.png'), 'Harness pratinjau memakai jalur relatif.');
    }

    public function test_url_aset_dapat_dilayani_dari_public_dengan_jalur_yang_sama(): void
    {
        // Jalur URL (/img/email/<berkas>) sama dengan jalur berkas di public/, jadi paket rilis (3-public-aset.zip) ikut membawanya.
        foreach (EmailBrand::BERKAS_ASET as $berkas) {
            $url = EmailBrand::aset($berkas);

            $this->assertStringEndsWith('/img/email/'.$berkas, $url);
            $this->assertFileExists(public_path(substr($url, (int) strpos($url, '/img/email/') + 1)));
        }
    }
}
