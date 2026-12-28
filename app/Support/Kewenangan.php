<?php

namespace App\Support;

use App\Models\Course;
use App\Models\User;
use App\Policies\CoursePolicy;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Gate;

/**
 * L-13a: satu-satunya sumber kewenangan aplikasi (instruksi L-13 butir 3.1, keputusan U1: ditulis di kode, bukan tabel permission).
 *
 * Konvensi:
 *  - Nama Gate Bahasa Indonesia, huruf kecil, `{objek}.{kata-kerja}` dipisah tanda hubung bila perlu (`kursus.hapus`,
 *    `kategori.kelola`, `kursus.kelola-isi`). Gate yang berargumen Course didelegasikan ke CoursePolicy::GATE; Gate yang berargumen
 *    akun lain (`akun.*`) didelegasikan ke UserPolicy::GATE (L-13b).
 *  - Komponen Livewire (Gate::authorize), controller, dan tampilan (@can) memakai nama Gate ini; rute kursus, kategori, pengguna,
 *    dan panel memakai `can:`. SISA: rute admin-saja lain (enrollment, kode alumni, promo, pusat bantuan, transaksi, outbox FMS,
 *    In-House) masih `role:admin` di routes/web.php, sementara menu dan dasbornya memakai Gate (dua sumber untuk hasil yang sama
 *    hari ini; superadmin lolos keduanya karena selalu juga memegang peran `admin`). `hasRole` dipanggil HANYA di periksaPeran()
 *    di bawah; hal lain meminta helper peran (admin(), superadmin(), instruktur(), ...).
 *  - Semua helper menerima null (tamu) dan mengembalikan false, jadi Gate aman dipakai tanpa login.
 *
 * Jangan membuat Permission Spatie bernama sama dengan Gate: spatie/laravel-permission memasang Gate::before yang
 * mencari Permission bernama sama dan akan MENANG atas Gate ini (tes PenjagaStrukturKewenanganTest menjaganya).
 *
 * L-13b (superadmin dan akun nonaktif):
 *  - Superadmin = DUA peran yang benar-benar tersimpan: `admin` dan `superadmin` (usulan N11). Lebih dari 30 pemeriksaan `admin`
 *    berdiri sendiri (rute role:admin, hasRole('admin'), User::role('admin')), sebagian di berkas uang/FMS yang tidak boleh disentuh;
 *    hanya pemasangan ganda di basis data yang lolos di semua tempat sekaligus. Jaminannya dipegang SATU penulis peran
 *    (App\Services\PengelolaAkun) dan predikat superadmin() mensyaratkan keduanya (gagal-tutup bila data menyimpang).
 *  - Akun nonaktif (users.deactivated_at) TIDAK memegang peran apa pun di sini: punyaPeran() false (pertahanan berlapis bagi sesi yang
 *    sudah hidup, pekerja antrean, dan panggilan Gate langsung). Pengecualian: tingkatAkun() sengaja mengabaikan status nonaktif,
 *    supaya akun admin yang dinonaktifkan tetap bertingkat admin (admin biasa tidak boleh menyentuhnya).
 *  - Aturan "bukan diri sendiri" dan "bukan superadmin terakhir" BUKAN otorisasi: dihitung App\Services\PengelolaAkun dengan pesan
 *    Indonesia, sesudah otorisasi lolos (usulan N13).
 */
final class Kewenangan
{
    public const PERAN_ADMIN = 'admin';
    public const PERAN_INSTRUKTUR = 'instructor';
    public const PERAN_PESERTA = 'student';
    public const PERAN_SUPERADMIN = 'superadmin';

    /** Tingkat akun (dipakai UserPolicy): superadmin > admin > instruktur > peserta (akun tanpa peran dihitung peserta). */
    public const TINGKAT_PESERTA = 0;
    public const TINGKAT_INSTRUKTUR = 1;
    public const TINGKAT_ADMIN = 2;
    public const TINGKAT_SUPERADMIN = 3;

    /**
     * Gate tanpa model yang hanya dipegang admin (nama => baris matriks instruksi L-13 bagian 2). Satu baris per Gate:
     * menambah Gate "khusus admin" cukup menambah satu baris di sini.
     */
    public const GATE_KHUSUS_ADMIN = [
        'kursus.lihat-semua' => 'Melihat daftar kursus di panel: semua kursus (instruktur: hanya miliknya)',
        'kursus.ubah-halaman-program' => 'Konten halaman program (FAQ, testimoni, profil fasilitator, flyer): tetap admin saja (usulan N3; foto fasilitator juga oleh pemiliknya, L-18b)',
        'kategori.kelola' => 'Kategori (buat, ubah, hapus)',
        'keuangan.lihat' => 'Transaksi, ekspor, outbox FMS, dan pendapatan di dasbor',
        'promo.kelola' => 'Kode promo',
        'enrollment.kelola' => 'Enrollment manual',
        'kode-alumni.lihat' => 'Kode alumni',
        'inhouse.kelola' => 'Permintaan In-House',
        'pusat-bantuan.kelola' => 'Pusat bantuan',
        'pengguna.kelola' => 'Menu dan rute pengelolaan akun (peserta dan instruktur; logika per-akun ada di UserPolicy)',
    ];

    /** Gate tanpa model yang dipegang seluruh staf panel (admin dan instruktur). */
    public const GATE_STAF_PANEL = [
        'panel.masuk' => 'Masuk panel admin',
        'kursus.lihat-daftar' => 'Melihat daftar kursus di panel',
    ];

