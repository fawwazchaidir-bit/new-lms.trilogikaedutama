<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Course;
use App\Models\Enrollment;
use App\Notifications\NewEnrollmentNotification;
use App\Services\GuestAccountService;
use App\Support\WebEnrollAccess;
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
 *
 * Masa akses peserta dari web utama (E17, diubah L-8; lihat docs/paket-e/L8-AKSES-WEB-2-TAHUN.md):
 *  - WEB_ENROLL_ACCESS_DAYS kosong/tidak valid (bawaan): tanpa batas waktu, juga mereset enrollment berbatas menjadi tanpa batas.
 *  - WEB_ENROLL_ACCESS_DAYS = N (mis. 730): enrollment BARU berlaku sekarang + N hari; enrollment yang sudah ada tidak diubah.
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

            // 1. Find or Create User (logika bersama dengan checkout tamu: App\Services\GuestAccountService)
            [$user, $isNewUser] = app(GuestAccountService::class)->findOrCreateStudent((string) $request->name, (string) $request->email);

            // 2. Beri akses (idempoten; mengaktifkan kembali enrollment 'cancelled') dan tentukan masa aksesnya (lihat grantAccess)
            $enrollment = $this->grantAccess($user, $course);
            $accessChanged = $enrollment->wasRecentlyCreated || $enrollment->wasChanged('status');

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Enrollment API failed', ['exception' => $e::class, 'error' => GuestAccountService::loggable($e)]);

            return response()->json([
                'success' => false,
                'message' => 'Pendaftaran ke LMS gagal diproses. Silakan coba lagi.',
            ], 500);
        }

        // Efek samping setelah commit; kegagalan email tidak menggagalkan enrollment. Email pendaftaran hanya
        // bila akses benar-benar berubah, tautan atur-password hanya untuk pengguna yang baru dibuat: panggilan
        // ulang yang sama (retry web utama) tidak mengirim apa pun lagi.
        if ($accessChanged) {
            app(GuestAccountService::class)->deliver($user, new NewEnrollmentNotification($enrollment), 'email pendaftaran');
        }

        if ($isNewUser) {
            try {
                app(GuestAccountService::class)->sendSetPasswordLink($user->email, newAccount: true);
            } catch (\Throwable $e) {
                Log::error('Gagal kirim tautan atur-password (API enroll)', ['exception' => $e::class, 'error' => GuestAccountService::loggable($e)]);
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
     * Beri akses lalu tentukan masa aksesnya. Dipanggil di dalam transaksi store(). Hanya SATU keputusan yang bercabang: apakah aturan
     * masa akses web utama (L-8, WEB_ENROLL_ACCESS_DAYS) menyala. Pemanggil memutuskan email dari
     * `wasRecentlyCreated || wasChanged('status')`; tidak ada cabang yang mengubah kedua penanda itu.
     */
    private function grantAccess(User $user, Course $course): Enrollment
    {
        $days = WebEnrollAccess::days();

        if ($days === null) {
            // MODE MATI (bawaan): perilaku E17 persis seperti sebelum L-8.
            // Idempoten (mengaktifkan kembali enrollment 'cancelled').
            $enrollment = Enrollment::grant($user->id, $course->id);

            // E17: peserta dari web utama dikecualikan dari masa akses: tanpa batas waktu (juga bila sebelumnya terbatas atau
            // diaktifkan kembali dari enrollment lama yang sudah habis). Idempoten: panggilan ulang tidak mengubah apa pun.
            if ($enrollment->expires_at !== null) {
                $enrollment->setExpiry(null);
            }

            return $enrollment;
        }

        // MODE AKTIF (L-8): baris BARU lahir membawa expires_at-nya sendiri dalam INSERT yang sama dengan pembuatannya, jadi tidak ada
        // jendela "tanpa batas" dan dua permintaan serentak menghasilkan satu baris dengan satu expires_at (milik pemenang).
        // Konvensi hitungan sama dengan Enrollment::grantByPurchase: sekarang + N hari kalender (Carbon addDays), disimpan dalam
        // zona waktu aplikasi.
        $expiresAt = now()->copy()->addDays($days);
        $enrollment = Enrollment::grant($user->id, $course->id, $expiresAt);

        // Hanya enrollment 'cancelled' yang diaktifkan kembali OLEH PANGGILAN INI yang butuh masa akses baru: grant() hanya mengubah
        // statusnya dan membiarkan expires_at lama. Penjualan baru memberi akses lagi (seperti restart di grantByPurchase), dan
        // setExpiry berjalan dalam transaksi yang sama dengan perubahan status. Yang kalah balapan reaktivasi tidak menulis apa pun.
        // Baris aktif/completed yang sudah ada TIDAK disentuh sama sekali: tanpa batas tetap tanpa batas, yang berbatas tidak direset
        // dan tidak diperpanjang, yang sudah lewat tetap lewat.
        if (! $enrollment->wasRecentlyCreated && $enrollment->wasChanged('status')) {
            $enrollment->setExpiry($expiresAt);
        } elseif (! $enrollment->wasRecentlyCreated && $enrollment->isExpired()) {
            // Usulan keputusan U-2: panggilan ulang untuk baris yang sudah HABIS tidak memulihkan akses (keputusan pemilik 2) dan
            // responsnya tetap sukses, jadi satu-satunya jejak bagi operator adalah catatan ini (hanya id enrollment dan kursus,
            // tanpa nama, email, atau nilai env). Tidak menulis apa pun ke database dan tidak mengubah respons maupun email.
            WebEnrollAccess::catat('notice', 'Pendaftaran ulang dari web utama untuk enrollment yang masa aksesnya sudah habis: akses tidak dipulihkan.', [
                'enrollment_id' => $enrollment->id,
                'course_id' => $course->id,
            ]);
        }

        return $enrollment;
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
            $status = app(GuestAccountService::class)->sendSetPasswordLink($request->email);
        } catch (\Throwable $e) {
            Log::error('Reset password API failed', ['exception' => $e::class, 'error' => GuestAccountService::loggable($e)]);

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

}
