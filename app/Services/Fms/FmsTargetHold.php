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
 * L-7c (U-38 = YA, keputusan pemilik 22 Des 2026): URL target yang salah (FMS menjawab 404, 405, atau 3xx; FmsSendResult::
 * isTargetConfigProblem) menahan target PERSIS seperti kredensial salah: baris penanda, sidik konfigurasi yang sama, lepas otomatis,
 * Coba lagi/Tutup, probe. Yang berbeda hanya SEBAB-nya, yang diturunkan dari last_http_status baris penanda (tanpa kolom baru): 404, 405,
 * dan 3xx = 'url'; selain itu (401, 403, kosong) = 'kredensial', sehingga penanda L-7b yang sudah ada tetap dibaca kredensial.
 * Semua teks sebab buatan LMS sendiri (bukan teks dari FMS) dan tidak memuat URL, host, Location, Key ID, rahasia, atau sidik.
 *
 * Kueri hanya memilih kolom eksplisit tanpa payload_json (payload memuat data pembeli).
 */
final class FmsTargetHold
{
    /** L-7c: sebab penahanan karena FMS menolak kredensial (401 AUTH_FAILED, 403). */
    public const CAUSE_CREDENTIAL = 'kredensial';

    /** L-7c: sebab penahanan karena URL target salah (404, 405, 3xx; redirect tidak diikuti). */
    public const CAUSE_URL = 'url';

    /** L-7c: kode sebab tetap untuk email ringkasan dan keluaran perintah (hanya kode ini yang keluar, bukan status atau teks FMS). */
    public const CODES = [
        self::CAUSE_CREDENTIAL => 'KREDENSIAL_DITOLAK',
        self::CAUSE_URL => 'URL_TARGET_SALAH',
    ];

    /** L-7c: label tetap per sebab (email dan keluaran). */
    public const LABELS = [
        self::CAUSE_CREDENTIAL => 'Kredensial ditolak FMS',
        self::CAUSE_URL => 'URL target tidak ditemukan atau ditolak FMS',
    ];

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
     * L-7c: sebab penahanan dari status HTTP baris penanda: 404, 405, dan 3xx = 'url'; selain itu (401, 403, kosong, apa pun) =
     * 'kredensial'. Status kosong dan penanda L-7b lama (semuanya lahir dari 401/403) dibaca 'kredensial' tanpa backfill.
     */
    public static function causeFor(?int $httpStatus): string
    {
        return $httpStatus !== null && ($httpStatus === 404 || $httpStatus === 405 || ($httpStatus >= 300 && $httpStatus <= 399))
            ? self::CAUSE_URL
            : self::CAUSE_CREDENTIAL;
    }

    /** L-7c: sebab sebuah baris penanda (dari last_http_status; kolom itu harus dimuat, tanpa itu hasilnya 'kredensial'). */
    public static function causeOf(FmsOutbox $row): string
    {
        $status = $row->getAttribute('last_http_status');

        return self::causeFor($status === null ? null : (int) $status);
    }

    /** L-7c: kode sebab tetap (KREDENSIAL_DITOLAK atau URL_TARGET_SALAH). */
    public static function codeFor(string $cause): string
    {
        return self::CODES[$cause] ?? self::CODES[self::CAUSE_CREDENTIAL];
    }

    /** L-7c: label tetap sebab. */
    public static function labelFor(string $cause): string
    {
        return self::LABELS[$cause] ?? self::LABELS[self::CAUSE_CREDENTIAL];
    }

    /**
     * L-7c (tinjauan F2/R-3): kode reason dari FMS yang BOLEH disimpan untuk penolakan kredensial. Kode FMS yang sah berbentuk
     * AUTH_FAILED atau FORBIDDEN (tanpa titik); token berbentuk host ("api.lain.example", yang lolos penyaring [A-Za-z0-9_.:-] di
     * FmsClient) paling mungkin berasal dari server lain di balik URL yang salah, bukan dari FMS, jadi tidak disimpan, tidak
     * ditampilkan, tidak dicatat di log, dan tidak disalin ke riwayat permanen. Sama dengan sebab URL, yang tidak menyimpan kode sama sekali.
     */
    public static function safeReason(?string $reason): ?string
    {
        return $reason !== null && str_contains($reason, '.') ? null : $reason;
    }

