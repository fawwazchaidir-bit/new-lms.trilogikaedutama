<?php

namespace App\Support;

use App\Models\Course;
use App\Models\User;
use App\Policies\CoursePolicy;
use Illuminate\Support\Facades\Gate;

/**
 * L-13a: satu-satunya sumber kewenangan aplikasi (instruksi L-13 butir 3.1, keputusan U1: ditulis di kode, bukan tabel permission).
 *
 * Konvensi:
 *  - Nama Gate Bahasa Indonesia, huruf kecil, `{objek}.{kata-kerja}` dipisah tanda hubung bila perlu (`kursus.hapus`,
 *    `kategori.kelola`, `kursus.kelola-isi`). Gate yang berargumen Course didelegasikan ke CoursePolicy::GATE.
 *  - Komponen Livewire (Gate::authorize), controller, dan tampilan (@can) memakai nama Gate ini; rute kursus, kategori, dan
 *    panel memakai `can:`. SISA: rute admin-saja (pengguna, enrollment, kode alumni, promo, pusat bantuan, transaksi, outbox FMS,
 *    In-House) masih `role:admin` di routes/web.php, sementara menu dan dasbornya memakai Gate (dua sumber untuk hasil yang sama
 *    hari ini). Bila sebuah Gate admin-saja diubah (mis. `pengguna.kelola` di L-13b), ganti juga `role:admin` pada rute terkait
 *    menjadi `can:<gate>`; komponennya sendiri (`RequiresAdmin`) juga harus ikut. `hasRole` dipanggil HANYA di punyaPeran()
 *    di bawah; hal lain meminta helper peran (admin(), instruktur(), ...).
 *  - Semua helper menerima null (tamu) dan mengembalikan false, jadi Gate aman dipakai tanpa login.
 *
 * Jangan membuat Permission Spatie bernama sama dengan Gate: spatie/laravel-permission memasang Gate::before yang
 * mencari Permission bernama sama dan akan MENANG atas Gate ini (tes PenjagaStrukturKewenanganTest menjaganya).
 *
 * Penyerahan untuk L-13b (akun, superadmin): lihat docs/paket-e/L13A-GATE-KURSUS-KATEGORI-SIDEBAR.md bagian "Catatan
 * penyerahan". Singkatnya: tambah PERAN_SUPERADMIN, ubah SATU fungsi (punyaPeran), tambah Gate akun lewat daftarkanAkun()
 * dan UserPolicy; tidak ada pemanggil lain yang perlu dirombak.
 */
final class Kewenangan
{
    public const PERAN_ADMIN = 'admin';
    public const PERAN_INSTRUKTUR = 'instructor';
    public const PERAN_PESERTA = 'student';

    /**
     * Gate tanpa model yang hanya dipegang admin (nama => baris matriks instruksi L-13 bagian 2). Satu baris per Gate:
     * menambah Gate "khusus admin" cukup menambah satu baris di sini.
     */
    public const GATE_KHUSUS_ADMIN = [
        'kursus.lihat-semua' => 'Melihat daftar kursus di panel: semua kursus (instruktur: hanya miliknya)',
        'kursus.ubah-halaman-program' => 'Konten halaman program (FAQ, testimoni, profil fasilitator, flyer): tetap admin saja (usulan N3)',
        'kategori.kelola' => 'Kategori (buat, ubah, hapus)',
        'keuangan.lihat' => 'Transaksi, ekspor, outbox FMS, dan pendapatan di dasbor',
        'promo.kelola' => 'Kode promo',
        'enrollment.kelola' => 'Enrollment manual',
        'kode-alumni.lihat' => 'Kode alumni',
        'inhouse.kelola' => 'Permintaan In-House',
        'pusat-bantuan.kelola' => 'Pusat bantuan',
        'pengguna.kelola' => 'Menu dan rute pengelolaan akun (logika per-akun milik L-13b)',
    ];

