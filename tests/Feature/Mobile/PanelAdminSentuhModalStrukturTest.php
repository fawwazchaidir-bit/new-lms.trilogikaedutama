<?php

namespace Tests\Feature\Mobile;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * L-16d (bagian A): panel admin dan instruktur di layar sentuh. Yang dijaga lewat BENTUK berkas (tanpa basis data):
 *
 *  - T13: tombol yang hanya muncul saat hover (`opacity-0 group-hover:opacity-100`) wajib punya penangkal `[@media(hover:none)]:opacity-100`
 *    di SELURUH `resources/views`, dan CSS hasil build yang di-commit memuat aturannya (hosting cPanel tanpa Node memakai public/build).
 *  - T14: kepala halaman menumpuk di bawah lg (`flex-col` + `lg:flex-row`), wadah tombol membungkus (`max-lg:flex-wrap`), tab Edit Kursus
 *    dapat digulir ke samping, tabel Nilai dibungkus `overflow-x-auto`, kolom pertama tabel panel menempel di bawah lg.
 *  - SortableJS: handle khusus, `delay: 150` hanya untuk sentuh.
 *  - Modal: dua kelas di app.css (`.modal-hp`, `.modal-hp-foot`), vh mendahului dvh, 19 modal memakainya.
 *
 * Semua kelas baru berawalan `max-lg:` (atau `lg:` untuk memulihkan nilai desktop): satu kelas tanpa awalan mengubah desktop (>= 1024 px),
 * dan itu hanya tertangkap oleh pembanding piksel di harness (docs/paket-e/harness-l16d). Angka sebenarnya di Chromium sentuh dibuktikan
 * harness itu, bukan tes ini.
 */
class PanelAdminSentuhModalStrukturTest extends TestCase
{
    private const PENANGKAL = '[@media(hover:none)]:opacity-100';

    /** Kelima lokasi `opacity-0 group-hover:opacity-100` di seluruh resources/views (jumlah per berkas). */
    private const LOKASI_HOVER = [
        'resources/views/livewire/admin/course-curriculum.blade.php' => 4,
        'resources/views/livewire/admin/help-center/article-manager.blade.php' => 1,
    ];

    // Modal panel admin: berkas => [jumlah panel yang memakai modal-hp, jumlah bilah aksi yang memakai modal-hp-foot].
    // bundle-manager DIKECUALIKAN: rute admin.bundles dikomentari di routes/web.php (kode mati, tidak terjangkau dari peramban).
    private const MODAL = [
        'category-manager' => [1, 1],
        'course-curriculum' => [2, 2],
        'course-manager' => [2, 1],
        'promo-code-manager' => [1, 1],
        'help-center/article-manager' => [1, 1],
        'help-center/category-manager' => [1, 1],
        'user-manager' => [1, 1],
        'lesson-submission-manager' => [1, 1],
        'submission-manager' => [1, 1],
        'post-test-manager' => [2, 2],
        'pre-test-manager' => [2, 2],
        'question-manager' => [2, 2],
        'transaction-manager' => [2, 2],
    ];

    private function baca(string $jalur): string
    {
        $isi = file_get_contents(base_path($jalur));
        $this->assertIsString($isi, "$jalur tidak terbaca");

        return $isi;
    }

