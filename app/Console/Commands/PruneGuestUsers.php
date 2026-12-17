<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E1 butir 10): hapus akun hasil checkout tamu yang tidak pernah dipakai.
 *
 * Yang dihapus HANYA akun yang SEMUA syarat ini terpenuhi:
 *  - dibuat lewat checkout tamu (users.created_via = 'guest_checkout');
 *  - berumur lebih dari 30 hari (--days);
 *  - tanpa transaksi `paid`, tanpa enrollment;
 *  - tidak ada jejak pemakaian sejak dibuat: tidak ada sesi di tabel `sessions` (bila ada), tidak ada tautan masuk yang
 *    dipakai, dan baris pengguna tidak pernah diubah (updated_at = created_at: kata sandi tidak pernah diatur dan profil
 *    tidak pernah disunting). LMS tidak menyimpan waktu login terakhir, jadi ini perkiraan yang sengaja konservatif:
 *    ragu = tidak dihapus.
 *
 * TIDAK dijadwalkan otomatis; pemilik yang memutuskan. Selalu jalankan --dry-run lebih dulu.
 */
class PruneGuestUsers extends Command
{
    protected $signature = 'users:prune-guest {--dry-run : Hanya laporkan, jangan menghapus} {--days=30 : Umur minimal akun (hari)}';

    protected $description = 'Hapus akun hasil checkout tamu yang berumur > 30 hari dan tidak pernah dipakai (tanpa pembayaran, tanpa enrollment)';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $dry = (bool) $this->option('dry-run');
        $hasSessions = Schema::hasTable('sessions');

        $candidates = 0;
        $deleted = 0;
        $skipped = 0;

        User::query()
            ->where('created_via', 'guest_checkout')
            ->where('created_at', '<', now()->subDays($days))
            ->whereColumn('updated_at', 'created_at')
            ->whereDoesntHave('enrollments')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('transactions')->whereColumn('transactions.user_id', 'users.id')->where('transactions.status', 'paid'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('login_links')->whereColumn('login_links.user_id', 'users.id')->whereNotNull('login_links.used_at'))
            ->when($hasSessions, fn ($q) => $q->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('sessions')->whereColumn('sessions.user_id', 'users.id')))
            ->orderBy('id')
            ->chunkById(200, function ($users) use ($dry, &$candidates, &$deleted, &$skipped) {
                foreach ($users as $user) {
                    $candidates++;

                    if ($dry) {
                        $this->line("[dry-run] hapus akun #{$user->id} (dibuat {$user->created_at->toDateString()})");

                        continue;
                    }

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
                }
            });

        $this->info($dry
            ? "Dry-run: {$candidates} akun akan dihapus."
            : "Selesai: {$deleted} akun dihapus, {$skipped} dilewati.");

        return self::SUCCESS;
    }
}
