<?php

namespace Tests\Feature\Fms;

use App\Mail\KwitansiSusulanMail;
use App\Mail\PendaftaranTerkonfirmasiMail;
use App\Support\EmailBrand;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\MembuatDataEmailL8;
use Tests\TestCase;

/**
 * L-8 email: blok bantuan dan identitas lembaga (config/email_brand.php).
 *
 * Kontak yang tampil hanya yang SUDAH ADA di repo: email bantuan (layout email lama), WhatsApp dari ADMIN_WHATSAPP (tautan DAN nomor tampil
 * dari sumber yang sama; disembunyikan bila kosong, tanpa nomor tiruan), jam layanan dari footer web dan alamat resmi dari pemilik (Grha Trilogika, Jl. Ontoseno No. 47, kode pos 55291). Tidak ada email pribadi
 * pemilik. Nilai bawaan config diperiksa terhadap sumbernya supaya tidak ada yang dikarang.
 */
class EmailL8KontakDanKonfigTest extends TestCase
{
    use MembuatDataEmailL8;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pasangLingkunganEmail();
    }

    protected function tearDown(): void
    {
        $this->lepasLingkunganEmail();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ WhatsApp

    public function test_whatsapp_kosong_menghilangkan_barisnya_di_html_dan_teks_tetapi_email_tetap_ada(): void
    {
        config(['program_pages.admin_whatsapp' => '']);

        foreach (['konfirmasi-lampiran', 'konfirmasi-tanpa-lampiran', 'kwitansi-susulan'] as $bentuk) {
            $mail = $this->suratContoh($bentuk);
            $html = $mail->render();
            $teks = $this->teksPolos($mail);

            $this->assertStringNotContainsString('wa.me', $html.$teks, $bentuk);
            $this->assertStringNotContainsString('WhatsApp', $html.$teks, $bentuk);
            $this->assertStringContainsString('mailto:support@trilogikaedutama.id', $html);
            $this->assertStringContainsString('Email: support@trilogikaedutama.id', $teks);
            $this->assertStringContainsString('Jam layanan', $html);
        }
    }

    public function test_whatsapp_terisi_memakai_nomor_yang_sama_di_tautan_dan_teks(): void
    {
        config(['program_pages.admin_whatsapp' => '6285701246319']);

        foreach (['konfirmasi-lampiran', 'kwitansi-susulan'] as $bentuk) {
            $mail = $this->suratContoh($bentuk);
            $html = $mail->render();
            $teks = $this->teksPolos($mail);

            $this->assertStringContainsString('<a href="https://wa.me/6285701246319"', $html);
            $this->assertStringContainsString('+62 857 0124 6319', $this->teksTerbaca($html));
            $this->assertStringContainsString('WhatsApp: +62 857 0124 6319 (https://wa.me/6285701246319)', $teks);
        }
    }

    /** @return array<string, array{string, ?string}> */
    public static function nomorWhatsapp(): array
    {
        return [
            'nomor admin contoh' => ['6285701246319', '+62 857 0124 6319'],
            'dengan plus dan strip' => ['+62 857-0124-6319', '+62 857 0124 6319'],
            'nomor lebih panjang' => ['628123456789012', '+62 812 3456 789012'],
            'terlalu pendek untuk dikelompokkan' => ['62811223344', '+62811223344'],
            'kosong' => ['', null],
            'hanya spasi dan huruf' => ['  abc ', null],
        ];
    }

    #[DataProvider('nomorWhatsapp')]
    public function test_format_nomor_whatsapp_tampil(string $isi, ?string $tampil): void
    {
        config(['program_pages.admin_whatsapp' => $isi]);

        $this->assertSame($tampil, EmailBrand::whatsappTampil());
    }

    public function test_nomor_tampil_dan_tautan_selalu_dari_digit_yang_sama(): void
    {
        foreach (['6285701246319', '+62 857-0124-6319', '628123456789012'] as $isi) {
            config(['program_pages.admin_whatsapp' => $isi]);

            $tautan = \App\Support\ProgramContent::whatsappUrl();
            $this->assertNotNull($tautan);
            $this->assertSame(preg_replace('/\D+/', '', $isi), substr($tautan, strlen('https://wa.me/')));
            $this->assertSame(preg_replace('/\D+/', '', $isi), preg_replace('/\D+/', '', (string) EmailBrand::whatsappTampil()));
        }
    }

    // ------------------------------------------------------------------ tautan sosial

    public function test_tautan_sosial_tidak_tampil_bawaan_dan_tampil_bila_dinyalakan(): void
    {
        $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh(100));

        config(['email_brand.sosial_tampil' => false]);
        $mati = $mail->render();
        $this->assertStringNotContainsString('instagram.com', $mati);
        $this->assertStringNotContainsString('facebook.com', $mati);
        $this->assertStringNotContainsString('tiktok.com', $mati);
        $this->assertStringNotContainsString('Ikuti kami', $mati);

        config(['email_brand.sosial_tampil' => true]);
        $nyala = $mail->render();
        $this->assertStringContainsString('href="https://www.instagram.com/trilogikaedutama"', $nyala);
        $this->assertStringContainsString('href="https://www.facebook.com/trilogikaedutama?locale=id_ID"', $nyala);
        $this->assertStringContainsString('href="https://www.tiktok.com/@trilogikaedutama"', $nyala);
        $this->assertStringContainsString('Ikuti kami', $nyala);
    }

    public function test_bawaan_config_sosial_tampil_adalah_mati(): void
    {
        $config = require base_path('config/email_brand.php');

        $this->assertFalse($config['sosial_tampil'], 'Email transaksional tanpa ajakan promosi: tautan sosial mati kecuali EMAIL_BRAND_SOSIAL=true.');
    }

    // ------------------------------------------------------------------ nilai kosong menyembunyikan baris

    public function test_nilai_kosong_menyembunyikan_barisnya_tanpa_nilai_tiruan(): void
    {
        config(['email_brand.alamat' => '', 'email_brand.jam_layanan' => '', 'email_brand.tagline' => '', 'email_brand.deskripsi' => '']);
        $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh(100));
        $html = $mail->render();
        $teks = $this->teksPolos($mail);

        $this->assertStringNotContainsString('Jam layanan', $html.$teks);
        $this->assertStringNotContainsString('Ontoseno', $html.$teks);
        $this->assertStringNotContainsString('Grha Trilogika,', $html.$teks);
        $this->assertStringNotContainsString('Pembelajaran dan pengembangan kompetensi SDM', $html);
        $this->assertStringNotContainsString('Platform pembelajaran', $html);
        $this->assertStringContainsString('support@trilogikaedutama.id', $html, 'Email bantuan tetap ada.');
    }

    public function test_email_bantuan_kosong_menghilangkan_semua_tautan_mailto(): void
    {
        config(['email_brand.email_bantuan' => '']);
        $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh(100));

        $this->assertStringNotContainsString('mailto:', $mail->render());
        $this->assertStringNotContainsString('Email: ', $this->teksPolos($mail));
    }

    public function test_nama_lembaga_dari_config_dipakai_di_header_footer_alt_dan_hak_cipta_dan_tidak_bergantung_app_name(): void
    {
        config(['app.name' => 'Laravel', 'email_brand.nama' => 'Lembaga Uji Nusantara']);
        $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh(100));
        $html = $mail->render();
        $teks = $this->teksPolos($mail);

        $this->assertStringNotContainsString('Laravel', $html.$teks);
        $this->assertStringContainsString('alt="Logo Lembaga Uji Nusantara"', $html);
        $this->assertMatchesRegularExpression('/&copy; \d{4} Lembaga Uji Nusantara\. Semua hak dilindungi\./', $html, 'Nama dari config; tahunnya dikunci EmailL8TahunFooterTest.');
        $this->assertStringContainsString('Email ini dikirim otomatis karena Anda menyelesaikan pembayaran di LMS Lembaga Uji Nusantara.', $this->teksTerbaca($html));
        $this->assertMatchesRegularExpression('/^\(c\) \d{4} Lembaga Uji Nusantara\. Semua hak dilindungi\.$/m', $teks);
        $this->assertSame(2, substr_count($html, '>Lembaga Uji Nusantara<'), 'Nama di header dan footer.');
        $this->assertSame(1, substr_count($html, 'Trilogika Edutama'), 'Satu-satunya nama tetap: salam penutup "Tim Trilogika Edutama" (sama dengan email lama).');
    }

    public function test_nama_lembaga_kosong_dari_env_jatuh_ke_bawaan(): void
    {
        putenv('EMAIL_BRAND_NAMA=');
        $_ENV['EMAIL_BRAND_NAMA'] = $_SERVER['EMAIL_BRAND_NAMA'] = '';

        try {
            $config = require base_path('config/email_brand.php');
            $this->assertSame('Trilogika Edutama', $config['nama']);
        } finally {
            putenv('EMAIL_BRAND_NAMA');
            unset($_ENV['EMAIL_BRAND_NAMA'], $_SERVER['EMAIL_BRAND_NAMA']);
        }
    }

    public function test_kontak_tidak_memuat_email_pribadi_atau_alamat_info_web(): void
    {
        foreach (['konfirmasi-lampiran', 'kwitansi-susulan'] as $bentuk) {
            $mail = $this->suratContoh($bentuk);
            $isi = $mail->render().$this->teksPolos($mail);

            $this->assertStringNotContainsString('info@trilogikaedutama.id', $isi, 'Satu email bantuan: support@ (kontak di email lama).');
            $this->assertStringNotContainsStringIgnoringCase('gmail.com', $isi);
        }
    }

    public function test_jam_layanan_dan_alamat_bawaan_ada_di_blok_bantuan_dan_footer(): void
    {
        $html = (new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh(100)))->render();
        $terbaca = $this->teksTerbaca($html);

        $this->assertStringContainsString('Jam layanan Senin sampai Jumat, 08.00 sampai 17.00', $terbaca);
        $this->assertStringContainsString('Grha Trilogika, Jl. Ontoseno No. 47, Jambon 01/21, Trihanggo, Gamping, Sleman, Daerah Istimewa Yogyakarta 55291', $terbaca);
        $this->assertStringContainsString('Butuh bantuan?', $terbaca);
    }

    // ------------------------------------------------------------------ alamat resmi dari pemilik

    public function test_alamat_bawaan_adalah_alamat_resmi_grha_trilogika_di_html_dan_teks_semua_bentuk_surat(): void
    {
        $resmi = 'Grha Trilogika, Jl. Ontoseno No. 47, Jambon 01/21, Trihanggo, Gamping, Sleman, Daerah Istimewa Yogyakarta 55291';
        $config = require base_path('config/email_brand.php');

        $this->assertSame($resmi, $config['alamat'], 'Bawaan config = alamat resmi dari pemilik.');

        foreach (self::bentukSurat() as [$bentuk]) {
            $mail = $this->suratContoh($bentuk);
            $html = $this->htmlSurat($mail);
            $teks = $this->teksPolos($mail);

            $this->assertStringContainsString($resmi, $this->teksTerbaca($html), "$bentuk: alamat resmi di HTML.");
            $this->assertStringContainsString($resmi, $teks, "$bentuk: alamat resmi di teks polos.");
            $this->assertStringNotContainsString('Jl. Kabupaten', $html.$teks, "$bentuk: alamat lama tidak boleh muncul.");
            $this->assertStringContainsString('Yogyakarta 55291', $this->teksTerbaca($html), "$bentuk: kode pos 55291 tampil di akhir alamat.");
        }
    }

    // ------------------------------------------------------------------ bawaan config disalin dari repo (tidak dikarang)

    public function test_bawaan_config_disalin_dari_footer_web_layout_email_lama_dan_tailwind(): void
    {
        $config = require base_path('config/email_brand.php');
        $footer = (string) file_get_contents(resource_path('views/components/frontend/footer.blade.php'));
        $layoutLama = (string) file_get_contents(resource_path('views/emails/layout/base.blade.php'));
        $tailwind = (string) file_get_contents(base_path('tailwind.config.js'));

        $this->assertStringContainsString($config['deskripsi'], $footer, 'Kalimat lembaga dari footer web.');
        $this->assertStringContainsString($config['email_bantuan'], $layoutLama, 'Email bantuan dari layout email lama.');
        foreach ($config['sosial'] as $tautan) {
            $this->assertStringContainsString($tautan, $footer, 'Tautan sosial dari footer web.');
        }
        // Footer web kini berbahasa Indonesia (permintaan pemilik 1 Januari 2027): jam layanan di web dan di email sama.
        $this->assertStringContainsString('Senin - Jumat', $footer);
        $this->assertStringContainsString('08.00 - 17.00', $footer);
        $this->assertSame('Senin sampai Jumat, 08.00 sampai 17.00', $config['jam_layanan'], 'Jam layanan footer web dalam kalimat untuk email.');

        $this->assertStringContainsString("primary: '".$config['warna']['merek']."'", $tailwind);
        $this->assertStringContainsString("'primary-dark': '".$config['warna']['merek_gelap']."'", $tailwind);
        $this->assertStringContainsString("secondary: '".$config['warna']['navy']."'", $tailwind);
    }

    public function test_layout_dan_templat_tidak_memakai_config_app_name(): void
    {
        $berkas = array_merge(
            glob(resource_path('views/emails/fms/*.blade.php')) ?: [],
            glob(resource_path('views/emails/brand/*.blade.php')) ?: [],
            [resource_path('views/emails/layout/brand.blade.php')],
        );

        foreach ($berkas as $jalur) {
            $this->assertStringNotContainsString('app.name', (string) file_get_contents($jalur), basename($jalur));
        }
    }

    public function test_email_susulan_dan_konfirmasi_memuat_blok_bantuan_yang_sama(): void
    {
        $konfirmasi = $this->teksTerbaca((new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh(100)))->render());
        $susulan = $this->teksTerbaca((new KwitansiSusulanMail(self::kelasTunggal(), self::pdfContoh(100)))->render());

        foreach (['Butuh bantuan? Tim kami siap membantu. Sebutkan nomor kwitansi KW-LMS-2027-000123 saat menghubungi kami.', 'Email support@trilogikaedutama.id', 'WhatsApp +62 857 0124 6319', 'Jam layanan Senin sampai Jumat, 08.00 sampai 17.00'] as $potongan) {
            $this->assertStringContainsString($potongan, $konfirmasi);
            $this->assertStringContainsString($potongan, $susulan);
        }
    }
}
