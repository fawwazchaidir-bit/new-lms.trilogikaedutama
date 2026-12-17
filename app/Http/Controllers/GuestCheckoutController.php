<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CheckoutService;
use App\Services\GuestAccountService;
use App\Support\Attribution;
use App\Support\CompanyBilling;
use App\Support\EmailThrottle;
use App\Support\PhoneNumber;
use App\Support\ProgramPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Paket E (E1): checkout tamu Desain D. Pembeli dari iklan membeli tanpa halaman login/daftar terpisah:
 *  layar 1 (data diri) -> akun dibuat otomatis + login -> layar 3 (pembayaran) -> Snap.
 *  Email yang sudah terdaftar TIDAK dibuatkan akun dan TIDAK di-login-kan: layar 2 (magic link atau kata sandi).
 */
class GuestCheckoutController extends Controller
{
    private const MIN_FILL_SECONDS = 2;

    public function __construct(private CheckoutService $checkoutService, private GuestAccountService $accounts) {}

    private function sessionKey(Course $course): string
    {
        return 'checkout.guest.'.$course->id;
    }

    /**
     * Layar 1 (tamu) / konfirmasi (pengguna login) / layar 2 (email terdaftar), dari session bila ada isian tersimpan.
     */
    public function form(Request $request, Course $course)
    {
        $saved = $request->session()->get($this->sessionKey($course), []);

        // "Bukan email Anda? Ganti email": kosongkan email, nama dan WhatsApp tetap.
        if ($request->boolean('ganti_email')) {
            unset($saved['email'], $saved['registered']);
            $request->session()->put($this->sessionKey($course), $saved);
        }

        // ?promo[]=x (bukan string) tidak boleh sampai ke ProgramPage: abaikan, jangan 500.
        $promoParam = is_string($request->query('promo')) ? $request->query('promo') : null;
        $page = ProgramPage::forCourse($course, false, $promoParam);

        // "Sudah punya akun? Masuk" (layar 1) dan "Masuk dengan kata sandi" (layar 2): setelah masuk, pembeli kembali ke
        // checkout INI dengan promo dan UTM utuh. Dicatat di kedua layar (audit E1: sebelumnya hanya layar 2).
        if (! auth()->check()) {
            $promo = $request->query('promo');
            $request->session()->put('url.intended', route('checkout.show', ['course' => $course->slug] + array_filter(['promo' => is_string($promo) ? $promo : null] + (Attribution::current($request) ?? []))));
        }

        return view('checkout.data', [
            'course' => $course,
            'page' => $page,
            'prefill' => [
                'name' => old('name', $saved['name'] ?? ''),
                'email' => old('email', $saved['email'] ?? ''),
                'phone' => old('phone', $saved['phone_input'] ?? ''),
            ],
            'registered' => (bool) ($saved['registered'] ?? false),
            'promo' => $promoParam,
            'startedAt' => $this->startedMark($request),
            'ackText' => (string) config('checkout.elearning_ack_text'),
        ]);
    }

