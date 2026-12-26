<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Lesson;
use Closure;

/**
 * L-15: satu-satunya tempat yang memutuskan "video mana yang tayang sebagai pratinjau di halaman program".
 *
 * Aturan (tidak berubah sejak E6/L-14): Video perkenalan (`courses.intro_video_url` yang sah) lebih dulu, lalu pelajaran video
 * YouTube bertanda pratinjau yang paling awal (modul paling awal lebih dulu, lalu urutan pelajaran). Dipakai ProgramPage (halaman
 * publik) DAN tampilan admin (Kurikulum, isi program), supaya yang dilihat admin tidak bisa berbeda dari halaman depan.
 *
 * Murni fungsi di atas data yang SUDAH dimuat pemanggil; satu-satunya yang berbeda antara halaman publik dan admin adalah cara
 * membaca isi (tautan) pelajaran, lewat `$isi`.
 */
final class ProgramPreviewSource
{
    public const SUMBER_PERKENALAN = 'perkenalan';

    public const SUMBER_PELAJARAN = 'pelajaran';

    /** Judul yang dipakai halaman publik untuk video perkenalan (ProgramPage::$preview['title']). */
    public const JUDUL_PERKENALAN = 'Video perkenalan';

    /**
     * @param  iterable<\App\Models\CourseModule>  $modules  modul berurutan; tiap modul punya relasi `lessons` yang sudah dimuat dan berurutan
     * @param  Closure(Lesson): mixed  $isi  isi (tautan) pelajaran. Halaman publik: kueri per pelajaran bertanda (kolom isi tidak dimuat
     *                                       di sana); admin: atribut `content` yang sudah dimuat. Hanya dipanggil untuk pelajaran video
     *                                       bertanda pratinjau.
     * @param  bool  $denganPerkenalan  false = abaikan Video perkenalan (menjawab "pelajaran mana yang tayang bila kolom itu dikosongkan")
     * @return array{sumber: 'perkenalan'|'pelajaran', video_id: string, judul: string, lesson_id: int|null}|null
     */
    public static function pilih(Course $course, iterable $modules, Closure $isi, bool $denganPerkenalan = true): ?array
    {
        // Video perkenalan dari admin (E5, courses.intro_video_url) lebih dulu bila diisi dan sah. Hanya ID video yang sampai
        // ke halaman; ini video pemasaran, bukan pelajaran, jadi tidak membuka isi kelas apa pun.
        if ($denganPerkenalan) {
            $intro = YouTube::id(is_string($course->intro_video_url) ? $course->intro_video_url : null);

            if ($intro !== null) {
                return ['sumber' => self::SUMBER_PERKENALAN, 'video_id' => $intro, 'judul' => self::JUDUL_PERKENALAN, 'lesson_id' => null];
            }
        }

        foreach ($modules as $module) {
            foreach ($module->lessons as $lesson) {
                if (! $lesson->is_preview || $lesson->type !== 'video') {
                    continue;
                }

                $videoId = YouTube::id((string) $isi($lesson));

                if ($videoId === null) {
                    continue;
                }

                return ['sumber' => self::SUMBER_PELAJARAN, 'video_id' => $videoId, 'judul' => (string) $lesson->title, 'lesson_id' => (int) $lesson->id];
            }
        }

        return null;
    }
}
