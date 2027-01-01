<?php

namespace App\Mail;

use App\Services\Fms\KonfirmasiPendaftaran;
use Illuminate\Contracts\Queue\Factory as AntreanFactory;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use LogicException;

/**
 * L-8 email: "Pendaftaran Anda terkonfirmasi" (akses kelas + kwitansi resmi FMS sebagai lampiran PDF).
 *
 * SENGAJA bukan ShouldQueue, dan antrean DITOLAK: lampiran PDF memuat data pembayaran, sedangkan antrean database menyimpan payload job di
 * tabel `jobs`. PDF hanya boleh hidup di memori proses pengirim (Attachment::fromData) dan tidak pernah ditulis ke disk, database, atau log.
 * Dikirim SINKRON oleh perintah fms:send-receipt-email (Mail::to(...)->send()). Tiga pintu antrean ditutup: queue(), later(), dan serialize()
 * (jalur lain seperti Bus atau Notification yang mencoba menyerialkan Mailable ikut gagal keras, bukan diam-diam menulis PDF ke tabel job).
 *
 * $pdf null = email konfirmasi TANPA lampiran (batas tunggu PDF terlewati): kalimat "Kwitansi resmi akan kami kirim dalam email terpisah."
 * Properti SENGAJA protected: properti publik Mailable otomatis ikut ke data view, dan tidak ada alasan membawa byte PDF ke templat.
 */
class PendaftaranTerkonfirmasiMail extends Mailable
{
    /** Subjek dipotong supaya tetap terbaca di daftar kotak masuk (judul sangat panjang). */
    public const BATAS_JUDUL_SUBJEK = 90;

    public function __construct(protected KonfirmasiPendaftaran $konfirmasi, protected ?string $pdf = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Pendaftaran terkonfirmasi – '.mb_strimwidth($this->konfirmasi->judul, 0, self::BATAS_JUDUL_SUBJEK, '...'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.fms.pendaftaran-terkonfirmasi',
            text: 'emails.fms.pendaftaran-terkonfirmasi-teks',
            with: $this->konfirmasi->dataTampilan($this->pdf === null ? null : strlen($this->pdf)),
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        if ($this->pdf === null) {
            return [];
        }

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

    private const PESAN_ANTREAN = 'PendaftaranTerkonfirmasiMail tidak boleh diantrekan atau diserialkan: lampiran PDF tidak boleh masuk tabel jobs.';
}
