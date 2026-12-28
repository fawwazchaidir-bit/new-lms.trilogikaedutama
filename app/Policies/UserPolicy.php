<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Kewenangan;

/**
 * L-13b: kewenangan atas AKUN LAIN (instruksi L-13 bagian 2, baris akun). Satu logika, dua pintu, seperti CoursePolicy: metode
 * berbahasa Inggris untuk `$this->authorize('update', $user)` / `@can('update', $user)`, dan Gate berbahasa Indonesia (GATE) untuk
 * komponen Livewire dan tampilan. Keduanya memanggil metode yang sama di bawah ini.
 *
 * Dasarnya TINGKAT AKUN (Kewenangan::tingkatAkun, tertinggi menang): superadmin > admin > instruktur > peserta (tanpa peran = peserta).
 *  - Admin menyentuh akun sampai tingkat instruktur (membuat, mengubah, menonaktifkan, mengaktifkan, menetapkan peran peserta atau
 *    instruktur: keputusan U7). Admin tidak pernah menyentuh akun admin atau superadmin.
 *  - Superadmin menyentuh akun sampai tingkat admin (termasuk membuat admin dan menurunkannya) dan boleh MENONAKTIFKAN/MENGAKTIFKAN
 *    akun superadmin. Data superadmin lain (nama, email, kata sandi, peran) tidak diubah lewat panel (usulan N14): hanya dicabut
 *    perannya atau dinonaktifkan.
 *  - Menjadikan superadmin hanya atas akun ADMIN (dua langkah sadar: jadikan admin dulu, lalu superadmin; usulan N14). Peran
 *    `superadmin` tidak pernah bisa dipasang lewat `create()`/`assignRole()`.
 *  - Akun yang sedang bertindak harus aktif: akun nonaktif tidak punya peran sama sekali (Kewenangan::punyaPeran false).
 *
 * Yang BUKAN otorisasi dan karena itu tidak ada di sini (diputuskan App\Services\PengelolaAkun setelah otorisasi lolos, dengan pesan
 * Indonesia dan tanpa efek samping): tidak pada diri sendiri, tidak pada superadmin terakhir, akun sudah nonaktif/aktif.
 */
class UserPolicy
{
    /** Nama Gate => metode kebijakan. */
    public const GATE = [
        'akun.lihat' => 'view',
        'akun.ubah' => 'update',
        'akun.buat' => 'create',
        'akun.tetapkan-peran' => 'assignRole',
        'akun.nonaktifkan' => 'deactivate',
        'akun.aktifkan' => 'reactivate',
        'akun.hapus' => 'delete',
        'akun.jadikan-superadmin' => 'grantSuperadmin',
        'akun.cabut-superadmin' => 'revokeSuperadmin',
    ];

    /** Baris matriks (instruksi L-13 bagian 2) yang diwakili tiap Gate di GATE; kunci dan urutannya sama dengan GATE. */
    public const BARIS_MATRIKS = [
        'akun.lihat' => 'Akun peserta dan instruktur: membuka (admin); akun admin: hanya superadmin',
        'akun.ubah' => 'Akun peserta dan instruktur: mengubah nama, email, kata sandi (admin); akun admin: hanya superadmin',
        'akun.buat' => 'Akun peserta dan instruktur: membuat (admin); akun admin: hanya superadmin; superadmin tidak pernah dibuat langsung',
        'akun.tetapkan-peran' => 'Mengubah peran peserta atau instruktur (admin, keputusan U7); menjadikan atau menurunkan admin: hanya superadmin',
        'akun.nonaktifkan' => 'Menonaktifkan akun peserta dan instruktur (admin); akun admin dan superadmin: hanya superadmin',
        'akun.aktifkan' => 'Mengaktifkan kembali akun yang dinonaktifkan (tingkat yang sama dengan menonaktifkan)',
        'akun.hapus' => 'Menghapus permanen akun KOSONG: peserta dan instruktur (admin), admin (hanya superadmin); tidak pernah superadmin atau diri sendiri (L-18b, HapusAkunAman)',
        'akun.jadikan-superadmin' => 'Menjadikan superadmin: hanya superadmin, hanya atas akun admin',
        'akun.cabut-superadmin' => 'Mencabut superadmin: hanya superadmin (bukan diri sendiri dan bukan superadmin terakhir: PengelolaAkun)',
    ];

