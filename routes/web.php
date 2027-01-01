<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PromoController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $featuredCourses = \Illuminate\Support\Facades\Cache::remember('featured_courses', 1800, function () {
        return \App\Models\Course::with('category')
            ->where('status', 'published')
            ->latest()
            ->take(6)
            ->get();
    });
    return view('welcome', compact('featuredCourses'));
});

// Paket E (E2) dan L-20: kebijakan privasi (teks dari pemilik, kini berkas Markdown di repo; banner persetujuan menautkannya).
Route::get('/kebijakan-privasi', \App\Http\Controllers\PrivacyPolicyController::class)->name('privacy');

Route::get('/about', function () {
    return view('about');
})->name('about');

// Help Center public route
Route::get('/help-center', \App\Livewire\HelpCenter\Index::class)->name('help-center.index');

// Public Course Routes
Route::get('/courses', [App\Http\Controllers\CourseController::class, 'index'])->name('courses.index');
Route::get('/courses/{slug}', [App\Http\Controllers\CourseController::class, 'show'])->name('courses.show');
Route::get('/promos/{slug}', [PromoController::class, 'show'])->name('promos.show');

// Tautan lama /classroom/{slug} (dipakai email pembayaran dan pengingat tugas sebelum diperbaiki; rute itu tidak pernah ada
// sehingga 404). Email yang sudah terkirim ke pembeli tetap berisi tautan ini, jadi dialihkan ke rute kelas yang benar.
// Belum login: rute kelas meminta masuk dulu dan kembali ke sini.
Route::get('/classroom/{slug}', function (\Illuminate\Http\Request $request, string $slug) {
    $target = route('classroom.show', ['course' => $slug]);
    $query = $request->server->get('QUERY_STRING');

    return redirect($query ? $target.'?'.$query : $target);
})->name('classroom.legacy');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    // Classroom Route
    Route::get('/courses/{course:slug}/learn/{lesson?}', \App\Livewire\Classroom\Show::class)->name('classroom.show');

    // Lesson Document (serve PDF from private storage)
    Route::get('/lesson-document/{lesson}', [App\Http\Controllers\LessonDocumentController::class, 'show'])->name('lesson.document');

    // Lesson Task Download (serve task files securely from private storage)
    Route::get('/lesson-task-download/{lesson}', [App\Http\Controllers\LessonTaskDownloadController::class, 'download'])->name('lesson.task.download');

    // Final Submission Download (private storage, owner/admin/course instructor only)
    Route::get('/submissions/{submission}/download', \App\Http\Controllers\SubmissionDownloadController::class)->name('submission.download');

    // Course Completion Page
    Route::get('/courses/{course:slug}/completed', \App\Livewire\Course\Completion::class)->name('course.completed');

    // Admin & Instructor Dashboard
    // L-13a: kewenangan lewat Gate (App\Support\Kewenangan), bukan role:. Middleware `can:` ikut diterapkan ulang Livewire di
    // /livewire/update (daftar middleware persisten bawaan memuat Authorize), tetapi `role:` tidak; komponen tetap memeriksa
    // sendiri di setiap permintaan.
    Route::get('/admin/dashboard', \App\Livewire\Admin\Dashboard::class)->name('admin.dashboard')->middleware(['can:panel.masuk']);

    // Routes accessible by both Admin and Instructor (instruktur hanya untuk kursus miliknya: `can:` per kursus di tiap rute
    // berparameter {course}; kewenangan per aksi diperiksa lagi di komponen)
    Route::prefix('admin')->name('admin.')->middleware(['can:panel.masuk'])->group(function () {
        // Courses Management
        Route::get('courses', \App\Livewire\Admin\CourseManager::class)->name('courses.index');
        Route::get('courses/{course}/curriculum', \App\Livewire\Admin\CourseCurriculum::class)->name('courses.curriculum')->middleware('can:kursus.kelola-isi,course');
        // Courses Management (Legacy Controllers - Replaced by Livewire)
        // Route::get('courses', \App\Livewire\Admin\CourseManager::class)->name('courses.index'); // Already Defined above
        Route::get('courses/{course}/edit', [App\Http\Controllers\Admin\CourseController::class, 'edit'])->name('courses.edit')->middleware('can:kursus.ubah-info,course');
        /*
        Route::get('courses/create', [App\Http\Controllers\Admin\CourseController::class, 'create'])->name('courses.create');
        Route::post('courses', [App\Http\Controllers\Admin\CourseController::class, 'store'])->name('courses.store');
        Route::put('courses/{course}', [App\Http\Controllers\Admin\CourseController::class, 'update'])->name('courses.update');
        Route::delete('courses/{course}', [App\Http\Controllers\Admin\CourseController::class, 'destroy'])->name('courses.destroy');
        */

        // Module routes (nested under courses)
        /*
        Route::post('courses/{course}/modules', [App\Http\Controllers\Admin\ModuleController::class, 'store'])->name('modules.store');
        Route::put('courses/{course}/modules/{module}', [App\Http\Controllers\Admin\ModuleController::class, 'update'])->name('modules.update');
        Route::delete('courses/{course}/modules/{module}', [App\Http\Controllers\Admin\ModuleController::class, 'destroy'])->name('modules.destroy');
        */

        // Lesson routes (nested under modules)
        /*
        Route::get('courses/{course}/modules/{module}/lessons/create', [App\Http\Controllers\Admin\LessonController::class, 'create'])->name('lessons.create');
        Route::post('courses/{course}/modules/{module}/lessons', [App\Http\Controllers\Admin\LessonController::class, 'store'])->name('lessons.store');
        Route::get('courses/{course}/modules/{module}/lessons/{lesson}/edit', [App\Http\Controllers\Admin\LessonController::class, 'edit'])->name('lessons.edit');
        Route::put('courses/{course}/modules/{module}/lessons/{lesson}', [App\Http\Controllers\Admin\LessonController::class, 'update'])->name('lessons.update');
        Route::delete('courses/{course}/modules/{module}/lessons/{lesson}', [App\Http\Controllers\Admin\LessonController::class, 'destroy'])->name('lessons.destroy');
        */

        // Lesson Quiz Questions
        Route::get('lessons/{lesson}/questions', \App\Livewire\Admin\QuestionManager::class)->name('lessons.questions');

        // Course Submissions Management
        Route::get('courses/{course}/submissions', \App\Livewire\Admin\SubmissionManager::class)->name('courses.submissions')->middleware('can:kursus.nilai-peserta,course');

        // Post-Test Management
        Route::get('courses/{course}/post-test', \App\Livewire\Admin\PostTestManager::class)->name('courses.post-test')->middleware('can:kursus.kelola-isi,course');

        // Pre-Test Management
        Route::get('courses/{course}/pre-test', \App\Livewire\Admin\PreTestManager::class)->name('courses.pre-test')->middleware('can:kursus.kelola-isi,course');

        // Course Grades Viewer
        // Course Grades Viewer
        Route::get('courses/{course}/grades', \App\Livewire\Admin\CourseGradeViewer::class)->name('courses.grades')->middleware('can:kursus.nilai-peserta,course');

        // Bundle Management (disabled - belum diminta atasan)
        // Route::get('bundles', \App\Livewire\Admin\BundleManager::class)->name('bundles.index');

    });

    // L-13b: pengelolaan akun lewat Gate `pengguna.kelola` (satu nama Gate dengan menu dan komponen UserManager), bukan role:admin.
    // Superadmin lolos karena Gate itu = admin, dan superadmin selalu juga memegang peran admin. Kewenangan per akun (target,
    // tingkat, diri sendiri, superadmin terakhir) ada di UserPolicy dan App\Services\PengelolaAkun, dan diperiksa lagi di setiap
    // permintaan Livewire (middleware rute tidak berjalan di /livewire/update).
    Route::prefix('admin')->name('admin.')->middleware(['can:pengguna.kelola'])->group(function () {
        Route::get('users', \App\Livewire\Admin\UserManager::class)->name('users.index');

        // Pengalih lama: pembuatan dan pengubahan akun dilakukan lewat modal di halaman daftar.
        Route::get('users/create', function () {
            return redirect()->route('admin.users.index');
        })->name('users.create');
        Route::get('users/{user}/edit', function () {
            return redirect()->route('admin.users.index');
        })->name('users.edit');
    });

    // Routes only accessible by Admin
    Route::prefix('admin')->name('admin.')->middleware(['role:admin'])->group(function () {
        // Categories Management (Livewire). L-13a: khusus admin (sebelumnya di grup admin|instruktur); instruktur 403.
        Route::get('categories', \App\Livewire\Admin\CategoryManager::class)->name('categories.index')->middleware('can:kategori.kelola');

        // Manual Enrollment (Admin only)
        Route::get('enrollments', \App\Livewire\Admin\ManualEnrollment::class)->name('enrollments.index');

        // Paket E (E13): cek kode alumni e-learning untuk program BNSP di web utama (Admin only)
        Route::get('alumni-codes', \App\Livewire\Admin\AlumniCodeChecker::class)->name('alumni-codes.index');

        // Promo Code Management (Admin only)
        Route::get('promo-codes', \App\Livewire\Admin\PromoCodeManager::class)->name('promo-codes.index');

        // Help Center Management (menu admin-only di sidebar; konten tampil publik, jadi route-nya juga admin-only)
        Route::get('help-center/categories', \App\Livewire\Admin\HelpCenter\CategoryManager::class)->name('help.categories');
        Route::get('help-center/articles', \App\Livewire\Admin\HelpCenter\ArticleManager::class)->name('help.articles');

        // Transaction / Payment Management (Admin only)
        Route::get('transactions', \App\Livewire\Admin\TransactionManager::class)->name('transactions.index');
        // Paket E (E7): ekspor CSV transaksi (filter tanggal WIB + status). Hanya admin.
        Route::get('transactions/export', [\App\Http\Controllers\Admin\TransactionExportController::class, 'export'])->name('transactions.export');

        // L-1 (integrasi LMS-FMS): outbox penjualan ke FMS, hanya baca. Hanya admin (kolom alasan memuat catatan keuangan).
        Route::get('fms-outbox', \App\Livewire\Admin\FmsOutbox::class)->name('fms-outbox.index');
        // L-7: rincian satu baris outbox + tindakan admin (Lepas ke antrean, Tutup tanpa kwitansi, Coba lagi, Kirim ulang manual).
        // Tindakan ada di sini, bukan di daftar, supaya daftar tetap hanya baca (dijaga tes L-1). Hanya admin; komponen memeriksa ulang di tiap request.
        Route::get('fms-outbox/{outbox}', \App\Livewire\Admin\FmsOutboxDetail::class)->whereNumber('outbox')->name('fms-outbox.show');

        // Paket E (E8): daftar permintaan penawaran In-House + ekspor CSV. Hanya admin (berisi data pribadi).
        Route::get('inhouse-requests', \App\Livewire\Admin\InhouseRequestManager::class)->name('inhouse-requests.index');
        Route::get('inhouse-requests/export', [\App\Http\Controllers\Admin\InhouseRequestExportController::class, 'export'])->name('inhouse-requests.export');

        // Notification Settings (disabled - belum diminta atasan)
        // Route::get('notification-settings', function () {
        //     return view('admin.notification-settings');
        // })->name('notification-settings');
    });


});

