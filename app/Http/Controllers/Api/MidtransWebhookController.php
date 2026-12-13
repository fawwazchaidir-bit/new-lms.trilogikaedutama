<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Services\CheckoutService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MidtransWebhookController extends Controller
{
    public function handle(Request $request, CheckoutService $checkout)
    {
        $payload = $request->all();
        $orderId = (string) ($payload['order_id'] ?? '');
        $serverKey = (string) config('services.midtrans.server_key');

        // 1. Tanda tangan pada payload: bukti pengirim adalah Midtrans.
        $expected = hash('sha512', $orderId . ($payload['status_code'] ?? '') . ($payload['gross_amount'] ?? '') . $serverKey);
        if ($serverKey === '' || !hash_equals($expected, (string) ($payload['signature_key'] ?? ''))) {
            Log::warning('Midtrans webhook: signature mismatch', ['order_id' => $orderId, 'ip' => $request->ip()]);

            return response()->json(['message' => 'Invalid signature'], 403);
        }

        $transaction = Transaction::where('code', $orderId)->first();

        // Token Snap lama dibayar setelah kode transaksi diganti (pasang/lepas promo): kode itu tidak lagi ada di
        // transactions.code tetapi tercatat di transaction_codes. Kode aktif tetap lewat jalur normal di atas.
        if (!$transaction) {
            $transaction = TransactionCode::where('code', $orderId)->first()?->transaction;
        }

        if (!$transaction) {
            Log::warning('Midtrans webhook: transaksi tidak ditemukan', ['order_id' => $orderId]);

            return response()->json(['message' => 'Transaction not found'], 404);
        }

        try {
            // 2. Status otoritatif diambil dari API Midtrans, bukan dari body request.
            $gateway = $checkout->fetchMidtransStatus($orderId);
            if ($gateway === null) {
                return response()->json(['message' => 'Status check failed'], 503); // Midtrans akan mengulang
            }

            // order_id yang dipakai applyGatewayStatus untuk memilih kode mana yang dibayar: selalu yang MASUK
            // (status di atas ditanyakan untuk order itu), bukan yang kebetulan tertulis di isi respons.
            $gateway['order_id'] = $orderId;

            return response()->json(['message' => 'OK', 'result' => $checkout->applyGatewayStatus($transaction, $gateway)]);
        } catch (\Throwable $e) {
            Log::error('Midtrans webhook error', ['order_id' => $orderId, 'error' => $e->getMessage()]);

            return response()->json(['message' => 'Internal error'], 500); // tanpa pesan exception
        }
    }
}
