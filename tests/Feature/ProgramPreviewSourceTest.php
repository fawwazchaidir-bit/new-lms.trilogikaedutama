<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Support\ProgramContent;
use App\Support\ProgramPage;
use App\Support\ProgramPreviewSource;
use App\Support\YouTube;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\Feature\Concerns\MembuatKursusPratinjau;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-15 (instruksi 2.1 dan 4 butir 1): "video yang tayang sebagai pratinjau" punya SATU sumber kebenaran (ProgramPreviewSource::pilih),
 * dipakai halaman publik (ProgramPage::$preview) dan tampilan admin (ProgramPage::sumberPratinjau). Aturan pemilihannya TIDAK
 * berubah: Video perkenalan yang sah, lalu pelajaran video YouTube bertanda pratinjau yang paling awal.
 *
 * Bukti "tidak berubah": referensi() di bawah adalah SALINAN BEKU badan ProgramPage::resolvePreview() pada 9cdaef5 (sebelum ekstraksi).
 * Tes properti membandingkan array $preview yang dihasilkan kode sekarang dengan referensi itu secara utuh (assertSame) pada banyak
 * kombinasi acak. Jangan "memperbaiki" referensi() agar mengikuti kode: bila aturan memang sengaja diubah, ubahlah dengan sadar.
 */
class ProgramPreviewSourceTest extends TestCase
{
    use BuildsLmsFixtures;
    use MembuatKursusPratinjau;
    use RefreshDatabase;

    /** Jumlah benih tes properti; dipakai juga oleh tes sebaran. */
    private const BENIH = 120;

    private const URL_SAH = [
        'https://youtu.be/%s', 'https://www.youtube.com/watch?v=%s', 'https://www.youtube.com/watch?v=%s&list=PLxx&t=30s', 'https://youtube.com/embed/%s',
        'https://www.youtube.com/shorts/%s', 'https://www.youtube.com/live/%s?si=abc', 'https://m.youtube.com/watch?v=%s', 'http://youtu.be/%s',
        '  https://youtu.be/%s  ',
    ];

    private const URL_TAK_SAH = [
        '', 'https://vimeo.com/123456789', 'lesson_videos/abc.mp4', 'https://youtube.com@evil.com/watch?v=AbCdEfGhIjK', 'https://youtu.be/pendek',
        "https://youtu.be/AbCdEfGhIjK\nhttps://evil.example", 'https://www.youtube.com/watch?v=AbCdEfGhIjKLMN', 'javascript:alert(1)',
        'https://youtube.com.evil.example/watch?v=AbCdEfGhIjK',
        // S14 desain: ID berakhiran newline lolos YouTube::id. Kedua jalur (lama dan baru) sama-sama meloloskannya, jadi kesetaraan tetap berlaku.
        "https://www.youtube.com/watch?v=AbCdEfGhIjK%0A",
    ];

    private static function idVideo(int $n): string
    {
        return substr(str_pad(strtr(base64_encode(md5('id'.$n, true)), '+/=', '-_A'), 11, 'A'), 0, 11);
    }

    // ------------------------------------------------------------ rujukan beku

    /**
     * SALINAN BEKU badan ProgramPage::resolvePreview() pada 9cdaef5, ditambah `lesson_id` (tidak ikut pilihan; hanya untuk pembanding).
     *
     * @return array{preview: array{video_id: string, poster: string, title: string}|null, lesson_id: int|null}
     */
    private function referensi(Course $course, Collection $modules): array
    {
        $intro = YouTube::id(is_string($course->intro_video_url) ? $course->intro_video_url : null);

        if ($intro !== null) {
            return ['lesson_id' => null, 'preview' => [
                'video_id' => $intro,
                'poster' => ProgramContent::image(ProgramContent::get($course, 'preview_poster')) ?? 'https://i.ytimg.com/vi/'.$intro.'/hqdefault.jpg',
                'title' => 'Video perkenalan',
            ]];
        }

        foreach ($modules as $module) {
            foreach ($module->lessons as $lesson) {
                if (! $lesson->is_preview || $lesson->type !== 'video') {
                    continue;
                }

                $videoId = YouTube::id((string) Lesson::whereKey($lesson->id)->value('content'));

                if ($videoId === null) {
                    continue;
                }

                $poster = ProgramContent::image(ProgramContent::get($course, 'preview_poster'))
                    ?? 'https://i.ytimg.com/vi/'.$videoId.'/hqdefault.jpg';

                return ['lesson_id' => (int) $lesson->id, 'preview' => ['video_id' => $videoId, 'poster' => $poster, 'title' => (string) $lesson->title]];
            }
        }

        return ['lesson_id' => null, 'preview' => null];
    }

