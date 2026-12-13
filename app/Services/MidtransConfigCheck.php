<?php

namespace App\Services;

use App\Exceptions\CheckoutException;
use Illuminate\Support\Facades\Log;

/**
 * Pemeriksa konfigurasi Midtrans: satu-satunya sumber kebenaran untuk perintah `midtrans:check`, banner admin,
 * dan penolakan checkout di CheckoutService.
 *
 * Aturan:
 * - Nilai dibaca lewat config(), BUKAN env() atau grep pada .env: setelah `config:cache` env() mengembalikan null,
 *   dan grep gagal pada format seperti `KEY =nilai` (pelajaran 12 Des 2026).
 * - Tidak memanggil jaringan/gateway.
 * - Hasilnya tidak pernah memuat nilai kunci (juga bukan awalan atau potongannya): hanya "terisi/kosong" dan jenis
 *   kunci sebagai kata "sandbox" atau "production". Teks pesan pun tidak boleh menuliskan awalan kunci.
 */
class MidtransConfigCheck
{
    /** Pesan untuk pembeli bila pembayaran tidak bisa dibuat karena konfigurasi (tanpa rincian teknis). */
    public const PESAN_PEMBELI = 'Pembayaran sedang tidak tersedia, hubungi admin.';

    public function run(): MidtransConfigReport
    {
        $serverKey = $this->asString(config('services.midtrans.server_key'));
        $clientKey = $this->asString(config('services.midtrans.client_key'));
        $appEnv = $this->asString(config('app.env'));

        $issues = [];

        // 1. Kunci terisi dan tidak mengandung spasi/baris baru (kunci berspasi ditolak gateway dengan 401).
        $serverKeyKind = $this->checkKey($serverKey, 'server', 'MIDTRANS_SERVER_KEY', $issues);
        $clientKeyKind = $this->checkKey($clientKey, 'client', 'MIDTRANS_CLIENT_KEY', $issues);

        // 2. Mode. SDK dan view memakai kebenaran PHP (truthy) atas nilai ini, jadi "no"/"off" akan menjadi
        //    production tanpa suara: hanya boolean sungguhan yang diterima bersih. "1"/"0" dan nilai kosong/null
        //    (falsy = sandbox) diterima dengan peringatan; teks lain adalah galat yang memblokir checkout.
        $mode = $this->resolveMode(config('services.midtrans.is_production'), $issues);

        // 3. Kesesuaian jenis kunci dengan mode, dan antara server key dengan client key.
        if ($mode !== null) {
            $this->checkKeyMatchesMode($serverKeyKind, $mode, 'server key', 'server_key_beda_mode', $issues);
            $this->checkKeyMatchesMode($clientKeyKind, $mode, 'client key', 'client_key_beda_mode', $issues);
        }

        if (in_array($serverKeyKind, ['sandbox', 'production'], true)
            && in_array($clientKeyKind, ['sandbox', 'production'], true)
            && $serverKeyKind !== $clientKeyKind) {
            $issues[] = $this->issue(
                'kunci_beda_jenis',
                MidtransConfigReport::LEVEL_ERROR,
                "Server key berjenis {$serverKeyKind} tetapi client key berjenis {$clientKeyKind}: keduanya harus berasal dari lingkungan Midtrans yang sama.",
                true,
            );
        }

        // 4. APP_URL: tidak dipakai untuk membuat token, tetapi dipakai tautan di email dari worker dan perintah
        //    konsol. Galat hanya pada mode production; di luar itu peringatan. Tidak memblokir checkout.
        $appUrlHttps = str_starts_with(strtolower(trim($this->asString(config('app.url')))), 'https://');
        if (!$appUrlHttps) {
            $issues[] = $this->issue(
                'app_url_bukan_https',
                $mode === 'production' ? MidtransConfigReport::LEVEL_ERROR : MidtransConfigReport::LEVEL_WARNING,
                'APP_URL bukan https'.($mode === 'production' ? ' padahal Midtrans berada di mode production' : '').': tautan di email dan URL notifikasi pembayaran akan salah.',
                false,
            );
        }

        // 5. Sandbox di lingkungan production: pembayaran lancar tetapi tidak ada uang nyata. Peringatan saja
        //    (server staging/uji memang sah memakai sandbox).
        if ($mode === 'sandbox' && $appEnv === 'production') {
            $issues[] = $this->issue(
                'sandbox_di_produksi',
                MidtransConfigReport::LEVEL_WARNING,
                'APP_ENV=production tetapi Midtrans masih mode sandbox: pembayaran tidak akan menjadi uang nyata.',
                false,
            );
        }

        return new MidtransConfigReport(
            serverKeyFilled: trim($serverKey) !== '',
            clientKeyFilled: trim($clientKey) !== '',
            serverKeyKind: $serverKeyKind,
            clientKeyKind: $clientKeyKind,
            mode: $mode,
            appUrlHttps: $appUrlHttps,
            appEnv: $appEnv,
            issues: $issues,
        );
    }

    /**
     * Tolak pembuatan transaksi/token baru bila konfigurasi pasti membuat pembayaran gagal. Dipanggil di titik
     * pembuatan transaksi baru, bukan di webhook atau pengecekan status: pembayaran yang sudah terjadi tetap
     * harus bisa diproses walaupun konfigurasi sedang salah.
     *
     * @param  string  $konteks  label singkat untuk log (mis. "checkout.kursus"), bukan data pembeli
     *
     * @throws CheckoutException pesan aman untuk pembeli; alasan teknis hanya di log (kata kunci midtrans.config_invalid)
     */
    public function assertUsable(string $konteks): void
    {
        $report = $this->run();
        if (!$report->blocksCheckout()) {
            return;
        }

        Log::error('midtrans.config_invalid', [
            'alasan' => $report->blockingCodes(),
            'konteks' => $konteks,
        ]);

        throw new CheckoutException(self::PESAN_PEMBELI);
    }

