<?php

namespace Tests\Feature\Kelas;

use App\Models\Certificate;
use App\Models\CourseGrade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Kelas\Concerns\MembangunKelasHp;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16a (3.1, 3.2, 3.4): kerangka kelas yang nyaman di HP.
 *
 * Di bawah `lg` DOKUMEN yang bergulir (bukan kotak di dalam kartu), header satu baris menempel di atas, menu materi menjadi dialog
 * yang bisa dikunci, dan layar miring punya aturan CSS sendiri. Dari `lg` ke atas kerangka lama dipertahankan lewat pola
 * `lg:h-full lg:overflow-hidden`. Tes ini mengunci STRUKTUR yang membuat itu terjadi; ukurannya diukur harness Chromium
 * (docs/paket-e/harness-l16a/e2e.cjs). Nilai env(safe-area-inset-*) tidak dapat diuji di sini maupun di Chromium biasa (bernilai 0):
 * yang dikunci hanya bahwa aturannya ada.
 */
class KerangkaKelasHpTest extends TestCase
{
    use BuildsLmsFixtures;
    use MembangunKelasHp;
    use RefreshDatabase;

    /** Token kelas yang TIDAK boleh muncul tanpa awalan `lg:` pada rantai pembungkus kelas (kunci tinggi dan kotak gulir). */
    private const TOKEN_TERKUNCI = ['h-full', 'overflow-hidden', 'overflow-auto', 'overflow-y-auto', 'overflow-x-auto', 'overflow-scroll', 'overflow-y-scroll'];

    // ---------------------------------------------------------------- 3.1 Kerangka

    public function test_html_body_pembungkus_dan_main_memakai_pola_lg_bukan_h_full_overflow_hidden_polos(): void
    {
        $k = $this->kursusKelasHp();
        $xp = $this->domKelas($this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent());

        $pembungkus = $this->satu($xp, $this->berkelas('kelas-wadah', 'div'));
        foreach ([
            'html' => $this->satu($xp, '//html'),
            'body' => $this->satu($xp, '//body'),
            'pembungkus' => $pembungkus,
            'main' => $this->satu($xp, '//main'),
        ] as $nama => $elemen) {
            $token = $this->tokenKelas($elemen);
            foreach (self::TOKEN_TERKUNCI as $terlarang) {
                $this->assertNotContains($terlarang, $token, "<{$nama}> memasang `{$terlarang}` tanpa awalan lg: (dokumen tidak bisa bergulir di HP).");
            }
        }

        $this->assertContains('lg:h-full', $this->tokenKelas($this->satu($xp, '//html')));
        $body = $this->tokenKelas($this->satu($xp, '//body'));
        $this->assertContains('lg:h-full', $body);
        $this->assertContains('lg:overflow-hidden', $body);
        $this->assertContains('lg:h-full', $this->tokenKelas($pembungkus));
        $this->assertContains('lg:overflow-hidden', $this->tokenKelas($this->satu($xp, '//main')));
    }

    public function test_rantai_leluhur_tombol_selesai_tidak_punya_overflow_atau_tinggi_terkunci_tanpa_awalan_lg(): void
    {
        $k = $this->kursusKelasHp(['teks']);
        $xp = $this->domKelas($this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent());

        $tombol = $this->satu($xp, $this->denganAtribut('button', 'wire:click', 'toggleComplete'));
        $rantai = $this->leluhur($tombol);
        $this->assertGreaterThan(6, count($rantai), 'Rantai leluhur terlalu pendek: struktur halaman berubah.');

        foreach ($rantai as $leluhur) {
            $token = $this->tokenKelas($leluhur);
            foreach (self::TOKEN_TERKUNCI as $terlarang) {
                $this->assertNotContains(
                    $terlarang,
                    $token,
                    "Leluhur <{$leluhur->nodeName} class=\"{$leluhur->getAttribute('class')}\"> memasang `{$terlarang}` tanpa lg: (sticky bar bawah mati di HP)."
                );
            }
        }
    }

    public function test_meta_viewport_memakai_viewport_fit_cover_tanpa_user_scalable_atau_maximum_scale(): void
    {
        $k = $this->kursusKelasHp();
        $xp = $this->domKelas($this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent());

        $isi = $this->satu($xp, '//meta[@name="viewport"]')->getAttribute('content');
        $this->assertStringContainsString('width=device-width', $isi);
        $this->assertStringContainsString('initial-scale=1', $isi);
        $this->assertStringContainsString('viewport-fit=cover', $isi);
        // Peserta harus tetap bisa memperbesar halaman (aturan main 6).
        $this->assertStringNotContainsString('user-scalable', $isi);
        $this->assertStringNotContainsString('maximum-scale', $isi);
    }