    /** Kursus acak yang ditentukan sepenuhnya oleh benih (tanpa mt_srand global: tidak memengaruhi tes lain). */
    private function kursusAcak(int $seed): Course
    {
        $r = new Randomizer(new Mt19937($seed));
        $intro = [null, '', '   ', 'https://youtu.be/'.self::idVideo(9000 + $seed), 'https://vimeo.com/1', "https://youtu.be/AbCdEfGhIjK\nx"][$r->getInt(0, 5)];
        $kursus = ['slug' => 'ks-'.$seed, 'intro_video_url' => $intro];

        // Sebagian kursus punya sampul bawaan (aset config yang ada di public/): array $preview dibandingkan UTUH, termasuk 'poster'.
        if ($r->getInt(0, 2) === 0) {
            $kursus['page_content'] = ['preview_poster' => 'images/program/professional-trainer/poster.webp'];
        }

        $course = $this->makeCourse(null, $kursus);
        $nomor = 0;
        $urutanModul = $r->shuffleArray(range(1, 6));

        for ($m = 0, $jumlahModul = $r->getInt(0, 4); $m < $jumlahModul; $m++) {
            $modul = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul '.$m, 'order' => $urutanModul[$m]]);
            $urutanPelajaran = $r->shuffleArray(range(1, 8));

            for ($l = 0, $jumlah = $r->getInt(0, 5); $l < $jumlah; $l++) {
                $type = ['video', 'video', 'video', 'document', 'text', 'quiz', 'task'][$r->getInt(0, 6)];
                $nomor++;
                $url = $r->getInt(0, 3) === 0
                    ? self::URL_TAK_SAH[$r->getInt(0, count(self::URL_TAK_SAH) - 1)]
                    : sprintf(self::URL_SAH[$r->getInt(0, count(self::URL_SAH) - 1)], self::idVideo($nomor));

                Lesson::create([
                    'module_id' => $modul->id,
                    'title' => 'P'.$seed.'-'.$m.'-'.$l.($r->getInt(0, 4) === 0 ? ' <b>"x"</b>' : ''),
                    'slug' => 'rs-'.$seed.'-'.$nomor,
                    'type' => $type,
                    // Pelajaran bukan video kadang berisi tautan YouTube sah: syarat "bertipe video" harus benar-benar diuji.
                    'content' => $type === 'video' || $r->getInt(0, 1) === 1 ? $url : 'x',
                    'duration' => 60,
                    'order' => $urutanPelajaran[$l],
                    'is_preview' => $r->getInt(0, 2) > 0,
                ]);
            }
        }

        // Satu pelajaran KURSUS INI dihapus sesudah dibuat (urutan sisanya tetap). Dipilih dari benih, bukan dengan RAND() basis data
        // (yang tidak berbenih dan bisa memilih pelajaran kursus lain): data dan jumlah asersi harus sama pada setiap putaran dan di kedua DB.
        if ($r->getInt(0, 3) === 0) {
            $ids = Lesson::whereIn('module_id', $course->modules()->pluck('id'))->orderBy('id')->pluck('id');

            if ($ids->isNotEmpty()) {
                Lesson::whereKey($ids[$r->getInt(0, $ids->count() - 1)])->delete();
            }
        }

        return Course::findOrFail($course->id);
    }

    /** Modul gaya halaman publik: kolom ringan saja, TANPA `content`. */
    private function modulRingan(Course $course): Course
    {
        return Course::with(['modules.lessons' => fn ($q) => $q->select('id', 'module_id', 'title', 'slug', 'type', 'duration', 'order', 'is_preview', 'is_bonus')])
            ->findOrFail($course->id);
    }

    // ------------------------------------------------------------ properti kesetaraan

    public static function benih(): array
    {
        return array_map(fn (int $i) => [$i], range(1, self::BENIH));
    }

