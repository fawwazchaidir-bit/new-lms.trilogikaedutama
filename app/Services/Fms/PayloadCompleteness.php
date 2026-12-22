<?php

namespace App\Services\Fms;

use App\Models\FmsOutbox;
use Illuminate\Support\Str;

/**
 * L-7: apakah payload beku sebuah baris 'sale' LENGKAP dan konsisten, sehingga boleh dikirim apa adanya. Fungsi murni (hanya
 * membaca atribut baris). Dipakai tindakan Lepas ke antrean: payload yang lengkap dikirim apa adanya (byte yang sama dengan yang
 * diperiksa), payload yang tidak lengkap hanya boleh dibangun ulang bila baris belum pernah dicoba.
 *
 * Penyebab dikembalikan sebagai kalimat tetap tanpa data pembeli (tidak ada nama, email, NPWP, atau isi payload).
 */
final class PayloadCompleteness
{
    /**
     * @param  bool  $checkHash  false untuk baris yang sudah dibersihkan retensi K-U2: payload_sha256 sengaja dipertahankan sebagai
     *                           bukti byte asal sehingga tidak lagi cocok dengan payload_json (bukan kerusakan); pemeriksaan lain tetap berjalan
     * @return list<string> kosong = lengkap
     */
    public static function problems(FmsOutbox $row, bool $checkHash = true): array
    {
        $json = (string) $row->payload_json;

        if ($json === '') {
            return ['payload kosong (tidak dapat disusun saat baris dibuat)'];
        }

        $payload = json_decode($json, true);

        if (! is_array($payload)) {
            return ['payload tidak terbaca sebagai JSON'];
        }

        $problems = [];

        if ($checkHash && ! hash_equals((string) $row->payload_sha256, hash('sha256', $json))) {
            $problems[] = 'payload_sha256 tidak cocok dengan isi payload';
        }

        if ((int) ($payload['lms_transaction_id'] ?? 0) !== (int) $row->transaction_id) {
            $problems[] = 'lms_transaction_id pada payload berbeda dari baris';
        }

        if (Str::limit((string) ($payload['order_id'] ?? ''), 100, '') !== (string) $row->order_id) {
            $problems[] = 'order_id pada payload berbeda dari baris';
        }

        $items = $payload['items'] ?? null;

        if (! is_array($items) || $items === []) {
            $problems[] = 'daftar item kosong';

            return $problems;
        }

        $missingCode = [];
        $missingPeriod = [];
        $negative = [];
        $sum = 0;

        foreach (array_values($items) as $index => $item) {
            $number = $index + 1;
            $item = is_array($item) ? $item : [];

            if (trim((string) ($item['product_code'] ?? '')) === '') {
                $missingCode[] = $number;
            }

            if (trim((string) ($item['access_start'] ?? '')) === '' || trim((string) ($item['access_end'] ?? '')) === '') {
                $missingPeriod[] = $number;
            }

            $net = $item['net_amount'] ?? null;

            if (! is_int($net) || $net < 0) {
                $negative[] = $number;
            } else {
                $sum += $net;
            }
        }

        if ($missingCode !== []) {
            $problems[] = 'kode produk belum diisi (item '.implode(', ', $missingCode).')';
        }
        if ($missingPeriod !== []) {
            $problems[] = 'periode akses belum lengkap (item '.implode(', ', $missingPeriod).')';
        }
        if ($negative !== []) {
            $problems[] = 'net_amount kosong atau negatif (item '.implode(', ', $negative).')';
        }

        if ($negative === [] && ($sum !== (int) ($payload['gross_amount'] ?? -1) || $sum !== (int) $row->gross_amount)) {
            $problems[] = 'jumlah net_amount berbeda dari gross_amount';
        }

        return $problems;
    }
}
