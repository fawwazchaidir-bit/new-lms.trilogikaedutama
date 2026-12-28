<?php

namespace App\Services;

use App\Exceptions\AturanAkunDilanggar;
use App\Models\User;
use App\Support\AkunNonaktif;
use App\Support\Kewenangan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * L-13b: SATU-SATUNYA penulis akun (membuat, mengubah, menetapkan peran, superadmin, nonaktifkan, aktifkan). Komponen UserManager dan
 * perintah `pengguna:jadikan-superadmin` memanggilnya; tes struktur menjaga bahwa tidak ada penulis peran lain (daftar putih).
 *
 * Pelaku `?User`: null = konsol (perintah artisan, saluran tepercaya tanpa Gate). Untuk pelaku bukan null, SETIAP operasi:
 *  1. berjalan di satu transaksi DB;
 *  2. (operasi peran/status) lebih dulu mengunci baris peran `superadmin` sebagai mutex tunggal, sehingga dua superadmin yang
 *     saling menonaktifkan/mencabut serentak diurutkan dan hanya satu yang bisa lolos aturan "superadmin terakhir";
 *  3. memuat ULANG pelaku dan target dari basis data dengan kunci baris dan relasi peran segar, lalu mengevaluasi Gate ulang untuk
 *     pelaku segar atas target segar: pelaku yang perannya baru dicabut atau yang baru dinonaktifkan langsung ditolak (403), dan
 *     target yang baru dipromosikan tidak lolos dengan keputusan kedaluwarsa;
 *  4. memeriksa aturan bisnis (AturanAkunDilanggar, pesan Indonesia, tanpa efek samping): bukan diri sendiri (usulan N13), bukan
 *     superadmin terakhir, status sudah sesuai;
 *  5. menulis, lalu mencatat log SESUDAH transaksi berhasil.
 *
 * Log (kanal bawaan, konteks hanya id; TIDAK pernah email, nama, atau token): user.created, user.role_changed,
 * user.superadmin_granted, user.superadmin_revoked, user.deactivated, user.reactivated, dan admin.user_email_changed (nama lama,
 * dikunci tes lama). Kunci: pelaku (id, atau teks `console`), target, peran_lama, peran_baru.
 *
 * Invarian superadmin: akun superadmin SELALU juga memegang peran `admin` (usulan N11). Mencabut superadmin tidak mencabut admin.
 */
class PengelolaAkun
{
    /** Peran yang boleh ditetapkan lewat tetapkanPeran() dan buat(); `superadmin` hanya lewat jadikanSuperadmin(). */
    public const PERAN_BIASA = [Kewenangan::PERAN_PESERTA, Kewenangan::PERAN_INSTRUKTUR, Kewenangan::PERAN_ADMIN];

    /** Pelaku konsol dalam log. */
    public const PELAKU_KONSOL = 'console';

    /** L-18a: isian email akun lain berisi email pelaku (isi otomatis pengelola kata sandi browser). */
    public const PESAN_EMAIL_PELAKU = 'Email ini milik akun Anda sendiri. Periksa kembali isian email.';

    /** Perbandingan email tanpa membedakan huruf besar/kecil dan spasi tepi (sama longgarnya dengan indeks unik users.email). */
    public static function emailSama(mixed $a, mixed $b): bool
    {
        return is_string($a) && is_string($b) && mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Membuat dan mengubah data
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Membuat akun baru dengan satu peran biasa (student, instructor, admin). Gate `akun.buat` untuk peran itu.
     *
     * @param  array{name: string, email: string, password: string}  $data  kata sandi polos (di-hash di sini)
     */
    public function buat(User $pelaku, array $data, string $peran): User
    {
        $akun = DB::transaction(function () use ($pelaku, $data, $peran) {
            [$p] = $this->muat($pelaku, null);
            $this->otorisasi($p, 'akun.buat', [$peran]);

            if (! in_array($peran, self::PERAN_BIASA, true)) {
                throw new AuthorizationException;
            }

            $akun = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
            ]);

            $this->pasangPeran($akun, [$peran], sinkron: false);

            return $akun;
        });

        $this->lupakanCacheIzin();
        Log::info('user.created', ['pelaku' => $pelaku->getKey(), 'target' => $akun->getKey(), 'peran_baru' => $peran]);

