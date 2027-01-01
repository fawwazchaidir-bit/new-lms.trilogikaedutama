<?php

namespace Tests\Feature\Fms;

use App\Mail\KwitansiSusulanMail;
use App\Mail\PendaftaranTerkonfirmasiMail;
use App\Services\Fms\KonfirmasiPendaftaran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\MembuatDataEmailL8;
use Tests\TestCase;

/**
 * L-8 email: keamanan isi. Nama pembeli dan judul kelas BEBAS diisi pengguna (nama saat mendaftar, judul oleh instruktur), jadi tidak boleh
 * menyuntikkan HTML, markdown, atau header ke email resmi. Email juga tidak boleh membuat atau membawa tautan token atur kata sandi (membuat
 * token baru menghapus token lama pembeli; tautan itu hanya dikirim jalur resminya, GuestAccountService).
 */
class EmailL8KeamananTest extends TestCase
{
    use MembuatDataEmailL8;
    use RefreshDatabase;

    private const NAMA_JAHAT = "Budi <script>alert(1)</script>\r\nBcc: korban@contoh.test [klik](http://jahat.test) **tebal**";

    private const JUDUL_JAHAT = 'Kelas A & B "pro" <img src=x onerror=alert(1)> \'kutip\'';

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

    private function jahat(): KonfirmasiPendaftaran
    {
        return self::kelasTunggal(['nama' => self::NAMA_JAHAT, 'judul' => self::JUDUL_JAHAT]);
    }

