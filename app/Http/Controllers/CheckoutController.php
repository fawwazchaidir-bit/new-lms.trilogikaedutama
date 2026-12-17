<?php

namespace App\Http\Controllers;

use App\Exceptions\CheckoutException;
use App\Models\Bundle;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Transaction;
use App\Services\CheckoutService;
use App\Services\Tracking\ConversionTracker;
use App\Support\Attribution;
use App\Support\Consent;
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
     * Halaman checkout satu kursus (Paket E / E1: boleh diakses TAMU).
     *
     *  - Tamu: layar 1 (data diri) atau layar 2 (email sudah terdaftar), lihat GuestCheckoutController.
     *  - Pengguna login: alur yang sudah ada TIDAK berubah (transaksi dibuat dan pembeli diarahkan ke layar pembayaran;
     *    test D11 menjaganya). Persetujuan e-learning mereka dikumpulkan di layar 3 sebelum token Snap diberikan.
     */
    public function show(Request $request, Course $course)
    {
        Attribution::capture($request);

        $user = auth()->user();

        if (! $user) {
            abort_unless($course->status === 'published', 404);

            return app(GuestCheckoutController::class)->form($request, $course);
        }

        // E17 (keputusan pemilik 17 Des): peserta yang aksesnya tinggal <= jendela perpanjangan (bawaan 30 hari) TIDAK lagi diarahkan
        // ke kelas: pembelian diproses seperti biasa dan dihitung dari tanggal habis. Yang aksesnya lebih panjang, atau tanpa batas,
        // tetap diarahkan ke kelas. Kursus yang tidak terbit tidak bisa dibeli, jadi pemiliknya tetap diarahkan ke kelas.
        $enrollment = Enrollment::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->grantsAccess()
            ->first();

        if ($enrollment && ! ($enrollment->inRenewalWindow() && $course->status === 'published')) {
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

        return $this->startPayment($request, $user, $course, $this->baseMeta($request));
    }

    /**
     * Buat (atau ambil) transaksi kursus, terapkan ?promo= bila ada, lalu ke layar pembayaran. Dipakai pengguna login dan
     * pembeli tamu yang baru dibuatkan akun.
     *
     * @param  array<string, mixed>  $extra  elearning_ack_at / attribution untuk transaksi baru
     */
    public function startPayment(Request $request, \App\Models\User $user, Course $course, array $extra)
    {
        // Paid course — find or create transaction
        try {
            // Token Snap ditunda sampai tombol Bayar bila metode pilihan dibawa ke Snap (config checkout.carry_method_to_snap).
            $result = $this->checkoutService->findOrCreateCourseTransaction($user, $course, $extra, (bool) config('checkout.carry_method_to_snap'));
            $transaction = $result['transaction'];
            $transactionCode = $transaction->code;

            // Paket E (E7): data perusahaan dari layar 1. Isian terakhir menang selama transaksi masih pending; tidak ada
            // kunci ini (pengguna login, bundle) = tidak disentuh.
            if (isset($extra['company_billing']) && $transaction->status === 'pending') {
                $transaction->update($extra['company_billing']);
            }

            // Audit E2: transaksi pending yang dipakai ulang mengikuti persetujuan cookie SAAT INI (tidak ada data pencocokan
            // tersisa bila persetujuan ditarik).
            Consent::sync($transaction, $request);

            // Paket E (E2): Lead untuk transaksi BARU (bukan kunjungan ulang). event_id sama untuk Pixel (browser, dibaca layar
            // pembayaran dari flash) dan CAPI (server, setelah respons) supaya Meta mendeduplikasinya.
            if (! $result['is_existing']) {
                $leadId = 'lead-'.$transaction->code;
                session()->flash('track.lead', ['event_id' => $leadId, 'value' => (int) round((float) $transaction->original_amount)]);

                try {
                    app(ConversionTracker::class)->lead($transaction, $leadId, route('courses.show', $course->slug));
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            // Auto-apply promo if provided
            $promo = $request->input('promo', $request->query('promo'));
            if (is_string($promo) && $promo !== '') {
                try {
                    $promoResult = $this->checkoutService->applyPromoCode($transaction, $promo);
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
     * @return array<string, mixed> kolom tambahan transaksi baru yang berlaku untuk SEMUA pembeli: atribusi iklan
     * (UTM, fbclid, gclid) dan persetujuan cookie. Data pencocokan Meta (fbp/fbc/IP/UA) ikut HANYA bila ada persetujuan.
     */
    public function baseMeta(Request $request): array
    {
        $utm = Attribution::current($request);
        $meta = Consent::matchingData($request, $utm);
        $google = Consent::googleIds($request); // client_id + session_id GA4, hanya dengan persetujuan
        $attribution = array_merge($utm ?? [], $meta !== [] ? ['meta' => $meta] : [], $google !== [] ? ['google' => $google] : []);

        return [
            'attribution' => $attribution !== [] ? $attribution : null,
            'marketing_consent' => Consent::granted($request),
            // Audit E1-3: transaksi baru dari alur aplikasi wajib punya persetujuan e-learning sebelum bisa dibayar/dilunasi.
            'elearning_ack_required' => true,
        ];
    }

    /** @return array<string, mixed> kolom tambahan transaksi tamu: persetujuan e-learning (layar 1) + baseMeta */
    public function checkoutMeta(Request $request): array
    {
        return ['elearning_ack_at' => now()] + $this->baseMeta($request);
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
        // E17: kursus yang aksesnya tinggal <= jendela perpanjangan tidak dihitung "sudah terdaftar" (bundle boleh dibeli untuk memperpanjang).
        $enrolledCount = Enrollment::where('user_id', $user->id)
            ->whereIn('course_id', $bundleCourseIds)
            ->notRenewable()
            ->count();

        if ($enrolledCount === count($bundleCourseIds)) {
            session()->flash('info', 'Anda sudah terdaftar di semua kursus dalam bundle ini.');
            return redirect()->route('courses.index');
        }

        try {
            // Paket E (E1): atribusi iklan ikut disimpan; persetujuan e-learning dikumpulkan di layar pembayaran.
            $result = $this->checkoutService->findOrCreateBundleTransaction($user, $bundle, $this->baseMeta(request()));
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

        // Audit E1-3: transaksi Rp 0 baru (promo 100%) tidak dilunasi lewat URL ini sebelum persetujuan e-learning dicentang
        // di layar pembayaran. Baris lama/fixture D3 (tanpa penanda) tidak terpengaruh.
        if ($transaction->status === 'pending' && (float) $transaction->amount <= 0
            && $transaction->elearning_ack_required && ! $transaction->elearning_ack_at) {
            return redirect()->route('payment.show', $transaction->code)
                ->with('error', 'Centang pernyataan e-learning mandiri untuk menyelesaikan transaksi.');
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
