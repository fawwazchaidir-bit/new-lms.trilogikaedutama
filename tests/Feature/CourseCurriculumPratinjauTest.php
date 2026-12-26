<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseCurriculum;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\MembuatKursusPratinjau;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\Feature\Security\TampersWithLivewireState;
use Tests\TestCase;

/**
 * L-15 (instruksi 2.2, 2.4, 4 butir 2, 3, 5): halaman Kurikulum memberi tahu video mana yang tayang sebagai pratinjau di halaman
 * program dan dari mana sumbernya. Yang dijaga: teks kotak keterangan menurut kombinasi data, lencana "Tayang di halaman program"
 * hanya di pelajaran yang benar, tiga catatan di modal pelajaran, pembaruan tanpa muat ulang halaman (komponen Livewire yang SAMA),
 * kewenangan L-13 (instruktur pemilik melihat kotak, instruktur lain tidak), dan tidak ada permukaan baru yang bisa dipanggil/diubah
 * dari browser. Bukti tampilan sungguhan di Chromium: docs/paket-e/harness-l15/e2e.cjs.
 */
class CourseCurriculumPratinjauTest extends TestCase
{
    use BuildsLmsFixtures;
    use MembuatKursusPratinjau;
    use RefreshDatabase;
    use TampersWithLivewireState;

    private function kurikulum(Course $course, $pengguna = null)
    {
        return Livewire::actingAs($pengguna ?? $this->makeUser('admin'))->test(CourseCurriculum::class, ['course' => $course]);
    }

    private function modulId(Course $course, int $nomor): int
    {
        return (int) CourseModule::where('course_id', $course->id)->where('order', $nomor)->value('id');
    }

    /** Dua pelajaran video bertanda di modul 1 (urutan 1 dan 2) dan satu di modul 2, tanpa Video perkenalan. */
    private function kursusDuaPratinjau(array $kursus = []): Course
    {
        return $this->kursusPratinjau(null, [
            ['judul' => 'Pratinjau Pertama', 'modul' => 1, 'preview' => true, 'content' => self::urlYoutube(self::ID_A)],
            ['judul' => 'Pratinjau Kedua', 'modul' => 1, 'preview' => true, 'content' => self::urlYoutube(self::ID_B)],
            ['judul' => 'Video Biasa', 'modul' => 2, 'preview' => false],
        ], $kursus);
    }

    // ------------------------------------------------------------ kotak keterangan dan lencana (instruksi 4 butir 2)

    #[DataProvider('kombinasiInstruksi')]
    public function test_kotak_menyebut_sumber_yang_benar_dan_lencana_hanya_di_pelajaran_yang_tayang(?string $perkenalan, array $pelajaran, ?string $sumber, ?string $judul, ?string $judulBerlencana): void
    {
        $course = $this->kursusPratinjau($perkenalan, $pelajaran);
        $xp = $this->dom($this->kurikulum($course));

        $kotak = '//*[@data-sumber-pratinjau]';
        $this->assertSame(1, $this->jumlah($xp, $kotak));
        $this->assertSame('status', $xp->query($kotak)->item(0)->getAttribute('role'), 'perubahan dibacakan pembaca layar');

        match ($sumber) {
            'perkenalan' => $this->assertSame(
                'Video pratinjau di halaman program: Video perkenalan (dari Video perkenalan)',
                $this->teks($xp, $kotak.'/p[@data-sumber="perkenalan"]'),
            ),
            'pelajaran' => $this->assertSame(
                "Video pratinjau di halaman program: {$judul} (dari pelajaran {$judul})",
                $this->teks($xp, $kotak.'/p[@data-sumber="pelajaran"]'),
            ),
            default => $this->assertSame(
                'Belum ada video pratinjau di halaman program. Tandai satu pelajaran video YouTube sebagai Pratinjau, atau isi Video perkenalan.',
                $this->teks($xp, $kotak.'/p[@data-sumber="kosong"]'),
            ),
        };
        // Tepat satu kalimat sumber (tidak ada dua kotak yang saling bertentangan).
        $this->assertSame(1, $this->jumlah($xp, $kotak.'/p[@data-sumber]'));

        // Lencana: hanya satu, dan tepat di baris pelajaran yang benar (saudara <h4> berjudul itu).
        $this->assertSame($judulBerlencana === null ? 0 : 1, $this->jumlah($xp, '//span[@data-tayang-di-program]'));
        if ($judulBerlencana !== null) {
            $this->assertSame(
                'Tayang di halaman program',
                $this->teks($xp, "//h4[normalize-space(.)='{$judulBerlencana}']/following-sibling::div//span[@data-tayang-di-program]"),
            );
        }
    }

