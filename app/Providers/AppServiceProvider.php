<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureCertificateRateLimiters();
        $this->configureCheckoutRateLimiters();
    }

    /**
     * Paket E (E1): pembatas checkout tamu dan tautan masuk. Dua batas sekaligus per permintaan:
     *  - 5 per menit per ALAMAT IP (REMOTE_ADDR; trustProxies tidak diatur, jadi X-Forwarded-For tidak bisa dipalsukan);
     *  - 3 per jam per EMAIL (huruf kecil, di-hash supaya email tidak tersimpan di kunci cache).
     * Tanpa isian email, hanya batas IP yang berlaku.
     */
    private function configureCheckoutRateLimiters(): void
    {
        foreach (['checkout-guest' => 'cg', 'login-link' => 'll'] as $name => $prefix) {
            RateLimiter::for($name, function (Request $request) use ($prefix) {
                $limits = [Limit::perMinute(5)->by($prefix.'-ip:'.$request->ip())];
                $email = $request->input('email');

                if (is_string($email) && trim($email) !== '') {
                    $limits[] = Limit::perHour(3)->by($prefix.'-em:'.sha1(mb_strtolower(trim($email))));
                }

                return $limits;
            });
        }
    }

    /**
     * Paket D2: pembatas rute publik sertifikat, 20 permintaan per menit per ALAMAT IP.
     *
     * Sengaja bernama dan berkunci IP saja. `throttle:20,1` bawaan berkunci ID PENGGUNA bila ada sesi login (baru
     * jatuh ke IP untuk tamu), sedangkan pendaftaran terbuka tanpa verifikasi: satu penyerang cukup mendaftar N akun
     * untuk mendapat N kali jatah. Kunci IP membuat akun tambahan tidak menambah jatah.
     *
     * - certificate-validate: pencarian nomor/UUID lewat URL (/certificate/validate/{segmen}).
     * - certificate-pdf: unduhan/pratinjau PDF (certificate.pdf dan certificate.show berbagi satu penghitung).
     * Dua nama = dua penghitung terpisah; pencarian lewat formulir punya penghitung sendiri di Validate::search().
     *
     * Hanya IP koneksi sungguhan (REMOTE_ADDR) yang dipakai: trustProxies tidak diatur, jadi X-Forwarded-For
     * tidak bisa dipalsukan untuk menghindari batas. Lihat docs/paket-d/D2-CATATAN-OPERASIONAL.md.
     */
    private function configureCertificateRateLimiters(): void
    {
        foreach (['certificate-validate', 'certificate-pdf'] as $nama) {
            RateLimiter::for($nama, fn (Request $request) => Limit::perMinute(20)->by((string) $request->ip()));
        }
    }
}
