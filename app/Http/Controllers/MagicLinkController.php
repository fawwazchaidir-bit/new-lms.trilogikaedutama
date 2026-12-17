<?php

namespace App\Http\Controllers;

use App\Mail\LoginLinkMail;
use App\Models\User;
use App\Services\MagicLinkService;
use App\Support\EmailThrottle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Paket E (E1, 2.4): tautan masuk lewat email. Respons permintaan SELALU sama, apa pun status emailnya.
 */
class MagicLinkController extends Controller
{
    public const GENERIC_MESSAGE = 'Bila email terdaftar, tautan masuk sudah dikirim. Cek kotak masuk Anda (berlaku 15 menit).';

    public function __construct(private MagicLinkService $links) {}

    /** POST /login/link */
    public function send(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:255'], 'redirect_to' => ['nullable', 'string', 'max:500']]);

        // Audit E1-4: 3/jam per email, dihitung setelah validasi lolos, untuk email terdaftar maupun tidak (jawabannya
        // sama, jadi tidak membocorkan apakah email terdaftar), dengan pesan ramah.
        if (($wait = EmailThrottle::hit('ll', $data['email'])) !== null) {
            return back()->withInput($request->except('_token'))
                ->withErrors(['throttle' => 'Tautan masuk sudah diminta beberapa kali. Coba lagi dalam '.EmailThrottle::waitText($wait).'.']);
        }

        $user = User::where('email', mb_strtolower(trim($data['email'])))->first();

        if ($user && MagicLinkService::eligible($user)) {
            $token = $this->links->issue($user, $data['redirect_to'] ?? null, $request->ip());

            try {
                // Mail::send sinkron, BUKAN antrean: worker produksi 1 job per menit, tautan hanya berlaku 15 menit.
                Mail::to($user->email)->send(new LoginLinkMail($user, route('login.link.consume', $token), MagicLinkService::TTL_MINUTES));
            } catch (\Throwable $e) {
                Log::error('login_link.mail_failed', ['user_id' => $user->id, 'exception' => $e::class]);
            }

            Log::info('login_link.issued', ['user_id' => $user->id]);
        }

        // Tidak membedakan email terdaftar, tidak terdaftar, atau admin/instruktur.
        return back()->with('login_link_status', self::GENERIC_MESSAGE);
    }

    /**
     * GET /login/link/{token}: HANYA halaman konfirmasi, tidak mengubah apa pun (audit E1-5). Pemindai tautan email dan
     * pratinjau pesan membuka GET; kalau GET yang mengonsumsi, tautan hangus sebelum pembeli sempat mengkliknya.
     */
    public function show(Request $request, string $token)
    {
        $link = $this->links->peek($token);

        if (! $link || ! $link->user || ! MagicLinkService::eligible($link->user)) {
            return $this->rejected($request);
        }

        return response()
            ->view('auth.login-link-confirm', ['token' => $token, 'email' => $link->user->email])
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /** POST /login/link/{token}: mengonsumsi tautan (sekali pakai, atomik) dan memasukkan pengguna. */
    public function consume(Request $request, string $token)
    {
        $link = $this->links->consume($token);

        if (! $link || ! $link->user || ! MagicLinkService::eligible($link->user)) {
            return $this->rejected($request);
        }

        Auth::login($link->user);
        $request->session()->regenerate();

        Log::info('login_link.used', ['user_id' => $link->user->id]); // tanpa token

        return redirect(MagicLinkService::safeRedirect($link->redirect_to) ?? route('dashboard'));
    }

    private function rejected(Request $request)
    {
        Log::warning('login_link.rejected', ['ip' => $request->ip()]);

        return redirect()->route('login')->withErrors(['email' => 'Tautan masuk tidak berlaku lagi (sudah dipakai atau kedaluwarsa). Minta tautan baru atau masuk dengan kata sandi.']);
    }
}
