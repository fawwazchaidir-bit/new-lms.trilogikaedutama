<?php

namespace App\Support;

use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * L-17 (2.3): penanda "notifikasi Midtrans yang sah untuk transaksi LMS terakhir diterima".
 *
 * Mengapa BERKAS, bukan Cache::forever: langkah baku rilis (SOP, CRON-CPANEL butir 6) menjalankan optimize:clear yang
 * memanggil cache:clear. Terukur di sandbox: Cache::forever hilang setelah cache:clear maupun optimize:clear (baris tabel
 * `cache` turun ke 0 pada CACHE_STORE=database, hilang juga pada store file). Penanda di cache akan membuat kotak kuning
 * palsu muncul setelah SETIAP rilis, sampai notifikasi berikutnya. Berkas di storage/app/private tidak ikut terhapus
 * (SOP mengecualikan storage/app dari ekstrak, cadangan kode, dan normalisasi izin), tanpa migrasi (produksi tanpa SSH),
 * dan mudah diuji dengan Storage::fake('local'). Tabel kecil aditif ditolak: instruksi hanya mengizinkannya bila terbukti
 * perlu, dan berkas terbukti cukup.
 *
 * Isi berkas: satu baris ISO-8601 UTC. Isi yang tidak terbaca dianggap "belum pernah" (gagal-aman: kotak kuning muncul,
 * bukan diam). Penulisan memakai LOCK_EX milik adaptor lokal Flysystem, jadi dua proses PHP cPanel tidak saling merusak.
 *
 * Yang dicatat: tanda tangan benar DAN transaksi LMS ditemukan (lihat MidtransWebhookController). TIDAK dicatat untuk
 * 403, untuk notifikasi "diabaikan" (website utama, Test notification URL), maupun untuk 404 kode LMS yang tidak ada.
 */
final class MidtransWebhookHealth
{
    /** Relatif terhadap disk `local` (storage/app/private). */
    public const PATH = 'midtrans/webhook-terakhir.txt';

    /** Paling banyak satu tulis per menit: webhook ramai tidak menulis berkas tiap permintaan. */
    public const MIN_INTERVAL_SECONDS = 60;

    /** Lebih lama dari ini (dan ada transaksi lunas sesudahnya) = kotak kuning. */
    public const STALE_DAYS = 7;

    /** Teks persis dari instruksi L-17 (2.3); URL ditulis literal supaya sama di semua lingkungan. */
    public const TEKS_PERINGATAN = 'LMS belum menerima notifikasi Midtrans. Periksa Payment notification URL di dashboard Midtrans (Settings → Payment → Notification URL) memuat https://lms.trilogikaedutama.id/api/midtrans/callback.';

    /**
     * Catat bahwa notifikasi sah baru saja diterima. TIDAK PERNAH melempar: kegagalan menyimpan penanda (disk penuh,
     * izin) tidak boleh menggagalkan webhook, yang membawa uang. Kegagalan hanya dicatat sebagai peringatan, paling
     * banyak sekali per jam.
     */
    public static function markReceived(): void
    {
        try {
            $last = self::lastReceivedAt();

            if ($last !== null) {
                $umur = $last->diffInSeconds(now(), false);

                if ($umur >= 0 && $umur < self::MIN_INTERVAL_SECONDS) {
                    return;
                }
            }

            if (Storage::disk('local')->put(self::PATH, now()->utc()->toIso8601String()) === false) {
                self::peringatkanSekali('put=false');
            }
        } catch (\Throwable $e) {
            self::peringatkanSekali($e::class);
        }
    }