    #[DataProvider('benih')]
    public function test_pratinjau_halaman_publik_sama_utuh_dengan_kode_lama_dan_sumber_admin_konsisten(int $seed): void
    {
        $course = $this->kursusAcak($seed);
        $ringan = $this->modulRingan($course);
        $penuh = Course::with('modules.lessons')->findOrFail($course->id);

        $ref = $this->referensi($penuh, $penuh->modules);
        $publik = ProgramPage::forCourse($ringan);

        // Halaman publik: array UTUH sama dengan kode lama (urutan kunci, nilai, tipe).
        $this->assertSame($ref['preview'], $publik->preview, "benih {$seed}: preview halaman publik berbeda dari kode lama");

        // Admin: tiga cara memanggilnya harus menghasilkan hal yang sama persis.
        $dariKurikulum = ProgramPage::sumberPratinjau($penuh, $penuh->modules);
        $dariKandidat = ProgramPage::sumberPratinjau(Course::findOrFail($course->id));
        $dariModulRingan = ProgramPage::sumberPratinjau($ringan, $ringan->modules); // pengaman: kolom `content` tidak dimuat
        $this->assertSame($dariKurikulum, $dariKandidat, "benih {$seed}: Kurikulum vs kandidat");
        $this->assertSame($dariKurikulum, $dariModulRingan, "benih {$seed}: Kurikulum vs modul tanpa kolom content");

        if ($ref['preview'] === null) {
            $this->assertNull($dariKurikulum);

            return;
        }

        $this->assertSame($ref['preview']['video_id'], $dariKurikulum['video_id']);
        $this->assertSame($ref['preview']['title'], $dariKurikulum['judul']);
        $this->assertSame($ref['lesson_id'], $dariKurikulum['lesson_id']);
        $this->assertSame($ref['lesson_id'] === null ? 'perkenalan' : 'pelajaran', $dariKurikulum['sumber']);
    }

    public function test_sebaran_benih_mencakup_tanpa_pratinjau_perkenalan_dan_pelajaran(): void
    {
        $hasil = ['null' => 0, 'perkenalan' => 0, 'pelajaran' => 0];

        foreach (range(1, self::BENIH) as $seed) {
            $course = $this->kursusAcak($seed);
            $ref = $this->referensi($course, $course->modules);
            $hasil[$ref['preview'] === null ? 'null' : ($ref['lesson_id'] === null ? 'perkenalan' : 'pelajaran')]++;
        }

        // Tanpa sebaran ini tes properti bisa lulus dengan sia-sia (mis. seluruh benih menghasilkan null).
        foreach ($hasil as $jenis => $jumlah) {
            $this->assertGreaterThanOrEqual(10, $jumlah, "benih tidak cukup beragam: {$jenis} = {$jumlah}");
        }
        $this->assertSame(self::BENIH, array_sum($hasil));
    }

    // ------------------------------------------------------------ lima kombinasi instruksi 4.1

    #[DataProvider('kombinasiInstruksiDenganNama')]
    public function test_sumber_pratinjau_sama_dengan_preview_halaman_publik_pada_lima_kombinasi_instruksi(?string $perkenalan, array $pelajaran, ?string $sumber, ?string $judul): void
    {
        $course = $this->kursusPratinjau($perkenalan, $pelajaran);
        $publik = ProgramPage::forCourse(Course::findOrFail($course->id));
        $penuh = Course::with('modules.lessons')->findOrFail($course->id);
        $admin = ProgramPage::sumberPratinjau($penuh, $penuh->modules);

        if ($sumber === null) {
            $this->assertNull($publik->preview);
            $this->assertNull($admin);

            return;
        }

        $this->assertSame($sumber, $admin['sumber']);
        $this->assertSame($judul, $admin['judul']);
        $this->assertSame($publik->preview['video_id'], $admin['video_id']);
        $this->assertSame($publik->preview['title'], $admin['judul']);
        $this->assertSame($sumber === 'perkenalan' ? null : $this->idPelajaran($course, $judul), $admin['lesson_id']);
    }

    public static function kombinasiInstruksiDenganNama(): array
    {
        return array_map(fn (array $k) => array_slice($k, 0, 4), self::kombinasiInstruksi());
    }

