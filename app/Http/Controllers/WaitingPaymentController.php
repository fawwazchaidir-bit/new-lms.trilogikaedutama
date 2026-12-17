<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Services\CheckoutService;
use App\Support\ProgramPage;
use App\Support\VirtualAccountInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

/**
 * Paket E (E16): layar 4 "Menunggu pembayaran" untuk Virtual Account (bank transfer dan Mandiri Bill). Data VA diambil dari API
 * status Midtrans yang sudah dipakai sistem (tanpa Core API), dengan cache ±60 detik per transaksi. Hanya pemilik transaksi atau
 * admin (kebijakan `view`: orang lain 404). QRIS, kartu, dan metode lain tidak memakai layar ini (Snap menanganinya).
 *
 * Pelunasan tetap SATU jalur: CheckoutService::handlePaymentSuccess() -> applyGatewayStatus() (kode uang D3 tidak disentuh).
 * Layar ini tidak pernah mengubah status sendiri, kecuali lewat jalur itu.
 */
class WaitingPaymentController extends Controller
{
    /** Pemeriksaan tombol "Saya Sudah Bayar" dibatasi satu kali per transaksi dalam jendela ini (detik). */
    private const CHECK_WINDOW = 8;

    /** Penerapan otomatis dari polling: sekali per jendela ini (detik), supaya hasil gateway yang belum bisa diterapkan tidak memicu panggilan berulang. */
    private const APPLY_WINDOW = 20;

    public function __construct(private CheckoutService $checkout) {}

    public function show(Request $request, Transaction $transaction)
    {
        Gate::authorize('view', $transaction);

        if ($transaction->isPaid()) {
            return redirect()->route('checkout.success', $transaction->code);
        }

        // Audit E16-1: transaksi Rp 0 (promo 100%) tidak punya Virtual Account dan TIDAK boleh dilunasi dari layar ini
        // (persetujuan e-learning dicatat di layar pembayaran, lewat completeFree). Tidak ada panggilan ke Midtrans.
        if ($this->isUnpaidFree($transaction)) {
            return redirect()->route('payment.show', $transaction->code);
        }

        // Uang mungkin sudah masuk tetapi admin yang memutuskan: layar pembayaran menampilkan pemberitahuan tinjauan.
        if ($transaction->needs_review_at) {
            return redirect()->route('payment.show', $transaction->code);
        }

        if (in_array($transaction->status, ['expired', 'cancelled', 'failed'], true)) {
            return $this->ended($transaction);
        }

        // Tautan dengan kode LAMA (promo diganti setelah tab ini dibuka): VA kode lama bukan tagihan yang berlaku sekarang.
        if ($this->usesReplacedCode($request, $transaction)) {
            return redirect()->route('payment.show', $transaction->code)->with('error', self::REPLACED_MESSAGE);
        }

        $gateway = $this->checkout->fetchMidtransStatusCached($transaction->code);

        if ($gateway === null) {
            // Belum ada tagihan di Midtrans (Snap belum selesai memilih bank) atau API sedang tidak menjawab.
            return $this->render($transaction, 'no_charge');
        }

        $state = VirtualAccountInfo::gatewayState($gateway);

        if ($state === 'paid' && $this->applyOnce($transaction)) {
            return redirect()->route('checkout.success', $transaction->code);
        }

        if ($state === 'ended') {
            return $this->ended($transaction);
        }

        $va = VirtualAccountInfo::fromGateway($gateway, $transaction);

        if ($va === null) {
            // QRIS, kartu, e-wallet, gerai: bukan urusan layar ini.
            return redirect()->route('payment.show', $transaction->code);
        }

        return $this->render($transaction, $state === 'paid' ? 'verifying' : 'waiting', $va);
    }

