<?php

namespace App\Services\Fms;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * L-7: periode akses yang dibeli sebuah transaksi, dihitung SESUDAH akses diberikan (backfill, dan pembangunan ulang payload saat
 * Lepas atau Kirim ulang). Sumber periode kedua di samping AccessPeriodCalculator, yang mengasumsikan keadaan enrollment SEBELUM
 * pemberian akses: dipakai sesudah akses diberikan, kalkulator itu membaca enrollment yang SUDAH diperpanjang lalu memperpanjangnya
 * lagi (setahun ke depan), yaitu periode yang salah.
 *
 * Aturan dua cabang (kontrak final bagian 5 L-1h dan bagian 7):
 *
 *  Cabang 1: enrollment belum berubah sejak pembelian. Periode DITURUNKAN: access_end = enrollments.expires_at dan access_start =
 *  access_end - courses.access_duration_days. Syarat, semuanya:
 *    1. durasi kursus > 0;
 *    2. ada enrollment (user, kursus) yang tidak 'cancelled' dan expires_at-nya terisi;
 *    3. transaksi ini pembelian lunas TERAKHIR untuk (user, kursus): tidak ada transaksi lunas lain milik user itu yang menyasar kursus
 *       yang sama (langsung atau lewat bundle) dengan (waktu lunas, id) lebih besar, sebab expires_at sekarang mencerminkan pembelian itu;
 *    4. access_start hasil turunan berada dalam [lunas - 1 hari, lunas + durasi + 1 hari] (akses diberikan sekitar saat dibayar, atau
 *       diperpanjang dari tanggal habis akses lama).
 *
 *  Cabang 2: selain itu. access_start = waktu lunas dan access_end = waktu lunas + 365 hari (365 literal, kontrak bagian 7), DENGAN
 *  catatan "perlu persetujuan finance". Pembangun payload menandainya (AccessPeriod::$fallback) dan baris outbox tidak dikirim sebelum
 *  finance menyetujuinya.
 *
 * Keterbatasan: penyuntingan manual enrollments.expires_at oleh admin SESUDAH pembelian tidak terdeteksi (tabel tidak menyimpan
 * jejaknya); itu sebabnya hasil cabang 1 pun dicatat (catatan_backfill) dan tampil di halaman admin.
 *
 * HANYA MEMBACA: tidak menulis, tidak mengunci (tidak ada lockForUpdate), jadi aman dipanggil dari perintah maupun halaman admin.
 */
class PostPurchasePeriodResolver implements AccessPeriodSource
{
    /** Hari periode cadangan (kontrak bagian 7); sengaja literal, bukan durasi kursus. */
    public const FALLBACK_DAYS = 365;

    /** Jendela toleransi (hari) di sekitar waktu lunas pada syarat 4. */
    private const WINDOW_DAYS = 1;

    public const NOTE_DERIVED = 'periode diturunkan dari enrollments.expires_at dan access_duration_days (informasi; penyuntingan manual expires_at tidak terdeteksi)';

    public const NOTE_FALLBACK = 'perlu persetujuan finance: periode akses tidak dapat diturunkan dari enrollment; dipakai tanggal bayar sampai tanggal bayar + 365 hari';

    public function periodFor(Transaction $transaction, Course $course): AccessPeriod
    {
        $paid = $transaction->paidMoment()->copy()->startOfSecond();
        $why = null;
        $derived = $this->derive($transaction, $course, $paid, $why);

        if ($derived !== null) {
            return $derived;
        }

        return AccessPeriod::fallback($paid->copy(), $paid->copy()->addDays(self::FALLBACK_DAYS), self::NOTE_FALLBACK.' (sebab: '.$why.')');
    }

    /** Cabang 1, atau null (dengan sebab tetap di $why). */
    private function derive(Transaction $transaction, Course $course, Carbon $paid, ?string &$why): ?AccessPeriod
    {
        $days = (int) $course->access_duration_days;

        if ($days <= 0) {
            $why = AccessPeriod::PROBLEM_NO_DURATION;

            return null;
        }

        $enrollment = Enrollment::where('user_id', $transaction->user_id)->where('course_id', $course->getKey())->first();

        if ($enrollment === null) {
            $why = 'ENROLLMENT_TIDAK_ADA';

            return null;
        }

        if ($enrollment->status === 'cancelled') {
            $why = 'ENROLLMENT_DIBATALKAN';

            return null;
        }

        if ($enrollment->expires_at === null) {
            $why = AccessPeriod::PROBLEM_UNLIMITED_ENROLLMENT;

            return null;
        }

        if ($this->hasLaterPurchase($transaction, $course, $paid)) {
            $why = 'BUKAN_PEMBELIAN_TERAKHIR';

            return null;
        }

        $end = $enrollment->expires_at->copy()->startOfSecond();
        $start = $end->copy()->subDays($days);

        if ($start->lessThan($paid->copy()->subDays(self::WINDOW_DAYS)) || $start->greaterThan($paid->copy()->addDays($days + self::WINDOW_DAYS))) {
            $why = 'DI_LUAR_JENDELA';

            return null;
        }

        return AccessPeriod::of($start, $end, self::NOTE_DERIVED);
    }

    /**
     * Ada transaksi lunas lain milik pengguna ini yang menyasar kursus yang sama (course_id langsung, atau bundle yang memuatnya)
     * dan lebih akhir menurut (waktu lunas, id)? Bila ya, expires_at saat ini mencerminkan pembelian itu, bukan yang ini.
     */
    private function hasLaterPurchase(Transaction $transaction, Course $course, Carbon $paid): bool
    {
        $bundleIds = DB::table('bundle_course')->where('course_id', $course->getKey())->pluck('bundle_id')->all();

        $others = Transaction::query()
            ->select(['id', 'status', 'paid_at', 'raw_response', 'updated_at'])
            ->where('user_id', $transaction->user_id)
            ->whereIn('status', Transaction::PAID_STATUSES)
            ->where('id', '!=', $transaction->getKey())
            ->where(function ($query) use ($course, $bundleIds) {
                $query->where('course_id', $course->getKey());

                if ($bundleIds !== []) {
                    $query->orWhereIn('bundle_id', $bundleIds);
                }
            })
            ->get();

        foreach ($others as $other) {
            $moment = $other->paidMoment()->copy()->startOfSecond();

            if ($moment->greaterThan($paid) || ($moment->equalTo($paid) && $other->getKey() > $transaction->getKey())) {
                return true;
            }
        }

        return false;
    }
}
