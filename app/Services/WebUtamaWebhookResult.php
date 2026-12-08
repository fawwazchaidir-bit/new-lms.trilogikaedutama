<?php

namespace App\Services;

/**
 * Hasil satu pengiriman webhook ke website utama. Tidak pernah memuat secret atau signature.
 */
final class WebUtamaWebhookResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly ?int $status,
        public readonly string $message,
        /** true bila website membalas sukses tetapi mengabaikan event (program kursus sudah dihapus admin di web utama). */
        public readonly bool $ignored = false,
        public readonly int $attempts = 1,
    ) {
    }
}