        return $akun;
    }

    /**
     * Mengubah nama, email, dan kata sandi (kosong = tidak berubah), dan (bila $peranBaru diberikan) perannya dalam SATU transaksi.
     * Mengganti email mencabut semua jalur masuk yang dibuat untuk alamat lama (Audit E1): tautan masuk, token atur kata sandi, sesi,
     * dan token ingat-saya; log lama `admin.user_email_changed` dipertahankan persis (alamatnya sendiri tidak ditulis).
     *
     * @param  array{name?: string, email?: string, password?: string|null}  $data
     * @return array{akun: User, email_berubah: bool, peran_berubah: bool}
     */
    public function perbarui(User $pelaku, User $target, array $data, ?string $peranBaru = null): array
    {
        $hasil = DB::transaction(function () use ($pelaku, $target, $data, $peranBaru) {
            if ($peranBaru !== null) {
                $this->kunciMutexSuperadmin();
            }

            [$p, $t] = $this->muat($pelaku, $target);
            $this->otorisasi($p, 'akun.ubah', [$t]);
            $this->tolakDiriSendiri($p, $t, 'Ubah data akun Anda sendiri lewat halaman Profil.');

            // L-18a: jaring pengaman isi otomatis browser. Ditolak sebelum menulis, jadi nama dan kata sandi target juga tidak berubah.
            if (self::emailSama($data['email'] ?? null, $p->email)) {
                throw new AturanAkunDilanggar(self::PESAN_EMAIL_PELAKU);
            }

            $emailLama = $t->email;

            $t->fill(Arr::only($data, ['name', 'email']));

            if (! empty($data['password'])) {
                $t->password = Hash::make($data['password']);
            }

            $t->save();

            $emailBerubah = $t->email !== $emailLama;

            if ($emailBerubah) {
                $this->putusAkses($t, $emailLama);
            }

            $perubahanPeran = $peranBaru === null ? null : $this->ubahPeran($p, $t, $peranBaru);

            return ['akun' => $t, 'email_berubah' => $emailBerubah, 'peran_berubah' => $perubahanPeran !== null, 'perubahan_peran' => $perubahanPeran];
        });

        if ($hasil['peran_berubah']) {
            $this->lupakanCacheIzin();
            $this->catatPeranBerubah($pelaku, $hasil['akun'], $hasil['perubahan_peran']);
        }

        if ($hasil['email_berubah']) {
            Log::info('admin.user_email_changed', ['admin_id' => $pelaku->getKey(), 'user_id' => $hasil['akun']->getKey()]);
        }

        return ['akun' => $hasil['akun'], 'email_berubah' => $hasil['email_berubah'], 'peran_berubah' => $hasil['peran_berubah']];
    }

    /**
     * Menetapkan SATU peran biasa (student, instructor, admin) pada akun: peserta ⇄ instruktur oleh admin (U7), menjadikan atau
     * menurunkan admin hanya oleh superadmin. Gate `akun.tetapkan-peran`. Akun tanpa peran dianggap peserta; menetapkan `student`
     * padanya memasang peran itu secara eksplisit (perilaku lama). Mengembalikan true bila peran berubah.
     */
    public function tetapkanPeran(User $pelaku, User $target, string $peranBaru): bool
    {
        $hasil = DB::transaction(function () use ($pelaku, $target, $peranBaru) {
            $this->kunciMutexSuperadmin();
            [$p, $t] = $this->muat($pelaku, $target);

            return $this->ubahPeran($p, $t, $peranBaru);
        });

        if ($hasil === null) {
            return false;
        }

        $this->lupakanCacheIzin();
        $this->catatPeranBerubah($pelaku, $target, $hasil);

        return true;
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Superadmin
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Menjadikan akun superadmin: memasang `superadmin` dan memastikan `admin` ikut terpasang, TANPA melepas peran lain. Pelaku
     * null = konsol (perintah artisan; perintah itu sendiri menolak akun bukan admin kecuali --izinkan-bukan-admin, sedangkan
     * layanan tidak membatasi, usulan N14); pelaku bukan null wajib superadmin dan target wajib akun ADMIN (Gate
     * `akun.jadikan-superadmin`). Akun nonaktif ditolak. Mengembalikan true bila ada yang berubah; sudah superadmin dan
     * admin = false tanpa log. Peran `superadmin` dibuat bila belum ada (instalasi baru; migrasi peran bersyarat, usulan N15).
     */
    public function jadikanSuperadmin(?User $pelaku, User $target): bool
    {
        $hasil = DB::transaction(function () use ($pelaku, $target) {
            $this->kunciMutexSuperadmin();
            [$p, $t] = $this->muat($pelaku, $target);
            $this->otorisasi($p, 'akun.jadikan-superadmin', [$t]);

            if (AkunNonaktif::nonaktif($t)) {
                throw new AturanAkunDilanggar('Akun nonaktif tidak dapat dijadikan superadmin. Aktifkan akunnya terlebih dahulu.');
            }

            $punyaSuperadmin = $t->roles->contains('name', Kewenangan::PERAN_SUPERADMIN);
            $punyaAdmin = $t->roles->contains('name', Kewenangan::PERAN_ADMIN);

            if ($punyaSuperadmin && $punyaAdmin) {
                return null;
            }

            $lama = $this->namaPeranTersimpan($t);

            $this->pasangPeran($t, [Kewenangan::PERAN_ADMIN, Kewenangan::PERAN_SUPERADMIN], sinkron: false);

            return [$lama, $this->namaPeranTersimpan($t), $punyaSuperadmin];
        });

        if ($hasil === null) {
            return false;
        }

        $this->lupakanCacheIzin();

        // Superadmin sudah ada tetapi `admin` hilang (data menyimpang): perbaikan dicatat sebagai perubahan peran biasa.
        Log::info($hasil[2] ? 'user.role_changed' : 'user.superadmin_granted', [
            'pelaku' => $pelaku?->getKey() ?? self::PELAKU_KONSOL,
            'target' => $target->getKey(),
            'peran_lama' => $hasil[0],
            'peran_baru' => $hasil[1],
        ]);

        return true;
    }

    /**
     * Mencabut peran superadmin; peran `admin` TETAP. Gate `akun.cabut-superadmin`. Ditolak dengan pesan: diri sendiri, dan
     * superadmin terakhir (yang aktif).
     */
    public function cabutSuperadmin(User $pelaku, User $target): bool
    {
        $hasil = DB::transaction(function () use ($pelaku, $target) {
            $this->kunciMutexSuperadmin();
            [$p, $t] = $this->muat($pelaku, $target);
            $this->otorisasi($p, 'akun.cabut-superadmin', [$t]);
            $this->tolakDiriSendiri($p, $t, 'Anda tidak dapat mencabut peran superadmin Anda sendiri.');

            if (! $this->adaSuperadminAktifLain($t)) {
                throw new AturanAkunDilanggar('Superadmin terakhir tidak dapat dicabut. Jadikan akun lain superadmin terlebih dahulu.');
            }

            $lama = $this->namaPeranTersimpan($t);

            $t->removeRole(Kewenangan::PERAN_SUPERADMIN);
            $t->unsetRelation('roles');

            return [$lama, $this->namaPeranTersimpan($t->load('roles'))];
        });

        $this->lupakanCacheIzin();
        Log::info('user.superadmin_revoked', ['pelaku' => $pelaku->getKey(), 'target' => $target->getKey(), 'peran_lama' => $hasil[0], 'peran_baru' => $hasil[1]]);

        return true;
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Nonaktifkan dan aktifkan
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Menonaktifkan akun (satu-satunya jalan bagi akun yang punya riwayat; akun kosong: App\Support\HapusAkunAman). Data tidak tersentuh; akun tidak bisa masuk, sesi, token API,
     * tautan masuk, dan token ingat-saya dicabut. Gate `akun.nonaktifkan`. Ditolak dengan pesan: kolom belum ada (migrasi belum
     * dijalankan), diri sendiri, dan superadmin terakhir. Sudah nonaktif = false tanpa menimpa deactivated_by.
     */
    public function nonaktifkan(User $pelaku, User $target): bool
    {
        $hasil = DB::transaction(function () use ($pelaku, $target) {
            $this->kunciMutexSuperadmin();
            [$p, $t] = $this->muat($pelaku, $target);
            $this->otorisasi($p, 'akun.nonaktifkan', [$t]);
            $this->pastikanSkemaSiap();
            $this->tolakDiriSendiri($p, $t, 'Akun Anda sendiri tidak dapat dinonaktifkan.');

            if (AkunNonaktif::nonaktif($t)) {
                return false;
            }

            if (Kewenangan::tingkatAkun($t) === Kewenangan::TINGKAT_SUPERADMIN && ! $this->adaSuperadminAktifLain($t)) {
                throw new AturanAkunDilanggar('Superadmin terakhir tidak dapat dinonaktifkan. Jadikan akun lain superadmin terlebih dahulu.');
            }

            // forceFill: kolom nonaktif sengaja BUKAN $fillable (mass assignment dari payload tidak boleh menyentuhnya).
            $t->forceFill(['deactivated_at' => now(), 'deactivated_by' => $p->getKey()]);
            $t->save();
            $this->putusAkses($t, null, termasukTokenApi: true);

            return true;
        });

        if ($hasil) {
            Log::info('user.deactivated', ['pelaku' => $pelaku->getKey(), 'target' => $target->getKey()]);
        }

        return $hasil;
    }

    /** Mengaktifkan kembali akun yang dinonaktifkan. Gate `akun.aktifkan`. Sudah aktif = false. */
    public function aktifkan(User $pelaku, User $target): bool
    {
        $hasil = DB::transaction(function () use ($pelaku, $target) {
            $this->kunciMutexSuperadmin();
            [$p, $t] = $this->muat($pelaku, $target);
            $this->otorisasi($p, 'akun.aktifkan', [$t]);
            $this->pastikanSkemaSiap();

            if (! AkunNonaktif::nonaktif($t)) {
                return false;
            }

            $t->forceFill(['deactivated_at' => null, 'deactivated_by' => null]);
            $t->save();

            return true;
        });

        if ($hasil) {
            Log::info('user.reactivated', ['pelaku' => $pelaku->getKey(), 'target' => $target->getKey()]);
        }

        return $hasil;
    }

    /**
     * Memutus semua jalur masuk akun: tautan masuk yang belum dipakai, token atur kata sandi untuk email lama (bila diberikan), semua
     * sesi (hanya efektif untuk driver sesi `database`; untuk driver lain middleware TolakAkunNonaktif memutus sesi pada permintaan
     * pertama sesudah dinonaktifkan, usulan N22), token ingat-saya, dan
     * (bila diminta) token API. Pola revokeAccessAfterEmailChange lama milik UserManager.
     */
    public function putusAkses(User $user, ?string $emailLama = null, bool $termasukTokenApi = false): void
    {
        DB::table('login_links')->where('user_id', $user->getKey())->delete();

        if ($emailLama !== null) {
            DB::table('password_reset_tokens')->where('email', $emailLama)->delete();
        }

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->getKey())->delete();
        }

        if ($termasukTokenApi) {
            $user->tokens()->delete();
        }

        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Pembantu
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Inti penetapan peran (dipakai tetapkanPeran dan perbarui), dipanggil di dalam transaksi pada pelaku dan target segar.
     *
     * @return array{0: string, 1: string}|null  [peran lama, peran baru], atau null bila tidak ada yang berubah
     */
    private function ubahPeran(?User $pelaku, User $target, string $peranBaru): ?array
    {
        $this->otorisasi($pelaku, 'akun.tetapkan-peran', [$target, $peranBaru]);
        $this->tolakDiriSendiri($pelaku, $target, 'Anda tidak dapat mengubah peran akun Anda sendiri.');

        if (! in_array($peranBaru, self::PERAN_BIASA, true)) {
            throw new AuthorizationException;
        }

        $lama = $this->namaPeranTersimpan($target);

        if ($lama === $peranBaru) {
            return null;
        }

        $this->pasangPeran($target, [$peranBaru], sinkron: true);

        return [$lama, $peranBaru];
    }

    /** @param  array{0: string, 1: string}  $perubahan */
    private function catatPeranBerubah(?User $pelaku, User $target, array $perubahan): void
    {
        Log::info('user.role_changed', [
            'pelaku' => $pelaku?->getKey() ?? self::PELAKU_KONSOL,
            'target' => $target->getKey(),
            'peran_lama' => $perubahan[0],
            'peran_baru' => $perubahan[1],
        ]);
    }

    /**
     * L-18b: kunci dan pemuatan ulang yang sama dengan operasi peran/status, untuk App\Support\HapusAkunAman. Wajib di dalam transaksi.
     *
     * @return array{0: User, 1: User} pelaku dan target segar
     */
    public function kunciPelakuDanTarget(User $pelaku, User $target): array
    {
        $this->kunciMutexSuperadmin();

        return $this->muat($pelaku, $target);
    }

    /** Mutex tunggal operasi peran/status: baris peran `superadmin` (kosong bila peran belum ada: tidak ada yang perlu dijaga). */
    private function kunciMutexSuperadmin(): void
    {
        Role::query()->where('name', Kewenangan::PERAN_SUPERADMIN)->where('guard_name', 'web')->lockForUpdate()->first();
    }

    /**
     * Pelaku dan target dimuat ULANG dengan kunci baris (urut id, menghindari deadlock) dan relasi peran segar.
     *
     * @return array{0: ?User, 1: ?User}
     */
    private function muat(?User $pelaku, ?User $target): array
    {
        $ids = array_values(array_unique(array_filter([$pelaku?->getKey(), $target?->getKey()])));
        sort($ids);

        $baris = $ids === []
            ? collect()
            : User::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->load('roles')->keyBy('id');

        $pelakuSegar = null;

        if ($pelaku !== null) {
            // Pelaku yang sudah tidak ada tidak mungkin berwenang.
            $pelakuSegar = $baris->get($pelaku->getKey()) ?? throw new AuthorizationException;
        }

        $targetSegar = null;

        if ($target !== null) {
            $targetSegar = $baris->get($target->getKey()) ?? throw new AturanAkunDilanggar('Akun tidak ditemukan. Muat ulang halaman.');
        }

        return [$pelakuSegar, $targetSegar];
    }

    /** Gate dievaluasi ulang untuk pelaku segar (konsol, pelaku null, tepercaya). Melempar AuthorizationException (403). */
    private function otorisasi(?User $pelaku, string $gate, array $argumen = []): void
    {
        if ($pelaku === null) {
            return;
        }

        Gate::forUser($pelaku)->authorize($gate, $argumen);
    }

    private function tolakDiriSendiri(?User $pelaku, User $target, string $pesan): void
    {
        if ($pelaku !== null && (int) $pelaku->getKey() === (int) $target->getKey()) {
            throw new AturanAkunDilanggar($pesan);
        }
    }

    private function pastikanSkemaSiap(): void
    {
        if (! AkunNonaktif::skemaSiap()) {
            throw new AturanAkunDilanggar('Fitur nonaktifkan belum siap: migrasi basis data belum dijalankan. Hubungi pengelola server.');
        }
    }

    /**
     * Masih ada superadmin AKTIF selain $target (memegang peran superadmin dan admin, konsisten dengan Kewenangan::superadmin).
     * Dipanggil di dalam transaksi yang memegang mutex superadmin.
     */
    private function adaSuperadminAktifLain(User $target): bool
    {
        return User::query()
            ->aktif()
            ->whereKeyNot($target->getKey())
            ->whereHas('roles', fn ($q) => $q->where('roles.name', Kewenangan::PERAN_SUPERADMIN)->where('roles.guard_name', 'web'))
            ->whereHas('roles', fn ($q) => $q->where('roles.name', Kewenangan::PERAN_ADMIN)->where('roles.guard_name', 'web'))
            ->exists();
    }

    /** Satu-satunya tempat yang menulis peran (assignRole/syncRoles). Peran dibuat bila belum ada. */
    private function pasangPeran(User $akun, array $peran, bool $sinkron): void
    {
        foreach ($peran as $nama) {
            Role::findOrCreate($nama, 'web');
        }

        $sinkron ? $akun->syncRoles($peran) : $akun->assignRole($peran);
        $akun->unsetRelation('roles');
    }

    /** Daftar peran tersimpan (terurut, dipisah koma) untuk log dan perbandingan; kosong = akun tanpa peran. */
    private function namaPeranTersimpan(User $akun): string
    {
        return $akun->roles->pluck('name')->sort()->values()->implode(',');
    }

    private function lupakanCacheIzin(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
