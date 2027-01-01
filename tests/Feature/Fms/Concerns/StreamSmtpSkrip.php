<?php

namespace Tests\Feature\Fms\Concerns;

use Symfony\Component\Mailer\Transport\Smtp\Stream\AbstractStream;

/**
 * L-8 email: aliran SMTP berskrip untuk SmtpTransport Symfony SUNGGUHAN (bukan transport tiruan): balasan server dibaca berurutan dari
 * daftar yang disiapkan tes, sedangkan semua yang ditulis transport dicatat. Habisnya daftar sama dengan server yang memutus koneksi,
 * jadi galat, pesan galat, dan log debug yang diperiksa pengirim adalah yang dihasilkan Symfony sendiri (bukan rekaan tes). Dipakai
 * untuk membuktikan perbedaan "pasti belum terkirim" dan "mungkin sudah diterima server".
 *
 * Urutan balasan SmtpTransport (HELO, bukan EHLO): salam 220, HELO 250, MAIL FROM 250, RCPT TO 250, DATA 354, akhir data 250.
 */
final class StreamSmtpSkrip extends AbstractStream
{
    /** Semua byte yang ditulis transport, berurutan. */
    public string $tertulis = '';

    /** @param  list<string>  $balasan  balasan server berurutan, tanpa CRLF */
    public function __construct(private readonly array $balasan) {}

    public function initialize(): void
    {
        $this->in = fopen('php://memory', 'w+b');
        $this->out = fopen('php://memory', 'w+b');
        fwrite($this->out, $this->balasan === [] ? '' : implode("\r\n", $this->balasan)."\r\n");
        rewind($this->out);
    }

    public function write(string $bytes, bool $debug = true): void
    {
        $this->tertulis .= $bytes;

        parent::write($bytes, $debug);
    }

    /** Apakah transport sudah menulis SELURUH pesan sampai terminator akhir data (server menerima isi lengkap, sudah membalas atau belum). */
    public function pesanLengkapTiba(): bool
    {
        return str_contains($this->tertulis, "\r\n.\r\n");
    }

    /** Apakah server benar-benar MENERIMA pesan: isi lengkap tiba dan balasan ke-6 (akhir data) berupa 250. */
    public function serverMenerima(): bool
    {
        return $this->pesanLengkapTiba() && str_starts_with($this->balasan[5] ?? '', '250');
    }

    public function perintahDataDikirim(): bool
    {
        return str_contains($this->tertulis, "DATA\r\n");
    }

    protected function getReadConnectionDescription(): string
    {
        return 'smtp-skrip.example.test:25';
    }
}
