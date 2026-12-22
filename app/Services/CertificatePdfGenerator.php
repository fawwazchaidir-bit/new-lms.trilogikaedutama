<?php

namespace App\Services;

use App\Models\Certificate;
use Spipu\Html2Pdf\Html2Pdf;

/**
 * Paket D2: satu-satunya tempat yang memanggil Html2Pdf untuk sertifikat.
 *
 * Dipisah dari controller supaya (1) tes bisa menggantinya dengan pembuat palsu dan menghitung berapa kali PDF
 * dibuat, dan (2) pembuatan PDF (mahal) tidak tercampur dengan urusan cache dan header HTTP
 * (lihat CertificatePdfCache).
 */
class CertificatePdfGenerator
{
    /**
     * URL verifikasi yang disematkan ke QR di PDF.
     *
     * Memakai APP_URL, BUKAN host permintaan: PDF disimpan dan disajikan ke banyak orang, jadi host/skema dari satu
     * permintaan (alias domain, http vs https, atau header Host yang dipalsukan) tidak boleh menentukan isi QR yang
     * tercetak. APP_URL produksi harus https://lms.trilogikaedutama.id (sama dengan tautan di email).
     *
     * Pengaman: APP_URL yang masih bawaan (`.env.example` berisi http://localhost) atau kosong tidak boleh sampai
     * tercetak di sertifikat; dalam kasus itu dipakai root permintaan (perilaku sebelum D2). URL ikut sidik jari
     * cache, jadi memperbaiki APP_URL membuat PDF dibuat ulang otomatis pada unduhan berikutnya.
     */
    public static function validationUrl(Certificate $certificate): string
    {
        return self::baseUrl() . route('certificate.validate', $certificate->uuid, false);
    }

    private static function baseUrl(): string
    {
        $diatur = rtrim((string) config('app.url'), '/');
        $host = strtolower((string) parse_url($diatur, PHP_URL_HOST));

        $belumDiatur = $host === ''
            || in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
            || str_ends_with($host, '.localhost');

        return $belumDiatur ? rtrim(request()->root(), '/') : $diatur;
    }

    /** Membuat PDF mentah (string biner) untuk sertifikat published. Selalu membuat baru; cache bukan urusan kelas ini. */
    public function render(Certificate $certificate): string
    {
        $certificate->loadMissing(['user:id,name', 'course:id,title']);

        // E12: sertifikat dengan snapshot isi memakai templat 2 halaman; sertifikat lama tetap templat 1 halaman yang tidak diubah.
        $content = \App\Support\CertificateSnapshot::forCertificate($certificate);

        $html = view($content !== null ? 'livewire.certificate.show-elearning' : 'livewire.certificate.show', [
            'certificate' => $certificate,
            'isValid' => true,
            'isPdf' => true,
            'validationUrl' => self::validationUrl($certificate),
            'content' => $content,
        ])->render();

        $html2pdf = new Html2Pdf('L', 'A4', 'en');
        $html2pdf->pdf->SetDisplayMode('fullpage');
        $html2pdf->writeHTML($html);

        return $html2pdf->output('', 'S');
    }
}
