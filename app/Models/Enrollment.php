<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class Enrollment extends Model
{
    use HasFactory;

    /** Status enrollment yang memberi akses ke materi. 'cancelled' tidak. */
    public const ACCESS_STATUSES = ['active', 'completed'];

    /** Zona waktu untuk batas hari pada tampilan dan input admin (data disimpan dalam config app.timezone). */
    public const REPORT_TIMEZONE = 'Asia/Jakarta';

    protected $fillable = ['user_id', 'course_id', 'enrolled_at', 'status', 'expires_at'];

    protected $casts = [
        'enrolled_at' => 'datetime',
        'expires_at' => 'datetime',
        'expiry_reminded_for' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Terdaftar: status memberi akses, TERLEPAS dari masa akses. Untuk daftar "kelas saya" dan sertifikat yang tetap terlihat
     * setelah akses habis (nilai, progres, dan sertifikat tidak hilang). Untuk menjaga materi, pakai scopeGrantsAccess().
     */
    public function scopeEnrolled(Builder $query): Builder
    {
        return $query->whereIn($query->qualifyColumn('status'), self::ACCESS_STATUSES);
    }

    /**
     * SATU-SATUNYA syarat akses materi, kuis, tugas, dan unduhan (Paket E / E17): status memberi akses DAN masa akses belum
     * habis (`expires_at` NULL = tanpa batas, termasuk semua enrollment lama dan peserta dari web utama selama
     * WEB_ENROLL_ACCESS_DAYS kosong; bila terisi, enrollment BARU dari web utama berbatas, lihat L-8 / EnrollmentApiController).
     */
    public function scopeGrantsAccess(Builder $query): Builder
    {
        return $query->enrolled()->where(function (Builder $window) use ($query) {
            $column = $query->qualifyColumn('expires_at');

            $window->whereNull($column)->orWhere($column, '>', now());
        });
    }

    /** Terdaftar tetapi masa aksesnya sudah habis (materi terkunci; sertifikat, nilai, dan progres tetap ada). */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->enrolled()->whereNotNull($query->qualifyColumn('expires_at'))->where($query->qualifyColumn('expires_at'), '<=', now());
    }

    /** Jendela perpanjangan (hari sebelum akses habis) dari config; sama dengan jendela email pengingat. */
    public static function renewalWindowDays(): int
    {
        return max(1, (int) config('checkout.renewal_window_days', 30));
    }

    /**
     * Akses masih berlaku tetapi tinggal <= jendela perpanjangan (bawaan 30 hari): pembelian ulang boleh dan dihitung dari tanggal
     * habis. Akses tanpa batas (expires_at NULL) TIDAK PERNAH masuk jendela ini.
     */
    public function inRenewalWindow(): bool
    {
        return in_array($this->status, self::ACCESS_STATUSES, true)
            && $this->expires_at !== null
            && $this->expires_at->gt(now())
            && $this->expires_at->lte(now()->addDays(self::renewalWindowDays()));
    }

    /** Boleh diperpanjang sekarang: di dalam jendela perpanjangan, atau sudah habis. Tanpa batas: tidak pernah. */
    public function canRenew(): bool
    {
        return $this->inRenewalWindow() || ($this->isExpired() && in_array($this->status, self::ACCESS_STATUSES, true));
    }

    /**
     * Akses berlaku DAN masih di luar jendela perpanjangan (atau tanpa batas): tidak perlu dan tidak boleh membeli lagi.
     * Dipakai checkout untuk memutuskan "sudah punya akses, arahkan ke kelas".
     */
    public function scopeNotRenewable(Builder $query): Builder
    {
        return $query->grantsAccess()->where(function (Builder $window) use ($query) {
            $column = $query->qualifyColumn('expires_at');

            $window->whereNull($column)->orWhere($column, '>', now()->addDays(self::renewalWindowDays()));
        });
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lte(now());
    }

    /** Sama dengan scopeGrantsAccess() untuk satu baris yang sudah dimuat. */
    public function hasAccess(): bool
    {
        return in_array($this->status, self::ACCESS_STATUSES, true) && ! $this->isExpired();
    }

    /**
     * Akses yang SEDANG berlaku untuk satu pengguna pada satu kursus (admin/instruktur tidak dihitung di sini).
     * Dipakai komponen yang harus memeriksa ulang di setiap permintaan, bukan hanya saat dimuat.
     */
    public static function userHasAccess(?int $userId, int $courseId): bool
    {
        return $userId !== null
            && static::where('user_id', $userId)->where('course_id', $courseId)->grantsAccess()->exists();
    }

    /**
     * Satu-satunya pintu untuk memberi akses ke kursus. Aman dipanggil berulang atau bersamaan.
     * Mengaktifkan kembali enrollment 'cancelled'; tidak pernah menurunkan 'completed'.
     * Pemanggil mengirim notifikasi hanya bila $e->wasRecentlyCreated || $e->wasChanged('status').
     */
    public static function grant(int $userId, int $courseId, ?CarbonInterface $expiresAt = null): self
    {
        try {
            // $expiresAt hanya dipakai saat baris DIBUAT (atomik bersama pembuatannya); baris yang sudah ada tidak diubah di sini.
            $enrollment = static::firstOrCreate(
                ['user_id' => $userId, 'course_id' => $courseId],
                ['status' => 'active', 'enrolled_at' => now(), 'expires_at' => $expiresAt?->copy()->timezone(config('app.timezone'))]
            );
        } catch (UniqueConstraintViolationException) {
            // Request lain membuat baris yang sama sepersekian detik lebih dulu. Di dalam transaksi
            // (REPEATABLE READ) SELECT biasa membaca snapshot lama dan tidak melihat baris itu, jadi pakai
            // pembacaan terkunci (current read). sharedLock, BUKAN lockForUpdate: error duplicate-key sudah
            // menahan S-lock pada indeks unik, dan dua pemegang S-lock yang sama-sama meminta X-lock
            // saling menunggu (deadlock) saat ada tiga request atau lebih.
            $enrollment = static::where('user_id', $userId)->where('course_id', $courseId)->sharedLock()->firstOrFail();
        }

        if ($enrollment->status === 'cancelled') {
            // UPDATE bersyarat dan atomik: bila dua request mengaktifkan ulang baris yang sama bersamaan, hanya SATU yang
            // mengubahnya (yang lain membaca status 'active' dari current read dan memengaruhi 0 baris). Pemanggil memakai
            // wasChanged('status') untuk memutuskan kirim email, jadi hanya pemenang yang boleh tercatat berubah.
            $reactivated = static::where('id', $enrollment->id)->where('status', 'cancelled')->update(['status' => 'active', 'updated_at' => now()]);

            $enrollment->status = 'active';
            if ($reactivated === 1) {
                $enrollment->syncChanges();
            }
            $enrollment->syncOriginal();
        }

        return $enrollment;
    }

    /**
     * Pembelian lewat checkout LMS (kursus, bundle, gratis; Paket E / E17): beri akses lalu atur masa akses menurut
     * `courses.access_duration_days`.
     *
     *  - baru dibuat atau diaktifkan kembali dari 'cancelled': sekarang + durasi;
     *  - akses masih aktif: diperpanjang dari tanggal habisnya (tidak ada hari yang hilang);
     *  - akses sudah habis: sekarang + durasi;
     *  - tanpa batas (NULL) tetap tanpa batas: pembelian TIDAK PERNAH memperpendek akses yang sudah ada;
     *  - kursus tanpa durasi (NULL/0): akses tanpa batas.
     *
     * Aman dipanggil di dalam transaksi DB (dipakai CheckoutService saat transaksi menjadi lunas, tepat sekali per transaksi)
     * dan berulang/bersamaan: pembuatan membawa expires_at-nya sendiri.
     *
     * Perpanjangan HANYA untuk baris yang sudah ada SEBELUM pemanggilan ini (audit E17). Baris yang baru dibuat oleh pemanggilan ini,
     * atau oleh permintaan lain sepersekian detik sebelumnya (klik ganda pada kursus gratis), sudah membawa masa aksesnya sendiri dan
     * tidak diperpanjang lagi (sebelumnya bisa menjadi 2 tahun). Kunci baris langsung eksklusif (lockForUpdate), tidak pernah naik dari
     * kunci bersama: dua transaksi yang saling menunggu peningkatan kunci akan buntu (deadlock).
     * Mengembalikan objek yang sama seperti grant(), jadi `wasRecentlyCreated`/`wasChanged('status')` tetap berlaku untuk notifikasi.
     */
    public static function grantByPurchase(int $userId, int $courseId): self
    {
        $days = (int) Course::whereKey($courseId)->value('access_duration_days');
        $now = now();

        return DB::transaction(function () use ($userId, $courseId, $days, $now) {
            $existedBefore = static::where('user_id', $userId)->where('course_id', $courseId)->exists();
            $enrollment = static::grant($userId, $courseId, $days > 0 ? $now->copy()->addDays($days) : null);

            if ($enrollment->wasRecentlyCreated || ! $existedBefore) {
                return $enrollment;
            }

            $current = static::whereKey($enrollment->id)->lockForUpdate()->first();
            $expires = self::extendedExpiry($current?->expires_at, $days, $enrollment->wasChanged('status'), $now);

            if ($current && ($expires?->getTimestamp() !== $current->expires_at?->getTimestamp())) {
                static::whereKey($enrollment->id)->update(['expires_at' => $expires, 'updated_at' => now()]);
            }

            $enrollment->setAttribute('expires_at', $expires);
            $enrollment->syncOriginalAttribute('expires_at');

            return $enrollment;
        });
    }

    /** Aturan perpanjangan (lihat grantByPurchase). Murni: tidak menyentuh database. */
    public static function extendedExpiry(?CarbonInterface $current, int $days, bool $restart, CarbonInterface $now): ?CarbonInterface
    {
        if ($days <= 0) {
            return null;
        }

        if ($restart) {
            return $now->copy()->addDays($days);
        }

        if ($current === null) {
            return null;
        }

        return ($current->greaterThan($now) ? $current->copy() : $now->copy())->addDays($days);
    }

    /** Admin: tetapkan atau hapus (null = tanpa batas) batas akses sebuah enrollment. */
    public function setExpiry(?CarbonInterface $expiresAt): void
    {
        $expiresAt = $expiresAt?->copy()->timezone(config('app.timezone'));

        static::whereKey($this->getKey())->update(['expires_at' => $expiresAt, 'updated_at' => now()]);

        $this->setAttribute('expires_at', $expiresAt);
        $this->syncOriginalAttribute('expires_at');
    }
}
