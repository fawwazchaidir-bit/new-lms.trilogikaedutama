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
                    ->grantsAccess()
                    ->exists();

                if (!$isEnrolled) {
                    abort(403, 'Anda tidak memiliki akses ke dokumen ini.');
                }
            }
        }

        // Check the file exists
        $path = $lesson->content;

        // Try local (private) disk first, then fallback to public disk
        if (Storage::disk('local')->exists($path)) {
            return response()->file(Storage::disk('local')->path($path), [
                'Content-Type' => 'application/pdf',
                'Access-Control-Allow-Origin' => '*',
                'Access-Control-Allow-Methods' => 'GET',
                'Access-Control-Allow-Headers' => 'Content-Type',
            ]);
        }

        // Fallback: check public disk (for files uploaded before migration)
        if (Storage::disk('public')->exists($path)) {
            return response()->file(Storage::disk('public')->path($path), [
                'Content-Type' => 'application/pdf',
                'Access-Control-Allow-Origin' => '*',
                'Access-Control-Allow-Methods' => 'GET',
                'Access-Control-Allow-Headers' => 'Content-Type',
            ]);
        }

        abort(404, 'Document not found.');
    }
}
