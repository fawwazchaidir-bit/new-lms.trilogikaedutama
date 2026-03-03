<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Notification;

class MidtransWebhookController extends Controller
{
    public function __construct()
    {
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = config('services.midtrans.is_production');
    }

    public function handle(Request $request)
    {
        try {
            $notification = new Notification();

            // ── Signature Verification (SHA-512) ──────────────────────
            $serverKey = config('services.midtrans.server_key');
            $expectedSignature = hash(
                'sha512',
                $notification->order_id
                    . $notification->status_code
                    . $notification->gross_amount
                    . $serverKey
            );

            if (!hash_equals($expectedSignature, $notification->signature_key ?? '')) {
                Log::warning('Midtrans webhook signature mismatch', [
                    'order_id'  => $notification->order_id,
                    'ip'        => $request->ip(),
                    'payload'   => $request->all(),
                ]);

                return response()->json(['message' => 'Invalid signature'], 403);
            }
            // ──────────────────────────────────────────────────────────

            $orderId = $notification->order_id;
            $transactionStatus = $notification->transaction_status;
            $fraudStatus = $notification->fraud_status ?? 'accept';
            $paymentType = $notification->payment_type;

            $transaction = Transaction::where('code', $orderId)->first();

            if (!$transaction) {
                return response()->json(['message' => 'Transaction not found'], 404);
            }

            // Update raw response for debugging
            $transaction->update([
                'raw_response' => $request->all(),
                'payment_type' => $paymentType,
            ]);

            // Handle different statuses
            if ($transactionStatus == 'capture') {
                if ($fraudStatus == 'accept') {
                    $this->markAsPaid($transaction);
                }
            } elseif ($transactionStatus == 'settlement') {
                $this->markAsPaid($transaction);
            } elseif (in_array($transactionStatus, ['cancel', 'deny', 'expire'])) {
                $transaction->update(['status' => 'failed']);
            } elseif ($transactionStatus == 'pending') {
                $transaction->update(['status' => 'pending']);
            }

            return response()->json(['message' => 'OK']);

        } catch (\Exception $e) {
            Log::error('Midtrans webhook error', ['error' => $e->getMessage()]);
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    protected function markAsPaid(Transaction $transaction)
    {
        $transaction->update(['status' => 'paid']);

        // Create enrollment if not exists
        Enrollment::firstOrCreate(
            [
                'user_id' => $transaction->user_id,
                'course_id' => $transaction->course_id,
            ],
            [
                'status' => 'active',
            ]
        );
    }
}
