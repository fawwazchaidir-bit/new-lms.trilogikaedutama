<?php

namespace App\Support;

use Illuminate\Support\Str;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use Throwable;

/**
 * L-20: isi halaman /kebijakan-privasi. Satu tanggung jawab: memilih sumber teks dan, bila sumbernya berkas, merendernya
 * menjadi HTML yang aman. Urutan sumber (instruksi L-20, bagian 2.3):
 *
 *  1. berkas repo (config tracking.privacy_policy_file, bawaan resources/content/kebijakan-privasi.md): sumber utama, Markdown;
 *  2. cadangan PRIVACY_POLICY_TEXT (config tracking.privacy_policy): teks polos, TIDAK di-parse sebagai Markdown (perilaku lama);
 *  3. keduanya kosong: halaman menampilkan "sedang disiapkan".
 *
 * Berkas yang hilang, tidak terbaca, kosong/hanya spasi, tanpa teks sesudah dirender, bukan UTF-8, atau gagal dirender TIDAK membuat
 * halaman 500: jatuh ke sumber berikutnya. Senyap (keadaan wajar): jalur tidak dikonfigurasi, berkas tidak ada (atau berupa
 * direktori), berkas kosong/hanya spasi, dan berkas yang hasil rendernya tanpa teks (mis. hanya komentar HTML, <script>, atau hanya H1:
 * keadaan setengah-sunting). Dilaporkan lewat report() (tercatat di log): berkas ada tetapi tidak terbaca (izin salah di server),
 * gagal dibaca, bukan UTF-8, atau gagal dirender, supaya halaman wajib-hukum ini tidak diam-diam berubah menjadi cadangan.
 *
 * Keamanan: berkas berasal dari repo (bukan input pengguna), tetapi tetap dirender dengan html_input=strip dan
 * allow_unsafe_links=false; satu-satunya HTML mentah yang boleh dicetak Blade ($html) adalah hasil render itu. Teks judul,
 * deskripsi, dan daftar isi diambil sebagai teks polos dan di-escape oleh Blade.
 */
final class PrivacyPolicy
{
    public const SUMBER_BERKAS = 'berkas';

    public const SUMBER_ENV = 'env';

    public const SUMBER_KOSONG = 'kosong';

    public const JUDUL_BAWAAN = 'Kebijakan Privasi';

    public const DESKRIPSI_BAWAAN = 'Kebijakan privasi LMS Trilogika Edutama.';

    /** Batas panjang meta description (karakter, termasuk tanda elipsis). */
    private const BATAS_DESKRIPSI = 160;

    /**
     * @param  string  $sumber  salah satu SUMBER_*
     * @param  string  $judul  teks H1 (dari H1 di Markdown bila sumbernya berkas)
     * @param  ?string  $html  HTML aman tanpa H1 (hanya sumber berkas)
     * @param  ?string  $teks  teks polos cadangan (hanya sumber env); Blade meng-escape
     * @param  list<array{id: string, judul: string}>  $daftarIsi  judul H2 bertanda id (hanya sumber berkas)
     */
    public function __construct(
        public readonly string $sumber,
        public readonly string $judul,
        public readonly string $deskripsi,
        public readonly ?string $html = null,
        public readonly ?string $teks = null,
        public readonly array $daftarIsi = [],
    ) {}

    public static function muat(): self
    {
        $dariBerkas = self::dariBerkas();
        if ($dariBerkas !== null) {
            return $dariBerkas;
        }

        $cadangan = config('tracking.privacy_policy');
        if (filled($cadangan) && is_string($cadangan)) {
            return new self(self::SUMBER_ENV, self::JUDUL_BAWAAN, self::DESKRIPSI_BAWAAN, teks: $cadangan);
        }

        return new self(self::SUMBER_KOSONG, self::JUDUL_BAWAAN, self::DESKRIPSI_BAWAAN);
    }

