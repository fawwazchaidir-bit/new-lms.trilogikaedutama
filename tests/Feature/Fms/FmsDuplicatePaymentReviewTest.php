<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Fms\Concerns\SimulatesMidtransPayments;
use Tests\TestCase;

/**
 * L-1 (A1-b): pembayaran ganda lewat dua kode.
 *  - Setelah penjualan TERKIRIM: tepat satu entri tinjauan (kind 'review', tidak pernah dikirim) berisi kode yang dibayar dan
 *    nominalnya, TANPA baris sale kedua, dan baris yang sudah terkirim tidak diubah.
 *  - Sebelum terkirim: baris sale yang menunggu dipindah ke perlu_ditinjau (DUPLICATE_PAYMENT); tidak ada entri tambahan.
 */
class FmsDuplicatePaymentReviewTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesMidtransPayments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFmsPayments();
    }

    /** @return array{0: User, 1: Transaction, 2: string, 3: string} pembeli, transaksi, kode lama (Rp 150.000), kode aktif berpromo (Rp 135.000) */
    private function twoCodes(): array
    {
        $buyer = $this->makeUser('student');
        $this->fmsPromo();
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $oldCode = $trx->code;
        $newCode = $this->applyPromoTo($buyer, $oldCode);

        return [$buyer, $trx, $oldCode, $newCode];
    }

    private function markSent(Transaction $trx): void
    {
        FmsOutbox::where('transaction_id', $trx->id)->where('kind', 'sale')
            ->update(['status' => FmsOutbox::STATUS_SENT, 'sent_at' => now(), 'receipt_number' => 'LMS-2027-000001', 'attempts' => 1, 'next_attempt_at' => null]);
    }

    public function test_pembayaran_kedua_lewat_kode_lama_setelah_terkirim_membuat_satu_entri_tinjauan_tanpa_baris_sale_kedua(): void
    {
        [$buyer, $trx, $oldCode, $newCode] = $this->twoCodes();

        $this->pay($newCode, '135000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->assertQueuedOncePerTarget($trx);
        $this->markSent($trx);
        $sentBefore = $this->saleRows($trx)->map(fn (FmsOutbox $r) => [$r->id, $r->status, $r->receipt_number, $r->payload_sha256, $r->order_id])->all();

        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        // Penjualan yang sudah terkirim TIDAK ditarik atau diubah, dan tidak ada baris sale kedua.
        $sales = $this->saleRows($trx);
        $this->assertCount(2, $sales);
        $this->assertSame($sentBefore, $sales->map(fn (FmsOutbox $r) => [$r->id, $r->status, $r->receipt_number, $r->payload_sha256, $r->order_id])->all());
        $this->assertSame(FmsOutbox::STATUS_SENT, $sales->first()->status);
        $this->assertSame($newCode, $sales->first()->order_id, 'penjualan = kode yang dibayar lebih dulu');

        // Tepat satu entri tinjauan untuk uang yang masuk dua kali.
        $reviews = $this->reviewRows($trx);
        $this->assertCount(1, $reviews);
        $entry = $reviews->first();
        $this->assertSame(FmsOutbox::KIND_REVIEW, $entry->kind);
        $this->assertSame(FmsOutbox::TARGET_REVIEW, $entry->target, 'tidak dikirim ke target mana pun');
        $this->assertSame('dup:'.$oldCode, $entry->dedupe_key);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $entry->status);
        $this->assertSame(FmsOutbox::REASON_DUPLICATE_PAYMENT, $entry->alasan_kode);
        $this->assertSame($oldCode, $entry->order_id, 'kode yang dibayar (kedua)');
        $this->assertSame(150000, (int) $entry->gross_amount, 'nominal yang ditagih untuk kode itu');
        $this->assertNull($entry->payload_json);
        $this->assertNull($entry->payload_sha256);
        $this->assertNull($entry->next_attempt_at, 'tidak pernah dijadwalkan untuk dikirim');
        $this->assertSame(0, (int) $entry->attempts);
        $this->assertStringContainsString($oldCode, (string) $entry->alasan_catatan);
        $this->assertStringContainsString('150.000', (string) $entry->alasan_catatan);
        $this->assertStringNotContainsString($buyer->email, (string) $entry->alasan_catatan);
        $this->assertStringNotContainsString($buyer->name, (string) $entry->alasan_catatan);

        $this->assertNotNull($trx->fresh()->needs_review_at, 'D3 tetap menandai transaksinya');
        $this->assertSame(3, FmsOutbox::count());
    }

    public function test_webhook_pembayaran_ganda_yang_diulang_tidak_menggandakan_entri(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        $this->markSent($trx);
        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        foreach (range(1, 3) as $i) {
            $this->webhookFor($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);
            $this->webhookFor($newCode, '135000.00')->assertOk();
        }

        $this->assertCount(1, $this->reviewRows($trx));
        $this->assertCount(2, $this->saleRows($trx));
    }

    public function test_duplikat_sebelum_terkirim_memindahkan_baris_menunggu_ke_perlu_ditinjau_tanpa_entri_tambahan(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();

        $this->pay($newCode, '135000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->assertQueuedOncePerTarget($trx);

        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        $sales = $this->saleRows($trx);
        $this->assertCount(2, $sales);
        foreach ($sales as $row) {
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
            $this->assertSame(FmsOutbox::REASON_DUPLICATE_PAYMENT, $row->alasan_kode);
            $this->assertNull($row->next_attempt_at, 'tidak akan dikirim');
            $this->assertNull($row->locked_until);
            $this->assertStringContainsString($oldCode, (string) $row->alasan_catatan);
            $this->assertNotNull($row->payload_json, 'payload beku tetap ada supaya admin melihat apa yang akan dikirim');
        }
        $this->assertCount(0, $this->reviewRows($trx), 'belum ada yang terkirim: cukup memindahkan barisnya');
    }

    public function test_duplikat_saat_satu_target_terkirim_dan_yang_lain_menunggu(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        FmsOutbox::where('transaction_id', $trx->id)->where('target', 'staging')
            ->update(['status' => FmsOutbox::STATUS_SENT, 'sent_at' => now(), 'receipt_number' => 'LMS-2027-000009', 'attempts' => 1, 'next_attempt_at' => null]);

        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        $sales = $this->saleRows($trx)->keyBy('target');
        $this->assertSame(FmsOutbox::STATUS_SENT, $sales['staging']->status, 'yang terkirim tidak ditarik');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $sales['produksi']->status);
        $this->assertSame(FmsOutbox::REASON_DUPLICATE_PAYMENT, $sales['produksi']->alasan_kode);
        $this->assertCount(1, $this->reviewRows($trx), 'satu entri tinjauan walau ada dua target');
    }

    public function test_kode_aktif_dibayar_sesudah_kode_lama_menulis_entri_dengan_nominal_kode_aktif(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();

        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->markSent($trx);
        $this->assertSame($oldCode, $this->saleRows($trx)->first()->order_id);

        $this->pay($newCode, '135000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        $reviews = $this->reviewRows($trx);
        $this->assertCount(1, $reviews);
        $this->assertSame('dup:'.$newCode, $reviews->first()->dedupe_key);
        $this->assertSame($newCode, $reviews->first()->order_id);
        $this->assertSame(135000, (int) $reviews->first()->gross_amount);
        $this->assertStringContainsString($oldCode, (string) $reviews->first()->alasan_catatan, 'catatan menyebut kode yang melunasi lebih dulu');
        $this->assertCount(2, $this->saleRows($trx));
    }

    public function test_nominal_kode_lama_yang_tidak_cocok_setelah_terkirim_menulis_entri_needs_review_dengan_salinan_catatan(): void
    {
        [$buyer, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        $this->markSent($trx);

        // Kode lama lunas dengan nominal yang BEDA dari yang ditagih: D3 menandai transaksi, tanpa kode duplikat.
        $this->pay($oldCode, '100000.00')->assertOk()->assertJson(['result' => 'needs_review']);

        $note = trim((string) $trx->fresh()->needs_review_note);
        $this->assertNotSame('', $note);

        $reviews = $this->reviewRows($trx);
        $this->assertCount(1, $reviews);
        $entry = $reviews->first();
        $this->assertSame('review:'.sha1($note), $entry->dedupe_key);
        $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $entry->alasan_kode);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $entry->status);
        $this->assertSame(FmsOutbox::TARGET_REVIEW, $entry->target);
        $this->assertStringContainsString($oldCode, (string) $entry->alasan_catatan, 'salinan catatan D3');
        $this->assertStringNotContainsString($buyer->email, (string) $entry->alasan_catatan);
        $this->assertSame($newCode, $entry->order_id, 'mengacu pada penjualan yang terkirim');

        // Diulang: tetap satu.
        $this->webhookFor($oldCode, '100000.00')->assertOk();
        $this->assertCount(1, $this->reviewRows($trx));
    }

    public function test_baris_yang_sudah_perlu_ditinjau_menggabungkan_alasan_duplikat(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        // Misalkan baris sudah ditahan karena alasan kita sendiri (belum pernah dikirim).
        FmsOutbox::where('transaction_id', $trx->id)->update([
            'status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => FmsOutbox::REASON_OVER_LIMIT,
            'alasan_catatan' => 'OVER_LIMIT: nominal di atas batas', 'next_attempt_at' => null,
        ]);

        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        foreach ($this->saleRows($trx) as $row) {
            $this->assertSame(FmsOutbox::REASON_DUPLICATE_PAYMENT, $row->alasan_kode, 'DUPLICATE_PAYMENT berprioritas di atas OVER_LIMIT');
            $this->assertStringContainsString('OVER_LIMIT', (string) $row->alasan_catatan, 'alasan lama tetap tercatat');
            $this->assertStringContainsString('DUPLICATE_PAYMENT', (string) $row->alasan_catatan);
        }
        $this->assertCount(0, $this->reviewRows($trx));
    }

    public function test_baris_gagal_konfigurasi_dipindah_ke_perlu_ditinjau_saat_duplikat_datang(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        FmsOutbox::where('transaction_id', $trx->id)->update(['status' => FmsOutbox::STATUS_FAILED, 'last_http_status' => 401, 'attempts' => 1]);

        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        foreach ($this->saleRows($trx) as $row) {
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status, 'tidak boleh terkirim otomatis sesudah konfigurasi diperbaiki');
        }
    }

    public function test_baris_yang_sedang_dikirim_saat_duplikat_datang_tetap_menghasilkan_entri_tinjauan(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        // Pengirim sedang memegang baris ini (klaim berlaku); permintaan bisa saja sudah sampai ke FMS.
        FmsOutbox::where('transaction_id', $trx->id)->where('target', 'staging')->update(['locked_until' => now()->addMinutes(5)]);

        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        $this->assertCount(1, $this->reviewRows($trx));
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $this->saleRows($trx)->firstWhere('target', 'staging')->status);
    }

    public function test_transaksi_tanpa_baris_outbox_tidak_menghasilkan_entri_tinjauan(): void
    {
        // Lunas sebelum FMS_SYNC_START_AT: tidak ada baris sale, jadi tidak ada penjualan yang perlu dikoreksi di outbox.
        config(['fms.start_at' => '2099-01-01T00:00:00+07:00']);
        [, $trx, $oldCode, $newCode] = $this->twoCodes();

        $this->pay($newCode, '135000.00')->assertOk();
        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        $this->assertSame(0, FmsOutbox::count());
        $this->assertNotNull($trx->fresh()->needs_review_at);
    }

    public function test_nominal_tidak_cocok_sesudah_pembayaran_ganda_tetap_mendapat_entri_sendiri(): void
    {
        $buyer = $this->makeUser('student');
        $this->fmsPromo();
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $c1 = $trx->code;
        $c2 = $this->applyPromoTo($buyer, $c1);
        $this->actingAs($buyer)->postJson(route('promo.remove'), ['transaction_code' => $c2])->assertOk();
        $c3 = $trx->fresh()->code;
        $this->assertCount(3, array_unique([$c1, $c2, $c3]));

        $this->pay($c3, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->markSent($trx);
        $this->pay($c1, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);
        $this->pay($c2, '100000.00')->assertOk()->assertJson(['result' => 'needs_review']); // nominal tidak cocok dengan Rp 135.000

        $reviews = $this->reviewRows($trx)->keyBy('dedupe_key');
        $residual = collect(explode("\n", (string) $trx->fresh()->needs_review_note))->map('trim')->filter()->reject(fn ($line) => str_contains($line, $c1))->implode("\n");

        $this->assertCount(2, $reviews);
        $this->assertSame(FmsOutbox::REASON_DUPLICATE_PAYMENT, $reviews['dup:'.$c1]->alasan_kode);
        $this->assertSame(150000, (int) $reviews['dup:'.$c1]->gross_amount);
        $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $reviews['review:'.sha1($residual)]->alasan_kode);
        $this->assertStringContainsString($c2, (string) $reviews['review:'.sha1($residual)]->alasan_catatan);
        $this->assertCount(2, $this->saleRows($trx));
    }

    public function test_menandai_selesai_ditinjau_tidak_mengubah_outbox(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        $this->markSent($trx);
        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);
        $before = FmsOutbox::orderBy('id')->get()->map(fn (FmsOutbox $r) => $r->only(['id', 'status', 'alasan_kode', 'dedupe_key']))->all();

        \Livewire\Livewire::actingAs($this->makeUser('admin'))->test(\App\Livewire\Admin\TransactionManager::class)->call('resolveReview', $trx->id);

        $this->assertNull($trx->fresh()->needs_review_at);
        $this->assertSame($before, FmsOutbox::orderBy('id')->get()->map(fn (FmsOutbox $r) => $r->only(['id', 'status', 'alasan_kode', 'dedupe_key']))->all(), 'tindakan lepas/tutup di luar tugas ini: outbox tidak berubah');
    }

    public function test_nominal_entri_memakai_angka_yang_dilaporkan_midtrans_di_catatan_d3_bukan_nominal_kode(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->markSent($trx);

        // Kode aktif lunas di Midtrans dengan angka yang berbeda dari nominal kode itu (Rp 135.000): yang masuk Rp 140.000.
        $this->pay($newCode, '140000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        $entry = $this->reviewRows($trx)->first();
        $this->assertSame('dup:'.$newCode, $entry->dedupe_key);
        $this->assertSame(140000, (int) $entry->gross_amount, 'uang yang sungguh masuk, bukan nominal saat kode terbit');
        $this->assertStringContainsString('140.000', (string) $entry->alasan_catatan);
    }

    public function test_catatan_d3_yang_tidak_terbaca_jatuh_ke_nominal_kode_di_buku_kode(): void
    {
        [, $trx, $oldCode, $newCode] = $this->twoCodes();
        $this->pay($newCode, '135000.00')->assertOk();
        $this->markSent($trx);
        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);
        FmsOutbox::where('kind', FmsOutbox::KIND_REVIEW)->delete();
        \App\Models\TransactionCode::where('code', $oldCode)->update(['amount' => 123000]); // pembeda: angka di buku kode

        // Catatan D3 diubah bentuknya (atau dihapus): penulis tidak boleh gagal, nominal diambil dari buku kode.
        Transaction::whereKey($trx->id)->update(['needs_review_note' => 'format catatan lain tanpa angka untuk '.$oldCode]);
        $trx->fresh()->markNeedsReview('Catatan tambahan tanpa nominal untuk '.$oldCode);

        $entry = $this->reviewRows($trx)->first();
        $this->assertSame(123000, (int) $entry->gross_amount, 'dari transaction_codes.amount karena catatan tidak memuat nominal');
    }
}
