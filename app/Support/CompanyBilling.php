<?php

namespace App\Support;

use App\Models\Transaction;

/**
 * Paket E (E7): data perusahaan untuk permintaan invoice resmi. Satu tempat untuk aturan validasi, normalisasi NPWP, dan
 * penulisan ke transaksi, dipakai layar 1 (checkout tamu), layar 3 (pembayaran), email finance, PDF, dan ekspor CSV.
 *
 * LMS TIDAK menerbitkan invoice atau nomor invoice: data ini hanya diteruskan ke tim finance (sistem finance adalah satu-satunya
 * penerbit invoice resmi).
 */
final class CompanyBilling
{
    public const FIELDS = ['company_name', 'company_npwp', 'company_address', 'billing_email'];

    /**
     * Permintaan invoice hanya ditawarkan bila ada alamat tim finance yang sah (FINANCE_EMAIL): tanpa itu email tidak
     * pernah terkirim, jadi bagian "Dibayar oleh perusahaan" disembunyikan (audit E7-1) dan isian yang tetap terkirim
     * (mis. dari halaman lama yang masih terbuka) tidak disimpan sebagai permintaan invoice.
     */
    public static function available(): bool
    {
        return app(\App\Services\FinanceInvoiceMailer::class)->recipient() !== null;
    }

    /**
     * Aturan validasi. Bila $requested = true: nama, NPWP, dan alamat wajib; email penagihan opsional (bawaan: email pembeli).
     * Bila false, isian perusahaan diabaikan sama sekali.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(bool $requested, string $prefix = ''): array
    {
        if (! $requested) {
            return [];
        }

        return [
            $prefix.'company_name' => ['required', 'string', 'min:3', 'max:160'],
            $prefix.'company_npwp' => ['required', 'string', 'max:40', function (string $attribute, mixed $value, \Closure $fail) {
                if (self::normalizeNpwp(is_string($value) ? $value : null) === null) {
                    $fail('NPWP harus 15 atau 16 digit angka (boleh memakai titik dan strip).');
                }
            }],
            $prefix.'company_address' => ['required', 'string', 'min:10', 'max:500'],
            $prefix.'billing_email' => ['nullable', 'string', 'email:rfc', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(string $prefix = ''): array
    {
        return [
            $prefix.'company_name.required' => 'Nama perusahaan wajib diisi.',
            $prefix.'company_name.min' => 'Nama perusahaan minimal 3 karakter.',
            $prefix.'company_npwp.required' => 'NPWP wajib diisi.',
            $prefix.'company_address.required' => 'Alamat perusahaan wajib diisi.',
            $prefix.'company_address.min' => 'Alamat perusahaan minimal 10 karakter.',
            $prefix.'billing_email.email' => 'Format email penagihan belum benar.',
        ];
    }

    /** NPWP hanya angka: 15 digit (lama) atau 16 digit (NIK/NPWP baru). Titik, strip, dan spasi dibuang. Null bila bukan 15/16 digit. */
    public static function normalizeNpwp(?string $input): ?string
    {
        $digits = preg_replace('/[\s.\-]/', '', (string) $input);

        return is_string($digits) && preg_match('/^\d{15}$|^\d{16}$/', $digits) === 1 ? $digits : null;
    }

    /** Tampilan NPWP: 15 digit "99.999.999.9-999.999", 16 digit dikelompokkan 4-4-4-4. */
    public static function formatNpwp(?string $npwp): string
    {
        $digits = (string) $npwp;

        if (preg_match('/^(\d{2})(\d{3})(\d{3})(\d)(\d{3})(\d{3})$/', $digits, $m) === 1) {
            return "{$m[1]}.{$m[2]}.{$m[3]}.{$m[4]}-{$m[5]}.{$m[6]}";
        }

        return strlen($digits) === 16 ? implode(' ', str_split($digits, 4)) : $digits;
    }

    /** Teks satu baris tanpa karakter kontrol dan spasi berlebih (nama dan alamat dari formulir). */
    public static function cleanText(mixed $value): string
    {
        $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $value);

        return trim((string) preg_replace('/\s+/u', ' ', (string) $text));
    }

    /**
     * Kolom transaksi dari isian formulir. Tidak dicentang = semua data perusahaan DIKOSONGKAN (pembeli yang membatalkan
     * permintaan tidak meninggalkan NPWP di transaksi).
     *
     * @return array<string, mixed>
     */
    public static function attributes(bool $requested, array $data): array
    {
        if (! $requested) {
            return ['invoice_requested' => false, 'company_name' => null, 'company_npwp' => null, 'company_address' => null, 'billing_email' => null];
        }

        $email = mb_strtolower(trim((string) ($data['billing_email'] ?? '')));

        return [
            'invoice_requested' => true,
            'company_name' => self::cleanText($data['company_name'] ?? ''),
            'company_npwp' => self::normalizeNpwp($data['company_npwp'] ?? null),
            'company_address' => self::cleanText($data['company_address'] ?? ''),
            'billing_email' => $email !== '' ? $email : null,
        ];
    }

    /** Email tujuan penagihan: email penagihan bila diisi, kalau tidak email pembeli. */
    public static function billingEmail(Transaction $transaction): string
    {
        return (string) ($transaction->billing_email ?: $transaction->user?->email);
    }
}
