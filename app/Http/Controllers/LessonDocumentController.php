<?php

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\Enrollment;
use Illuminate\Support\Facades\Storage;

class LessonDocumentController extends Controller
{
    public function show(Lesson $lesson)
    {
        $user = auth()->user();

        // Admin/Instructor can always view
        if (!$user->hasRole(['admin', 'instructor'])) {
            // Check if lesson is a preview lesson
            if (!$lesson->is_preview) {
                // Must be enrolled in the course
                $courseId = $lesson->module->course_id;
                $isEnrolled = Enrollment::where('user_id', $user->id)
                    ->where('course_id', $courseId)
                    ->exists();

                if (!$isEnrolled) {
                    abort(403, 'Anda tidak memiliki akses ke dokumen ini.');
                }
            }
        }

        // Check the file exists
        $path = $lesson->content;

        // Try local (private) disk first, then fallback to public disk
        foreach (['local', 'public'] as $disk) {
            // 'public' = fallback untuk file yang diunggah sebelum migrasi ke disk privat
            if ($path && Storage::disk($disk)->exists($path)) {
                return $this->pdfResponse(Storage::disk($disk)->path($path));
            }
        }

        abort(404, 'Document not found.');
    }

    /**
     * PDF modul di-cache di browser siswa (private = tidak di-cache proxy/CDN).
     * URL di halaman player memuat ?v=<hash file>, jadi saat instruktur mengganti
     * file, browser otomatis mengambil versi baru. Request ulang tanpa perubahan
     * dijawab 304 (tanpa mengirim ulang isi file).
     */
    private function pdfResponse(string $fullPath)
    {
        $response = response()->file($fullPath, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, max-age=604800',
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET',
            'Access-Control-Allow-Headers' => 'Content-Type',
        ]);

        // response()->file() default-nya "public"; materi berbayar wajib private
        $response->setPrivate();
        $response->setMaxAge(604800);
        $response->isNotModified(request());

        return $response;
    }
}
