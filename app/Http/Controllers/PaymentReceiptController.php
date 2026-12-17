<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Services\ReceiptPdfGenerator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Throwable;

/**
 * Paket E (E7): unduh "Bukti Pembayaran" (PDF). Hanya pemilik transaksi atau admin (kebijakan `view`), hanya transaksi LUNAS
 * dengan nominal > 0 dan tidak sedang perlu tinjauan (uangnya belum tentu sah, jadi bukti tidak diterbitkan). Bukan invoice.
 */
class PaymentReceiptController extends Controller
{
    public function download(Transaction $transaction, ReceiptPdfGenerator $generator)
    {
        Gate::authorize('view', $transaction);

        abort_unless(
            $transaction->isPaid() && (int) round((float) $transaction->amount) > 0 && $transaction->needs_review_at === null,
            404
        );

        try {
            $pdf = $generator->render($transaction);
        } catch (Throwable $e) {
            // Pesan Html2Pdf kadang memuat potongan HTML (nama pembeli): hanya kelas galat dan awal pesan yang dicatat.
            Log::error('PDF bukti pembayaran gagal dibuat', [
                'code' => $transaction->code,
                'exception' => $e::class,
                'message' => mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 160),
            ]);
            abort(500, 'Bukti pembayaran belum dapat dibuat. Coba lagi beberapa saat lagi.');
        }

        $name = 'bukti-pembayaran-'.preg_replace('/[^A-Za-z0-9._-]+/', '_', $transaction->code).'.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name),
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
