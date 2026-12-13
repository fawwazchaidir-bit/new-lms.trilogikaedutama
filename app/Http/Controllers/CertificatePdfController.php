<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Services\CertificatePdfCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Unduhan/pratinjau PDF sertifikat (rute publik certificate.pdf dan certificate.show, dibatasi throttle:20,1).
 *
 * PDF dibuat sekali lalu disajikan dari disk privat (lihat CertificatePdfCache); permintaan berikutnya tidak
 * memanggil Html2Pdf lagi, dan browser yang sudah punya salinan mendapat 304 tanpa kerja apa pun.
 */
class CertificatePdfController extends Controller
{
    /** Browser boleh memakai salinan 1 jam tanpa bertanya; "private" = tidak disimpan cache bersama/proxy. */
    private const CACHE_CONTROL = 'private, max-age=3600';

    public function download(Request $request, Certificate $certificate, CertificatePdfCache $pdf): Response
    {
        // Hanya sertifikat terbit yang dilayani; selain itu 404 tanpa menyentuh berkas cache.
        if ($certificate->status !== 'published') {
            abort(404);
        }

        $certificate->loadMissing(['user:id,name', 'course:id,title']);

        $etag = $pdf->etag($certificate);
        // Tanpa CORS: tidak ada header Access-Control-* di sini.
        $headers = ['Cache-Control' => self::CACHE_CONTROL, 'ETag' => $etag];

        if ($this->clientHasCurrentCopy($request, $etag)) {
            return response('', 304, $headers);
        }

        try {
            $path = $pdf->ensure($certificate);
        } catch (Throwable $e) {
            // Pesan Html2Pdf kadang memuat potongan HTML (nama peserta): hanya kelas galat dan awal pesan yang dicatat.
            Log::error('PDF sertifikat gagal dibuat', [
                'certificate_id' => $certificate->id,
                'exception' => $e::class,
                'message' => mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 160),
            ]);
            abort(500, 'Sertifikat belum dapat dibuat. Coba lagi beberapa saat lagi.');
        }

        $nama = 'certificate-' . preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $certificate->certificate_code) . '.pdf';

        // BinaryFileResponse memanggil setPublic() di konstruktor dan menimpa header Cache-Control di atas;
        // karena itu dipaksa private lagi sesudah dibuat.
        return response()
            ->file($path, $headers + ['Content-Type' => 'application/pdf'])
            ->setPrivate()
            ->setMaxAge(3600)
            ->setContentDisposition('inline', $nama);
    }

    /** If-None-Match cocok (validator lemah dibandingkan tanpa awalan W/, atau "*"). */
    private function clientHasCurrentCopy(Request $request, string $etag): bool
    {
        $milik = preg_replace('~^W/~', '', $etag);

        foreach ($request->getETags() as $kandidat) {
            if ($kandidat === '*' || preg_replace('~^W/~', '', $kandidat) === $milik) {
                return true;
            }
        }

        return false;
    }
}