    /** Waktu notifikasi sah terakhir, atau null bila belum pernah (atau berkasnya tidak terbaca). */
    public static function lastReceivedAt(): ?CarbonImmutable
    {
        try {
            $isi = Storage::disk('local')->get(self::PATH);

            return is_string($isi) && trim($isi) !== '' ? CarbonImmutable::parse(trim($isi)) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Data untuk halaman Pembayaran. Dipanggil dari render() (bukan properti publik Livewire, supaya tidak ikut
     * diserialisasi ke browser).
     *
     * @return array{last: ?CarbonImmutable, warn: bool, teks: string}
     */
    public static function snapshot(): array
    {
        $last = self::lastReceivedAt();

        // "Belum pernah" tanpa syarat lain (hari rilis: memang perlu ajakan memeriksa dashboard). Lewat 7 hari hanya bila
        // ada transaksi lunas berbayar sesudahnya: sepi pembeli bukan tanda webhook mati.
        $warn = $last === null || ($last->lt(now()->subDays(self::STALE_DAYS)) && self::adaLunasSesudah($last));

        return ['last' => $last, 'warn' => $warn, 'teks' => self::teks($last)];
    }

    /**
     * Satu string utuh. Jangan dirangkai dari beberapa baris Blade: spasi dan baris baru di templat membuat assertSee
     * dan mata pembaca meleset.
     *
     * Satuan: kurang dari 120 menit = menit, kurang dari 48 jam = jam, selain itu hari ("4320 menit lalu" tidak terbaca).
     */
    public static function teks(?CarbonImmutable $last): string
    {
        if ($last === null) {
            return 'Notifikasi Midtrans terakhir diterima: belum pernah';
        }

        // max(0, ...): jam server yang mundur sedikit tidak boleh menghasilkan "-1 menit lalu".
        $menit = max(0, (int) floor($last->diffInMinutes(now(), false)));

        $lalu = match (true) {
            $menit < 120 => $menit . ' menit lalu',
            $menit < 2880 => intdiv($menit, 60) . ' jam lalu',
            default => intdiv($menit, 1440) . ' hari lalu',
        };

        return 'Notifikasi Midtrans terakhir diterima: '
            . $last->timezone(Transaction::REPORT_TIMEZONE)->translatedFormat('d M Y H:i') . ' WIB (' . $lalu . ')';
    }

    /**
     * Ada transaksi lunas SEJAK penanda terakhir yang SEMESTINYA menghasilkan notifikasi Midtrans: nominal di atas nol
     * (promo 100% = gratis, tidak lewat Midtrans) dan bukan lunas manual oleh admin. Pelunasan lewat tombol Sync
     * Midtrans atau rekonsiliasi tetap dihitung: justru itu tanda webhook tidak bekerja.
     */
    private static function adaLunasSesudah(CarbonImmutable $last): bool
    {
        // paid_at dan updated_at ditulis Eloquent sebagai jam dinding ZONA APLIKASI (APP_TIMEZONE), sedangkan penanda dibaca
        // dari ISO-8601 UTC. Bila diikat apa adanya ke kueri, jam dinding UTC dibandingkan dengan jam dinding WIB: bergeser
        // 7 jam, dan transaksi yang lunas sampai 7 jam SEBELUM penanda terhitung "sesudah" (kotak kuning palsu pada pekan sepi).
        $last = $last->setTimezone((string) config('app.timezone'));

        return Transaction::query()
            ->whereIn('status', Transaction::PAID_STATUSES)
            ->where('amount', '>', 0)
            ->where(fn ($q) => $q->whereNull('payment_type')->orWhere('payment_type', '!=', 'manual'))
            ->where(fn ($q) => $q
                ->where('paid_at', '>', $last)
                ->orWhere(fn ($n) => $n->whereNull('paid_at')->where('updated_at', '>', $last)))
            ->exists();
    }

    private static function peringatkanSekali(string $sebab): void
    {
        try {
            if (Cache::add('midtrans:penanda-gagal', 1, 3600)) {
                Log::warning('midtrans.penanda_webhook_gagal', ['sebab' => $sebab]);
            }
        } catch (\Throwable) {
            // cache juga tidak tersedia: diam (webhook tetap jalan)
        }
    }
}