// Paket E (E8): form permintaan penawaran In-House (tamu boleh). Mati (404) sampai PROGRAM_INHOUSE_FORM=true. POST dibatasi 5/menit
// per IP (pembatas 'inhouse-request'); batas 3/jam per email dihitung di controller setelah validasi.
Route::get('/penawaran-inhouse/{course:slug}', [App\Http\Controllers\InhouseRequestController::class, 'create'])->name('inhouse.create');
Route::post('/penawaran-inhouse/{course:slug}', [App\Http\Controllers\InhouseRequestController::class, 'store'])
    ->middleware('throttle:inhouse-request')->name('inhouse.store');

// Paket E (E1): checkout tamu Desain D. GET boleh diakses tamu (tombol beli dari iklan -> layar 1); POST tamu dibatasi
// 5/menit per IP dan 3/jam per email (pembatas 'checkout-guest' di AppServiceProvider).
Route::get('/checkout/{course:slug}', [App\Http\Controllers\CheckoutController::class, 'show'])->name('checkout.show');
Route::post('/checkout/{course:slug}/tamu', [App\Http\Controllers\GuestCheckoutController::class, 'store'])
    ->middleware('throttle:checkout-guest')->name('checkout.guest');

// Paket E (E1, 2.4): tautan masuk lewat email (magic link). Pembatas: 5/menit per IP (middleware) dan 3/jam per email (controller).
// Audit E1-5: GET hanya menampilkan halaman konfirmasi; POST yang mengonsumsi tautan dan memasukkan pengguna.
Route::post('/login/link', [App\Http\Controllers\MagicLinkController::class, 'send'])
    ->middleware('throttle:login-link')->name('login.link');
