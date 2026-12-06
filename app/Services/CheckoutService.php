<?php

namespace App\Services;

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
     * Find existing pending transaction or create a new one for a course.
     *
     * @return array{transaction: Transaction, is_existing: bool}
     */
    public function findOrCreateCourseTransaction(User $user, Course $course): array
    {
        $existing = Transaction::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->whereNull('bundle_id')
            ->where('status', 'pending')
            ->latest()
            ->first();

        if ($existing) {
            if (empty($existing->snap_token)) {
                $itemDetails = [
                    ['id' => $course->id, 'price' => (int) $existing->amount, 'quantity' => 1, 'name' => substr($course->title, 0, 50)]
                ];
                try {
                    $snapToken = $this->generateSnapToken($existing, $itemDetails);
                    $existing->update(['snap_token' => $snapToken]);
                } catch (\Exception $e) {
                    $existing->delete();
                    throw new \RuntimeException('Gagal memuat ulang pembayaran. Silakan coba lagi.');
                }
            }
            return ['transaction' => $existing, 'is_existing' => true];
        }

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
            ['id' => $course->id, 'price' => (int) $course->price, 'quantity' => 1, 'name' => substr($course->title, 0, 50)]
        ];

        try {
            $snapToken = $this->generateSnapToken($transaction, $itemDetails);
            $transaction->update(['snap_token' => $snapToken]);
        } catch (\Exception $e) {
            $transaction->delete();
            throw new \RuntimeException('Gagal memuat pembayaran: ' . $e->getMessage());
        }

        return ['transaction' => $transaction, 'is_existing' => false];
    }

    /**
     * Find existing pending transaction or create a new one for a bundle.
     *
     * @return array{transaction: Transaction, is_existing: bool}
     */
    public function findOrCreateBundleTransaction(User $user, Bundle $bundle): array
    {
        $existing = Transaction::where('user_id', $user->id)
            ->where('bundle_id', $bundle->id)
            ->where('status', 'pending')
            ->latest()
            ->first();

        if ($existing) {
            if (empty($existing->snap_token)) {
                $existing->delete();
                // Return a signal to redirect back so it recreates
                throw new \RuntimeException('REDIRECT_RECREATE');
            }
            return ['transaction' => $existing, 'is_existing' => true];
        }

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
                'name' => substr($course->title, 0, 50),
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
        } catch (\Exception $e) {
            $transaction->delete();
            throw new \RuntimeException('Gagal memuat pembayaran: ' . $e->getMessage());
        }

        return ['transaction' => $transaction, 'is_existing' => false];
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

        return Snap::getSnapToken($params);
    }

    /**
     * Apply promo code to a transaction with row locking to prevent race conditions.
     *
     * @return array Result data for JSON response
     * @throws \RuntimeException if validation fails
     */
    public function applyPromoCode(Transaction $transaction, string $promoCodeStr): array
    {
        return DB::transaction(function () use ($transaction, $promoCodeStr) {
            // Lock the promo code row to prevent concurrent usage beyond limit
            $promoCode = PromoCode::where('code', strtoupper($promoCodeStr))
                ->lockForUpdate()
                ->first();

            if (!$promoCode) {
                throw new \RuntimeException('Kode promo tidak ditemukan.');
            }

            $originalAmount = $transaction->original_amount ?? $transaction->amount;

            // Re-validate after locking (another user might have used it concurrently)
            $validationError = $promoCode->getValidationError($originalAmount, $transaction->id);
            if ($validationError) {
                throw new \RuntimeException($validationError);
            }

            $discountAmount = $promoCode->calculateDiscount($originalAmount);
            $finalAmount = max(0, $originalAmount - $discountAmount);

            $transaction->update([
                'promo_code_id' => $promoCode->id,
                'original_amount' => $originalAmount,
                'discount_amount' => $discountAmount,
                'amount' => $finalAmount,
            ]);

            // Regenerate Snap Token with new amount
            try {
                $itemName = $transaction->bundle_id
                    ? substr($transaction->bundle->title ?? 'Bundle', 0, 50)
                    : substr($transaction->course->title ?? 'Course', 0, 50);

                $newCode = Transaction::generateCode($transaction->bundle_id ? 'BDL' : 'TRX');
                
                if ($finalAmount > 0) {
                    $params = [
                        'transaction_details' => [
                            'order_id' => $newCode,
                            'gross_amount' => (int) $finalAmount,
                        ],
                        'customer_details' => [
                            'first_name' => auth()->user()->name,
                            'email' => auth()->user()->email,
                        ],
                        'item_details' => [
                            [
                                'id' => $transaction->bundle_id ?? $transaction->course_id,
                                'price' => (int) $finalAmount,
                                'quantity' => 1,
                                'name' => $itemName,
                            ]
                        ],
                    ];

                    $snapToken = Snap::getSnapToken($params);
                    $transaction->update([
                        'code' => $newCode,
                        'snap_token' => $snapToken,
                    ]);
                } else {
                    $transaction->update([
                        'code' => $newCode,
                        'snap_token' => null,
                    ]);
                }
            } catch (\Exception $e) {
                Log::error('Promo snap token regeneration failed: ' . $e->getMessage());
            }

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
     */
    public function removePromoCode(Transaction $transaction): array
    {
        $originalAmount = $transaction->original_amount ?? $transaction->amount;

        $transaction->update([
            'promo_code_id' => null,
            'discount_amount' => 0,
            'amount' => $originalAmount,
        ]);

        try {
            $itemName = $transaction->bundle_id
                ? substr($transaction->bundle->title ?? 'Bundle', 0, 50)
                : substr($transaction->course->title ?? 'Course', 0, 50);

            $newCode = Transaction::generateCode('TRX');
            $params = [
                'transaction_details' => [
                    'order_id' => $newCode,
                    'gross_amount' => (int) $originalAmount,
                ],
                'customer_details' => [
                    'first_name' => auth()->user()->name,
                    'email' => auth()->user()->email,
                ],
                'item_details' => [
                    [
                        'id' => $transaction->bundle_id ?? $transaction->course_id,
                        'price' => (int) $originalAmount,
                        'quantity' => 1,
                        'name' => $itemName,
                    ]
                ],
            ];

            $snapToken = Snap::getSnapToken($params);
            $transaction->update([
                'code' => $newCode,
                'snap_token' => $snapToken,
            ]);
        } catch (\Exception $e) {
            Log::error('Remove promo snap token regeneration failed: ' . $e->getMessage());
        }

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
