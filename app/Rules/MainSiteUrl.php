<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Paket E (E11): tautan ke program di web utama. Wajib https dan berada di domain web utama
 * (config program_pages.main_site_domain) atau subdomainnya.
 *
 * Yang ditolak (dan diuji): http://, host lain, host yang hanya "mirip" (trilogikaedutama.id.penyerang.com),
 * kredensial di URL (https://trilogikaedutama.id@penyerang.com), port, serta spasi/karakter kontrol.
 */
class MainSiteUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $domain = self::domain();
            $fail("Gunakan tautan https:// ke web utama ({$domain}).");
        }
    }

    public static function isValid(string $url): bool
    {
        if ($url === '' || preg_match('/[\s\x00-\x1F\x7F]/', $url) === 1 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($url);
        if ($parts === false || strtolower($parts['scheme'] ?? '') !== 'https') {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return false;
        }

        $host = strtolower(rtrim($parts['host'] ?? '', '.'));
        $domain = self::domain();

        return $host !== '' && ($host === $domain || str_ends_with($host, '.'.$domain));
    }

    private static function domain(): string
    {
        return strtolower((string) config('program_pages.main_site_domain', 'trilogikaedutama.id'));
    }
}
