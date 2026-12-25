<?php

namespace App\Models;

use App\Services\Fms\PostPurchasePeriodResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * L-1: baris antrean keluar penjualan LMS ke FMS (tabel fms_outbox). Satu baris per (transaksi, target, dedupe_key).
 *
 * Dua jenis (kolom kind):
 *  - 'sale'   : penjualan yang dikirim ke FMS (payload beku, dikirim fms:send-outbox);
 *  - 'review' : entri tinjauan INTERNAL yang tidak pernah dikirim (mis. pembayaran ganda yang datang sesudah penjualan
 *               terkirim), selalu berstatus perlu_ditinjau dan bertarget konstan '*'.
 *
 * transaction_id sengaja tanpa foreign key (lihat migrasi): baris tetap ada walau transaksinya dihapus, jadi relasi
 * transaction() bisa menghasilkan null.
 */
class FmsOutbox extends Model
{
    protected $table = 'fms_outbox';

    // ------------------------------------------------------------------ jenis

    public const KIND_SALE = 'sale';

    public const KIND_REVIEW = 'review';

    /** Target entri tinjauan: tidak dikirim ke target mana pun. */
    public const TARGET_REVIEW = '*';

    /** dedupe_key baris penjualan (satu per transaksi dan target). */
    public const DEDUPE_SALE = 'sale';

    // ------------------------------------------------------------------ status

    public const STATUS_PENDING = 'menunggu';

    public const STATUS_SENT = 'terkirim';

    /** 401/400/403 dari FMS (konfigurasi): berhenti sampai diperbaiki. */
    public const STATUS_FAILED = 'gagal';

    /** Tidak dikirim otomatis; admin dan finance memutuskan. */
    public const STATUS_NEEDS_REVIEW = 'perlu_ditinjau';

    /**
     * L-7: selesai ditinjau TANPA kwitansi (mis. uangnya direfund). FINAL: tidak pernah dikirim dan tidak ada tindakan yang
     * membukanya lagi. Hanya tindakan admin "Tutup tanpa kwitansi" yang menulisnya.
     */
    public const STATUS_CLOSED = 'ditutup';

