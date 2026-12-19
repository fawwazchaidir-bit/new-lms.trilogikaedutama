<?php

namespace App\Support;

use App\Models\Enrollment;
use App\Models\Transaction;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class CheckoutReminderEligibility
{
    public const FIRST_HOUR = 1;

    public const SECOND_HOUR = 24;

    private const LAST_HOUR = 48;

    public static function transactions(): Builder
    {
        $activeEnrollment = Enrollment::query()
            ->selectRaw('1')
            ->grantsAccess()
            ->whereColumn('enrollments.user_id', 'transactions.user_id')
            ->whereColumn('enrollments.course_id', 'transactions.course_id');

        $paidBundle = DB::table('transactions as paid_bundle')
            ->selectRaw('1')
            ->whereColumn('paid_bundle.user_id', 'transactions.user_id')
            ->whereColumn('paid_bundle.bundle_id', 'transactions.bundle_id')
            ->whereIn('paid_bundle.status', Transaction::PAID_STATUSES);

        $newerCheckout = DB::table('transactions as newer')
            ->selectRaw('1')
            ->whereColumn('newer.user_id', 'transactions.user_id')
            ->where(fn (QueryBuilder $product) => $product
                ->whereColumn('newer.bundle_id', 'transactions.bundle_id')
                ->orWhere(fn (QueryBuilder $course) => $course
                    ->whereNull('transactions.bundle_id')
                    ->whereNull('newer.bundle_id')
                    ->whereColumn('newer.course_id', 'transactions.course_id')))
            // Timestamp produksi berpresisi detik. ID lebih besar menjadi pemutus seri pada detik yang sama.
            ->where(fn (QueryBuilder $order) => $order
                ->whereColumn('newer.created_at', '>', 'transactions.created_at')
                ->orWhere(fn (QueryBuilder $sameSecond) => $sameSecond
                    ->whereColumn('newer.created_at', 'transactions.created_at')
                    ->whereColumn('newer.id', '>', 'transactions.id')));

        $query = Transaction::query()
            ->where('transactions.status', 'pending')
            ->whereNull('transactions.paid_at')
            ->whereNull('transactions.needs_review_at')
            ->whereHas('user', fn (Builder $user) => $user->whereNotNull('email')->where('email', '<>', ''))
            ->where(fn (Builder $products) => $products
                ->where(fn (Builder $course) => $course
                    ->whereNull('transactions.bundle_id')
                    ->whereHas('course', fn (Builder $course) => $course->where('status', 'published'))
                    ->whereNotExists($activeEnrollment->toBase()))
                ->orWhere(fn (Builder $bundle) => $bundle
                    ->whereHas('bundle', fn (Builder $bundle) => $bundle->where('is_active', true))
                    ->whereNotExists($paidBundle)))
            ->whereNotExists($newerCheckout);

        // Kolom ini hadir setelah migrasi E15. Permintaan invoice resmi E7 tetap dapat diingatkan.
        if (Schema::hasColumn('transactions', 'payment_channel')) {
            $query->where(fn (Builder $channel) => $channel
                ->whereNull('transactions.payment_channel')->orWhere('transactions.payment_channel', '<>', 'corporate_invoice'));
        }

        return $query;
    }

    public static function withinWindow(Builder $query, int $afterHours, CarbonInterface $asOf): Builder
    {
        return match ($afterHours) {
            self::FIRST_HOUR => $query
                ->where('transactions.created_at', '<=', $asOf->copy()->subHours(self::FIRST_HOUR))
                ->where('transactions.created_at', '>', $asOf->copy()->subHours(self::SECOND_HOUR)),
            self::SECOND_HOUR => $query
                ->where('transactions.created_at', '<=', $asOf->copy()->subHours(self::SECOND_HOUR))
                ->where('transactions.created_at', '>=', $asOf->copy()->subHours(self::LAST_HOUR)),
            default => $query->whereRaw('1 = 0'),
        };
    }
}
