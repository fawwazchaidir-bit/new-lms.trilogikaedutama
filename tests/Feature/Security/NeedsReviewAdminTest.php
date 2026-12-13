<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\TransactionManager;
use App\Models\Enrollment;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Paket D (D3): transaksi bertanda "perlu tinjauan" (needs_review_at) tetap terlihat di panel admin, tidak bisa
 * terbuang oleh pembersihan otomatis atau penghapusan tak sengaja, dan pemilik punya jalan keluar yang jelas.
 */
class NeedsReviewAdminTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const SERVER_KEY = 'SB-Mid-server-test';

    /** Jawaban API status Midtrans palsu (null = order tidak ada -> 404). */
    private ?array $midtrans = null;

    /** Jawaban khusus per order_id (menang atas $midtrans). */
    private array $orders = [];

    /** Cara Midtrans menjawab order tak dikenal: HTTP 404, atau HTTP 200 dengan status_code 404 di isi. */
    private int $notFoundHttp = 404;

    /** Bila diisi, semua panggilan status dijawab dengan kode HTTP ini (mis. 401 kunci salah, 500). */
    private ?int $failHttp = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.midtrans.server_key' => self::SERVER_KEY, 'services.midtrans.is_production' => false]);
        Notification::fake();
        Http::fake(function (Request $request) {
            if (preg_match('#/v2/(.+)/status$#', $request->url(), $m) && isset($this->orders[urldecode($m[1])])) {
                return Http::response($this->orders[urldecode($m[1])], 200);
            }

            if ($this->failHttp !== null) {
                return Http::response(['status_message' => 'ditolak'], $this->failHttp);
            }

            return $this->midtrans === null
                ? Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], $this->notFoundHttp)
                : Http::response($this->midtrans, 200);
        });
    }

    private function trx(User $buyer, array $attributes = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $buyer->id,
            'course_id' => $this->makeCourse(null, ['price' => 150000])->id,
            'code' => Transaction::generateCode('TRX'),
            'original_amount' => 150000,
            'amount' => 150000,
            'discount_amount' => 0,
            'status' => 'pending',
            'snap_token' => 'tok',
        ], $attributes));
    }

    private function flagged(User $buyer, string $note = 'Kode lama TRX-LAMA lunas Rp 100.000'): Transaction
    {
        return $this->trx($buyer, ['needs_review_at' => now(), 'needs_review_note' => $note]);
    }

    // ------------------------------------------------------------------ Tampilan admin

    public function test_flagged_transactions_show_a_badge_a_counter_and_a_filter(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $flagged = $this->flagged($buyer);
        $normal = $this->trx($buyer);

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)
            ->assertSee('Perlu tinjauan')
            ->assertSee($flagged->code)
            ->assertSee($normal->code);

        $this->assertSame(1, $component->viewData('stats')['needs_review']);

        $component->set('statusFilter', 'needs_review')
            ->assertSee($flagged->code)
            ->assertDontSee($normal->code);
    }

    public function test_detail_shows_the_note_and_the_code_history(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $trx = $this->flagged($buyer, 'Kode lama TRX-LAMA-XYZ lunas Rp 100.000');
        $oldCode = $trx->code;
        $trx->update(['code' => Transaction::generateCode('TRX'), 'amount' => 135000]);

        Livewire::actingAs($admin)->test(TransactionManager::class)
            ->call('viewDetail', $trx->id)
            ->assertSee('TRX-LAMA-XYZ')
            ->assertSee('Riwayat kode')
            ->assertSee($oldCode)
            ->assertSee($trx->code)
            ->assertSee('aktif');
    }

    public function test_review_can_be_marked_done_by_admin_only_and_keeps_the_note(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $trx = $this->flagged($buyer);

        Livewire::actingAs($buyer)->test(TransactionManager::class)->assertForbidden();

        Livewire::actingAs($admin)->test(TransactionManager::class)->call('resolveReview', $trx->id);

        $fresh = $trx->fresh();
        $this->assertNull($fresh->needs_review_at);
        $this->assertStringContainsString('Kode lama TRX-LAMA', (string) $fresh->needs_review_note);
        $this->assertStringContainsString('Selesai ditinjau oleh admin #'.$admin->id, (string) $fresh->needs_review_note);
    }

    // ------------------------------------------------------------------ Pembersihan tidak boleh membuangnya

    public function test_admin_cannot_delete_a_flagged_transaction_until_it_is_resolved(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $trx = $this->flagged($buyer);

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('deleteTransaction', $trx->id);

        $this->assertDatabaseHas('transactions', ['id' => $trx->id]);
        $this->assertSame(1, TransactionCode::where('transaction_id', $trx->id)->count());

        $component->call('resolveReview', $trx->id)->call('deleteTransaction', $trx->id);
        $this->assertDatabaseMissing('transactions', ['id' => $trx->id]);
    }

    public function test_midtrans_404_during_admin_sync_expires_a_normal_pending_but_not_a_flagged_one(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $flagged = $this->flagged($buyer);
        $normal = $this->trx($buyer);
        $this->midtrans = null;

        $component = Livewire::actingAs($admin)->test(TransactionManager::class);
        $component->call('syncMidtrans', $normal->id);
        $component->call('syncMidtrans', $flagged->id);

        $this->assertSame('expired', $normal->fresh()->status, 'perilaku lama untuk transaksi biasa tetap');
        $this->assertSame('pending', $flagged->fresh()->status, 'transaksi bertanda tidak di-expire otomatis');
        $this->assertNotNull($flagged->fresh()->needs_review_at);
    }

    public function test_admin_sync_still_pays_a_transaction_when_midtrans_reports_settlement(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeUser('student');
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer);
        $this->midtrans = [
            'status_code' => '200', 'order_id' => $trx->code, 'gross_amount' => '150000.00',
            'payment_type' => 'qris', 'transaction_status' => 'settlement', 'fraud_status' => 'accept',
        ];

        Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count());
    }

    public function test_admin_sync_also_pulls_an_old_code_that_was_paid_without_a_webhook(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer);
        $oldCode = $trx->code;
        $trx->update(['code' => Transaction::generateCode('TRX'), 'amount' => 135000, 'discount_amount' => 15000]);
        // Token aktif belum dibayar (404), tetapi token lama sudah lunas di Midtrans dan webhook-nya tidak pernah sampai.
        $this->midtrans = null;
        $this->orders[$oldCode] = [
            'status_code' => '200', 'order_id' => $oldCode, 'gross_amount' => '150000.00',
            'payment_type' => 'qris', 'transaction_status' => 'settlement', 'fraud_status' => 'accept',
        ];
        $active = [
            'status_code' => '200', 'order_id' => $trx->code, 'gross_amount' => '135000.00',
            'payment_type' => 'qris', 'transaction_status' => 'pending', 'fraud_status' => 'accept',
        ];
        $this->orders[$trx->code] = $active;

        Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame(150000, (int) $fresh->amount, 'dilunasi dengan nominal kode lama yang dibayar');
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count());
        $this->assertSame('applied', TransactionCode::where('code', $oldCode)->value('settled_outcome'));
    }

    public function test_admin_can_still_grant_access_manually_on_a_flagged_transaction(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $trx = $this->flagged($buyer);

        Livewire::actingAs($admin)->test(TransactionManager::class)
            ->call('openStatusModal', $trx->id)
            ->set('newStatus', 'paid')
            ->set('statusNote', 'Bukti transfer dicek manual')
            ->call('updateStatus');

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertNotNull($fresh->needs_review_at, 'tanda baru hilang setelah admin menandainya selesai ditinjau');
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count());
    }

    // ------------------------------------------------------------------ Halaman pembayaran pembeli

    public function test_buyer_sees_a_review_notice_instead_of_the_pay_button_when_flagged(): void
    {
        $buyer = $this->makeUser('student');
        $flagged = $this->flagged($buyer);
        $normal = $this->trx($buyer);

        $this->actingAs($buyer)->get(route('payment.show', $flagged->code))
            ->assertOk()
            ->assertSee('sedang ditinjau')
            ->assertDontSee('id="pay-button"', false);

        $this->actingAs($buyer)->get(route('payment.show', $normal->code))
            ->assertOk()
            ->assertSee('id="pay-button"', false)
            ->assertDontSee('sedang ditinjau');
    }

    public function test_flagged_transaction_cannot_get_a_new_snap_token_nor_be_settled_from_the_success_page(): void
    {
        $buyer = $this->makeUser('student');
        $flagged = $this->flagged($buyer);
        $free = $this->trx($buyer, ['amount' => 0, 'discount_amount' => 150000, 'snap_token' => null, 'needs_review_at' => now(), 'needs_review_note' => 'uji']);

        // Token baru: ditolak sebelum menghubungi Snap (tidak ada panggilan jaringan).
        Livewire::actingAs($buyer)->test(\App\Livewire\Payment\Show::class, ['transaction' => $flagged])
            ->call('regenerateToken')
            ->assertDispatched('token-regeneration-failed', message: 'Pembayaran Anda sedang ditinjau. Mohon jangan membayar ulang; hubungi admin bila perlu.');
        $this->assertSame('tok', $flagged->fresh()->snap_token);

        // Transaksi gratis yang bertanda tidak dilunasi otomatis oleh halaman sukses.
        $this->actingAs($buyer)->get(route('checkout.success', $free->code))->assertRedirect(route('dashboard'));
        $this->assertSame('pending', $free->fresh()->status);
        $this->assertSame(0, Enrollment::count());
    }

    public function test_the_review_note_is_never_shown_to_the_buyer(): void
    {
        $buyer = $this->makeUser('student');
        $flagged = $this->flagged($buyer, 'Kode lama TRX-LAMA-RAHASIA lunas Rp 100.000');

        $this->actingAs($buyer)->get(route('payment.show', $flagged->code))
            ->assertOk()
            ->assertDontSee('TRX-LAMA-RAHASIA');
    }

    // ------------------------------------------------------------------ Pencarian memakai buku kode

    public function test_search_finds_a_transaction_by_a_code_it_used_before_the_promo_changed_it(): void
    {
        // Order ID dari dasbor Midtrans yang dicari pemilik bisa jadi kode LAMA: harus ketemu, bukan "tidak dikenal".
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, ['code' => 'TRX-KODE-LAMA-ABC123']);
        $trx->update(['code' => 'TRX-KODE-AKTIF-XYZ789', 'amount' => 135000]);
        $other = $this->trx($buyer, ['code' => 'TRX-BUKAN-INI-000111']);

        Livewire::actingAs($admin)->test(TransactionManager::class)
            ->set('search', 'TRX-KODE-LAMA-ABC123')
            ->assertSee('TRX-KODE-AKTIF-XYZ789')
            ->assertDontSee($other->code)
            ->set('search', 'LAMA-ABC')                         // sebagian kode
            ->assertSee('TRX-KODE-AKTIF-XYZ789')
            ->assertDontSee($other->code)
            ->set('search', 'TRX-KODE-AKTIF-XYZ789')            // kode aktif tetap ketemu
            ->assertSee('TRX-KODE-AKTIF-XYZ789')
            ->set('search', 'TRX-TIDAK-ADA-DI-MANA-MANA')
            ->assertDontSee('TRX-KODE-AKTIF-XYZ789')
            ->assertDontSee($other->code);
    }

    // ------------------------------------------------------------------ Sinkron admin: cara Midtrans menjawab

    public function test_http_200_with_status_code_404_in_the_body_also_expires_a_pending_but_not_a_flagged_transaction(): void
    {
        $this->notFoundHttp = 200;
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $flagged = $this->flagged($buyer);
        $normal = $this->trx($buyer);
        $this->midtrans = null;

        $component = Livewire::actingAs($admin)->test(TransactionManager::class);
        $component->call('syncMidtrans', $normal->id);
        $component->call('syncMidtrans', $flagged->id);

        $this->assertSame('expired', $normal->fresh()->status, 'varian HTTP 200 + status_code 404 di isi = order tidak ada');
        $this->assertSame('pending', $flagged->fresh()->status);
    }

    public function test_a_failure_reply_from_midtrans_is_reported_as_an_error_not_as_in_sync(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer);
        $this->failHttp = 401;   // kunci server salah

        Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id)
            ->assertSee('Gagal sinkronisasi Midtrans: HTTP 401')
            ->assertDontSee('sudah sinkron');   // tidak boleh dilaporkan seolah-olah sinkron

        $this->assertSame('pending', $trx->fresh()->status);
    }
}
