<?php

namespace Tests\Feature\Fms\Concerns;

use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsReceiptEmailReport;
use App\Services\Fms\FmsReceiptEmailSender;
use Illuminate\Support\Carbon;

/**
 * L-8 email: bahan tes perintah kirim email kwitansi. Transaksi dilunasi lewat alur NYATA (webhook Midtrans palsu) sehingga baris outbox
 * ditulis observer; pengirim outbox sungguhan mengirimnya ke FMS tiruan (nomor kwitansi seri KW-LMS-); baris fms_receipt_emails dibuat
 * langsung (planner milik pelaksana lain; yang diuji di sini adalah perintahnya).
 *
 * Waktu dibekukan di 13 Januari 2027 03.00 UTC dan dimajukan dengan maju(); tearDown mengembalikannya.
 */
trait MembuatBarisEmailKwitansi
{
    use EnsuresFmsL7Schema;
    use FakesFmsReceiptPdf;

    protected function siapkanKwitansi(array $send = ['produksi'], ?array $targets = null): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->ensureFmsL7Schema();
        $this->setUpFms();
        $this->fakeReceiptFms();
        $this->enableReceiptEmail($send, $targets);
        $this->pasangEmailUji();
    }

    protected function bersihkanKwitansi(): void
    {
        Carbon::setTestNow();
    }

    protected function maju(int $detik): void
    {
        Carbon::setTestNow(Carbon::now()->addSeconds($detik));
    }

    /** Pengirim outbox sungguhan (POST ke FMS tiruan): baris 'menunggu' menjadi 'terkirim' dengan nomor kwitansi. */
    protected function kirimOutbox(): void
    {
        app(FmsOutboxSender::class)->run();
    }

    /**
     * Transaksi lunas (alur nyata) dan baris email kwitansi 'menunggu' yang dibuat "saat lunas" (created_at = sekarang).
     * $kirimOutbox = outbox ikut dikirim ke FMS tiruan (nomor kwitansi tersedia).
     *
     * @return array{0: Transaction, 1: FmsReceiptEmail}
     */
    protected function lunasDenganBaris(bool $kirimOutbox = true, array $course = [], ?User $pembeli = null, string $gross = '150000.00', array $baris = []): array
    {
        $transaksi = $this->queueSale($gross, $course, $pembeli);

        if ($kirimOutbox) {
            $this->kirimOutbox();
        }

        return [$transaksi->fresh(), $this->barisUntuk($transaksi, $baris)];
    }

    /**
     * Baris email kwitansi 'menunggu' untuk transaksi ini (seperti yang dibuat planner saat lunas), dengan atribut yang diminta tes.
     * Sejak planner (FmsReceiptEmailPlanner, dipanggil CheckoutService saat lunas) ada, pelunasan lewat alur nyata sudah membuat barisnya
     * sendiri (kunci unik transaction_id): baris itu dibuang lebih dulu supaya tes mengendalikan keadaan awal baris sepenuhnya.
     */
    protected function barisUntuk(Transaction $transaksi, array $atribut = []): FmsReceiptEmail
    {
        FmsReceiptEmail::where('transaction_id', $transaksi->id)->delete();

        return FmsReceiptEmail::create($atribut + ['transaction_id' => $transaksi->id, 'status' => 'menunggu', 'next_attempt_at' => now()])->fresh();
    }

    protected function jalankan(?int $limit = null, ?int $detik = null, bool $dryRun = false, ?int $anggaranWaktu = null): FmsReceiptEmailReport
    {
        return app(FmsReceiptEmailSender::class)->run($limit, $detik, $dryRun, $anggaranWaktu);
    }

    protected function segar(FmsReceiptEmail $baris): FmsReceiptEmail
    {
        return $baris->fresh();
    }

    /** Baris outbox 'sale' target kwitansi (dengan nomor kwitansi bila sudah terkirim). */
    protected function outboxKwitansi(Transaction $transaksi, string $target = 'produksi'): FmsOutbox
    {
        return $this->saleRow($transaksi, $target)->fresh();
    }
}
