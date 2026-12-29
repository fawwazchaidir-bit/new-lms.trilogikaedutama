<?php

namespace Tests\Feature\Mobile;

use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Rapi-rapi (sisa audit #75, butir A1-A6): panel admin di HP. Yang dijaga lewat BENTUK berkas (tanpa basis data):
 *
 *  - A1: pembungkus judul kursus kembali memakai `min-w-0` polos (perilaku desktop asli sebelum L-16d).
 *  - A2: kontainer isi admin dan kontainer banner Midtrans memakai padding 16 px di HP (`max-lg:!px-4`), desktop tetap 28 px.
 *  - A3: tombol yang muncul saat hover juga muncul saat fokus papan ketik (`group-focus-within:opacity-100`).
 *  - A4: tombol hapus gambar artikel 44 px di HP dan bergeser keluar dari gambar.
 *  - A5: form Nilai Tugas Harian membungkus kotak info dan isian (bukan `display: contents`).
 *  - A6: tombol "Hitung Ulang" per baris tabel Nilai 44 px di HP.
 *
 * Semua kelas baru berawalan `max-lg:` (hanya di bawah 1024 px) kecuali A1 (mengembalikan perilaku asli) dan A3 (fokus papan ketik, disengaja).
 * Kelas bervarian yang baru wajib ada di CSS hasil build yang di-commit (hosting cPanel tanpa Node memakai public/build).
 * Piksel desktop dan angka sebenarnya di Chromium dibuktikan harness docs/paket-e/harness-rapi-rapi, bukan tes ini.
 * Tes per peran (tidak ada kebocoran data atau tombol): RapiRapiPanelAdminPerPeranTest.
 */
class RapiRapiPanelAdminStrukturTest extends TestCase
{
    private function baca(string $jalur): string
    {
        $isi = file_get_contents(base_path($jalur));
        $this->assertIsString($isi, $jalur);

        return $isi;
    }

    /** @return list<string> */
    private function semuaBlade(): array
    {
        $hasil = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS)) as $berkas) {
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

    // ------------------------------------------------------------------ A1: min-w-0 polos pada pembungkus judul kursus

    public function test_a1_pembungkus_judul_kursus_memakai_min_w_0_polos_dan_hanya_lebar_maksimum_khusus_hp(): void
    {
        $kursus = $this->baca('resources/views/livewire/admin/course-manager.blade.php');

        $this->assertSame(1, substr_count($kursus, '<div class="min-w-0 max-lg:max-w-[8rem]">'));
        $this->assertStringNotContainsString('max-lg:min-w-0 max-lg:max-w-[8rem]', $kursus, 'min-w-0 berawalan max-lg: mengubah desktop (sel flex yang tidak boleh menyusut)');
        // Judul tetap satu baris terpotong di desktop dan dua baris di HP (L-16d, tidak berubah).
        $this->assertStringContainsString('truncate max-w-[300px] max-lg:max-w-full max-lg:whitespace-normal max-lg:line-clamp-2 max-lg:break-words block', $kursus);
    }

    public function test_a1_css_build_memuat_min_w_0_polos_di_luar_blok_media(): void
    {
        $css = $this->cssBuild();
        $aturan = '.min-w-0{min-width:0px}';
        $posisi = strpos($css, $aturan);

        // Hosting cPanel memakai public/build: tanpa aturan polos ini, `min-w-0` pada pembungkus judul kursus tidak berlaku di desktop.
        $this->assertNotFalse($posisi, 'min-w-0 polos tidak ada di CSS hasil build (kosongkan storage/framework/views lalu npm run build)');
        $sebelum = substr($css, 0, $posisi);
        $this->assertSame(0, substr_count($sebelum, '{') - substr_count($sebelum, '}'), 'aturan polos berada di luar blok @media (berlaku di desktop juga)');
        $this->assertSame(1, substr_count($css, $aturan));
    }

    // ------------------------------------------------------------------ A2: padding kontainer admin di HP

    public function test_a2_kontainer_isi_dan_banner_midtrans_memakai_padding_16_px_di_hp(): void
    {
        $layout = $this->baca('resources/views/layouts/admin.blade.php');
        $banner = $this->baca('resources/views/components/admin/midtrans-config-alert.blade.php');

        // Awalan `container mx-auto px-6 py-8` dikunci MidtransConfigCheckTest (banner harus mendahului kontainer isi); kelas baru di AKHIR.
        $this->assertSame(1, substr_count($layout, '<div class="container mx-auto px-6 py-8 max-lg:!px-4">'));
        $this->assertSame(1, substr_count($banner, '<div class="container mx-auto px-6 pt-6 max-lg:!px-4" data-midtrans-config-alert>'));

        // Dua `.container` berdampingan di <main>: padding horizontal keduanya harus sama, kalau tidak banner meleset dari isi.
        foreach ([$layout, $banner] as $isi) {
            preg_match_all('/class="(container [^"]*)"/', $isi, $m);
            $this->assertCount(1, $m[1]);
            $token = preg_split('/\s+/', $m[1][0]) ?: [];
            $this->assertContains('px-6', $token, 'desktop: padding 28 px dari .container (px-6 tidak menang atas aturan .container, tidak berubah)');
            $this->assertContains('max-lg:!px-4', $token);
            $this->assertNotContains('px-4', $token, 'px-4 polos akan mengubah desktop');
            $this->assertNotContains('!px-4', $token, '!px-4 tanpa max-lg: akan mengubah desktop');
        }
    }

    public function test_a2_css_build_memuat_padding_hp_hanya_di_bawah_lg_dan_aturan_container_desktop_tidak_berubah(): void
    {
        $css = $this->cssBuild();
        $aturan = '.max-lg\\:\\!px-4{padding-left:1rem!important;padding-right:1rem!important}';
        $posisi = strpos($css, $aturan);

        $this->assertNotFalse($posisi, 'max-lg:!px-4 tidak ada di CSS hasil build (kosongkan storage/framework/views lalu npm run build)');
        // Di dalam @media not all and (min-width:1024px) = di bawah lg; tidak ada di luar blok media itu.
        $awalMedia = strrpos(substr($css, 0, $posisi), '@media');
        $this->assertNotFalse($awalMedia);
        $this->assertStringStartsWith('@media not all and (min-width:1024px){', substr($css, $awalMedia, 60));
        $this->assertSame(1, substr_count($css, $aturan), 'satu aturan, hanya di blok max-lg');

        // Aturan .container di app.css (tak berlapis, 28 px) tetap: desktop memakainya.
        $this->assertMatchesRegularExpression('/\.container\s*\{\s*width:\s*100%;\s*max-width:\s*75rem;\s*margin:\s*0 auto;\s*padding:\s*0 1\.75rem;\s*\}/', $this->baca('resources/css/app.css'));
    }

    // ------------------------------------------------------------------ A3: tombol hover juga tampak saat fokus papan ketik

    private const KELAS_FOKUS = 'group-focus-within:opacity-100';

    private const KELAS_PENANGKAL_SENTUH = '[@media(hover:none)]:opacity-100';

    /** Lokasi `opacity-0 group-hover:opacity-100` di seluruh resources/views (jumlah per berkas); sama dengan daftar L-16d (T13). */
    private const LOKASI_HOVER = [
        'resources/views/livewire/admin/course-curriculum.blade.php' => 4,
        'resources/views/livewire/admin/help-center/article-manager.blade.php' => 1,
    ];

    public function test_a3_semua_tombol_hover_saja_memuat_kelas_fokus_tepat_sebelum_opacity_0(): void
    {
        $temuan = [];
        $salah = [];

        foreach ($this->semuaBlade() as $jalur) {
            // Hanya atribut class statis; :class dan x-transition:*-start="opacity-0" (animasi masuk) bukan penyembunyian karena hover.
            preg_match_all('/(?<![:\w-])class="([^"]*)"/', $this->baca($jalur), $m);

            foreach ($m[1] as $kelas) {
                $token = preg_split('/\s+/', trim($kelas)) ?: [];

                if (! in_array('opacity-0', $token, true) || ! in_array('group-hover:opacity-100', $token, true)) {
                    continue;
                }

                $temuan[$jalur] = ($temuan[$jalur] ?? 0) + 1;
                $i = array_search('opacity-0', $token, true);

                // Kelas fokus DI SEBELAH KIRI opacity-0 (tes L-16d menghitung substring `opacity-0 group-hover:opacity-100 [@media...` apa adanya),
                // penangkal sentuh tetap ada, dan hover tetap ada.
                if (($token[$i - 1] ?? null) !== self::KELAS_FOKUS || ! in_array(self::KELAS_PENANGKAL_SENTUH, $token, true)) {
                    $salah[] = $jalur.': '.$kelas;
                }
            }
        }

        $this->assertSame(self::LOKASI_HOVER, $temuan, 'Lokasi tombol hover-saja berubah: tiap lokasi baru WAJIB memakai '.self::KELAS_FOKUS.' dan penangkal sentuh dan didaftar di sini.');
        $this->assertSame([], $salah);
    }

    public function test_a3_tombol_hover_saja_masih_berada_di_dalam_pembungkus_group(): void
    {
        // group-focus-within (seperti group-hover) hanya bekerja bila ada leluhur `.group`: baris pelajaran di Kurikulum
        // (wire:key lesson-*, memuat Pratinjau/Ubah/Hapus) dan pembungkus gambar artikel (Kurikulum dan Artikel Bantuan).
        $kurikulum = $this->baca('resources/views/livewire/admin/course-curriculum.blade.php');
        $artikel = $this->baca('resources/views/livewire/admin/help-center/article-manager.blade.php');

        $this->assertSame(1, substr_count($kurikulum, "data-lesson-id=\"{{ \$lesson->id }}\"\n                        class=\"flex items-center justify-between max-lg:flex-wrap p-4 max-lg:p-3 bg-gray-50 hover:bg-gray-100/80 border border-gray-100 rounded-xl transition-all group\">"));
        $this->assertSame(1, substr_count($kurikulum, '<div class="relative group">'));
        $this->assertSame(1, substr_count($artikel, '<div class="relative group">'));
    }

    public function test_a3_css_build_memuat_aturan_fokus_dan_penangkal_sentuh_tetap_paling_akhir(): void
    {
        $css = $this->cssBuild();
        $fokus = '.group:focus-within .group-focus-within\\:opacity-100{opacity:1}';
        $penangkal = '@media(hover:none){.\\[\\@media\\(hover\\:none\\)\\]\\:opacity-100{opacity:1}}';

        $this->assertStringContainsString($fokus, $css, 'group-focus-within:opacity-100 tidak ada di CSS hasil build (kosongkan storage/framework/views lalu npm run build)');
        $this->assertStringContainsString($penangkal, $css);
        // Penangkal sentuh tetap terbit sesudah aturan hover dan fokus (L-16d: menang pada spesifisitas sama karena paling akhir).
        $this->assertGreaterThan(strrpos($css, $fokus), strpos($css, $penangkal));
        $this->assertGreaterThan(strrpos($css, '.group:hover .group-hover\\:opacity-100'), strpos($css, $penangkal));
        // Aturan fokus tidak berlaku sebagai varian media: tidak ada di dalam blok @media.
        $this->assertSame(0, preg_match('/@media[^{]*\{[^{}]*\.group:focus-within \.group-focus-within\\:opacity-100/', $css));
    }

    // ------------------------------------------------------------------ A4: tombol hapus gambar artikel 44 px di HP

    private const TOMBOL_HAPUS_GAMBAR = 'absolute -top-2 -right-2 w-6 h-6 max-lg:-top-5 max-lg:-right-5 max-lg:w-11 max-lg:h-11 max-lg:z-[1] bg-red-500 text-white rounded-full '
        .'group-focus-within:opacity-100 opacity-0 group-hover:opacity-100 [@media(hover:none)]:opacity-100 transition-opacity flex items-center justify-center shadow-lg';

    /** @return array<string, array{0: string}> */
    public static function lokasiHapusGambar(): array
    {
        return [
            'Kurikulum (modal pelajaran Teks)' => ['resources/views/livewire/admin/course-curriculum.blade.php'],
            'Artikel Bantuan (modal artikel)' => ['resources/views/livewire/admin/help-center/article-manager.blade.php'],
        ];
    }

    #[DataProvider('lokasiHapusGambar')]
    public function test_a4_tombol_hapus_gambar_44_px_dan_bergeser_keluar_gambar_hanya_di_hp(string $jalur): void
    {
        $isi = $this->baca($jalur);

        $this->assertSame(1, substr_count($isi, 'class="'.self::TOMBOL_HAPUS_GAMBAR.'"'), 'satu tombol hapus gambar per berkas');

        // Kelas desktop lama utuh (24 px, offset -2); semua kelas baru berawalan max-lg: supaya desktop tidak berubah.
        preg_match('/<button type="button" wire:click="removeArticleImage\(\'\{\{ \$imgUrl \}\}\'\)"\s+class="([^"]*)"\s+title="Hapus gambar">/', $isi, $m);
        $this->assertNotEmpty($m, 'tombol hapus gambar: type=button, aksi removeArticleImage dan title tidak berubah');
        $token = preg_split('/\s+/', $m[1]) ?: [];
        foreach (['absolute', '-top-2', '-right-2', 'w-6', 'h-6', 'rounded-full'] as $lama) {
            $this->assertContains($lama, $token, "kelas desktop lama: $lama");
        }
        foreach (['-top-5', '-right-5', 'w-11', 'h-11', 'z-[1]'] as $baru) {
            $this->assertNotContains($baru, $token, "$baru tanpa awalan akan mengubah desktop");
            $this->assertContains('max-lg:'.$baru, $token);
        }
        // Tindak lanjut tinjauan: lingkaran 44 px menjorok ke atas dan bisa lewat di belakang bilah Simpan/Batal yang menempel
        // (.modal-hp-foot: sticky, z-index 1). z-10 membuatnya MENIMPA bilah dan mencegat ketukan Simpan/Batal; z-[1] sama dengan bilah,
        // dan karena tombol lebih dulu di DOM daripada bilah, bilah menang. Tidak boleh ada z-index lebih tinggi dari bilah di tombol ini.
        $this->assertNotContains('max-lg:z-10', $token, 'z-10 mengalahkan bilah Simpan/Batal yang menempel (z-index 1)');
        $this->assertNotContains('max-lg:z-20', $token);
        $posTombol = strpos($isi, 'wire:click="removeArticleImage(');
        $this->assertNotFalse($posTombol);
        $this->assertNotFalse(
            strpos($isi, 'modal-hp-foot', $posTombol),
            'bilah Simpan/Batal (modal-hp-foot) harus SESUDAH tombol hapus gambar di DOM (z sama: yang belakangan menang)',
        );

        // Baris gambar diberi ruang di atas (HP saja) supaya lingkaran 44 px yang bergeser 20 px ke atas tidak menimpa label "Gambar dalam Artikel".
        $this->assertSame(1, substr_count($isi, '<div class="flex flex-wrap gap-2 max-lg:pt-3">'));
        $this->assertSame(1, substr_count($isi, '<div class="relative group">'), 'pembungkus relative group tidak berubah');
    }

    public function test_a4_css_build_memuat_kelas_hp_tombol_hapus_gambar_hanya_di_bawah_lg(): void
    {
        $css = $this->cssBuild();
        $awalMedia = strpos($css, '@media not all and (min-width:1024px){');
        $this->assertNotFalse($awalMedia);

        foreach (['.max-lg\\:-top-5{top:-1.25rem}', '.max-lg\\:-right-5{right:-1.25rem}', '.max-lg\\:z-\\[1\\]{z-index:1}', '.max-lg\\:w-11{width:2.75rem}', '.max-lg\\:h-11{height:2.75rem}', '.max-lg\\:pt-3{padding-top:.75rem}'] as $aturan) {
            $posisi = strpos($css, $aturan);
            $this->assertNotFalse($posisi, $aturan.' tidak ada di CSS hasil build (kosongkan storage/framework/views lalu npm run build)');
            $this->assertGreaterThan($awalMedia, $posisi, $aturan.' harus di dalam blok max-lg');
        }
        // Kelas dasar desktop tetap terbit lebih dulu dari varian max-lg (varian menimpa hanya di HP).
        $this->assertLessThan($awalMedia, strpos($css, '.-top-2{top:-.5rem}'));
        $this->assertLessThan($awalMedia, strpos($css, '.-right-2{right:-.5rem}'));
    }

    // ------------------------------------------------------------------ A6: "Hitung Ulang" per baris tabel Nilai 44 px di HP

    public function test_a6_tombol_hitung_ulang_per_baris_44_px_di_hp_dan_tombol_lain_tidak_berubah(): void
    {
        $isi = $this->baca('resources/views/livewire/admin/course-grade-viewer.blade.php');

        $this->assertSame(1, substr_count($isi, '<button wire:click="recalculateOne({{ $grade->user_id }})" class="text-indigo-600 hover:text-indigo-800 text-xs max-lg:min-h-11 max-lg:px-3">'));
        $this->assertSame(1, substr_count($isi, 'max-lg:min-h-11 max-lg:px-3"'), 'hanya tombol per baris yang berubah');
        // Desktop: kelas lama utuh dan semua kelas baru berawalan max-lg: (min-h-11 / px-3 polos akan mengubah desktop).
        preg_match('/<button wire:click="recalculateOne\([^"]*\)" class="([^"]*)">/', $isi, $m);
        $token = preg_split('/\s+/', $m[1] ?? '') ?: [];
        foreach (['text-indigo-600', 'hover:text-indigo-800', 'text-xs'] as $lama) {
            $this->assertContains($lama, $token);
        }
        $this->assertNotContains('min-h-11', $token);
        $this->assertNotContains('px-3', $token);

        // Aksi dan konfirmasi tidak berubah: "Hitung Ulang Semua" tetap meminta konfirmasi dan tidak ikut kelas baru.
        $this->assertSame(1, preg_match('/<button wire:click="recalculateAll" wire:confirm="Hitung ulang nilai semua peserta\? [^"]*"\s+class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700 transition flex items-center gap-2">/', $isi));
        $this->assertSame(1, substr_count($isi, 'wire:click="recalculateOne('));
    }

    public function test_a6_css_build_memuat_kelas_hp_tombol_hitung_ulang_di_dalam_blok_max_lg(): void
    {
        $css = $this->cssBuild();
        $awalMedia = strpos($css, '@media not all and (min-width:1024px){');
        $this->assertNotFalse($awalMedia);

        foreach (['.max-lg\\:min-h-11{min-height:2.75rem}', '.max-lg\\:px-3{padding-left:.75rem;padding-right:.75rem}'] as $aturan) {
            $posisi = strpos($css, $aturan);
            $this->assertNotFalse($posisi, $aturan.' tidak ada di CSS hasil build (kosongkan storage/framework/views lalu npm run build)');
            $this->assertGreaterThan($awalMedia, $posisi);
        }
    }

    // ------------------------------------------------------------------ A5: form Nilai Tugas Harian membungkus kotak info dan isian

    /** Isi <form ... saveGrading> sampai penutupnya. */
    private function formPenilaian(): string
    {
        $isi = $this->baca('resources/views/livewire/admin/lesson-submission-manager.blade.php');
        $awal = strpos($isi, '<form wire:submit.prevent="saveGrading"');
        $this->assertNotFalse($awal, 'form saveGrading');
        $akhir = strpos($isi, '</form>', $awal);
        $this->assertNotFalse($akhir);

        return substr($isi, $awal, $akhir - $awal + strlen('</form>'));
    }

    public function test_a5_form_menilai_membungkus_kotak_info_isian_dan_bilah_tanpa_display_contents(): void
    {
        $isi = $this->baca('resources/views/livewire/admin/lesson-submission-manager.blade.php');
        $form = $this->formPenilaian();

        $this->assertSame(1, substr_count($isi, '<form'), 'satu form di berkas ini');
        $this->assertSame(1, substr_count($isi, '</form>'));
        $this->assertSame(1, substr_count($isi, 'wire:submit.prevent="saveGrading"'), 'aksi submit tidak berubah');
        $this->assertStringStartsWith('<form wire:submit.prevent="saveGrading" class="p-6 space-y-6">', $form);
        $this->assertStringNotContainsString('max-lg:contents', $isi);
        $this->assertStringNotContainsString('<div class="p-6 space-y-6">', $isi, 'pembungkus p-6 lama kini adalah form');

        // Kotak info (nama, email, catatan siswa), kedua isian, dan bilah Simpan semuanya di DALAM form.
        foreach (['bg-indigo-50/50 border border-indigo-100 rounded-xl p-4 space-y-3', 'Materi Tugas', '$currentSubmission->user->name', '$currentSubmission->user->email',
            'wire:model="gradingScore"', 'wire:model="gradingFeedback"', 'modal-hp-foot', 'wire:click="closeGradingModal"'] as $bagian) {
            $this->assertStringContainsString($bagian, $form, "$bagian harus di dalam form");
        }
        // Urutan: kotak info -> isian (space-y-4) -> bilah; jarak isian ke bilah tetap 16 px (!mt-4) walau pembungkusnya space-y-6.
        $this->assertLessThan(strpos($form, '<div class="space-y-4">'), strpos($form, 'bg-indigo-50/50'));
        $this->assertLessThan(strpos($form, 'modal-hp-foot'), strpos($form, 'wire:model="gradingFeedback"'));
        $this->assertStringContainsString('<div class="flex justify-end gap-3 pt-4 border-t border-gray-100 modal-hp-foot !mt-4">', $form);
    }

    public function test_a5_setiap_tombol_di_dalam_form_menilai_punya_type_eksplisit(): void
    {
        $form = $this->formPenilaian();

        preg_match_all('/<button\b[^>]*>/s', $form, $m);
        $this->assertCount(3, $m[0], 'Unduh Hasil Tugas, Batal, Simpan Nilai');

        $tipe = [];
        foreach ($m[0] as $tag) {
            // Tanpa type, tombol di dalam <form> menjadi tombol submit implisit (klik Unduh akan ikut memanggil saveGrading).
            $this->assertSame(1, preg_match('/\stype="(button|submit)"/', $tag, $t), 'type eksplisit: '.substr($tag, 0, 90));
            $tipe[] = $t[1].':'.(preg_match('/wire:click="(\w+)/', $tag, $w) ? $w[1] : 'submit');
        }
        $this->assertSame(['button:downloadFile', 'button:closeGradingModal', 'submit:submit'], $tipe);
    }

    public function test_a5_tombol_di_luar_form_menilai_tidak_berubah(): void
    {
        // Tombol baris tabel (Beri Nilai, unduh) ada di luar form dan tetap seperti L-16d.
        $isi = $this->baca('resources/views/livewire/admin/lesson-submission-manager.blade.php');
        $luar = str_replace($this->formPenilaian(), '', $isi);

        $this->assertStringContainsString('wire:click="openGradingModal(', $luar);
        $this->assertStringNotContainsString('saveGrading', $luar);
    }
}
