<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-10 (instruksi 2.4, "Selesai bila" butir 4): sidebar admin tidak boleh menaruh kode PHP mentah (request()->routeIs(...)) di atribut
 * Alpine. Browser menjalankan atribut itu sebagai JavaScript dan gagal ("Alpine Expression Error: Unexpected token '>'"), sehingga
 * penanda menu Settings/Bantuan yang aktif tidak pernah berfungsi. Rute dihitung di PHP lalu dicetak sebagai nilai jadi (@js, @class).
 *
 * Bukti konsol Chromium (0 galat dan 0 peringatan) ada di docs/paket-e/L10-HAPUS-MODUL-DAN-ARSIP-SOAL.md. Nama berkas sengaja
 * AdminSidebarAlpineTest: cabang lama perbaikan sidebar admin (commit 3d1dac6) memuat tes bernama AdminSidebarTest dengan pendekatan lain.
 */
class AdminSidebarAlpineTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    /** Atribut Alpine: x-data, x-show, x-if, x-init, x-bind:*, :kelas, dan @peristiwa. */
    private const POLA_ATRIBUT_ALPINE = '/\s((?:x-[\w:.-]+|:[\w.-]+|@[\w.:-]+))=("[^"]*"|\'[^\']*\')/s';

    private function halamanAdmin(string $rute): string
    {
        return html_entity_decode($this->actingAs($this->makeUser('admin'))->get($rute)->assertOk()->getContent());
    }

    /** Bagian sidebar untuk grup Settings (sampai penutup nav). */
    private function grupSettings(string $html): string
    {
        $awal = strpos($html, '<!-- Settings Group -->');
        $this->assertNotFalse($awal, 'Grup Settings ada di sidebar admin');

        return substr($html, $awal, strpos($html, '</nav>', $awal) - $awal);
    }

    private function kelasElemen(string $html, string $pola): string
    {
        $this->assertSame(1, preg_match($pola, $html, $m), "Elemen tidak ditemukan: {$pola}");

        return $m[1];
    }

    public function test_tidak_ada_php_mentah_di_atribut_alpine_sidebar(): void
    {
        foreach ([route('admin.dashboard'), route('admin.help.articles'), route('admin.help.categories')] as $rute) {
            $html = $this->halamanAdmin($rute);
            $this->assertGreaterThan(0, preg_match_all(self::POLA_ATRIBUT_ALPINE, $html, $cocok), 'Halaman memuat atribut Alpine');

            foreach ($cocok[2] as $nilai) {
                $this->assertDoesNotMatchRegularExpression(
                    '/request\(|routeIs\(|route\(|auth\(|->|::/',
                    $nilai,
                    "Atribut Alpine memuat kode PHP mentah di {$rute}: {$nilai}"
                );
            }
        }
    }

    public function test_grup_settings_dan_help_center_tersorot_pada_rute_help_dan_x_data_terbuka(): void
    {
        foreach ([route('admin.help.articles'), route('admin.help.categories')] as $rute) {
            $grup = $this->grupSettings($this->halamanAdmin($rute));

            $this->assertStringContainsString('x-data="{ open: true }"', $grup, 'Grup Settings terbuka di rute help');
            $this->assertStringContainsString('x-data="{ openHelp: true }"', $grup, 'Submenu Help Center terbuka di rute help');

            $tombolSettings = $this->kelasElemen($grup, '/<button @click="open = !open"\s+class="([^"]*)"/');
            $this->assertStringContainsString('bg-secondary text-white shadow-md', $tombolSettings, 'Settings tersorot');
            $this->assertStringNotContainsString('hover:bg-gray-100', $tombolSettings);

            $tombolHelp = $this->kelasElemen($grup, '/<button @click="openHelp = !openHelp"\s+class="([^"]*)"/');
            $this->assertStringContainsString('text-indigo-600 font-semibold', $tombolHelp, 'Help Center tersorot');
        }

        // Tautan yang cocok tersorot, yang lain tidak.
        $grup = $this->grupSettings($this->halamanAdmin(route('admin.help.articles')));
        $this->assertMatchesRegularExpression('/href="[^"]*help-center\/articles"\s+class="[^"]*text-indigo-600 font-semibold[^"]*"/', $grup);
        $this->assertDoesNotMatchRegularExpression('/href="[^"]*help-center\/categories"\s+class="[^"]*text-indigo-600 font-semibold[^"]*"/', $grup);
    }

    public function test_grup_settings_tidak_tersorot_di_rute_lain(): void
    {
        foreach ([route('admin.dashboard'), route('admin.courses.index')] as $rute) {
            $grup = $this->grupSettings($this->halamanAdmin($rute));

            $this->assertStringContainsString('x-data="{ open: false }"', $grup);
            $this->assertStringContainsString('x-data="{ openHelp: false }"', $grup);

            $tombolSettings = $this->kelasElemen($grup, '/<button @click="open = !open"\s+class="([^"]*)"/');
            $this->assertStringNotContainsString('bg-secondary', $tombolSettings, "Settings tidak tersorot di {$rute}");
            $this->assertStringContainsString('text-gray-600 hover:bg-gray-100 hover:text-gray-900', $tombolSettings);

            $tombolHelp = $this->kelasElemen($grup, '/<button @click="openHelp = !openHelp"\s+class="([^"]*)"/');
            $this->assertStringNotContainsString('text-indigo-600', $tombolHelp);
            $this->assertStringContainsString('text-gray-600', $tombolHelp);
        }
    }

    public function test_label_aktif_tidak_memakai_text_gray_600(): void
    {
        // text-gray-600 statis pada label bertabrakan dengan sorotan (abu-abu di atas bg-secondary): hanya dipasang saat tidak aktif.
        $aktif = $this->grupSettings($this->halamanAdmin(route('admin.help.articles')));
        $this->assertStringNotContainsString('text-gray-600', $this->kelasElemen($aktif, '/<span class="([^"]*)">Settings<\/span>/'));
        $this->assertStringNotContainsString('text-gray-600', $this->kelasElemen($aktif, '/<span class="([^"]*)">Help Center<\/span>/'));

        $tidakAktif = $this->grupSettings($this->halamanAdmin(route('admin.dashboard')));
        $this->assertStringContainsString('text-gray-600', $this->kelasElemen($tidakAktif, '/<span class="([^"]*)">Settings<\/span>/'));
        $this->assertStringContainsString('text-gray-600', $this->kelasElemen($tidakAktif, '/<span class="([^"]*)">Help Center<\/span>/'));
    }

    public function test_pemindai_statis_seluruh_view_tidak_menemukan_request_atau_routeis_di_atribut_alpine(): void
    {
        $temuan = [];
        $berkas = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS));

        foreach ($berkas as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $isi = file_get_contents($file->getPathname());
            preg_match_all(self::POLA_ATRIBUT_ALPINE, $isi, $cocok, PREG_OFFSET_CAPTURE);
            foreach ($cocok[2] as $i => [$nilai]) {
                // Atribut pada komponen Blade (<x-...>, <livewire:...>) dengan awalan ":" adalah ekspresi PHP yang dijalankan server
                // (mis. <x-nav-link :active="request()->routeIs('dashboard')">), bukan Alpine. Nama tag dibaca dari "<" terdekat.
                $awalTag = strrpos(substr($isi, 0, $cocok[0][$i][1]), '<');
                $namaTag = $awalTag !== false && preg_match('/^<([a-zA-Z][\w:.-]*)/', substr($isi, $awalTag, 80), $m) ? $m[1] : '';
                if (str_starts_with($namaTag, 'x-') || str_starts_with($namaTag, 'livewire:')) {
                    continue;
                }

                // Yang dicetak Blade ({{ }}, {!! !!}, @js, @json) sudah menjadi nilai jadi sebelum sampai ke browser; yang tersisa
                // adalah teks yang dijalankan Alpine apa adanya.
                $sisa = preg_replace('/\{\{.*?\}\}|\{!!.*?!!\}|@(?:js|json)\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)/s', '', $nilai);
                if (preg_match('/request\(\)|routeIs\(|auth\(\)|session\(/', $sisa)) {
                    $temuan[] = str_replace(base_path() . '/', '', $file->getPathname()) . ' => ' . preg_replace('/\s+/', ' ', $nilai);
                }
            }
        }

        $this->assertSame([], $temuan, "PHP mentah di atribut Alpine:\n" . implode("\n", $temuan));
    }
}
