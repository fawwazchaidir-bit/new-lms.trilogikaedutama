<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\Transaction;
use Illuminate\Http\Request;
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