    /** Melihat daftar pengguna: admin (dan superadmin yang juga admin). */
    public function viewAny(?User $aktor): bool
    {
        return Kewenangan::admin($aktor);
    }

    /** Membuka form sebuah akun. */
    public function view(?User $aktor, User $target): bool
    {
        return $this->bolehMengubahData($aktor, $target);
    }

    /** Mengubah nama, email, dan kata sandi sebuah akun. */
    public function update(?User $aktor, User $target): bool
    {
        return $this->bolehMengubahData($aktor, $target);
    }

    /**
     * Membuat akun dengan peran tertentu. `superadmin` dan nilai lain yang tak dikenal tidak pernah lolos (peran superadmin hanya
     * lewat jadikan-superadmin). Argumen kosong (mis. @can('akun.buat') tanpa peran) = ditolak.
     */
    public function create(?User $aktor, string $peran = ''): bool
    {
        return match ($peran) {
            Kewenangan::PERAN_PESERTA, Kewenangan::PERAN_INSTRUKTUR => Kewenangan::admin($aktor),
            Kewenangan::PERAN_ADMIN => Kewenangan::superadmin($aktor),
            default => false,
        };
    }

    /** Menetapkan peran baru (student, instructor, admin) pada sebuah akun: boleh mengubah datanya DAN boleh membuat peran itu. */
    public function assignRole(?User $aktor, User $target, string $peranBaru = ''): bool
    {
        return $this->bolehMengubahData($aktor, $target) && $this->create($aktor, $peranBaru);
    }

    public function deactivate(?User $aktor, User $target): bool
    {
        return $this->bolehMenyentuh($aktor, $target);
    }

    public function reactivate(?User $aktor, User $target): bool
    {
        return $this->bolehMenyentuh($aktor, $target);
    }

    /**
     * L-18b (keputusan U2): tingkat yang sama dengan mengubah data (superadmin tidak pernah bisa dihapus), dan bukan diri sendiri.
     * Syarat "akun kosong" dan email ketikan diputuskan App\Support\HapusAkunAman sesudah otorisasi ini lolos.
     */
    public function delete(?User $aktor, User $target): bool
    {
        return $this->bolehMengubahData($aktor, $target) && ! $target->is($aktor);
    }

    /** Hanya superadmin, hanya atas akun admin (bukan peserta atau instruktur: dua langkah sadar, usulan N14). */
    public function grantSuperadmin(?User $aktor, User $target): bool
    {
        return Kewenangan::superadmin($aktor) && Kewenangan::tingkatAkun($target) === Kewenangan::TINGKAT_ADMIN;
    }

    /** Hanya superadmin, hanya atas akun superadmin. Diri sendiri dan superadmin terakhir ditolak PengelolaAkun dengan pesan. */
    public function revokeSuperadmin(?User $aktor, User $target): bool
    {
        return Kewenangan::superadmin($aktor) && Kewenangan::tingkatAkun($target) === Kewenangan::TINGKAT_SUPERADMIN;
    }

    /** Data akun (nama, email, kata sandi, peran): akun superadmin tidak termasuk, siapa pun aktornya (usulan N14). */
    private function bolehMengubahData(?User $aktor, User $target): bool
    {
        return $this->bolehMenyentuh($aktor, $target) && Kewenangan::tingkatAkun($target) <= Kewenangan::TINGKAT_ADMIN;
    }

    /** Admin sampai tingkat instruktur; superadmin sampai tingkat superadmin. Aktor wajib admin aktif. */
    private function bolehMenyentuh(?User $aktor, User $target): bool
    {
        if (! Kewenangan::admin($aktor)) {
            return false;
        }

        $batas = Kewenangan::superadmin($aktor) ? Kewenangan::TINGKAT_SUPERADMIN : Kewenangan::TINGKAT_INSTRUKTUR;

        return Kewenangan::tingkatAkun($target) <= $batas;
    }
}