    /**
     * L-7c (tinjauan F2/R-3): buang kode berbentuk host dari kalimat catatan penolakan yang SUDAH tersimpan ("(HTTP 403, api.lain.example;
     * kredensial ditolak)" menjadi "(HTTP 403; kredensial ditolak)") sebelum disalin ke riwayat permanen. Kode FMS yang sah tidak disentuh.
     */
    public static function withoutHostLikeCode(string $note): string
    {
        return (string) preg_replace('/(\(HTTP \d{3}), [A-Za-z0-9_:-]*\.[A-Za-z0-9_.:-]*(?=[;)])/', '$1', $note);
    }

    /**
     * L-7c: alasan_catatan sebuah baris yang BARU menjadi penanda (atau gagal biasa bila $marker false), per sebab. Catatan gagal biasa
     * (bukan penanda) tidak berubah dari L-7b. Catatan penanda sebab kredensial hanya menambah keterangan "kredensial ditolak" supaya
     * dapat dibedakan dari sebab URL; sebab URL tidak memuat kode reason dari FMS, URL, atau host.
     */
    public static function failureNote(string $cause, ?int $httpStatus, ?string $reason, bool $marker): string
    {
        if ($cause === self::CAUSE_URL) {
            $redirect = $httpStatus !== null && $httpStatus >= 300 && $httpStatus <= 399 ? '; redirect tidak diikuti' : '';

            return 'URL target tidak ditemukan atau ditolak FMS (HTTP '.$httpStatus.$redirect.'). Berhenti sampai diperbaiki: periksa URL target di .env.'
                .($marker ? self::NOTE_SENTENCE : '');
        }

        return 'FMS menolak permintaan (HTTP '.$httpStatus.($reason !== null ? ', '.$reason : '').($marker ? '; kredensial ditolak' : '').'). Berhenti sampai diperbaiki: periksa URL, Key ID, dan rahasia target di .env.'
            .($marker ? self::NOTE_SENTENCE : '');
    }

    /**
     * L-7c: teks "target dihentikan" pada eksekusi ini (FmsSendReport::halted). Awalan sebab kredensial dikunci tes lama dan keluaran
     * perintah. $held = kolom sidik ada (target ditahan lintas eksekusi); tanpa itu hanya sisa baris eksekusi ini yang tidak dikirim.
     */
    public static function haltedText(string $cause, ?int $httpStatus, bool $held): string
    {
        $head = $cause === self::CAUSE_URL
            ? 'URL target tidak ditemukan atau ditolak FMS (HTTP '.$httpStatus.')'
            : 'kredensial ditolak FMS (HTTP '.$httpStatus.')';

        return $head.($held
            ? ': target ditahan sampai URL, Key ID, atau rahasia berubah atau baris penanda dicoba lagi; sisa baris tidak dikirim'
            : ': sisa baris target ini tidak dikirim pada eksekusi ini');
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
        $causes = [];

        foreach ($markers as $marker) {
            // Penanda tertua dulu: alasan penahanan yang paling lama berlaku.
            $first[(string) $marker->target] ??= $marker;
            $count[(string) $marker->target] = ($count[(string) $marker->target] ?? 0) + 1;

            // L-7c: himpunan sebab seluruh penanda aktif target (biasanya satu; dua bila kredensial dan URL sama-sama ditolak).
            $cause = self::causeOf($marker);
            $causes[(string) $marker->target] = array_values(array_unique(array_merge($causes[(string) $marker->target] ?? [], [$cause])));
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
                self::causeOf($marker),
                $causes[$target] ?? [self::causeOf($marker)],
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
