<?php

namespace App\Console\Commands;

use App\Models\Transaction;
use App\Notifications\AbandonedCheckoutReminderNotification;
use App\Services\QueueHealth;
use App\Support\CheckoutReminderEligibility;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class RemindAbandonedCheckouts extends Command
{
    protected $signature = 'checkout:remind-abandoned
        {--dry-run : Hitung pengingat tanpa mengirim email atau menandai transaksi}
        {--limit= : Batas pengingat per eksekusi. Bawaan: REMINDER_MAX_PER_RUN}';

    protected $description = 'Antrekan email pengingat checkout pada tahap 1 jam dan 24 jam';

    private const ONE_HOUR = 'checkout_reminded_1h_at';

    private const ONE_DAY = 'checkout_reminded_24h_at';

    public function handle(QueueHealth $health): int
    {
        $limit = filter_var($this->option('limit') ?? config('queue.reminder_max_per_run'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($limit === false) {
            $this->error('Batas pengingat harus berupa bilangan bulat minimal 1.');

            return self::FAILURE;
        }

        $spacing = filter_var(config('queue.reminder_spacing_seconds'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0],
        ]);
        $spacing = $spacing === false ? 150 : $spacing;
        $asOf = now();
        $dayAgo = $asOf->copy()->subHours(CheckoutReminderEligibility::SECOND_HOUR);
        $candidates = $this->candidates($asOf);

        if ($this->option('dry-run')) {
            $count = (clone $candidates)->count();
            $this->info("[DRY-RUN] {$count} transaksi memenuhi syarat. Maksimal ".min($limit, $count)." pengingat, jeda {$spacing} detik.");

            return self::SUCCESS;
        }

        $connection = config('queue.default');
        try {
            if (config("queue.connections.{$connection}.driver") === 'database'
                && $health->countPendingOf([class_basename(AbandonedCheckoutReminderNotification::class)]) > 0) {
                $this->warn('Pengingat checkout sebelumnya masih berada di antrean.');

                return self::SUCCESS;
            }
        } catch (Throwable $exception) {
            $this->error('Antrean pengingat checkout tidak bisa diperiksa.');
            Log::error('Gagal memeriksa antrean pengingat checkout', ['exception' => $exception::class]);

            return self::FAILURE;
        }

        $queued = 0;
        $failed = 0;
        $consecutiveFailures = 0;

        $candidateIds = (clone $candidates)->orderBy('created_at')->orderBy('id')->limit($limit)->pluck('id');
        foreach ($candidateIds as $id) {
            try {
                $sent = DB::transaction(function () use ($candidates, $id, $asOf, $dayAgo, $queued, $spacing): bool {
                    $transaction = (clone $candidates)->whereKey($id)->lockForUpdate()->first();

                    if (! $transaction) {
                        return false;
                    }

                    $isSecondReminder = $transaction->created_at->lessThanOrEqualTo($dayAgo);
                    $column = $isSecondReminder ? self::ONE_DAY : self::ONE_HOUR;
                    Transaction::whereKey($id)->toBase()->update([$column => $asOf]);

                    // Antrean database produksi ditulis dalam transaksi yang sama dengan penanda.
                    $afterHours = $isSecondReminder
                        ? CheckoutReminderEligibility::SECOND_HOUR
                        : CheckoutReminderEligibility::FIRST_HOUR;
                    $notification = (new AbandonedCheckoutReminderNotification($transaction->id, $afterHours))
                        ->beforeCommit()
                        ->delay($asOf->copy()->addSeconds($queued * $spacing));

                    $transaction->user->notify($notification);

                    return true;
                });
                if ($sent) {
                    $queued++;
                    $consecutiveFailures = 0;
                }
            } catch (Throwable $exception) {
                $failed++;
                $consecutiveFailures++;
                Log::error('Gagal mengantrekan pengingat checkout', [
                    'transaction_id' => $id,
                    'exception' => $exception::class,
                ]);
                if ($consecutiveFailures >= 5) {
                    $this->error('Pengingat dihentikan setelah lima kegagalan berturut-turut.');
                    break;
                }
            }
        }

        $this->info("{$queued} pengingat diantrekan, {$failed} gagal.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function candidates(CarbonInterface $asOf): Builder
    {
        return CheckoutReminderEligibility::transactions()
            ->where(fn (Builder $stages) => $stages
                ->where(fn (Builder $first) => CheckoutReminderEligibility::withinWindow($first, CheckoutReminderEligibility::FIRST_HOUR, $asOf)
                    ->whereNull(self::ONE_HOUR))
                ->orWhere(fn (Builder $second) => CheckoutReminderEligibility::withinWindow($second, CheckoutReminderEligibility::SECOND_HOUR, $asOf)
                    ->whereNull(self::ONE_DAY)));
    }
}
