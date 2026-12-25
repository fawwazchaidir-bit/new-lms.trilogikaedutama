<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InhouseRequest;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Paket E (E8): ekspor CSV permintaan penawaran In-House. HANYA admin (rute di grup role:admin, dicek lagi di sini). Filter: rentang
 * tanggal (WIB), status hubungi, dan pencarian, sama dengan tabel admin. Dialirkan per potongan. Sel berawalan = + - @ (injeksi rumus
 * spreadsheet) diberi awalan apostrof (sama dengan ekspor transaksi E7). Berisi data pribadi: hanya untuk admin.
 */
class InhouseRequestExportController extends Controller
{
    private const HEADER = [
        'ID', 'Tanggal (WIB)', 'Program', 'Nama', 'Instansi', 'Jumlah peserta', 'WhatsApp (62...)', 'Email', 'Catatan',
        'Sudah dihubungi', 'Email ke sales', 'UTM source', 'UTM medium', 'UTM campaign', 'UTM content', 'UTM term',
    ];

    public function export(Request $request): StreamedResponse
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', 'in:all,new,contacted'],
            // Pencarian terlalu panjang DIPOTONG (bukan galat): kolom cari di admin dulu tidak dibatasi, jadi tautan ekspor dari pencarian
            // panjang gagal validasi (audit E8 MINOR).
            'q' => ['nullable', 'string'],
        ]);

        $query = InhouseRequest::query()->search(isset($data['q']) ? mb_substr(trim($data['q']), 0, InhouseRequest::SEARCH_MAX_LENGTH) : null)->createdBetweenDays($data['from'] ?? null, $data['to'] ?? null);

        match ($data['status'] ?? 'all') {
            'new' => $query->notContacted(),
            'contacted' => $query->contacted(),
            default => null,
        };

        $filename = 'permintaan-inhouse-'.now(InhouseRequest::TIMEZONE)->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8: Excel membaca huruf beraksen dengan benar
            fputcsv($out, self::HEADER);

            $query->orderBy('id')->chunkById(500, function ($rows) use ($out) {
                foreach ($rows as $row) {
                    fputcsv($out, $this->row($row));
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /** @return list<string|int> */
    private function row(InhouseRequest $row): array
    {
        $utm = (array) $row->attribution;
        $zone = InhouseRequest::TIMEZONE;

        return array_map(fn ($cell) => is_int($cell) ? $cell : TransactionExportController::safe((string) $cell), [
            (int) $row->id,
            $row->created_at?->copy()->timezone($zone)->format('Y-m-d H:i:s'),
            $row->course_title,
            $row->name,
            $row->organization,
            (int) $row->participants,
            // "62 812 3456 7890": teks (bukan angka, jadi Excel tidak mengubahnya ke notasi ilmiah) dan tidak diawali "+" (jadi tidak perlu
            // apostrof pelindung rumus). Nomor sudah dinormalkan menjadi digit saja, jadi aman dari injeksi rumus.
            ltrim(PhoneNumber::display($row->phone), '+'),
            $row->email,
            $row->notes,
            $row->contacted_at ? 'Ya, '.$row->contacted_at->copy()->timezone($zone)->format('Y-m-d H:i') : 'Belum',
            $row->sales_notified_at ? 'Diantrekan' : 'Belum terkirim',
            $utm['utm_source'] ?? '', $utm['utm_medium'] ?? '', $utm['utm_campaign'] ?? '', $utm['utm_content'] ?? '', $utm['utm_term'] ?? '',
        ]);
    }
}
