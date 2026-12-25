<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** Paket E (E8): maksimal permintaan In-House per jam per alamat IP. */
    public const INHOUSE_MAX_PER_HOUR = 10;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Paket E (E17, audit E17-1): kuis dan pre/post-test memeriksa ulang masa akses di setiap permintaan Livewire. HARUS di
        // register(), bukan boot(): LivewireServiceProvider::boot() memasang semua hook yang SUDAH terdaftar lewat
        // ComponentHookRegistry::boot(); hook yang didaftarkan sesudahnya tidak pernah tersambung di permintaan nyata. Memakai
        // registri statis (bukan app('livewire')) supaya tidak bergantung pada urutan pendaftaran provider.
        \Livewire\ComponentHookRegistry::register(\App\Livewire\Hooks\EnforceCourseAccess::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // L-13a: satu sumber kewenangan (Gate bernama + CoursePolicy). Lihat App\Support\Kewenangan.
        \App\Support\Kewenangan::daftarkan();

        // L-13b: token API (Sanctum) milik akun nonaktif tidak berlaku, apa pun statusnya di tabel token (token juga dicabut saat
        // akun dinonaktifkan; ini pertahanan berlapis bagi token yang dibuat sesudahnya atau lolos pencabutan).
        \Laravel\Sanctum\Sanctum::authenticateAccessTokensUsing(
            fn ($token, bool $sah) => $sah && ! \App\Support\AkunNonaktif::nonaktif($token->tokenable)
        );

        $this->configureCertificateRateLimiters();
        $this->configureCheckoutRateLimiters();
        $this->forceCanonicalUrl();

        // L-1 (A2): outbox penjualan FMS. Satu observer pada event `updated` Transaction, didaftarkan DI SINI (bukan di
        // Transaction::booted() milik D3). Berjalan sinkron di transaksi DB pembayaran, tanpa jaringan.
        \App\Models\Transaction::observe(\App\Observers\TransactionFmsObserver::class);
    }

    /**
     * Audit E1-1: URL absolut yang dibangun aplikasi (tautan masuk, email atur kata sandi, tautan di notifikasi) memakai
     * APP_URL, BUKAN Host header permintaan. Tanpa ini penyerang bisa meminta tautan masuk/reset untuk email korban dengan
     * `Host: domain-penyerang`, dan token terkirim lewat email asli yang tautannya menuju domain penyerang.
     *
     * Dilewati bila APP_URL masih bawaan (http://localhost): mesin pengembangan/tes tanpa APP_URL sungguhan, supaya tidak
     * memaksa host yang salah. Di produksi APP_URL wajib https://<domain-lms> (MidtransConfigCheck juga memeriksanya).
     */
    public function forceCanonicalUrl(): void
    {
        $root = rtrim((string) config('app.url'), '/');

        if ($root === '' || $root === 'http://localhost') {
            return;
        }

        \Illuminate\Support\Facades\URL::forceRootUrl($root);

        if (str_starts_with($root, 'https://')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }
    }

    /**
     * Paket E (E1): pembatas checkout tamu dan tautan masuk. Dua batas sekaligus per permintaan:
     *  - 5 per menit per ALAMAT IP (REMOTE_ADDR; trustProxies tidak diatur, jadi X-Forwarded-For tidak bisa dipalsukan);
     *  - 3 per jam per EMAIL (huruf kecil, di-hash supaya email tidak tersimpan di kunci cache).
     * Tanpa isian email, hanya batas IP yang berlaku.
     */
    private function configureCheckoutRateLimiters(): void
    {
        // Audit E1-4: middleware hanya membatasi per IP (5/menit). Batas 3/jam per email dihitung di controller SETELAH
        // validasi lolos (App\Support\EmailThrottle), dan galat batasnya ditampilkan sebagai pesan ramah (bootstrap/app.php).
        foreach (['checkout-guest' => 'cg', 'login-link' => 'll'] as $name => $prefix) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute(5)->by($prefix.'-ip:'.$request->ip()));
        }

        // Paket E (E8, audit E8-1): form In-House juga dibatasi per JAM per IP. Batas 5/menit saja membolehkan ~300 permintaan per jam dari
        // satu IP (tiap permintaan = satu email ke sales dan satu baris data pribadi). Dua batas sekaligus, tolak bila salah satunya terlampaui.
        RateLimiter::for('inhouse-request', fn (Request $request) => [
            Limit::perMinute(5)->by('ih-ip:'.$request->ip()),
            Limit::perHour(self::INHOUSE_MAX_PER_HOUR)->by('ih-iph:'.$request->ip()),
        ]);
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
