<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Notifications\PaymentInvoiceNotification;
use App\Support\CompanyBilling;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Paket E (E7 butir 5): ekspor CSV transaksi untuk finance. HANYA admin (rute di grup role:admin, dicek lagi di sini). Filter:
 * rentang tanggal dibuat (menurut WIB, awal hari sampai akhir hari) dan status. Dialirkan per potongan (tidak memuat semua baris ke
 * memori). Sel berawalan = + - @ (injeksi rumus spreadsheet) diberi awalan apostrof. Berisi data pribadi dan NPWP: hanya untuk admin.
 */
class TransactionExportController extends Controller
{
    private const TIMEZONE = 'Asia/Jakarta';

    private const HEADER = [
        'Kode transaksi', 'Tanggal dibuat (WIB)', 'Nama', 'Email', 'Perusahaan', 'NPWP', 'Nominal (Rp)', 'Promo', 'Metode', 'Status',
        'Status finance', 'UTM source', 'UTM medium', 'UTM campaign', 'UTM content', 'UTM term',
    ];

    public function export(Request $request): StreamedResponse
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', 'in:pending,paid,success,expired,failed,cancelled,needs_review'],
        ]);

        $query = Transaction::query()->with(['user:id,name,email', 'promoCode:id,code']);

        if (! empty($data['from'])) {
            $query->where('created_at', '>=', Carbon::parse($data['from'], self::TIMEZONE)->startOfDay()->utc());
        }
        if (! empty($data['to'])) {
            $query->where('created_at', '<=', Carbon::parse($data['to'], self::TIMEZONE)->endOfDay()->utc());
        }
        if (($data['status'] ?? '') === 'needs_review') {
            $query->needsReview();
        } elseif (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }

        $filename = 'transaksi-'.now(self::TIMEZONE)->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8: Excel membaca huruf beraksen dengan benar
            fputcsv($out, self::HEADER);

            $query->orderBy('id')->chunkById(500, function ($rows) use ($out) {
                foreach ($rows as $transaction) {
                    fputcsv($out, $this->row($transaction));
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /** @return list<string|int> */
    private function row(Transaction $transaction): array
    {
        $utm = (array) $transaction->attribution;

        return array_map(fn ($cell) => is_int($cell) ? $cell : self::safe((string) $cell), [
            $transaction->code,
            $transaction->created_at?->copy()->timezone(self::TIMEZONE)->format('Y-m-d H:i:s'),
            $transaction->user?->name,
            $transaction->user?->email,
            $transaction->invoice_requested ? $transaction->company_name : '',
            $transaction->invoice_requested && $transaction->company_npwp ? CompanyBilling::formatNpwp($transaction->company_npwp) : '',
            (int) round((float) $transaction->amount),
            $transaction->promoCode?->code,
            $transaction->payment_type ? PaymentInvoiceNotification::labelFor($transaction->payment_type) : '',
            $transaction->needs_review_at ? $transaction->status.' (perlu tinjauan)' : $transaction->status,
            // Sampai integrasi sistem finance (E14): hanya penanda email permintaan invoice.
            $transaction->invoice_requested ? ($transaction->finance_emailed_at ? 'Email invoice terkirim ke finance' : 'Diminta, email belum terkirim') : '',
            $utm['utm_source'] ?? '', $utm['utm_medium'] ?? '', $utm['utm_campaign'] ?? '', $utm['utm_content'] ?? '', $utm['utm_term'] ?? '',
        ]);
    }

    /** Sel yang diawali = + - @ (atau tab/CR) dibaca spreadsheet sebagai rumus: diberi awalan apostrof. */
    public static function safe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
