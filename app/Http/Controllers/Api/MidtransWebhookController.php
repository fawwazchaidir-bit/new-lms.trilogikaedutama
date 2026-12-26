<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Services\CheckoutService;
use App\Support\MidtransWebhookHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class MidtransWebhookController extends Controller
{
    public function handle(Request $request, CheckoutService $checkout)
    {
        $payload = $request->all();
        // Nilai yang bukan skalar (mis. larik dari pengirim iseng) dianggap kosong: tanda tangan gagal (403), bukan
        // 500 "Array to string conversion" sebelum tanda tangan sempat diperiksa.
        $scalar = fn ($value) => is_scalar($value) ? (string) $value : '';
        $orderId = $scalar($payload['order_id'] ?? '');
        $serverKey = (string) config('services.midtrans.server_key');

        // 1. Tanda tangan pada payload: bukti pengirim adalah Midtrans. SELALU yang pertama, untuk SEMUA order_id (juga
        // yang bukan milik LMS): pengirim palsu tidak boleh mendapat 200.
        $expected = hash('sha512', $orderId . $scalar($payload['status_code'] ?? '') . $scalar($payload['gross_amount'] ?? '') . $serverKey);
        if ($serverKey === '' || !hash_equals($expected, $scalar($payload['signature_key'] ?? ''))) {
            Log::warning('Midtrans webhook: signature mismatch', ['order_id' => $orderId, 'ip' => $request->ip()]);

            return response()->json(['message' => 'Invalid signature'], 403);
        }

        // 1b. L-17: akun Midtrans dipakai bersama website utama, jadi notifikasi yang BUKAN milik LMS (pesanan website
        // utama, "Test notification URL" berisi payment_notif_test_...) juga sampai ke sini. Dijawab 200 supaya Midtrans
        // tidak mengulangnya terus: nol kueri ke transaksi dan nol panggilan ke Midtrans, karena order itu bukan urusan LMS.
        // Kode LMS yang tidak ditemukan tetap 404 (di bawah): itu yang memang perlu diperhatikan.
        if (! Transaction::isLmsCode($orderId)) {
            $this->logIgnored($orderId);

            return response()->json(['message' => 'Ignored: not an LMS order']);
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

        // 1c. L-17 (indikator di halaman Pembayaran): sampai di sini berarti tanda tangan benar DAN transaksi LMS ditemukan,
        // yaitu Midtrans memang menjangkau LMS. Dicatat SEBELUM menanyakan status ke Midtrans, jadi 503 (cek status gagal)
        // tetap terhitung. Tidak pernah melempar dan tidak menyentuh kode uang: kegagalan menyimpan penanda tidak
        // boleh menggagalkan pelunasan.
        MidtransWebhookHealth::markReceived();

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

    /**
     * Satu baris info per order_id per jam (penahan Cache::add, kunci memakai hash karena order_id tanpa batas panjang).
     * Tanpa data pribadi: order_id website utama bisa memuat data, jadi yang dicatat hanya awalan 12 karakter yang
     * disanitasi, panjang, dan 12 heks pertama SHA-256 (ops mencocokkannya ke dasbor Midtrans dengan sha256sum).
     * Tidak mencatat IP maupun isi payload. Cache gagal tidak boleh mengubah jawaban: tetap 200.
     */
    private function logIgnored(string $orderId): void
    {
        try {
            $hash = hash('sha256', $orderId);

            if (Cache::add('midtrans:diabaikan:' . $hash, 1, 3600)) {
                Log::info('Midtrans webhook: bukan pesanan LMS, diabaikan', [
                    'awalan' => substr((string) preg_replace('/[^A-Za-z0-9_-]/', '?', $orderId), 0, 12),
                    'panjang' => strlen($orderId),
                    'ref' => substr($hash, 0, 12),
                ]);
            }
        } catch (\Throwable) {
            // Cache tidak tersedia: lewati log, jawaban tetap 200.
        }
    }
}