    public function test_header_hp_52px_menempel_dengan_tombol_materi_berlabel_dan_baris_menu_materi_hilang(): void
    {
        $k = $this->kursusKelasHp(['teks']);
        $html = $this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent();
        $xp = $this->domKelas($html);

        $header = $this->tokenKelas($this->satu($xp, '//header'));
        foreach (['kelas-header', 'sticky', 'top-0', 'h-[52px]', 'z-30', 'lg:static', 'lg:h-16', 'flex-shrink-0'] as $token) {
            $this->assertContains($token, $header, "Header kelas kehilangan token `{$token}`.");
        }
        // Safe area kiri-kanan untuk iPhone berponi saat miring.
        $this->assertStringContainsString('env(safe-area-inset-left)', $this->satu($xp, '//header')->getAttribute('class'));
        $this->assertStringContainsString('env(safe-area-inset-right)', $this->satu($xp, '//header')->getAttribute('class'));

        // Tombol Materi: tombol sungguhan, berlabel, mengendalikan panel, target sentuh >= 44 px.
        $materi = $this->satu($xp, '//button[@id="tombol-materi"]');
        $this->assertSame('Materi', trim($materi->textContent));
        $this->assertSame('menu-materi', $materi->getAttribute('aria-controls'));
        $this->assertSame('dialog', $materi->getAttribute('aria-haspopup'));
        $this->assertSame('button', $materi->getAttribute('type'));
        $this->assertContains('min-h-[44px]', $this->tokenKelas($materi));
        $this->assertSame(1, $xp->query('//*[@id="tombol-materi"]')->length, 'id tombol-materi ganda.');

        // Baris "Menu Materi" yang terpisah sudah dilebur ke header.
        $this->assertStringNotContainsString('Menu Materi', $html);

        // Judul pelajaran di header HP (lg:hidden); judul desktop "Ruang Kelas" hanya dari lg.
        $judulHp = $this->satu($xp, '//header//div[contains(concat(" ", normalize-space(@class), " "), " lg:hidden ")]//h1');
        $this->assertSame('Materi Teks Uji', trim($judulHp->textContent));
        $this->assertContains('truncate', $this->tokenKelas($judulHp));
        $subjudul = $this->satu($xp, '//header//div[contains(concat(" ", normalize-space(@class), " "), " lg:hidden ")]//p');
        $this->assertSame('Modul Uji Satu', trim($subjudul->textContent));
        $judulDesktop = $this->satu($xp, '//header//h1[contains(concat(" ", normalize-space(@class), " "), " lg:block ")]');
        $this->assertContains('hidden', $this->tokenKelas($judulDesktop));
        $this->assertSame('Ruang Kelas', trim($judulDesktop->textContent));

        // Nama lengkap disembunyikan di HP tetapi tetap terbaca pembaca layar; inisial tetap tampil.
        $nama = $this->satu($xp, '//header//span[contains(concat(" ", normalize-space(@class), " "), " sr-only ")]');
        $this->assertContains('lg:not-sr-only', $this->tokenKelas($nama));
        $this->assertSame($k['siswa']->name, trim($nama->textContent));
        $this->assertStringContainsString(mb_substr($k['siswa']->name, 0, 1), $this->satu($xp, '//header//div[contains(@class,"bg-primary")]')->textContent);

        // Tombol kembali: tombol ikon berlabel, 44 px.
        $kembali = $this->satu($xp, '//header//a[@aria-label="Kembali ke dashboard"]');
        $this->assertContains('h-11', $this->tokenKelas($kembali));
        $this->assertContains('w-11', $this->tokenKelas($kembali));
    }

    public function test_judul_header_untuk_tes_tugas_akhir_dan_kursus_tanpa_pelajaran(): void
    {
        $k = $this->kursusKelasHp();

        foreach (['pre-test' => 'Pre-Test', 'post-test' => 'Post-Test', 'final-assignment' => 'Tugas Akhir'] as $irisan => $judul) {
            $xp = $this->domKelas($this->halamanKelas($k['siswa'], $k['course'], $irisan)->getContent());
            $this->assertSame($judul, trim($this->satu($xp, '//header//div[contains(concat(" ", normalize-space(@class), " "), " lg:hidden ")]//h1')->textContent), $irisan);
            $this->assertSame('Kursus Uji Kelas HP', trim($this->satu($xp, '//header//div[contains(concat(" ", normalize-space(@class), " "), " lg:hidden ")]//p')->textContent), $irisan);
        }

        // Kursus tanpa satu pun pelajaran: kelas tetap terbuka, header memuat judul kursus.
        $kosong = $this->makeCourse(null, ['title' => 'Kursus Tanpa Pelajaran', 'slug' => 'kursus-tanpa-pelajaran']);
        $siswa = $this->makeUser('student');
        $this->enroll($siswa, $kosong);
        $html = $this->halamanKelas($siswa, $kosong)->getContent();
        $xp = $this->domKelas($html);
        $this->assertSame('Kursus Tanpa Pelajaran', trim($this->satu($xp, '//header//div[contains(concat(" ", normalize-space(@class), " "), " lg:hidden ")]//h1')->textContent));
        $this->assertSame(0, $xp->query('//*[@data-bar-pelajaran]')->length, 'Tanpa pelajaran tidak boleh ada bar navigasi.');
        $this->assertStringContainsString('Select a lesson to start learning', $html);
    }

