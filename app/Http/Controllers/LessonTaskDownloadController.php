<?php

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\Enrollment;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LessonTaskDownloadController extends Controller
{
    public function download(Lesson $lesson)
    {
        $user = auth()->user();

        // Admin and instructor bypass enrollment check
        if (!$user->hasRole(['admin', 'instructor'])) {
            $courseId = $lesson->module->course_id;
            $isEnrolled = Enrollment::where('user_id', $user->id)
                ->where('course_id', $courseId)
                ->grantsAccess()
                ->exists();

            if (!$isEnrolled) {
                abort(403, 'Anda tidak memiliki akses ke berkas tugas ini.');
            }
        }

        // Hanya lesson tugas dengan berkas di folder tugas (bukan URL/HTML lesson lain, bukan folder lain).
        abort_unless($lesson->type === 'task', 404);

        $path = (string) $lesson->content;

        if ($path === '') {
            abort(404, 'Berkas tugas belum diunggah.');
        }

        abort_unless(
            Str::startsWith($path, 'lesson_tasks/') && ! Str::contains($path, ['..', '\\', "\0"]),
            404
        );

        // Try local (private) storage disk first
        if (Storage::disk('local')->exists($path)) {
            $extension = pathinfo($path, PATHINFO_EXTENSION);
            $downloadName = str_replace(['/', '\\', '?', '%', '*', ':', '|', '"', '<', '>'], '-', $lesson->title) . '.' . ($extension ?: 'pdf');
            return Storage::disk('local')->download($path, $downloadName);
        }

        // Fallback to public storage disk (for compatibility with older uploads)
        if (Storage::disk('public')->exists($path)) {
            $extension = pathinfo($path, PATHINFO_EXTENSION);
            $downloadName = str_replace(['/', '\\', '?', '%', '*', ':', '|', '"', '<', '>'], '-', $lesson->title) . '.' . ($extension ?: 'pdf');
            return Storage::disk('public')->download($path, $downloadName);
        }

        abort(404, 'Berkas tugas tidak ditemukan di server.');
    }
}