    /** Empat status awal (L-1 sampai L-6). Daftar ini sengaja TIDAK memuat 'ditutup': lihat ALL_STATUSES. */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_SENT,
        self::STATUS_FAILED,
        self::STATUS_NEEDS_REVIEW,
    ];

    /** L-7: seluruh status termasuk 'ditutup' (halaman admin, filter, kartu hitungan). */
    public const ALL_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_SENT,
        self::STATUS_FAILED,
        self::STATUS_NEEDS_REVIEW,
        self::STATUS_CLOSED,
    ];

    /** L-7: status akhir; tidak ada tindakan yang membukanya, dan umur retensi K-U2 dihitung dari sini. */
    public const FINAL_STATUSES = [
        self::STATUS_SENT,
        self::STATUS_CLOSED,
    ];

    // ------------------------------------------------------------------ alasan_kode

    /** D3 menandai transaksi (needs_review_at): nominal tidak cocok dan sebagainya. Catatannya disalin tanpa data pribadi. */
    public const REASON_NEEDS_REVIEW = 'NEEDS_REVIEW';

    /** Pembayaran ganda lewat dua kode (D3). */
    public const REASON_DUPLICATE_PAYMENT = 'DUPLICATE_PAYMENT';

    /** Pelunasan manual oleh admin (tanpa settlement Midtrans). Bawaan kontrak; menunggu keputusan finance. */
    public const REASON_MANUAL_PAYMENT = 'MANUAL_PAYMENT';

    /** Nominal pesanan di atas batas Rp 5.000.000 (e-meterai): ditandai, pembeli tidak ditolak. */
    public const REASON_OVER_LIMIT = 'OVER_LIMIT';

    /** Kursus belum punya kode produk FMS (courses.fms_product_code). */
    public const REASON_PRODUCT_CODE_MISSING = 'PRODUCT_CODE_MISSING';

    /** Periode akses tidak dapat dihitung: durasi kursus kosong atau enrollment lama tanpa batas. */
    public const REASON_ACCESS_PERIOD_MISSING = 'ACCESS_PERIOD_MISSING';

    /** Pembagian harga bundle menghasilkan nilai negatif pada satu item. */
    public const REASON_BUNDLE_SPLIT_INVALID = 'BUNDLE_SPLIT_INVALID';

    /**
     * Tambahan di luar daftar awal: nominal Midtrans pada raw_response tidak ada atau tidak sama dengan nominal ditagih
     * transaksi (di luar pembulatan). Tanpa ini nominal yang meragukan akan terkirim sebagai penjualan.
     */
    public const REASON_GROSS_AMOUNT_INVALID = 'GROSS_AMOUNT_INVALID';

    /** 422 dari FMS dengan reason yang tidak dikenal LMS. */
    public const REASON_FMS_REJECTED = 'FMS_REJECTED';

    /**
     * FMS menjawab 200/201 tetapi nomor kwitansi tidak terbaca di respons (bentuk respons menyimpang dari kontrak). Penjualan
     * kemungkinan besar sudah tercatat di FMS; tidak ditandai terkirim tanpa kwitansi dan tidak diulang (FMS idempoten: pengulangan
     * memutar ulang jawaban yang sama), melainkan perlu ditinjau supaya penyimpangannya terlihat.
     */
    public const REASON_FMS_NO_RECEIPT = 'FMS_NO_RECEIPT';

    /**
     * L-7 (tinjauan F1): 409 LMS_TRANSACTION_CONFLICT dari FMS: kwitansi untuk lms_transaction_id ini SUDAH ada di FMS dengan isi
     * berbeda (kontrak bagian 3: tidak diretry, perlu_ditinjau). Bukan penolakan yang dapat dikirim ulang: isi lain dengan kunci
     * lain hanya menghasilkan 409 lagi. Finance mencocokkannya di Admin FMS, lalu baris ditutup (hanya Tutup). Sengaja di luar
     * FMS_REASONS (daftar reason 422 yang dikunci tes lama) dan isFmsRejectionReason().
     */
    public const REASON_FMS_CONFLICT = 'LMS_TRANSACTION_CONFLICT';

    /**
     * Urutan prioritas bila lebih dari satu alasan berlaku (yang pertama menjadi alasan_kode; semuanya dicatat di
     * alasan_catatan). Alasan dari FMS (422) tidak ikut: mereka menggantikan, bukan bersaing.
     */
    public const REASON_PRIORITY = [
        self::REASON_DUPLICATE_PAYMENT,
        self::REASON_NEEDS_REVIEW,
        self::REASON_MANUAL_PAYMENT,
        self::REASON_PRODUCT_CODE_MISSING,
        self::REASON_OVER_LIMIT,
        self::REASON_ACCESS_PERIOD_MISSING,
        self::REASON_BUNDLE_SPLIT_INVALID,
        self::REASON_GROSS_AMOUNT_INVALID,
    ];

    /** Alasan penolakan 422 yang didefinisikan kontrak bagian 3 (disimpan apa adanya di alasan_kode dan last_reason). */
    public const FMS_REASONS = [
        'PERIOD_CLOSED',
        'PRODUCT_CODE_UNKNOWN',
        'AMOUNT_MISMATCH',
        'AMOUNT_OVER_LIMIT',
        'ACCESS_PERIOD_INVALID',
        'BEFORE_START_DATE',
    ];

    protected $fillable = [
        'transaction_id',
        'target',
        'kind',
        'dedupe_key',
        'status',
        'alasan_kode',
        'alasan_catatan',
        'order_id',
        'midtrans_transaction_id',
        'gross_amount',
        'payload_json',
        'payload_sha256',
        'attempts',
        'next_attempt_at',
        'last_attempt_at',
        'locked_until',
        'last_http_status',
        'last_reason',
        'last_error',
        'receipt_number',
        'sent_at',
        // L-7
        'percobaan_manual',
        'dilepas_at',
        'alasan_disetujui',
        'ditutup_at',
        'ditandai_setelah_kirim_at',
        'ditandai_setelah_kirim_catatan',
        'catatan_backfill',
        'pii_purged_at',
        'finance_notified_at',
        // L-7b: sidik jari konfigurasi target saat FMS menolak kredensialnya (lihat FmsTargetHold); bukan rahasia.
        'sidik_kredensial',
    ];

    // Catatan: kolom L-7 SENGAJA tidak diberi nilai bawaan di $attributes. Baris dibuat di jalur pelunasan (observer) dan kode bisa
    // terpasang sebelum migrasi L-7 dijalankan: INSERT yang menyebut kolom yang belum ada akan membatalkan pelunasan. Nilai bawaan
    // percobaan_manual ada di database (0), dan idempotencyKey() membaca atribut yang tidak ada sebagai 0.

    protected $attributes = [
        'kind' => self::KIND_SALE,
        'dedupe_key' => self::DEDUPE_SALE,
        'status' => self::STATUS_PENDING,
        'gross_amount' => 0,
        'attempts' => 0,
    ];

    protected $casts = [
        'transaction_id' => 'integer',
        'gross_amount' => 'integer',
        'attempts' => 'integer',
        'last_http_status' => 'integer',
        'next_attempt_at' => 'datetime',
        'last_attempt_at' => 'datetime',
        'locked_until' => 'datetime',
        'sent_at' => 'datetime',
        // L-7
        'percobaan_manual' => 'integer',
        'dilepas_at' => 'datetime',
        'ditutup_at' => 'datetime',
        'ditandai_setelah_kirim_at' => 'datetime',
        'pii_purged_at' => 'datetime',
        'finance_notified_at' => 'datetime',
    ];

    /** Alasan dengan prioritas tertinggi dari daftar yang berlaku (null bila kosong atau tidak ada yang dikenal). */
    public static function highestPriorityReason(array $reasons): ?string
    {
        foreach (self::REASON_PRIORITY as $reason) {
            if (in_array($reason, $reasons, true)) {
                return $reason;
            }
        }

        return null;
    }

    /** Nilai alasan_kode yang dikenal LMS (filter dan tampilan halaman admin): alasan internal, alasan dari FMS (422), FMS_REJECTED, FMS_NO_RECEIPT, dan LMS_TRANSACTION_CONFLICT. */
    public static function knownReasons(): array
    {
        return array_values(array_unique(array_merge(self::REASON_PRIORITY, self::FMS_REASONS, [self::REASON_FMS_REJECTED, self::REASON_FMS_NO_RECEIPT, self::REASON_FMS_CONFLICT])));
    }

    /**
     * L-7: alasan jawaban FMS (422 dengan reason, atau FMS_REJECTED): baris itu sudah pernah dilihat FMS dan ditolak, jadi jalur
     * pemulihannya Kirim ulang manual (kunci baru), bukan Lepas ke antrean. FMS_NO_RECEIPT bukan penolakan dan tidak termasuk.
     */
    public static function isFmsRejectionReason(?string $reason): bool
    {
        return $reason !== null && (in_array($reason, self::FMS_REASONS, true) || $reason === self::REASON_FMS_REJECTED);
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }

    /** L-7: riwayat tindakan admin pada baris ini (tabel fms_tindakan_admin; tanpa kunci asing, dicocokkan lewat outbox_id). */
    public function actions()
    {
        return $this->hasMany(FmsTindakanAdmin::class, 'outbox_id');
    }

    /**
     * L-7: kunci Idempotency baris ini. 'lms-tx:<id>' untuk percobaan otomatis (kontrak bagian 3, A1) dan
     * 'lms-tx:<id>:r<n>' sesudah Kirim ulang manual ke-n (n = percobaan_manual). Satu-satunya tempat kunci diturunkan.
     *
     * Atribut yang tidak ada (baris belum tersimpan, atau tabel belum dimigrasi) dibaca 0, jadi kunci tetap 'lms-tx:<id>'.
     */
    public function idempotencyKey(): string
    {
        $manual = (int) $this->getAttribute('percobaan_manual');

        return 'lms-tx:'.$this->transaction_id.($manual > 0 ? ':r'.$manual : '');
    }

    /**
     * L-7 (tinjauan F-5): baris ini membawa periode akses CADANGAN (tanggal bayar + 365 hari) yang butuh persetujuan finance sebelum
     * dikirim (kontrak bagian 7). Dibaca dari dua tanda: alasan ACCESS_PERIOD_MISSING pada alasan_catatan, dan tanda cadangan pada
     * catatan_backfill. Yang kedua yang andal: alasan_catatan dipotong 1000 karakter (ACCESS_PERIOD_MISSING paling belakang) dan
     * ditimpa tahanan D3 berikutnya, sedangkan catatan backfill tidak ditimpa. Atribut yang tidak ada dibaca kosong.
     */
    public function carriesFallbackPeriod(): bool
    {
        return str_contains((string) $this->getAttribute('alasan_catatan'), self::REASON_ACCESS_PERIOD_MISSING)
            || str_contains((string) $this->getAttribute('catatan_backfill'), PostPurchasePeriodResolver::NOTE_FALLBACK);
    }

    /** L-7 (diperbarui L-7b): nama pembeli, email pembeli, nama perusahaan, dan NPWP di payload sudah dikosongkan oleh retensi K-U2: baris itu final. */
    public function isPurged(): bool
    {
        return $this->getAttribute('pii_purged_at') !== null;
    }

    public function isFinal(): bool
    {
        return in_array($this->status, self::FINAL_STATUSES, true);
    }

    public function isSale(): bool
    {
        return $this->kind === self::KIND_SALE;
    }

    public function isReview(): bool
    {
        return $this->kind === self::KIND_REVIEW;
    }

    public function scopeSales(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('kind'), self::KIND_SALE);
    }

    public function scopeReviews(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('kind'), self::KIND_REVIEW);
    }

    public function scopeWithStatus(Builder $query, string $status): Builder
    {
        return $query->where($query->qualifyColumn('status'), $status);
    }
}