    /** L-18b: Gate tanpa model yang dipegang instruktur aktif, selalu atas data akunnya SENDIRI. */
    public const GATE_KHUSUS_INSTRUKTUR = [
        'profil.ubah-foto-fasilitator' => 'Foto profil fasilitator milik sendiri (gelar dan bio tetap admin; pengecualian N3, keputusan U5)',
    ];

    /**
     * L-13b: Gate tanpa model yang hanya dipegang superadmin. `admin.kelola` = mengelola akun admin; `superadmin.kelola` = menjadikan
     * atau mencabut superadmin. Dipakai tampilan dan penjaga komponen untuk bagian yang hanya milik superadmin; logika per akun
     * (target, tingkat, diri sendiri) ada di UserPolicy dan App\Services\PengelolaAkun.
     */
    public const GATE_KHUSUS_SUPERADMIN = [
        'admin.kelola' => 'Akun admin: buat, ubah, nonaktifkan, jadikan/cabut admin (hanya superadmin)',
        'superadmin.kelola' => 'Akun superadmin: jadikan/cabut superadmin (hanya superadmin; bukan diri sendiri, bukan superadmin terakhir)',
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

        foreach (array_keys(self::GATE_KHUSUS_INSTRUKTUR) as $nama) {
            Gate::define($nama, fn (?User $user) => self::instruktur($user));
        }

        self::daftarkanAkun();

        // Policy didaftarkan eksplisit (bukan hanya auto-discovery) supaya $this->authorize('delete', $course) dan
        // @can('delete', $course) pasti memakai CoursePolicy; Gate berbahasa Indonesia mengarah ke metode yang sama.
        Gate::policy(Course::class, CoursePolicy::class);

        foreach (CoursePolicy::GATE as $nama => $metode) {
            Gate::define($nama, CoursePolicy::class.'@'.$metode);
        }
    }

    /** L-13b: Gate akun. Gate tanpa model (superadmin) dan Gate per akun lewat UserPolicy::GATE. */
    private static function daftarkanAkun(): void
    {
        foreach (array_keys(self::GATE_KHUSUS_SUPERADMIN) as $nama) {
            Gate::define($nama, fn (?User $user) => self::superadmin($user));
        }

        Gate::policy(User::class, UserPolicy::class);

        foreach (UserPolicy::GATE as $nama => $metode) {
            Gate::define($nama, UserPolicy::class.'@'.$metode);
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
        return self::GATE_STAF_PANEL + self::GATE_KHUSUS_ADMIN + self::GATE_KHUSUS_INSTRUKTUR + self::GATE_KHUSUS_SUPERADMIN + CoursePolicy::BARIS_MATRIKS + UserPolicy::BARIS_MATRIKS;
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Helper peran: satu-satunya tempat yang memanggil Spatie hasRole.
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Apakah pengguna memegang salah satu peran. Tamu (null) selalu false, dan akun nonaktif juga false (L-13b): sesi yang sudah
     * hidup, pekerja antrean, dan panggilan Gate langsung tidak boleh bertindak sebagai staf setelah akunnya dinonaktifkan.
     */
    public static function punyaPeran(?User $user, string ...$peran): bool
    {
        return self::periksaPeran($user, $peran, false);
    }

    /** SATU-SATUNYA pemanggil Spatie hasAnyRole di aplikasi (dijaga PenjagaStrukturKewenanganTest). */
    private static function periksaPeran(?User $user, array $peran, bool $abaikanNonaktif): bool
    {
        if ($user === null || $peran === []) {
            return false;
        }

        if (! $abaikanNonaktif && AkunNonaktif::nonaktif($user)) {
            return false;
        }

        return $user->hasAnyRole($peran);
    }

    /**
     * Superadmin = memegang peran `superadmin` DAN `admin` (usulan N11). Gagal-tutup: data menyimpang (peran superadmin tanpa admin)
     * tidak membuat siapa pun menjadi superadmin sampai diperbaiki (perintah `pengguna:jadikan-superadmin` memperbaikinya).
     */
    public static function superadmin(?User $user): bool
    {
        return self::punyaPeran($user, self::PERAN_SUPERADMIN) && self::admin($user);
    }

    /**
     * Tingkat sebuah akun sebagai TARGET (bukan aktor). Tertinggi menang; akun tanpa peran dihitung peserta. Status nonaktif
     * SENGAJA diabaikan: akun admin yang dinonaktifkan tetap bertingkat admin, jadi admin biasa tidak bisa mengaktifkan atau
     * mengubahnya, dan superadmin yang dinonaktifkan tidak turun pangkat di mata kebijakan.
     */
    public static function tingkatAkun(User $akun): int
    {
        return match (true) {
            self::periksaPeran($akun, [self::PERAN_SUPERADMIN], true) => self::TINGKAT_SUPERADMIN,
            self::periksaPeran($akun, [self::PERAN_ADMIN], true) => self::TINGKAT_ADMIN,
            self::periksaPeran($akun, [self::PERAN_INSTRUKTUR], true) => self::TINGKAT_INSTRUKTUR,
            default => self::TINGKAT_PESERTA,
        };
    }

    /** Nama peran tertinggi sebuah akun untuk tampilan dan formulir: superadmin, admin, instructor, atau student. */
    public static function namaPeran(User $akun): string
    {
        return match (self::tingkatAkun($akun)) {
            self::TINGKAT_SUPERADMIN => self::PERAN_SUPERADMIN,
            self::TINGKAT_ADMIN => self::PERAN_ADMIN,
            self::TINGKAT_INSTRUKTUR => self::PERAN_INSTRUKTUR,
            default => self::PERAN_PESERTA,
        };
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
