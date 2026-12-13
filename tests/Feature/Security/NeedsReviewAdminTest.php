<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\TransactionManager;
use App\Models\Enrollment;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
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

    /** order_id yang tidak terjangkau (timeout/jaringan putus): panggilannya melempar ConnectionException. */
    private array $unreachable = [];

    /** order_id => kode HTTP kegagalan khusus untuk order itu saja (mis. 500, 429); order lain tidak terpengaruh. */
    private array $failOrder = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.midtrans.server_key' => self::SERVER_KEY, 'services.midtrans.is_production' => false]);
        Notification::fake();
        Http::fake(function (Request $request) {
            if (preg_match('#/v2/(.+)/status$#', $request->url(), $m)) {
                $orderId = urldecode($m[1]);

                if (in_array($orderId, $this->unreachable, true)) {
                    throw new ConnectionException('cURL error 28: Operation timed out');
                }

                if (isset($this->failOrder[$orderId])) {
                    return Http::response(['status_message' => 'gagal'], $this->failOrder[$orderId]);
                }

                if (isset($this->orders[$orderId])) {
                    return Http::response($this->orders[$orderId], 200);
                }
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

    // ------------------------------------------------------------------ Sinkron admin: kode aktif 404, kode lama diperiksa lebih dulu

    /**
     * Transaksi yang kodenya diganti promo (kode lama 150.000, kode aktif 135.000). Kode aktif BELUM punya order di
     * Midtrans (404), keadaan umum sesudah pembeli memasang promo, padahal token lama masih bisa dibayar.
     *
     * @return array{0: Transaction, 1: string} transaksi dan kode lamanya
     */
    private function promoSwapped(User $buyer, array $attributes = []): array
    {
        $trx = $this->trx($buyer, $attributes);
        $oldCode = $trx->code;
        $trx->update(['code' => Transaction::generateCode('TRX'), 'amount' => 135000, 'discount_amount' => 15000]);
        $this->midtrans = null;

        return [$trx, $oldCode];
    }

    private function settlementOf(string $orderId, string $gross = '150000.00', string $status = 'settlement'): array
    {
        return [
            'status_code' => '200', 'order_id' => $orderId, 'gross_amount' => $gross,
            'payment_type' => 'qris', 'transaction_status' => $status, 'fraud_status' => 'accept',
        ];
    }

    /** Berapa kali API status Midtrans ditanya untuk order_id ini. */
    private function statusRequestsFor(string $orderId): int
    {
        return Http::recorded()->filter(fn ($pair) => str_ends_with($pair[0]->url(), "/v2/{$orderId}/status"))->count();
    }

    public function test_active_code_404_but_old_code_settled_with_the_same_amount_pays_the_transaction_instead_of_expiring_it(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        $this->orders[$oldCode] = $this->settlementOf($oldCode);

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status, 'dibayar lewat kode lama, BUKAN expired');
        $this->assertSame(150000, (int) $fresh->amount, 'dilunasi dengan nominal kode lama yang sungguh dibayar');
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count());
        $this->assertSame('applied', TransactionCode::where('code', $oldCode)->value('settled_outcome'));
        $this->assertNull($fresh->needs_review_at);

        $component
            ->assertSee("kode lama {$oldCode}: paid")
            ->assertSee('pending → paid')
            ->assertDontSee('Status diubah: pending → expired');
    }

    public function test_the_old_code_payment_found_by_a_404_sync_grants_access_only_once_when_synced_again(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        $this->orders[$oldCode] = $this->settlementOf($oldCode);

        $component = Livewire::actingAs($admin)->test(TransactionManager::class);
        $component->call('syncMidtrans', $trx->id);
        $component->call('syncMidtrans', $trx->id);
        $component->call('syncMidtrans', $trx->id);

        $this->assertSame('paid', $trx->fresh()->status, 'sinkron berulang tidak menurunkan transaksi lunas');
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count());
        $this->assertSame(1, TransactionCode::where('transaction_id', $trx->id)->where('settled_outcome', 'applied')->count());
        $this->assertSame(1, $this->statusRequestsFor($oldCode), 'kode lama yang sudah diproses tidak ditanyakan lagi');
    }

    public function test_active_code_404_and_old_code_settled_with_a_different_amount_flags_review_and_does_not_expire(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        $this->orders[$oldCode] = $this->settlementOf($oldCode, '100000.00');   // kode itu terbit dengan 150.000

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $fresh = $trx->fresh();
        $this->assertSame('pending', $fresh->status, 'bertanda perlu tinjauan, bukan expired');
        $this->assertNotNull($fresh->needs_review_at);
        $this->assertStringContainsString($oldCode, (string) $fresh->needs_review_note);
        $this->assertSame(0, Enrollment::where('user_id', $buyer->id)->count(), 'nominal beda: tanpa akses');
        $this->assertSame('mismatch', TransactionCode::where('code', $oldCode)->value('settled_outcome'));

        $component
            ->assertSee('PERLU TINJAUAN')
            ->assertSee("kode lama {$oldCode}: needs_review")
            ->assertDontSee('Status diubah: pending → expired');
    }

    public function test_active_code_404_and_a_second_payment_through_an_old_code_on_a_paid_transaction_is_flagged_not_expired(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        // Admin sudah melunasinya secara manual (jalur resmi), lalu kode lama ternyata juga dibayar: uang masuk dua kali.
        Livewire::actingAs($admin)->test(TransactionManager::class)
            ->call('openStatusModal', $trx->id)->set('newStatus', 'paid')->set('statusNote', 'Transfer dicek')->call('updateStatus');
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count());
        $this->orders[$oldCode] = $this->settlementOf($oldCode);

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertNotNull($fresh->needs_review_at, 'pembayaran ganda ditandai untuk ditinjau pemilik');
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count(), 'tanpa akses ganda');

        $component
            ->assertSee("kode lama {$oldCode}: duplicate_payment");
    }

    /** @return array<string, array{0: int}> */
    public static function notFoundReplies(): array
    {
        return ['HTTP 404' => [404], 'HTTP 200 + status_code 404 di isi' => [200]];
    }

    /**
     * Kontrol (perilaku lama): kode lama pun tak dikenal Midtrans = tak pernah dibayar, jadi aman diabaikan dan
     * transaksi pending tetap kedaluwarsa.
     *
     * @dataProvider notFoundReplies
     */
    public function test_active_code_404_and_old_code_404_still_expires_the_pending_transaction(int $notFoundHttp): void
    {
        $this->notFoundHttp = $notFoundHttp;
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $fresh = $trx->fresh();
        $this->assertSame('expired', $fresh->status);
        $this->assertNull($fresh->needs_review_at);
        $this->assertSame(0, Enrollment::where('user_id', $buyer->id)->count());
        $this->assertSame(1, $this->statusRequestsFor($oldCode), 'kode lama ditanyakan dulu sebelum memutuskan');

        $component
            ->assertSee('pending → expired');
    }

    /** @return array<string, array{0: string}> */
    public static function nonPaidOldCodeStatuses(): array
    {
        return ['expire' => ['expire'], 'cancel' => ['cancel'], 'deny' => ['deny'], 'pending' => ['pending']];
    }

    /**
     * Kontrol (perilaku lama): kode lama yang dijawab Midtrans dengan status BUKAN lunas = terkonfirmasi tidak
     * dibayar, jadi tidak menahan kedaluwarsa dan tidak mengubah apa pun pada kode itu.
     *
     * @dataProvider nonPaidOldCodeStatuses
     */
    public function test_active_code_404_and_old_code_confirmed_not_paid_still_expires_the_pending_transaction(string $status): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        $this->orders[$oldCode] = $this->settlementOf($oldCode, '150000.00', $status);

        Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame('expired', $trx->fresh()->status);
        $this->assertSame(0, Enrollment::where('user_id', $buyer->id)->count());
        $this->assertNull(TransactionCode::where('code', $oldCode)->value('settled_at'));
    }

    /** @return array<string, array{0: int}> */
    public static function uncertainHttpFailures(): array
    {
        return ['HTTP 500' => [500], 'HTTP 503' => [503], 'HTTP 429 (dibatasi)' => [429], 'HTTP 401 (kunci salah)' => [401], 'HTTP 403' => [403]];
    }

    /** @dataProvider uncertainHttpFailures */
    public function test_active_code_404_and_old_code_that_cannot_be_confirmed_does_not_expire_and_asks_to_retry(int $http): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        $this->failOrder[$oldCode] = $http;   // hanya kode lama yang gagal; kode aktif tetap 404 yang sah

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $fresh = $trx->fresh();
        $this->assertSame('pending', $fresh->status, 'status tidak berubah bila kode lama tak bisa dipastikan');
        $this->assertNull($fresh->needs_review_at);
        $this->assertSame(0, Enrollment::where('user_id', $buyer->id)->count());
        $this->assertNull(TransactionCode::where('code', $oldCode)->value('settled_at'), 'belum diproses: boleh dicoba lagi');

        $component
            ->assertSee('tidak bisa memastikan')
            ->assertSee($oldCode)
            ->assertSee('coba')
            ->assertDontSee('pending → expired');
    }

    public function test_active_code_404_and_old_code_that_times_out_does_not_expire_and_asks_to_retry(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        $this->unreachable = [$oldCode];

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame('pending', $trx->fresh()->status);

        $component
            ->assertSee('tidak bisa memastikan')
            ->assertSee('coba')
            ->assertDontSee('pending → expired');
    }

    public function test_active_code_404_and_old_code_with_an_unreadable_reply_does_not_expire(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        $this->orders[$oldCode] = ['status_code' => '200', 'status_message' => 'tanpa status transaksi'];

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame('pending', $trx->fresh()->status);

        $component
            ->assertSee('tidak bisa memastikan');
    }

    public function test_an_uncertain_old_code_holds_the_expiry_even_when_another_old_code_is_a_confirmed_404(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $firstOld] = $this->promoSwapped($buyer);
        $secondOld = $trx->code;
        $trx->update(['code' => Transaction::generateCode('TRX'), 'amount' => 120000, 'discount_amount' => 30000]);
        $this->unreachable = [$secondOld];   // kode lama pertama: 404 sah; kode lama kedua: timeout

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame('pending', $trx->fresh()->status, 'satu kode lama yang tak pasti cukup untuk menahan kedaluwarsa');
        $this->assertSame(1, $this->statusRequestsFor($firstOld), 'kode lama yang 404 tetap ditanyakan');

        $component
            ->assertSee('tidak bisa memastikan')
            ->assertSee($secondOld);
    }

    public function test_once_every_old_code_is_confirmed_a_retry_after_an_uncertain_sync_expires_as_before(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        $this->unreachable = [$oldCode];

        $component = Livewire::actingAs($admin)->test(TransactionManager::class);
        $component->call('syncMidtrans', $trx->id);
        $this->assertSame('pending', $trx->fresh()->status);

        $this->unreachable = [];   // Midtrans pulih: kode lama dijawab 404 sah
        $component->call('syncMidtrans', $trx->id);
        $this->assertSame('expired', $trx->fresh()->status);
    }

    public function test_a_paid_old_code_wins_over_an_uncertain_one_and_the_uncertainty_is_still_reported(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $firstOld] = $this->promoSwapped($buyer);
        $secondOld = $trx->code;
        $trx->update(['code' => Transaction::generateCode('TRX'), 'amount' => 120000, 'discount_amount' => 30000]);
        $this->orders[$firstOld] = $this->settlementOf($firstOld);
        $this->unreachable = [$secondOld];

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count());

        $component
            ->assertSee("kode lama {$firstOld}: paid")
            ->assertSee('tidak bisa memastikan')
            ->assertSee($secondOld);
    }

    public function test_active_code_404_with_an_old_code_that_was_already_processed_does_not_ask_midtrans_again(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        // Kode lama sudah diproses (mis. nominal beda, lalu admin menandainya selesai ditinjau): tidak ditanya lagi.
        TransactionCode::where('code', $oldCode)->update(['settled_at' => now(), 'settled_outcome' => TransactionCode::OUTCOME_MISMATCH]);
        $this->orders[$oldCode] = $this->settlementOf($oldCode);

        Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame(0, $this->statusRequestsFor($oldCode), 'kode lama yang sudah diproses tidak dipanggil ulang');
        $this->assertSame('expired', $trx->fresh()->status, 'perilaku lama: tidak ada kode lama yang belum diproses');
        $this->assertSame(0, Enrollment::where('user_id', $buyer->id)->count());
    }

    public function test_active_code_404_on_a_flagged_transaction_with_nothing_left_to_check_is_not_expired(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        TransactionCode::where('code', $oldCode)->update(['settled_at' => now(), 'settled_outcome' => TransactionCode::OUTCOME_MISMATCH]);
        $trx->markNeedsReview("Kode lama {$oldCode} lunas Rp 100.000");

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $fresh = $trx->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertNotNull($fresh->needs_review_at);
        $this->assertSame(0, $this->statusRequestsFor($oldCode));

        $component
            ->assertSee('PERLU TINJAUAN')
            ->assertDontSee('pending → expired');
    }

    public function test_active_code_404_on_a_flagged_transaction_is_not_expired_even_when_its_other_old_code_is_a_confirmed_404(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        $trx->markNeedsReview('Ditandai untuk uji');

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame('pending', $trx->fresh()->status);
        $this->assertNotNull($trx->fresh()->needs_review_at);

        $component
            ->assertSee('PERLU TINJAUAN');
    }

    public function test_when_the_active_code_is_answered_each_old_code_is_asked_exactly_once(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        $this->orders[$trx->code] = $this->settlementOf($trx->code, '135000.00', 'pending');
        $this->orders[$oldCode] = $this->settlementOf($oldCode, '150000.00', 'pending');

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame(1, $this->statusRequestsFor($trx->code));
        $this->assertSame(1, $this->statusRequestsFor($oldCode), 'jalur sukses tidak menggandakan panggilan kode lama');
        $this->assertSame('pending', $trx->fresh()->status);

        $component
            ->assertSee('sudah sinkron');
    }

    public function test_when_the_active_code_is_answered_an_uncertain_old_code_is_reported_without_changing_the_status(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        $this->orders[$trx->code] = $this->settlementOf($trx->code, '135000.00', 'pending');
        $this->unreachable = [$oldCode];

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame('pending', $trx->fresh()->status);

        $component
            ->assertSee('tidak bisa memastikan')
            ->assertSee($oldCode)
            ->assertDontSee('sudah sinkron');
    }
}
