<?php

namespace Tests\Feature\Mobile;

use Tests\TestCase;

/**
 * L-16c (T12): iPhone memperbesar halaman sendiri saat isian berhuruf < 16 px mendapat fokus. Di bawah `lg` (1024 px) semua
 * input teks, select, dan textarea wajib >= 16 px lewat SATU aturan di `resources/css/app.css`; desktop tidak berubah.
 *
 * Aturannya ada di `@layer base` (seperti diminta instruksi) tetapi selektornya DITINGGIKAN (`:is(...)` + `:not([hidden])`): di Tailwind 3
 * aturan `@layer base` hanya dipindah ke posisi `@tailwind base`, jadi utilitas `text-sm` (0,1,0) mengalahkan selektor elemen biasa (0,0,1)
 * pada select dan textarea. Terukur di Chromium (40 halaman, 360x640): selektor sederhana menyisakan 24 isian 14 px; selektor ditinggikan = 0.
 * Tes ini menjaga bentuk itu; angka sebenarnya dibuktikan harness (`docs/paket-e/harness-l16c/e2e.cjs`).
 */
class AturanIsianHpTest extends TestCase
{
    private const PENGECUALIAN = ['checkbox', 'radio', 'range', 'color', 'file', 'hidden', 'image', 'submit', 'button', 'reset'];

    /** Isi blok `{ ... }` yang kurung buka-nya di $buka (kurung bersarang diperhitungkan). */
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

    private function layerBase(): string
    {
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertSame(1, preg_match('/@layer\s+base\s*\{/', $css, $m, PREG_OFFSET_CAPTURE), 'Blok @layer base tidak ditemukan.');

        return $this->blok($css, $m[0][1] + strlen($m[0][0]) - 1);
    }

