<?php

namespace App\Services\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Support\FmsNoteSanitizer;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * L-7c (catatan audit #55): jejak PELEPASAN OTOMATIS baris 'gagal' (penanda penahanan target) ke antrean, ditulis oleh pengirim sendiri
 * (aktor: sistem), dan pembentuk catatan baris yang MENYIMPAN catatan penolakan sebelumnya alih-alih menimpanya.
 *
 * Sebelum ini pelepasan otomatis (penanda basi kembali ke antrean, probe, penanda saudara) hanya tercatat di log aplikasi dan catatan
 * penolakan baris tertimpa kalimat tetap, sehingga sesudah baris terkirim tidak ada lagi bukti bahwa baris itu pernah ditolak FMS.
 * Kini: satu baris riwayat di fms_tindakan_admin (aksi 'lepas_otomatis', user_id NULL = sistem; tabel dan kolom yang sudah ada, tanpa
 * migrasi) dan catatan penolakan sebelumnya tersimpan di riwayat (permanen, hanya-tambah) serta di alasan_catatan baris yang kembali
 * menunggu.
 *
 * Tanpa data pribadi: yang masuk hanya id, status, kode alasan, status HTTP, sebab (kata tetap), dan catatan penolakan sebelumnya, yang
 * buatan sistem ("FMS menolak permintaan (HTTP N...)") dan tetap dibersihkan FmsNoteSanitizer serta dipotong. Tanpa URL, host, Key ID,
 * rahasia, atau sidik.
 *
 * Aksi ini SENGAJA tidak masuk FmsTindakanAdmin::AKSI: daftar itu dipakai FmsOutboxTransitions::actionsFor() untuk tombol admin dan
 * banyak tes; aksi sistem bukan tombol.
 *
 * Penulisan riwayat tidak boleh menghalangi pengembalian baris (pengirim memanggilnya sesudah UPDATE bersyarat, dalam transaksi pendek
 * yang sama): semua galat ditangkap dan hanya kelas galatnya yang dicatat.
 */
final class FmsSystemTrail
{
    /** Penanda basi (URL, Key ID, atau rahasia target berubah sejak ditolak) dikembalikan ke antrean. */
    public const TRIGGER_CONFIG = 'config';

    /** Baris penanda dicoba ulang oleh probe penahanan dan penahanan berakhir (bukan lagi ditolak sebagai konfigurasi salah). */
    public const TRIGGER_PROBE = 'probe';

    /** Penanda aktif LAIN pada target yang sama ikut dikembalikan sesudah probe berhasil. */
    public const TRIGGER_SIBLING = 'saudara';

    /** Panjang maksimal catatan penolakan sebelumnya yang disimpan. */
    public const PREVIOUS_LIMIT = 400;

    /** Panjang maksimal alasan_catatan baris dan catatan riwayat. */
    public const NOTE_LIMIT = 1000;

    /** Kolom baris penanda yang dibaca sebelum diubah (tanpa payload_json: memuat data pembeli). */
    public const COLUMNS = ['id', 'transaction_id', 'alasan_kode', 'alasan_catatan', 'last_http_status', 'payload_sha256'];

    /**
     * alasan_catatan baris yang dikembalikan ke antrean: kalimat tetap per pemicu (kalimat kredensial lama dipertahankan) diikuti
     * catatan penolakan sebelumnya (tanpa kalimat penahanan, supaya catatan permanen tidak mengklaim penahanan yang sudah berakhir).
     * Tidak memuat kata "ditahan".
     */
    public static function rowNote(string $trigger, FmsOutbox $before): string
    {
        $cause = FmsTargetHold::causeOf($before);

        $head = match ($trigger) {
            self::TRIGGER_PROBE => 'Probe penahanan (FMS_HOLD_PROBE_MINUTES): baris penanda dicoba ulang otomatis.',
            self::TRIGGER_SIBLING => 'Probe penahanan diterima FMS; baris penanda lain dikembalikan ke antrean otomatis.',
            default => $cause === FmsTargetHold::CAUSE_URL
                ? 'URL, Key ID, atau rahasia target berubah sejak baris ini ditolak FMS (URL target tidak ditemukan atau ditolak); dikembalikan ke antrean otomatis (isi dan kunci Idempotency sama).'
                : 'Kredensial target berubah sejak baris ini ditolak FMS; dikembalikan ke antrean otomatis (isi dan kunci Idempotency sama).',
        };

        return Str::limit($head.self::previousSentence($before), self::NOTE_LIMIT, '');
    }

    /**
     * Tulis satu baris riwayat pelepasan otomatis (aktor sistem: user_id NULL). Tidak melempar galat. $toStatus = status baris SESUDAH
     * perpindahan (menunggu untuk pengembalian; status akhir untuk baris penanda yang diprobe).
     */
    public static function record(FmsOutbox $before, string $toStatus, string $trigger): void
    {
        try {
            if (! Schema::hasTable(FmsOutboxSchema::HISTORY_TABLE)) {
                return;
            }

            FmsTindakanAdmin::create([
                'outbox_id' => $before->getKey(),
                'transaction_id' => $before->getAttribute('transaction_id'),
                'user_id' => null,
                'aksi' => FmsTindakanAdmin::AKSI_LEPAS_OTOMATIS,
                'dari_status' => FmsOutbox::STATUS_FAILED,
                'ke_status' => $toStatus,
                'alasan_sebelum' => $before->getAttribute('alasan_kode'),
                'catatan' => self::historyNote($trigger, $before, $toStatus),
                'payload_sha256_sebelum' => $before->getAttribute('payload_sha256'),
                'payload_sha256_sesudah' => $before->getAttribute('payload_sha256'),
            ]);
        } catch (\Throwable $e) {
            // Hanya kelas galat: pesan galat database dapat memuat nilai kolom. Pengembalian baris tetap berlaku.
            Log::warning('fms.system_trail_failed', ['exception' => $e::class]);
        }
    }

    /** Catatan riwayat: siapa (sistem), mengapa, sebab penahanan, status HTTP, dan catatan penolakan sebelumnya. */
    private static function historyNote(string $trigger, FmsOutbox $before, string $toStatus): string
    {
        $status = $before->getAttribute('last_http_status');
        $cause = FmsTargetHold::causeOf($before) === FmsTargetHold::CAUSE_URL ? 'URL target tidak ditemukan atau ditolak' : 'kredensial ditolak';
        $rejected = 'baris ini ditolak FMS ('.($status === null ? 'status tidak tercatat' : 'HTTP '.(int) $status).', '.$cause.')';

        $head = match ($trigger) {
            self::TRIGGER_PROBE => 'Dilepas otomatis oleh sistem: probe penahanan (FMS_HOLD_PROBE_MINUTES) mencoba ulang baris penanda dan FMS tidak lagi menolak konfigurasi target; baris kini berstatus '.str_replace('_', ' ', $toStatus).'. Sebelumnya '.$rejected.'.',
            self::TRIGGER_SIBLING => 'Dilepas otomatis oleh sistem: baris penanda lain target ini diterima FMS pada probe penahanan; dikembalikan ke antrean dengan isi dan kunci Idempotency yang sama. Sebelumnya '.$rejected.'.',
            default => 'Dilepas otomatis oleh sistem: URL, Key ID, atau rahasia target berubah sejak '.$rejected.'; dikembalikan ke antrean dengan isi dan kunci Idempotency yang sama.',
        };

        return FmsNoteSanitizer::clean(Str::limit($head.self::previousSentence($before), self::NOTE_LIMIT, ''));
    }

    /** " Catatan penolakan sebelumnya: ..." (tanpa kalimat penahanan, dibersihkan, dipotong), atau kosong bila baris tidak punya catatan. */
    private static function previousSentence(FmsOutbox $before): string
    {
        $previous = FmsTargetHold::stripNote($before->getAttribute('alasan_catatan'));

        if ($previous === null || trim($previous) === '') {
            return '';
        }

        // Kode reason berbentuk host (penanda yang tersimpan sebelum tinjauan F2/R-3) tidak ikut disalin ke catatan permanen.
        return ' Catatan penolakan sebelumnya: '.Str::limit(FmsTargetHold::withoutHostLikeCode(FmsNoteSanitizer::clean($previous)), self::PREVIOUS_LIMIT, '');
    }
}