Route::get('/login/link/{token}', [App\Http\Controllers\MagicLinkController::class, 'show'])->name('login.link.consume');
Route::post('/login/link/{token}', [App\Http\Controllers\MagicLinkController::class, 'consume'])
    ->middleware('throttle:20,1')->name('login.link.confirm');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Checkout Routes (GET /checkout/{slug} dan POST tamu ada di luar grup ini: Paket E / E1, checkout tamu)
    Route::get('/checkout/bundle/{bundle:slug}', [App\Http\Controllers\CheckoutController::class, 'showBundle'])->name('checkout.bundle');
    // Paket E (E16): layar 4 menunggu bayar Virtual Account + status ringan untuk polling (hanya pemilik/admin lewat kebijakan view).
    Route::get('/checkout/menunggu/{transaction:code}', [App\Http\Controllers\WaitingPaymentController::class, 'show'])->name('checkout.waiting');
    Route::get('/checkout/menunggu/{transaction:code}/status', [App\Http\Controllers\WaitingPaymentController::class, 'status'])
        ->middleware('throttle:60,1,waiting-status')->name('checkout.waiting.status');
    // Paket E (E7): unduh Bukti Pembayaran (PDF); bukan invoice. Dibatasi 20/menit.
    Route::get('/checkout/bukti/{transaction:code}', [App\Http\Controllers\PaymentReceiptController::class, 'download'])
        ->middleware('throttle:20,1')->name('checkout.receipt');
    Route::get('/checkout/success/{transaction:code}', [App\Http\Controllers\CheckoutController::class, 'success'])->name('checkout.success');
    Route::post('/checkout/kirim-ulang/{transaction:code}', [App\Http\Controllers\GuestCheckoutController::class, 'resendSetPassword'])->name('checkout.resend-password');

    // Promo Code AJAX
    Route::post('/promo/validate', [App\Http\Controllers\CheckoutController::class, 'validatePromo'])->name('promo.validate');
    Route::post('/promo/remove', [App\Http\Controllers\CheckoutController::class, 'removePromo'])->name('promo.remove');

    // Payment (New)
    Route::get('/payment/{transaction:code}', \App\Livewire\Payment\Show::class)->name('payment.show');
});

