<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseSlugRedirect;
use Illuminate\Http\RedirectResponse;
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
    public function show(Request $request, $slug)
    {
        $course = Course::with(['category', 'modules.lessons'])
            ->where('slug', $slug)
            ->where('status', 'published')
            ->first();

        if (! $course) {
            // Paket E (E0): slug lama (kursus pernah diganti slug-nya) dialihkan permanen ke slug sekarang.
            return $this->redirectFromOldSlug($request, (string) $slug) ?? abort(404);
        }

        return view('courses.show', compact('course'));
    }

    /**
     * 301 ke slug kursus yang sekarang, dengan query string UTUH (utm_*, fbclid, gclid, promo): tanpa itu atribusi
     * iklan hilang di pengalihan. Hanya kursus terbit yang dituju, jadi draf tidak bocor lewat slug lama.
     */
    private function redirectFromOldSlug(Request $request, string $slug): ?RedirectResponse
    {
        $redirect = CourseSlugRedirect::with('course')->where('old_slug', $slug)->first();
        $course = $redirect?->course;

        if (! $course || $course->status !== 'published' || $course->slug === $slug) {
            return null;
        }

        $target = route('courses.show', $course->slug);
        $query = $request->server->get('QUERY_STRING');

        return redirect()->to($query ? $target.'?'.$query : $target, 301);
    }
}
