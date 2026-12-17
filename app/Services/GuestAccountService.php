<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\QueuedResetPassword;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Paket E (E1 butir 2.1): SATU tempat membuat akun pembeli otomatis dan mengirim tautan atur kata sandi.
 * Dipakai API enroll web utama (EnrollmentApiController) dan checkout tamu, supaya perilakunya tidak bercabang.
 *
 * Perilaku dipindahkan apa adanya dari EnrollmentApiController (teruji): kata sandi acak yang tidak pernah dikirim ke
 * siapa pun, penanganan balapan klik-ganda lewat UniqueConstraintViolationException + sharedLock, role `student`.
 */
class GuestAccountService
{
    /**
     * Cari pengguna dengan email ini, atau buat akun siswa baru. TIDAK membuka transaksi DB sendiri: pemanggil
     * boleh membungkusnya (API enroll) atau tidak (checkout tamu).
     *
     * @return array{0: User, 1: bool} [pengguna, apakah baru dibuat oleh panggilan ini]
     */
    public function findOrCreateStudent(string $name, string $email, ?string $phone = null, ?string $createdVia = null): array
    {
        $user = User::where('email', $email)->first();

        if ($user) {
            return [$user, false];
        }

        try {
            $user = new User([
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                // Password acak yang tidak pernah dikirim ke siapa pun; pembeli baru mengatur password sendiri lewat
                // tautan yang dikirim setelah commit.
                'password' => Hash::make(Str::random(40)),
            ]);
            // Bukan mass assignment: penanda asal akun tidak boleh bisa diisi dari input.
            $user->created_via = $createdVia;
            $user->save();
        } catch (UniqueConstraintViolationException) {
            // Request lain membuat user yang sama sepersekian detik lebih dulu (retry / klik ganda). Pembacaan
            // terkunci WAJIB: SELECT biasa di dalam transaksi membaca snapshot lama (REPEATABLE READ) dan tidak
            // melihat baris yang baru di-commit request lain. sharedLock, bukan lockForUpdate: duplicate-key sudah
            // menahan S-lock pada indeks email, dan beberapa request yang sama-sama meminta X-lock saling menunggu
            // (deadlock).
            return [User::where('email', $email)->sharedLock()->firstOrFail(), false];
        }

        $user->assignRole(Role::firstOrCreate(['name' => 'student']));

        return [$user, true];
    }

    /**
     * Buat token reset dan kirim email tautan atur kata sandi. Pembatasan 60 detik per pengguna dan token diurus
     * PasswordBroker. $newAccount: teks "akun Anda sudah dibuat", bukan teks permintaan atur ulang.
     */
    public function sendSetPasswordLink(string $email, bool $newAccount = false, bool $forceDirect = false): string
    {
        return Password::sendResetLink(['email' => $email], function ($user, $token) use ($newAccount, $forceDirect) {
            $this->deliver($user, new QueuedResetPassword($token, $newAccount), 'tautan atur password', $forceDirect);

            return Password::RESET_LINK_SENT;
        });
    }

    /**
     * Kirim notifikasi email tanpa menahan respons: SMTP yang lambat tidak boleh membuat pembelian terlihat gagal.
     * Mode (config services.api_reset_mail.mode):
     *  - after_response (bawaan): dikirim setelah respons terkirim, di proses yang sama (defer(), Laravel 11), TANPA
     *    antrean. Tidak butuh worker. Ini juga alasan checkout tamu memilih jalur ini untuk email atur kata sandi:
     *    worker produksi hanya memproses 1 job per menit, dan token reset kedaluwarsa 60 menit.
     *  - queue: diantrekan (tabel jobs). Hanya aman bila `queue:work` berjalan.
     * Kegagalan kirim dicatat di log tanpa isi email/token dan tidak menggagalkan pemanggil.
     */
    public function deliver(User $user, Notification $notification, string $label, bool $forceDirect = false): void
    {
        // $forceDirect (audit E1, checkout tamu): token reset kedaluwarsa 60 menit dan worker produksi hanya 1 job per
        // menit, jadi email atur kata sandi pembeli tamu SELALU lewat jalur setelah-respons, walau mode global "queue".
        if (! $forceDirect && config('services.api_reset_mail.mode') === 'queue') {
            try {
                $user->notify($notification);
            } catch (\Throwable $e) {
                Log::error("API: {$label} gagal diantrekan", ['user_id' => $user->id, 'exception' => $e::class, 'error' => self::loggable($e)]);
            }

            return;
        }

        // always: true: tetap dikirim walau respons akhirnya >= 400, seperti pengiriman sinkron sebelumnya.
        defer(function () use ($user, $notification, $label) {
            try {
                $user->notifyNow($notification);
            } catch (\Throwable $e) {
                Log::error("API: {$label} gagal dikirim", ['user_id' => $user->id, 'exception' => $e::class, 'error' => self::loggable($e)]);
            }
        }, always: true);
    }

    /** Pesan galat yang aman dicatat: untuk QueryException hanya pesan driver (tanpa SQL dan binding). */
    public static function loggable(\Throwable $e): string
    {
        return $e instanceof QueryException ? ($e->getPrevious()?->getMessage() ?? $e::class) : $e->getMessage();
    }
}
