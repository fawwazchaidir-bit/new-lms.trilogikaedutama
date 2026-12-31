<?php

namespace App\Services\Fms;

use Psr\Http\Message\ResponseInterface;

/**
 * L-8 email: batas ukuran unduhan respons FMS (GET PDF) yang berlaku SEBELUM badan masuk ke memori proses cron. Dua lapis:
 *
 *  1. on_headers: Content-Length yang sudah melewati batas membatalkan permintaan sebelum satu byte badan diunduh;
 *  2. sink: badan ditulis ke php://memory lewat filter tulis yang menolak byte ke-(batas + 1), jadi respons chunked tanpa Content-Length
 *     (atau yang berbohong) pun tidak pernah menyimpan lebih dari batas. Menggantikan sink bawaan Guzzle php://temp, yang berpindah ke
 *     berkas sementara di disk begitu badan melewati 2 MiB (kwitansi besar ikut tertulis ke /tmp padahal aturannya PDF tidak pernah ke disk).
 *
 * Sebelumnya badan dibaca penuh (Response::body) baru dibandingkan dengan batas: respons raksasa menghabiskan memory_limit dan mematikan
 * seluruh proses cron (fatal tidak tertangkap Throwable), mengulang tiap tiga menit. Kini unduhan yang melewati batas gagal dengan galat
 * biasa dan $exceeded bernilai true; FmsClient::receiptPdf memetakannya ke hasil INVALID (FMS_RESPONS_TIDAK_SAH). Hanya konfigurasi cURL/Guzzle
 * standar yang dipakai (tanpa stream => true, jadi tidak bergantung pada allow_url_fopen). Satu objek per permintaan.
 */
final class FmsDownloadLimit
{
    public const FILTER = 'lms.fms.batas-unduhan';

    /** Diatur true oleh filter atau on_headers begitu batas dilewati (dibaca FmsClient sesudah galat). Properti publik: dibagi dengan filter lewat params. */
    public bool $exceeded = false;

    public function __construct(public int $max) {}

    /**
     * Sink baru: php://memory dengan filter tulis pembatas. Sumber daya ini bisa dipakai langsung sebagai opsi `sink` Guzzle (juga oleh
     * pemalsu Http::fake, yang memperlakukan sink sumber daya dengan fwrite).
     *
     * @return resource
     */
    public function sink()
    {
        if (! in_array(self::FILTER, stream_get_filters(), true)) {
            stream_filter_register(self::FILTER, FmsDownloadLimitFilter::class);
        }

        $resource = fopen('php://memory', 'w+b');
        stream_filter_append($resource, self::FILTER, STREAM_FILTER_WRITE, $this);

        return $resource;
    }

    /** Pemanggil on_headers Guzzle: membatalkan permintaan bila Content-Length sudah melewati batas. */
    public function onHeaders(): \Closure
    {
        return function (ResponseInterface $response): void {
            $length = trim($response->getHeaderLine('Content-Length'));

            if ($length !== '' && ctype_digit($length) && (int) $length > $this->max) {
                $this->exceeded = true;

                throw new \LengthException('Respons FMS melewati batas ukuran.');
            }
        };
    }
}
