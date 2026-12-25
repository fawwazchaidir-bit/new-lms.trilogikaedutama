<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Course;
use Illuminate\Support\Facades\Gate;

/**
 * L-13a: satu-satunya metode yang punya rute adalah edit() (admin.courses.edit). Metode lama index/create/store/show/update/
 * destroy tidak punya rute (rutenya dikomentari di routes/web.php; pembuatan, pengubahan, dan penghapusan kursus ada di komponen
 * Livewire CourseManager/CourseEdit) dan DIHAPUS: store/update memakai `$request->all()` (mass assignment) dan destroy menghapus
 * kursus tanpa pemeriksaan data (instruksi L-13 butir 3.4), sehingga menghidupkannya kembali tanpa penjaga berbahaya.
 * Menghapus kursus hanya lewat App\Support\HapusKursusAman, dan hanya bagi admin (Gate `kursus.hapus`).
 */
class CourseController extends Controller
{
    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Course $course)
    {
        // Rute sudah `can:kursus.ubah-info,course`; diperiksa lagi di sini (pertahanan berlapis) bila metode ini dipanggil lewat jalur lain.
        Gate::authorize('kursus.ubah-info', $course);

        $categories = Category::all();
        return view('admin.courses.edit', compact('course', 'categories'));
    }
}
