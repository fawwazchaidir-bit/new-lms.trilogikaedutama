<?php

namespace App\Services;

/**
 * Hasil MidtransConfigCheck::run(). Hanya memuat kata-kata ("terisi", "sandbox", "production", kode galat);
 * TIDAK PERNAH memuat nilai kunci, termasuk awalan atau potongannya.
 */
final class MidtransConfigReport
{
    public const LEVEL_ERROR = 'error';

    public const LEVEL_WARNING = 'warning';

    /**
     * @param  'sandbox'|'production'|'tidak dikenali'|null  $serverKeyKind  null bila server key kosong
     * @param  'sandbox'|'production'|'tidak dikenali'|null  $clientKeyKind  null bila client key kosong
     * @param  'sandbox'|'production'|null  $mode  mode yang dipakai SDK; null bila is_production tidak valid
     * @param  list<array{code: string, level: string, message: string, blocks_checkout: bool}>  $issues
     */
    public function __construct(
        public readonly bool $serverKeyFilled,
        public readonly bool $clientKeyFilled,
        public readonly ?string $serverKeyKind,
        public readonly ?string $clientKeyKind,
        public readonly ?string $mode,
        public readonly bool $appUrlHttps,
        public readonly string $appEnv,
        public readonly array $issues,
    ) {}

    /** @return list<array{code: string, level: string, message: string, blocks_checkout: bool}> */
    public function errors(): array
    {
        return $this->ofLevel(self::LEVEL_ERROR);
    }

    /** @return list<array{code: string, level: string, message: string, blocks_checkout: bool}> */
    public function warnings(): array
    {
        return $this->ofLevel(self::LEVEL_WARNING);
    }

    public function hasErrors(): bool
    {
        return $this->errors() !== [];
    }

    /**
     * Galat yang membuat pembayaran PASTI gagal (kunci kosong, kunci tidak cocok dengan mode, dst.).
     * Galat yang tidak mengganggu pembuatan token (mis. APP_URL bukan https) dilaporkan tetapi tidak memblokir checkout.
     */
    public function blocksCheckout(): bool
    {
        foreach ($this->issues as $issue) {
            if ($issue['blocks_checkout']) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> kode galat yang memblokir checkout (untuk log; bukan nilai kunci) */
    public function blockingCodes(): array
    {
        $codes = [];
        foreach ($this->issues as $issue) {
            if ($issue['blocks_checkout']) {
                $codes[] = $issue['code'];
            }
        }

        return $codes;
    }

    /** @return list<array{code: string, level: string, message: string, blocks_checkout: bool}> */
    private function ofLevel(string $level): array
    {
        return array_values(array_filter($this->issues, fn (array $issue) => $issue['level'] === $level));
    }
}
