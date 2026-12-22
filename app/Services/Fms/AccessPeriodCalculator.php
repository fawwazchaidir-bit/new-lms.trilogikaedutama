<?php

namespace App\Services\Fms;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Transaction;
use Carbon\CarbonInterface;

/**
 * L-1 (D7): periode akses yang DIBELI sebuah transaksi (access_start / access_end di payload FMS), dihitung dengan
 * aturan yang sama dengan Enrollment::grantByPurchase dan Enrollment::extendedExpiry (E17), TANPA menulis apa pun.
 *
 * Dipakai observer pada saat transaksi berubah menjadi lunas, yaitu SEBELUM CheckoutService::enrollFromTransaction memberi
 * akses (di dalam transaksi DB yang sama), jadi yang dibaca adalah keadaan enrollment SEBELUM pembelian ini:
 *
 *  - tidak ada enrollment, atau berstatus 'cancelled' (diaktifkan kembali):   [sekarang, sekarang + durasi]
 *  - ada, belum habis (expires_at > sekarang):                                 [expires_at lama, expires_at lama + durasi]
 *  - ada, sudah habis (expires_at <= sekarang):                                [sekarang, sekarang + durasi]
 *  - ada dengan expires_at NULL (tanpa batas, mis. peserta web utama):         tidak dapat dihitung (ENROLLMENT_TANPA_BATAS)
 *  - durasi kursus kosong atau <= 0:                                           tidak dapat dihitung (DURASI_KOSONG)
 *
 * Ujung periode memakai Enrollment::extendedExpiry itu sendiri (bukan salinannya), jadi bila aturan perpanjangan berubah,
 * payload FMS ikut berubah. 'Sekarang' dipotong ke detik penuh: expires_at tersimpan tanpa pecahan detik.
 *
 * Penguncian meniru grantByPurchase: baris enrollment yang sudah ada dibaca dengan lockForUpdate (di dalam transaksi
 * pembayaran, penguncian ini bertahan sampai commit, jadi dua pembayaran serentak untuk pengguna dan kursus yang sama
 * dihitung berurutan). Enrollment yang belum ada TIDAK dikunci: kunci pada baris yang tidak ada adalah kunci celah
 * (gap lock) yang membuat dua pemberian akses serentak saling menunggu (deadlock).
 */
class AccessPeriodCalculator implements AccessPeriodSource
{
    /** L-7: antarmuka sumber periode; keadaan enrollment SEBELUM pemberian akses (aturan tidak berubah). */
    public function periodFor(Transaction $transaction, Course $course): AccessPeriod
    {
        return $this->calculate((int) $transaction->user_id, $course);
    }

    public function calculate(int $userId, int|Course $course, ?CarbonInterface $now = null): AccessPeriod
    {
        $courseId = $course instanceof Course ? (int) $course->getKey() : $course;
        $days = (int) Course::whereKey($courseId)->value('access_duration_days');
        $now = ($now ?? now())->copy()->startOfSecond();

        if ($days <= 0) {
            return AccessPeriod::missing(AccessPeriod::PROBLEM_NO_DURATION);
        }

        // Pembacaan biasa dulu (seperti $existedBefore di grantByPurchase), baru pembacaan terkunci bila barisnya ada.
        $exists = Enrollment::where('user_id', $userId)->where('course_id', $courseId)->exists();
        $current = $exists
            ? Enrollment::where('user_id', $userId)->where('course_id', $courseId)->lockForUpdate()->first()
            : null;

        if ($current === null || $current->status === 'cancelled') {
            return AccessPeriod::of($now->copy(), Enrollment::extendedExpiry(null, $days, true, $now));
        }

        $end = Enrollment::extendedExpiry($current->expires_at, $days, false, $now);

        if ($end === null) {
            return AccessPeriod::missing(AccessPeriod::PROBLEM_UNLIMITED_ENROLLMENT);
        }

        $start = $current->expires_at->greaterThan($now) ? $current->expires_at->copy() : $now->copy();

        return AccessPeriod::of($start, $end);
    }
}
