<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Midtrans\Config;
use Midtrans\Snap;

class CheckoutController extends Controller
{
    public function __construct()
    {
        // Configure Midtrans
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = config('services.midtrans.is_production');
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    /**
     * Show checkout page with Midtrans Snap popup
     */
    /**
     * Show checkout page with Midtrans Snap popup
     */
    public function show(Course $course)
    {
        $user = auth()->user();

        // Check if already enrolled
        $enrolled = Enrollment::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->exists();

        if ($enrolled) {
            return redirect()->route('classroom.show', $course->slug);
        }

        // Check if free course
        if ($course->price <= 0) {
            // Auto enroll for free courses
            $enrollment = Enrollment::create([
                'user_id' => $user->id,
                'course_id' => $course->id,
                'status' => 'active',
            ]);

            // Notify student
            try {
                $user->notify(new \App\Notifications\NewEnrollmentNotification($enrollment));
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Failed to send enrollment notification: ' . $e->getMessage());
            }

            // Notify instructor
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

        // Check for existing pending transaction
        $existingTransaction = Transaction::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->where('status', 'pending')
            ->latest()
            ->first();

        if ($existingTransaction) {
             return redirect()->route('payment.show', $existingTransaction->code);
        }

        // Create pending transaction
        $transactionCode = 'TRX-' . time() . '-' . rand(100, 999);
        $transaction = Transaction::create([
            'user_id' => $user->id,
            'course_id' => $course->id,
            'code' => $transactionCode,
            'amount' => $course->price,
            'status' => 'pending',
        ]);

        // Create Midtrans Snap Token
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
            return back()->with('error', 'Gagal memuat pembayaran: ' . $e->getMessage());
        }

        return redirect()->route('payment.show', $transaction->code);
    }

    /**
     * Handle payment success callback (client-side)
     * Also verifies with Midtrans API and creates enrollment if webhook hasn't arrived yet
     */
    public function success(Request $request, Transaction $transaction)
    {
        // If already paid (webhook processed first), return success view
        if ($transaction->status === 'paid') {
            return view('checkout.success', compact('transaction'));
        }

        // Verify transaction status with Midtrans API directly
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

                // Check if payment is successful
                $isSuccess = false;
                if ($transactionStatus == 'capture' && $fraudStatus == 'accept') {
                    $isSuccess = true;
                } elseif ($transactionStatus == 'settlement') {
                    $isSuccess = true;
                }

                if ($isSuccess) {
                    // Update transaction
                    $transaction->update([
                        'status' => 'paid',
                        'payment_type' => $data['payment_type'] ?? null,
                        'raw_response' => $data,
                    ]);

                    // Create enrollment if not exists
                    $enrollment = \App\Models\Enrollment::firstOrCreate(
                        [
                            'user_id' => $transaction->user_id,
                            'course_id' => $transaction->course_id,
                        ],
                        [
                            'status' => 'active',
                        ]
                    );

                    // Send Invoice Email
                    try {
                        $transaction->user->notify(new \App\Notifications\PaymentInvoiceNotification($transaction));
                    } catch (\Exception $e) {
                        \Illuminate\Support\Facades\Log::error('Failed to send invoice notification: ' . $e->getMessage());
                    }

                    // Send Enrollment Notification
                    try {
                        $transaction->user->notify(new \App\Notifications\NewEnrollmentNotification($enrollment));
                    } catch (\Exception $e) {
                        \Illuminate\Support\Facades\Log::error('Failed to send enrollment notification: ' . $e->getMessage());
                    }

                    // Notify Instructor about new enrollment
                    try {
                        $course = $transaction->course;
                        if ($course->instructor) {
                            $course->instructor->notify(new \App\Notifications\InstructorNewEnrollmentNotification($transaction->user, $course));
                        }
                    } catch (\Exception $e) {
                        \Illuminate\Support\Facades\Log::error('Failed to send instructor enrollment notification: ' . $e->getMessage());
                    }

                    // Notify Admins about payment received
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

        // If verification fails or still pending, redirect to dashboard with info
        session()->flash('info', 'Menunggu konfirmasi pembayaran. Silakan cek status di dashboard beberapa saat lagi.');
        return redirect()->route('dashboard');
    }
}