    public function test_judul_lengkap_pelajaran_tetap_terbaca_di_hp_di_luar_header_yang_terpotong(): void
    {
        $k = $this->kursusKelasHp(['teks']);
        $xp = $this->domKelas($this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent());

        $blok = $this->satu($xp, '//*[@data-judul-pelajaran]');
        $this->assertContains('lg:hidden', $this->tokenKelas($blok));
        $this->assertStringContainsString('Materi Teks Uji', $blok->textContent);
        $this->assertStringContainsString('Module: Modul Uji Satu', $blok->textContent);
        // Tidak menambah <h1> kedua: judul halaman tetap satu di tiap ukuran (header HP atau blok kaki desktop).
        $this->assertSame(0, $xp->query('descendant::h1', $blok)->length);
    }

    public function test_pembungkus_tidak_memasang_min_h_screen_bersama_min_h_dvh(): void
    {
        // Di CSS hasil build min-h-screen terbit SESUDAH min-h-[100dvh], jadi vh akan menang dan dvh sia-sia. Pembungkus memakai kelas CSS
        // .kelas-wadah (vh lalu dvh dalam satu aturan).
        $k = $this->kursusKelasHp();
        $xp = $this->domKelas($this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent());

        $token = $this->tokenKelas($this->satu($xp, $this->berkelas('kelas-wadah', 'div')));
        $this->assertNotContains('min-h-screen', $token);
        $this->assertNotContains('min-h-[100dvh]', $token);
        $this->assertNotContains('h-screen', $token);

        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertMatchesRegularExpression('/\.kelas-wadah\s*\{[^}]*min-height:\s*100vh;[^}]*min-height:\s*100dvh;/s', $css);
    }

    public function test_video_tetap_wire_ignore_allowfullscreen_dan_selebar_layar_di_hp(): void
    {
        $k = $this->kursusKelasHp(['yt']);
        $html = $this->halamanKelas($k['siswa'], $k['course'], 'video-yt')->getContent();
        $xp = $this->domKelas($html);

        $video = $this->satu($xp, $this->berkelas('kelas-video', 'div'));
        $this->assertTrue($video->hasAttribute('wire:ignore'), 'Pembungkus video harus tetap wire:ignore (iframe tidak boleh dirender ulang).');
        $token = $this->tokenKelas($video);
        foreach (['-mx-4', 'w-[calc(100%+2rem)]', 'max-w-none', 'rounded-none', 'lg:mx-auto', 'lg:w-full', 'lg:max-w-6xl', 'lg:rounded-2xl', 'aspect-video'] as $t) {
            $this->assertContains($t, $token, "Pembungkus video kehilangan `{$t}`.");
        }
        $iframe = $this->satu($xp, '//iframe[@id="youtube-player"]');
        $this->assertTrue($iframe->hasAttribute('allowfullscreen'), 'allowfullscreen tidak boleh diubah.');
        $this->assertStringContainsString('fullscreen', $iframe->getAttribute('allow'));
        $this->assertSame(1, $xp->query('//iframe')->length, 'Iframe video harus tepat satu (tidak ada salinan kedua).');
    }

