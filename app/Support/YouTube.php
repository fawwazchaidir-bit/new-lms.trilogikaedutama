<?php

namespace App\Support;

/**
 * Paket C7: satu-satunya tempat yang memahami URL YouTube. Dipakai oleh aturan validasi, render halaman kelas,
 * dan tes, supaya tidak ada regex ganda yang bisa berbeda perilaku.
 *
 * Hanya host YouTube yang dikenal yang diterima, sehingga `src` iframe tidak bisa diarahkan ke situs lain
 * dari input instruktur. Video Unlisted BUKAN proteksi konten: siapa pun yang tahu ID-nya dapat menonton.
 */
final class YouTube
{
    private const HOSTS = [
        'youtube.com', 'www.youtube.com', 'm.youtube.com',
        'youtube-nocookie.com', 'www.youtube-nocookie.com',
        'youtu.be',
    ];

    /** Awalan path yang diikuti ID video pada host youtube.com / youtube-nocookie.com. */
    private const ID_PREFIXES = ['embed', 'shorts', 'live', 'v'];

    /** ID video dari URL YouTube yang sah, atau null bila bukan URL video YouTube. */
    public static function id(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return null;
        }

        // Trik `https://youtube.com@evil.com/...`: bagian sebelum @ dianggap userinfo, host sebenarnya evil.com.
        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || !in_array($host, self::HOSTS, true)) {
            return null;
        }

        $path = $parts['path'] ?? '';
        $segments = array_values(array_filter(explode('/', $path), fn ($s) => $s !== ''));

        $candidate = null;
        if ($host === 'youtu.be') {
            $candidate = $segments[0] ?? null;
        } elseif (($segments[0] ?? null) === 'watch') {
            parse_str($parts['query'] ?? '', $query);
            $candidate = is_string($query['v'] ?? null) ? $query['v'] : null;
        } elseif (in_array($segments[0] ?? null, self::ID_PREFIXES, true)) {
            $candidate = $segments[1] ?? null;
        }

        return is_string($candidate) && preg_match('/^[A-Za-z0-9_-]{11}$/', $candidate) === 1 ? $candidate : null;
    }

    public static function canonicalUrl(string $id): string
    {
        return 'https://www.youtube.com/watch?v='.$id;
    }

    /**
     * URL iframe tanpa cookie pelacak (youtube-nocookie). `origin` harus host yang benar-benar dibuka siswa
     * (request()->getSchemeAndHttpHost()), bukan APP_URL, agar pesan IFrame API sampai ke halaman.
     */
    public static function embedUrl(string $id, string $origin): string
    {
        return 'https://www.youtube-nocookie.com/embed/'.$id.'?enablejsapi=1&rel=0&playsinline=1&origin='.urlencode($origin);
    }
}