    /**
     * Status ringan untuk polling (±20 detik) dan tombol "Saya Sudah Bayar". Tidak pernah memuat nomor VA atau data pembayaran.
     * `check=1` (tombol) memakai handlePaymentSuccess() langsung (tanpa cache), dibatasi sekali per CHECK_WINDOW detik;
     * polling memakai cache yang sama dengan halaman dan baru menerapkan pelunasan bila Midtrans sudah menyatakan lunas.
     */
    public function status(Request $request, Transaction $transaction): JsonResponse
    {
        Gate::authorize('view', $transaction);

        $state = 'waiting';
        $message = null;
        $gatewayEnded = false;

        if (! $transaction->isPaid() && ! $transaction->needs_review_at) {
            // Audit E16-1: Rp 0 tidak pernah diperiksa atau dilunasi dari sini (handlePaymentSuccess melunasi Rp 0 tanpa bertanya ke Midtrans).
            if ($this->isUnpaidFree($transaction)) {
                return $this->json(['state' => 'payment', 'redirect' => route('payment.show', $transaction->code)]);
            }

            // Tab lama (kode sudah diganti): tidak memeriksa kode lama, arahkan ke halaman pembayaran.
            if ($this->usesReplacedCode($request, $transaction) && $transaction->status === 'pending') {
                session()->flash('error', self::REPLACED_MESSAGE); // tampil di halaman pembayaran tujuan redirect
                return $this->json(['state' => 'replaced', 'redirect' => route('payment.show', $transaction->code), 'message' => self::REPLACED_MESSAGE]);
            }

            if ($request->boolean('check')) {
                if (Cache::add('waiting-check:'.$transaction->code, 1, self::CHECK_WINDOW)) {
                    $this->checkout->handlePaymentSuccess($transaction->fresh() ?? $transaction);
                } else {
                    $message = 'Baru saja dicek. Coba lagi beberapa detik lagi.';
                }
            } elseif (($gateway = $this->checkout->fetchMidtransStatusCached($transaction->code)) !== null) {
                $gatewayState = VirtualAccountInfo::gatewayState($gateway);

                if ($gatewayState === 'paid') {
                    $this->applyOnce($transaction);
                } elseif ($gatewayState === 'ended') {
                    $gatewayEnded = true; // Midtrans sudah menyatakan berakhir walau webhook kedaluwarsa belum/tidak datang
                }
            }
        }

        $fresh = $transaction->fresh() ?? $transaction;

        if ($fresh->isPaid()) {
            $state = 'paid';
        } elseif ($fresh->needs_review_at) {
            $state = 'review';
        } elseif (in_array($fresh->status, ['expired', 'cancelled', 'failed'], true) || $gatewayEnded) {
            $state = 'ended';
        }

        return $this->json(['state' => $state, 'message' => $message, 'redirect' => $state === 'paid' ? route('checkout.success', $transaction->code) : ($state === 'review' ? route('payment.show', $transaction->code) : null)]);
    }

    private const REPLACED_MESSAGE = 'Tautan pembayaran ini sudah diganti (mis. kode promo diubah). Lanjutkan dari halaman pembayaran yang terbaru.';

    private function json(array $payload): JsonResponse
    {
        return response()->json(array_filter($payload), 200, ['Cache-Control' => 'private, no-store']);
    }

    /** Transaksi belum lunas dengan nominal 0 (promo 100%): jalurnya completeFree di layar pembayaran, bukan layar menunggu bayar. */
    private function isUnpaidFree(Transaction $transaction): bool
    {
        return $transaction->status === 'pending' && (float) $transaction->amount <= 0;
    }

    /** URL memuat kode lama yang sudah diganti (resolveRouteBinding mengembalikan transaksi induknya). */
    private function usesReplacedCode(Request $request, Transaction $transaction): bool
    {
        $requested = (string) $request->route()?->originalParameter('transaction');

        return $requested !== '' && $requested !== $transaction->code;
    }

    /** Terapkan pelunasan lewat jalur yang ada, paling sering sekali per APPLY_WINDOW detik per transaksi. */
    private function applyOnce(Transaction $transaction): bool
    {
        if ($transaction->isPaid()) {
            return true;
        }

        if (! Cache::add('waiting-apply:'.$transaction->code, 1, self::APPLY_WINDOW)) {
            return false;
        }

        return $this->checkout->handlePaymentSuccess($transaction->fresh() ?? $transaction);
    }

    private function ended(Transaction $transaction)
    {
        return $this->render($transaction, 'ended');
    }

    private function render(Transaction $transaction, string $state, ?array $va = null)
    {
        $course = $transaction->course;
        // Tanpa expiry_time dari Midtrans, batas hanya perkiraan (dibuat + 24 jam): tampil sebagai catatan tanpa hitung mundur.
        $expires = $va['expires_at'] ?? $transaction->created_at->copy()->addHours(24);

        return view('checkout.waiting', [
            'transaction' => $transaction,
            'state' => $state,
            'va' => $va,
            'steps' => $va ? VirtualAccountInfo::steps($va) : [],
            'expiresAt' => $expires,
            'page' => $course ? ProgramPage::forCourse($course, false) : null,
            'backUrl' => $course ? route('courses.show', $course->slug) : route('courses.index'),
            'emailInstruction' => (bool) config('checkout.va_email_instruction'),
        ]);
    }
}
