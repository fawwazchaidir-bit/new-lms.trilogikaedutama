<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\TransactionManager;
use App\Models\Enrollment;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Models\User;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /** Teks galat yang dilempar untuk order_id di $unreachable (tes kebocoran memakai teks unik). */
    private string $unreachableMessage = 'cURL error 28: Operation timed out';

    /** Penanda di isi jawaban gagal Midtrans (HTTP 5xx/429/...): tidak boleh sampai ke pesan admin. */
    private const FAIL_BODY_MARKER = 'RAHASIA-UNIK-3';

    /** Log yang ditangkap sepanjang tes (diperiksa di tearDown: kunci server/Authorization tidak boleh masuk log). */
    private ?\ArrayObject $allLogs = null;

    /** Potongan yang tidak boleh tampil di layar admin pada jalur sinkron mana pun. */
    private function forbiddenOnScreen(): array
    {
        return [self::SERVER_KEY, base64_encode(self::SERVER_KEY . ':'), 'api.sandbox.midtrans.com', 'api.midtrans.com', 'Authorization'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.midtrans.server_key' => self::SERVER_KEY, 'services.midtrans.is_production' => false]);

        // Penjaga umum: SETIAP render komponen admin di tes ini (jalur sukses, 404, tidak pasti, gagal; semua flash)
        // tidak boleh memuat kunci server, header Authorization, atau alamat API Midtrans.
        \Livewire\on('render', function () {
            return function ($html) {
                foreach ($this->forbiddenOnScreen() as $secret) {
                    $this->assertStringNotContainsString($secret, (string) $html, 'layar admin tidak boleh memuat: ' . $secret);
                }

                return $html;
            };
        });
        $this->allLogs = $this->captureLogs();
        Notification::fake();
        Http::fake(function (Request $request) {
            if (preg_match('#/v2/(.+)/status$#', $request->url(), $m)) {
                $orderId = urldecode($m[1]);

                if (in_array($orderId, $this->unreachable, true)) {
                    throw new ConnectionException($this->unreachableMessage);
                }

                if (isset($this->failOrder[$orderId])) {
                    return Http::response(['status_message' => 'gagal ' . self::FAIL_BODY_MARKER], $this->failOrder[$orderId]);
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

    protected function tearDown(): void
    {
        // try/finally: bila asersi gagal, parent::tearDown() (rollback transaksi RefreshDatabase) tetap harus jalan,
        // kalau tidak transaksi terbuka menahan kunci dan tes berikutnya menggantung.
        try {
            if ($this->allLogs !== null) {
                $text = $this->logsAsText($this->allLogs);
                $this->assertStringNotContainsString(self::SERVER_KEY, $text, 'kunci server tidak boleh masuk log (tes apa pun)');
                $this->assertStringNotContainsString(base64_encode(self::SERVER_KEY . ':'), $text, 'header Authorization tidak boleh masuk log (tes apa pun)');
            }
        } finally {
            parent::tearDown();
        }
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

    private function settlementOf(string $orderId, string $gross = '150000.00', string $status = 'settlement', string $fraud = 'accept'): array
    {
        return [
            'status_code' => '200', 'order_id' => $orderId, 'gross_amount' => $gross,
            'payment_type' => 'qris', 'transaction_status' => $status, 'fraud_status' => $fraud,
        ];
    }

    /**
     * Pesan flash yang tampil di halaman admin: jenis (success/error/info/warning) => teks. Dibaca dari HTML karena
     * Livewire mengosongkan flash sesi begitu komponen selesai dirender; jenisnya dibedakan oleh warna kotaknya.
     *
     * @return array<string, string>
     */
    private function shownFlashes(Testable $component): array
    {
        $kinds = ['emerald' => 'success', 'red' => 'error', 'blue' => 'info', 'amber' => 'warning'];
        $shown = [];

        preg_match_all(
            '#<div class="mb-4 p-4 bg-(emerald|red|blue|amber)-50 border border-\1-200 text-\1-700 rounded-xl text-sm flex items-center gap-2">(.*?)</div>#s',
            $component->html(),
            $found,
            PREG_SET_ORDER
        );
        foreach ($found as $box) {
            $text = html_entity_decode(strip_tags(preg_replace('#<svg.*?</svg>#s', '', $box[2])), ENT_QUOTES | ENT_HTML5);
            $shown[$kinds[$box[1]]] = trim((string) preg_replace('/\s+/', ' ', $text));
        }

        return $shown;
    }

    /** Tangkap semua log yang ditulis sesudah ini (level, pesan, konteks) tanpa mengganti Log facade. */
    private function captureLogs(): \ArrayObject
    {
        $logs = new \ArrayObject();
        Event::listen(MessageLogged::class, function (MessageLogged $event) use ($logs) {
            $logs[] = ['level' => $event->level, 'message' => (string) $event->message, 'context' => $event->context];
        });

        return $logs;
    }

    private function logsAsText(\ArrayObject $logs): string
    {
        return (string) json_encode($logs->getArrayCopy(), JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** CheckoutService asli, kecuali menerapkan status untuk $orderId melempar $error (galat DB/aplikasi saat menerapkan). */
    private function checkoutThatFailsFor(string $orderId, \Throwable $error): CheckoutService
    {
        return new class($orderId, $error) extends CheckoutService {
            public function __construct(private string $failOrderId, private \Throwable $error)
            {
                parent::__construct();
            }

            public function applyGatewayStatus(Transaction $transaction, array $gateway): string
            {
                if (($gateway['order_id'] ?? '') === $this->failOrderId) {
                    throw $this->error;
                }

                return parent::applyGatewayStatus($transaction, $gateway);
            }
        };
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

        // Yang tampil harus PERINGATAN perlu tinjauan, BUKAN pesan sukses "pembayaran masuk lewat kode lama" (itu hanya
        // untuk transaksi yang baru lunas karena kode lama; di sini uang masuk dua kali).
        $flashes = $this->shownFlashes($component);
        $this->assertSame(['warning'], array_keys($flashes), 'hanya peringatan, tanpa pesan sukses/info');
        $this->assertStringContainsString('PERLU TINJAUAN', $flashes['warning']);

        $component
            ->assertSee('PERLU TINJAUAN')
            ->assertSee("kode lama {$oldCode}: duplicate_payment")
            ->assertDontSee('pembayaran masuk lewat kode lama')
            ->assertDontSee('paid → paid')
            ->assertDontSee('di-sinkronisasi');
    }

    /** @return array<string, array{0: int}> */
    public static function notFoundReplies(): array
    {
        return ['HTTP 404' => [404], 'HTTP 200 + status_code 404 di isi' => [200]];
    }

    /**
     * Kontrol (perilaku lama): kode lama pun tak dikenal Midtrans = tak pernah dibayar, jadi aman diabaikan dan
     * transaksi pending tetap kedaluwarsa.
     */
    #[DataProvider('notFoundReplies')]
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
        return ['expire' => ['expire'], 'cancel' => ['cancel'], 'deny' => ['deny'], 'failure' => ['failure'], 'pending' => ['pending']];
    }

    /**
     * Kontrol (perilaku lama): kode lama yang dijawab Midtrans dengan status BUKAN lunas = terkonfirmasi tidak
     * dibayar, jadi tidak menahan kedaluwarsa dan tidak mengubah apa pun pada kode itu.
     */
    #[DataProvider('nonPaidOldCodeStatuses')]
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

    #[DataProvider('uncertainHttpFailures')]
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
            ->assertDontSee('pending → expired')
            ->assertDontSee(self::FAIL_BODY_MARKER);   // isi jawaban gagal Midtrans tidak ikut ditampilkan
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
            ->assertDontSee('pending → expired')
            ->assertDontSee('cURL error')            // teks galat jaringan tidak ditampilkan ke admin
            ->assertDontSee('Operation timed out');
    }

    /** @return array<string, array{0: array}> isi jawaban HTTP 200 yang tidak bisa dibaca sebagai status */
    public static function unreadableReplies(): array
    {
        return [
            'tanpa transaction_status' => [['status_code' => '200', 'status_message' => 'tanpa status transaksi ' . self::FAIL_BODY_MARKER]],
            'transaction_status bukan teks' => [['status_code' => '200', 'transaction_status' => ['settlement'], 'status_message' => self::FAIL_BODY_MARKER]],
        ];
    }

    #[DataProvider('unreadableReplies')]
    public function test_active_code_404_and_old_code_with_an_unreadable_reply_does_not_expire(array $reply): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        $this->orders[$oldCode] = $reply;
        $logs = $this->captureLogs();

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame('pending', $trx->fresh()->status);
        $this->assertTrue(
            collect($logs)->contains(fn ($log) => $log['level'] === 'warning' && ($log['context']['error'] ?? '') === 'jawaban tanpa transaction_status'),
            'jawaban yang tak terbaca ditolak secara eksplisit (bukan lewat galat konversi)'
        );

        $component
            ->assertSee('tidak bisa memastikan')
            ->assertDontSee(self::FAIL_BODY_MARKER);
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

    // ------------------------------------------------------------------ Alasan kegagalan tidak membocorkan teks galat

    /**
     * Teks galat (jaringan, SQL) hanya boleh ke LOG; pesan ke admin berisi alasan generik. Teks unik dilempar lewat
     * dua jalan: timeout jaringan (ConnectionException) dan galat saat menerapkan status (mis. SQL gagal).
     *
     * @return array<string, array{0: string, 1: bool}> jalan gagal, apakah kode aktif 404 (jalur expire) atau dijawab (jalur sukses)
     */
    public static function leakyFailures(): array
    {
        return [
            'timeout, kode aktif 404' => ['timeout', true],
            'timeout, kode aktif dijawab' => ['timeout', false],
            'galat penerapan, kode aktif 404' => ['apply', true],
            'galat penerapan, kode aktif dijawab' => ['apply', false],
        ];
    }

    #[DataProvider('leakyFailures')]
    public function test_the_reason_an_old_code_failed_never_shows_the_exception_text_to_the_admin_but_the_log_keeps_it(string $failure, bool $activeIs404): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        if (! $activeIs404) {
            $this->orders[$trx->code] = $this->settlementOf($trx->code, '135000.00', 'pending');
        }

        if ($failure === 'timeout') {
            $this->unreachable = [$oldCode];
            $this->unreachableMessage = "cURL error 28 RAHASIA-UNIK-1: Operation timed out after 15001 milliseconds for https://api.sandbox.midtrans.com/v2/{$oldCode}/status";
            $forbidden = ['RAHASIA-UNIK-1', 'cURL error', 'timed out', 'api.sandbox.midtrans.com', '/v2/'];
        } else {
            $this->orders[$oldCode] = $this->settlementOf($oldCode);   // lunas: penerapannya yang gagal
            $this->app->instance(CheckoutService::class, $this->checkoutThatFailsFor(
                $oldCode,
                new \RuntimeException('SQLSTATE[HY000]: SQL RAHASIA-UNIK-2 (Connection: mysql, SQL: update `transactions` set `status` = paid)')
            ));
            $forbidden = ['RAHASIA-UNIK-2', 'SQLSTATE', 'HY000', 'update `transactions`', 'Connection: mysql'];
        }

        $logs = $this->captureLogs();

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame('pending', $trx->fresh()->status, 'kode lama tak pasti: tidak ada perubahan');
        $this->assertNotEmpty($this->shownFlashes($component));
        $component->assertSee('tidak bisa memastikan')->assertSee($oldCode);

        $flashText = implode("\n", $this->shownFlashes($component));
        foreach ($forbidden as $fragment) {
            $component->assertDontSee($fragment);
            $this->assertStringNotContainsString($fragment, $flashText, "pesan admin membocorkan: {$fragment}");
        }

        // Log: diagnosis lengkap BOLEH ada, tetapi kegagalannya harus tercatat dan tidak ada kunci server/Authorization.
        $this->assertTrue(
            collect($logs)->contains(fn ($log) => $log['level'] === 'warning'
                && str_contains($log['message'], 'kode lama')
                && ($log['context']['old_code'] ?? null) === $oldCode),
            'kegagalan kode lama harus tercatat di log dengan kode lamanya'
        );
        $logText = $this->logsAsText($logs);
        $this->assertStringNotContainsString(self::SERVER_KEY, $logText, 'kunci server tidak boleh masuk log');
        $this->assertStringNotContainsString(base64_encode(self::SERVER_KEY . ':'), $logText, 'header Authorization tidak boleh masuk log');
        $this->assertStringNotContainsStringIgnoringCase('authorization', $logText);
    }

    // ------------------------------------------------------------------ Status kode lama selain lima status "tak dibayar" = tidak pasti

    /**
     * Hanya expire, cancel, deny, failure, dan pending yang berarti "kode itu tidak dibayar". Refund/chargeback berarti
     * uang PERNAH masuk; authorize dan capture dengan fraud challenge/deny masih bisa menjadi lunas; status tak dikenal
     * tidak boleh ditebak. Semuanya: transaksi TIDAK di-expire, admin diminta memeriksa dasbor Midtrans.
     *
     * @return array<string, array{0: string, 1: string}> status transaksi, status fraud
     */
    public static function oldCodeStatusesThatAreNotConfirmedUnpaid(): array
    {
        return [
            'refund' => ['refund', 'accept'],
            'partial_refund' => ['partial_refund', 'accept'],
            'chargeback' => ['chargeback', 'accept'],
            'partial_chargeback' => ['partial_chargeback', 'accept'],
            'authorize' => ['authorize', 'accept'],
            'capture dengan fraud challenge' => ['capture', 'challenge'],
            'capture dengan fraud deny' => ['capture', 'deny'],
            'status acak' => ['zzz_acak', 'accept'],
        ];
    }

    #[DataProvider('oldCodeStatusesThatAreNotConfirmedUnpaid')]
    public function test_active_code_404_and_old_code_in_a_status_that_is_not_confirmed_unpaid_is_not_expired(string $status, string $fraud): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        $this->orders[$oldCode] = $this->settlementOf($oldCode, '150000.00', $status, $fraud);

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $fresh = $trx->fresh();
        $this->assertSame('pending', $fresh->status, "status kode lama '{$status}' tidak boleh membuat transaksi expired");
        $this->assertNull($fresh->needs_review_at);
        $this->assertSame(0, Enrollment::where('user_id', $buyer->id)->count());
        $this->assertNull(TransactionCode::where('code', $oldCode)->value('settled_at'), 'tidak ditandai selesai: masih harus diperiksa');

        $flashes = $this->shownFlashes($component);
        $this->assertSame(['warning'], array_keys($flashes), 'peringatan, bukan sukses/info');
        $this->assertStringNotContainsString($status, $flashes['warning'], 'isi jawaban Midtrans tidak ditampilkan; pesannya generik');

        $component
            ->assertSee('tidak bisa memastikan')
            ->assertSee($oldCode)
            ->assertSee('dasbor Midtrans')
            ->assertDontSee('pending → expired')
            ->assertDontSee('Status diubah');
    }

    public function test_when_the_active_code_is_answered_an_old_code_in_an_unconfirmed_status_is_reported_without_changing_the_status(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        $this->orders[$trx->code] = $this->settlementOf($trx->code, '135000.00', 'pending');
        $this->orders[$oldCode] = $this->settlementOf($oldCode, '150000.00', 'chargeback');

        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame('pending', $trx->fresh()->status);
        $flashes = $this->shownFlashes($component);
        $this->assertSame(['warning'], array_keys($flashes));
        $this->assertStringNotContainsString('chargeback', $flashes['warning']);

        $component
            ->assertSee('tidak bisa memastikan')
            ->assertSee($oldCode)
            ->assertSee('dasbor Midtrans')
            ->assertDontSee('sudah sinkron');
    }

    // ------------------------------------------------------------------ Expire atomik: tidak menimpa perubahan yang masuk di sela

    /** Mulai mencatat UPDATE ke tabel transactions: sql (tanpa tanda kutip) dan bindings. */
    private function captureTransactionUpdates(): \ArrayObject
    {
        $updates = new \ArrayObject();
        DB::listen(function ($query) use ($updates) {
            $sql = str_replace(['`', '"'], '', $query->sql);
            if (preg_match('/^update transactions set /i', $sql)) {
                $updates[] = ['sql' => $sql, 'bindings' => $query->bindings];
            }
        });

        return $updates;
    }

    public function test_expiring_a_pending_transaction_is_one_conditional_update_on_status_and_review_flag(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);
        $updates = $this->captureTransactionUpdates();

        Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertSame('expired', $trx->fresh()->status);

        $expiring = array_values(array_filter($updates->getArrayCopy(), fn ($u) => in_array('expired', $u['bindings'], true)));
        $this->assertCount(1, $expiring, 'tepat satu UPDATE yang menulis expired');

        $this->assertSame(1, preg_match('/ where (.*)$/i', $expiring[0]['sql'], $m), 'UPDATE expire harus punya klausa WHERE');
        $this->assertMatchesRegularExpression('/\bstatus = \?/i', $m[1], 'syarat status ada di WHERE (bukan hanya di SET)');
        $this->assertMatchesRegularExpression('/\bneeds_review_at is null\b/i', $m[1], 'transaksi bertanda tinjauan tidak ikut di-expire');
        $this->assertContains('pending', $expiring[0]['bindings'], 'hanya baris yang masih pending');
        $this->assertMatchesRegularExpression('/\bcode = \?/i', $m[1], 'terikat ke kode aktif yang dibaca: kode yang berganti di sela tidak ikut di-expire');
        $this->assertContains($trx->fresh()->code, $expiring[0]['bindings'], 'kode aktif ikut sebagai binding');
    }

    /** @return array<string, array{0: string}> */
    public static function changesLandingBetweenReReadAndExpire(): array
    {
        return [
            'webhook melunasi' => ['paid'],
            'webhook menandai perlu tinjauan' => ['flagged'],
            'pembeli memasang promo lagi (kode aktif berganti)' => ['recoded'],
        ];
    }

    /**
     * Balapan: sesudah syncMidtrans membaca ulang transaksi (refresh) namun sebelum meng-expire, webhook lain mengubah
     * barisnya. Perubahan itu disuntikkan tepat setelah pembacaan ulang selesai (event `retrieved` milik refresh), jadi
     * model di memori masih "pending" sedangkan barisnya sudah lain. Expire tidak boleh menimpanya.
     */
    #[DataProvider('changesLandingBetweenReReadAndExpire')]
    public function test_a_change_that_lands_between_the_re_read_and_the_expire_is_not_overwritten(string $change): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        [$trx, $oldCode] = $this->promoSwapped($buyer);

        $armed = true;
        $id = (int) $trx->getKey();
        Transaction::retrieved(function (Transaction $loaded) use (&$armed, $id, $change) {
            if (! $armed || (int) $loaded->getKey() !== $id) {
                return;
            }

            $insideRefresh = collect(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 40))
                ->contains(fn ($frame) => ($frame['function'] ?? '') === 'refresh');
            if (! $insideRefresh) {
                return;
            }

            $armed = false;
            DB::table('transactions')->where('id', $id)->update(match ($change) {
                'paid' => ['status' => 'paid'],
                'flagged' => ['needs_review_at' => now(), 'needs_review_note' => 'Kode lama lunas dengan nominal berbeda'],
                'recoded' => ['code' => 'TRX-KODE-BARU-DI-SELA', 'amount' => 120000, 'discount_amount' => 30000],
            });
        });

        $logs = $this->captureLogs();
        $component = Livewire::actingAs($admin)->test(TransactionManager::class)->call('syncMidtrans', $trx->id);

        $this->assertFalse($armed, 'perubahan harus sudah disuntikkan tepat setelah pembacaan ulang');

        $fresh = $trx->fresh();
        if ($change === 'paid') {
            $this->assertSame('paid', $fresh->status, 'lunas dari webhook tidak boleh ditimpa expired');
        } elseif ($change === 'flagged') {
            $this->assertSame('pending', $fresh->status, 'bertanda tinjauan: tidak boleh di-expire');
            $this->assertNotNull($fresh->needs_review_at);
        } else {
            $this->assertSame('pending', $fresh->status, 'kode aktif berganti di sela sinkron: transaksi dengan kode barunya tidak boleh di-expire');
            $this->assertSame('TRX-KODE-BARU-DI-SELA', $fresh->code);
        }

        // Tidak mengaku expired; pesan netral meminta admin memuat ulang.
        $flashes = $this->shownFlashes($component);
        $this->assertSame(['info'], array_keys($flashes), 'pesan netral, bukan peringatan "kemungkinan expired"');
        // Pesan memuat status TERBARU dari database (bukan status basi di memori): tanpa pembacaan ulang pada cabang
        // 0-baris, admin membaca "sekarang: pending" padahal barisnya sudah lunas.
        $component
            ->assertSee('berubah saat disinkronkan')
            ->assertSee($change === 'paid' ? 'sekarang: paid' : 'sekarang: pending')
            ->assertSee('Muat ulang halaman')
            ->assertDontSee('→ expired')
            ->assertDontSee('Status diubah');

        if ($change === 'recoded') {
            $component->assertSee('TRX-KODE-BARU-DI-SELA');
        }

        $this->assertStringContainsString(
            $change === 'paid' ? 'Local status: paid' : 'Local status: pending',
            $this->logsAsText($logs),
            'log memuat status terbaru, bukan status basi'
        );
    }
}
