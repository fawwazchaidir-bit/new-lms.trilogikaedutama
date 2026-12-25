<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * N5 (L-13b): satu jawaban atas "siapa membuka isi kelas ini, dan sebagai apa". Dipakai SEMUA jalur isi kelas (Classroom\Show,
 * hook EnforceCourseAccess untuk kuis, Pre/Post-Test, dan tugas akhir, unduhan dokumen, dan unduhan berkas tugas), supaya tidak ada
 * jalur yang menurunkan "staf" dari hasRole sendiri-sendiri (akar celah N5: instruktur mana pun lolos ke kelas DRAF instruktur lain).
 *
 *  - STAF    : Gate `kursus.lihat-kelas` lolos (admin; instruktur pemilik; instruktur untuk kursus yang sudah tayang). Mode pratinjau,
 *              progres tidak dicatat.
 *  - PESERTA : aturan enrollment yang SUDAH ADA berlaku apa adanya (tidak diubah). Juga bagi admin/instruktur yang ditolak Gate tetapi
 *              punya enrollment (usulan N24): hak belajarnya sebagai peserta tidak hilang. Tamu juga jatuh ke sini (semua jalur isi
 *              kelas sudah di balik `auth`; jalur peserta menolaknya sendiri).
 *  - DITOLAK : admin/instruktur AKTIF yang ditolak Gate dan tidak punya enrollment. Jalur harus menjawab 403 (bukan alihan, bukan 404),
 *              sebelum membaca atau menyajikan apa pun dari kursus.
 *
 * Akun nonaktif tidak memegang peran apa pun (Kewenangan::punyaPeran), jadi Gate false dan stafPanel false: jatuh ke PESERTA, sama
 * dengan peserta biasa (dan middleware TolakAkunNonaktif sudah menolaknya lebih dulu).
 *
 * Biaya: satu kueri `exists` hanya untuk staf yang ditolak Gate; peserta dan staf yang lolos tidak menambah kueri.
 */
final class AksesKelas
{
    public const STAF = 'staf';

    public const PESERTA = 'peserta';

    public const DITOLAK = 'ditolak';

    /** @return self::STAF|self::PESERTA|self::DITOLAK */
    public static function untuk(?User $user, Course $course): string
    {
        if (Gate::forUser($user)->allows('kursus.lihat-kelas', $course)) {
            return self::STAF;
        }

        // Dihitung `enrolled()` (termasuk kedaluwarsa): staf dengan enrollment kedaluwarsa jatuh ke jalur peserta yang sudah ada
        // (pesan perpanjangan), tidak diperlakukan sebagai penyusup. Enrollment yang dibatalkan tidak dihitung.
        if (Kewenangan::stafPanel($user)
            && ! Enrollment::where('user_id', $user->getKey())->where('course_id', $course->getKey())->enrolled()->exists()) {
            return self::DITOLAK;
        }

        return self::PESERTA;
    }
}