    public function test_app_css_punya_tepat_satu_aturan_isian_16px_di_layer_base_dalam_media_di_bawah_lg(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));
        $base = $this->layerBase();

        $this->assertSame(1, preg_match_all('/font-size:\s*16px/', $css), 'Harus tepat satu deklarasi font-size: 16px (satu aturan, bukan tersebar).');
        $this->assertSame(1, preg_match_all('/font-size:\s*16px/', $base), 'Aturan harus berada di dalam @layer base.');

        $this->assertSame(1, preg_match('/@media\s*\(max-width:\s*1023\.98px\)\s*\{/', $base, $m, PREG_OFFSET_CAPTURE), 'Aturan harus dibungkus @media (max-width: 1023.98px) agar desktop tidak berubah.');
        $isiMedia = $this->blok($base, $m[0][1] + strlen($m[0][0]) - 1);
        $this->assertStringContainsString('font-size: 16px', $isiMedia);

        foreach (self::PENGECUALIAN as $jenis) {
            $this->assertStringContainsString("[type=\"$jenis\"]", $isiMedia, "Jenis $jenis harus dikecualikan (bukan isian teks).");
        }
        $this->assertStringContainsString('select', $isiMedia);
        $this->assertStringContainsString('textarea', $isiMedia);
        $this->assertStringContainsString(':is(', $isiMedia, 'Selektor harus ditinggikan dengan :is(...).');
        $this->assertStringContainsString(':not([hidden])', $isiMedia, 'Peninggian spesifisitas (0,2,1) agar utilitas text-sm/text-xs tidak mengalahkan aturan.');
    }

    public function test_css_hasil_build_memuat_aturan_isian_di_bawah_lg_sebelum_utilitas(): void
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
        $css = file_get_contents(public_path('build/'.$manifest['resources/css/app.css']['file']));

        $pengecualian = implode(',', array_map(fn ($j) => "[type=$j]", self::PENGECUALIAN));
        $pola = '/@media\s*\(max-width:\s*1023\.98px\)\s*\{\s*:is\(input:not\('.preg_quote($pengecualian, '/').'\),\s*select,\s*textarea\)\s*:not\(\[hidden\]\)\s*\{\s*font-size:\s*16px\s*;?\s*\}\s*fieldset\s*\{\s*min-width:\s*0(?:px)?\s*;?\s*\}\s*\}/';
        $this->assertSame(1, preg_match($pola, $css, $cocok, PREG_OFFSET_CAPTURE), 'Aturan isian 16 px tidak ada di CSS hasil build (jalankan npm run build dari storage/framework/views kosong).');

        // Aturan ada di area base: terbit SEBELUM utilitas; yang menjamin menangnya adalah spesifisitasnya, bukan urutan.
        $this->assertLessThan(strpos($css, '.text-sm{'), $cocok[0][1]);
    }

    /**
     * Tinjauan: isian 16 px lebih lebar secara intrinsik, dan <fieldset> membawa `min-width: min-content` dari peramban. Tanpa reset ini satu isian
     * lebar melebarkan seluruh fieldset melewati layar 320 px (Edit Kursus, tab Program) dan <main overflow-x-hidden> memotongnya.
     */
    public function test_fieldset_tidak_melebar_melewati_layar_di_bawah_lg_dan_desktop_tidak_tersentuh(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertSame(1, preg_match_all('/(?<![\w-])fieldset\s*\{/', $css), 'Tepat satu aturan fieldset.');
        $this->assertSame(1, preg_match('/@media\s*\(max-width:\s*1023\.98px\)\s*\{/', $this->layerBase(), $m, PREG_OFFSET_CAPTURE));
        $isiMedia = $this->blok($this->layerBase(), $m[0][1] + strlen($m[0][0]) - 1);
        $this->assertMatchesRegularExpression('/fieldset\s*\{\s*min-width:\s*0\s*;?\s*\}/', $isiMedia, 'Reset fieldset harus di dalam media di bawah lg (desktop tidak berubah).');

        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
        $build = file_get_contents(public_path('build/'.$manifest['resources/css/app.css']['file']));
        $this->assertMatchesRegularExpression('/@media\s*\(max-width:\s*1023\.98px\)\s*\{[^@]*fieldset\s*\{\s*min-width:\s*0(?:px)?\s*;?\s*\}/', $build, 'Reset fieldset tidak ada di CSS hasil build.');
    }

    /** Baris flex/grid admin yang melewati layar 320 px sesudah isian menjadi 16 px (terukur di Chromium; geser kiri-kanan tidak mungkin: main overflow-x-hidden). */
    public function test_baris_admin_yang_melebar_karena_isian_16px_diberi_min_w_0_max_w_full_dan_grid_cols_1(): void
    {
        $edit = file_get_contents(resource_path('views/livewire/admin/course-edit.blade.php'));
        $this->assertMatchesRegularExpression('/<input type="text" wire:model\.defer="new_takeaway"[^>]*class="min-w-0 flex-1 /s', $edit, 'Isian poin materi (flex-1) butuh min-w-0 agar menyusut di 320 px.');

        $postTest = file_get_contents(resource_path('views/livewire/admin/post-test-manager.blade.php'));
        $this->assertMatchesRegularExpression('/<select wire:model="moveTargetModuleId" class="min-w-0 max-w-full /', $postTest, 'Pilihan UK tujuan butuh max-w-full: opsinya panjang.');

        $program = file_get_contents(resource_path('views/livewire/admin/course-program-content.blade.php'));
        $this->assertSame(3, preg_match_all('/class="grid grid-cols-1 md:grid-cols-2 gap-[34]"/', $program), 'Grid kolom isian: satu kolom minmax(0,1fr) di HP, bukan trek auto yang melebar mengikuti isian.');
        $this->assertDoesNotMatchRegularExpression('/class="grid md:grid-cols-2/', $program);
    }

    public function test_tidak_ada_isian_dengan_text_penting_atau_text_lebih_besar_dari_16px_yang_akan_dikecilkan_atau_mengalahkan_aturan(): void
    {
        $iter = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS));
        $diperiksa = 0;
        foreach ($iter as $berkas) {
            if (! str_ends_with($berkas->getPathname(), '.blade.php')) {
                continue;
            }
            $isi = file_get_contents($berkas->getPathname());
            preg_match_all('/<(?:input|select|textarea)\b[^>]*>/s', $isi, $tag);
            foreach ($tag[0] as $t) {
                $diperiksa++;
                $nama = str_replace(resource_path('views').'/', '', $berkas->getPathname());
                // Utilitas penting (!text-sm) mengalahkan aturan 16 px: isian kembali kecil dan iPhone memperbesar halaman.
                $this->assertDoesNotMatchRegularExpression('/class="[^"]*(?<![\w-])(?:[\w-]+:)*!text-(?:xs|sm|\[)/', $t, "$nama: text-* penting pada isian mengalahkan aturan 16 px.");
                // Aturan memaksa 16 px: isian yang sengaja lebih besar (text-base = 18 px di repo ini, lg, xl) akan dikecilkan.
                $this->assertDoesNotMatchRegularExpression('/class="[^"]*(?<![\w-])text-(?:base|lg|xl|2xl|3xl)(?![\w-])/', $t, "$nama: isian lebih besar dari 16 px akan dikecilkan oleh aturan di bawah lg.");
            }
        }
        $this->assertGreaterThan(200, $diperiksa, 'Penyisiran harus menjangkau seluruh tag isian di resources/views.');
    }
}
