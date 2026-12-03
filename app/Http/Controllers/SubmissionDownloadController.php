<?php

namespace App\Http\Controllers;

use App\Models\Submission;
use Illuminate\Support\Facades\Storage;

class SubmissionDownloadController extends Controller
{
    public function __invoke(Submission $submission)
    {
        $user = auth()->user();
        $course = $submission->course;

        $allowed = $user->id === $submission->user_id
            || $user->hasRole('admin')
            || ($user->hasRole('instructor') && $course && $course->instructor_id === $user->id);

        abort_unless($allowed, 403);

        // 'local' = disk privat (upload baru); 'public' = file lama sebelum perbaikan C1
        foreach (['local', 'public'] as $disk) {
            if ($submission->file_path && Storage::disk($disk)->exists($submission->file_path)) {
                // Selalu attachment + nosniff: browser tidak akan merender HTML/SVG
                return Storage::disk($disk)->download($submission->file_path, $submission->file_name, [
                    'Content-Type' => 'application/octet-stream',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }
        }

        abort(404);
    }
}