    public function test_kartu_isi_di_hp_tanpa_bingkai_dan_tanpa_padding_ganda(): void
    {
        $k = $this->kursusKelasHp(['teks']);
        $xp = $this->domKelas($this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent());

        $kartu = $this->tokenKelas($this->satu($xp, '//main//div[contains(concat(" ", normalize-space(@class), " "), " bg-white ") and contains(concat(" ", normalize-space(@class), " "), " lg:rounded-2xl ")]'));
        foreach (['lg:rounded-2xl', 'lg:shadow-sm', 'lg:border', 'lg:overflow-hidden'] as $t) {
            $this->assertContains($t, $kartu, "Kartu isi kehilangan `{$t}`.");
        }
        foreach (['rounded-2xl', 'shadow-sm', 'border', 'overflow-hidden'] as $t) {
            $this->assertNotContains($t, $kartu, "Kartu isi memasang `{$t}` tanpa lg: (bingkai di HP).");
        }

        // Padding ganda: pembungkus kolom utama tidak lagi memberi p-4 di HP; isi memakai satu padding 16 px (px-4 pada pembungkus isi).
        $isi = $this->tokenKelas($this->satu($xp, '//main//div[contains(concat(" ", normalize-space(@class), " "), " lg:rounded-2xl ")]/div[contains(concat(" ", normalize-space(@class), " "), " lg:overflow-y-auto ")]'));
        foreach (['px-4', 'pt-4', 'pb-0', 'lg:p-8', 'lg:overflow-y-auto'] as $t) {
            $this->assertContains($t, $isi, "Pembungkus isi kehilangan `{$t}`.");
        }
        $this->assertNotContains('overflow-y-auto', $isi, 'Kotak gulir di dalam kartu hanya boleh dari lg.');
        $this->assertNotContains('p-4', $isi);
    }

    public function test_main_dan_pembungkus_kolom_tidak_menyisakan_padding_p4_polos_di_hp(): void
    {
        $k = $this->kursusKelasHp(['teks']);
        $xp = $this->domKelas($this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent());

        // Kolom utama (M2): hanya safe area di HP; padding desktop tetap lewat lg:.
        $m2 = $this->tokenKelas($this->satu($xp, '//main//div[contains(@class,"pl-[env(safe-area-inset-left)]")]'));
        $this->assertNotContains('p-4', $m2);
        foreach (['pl-[env(safe-area-inset-left)]', 'pr-[env(safe-area-inset-right)]', 'lg:py-6', 'lg:pr-6', 'lg:pl-2'] as $t) {
            $this->assertContains($t, $m2, "Kolom utama kehilangan `{$t}`.");
        }
    }

    // ---------------------------------------------------------------- 3.2 Menu materi

    /** @return array<string, array{0: string, 1: list<string>}> irisan alamat, pelajaran yang belum selesai (Post-Test butuh semua selesai). */
    public static function halamanDenganPanel(): array
    {
        return [
            'pelajaran' => ['materi-teks', ['teks']],
            'pre-test' => ['pre-test', ['teks']],
            'post-test' => ['post-test', []],
            'tugas akhir' => ['final-assignment', []],
        ];
    }

    #[DataProvider('halamanDenganPanel')]
    public function test_panel_materi_adalah_dialog_di_hp_dengan_x_trap_tombol_x_berlabel_dan_penanda_aktif(string $irisan, array $belumSelesai): void
    {
        $akhirTautan = $irisan;
        $k = $this->kursusKelasHp($belumSelesai);
        $html = $this->halamanKelas($k['siswa'], $k['course'], $irisan)->getContent();
        $xp = $this->domKelas($html);

        $panel = $this->satu($xp, '//aside[@id="menu-materi"]');
        $this->assertSame(1, $xp->query('//*[@id="menu-materi"]')->length);
        // Atribut Alpine (nama berawalan : atau @) tidak selamat dari parser libxml; periksa teks HTML mentah milik <aside>.
        preg_match('/<aside id="menu-materi".*?>/s', $html, $m);
        $tagPanel = $m[0] ?? '';
        $this->assertStringContainsString('x-trap.noscroll.inert="isMobile && sidebarOpen"', $tagPanel, 'Fokus harus masuk dan terjebak di panel, gulir latar terkunci, latar aria-hidden.');
        $this->assertStringContainsString(":inert=\"isMobile && !sidebarOpen\"", $tagPanel, 'Panel tertutup harus inert (tidak bisa difokus lewat Tab).');
        // Peran dialog dipasang pada <div> di dalam <aside>, BUKAN pada <aside> itu sendiri: role="dialog" tidak diizinkan pada elemen
        // <aside> (axe aria-allowed-role). <aside> tetap landmark di desktop; isi dialog tetap seluruh kartu panel.
        $this->assertStringNotContainsString(':role', $tagPanel, 'role dialog tidak boleh dipasang pada <aside>.');
        $this->assertStringNotContainsString(':aria-modal', $tagPanel);
        $this->assertStringNotContainsString(':aria-label', $tagPanel);
        $this->assertSame(1, preg_match('/<aside id="menu-materi".*?>\s*<!--[^>]*-->\s*(<div\b[^>]*>)/s', $html, $dalam), 'Kartu panel harus anak langsung <aside>.');
        $this->assertStringContainsString(":role=\"isMobile ? 'dialog' : null\"", $dalam[1]);
        $this->assertStringContainsString(":aria-modal=\"isMobile ? 'true' : null\"", $dalam[1]);
        $this->assertStringContainsString(":aria-label=\"isMobile ? 'Menu materi' : null\"", $dalam[1]);
        $this->assertSame(1, substr_count($html, ":role=\"isMobile ? 'dialog' : null\""), 'Tepat satu dialog.');
        // Posisi awal di luar layar secara STATIS (tanpa menunggu Alpine) supaya panel tidak berkedip terbuka saat halaman dimuat.
        $this->assertContains('max-lg:-translate-x-full', $this->tokenKelas($panel));
        $this->assertStringContainsString('max-lg:!translate-x-0', $tagPanel, 'Keadaan terbuka harus menang atas posisi awal di luar layar.');
        $this->assertContains('lg:static', $this->tokenKelas($panel), 'Dari lg ke atas panel tetap kolom statis.');

        // Tombol X: sungguhan, berlabel, 44 px, hanya di HP.
        $x = $this->satu($xp, '//aside[@id="menu-materi"]//button[@aria-label="Tutup menu materi"]');
        $this->assertSame('button', $x->getAttribute('type'));
        foreach (['h-11', 'w-11', 'lg:hidden'] as $t) {
            $this->assertContains($t, $this->tokenKelas($x));
        }

        // Tepat satu tautan menandai halaman aktif, dan itu tautan ke halaman ini.
        $aktif = $xp->query('//aside[@id="menu-materi"]//a[@aria-current="page"]');
        $this->assertSame(1, $aktif->length, 'Harus tepat satu aria-current="page" di panel.');
        $this->assertStringEndsWith('/learn/'.$akhirTautan, $aktif->item(0)->getAttribute('href'));

        // Gulir daftar yang dikunci: daftar punya x-ref dan overscroll-contain (gulir tidak merembet ke halaman).
        $this->assertStringContainsString('x-ref="daftarMateri"', $html);
        $this->assertSame(1, $xp->query('//*[contains(concat(" ", normalize-space(@class), " "), " overscroll-contain ")]')->length);
    }

