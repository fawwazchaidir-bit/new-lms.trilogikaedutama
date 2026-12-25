<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;
use App\Support\Kewenangan;

/**
 * L-13a: kewenangan atas satu kursus (instruksi L-13 bagian 2). Satu logika, dua pintu: metode berbahasa Inggris untuk
 * `$this->authorize('delete', $course)` / `@can('delete', $course)`, dan Gate berbahasa Indonesia (GATE) untuk rute (`can:`),
 * komponen Livewire, dan tampilan. Keduanya memanggil metode yang sama di bawah ini.
 *
 * "Pemilik" = Kewenangan::pemilikKursus(): instruktur yang MASIH berperan instruktur dan tercatat sebagai instructor_id.
 * Instruktur lain, mantan instruktur, peserta, dan tamu tidak punya kewenangan apa pun atas kursus. Superadmin (L-13b)
 * memegang peran admin sehingga otomatis ikut.
 *
 * Metode `delete` dan `create` hanya memeriksa PERAN. Syarat data untuk menghapus (tanpa transaksi, enrollment, sertifikat,
 * dan keterkaitan lain) ada di App\Support\HapusKursusAman, dan dijalankan di server tepat sebelum hapus.
 */
class CoursePolicy
{
    /** Nama Gate => metode kebijakan. */
    public const GATE = [
        'kursus.buat' => 'create',
        'kursus.ubah-info' => 'update',
        'kursus.usul-harga' => 'proposePrice',
        'kursus.atur-harga' => 'setPricing',
        'kursus.hapus' => 'delete',
        'kursus.kelola-isi' => 'manageContent',
        'kursus.nilai-peserta' => 'grade',
        'kursus.lihat-kelas' => 'viewClassroom',
    ];

    /** Baris matriks (instruksi L-13 bagian 2) yang diwakili tiap Gate di GATE; kunci dan urutannya sama dengan GATE. */
    public const BARIS_MATRIKS = [
        'kursus.buat' => 'Membuat kursus baru',
        'kursus.ubah-info' => 'Mengubah info kursus (judul, deskripsi, thumbnail)',
        'kursus.usul-harga' => 'Usulan harga selama kursus masih draf',
        'kursus.atur-harga' => 'Harga final, lama akses, kode produk FMS, status tayang, instruktur kursus, batas percobaan BNSP',
        'kursus.hapus' => 'Menghapus kursus (hanya admin, hanya bila aman)',
        'kursus.kelola-isi' => 'Kurikulum, kuis, Pre/Post-Test, arsip soal, hapus modul/pelajaran/soal',
        'kursus.nilai-peserta' => 'Menilai tugas, melihat nilai dan daftar peserta kursus',
        'kursus.lihat-kelas' => 'Melihat kelas kursus (pratinjau) sebagai staf: admin semua kursus, instruktur kursus miliknya atau yang sudah tayang (N5)',
    ];

    /** Membuat kursus baru: hanya admin (U2). Admin membuat kursus lalu menetapkan instrukturnya. */
    public function create(?User $user): bool
    {
        return Kewenangan::admin($user);
    }

    /** Mengubah info kursus (judul, deskripsi, thumbnail): admin, atau pemilik. */
    public function update(?User $user, Course $course): bool
    {
        return Kewenangan::admin($user) || Kewenangan::pemilikKursus($user, $course);
    }

    /** Mengusulkan harga: admin, atau pemilik selama kursus belum terbit (perilaku yang sudah ada tidak berubah). */
    public function proposePrice(?User $user, Course $course): bool
    {
        return Kewenangan::admin($user)
            || (Kewenangan::pemilikKursus($user, $course) && $course->status !== 'published');
    }

    /**
     * Keputusan komersial yang hanya milik admin: harga final, lama akses, kode produk FMS, status tayang, instruktur
     * kursus, blok sertifikasi dan e-learning mandiri, dan batas percobaan Post-Test BNSP. Argumen kursus opsional
     * (dipakai juga untuk modal "Buat kursus" yang belum punya kursus).
     */
    public function setPricing(?User $user, ?Course $course = null): bool
    {
        return Kewenangan::admin($user);
    }

    /** Hanya peran: admin. Syarat data ada di HapusKursusAman. Instruktur (termasuk pemilik) tidak bisa menghapus kursus. */
    public function delete(?User $user, ?Course $course = null): bool
    {
        return Kewenangan::admin($user);
    }

    /** Mengelola isi: modul, pelajaran, kuis, Pre/Post-Test, arsip soal, dan menghapusnya (aturan riwayat tetap berlaku). */
    public function manageContent(?User $user, Course $course): bool
    {
        return Kewenangan::admin($user) || Kewenangan::pemilikKursus($user, $course);
    }

    /** Menilai tugas, melihat nilai dan daftar peserta. */
    public function grade(?User $user, Course $course): bool
    {
        return Kewenangan::admin($user) || Kewenangan::pemilikKursus($user, $course);
    }

    /**
     * N5 (L-13b): boleh membuka KELAS kursus (pelajaran, dokumen, berkas tugas, kuis, Pre/Post-Test) sebagai STAF, yaitu mode pratinjau
     * tanpa pencatatan progres. Admin: semua kursus. Instruktur: kursus miliknya (status apa pun) atau kursus yang sudah tayang;
     * kursus draf instruktur lain TERTUTUP. Hanya status 'published' yang terbuka (perbandingan ketat), jadi nilai status lain apa pun
     * menutup (gagal-tutup).
     *
     * PERHATIAN: ini BUKAN izin "boleh belajar". Peserta memakai aturan enrollment yang sudah ada, dan tidak melewati Gate ini. Jangan
     * memakai `@can('kursus.lihat-kelas')` untuk menyembunyikan kelas dari peserta. Jalur isi kelas memanggil App\Support\AksesKelas,
     * bukan Gate ini langsung, supaya staf yang ditolak tetapi punya enrollment tetap belajar sebagai peserta.
     */
    public function viewClassroom(?User $user, Course $course): bool
    {
        return Kewenangan::admin($user)
            || Kewenangan::pemilikKursus($user, $course)
            || (Kewenangan::instruktur($user) && $course->status === 'published');
    }
}
