<?php

namespace Tests\Feature\Concerns;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use DOMDocument;
use DOMXPath;

/**
 * L-15: pembuat kursus kecil untuk menguji "video mana yang tayang sebagai pratinjau di halaman program". Dipakai bersama oleh tes
 * sumber pilihan (ProgramPreviewSourceTest), Kurikulum, dan isi program. Mensyaratkan BuildsLmsFixtures (makeCourse) di kelas tes.
 *
 * Bentuk pelajaran: ['judul' => string, 'type' => 'video'|'document'|'text'|'quiz'|'task', 'content' => string|null, 'preview' => bool, 'modul' => int].
 * `modul` adalah NOMOR urutan modul (modul dibuat sesuai nomor; modul yang sama dipakai bersama), `order` pelajaran = urutan penyebutan di modulnya.
 */
trait MembuatKursusPratinjau
{
    /** ID video uji (11 karakter, sah bagi YouTube::id). */
    public const ID_PERKENALAN = 'IntroVid_12';

    public const ID_A = 'PratinjauA1';

    public const ID_B = 'PratinjauB2';

    public static function urlYoutube(string $id): string
    {
        return 'https://www.youtube.com/watch?v='.$id;
    }

    /**
     * @param  list<array<string, mixed>>  $pelajaran
     * @param  array<string, mixed>  $kursus  kolom kursus tambahan/penimpa
     */
    protected function kursusPratinjau(?string $perkenalan, array $pelajaran, array $kursus = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['intro_video_url' => $perkenalan, 'status' => 'published'], $kursus));
        $modul = [];
        $urutan = [];
        $nomor = 0;

        foreach ($pelajaran as $p) {
            $m = (int) ($p['modul'] ?? 1);
            $modul[$m] ??= CourseModule::create(['course_id' => $course->id, 'title' => 'Modul '.$m, 'order' => $m]);
            $urutan[$m] = ($urutan[$m] ?? 0) + 1;

            Lesson::create([
                'module_id' => $modul[$m]->id,
                'title' => $p['judul'],
                'slug' => 'ps-'.$course->id.'-'.(++$nomor),
                'type' => $p['type'] ?? 'video',
                'content' => array_key_exists('content', $p) ? $p['content'] : self::urlYoutube('Cadangan'.$nomor.'XY'),
                'duration' => 60,
                'order' => $urutan[$m],
                'is_preview' => (bool) ($p['preview'] ?? false),
            ]);
        }

        return $course->fresh();
    }

    // ------------------------------------------------------------ pembaca HTML komponen Livewire

    /** Pembaca XPath atas HTML komponen Livewire uji (`$komponen->html()`). */
    protected function dom($komponen): DOMXPath
    {
        $dokumen = new DOMDocument;
        @$dokumen->loadHTML('<?xml encoding="UTF-8">'.$komponen->html());

        return new DOMXPath($dokumen);
    }

    /** Teks (spasi dirapatkan) dari TEPAT satu simpul. */
    protected function teks(DOMXPath $xp, string $query): string
    {
        $simpul = $xp->query($query);
        $this->assertSame(1, $simpul->length, "harus tepat satu simpul untuk {$query}, ada {$simpul->length}");

        return trim(preg_replace('/\s+/', ' ', $simpul->item(0)->textContent));
    }

    protected function jumlah(DOMXPath $xp, string $query): int
    {
        return $xp->query($query)->length;
    }

    protected function idPelajaran(Course $course, string $judul): int
    {
        return (int) Lesson::whereIn('module_id', $course->modules()->pluck('id'))->where('title', $judul)->value('id');
    }

    /**
     * Lima kombinasi instruksi L-15 (bagian 4.1). Tiap kasus: [perkenalan, pelajaran, sumber, judul yang tayang, judul pelajaran yang
     * berlencana "Tayang di halaman program" (null = tidak ada)].
     *
     * @return array<string, array{0: string|null, 1: list<array<string, mixed>>, 2: string|null, 3: string|null, 4: string|null}>
     */
    public static function kombinasiInstruksi(): array
    {
        $pelajaranVideo = fn (string $judul, string $id, bool $preview = true, int $modul = 1) => [
            'judul' => $judul, 'type' => 'video', 'content' => self::urlYoutube($id), 'preview' => $preview, 'modul' => $modul,
        ];

        return [
            'perkenalan kosong dan satu pelajaran' => [
                null,
                [$pelajaranVideo('Pengantar Kelas', self::ID_A)],
                'pelajaran', 'Pengantar Kelas', 'Pengantar Kelas',
            ],
            'perkenalan terisi dan pelajaran bertanda' => [
                self::urlYoutube(self::ID_PERKENALAN),
                [$pelajaranVideo('Pengantar Kelas', self::ID_A)],
                'perkenalan', 'Video perkenalan', null,
            ],
            'dua pelajaran bertanda, yang paling awal tampil' => [
                null,
                [$pelajaranVideo('Pratinjau Kedua', self::ID_B, true, 2), $pelajaranVideo('Pratinjau Pertama', self::ID_A, true, 1)],
                'pelajaran', 'Pratinjau Pertama', 'Pratinjau Pertama',
            ],
            'pelajaran bertanda bertipe PDF tidak dihitung' => [
                null,
                [['judul' => 'Panduan PDF', 'type' => 'document', 'content' => 'lesson_documents/panduan.pdf', 'preview' => true, 'modul' => 1]],
                null, null, null,
            ],
            'URL perkenalan tidak sah, pelajaran yang tampil' => [
                'https://vimeo.com/123456789',
                [$pelajaranVideo('Pengantar Kelas', self::ID_A)],
                'pelajaran', 'Pengantar Kelas', 'Pengantar Kelas',
            ],
        ];
    }
}
