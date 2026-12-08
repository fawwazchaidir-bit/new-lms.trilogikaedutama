<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Course;
use App\Models\Enrollment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use App\Notifications\QueuedResetPassword;
use Spatie\Permission\Models\Role;

class EnrollmentApiController extends Controller
{
    /**
     * Enroll user to a course
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'course_id' => 'required|exists:courses,id',
            'payment_ref' => 'nullable|string',
        ]);

        try {
            DB::beginTransaction();

            $course = Course::findOrFail($request->course_id);
            $isNewUser = false;

            // 1. Find or Create User
            $user = User::where('email', $request->email)->first();

            if (!$user) {
                // Password acak yang tidak pernah dikirim ke siapa pun; pembeli baru mengatur
                // password sendiri lewat tautan yang dikirim setelah commit.
                $isNewUser = true;

                try {
                    $user = User::create([
                        'name' => $request->name,
                        'email' => $request->email,
                        'password' => Hash::make(Str::random(40)),
                    ]);
                } catch (UniqueConstraintViolationException) {
                    // Request lain membuat user yang sama sepersekian detik lebih dulu (retry / klik ganda).
                    // Pembacaan terkunci WAJIB: SELECT biasa di dalam transaksi membaca snapshot lama
                    // (REPEATABLE READ) dan tidak akan melihat baris yang baru di-commit request lain.
                    // sharedLock, bukan lockForUpdate: duplicate-key sudah menahan S-lock pada indeks email,
                    // dan beberapa request yang sama-sama meminta X-lock di atasnya saling menunggu (deadlock).
                    $user = User::where('email', $request->email)->sharedLock()->firstOrFail();
                    $isNewUser = false;
                }

                if ($isNewUser) {
                    $user->assignRole(Role::firstOrCreate(['name' => 'student']));
                }
            }

            // 2. Beri akses (idempoten; mengaktifkan kembali enrollment 'cancelled')
            $enrollment = Enrollment::grant($user->id, $course->id);
            $accessChanged = $enrollment->wasRecentlyCreated || $enrollment->wasChanged('status');

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Enrollment API failed', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Enrollment failed'], 500);
        }

        // Efek samping setelah commit; kegagalan email tidak menggagalkan enrollment.
        if ($accessChanged) {
            try {
                $user->notify(new \App\Notifications\NewEnrollmentNotification($enrollment));
            } catch (\Throwable $e) {
                Log::error('Failed to send enrollment notification (API): ' . $e->getMessage());
            }
        }

        if ($isNewUser) {
            try {
                $this->sendResetLinkQueued($user->email);
            } catch (\Throwable $e) {
                Log::error('Gagal kirim tautan atur-password (API enroll): ' . $e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Enrollment successful' . ($isNewUser
                ? '. User created. Tautan atur password dikirim via email.'
                : '. User already exists.'),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'enrolled' => true,
            'is_new_user' => $isNewUser,
        ]);
    }

    /**
     * Kirim tautan reset password ke pengguna. Tidak pernah mengubah password secara langsung.
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:users,email',
        ]);

        try {
            $status = $this->sendResetLinkQueued($request->email);
        } catch (\Throwable $e) {
            Log::error('Reset password API failed', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Reset password failed'], 500);
        }

        if ($status === Password::RESET_THROTTLED) {
            return response()->json(['success' => false, 'message' => 'Terlalu sering. Coba lagi sebentar lagi.'], 429);
        }

        return response()->json([
            'success' => $status === Password::RESET_LINK_SENT,
            'message' => $status === Password::RESET_LINK_SENT
                ? 'Tautan reset password dikirim ke email pengguna.'
                : 'Gagal mengirim tautan reset password.',
        ]);
    }

    /**
     * Buat token reset dan kirim email tautannya TANPA menahan respons API.
     *
     * Dipanggil dari request server-to-server (website utama menunggu maksimal 15 detik); SMTP sinkron yang lambat
     * bisa melewati batas itu. Mode (config services.api_reset_mail.mode):
     *  - after_response (bawaan): email dikirim setelah respons terkirim, di proses yang sama. Tidak butuh worker,
     *    jadi tidak ada email hilang bila `queue:work` belum dijalankan di server.
     *  - queue: diantrekan (tabel jobs). Hanya aman bila `queue:work` berjalan.
     * Kegagalan kirim tidak lagi menjadi 500 di API (responsnya sudah terkirim); dicatat di log.
     * Pembatasan 60 detik per pengguna dan token tetap diurus PasswordBroker. Alur "lupa password" Breeze di
     * web LMS tidak ikut berubah.
     */
    private function sendResetLinkQueued(string $email): string
    {
        $queue = config('services.api_reset_mail.mode') === 'queue';

        return Password::sendResetLink(['email' => $email], function ($user, $token) use ($queue) {
            if ($queue) {
                $user->notify(new QueuedResetPassword($token));
            } else {
                // defer(): jalan setelah respons terkirim (Laravel 11, middleware InvokeDeferredCallbacks), di proses yang
                // sama, tanpa antrean/serialisasi. always: tetap jalan walau respons berakhir >= 400, seperti kirim sinkron dulu.
                defer(function () use ($user, $token) {
                    try {
                        $user->notifyNow(new QueuedResetPassword($token));
                    } catch (\Throwable $e) {
                        Log::error('API reset password: email tautan gagal dikirim', [
                            'user_id' => $user->id,
                            'exception' => $e::class,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }, always: true);
            }

            return Password::RESET_LINK_SENT;
        });
    }
}
