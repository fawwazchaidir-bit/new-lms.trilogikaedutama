<?php

namespace App\Services\Fms;

/**
 * L-8 email: verifikasi PDF kwitansi dari FMS SEBELUM dilampirkan. MURNI: tanpa jaringan, tanpa DB, tanpa log. Urutan dari yang
 * murah ke yang mahal, dan batas ukuran diperiksa SEBELUM base64_decode (respons raksasa tidak pernah di-decode ke memori):
 *
 *  1. nomor pada respons sama persis dengan nomor di baris outbox (hash_equals; LMS tidak memvalidasi pola nomor: seri
 *     KW-LMS- kontrak v1.1 dan LMS- kontrak FMS v2 sama-sama lolos);
 *  2. base64 tidak kosong dan panjangnya <= 2.796.204 karakter (ceil(2 MiB / 3) * 4);
 *  3. base64_decode ketat berhasil;
 *  4. hasil decode <= 2 MiB;
 *  5. diawali "%PDF-".
 *
 * Nama lampiran TIDAK ditentukan di sini (fileName dari FMS diabaikan): Mailable membuatnya dari nomor kwitansi. Tidak ada pemeriksaan
 * "%%EOF" (risiko menolak PDF FMS yang sah; belum diuji dengan PDF asli) dan documentType tidak diverifikasi (isinya belum diketahui).
 */
final class FmsReceiptPdfVerifier
{
    /** 2 MiB: batas ukuran PDF hasil decode (instruksi L-8). */
    public const MAX_BYTES = 2 * 1024 * 1024;

    /** Batas panjang string base64 untuk PDF 2 MiB: ceil(2097152 / 3) * 4. */
    public const MAX_BASE64_CHARS = 2_796_204;

    /** Awalan berkas PDF. */
    public const PDF_HEADER = '%PDF-';

    public function verify(FmsReceiptPdfResult $result, string $expectedNumber): VerifiedReceiptPdf
    {
        // Hanya hasil OK yang punya PDF; pemanggil yang salah tidak boleh menjatuhkan perintah.
        if (! $result->isOk() || $result->pdfBase64 === null || $result->invoiceNumber === null) {
            return VerifiedReceiptPdf::failed(FmsReceiptEmailCodes::FMS_INVALID_RESPONSE);
        }

        if ($expectedNumber === '' || ! hash_equals($expectedNumber, $result->invoiceNumber)) {
            return VerifiedReceiptPdf::failed(FmsReceiptEmailCodes::NUMBER_MISMATCH);
        }

        $base64 = $result->pdfBase64;
        $length = strlen($base64);

        if ($length === 0) {
            return VerifiedReceiptPdf::failed(FmsReceiptEmailCodes::PDF_EMPTY);
        }

        // Ukuran SEBELUM decode: string raksasa tidak boleh dialokasikan ulang oleh base64_decode.
        if ($length > self::MAX_BASE64_CHARS) {
            return VerifiedReceiptPdf::failed(FmsReceiptEmailCodes::PDF_TOO_LARGE);
        }

        $bytes = base64_decode($base64, true);

        if ($bytes === false) {
            return VerifiedReceiptPdf::failed(FmsReceiptEmailCodes::PDF_BASE64_INVALID);
        }

        if ($bytes === '') {
            return VerifiedReceiptPdf::failed(FmsReceiptEmailCodes::PDF_EMPTY);
        }

        if (strlen($bytes) > self::MAX_BYTES) {
            return VerifiedReceiptPdf::failed(FmsReceiptEmailCodes::PDF_TOO_LARGE);
        }

        if (! str_starts_with($bytes, self::PDF_HEADER)) {
            return VerifiedReceiptPdf::failed(FmsReceiptEmailCodes::PDF_NOT_PDF);
        }

        return VerifiedReceiptPdf::ok($bytes, $result->invoiceNumber);
    }
}
