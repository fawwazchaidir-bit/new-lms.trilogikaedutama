<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseSlugRedirect;
use App\Models\Enrollment;
use App\Support\AccessRenewal;
use App\Support\Attribution;
use App\Support\ProgramPage;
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
        // Paket E (E6): hanya kolom ringan pelajaran. Isi pelajaran (tautan video, jalur PDF, teks) TIDAK dimuat:
        // halaman penjualan tidak menampilkannya, dan satu-satunya tautan video yang dibaca adalah milik pelajaran
        // pratinjau (App\Support\ProgramPage).
        $course = Course::with([
            'category',
            'modules.lessons' => fn ($lessons) => $lessons->select(
                'id', 'module_id', 'title', 'slug', 'type', 'duration', 'order', 'is_preview', 'is_bonus'
            ),
        ])
            ->where('slug', $slug)
            ->where('status', 'published')
            ->first();

        // Paket E (E1 butir 6): UTM, fbclid, gclid dari tautan iklan disimpan ke session; ikut ke transaksi saat dibuat.
        Attribution::capture($request);

        if (! $course) {
            // Paket E (E0): slug lama (kursus pernah diganti slug-nya) dialihkan permanen ke slug sekarang.
            return $this->redirectFromOldSlug($request, (string) $slug) ?? abort(404);
        }

        $enrolled = auth()->check() && Enrollment::where('user_id', auth()->id())
            ->where('course_id', $course->id)
            ->grantsAccess()
            ->exists();

        // Paket E (E17): enrollment yang masa aksesnya habis tampil sebagai pembeli yang boleh memperpanjang ("Perpanjang Akses"),
        // dengan tanggal habisnya; nilai, progres, dan sertifikat tetap ada.
        $promo = $request->query('promo');
        $page = new ProgramPage($course, $enrolled, is_string($promo) ? $promo : null);

        if (auth()->check()) {
            // E17: akses habis -> "Perpanjang Akses"; akses masih berlaku tetapi tinggal <= jendela perpanjangan -> tombol Perpanjang
            // Akses di samping Lanjutkan Belajar. Tanpa batas: tidak ada tombol perpanjangan.
            $enrollment = Enrollment::where('user_id', auth()->id())->where('course_id', $course->id)->enrolled()->first();

            $offer = AccessRenewal::offer($enrollment, $course);

            if ($offer === AccessRenewal::OFFER_ADMIN) {
                // L-9: kursus tidak dapat diperpanjang di LMS: tanpa tombol, hanya teks dan tautan admin.
                $page->accessAdminAt = $enrollment->expires_at;
            } elseif ($offer === AccessRenewal::OFFER_RENEW) {
                if ($enrollment->isExpired()) {
                    $page->accessExpiredAt = $enrollment->expires_at;
                } else {
                    $page->accessExpiresAt = $enrollment->expires_at;
                }
            }
        }

        return view('courses.show', compact('course', 'page'));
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
