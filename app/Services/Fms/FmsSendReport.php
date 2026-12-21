<?php

namespace App\Services\Fms;

/**
 * L-2: ringkasan satu eksekusi pengirim (fms:send-outbox). Hanya hitungan dan nama target: tidak pernah memuat URL, Key ID,
 * rahasia, isi payload, atau data pembeli, supaya aman dicetak ke ~/fms-outbox.log.
 */
final class FmsSendReport
{
    /** Saklar induk FMS_SYNC_ENABLED mati: tidak ada permintaan keluar. */
    public bool $disabled = false;

    /** Tabel fms_outbox belum ada (kode terpasang sebelum migrasi): tidak ada yang dikirim. */
    public bool $tableMissing = false;

    /** @var list<string> target yang akan/dapat dikirimi pada eksekusi ini */
    public array $targets = [];

    /** @var array<string, string> target => alasan tidak dikirimi (kredensial belum lengkap, URL tidak sah) */
    public array $unusable = [];

    /** @var list<string> target yang diminta lewat --target tetapi bukan target kirim */
    public array $ignoredTargets = [];

    /** @var array<string, string> target => alasan dihentikan pada eksekusi ini (mis. 401/403 atau gangguan beruntun) */
    public array $halted = [];

    /** Dry-run: berapa baris menunggu yang sudah jatuh tempo dan akan dikirim. */
    public int $wouldSend = 0;

    /** Dry-run: berapa yang akan dipindah ke perlu_ditinjau oleh pemeriksaan ulang. */
    public int $wouldHold = 0;

    /** Dry-run: baris menunggu per target (semua, termasuk yang belum jatuh tempo). */
    public array $pendingByTarget = [];

    public int $sent = 0;

    public int $replayed = 0;

    public int $retry = 0;

    /** 422: ditolak FMS, perlu_ditinjau. */
    public int $rejected = 0;

    /** 200/201 tanpa nomor kwitansi yang terbaca: perlu_ditinjau (FMS_NO_RECEIPT). */
    public int $unconfirmed = 0;

    /** 400/401/403 dan sejenisnya: gagal. */
    public int $failed = 0;

    /** Pemeriksaan ulang sebelum kirim memindahkan baris ke perlu_ditinjau. */
    public int $held = 0;

    /** Sedang diklaim eksekusi lain (tumpang tindih) atau sudah berubah: dilewati. */
    public int $skippedLocked = 0;

    /** Tidak diproses pada eksekusi ini karena targetnya dihentikan. */
    public int $deferred = 0;

    /** Galat tak terduga pada satu baris (baris itu tidak diubah; klaimnya lepas sendiri). */
    public int $errors = 0;

    public function attempted(): int
    {
        return $this->sent + $this->replayed + $this->retry + $this->rejected + $this->unconfirmed + $this->failed;
    }
}
