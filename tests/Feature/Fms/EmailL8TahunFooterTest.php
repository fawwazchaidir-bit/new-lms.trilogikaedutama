<?php

namespace Tests\Feature\Fms;

use App\Mail\KwitansiSusulanMail;
use App\Mail\PendaftaranTerkonfirmasiMail;
use App\Support\EmailBrand;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\MembuatDataEmailL8;
use Tests\TestCase;

/**
 * L-8 email: tahun hak cipta di footer mengikuti tanggal kirim, bukan angka yang tertulis di berkas. Permintaan pemilik 1 Januari 2027:
 * surat yang dikirim mulai tahun itu harus bertuliskan 2027. Waktu dibekukan dengan Carbon::setTestNow supaya tes tidak bergantung pada
 * hari tes dijalankan. Tahun dihitung di WIB, zona yang sama dengan semua tanggal di isi surat (bukan zona server: bawaan .env.example UTC).
 */
class EmailL8TahunFooterTest extends TestCase
{
    use MembuatDataEmailL8;

    private string $zonaAwal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->zonaAwal = date_default_timezone_get();
        $this->pasangLingkunganEmail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        date_default_timezone_set($this->zonaAwal);
        $this->lepasLingkunganEmail();

        parent::tearDown();
    }

    private function bekukan(string $waktuUtc): void
    {
        Carbon::setTestNow(Carbon::parse($waktuUtc, 'UTC'));
    }

    /** Teks footer hak cipta di HTML: satu-satunya kemunculan "&copy;" dan "Semua hak dilindungi" di surat. */
    private function footerHtml(string $html): string
    {
        $this->assertSame(1, substr_count($html, '&copy;'), 'Tepat satu tanda hak cipta di HTML.');
        $this->assertSame(1, preg_match('/&copy;\s*([^<]*?Semua hak dilindungi\.)/u', $html, $m), 'Baris hak cipta HTML ditemukan.');

        return '&copy; '.trim((string) preg_replace('/\s+/u', ' ', $m[1]));
    }

    private function footerTeks(string $teks): string
    {
        $this->assertSame(1, substr_count($teks, '(c) '), 'Tepat satu baris hak cipta di teks polos.');
        $this->assertSame(1, preg_match('/^\(c\) .*Semua hak dilindungi\.$/mu', $teks, $m), 'Baris hak cipta teks polos ditemukan.');

        return $m[0];
    }

    /** @return array<string, array{string, string, int}> */
    public static function bentukDanTahun(): array
    {
        $hasil = [];

        foreach (self::bentukSurat() as $nama => [$kode]) {
            $hasil["$nama, 5 Januari 2027"] = [$kode, '2027-01-05 03:00:00', 2027];
            $hasil["$nama, 1 Maret 2028"] = [$kode, '2028-03-01 03:00:00', 2028];
        }

        return $hasil;
    }

    #[DataProvider('bentukDanTahun')]
    public function test_tahun_footer_html_dan_teks_mengikuti_tanggal_kirim_di_semua_bentuk_surat(string $bentuk, string $waktuUtc, int $tahun): void
    {
        $this->bekukan($waktuUtc);
        $mail = $this->suratContoh($bentuk);
        $html = $this->htmlSurat($mail);
        $teks = $this->teksPolos($mail);

        $this->assertSame("&copy; $tahun Trilogika Edutama. Semua hak dilindungi.", $this->footerHtml($html));
        $this->assertSame("(c) $tahun Trilogika Edutama. Semua hak dilindungi.", $this->footerTeks($teks));
        $this->assertStringContainsString("© $tahun Trilogika Edutama. Semua hak dilindungi.", $this->teksTerbaca($html));
    }

    public function test_tahun_lama_tidak_tersisa_di_footer_setelah_pergantian_tahun(): void
    {
        $this->bekukan('2027-01-05 03:00:00');
        $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh());
        $html = $this->htmlSurat($mail);
        $teks = $this->teksPolos($mail);

        $this->assertStringNotContainsString('&copy; 2026', $html);
        $this->assertStringNotContainsString('(c) 2026', $teks);
        $this->assertStringNotContainsString('&copy; 2028', $html);
    }

    public function test_kwitansi_susulan_dan_konfirmasi_memakai_tahun_yang_sama(): void
    {
        $this->bekukan('2027-06-15 03:00:00');
        $konfirmasi = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh());
        $susulan = new KwitansiSusulanMail(self::kelasTunggal(), self::pdfContoh());

        $this->assertSame($this->footerHtml($this->htmlSurat($konfirmasi)), $this->footerHtml($this->htmlSurat($susulan)));
        $this->assertSame($this->footerTeks($this->teksPolos($konfirmasi)), $this->footerTeks($this->teksPolos($susulan)));
    }

    /** @return array<string, array{string, int}> */
    public static function batasTahunWib(): array
    {
        return [
            'detik terakhir 2026 WIB (31 Des 2026 23.59.59 WIB = 16.59.59 UTC)' => ['2026-12-31 16:59:59', 2026],
            'detik pertama 2027 WIB (1 Jan 2027 00.00.00 WIB = 31 Des 2026 17.00.00 UTC)' => ['2026-12-31 17:00:00', 2027],
            'pukul 01.00 WIB tanggal 1 Januari 2027 (18.00 UTC) sudah 2027' => ['2026-12-31 18:00:00', 2027],
            'detik terakhir 2027 WIB' => ['2027-12-31 16:59:59', 2027],
            'detik pertama 2028 WIB' => ['2027-12-31 17:00:00', 2028],
        ];
    }

    #[DataProvider('batasTahunWib')]
    public function test_pergantian_tahun_mengikuti_wib_walau_zona_server_utc(string $waktuUtc, int $tahun): void
    {
        date_default_timezone_set('UTC');
        $this->bekukan($waktuUtc);

        $this->assertSame($tahun, EmailBrand::tahun());
        $this->assertStringContainsString("&copy; $tahun Trilogika Edutama.", $this->htmlSurat($this->suratContoh('konfirmasi-lampiran')));
        $this->assertStringContainsString("(c) $tahun Trilogika Edutama.", $this->teksPolos($this->suratContoh('kwitansi-susulan')));
    }

    public function test_tahun_tidak_bergantung_zona_default_php(): void
    {
        $this->bekukan('2026-12-31 18:00:00');

        foreach (['UTC', 'Asia/Jakarta', 'Pacific/Auckland', 'America/Los_Angeles'] as $zona) {
            date_default_timezone_set($zona);

            $this->assertSame(2027, EmailBrand::tahun(), "Zona PHP $zona.");
        }
    }

    public function test_templat_tidak_menulis_tahun_mati_dan_tidak_memakai_date_bawaan_php(): void
    {
        $berkas = [
            'resources/views/emails/layout/brand.blade.php',
            'resources/views/emails/fms/pendaftaran-terkonfirmasi-teks.blade.php',
            'resources/views/emails/fms/kwitansi-susulan-teks.blade.php',
        ];

        foreach ($berkas as $jalur) {
            $isi = (string) file_get_contents(base_path($jalur));

            $this->assertStringContainsString('EmailBrand::tahun()', $isi, "$jalur memakai pembantu tahun.");
            $this->assertDoesNotMatchRegularExpression("/date\\(\\s*['\"]Y['\"]/", $isi, "$jalur tidak memakai date('Y') (tidak dapat dibekukan di tes, dan mengikuti zona server).");
            $this->assertDoesNotMatchRegularExpression('/(&copy;|©|\(c\))\s*(19|20)\d{2}\b/u', $isi, "$jalur tidak menulis tahun hak cipta sebagai angka mati.");
        }
    }
}
