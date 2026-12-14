<?php

namespace App\Http\Controllers;

use App\Exceptions\CheckoutException;
use App\Models\Bundle;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Transaction;
use App\Services\CheckoutService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CheckoutController extends Controller
{
    /** Pesan untuk galat tak terduga: detail (SQL, respons gateway) hanya masuk log, tidak ke browser. */
    private const GENERIC_ERROR = 'Terjadi kesalahan. Silakan coba lagi.';

    public function __construct(
        private CheckoutService $checkoutService
    ) {}

    /**
     * Show checkout page for a single course
     */
    public function show(Request $request, Course $course)
    {
        $user = auth()->user();

        $enrolled = Enrollment::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->grantsAccess()
            ->exists();

        if ($enrolled) {
            return redirect()->route('classroom.show', $course->slug);
        }

        // Kursus draf/belum disetujui admin tidak boleh dibeli atau diikuti lewat slug (pemilik akses yang sudah
        // ada tetap dialihkan ke kelas di atas).
        abort_unless($course->status === 'published', 404);

        // Free course — enroll immediately
        if ($course->price <= 0) {
            $this->checkoutService->handleFreeEnrollment($user, $course);
            session()->flash('success', 'Selamat! Anda berhasil bergabung ke course gratis ini.');
            return redirect()->route('classroom.show', $course->slug);
        }

        // Paid course — find or create transaction
        try {
            $result = $this->checkoutService->findOrCreateCourseTransaction($user, $course);
            $transaction = $result['transaction'];
            $transactionCode = $transaction->code;

            // Auto-apply promo if provided
            if ($request->has('promo')) {
                try {
                    $promoResult = $this->checkoutService->applyPromoCode($transaction, $request->promo);
                    $transactionCode = $promoResult['new_transaction_code'];
                    session()->flash('success', 'Promo berhasil diterapkan!');
                } catch (CheckoutException $e) {
                    session()->flash('error', $e->getMessage());
                } catch (\Throwable $e) {
                    report($e);
                    session()->flash('error', self::GENERIC_ERROR);
                }
            }

            return redirect()->route('payment.show', $transactionCode);
        } catch (CheckoutException $e) {
            return $this->backToCourse($course, $e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            return $this->backToCourse($course, self::GENERIC_ERROR);
        }
    }

    /**
     * Galat checkout kembali ke halaman kursus (yang menampilkan pesannya), BUKAN back(): pembeli yang membuka
     * /checkout/{slug} lewat tautan langsung (email, WhatsApp, atau setelah login) tidak punya halaman kursus sebagai
     * Referer, sehingga back() mendaratkan mereka di halaman lain (mis. /dashboard) yang tidak menampilkan pesan.
     */
    private function backToCourse(Course $course, string $message)
    {
        return redirect()->route('courses.show', $course->slug)->with('error', $message);
    }

    /**
     * Show checkout page for a bundle
     */
    public function showBundle(Bundle $bundle)
    {
        $user = auth()->user();

        if (!$bundle->is_active) {
            return redirect()->route('courses.index')->with('error', 'Bundle tidak tersedia.');
        }

        $bundleCourseIds = $bundle->courses->pluck('id')->toArray();
        $enrolledCount = Enrollment::where('user_id', $user->id)
            ->whereIn('course_id', $bundleCourseIds)
            ->grantsAccess()
            ->count();

        if ($enrolledCount === count($bundleCourseIds)) {
            session()->flash('info', 'Anda sudah terdaftar di semua kursus dalam bundle ini.');
            return redirect()->route('courses.index');
        }

        try {
            $result = $this->checkoutService->findOrCreateBundleTransaction($user, $bundle);
            return redirect()->route('payment.show', $result['transaction']->code);
        } catch (CheckoutException $e) {
            if ($e->getMessage() === 'REDIRECT_RECREATE') {
                return redirect()->route('checkout.bundle', $bundle->slug);
            }
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', self::GENERIC_ERROR);
        }
    }

    /**
     * Validate and apply promo code (AJAX)
     */
    public function validatePromo(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
            'transaction_code' => 'required|string',
        ]);

        $transaction = Transaction::where('code', $request->transaction_code)
            ->where('user_id', auth()->id())
            ->where('status', 'pending')
            ->first();

        if (!$transaction) {
            return response()->json(['success' => false, 'message' => 'Transaksi tidak ditemukan.'], 404);
        }

        try {
            $result = $this->checkoutService->applyPromoCode($transaction, $request->code);
            return response()->json([
                'success' => true,
                'message' => 'Kode promo berhasil diterapkan!',
                ...$result,
            ]);
        } catch (CheckoutException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => self::GENERIC_ERROR], 500);
        }
    }

    /**
     * Remove promo code from transaction (AJAX)
     */
    public function removePromo(Request $request)
    {
        $request->validate(['transaction_code' => 'required|string']);

        $transaction = Transaction::where('code', $request->transaction_code)
            ->where('user_id', auth()->id())
            ->where('status', 'pending')
            ->first();

        if (!$transaction) {
            return response()->json(['success' => false, 'message' => 'Transaksi tidak ditemukan.'], 404);
        }

        try {
            $result = $this->checkoutService->removePromoCode($transaction);
        } catch (CheckoutException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => self::GENERIC_ERROR], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Kode promo berhasil dihapus.',
            ...$result,
        ]);
    }

    /**
     * Handle payment success callback (client-side)
     */
    public function success(Request $request, Transaction $transaction)
    {
        Gate::authorize('view', $transaction);

        if ($transaction->isPaid()) {
            return view('checkout.success', compact('transaction'));
        }

        // Tab pembayaran lama (kode sudah diganti promo) mengalihkan ke /checkout/success/{kode lama}: yang ditanyakan
        // ke Midtrans adalah kode yang dibayar pembeli itu, bukan kode aktif.
        $requested = (string) $request->route()->originalParameter('transaction');
        $paidCode = $requested !== '' && $requested !== $transaction->code ? $requested : null;

        $isSuccess = $this->checkoutService->handlePaymentSuccess($transaction, $paidCode);

        if ($isSuccess) {
            return view('checkout.success', compact('transaction'));
        }

        session()->flash('info', 'Menunggu konfirmasi pembayaran. Silakan cek status di dashboard beberapa saat lagi.');
        return redirect()->route('dashboard');
    }
}
