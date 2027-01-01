<?php

namespace App\Mail;

use App\Services\Fms\KonfirmasiPendaftaran;
use Illuminate\Contracts\Queue\Factory as AntreanFactory;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use InvalidArgumentException;
use LogicException;

/**
 * L-8 email: kwitansi susulan. Hanya kwitansi: dikirim setelah email konfirmasi tanpa lampiran, begitu PDF dari FMS tersedia.
 * Aturan lampiran dan antrean sama dengan PendaftaranTerkonfirmasiMail (PDF dari memori saja; queue(), later(), dan serialize() ditolak).
 * Nomor kwitansi dan PDF WAJIB ada: email ini tidak punya arti tanpa keduanya.
 */
class KwitansiSusulanMail extends Mailable
{
    public function __construct(protected KonfirmasiPendaftaran $konfirmasi, protected string $pdf)
    {
        if ($konfirmasi->nomorKwitansi === null || $pdf === '') {
            throw new InvalidArgumentException('Kwitansi susulan membutuhkan nomor kwitansi dan PDF.');
        }
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Kwitansi '.$this->konfirmasi->nomorKwitansi.' – '.mb_strimwidth($this->konfirmasi->judul, 0, PendaftaranTerkonfirmasiMail::BATAS_JUDUL_SUBJEK, '...'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.fms.kwitansi-susulan',
            text: 'emails.fms.kwitansi-susulan-teks',
            with: $this->konfirmasi->dataTampilan(strlen($this->pdf)),
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $pdf = $this->pdf;

        return [Attachment::fromData(fn () => $pdf, $this->konfirmasi->namaBerkas())->withMime('application/pdf')];
    }

    public function queue(AntreanFactory $queue)
    {
        throw new LogicException(self::PESAN_ANTREAN);
    }

    public function later($delay, AntreanFactory $queue)
    {
        throw new LogicException(self::PESAN_ANTREAN);
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new LogicException(self::PESAN_ANTREAN);
    }

    private const PESAN_ANTREAN = 'KwitansiSusulanMail tidak boleh diantrekan atau diserialkan: lampiran PDF tidak boleh masuk tabel jobs.';
}
