<?php

namespace App\Mail;

use App\Models\FmsOutbox;
use App\Services\Fms\FmsReceiptEmailCodes;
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
 *
 * L-8 email: bagian "Email kwitansi gagal" memuat HANYA hitungan per kode galat (daftar tertutup FmsReceiptEmailCodes), label tetap buatan
 * LMS, dan tanggal baris tertua: tanpa nama, email, kode transaksi, atau nominal. Subjek lama utuh bila tidak ada baris gagal.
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

    /** Teks pendek untuk kode galat email kwitansi (L-8 email); kode lain jatuh ke teks umum dan kodenya tetap tampil di samping. */
    public const RECEIPT_LABELS = [
        'KIRIM_TIDAK_PASTI' => 'Proses mati atau koneksi putus saat mengirim: email mungkin terkirim, tidak dikirim ulang',
        'PERCOBAAN_HABIS' => 'Enam percobaan habis',
        'SMTP_GAGAL' => 'Server surat menolak atau tidak terjangkau',
        'KIRIM_GALAT' => 'Pengiriman email melempar galat',
        'FMS_403_IZIN' => 'Kunci FMS tidak punya izin baca kwitansi',
        'FMS_401_AUTH' => 'Kredensial FMS ditolak',
        'FMS_404_BELUM_ADA' => 'Kwitansi belum ada di FMS',
        'NOMOR_TIDAK_COCOK' => 'Nomor pada PDF tidak sama dengan nomor kwitansi',
        'PDF_KOSONG' => 'PDF dari FMS kosong',
        'PDF_BASE64_RUSAK' => 'PDF dari FMS rusak',
        'PDF_TERLALU_BESAR' => 'PDF dari FMS lebih dari 2 MB',
        'PDF_BUKAN_PDF' => 'Berkas dari FMS bukan PDF',
        'EMAIL_TIDAK_SAH' => 'Email pembeli tidak sah',
        'PENGGUNA_HILANG' => 'Akun pembeli tidak ada',
        'KELAS_HILANG' => 'Kelas pada transaksi tidak ada',
    ];

    /**
     * @param  array<string, int>  $byReason  alasan_kode => jumlah baris penjualan
     * @param  array<string, int>  $byTarget  target => jumlah baris penjualan
     * @param  array<string, string>  $holds  L-7c: target yang sedang ditahan => kode sebab (FmsTargetHold::CODES); kosong = tidak ada
     * @param  array<string, int>  $receiptFailed  L-8 email: kode galat => jumlah baris email kwitansi yang gagal; kosong = tidak ada
     * @param  CarbonInterface|null  $receiptOldest  L-8 email: waktu baris email kwitansi tertua yang gagal dibuat
     */
    public function __construct(
        public array $byReason,
        public array $byTarget,
        public int $internalReviews,
        public int $total,
        public ?CarbonInterface $oldest,
        public string $url,
        public array $holds = [],
        public array $receiptFailed = [],
        public ?CarbonInterface $receiptOldest = null,
    ) {}

    public function envelope(): Envelope
    {
        // Tanpa penahanan dan tanpa email kwitansi gagal: subjek persis seperti sebelum L-7c (dikunci tes). Hanya penahanan: "N target
        // ditahan"; hanya email kwitansi: "N email kwitansi gagal"; gabungan: bagian-bagian itu dipisah koma.
        $held = count($this->holds);
        $receipt = array_sum($this->receiptFailed);

        $parts = [];

        if ($this->total > 0 || ($held === 0 && $receipt === 0)) {
            $parts[] = "{$this->total} baris perlu ditinjau";
        }

        if ($held > 0) {
            $parts[] = "{$held} target ditahan";
        }

        if ($receipt > 0) {
            $parts[] = "{$receipt} email kwitansi gagal";
        }

        return new Envelope(subject: 'Outbox FMS: '.implode(', ', $parts));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.fms-review-summary', with: [
            'rows' => $this->reasonRows(),
            'byTarget' => $this->byTarget,
            'internalReviews' => $this->internalReviews,
            'holdRows' => $this->holdRows(),
            'receiptRows' => $this->receiptRows(),
            'receiptTotal' => (int) array_sum($this->receiptFailed),
            'receiptOldestLabel' => $this->receiptOldest === null ? null : $this->receiptOldest->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i').' WIB',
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

    /**
     * L-8 email: baris email kwitansi yang gagal: kode galat (daftar tertutup), label tetap, dan jumlah. Kode di luar daftar tertutup
     * diganti TIDAK_DIKENAL: tidak ada teks bebas yang masuk ke email.
     *
     * @return list<array{code: string, label: string, count: int}>
     */
    private function receiptRows(): array
    {
        $rows = [];
        $failed = $this->receiptFailed;
        ksort($failed);

        foreach ($failed as $code => $count) {
            $code = FmsReceiptEmailCodes::isValid((string) $code) ? (string) $code : 'TIDAK_DIKENAL';
            $rows[] = ['code' => $code, 'label' => self::RECEIPT_LABELS[$code] ?? 'Email kwitansi gagal', 'count' => (int) $count];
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
