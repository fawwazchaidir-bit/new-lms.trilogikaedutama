<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * L-7: satu baris riwayat tindakan admin pada baris outbox FMS (tabel fms_tindakan_admin). HANYA TAMBAH: tidak ada updated_at dan
 * tidak ada jalur kode yang mengubah atau menghapus baris riwayat. Tanpa data pembeli (lihat migrasinya).
 *
 * Tanpa foreign key (outbox_id, user_id): jejak tetap ada walau baris outbox atau admin kelak dihapus.
 */
class FmsTindakanAdmin extends Model
{
    public const UPDATED_AT = null;

    public const AKSI_LEPAS = 'lepas';

    public const AKSI_TUTUP = 'tutup';

    public const AKSI_COBA_LAGI = 'coba_lagi';

    public const AKSI_KIRIM_ULANG = 'kirim_ulang';

    /**
     * L-7c: pelepasan OTOMATIS baris 'gagal' ke antrean oleh pengirim (aktor sistem: user_id NULL). SENGAJA di luar AKSI: AKSI adalah
     * daftar tindakan yang dapat ditekan admin (tombol, actionsFor, layanan perform); aksi sistem bukan tombol.
     */
    public const AKSI_LEPAS_OTOMATIS = 'lepas_otomatis';

    /**
     * L-8 email: "Kirim ulang email" pada email kwitansi sebuah penjualan (baris fms_receipt_emails dijadwalkan ulang; status dari dan ke di
     * baris riwayat adalah status EMAIL, bukan status outbox). SENGAJA di luar AKSI (pola AKSI_LEPAS_OTOMATIS): AKSI adalah tindakan outbox
     * yang ditegakkan FmsOutboxActions dan ditekan lewat tombol FmsOutboxDetail; tindakan email punya layanan sendiri (FmsReceiptEmailActions).
     */
    public const AKSI_KIRIM_ULANG_EMAIL = 'kirim_ulang_email';

    /** L-8 email: nama tindakan kirim ulang email untuk tampilan (tidak ada di LABEL: bukan tombol outbox). */
    public const LABEL_KIRIM_ULANG_EMAIL = 'Kirim ulang email';

    public const AKSI = [
        self::AKSI_LEPAS,
        self::AKSI_TUTUP,
        self::AKSI_COBA_LAGI,
        self::AKSI_KIRIM_ULANG,
    ];

    /** Nama tindakan untuk pesan dan tampilan (bahasa antarmuka admin). */
    public const LABEL = [
        self::AKSI_LEPAS => 'Lepas ke antrean',
        self::AKSI_TUTUP => 'Tutup tanpa kwitansi',
        self::AKSI_COBA_LAGI => 'Coba lagi',
        self::AKSI_KIRIM_ULANG => 'Kirim ulang manual',
    ];

    /** L-7c: nama pelaku untuk baris riwayat aksi sistem (user_id NULL); admin yang dihapus tetap "(admin dihapus)". */
    public const LABEL_SISTEM = 'Sistem (otomatis)';

    /** L-7c: nama aksi pelepasan otomatis untuk tampilan riwayat (tidak ada di LABEL: bukan tombol). */
    public const LABEL_LEPAS_OTOMATIS = 'Dilepas otomatis';

    protected $table = 'fms_tindakan_admin';

    protected $fillable = [
        'outbox_id',
        'transaction_id',
        'user_id',
        'aksi',
        'dari_status',
        'ke_status',
        'alasan_sebelum',
        'catatan',
        'kunci_idempotensi',
        'percobaan_manual',
        'persetujuan_periode',
        'payload_sha256_sebelum',
        'payload_sha256_sesudah',
    ];

    protected $casts = [
        'outbox_id' => 'integer',
        'transaction_id' => 'integer',
        'user_id' => 'integer',
        'percobaan_manual' => 'integer',
        'persetujuan_periode' => 'boolean',
        'created_at' => 'datetime',
    ];

    public function outbox()
    {
        return $this->belongsTo(FmsOutbox::class, 'outbox_id');
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