    public function test_panel_bisa_dibuka_dan_ditutup_lewat_tombol_materi_x_latar_dan_escape(): void
    {
        $k = $this->kursusKelasHp(['teks']);
        $html = $this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent();

        // Buka: tombol Materi di header menyiarkan peristiwa window yang didengar akar komponen kelas.
        $this->assertStringContainsString('@click="$dispatch(\'materi-buka\')"', $html);
        $this->assertStringContainsString('@materi-buka.window="bukaMateri()"', $html);
        // Gulir otomatis ke pelajaran aktif memakai selisih rect pada daftar (bukan scrollIntoView yang ikut menggulir halaman).
        $this->assertStringContainsString('gulirKeAktif()', $html);
        $this->assertStringContainsString('daftar.scrollTop +=', $html);
        $this->assertStringNotContainsString('scrollIntoView', $html);
        // Tutup: X, latar, Escape; semuanya lewat tutupMateri() yang mengembalikan fokus ke tombol Materi (iOS tidak memfokuskan tombol saat disentuh).
        $this->assertSame(2, substr_count($html, '@click="tutupMateri()"'), 'Tombol X dan latar menutup lewat tutupMateri().');
        $this->assertStringContainsString('@keydown.escape.window="if (isMobile && sidebarOpen) tutupMateri()"', $html);
        $this->assertStringContainsString("document.getElementById('tombol-materi')?.focus({ preventScroll: true })", $html);
        // Latar tidak menggulir halaman di belakangnya.
        $this->assertMatchesRegularExpression('/<div x-show="isMobile && sidebarOpen"[^>]*touch-none[^>]*aria-hidden="true"/s', $html);
        // Header tahu status panel (aria-expanded).
        $this->assertStringContainsString('@materi-status.window="terbuka = $event.detail"', $html);
        $this->assertStringContainsString("x-effect=\"\$dispatch('materi-status', isMobile && sidebarOpen)\"", $html);
    }

