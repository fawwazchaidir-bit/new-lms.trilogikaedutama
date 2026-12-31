<?php

namespace App\Services\Fms;

use LogicException;

/**
 * L-8 email: hasil SATU permintaan GET kwitansi PDF ke FMS (FmsClient::receiptPdf), sudah diklasifikasi. Nilai tidak berubah.
 *
 *  - OK         : 200 dengan nomor kwitansi dan pdfBase64 (belum diverifikasi: itu tugas FmsReceiptPdfVerifier);
 *  - NOT_FOUND  : 404, kwitansi belum ada di FMS (bukan galat: menunggu dengan backoff);
 *  - RETRY      : gangguan sementara (timeout, koneksi, 5xx, 429, 401 sementara, dan sejenisnya);
 *  - AUTH       : kredensial atau izin (401 selain sementara, 403): konfigurasi FMS perlu diperbaiki, pemutus perintah ikut berlaku;
 *  - FAILED     : 400, 3xx, dan 4xx lain yang deterministik;
 *  - INVALID    : 200 tetapi bukan JSON, tanpa bidang yang dibutuhkan, atau badan lebih besar dari batas.
 *
 * Satu-satunya nilai besar di sini adalah $pdfBase64 (hanya untuk OK). Objek ini TIDAK PERNAH boleh mencapai log, tabel, atau antrean:
 * dump/print_r menyembunyikan isinya (__debugInfo) dan serialisasi ditolak. Kode galat ($code) hanya dari FmsReceiptEmailCodes.
 */
final class FmsReceiptPdfResult
{
    public const OK = 'ok';

    public const NOT_FOUND = 'not_found';

    public const RETRY = 'retry';

    public const AUTH = 'auth';

    public const FAILED = 'failed';

    public const INVALID = 'invalid';

    public function __construct(
        public readonly string $kind,
        public readonly ?int $httpStatus = null,
        /** Kode dari FmsReceiptEmailCodes (tanpa isi respons); null hanya untuk OK. */
        public readonly ?string $code = null,
        /** Hanya OK: nomor kwitansi pada respons, apa adanya (tanpa validasi pola; dicocokkan verifikator dengan baris outbox). */
        public readonly ?string $invoiceNumber = null,
        /** Hanya OK: nilai documentType dari FMS (tidak diverifikasi: isinya belum diketahui). */
        public readonly ?string $documentType = null,
        /** Hanya OK: PDF dalam base64, apa adanya. JANGAN dicatat. */
        public readonly ?string $pdfBase64 = null,
    ) {}

    public function isOk(): bool
    {
        return $this->kind === self::OK;
    }

    public function isNotFound(): bool
    {
        return $this->kind === self::NOT_FOUND;
    }

    /** Kegagalan tingkat kredensial atau izin: dihitung oleh pemutus perintah (kegagalan transport beruntun). */
    public function isAuthProblem(): bool
    {
        return $this->kind === self::AUTH;
    }

    /** Hasil yang berarti jaringan atau konfigurasi FMS bermasalah (bukan "belum ada" dan bukan isi respons): pemutus perintah. */
    public function isTransportProblem(): bool
    {
        return $this->kind === self::AUTH
            || ($this->kind === self::RETRY && in_array($this->code, [
                FmsReceiptEmailCodes::FMS_TIMEOUT, FmsReceiptEmailCodes::FMS_CONNECTION, FmsReceiptEmailCodes::FMS_SERVER_ERROR,
            ], true));
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'kind' => $this->kind,
            'httpStatus' => $this->httpStatus,
            'code' => $this->code,
            'invoiceNumber' => $this->invoiceNumber,
            'documentType' => $this->documentType,
            'pdfBase64' => $this->pdfBase64 === null ? null : '[disembunyikan, '.strlen($this->pdfBase64).' karakter]',
        ];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new LogicException('FmsReceiptPdfResult memuat PDF dan tidak boleh diserialkan (antrean, cache, atau sesi).');
    }
}
