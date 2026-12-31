<?php

namespace App\Services\Fms;

/**
 * L-8 email: filter tulis PHP untuk sink unduhan (lihat FmsDownloadLimit). Menghitung byte yang masuk dan menolak penulisan begitu jumlahnya
 * melewati batas: fwrite gagal, byte berlebih TIDAK PERNAH disimpan, dan memori tetap paling banyak sebesar batas walau server FMS membalas
 * ratusan megabyte tanpa Content-Length (chunked). Didaftarkan lewat FmsDownloadLimit::sink(); keadaan dibagi lewat objek $this->params.
 */
final class FmsDownloadLimitFilter extends \php_user_filter
{
    private int $written = 0;

    /**
     * @param  resource  $in
     * @param  resource  $out
     * @param  int  $consumed
     */
    public function filter($in, $out, &$consumed, bool $closing): int
    {
        while ($bucket = stream_bucket_make_writeable($in)) {
            $this->written += (int) $bucket->datalen;

            if ($this->written > $this->params->max) {
                $this->params->exceeded = true;

                return PSFS_ERR_FATAL;
            }

            $consumed += (int) $bucket->datalen;
            stream_bucket_append($out, $bucket);
        }

        return PSFS_PASS_ON;
    }
}