    public function test_isi_panel_lengkap_pada_kursus_lengkap(): void
    {
        $k = $this->kursusKelasHp();
        // Peserta lulus Post-Test, nilai akhir lulus, sertifikat terbit; masa akses tinggal beberapa hari (jendela perpanjangan).
        $this->makeCompletedGrade($k);
        \App\Models\Enrollment::where('user_id', $k['siswa']->id)->update(['expires_at' => now()->addDays(3)]);

        $html = $this->halamanKelas($k['siswa'], $k['course'], 'kuis-uji')->getContent();
        $xp = $this->domKelas($html);
        $panel = $this->satu($xp, '//aside[@id="menu-materi"]');
        $teks = preg_replace('/\s+/', ' ', $panel->textContent);

        foreach ([
            'Kursus Uji Kelas HP',          // judul kursus
            'lessons completed',            // progres
            'Akses berlaku s.d.',           // masa akses
            'Pre-Test',
            'Modul Uji Satu',
            'Video YouTube Uji', 'Video Unggahan Uji', 'Materi Teks Uji', 'Dokumen Uji', 'Tugas Uji', 'Kuis Uji',
            'Post-Test',
            'Tugas Akhir',
            'Syarat Kelulusan',
        ] as $diharapkan) {
            $this->assertStringContainsString($diharapkan, $teks, "Panel kehilangan: {$diharapkan}");
        }
        $this->assertSame(1, $xp->query('//aside[@id="menu-materi"]//a[@data-renew-access]')->length, 'Perpanjang Akses harus tetap ada.');
        $this->assertSame(1, $xp->query('//aside[@id="menu-materi"]//a[contains(@href,"/completed")]')->length, 'Tombol sertifikat harus tetap ada.');
        // Tautan Pre-Test, Post-Test, Tugas Akhir.
        foreach (['pre-test', 'post-test', 'final-assignment'] as $irisan) {
            $this->assertGreaterThanOrEqual(1, $xp->query('//aside[@id="menu-materi"]//a[substring(@href, string-length(@href) - '.(strlen($irisan) + 6).') = "/learn/'.$irisan.'"]')->length, "Tautan {$irisan} hilang dari panel.");
        }
    }

    // ---------------------------------------------------------------- tindak lanjut tinjauan: target sentuh dan ARIA

    public function test_target_sentuh_di_panel_menu_memenuhi_44_px_di_hp_tanpa_mengubah_desktop(): void
    {
        $k = $this->kursusKelasHp();
        \App\Models\Enrollment::where('user_id', $k['siswa']->id)->update(['expires_at' => now()->addDays(3)]);
        $xp = $this->domKelas($this->halamanKelas($k['siswa'], $k['course'], 'kuis-uji')->getContent());

        // "Perpanjang Akses" hanya setinggi satu baris teks 12 px (105x15 px) dan header modul 36 px: aksi berbayar utama di panel.
        // Hanya di bawah lg (awalan max-lg:), jadi desktop tidak berubah piksel demi piksel.
        $perpanjang = $this->tokenKelas($this->satu($xp, '//aside[@id="menu-materi"]//a[@data-renew-access]'));
        foreach (['max-lg:inline-flex', 'max-lg:min-h-[44px]', 'max-lg:items-center'] as $t) {
            $this->assertContains($t, $perpanjang, "Perpanjang Akses kehilangan `{$t}`.");
        }
        foreach (['inline-flex', 'min-h-[44px]', 'items-center'] as $polos) {
            $this->assertNotContains($polos, $perpanjang, "`{$polos}` tanpa max-lg: mengubah baris masa akses di desktop.");
        }

        $headerModul = $xp->query('//aside[@id="menu-materi"]//button[contains(@class, "justify-between") and contains(@class, "font-semibold")]');
        $this->assertGreaterThanOrEqual(1, $headerModul->length);
        foreach ($headerModul as $e) {
            $token = $this->tokenKelas($e);
            $this->assertContains('max-lg:min-h-[44px]', $token, 'Header modul 36 px di HP.');
            $this->assertNotContains('min-h-[44px]', $token);
        }
    }

    public function test_tombol_akun_tidak_mengaku_membuka_role_menu_yang_tidak_ada(): void
    {
        $k = $this->kursusKelasHp(['teks']);
        $html = $this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent();
        $xp = $this->domKelas($html);

        // Isi dropdown akun hanya tautan dan tombol biasa (tanpa role=menu/menuitem), jadi aria-haspopup="menu" menjanjikan navigasi panah yang
        // tidak ada. "true" setara "menu" menurut ARIA, tetapi di sini isinya tidak memenuhi pola menu; pakai nilai yang jujur.
        $akun = $this->satu($xp, '//header//button[@aria-haspopup and not(@id="tombol-materi")]');
        $this->assertSame('true', $akun->getAttribute('aria-haspopup'));
        $this->assertStringNotContainsString('aria-haspopup="menu"', $html);
        $this->assertStringNotContainsString('role="menu"', $html);
        $this->assertSame('dialog', $this->satu($xp, '//button[@id="tombol-materi"]')->getAttribute('aria-haspopup'));
    }

