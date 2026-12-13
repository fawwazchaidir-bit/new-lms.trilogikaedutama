<?php

namespace App\Services;

use App\Exceptions\CheckoutException;
use App\Models\Bundle;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\PromoCode;
use App\Models\PromoCodeUsage;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Snap;

class CheckoutService
{
    public function __construct()
    {
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = config('services.midtrans.is_production');
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    /**
     * Handle free course enrollment.
     *
     * @return Enrollment
     */
    public function handleFreeEnrollment(User $user, Course $course): Enrollment
    {
        $enrollment = Enrollment::grant($user->id, $course->id);

        // Notifikasi hanya bila akses benar-benar baru (dibuat atau diaktifkan kembali).
        if (!$enrollment->wasRecentlyCreated && !$enrollment->wasChanged('status')) {
            return $enrollment;
        }

        try {
            $user->notify(new \App\Notifications\NewEnrollmentNotification($enrollment));
        } catch (\Exception $e) {
            Log::error('Failed to send enrollment notification: ' . $e->getMessage());
        }

        try {
            if ($course->instructor) {
                $course->instructor->notify(new \App\Notifications\InstructorNewEnrollmentNotification($user, $course));
            }
        } catch (\Exception $e) {
            Log::error('Failed to send instructor notification: ' . $e->getMessage());
        }

        return $enrollment;
    }

    /**
     * Transaksi pending yang sudah lewat 24 jam tidak dipakai ulang: token Snap-nya kedaluwarsa dan tombol
     * Bayar akan gagal tanpa jalan keluar. Ditandai 'expired' (webhook susulan tetap bisa melunasinya).
     */
    private function discardIfStale(?Transaction $existing): ?Transaction
    {
        if ($existing && $existing->created_at && $existing->created_at->copy()->addHours(24)->isPast()) {
            $existing->update(['status' => 'expired']);

            return null;
        }

        return $existing;
    }

    /**
     * Find existing pending transaction or create a new one for a course.
     *
     * @return array{transaction: Transaction, is_existing: bool}
     * @throws CheckoutException
     */
    public function findOrCreateCourseTransaction(User $user, Course $course): array
    {
        $existing = $this->discardIfStale(
            Transaction::where('user_id', $user->id)
                ->where('course_id', $course->id)
                ->whereNull('bundle_id')
                ->where('status', 'pending')
                ->latest()
                ->first()
        );

        if ($existing) {
            // Promo 100% menyisakan transaksi tanpa token (Snap tidak menerima gross_amount 0). Itu keadaan sah:
            // pembeli tinggal menekan "Selesaikan Transaksi", jangan dihapus.
            if (empty($existing->snap_token) && (int) $existing->amount > 0) {
                // Token baru = panggilan gateway. Bila konfigurasi Midtrans salah, tolak SEBELUM mencoba (galat SDK di
                // bawah menghapus baris ini); baris pending yang ada dibiarkan utuh.
                app(MidtransConfigCheck::class)->assertUsable('checkout.kursus.lanjut');

                $itemDetails = [
                    ['id' => $course->id, 'price' => (int) $existing->amount, 'quantity' => 1, 'name' => $this->itemName($course->title, 'Course')]
                ];
                try {
                    $snapToken = $this->generateSnapToken($existing, $itemDetails);
                    $existing->update(['snap_token' => $snapToken]);
                } catch (\Throwable $e) {
                    Log::error('Snap token regeneration failed (existing course transaction): ' . $e->getMessage());
                    $existing->delete();
                    throw new CheckoutException('Gagal memuat ulang pembayaran. Silakan coba lagi.');
                }
            }
            return ['transaction' => $existing, 'is_existing' => true];
        }

        // Konfigurasi Midtrans salah: jangan membuat baris transaksi baru sama sekali (pembeli diberi pesan jelas,
        // alasan teknis masuk log dengan kata kunci midtrans.config_invalid). Transaksi pending yang sudah punya
        // token tidak lewat sini, jadi pembeli tetap bisa melanjutkan pembayarannya.
        app(MidtransConfigCheck::class)->assertUsable('checkout.kursus.baru');

        $transactionCode = Transaction::generateCode('TRX');
        $transaction = Transaction::create([
            'user_id' => $user->id,
            'course_id' => $course->id,
            'code' => $transactionCode,
            'original_amount' => $course->price,
            'amount' => $course->price,
            'discount_amount' => 0,
            'status' => 'pending',
        ]);

        $itemDetails = [
            ['id' => $course->id, 'price' => (int) $course->price, 'quantity' => 1, 'name' => $this->itemName($course->title, 'Course')]
        ];

        try {
            $snapToken = $this->generateSnapToken($transaction, $itemDetails);
            $transaction->update(['snap_token' => $snapToken]);
        } catch (\Throwable $e) {
            Log::error('Snap token creation failed (course transaction): ' . $e->getMessage());
            $transaction->delete();
            throw new CheckoutException('Gagal memuat pembayaran. Silakan coba lagi.');
        }

        return ['transaction' => $transaction, 'is_existing' => false];
    }

    /**
     * Find existing pending transaction or create a new one for a bundle.
     *
     * @return array{transaction: Transaction, is_existing: bool}
     * @throws CheckoutException
     */
    public function findOrCreateBundleTransaction(User $user, Bundle $bundle): array
    {
        if ($bundle->courses->isEmpty()) {
            throw new CheckoutException('Bundle ini belum memiliki kursus.');
        }

        $existing = $this->discardIfStale(
            Transaction::where('user_id', $user->id)
                ->where('bundle_id', $bundle->id)
                ->where('status', 'pending')
                ->latest()
                ->first()
        );

        if ($existing) {
            // Transaksi gratis hasil promo 100% memang tanpa token; jangan dihapus (lihat catatan di atas).
            if (empty($existing->snap_token) && (int) $existing->amount > 0) {
                // Dibuat ulang berarti memanggil gateway: bila konfigurasi salah, tolak sebelum baris ini dihapus.
                app(MidtransConfigCheck::class)->assertUsable('checkout.bundle.lanjut');

                $existing->delete();
                // Return a signal to redirect back so it recreates
                throw new CheckoutException('REDIRECT_RECREATE');
            }
            return ['transaction' => $existing, 'is_existing' => true];
        }

        // Lihat catatan di findOrCreateCourseTransaction: tidak ada baris transaksi baru bila konfigurasi salah.
        app(MidtransConfigCheck::class)->assertUsable('checkout.bundle.baru');

        $bundleCourseIds = $bundle->courses->pluck('id')->toArray();
        $transactionCode = Transaction::generateCode('BDL');
        $transaction = Transaction::create([
            'user_id' => $user->id,
            'bundle_id' => $bundle->id,
            'code' => $transactionCode,
            'original_amount' => $bundle->price,
            'amount' => $bundle->price,
            'discount_amount' => 0,
            'status' => 'pending',
        ]);

        $itemDetails = [];
        foreach ($bundle->courses as $course) {
            $itemDetails[] = [
                'id' => 'course-' . $course->id,
                'price' => (int) round($bundle->price / count($bundleCourseIds)),
                'quantity' => 1,
                'name' => $this->itemName($course->title, 'Course'),
            ];
        }

        // Fix rounding difference
        $itemTotal = collect($itemDetails)->sum('price');
        if ($itemTotal != (int) $bundle->price) {
            $itemDetails[0]['price'] += ((int) $bundle->price - $itemTotal);
        }

        try {
            $snapToken = $this->generateSnapToken($transaction, $itemDetails);
            $transaction->update(['snap_token' => $snapToken]);
        } catch (\Throwable $e) {
            Log::error('Snap token creation failed (bundle transaction): ' . $e->getMessage());
            $transaction->delete();
            throw new CheckoutException('Gagal memuat pembayaran. Silakan coba lagi.');
        }

        return ['transaction' => $transaction, 'is_existing' => false];
    }

    /**
     * Satu-satunya titik panggil SDK Snap (bisa diganti pada tes). Galat SDK memuat isi respons gateway,
     * jadi pemanggil wajib membungkusnya dengan pesan yang aman ditampilkan.
     */
    public function requestSnapToken(array $params): string
    {
        return Snap::getSnapToken($params);
    }

    /**
     * Nama item untuk Snap: maksimal 50 KARAKTER, bukan byte. substr() bisa memotong di tengah karakter
     * multibyte (tanda pisah, kutip lengkung, huruf beraksen) sehingga json_encode SDK gagal dan Snap menolak.
     */
    private function itemName(?string $title, string $fallback): string
    {
        return mb_substr(trim((string) ($title ?: $fallback)), 0, 50);
    }

    /**
     * Generate Midtrans Snap Token for a transaction.
     */
    public function generateSnapToken(Transaction $transaction, array $itemDetails): string
    {
        $user = $transaction->user ?? auth()->user();

        $params = [
            'transaction_details' => [
                'order_id' => $transaction->code,
                'gross_amount' => (int) $transaction->amount,
            ],
            'customer_details' => [
                'first_name' => $user->name,
                'email' => $user->email,
            ],
            'item_details' => $itemDetails,
        ];

        return $this->requestSnapToken($params);
    }

    /**
     * Kode promo yang dibatasi ke kursus tertentu (pivot course_promo_code) hanya boleh dipasang pada transaksi
     * kursus tersebut. Promo tanpa pembatasan berlaku untuk semua kursus dan bundle.
     *
     * @throws CheckoutException
     */
    private function assertPromoAppliesTo(PromoCode $promoCode, Transaction $transaction): void
    {
        if (!$promoCode->courses()->exists()) {
            return;
        }

        if ($transaction->bundle_id) {
            throw new CheckoutException('Kode promo ini hanya berlaku untuk kursus tertentu, bukan untuk bundle.');
        }

        if (!$promoCode->courses()->whereKey($transaction->course_id)->exists()) {
            throw new CheckoutException('Kode promo ini tidak berlaku untuk kursus ini.');
        }
    }

    /**
     * Minta token Snap untuk nominal baru di bawah kode transaksi baru. Dipanggil SEBELUM menulis ke DB:
     * bila gateway gagal, transaksi tetap utuh (nominal, kode, dan token lama saling cocok).
     *
     * @return array{code: string, snap_token: string}
     * @throws CheckoutException
     */
    private function regenerateSnap(Transaction $transaction, int $amount): array
    {
        // Pasang/lepas promo nominal > 0 meminta token baru: bila konfigurasi Midtrans pasti gagal, tolak dengan pesan yang
        // sama seperti checkout baru (bukan "Gagal memperbarui pembayaran" setelah gateway ditembak). Berjalan SEBELUM
        // menulis apa pun, jadi transaksi tetap utuh. Promo 100% tidak lewat sini (tanpa gateway).
        app(MidtransConfigCheck::class)->assertUsable('checkout.promo');

        $newCode = Transaction::generateCode($transaction->bundle_id ? 'BDL' : 'TRX');
        $itemName = $transaction->bundle_id
            ? $this->itemName($transaction->bundle?->title, 'Bundle')
            : $this->itemName($transaction->course?->title, 'Course');
        $user = $transaction->user ?? auth()->user();

        try {
            $snapToken = $this->requestSnapToken([
                'transaction_details' => [
                    'order_id' => $newCode,
                    'gross_amount' => $amount,
                ],
                'customer_details' => [
                    'first_name' => $user->name,
                    'email' => $user->email,
                ],
                'item_details' => [
                    [
                        'id' => $transaction->bundle_id ?? $transaction->course_id,
                        'price' => $amount,
                        'quantity' => 1,
                        'name' => $itemName,
                    ]
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Snap token regeneration failed for transaction ' . $transaction->id . ': ' . $e->getMessage());
            throw new CheckoutException('Gagal memperbarui pembayaran. Silakan coba lagi.');
        }

        return ['code' => $newCode, 'snap_token' => $snapToken];
    }

    /**
     * Apply promo code to a transaction with row locking to prevent race conditions.
     *
     * @return array Result data for JSON response
     * @throws CheckoutException if validation fails or the gateway cannot issue a new token
     */
    public function applyPromoCode(Transaction $transaction, string $promoCodeStr): array
    {
        return DB::transaction(function () use ($transaction, $promoCodeStr) {
            // Lock the promo code row to prevent concurrent usage beyond limit
            $promoCode = PromoCode::where('code', strtoupper($promoCodeStr))
                ->lockForUpdate()
                ->first();

            if (!$promoCode) {
                throw new CheckoutException('Kode promo tidak ditemukan.');
            }

            // Rupiah tidak punya sen dan Snap hanya menerima bilangan bulat: bulatkan di sini supaya nominal yang
            // disimpan, ditampilkan, dan ditagih Midtrans sama.
            $originalAmount = (int) round($transaction->original_amount ?? $transaction->amount);

            // Re-validate after locking (another user might have used it concurrently)
            $validationError = $promoCode->getValidationError($originalAmount, $transaction->id);
            if ($validationError) {
                throw new CheckoutException($validationError);
            }

            $this->assertPromoAppliesTo($promoCode, $transaction);

            $discountAmount = (int) round($promoCode->calculateDiscount($originalAmount));
            $finalAmount = max(0, $originalAmount - $discountAmount);

            if ($finalAmount > 0) {
                $snap = $this->regenerateSnap($transaction, $finalAmount);
            } else {
                // Snap tidak bisa membuat token bernilai 0: transaksi gratis diselesaikan tanpa gateway.
                $snap = ['code' => Transaction::generateCode($transaction->bundle_id ? 'BDL' : 'TRX'), 'snap_token' => null];
            }

            // Satu penulisan setelah gateway sukses, jadi tidak ada keadaan setengah jadi.
            $transaction->update([
                'promo_code_id' => $promoCode->id,
                'original_amount' => $originalAmount,
                'discount_amount' => $discountAmount,
                'amount' => $finalAmount,
                'code' => $snap['code'],
                'snap_token' => $snap['snap_token'],
            ]);

            return [
                'discount_label' => $promoCode->discount_label,
                'discount_amount' => $discountAmount,
                'final_amount' => $finalAmount,
                'formatted_discount' => 'Rp ' . number_format($discountAmount, 0, ',', '.'),
                'formatted_final' => 'Rp ' . number_format($finalAmount, 0, ',', '.'),
                'new_transaction_code' => $transaction->code,
            ];
        });
    }

    /**
     * Remove promo code from a transaction.
     *
     * @return array Result data for JSON response
     * @throws CheckoutException if the gateway cannot issue a new token (transaction is left untouched)
     */
    public function removePromoCode(Transaction $transaction): array
    {
        $originalAmount = (int) round($transaction->original_amount ?? $transaction->amount);

        $snap = $this->regenerateSnap($transaction, $originalAmount);

        $transaction->update([
            'promo_code_id' => null,
            'discount_amount' => 0,
            'amount' => $originalAmount,
            'code' => $snap['code'],
            'snap_token' => $snap['snap_token'],
        ]);

        return [
            'original_amount' => $originalAmount,
            'formatted_amount' => 'Rp ' . number_format($originalAmount, 0, ',', '.'),
            'new_transaction_code' => $transaction->code,
        ];
    }

    /**
     * Handle payment success callback (pembeli kembali dari Midtrans): cek status ke Midtrans lalu
     * terapkan lewat jalur yang sama dengan webhook dan aksi admin (applyGatewayStatus).
     *
     * @return bool True if the transaction is paid
     */
    public function handlePaymentSuccess(Transaction $transaction): bool
    {
        if ($transaction->isPaid()) {
            return true;
        }

        try {
            if ((float) $transaction->amount <= 0) {
                $outcome = $this->applyGatewayStatus($transaction, [
                    'transaction_status' => 'settlement',
                    'gross_amount' => 0,
                    'payment_type' => 'free',
                    'status_message' => 'Free transaction via promo',
                ]);
            } else {
                $gateway = $this->fetchMidtransStatus($transaction->code);
                if ($gateway === null) {
                    return false;
                }

                $outcome = $this->applyGatewayStatus($transaction, $gateway);
            }

            return in_array($outcome, ['paid', 'already_paid'], true);
        } catch (\Exception $e) {
            Log::error('Midtrans verification failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Ambil status transaksi dari API Midtrans (sumber otoritatif; body webhook tidak dipercaya).
     *
     * @return array|null null bila respons tidak sukses
     */
    public function fetchMidtransStatus(string $orderId): ?array
    {
        $apiUrl = config('services.midtrans.is_production')
            ? 'https://api.midtrans.com/v2/' . $orderId . '/status'
            : 'https://api.sandbox.midtrans.com/v2/' . $orderId . '/status';

        $response = \Illuminate\Support\Facades\Http::withBasicAuth((string) config('services.midtrans.server_key'), '')
            ->get($apiUrl);

        if (!$response->successful()) {
            return null;
        }

        $data = $response->json();

        return is_array($data) ? $data : null;
    }

    /**
     * Satu-satunya tempat status transaksi berubah akibat gateway atau aksi admin. Idempoten:
     * webhook, redirect pembeli, dan sinkronisasi admin boleh datang bersamaan atau berulang.
     *
     * @return string paid | already_paid | underpaid | ignored | pending | failed | cancelled | expired
     */
    public function applyGatewayStatus(Transaction $transaction, array $gateway): string
    {
        [$outcome, $newEnrollments] = DB::transaction(function () use ($transaction, $gateway) {
            $tx = Transaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            $gatewayStatus = (string) ($gateway['transaction_status'] ?? '');
            $new = Transaction::statusFromGateway($gatewayStatus, (string) ($gateway['fraud_status'] ?? 'accept'));

            // Sudah lunas: tidak turun, tidak ada efek ulang.
            if ($tx->isPaid()) {
                if ($new === null) {
                    Log::warning('Midtrans: status pasca-lunas perlu ditinjau manual', [
                        'code' => $tx->code,
                        'gateway_status' => $gatewayStatus,
                    ]);
                }

                return ['already_paid', null];
            }

            if ($new === null) {
                return ['ignored', null];
            }

            $paymentType = $gateway['payment_type'] ?? $tx->payment_type;

            if ($new !== 'paid') {
                $tx->update(['status' => $new, 'payment_type' => $paymentType, 'raw_response' => $gateway]);

                return [$new, null];
            }

            $paidAmount = (int) round((float) ($gateway['gross_amount'] ?? 0));
            if ($paidAmount < (int) $tx->amount) {
                Log::critical('Midtrans: nominal kurang dari tagihan, akses TIDAK dibuka', [
                    'code' => $tx->code,
                    'paid_amount' => $paidAmount,
                    'expected_amount' => (int) $tx->amount,
                ]);
                $tx->update(['raw_response' => $gateway]);

                return ['underpaid', null];
            }

            $tx->update(['status' => 'paid', 'payment_type' => $paymentType, 'raw_response' => $gateway]);
            $this->recordPromoUsage($tx);

            return ['paid', $this->enrollFromTransaction($tx)];
        });

        // Notifikasi di LUAR transaksi DB: masuk antrean, worker bisa membacanya sebelum commit selesai.
        if ($outcome === 'paid') {
            $transaction->refresh();
            $this->sendPaymentNotifications($transaction);
            $this->notifyEnrollment($transaction, $newEnrollments ?? []);
        }

        return $outcome;
    }

    /**
     * Catat pemakaian promo tepat satu kali per transaksi (kunci unik transaction_id sebagai jaring pengaman).
     */
    private function recordPromoUsage(Transaction $transaction): void
    {
        if (!$transaction->promo_code_id) {
            return;
        }

        $promoCode = PromoCode::lockForUpdate()->find($transaction->promo_code_id);
        if (!$promoCode) {
            return;
        }

        $usage = PromoCodeUsage::firstOrCreate(
            ['transaction_id' => $transaction->id],
            [
                'user_id' => $transaction->user_id,
                'promo_code_id' => $transaction->promo_code_id,
                'discount_amount' => $transaction->discount_amount,
                'used_at' => now(),
            ]
        );

        if ($usage->wasRecentlyCreated) {
            $promoCode->incrementUsage();
        }
    }

    /**
     * Beri akses (hanya DB, aman dipanggil di dalam transaksi) untuk kursus tunggal maupun bundle.
     *
     * @return Enrollment[] enrollment yang baru dibuat atau diaktifkan kembali (untuk notifikasi)
     */
    private function enrollFromTransaction(Transaction $transaction): array
    {
        $courseIds = [];
        if ($transaction->bundle_id) {
            $courseIds = $transaction->bundle?->courses()->pluck('courses.id')->all() ?? [];
        } elseif ($transaction->course_id) {
            $courseIds = [$transaction->course_id];
        }

        if ($courseIds === []) {
            // Bundle dihapus/kosong setelah pembeli membayar: uang masuk tetapi tidak ada akses yang bisa diberikan.
            Log::critical('Transaksi lunas tetapi tidak ada kursus untuk di-enroll; butuh tindak lanjut manual.', [
                'transaction_id' => $transaction->id,
                'code' => $transaction->code,
                'user_id' => $transaction->user_id,
                'bundle_id' => $transaction->bundle_id,
            ]);
        }

        $changed = [];
        foreach ($courseIds as $courseId) {
            $enrollment = Enrollment::grant($transaction->user_id, $courseId);
            if ($enrollment->wasRecentlyCreated || $enrollment->wasChanged('status')) {
                $changed[] = $enrollment;
            }
        }

        return $changed;
    }

    /**
     * Notifikasi pendaftaran (dipanggil setelah commit). Instruktur hanya diberi tahu untuk kursus tunggal.
     *
     * @param Enrollment[] $enrollments
     */
    private function notifyEnrollment(Transaction $transaction, array $enrollments): void
    {
        foreach ($enrollments as $enrollment) {
            try {
                $transaction->user->notify(new \App\Notifications\NewEnrollmentNotification($enrollment));
            } catch (\Exception $e) {
                Log::error('Failed to send enrollment notification: ' . $e->getMessage());
            }
        }

        if (!$transaction->bundle_id && $enrollments) {
            try {
                $course = $transaction->course;
                if ($course?->instructor) {
                    $course->instructor->notify(new \App\Notifications\InstructorNewEnrollmentNotification($transaction->user, $course));
                }
            } catch (\Exception $e) {
                Log::error('Failed to send instructor enrollment notification: ' . $e->getMessage());
            }
        }
    }

    /**
     * Send payment-related notifications (invoice + admin alerts).
     */
    private function sendPaymentNotifications(Transaction $transaction): void
    {
        try {
            $transaction->user->notify(new \App\Notifications\PaymentInvoiceNotification($transaction));
        } catch (\Exception $e) {
            Log::error('Failed to send invoice notification: ' . $e->getMessage());
        }

        try {
            $admins = User::role('admin')->get();
            foreach ($admins as $admin) {
                $admin->notify(new \App\Notifications\AdminPaymentReceivedNotification($transaction));
            }
        } catch (\Exception $e) {
            Log::error('Failed to send admin payment notification: ' . $e->getMessage());
        }
    }
}
