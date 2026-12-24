<?php

namespace App\Console\Commands;

use App\Exceptions\AturanAkunDilanggar;
use App\Models\User;
use App\Services\PengelolaAkun;
use App\Support\AkunNonaktif;
use App\Support\Kewenangan;
use Illuminate\Console\Command;

/**
 * L-13b (instruksi 3.2, keputusan U8): superadmin pertama ditetapkan ops lewat perintah ini, TANPA UI. Superadmin berikutnya dijadikan
 * oleh superadmin lewat panel Users.
 *
 *   php artisan pengguna:jadikan-superadmin <email>            (konfirmasi interaktif, bawaan "tidak")
 *   php artisan pengguna:jadikan-superadmin <email> --force    (tanpa konfirmasi, untuk non-interaktif)
 *   php artisan pengguna:jadikan-superadmin <email> --izinkan-bukan-admin   (hanya untuk akun yang BUKAN admin; lihat bawah)
 *
 * Pilihan konservatif (usulan N14):
 *  - Akun HARUS sudah ada dan aktif. Perintah tidak membuat akun dan menolak akun nonaktif (aktifkan lebih dulu lewat panel).
 *  - Akun yang BUKAN admin (peserta, instruktur, tanpa peran) DITOLAK secara bawaan, juga dengan --force: salah ketik email yang
 *    kebetulan milik peserta tidak boleh memberi superadmin. Jadikan admin lebih dulu (oleh superadmin lewat panel Users), atau
 *    tambahkan --izinkan-bukan-admin bila ops memang yakin (bootstrap lintas instalasi: konsol adalah saluran tepercaya); opsi
 *    itu tetap meminta konfirmasi tanpa --force dan menampilkan peringatan terang. Akun yang sudah memegang `superadmin`
 *    (data menyimpang tanpa `admin`) boleh diperbaiki tanpa opsi.
 *  - Peran `admin` dan `superadmin` DITAMBAHKAN tanpa melepas peran lain (superadmin selalu juga admin).
 *  - Idempoten: sudah superadmin (dan admin) = tidak ada perubahan dan tidak ada log kedua. Superadmin tanpa peran admin (data
 *    menyimpang) diperbaiki.
 *  - Menolak bila migrasi kolom nonaktif belum dijalankan (superadmin yang tak bisa dinonaktifkan/diperiksa aktif tidak berarti).
 *
 * Log `user.superadmin_granted` (pelaku `console`, id target, peran lama, peran baru) ditulis PengelolaAkun. Email tidak pernah ditulis
 * ke log; email pemilik juga tidak ada di repo, seeder, atau dokumen (hanya diketik ops saat deploy).
 */
class JadikanSuperadmin extends Command
{
    protected $signature = 'pengguna:jadikan-superadmin {email : Email akun yang sudah ada dan aktif} {--force : Lewati konfirmasi (non-interaktif)} {--izinkan-bukan-admin : Izinkan akun yang bukan admin (peserta, instruktur, tanpa peran); bawaannya ditolak}';

    protected $description = 'Jadikan sebuah akun superadmin (memegang peran admin dan superadmin); konfirmasi interaktif, --force untuk non-interaktif';

    public function handle(PengelolaAkun $pengelola): int
    {
        if (! AkunNonaktif::skemaSiap()) {
            $this->error('Migrasi basis data belum dijalankan. Jalankan "php artisan migrate" lebih dulu, lalu ulangi perintah ini.');

            return self::FAILURE;
        }

        $email = mb_strtolower(trim((string) $this->argument('email')));
        $akun = $email === '' ? null : User::query()->where('email', $email)->first();

        if ($akun === null) {
            $this->error('Tidak ada akun dengan email itu. Perintah ini tidak membuat akun; buat akunnya lebih dulu.');

            return self::FAILURE;
        }

        if (AkunNonaktif::nonaktif($akun)) {
            $this->error('Akun ini dinonaktifkan. Aktifkan akunnya lebih dulu lewat panel Users, lalu ulangi perintah ini.');

            return self::FAILURE;
        }

        $akun->load('roles');
        $peranSekarang = $akun->roles->pluck('name')->sort()->implode(', ') ?: '(tanpa peran, dihitung peserta)';

        $this->table(['ID', 'Nama', 'Email', 'Peran sekarang'], [[$akun->getKey(), $akun->name, $akun->email, $peranSekarang]]);

        if ($akun->roles->contains('name', Kewenangan::PERAN_SUPERADMIN) && $akun->roles->contains('name', Kewenangan::PERAN_ADMIN)) {
            $this->info('Akun ini sudah superadmin (dan admin). Tidak ada yang diubah.');

            return self::SUCCESS;
        }

        if (! $akun->roles->contains('name', Kewenangan::PERAN_ADMIN)) {
            // Superadmin tanpa admin (data menyimpang) sudah berhak; selain itu akun yang bukan admin ditolak kecuali diizinkan.
            if (! $akun->roles->contains('name', Kewenangan::PERAN_SUPERADMIN)) {
                if (! $this->option('izinkan-bukan-admin')) {
                    $this->error('Akun ini bukan admin, jadi tidak dijadikan superadmin (cegah salah sasaran). Jadikan admin lebih dulu lewat panel Users, atau ulangi dengan opsi --izinkan-bukan-admin bila Anda yakin akun ini yang dimaksud.');

                    return self::FAILURE;
                }

                $this->warn('PERHATIAN: akun ini bukan admin. Perintah ini akan memberinya peran admin DAN superadmin (peran lain tidak dilepas).');
            }
        }

        if (! $this->option('force') && ! $this->confirm('Jadikan akun di atas superadmin?', false)) {
            $this->warn('Dibatalkan. Tidak ada yang diubah.');

            return self::FAILURE;
        }

        try {
            $berubah = $pengelola->jadikanSuperadmin(null, $akun);
        } catch (AturanAkunDilanggar $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $berubah) {
            // Balapan: proses lain sudah menjadikan akun ini superadmin di antara pemeriksaan dan penulisan. Jangan mengaku selesai.
            $this->info('Akun ini sudah superadmin (dan admin). Tidak ada yang diubah.');

            return self::SUCCESS;
        }

        $this->info("Selesai: akun #{$akun->getKey()} kini superadmin (peran admin dan superadmin terpasang). Jalankan \"php artisan permission:cache-reset\" bila cache izin dipakai bersama.");

        return self::SUCCESS;
    }
}