    public function test_dua_pelajaran_bertanda_yang_paling_awal_menurut_urutan_modul_bukan_urutan_dibuat_yang_tampil(): void
    {
        // Modul 2 dibuat lebih dulu (id lebih kecil) tetapi urutannya setelah modul 1.
        $course = $this->kursusPratinjau(null, [
            ['judul' => 'Kedua', 'modul' => 2, 'preview' => true, 'content' => self::urlYoutube(self::ID_B)],
            ['judul' => 'Pertama', 'modul' => 1, 'preview' => true, 'content' => self::urlYoutube(self::ID_A)],
        ]);

        $this->assertSame(self::ID_A, ProgramPage::sumberPratinjau($course)['video_id']);
        $this->assertSame(self::ID_A, ProgramPage::forCourse(Course::findOrFail($course->id))->preview['video_id']);
    }

    // ------------------------------------------------------------ pelajaranPratinjau, pengaman, pilih()

    public function test_pelajaran_pratinjau_mengabaikan_video_perkenalan(): void
    {
        $course = $this->kursusPratinjau(self::urlYoutube(self::ID_PERKENALAN), [
            ['judul' => 'Pengantar Kelas', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)],
        ]);

        $this->assertSame('perkenalan', ProgramPage::sumberPratinjau($course)['sumber']);