    public function test_pembungkus_materi_teks_yang_bisa_digulir_ke_samping_dapat_difokus_papan_ketik_dan_berlabel(): void
    {
        $k = $this->kursusKelasHp(['teks']);
        $html = $this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent();

        // max-lg:overflow-x-auto (S8: tabel lebar tidak melebarkan halaman) membuat wilayah gulir; axe scrollable-region-focusable menuntut
        // wilayah itu bisa difokus supaya pengguna papan ketik dan pembaca layar dapat menggulir tabel 734 px. Atribut dipasang lewat Alpine
        // hanya di HP (isMobile): di desktop wilayah tidak menggulir, jadi tidak ada perhentian Tab tambahan dan tidak ada landmark baru.
        $this->assertSame(1, preg_match('/<div class="w-full max-w-3xl mx-auto max-lg:overflow-x-auto"([^>]*)>/s', $html, $m), 'Pembungkus materi teks tidak ditemukan.');
        $this->assertStringContainsString(":tabindex=\"isMobile ? '0' : null\"", $m[1]);
        $this->assertStringContainsString(":role=\"isMobile ? 'region' : null\"", $m[1]);
        $this->assertMatchesRegularExpression('/:aria-label="isMobile \? \'[^\']+\' : null"/', $m[1]);
        $this->assertStringNotContainsString(' tabindex=', $m[0], 'tabindex statis menambah perhentian Tab di desktop.');
    }

    // ---------------------------------------------------------------- 3.1 Safe area, 3.4 layar miring

    public function test_safe_area_dipakai_pada_bar_bawah_panel_header_dan_kolom_utama(): void
    {
        $k = $this->kursusKelasHp(['teks']);
        $html = $this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent();
        $xp = $this->domKelas($html);

        $bar = $this->satu($xp, '//*[@data-bar-pelajaran]')->getAttribute('class');
        $this->assertStringContainsString('max-lg:pb-[max(0.5rem,env(safe-area-inset-bottom))]', $bar);

        $kartuPanel = $this->satu($xp, '//aside[@id="menu-materi"]/div')->getAttribute('class');
        $this->assertStringContainsString('pb-[max(1rem,env(safe-area-inset-bottom))]', $kartuPanel);
        $this->assertStringContainsString('pl-[max(1rem,env(safe-area-inset-left))]', $kartuPanel);

        $this->assertStringContainsString('env(safe-area-inset-left)', $this->satu($xp, '//header')->getAttribute('class'));
        $this->assertStringContainsString('env(safe-area-inset-right)', $this->satu($xp, '//header')->getAttribute('class'));
    }

    public function test_css_memuat_aturan_hp_miring_variabel_header_dan_tinggi_layar(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        // Aturan HP miring: dibatasi di bawah lg; header dan bar bawah tidak menempel; video dibatasi tinggi layar dengan rasio terjaga.
        $this->assertMatchesRegularExpression(
            '/@media \(orientation: landscape\) and \(max-height: 500px\) and \(max-width: 1023px\) \{.*?\}\s*\}/s',
            $css
        );
        // Kueri media yang sama dipakai dua kali (variabel di @layer base, lalu aturan HP miring di luar layer): ambil yang TERAKHIR.
        preg_match_all('/@media \(orientation: landscape\) and \(max-height: 500px\) and \(max-width: 1023px\) \{(?<isi>.*?)\n\}\n/s', $css, $m);
        $miring = (string) end($m['isi']);
        $this->assertStringContainsString('.kelas-header', $miring);
        $this->assertStringContainsString('.kelas-bar-bawah', $miring);
        $this->assertStringContainsString('position: static', $miring);
        $this->assertStringContainsString('.kelas-video', $miring);
        $this->assertStringContainsString('max-height: 100dvh', $miring);
        $this->assertStringContainsString('calc(100dvh * 16 / 9)', $miring, 'Rasio 16:9 dijaga lewat lebar, bukan lewat max-height saja.');
        // Utilitas bervarian (max-lg:sticky) terbit sesudah CSS biasa di berkas hasil build: tanpa awalan `body` aturan ini kalah.
        $this->assertStringContainsString('body .kelas-bar-bawah', $miring);
        $this->assertStringContainsString('body .kelas-header', $miring);
        $this->assertStringContainsString('body .kelas-video', $miring);

        // Variabel tinggi header: 52px di HP, 0 dari lg dan pada HP miring.
        $this->assertMatchesRegularExpression('/--kelas-header:\s*52px/', $css);
        $this->assertGreaterThanOrEqual(2, preg_match_all('/--kelas-header:\s*0px/', $css));
    }