// Midtrans Webhook (no auth required, uses signature verification)
Route::post('/api/midtrans/callback', [App\Http\Controllers\Api\MidtransWebhookController::class, 'handle'])->name('midtrans.callback');

// Certificate Validation (public - no auth required)
// Paket D2: 20 permintaan/menit per IP lewat pembatas bernama (AppServiceProvider). BUKAN `throttle:20,1`: bentuk
// numerik berkunci ID pengguna untuk yang sudah login, jadi tiap akun tambahan (pendaftaran terbuka) mendapat jatah baru.
// Pencarian lewat formulir Livewire (/livewire/update) tidak melewati middleware ini: dibatasi di Validate::search().
Route::get('/certificate/validate/{uuid?}', \App\Livewire\Certificate\Validate::class)
    ->middleware('throttle:certificate-validate')->name('certificate.validate');
Route::get('/certificate/{certificate:uuid}/pdf', [App\Http\Controllers\CertificatePdfController::class, 'download'])
    ->middleware('throttle:certificate-pdf')->name('certificate.pdf');
Route::get('/certificate/{certificate:uuid}', [App\Http\Controllers\CertificatePdfController::class, 'download'])
    ->middleware('throttle:certificate-pdf')->name('certificate.show');

require __DIR__ . '/auth.php';