    /** @return list<string> jalur relatif seluruh *.blade.php di resources/views */
    private function semuaBlade(): array
    {
        $hasil = [];
        $dasar = resource_path('views');

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dasar, \FilesystemIterator::SKIP_DOTS)) as $berkas) {
            if (str_ends_with($berkas->getFilename(), '.blade.php')) {
                $hasil[] = ltrim(str_replace(base_path(), '', $berkas->getPathname()), '/');
            }
        }
        sort($hasil);

        return $hasil;
    }

    private function cssBuild(): string
    {
        $manifest = json_decode((string) file_get_contents(public_path('build/manifest.json')), true);
        $css = file_get_contents(public_path('build/'.$manifest['resources/css/app.css']['file']));
        $this->assertIsString($css);

        return $css;
    }

    private function blok(string $teks, int $buka): string
    {
        $dalam = 0;
        for ($i = $buka, $n = strlen($teks); $i < $n; $i++) {
            if ($teks[$i] === '{') {
                $dalam++;
            } elseif ($teks[$i] === '}' && --$dalam === 0) {
                return substr($teks, $buka + 1, $i - $buka - 1);
            }
        }
        $this->fail('Kurung kurawal tidak seimbang.');
    }

    // ------------------------------------------------------------------ T13: tombol yang hanya muncul saat hover

    public function test_tidak_ada_opacity_0_group_hover_tanpa_penangkal_layar_sentuh(): void
    {
        $temuan = [];
        $tanpaPenangkal = [];

        foreach ($this->semuaBlade() as $jalur) {
            // Hanya atribut class statis; :class dan x-transition:*-start="opacity-0" (animasi masuk) bukan penyembunyian karena hover.
            preg_match_all('/(?<![:\w-])class="([^"]*)"/', $this->baca($jalur), $m);

            foreach ($m[1] as $kelas) {
                $token = preg_split('/\s+/', trim($kelas)) ?: [];

                if (in_array('opacity-0', $token, true) && in_array('group-hover:opacity-100', $token, true)) {
                    $temuan[$jalur] = ($temuan[$jalur] ?? 0) + 1;

                    if (! in_array(self::PENANGKAL, $token, true)) {
                        $tanpaPenangkal[] = $jalur;
                    }
                }
            }
        }

        // Jaminan penyisiran nyata: tepat lima lokasi yang diketahui (supaya tes tidak lulus kosong, dan pola baru terlihat).
        $this->assertSame(self::LOKASI_HOVER, $temuan, 'Lokasi opacity-0 group-hover:opacity-100 berubah: tiap lokasi baru WAJIB memakai '.self::PENANGKAL.' dan didaftar di sini.');
        $this->assertSame([], $tanpaPenangkal, 'Tombol hover-saja tanpa penangkal layar sentuh: di HP tombol tidak pernah tampak.');
    }

    public function test_tidak_ada_pola_hover_saja_lain_di_panel_admin(): void
    {
        // Pola lain yang juga menyembunyikan isi sampai hover: group-hover:block/flex/visible/inline* pada elemen hidden/invisible.
        $berkasPanel = array_filter($this->semuaBlade(), fn ($j) => str_contains($j, 'views/livewire/admin/')
            || str_contains($j, 'views/layouts/admin.blade.php')
            || str_contains($j, 'views/components/admin/')
            || str_contains($j, 'views/admin/'));
        $this->assertGreaterThan(30, count($berkasPanel), 'berkas panel admin ditemukan');

        $melanggar = [];
        foreach ($berkasPanel as $jalur) {
            if (preg_match('/group-hover:(block|flex|grid|visible|inline|inline-block|inline-flex)(?![\w-])/', $this->baca($jalur))) {
                $melanggar[] = $jalur;
            }
        }
        $this->assertSame([], $melanggar, 'group-hover yang memunculkan elemen (bukan sekadar warna) harus punya penangkal sentuh.');
    }

    public function test_css_build_memuat_penangkal_hover_none_sesudah_group_hover(): void
    {
        $css = $this->cssBuild();
        $pola = '@media(hover:none){.\\[\\@media\\(hover\\:none\\)\\]\\:opacity-100{opacity:1}}';

        $this->assertStringContainsString($pola, $css, 'Penangkal sentuh tidak ada di CSS hasil build (npm run build dari storage/framework/views kosong).');
        // Menang pada spesifisitas sama karena terbit PALING AKHIR: sesudah .opacity-0 dan sesudah .group:hover .group-hover:opacity-100.
        $this->assertGreaterThan(strrpos($css, '.group:hover .group-hover\\:opacity-100'), strpos($css, $pola));
        $this->assertGreaterThan(strpos($css, '.opacity-0{'), strpos($css, $pola));
    }

    // ------------------------------------------------------------------ T14: kepala halaman, tab, tabel

    /** @return array<string, array{0: string, 1: string}> */
    public static function kepalaHalaman(): array
    {
        return [
            'Kurikulum' => ['resources/views/livewire/admin/course-curriculum.blade.php', '<div class="flex flex-col max-lg:gap-4 lg:flex-row lg:items-center lg:justify-between">'],
            'Edit Kursus' => ['resources/views/admin/courses/edit.blade.php', '<div class="flex flex-col max-lg:gap-3 lg:flex-row lg:items-center lg:justify-between">'],
            'Nilai Peserta' => ['resources/views/livewire/admin/course-grade-viewer.blade.php', '<div class="flex flex-col max-lg:gap-3 lg:flex-row lg:items-center lg:justify-between mb-6">'],
            'Pengguna' => ['resources/views/livewire/admin/user-manager.blade.php', '<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-8">'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('kepalaHalaman')]
    public function test_kepala_halaman_menumpuk_di_bawah_lg_dan_baris_di_lg_ke_atas(string $jalur, string $kepala): void
    {
        $isi = $this->baca($jalur);
        $this->assertSame(1, substr_count($isi, $kepala), "$jalur: kepala halaman harus flex-col lalu lg:flex-row");
    }

    public function test_user_manager_tidak_memakai_md_flex_row_dan_kontrolnya_membungkus(): void
    {
        $isi = $this->baca('resources/views/livewire/admin/user-manager.blade.php');
        $this->assertStringNotContainsString('md:flex-row', $isi, 'md:flex-row membuat kontrol meluber di 640-1023 px; kepala beralih baris di lg');
        $this->assertStringContainsString('<div class="flex flex-col sm:flex-row max-lg:flex-wrap gap-4">', $isi);
    }

    public function test_wadah_tombol_kepala_membungkus_hanya_di_bawah_lg(): void
    {
        // Awalan max-lg: WAJIB: flex-wrap/gap polos mengubah desktop (1024-1440: tombol pecah dua baris), terukur pada purwarupa.
        $kurikulum = $this->baca('resources/views/livewire/admin/course-curriculum.blade.php');
        $this->assertStringContainsString('<div class="flex max-lg:flex-wrap items-center gap-2">', $kurikulum);
        $this->assertStringNotContainsString('<div class="flex flex-wrap items-center gap-2">', $kurikulum, 'flex-wrap tanpa awalan mengubah desktop');

        foreach (['category-manager', 'course-manager', 'promo-code-manager', 'help-center/article-manager', 'help-center/category-manager'] as $nama) {
            $isi = $this->baca("resources/views/livewire/admin/$nama.blade.php");
            $this->assertStringContainsString('<div class="flex items-center justify-between mb-8 max-lg:flex-wrap max-lg:gap-3">', $isi, "$nama: kepala halaman");
        }

        foreach (['post-test-manager', 'pre-test-manager'] as $nama) {
            $isi = $this->baca("resources/views/livewire/admin/$nama.blade.php");
            $this->assertStringContainsString('<div class="flex items-center justify-between mb-4 max-lg:flex-wrap max-lg:gap-2">', $isi, "$nama: kepala daftar soal");
        }
        $this->assertStringContainsString('<div class="flex items-center justify-between mb-4 max-lg:flex-wrap max-lg:gap-2">', $this->baca('resources/views/livewire/admin/question-manager.blade.php'));
    }

    public function test_tab_edit_kursus_dapat_digulir_dan_tab_aktif_bertanda_dan_digulirkan_ke_tampak(): void
    {
        $isi = $this->baca('resources/views/admin/courses/edit.blade.php');

        $this->assertMatchesRegularExpression('/<nav class="-mb-px flex flex-nowrap space-x-1 max-lg:overflow-x-auto" x-data\s+x-init="/', $isi);
        // $nextTick wajib: saat x-init berjalan induk masih x-cloak (display:none), ukuran belum ada dan gulir tidak berefek.
        $this->assertStringContainsString('$nextTick(', $isi);
        $this->assertStringContainsString("[aria-current=page]", $isi);
        $this->assertStringNotContainsString('.scrollIntoView(', $isi, 'scrollIntoView() ikut menggulir <main>; hanya nav yang boleh digulir.');

        // Empat tautan tab: tidak menyusut, tidak membungkus, dan masing-masing memegang aria-current untuk tab-nya sendiri.
        preg_match_all('/<a href="\{\{ route\(\'admin\.courses\.edit\'.*?border-b-2 font-medium text-sm transition-all/s', $isi, $tautan);
        $this->assertCount(4, $tautan[0]);
        foreach ($tautan[0] as $a) {
            $this->assertStringContainsString('inline-flex shrink-0 items-center gap-2 whitespace-nowrap', $a);
            $this->assertStringContainsString('aria-current="page"', $a);
        }
        foreach (['info', 'curriculum', 'submissions', 'lesson-submissions'] as $tab) {
            $this->assertSame(1, substr_count($isi, "@if(\$tabAktif === '$tab') aria-current=\"page\" @endif"), "tab $tab");
        }
    }

    public function test_tabel_nilai_dibungkus_overflow_x_auto_di_dalam_kotak_bersudut_bulat(): void
    {
        $isi = $this->baca('resources/views/livewire/admin/course-grade-viewer.blade.php');

        $this->assertMatchesRegularExpression(
            '/<div class="bg-white border border-gray-200 rounded-xl overflow-hidden">\s*<div class="overflow-x-auto">\s*<table /',
            $isi,
            'Tabel Nilai harus berada di dalam div.overflow-x-auto (dulu overflow-hidden saja: kolom Grade/Status/Aksi terpotong tanpa jalan keluar).'
        );
        $this->assertSame(1, substr_count($isi, '</table>'));
        $this->assertMatchesRegularExpression('/<\/table>\s*<\/div>\s*<\/div>\s*<div class="mt-4">/', $isi, 'penutup pembungkus tepat sesudah tabel');
    }

    public function test_kolom_pertama_tabel_panel_menempel_di_bawah_lg(): void
    {
        // Tabel yang BUKAN kartu (kartu = lingkup pelaksana B): kolom pertama menempel + bayangan tepi, tanpa JS.
        $tabel = [
            'course-manager' => 'Kursus',
            'promo-code-manager' => 'Kode',
            'fms-outbox' => 'Transaksi',
            'inhouse-request-manager' => 'Tanggal',
            'help-center/article-manager' => 'Judul',
            'dashboard' => 'Kursus',
            'course-grade-viewer' => 'Peserta',
        ];

        foreach ($tabel as $nama => $kolom) {
            $isi = $this->baca("resources/views/livewire/admin/$nama.blade.php");

            // Bayangan tepi (petunjuk gulir) pada th DAN td, di atribut class yang sama (mutan M21: dihapus dari salah satunya lolos bila hanya dicari di berkas).
            $bayangan = '(?=[^"]*max-lg:shadow-\[2px_0_4px_-2px_rgba\(0,0,0,0\.15\)\])';
            $th = preg_match_all('/<th class="'.$bayangan.'[^"]*max-lg:sticky max-lg:left-0 max-lg:z-\[1\][^"]*max-lg:bg-gray-50[^"]*">\s*'.$kolom.'/', $isi);
            $td = preg_match_all('/<td class="'.$bayangan.'[^"]*max-lg:sticky max-lg:left-0 max-lg:z-\[1\][^"]*max-lg:bg-white[^"]*"/', $isi);
            $this->assertSame(1, $th, "$nama: th kolom $kolom menempel dan berbayangan");
            $this->assertSame(1, $td, "$nama: td kolom pertama menempel dan berbayangan");
        }
    }

    // ------------------------------------------------------------------ SortableJS

    public function test_sortable_kurikulum_memakai_handle_delay_dan_hanya_sentuh(): void
    {
        $isi = $this->baca('resources/views/livewire/admin/course-curriculum.blade.php');

        $this->assertSame(1, substr_count($isi, 'new Sortable('));
        foreach (["handle: '.drag-handle'", 'animation: 150', 'delay: 150', 'delayOnTouchOnly: true', 'touchStartThreshold: 5'] as $opsi) {
            $this->assertSame(1, substr_count($isi, $opsi), "opsi Sortable: $opsi");
        }
        // Urutan disimpan lewat aksi Livewire yang sama (tidak diubah).
        $this->assertStringContainsString('$wire.updateLessonOrder(items)', $isi);

        // Handle sudah ada dan selalu tampak; di bawah lg 44 px dan lebih gelap (text-gray-300 hampir tak terlihat di sentuh).
        $this->assertStringContainsString('class="drag-handle flex items-center justify-center w-8 h-8 text-gray-300 hover:text-gray-500 flex-shrink-0 mr-2 max-lg:w-11 max-lg:h-11 max-lg:mr-0 max-lg:text-gray-500"', $isi);

        // SortableJS tetap tersedia di layout admin. Rapi-rapi B1: dulu CDN jsdelivr (`sortablejs@1.15.0/Sortable.min.js`), kini bundel lokal
        // (entri Vite admin-editor yang memasang window.Sortable); versi tetap 1.15.0 (dikunci RapiRapiBundelEditorTest).
        $this->assertStringContainsString("'resources/js/admin-editor.js'", $this->baca('resources/views/layouts/admin.blade.php'));
        $this->assertStringContainsString('window.Sortable = Sortable;', $this->baca('resources/js/admin-editor.js'));
    }

    public function test_aksi_pelajaran_kurikulum_44_px_di_bawah_lg_dan_baris_membungkus(): void
    {
        $isi = $this->baca('resources/views/livewire/admin/course-curriculum.blade.php');

        // Pratinjau, Ubah, Hapus: tiap tombol 44 px di bawah lg, pindah ke baris sendiri selebar penuh.
        $this->assertSame(3, preg_match_all('/class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400[^"]*group-hover:opacity-100 \[@media\(hover:none\)\]:opacity-100 max-lg:w-11 max-lg:h-11 max-lg:bg-white max-lg:border max-lg:border-gray-200 max-lg:text-gray-600"/', $isi));
        $this->assertStringContainsString('class="flex items-center gap-1 max-lg:w-full max-lg:justify-end max-lg:gap-2 max-lg:pt-2 max-lg:border-t max-lg:border-gray-100"', $isi);
        $this->assertStringContainsString('flex items-center justify-between max-lg:flex-wrap p-4 max-lg:p-3 bg-gray-50', $isi);
        // Tombol ubah/hapus modul 44 px di HP (dulu 40 px).
        $this->assertSame(2, substr_count($isi, ' max-lg:w-11 max-lg:h-11"'), 'ubah dan hapus modul');
    }

    // ------------------------------------------------------------------ Modal di HP (CSS)

    public function test_modal_hp_di_app_css_dalam_media_di_bawah_lg_dan_vh_mendahului_dvh(): void
    {
        $css = $this->baca('resources/css/app.css');

        $this->assertSame(1, preg_match('/\.modal-hp\s*\{/', $css, $m, PREG_OFFSET_CAPTURE), '.modal-hp harus ada tepat satu kali');
        $awalMedia = strrpos(substr($css, 0, $m[0][1]), '@media');
        $this->assertNotFalse($awalMedia);
        $this->assertSame(1, preg_match('/@media\s*\(max-width:\s*1023\.98px\)\s*\{/A', substr($css, $awalMedia)), 'blok modal harus di dalam @media (max-width: 1023.98px): desktop tidak berubah');
        $kurung = strpos($css, '{', $awalMedia);
        $isi = $this->blok($css, $kurung);

        $this->assertStringContainsString('body .modal-hp {', $isi, 'awalan body menaikkan spesifisitas di atas utilitas (max-w-lg, mx-4, max-h-[90vh]) yang terbit sesudah CSS biasa');
        $this->assertStringContainsString('body .modal-hp-foot {', $isi);
        $this->assertStringContainsString("max-height: 100vh;\n        max-height: 100dvh;", $isi, 'cadangan vh TEPAT sebelum dvh (iOS < 15.4 dan Chrome < 108 tidak mengenal dvh)');
        $this->assertStringContainsString('overflow-y: auto;', $isi);
        $this->assertStringContainsString('position: sticky;', $isi);
        $this->assertStringContainsString('bottom: 0;', $isi);
        $this->assertStringNotContainsString('!important', $isi);
    }

    public function test_setiap_dvh_di_app_css_didahului_vh_yang_sama_atau_dalam_supports(): void
    {
        $baris = preg_split('/\R/', $this->baca('resources/css/app.css')) ?: [];
        $jumlah = 0;

        foreach ($baris as $i => $b) {
            if (! preg_match('/^\s*([a-z-]+):\s*(.*?)dvh\b(.*);\s*$/', $b, $m)) {
                continue; // hanya deklarasi; komentar yang menyebut dvh tidak dihitung
            }

            // Pemilik blok: baris pembuka `{` terdekat di atasnya. `body .kelas-video` (L-16a: width dan max-height berbasis dvh tanpa cadangan,
            // bukan bagian L-16d) dikecualikan; selebihnya wajib berpasangan.
            $pembuka = '';
            for ($j = $i - 1; $j >= 0; $j--) {
                if (str_ends_with(rtrim($baris[$j]), '{')) {
                    $pembuka = trim($baris[$j]);
                    break;
                }
            }
            if ($pembuka === 'body .kelas-video {') {
                continue;
            }

            $jumlah++;
            $vh = preg_replace('/^(\s*[a-z-]+:\s*.*?)dvh\b/', '$1vh', $b);
            $this->assertSame(trim((string) $vh), trim($baris[$i - 1] ?? ''), 'baris '.($i + 1).': deklarasi dvh wajib didahului baris vh yang sama persis (aturan keras 9): '.trim($b));
        }
        $this->assertGreaterThanOrEqual(2, $jumlah, 'min-height L-16a dan max-height L-16d ditemukan');
    }

    public function test_app_css_tetap_memenuhi_kendala_tes_lama(): void
    {
        $css = $this->baca('resources/css/app.css');

        $this->assertSame(1, preg_match_all('/font-size:\s*16px/', $css), 'AturanIsianHpTest: tepat satu font-size: 16px');
        $this->assertSame(1, preg_match_all('/fieldset\s*\{/', $css), 'AturanIsianHpTest: tepat satu fieldset {');

        // TesHpStrukturTest: setelah `.opsi-dipilih {` hanya empat !important (milik L-16a); blok baru harus SEBELUMNYA.
        $this->assertLessThan(strpos($css, '.opsi-dipilih {'), strpos($css, '.modal-hp {'));
        $this->assertSame(4, preg_match_all('/!important/', substr($css, strpos($css, '.opsi-dipilih {'))));
    }

    // ------------------------------------------------------------------ Modal di HP (pemakaian)

    public function test_sembilan_belas_modal_panel_admin_memakai_kelas_modal_hp(): void
    {
        $panel = 0;
        $bilah = 0;

        foreach (self::MODAL as $nama => [$nPanel, $nBilah]) {
            $isi = $this->baca("resources/views/livewire/admin/$nama.blade.php");

            $this->assertSame($nPanel, $this->hitungTokenKelas($isi, 'modal-hp'), "$nama: jumlah panel modal-hp");
            $this->assertSame($nBilah, $this->hitungTokenKelas($isi, 'modal-hp-foot'), "$nama: jumlah bilah aksi modal-hp-foot");
            $panel += $nPanel;
            $bilah += $nBilah;
        }

        $this->assertSame(19, $panel, 'inventaris desain: 20 modal, 19 dicakup (bundle-manager mati dikecualikan)');
        $this->assertSame(18, $bilah, 'modal Peserta Kursus hanya punya tombol tutup (X 44 px), tanpa bilah aksi');

        $mati = $this->baca('resources/views/livewire/admin/bundle-manager.blade.php');
        $this->assertSame(0, $this->hitungTokenKelas($mati, 'modal-hp'), 'bundle-manager tidak dicakup: rute admin.bundles dikomentari');
        $this->assertStringContainsString("// Route::get('bundles'", $this->bacaRuteBundle());
    }

    /** Berapa atribut class statis yang memuat TOKEN utuh (modal-hp tidak cocok dengan modal-hp-foot). */
    private function hitungTokenKelas(string $isi, string $token): int
    {
        preg_match_all('/(?<![:\w-])class="([^"]*)"/', $isi, $m);

        return count(array_filter($m[1], fn ($kelas) => in_array($token, preg_split('/\s+/', trim($kelas)) ?: [], true)));
    }

    private function bacaRuteBundle(): string
    {
        $rute = $this->baca('routes/web.php');
        preg_match("#//\s*Route::get\('bundles'[^\n]*#", $rute, $m);

        return $m[0] ?? '';
    }

    public function test_modal_bergaya_inline_memakai_kelas_setara_bukan_gaya_inline_yang_tak_terkalahkan(): void
    {
        // Gaya inline menang atas CSS apa pun tanpa !important: panel yang harus berubah di HP tidak boleh lagi memakai max-width/margin inline.
        foreach (['category-manager', 'course-curriculum', 'course-manager', 'promo-code-manager', 'help-center/article-manager', 'help-center/category-manager'] as $nama) {
            $isi = $this->baca("resources/views/livewire/admin/$nama.blade.php");

            $this->assertStringNotContainsString('position: relative; z-index: 9999; width: 100%; max-width:', $isi, "$nama: panel modal masih memakai gaya inline");
            $this->assertMatchesRegularExpression('/class="relative z-\[9999\] w-full max-w-\[\d+px\] m-5( max-h-\[90vh\] overflow-y-auto)? modal-hp"/', $isi, "$nama: kelas setara desktop + modal-hp");
        }

        // Pembungkus fixed modal Kurikulum digeser 24 px oleh margin space-y-6 induk; di HP harus menempel di tepi layar.
        $kurikulum = $this->baca('resources/views/livewire/admin/course-curriculum.blade.php');
        $this->assertSame(2, substr_count($kurikulum, '<div class="max-lg:!mt-0"'));
    }

    public function test_modal_pengguna_di_bawah_lg_menjadi_flex_tengah_tanpa_padding_dan_panel_selebar_layar(): void
    {
        $isi = $this->baca('resources/views/livewire/admin/user-manager.blade.php');

        $this->assertStringContainsString('text-center sm:block sm:p-0 max-lg:!flex max-lg:items-center max-lg:!min-h-full max-lg:p-0">', $isi);
        $this->assertStringContainsString('sm:h-screen max-lg:!hidden"', $isi, 'span trik 100vh hanya untuk desktop');
        $this->assertStringContainsString('sm:my-8 sm:align-middle sm:max-w-lg w-full modal-hp max-lg:rounded-none">', $isi);
    }

    public function test_tombol_tutup_modal_peserta_kursus_44_px_karena_tanpa_bilah_aksi(): void
    {
        $isi = $this->baca('resources/views/livewire/admin/course-manager.blade.php');

        // Di HP panel selebar layar (tanpa latar yang bisa diketuk untuk menutup); tombol X satu-satunya jalan keluar.
        $this->assertStringContainsString('<button wire:click="closeStudentsModal()" aria-label="Tutup"', $isi);
        $this->assertStringContainsString('transition-colors max-lg:p-3 max-lg:-m-3">', $isi);
    }

    public function test_isi_modal_tidak_melebar_dan_bilah_simpan_tidak_terjebak_di_form_yang_mulai_di_bawah_layar(): void
    {
        // Modal Kursus: isian poin "Yang akan dipelajari" `flex-1` tanpa min-w-0 melebarkan panel 53 px di 360 px (tombol "+ Tambah" terpotong).
        $kursus = $this->baca('resources/views/livewire/admin/course-manager.blade.php');
        $this->assertStringContainsString("wire:keydown.enter.prevent=\"addTakeaway\"\n                                        class=\"max-lg:min-w-0 flex-1 px-4 py-2.5", $kursus);

        // Tugas Harian: bilah sticky hanya menempel selama KOTAK pembungkusnya terlihat, jadi pembungkus harus mencakup seluruh isi panel (mulai tepat
        // di bawah judul). L-16d memakainya lewat `max-lg:contents` pada form yang baru mulai di bawah kotak info; Rapi-rapi A5 memindahkan <form>
        // itu sendiri menjadi pembungkus (p-6) kotak info + isian + bilah, sehingga `contents` tidak diperlukan lagi.
        $harian = $this->baca('resources/views/livewire/admin/lesson-submission-manager.blade.php');
        $this->assertStringContainsString('<form wire:submit.prevent="saveGrading" class="p-6 space-y-6">', $harian);
        $this->assertStringNotContainsString('max-lg:contents', $harian);
    }

    // ------------------------------------------------------------------ build yang di-commit

    public function test_kelas_tailwind_bervarian_pada_view_yang_diubah_ada_di_css_terkompilasi_yang_di_commit(): void
    {
        $css = $this->cssBuild();
        $berkas = [
            'resources/views/admin/courses/edit.blade.php',
            'resources/views/livewire/admin/course-curriculum.blade.php',
            'resources/views/livewire/admin/course-grade-viewer.blade.php',
            'resources/views/livewire/admin/course-edit.blade.php',
            'resources/views/livewire/admin/course-manager.blade.php',
            'resources/views/livewire/admin/promo-code-manager.blade.php',
            'resources/views/livewire/admin/category-manager.blade.php',
            'resources/views/livewire/admin/help-center/article-manager.blade.php',
            'resources/views/livewire/admin/help-center/category-manager.blade.php',
            'resources/views/livewire/admin/fms-outbox.blade.php',
            'resources/views/livewire/admin/inhouse-request-manager.blade.php',
            'resources/views/livewire/admin/dashboard.blade.php',
            'resources/views/livewire/admin/user-manager.blade.php',
            'resources/views/livewire/admin/alumni-code-checker.blade.php',
            'resources/views/livewire/admin/course-program-content.blade.php',
            'resources/views/livewire/admin/course-instructor-profile.blade.php',
            'resources/views/livewire/admin/course-testimonial-manager.blade.php',
            'resources/views/livewire/admin/lesson-submission-manager.blade.php',
            'resources/views/livewire/admin/submission-manager.blade.php',
            'resources/views/livewire/admin/post-test-manager.blade.php',
            'resources/views/livewire/admin/pre-test-manager.blade.php',
            'resources/views/livewire/admin/question-manager.blade.php',
            'resources/views/livewire/admin/transaction-manager.blade.php',
        ];
        $hilang = [];

        foreach ($berkas as $jalur) {
            preg_match_all('/(?<![:\w-])class="([^"]*)"/', $this->baca($jalur), $m);

            foreach ($m[1] as $kelas) {
                foreach (preg_split('/\s+/', trim($kelas)) ?: [] as $token) {
                    // Kelas statis bervarian (max-lg:, lg:, sm:, [@media...]) atau nilai arbitrer; token dengan {{ }} / $ / ? bukan kelas.
                    if ($token === '' || ! preg_match('/^[a-z0-9:\/\[\]\.%_!(),-]+$/i', $token) || ! preg_match('/^[a-z0-9-]+:[a-z!\[-]|^\[@media/i', $token)) {
                        continue;
                    }
                    // Komentar/atribut Blade yang bukan kelas utilitas (mis. aria-label="...") tidak punya titik dua di tempat kelas.
                    if (! str_contains($css, '.'.preg_replace('/([^a-zA-Z0-9_-])/', '\\\\$1', $token))) {
                        $hilang[$jalur][] = $token;
                    }
                }
            }
        }

        $this->assertSame([], $hilang, 'kelas yang tidak ada di public/build (bangun ulang: kosongkan storage/framework/views lalu npm run build)');
    }

    // ------------------------------------------------------------------ tindak lanjut tinjauan (F1, F2, F4, F7)

    /** F4: judul/nama di kolom pertama yang menempel membungkus (dua baris) alih-alih elipsis tunggal sepanjang 10-13 huruf. */
    public function test_kolom_pertama_menempel_membungkus_judul_alih_alih_elipsis_tunggal(): void
    {
        $dir = 'resources/views/livewire/admin/';
        foreach (['dashboard', 'course-manager', 'course-grade-viewer', 'help-center/article-manager'] as $nama) {
            $isi = $this->baca($dir.$nama.'.blade.php');
            $this->assertStringNotContainsString('max-lg:truncate', $isi, "$nama: elipsis tunggal di kolom pertama");
        }

        $this->assertStringContainsString('max-lg:min-w-0 max-lg:line-clamp-2 max-lg:break-words">{{ Str::limit($course->title, 25) }}', $this->baca($dir.'dashboard.blade.php'));
        $this->assertStringContainsString('truncate max-w-[300px] max-lg:max-w-full max-lg:whitespace-normal max-lg:line-clamp-2 max-lg:break-words block', $this->baca($dir.'course-manager.blade.php'), 'desktop tetap truncate satu baris');
        $nilai = $this->baca($dir.'course-grade-viewer.blade.php');
        $this->assertStringContainsString('max-lg:break-words">{{ $grade->user->name }}', $nilai);
        $this->assertStringContainsString('max-lg:break-all">{{ $grade->user->email }}', $nilai, 'email peserta terbaca utuh di HP');
        $artikel = $this->baca($dir.'help-center/article-manager.blade.php');
        $this->assertStringContainsString('max-lg:line-clamp-2 max-lg:break-words">{{ $article->title }}', $artikel);
        $this->assertStringContainsString('max-lg:line-clamp-2 max-lg:break-all">{{ $article->slug }}', $artikel);
        // Utilitas line-clamp ada di CSS yang di-commit (Tailwind memindai Blade; berkas build harus ikut dibangun ulang).
        $css = $this->cssBuild();
        $this->assertStringContainsString('.max-lg\\:line-clamp-2', $css);
        $this->assertStringContainsString('.max-lg\\:break-words', $css);
    }

    /** F7: instruktur masuk ke Kurikulum dari daftar Kursus; kolom Aksi 3,9 lebar layar jauhnya, jadi tautan yang sama ikut kolom pertama. */
    public function test_daftar_kursus_punya_tautan_kurikulum_44_px_di_kolom_pertama_hanya_di_hp(): void
    {
        $isi = $this->baca('resources/views/livewire/admin/course-manager.blade.php');
        $pola = '<a href="{{ route(\'admin.courses.curriculum\', $course->id) }}" aria-label="Kurikulum: {{ $course->title }}"'."\n"
            .'                                            class="hidden max-lg:inline-flex max-lg:items-center max-lg:min-h-11 text-sm font-semibold text-emerald-700 hover:text-emerald-800">Kurikulum</a>';

        $this->assertSame(1, substr_count($isi, $pola), 'tautan Kurikulum di kolom pertama (tersembunyi di desktop)');
        // Tautan yang sama dengan kolom Aksi (rute yang sama, tanpa @can baru): dua tautan ke Kurikulum per baris, satu tersembunyi di desktop.
        $this->assertSame(2, substr_count($isi, "route('admin.courses.curriculum', \$course->id)"));
    }

    /** F2 (tinjauan desktop): aturan .modal-hp di CSS HASIL BUILD (yang disajikan cPanel tanpa Node) tidak boleh melenceng dari resources/css/app.css. */
    public function test_css_build_memuat_aturan_modal_hp_persis_dan_di_dalam_media_di_bawah_lg(): void
    {
        $css = $this->cssBuild();

        $blok = '@media(max-width:1023.98px){body .modal-hp{width:100%;max-width:none;margin:0;border-radius:0;max-height:100vh;max-height:100dvh;overflow-y:auto;overscroll-behavior:contain}'
            .'body .modal-hp-foot{position:sticky;bottom:0;z-index:1;background-color:#fff;box-shadow:0 0 0 100vmax #fff;clip-path:inset(0 -100vmax);padding-bottom:calc(1rem + env(safe-area-inset-bottom,0px))}'
            .'body .modal-hp-foot button{min-height:2.75rem}}';
        $this->assertStringContainsString($blok, $css, 'CSS build tidak sama dengan blok .modal-hp di resources/css/app.css (npm run build dari storage/framework/views kosong).');
        $this->assertSame(1, substr_count($css, 'body .modal-hp{'), 'aturan modal hanya satu kali dan hanya di dalam @media (desktop tidak berubah)');
        // vh tepat sebelum dvh (iOS < 15.4 dan Chrome < 108 tidak mengenal dvh).
        $this->assertStringContainsString('max-height:100vh;max-height:100dvh', $css);
    }

    /** F1 (tinjauan kualitas HP): tombol di bilah bawah modal (Simpan/Batal/Tutup) minimal 44 px di bawah lg, juga yang semula 36-40 px. */
    public function test_tombol_bilah_modal_44_px_di_app_css_dan_di_dalam_media_di_bawah_lg(): void
    {
        $css = $this->baca('resources/css/app.css');

        $this->assertSame(1, preg_match('/body \.modal-hp-foot button \{\s*min-height: 2\.75rem;\s*\}/', $css, $m, PREG_OFFSET_CAPTURE), 'aturan tombol bilah modal');
        $awalMedia = strrpos(substr($css, 0, $m[0][1]), '@media');
        $this->assertSame(1, preg_match('/@media\s*\(max-width:\s*1023\.98px\)\s*\{/A', substr($css, $awalMedia)), 'di dalam @media (max-width: 1023.98px): desktop tidak berubah');
        $this->assertSame(0, preg_match('/\.modal-hp-foot button[^}]*!important/', $css), 'tanpa !important');
        // Bilah hanya memuat <button> (tanpa tautan/isian): semua aksi di bilah ikut aturan ini.
        foreach (glob(base_path('resources/views/livewire/admin/{,help-center/}*.blade.php'), GLOB_BRACE) as $berkas) {
            $isi = (string) file_get_contents($berkas);
            if (! str_contains($isi, 'modal-hp-foot')) {
                continue;
            }
            preg_match_all('/<div\b[^>]*\bmodal-hp-foot\b[^>]*>/', $isi, $bilah, PREG_OFFSET_CAPTURE);
            foreach ($bilah[0] as [$tag, $pos]) {
                $akhir = strpos($isi, '</div>', $pos);
                $this->assertDoesNotMatchRegularExpression('/<(a|input|select|textarea)\b/', substr($isi, $pos, $akhir - $pos), basename($berkas).': bilah modal memuat selain <button>');
            }
        }
    }
}
