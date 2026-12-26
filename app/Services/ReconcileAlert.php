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
 * Aturan anti-banjir: SATU peringatan per kode+kategori per hari WIB, dengan DUA penahan terpisah (log dan email). lunas-selisih dan
 * lunas-ganda tetap pending sehingga muncul lagi di setiap putaran cron selama masih dalam --days; tanpa penahan itu 72 baris log dan
 * email per kode. Penahannya Cache::add (atomik). Terpisah supaya: (1) putaran tanpa penerima tidak "memakai" jatah email (alamat
 * diisi sesudah cron berjalan: selisih/ganda yang masih pending tetap dikirim pada putaran berikut, bukan baru besok); (2) email yang
 * gagal bisa dicoba lagi tanpa menulis baris log yang sama dua kali.
 *
 * cache:clear saat rilis menghapus penahan: paling banyak SATU email dan satu baris log ekstra untuk kode yang masih bermasalah pada
 * hari rilis, tanpa efek ke uang atau akses. Penyimpanan yang tahan cache:clear (tabel/berkas) menambah kode dan jalur gagal untuk
 * menghemat hal itu, jadi sengaja tidak dipakai (lihat docs/paket-e/L17-NOTIFIKASI-MIDTRANS-JARING-PENGAMAN.md).
 *
 * Syarat: CACHE_STORE harus PERSISTEN antar proses artisan (database atau file). Dengan array, tiap putaran cron punya cache kosong:
 * penahan tidak bekerja dan email/baris log berulang tiap jam. Dengan null (Cache::add selalu false) penahan dianggap tidak ada:
 * kode dianggap baru setiap putaran, jadi peringatan tidak pernah hilang diam-diam (berlebih lebih baik daripada senyap).
 *
 * Satu email ringkasan per eksekusi memuat semua kode yang baru pada hari itu.
 *
 * Penerima: RECONCILE_NOTIFY_EMAIL bila sah, selain itu FMS_REVIEW_NOTIFY_EMAIL bila sah, selain itu TANPA email (peringatan log tetap
 * ditulis). RECONCILE_NOTIFY_EMAIL hanya mendukung SATU alamat: dua alamat dipisah koma tidak sah, dan nilai tidak sah dicatat
 * sekali sehari sebagai peringatan (tanpa nilainya). Email sinkron (bukan antrean), seperti ringkasan FMS: kegagalan terlihat di sini
 * dan tidak berebut jatah worker. Email gagal tidak pernah menggagalkan rekonsiliasi: hanya kelas galat yang dicatat (pesan galat bisa
 * memuat alamat atau host), penahan email dilepas supaya putaran berikut mencoba lagi. Satu pengecualian: lunas-cocok-diterapkan
 * tidak muncul lagi (transaksinya sudah lunas, tidak pending), jadi bila email-nya gagal baris log level ERROR
 * (midtrans.reconcile.email_gagal_tidak_diulang) memuat kodenya, dan admin mencarinya di Admin > Pembayaran (docs/ops/CRON-CPANEL.md bagian 14).
 *
 * Kategori TERPOTONG bukan transaksi: pemeriksaan per jam melewati --limit sehingga transaksi pending TERTUA tidak diperiksa
 * putaran itu ("kode"-nya adalah nilai --limit). Diperingatkan sekali sehari lewat jalur yang sama.
 */
class ReconcileAlert
{
    /** Kategori peringatan. */
    public const DITERAPKAN = 'lunas-cocok-diterapkan';
    public const SELISIH = 'lunas-selisih';
    public const GANDA = 'lunas-ganda';
    public const PERLU_TINJAUAN = 'lunas-perlu-tinjauan';
    public const TERPOTONG = 'terpotong';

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
        $to = $this->recipient();

        $this->laporkanPenerimaTidakSah($day);

        $fresh = [];

        foreach ($findings as $finding) {
            $hash = sha1($finding['code'].'|'.$finding['category']);

            if ($this->belumDiperingatkan('midtrans:reconcile:log:'.$hash.':'.$day)) {
                Log::warning('midtrans.reconcile.perlu_perhatian', ['kode' => $finding['code'], 'kategori' => $finding['category']]);
            }

            // Penahan email hanya dipakai bila ADA penerima: putaran tanpa alamat tidak boleh menghabiskan jatah hari itu.
            if ($to === null) {
                continue;
            }

            $key = 'midtrans:reconcile:mail:'.$hash.':'.$day;

            if ($this->belumDiperingatkan($key)) {
                $fresh[$key] = ['code' => $finding['code'], 'category' => $finding['category']];
            }
        }

        if ($to === null || $fresh === []) {
            return;
        }

        try {
            Mail::to($to)->send(new ReconcileAlertMail(array_values($fresh), route('admin.transactions.index')));
        } catch (\Throwable $e) {
            Log::warning('midtrans.reconcile.email_gagal', ['exception' => $e::class]);

            // Dicoba lagi pada putaran berikutnya, KECUALI yang tidak pernah muncul lagi: transaksi yang baru dilunasi cron tidak
            // pending lagi, jadi emailnya tidak akan diulang. Baris ERROR ini yang tersisa (kode transaksi dan kategori saja).
            foreach ($fresh as $key => $finding) {
                $this->lepas($key);

                if ($finding['category'] === self::DITERAPKAN) {
                    Log::error('midtrans.reconcile.email_gagal_tidak_diulang', ['kode' => $finding['code'], 'kategori' => $finding['category']]);
                }
            }
        }
    }

    /**
     * True bila $key belum ada (dan kini ditahan). Cache::add false berarti "sudah ada" ATAU "store tidak menyimpan apa pun"
     * (CACHE_STORE=null): bedakan dengan has(). Yang kedua dianggap baru: lebih baik berlebih daripada senyap. Cache yang
     * melempar juga dianggap baru.
     */
    private function belumDiperingatkan(string $key): bool
    {
        try {
            return Cache::add($key, 1, self::HOLD_SECONDS) || ! Cache::has($key);
        } catch (\Throwable) {
            return true;
        }
    }

    private function lepas(string $key): void
    {
        try {
            Cache::forget($key);
        } catch (\Throwable) {
            // cache mati: tidak ada penahan yang perlu dilepas
        }
    }

    /**
     * RECONCILE_NOTIFY_EMAIL terisi tetapi bukan SATU alamat sah (mis. dua alamat dipisah koma): tanpa peringatan, email diam-diam
     * jatuh ke FMS_REVIEW_NOTIFY_EMAIL atau mati. Nilainya tidak dicatat (bisa berupa alamat); sekali sehari.
     */
    private function laporkanPenerimaTidakSah(string $day): void
    {
        $own = trim((string) config('services.midtrans.reconcile_notify_email'));

        if ($own !== '' && filter_var($own, FILTER_VALIDATE_EMAIL) === false && $this->belumDiperingatkan('midtrans:reconcile:penerima-tidak-sah:'.$day)) {
            Log::warning('midtrans.reconcile.penerima_tidak_sah', ['kunci' => 'RECONCILE_NOTIFY_EMAIL', 'catatan' => 'hanya satu alamat sah yang didukung']);
        }
    }
}