    public function test_tag_html_di_nama_dan_judul_di_escape_di_seluruh_html_termasuk_title_dan_preheader(): void
    {
        foreach ([new PendaftaranTerkonfirmasiMail($this->jahat(), self::pdfContoh(100)), new KwitansiSusulanMail($this->jahat(), self::pdfContoh(100))] as $mail) {
            $html = $mail->render();

            $this->assertStringNotContainsString('<script>alert', $html);
            $this->assertStringNotContainsString('<img src=x', $html);
            $this->assertStringNotContainsString('onerror=alert(1)>', str_replace('&lt;img src=x onerror=alert(1)&gt;', '', $html));
            $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
            $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);

            // <title> dan pre-header memuat judul/nama juga: keduanya lewat {{ }}.
            $this->assertSame(1, preg_match('#<title>(.*?)</title>#s', $html, $title));
            $this->assertStringNotContainsString('<img', $title[1]);
            $this->assertSame(0, preg_match('/<(script|img)\b[^>]*(onerror|alert)/i', $html), 'Tidak ada elemen bersenjata di HTML.');
        }
    }

    public function test_hanya_tag_yang_ditulis_templat_yang_ada_di_html(): void
    {
        $biasa = (new PendaftaranTerkonfirmasiMail(self::kelasTunggal(['nama' => 'Budi', 'judul' => 'Kelas A']), self::pdfContoh(100)))->render();
        $jahat = (new PendaftaranTerkonfirmasiMail($this->jahat(), self::pdfContoh(100)))->render();

        $hitung = static function (string $html): array {
            preg_match_all('/<([a-z0-9]+)\b/i', $html, $tag);
            $hasil = array_count_values(array_map('strtolower', $tag[1]));
            ksort($hasil);

            return $hasil;
        };

        $this->assertSame($hitung($biasa), $hitung($jahat), 'Nama dan judul jahat tidak boleh menambah satu elemen pun.');
    }

    public function test_markdown_di_nama_tidak_dirender(): void
    {
        $html = (new PendaftaranTerkonfirmasiMail($this->jahat(), self::pdfContoh(100)))->render();

        $this->assertStringNotContainsString('<a href="http://jahat.test"', $html);
        $this->assertStringNotContainsString('http://jahat.test"', $html);
        $this->assertStringNotContainsString('<strong>tebal</strong>', $html);
        $this->assertStringContainsString('[klik](http://jahat.test) **tebal**', $html, 'Ditampilkan apa adanya sebagai teks.');
    }

    public function test_baris_baru_di_nama_dan_judul_dibuang_dan_tidak_menjadi_header_email(): void
    {
        $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(['nama' => "Budi\r\nBcc: korban@contoh.test", 'judul' => "Judul\r\nBcc: korban@contoh.test\nSubject: palsu"]), self::pdfContoh(100));
        $pesan = $this->kirimKeArray($mail);

        $this->assertDoesNotMatchRegularExpression('/[\r\n]/', $mail->envelope()->subject);
        $this->assertSame('Pendaftaran terkonfirmasi – Judul Bcc: korban@contoh.test Subject: palsu', $mail->envelope()->subject);
        $this->assertSame([], $pesan->getBcc());
        $this->assertFalse($pesan->getHeaders()->has('Bcc'));
        $this->assertCount(1, iterator_to_array($pesan->getHeaders()->all('Subject'), false));
        $this->assertStringContainsString('Yth. Budi Bcc: korban@contoh.test, terima kasih.', $this->teksTerbaca($mail->render()));
    }

    public function test_teks_polos_memakai_ampersand_dan_kutip_apa_adanya_bukan_entitas(): void
    {
        $mail = new PendaftaranTerkonfirmasiMail($this->jahat(), self::pdfContoh(100));
        $teks = $this->teksPolos($mail);

        $this->assertStringContainsString('Kelas A & B "pro"', $teks);
        $this->assertStringContainsString("'kutip'", $teks);
        $this->assertStringNotContainsString('&amp;', $teks);
        $this->assertStringNotContainsString('&quot;', $teks);
        $this->assertStringNotContainsString('&#039;', $teks);
        $this->assertDoesNotMatchRegularExpression('/[\r\0]/', $teks);
    }

    public function test_nama_berkas_tetap_aman_walau_nomor_kwitansi_berisi_tag_dan_baris_baru(): void
    {
        $mail = new KwitansiSusulanMail(self::kelasTunggal(['nomor' => "KW<script>1\r\nBcc: x@y.test"]), self::pdfContoh(100));
        $nama = $this->kirimKeArray($mail)->getAttachments()[0]->getFilename();

        $this->assertMatchesRegularExpression('/^Kwitansi-[A-Za-z0-9._-]+\.pdf$/', $nama);
        $this->assertStringNotContainsString('<', $nama);
        $this->assertStringNotContainsString('@', $nama);
        $this->assertStringNotContainsString("\n", $nama);

        $html = $mail->render();
        $this->assertStringNotContainsString('<script>1', $html);
        $this->assertStringContainsString('KW&lt;script&gt;1 Bcc: x@y.test', $html, 'Nomor di HTML di-escape dan barisnya dilipat.');
    }

    public function test_judul_kelas_dalam_paket_di_escape_juga_di_teks_tautan(): void
    {
        $dto = new KonfirmasiPendaftaran(
            nama: 'Siti', email: 'siti@contoh.test', judul: 'Paket <b>X</b>', bundel: true,
            kelas: [['judul' => '<u onmouseover=alert(1)>Kelas 1</u>', 'url' => route('classroom.show', ['course' => 'k1']), 'masaAkses' => 'Akses <i>uji</i>.']],
            mulaiUrl: route('classroom.show', ['course' => 'k1']), nomorKwitansi: 'KW-1', metode: 'QRIS', nominal: 1000, dibayarPada: self::waktuBayarContoh(),
        );
        $html = (new PendaftaranTerkonfirmasiMail($dto, self::pdfContoh(100)))->render();

        $this->assertStringNotContainsString('<u onmouseover', $html);
        $this->assertStringNotContainsString('<b>X</b>', $html);
        $this->assertStringNotContainsString('<i>uji</i>', $html);
        $this->assertStringContainsString('&lt;u onmouseover=alert(1)&gt;Kelas 1&lt;/u&gt;', $html);
    }

    public function test_pengatur_arah_tulisan_dibuang_dan_byte_tidak_sah_tidak_mengosongkan_nama(): void
    {
        $dto = self::kelasTunggal(['nama' => "Rina \u{202E}gnirts\u{202C} Kus\u{2066}uma\u{2069}wardani", 'judul' => "Kelas \xC3\x28 Aman"]);

        $this->assertSame('Rina gnirts Kusumawardani', $dto->nama);
        $this->assertStringNotContainsString("\u{202E}", $dto->nama);
        $this->assertNotSame('', $dto->judul, 'Byte UTF-8 tidak sah tidak boleh mengosongkan judul diam-diam.');
        $this->assertStringContainsString('Kelas', $dto->judul);
        $this->assertStringContainsString('Aman', $dto->judul);

        $this->assertSame('Peserta', self::kelasTunggal(['nama' => " \r\n\t "])->nama, 'Nama kosong menjadi Peserta.');
    }

    public function test_dto_merapikan_spasi_dan_nomor_kosong_menjadi_null(): void
    {
        $dto = self::kelasTunggal(['nama' => "  Rina   \t Kus  ", 'judul' => "A\n\nB", 'nomor' => "  \r\n "]);

        $this->assertSame('Rina Kus', $dto->nama);
        $this->assertSame('A B', $dto->judul);
        $this->assertNull($dto->nomorKwitansi);
    }

    // ------------------------------------------------------------------ tautan

    /** @return list<string> */
    private function semuaHref(string $html): array
    {
        preg_match_all('/\bhref="([^"]+)"/', $html, $cocok);

        return array_values(array_unique(array_map(html_entity_decode(...), $cocok[1])));
    }

    #[DataProvider('bentukSurat')]
    public function test_tautan_hanya_dari_daftar_yang_diizinkan(string $bentuk): void
    {
        $mail = $this->suratContoh($bentuk);
        $diizinkan = [
            url('/'), route('help-center.index'), route('help-center.index', ['article' => 'kebijakan-privasi-trilogika-edutama']), route('about'),
            'mailto:support@trilogikaedutama.id', 'https://wa.me/6285701246319', route('login'), route('password.request'),
        ];
        $tautanKelas = $bentuk === 'konfirmasi-paket-40'
            ? array_map(fn (int $i): string => route('classroom.show', ['course' => "kelas-$i"]), range(1, 40))
            : [route('classroom.show', ['course' => 'teknik-fasilitasi'])];

        $href = $this->semuaHref($mail->render());

        $this->assertSame([], array_values(array_diff($href, $diizinkan, $tautanKelas)), "$bentuk: ada tautan di luar daftar.");
        foreach ($href as $alamat) {
            $this->assertStringNotContainsString('/checkout', $alamat, 'Email L-8 tidak menaut halaman checkout.');
            $this->assertStringNotContainsStringIgnoringCase('javascript:', $alamat);
        }
    }

    public function test_tautan_kelas_dari_route_classroom_show_dan_tidak_ada_tautan_token(): void
    {
        foreach (['konfirmasi-lampiran', 'konfirmasi-tanpa-lampiran', 'kwitansi-susulan'] as $bentuk) {
            $mail = $this->suratContoh($bentuk);
            $html = $mail->render();
            $teks = $this->teksPolos($mail);

            $this->assertDoesNotMatchRegularExpression('#reset-password|[?&]token=|/password/reset|signed|expires=|signature=#i', $html.$teks, "$bentuk: tautan token dilarang.");
        }

        $html = (new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh(100)))->render();
        $this->assertStringContainsString('href="'.route('classroom.show', ['course' => 'teknik-fasilitasi']).'"', $html);
    }

    public function test_email_akun_baru_tidak_membuat_token_dan_tidak_mengirim_notifikasi_reset(): void
    {
        Notification::fake();
        $sebelum = DB::table('password_reset_tokens')->count();

        $this->kirimKeArray(new PendaftaranTerkonfirmasiMail(self::tanpaNomor(), null), 'bagas.pratama@contoh.test');
        $this->kirimKeArray(new PendaftaranTerkonfirmasiMail(self::tanpaNomor(['nomor' => 'KW-9']), self::pdfContoh(100)), 'bagas.pratama@contoh.test');
        $this->kirimKeArray(new KwitansiSusulanMail(self::tanpaNomor(['nomor' => 'KW-9']), self::pdfContoh(100)), 'bagas.pratama@contoh.test');

        Notification::assertNothingSent();
        $this->assertSame($sebelum, DB::table('password_reset_tokens')->count(), 'Token reset pembeli tidak boleh tersentuh.');
    }

    public function test_kode_email_tidak_memanggil_broker_kata_sandi(): void
    {
        foreach (['app/Mail/PendaftaranTerkonfirmasiMail.php', 'app/Mail/KwitansiSusulanMail.php', 'app/Services/Fms/KonfirmasiPendaftaran.php', 'app/Support/EmailBrand.php'] as $berkas) {
            $kode = (string) file_get_contents(base_path($berkas));

            $this->assertDoesNotMatchRegularExpression('/Password::|sendResetLink|createToken|PasswordBroker|GuestAccountService|QueuedResetPassword|Http::|Storage::|file_put_contents|tempnam|Log::/', $kode, "$berkas menyentuh jalur yang dilarang.");
        }

        foreach (glob(resource_path('views/emails/{fms,brand}/*.blade.php'), GLOB_BRACE) ?: [] as $view) {
            $this->assertDoesNotMatchRegularExpression('/\{!!\s*\$(?!(nama|email|judul|item|kelas|nomorKwitansi|metode|nominal|dibayar|mulaiUrl|lampiran)\b)/', (string) file_get_contents($view), basename($view));
        }
    }

    public function test_templat_html_hanya_memakai_tanda_escape_dan_teks_polos_sengaja_memakai_tanda_mentah(): void
    {
        foreach (['pendaftaran-terkonfirmasi', 'kwitansi-susulan'] as $nama) {
            $view = (string) file_get_contents(resource_path("views/emails/fms/$nama.blade.php"));
            $this->assertStringNotContainsString('{!!', $view, "$nama (HTML) hanya boleh memakai {{ }}.");
        }
        foreach (['layout/brand', 'brand/tombol', 'brand/bantuan'] as $nama) {
            $view = (string) file_get_contents(resource_path("views/emails/$nama.blade.php"));
            // Satu-satunya {!! !!} di layout: baris pengisi pre-header (str_repeat berisi entitas tetap, tanpa nilai pengguna).
            $mentah = preg_match_all('/\{!!(.*?)!!\}/s', $view, $cocok) ? $cocok[1] : [];
            foreach ($mentah as $isi) {
                $this->assertMatchesRegularExpression('/^\s*str_repeat\(\'&#847;&zwnj;&nbsp;\', \d+\)\s*$/', $isi, "$nama: {!! !!} hanya untuk pengisi pre-header.");
            }
        }
        foreach (['pendaftaran-terkonfirmasi-teks', 'kwitansi-susulan-teks'] as $nama) {
            $this->assertStringContainsString('{!!', (string) file_get_contents(resource_path("views/emails/fms/$nama.blade.php")), "$nama (teks polos) memakai {!! !!} dengan sengaja.");
        }
    }
}
