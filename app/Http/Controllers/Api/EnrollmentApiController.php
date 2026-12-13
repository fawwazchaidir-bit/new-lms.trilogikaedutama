<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Course;
use App\Models\Enrollment;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\QueuedResetPassword;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * API server-to-server dari website utama (header X-API-KEY).
 *
 * Kontrak respons (L-3):
 *  - Sukses enroll SELALU memuat `is_new_user` (bool), baik di tingkat atas (kompatibel dengan klien lama) maupun
 *    di `data.is_new_user`. Wrapper LmsService web utama menaruh JSON LMS utuh di `$result['data']`, jadi web membaca
 *    `$result['data']['is_new_user']`.
 *  - TIDAK PERNAH memuat password atau `credentials`. Pengguna baru memperoleh tautan atur-password lewat email.
 *  - Idempoten untuk email + kursus yang sama: satu enrollment, satu email pendaftaran, satu tautan atur-password.
 *  - Pesan galat berbahasa Indonesia.
 *  - Email dikirim SETELAH respons terkirim (lihat deliver()), jadi respons tidak menunggu SMTP.
 */
class EnrollmentApiController extends Controller
{
    private const MESSAGES = [
        'required' => ':attribute wajib diisi.',
        'string' => ':attribute harus berupa teks.',
        'email' => 'Format :attribute tidak valid.',
        'max' => ':attribute maksimal :max karakter.',
        'email.exists' => 'Email tidak terdaftar di LMS.',
        'course_id.exists' => 'Kursus tidak ditemukan di LMS.',
    ];

    private const ATTRIBUTES = [
        'name' => 'Nama',
        'email' => 'Email',
        'course_id' => 'Kursus',
        'payment_ref' => 'Referensi pembayaran',
    ];

    /**
     * Enroll user to a course
     */
    public function store(Request $request)
    {
        $this->validateOrFail($request, [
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
            Log::error('Enrollment API failed', ['exception' => $e::class, 'error' => self::loggable($e)]);

            return response()->json([
                'success' => false,
                'message' => 'Pendaftaran ke LMS gagal diproses. Silakan coba lagi.',
            ], 500);
        }

        // Efek samping setelah commit; kegagalan email tidak menggagalkan enrollment. Email pendaftaran hanya
        // bila akses benar-benar berubah, tautan atur-password hanya untuk pengguna yang baru dibuat: panggilan
        // ulang yang sama (retry web utama) tidak mengirim apa pun lagi.
        if ($accessChanged) {
            $this->deliver($user, new NewEnrollmentNotification($enrollment), 'email pendaftaran');
        }

        if ($isNewUser) {
            try {
                $this->sendResetLinkQueued($user->email, newAccount: true);
            } catch (\Throwable $e) {
                Log::error('Gagal kirim tautan atur-password (API enroll)', ['exception' => $e::class, 'error' => self::loggable($e)]);
            }
        }

        // Tidak ada password/credentials di respons mana pun. Bentuk `data` sama dengan kunci tingkat atas.
        $data = [
            'is_new_user' => (bool) $isNewUser,
            'enrolled' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ];

        return response()->json([
            'success' => true,
            'message' => $isNewUser
                ? 'Pendaftaran berhasil. Pengguna baru dibuat; tautan atur password akan dikirim lewat email.'
                : 'Pendaftaran berhasil. Pengguna sudah terdaftar di LMS.',
            'data' => $data,
        ] + $data);
    }

    /**
     * Kirim tautan reset password ke pengguna. Tidak pernah mengubah password secara langsung.
     */
    public function resetPassword(Request $request)
    {
        $this->validateOrFail($request, [
            'email' => 'required|email|exists:users,email',
        ]);

        try {
            $status = $this->sendResetLinkQueued($request->email);
        } catch (\Throwable $e) {
            Log::error('Reset password API failed', ['exception' => $e::class, 'error' => self::loggable($e)]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat tautan atur password. Silakan coba lagi.',
            ], 500);
        }

        if ($status === Password::RESET_THROTTLED) {
            $retryAfter = $this->retryAfterSeconds($request->email);

            return response()->json([
                'success' => false,
                'message' => "Terlalu sering meminta tautan. Coba lagi dalam {$retryAfter} detik.",
                'retry_after' => $retryAfter,
            ], 429)->header('Retry-After', (string) $retryAfter);
        }

        return response()->json([
            'success' => $status === Password::RESET_LINK_SENT,
            'message' => $status === Password::RESET_LINK_SENT
                ? 'Tautan atur password akan dikirim ke email pengguna.'
                : 'Gagal membuat tautan atur password.',
        ]);
    }

