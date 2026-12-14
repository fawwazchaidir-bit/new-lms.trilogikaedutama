<?php

namespace App\Services;

/**
 * Hasil CertificatePdfCache::ensure(): PDF sertifikat siap disajikan, salah satu dari
 * - berkas di disk privat (path absolut), atau
 * - byte PDF yang baru dirender, bila berkas cache tidak bisa ditulis (kuota/izin/disk penuh).
 *
 * Cache hanya optimasi: gagal menyimpannya tidak boleh membuat sertifikat tidak bisa diunduh.
 */
final class CertificatePdfResult
{
    private function __construct(
        public readonly ?string $path,
        public readonly ?string $bytes,
    ) {}

    public static function file(string $absolutePath): self
    {
        return new self($absolutePath, null);
    }

    public static function bytes(string $bytes): self
    {
        return new self(null, $bytes);
    }
}