    public function test_berkas_layout_kelas_tidak_mengunci_zoom_dan_tidak_memasang_kunci_tinggi_polos(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/classroom.blade.php'));

        // Hanya tag <meta viewport> yang dinilai (komentar Blade boleh menyebut kata itu untuk menjelaskan aturannya).
        preg_match_all('/<meta\s+name="viewport"[^>]*>/i', $layout, $meta);
        $this->assertCount(1, $meta[0]);
        $this->assertDoesNotMatchRegularExpression('/user-scalable|maximum-scale/i', $meta[0][0]);

        // Tidak ada atribut class pada layout atau show yang memasang h-full/overflow-hidden polos (tanpa awalan) pada rantai kelas.
        foreach (['layouts/classroom.blade.php', 'livewire/classroom/show.blade.php'] as $berkas) {
            $isi = file_get_contents(resource_path('views/'.$berkas));
            preg_match_all('/class="([^"]*)"/', $isi, $kelas);
            foreach ($kelas[1] as $nilai) {
                if (preg_match('/(^|\s)h-full(\s|$)/', $nilai) && preg_match('/(^|\s)overflow-hidden(\s|$)/', $nilai)) {
                    $this->fail("{$berkas}: class memasang h-full DAN overflow-hidden polos (kunci tinggi di HP): {$nilai}");
                }
            }
        }
    }

    public function test_elemen_hp_miring_ada_di_markup(): void
    {
        $k = $this->kursusKelasHp(['teks']);
        $xp = $this->domKelas($this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent());

        // Kelas pengait aturan HP miring ada di elemen yang benar.
        $this->assertContains('kelas-header', $this->tokenKelas($this->satu($xp, '//header')));
        $this->assertContains('kelas-bar-bawah', $this->tokenKelas($this->satu($xp, '//*[@data-bar-pelajaran]')));
    }

    // ---------------------------------------------------------------- Mode preview dan akses

    public function test_mode_preview_staf_menampilkan_banner_tanpa_bingkai_di_hp_dan_tautan_kembali_ke_panel(): void
    {
        $k = $this->kursusKelasHp();
        $admin = $this->makeUser('admin');

        $html = $this->halamanKelas($admin, $k['course'], 'materi-teks')->getContent();
        $xp = $this->domKelas($html);

        $this->assertStringContainsString('Mode Preview', $html);
        $banner = $this->tokenKelas($this->satu($xp, '//p[normalize-space()="Mode Preview"]/ancestor::div[contains(concat(" ", normalize-space(@class), " "), " bg-amber-50 ")][1]'));
        foreach (['max-lg:mb-0', 'max-lg:rounded-none', 'max-lg:border-x-0'] as $t) {
            $this->assertContains($t, $banner);
        }
        $this->assertSame(route('admin.dashboard'), $this->satu($xp, '//header//a[@aria-label="Kembali ke dashboard"]')->getAttribute('href'));

        // Peserta kembali ke dashboard peserta dan tidak melihat banner preview.
        $htmlSiswa = $this->halamanKelas($k['siswa'], $k['course'], 'video-yt')->getContent();
        $this->assertStringNotContainsString('Mode Preview', $htmlSiswa);
        $this->assertSame(route('dashboard'), $this->satu($this->domKelas($htmlSiswa), '//header//a[@aria-label="Kembali ke dashboard"]')->getAttribute('href'));
    }

    public function test_pesan_flash_menempel_di_bawah_header_di_hp(): void
    {
        $k = $this->kursusKelasHp();

        $html = $this->actingAs($k['siswa'])->withSession(['error' => 'Pesan uji'])->get(route('classroom.show', [$k['course']->slug, 'materi-teks']))->getContent();
        $xp = $this->domKelas($html);
        $flash = $this->tokenKelas($this->satu($xp, '//main//div[contains(@class,"bg-red-500") or contains(@class,"shadow-lg") and contains(@class,"-translate-x-1/2")]'));
        $this->assertContains('fixed', $flash);
        $this->assertContains('top-[calc(var(--kelas-header)+1rem)]', $flash);
        $this->assertContains('lg:absolute', $flash);
        $this->assertContains('lg:top-4', $flash);
    }

    /** Menyiapkan nilai akhir lulus + sertifikat untuk kursus uji (pola ClassroomCompletionModalTest). */
    private function makeCompletedGrade(array $k): void
    {
        $postTest = $k['postTest'];
        \App\Models\PostTestAttempt::create(['user_id' => $k['siswa']->id, 'post_test_id' => $postTest->id, 'score' => 90, 'passed' => true, 'started_at' => now(), 'completed_at' => now()]);
        app(\App\Services\GradingService::class)->updateCourseGrade($k['siswa']->id, $k['course']->id);
        $this->assertTrue((bool) CourseGrade::where('user_id', $k['siswa']->id)->value('passed'), 'Fixture: nilai akhir harus lulus.');
        app(\App\Services\CertificateService::class)->issueCertificateIfCompleted($k['siswa']->id, $k['course']->id);
        $this->assertSame(1, Certificate::where('user_id', $k['siswa']->id)->count(), 'Fixture: sertifikat harus terbit.');
    }
}
