<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class CourseController extends Controller
{
    /**
     * Display course catalog.
     */
    public function index(Request $request)
    {
        $query = Course::with('category')->where('status', 'published');

        // Filter by category
        if ($request->has('category') && $request->category) {
            $query->where('category_id', $request->category);
        }

        // Search
        if ($request->has('search') && $request->search) {
            $query->where('title', 'like', '%' . $request->search . '%');
        }

        $courses = $query->latest()->paginate(9);
        $categories = Cache::remember('categories', 3600, fn() => Category::all());

        return view('courses.index', compact('courses', 'categories'));
    }

    /**
     * Display course detail.
     */
    public function show($slug)
    {
        $course = Course::with(['category', 'modules.lessons'])
            ->where('slug', $slug)
            ->where('status', 'published')
            ->firstOrFail();

        return view('courses.show', compact('course'));
    }
}
