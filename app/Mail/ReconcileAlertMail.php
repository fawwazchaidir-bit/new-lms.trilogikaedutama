<?php

namespace App\Mail;

use App\Services\ReconcileAlert;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * L-17 (2.2): email ringkas dari rekonsiliasi terjadwal. HANYA kode transaksi, kategori, dan label tetap buatan LMS: TIDAK memuat
 * nama, email, user_id, nominal, ataupun isi respons Midtrans pembeli (admin membuka halaman Pembayaran untuk rinciannya, yang hanya
 * dapat dibuka admin).
 *
 * SENGAJA bukan ShouldQueue (seperti FmsReviewSummaryMail dan LoginLinkMail): dikirim sinkron dari perintah, supaya kegagalan
 * pengiriman terlihat oleh ReconcileAlert (yang melepas penahan dan mencoba lagi) dan tidak bersaing dengan antrean email transaksi
 * (worker produksi hanya memproses 1 job per menit).
 */
class ReconcileAlertMail extends Mailable
{
    /** Teks tetap per kategori (kodenya tetap tampil di sampingnya). */
    public const LABELS = [
        ReconcileAlert::DITERAPKAN => 'Dilunasi oleh rekonsiliasi: notifikasi Midtrans untuk kode ini tidak sampai atau gagal diproses',
        ReconcileAlert::SELISIH => 'Lunas di Midtrans, nominal berbeda dengan LMS: tinjau manual',
        ReconcileAlert::GANDA => 'Beberapa kode satu transaksi lunas (uang masuk dua kali): tinjau manual',
        ReconcileAlert::PERLU_TINJAUAN => 'Lunas di Midtrans, transaksi ditandai perlu tinjauan: tinjau manual',
        ReconcileAlert::TERPOTONG => 'Pemeriksaan per jam terpotong: transaksi pending melebihi batas --limit, jadi yang TERTUA tidak diperiksa. Naikkan --limit pada baris cron (paling banyak 500) atau periksa manual (dry-run --days=3)',
    ];

    /**
     * @param  list<array{code: string, category: string}>  $findings
     */
    public function __construct(public array $findings, public string $url) {}

    /** Jumlah transaksi berbeda yang diperingatkan (temuan "terpotong" bukan transaksi). */
    private function jumlahTransaksi(): int
    {
        $transaksi = array_filter($this->findings, fn (array $finding) => $finding['category'] !== ReconcileAlert::TERPOTONG);

        return count(array_unique(array_column($transaksi, 'code')));
    }

    public function envelope(): Envelope
    {
        $codes = $this->jumlahTransaksi();

        return new Envelope(subject: $codes > 0
            ? "Rekonsiliasi Midtrans: {$codes} transaksi perlu perhatian"
            : 'Rekonsiliasi Midtrans: pemeriksaan per jam terpotong');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.reconcile-alert', with: [
            'rows' => array_map(
                fn (array $finding) => $finding + ['label' => self::LABELS[$finding['category']] ?? 'Perlu perhatian'],
                $this->findings,
            ),
            'total' => $this->jumlahTransaksi(),
            // Nama berbeda dari properti publik $url: properti publik Mailable otomatis ikut ke view dan menimpa data 'with'.
            'tautan' => $this->url,
        ]);
    }
}