    /** Gate tanpa model yang dipegang seluruh staf panel (admin dan instruktur). */
    public const GATE_STAF_PANEL = [
        'panel.masuk' => 'Masuk panel admin',
        'kursus.lihat-daftar' => 'Melihat daftar kursus di panel',
    ];

    /**
     * Gate akun milik sendiri (usulan N4). Hapus akun mandiri (`DELETE /profile`) adalah hapus permanen berantai: akun instruktur
     * yang dihapus ikut menghapus SEMUA kursus miliknya (courses.instructor_id cascade), jadi menembus penjagaan "instruktur
     * tidak bisa menghapus kursus". Di L-13a jalur ini ditutup bagi staf dan pemilik kursus; L-13b menggantinya dengan
     * Nonaktifkan bagi semua peran (keputusan U4) dan Gate ini dihapus atau diubah di sana.
     */
    public const GATE_AKUN_SENDIRI = [
        'akun.hapus-sendiri' => 'Hapus permanen akun sendiri: ditutup bagi admin, instruktur, dan pemilik kursus (matriks: hapus permanen tidak ada di aplikasi)',
    ];

    /** Mendaftarkan semua Gate dan Policy. Dipanggil satu baris dari AppServiceProvider::boot(). */
    public static function daftarkan(): void
    {
        foreach (array_keys(self::GATE_STAF_PANEL) as $nama) {
            Gate::define($nama, fn (?User $user) => self::stafPanel($user));
        }

        foreach (array_keys(self::GATE_KHUSUS_ADMIN) as $nama) {
            Gate::define($nama, fn (?User $user) => self::admin($user));
        }

        Gate::define('akun.hapus-sendiri', fn (?User $user) => $user !== null
            && ! self::stafPanel($user)
            && ! Course::query()->where('instructor_id', $user->getKey())->exists());

        // Policy didaftarkan eksplisit (bukan hanya auto-discovery) supaya $this->authorize('delete', $course) dan
        // @can('delete', $course) pasti memakai CoursePolicy; Gate berbahasa Indonesia mengarah ke metode yang sama.
        Gate::policy(Course::class, CoursePolicy::class);

        foreach (CoursePolicy::GATE as $nama => $metode) {
            Gate::define($nama, CoursePolicy::class.'@'.$metode);
        }
    }

    /**
     * Semua nama Gate yang ditetapkan kelas ini dan baris matriks yang diwakilinya. Dipakai tes penjaga struktur dan dokumen;
     * setiap Gate wajib muncul di sini dan di Gate::has().
     *
     * @return array<string, string>
     */
    public static function daftarGate(): array
    {
        return self::GATE_STAF_PANEL + self::GATE_KHUSUS_ADMIN + self::GATE_AKUN_SENDIRI + CoursePolicy::BARIS_MATRIKS;
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Helper peran: satu-satunya tempat yang memanggil Spatie hasRole.
    // ---------------------------------------------------------------------------------------------------------------

    /** Apakah pengguna memegang salah satu peran. Tamu (null) selalu false. */
    public static function punyaPeran(?User $user, string ...$peran): bool
    {
        return $user !== null && $peran !== [] && $user->hasAnyRole($peran);
    }

    public static function admin(?User $user): bool
    {
        return self::punyaPeran($user, self::PERAN_ADMIN);
    }

    public static function instruktur(?User $user): bool
    {
        return self::punyaPeran($user, self::PERAN_INSTRUKTUR);
    }

    /** Admin atau instruktur: boleh masuk panel admin. */
    public static function stafPanel(?User $user): bool
    {
        return self::punyaPeran($user, self::PERAN_ADMIN, self::PERAN_INSTRUKTUR);
    }

    /**
     * Pemilik kursus: pengguna yang MASIH berperan instruktur dan tercatat sebagai instructor_id kursus. Peran instruktur
     * wajib (usulan N2): akun yang diturunkan menjadi peserta tetapi masih tercatat instructor_id kehilangan akses kelola.
     */
    public static function pemilikKursus(?User $user, Course $course): bool
    {
        return self::instruktur($user) && (int) $course->instructor_id === (int) $user->getKey();
    }
}
