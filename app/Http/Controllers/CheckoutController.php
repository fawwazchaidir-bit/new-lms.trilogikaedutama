<?php

namespace App\Http\Controllers;

use App\Models\Bundle;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\PromoCode;
use App\Models\PromoCodeUsage;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Midtrans\Config;
use Midtrans\Snap;

class CheckoutController extends Controller
{
    public function __construct()
    {
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = config('services.midtrans.is_production');
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    /**
     * Show checkout page for a single course
     */
    public function show(Course $course)
    {
        $user = auth()->user();

        $enrolled = Enrollment::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->exists();

        if ($enrolled) {
            return redirect()->route('classroom.show', $course->slug);
        }

        if ($course->price <= 0) {
            $enrollment = Enrollment::create([
                'user_id' => $user->id,
                'course_id' => $course->id,
                'status' => 'active',
            ]);

            try {
                $user->notify(new \App\Notifications\NewEnrollmentNotification($enrollment));
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Failed to send enrollment notification: ' . $e->getMessage());
            }

            try {
                if ($course->instructor) {
                    $course->instructor->notify(new \App\Notifications\InstructorNewEnrollmentNotification($user, $course));
                }
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Failed to send instructor notification: ' . $e->getMessage());
            }

            session()->flash('success', 'Selamat! Anda berhasil bergabung ke course gratis ini.');
            return redirect()->route('classroom.show', $course->slug);
        }

        $existingTransaction = Transaction::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->whereNull('bundle_id')
            ->where('status', 'pending')
            ->latest()
            ->first();

        if ($existingTransaction) {
            // If existing transaction exists but has no token, try to regenerate it 
            if (empty($existingTransaction->snap_token)) {
                $transactionCode = $existingTransaction->code;
                $params = [
                    'transaction_details' => [
                        'order_id' => $transactionCode,
                        'gross_amount' => (int) $existingTransaction->amount,
                    ],
                    'customer_details' => [
                        'first_name' => $user->name,
                        'email' => $user->email,
                    ],
                    'item_details' => [
                        [
                            'id' => $course->id,
                            'price' => (int) $existingTransaction->amount,
                            'quantity' => 1,
                            'name' => substr($course->title, 0, 50),
                        ]
                    ],
                ];

                try {
                    $snapToken = Snap::getSnapToken($params);
                    $existingTransaction->update(['snap_token' => $snapToken]);
                } catch (\Exception $e) {
                    // Start fresh if regeneration fails
                    $existingTransaction->delete();
                    return back()->with('error', 'Gagal memuat ulang pembayaran. Silakan coba lagi.');
                }
            }
             return redirect()->route('payment.show', $existingTransaction->code);
        }

        $transactionCode = 'TRX-' . time() . '-' . rand(100, 999);
        $transaction = Transaction::create([
            'user_id' => $user->id,
            'course_id' => $course->id,
            'code' => $transactionCode,
            'original_amount' => $course->price,
            'amount' => $course->price,
            'discount_amount' => 0,
            'status' => 'pending',
        ]);

        $params = [
            'transaction_details' => [
                'order_id' => $transactionCode,
                'gross_amount' => (int) $course->price,
            ],
            'customer_details' => [
                'first_name' => $user->name,
                'email' => $user->email,
            ],
            'item_details' => [
                [
                    'id' => $course->id,
                    'price' => (int) $course->price,
                    'quantity' => 1,
                    'name' => substr($course->title, 0, 50),
                ]
            ],
        ];

        try {
            $snapToken = Snap::getSnapToken($params);
            $transaction->update(['snap_token' => $snapToken]);
        } catch (\Exception $e) {
            $transaction->delete(); // Delete failed transaction
            return back()->with('error', 'Gagal memuat pembayaran: ' . $e->getMessage());
        }

        return redirect()->route('payment.show', $transaction->code);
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
            ->count();

        if ($enrolledCount === count($bundleCourseIds)) {
            session()->flash('info', 'Anda sudah terdaftar di semua kursus dalam bundle ini.');
            return redirect()->route('courses.index');
        }

        $existingTransaction = Transaction::where('user_id', $user->id)
            ->where('bundle_id', $bundle->id)
            ->where('status', 'pending')
            ->latest()
            ->first();

        if ($existingTransaction) {
             if (empty($existingTransaction->snap_token)) {
                 // Regenerate token logic for bundle... roughly same as new creation
                 // Ideally extract this to a method but inline is safer for now to avoid breaking scope
                 $existingTransaction->delete(); // Simpler to just delete and recreate for bundles to ensure item details are correct
                 return redirect()->route('checkout.bundle', $bundle->slug);
             }
            return redirect()->route('payment.show', $existingTransaction->code);
        }

        $transactionCode = 'BDL-' . time() . '-' . rand(100, 999);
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

        $itemTotal = collect($itemDetails)->sum('price');
        if ($itemTotal != (int)$bundle->price) {
            $itemDetails[0]['price'] += ((int)$bundle->price - $itemTotal);
        }

        $params = [
            'transaction_details' => [
                'order_id' => $transactionCode,
                'gross_amount' => (int) $bundle->price,
            ],
            'customer_details' => [
                'first_name' => $user->name,
                'email' => $user->email,
            ],
            'item_details' => $itemDetails,
        ];

        try {
            $snapToken = Snap::getSnapToken($params);
            $transaction->update(['snap_token' => $snapToken]);
        } catch (\Exception $e) {
            $transaction->delete(); // Delete failed transaction
            return back()->with('error', 'Gagal memuat pembayaran: ' . $e->getMessage());
        }

        return redirect()->route('payment.show', $transaction->code);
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

        $promoCode = PromoCode::where('code', strtoupper($request->code))->first();

        if (!$promoCode) {
            return response()->json(['success' => false, 'message' => 'Kode promo tidak ditemukan.']);
        }

        $originalAmount = $transaction->original_amount ?? $transaction->amount;
        $validationError = $promoCode->getValidationError($originalAmount);
        if ($validationError) {
            return response()->json(['success' => false, 'message' => $validationError]);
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

            $newCode = $transaction->code . '-P' . time();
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
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Promo snap token regeneration failed: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Kode promo berhasil diterapkan!',
            'discount_label' => $promoCode->discount_label,
            'discount_amount' => $discountAmount,
            'final_amount' => $finalAmount,
            'formatted_discount' => 'Rp ' . number_format($discountAmount, 0, ',', '.'),
            'formatted_final' => 'Rp ' . number_format($finalAmount, 0, ',', '.'),
            'new_transaction_code' => $transaction->code,
        ]);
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

            $newCode = 'TRX-' . time() . '-' . rand(100, 999);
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
            \Illuminate\Support\Facades\Log::error('Remove promo snap token regeneration failed: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Kode promo berhasil dihapus.',
            'original_amount' => $originalAmount,
            'formatted_amount' => 'Rp ' . number_format($originalAmount, 0, ',', '.'),
            'new_transaction_code' => $transaction->code,
        ]);
    }

    /**
     * Handle payment success callback (client-side)
     */
    public function success(Request $request, Transaction $transaction)
    {
        if ($transaction->status === 'paid') {
            return view('checkout.success', compact('transaction'));
        }

        try {
            $serverKey = config('services.midtrans.server_key');
            $apiUrl = config('services.midtrans.is_production')
                ? 'https://api.midtrans.com/v2/' . $transaction->code . '/status'
                : 'https://api.sandbox.midtrans.com/v2/' . $transaction->code . '/status';

            $response = \Illuminate\Support\Facades\Http::withBasicAuth($serverKey, '')
                ->get($apiUrl);

            if ($response->successful()) {
                $data = $response->json();
                $transactionStatus = $data['transaction_status'] ?? null;
                $fraudStatus = $data['fraud_status'] ?? 'accept';

                $isSuccess = false;
                if ($transactionStatus == 'capture' && $fraudStatus == 'accept') {
                    $isSuccess = true;
                } elseif ($transactionStatus == 'settlement') {
                    $isSuccess = true;
                }

                if ($isSuccess) {
                    $transaction->update([
                        'status' => 'paid',
                        'payment_type' => $data['payment_type'] ?? null,
                        'raw_response' => $data,
                    ]);

                    // Record promo code usage
                    if ($transaction->promo_code_id) {
                        PromoCodeUsage::create([
                            'user_id' => $transaction->user_id,
                            'promo_code_id' => $transaction->promo_code_id,
                            'transaction_id' => $transaction->id,
                            'discount_amount' => $transaction->discount_amount,
                            'used_at' => now(),
                        ]);
                        $transaction->promoCode->incrementUsage();
                    }

                    // Handle enrollment: bundle or single course
                    if ($transaction->bundle_id) {
                        $bundle = $transaction->bundle;
                        if ($bundle) {
                            foreach ($bundle->courses as $course) {
                                $enrollment = Enrollment::firstOrCreate(
                                    [
                                        'user_id' => $transaction->user_id,
                                        'course_id' => $course->id,
                                    ],
                                    ['status' => 'active']
                                );

                                try {
                                    $transaction->user->notify(new \App\Notifications\NewEnrollmentNotification($enrollment));
                                } catch (\Exception $e) {
                                    \Illuminate\Support\Facades\Log::error('Bundle enrollment notification failed: ' . $e->getMessage());
                                }
                            }
                        }
                    } else {
                        $enrollment = Enrollment::firstOrCreate(
                            [
                                'user_id' => $transaction->user_id,
                                'course_id' => $transaction->course_id,
                            ],
                            ['status' => 'active']
                        );

                        try {
                            $transaction->user->notify(new \App\Notifications\NewEnrollmentNotification($enrollment));
                        } catch (\Exception $e) {
                            \Illuminate\Support\Facades\Log::error('Failed to send enrollment notification: ' . $e->getMessage());
                        }

                        try {
                            $course = $transaction->course;
                            if ($course->instructor) {
                                $course->instructor->notify(new \App\Notifications\InstructorNewEnrollmentNotification($transaction->user, $course));
                            }
                        } catch (\Exception $e) {
                            \Illuminate\Support\Facades\Log::error('Failed to send instructor enrollment notification: ' . $e->getMessage());
                        }
                    }

                    // Send Invoice
                    try {
                        $transaction->user->notify(new \App\Notifications\PaymentInvoiceNotification($transaction));
                    } catch (\Exception $e) {
                        \Illuminate\Support\Facades\Log::error('Failed to send invoice notification: ' . $e->getMessage());
                    }

                    // Notify Admins
                    try {
                        $admins = \App\Models\User::role('admin')->get();
                        foreach ($admins as $admin) {
                            $admin->notify(new \App\Notifications\AdminPaymentReceivedNotification($transaction));
                        }
                    } catch (\Exception $e) {
                        \Illuminate\Support\Facades\Log::error('Failed to send admin payment notification: ' . $e->getMessage());
                    }

                    return view('checkout.success', compact('transaction'));
                }
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Midtrans verification failed: ' . $e->getMessage());
        }

        session()->flash('info', 'Menunggu konfirmasi pembayaran. Silakan cek status di dashboard beberapa saat lagi.');
        return redirect()->route('dashboard');
    }
}
