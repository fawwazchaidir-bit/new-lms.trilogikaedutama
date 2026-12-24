<?php

namespace App\Http\Middleware;

use App\Support\AkunNonaktif;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * L-13b: sesi yang sedang berjalan diputus pada permintaan berikutnya begitu akunnya dinonaktifkan (instruksi 3.3). Dipasang di
 * grup `web` (bootstrap/app.php), sehingga menjangkau SEMUA permintaan web, termasuk /livewire/update dan unggahan Livewire yang
 * memakai grup `web` tetapi tidak melewati middleware rute halaman.
 *
 * Mencabut baris `sessions` (PengelolaAkun::putusAkses) hanya efektif untuk driver sesi `database`; middleware ini berlaku untuk
 * driver apa pun (file, cookie, redis), termasuk cookie "ingat saya" yang sudah beredar.
 *
 * Tanpa kueri tambahan: pengguna sudah dimuat penjaga sesi untuk permintaan ini, dan tamu tidak memicu apa pun. Penolakan membaca
 * ATRIBUT model (AkunNonaktif::nonaktif), jadi kode yang terpasang sebelum migrasi kolom nonaktif tidak pernah 500.
 *
 * Peramban (termasuk panggilan Livewire, yang membawa Accept text/html) dialihkan ke halaman masuk: Livewire mengikuti pengalihan
 * dengan memuat halaman masuk, bukan memunculkan dialog galat. Klien JSON mendapat 401.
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

            if ($request->expectsJson()) {
                abort(401, trans('auth.nonaktif'));
            }

            return redirect()->route('login')->withErrors(['email' => trans('auth.nonaktif')]);
        }

        return $next($request);
    }
}