    public function store(Request $request, Course $course)
    {
        abort_unless($course->status === 'published', 404);

        if (auth()->check()) {
            return redirect()->route('checkout.show', $course->slug);
        }

        Attribution::capture($request);

        // Honeypot + batas waktu minimal pengisian: ditolak DIAM-DIAM (tanpa pesan) supaya bot tidak belajar apa yang gagal.
        if (filled($request->input('website')) || $this->filledTooFast($request)) {
            Log::info('checkout.guest.bot_rejected', ['course_id' => $course->id]);

            return redirect()->route('checkout.show', array_filter(['course' => $course->slug, 'promo' => $this->promoInput($request)]));
        }

        $paid = (float) $course->price > 0;

        // Paket E (E7): permintaan invoice resmi hanya untuk kursus berbayar; isian perusahaan divalidasi hanya bila dicentang.
        $invoiceRequested = $paid && CompanyBilling::available() && $request->boolean('invoice_requested');

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'elearning_ack' => [$paid ? 'accepted' : 'nullable'],
        ] + CompanyBilling::rules($invoiceRequested), CompanyBilling::messages() + [
            'name.required' => 'Nama lengkap wajib diisi.',
            'name.min' => 'Nama lengkap minimal 3 karakter.',
            'name.max' => 'Nama lengkap maksimal 100 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email belum benar.',
            'phone.required' => 'Nomor WhatsApp wajib diisi.',
            'elearning_ack.accepted' => 'Centang pernyataan di atas untuk melanjutkan.',
        ]);

        $phone = PhoneNumber::normalize($data['phone']);
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'Nomor WhatsApp belum benar. Contoh: 812 3456 7890.']);
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', $data['name']));
        $email = mb_strtolower(trim($data['email']));

        // Audit E1-4: batas 3/jam per email dihitung hanya untuk isian yang lolos validasi, dengan pesan ramah dan isian utuh.
        if (($wait = EmailThrottle::hit('cg', $email)) !== null) {
            return redirect()->route('checkout.show', array_filter(['course' => $course->slug, 'promo' => $this->promoInput($request)]))
                ->withInput($request->except(['_token', 'website']))
                ->withErrors(['throttle' => 'Terlalu banyak percobaan dengan email ini. Coba lagi dalam '.EmailThrottle::waitText($wait).'.']);
        }

        $remember = [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'phone_input' => $data['phone'],
        ];

        // Email sudah terdaftar: JANGAN buat akun dan JANGAN login-kan (layar 2). Pesan sama untuk akun aktif dan akun
        // tanpa kata sandi: tidak ada detail akun yang dibocorkan selain "sudah punya akun".
        if (User::where('email', $email)->exists()) {
            return $this->showRegistered($request, $course, $remember);
        }

        [$user, $created] = $this->accounts->findOrCreateStudent($name, $email, $phone, 'guest_checkout');

        // Balapan klik ganda / dua tab: request lain membuat akun yang sama sepersekian detik lebih dulu. Tidak ada akun
        // ganda (indeks unik); yang kalah diperlakukan sebagai email terdaftar.
        if (! $created) {
            return $this->showRegistered($request, $course, $remember);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget($this->sessionKey($course));

        // Email atur kata sandi: setelah respons, TANPA antrean (lihat GuestAccountService::deliver untuk alasannya).
        // Bagi pembeli kursus gratis email ini sama berguna: itulah cara ia masuk lagi.
        try {
            $this->accounts->sendSetPasswordLink($user->email, newAccount: true, forceDirect: true);
        } catch (\Throwable $e) {
            Log::error('Gagal kirim tautan atur-password (checkout tamu)', ['user_id' => $user->id, 'exception' => $e::class, 'error' => GuestAccountService::loggable($e)]);
        }

        if (! $paid) {
            $this->checkoutService->handleFreeEnrollment($user, $course);
            session()->flash('success', 'Selamat! Anda berhasil bergabung ke course gratis ini.');

            return redirect()->route('classroom.show', $course->slug);
        }

        /** @var CheckoutController $checkout */
        $checkout = app(CheckoutController::class);

        return $checkout->startPayment($request, $user, $course, $checkout->checkoutMeta($request) + [
            // Paket E (E7): data perusahaan ikut ke transaksi (kunci ini memicu penulisan, juga untuk transaksi pending yang dipakai ulang).
            'company_billing' => CompanyBilling::attributes($invoiceRequested, $data),
        ]);
    }

    /** Kirim ulang tautan atur kata sandi (layar 5), 3 per jam per pengguna. Hanya untuk akun hasil checkout tamu. */
    public function resendSetPassword(Request $request, Transaction $transaction)
    {
        abort_unless($transaction->user_id === $request->user()->id, 404);

        $user = $request->user();
        $key = 'checkout-resend:'.$user->id;

        if ($user->created_via !== 'guest_checkout') {
            return back();
        }

        if (RateLimiter::tooManyAttempts($key, 3)) {
            return back()->with('resend_status', 'Terlalu sering. Coba lagi dalam '.ceil(RateLimiter::availableIn($key) / 60).' menit.');
        }

        try {
            $status = $this->accounts->sendSetPasswordLink($user->email, newAccount: true, forceDirect: true);
        } catch (\Throwable $e) {
            Log::error('Gagal kirim ulang tautan atur-password', ['user_id' => $user->id, 'exception' => $e::class, 'error' => GuestAccountService::loggable($e)]);

            return back()->with('resend_status', 'Tautan belum bisa dikirim. Coba lagi sebentar lagi.');
        }

        // Broker membatasi 1 tautan per menit per pengguna: itu bukan percobaan yang dihitung ke batas 3 per jam.
        if ($status === \Illuminate\Support\Facades\Password::RESET_THROTTLED) {
            return back()->with('resend_status', 'Tautan baru saja dikirim. Tunggu satu menit sebelum meminta lagi.');
        }

        RateLimiter::hit($key, 3600);

        return back()->with('resend_status', 'Tautan atur kata sandi dikirim ulang ke '.$user->email.'.');
    }

    private function showRegistered(Request $request, Course $course, array $remember)
    {
        $request->session()->put($this->sessionKey($course), $remember + ['registered' => true]);

        return redirect()->route('checkout.show', array_filter(['course' => $course->slug, 'promo' => $this->promoInput($request)]));
    }

    /** ?promo hanya string; bentuk lain (promo[]=x) diabaikan. */
    private function promoInput(Request $request): ?string
    {
        $promo = $request->input('promo');

        return is_string($promo) && $promo !== '' ? $promo : null;
    }

    /**
     * Penanda waktu mulai isi. Setelah galat validasi formulir dimuat ulang: pertahankan penanda PERTAMA (bila sah),
     * jangan mulai hitungan dua detik dari awal, supaya pembeli yang langsung memperbaiki isian tidak ditolak diam-diam.
     */
    private function startedMark(Request $request): string
    {
        $old = $request->old('_started');

        if (is_string($old) && $old !== '') {
            try {
                $at = (int) Crypt::decryptString($old);

                if ($at > 0 && $at <= now()->timestamp) {
                    return $old;
                }
            } catch (\Throwable) {
                // penanda rusak: terbitkan yang baru
            }
        }

        return Crypt::encryptString((string) now()->timestamp);
    }

    private function filledTooFast(Request $request): bool
    {
        try {
            $started = (int) Crypt::decryptString((string) $request->input('_started'));
        } catch (\Throwable) {
            return true; // tanpa penanda waktu yang sah = bukan dari formulir kita
        }

        return now()->timestamp - $started < self::MIN_FILL_SECONDS;
    }
}
