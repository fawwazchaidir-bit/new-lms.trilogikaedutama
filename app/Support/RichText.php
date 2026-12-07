<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Paket C6: pembersih HTML untuk isi lesson `text` dan artikel Help Center.
 *
 * Konten ditulis lewat editor Trix oleh instruktur/admin, lalu ditampilkan apa adanya ke siswa dan admin.
 * Tanpa pembersihan, `<img onerror=…>` yang disisipkan akun instruktur (atau akun yang diretas) berjalan di sesi
 * pembaca. Daftar putih di bawah mengikuti keluaran Trix; yang lain dibuang.
 *
 * Dipanggil di dua titik: saat render (melindungi data lama) dan saat simpan (data baru bersih sejak awal).
 */
final class RichText
{
    private static ?HtmlSanitizer $sanitizer = null;

    /** Elemen berbahaya: dibuang beserta isinya (bukan hanya tag-nya). */
    private const DROPPED = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'svg', 'math',
        'template', 'noscript', 'link', 'meta', 'base', 'form', 'input', 'button', 'textarea', 'select',
        'option', 'audio', 'video', 'source', 'track', 'canvas', 'title', 'head', 'xmp', 'plaintext',
    ];

    public static function clean(?string $html): string
    {
        $html = (string) $html;

        if (trim($html) === '') {
            return '';
        }

        return self::sanitizer()->sanitize($html);
    }

    /**
     * True bila HTML (yang sudah dibersihkan) tidak menampilkan apa pun: tanpa teks dan tanpa gambar.
     * Dipakai agar isi yang seluruhnya ditolak sanitizer (mis. hanya `<script>`) tidak tersimpan diam-diam sebagai kosong.
     */
    public static function isBlank(string $cleanHtml): bool
    {
        $text = html_entity_decode(strip_tags($cleanHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace('/[\s\x{00A0}]+/u', '', $text) === '' && stripos($cleanHtml, '<img') === false;
    }

    private static function sanitizer(): HtmlSanitizer
    {
        return self::$sanitizer ??= new HtmlSanitizer(self::config());
    }

    private static function config(): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig())
            // Bawaan Symfony memotong input diam-diam di 20.000 byte; materi panjang akan terpotong.
            ->withMaxInputLength(-1)
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->allowMediaSchemes(['http', 'https'])
            ->allowRelativeMedias();

        // Struktur teks (keluaran Trix: div, br, h1, blockquote, pre, ul/ol/li, strong, em, del, figure/img).
        foreach ([
            'div', 'p', 'br', 'hr', 'strong', 'b', 'em', 'i', 'u', 'del', 's', 'sub', 'sup', 'code', 'pre', 'blockquote',
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'figure', 'figcaption',
            'table', 'thead', 'tbody', 'tfoot', 'tr', 'caption',
        ] as $element) {
            $config = $config->allowElement($element);
        }

        $config = $config
            ->allowElement('th', ['colspan', 'rowspan'])
            ->allowElement('td', ['colspan', 'rowspan'])
            ->allowElement('a', ['href', 'title', 'target'])
            // `class` pada img sengaja dipertahankan: CourseCurriculum menyisipkan gambar dengan kelas Tailwind.
            ->allowElement('img', ['src', 'alt', 'width', 'height', 'class'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer');

        foreach (self::DROPPED as $element) {
            $config = $config->dropElement($element);
        }

        return $config;
    }
}
