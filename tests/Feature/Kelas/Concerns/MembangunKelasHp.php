<?php

namespace Tests\Feature\Kelas\Concerns;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\PostTestAttempt;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Testing\TestResponse;

/**
 * L-16a: pembantu tes struktur kelas di HP. Dipakai bersama BuildsLmsFixtures (makeCourse, makeUser, enroll, makeTest, makeQuizLesson).
 *
 * Tes-tes L-16a memeriksa HTML nyata halaman kelas (GET penuh, layout ikut dirender): jumlah elemen, token kelas Tailwind
 * (bukan substring, supaya `lg:h-full` tidak dianggap `h-full`), dan urutan leluhur. Nilai piksel tidak dapat diuji di sini
 * (itu tugas harness Chromium docs/paket-e/harness-l16a/e2e.cjs); yang dikunci adalah struktur yang membuat nilai itu terjadi.
 */
trait MembangunKelasHp
{
    /**
     * Kursus uji: Pre-Test (aktif, sudah dikerjakan peserta), satu modul berisi video YouTube, video unggahan, teks, dokumen, tugas
     * dan kuis, Post-Test aktif, dan Tugas Akhir aktif. Peserta terdaftar dan SEMUA pelajaran sudah selesai kecuali yang disebut
     * di $belumSelesai (kunci urutan materi membuat pelajaran sesudahnya terkunci, jadi tes memilih pelajaran paling akhir
     * yang ingin dibuka).
     *
     * @param  list<string>  $belumSelesai  kunci pelajaran yang belum selesai (yt, mp4, teks, dokumen, tugas, kuis)
     * @return array{course: Course, siswa: User, pelajaran: array<string, Lesson>, preTest: \App\Models\PostTest, postTest: \App\Models\PostTest}
     */
    protected function kursusKelasHp(array $belumSelesai = [], bool $denganTes = true): array
    {
        // Slug unik per panggilan: satu tes boleh membangun lebih dari satu kursus.
        static $urutan = 0;
        $urutan++;
        $course = $this->makeCourse(null, ['title' => 'Kursus Uji Kelas HP', 'slug' => 'kursus-uji-kelas-hp-'.$urutan]);
        $modul = CourseModule::factory()->create(['course_id' => $course->id, 'title' => 'Modul Uji Satu', 'order' => 1]);

        // Slug pelajaran unik secara global: kursus pertama memakai slug polos, kursus berikutnya dalam tes yang sama diberi akhiran.
        $slugUnik = fn (string $slug) => Lesson::where('slug', $slug)->exists() ? $slug.'-'.$urutan : $slug;
        $buat = fn (string $kunci, string $tipe, string $isi, int $urutan, string $judul) => Lesson::factory()->create([
            'module_id' => $modul->id,
            'type' => $tipe,
            'content' => $isi,
            'slug' => $slugUnik($kunci),
            'title' => $judul,
            'order' => $urutan,
            'duration' => 60,
            'is_preview' => false,
        ]);

        $pelajaran = [
            'yt' => $buat('video-yt', 'video', 'https://youtu.be/dQw4w9WgXcQ', 1, 'Video YouTube Uji'),
            'mp4' => $buat('video-mp4', 'video', 'lesson_videos/uji.mp4', 2, 'Video Unggahan Uji'),
            'teks' => $buat('materi-teks', 'text', '<p>Isi materi teks uji.</p>', 3, 'Materi Teks Uji'),
            'dokumen' => $buat('materi-dokumen', 'document', 'lesson_documents/uji.pdf', 4, 'Dokumen Uji'),
            'tugas' => $buat('tugas-uji', 'task', 'Kerjakan tugas uji.', 5, 'Tugas Uji'),
        ];
        $pelajaran['kuis'] = $this->makeQuizLesson($course, 2, ['module_id' => $modul->id, 'slug' => $slugUnik('kuis-uji'), 'title' => 'Kuis Uji', 'order' => 6]);

        $siswa = $this->makeUser('student');
        $this->enroll($siswa, $course);

        $preTest = $postTest = null;
        if ($denganTes) {
            $preTest = $this->makeTest($course, 'pre_test', 3);
            $postTest = $this->makeTest($course, 'post_test', 3);
            PostTestAttempt::create(['user_id' => $siswa->id, 'post_test_id' => $preTest->id, 'score' => 50, 'passed' => false, 'started_at' => now(), 'completed_at' => now()]);
        }

        foreach ($pelajaran as $kunci => $l) {
            if (! in_array($kunci, $belumSelesai, true)) {
                LessonProgress::create(['user_id' => $siswa->id, 'lesson_id' => $l->id, 'is_completed' => true, 'completed_at' => now()]);
            }
        }

        return ['course' => $course, 'siswa' => $siswa, 'pelajaran' => $pelajaran, 'preTest' => $preTest, 'postTest' => $postTest];
    }

    /** GET halaman kelas penuh (layout ikut dirender). $irisan = slug pelajaran, 'pre-test', 'post-test', 'final-assignment', atau null. */
    protected function halamanKelas(User $pengguna, Course $course, ?string $irisan = null): TestResponse
    {
        $rute = $irisan === null ? [$course->slug] : [$course->slug, $irisan];

        return $this->actingAs($pengguna)->get(route('classroom.show', $rute))->assertOk();
    }

    /** Dokumen DOM dari HTML (galat parser libxml diabaikan: HTML5 dan atribut Alpine membuat libxml mengeluh). */
    protected function domKelas(string $html): DOMXPath
    {
        $dokumen = new DOMDocument;
        $sebelumnya = libxml_use_internal_errors(true);
        $dokumen->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($sebelumnya);

        return new DOMXPath($dokumen);
    }

    /** @return list<string> token kelas elemen. */
    protected function tokenKelas(DOMElement $elemen): array
    {
        return preg_split('/\s+/', trim($elemen->getAttribute('class')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** Elemen pertama yang cocok dengan XPath (gagal bila tidak ada). */
    protected function satu(DOMXPath $xp, string $kueri, ?DOMElement $konteks = null): DOMElement
    {
        $hasil = $xp->query($kueri, $konteks);
        $this->assertGreaterThan(0, $hasil->length, "Elemen tidak ditemukan: {$kueri}");

        return $hasil->item(0);
    }

    /** Ekspresi XPath untuk elemen yang punya token kelas persis (bukan substring). */
    protected function berkelas(string $token, string $tag = '*'): string
    {
        return "//{$tag}[contains(concat(' ', normalize-space(@class), ' '), ' {$token} ')]";
    }

    /** Elemen berdasarkan nama atribut berawalan (mis. wire:click^=toggleComplete); libxml menyimpan nama atribut apa adanya. */
    protected function denganAtribut(string $tag, string $nama, string $awalNilai): string
    {
        return "//{$tag}[@*[name()='{$nama}' and starts-with(., '{$awalNilai}')]]";
    }

    /** Leluhur elemen, dari yang terdekat sampai <html>. @return list<DOMElement> */
    protected function leluhur(DOMElement $elemen): array
    {
        $hasil = [];
        for ($n = $elemen->parentNode; $n instanceof DOMElement; $n = $n->parentNode) {
            $hasil[] = $n;
        }

        return $hasil;
    }
}