    /** Validasi dengan pesan Indonesia dan bentuk galat yang sama dengan endpoint lain ({success, message, errors}). */
    private function validateOrFail(Request $request, array $rules): array
    {
        $validator = Validator::make($request->all(), $rules, self::MESSAGES, self::ATTRIBUTES);

        if ($validator->fails()) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422));
        }

        return $validator->validated();
    }

    /**
     * Detik tersisa sampai PasswordBroker mau membuat tautan baru untuk email ini (jendela throttle 60 detik
     * per pengguna, dihitung dari created_at token terakhir). Minimal 1.
     */
    private function retryAfterSeconds(string $email): int
    {
        $broker = (string) config('auth.defaults.passwords');
        $throttle = (int) config("auth.passwords.{$broker}.throttle", 60);
        $table = (string) config("auth.passwords.{$broker}.table", 'password_reset_tokens');
        $storedEmail = User::where('email', $email)->value('email') ?? $email;
        $createdAt = DB::table($table)->where('email', $storedEmail)->value('created_at');

        if (! $createdAt) {
            return max(1, $throttle);
        }

        return max(1, Carbon::parse($createdAt)->getTimestamp() + $throttle - now()->getTimestamp());
    }

    /**
     * Buat token reset dan kirim email tautannya TANPA menahan respons API (lihat deliver()).
     * Pembatasan 60 detik per pengguna dan token tetap diurus PasswordBroker. Alur "lupa password" Breeze di
     * web LMS tidak ikut berubah. $newAccount: pengguna baru dibuat oleh panggilan enroll yang sama, jadi email
     * memakai teks "akun Anda sudah dibuat", bukan teks permintaan atur ulang yang tidak pernah mereka minta.
     */
    private function sendResetLinkQueued(string $email, bool $newAccount = false): string
    {
        return Password::sendResetLink(['email' => $email], function ($user, $token) use ($newAccount) {
            $this->deliver($user, new QueuedResetPassword($token, $newAccount), 'tautan atur password');

            return Password::RESET_LINK_SENT;
        });
    }

    /**
     * Kirim notifikasi email tanpa menahan respons API: website utama menunggu maksimal 15 detik, dan SMTP yang
     * lambat tidak boleh membuat enroll/reset terlihat gagal. Mode (config services.api_reset_mail.mode):
     *  - after_response (bawaan): dikirim setelah respons terkirim, di proses yang sama (defer(), Laravel 11),
     *    tanpa antrean. Tidak butuh worker, jadi tidak ada email hilang bila `queue:work` belum dijalankan di server.
     *  - queue: diantrekan (tabel jobs). Hanya aman bila `queue:work` berjalan.
     * Kegagalan kirim tidak menjadi galat API (respons sudah terkirim); dicatat di log tanpa isi email/token.
     */
    private function deliver(User $user, Notification $notification, string $label): void
    {
        if (config('services.api_reset_mail.mode') === 'queue') {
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

    /**
     * Teks galat yang aman dicatat. Pesan QueryException memuat SQL beserta nilai binding (email, hash password);
     * yang dicatat hanya pesan driver di bawahnya.
     */
    private static function loggable(\Throwable $e): string
    {
        return $e instanceof QueryException ? ($e->getPrevious()?->getMessage() ?? $e::class) : $e->getMessage();
    }
}
