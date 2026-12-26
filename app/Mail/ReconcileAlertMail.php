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
    ];

    /**
     * @param  list<array{code: string, category: string}>  $findings
     */
    public function __construct(public array $findings, public string $url) {}

    public function envelope(): Envelope
    {
        $codes = count(array_unique(array_column($this->findings, 'code')));

        return new Envelope(subject: "Rekonsiliasi Midtrans: {$codes} transaksi perlu perhatian");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.reconcile-alert', with: [
            'rows' => array_map(
                fn (array $finding) => $finding + ['label' => self::LABELS[$finding['category']] ?? 'Perlu perhatian'],
                $this->findings,
            ),
            'total' => count(array_unique(array_column($this->findings, 'code'))),
            // Nama berbeda dari properti publik $url: properti publik Mailable otomatis ikut ke view dan menimpa data 'with'.
            'tautan' => $this->url,
        ]);
    }
}
