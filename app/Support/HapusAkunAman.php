<?php

namespace App\Support;

use App\Exceptions\AturanAkunDilanggar;
use App\Models\User;
use App\Services\PengelolaAkun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * L-18b (keputusan pemilik U1 sampai U3, menggantikan U4 L-13b untuk panel admin): menghapus permanen HANYA akun kosong.
 *
 * Mengapa: hampir semua FK ke `users` ber-ON DELETE CASCADE. Menghapus peserta membawa transaksi, enrollment, nilai, dan sertifikatnya;
 * menghapus instruktur membawa semua kursusnya beserta penjualannya. Akun yang punya riwayat cukup dinonaktifkan.
 *
 * Aturan (urutan penting, pola yang sama dengan HapusKursusAman):
 *  1. Transaksi DB; mutex superadmin, lalu baris pelaku dan target dikunci (`FOR UPDATE`) dan dimuat ulang. Baris riwayat yang sedang
 *     dibuat memegang kunci bersama pada baris users lewat FK, sehingga pemeriksaan di bawah dibaca SESUDAH ia selesai; yang datang
 *     sesudah kunci ini gagal di FK (galat), bukan kehilangan datanya diam-diam.
 *  2. Gate `akun.hapus` dievaluasi ulang untuk pelaku dan target segar (403), lalu email ketikan dibandingkan dengan email target.
 *  3. Penghalang dihitung di server tepat sebelum hapus, bukan dari tampilan.
 *  4. Berkas foto fasilitator dihapus dan log ditulis SESUDAH commit. Log hanya memuat id dan peran, tanpa email atau nama.
 *
 * Setiap FK ke `users` WAJIB terklasifikasi di PENGHALANG atau IKUT_TERHAPUS; HapusAkunAmanTest memindai information_schema, sehingga
 * tabel baru memutus tes sampai dipilih.
 */
final class HapusAkunAman
{
    public const PESAN_RIWAYAT = 'Akun ini punya riwayat (transaksi, kelas, nilai, atau sertifikat), sehingga tidak dapat dihapus. Gunakan Nonaktifkan.';

    public const PESAN_EMAIL = 'Email yang diketik tidak sama dengan email akun ini. Akun tidak dihapus.';

    /**
     * Riwayat: satu baris saja menahan penghapusan. [tabel, kolom]. Termasuk FK ber-SET NULL (penilai, pembuat promo, pengarsip,
     * penonaktif): menghapus akunnya membuat jejak "siapa yang melakukan" hilang. transaction_codes tercakup lewat transactions.
     */
    public const PENGHALANG = [
        ['transactions', 'user_id'],
        ['enrollments', 'user_id'],
        ['certificates', 'user_id'],
        ['courses', 'instructor_id'],
        ['course_grades', 'user_id'],
        ['submissions', 'user_id'],
        ['submissions', 'graded_by'],
        ['lesson_task_submissions', 'user_id'],
        ['lesson_task_submissions', 'graded_by'],
        ['quiz_attempts', 'user_id'],
        ['post_test_attempts', 'user_id'],
        ['lesson_progress', 'user_id'],
        ['user_points', 'user_id'],
        ['alumni_codes', 'user_id'],
        ['lead_requests', 'user_id'],
        ['promo_code_usage', 'user_id'],
        ['promo_codes', 'created_by'],
        ['post_test_questions', 'archived_by'],
        ['users', 'deactivated_by'],
    ];

    /** Rujukan pelaku TANPA FK (jejak tindakan admin); diperiksa bersama PENGHALANG. alumni_codes.redeemed_by ("admin:{id}") terpisah. */
    public const PENGHALANG_TANPA_FK = [
        ['fms_tindakan_admin', 'user_id'],
    ];

    /** Data teknis yang ikut terhapus lewat FK cascade. */
    public const IKUT_TERHAPUS = [
        ['instructor_profiles', 'user_id'],
        ['login_links', 'user_id'],
        ['legacy_password_resets', 'user_id'],
    ];

    /**
     * Menghapus permanen akun kosong. Melempar AuthorizationException (403) bila pelaku tidak berwenang, dan AturanAkunDilanggar
     * (pesan aman ditampilkan) bila email salah ketik atau akunnya punya riwayat; keduanya tanpa efek samping.
     */
    public static function hapus(User $pelaku, User $target, mixed $emailKetikan): void
    {
        [$peran, $foto] = DB::transaction(function () use ($pelaku, $target, $emailKetikan) {
            [$pelaku, $target] = app(PengelolaAkun::class)->kunciPelakuDanTarget($pelaku, $target);

            Gate::forUser($pelaku)->authorize('akun.hapus', $target);

            if (! PengelolaAkun::emailSama($emailKetikan, $target->email)) {
                throw new AturanAkunDilanggar(self::PESAN_EMAIL);
            }

            if (self::punyaRiwayat($target)) {
                throw new AturanAkunDilanggar(self::PESAN_RIWAYAT);
            }

            $hasil = [Kewenangan::namaPeran($target), $target->instructorProfile?->photo_path];

            // Data teknis tanpa FK. Peran dan izin dilepas oleh event `deleting` milik Spatie.
            $target->tokens()->delete();
            $target->notifications()->delete();
            DB::table('password_reset_tokens')->where('email', $target->email)->delete();

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $target->getKey())->delete();
            }

            $target->delete();

            return $hasil;
        });

        Log::info('user.deleted', ['pelaku' => $pelaku->getKey(), 'target' => $target->getKey(), 'peran' => $peran]);
        FotoFasilitator::hapusBerkas($foto);
    }

    /** Ada riwayat yang merujuk akun ini? Di luar hapus() hanya untuk memberi tahu lebih awal; keputusan selalu diulang di dalam kunci. */
    public static function punyaRiwayat(User $akun): bool
    {
        $id = $akun->getKey();

        foreach ([...self::PENGHALANG, ...self::PENGHALANG_TANPA_FK] as [$tabel, $kolom]) {
            // Kolom ini ada sesudah migrasi L-13b; kode bisa terpasang lebih dulu.
            if ($kolom === 'deactivated_by' && ! AkunNonaktif::skemaSiap()) {
                continue;
            }

            if (DB::table($tabel)->where($kolom, $id)->exists()) {
                return true;
            }
        }

        return DB::table('alumni_codes')->where('redeemed_by', 'admin:'.$id)->exists();
    }
}
