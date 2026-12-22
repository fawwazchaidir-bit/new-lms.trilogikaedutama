<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsOutboxDetail;
use App\Models\FmsOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-7 (tinjauan F4, SEC-4, F-2): baris yang sudah dibersihkan retensi K-U2 sengaja mempertahankan payload_sha256 (bukti byte asal),
 * sehingga hash itu tidak lagi cocok dengan payload_json. Halaman rincian TIDAK boleh menampilkannya sebagai "Payload belum
 * lengkap: payload_sha256 tidak cocok" (finance bisa mengira baris rusak); sebagai gantinya satu keterangan bahwa isi pribadi
 * dikosongkan. Baris final yang BELUM dibersihkan dan payload yang benar-benar tak lengkap tetap diperiksa seperti semula.
 */
class FmsPurgedDetailTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use BuildsLmsFixtures;
    use EnsuresFmsL7Schema;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse('2027-06-01 03:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function sentRow(int $daysAgo): FmsOutbox
    {
        return $this->outboxRow([
            'status' => FmsOutbox::STATUS_SENT,
            'alasan_kode' => null,
            'alasan_catatan' => null,
            'receipt_number' => 'LMS-2027-000007',
            'sent_at' => now()->subDays($daysAgo),
        ]);
    }

    private function detail(FmsOutbox $row): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::actingAs($this->adminUser())->test(FmsOutboxDetail::class, ['outbox' => $row->id]);
    }

    public function test_baris_yang_dibersihkan_tidak_menampilkan_payload_belum_lengkap_dan_menjelaskan_pembersihan(): void
    {
        $row = $this->sentRow(100);
        $this->assertSame(0, Artisan::call('fms:outbox-prune'));
        $row = $row->fresh();

        $this->assertNotNull($row->pii_purged_at, 'prasyarat: baris dibersihkan');
        $this->assertNotSame($row->payload_sha256, hash('sha256', (string) $row->payload_json), 'prasyarat: hash sengaja tak cocok');

        $page = $this->detail($row);

        $page->assertDontSeeHtml('data-payload-problems')
            ->assertDontSee('Payload belum lengkap')
            ->assertDontSee('payload_sha256 tidak cocok')
            ->assertSeeHtml('data-payload-purged')
            ->assertSee('dikosongkan');
        // Ringkasan item tetap tampil (identitas penjualan tidak dibersihkan), tanpa data pembeli.
        $page->assertSee('EL-UJI-1')->assertDontSee('Pembeli Uji')->assertDontSee('pembeli.uji@example.test');
    }

    public function test_judul_isi_payload_untuk_baris_final_tidak_mengatakan_akan_dikirim(): void
    {
        $sent = $this->sentRow(10);
        $pending = $this->outboxRow(['status' => FmsOutbox::STATUS_PENDING, 'alasan_kode' => null, 'alasan_catatan' => null, 'next_attempt_at' => now()]);

        $this->detail($sent)->assertDontSee('Isi yang akan dikirim')->assertSee('Isi payload');
        $this->detail($pending)->assertSee('Isi yang akan dikirim');
    }

    public function test_baris_final_yang_belum_dibersihkan_dan_payload_cacat_tetap_diperiksa(): void
    {
        $sent = $this->sentRow(10);
        $this->assertNull($sent->pii_purged_at);

        // Hash yang tidak cocok pada baris yang BELUM dibersihkan tetap dilaporkan (itu kerusakan sungguhan).
        FmsOutbox::whereKey($sent->id)->update(['payload_sha256' => str_repeat('0', 64)]);
        $this->detail($sent)->assertSeeHtml('data-payload-problems')->assertSee('payload_sha256 tidak cocok');

        // Payload tak lengkap pada baris yang sudah dibersihkan tetap dilaporkan selain soal hash (mis. kode produk kosong).
        $purged = $this->sentRow(100);
        $payload = $this->fixturePayload((int) $purged->transaction_id, (string) $purged->order_id);
        $payload['items'][0]['product_code'] = '';
        $purged = $this->freeze($purged, $payload);
        $this->assertSame(0, Artisan::call('fms:outbox-prune'));
        $this->assertNotNull($purged->fresh()->pii_purged_at);

        $this->detail($purged)->assertSeeHtml('data-payload-problems')->assertSee('kode produk belum diisi')->assertDontSee('payload_sha256 tidak cocok');
    }
}