        $pelajaran = ProgramPage::pelajaranPratinjau($course);
        $this->assertSame('pelajaran', $pelajaran['sumber']);
        $this->assertSame('Pengantar Kelas', $pelajaran['judul']);
        $this->assertSame(self::ID_A, $pelajaran['video_id']);
        $this->assertSame($this->idPelajaran($course, 'Pengantar Kelas'), $pelajaran['lesson_id']);
    }

    public function test_pelajaran_pratinjau_null_bila_tidak_ada_pelajaran_video_bertanda(): void
    {
        $course = $this->kursusPratinjau(self::urlYoutube(self::ID_PERKENALAN), [
            ['judul' => 'Video biasa', 'preview' => false],
            ['judul' => 'PDF bertanda', 'type' => 'document', 'content' => 'x.pdf', 'preview' => true],
        ]);

        $this->assertNull(ProgramPage::pelajaranPratinjau($course));
        $this->assertSame('perkenalan', ProgramPage::sumberPratinjau($course)['sumber']);
    }

    public function test_modul_tanpa_kolom_content_tetap_menghasilkan_pratinjau_yang_benar(): void
    {
        // Bentuk modul halaman publik (kolom `content` tidak dimuat). Pembaca admin tidak boleh diam-diam menganggapnya "tanpa tautan".
        $course = $this->kursusPratinjau(null, [
            ['judul' => 'Rusak', 'preview' => true, 'content' => 'bukan youtube'],
            ['judul' => 'Sah', 'preview' => true, 'content' => self::urlYoutube(self::ID_B)],
        ]);
        $ringan = $this->modulRingan($course);

        $this->assertFalse(array_key_exists('content', $ringan->modules->first()->lessons->first()->getAttributes()), 'prasyarat: kolom content tidak dimuat');

        $hasil = ProgramPage::sumberPratinjau($ringan, $ringan->modules);

        $this->assertSame('Sah', $hasil['judul']);
        $this->assertSame(self::ID_B, $hasil['video_id']);
    }

    public function test_pilih_hanya_membaca_isi_pelajaran_video_bertanda_dan_berhenti_di_yang_sah(): void
    {
        $course = new Course(['intro_video_url' => null]);
        $buat = fn (int $id, string $type, bool $preview, string $isi) => tap(new Lesson(['title' => 'L'.$id, 'type' => $type, 'content' => $isi, 'is_preview' => $preview]), fn (Lesson $l) => $l->id = $id);
        $modul = new CourseModule(['title' => 'M']);
        $modul->setRelation('lessons', collect([
            $buat(1, 'video', false, self::urlYoutube('TidakBertanda')),   // bukan pratinjau: tidak dibaca
            $buat(2, 'document', true, 'x.pdf'),                           // bukan video: tidak dibaca
            $buat(3, 'video', true, 'bukan youtube'),                      // dibaca, tidak sah, lanjut
            $buat(4, 'video', true, self::urlYoutube(self::ID_A)),         // dibaca, sah, berhenti
            $buat(5, 'video', true, self::urlYoutube(self::ID_B)),         // tidak dibaca
        ]));

        $dibaca = [];
        $hasil = ProgramPreviewSource::pilih($course, [$modul], function (Lesson $lesson) use (&$dibaca) {
            $dibaca[] = $lesson->id;

            return $lesson->content;
        });

        $this->assertSame([3, 4], $dibaca);
        $this->assertSame(['sumber' => 'pelajaran', 'video_id' => self::ID_A, 'judul' => 'L4', 'lesson_id' => 4], $hasil);
    }

    public function test_pilih_dengan_perkenalan_sah_tidak_membaca_isi_pelajaran_sama_sekali(): void
    {
        $course = new Course(['intro_video_url' => self::urlYoutube(self::ID_PERKENALAN)]);

        $hasil = ProgramPreviewSource::pilih($course, [], fn () => $this->fail('isi pelajaran tidak boleh dibaca'));

        $this->assertSame(['sumber' => 'perkenalan', 'video_id' => self::ID_PERKENALAN, 'judul' => 'Video perkenalan', 'lesson_id' => null], $hasil);
    }

    // ------------------------------------------------------------ kueri

    public function test_sumber_pratinjau_dari_modul_yang_sudah_dimuat_tanpa_kueri_dan_dari_kursus_dua_kueri(): void
    {
        $course = $this->makeCourse(null, ['slug' => 'kueri-sumber']);
        foreach ([1, 2, 3] as $m) {
            $modul = CourseModule::create(['course_id' => $course->id, 'title' => 'M'.$m, 'order' => $m]);
            foreach (range(1, 10) as $l) {
                Lesson::create(['module_id' => $modul->id, 'title' => "L{$m}-{$l}", 'slug' => "q-{$m}-{$l}", 'type' => 'video',
                    'content' => 'https://youtu.be/'.self::idVideo($m * 100 + $l), 'duration' => 1, 'order' => $l, 'is_preview' => $l === 7]);
            }
        }
        $dimuat = Course::with('modules.lessons')->findOrFail($course->id);
        $segar = Course::findOrFail($course->id);

        DB::enableQueryLog();
        $dariKurikulum = ProgramPage::sumberPratinjau($dimuat, $dimuat->modules);
        $this->assertCount(0, DB::getQueryLog(), 'Kurikulum sudah memuat modul dan pelajaran: tanpa kueri');

        DB::flushQueryLog();
        $dariKandidat = ProgramPage::sumberPratinjau($segar);
        $kueri = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame($dariKurikulum, $dariKandidat);
        $this->assertCount(2, $kueri, 'modul + pelajaran kandidat saja (is_preview dan video)');
        $this->assertSame('L1-7', $dariKandidat['judul']);
        // Hanya pelajaran kandidat yang dimuat: 3 dari 30.
        $this->assertStringContainsString('is_preview', $kueri[1]['query']);
    }

    public function test_halaman_publik_membaca_isi_hanya_untuk_pelajaran_video_bertanda_dan_tidak_untuk_perkenalan(): void
    {
        $this->kursusPratinjau(null, [
            ['judul' => 'Video biasa', 'preview' => false],
            ['judul' => 'PDF bertanda', 'type' => 'document', 'content' => 'x.pdf', 'preview' => true],
            ['judul' => 'Rusak', 'preview' => true, 'content' => 'bukan youtube'],
            ['judul' => 'Sah', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)],
            ['judul' => 'Sah lain', 'preview' => true, 'content' => self::urlYoutube(self::ID_B)],
        ], ['slug' => 'kueri-publik']);
        $this->kursusPratinjau(self::urlYoutube(self::ID_PERKENALAN), [
            ['judul' => 'Sah', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)],
        ], ['slug' => 'kueri-publik-intro']);

        $hitung = function (string $slug): int {
            $course = $this->modulRingan(Course::where('slug', $slug)->firstOrFail());
            DB::flushQueryLog();
            DB::enableQueryLog();
            ProgramPage::forCourse($course);
            $jumlah = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'select `content` from `lessons`'))->count();
            DB::disableQueryLog();

            return $jumlah;
        };

        // Sama dengan kode lama: satu kueri per pelajaran video bertanda sampai ada yang sah (Rusak, lalu Sah = 2); perkenalan = 0.
        $this->assertSame(2, $hitung('kueri-publik'));
        $this->assertSame(0, $hitung('kueri-publik-intro'));
    }
}