    private static function dariBerkas(): ?self
    {
        $jalur = config('tracking.privacy_policy_file');
        // Tidak dikonfigurasi atau berkas tidak ada: keadaan wajar (cadangan .env dipakai), tanpa catatan log.
        if (! is_string($jalur) || $jalur === '' || ! is_file($jalur)) {
            return null;
        }

        try {
            // Berkas ADA tetapi tidak terbaca (mis. izin 0600 oleh pemilik lain di produksi): dicatat, bukan senyap.
            if (! is_readable($jalur)) {
                throw new \RuntimeException('Berkas kebijakan privasi tidak terbaca: '.$jalur);
            }
            $isi = file_get_contents($jalur);
            if (! is_string($isi)) {
                throw new \RuntimeException('Berkas kebijakan privasi gagal dibaca: '.$jalur);
            }
            $isi = preg_replace('/^\xEF\xBB\xBF/', '', $isi) ?? $isi;
            if (trim($isi) === '') {
                return null;
            }
            if (! mb_check_encoding($isi, 'UTF-8')) {
                throw new \UnexpectedValueException('Berkas kebijakan privasi bukan UTF-8.');
            }

            return self::render($isi);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Null bila hasil render tidak memuat teks sama sekali (lihat docblock kelas). */
    private static function render(string $markdown): ?self
    {
        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            // Baris yang dipisah satu baris baru (alamat dan kontak di bagian 12) harus tampil sebagai baris terpisah.
            'renderer' => ['soft_break' => "<br>\n"],
            // Tautan ke host lain dibuka di tab baru dengan rel noopener noreferrer; mailto:, jangkar (#...), dan tautan
            // relatif tidak punya host, jadi tidak disentuh.
            'external_link' => [
                'internal_hosts' => array_values(array_filter([parse_url((string) config('app.url'), PHP_URL_HOST)])),
                'open_in_new_window' => true,
            ],
            // Hanya id pada judul (tanpa tanda pilin ¶ yang akan menambah teks) sebagai sasaran daftar isi.
            'heading_permalink' => [
                'min_heading_level' => 1,
                'max_heading_level' => 2,
                'insert' => 'none',
                'apply_id_to_heading' => true,
                'id_prefix' => 'bagian',
            ],
        ], [new ExternalLinkExtension, new HeadingPermalinkExtension]);

        // H1 pertama menjadi judul halaman (dicetak Blade dengan gaya judul lama); isinya tidak lagi ada di badan.
        $judul = self::JUDUL_BAWAAN;
        if (preg_match('#<h1(?:\s[^>]*)?>(.*?)</h1>\s*#s', $html, $h1, PREG_OFFSET_CAPTURE) === 1) {
            $judul = self::teksPolos($h1[1][0]) ?: self::JUDUL_BAWAAN;
            $html = substr_replace($html, '', $h1[0][1], strlen($h1[0][0]));
        }
        // Halaman harus punya tepat satu H1: H1 tambahan di berkas (kalau pemilik menulis lebih dari satu) diturunkan menjadi H2.
        $html = (string) preg_replace(['#<h1(?=[\s>])#', '#</h1>#'], ['<h2', '</h2>'], $html);

        // Berkas tidak kosong tetapi tanpa teks sesudah dirender (hanya komentar HTML, <script>, <img>, atau hanya H1): jangan
        // menayangkan halaman kosong; perlakukan seperti berkas kosong supaya cadangan .env atau "sedang disiapkan" dipakai.
        if (self::teksPolos($html) === '') {
            return null;
        }

        $daftarIsi = [];
        if (preg_match_all('#<h2 id="([^"]+)">(.*?)</h2>#s', $html, $h2, PREG_SET_ORDER) > 0) {
            foreach ($h2 as $judulBagian) {
                $teksJudul = self::teksPolos($judulBagian[2]);
                // Judul bagian tanpa teks (mis. "##" kosong) tidak menjadi tautan daftar isi yang kosong (tinggi 44 px tanpa kata).
                if ($teksJudul !== '') {
                    $daftarIsi[] = ['id' => $judulBagian[1], 'judul' => $teksJudul];
                }
            }
        }

        return new self(self::SUMBER_BERKAS, $judul, self::deskripsi($html), html: $html, daftarIsi: $daftarIsi);
    }

    /** Deskripsi dari paragraf pembuka (sebelum bagian 1), bukan dari baris "Berlaku sejak". */
    private static function deskripsi(string $html): string
    {
        $pembuka = Str::before($html, '<h2');
        preg_match_all('#<p>(.*?)</p>#s', $pembuka, $paragraf);

        foreach ($paragraf[1] as $isi) {
            $teks = self::teksPolos($isi);
            if ($teks !== '' && ! str_starts_with(mb_strtolower($teks), 'berlaku sejak')) {
                return Str::limit($teks, self::BATAS_DESKRIPSI - 1, '…', preserveWords: true);
            }
        }

        return self::DESKRIPSI_BAWAAN;
    }

    private static function teksPolos(string $html): string
    {
        $teks = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $teks));
    }
}
