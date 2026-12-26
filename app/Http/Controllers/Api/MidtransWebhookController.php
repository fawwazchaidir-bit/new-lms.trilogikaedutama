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
     * Awalan order_id yang BOLEH ditulis di log karena dikenal bukan data pribadi: pesanan uji "Test notification URL" Midtrans
     * dan bentuk contoh website utama. Yang dicatat adalah KONSTANTA ini (bukan karakter dari order_id): awalan sembarang
     * 12 karakter dari order_id website utama bisa memuat nama atau nomor, dan format order_id mereka tidak kita ketahui.
     */
    private const AWALAN_DIKENAL = ['payment_notif_test_', 'ORD-'];

    /**
     * Satu baris per order_id per jam (penahan Cache::add, kunci memakai hash karena order_id tanpa batas panjang).
     *
     * Bukan kode LMS biasa (pesanan website utama, Test notification URL): level info.
     * "Mirip kode LMS" (berawalan trx- atau bdl- dalam huruf besar-kecil apa pun, tetapi bukan pola kode LMS: huruf kecil,
     * lebih dari 50 karakter): level WARNING. Midtrans mengirim order_id persis seperti dibuat (generateCode selalu huruf besar)
     * sehingga ini nyaris tidak pernah terjadi, tetapi bila bentuk kode LMS yang tak terduga lolos dari pola, jawaban 200
     * menghentikan pengulangan Midtrans dan baris ini satu-satunya jaring deteksi: ia tidak boleh hilang di balik LOG_LEVEL=warning.
     * Penahannya terpisah dari penahan info supaya kedua kelas tidak saling menutupi.
     *
     * Tanpa data pribadi: yang dicatat hanya awalan dari daftar putih (atau TRX-/BDL- untuk yang mirip kode LMS), panjang, dan
     * 12 heks pertama SHA-256 (ops mencocokkannya ke dasbor Midtrans dengan sha256sum). Tidak mencatat IP maupun isi payload.
     * Cache gagal tidak boleh mengubah jawaban: tetap 200.
     */
    private function logIgnored(string $orderId): void
    {
        try {
            $hash = hash('sha256', $orderId);
            $mirip = preg_match('/^(?:trx|bdl)-/i', $orderId) === 1;

            if (! Cache::add(($mirip ? 'midtrans:mirip-lms:' : 'midtrans:diabaikan:') . $hash, 1, 3600)) {
                return;
            }

            $context = [
                'awalan' => $mirip ? strtoupper(substr($orderId, 0, 4)) : $this->awalanDikenal($orderId),
                'panjang' => strlen($orderId),
                'ref' => substr($hash, 0, 12),
            ];

            if ($mirip) {
                Log::warning('Midtrans webhook: order_id mirip kode LMS tetapi bentuknya tidak dikenal, diabaikan', $context);
            } else {
                Log::info('Midtrans webhook: bukan pesanan LMS, diabaikan', $context);
            }
        } catch (\Throwable) {
            // Cache tidak tersedia: lewati log, jawaban tetap 200.
        }
    }

    /** Awalan dari daftar putih yang dipakai $orderId, atau "-" (tidak dikenal: tidak ada satu karakter pun yang dicatat). */
    private function awalanDikenal(string $orderId): string
    {
        foreach (self::AWALAN_DIKENAL as $awalan) {
            if (str_starts_with($orderId, $awalan)) {
                return $awalan;
            }
        }

        return '-';
    }
}
