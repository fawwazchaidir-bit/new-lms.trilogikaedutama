<?php

namespace Tests\Feature\Legal;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-20 (permintaan pemilik 1 Jan 2027): tautan "Kebijakan Privasi" sejajar dengan menu utama di navbar publik, di desktop dan di menu HP.
 *
 * Dua navbar publik, dan keduanya dicakup:
 *  - layout symposium (beranda, Tentang, katalog, promo, Pusat Bantuan): komponen `frontend/navbar` (desktop) dan `frontend/mobile-menu`
 *    (HP). Label beranda sudah berbahasa Indonesia (Beranda, Katalog Kelas, Tentang Kami, Bantuan, Masuk, Daftar; semula Inggris, diubah atas permintaan pemilik 1 Januari 2027), jadi item baru "sejajar dengan Katalog Kelas dan Bantuan".
 *  - layout program (halaman program, kebijakan, in-house): navbar ringkas dengan Katalog Kelas, Bantuan, lalu Masuk/Dasbor; menu HP
 *    memakai <details>.
 * Header checkout (langkah berurutan) sengaja tanpa menu dan tidak diubah. Navbar peserta dan admin (`components/user|admin/navbar`)
 * ada di area masuk, bukan navbar publik, dan tidak diubah; tautan footer yang sudah ada tetap ada.
 */
class NavbarKebijakanPrivasiTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course;
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    private function teks(DOMElement $a): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $a->textContent));
    }

    /** @return array<int, DOMElement> tautan (ekspresi XPath yang memilih elemen <a>) berurutan sesuai dokumen. */
    private function tautan(DOMXPath $xp, string $ekspresi): array
    {
        $hasil = [];
        foreach ($xp->query($ekspresi) as $a) {
            $hasil[] = $a;
        }

        return $hasil;
    }

    private const NAVBAR_SYMPOSIUM = '//header[@id="header"]//nav//a[@href]';

    /** Menu panel HP layout symposium: satu-satunya <nav> kolom (flex-col) di komponen frontend/mobile-menu. */
    private const MENU_HP_SYMPOSIUM = '//nav[contains(@class, "flex-col") and contains(@class, "space-y-4")]//a[@href]';

    private const NAVBAR_PROGRAM = '//header//nav[@aria-label="Menu utama"]//a[@href]';

    /** @param array<int, DOMElement> $tautan */
    private function labels(array $tautan): array
    {
        return array_map(fn (DOMElement $a) => $this->teks($a), $tautan);
    }

    /** Label tepat di sebelah $sebelum haruslah $sesudah, dan href-nya route('privacy'): "berdampingan dan berurutan". */
    private function assertBerdampingan(array $tautan, string $sebelum, string $sesudah, string $konteks): void
    {
        $label = $this->labels($tautan);
        $i = array_search($sebelum, $label, true);
        $this->assertNotFalse($i, "$konteks: tidak ada item '$sebelum' (ada: ".implode(' | ', $label).').');
        $this->assertSame($sesudah, $label[$i + 1] ?? null, "$konteks: '$sesudah' harus tepat sesudah '$sebelum' (ada: ".implode(' | ', $label).').');
        $this->assertSame(route('privacy'), $tautan[$i + 1]->getAttribute('href'), "$konteks: href '$sesudah' harus route('privacy').");
    }

    private function kelasItem(array $tautan, string $label): string
    {
        foreach ($tautan as $a) {
            if ($this->teks($a) === $label) {
                return (string) $a->getAttribute('class');
            }
        }
        $this->fail("Tidak ada item '$label'.");
    }

    // ------------------------------------------------------------ Beranda dan halaman layout symposium

    public function test_navbar_beranda_memuat_kebijakan_privasi_tepat_sesudah_help_dan_sebelum_tombol_masuk(): void
    {
        $xp = $this->xpath($this->get('/')->assertOk()->getContent());

        $menu = $this->tautan($xp, self::NAVBAR_SYMPOSIUM);
        $label = $this->labels($menu);
        // Urutan menu utama: Katalog Kelas sebelum Bantuan sebelum Kebijakan Privasi.
        $this->assertLessThan(array_search('Bantuan', $label, true), array_search('Katalog Kelas', $label, true));
        $this->assertBerdampingan($menu, 'Bantuan', 'Kebijakan Privasi', 'navbar beranda (desktop)');

        // Tombol Masuk (tamu) tetap sesudah menu, jadi urutan dokumen: Katalog Kelas, Bantuan, Kebijakan Privasi, Masuk.
        $semua = $this->labels($this->tautan($xp, '//header[@id="header"]//a[@href]'));
        $this->assertLessThan(array_search('Masuk', $semua, true), array_search('Kebijakan Privasi', $semua, true));
    }

    public function test_menu_hp_beranda_memuat_kebijakan_privasi_tepat_sesudah_help(): void
    {
        $xp = $this->xpath($this->get('/')->assertOk()->getContent());

        $hp = $this->tautan($xp, self::MENU_HP_SYMPOSIUM);
        $label = $this->labels($hp);
        $this->assertLessThan(array_search('Bantuan', $label, true), array_search('Katalog Kelas', $label, true));
        $this->assertBerdampingan($hp, 'Bantuan', 'Kebijakan Privasi', 'menu HP beranda');
        // Tombol masuk dan daftar di menu HP tetap sesudah item menu.
        $this->assertLessThan(array_search('Masuk', $label, true), array_search('Kebijakan Privasi', $label, true));
    }

    public function test_menu_beranda_berbahasa_indonesia_di_navbar_dan_menu_hp_untuk_tamu(): void
    {
        $xp = $this->xpath($this->get('/')->assertOk()->getContent());

        $navbar = $this->labels($this->tautan($xp, self::NAVBAR_SYMPOSIUM));
        $this->assertSame(['Beranda', 'Katalog Kelas', 'Tentang Kami', 'Bantuan', 'Kebijakan Privasi'], $navbar, 'Navbar desktop beranda.');

        // Tombol masuk dan daftar berada di header tetapi di luar <nav>.
        $header = $this->labels($this->tautan($xp, '//header[@id="header"]//a[@href]'));
        $this->assertSame(['Masuk', 'Daftar'], array_slice($header, -2), 'Tombol auth di header beranda.');
        $navbar = array_merge($navbar, array_slice($header, -2));

        $hp = $this->labels($this->tautan($xp, self::MENU_HP_SYMPOSIUM));
        $this->assertSame(['Beranda', 'Katalog Kelas', 'Tentang Kami', 'Bantuan', 'Kebijakan Privasi', 'Masuk', 'Daftar'], $hp, 'Menu HP beranda.');

        foreach (['Home', 'Courses', 'About', 'Help', 'Sign In', 'Sign Up'] as $inggris) {
            $this->assertNotContains($inggris, array_merge($navbar, $hp), "Label Inggris \"$inggris\" masih ada di menu beranda.");
        }
    }

    public function test_menu_pengguna_masuk_di_beranda_berbahasa_indonesia(): void
    {
        $html = $this->actingAs($this->makeUser('student'))->get('/')->assertOk()->getContent();
        $teks = (string) preg_replace('/\s+/u', ' ', strip_tags($html));

        foreach (['Dasbor', 'Ubah Profil', 'Keluar'] as $indonesia) {
            $this->assertStringContainsString($indonesia, $teks, "Menu pengguna memuat \"$indonesia\".");
        }
        foreach (['Edit Profile', 'Logout'] as $inggris) {
            $this->assertStringNotContainsString($inggris, $teks, "Menu pengguna tidak lagi memuat \"$inggris\".");
        }
    }

    public function test_nama_akun_di_navbar_beranda_dipotong_dan_nama_lengkap_aman_di_title(): void
    {
        $pengguna = $this->makeUser('student');
        $pengguna->forceFill(['name' => 'Muhammad "Fadh" <b>Nugroho</b> Wicaksono Pratama Hidayat'])->save();

        $html = $this->actingAs($pengguna)->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<span class="hidden md:block truncate max-w-\[8rem\]" title="Muhammad &quot;Fadh&quot; &lt;b&gt;Nugroho&lt;\/b&gt; Wicaksono Pratama Hidayat">/', $html, 'Nama dipotong (truncate + max-w-[8rem]) dan nama lengkap di title, ter-escape.');
        $this->assertStringNotContainsString('<b>Nugroho</b>', $html);
    }

    public function test_inisial_avatar_di_navbar_beranda_memakai_karakter_utuh_untuk_nama_non_ascii(): void
    {
        foreach (['Élodie Ñandú' => 'É', 'Ñoño Pérez' => 'Ñ', 'Ahmad Zaki' => 'A', '李小龍' => '李'] as $nama => $inisial) {
            $pengguna = $this->makeUser('student');
            $pengguna->forceFill(['name' => $nama])->save();

            $html = $this->actingAs($pengguna)->get('/')->assertOk()->getContent();

            $this->assertTrue(mb_check_encoding($html, 'UTF-8'), "$nama: halaman harus UTF-8 sah (tidak ada byte terpotong).");
            $this->assertMatchesRegularExpression('/<div\s[^>]*rounded-full[^>]*>\s*'.preg_quote($inisial, '/').'\s*<\/div>/u', $html, "$nama: inisial avatar \"$inisial\" utuh.");
        }
    }

    public function test_kelas_pemotong_nama_sudah_ada_di_css_yang_di_commit(): void
    {
        $css = (string) file_get_contents((string) glob(public_path('build/assets/app-*.css'))[0]);

        $this->assertStringContainsString('.max-w-\\[8rem\\]{max-width:8rem}', $css);
        $this->assertStringContainsString('.truncate{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}', $css);
        $this->assertCount(1, glob(public_path('build/assets/app-*.css')), 'Satu berkas CSS aplikasi di public/build (tanpa sisa hash lama).');
    }

    public function test_panel_menu_hp_beranda_dapat_digulir_supaya_tombol_masuk_tidak_terpotong_di_layar_pendek(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<div[^>]*class="[^"]*\bfixed right-0 top-0 h-full w-64\b[^"]*\boverflow-y-auto\b[^"]*"/s', $html, 'Panel menu HP tanpa overflow-y-auto memotong Masuk/Daftar di layar 409 sampai 448 px sejak ada item baru.');
    }

    public function test_item_baru_tidak_disembunyikan_lewat_atribut_atau_gaya(): void
    {
        $xp = $this->xpath($this->get('/')->assertOk()->getContent());
        $xpProgram = $this->xpath($this->get('/kebijakan-privasi')->assertOk()->getContent());

        $item = [
            $this->tautan($xp, self::NAVBAR_SYMPOSIUM),
            $this->tautan($xp, self::MENU_HP_SYMPOSIUM),
            $this->tautan($xpProgram, self::NAVBAR_PROGRAM),
        ];

        foreach ($item as $daftar) {
            $baru = array_values(array_filter($daftar, fn (DOMElement $a) => $this->teks($a) === 'Kebijakan Privasi'));
            $this->assertNotEmpty($baru, 'Item Kebijakan Privasi ada di navbar ini.');

            // Hanya tautan dan pembungkus langsungnya: panel menu HP sendiri memang bersembunyi lewat x-show sampai dibuka.
            foreach ($baru as $tautanBaru) {
                foreach ([$tautanBaru, $tautanBaru->parentNode] as $node) {
                    $this->assertInstanceOf(DOMElement::class, $node);
                    foreach (['hidden', 'x-show', 'aria-hidden'] as $atribut) {
                        $this->assertFalse($node->hasAttribute($atribut), "Item Kebijakan Privasi atau pembungkusnya memakai $atribut.");
                    }
                    $this->assertStringNotContainsString('display:none', preg_replace('/\s+/', '', $node->getAttribute('style')), 'Item disembunyikan lewat gaya.');
                }
            }
        }
    }

    public function test_item_baru_memakai_kelas_yang_sama_dengan_item_tetangga_di_navbar_dan_menu_hp_beranda(): void
    {
        $xp = $this->xpath($this->get('/')->assertOk()->getContent());

        $desktop = $this->tautan($xp, self::NAVBAR_SYMPOSIUM);
        $this->assertSame($this->kelasItem($desktop, 'Bantuan'), $this->kelasItem($desktop, 'Kebijakan Privasi'), 'Gaya navbar desktop.');

        $hp = $this->tautan($xp, self::MENU_HP_SYMPOSIUM);
        $this->assertSame($this->kelasItem($hp, 'Bantuan'), $this->kelasItem($hp, 'Kebijakan Privasi'), 'Gaya menu HP.');
    }

    public function test_halaman_symposium_lain_memuat_item_di_navbar_dan_menu_hp(): void
    {
        foreach (['/courses', '/about', '/help-center'] as $url) {
            $xp = $this->xpath($this->get($url)->assertOk()->getContent());

            $this->assertBerdampingan($this->tautan($xp, self::NAVBAR_SYMPOSIUM), 'Bantuan', 'Kebijakan Privasi', "$url (navbar)");
            $this->assertBerdampingan($this->tautan($xp, self::MENU_HP_SYMPOSIUM), 'Bantuan', 'Kebijakan Privasi', "$url (menu HP)");
        }
    }

    public function test_pengguna_masuk_melihat_item_yang_sama_di_navbar_beranda(): void
    {
        $xp = $this->xpath($this->actingAs($this->makeUser('student'))->get('/')->assertOk()->getContent());

        $this->assertBerdampingan($this->tautan($xp, self::NAVBAR_SYMPOSIUM), 'Bantuan', 'Kebijakan Privasi', 'beranda, pengguna masuk');
        $this->assertBerdampingan($this->tautan($xp, self::MENU_HP_SYMPOSIUM), 'Bantuan', 'Kebijakan Privasi', 'menu HP beranda, pengguna masuk');
    }

    // ------------------------------------------------------------ Layout program (navbar ringkas)

    public function test_navbar_program_memuat_kebijakan_privasi_sesudah_katalog_kelas_dan_bantuan_sebelum_masuk(): void
    {
        $course = $this->course();

        foreach (['/kebijakan-privasi', '/courses/'.$course->slug] as $url) {
            $xp = $this->xpath($this->get($url)->assertOk()->getContent());

            $navbar = $this->tautan($xp, self::NAVBAR_PROGRAM);
            $label = $this->labels($navbar);
            // Tiga item menu, lalu Masuk, lalu isi menu HP (<details>): Katalog Kelas, Bantuan, Kebijakan Privasi.
            $this->assertSame(['Katalog Kelas', 'Bantuan', 'Kebijakan Privasi', 'Masuk', 'Katalog Kelas', 'Bantuan', 'Kebijakan Privasi'], $label, "$url: urutan navbar program.");
            $this->assertBerdampingan($navbar, 'Bantuan', 'Kebijakan Privasi', "$url (navbar)");
        }
    }

    public function test_menu_hp_program_di_dalam_details_memuat_item_dan_memakai_kelas_tetangga(): void
    {
        $xp = $this->xpath($this->get('/kebijakan-privasi')->assertOk()->getContent());

        $hp = $this->tautan($xp, '//header//nav[@aria-label="Menu utama"]//details//a[@href]');
        $this->assertSame(['Katalog Kelas', 'Bantuan', 'Kebijakan Privasi'], $this->labels($hp));
        $this->assertBerdampingan($hp, 'Bantuan', 'Kebijakan Privasi', 'menu HP program');
        $this->assertSame($this->kelasItem($hp, 'Bantuan'), $this->kelasItem($hp, 'Kebijakan Privasi'), 'Gaya menu HP program (tinggi sentuh 44 px ikut).');
        $this->assertStringContainsString('min-h-[44px]', $this->kelasItem($hp, 'Kebijakan Privasi'));

        // Item menu desktop: kelas sama dengan Bantuan, yaitu tersembunyi di bawah lg (HP memakai menu <details>).
        $desktop = $this->tautan($xp, '//header//nav[@aria-label="Menu utama"]/a[@href]');
        $this->assertSame($this->kelasItem($desktop, 'Bantuan'), $this->kelasItem($desktop, 'Kebijakan Privasi'), 'Gaya navbar desktop program.');
        $this->assertStringContainsString('hidden lg:flex', $this->kelasItem($desktop, 'Kebijakan Privasi'));
    }

    public function test_pengguna_masuk_melihat_item_sebelum_tombol_dasbor_di_navbar_program(): void
    {
        $xp = $this->xpath($this->actingAs($this->makeUser('student'))->get('/kebijakan-privasi')->assertOk()->getContent());

        $label = $this->labels($this->tautan($xp, self::NAVBAR_PROGRAM));
        $this->assertSame(['Katalog Kelas', 'Bantuan', 'Kebijakan Privasi', 'Dasbor', 'Katalog Kelas', 'Bantuan', 'Kebijakan Privasi'], $label);
    }

    public function test_navbar_program_tidak_memakai_penanda_aktif_jadi_item_baru_pun_tidak(): void
    {
        $xp = $this->xpath($this->get('/kebijakan-privasi')->assertOk()->getContent());

        $navbar = $this->tautan($xp, self::NAVBAR_PROGRAM);
        // Navbar program tidak punya penanda halaman aktif di item mana pun (bukan di Katalog Kelas, bukan di Bantuan), jadi item baru
        // pun tidak; bila suatu hari penanda aktif ditambahkan ke navbar ini, tes ini mengingatkan untuk menerapkannya ke item baru juga.
        foreach ($navbar as $a) {
            $this->assertFalse($a->hasAttribute('aria-current'), 'Navbar program belum memakai aria-current: '.$this->teks($a));
        }
    }

    // ------------------------------------------------------------ Yang sengaja tidak berubah

    public function test_header_checkout_data_tetap_tanpa_menu_dan_tanpa_item_baru(): void
    {
        $course = $this->course();

        $html = $this->get('/checkout/'.$course->slug)->assertOk()->getContent();
        $xp = $this->xpath($html);

        $header = $xp->query('//header');
        $this->assertSame(1, $header->length);
        $this->assertSame([], $this->tautan($xp, '//header//nav//a'), 'Header checkout tidak punya menu.');
        $this->assertSame(0, $xp->query('//header//a[@href="'.route('privacy').'"]')->length, 'Header checkout tidak memuat tautan kebijakan.');
        $this->assertStringNotContainsString('Kebijakan Privasi', $this->teks($header->item(0)));
        // Tautan kebijakan di halaman ini tetap satu, yaitu baris persetujuan di atas tombol (L-20 sebelumnya), bukan di header.
        $this->assertSame(1, substr_count($html, 'data-privacy-consent'));
    }

    public function test_tautan_footer_kebijakan_privasi_tetap_ada_di_kedua_layout(): void
    {
        $course = $this->course();

        // Symposium: footer komponen frontend.
        $beranda = $this->xpath($this->get('/')->assertOk()->getContent());
        $footer = $this->labels($this->tautan($beranda, '//footer//a[@href]'));
        $this->assertContains('Kebijakan Privasi', $footer);
        $this->assertContains('Pusat Bantuan', $footer);
        $this->assertSame(route('privacy'), $beranda->query('//footer//a[normalize-space()="Kebijakan Privasi"]')->item(0)->getAttribute('href'));

        // Program: footer `data-program-footer` (tulisan "Kebijakan privasi", huruf kecil di p).
        $program = $this->xpath($this->get('/courses/'.$course->slug)->assertOk()->getContent());
        $this->assertSame(1, $program->query('//footer[@data-program-footer]//a[@href="'.route('privacy').'"]')->length);
        $this->assertContains('Bantuan', $this->labels($this->tautan($program, '//footer[@data-program-footer]//a[@href]')));
    }

    public function test_komponen_navbar_dan_menu_hp_dirender_sendiri_memuat_item_baru(): void
    {
        // Jalur render komponen langsung (tanpa layout), supaya tes tidak bergantung pada halaman tertentu.
        $navbar = $this->xpath(Blade::render('<x-frontend.navbar />'));
        $this->assertBerdampingan($this->tautan($navbar, '//nav//a[@href]'), 'Bantuan', 'Kebijakan Privasi', 'x-frontend.navbar');

        $menu = $this->xpath(Blade::render('<x-frontend.mobile-menu />'));
        $this->assertBerdampingan($this->tautan($menu, '//nav//a[@href]'), 'Bantuan', 'Kebijakan Privasi', 'x-frontend.mobile-menu');
    }

    // ------------------------------------------------------------ Penjaga

    public function test_setiap_navbar_publik_dengan_menu_bantuan_memuat_route_privacy_dan_navbar_area_masuk_dikecualikan(): void
    {
        $denganBantuan = [];
        $denganPrivasi = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $berkas) {
            if (! str_ends_with($berkas->getFilename(), '.blade.php')) {
                continue;
            }
            $nama = str_replace(resource_path('views').'/', '', $berkas->getPathname());
            $isi = (string) file_get_contents($berkas->getPathname());
            // Item menu utama berupa tautan berteks persis "Bantuan" (atau "Help" di navbar lama) (tautan "Pusat Bantuan" di footer dan kartu tidak dihitung).
            if (preg_match('#<a\b[^>]*>\s*(?:Help|Bantuan)\s*</a>#', $isi) === 1) {
                $denganBantuan[] = $nama;
                if (str_contains($isi, "route('privacy')")) {
                    $denganPrivasi[] = $nama;
                }
            }
        }

        sort($denganBantuan);
        sort($denganPrivasi);
        // Navbar yang memuat menu Bantuan: dua navbar publik (frontend desktop + menu HP, layout program) dan dua navbar area masuk.
        $this->assertSame([
            'components/admin/navbar.blade.php',
            'components/frontend/mobile-menu.blade.php',
            'components/frontend/navbar.blade.php',
            'components/user/navbar.blade.php',
            'layouts/program.blade.php',
        ], $denganBantuan);
        // Yang publik wajib memuat tautannya (navbar baru yang publik harus ikut); yang di area masuk sengaja tidak.
        $this->assertSame([
            'components/frontend/mobile-menu.blade.php',
            'components/frontend/navbar.blade.php',
            'layouts/program.blade.php',
        ], $denganPrivasi);
    }

    public function test_item_baru_tidak_menambah_kelas_tailwind_yang_belum_ada_di_css_yang_di_commit(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('public/build/manifest.json')), true);
        $css = (string) file_get_contents(base_path('public/build/'.$manifest['resources/css/app.css']['file']));
        $hilang = function (array $kelas) use ($css): array {
            $daftar = [];
            foreach ($kelas as $nilai) {
                foreach (preg_split('/\s+/', trim($nilai)) ?: [] as $token) {
                    if ($token !== '' && ! str_contains($css, '.'.preg_replace('/([^a-zA-Z0-9_-])/', '\\\\$1', $token))) {
                        $daftar[$token] = true;
                    }
                }
            }

            return array_keys($daftar);
        };
        $kelasItem = function (DOMXPath $xp, string $label): array {
            $kelas = [];
            // Navbar desktop (di <header>) dan menu HP layout symposium (komponen terpisah, di luar <header>).
            foreach ($xp->query('(//header//a | //nav[contains(@class, "flex-col") and contains(@class, "space-y-4")]//a)[normalize-space()="'.$label.'"]') as $a) {
                $kelas[] = $a->getAttribute('class');
            }

            return $kelas;
        };

        foreach (['/' => 'Bantuan', '/kebijakan-privasi' => 'Bantuan'] as $url => $tetangga) {
            $xp = $this->xpath($this->get($url)->assertOk()->getContent());
            $baru = $kelasItem($xp, 'Kebijakan Privasi');
            $lama = $kelasItem($xp, $tetangga);

            // Desktop dan menu HP: dua tempat, kelas persis sama dengan item tetangganya.
            $this->assertCount(2, $baru, "$url: item baru di navbar dan menu HP.");
            $this->assertSame($lama, $baru, "$url: kelas item baru harus sama dengan '$tetangga'.");
            // Tidak ada kelas yang hilang dari build selain yang sudah hilang pada tetangganya (navbar symposium memakai `font-sm`, kelas
            // yang memang tidak ada di Tailwind dan tidak berpengaruh; dibiarkan agar gaya sama). Jadi build tidak perlu diubah.
            $this->assertSame($hilang($lama), $hilang($baru), "$url: item baru tidak boleh membawa kelas Tailwind baru.");
        }
    }
}
