<?php

namespace App\Mail;

use App\Models\FmsOutbox;
use App\Services\Fms\FmsTargetHold;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * L-7 (butir e): email ringkasan "ada baris outbox FMS yang perlu ditinjau" untuk finance. Hanya hitungan per alasan dan per target,
 * tanggal baris tertua, dan tautan ke halaman admin: TIDAK memuat kode transaksi, order_id, nominal, catatan, nama, email, atau NPWP
 * pembeli (finance membuka halaman admin, yang hanya dapat dibuka admin).
 *
 * SENGAJA bukan ShouldQueue (seperti LoginLinkMail): dikirim sinkron dari perintah fms:notify-review, supaya kegagalan pengiriman
 * terlihat oleh perintah (yang lalu melepas penanda dan mencoba lagi) dan tidak bersaing dengan antrean email transaksi
 * (worker produksi hanya memproses 1 job per menit).
 *
 * L-7c (U-39 sebagian): bagian "Target ditahan" memuat HANYA nama target dan kode sebab tetap (KREDENSIAL_DITOLAK atau URL_TARGET_SALAH)
 * beserta label tetap buatan LMS: tanpa status HTTP, jumlah baris, URL, host, Key ID, sidik, atau data pembeli.
 */
class FmsReviewSummaryMail extends Mailable
{
    /** Teks pendek untuk alasan_kode (kode aslinya tetap ditampilkan di samping). */
    public const REASON_LABELS = [
        FmsOutbox::REASON_DUPLICATE_PAYMENT => 'Pembayaran ganda',
        FmsOutbox::REASON_NEEDS_REVIEW => 'Ditandai perlu tinjauan di D3',
        FmsOutbox::REASON_MANUAL_PAYMENT => 'Pelunasan manual',
        FmsOutbox::REASON_PRODUCT_CODE_MISSING => 'Kode produk FMS belum diisi',
        FmsOutbox::REASON_OVER_LIMIT => 'Nominal di atas batas',
        FmsOutbox::REASON_ACCESS_PERIOD_MISSING => 'Periode akses perlu persetujuan finance',
        FmsOutbox::REASON_BUNDLE_SPLIT_INVALID => 'Pembagian harga bundle tidak sah',
        FmsOutbox::REASON_GROSS_AMOUNT_INVALID => 'Nominal pembayaran meragukan',
        FmsOutbox::REASON_FMS_NO_RECEIPT => 'FMS menjawab tanpa nomor kwitansi',
        FmsOutbox::REASON_FMS_REJECTED => 'Ditolak FMS',
        FmsOutbox::REASON_FMS_CONFLICT => 'FMS sudah punya kwitansi dengan isi berbeda (409)',
    ];

    /**
     * @param  array<string, int>  $byReason  alasan_kode => jumlah baris penjualan
     * @param  array<string, int>  $byTarget  target => jumlah baris penjualan
     * @param  array<string, string>  $holds  L-7c: target yang sedang ditahan => kode sebab (FmsTargetHold::CODES); kosong = tidak ada
     */
    public function __construct(
        public array $byReason,
        public array $byTarget,
        public int $internalReviews,
        public int $total,
        public ?CarbonInterface $oldest,
        public string $url,
        public array $holds = [],
    ) {}

    public function envelope(): Envelope
    {
        // Tanpa penahanan: subjek persis seperti sebelum L-7c (dikunci tes). Hanya penahanan: "N target ditahan"; keduanya: gabungan.
        $held = count($this->holds);

        $subject = match (true) {
            $held === 0 => "Outbox FMS: {$this->total} baris perlu ditinjau",
            $this->total === 0 => "Outbox FMS: {$held} target ditahan",
            default => "Outbox FMS: {$this->total} baris perlu ditinjau, {$held} target ditahan",
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.fms-review-summary', with: [
            'rows' => $this->reasonRows(),
            'byTarget' => $this->byTarget,
            'internalReviews' => $this->internalReviews,
            'holdRows' => $this->holdRows(),
            'total' => $this->total,
            // Nama berbeda dari properti publik $oldest: properti publik Mailable otomatis ikut ke view dan menimpa data 'with'.
            'oldestLabel' => $this->oldest === null ? null : $this->oldest->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i').' WIB',
            'url' => $this->url,
        ]);
    }

    /**
     * L-7c: target yang ditahan: nama target, kode sebab, dan label tetap (urut nama target). Kode yang tidak dikenal jatuh ke sebab kredensial.
     *
     * @return list<array{target: string, code: string, label: string}>
     */
    private function holdRows(): array
    {
        $rows = [];
        $holds = $this->holds;
        ksort($holds);

        foreach ($holds as $target => $code) {
            $cause = array_search((string) $code, FmsTargetHold::CODES, true);
            $cause = $cause === false ? FmsTargetHold::CAUSE_CREDENTIAL : $cause;
            $rows[] = ['target' => (string) $target, 'code' => FmsTargetHold::codeFor($cause), 'label' => FmsTargetHold::labelFor($cause)];
        }

        return $rows;
    }

    /** @return list<array{code: string, label: string, count: int}> */
    private function reasonRows(): array
    {
        $rows = [];

        foreach ($this->byReason as $code => $count) {
            $code = (string) $code;
            // Alasan jawaban FMS (PERIOD_CLOSED dan sejenisnya) berbagi satu teks; kodenya tetap tampil.
            $label = self::REASON_LABELS[$code] ?? (FmsOutbox::isFmsRejectionReason($code) ? 'Ditolak FMS' : 'Perlu ditinjau');
            $rows[] = ['code' => $code, 'label' => $label, 'count' => (int) $count];
        }

        return $rows;
    }
}