    /** @return 'sandbox'|'production'|'tidak dikenali'|null null bila kunci kosong */
    private function checkKey(string $key, string $jenis, string $envName, array &$issues): ?string
    {
        if (trim($key) === '') {
            $issues[] = $this->issue(
                $jenis.'_key_kosong',
                MidtransConfigReport::LEVEL_ERROR,
                "{$envName} kosong"
                    .($jenis === 'client' ? ': popup pembayaran Snap tidak bisa dibuka.' : ': token pembayaran tidak bisa dibuat dan tanda tangan webhook tidak bisa diverifikasi.'),
                true,
            );

            return null;
        }

        if (preg_match('/\s/', $key) === 1) {
            $issues[] = $this->issue(
                $jenis.'_key_berspasi',
                MidtransConfigReport::LEVEL_ERROR,
                "{$envName} mengandung spasi atau baris baru (biasanya salah salin atau tanda kutip tidak tertutup di .env).",
                true,
            );
        }

        $kind = $this->kindOf($key);
        if ($kind === 'tidak dikenali') {
            $issues[] = $this->issue(
                $jenis.'_key_tidak_dikenali',
                MidtransConfigReport::LEVEL_WARNING,
                "Jenis {$envName} tidak dikenali (bukan format sandbox maupun production Midtrans); kecocokan dengan mode tidak bisa diperiksa.",
                false,
            );
        }

        return $kind;
    }

    /** @param  'sandbox'|'production'  $mode */
    private function checkKeyMatchesMode(?string $kind, string $mode, string $label, string $code, array &$issues): void
    {
        if (!in_array($kind, ['sandbox', 'production'], true) || $kind === $mode) {
            return;
        }

        $issues[] = $this->issue(
            $code,
            MidtransConfigReport::LEVEL_ERROR,
            ucfirst($label)." berjenis {$kind} tetapi MIDTRANS_IS_PRODUCTION menetapkan mode {$mode}: pembayaran akan ditolak gateway.",
            true,
        );
    }

    /** @return 'sandbox'|'production'|'tidak dikenali' */
    private function kindOf(string $key): string
    {
        if (str_starts_with($key, 'SB-')) {
            return 'sandbox';
        }

        if (str_starts_with($key, 'Mid-')) {
            return 'production';
        }

        return 'tidak dikenali';
    }

    /** @return 'sandbox'|'production'|null null bila nilainya tidak bisa ditafsirkan dengan aman */
    private function resolveMode(mixed $raw, array &$issues): ?string
    {
        if (is_bool($raw)) {
            return $raw ? 'production' : 'sandbox';
        }

        // "1"/"0" berperilaku sama dengan true/false di PHP, jadi tidak membahayakan; cukup diperingatkan.
        if (in_array($raw, [1, 0, '1', '0'], true)) {
            $issues[] = $this->issue(
                'is_production_angka',
                MidtransConfigReport::LEVEL_WARNING,
                'MIDTRANS_IS_PRODUCTION bukan boolean (berupa angka); tulis true atau false.',
                false,
            );

            return $raw === 1 || $raw === '1' ? 'production' : 'sandbox';
        }

        // Baris "MIDTRANS_IS_PRODUCTION=" (kosong) dan "null" menghasilkan '' atau null: keduanya FALSY di PHP, jadi SDK dan
        // view membacanya sebagai sandbox, persis seperti sebelum D11. Bukan galat (konfigurasi sandbox/staging dengan nilai
        // kosong berjalan normal dan tidak boleh tiba-tiba ditolak); cukup diperingatkan agar ditulis eksplisit. Kunci
        // production dengan nilai kosong tetap tertangkap sebagai server_key_beda_mode/client_key_beda_mode di atas.
        if ($raw === null || $raw === '') {
            $issues[] = $this->issue(
                'is_production_kosong',
                MidtransConfigReport::LEVEL_WARNING,
                'MIDTRANS_IS_PRODUCTION kosong atau tidak diatur: dibaca sebagai sandbox (false). Tulis true untuk production atau false untuk sandbox secara eksplisit.',
                false,
            );

            return 'sandbox';
        }

        // Yang tersisa: teks seperti "no"/"off"/"yes" (truthy di PHP, jadi production tanpa suara) atau tipe lain.
        // Nilai mentahnya sengaja tidak dicetak: bisa saja kunci yang salah tempat.
        $issues[] = $this->issue(
            'is_production_bukan_boolean',
            MidtransConfigReport::LEVEL_ERROR,
            'MIDTRANS_IS_PRODUCTION bukan boolean ('.(is_string($raw) ? 'berupa teks' : 'bertipe tidak dikenali').'): tulis true untuk production atau false untuk sandbox; teks seperti "no" atau "off" dibaca PHP sebagai production.',
            true,
        );

        return null;
    }

    private function asString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** @return array{code: string, level: string, message: string, blocks_checkout: bool} */
    private function issue(string $code, string $level, string $message, bool $blocksCheckout): array
    {
        return ['code' => $code, 'level' => $level, 'message' => $message, 'blocks_checkout' => $blocksCheckout];
    }
}
