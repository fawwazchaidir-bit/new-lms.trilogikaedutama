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
