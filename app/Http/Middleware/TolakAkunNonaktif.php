<?php

namespace App\Http\Middleware;

use App\Support\AkunNonaktif;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * L-13b: sesi yang sedang berjalan diputus pada permintaan berikutnya begitu akunnya dinonaktifkan (instruksi 3.3). Dipasang di
 * grup `web` (bootstrap/app.php), sehingga menjangkau SEMUA permintaan web, termasuk /livewire/update dan unggahan Livewire yang
 * memakai grup `web` tetapi tidak melewati middleware rute halaman.
 *
 * Mencabut baris `sessions` (PengelolaAkun::putusAkses) hanya efektif untuk driver sesi `database`; middleware ini berlaku untuk
 * driver apa pun (file, cookie, redis), termasuk cookie "ingat saya" yang sudah beredar, tetapi baru pada permintaan PERTAMA dari
 * sesi itu sesudah dinonaktifkan: akun yang diaktifkan kembali sebelum permintaan itu menghidupkan sesi lama pada driver selain
 * `database` (usulan N22; produksi dianjurkan `SESSION_DRIVER=database`).
 *
 * Tanpa kueri tambahan: pengguna sudah dimuat penjaga sesi untuk permintaan ini, dan tamu tidak memicu apa pun. Penolakan membaca
 * ATRIBUT model (AkunNonaktif::nonaktif), jadi kode yang terpasang sebelum migrasi kolom nonaktif tidak pernah 500.
 *
 * Bentuk jawaban:
 *  - Permintaan Livewire (header X-Livewire): jawaban Livewire yang sah berisi efek `redirect` ke halaman masuk. Pengalihan HTTP 302
 *    TIDAK dipakai di sini: fetch mengikutinya di balik layar (pesan galat sekali-baca habis dibaca permintaan itu) dan livewire.js lalu
 *    mencoba membaca halaman masuk sebagai JSON (galat konsol). Dengan efek redirect, peramban pindah ke halaman masuk sekali saja dan
 *    pesan "dinonaktifkan" tampil. Snapshot yang dikirim klien dikembalikan apa adanya; tidak ada data server yang ikut keluar.
 *  - Peramban biasa: dialihkan ke halaman masuk dengan pesan.
 *  - Klien JSON lain: 401.
 */
class TolakAkunNonaktif
{
    public function handle(Request $request, Closure $next): Response
    {
        if (AkunNonaktif::nonaktif($request->user())) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->hasHeader('X-Livewire') && ($komponen = $this->jawabanLivewire($request)) !== []) {
                $this->kirimPesan($request);

                return response()->json(['components' => $komponen, 'assets' => []]);
            }

            if ($request->expectsJson()) {
                abort(401, trans('auth.nonaktif'));
            }

            return redirect()->route('login')->withErrors(['email' => trans('auth.nonaktif')]);
        }

        return $next($request);
    }

    /**
     * Satu jawaban per komponen yang dikirim klien: snapshot yang sama dan efek redirect ke halaman masuk.
     *
     * @return list<array{snapshot: string, effects: array{redirect: string}}>
     */
    private function jawabanLivewire(Request $request): array
    {
        $jawaban = [];

        foreach ((array) $request->input('components', []) as $komponen) {
            if (is_array($komponen) && is_string($komponen['snapshot'] ?? null)) {
                $jawaban[] = ['snapshot' => $komponen['snapshot'], 'effects' => ['redirect' => route('login')]];
            }
        }

        return $jawaban;
    }

    /** Pesan untuk halaman masuk (sekali baca), sama dengan redirect()->withErrors() pada sesi yang baru. */
    private function kirimPesan(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->flash('errors', (new ViewErrorBag)->put('default', new MessageBag(['email' => [trans('auth.nonaktif')]])));
        }
    }
}
