<?php

namespace App\Services\Fms;

use Illuminate\Database\LostConnectionException;
use PDOException;
use Throwable;

/**
 * L-1 (D4): galat database yang terjadi saat observer menulis outbox atau menyusun payload (deadlock, lock wait timeout,
 * koneksi putus, disk penuh, kolom terlalu pendek), dalam bentuk yang BERSIH untuk dilaporkan.
 *
 * Galat database HARUS naik supaya DB::transaction pembayaran batal (tanpa baris outbox penjualan tidak boleh lunas) dan
 * webhook dijawab 500 (Midtrans mengulang). Tetapi pesan QueryException Laravel memuat SQL lengkap dengan bindings, yaitu
 * seluruh payload_json beku (nama, email, nama perusahaan, NPWP pembeli), dan pemanggil yang sudah ada (webhook, checkout)
 * mencatat getMessage() apa adanya ke storage/logs. Karena itu galat aslinya TIDAK dipasang sebagai previous (log
 * memuat rantai previous) dan hanya SQLSTATE serta kode driver yang dibawa.
 *
 * Turunan PDOException dengan code = SQLSTATE asli supaya deteksi konkurensi Laravel (40001 = deadlock/serialization failure)
 * tetap mengenalinya seperti galat aslinya.
 */
class FmsOutboxWriteException extends PDOException
{
    public static function from(Throwable $original): self
    {
        $sqlState = self::sqlStateOf($original);
        $driverCode = self::driverCodeOf($original);

        $exception = new self(sprintf('fms_outbox: operasi database gagal (SQLSTATE %s, kode driver %s)', $sqlState, $driverCode));
        $exception->code = $sqlState;
        $exception->errorInfo = [$sqlState, $driverCode === '-' ? null : (int) $driverCode, null];

        return $exception;
    }

    /** Galat database (bukan galat isi data): QueryException, DeadlockException (keduanya PDOException), atau koneksi putus. */
    public static function isDatabaseFailure(Throwable $e): bool
    {
        return $e instanceof PDOException || $e instanceof LostConnectionException;
    }

    private static function sqlStateOf(Throwable $e): string
    {
        $info = $e instanceof PDOException ? ($e->errorInfo ?? null) : null;
        $state = is_array($info) ? ($info[0] ?? null) : null;

        if (! is_string($state) || preg_match('/^[0-9A-Za-z]{5}$/', $state) !== 1) {
            $state = is_string($e->getCode()) ? $e->getCode() : null;
        }

        return is_string($state) && preg_match('/^[0-9A-Za-z]{5}$/', $state) === 1 ? $state : 'HY000';
    }

    private static function driverCodeOf(Throwable $e): string
    {
        $info = $e instanceof PDOException ? ($e->errorInfo ?? null) : null;

        return is_array($info) && isset($info[1]) && is_numeric($info[1]) ? (string) (int) $info[1] : '-';
    }
}
