<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\TransactionManager;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tindak lanjut Paket B (T3b): pendapatan dashboard dan kartu statistik transaksi menghitung
 * kedua ejaan "lunas" ('paid' dan 'success' dari data lama), dan tidak bocor ke instruktur.
 */
class RevenueStatsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    /** paid 100.000 + success 50.000 = 150.000; sisanya tidak dihitung. */
    private function seedTransactionsOfEveryStatus(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();

        foreach ([
            'paid' => 100000,
            'success' => 50000,
            'pending' => 70000,
            'failed' => 30000,
            'cancelled' => 20000,
            'expired' => 10000,
        ] as $status => $amount) {
            Transaction::create([
                'user_id' => $buyer->id,
                'course_id' => $course->id,
                'code' => Transaction::generateCode('TRX'),
                'original_amount' => $amount,
                'amount' => $amount,
                'discount_amount' => 0,
                'status' => $status,
            ]);
        }
    }

    public function test_admin_dashboard_revenue_counts_both_paid_spellings(): void
    {
        $admin = $this->makeUser('admin');
        $this->seedTransactionsOfEveryStatus();

        $stats = Livewire::actingAs($admin)->test(Dashboard::class)->assertOk()->viewData('stats');

        $this->assertSame(150000, (int) $stats['revenue']);
    }

    public function test_transaction_manager_revenue_card_counts_both_paid_spellings(): void
    {
        $admin = $this->makeUser('admin');
        $this->seedTransactionsOfEveryStatus();

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->assertSee('Rp 150.000');

        $this->assertSame(150000, (int) $component->instance()->stats['revenue']);
        $this->assertSame(2, $component->instance()->stats['success']);
        $this->assertSame(2, $component->instance()->stats['failed']); // failed + cancelled
        $this->assertSame(1, $component->instance()->stats['pending']);
        $this->assertSame(1, $component->instance()->stats['expired']);
    }

    public function test_instructor_dashboard_hides_revenue(): void
    {
        $instructor = $this->makeUser('instructor');
        $this->seedTransactionsOfEveryStatus();

        $component = Livewire::actingAs($instructor)->test(Dashboard::class)->assertOk();

        $this->assertNull($component->viewData('stats')['revenue']);
    }

    public function test_revenue_is_zero_without_paid_transactions(): void
    {
        $admin = $this->makeUser('admin');

        // Tanpa transaksi sama sekali
        $stats = Livewire::actingAs($admin)->test(Dashboard::class)->assertOk()->viewData('stats');
        $this->assertSame(0, (int) $stats['revenue']);
        Livewire::actingAs($admin)->test(TransactionManager::class)->assertOk()->assertSee('Rp 0');

        // Hanya transaksi belum lunas
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();
        foreach (['pending', 'failed', 'expired'] as $status) {
            Transaction::create([
                'user_id' => $buyer->id, 'course_id' => $course->id, 'code' => Transaction::generateCode('TRX'),
                'original_amount' => 99000, 'amount' => 99000, 'discount_amount' => 0, 'status' => $status,
            ]);
        }

        $stats = Livewire::actingAs($admin)->test(Dashboard::class)->assertOk()->viewData('stats');
        $this->assertSame(0, (int) $stats['revenue']);
    }

    public function test_dashboard_revenue_matches_transaction_manager_revenue(): void
    {
        $admin = $this->makeUser('admin');
        $this->seedTransactionsOfEveryStatus();

        $dashboard = (int) Livewire::actingAs($admin)->test(Dashboard::class)->viewData('stats')['revenue'];
        $manager = (int) Livewire::actingAs($admin)->test(TransactionManager::class)->instance()->stats['revenue'];

        $this->assertSame($manager, $dashboard);
    }
}