    public function test_dua_pelajaran_bertanda_lencana_hanya_di_yang_paling_awal_dan_lencana_preview_lama_tetap_ada(): void
    {
        $xp = $this->dom($this->kurikulum($this->kursusDuaPratinjau()));

        $this->assertSame(1, $this->jumlah($xp, '//span[@data-tayang-di-program]'));
        $this->assertSame(1, $this->jumlah($xp, "//h4[normalize-space(.)='Pratinjau Pertama']/following-sibling::div//span[@data-tayang-di-program]"));
        $this->assertSame(0, $this->jumlah($xp, "//h4[normalize-space(.)='Pratinjau Kedua']/following-sibling::div//span[@data-tayang-di-program]"));
        // Lencana "Preview" yang sudah ada tidak diganti: kedua pelajaran bertanda tetap berlencana Preview.
        foreach (['Pratinjau Pertama', 'Pratinjau Kedua'] as $judul) {
            $this->assertSame(1, $this->jumlah($xp, "//h4[normalize-space(.)='{$judul}']/following-sibling::div//span[normalize-space(.)='Preview']"));
        }
    }

    public function test_url_perkenalan_tidak_sah_diberi_catatan_diabaikan_hanya_bila_terisi_dan_tidak_menang(): void
    {
        $kasus = [
            'vimeo' => ['https://vimeo.com/123456789', true],
            'bukan url' => ['asal ketik', true],
            'sah' => [self::urlYoutube(self::ID_PERKENALAN), false],
            'kosong' => [null, false],
            'spasi saja' => ['   ', false],
        ];

        foreach ($kasus as $nama => [$perkenalan, $adaCatatan]) {
            $course = $this->kursusPratinjau($perkenalan, [['judul' => 'Pengantar', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)]], ['slug' => 'ks-'.md5($nama)]);
            $xp = $this->dom($this->kurikulum($course));

            $this->assertSame($adaCatatan ? 1 : 0, $this->jumlah($xp, '//*[@data-sumber-pratinjau]/p[@data-intro-tidak-sah]'), $nama);
            if ($adaCatatan) {
                $this->assertSame('Video perkenalan terisi tetapi bukan tautan YouTube yang sah, jadi diabaikan.', $this->teks($xp, '//p[@data-intro-tidak-sah]'));
            }
        }
    }

    /**
     * Temuan tinjauan R1: di ponsel 390 px baris lencana (tipe, durasi, Preview, Tayang di halaman program) tidak boleh menjepit
     * lencana baru sampai 4 baris dan keluar dari kartu. Baris itu membungkus, dan lencana baru tidak dipecah per kata.
     */
    public function test_baris_lencana_membungkus_di_layar_sempit_dan_lencana_baru_tidak_dipecah(): void
    {
        $xp = $this->dom($this->kurikulum($this->kursusDuaPratinjau()));

        $lencana = $xp->query('//span[@data-tayang-di-program]');
        $this->assertSame(1, $lencana->length);
        $this->assertStringContainsString('whitespace-nowrap', $lencana->item(0)->getAttribute('class'));

        $baris = $lencana->item(0)->parentNode;
        $kelas = preg_split('/\s+/', trim($baris->getAttribute('class')));
        $this->assertContains('flex', $kelas);
        $this->assertContains('flex-wrap', $kelas, 'baris lencana membungkus alih-alih menjepit');
        $this->assertNotContains('gap-3', $kelas, 'jarak antar-baris diatur terpisah (gap-y-1) supaya baris yang membungkus tetap rapat');
        // Lencana tipe, dan Preview yang sudah ada, tetap di baris yang sama.
        $this->assertGreaterThanOrEqual(2, $xp->query('./span', $baris)->length);
    }

    // ------------------------------------------------------------ modal pelajaran (instruksi 4 butir 3)

    private function bukaModal(Course $course, string $judul, ?int $modul = null)
    {
        $pelajaran = Lesson::whereIn('module_id', $course->modules()->pluck('id'))->where('title', $judul)->firstOrFail();

        return $this->kurikulum($course)->call('openLessonModal', $modul ?? $pelajaran->module_id, $pelajaran->id);
    }

    public function test_peringatan_kuning_muncul_bila_video_perkenalan_terisi_dan_sah(): void
    {
        $course = $this->kursusPratinjau(self::urlYoutube(self::ID_PERKENALAN), [['judul' => 'Pengantar', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)]]);
        $xp = $this->dom($this->bukaModal($course, 'Pengantar'));

        $this->assertSame(
            'Video perkenalan sedang terisi, sehingga halaman program menampilkan video perkenalan, bukan pratinjau pelajaran ini. Pelajaran ini tetap bisa dibuka gratis oleh pengguna yang login.',
            $this->teks($xp, '//p[@data-pratinjau-peringatan="perkenalan"]'),
        );
        $this->assertStringContainsString('bg-amber-50', $xp->query('//p[@data-pratinjau-peringatan="perkenalan"]')->item(0)->getAttribute('class'), 'kuning');
    }

    public function test_peringatan_kuning_tidak_muncul_bila_perkenalan_kosong_atau_tidak_sah(): void
    {
        foreach ([null, '', 'https://vimeo.com/123456789'] as $i => $perkenalan) {
            $course = $this->kursusPratinjau($perkenalan, [['judul' => 'Pengantar', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)]], ['slug' => 'ks-kuning-'.$i]);

            $this->assertSame(0, $this->jumlah($this->dom($this->bukaModal($course, 'Pengantar')), '//*[@data-pratinjau-peringatan]'), (string) $perkenalan);
        }
    }

    public function test_catatan_modal_hanya_tampil_saat_saklar_pratinjau_menyala(): void
    {
        // Saklar sengaja tidak .live (perilaku lama): server selalu merender catatan, klien (Alpine) yang menyembunyikannya selama saklar mati.
        $course = $this->kursusPratinjau(self::urlYoutube(self::ID_PERKENALAN), [['judul' => 'Pengantar', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)]]);
        $xp = $this->dom($this->bukaModal($course, 'Pengantar'));

        $pembungkus = $xp->query('//*[@data-catatan-pratinjau]');
        $this->assertSame(1, $pembungkus->length);
        $this->assertSame('$wire.lessonIsPreview', $pembungkus->item(0)->getAttribute('x-show'));
        $this->assertTrue($pembungkus->item(0)->hasAttribute('x-cloak'), 'tidak berkedip sebelum Alpine siap');
        $this->assertStringContainsString('wire:model="lessonIsPreview"', $this->kurikulum($course)->call('openLessonModal', $this->modulId($course, 1))->html(), 'saklar tetap tidak .live');
    }

    /**
     * Temuan tinjauan R2: saklar Pratinjau tidak punya nama (teks "Izinkan Pratinjau Gratis" hanya saudara di luar <label>), dan
     * catatan di bawahnya tidak diumumkan. Saklar kini bernama dan menunjuk catatannya lewat aria-describedby; peringatan kuning
     * (yang mengubah apa yang tayang) ber-role=alert supaya pembaca layar diberi tahu saat saklar dinyalakan.
     */
    public function test_saklar_pratinjau_bernama_dan_catatan_serta_peringatan_diumumkan_ke_teknologi_bantu(): void
    {
        $course = $this->kursusPratinjau(self::urlYoutube(self::ID_PERKENALAN), [['judul' => 'Pengantar', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)]]);
        $xp = $this->dom($this->bukaModal($course, 'Pengantar'));

        $saklar = $xp->query('//input[@type="checkbox"][@*[name()="wire:model"]="lessonIsPreview"]');
        $this->assertSame(1, $saklar->length);
        $this->assertSame('Izinkan Pratinjau Gratis', $saklar->item(0)->getAttribute('aria-label'), 'nama aksesibel sama dengan teks yang terlihat (WCAG 2.5.3)');
        $this->assertStringContainsString('Izinkan Pratinjau Gratis', $saklar->item(0)->parentNode->parentNode->textContent, 'prasyarat: teks terlihat memang itu');

        $id = $saklar->item(0)->getAttribute('aria-describedby');
        $this->assertNotSame('', $id, 'saklar menunjuk catatannya');
        $catatan = $xp->query('//*[@id="'.$id.'"]');
        $this->assertSame(1, $catatan->length, 'id yang ditunjuk ada tepat satu');
        $this->assertTrue($catatan->item(0)->hasAttribute('data-catatan-pratinjau'), 'yang ditunjuk adalah pembungkus catatan');

        $this->assertSame('alert', $xp->query('//p[@data-pratinjau-peringatan="perkenalan"]')->item(0)->getAttribute('role'));
    }

    /** Temuan tinjauan R3: judul tanpa spasi (mis. URL) tidak boleh keluar dari kotak keterangan dan catatan modal. */
    public function test_kotak_dan_catatan_modal_memutus_judul_panjang_tanpa_spasi(): void
    {
        $panjang = 'https://contoh.example/'.str_repeat('A', 150);
        $course = $this->kursusPratinjau(null, [['judul' => $panjang, 'preview' => true, 'content' => self::urlYoutube(self::ID_A)]]);

        $this->assertStringContainsString('break-words', $this->dom($this->kurikulum($course))->query('//*[@data-sumber-pratinjau]')->item(0)->getAttribute('class'));
        $this->assertStringContainsString('break-words', $this->dom($this->bukaModal($course, $panjang))->query('//*[@data-catatan-pratinjau]')->item(0)->getAttribute('class'));
    }

    /** @return array<string, array{0: string, 1: string|null}> */
    public static function pelajaranBukanYoutube(): array
    {
        return [
            'PDF' => ['document', 'lesson_documents/x.pdf'],
            'teks' => ['text', '<p>Isi artikel yang cukup panjang.</p>'],
            'kuis' => ['quiz', null],
            'tugas' => ['task', 'lesson_tasks/x.zip'],
            'video unggahan' => ['video', 'lesson_videos/x.mp4'],
        ];
    }

    #[DataProvider('pelajaranBukanYoutube')]
    public function test_catatan_abu_abu_untuk_pelajaran_yang_bukan_video_youtube(string $type, ?string $isi): void
    {
        $course = $this->kursusPratinjau(null, [['judul' => 'Bahan Ajar', 'type' => $type, 'content' => $isi, 'preview' => true]]);
        $xp = $this->dom($this->bukaModal($course, 'Bahan Ajar'));

        $this->assertSame(
            'Pelajaran ini bisa dibuka gratis, tetapi tidak tampil sebagai video di halaman program (hanya video YouTube yang bisa).',
            $this->teks($xp, '//p[@data-pratinjau-catatan="bukan-youtube"]'),
        );
        $this->assertStringContainsString('text-gray-500', $xp->query('//p[@data-pratinjau-catatan="bukan-youtube"]')->item(0)->getAttribute('class'), 'abu-abu');
        $this->assertSame(0, $this->jumlah($xp, '//*[@data-pratinjau-peringatan]'));
    }

    public function test_tidak_ada_catatan_bukan_youtube_untuk_video_youtube_dan_catatan_mengikuti_isian_formulir(): void
    {
        $course = $this->kursusPratinjau(null, [['judul' => 'Pengantar', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)]]);
        $c = $this->bukaModal($course, 'Pengantar');

        $this->assertSame(0, $this->jumlah($this->dom($c), '//*[@data-pratinjau-catatan="bukan-youtube"]'));

        // Jenis diganti di formulir (wire:model.live) sebelum disimpan: catatan langsung muncul.
        $c->set('lessonType', 'document');
        $this->assertSame(1, $this->jumlah($this->dom($c), '//*[@data-pratinjau-catatan="bukan-youtube"]'));

        // Sumber video diganti ke unggahan: sama.
        $c->set('lessonType', 'video')->set('lessonVideoSource', 'upload');
        $this->assertSame(1, $this->jumlah($this->dom($c), '//*[@data-pratinjau-catatan="bukan-youtube"]'));

        // Kembali ke tautan dengan YouTube sah: hilang; tautan yang bukan YouTube: muncul.
        $c->set('lessonVideoSource', 'url')->set('lessonContent', self::urlYoutube(self::ID_B));
        $this->assertSame(0, $this->jumlah($this->dom($c), '//*[@data-pratinjau-catatan="bukan-youtube"]'));
        $c->set('lessonContent', 'https://vimeo.com/123456789');
        $this->assertSame(1, $this->jumlah($this->dom($c), '//*[@data-pratinjau-catatan="bukan-youtube"]'));
    }

    public function test_catatan_pratinjau_paling_awal_untuk_pelajaran_yang_kalah_urutan(): void
    {
        $course = $this->kursusDuaPratinjau();

        $kedua = $this->dom($this->bukaModal($course, 'Pratinjau Kedua'));
        $this->assertSame('Halaman program menampilkan pratinjau paling awal: Pratinjau Pertama.', $this->teks($kedua, '//p[@data-pratinjau-catatan="lebih-awal"]'));
        $this->assertSame(0, $this->jumlah($kedua, '//*[@data-pratinjau-catatan="bukan-youtube"]'));

        // Pelajaran yang sedang tayang sendiri: tidak ada catatan itu.
        $this->assertSame(0, $this->jumlah($this->dom($this->bukaModal($course, 'Pratinjau Pertama')), '//*[@data-pratinjau-catatan="lebih-awal"]'));

        // Pelajaran biasa di modul berikutnya (belum bertanda): saklar bisa dinyalakan, dan yang tayang tetap yang lebih awal.
        $this->assertSame(1, $this->jumlah($this->dom($this->bukaModal($course, 'Video Biasa')), '//*[@data-pratinjau-catatan="lebih-awal"]'));
    }

    public function test_pelajaran_baru_dianggap_di_ujung_modul_yang_dipilih_saat_membandingkan_urutan(): void
    {
        $course = $this->kursusDuaPratinjau();

        // Pelajaran baru di modul 2 (sesudah pemenang di modul 1): ada catatan "paling awal".
        $baruDiModul2 = $this->dom($this->kurikulum($course)->call('openLessonModal', $this->modulId($course, 2)));
        $this->assertSame('Halaman program menampilkan pratinjau paling awal: Pratinjau Pertama.', $this->teks($baruDiModul2, '//p[@data-pratinjau-catatan="lebih-awal"]'));

        // Pelajaran baru di modul 1 ditaruh di ujung modul (sesudah pemenang): tetap ada catatan.
        $baruDiModul1 = $this->dom($this->kurikulum($course)->call('openLessonModal', $this->modulId($course, 1)));
        $this->assertSame(1, $this->jumlah($baruDiModul1, '//*[@data-pratinjau-catatan="lebih-awal"]'));

        // Pemenang di modul 2: pelajaran baru di modul 1 akan lebih awal, jadi TIDAK ada catatan; di modul 2 ada.
        $akhir = $this->kursusPratinjau(null, [
            ['judul' => 'Biasa', 'modul' => 1, 'preview' => false],
            ['judul' => 'Pemenang', 'modul' => 2, 'preview' => true, 'content' => self::urlYoutube(self::ID_A)],
        ], ['slug' => 'ks-pemenang-modul-2']);
        $this->assertSame(0, $this->jumlah($this->dom($this->kurikulum($akhir)->call('openLessonModal', $this->modulId($akhir, 1))), '//*[@data-pratinjau-catatan="lebih-awal"]'));
        $this->assertSame(1, $this->jumlah($this->dom($this->kurikulum($akhir)->call('openLessonModal', $this->modulId($akhir, 2))), '//*[@data-pratinjau-catatan="lebih-awal"]'));
        // Pelajaran biasa di modul 1 (lebih awal dari pemenang): tidak ada catatan.
        $this->assertSame(0, $this->jumlah($this->dom($this->bukaModal($akhir, 'Biasa')), '//*[@data-pratinjau-catatan="lebih-awal"]'));
    }

    public function test_pelajaran_bertanda_pdf_yang_lebih_awal_tidak_dihitung_sebagai_pratinjau_paling_awal(): void
    {
        $course = $this->kursusPratinjau(null, [
            ['judul' => 'PDF Awal', 'type' => 'document', 'content' => 'x.pdf', 'preview' => true],
            ['judul' => 'Video Tayang', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)],
        ]);

        $this->assertSame(0, $this->jumlah($this->dom($this->bukaModal($course, 'PDF Awal')), '//*[@data-pratinjau-catatan="lebih-awal"]'));
        // Dari sisi PDF: catatan non-YouTube; dari sisi video: tidak ada catatan pratinjau lebih awal (PDF tidak dihitung).
        $this->assertSame(1, $this->jumlah($this->dom($this->bukaModal($course, 'PDF Awal')), '//*[@data-pratinjau-catatan="bukan-youtube"]'));
        $this->assertSame(0, $this->jumlah($this->dom($this->bukaModal($course, 'Video Tayang')), '//*[@data-pratinjau-catatan="lebih-awal"]'));
    }

    public function test_bila_video_perkenalan_menang_catatan_pratinjau_paling_awal_tidak_muncul_karena_tidak_benar(): void
    {
        $course = $this->kursusPratinjau(self::urlYoutube(self::ID_PERKENALAN), [
            ['judul' => 'Pertama', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)],
            ['judul' => 'Kedua', 'preview' => true, 'content' => self::urlYoutube(self::ID_B)],
        ]);
        $xp = $this->dom($this->bukaModal($course, 'Kedua'));

        $this->assertSame(1, $this->jumlah($xp, '//*[@data-pratinjau-peringatan="perkenalan"]'));
        $this->assertSame(0, $this->jumlah($xp, '//*[@data-pratinjau-catatan="lebih-awal"]'));
    }

    // ------------------------------------------------------------ skenario laporan pemilik (instruksi 4 butir 5) dan tanpa muat ulang

    public function test_skenario_laporan_pemilik_video_perkenalan_terisi_lalu_pratinjau_pelajaran_dimatikan_kotak_menunjuk_video_perkenalan(): void
    {
        $course = $this->kursusPratinjau(self::urlYoutube(self::ID_PERKENALAN), [
            ['judul' => 'Pelajaran A', 'modul' => 1, 'preview' => true, 'content' => self::urlYoutube(self::ID_A)],
            ['judul' => 'Pelajaran B', 'modul' => 1, 'preview' => true, 'content' => self::urlYoutube(self::ID_B)],
        ]);
        $c = $this->bukaModal($course, 'Pelajaran B');

        // Pratinjau B dimatikan dan disimpan di komponen yang sama: halaman depan tetap video perkenalan, dan kotak SEKARANG mengatakannya.
        $c->set('lessonIsPreview', false)->call('saveLesson')->assertHasNoErrors();
        $this->assertFalse((bool) Lesson::where('title', 'Pelajaran B')->value('is_preview'));
        $xp = $this->dom($c);
        $this->assertSame('perkenalan', $xp->query('//*[@data-sumber-pratinjau]/p[@data-sumber]')->item(0)->getAttribute('data-sumber'));
        $this->assertSame('Video pratinjau di halaman program: Video perkenalan (dari Video perkenalan)', $this->teks($xp, '//p[@data-sumber="perkenalan"]'));
        $this->assertSame(0, $this->jumlah($xp, '//span[@data-tayang-di-program]'));
        $this->assertSame(1, $this->jumlah($xp, '//a[@data-ubah-video-perkenalan]'), 'admin tahu ke mana harus mengubahnya');

        // Yang tayang di halaman depan memang video perkenalan (jawaban yang sama dengan kotak).
        $this->assertSame(self::ID_PERKENALAN, \App\Support\ProgramPage::forCourse(Course::findOrFail($course->id))->preview['video_id']);
    }

    public function test_tabel_laporan_pemilik_setiap_langkah_dibaca_dari_kotak_tanpa_muat_ulang(): void
    {
        $course = $this->kursusPratinjau(null, [
            ['judul' => 'Pelajaran A', 'modul' => 1, 'preview' => false, 'content' => self::urlYoutube(self::ID_A)],
            ['judul' => 'Pelajaran B', 'modul' => 1, 'preview' => false, 'content' => self::urlYoutube(self::ID_B)],
        ]);
        $c = $this->kurikulum($course);
        $kotak = fn () => $this->dom($c)->query('//*[@data-sumber-pratinjau]/p[@data-sumber]')->item(0);
        $ubah = function (string $judul, bool $preview, ?string $tautan = null) use ($c, $course) {
            $pelajaran = Lesson::whereIn('module_id', $course->modules()->pluck('id'))->where('title', $judul)->firstOrFail();
            $c->call('openLessonModal', $pelajaran->module_id, $pelajaran->id)->set('lessonIsPreview', $preview);
            if ($tautan !== null) {
                $c->set('lessonContent', $tautan);
            }
            $c->call('saveLesson')->assertHasNoErrors();
        };

        $this->assertSame('kosong', $kotak()->getAttribute('data-sumber'));

        $ubah('Pelajaran A', true);                                                                  // A dinyalakan
        $this->assertSame('pelajaran', $kotak()->getAttribute('data-sumber'));
        $this->assertStringContainsString('Pelajaran A (dari pelajaran Pelajaran A)', preg_replace('/\s+/', ' ', $kotak()->textContent));
        $this->assertSame(1, $this->jumlah($this->dom($c), "//h4[normalize-space(.)='Pelajaran A']/following-sibling::div//span[@data-tayang-di-program]"));

        $ubah('Pelajaran A', false);                                                                 // A dimatikan
        $this->assertSame('kosong', $kotak()->getAttribute('data-sumber'));
        $this->assertSame(0, $this->jumlah($this->dom($c), '//span[@data-tayang-di-program]'), 'lencana hilang tanpa muat ulang');

        $ubah('Pelajaran B', true);                                                                  // dipindah ke B
        $this->assertStringContainsString('Pelajaran B (dari pelajaran Pelajaran B)', preg_replace('/\s+/', ' ', $kotak()->textContent));
        $this->assertSame(1, $this->jumlah($this->dom($c), "//h4[normalize-space(.)='Pelajaran B']/following-sibling::div//span[@data-tayang-di-program]"));

        $ubah('Pelajaran B', true, self::urlYoutube('GantiTautan'));                              // tautan B diganti
        $this->assertSame('GantiTautan', \App\Support\ProgramPage::sumberPratinjau(Course::findOrFail($course->id))['video_id']);
        $this->assertSame('pelajaran', $kotak()->getAttribute('data-sumber'));

        Course::whereKey($course->id)->update(['intro_video_url' => self::urlYoutube(self::ID_PERKENALAN)]);   // perkenalan diisi di isi program
        $c->call('$refresh');
        $this->assertSame('perkenalan', $kotak()->getAttribute('data-sumber'));
        $this->assertSame(0, $this->jumlah($this->dom($c), '//span[@data-tayang-di-program]'));

        $ubah('Pelajaran B', false);                                                                 // B dimatikan, perkenalan masih terisi
        $this->assertSame('perkenalan', $kotak()->getAttribute('data-sumber'), 'inti laporan: tetap video perkenalan, dan kotak menyebutnya');
    }

    public function test_hapus_pelajaran_dan_urut_ulang_langsung_memperbarui_kotak_dan_lencana(): void
    {
        $course = $this->kursusDuaPratinjau();
        $a = $this->idPelajaran($course, 'Pratinjau Pertama');
        $b = $this->idPelajaran($course, 'Pratinjau Kedua');
        $biasa = $this->idPelajaran($course, 'Video Biasa');
        $c = $this->kurikulum($course);
        $badge = fn (string $judul) => $this->jumlah($this->dom($c), "//h4[normalize-space(.)='{$judul}']/following-sibling::div//span[@data-tayang-di-program]");

        $this->assertSame([1, 0], [$badge('Pratinjau Pertama'), $badge('Pratinjau Kedua')]);

        // Urut ulang: B sekarang paling awal di modul 1.
        $c->call('updateLessonOrder', [$b, $a]);
        $this->assertSame([0, 1], [$badge('Pratinjau Pertama'), $badge('Pratinjau Kedua')]);
        $this->assertStringContainsString('Pratinjau Kedua (dari pelajaran Pratinjau Kedua)', preg_replace('/\s+/', ' ', $this->teks($this->dom($c), '//p[@data-sumber="pelajaran"]')));

        // Hapus pemenang: yang tayang jatuh ke pelajaran bertanda berikutnya.
        $c->call('deleteLesson', $b);
        $this->assertSame(1, $badge('Pratinjau Pertama'));

        // Hapus yang terakhir: tidak ada lagi.
        $c->call('deleteLesson', $a);
        $xp = $this->dom($c);
        $this->assertSame(0, $this->jumlah($xp, '//span[@data-tayang-di-program]'));
        $this->assertSame(1, $this->jumlah($xp, '//p[@data-sumber="kosong"]'));
        $this->assertNotNull(Lesson::find($biasa));
    }

    public function test_menyimpan_modul_lain_tidak_mengubah_kotak(): void
    {
        $course = $this->kursusDuaPratinjau();
        $c = $this->kurikulum($course)->call('openModuleModal', $this->modulId($course, 2))->set('moduleTitle', 'Modul Dua Diganti')->call('saveModule');

        $this->assertSame(1, $this->jumlah($this->dom($c), '//p[@data-sumber="pelajaran"]'));
        $this->assertSame(1, $this->jumlah($this->dom($c), '//span[@data-tayang-di-program]'));
    }

    // ------------------------------------------------------------ tautan dan kewenangan L-13

    public function test_admin_melihat_tautan_lihat_halaman_program_tab_baru_dan_ubah_video_perkenalan_ke_isi_program(): void
    {
        $course = $this->kursusDuaPratinjau(['slug' => 'kelas-pratinjau']);
        $xp = $this->dom($this->kurikulum($course));

        $lihat = $xp->query('//*[@data-sumber-pratinjau]//a[@data-lihat-halaman-program]');
        $this->assertSame(1, $lihat->length);
        $this->assertSame(route('courses.show', 'kelas-pratinjau'), $lihat->item(0)->getAttribute('href'));
        $this->assertSame('_blank', $lihat->item(0)->getAttribute('target'));
        $this->assertStringContainsString('noopener', $lihat->item(0)->getAttribute('rel'));
        $this->assertSame('Lihat halaman program', trim($lihat->item(0)->textContent));

        $ubah = $xp->query('//*[@data-sumber-pratinjau]//a[@data-ubah-video-perkenalan]');
        $this->assertSame(1, $ubah->length);
        $this->assertSame(route('admin.courses.edit', $course).'#pc-video', $ubah->item(0)->getAttribute('href'));
        $this->assertSame('Ubah Video perkenalan', trim($ubah->item(0)->textContent));
        $this->assertSame(0, $this->jumlah($xp, '//*[@data-video-perkenalan-hanya-admin]'), 'admin boleh mengubahnya: tanpa catatan "hanya admin"');
    }

    public function test_instruktur_pemilik_melihat_kotak_tanpa_tautan_ke_isi_program_yang_khusus_admin(): void
    {
        $pemilik = $this->makeUser('instructor');
        $course = $this->kursusDuaPratinjau(['instructor_id' => $pemilik->id]);
        $c = $this->kurikulum($course, $pemilik);
        $xp = $this->dom($c);

        $this->assertSame(1, $this->jumlah($xp, '//*[@data-sumber-pratinjau]/p[@data-sumber="pelajaran"]'));
        $this->assertSame(1, $this->jumlah($xp, '//a[@data-lihat-halaman-program]'));
        $this->assertSame(0, $this->jumlah($xp, '//a[@data-ubah-video-perkenalan]'), 'halaman isi program khusus admin: tanpa tautan yang akan berujung buntu');
        $this->assertStringNotContainsString('#pc-video', $c->html());
        // Temuan tinjauan R5/H4: pemilik tidak dibiarkan bertanya-tanya siapa yang bisa mengubah Video perkenalan.
        $this->assertSame(
            'Video perkenalan hanya dapat diubah oleh admin.',
            $this->teks($xp, '//*[@data-sumber-pratinjau]//span[@data-video-perkenalan-hanya-admin]'),
        );
    }

    public function test_instruktur_lain_dan_peserta_tetap_ditolak_dan_tidak_pernah_melihat_kotak(): void
    {
        $course = $this->kursusDuaPratinjau(['instructor_id' => $this->makeUser('instructor')->id]);

        foreach ([$this->makeUser('instructor'), $this->makeUser('student')] as $pengguna) {
            $this->kurikulum($course, $pengguna)->assertForbidden();
        }

        // Permintaan lanjutan juga ditolak bila kursus dipindahkan ke instruktur lain sesudah halaman dimuat (hook penjaga L-13a).
        $pemilik = Course::findOrFail($course->id)->instructor;
        $c = $this->kurikulum($course, $pemilik);
        $this->assertSame(200, $this->statusOf(fn () => $c->call('$refresh')));
        $course->forceFill(['instructor_id' => $this->makeUser('instructor')->id])->save();
        $this->assertSame(403, $this->statusOf(fn () => $c->call('$refresh')));
    }

    public function test_kursus_draf_diberi_catatan_bukan_tautan_yang_pasti_404(): void
    {
        $course = $this->kursusDuaPratinjau(['status' => 'draft']);
        $xp = $this->dom($this->kurikulum($course));

        $this->assertSame(0, $this->jumlah($xp, '//a[@data-lihat-halaman-program]'));
        $this->assertSame('Kursus masih draf: halaman program belum bisa dibuka publik.', $this->teks($xp, '//*[@data-kursus-draf]'));
        // Kotak sumber tetap tampil untuk kursus draf.
        $this->assertSame(1, $this->jumlah($xp, '//p[@data-sumber="pelajaran"]'));
    }

    public function test_kotak_juga_tampil_di_tab_kurikulum_halaman_edit_kursus_dan_di_rute_kurikulum_penuh(): void
    {
        $pemilik = $this->makeUser('instructor');
        $course = $this->kursusDuaPratinjau(['instructor_id' => $pemilik->id]);

        foreach ([$this->makeUser('admin'), $pemilik] as $pengguna) {
            foreach ([route('admin.courses.edit', ['course' => $course, 'tab' => 'curriculum']), route('admin.courses.curriculum', $course)] as $url) {
                $respons = $this->actingAs($pengguna)->get($url)->assertOk();
                $respons->assertSee('Video pratinjau di halaman program:', false)->assertSee('Tayang di halaman program', false);
            }
        }
    }

    // ------------------------------------------------------------ permukaan baru dan kueri

    public function test_tidak_ada_properti_atau_metode_publik_baru_yang_bisa_dipanggil_atau_diubah_dari_browser(): void
    {
        $course = $this->kursusDuaPratinjau();
        $c = $this->kurikulum($course);

        // Snapshot (yang dikirim ke browser) tidak memuat satu pun data pratinjau: semuanya dihitung server di render().
        $data = json_encode($c->snapshot['data']);
        foreach (['pratinjau', 'tayang', 'sumber', 'lebihAwal', 'bukanYoutube', 'introTerisi'] as $kata) {
            $this->assertStringNotContainsStringIgnoringCase($kata, $data, "snapshot memuat {$kata}");
        }

        $this->assertTrue((new \ReflectionMethod(CourseCurriculum::class, 'pratinjauProgram'))->isProtected());
        $this->expectException(MethodNotFoundException::class);
        $c->call('pratinjauProgram');
    }

    public function test_render_tidak_menambah_kueri_dan_tidak_membaca_isi_pelajaran_satu_per_satu(): void
    {
        $kecil = $this->kursusPratinjau(null, [['judul' => 'Satu', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)]], ['slug' => 'ks-kecil']);
        $besar = $this->makeCourse(null, ['slug' => 'ks-besar', 'status' => 'published']);
        foreach (range(1, 6) as $m) {
            $modul = CourseModule::create(['course_id' => $besar->id, 'title' => 'M'.$m, 'order' => $m]);
            foreach (range(1, 12) as $l) {
                Lesson::create(['module_id' => $modul->id, 'title' => "L{$m}-{$l}", 'slug' => "kb-{$m}-{$l}", 'type' => 'video', 'content' => self::urlYoutube('Besar'.sprintf('%02d%02d', $m, $l).'X'),
                    'duration' => 60, 'order' => $l, 'is_preview' => $l % 3 === 0]);
            }
        }

        $hitung = function (Course $course): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->kurikulum($course);
            $log = collect(DB::getQueryLog())->pluck('query');
            DB::disableQueryLog();

            return [$log->count(), $log->filter(fn ($q) => str_contains($q, 'select `content` from `lessons`'))->count(), $log->filter(fn ($q) => str_contains($q, '`is_preview` = ?'))->count()];
        };

        [$kueriKecil] = $hitung($kecil);
        [$kueriBesar, $bacaIsi, $kandidat] = $hitung($besar);

        $this->assertSame($kueriKecil, $kueriBesar, 'jumlah kueri tidak bergantung pada ukuran kursus (72 pelajaran vs 1)');
        $this->assertSame(0, $bacaIsi, 'isi pelajaran dibaca dari atribut yang sudah dimuat, bukan satu per satu');
        $this->assertSame(0, $kandidat, 'modul kandidat (kueri tambahan) tidak dipakai di Kurikulum');
    }
}
