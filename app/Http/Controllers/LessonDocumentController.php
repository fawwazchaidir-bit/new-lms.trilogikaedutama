<?php

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\Enrollment;
use App\Support\AksesKelas;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LessonDocumentController extends Controller
{
    public function show(Lesson $lesson)
    {
        $user = auth()->user();

        // N5: staf lewat Gate `kursus.lihat-kelas` (admin: semua; instruktur: kursus miliknya atau yang sudah tayang). Staf yang ditolak
        // dan tidak punya enrollment mendapat 403 SEBELUM tipe dan jalur berkas diperiksa, supaya tidak ada beda 403/404 yang memetakan
        // isi kursus draf. Peserta memakai aturan pratinjau/enrollment yang sudah ada.
        $akses = AksesKelas::untuk($user, $lesson->module->course);
        abort_if($akses === AksesKelas::DITOLAK, 403, 'Anda tidak memiliki akses ke dokumen ini.');

        if ($akses === AksesKelas::PESERTA) {
            // Check if lesson is a preview lesson
            if (!$lesson->is_preview) {
                // Must be enrolled in the course
                $courseId = $lesson->module->course_id;
                $isEnrolled = Enrollment::where('user_id', $user->id)
                    ->where('course_id', $courseId)
                    ->grantsAccess()
                    ->exists();

                if (!$isEnrolled) {
                    abort(403, 'Anda tidak memiliki akses ke dokumen ini.');
                }
            }
        }

        // Hanya lesson dokumen dengan berkas di folder dokumen. `content` lesson lain bisa berisi URL
        // atau HTML, dan path di luar folder ini tidak boleh dibaca lewat endpoint ini.
        abort_unless($lesson->type === 'document', 404);

        $path = (string) $lesson->content;
        abort_unless(
            Str::startsWith($path, 'lesson_documents/') && ! Str::contains($path, ['..', '\\', "\0"]),
            404
        );

        // Disk privat dulu; disk public hanya untuk berkas yang diunggah sebelum migrasi ke privat.
        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                $response = response()->file(Storage::disk($disk)->path($path), [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="materi.pdf"',
                    'X-Content-Type-Options' => 'nosniff',
                ]);

                // BinaryFileResponse membuat respons public secara bawaan; paksa private agar
                // proxy/CDN bersama tidak menyimpan materi berbayar.
                $response->setPrivate();
                $response->setMaxAge(3600);

                // Revalidasi: bila browser sudah punya versi terbaru (If-Modified-Since), jawab 304 tanpa isi berkas.
                $response->isNotModified(request());

                return $response;
            }
        }

        abort(404, 'Dokumen tidak ditemukan.');
    }
}
