<?php

namespace App\Support;

use App\Models\Transaction;
use Illuminate\Support\Carbon;

/**
 * Paket E (E16): membaca data Virtual Account dari jawaban API status Midtrans (tanpa Core API) untuk layar "Menunggu
 * pembayaran". Bentuk jawaban Midtrans:
 *  - bank_transfer: `va_numbers: [{bank, va_number}]` (BCA, BNI, BRI, CIMB, BSI, ...) atau `permata_va_number` (Permata);
 *  - echannel (Mandiri): `bill_key` + `biller_code`;
 *  - `gross_amount` ("299000.00"), `expiry_time` ("2026-12-18 10:00:00", waktu WIB), `transaction_status`.
 * Metode lain (QRIS, kartu, e-wallet, gerai) bukan urusan layar ini: Snap menanganinya.
 */
final class VirtualAccountInfo
{
    /**
     * Keadaan menurut Midtrans: paid | waiting | ended | other (refund, chargeback, atau status tak dikenal: tidak ditebak).
     */
    public static function gatewayState(array $gateway): string
    {
        $mapped = Transaction::statusFromGateway((string) ($gateway['transaction_status'] ?? ''), (string) ($gateway['fraud_status'] ?? 'accept'));

        return match ($mapped) {
            'paid' => 'paid',
            'pending' => 'waiting',
            'failed', 'cancelled', 'expired' => 'ended',
            default => 'other',
        };
    }

    /**
     * @return array{bank: string, label: string, kind: string, va_number: ?string, biller_code: ?string, bill_key: ?string, amount: int, expires_at: ?Carbon}|null
     *         null bila bukan Virtual Account atau nomornya tidak ada
     */
    public static function fromGateway(array $gateway, ?Transaction $transaction = null): ?array
    {
        $type = (string) ($gateway['payment_type'] ?? '');
        $amount = (int) round((float) ($gateway['gross_amount'] ?? $transaction?->amount ?? 0));
        $expires = self::expiry($gateway['expiry_time'] ?? null);

        if ($type === 'echannel') {
            $billKey = self::digits($gateway['bill_key'] ?? null);
            $biller = self::digits($gateway['biller_code'] ?? null);

            if ($billKey === null || $biller === null) {
                return null;
            }

            return ['bank' => 'mandiri', 'label' => self::label('mandiri'), 'kind' => 'mandiri', 'va_number' => null, 'biller_code' => $biller, 'bill_key' => $billKey, 'amount' => $amount, 'expires_at' => $expires];
        }

        if ($type !== 'bank_transfer') {
            return null;
        }

        $permata = self::digits($gateway['permata_va_number'] ?? null);

        if ($permata !== null) {
            return ['bank' => 'permata', 'label' => self::label('permata'), 'kind' => 'va', 'va_number' => $permata, 'biller_code' => null, 'bill_key' => null, 'amount' => $amount, 'expires_at' => $expires];
        }

        foreach ((array) ($gateway['va_numbers'] ?? []) as $va) {
            $number = self::digits($va['va_number'] ?? null);
            $bank = strtolower(preg_replace('/[^A-Za-z0-9]/', '', (string) ($va['bank'] ?? '')));

            if ($number !== null) {
                return ['bank' => $bank, 'label' => self::label($bank), 'kind' => 'va', 'va_number' => $number, 'biller_code' => null, 'bill_key' => null, 'amount' => $amount, 'expires_at' => $expires];
            }
        }

        return null;
    }

    /** Nama bank dari config (kode tak dikenal: huruf besar kodenya, atau "Virtual Account"). */
    public static function label(string $bank): string
    {
        $config = config("checkout.va_banks.{$bank}");

        if (is_array($config) && isset($config['label'])) {
            return (string) $config['label'];
        }

        return $bank !== '' ? strtoupper($bank) : (string) config('checkout.va_banks.default.label', 'Virtual Account');
    }

    /**
     * Instruksi bank dengan placeholder terisi. Semua nilai angka/teks hasil olahan sendiri (bukan HTML); view meng-escape-nya.
     *
     * @return list<string>
     */
    public static function steps(array $va): array
    {
        $config = config("checkout.va_banks.{$va['bank']}") ?: config('checkout.va_banks.default');
        $replace = [
            '{va}' => (string) ($va['va_number'] ?? ''),
            '{amount}' => ProgramClaims::rupiah($va['amount']),
            '{biller}' => (string) ($va['biller_code'] ?? ''),
            '{key}' => (string) ($va['bill_key'] ?? ''),
        ];

        return array_map(fn ($line) => strtr((string) $line, $replace), (array) ($config['steps'] ?? []));
    }

    /** Hanya angka (nomor VA tidak boleh memuat huruf/simbol dari data yang tidak terduga). */
    private static function digits(mixed $value): ?string
    {
        $text = preg_replace('/\D+/', '', (string) $value);

        return is_string($text) && $text !== '' && strlen($text) <= 40 ? $text : null;
    }

    /** `expiry_time` Midtrans berformat "Y-m-d H:i:s" dalam WIB. */
    private static function expiry(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value, 'Asia/Jakarta')->utc();
        } catch (\Throwable) {
            return null;
        }
    }
}
