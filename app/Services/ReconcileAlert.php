<?php

namespace App\Services;

use App\Mail\ReconcileAlertMail;
use App\Models\Transaction;
use App\Support\FmsConfig;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * L-17 (2.2): peringatan dari rekonsiliasi terjadwal (transactions:reconcile --ringkas --execute --yes, cron per jam).
 *
 * Yang diperingatkan (kode transaksi + kategori, TANPA data lain):
 *  - lunas-cocok-diterapkan: cron melunasi transaksi yang sudah lunas di Midtrans. Artinya WEBHOOK gagal untuk transaksi itu
 *    (alamat notifikasi salah, LMS mati sesaat, dsb.): admin perlu tahu;
 *  - lunas-selisih, lunas-ganda: uang masuk tetapi tidak boleh diterapkan otomatis; diputuskan manual;
 *  - lunas-perlu-tinjauan: lunas di Midtrans dan cocok, tetapi saat diterapkan transaksinya ditandai perlu tinjauan
 *    (applyGatewayStatus: needs_review, duplicate_payment, underpaid).
 *
 * Aturan anti-banjir: SATU peringatan per kode+kategori per hari WIB. lunas-selisih dan lunas-ganda tetap pending sehingga muncul
 * lagi di setiap putaran cron selama masih dalam --days; tanpa penahan itu 72 baris log dan email per kode. Penahannya Cache::add
 * (atomik). cache:clear saat rilis menghapusnya: paling banyak SATU email dan satu baris log ekstra untuk kode yang masih bermasalah
 * pada hari rilis, tanpa efek ke uang atau akses. Penyimpanan yang tahan cache:clear (tabel/berkas) menambah kode dan jalur gagal
 * untuk menghemat hal itu, jadi sengaja tidak dipakai (lihat docs/paket-e/L17-NOTIFIKASI-MIDTRANS-JARING-PENGAMAN.md).
 * Satu email ringkasan per eksekusi memuat semua kode yang baru pada hari itu.
 *
 * Penerima: RECONCILE_NOTIFY_EMAIL bila sah, selain itu FMS_REVIEW_NOTIFY_EMAIL bila sah, selain itu TANPA email (peringatan log tetap
 * ditulis). Email sinkron (bukan antrean), seperti ringkasan FMS: kegagalan terlihat di sini dan tidak berebut jatah worker.
 * Email gagal tidak pernah menggagalkan rekonsiliasi: hanya kelas galat yang dicatat (pesan galat bisa memuat alamat atau host),
 * penahan dilepas supaya putaran berikut mencoba lagi. Satu catatan jujur: peringatan lunas-cocok-diterapkan tidak muncul lagi
 * (transaksinya sudah lunas, tidak pending), jadi bila email-nya gagal hanya baris log yang tersisa.
 */
class ReconcileAlert
{
    /** Kategori peringatan. */
    public const DITERAPKAN = 'lunas-cocok-diterapkan';
    public const SELISIH = 'lunas-selisih';
    public const GANDA = 'lunas-ganda';
    public const PERLU_TINJAUAN = 'lunas-perlu-tinjauan';

    /** Umur penahan: lebih dari sehari supaya selalu menutup satu hari WIB penuh. */
    private const HOLD_SECONDS = 36 * 3600;

    /** Alamat penerima, atau null (tanpa email). Urutan: kunci yang lebih spesifik menang. */
    public function recipient(): ?string
    {
        $own = trim((string) config('services.midtrans.reconcile_notify_email'));

        if ($own !== '' && filter_var($own, FILTER_VALIDATE_EMAIL) !== false) {
            return $own;
        }

        return FmsConfig::reviewNotifyEmail();
    }

    /**
     * @param  list<array{code: string, category: string}>  $findings  kode transaksi dan kategori saja
     */
    public function handle(array $findings): void
    {
        if ($findings === []) {
            return;
        }

        $day = now()->timezone(Transaction::REPORT_TIMEZONE)->format('Y-m-d');
        $fresh = [];

        foreach ($findings as $finding) {
            $key = 'midtrans:reconcile:'.sha1($finding['code'].'|'.$finding['category']).':'.$day;

            try {
                $isNew = Cache::add($key, 1, self::HOLD_SECONDS);
            } catch (\Throwable) {
                $isNew = true; // cache mati: lebih baik berlebih daripada senyap
            }

            if (! $isNew) {
                continue;
            }

            $fresh[$key] = ['code' => $finding['code'], 'category' => $finding['category']];
            Log::warning('midtrans.reconcile.perlu_perhatian', ['kode' => $finding['code'], 'kategori' => $finding['category']]);
        }

        $to = $this->recipient();

        if ($to === null || $fresh === []) {
            return;
        }

        try {
            Mail::to($to)->send(new ReconcileAlertMail(array_values($fresh), route('admin.transactions.index')));
        } catch (\Throwable $e) {
            Log::warning('midtrans.reconcile.email_gagal', ['exception' => $e::class]);

            // Dicoba lagi pada putaran berikutnya.
            foreach (array_keys($fresh) as $key) {
                try {
                    Cache::forget($key);
                } catch (\Throwable) {
                    // cache mati: tidak ada penahan yang perlu dilepas
                }
            }
        }
    }
}
