<?php

namespace App\Services\Fms;

/**
 * L-7: hasil sebuah tindakan admin pada baris outbox (FmsOutboxActions::perform). Penolakan yang diharapkan (catatan kosong,
 * transisi tidak sah, payload belum lengkap, ...) adalah hasil biasa dengan ok = false, bukan pengecualian, dan TIDAK punya efek
 * samping (tidak ada perubahan baris, tidak ada riwayat). Pesan berbahasa Indonesia dan tidak pernah memuat data pembeli.
 */
final class ActionResult
{
    public const OK = 'ok';

    private function __construct(
        public readonly bool $ok,
        public readonly string $code,
        public readonly string $message,
        public readonly ?int $historyId = null,
    ) {}

    public static function success(string $message, int $historyId): self
    {
        return new self(true, self::OK, $message, $historyId);
    }

    public static function refused(string $code, string $message): self
    {
        return new self(false, $code, $message);
    }
}
