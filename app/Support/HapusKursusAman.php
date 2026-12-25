<?php

namespace App\Support;

use App\Models\Course;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * L-13a (instruksi L-13 butir 3.4): menghapus kursus HANYA bila aman, di dalam transaksi DB.
 *
 * Mengapa: hapus kursus adalah hapus permanen berantai (onDelete cascade). Kursus yang pernah punya transaksi, enrollment, atau
 * sertifikat tidak boleh hilang: riwayat pembayaran, rekonsiliasi FMS (outbox merujuk transaksi), dan sertifikat ikut terhapus.
 * Jalan keluarnya bagi admin: ubah status menjadi Draft untuk menyembunyikan kursus.
 *
 * Aturan (urutan penting):
 *  1. Transaksi DB, lalu baris kursus dikunci (`FOR UPDATE`). Pembeli yang transaksinya sedang berjalan memegang kunci bersama
 *     pada baris kursus lewat FK, sehingga hitungan di bawah dibaca SESUDAH ia selesai; pembeli yang tiba sesudah kunci ini
 *     gagal di FK (galat), bukan menghilangkan datanya diam-diam.
 *  2. Penghalang dihitung di server tepat sebelum hapus, bukan dari properti klien.
 *  3. Berkas (thumbnail, `program/{id}/`) dihapus SESUDAH commit, hanya dari jalur yang dibentuk server (baris DB dan id
 *     bilangan bulat), dan hanya usaha terbaik: galat pembersihan tidak menggagalkan hapus.
 *
 * Penghalang di luar tiga tabel instruksi (usulan N1, docs/paket-e/USULAN-KEPUTUSAN-L13.md): kode promo terbatas-kursus
 * menjadi berlaku untuk SEMUA kursus bila kursusnya terhapus (terukur), dan nilai/tugas/kode alumni peserta bisa ada tanpa
 * enrollment karena ManualEnrollment::removeEnrollment tidak menghapus data turunan.
 *
 * Setiap tabel ber-FK ke `courses` WAJIB terklasifikasi di salah satu dari empat daftar di bawah; tes
 * HapusKursusAmanTest memindai information_schema sehingga tabel baru memutus tes sampai dipilih.
 */
final class HapusKursusAman
{
    public const PESAN_PESERTA = 'Kursus ini sudah punya peserta atau transaksi, sehingga tidak dapat dihapus. Ubah status menjadi Draft untuk menyembunyikannya.';

    public const PESAN_TERHUBUNG = 'Kursus ini masih terhubung dengan data lain (kode promo, bundel, nilai, tugas, kode alumni, atau permintaan kabari-saya), sehingga tidak dapat dihapus. Ubah status menjadi Draft untuk menyembunyikannya.';

    /** Penghalang yang diwajibkan instruksi 3.4 (transaksi status apa pun, enrollment status apa pun, sertifikat). Kolom: course_id. */
    public const PENGHALANG_PESERTA = ['transactions', 'enrollments', 'certificates'];

    /** Penghalang tambahan (N1). Kolom: course_id. Tugas pelajaran (lesson_task_submissions) dicek lewat pelajaran kursus. */
    public const PENGHALANG_TERHUBUNG = ['course_grades', 'submissions', 'alumni_codes', 'lead_requests', 'course_promo_code', 'bundle_course'];

    /** Isi kursus: ikut terhapus bersama kursus (bukan penghalang). */
    public const ISI_KURSUS = ['course_modules', 'post_tests', 'course_faqs', 'course_testimonials', 'course_slug_redirects'];

    /** FK ke courses yang tidak ikut terhapus (SET NULL): permintaan tetap ada, judul kursus tersimpan di barisnya. */
    public const DIABAIKAN = ['inhouse_requests'];

    /**
     * @return string|null null = berhasil dihapus (atau memang sudah tidak ada); selain itu pesan penolakan resmi, dan data
     *                     tidak tersentuh sama sekali.
     */
    public static function hapus(int $courseId): ?string
    {
        $thumbnail = null;

        $pesan = DB::transaction(function () use ($courseId, &$thumbnail) {
            $course = Course::query()->whereKey($courseId)->lockForUpdate()->first();

            if ($course === null) {
                return null;
            }

            if (self::adaIsi(self::PENGHALANG_PESERTA, $course->id)) {
                return self::PESAN_PESERTA;
            }

            if (self::adaIsi(self::PENGHALANG_TERHUBUNG, $course->id) || self::adaTugasPelajaran($course->id)) {
                return self::PESAN_TERHUBUNG;
            }

            $thumbnail = $course->thumbnail;
            $course->delete();

            return null;
        });

        if ($pesan === null) {
            self::bersihkanBerkas($courseId, $thumbnail);
        }

        return $pesan;
    }

    /** @param  list<string>  $tabel */
    private static function adaIsi(array $tabel, int $courseId): bool
    {
        foreach ($tabel as $nama) {
            if (DB::table($nama)->where('course_id', $courseId)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** Kiriman tugas pelajaran milik pelajaran di kursus ini (tabel itu tidak punya kolom course_id). */
    private static function adaTugasPelajaran(int $courseId): bool
    {
        $pelajaran = DB::table('lessons')
            ->whereIn('module_id', DB::table('course_modules')->where('course_id', $courseId)->select('id'))
            ->select('id');

        return DB::table('lesson_task_submissions')->whereIn('lesson_id', $pelajaran)->exists();
    }

    /**
     * Berkas kursus yang sudah terhapus: thumbnail (jalur dari baris DB) dan `program/{id}/` (flyer WebP, gambar konten
     * program; jalur dibentuk dari id bilangan bulat, bukan input klien, usulan N7). Usaha terbaik sesudah commit.
     */
    private static function bersihkanBerkas(int $courseId, ?string $thumbnail): void
    {
        PublicDiskCleanup::deleteRemoved($thumbnail);

        try {
            Storage::disk('public')->deleteDirectory(ProgramUploads::directory($courseId));
        } catch (\Throwable $e) {
            Log::warning('Pembersihan berkas program kursus yang dihapus gagal, berkas dibiarkan.', ['kursus' => $courseId, 'galat' => $e->getMessage()]);
        }
    }
}
