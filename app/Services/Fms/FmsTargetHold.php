<?php

namespace App\Services\Fms;

use App\Models\FmsOutbox;
use App\Support\FmsConfig;

/**
 * L-7b (L7-1): penahanan target sesudah FMS menolak kredensial (401 AUTH_FAILED atau 403).
 *
 * Masalah (audit #50, L7-1): sebelum ini 401/403 hanya menghentikan target pada eksekusi itu, sedangkan baris yang sudah 'gagal' tidak
 * pernah diambil lagi. Cron tiap menit karena itu menghanguskan SATU baris per menit selama kredensial salah, dan pemulihannya satu klik
 * "Coba lagi" per baris. Tes lama dan kontrak (bagian 3) mengunci bahwa baris yang menerima 401/403 menjadi 'gagal', jadi baris itu tetap
 * 'gagal' (baris PENANDA) dan dari situ keadaan diturunkan, bukan disimpan di tempat terpisah:
 *
 *   Target T DITAHAN  <=>  ada baris 'sale' T berstatus 'gagal' yang sidik_kredensial-nya sama dengan sidik konfigurasi T SEKARANG.
 *
 * Akibatnya tidak ada keadaan yang dapat basi dan tidak perlu kode pembersih: (1) URL, Key ID, atau rahasia berubah: sidik tidak lagi
 * cocok, penahanan lepas sendiri; (2) "Coba lagi" pada penanda (status menunggu) atau "Tutup" (ditutup): bukan 'gagal' lagi, lepas;
 * (3) penanda dipindah D3 ke perlu_ditinjau: lepas. Tahan hanya per target: target lain tidak terpengaruh. Tidak memakai cache (produksi
 * CACHE_STORE=database dan langkah deploy optimize:clear menghapusnya) dan tidak memakai jaringan.
 *
 * Kueri hanya memilih kolom eksplisit tanpa payload_json (payload memuat data pembeli).
 */
final class FmsTargetHold
{
    /**
     * Kalimat keterangan penahanan yang ditambahkan pengirim ke alasan_catatan baris penanda. Satu sumber, supaya tindakan admin dan
     * pemulihan otomatis dapat MEMBUANGNYA lagi begitu baris itu tidak menahan apa pun (catatan permanen tidak boleh mengklaim
     * penahanan yang sudah tidak berlaku; tinjauan R5).
     */
    public const NOTE_SENTENCE = ' Target ini ditahan: baris lain tetap menunggu sampai URL, Key ID, atau rahasia target berubah, atau baris ini dicoba lagi (Coba lagi).';

    /** Buang kalimat penahanan dari sebuah catatan; catatan yang tersisa kosong menjadi null. */
    public static function stripNote(?string $note): ?string
    {
        if ($note === null || ! str_contains($note, self::NOTE_SENTENCE)) {
            return $note;
        }

        $clean = str_replace(self::NOTE_SENTENCE, '', $note);

        return trim($clean) === '' ? null : $clean;
    }

    /**
     * Target yang sedang ditahan di antara $targets: target => info. Hanya target dengan kredensial lengkap yang dapat ditahan
     * (sidik null = tidak ada yang dicocokkan). Pemanggil memastikan kolom sidik ada (FmsOutboxSchema::hasL7b()).
     *
     * @param  list<string>  $targets
     * @param  array<string, string|null>|null  $fingerprints  sidik yang sudah dihitung (target => sidik); null = dihitung di sini
     * @return array<string, FmsTargetHoldInfo>
     */
    public static function activeFor(array $targets, ?array $fingerprints = null): array
    {
        $wanted = [];

        foreach ($targets as $target) {
            $fingerprint = $fingerprints !== null ? ($fingerprints[$target] ?? null) : FmsConfig::credentialFingerprint($target);

            if ($fingerprint !== null && $fingerprint !== '') {
                $wanted[$target] = $fingerprint;
            }
        }

        if ($wanted === []) {
            return [];
        }

        $markers = FmsOutbox::sales()
            ->withStatus(FmsOutbox::STATUS_FAILED)
            ->where(function ($query) use ($wanted) {
                foreach ($wanted as $target => $fingerprint) {
                    $query->orWhere(fn ($one) => $one->where('target', $target)->where(FmsOutboxSchema::FINGERPRINT_COLUMN, $fingerprint));
                }
            })
            ->orderBy('id')
            ->get(['id', 'target', 'last_http_status', 'last_reason', 'last_attempt_at']);

        $first = [];
        $count = [];

        foreach ($markers as $marker) {
            // Penanda tertua dulu: alasan penahanan yang paling lama berlaku.
            $first[(string) $marker->target] ??= $marker;
            $count[(string) $marker->target] = ($count[(string) $marker->target] ?? 0) + 1;
        }

        if ($first === []) {
            return [];
        }

        $pending = FmsOutbox::sales()
            ->withStatus(FmsOutbox::STATUS_PENDING)
            ->whereIn('target', array_keys($first))
            ->selectRaw('target, count(*) as total')
            ->groupBy('target')
            ->pluck('total', 'target');

        $holds = [];

        foreach ($targets as $target) {
            $marker = $first[$target] ?? null;

            if ($marker === null) {
                continue;
            }

            $holds[$target] = new FmsTargetHoldInfo(
                $target,
                (int) $marker->id,
                $marker->last_http_status === null ? null : (int) $marker->last_http_status,
                $marker->last_reason === null ? null : (string) $marker->last_reason,
                $marker->last_attempt_at,
                (int) ($pending[$target] ?? 0),
                $count[$target] ?? 1,
            );
        }

        return $holds;
    }

    /**
     * id semua baris penanda AKTIF sebuah target dengan sidik tertentu (gagal, bersidik sama), tertua dulu. $lock = kunci baris
     * (SELECT ... FOR UPDATE; dipakai di dalam transaksi tindakan). Hanya kolom id dibaca.
     *
     * @return list<int>
     */
    public static function activeMarkerIds(string $target, string $fingerprint, bool $lock = false): array
    {
        $query = FmsOutbox::sales()
            ->withStatus(FmsOutbox::STATUS_FAILED)
            ->where('target', $target)
            ->where(FmsOutboxSchema::FINGERPRINT_COLUMN, $fingerprint)
            ->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Keadaan sebuah baris sebagai penanda: 'aktif' (gagal, bersidik, dan sidik masih cocok dengan konfigurasi target sekarang: target
     * ditahan), 'basi' (gagal dan bersidik, tetapi URL, Key ID, atau rahasia sudah berubah: tidak menahan apa pun), atau null (bukan
     * baris penjualan 'gagal' bersidik). Baris harus memuat kolom sidik_kredensial; tanpa kolom itu hasilnya null.
     */
    public static function markerState(FmsOutbox $row): ?string
    {
        if (! $row->isSale() || $row->status !== FmsOutbox::STATUS_FAILED) {
            return null;
        }

        $stored = $row->getAttribute(FmsOutboxSchema::FINGERPRINT_COLUMN);

        if (! is_string($stored) || $stored === '') {
            return null;
        }

        $current = FmsConfig::credentialFingerprint((string) $row->target);

        return $current !== null && hash_equals($current, $stored) ? 'aktif' : 'basi';
    }
}
