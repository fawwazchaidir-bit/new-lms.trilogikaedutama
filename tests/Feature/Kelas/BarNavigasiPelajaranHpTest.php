<?php

namespace Tests\Feature\Kelas;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Kelas\Concerns\MembangunKelasHp;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16a (3.3): bar navigasi pelajaran yang menempel di bawah layar HP.
 *
 * Syarat dari instruksi: Sebelumnya, Tandai Selesai, Berikutnya diatur ulang dengan CSS pada ELEMEN YANG SAMA (tanpa salinan kedua,
 * supaya komponen `lessonVideo` dan MarkCompleteButtonTest tidak terpecah); tinggi >= 48 px; tidak tampil di halaman tes; tidak
 * menutupi isi terakhir (bar ada di aliran dokumen sebagai elemen terakhir, bukan `fixed`). Nilai piksel diukur harness Chromium.
 */
class BarNavigasiPelajaranHpTest extends TestCase
{
    use BuildsLmsFixtures;
    use MembangunKelasHp;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: list<string>, 2: int, 3: int, 4: int}> kunci pelajaran, yang belum selesai,
     *                                                                                    jumlah tombol selesai, jumlah Sebelumnya, jumlah Berikutnya
     */
    public static function jenisPelajaran(): array
    {
        return [
            'video YouTube terkunci' => ['yt', ['yt'], 1, 0, 1],
            'video unggahan mp4' => ['mp4', ['mp4'], 1, 1, 1],
            'materi teks' => ['teks', ['teks'], 1, 1, 1],
            'dokumen PDF' => ['dokumen', ['dokumen'], 1, 1, 1],
            'tugas harian' => ['tugas', ['tugas'], 0, 1, 1],
            'kuis (pelajaran terakhir)' => ['kuis', ['kuis'], 0, 1, 0],
            'materi teks yang sudah selesai' => ['teks', [], 1, 1, 1],
        ];
    }

    #[DataProvider('jenisPelajaran')]
    public function test_mark_complete_sebelumnya_berikutnya_masing_masing_tepat_satu_elemen(string $kunci, array $belumSelesai, int $selesai, int $sebelumnya, int $berikutnya): void
    {
        $k = $this->kursusKelasHp($belumSelesai);
        $slug = $k['pelajaran'][$kunci]->slug;
        $html = $this->halamanKelas($k['siswa'], $k['course'], $slug)->getContent();
        $xp = $this->domKelas($html);

        // Bar: satu elemen, berisi semua kontrol (elemen yang sama dengan desktop, hanya diatur ulang).
        $this->assertSame(1, $xp->query('//*[@data-bar-pelajaran]')->length, 'Harus tepat satu bar navigasi pelajaran.');
        $bar = $this->satu($xp, '//*[@data-bar-pelajaran]');

        $this->assertSame($selesai, $xp->query($this->denganAtribut('button', 'wire:click', 'toggleComplete'))->length, 'Tombol selesai harus tepat satu (atau nol pada tugas/kuis), tanpa salinan kedua untuk HP.');
        $this->assertSame($selesai, $xp->query($this->denganAtribut('button', 'wire:click', 'toggleComplete'), $bar)->length, 'Tombol selesai harus berada DI DALAM bar.');

        $this->assertSame($sebelumnya, $this->hitungTautan($xp, 'Materi Sebelumnya'), 'Materi Sebelumnya');
        $this->assertSame($berikutnya, $this->hitungTautan($xp, 'Materi Berikutnya'), 'Materi Berikutnya (aktif atau disabled)');
        $this->assertSame($sebelumnya, $this->hitungTautan($xp, 'Materi Sebelumnya', $bar), 'Materi Sebelumnya harus di dalam bar.');
        $this->assertSame($berikutnya, $this->hitungTautan($xp, 'Materi Berikutnya', $bar), 'Materi Berikutnya harus di dalam bar.');

        // Teks tombol yang dijaga tes lama tidak berubah (jangan diterjemahkan di paket ini).
        if ($selesai === 1) {
            $this->assertMatchesRegularExpression('/Tandai Selesai|Tonton sampai Selesai|Selesai/', $bar->textContent);
        }
    }

    public function test_bar_pelajaran_menempel_di_bawah_48px_dengan_safe_area_dan_di_aliran_dokumen(): void
    {
        $k = $this->kursusKelasHp(['teks']);
        $xp = $this->domKelas($this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent());

        $bar = $this->tokenKelas($this->satu($xp, '//*[@data-bar-pelajaran]'));
        foreach (['kelas-bar-bawah', 'max-lg:sticky', 'max-lg:bottom-0', 'max-lg:z-20', 'max-lg:!mt-auto', 'max-lg:-mx-4', 'max-lg:w-[calc(100%+2rem)]', 'max-lg:flex', 'max-lg:items-center', 'max-lg:bg-white',
            'max-lg:pb-[max(0.5rem,env(safe-area-inset-bottom))]', 'lg:pb-20', 'lg:pt-6', 'lg:mt-6'] as $token) {
            $this->assertContains($token, $bar, "Bar pelajaran kehilangan token `{$token}`.");
        }
        // Bukan fixed: bar harus di aliran dokumen supaya tidak menutupi isi terakhir (isi berakhir di atas bar).
        $this->assertNotContains('fixed', $bar);
        $this->assertNotContains('max-lg:fixed', $bar);
        // Bar adalah anak langsung kolom isi (batas sticky = seluruh kolom pelajaran) dan elemen TERAKHIR di dalamnya.
        $induk = $this->satu($xp, '//*[@data-bar-pelajaran]/..');
        $anak = array_values(array_filter(iterator_to_array($induk->childNodes), fn ($n) => $n instanceof \DOMElement));
        $this->assertTrue($anak[count($anak) - 1]->hasAttribute('data-bar-pelajaran'), 'Bar harus elemen terakhir di kolom isi.');

        // Tiga kontrol: tinggi >= 48 px (Materi Sebelumnya, Tandai Selesai, Materi Berikutnya).
        $tombolSelesai = $this->satu($xp, $this->denganAtribut('button', 'wire:click', 'toggleComplete'));
        $this->assertContains('max-lg:min-h-[48px]', $this->tokenKelas($tombolSelesai));
        $sebelumnya = $this->satu($xp, '//*[@data-bar-pelajaran]//a[contains(normalize-space(.), "Materi Sebelumnya")]');
        $berikutnya = $this->satu($xp, '//*[@data-bar-pelajaran]//a[contains(normalize-space(.), "Materi Berikutnya")] | //*[@data-bar-pelajaran]//button[@disabled][contains(normalize-space(.), "Materi Berikutnya")]');
        foreach ([$sebelumnya, $berikutnya] as $kontrol) {
            $this->assertContains('max-lg:min-h-[48px]', $this->tokenKelas($kontrol));
        }

        // Urutan tampil diatur CSS (order) pada elemen yang sama: Sebelumnya 1, Tandai Selesai 2, Berikutnya 3.
        $this->assertContains('max-lg:order-1', $this->tokenKelas($sebelumnya));
        $this->assertContains('max-lg:order-3', $this->tokenKelas($berikutnya));
        $pembungkusSelesai = $tombolSelesai->parentNode;
        $this->assertContains('max-lg:order-2', $this->tokenKelas($pembungkusSelesai));
        $this->assertContains('max-lg:flex-1', $this->tokenKelas($pembungkusSelesai));

        // Pembungkus perantara memakai display: contents di HP (kontrol menjadi anak flex bar tanpa memindah DOM) dan baris biasa di desktop.
        $n1 = $this->satu($xp, '//*[@data-bar-pelajaran]/div[1]');
        $n2 = $this->satu($xp, '//*[@data-bar-pelajaran]/div[2]');
        foreach ([$n1, $n2] as $perantara) {
            $this->assertContains('max-lg:contents', $this->tokenKelas($perantara));
            $this->assertContains('lg:flex', $this->tokenKelas($perantara));
        }
        $this->assertContains('lg:flex-row', $this->tokenKelas($n1));
        $this->assertContains('lg:justify-between', $this->tokenKelas($n1));
        $this->assertContains('lg:mt-8', $this->tokenKelas($n2));
        $this->assertContains('max-lg:contents', $this->tokenKelas($this->satu($xp, '//*[@data-bar-pelajaran]/div[1]/div[contains(concat(" ", normalize-space(@class), " "), " flex-shrink-0 ")]')));
        // Blok judul/modul di kaki disembunyikan di HP (judul pindah ke header dan blok lg:hidden) dan tampil dari lg.
        $judulKaki = $this->satu($xp, '//*[@data-bar-pelajaran]/div[1]/div[1]');
        $this->assertContains('max-lg:hidden', $this->tokenKelas($judulKaki));
        $this->assertStringContainsString('Materi Teks Uji', $judulKaki->textContent);
        $this->assertStringContainsString('Modul: Modul Uji Satu', $judulKaki->textContent);
    }

    public function test_pada_layar_sangat_sempit_sebelumnya_dan_berikutnya_menjadi_ikon_dengan_teks_untuk_pembaca_layar(): void
    {
        $k = $this->kursusKelasHp(['teks']);
        $xp = $this->domKelas($this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent());

        foreach (['Materi Sebelumnya', 'Materi Berikutnya'] as $teks) {
            $span = $this->satu($xp, '//*[@data-bar-pelajaran]//span[normalize-space(.)="'.$teks.'"]');
            $this->assertContains('max-sm:sr-only', $this->tokenKelas($span), "Teks `{$teks}` harus tetap ada untuk pembaca layar.");
            $tombol = $span->parentNode;
            $this->assertContains('max-sm:w-12', $this->tokenKelas($tombol));
            $this->assertContains('max-sm:justify-center', $this->tokenKelas($tombol));
        }
    }

    public function test_pelajaran_terakhir_menampilkan_tautan_post_test_di_bar_dengan_satu_pembungkus_teks(): void
    {
        $k = $this->kursusKelasHp(['kuis']);
        // Kuis adalah pelajaran terakhir; sesudah selesai semua, tautan Post-Test muncul menggantikan Berikutnya.
        $html = $this->halamanKelas($k['siswa'], $k['course'], 'kuis-uji')->getContent();
        $xp = $this->domKelas($html);
        $this->assertSame(0, $this->hitungTautan($xp, 'Materi Berikutnya'));

        $k2 = $this->kursusKelasHp([]);
        $xp2 = $this->domKelas($this->halamanKelas($k2['siswa'], $k2['course'], $k2['pelajaran']['kuis']->slug)->getContent());
        $post = $this->satu($xp2, '//*[@data-bar-pelajaran]//a[contains(@href, "/learn/post-test")]');
        // Semua teks dalam SATU span: item flex tunggal, jadi jarak/gap desktop sama dengan sebelum perubahan.
        $this->assertSame('Lanjut ke Post-Test', preg_replace('/\s+/', ' ', trim($post->textContent)));
        $span = $this->satu($xp2, './span', $post);
        $this->assertSame('Lanjut ke Post-Test', preg_replace('/\s+/', ' ', trim($span->textContent)));
        $this->assertContains('max-lg:order-3', $this->tokenKelas($post));
        $this->assertContains('max-lg:min-h-[48px]', $this->tokenKelas($post));
    }

    public function test_bar_pelajaran_tidak_ada_di_halaman_pre_test_post_test_dan_tugas_akhir(): void
    {
        $k = $this->kursusKelasHp();

        foreach (['pre-test', 'post-test', 'final-assignment'] as $irisan) {
            $html = $this->halamanKelas($k['siswa'], $k['course'], $irisan)->getContent();
            $xp = $this->domKelas($html);
            $this->assertSame(0, $xp->query('//*[@data-bar-pelajaran]')->length, "{$irisan}: bar navigasi pelajaran tidak boleh tampil (tes punya bar sendiri).");
            $this->assertSame(0, $xp->query($this->denganAtribut('button', 'wire:click', 'toggleComplete'))->length, "{$irisan}: tidak ada tombol selesai pelajaran.");
            $this->assertSame(0, $this->hitungTautan($xp, 'Materi Sebelumnya'));
            $this->assertSame(0, $this->hitungTautan($xp, 'Materi Berikutnya'));
        }
    }

    public function test_tombol_selesai_tetap_memenuhi_kontrak_mark_complete_pada_markup_baru(): void
    {
        // TAMBAHAN, bukan pengganti MarkCompleteButtonTest: ulang asersi inti pada HTML penuh dengan kelas bar yang baru.
        $k = $this->kursusKelasHp(['teks', 'yt']);
        $html = $this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent();

        // wire:click harus atribut PERTAMA tombol; x-data, x-text, :disabled, :class literal.
        $this->assertSame(1, preg_match('/<button\s+wire:click="toggleComplete\(true\)"[^>]*>/s', $html, $m), 'wire:click harus atribut pertama <button>.');
        $this->assertStringContainsString(':disabled="!canComplete"', $m[0]);
        $this->assertStringContainsString("{ 'opacity-50 cursor-not-allowed': !canComplete }", $m[0]);
        $this->assertStringNotContainsString('canComplete', preg_replace('/:disabled="[^"]*"|:class="[^"]*"/', '', explode('>', $m[0])[0]));
        $this->assertStringContainsString('x-data="{ canComplete: true }"', $html);
        $this->assertStringContainsString('<span x-text="canComplete ? \'Tandai Selesai\' : \'Tonton sampai Selesai\'">', $html);

        // Pembungkus x-data membawa class SEBELUM @if x-data (urutan atribut tetap), dan YouTube tetap memakai lessonVideo.
        $htmlYt = $this->halamanKelas($k['siswa'], $k['course'], 'video-yt')->getContent();
        $this->assertMatchesRegularExpression('/<div class="max-lg:order-2 max-lg:min-w-0 max-lg:flex-1"\s+x-data="typeof lessonVideo === \'function\' \? lessonVideo\(\{ videoId: \'dQw4w9WgXcQ\' \}\) : \{ canComplete: false \}"\s*>/', $htmlYt);
        $this->assertStringContainsString('Tonton sampai Selesai', $htmlYt);

        // Sudah selesai: label "Selesai" tepat setelah ikon, tanpa kata canComplete di tag tombol.
        $k2 = $this->kursusKelasHp([]);
        $htmlSelesai = $this->halamanKelas($k2['siswa'], $k2['course'], $k2['pelajaran']['teks']->slug)->getContent();
        $this->assertMatchesRegularExpression('/<\/svg>\s*Selesai\s*<!--/', $htmlSelesai);
        $this->assertSame(1, preg_match('/<button\s+wire:click="toggleComplete\(false\)"[^>]*>/s', $htmlSelesai, $mm));
        $this->assertStringContainsString(':disabled="false"', $mm[0]);
    }

    /** Jumlah <a>/<button> yang teksnya (spasi dipadatkan) memuat $teks, di seluruh halaman atau di dalam $konteks. Panel menu tidak dihitung. */
    private function hitungTautan(\DOMXPath $xp, string $teks, ?\DOMElement $konteks = null): int
    {
        $kueri = $konteks
            ? ".//a[contains(normalize-space(.), \"{$teks}\")] | .//button[contains(normalize-space(.), \"{$teks}\")]"
            : "//a[contains(normalize-space(.), \"{$teks}\")][not(ancestor::aside)] | //button[contains(normalize-space(.), \"{$teks}\")][not(ancestor::aside)]";

        return $xp->query($kueri, $konteks)->length;
    }
}
