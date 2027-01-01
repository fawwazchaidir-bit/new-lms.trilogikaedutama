<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * L-8 email: satu baris per transaksi lunas yang email pembelinya diurus jalur kwitansi FMS (tabel fms_receipt_emails).
 *
 * Mesin status (semua transisi otomatis hanya di perintah fms:send-receipt-email; lihat FmsReceiptEmailSender):
 *  - menunggu             : belum ada email konfirmasi;
 *  - konfirmasi_terkirim  : email konfirmasi TANPA lampiran sudah keluar (batas tunggu PDF terlewati), kwitansi menyusul;
 *  - terkirim             : email yang membawa PDF sudah keluar (final);
 *  - gagal                : data rusak atau percobaan habis (tindak lanjut admin: "Kirim ulang email");
 *  - dilewati             : transaksi tidak layak atau jalur lama dipakai (final; tidak ada transisi keluar).
 *
 * confirmation_sent_at dan receipt_sent_at adalah PENANDA KIRIM yang diisi SEBELUM email dikirim (paling banyak sekali): bila proses
 * mati di antara penanda dan kirim, baris dimajukan tanpa kirim ulang (kode KIRIM_TIDAK_PASTI), bukan dikirim dua kali.
 *
 * Tanpa foreign key dan tanpa kolom user_id (lihat migrasinya): pembeli dibaca dari transactions.user_id saat kirim. Baris tidak
 * pernah memuat nama, email, atau isi PDF.
 */
class FmsReceiptEmail extends Model
{
    public const STATUS_PENDING = 'menunggu';

    public const STATUS_CONFIRMED = 'konfirmasi_terkirim';

    public const STATUS_SENT = 'terkirim';

    public const STATUS_FAILED = 'gagal';

    public const STATUS_SKIPPED = 'dilewati';

    /** Status yang masih dikerjakan perintah. */
    public const ACTIVE = [
        self::STATUS_PENDING,
        self::STATUS_CONFIRMED,
    ];

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_CONFIRMED,
        self::STATUS_SENT,
        self::STATUS_FAILED,
        self::STATUS_SKIPPED,
    ];

    protected $table = 'fms_receipt_emails';

    protected $fillable = [
        'transaction_id',
        'status',
        'attempts',
        'next_attempt_at',
        'confirmation_sent_at',
        'receipt_sent_at',
        'last_error',
        'locked_until',
        'last_attempt_at',
        'receipt_number',
        'enrollment_ids',
        'fallback_sent_at',
        'finance_notified_at',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'attempts' => 0,
    ];

    protected $casts = [
        'transaction_id' => 'integer',
        'attempts' => 'integer',
        'next_attempt_at' => 'datetime',
        'confirmation_sent_at' => 'datetime',
        'receipt_sent_at' => 'datetime',
        'locked_until' => 'datetime',
        'last_attempt_at' => 'datetime',
        'fallback_sent_at' => 'datetime',
        'finance_notified_at' => 'datetime',
    ];

    /** Baris yang masih dikerjakan perintah (menunggu atau konfirmasi_terkirim). */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn($query->qualifyColumn('status'), self::ACTIVE);
    }

    /**
     * Baris aktif yang email berikutnya BELUM ditandai terkirim: menunggu tanpa penanda konfirmasi, atau konfirmasi_terkirim tanpa
     * penanda kwitansi. Syarat ini wajib di kueri kandidat DAN di UPDATE klaim: baris dengan penanda terisi (proses mati antara
     * penanda dan kirim) tidak boleh dikirim ulang.
     */
    public function scopeBelumDikirim(Builder $query): Builder
    {
        $status = $query->qualifyColumn('status');
        $konfirmasi = $query->qualifyColumn('confirmation_sent_at');
        $kwitansi = $query->qualifyColumn('receipt_sent_at');

        return $query->where(function (Builder $q) use ($status, $konfirmasi, $kwitansi) {
            $q->where(fn (Builder $a) => $a->where($status, self::STATUS_PENDING)->whereNull($konfirmasi))
                ->orWhere(fn (Builder $b) => $b->where($status, self::STATUS_CONFIRMED)->whereNull($kwitansi));
        });
    }

    /**
     * Baris aktif yang penanda kirimnya terisi tetapi statusnya belum maju (kebalikan scopeBelumDikirim): proses mati di antara penanda
     * dan hasil kirim. Perintah memajukan statusnya TANPA kirim ulang (kode KIRIM_TIDAK_PASTI).
     */
    public function scopeTerputus(Builder $query): Builder
    {
        $status = $query->qualifyColumn('status');
        $konfirmasi = $query->qualifyColumn('confirmation_sent_at');
        $kwitansi = $query->qualifyColumn('receipt_sent_at');

        return $query->where(function (Builder $q) use ($status, $konfirmasi, $kwitansi) {
            $q->where(fn (Builder $a) => $a->where($status, self::STATUS_PENDING)->whereNotNull($konfirmasi))
                ->orWhere(fn (Builder $b) => $b->where($status, self::STATUS_CONFIRMED)->whereNotNull($kwitansi));
        });
    }

    /** Baris yang sewa klaimnya kosong atau sudah lewat pada $now. */
    public function scopeSewaBebas(Builder $query, \DateTimeInterface $now): Builder
    {
        $kolom = $query->qualifyColumn('locked_until');

        return $query->where(fn (Builder $q) => $q->whereNull($kolom)->orWhere($kolom, '<', $now));
    }

    /** Baris aktif yang penanda kirimnya terisi tetapi statusnya belum maju (kebalikan scopeBelumDikirim): proses mati di tengah. */
    public function isInterrupted(): bool
    {
        return ($this->status === self::STATUS_PENDING && $this->confirmation_sent_at !== null)
            || ($this->status === self::STATUS_CONFIRMED && $this->receipt_sent_at !== null);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    /**
     * Id enrollment yang BARU dibuat atau diaktifkan kembali saat lunas (dicatat planner). null = tidak diketahui (dipakai email lama
     * pengganti: seluruh kursus transaksi); [] = tidak ada (perpanjangan akses aktif: tidak ada "Selamat Bergabung").
     *
     * @return list<int>|null
     */
    public function enrollmentIds(): ?array
    {
        $raw = $this->getAttribute('enrollment_ids');

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return null;
        }

        return array_values(array_map('intval', array_filter($decoded, 'is_numeric')));
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }
}
