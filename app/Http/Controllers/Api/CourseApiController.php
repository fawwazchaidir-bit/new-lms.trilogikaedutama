<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use Illuminate\Http\Request;

class CourseApiController extends Controller
{
    /**
     * Get list of published courses
     */
    public function index()
    {
        $courses = Course::where('status', 'published')
            ->select('id', 'title', 'slug', 'price', 'thumbnail', 'description', 'category_id')
            ->with(['category:id,name,slug'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $courses
        ]);
    }

    /**
     * Get detail of a course
     */
    public function show($id)
    {
        // Kolom lesson dipilih eksplisit: `content` (URL YouTube Unlisted, path berkas, HTML materi)
        // tidak boleh keluar lewat API. Kolom kunci relasi (course_id, module_id) wajib ikut.
        $course = Course::with([
            'category',
            'modules:id,course_id,title,order',
            'modules.lessons:id,module_id,title,slug,type,duration,is_preview,order',
        ])
            ->where('status', 'published')
            ->find($id);

        if (!$course) {
            return response()->json([
                'success' => false,
                'message' => 'Kursus tidak ditemukan.'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $course
        ]);
    }
}
