<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\AkunNonaktif;
use App\Support\Kewenangan;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E1 butir 10): hapus akun hasil checkout tamu yang tidak pernah dipakai.
 *
 * Yang dihapus HANYA akun yang SEMUA syarat ini terpenuhi:
 *  - dibuat lewat checkout tamu (users.created_via = 'guest_checkout');
 *  - berumur lebih dari 30 hari (--days);
 *  - tanpa transaksi `paid`, tanpa enrollment;
 *  - L-13b (U4/U6): hanya akun yang MURNI peserta. Akun yang memegang peran selain `student` (instruktur, admin, superadmin),
 *    yang memegang kursus (courses.instructor_id; FK cascade menghapus kursus beserta enrollment dan transaksinya), atau yang
 *    sudah dinonaktifkan TIDAK dihapus. Perubahan peran lewat panel Users tidak mengubah users.updated_at, jadi filter
 *    "tidak pernah diubah" saja tidak melindungi akun tamu yang kemudian dijadikan staf;
 *  - tidak ada jejak pemakaian sejak dibuat: tidak ada sesi di tabel `sessions` (bila ada), tidak ada tautan masuk yang
 *    dipakai, dan baris pengguna tidak pernah diubah (updated_at = created_at: kata sandi tidak pernah diatur dan profil
 *    tidak pernah disunting). LMS tidak menyimpan waktu login terakhir, jadi ini perkiraan yang sengaja konservatif:
 *    ragu = tidak dihapus.
 *
 * Audit E1-2: menghapus pengguna ikut menghapus transaksinya beserta buku kode D3 (cascade). Karena itu akun yang punya
 * transaksi APA PUN selain yang jelas tidak bernilai (pending, expired, cancelled, failed tanpa tinjauan dan tanpa metode
 * pembayaran) TIDAK dihapus: transaksi bertanda `needs_review_at` atau yang `payment_type`-nya terisi adalah bukti uang
 * yang belum diputuskan.
 *
 * AMAN SECARA BAWAAN: tanpa --force perintah ini hanya melaporkan (dry-run). Penghapusan butuh --force DAN konfirmasi
 * interaktif (bawaan "tidak"; tanpa terminal interaktif tidak ada yang dihapus).
 *
 * TIDAK dijadwalkan otomatis; pemilik yang memutuskan.
 */
class PruneGuestUsers extends Command
{
    protected $signature = 'users:prune-guest {--force : Benar-benar menghapus (tanpa ini hanya melaporkan)} {--dry-run : Hanya laporkan (sudah bawaan)} {--days=30 : Umur minimal akun (hari)}';

    protected $description = 'Hapus akun hasil checkout tamu yang berumur > 30 hari dan tidak pernah dipakai (tanpa pembayaran, tanpa enrollment)';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        // Bawaan: hanya melaporkan. --dry-run menang bila diberikan bersama --force.
        $dry = ! $this->option('force') || (bool) $this->option('dry-run');

        $candidates = 0;
        $deleted = 0;
        $skipped = 0;
        $ids = [];

        $this->kandidat($days)->orderBy('id')->get(['id', 'created_at'])->each(function (User $user) use (&$candidates, &$ids, $dry) {
            $candidates++;
            $ids[] = $user->id;
            $this->line(($dry ? '[dry-run] ' : '')."hapus akun #{$user->id} (dibuat {$user->created_at->toDateString()})");
        });

        if ($dry) {
            $this->info("Dry-run: {$candidates} akun akan dihapus. Tambahkan --force untuk menghapus (dengan konfirmasi).");

            return self::SUCCESS;
        }

        if ($candidates === 0) {
            $this->info('Tidak ada akun yang memenuhi syarat.');

            return self::SUCCESS;
        }

        // Konfirmasi interaktif, bawaan "tidak": tanpa terminal interaktif (cron, --no-interaction) tidak ada yang dihapus.
        if (! $this->confirm("Hapus {$candidates} akun di atas secara permanen?", false)) {
            $this->warn('Dibatalkan. Tidak ada akun yang dihapus.');

            return self::SUCCESS;
        }

        foreach (array_chunk($ids, 200) as $chunk) {
            // Semua syarat dievaluasi ULANG saat menghapus: akun yang di antara laporan dan konfirmasi dijadikan staf, diberi kursus,
            // atau dinonaktifkan tidak lagi memenuhi syarat dan dilewati diam-diam (tidak dihapus).
            $this->kandidat($days)->whereIn('id', $chunk)->get()->each(function (User $user) use (&$deleted, &$skipped) {
                try {
                    DB::transaction(function () use ($user) {
                        // Transaksi belum dibayar (pending/kedaluwarsa/dibatalkan) ikut terhapus lewat FK cascade.
                        $user->delete();
                    });
                    $deleted++;
                } catch (\Throwable $e) {
                    $skipped++;
                    $this->warn("Dilewati akun #{$user->id}: ".$e::class);
                }
            });
        }

        $this->info("Selesai: {$deleted} akun dihapus, {$skipped} dilewati.");

        return self::SUCCESS;
    }

    /** Akun yang memenuhi SEMUA syarat penghapusan (lihat docblock kelas). Dipakai untuk laporan dan, ulang, saat menghapus. */
    private function kandidat(int $days): Builder
    {
        $hasSessions = Schema::hasTable('sessions');

        return User::query()
            ->where('created_via', 'guest_checkout')
            ->where('created_at', '<', now()->subDays($days))
            ->whereColumn('updated_at', 'created_at')
            ->whereDoesntHave('enrollments')
            // L-13b: hanya akun yang murni peserta (tanpa peran, atau hanya `student`), tanpa kursus, dan belum dinonaktifkan.
            ->whereDoesntHave('roles', fn ($r) => $r->where('roles.name', '!=', Kewenangan::PERAN_PESERTA))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('courses')->whereColumn('courses.instructor_id', 'users.id'))
            ->when(AkunNonaktif::skemaSiap(), fn ($q) => $q->whereNull('users.deactivated_at'))
            // Transaksi yang bernilai sebagai bukti uang tidak ikut terhapus (cascade): paid, atau status lain yang bukan
            // pending/expired/cancelled/failed, atau bertanda tinjauan, atau sudah punya metode pembayaran.
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('transactions')->whereColumn('transactions.user_id', 'users.id')->where(function ($w) {
                $w->whereNotIn('transactions.status', ['pending', 'expired', 'cancelled', 'failed'])
                    ->orWhereNotNull('transactions.needs_review_at')
                    ->orWhereNotNull('transactions.payment_type');
            }))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('login_links')->whereColumn('login_links.user_id', 'users.id')->whereNotNull('login_links.used_at'))
            ->when($hasSessions, fn ($q) => $q->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('sessions')->whereColumn('sessions.user_id', 'users.id')));
    }
}
