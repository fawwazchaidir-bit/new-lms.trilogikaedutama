<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Services\Fms\FmsOutboxPruner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\TestCase;

/**
 * L-7 (tinjauan SEC-2): prune K-U2 tidak boleh menandai baris "dibersihkan" bila data pembeli masih ada karena payload berbentuk
 * tak terduga (buyer atau company berupa teks atau daftar, bukan objek). Baris seperti itu dilaporkan, dibiarkan apa adanya (byte
 * sama), dan TIDAK ditandai pii_purged_at, sama seperti payload bukan JSON (U-24): menandainya menyembunyikan kebocoran retensi
 * dan membuat baris itu final padahal datanya masih ada. Bentuk standar tetap dibersihkan tepat empat bidang (L-7b: nama perusahaan ikut).
 */
class FmsPruneShapeTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse('2027-04-20 03:00:00', 'UTC'));
        Http::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function oldSentRow(array $payloadOverrides): FmsOutbox
    {
        $row = $this->outboxRow([
            'status' => FmsOutbox::STATUS_SENT,
            'alasan_kode' => null,
            'alasan_catatan' => null,
            'receipt_number' => 'LMS-2027-000009',
            'sent_at' => now()->subDays(100),
        ]);
        $payload = array_merge($this->fixturePayload((int) $row->transaction_id, (string) $row->order_id), $payloadOverrides);

        return $this->freeze($row, $payload);
    }

    /** @return array{0: int, 1: string} */
    private function prune(array $options = []): array
    {
        return [Artisan::call('fms:outbox-prune', $options), Artisan::output()];
    }

    public static function unexpectedShapes(): array
    {
        return [
            'buyer berupa teks' => [['buyer' => 'Budi Rahasia budi.rahasia@example.test']],
            'buyer berupa daftar nilai' => [['buyer' => ['Budi Rahasia', 'budi.rahasia@example.test']]],
            'company berupa teks' => [['company' => 'PT Rahasia Palsu 012345678901000']],
            'company berupa daftar nilai' => [['company' => ['PT Rahasia Palsu', '012345678901000']]],
            'buyer berupa angka' => [['buyer' => 12345]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unexpectedShapes')]
    public function test_payload_berbentuk_tak_terduga_dibiarkan_dilaporkan_dan_tidak_ditandai_dibersihkan(array $overrides): void
    {
        $row = $this->oldSentRow($overrides);
        $before = $row->getAttributes();

        [$code, $output] = $this->prune();

        $after = FmsOutbox::find($row->id);
        $this->assertSame(0, $code, 'cron tidak memuntahkan galat');
        $this->assertNull($after->pii_purged_at, 'tidak ditandai dibersihkan: datanya masih ada');
        $this->assertSame($before['payload_json'], $after->payload_json, 'byte payload tidak berubah');
        $this->assertStringContainsString('bentuk tak terduga', $output);
        $this->assertStringContainsString('perlu diperiksa manual: 1.', $output);
        $this->assertStringContainsString('Dibersihkan: 0', $output);
        $this->assertStringNotContainsString('Rahasia', $output, 'laporan hanya hitungan');
        $this->assertStringNotContainsString('example.test', $output);
    }

    public function test_dry_run_menghitung_bentuk_tak_terduga_dan_tidak_menghitungnya_sebagai_akan_dibersihkan(): void
    {
        $this->oldSentRow(['buyer' => 'Budi Rahasia']);
        $good = $this->oldSentRow([]);

        [, $output] = $this->prune(['--dry-run' => true]);

        $this->assertStringContainsString('Akan dibersihkan: 1', $output);
        $this->assertStringContainsString('bentuk tak terduga', $output);
        $this->assertNull($good->fresh()->pii_purged_at, 'dry-run tidak menulis');
    }

    public function test_eksekusi_berikutnya_melaporkan_lagi_baris_yang_masih_bentuk_tak_terduga(): void
    {
        $this->oldSentRow(['buyer' => 'Budi Rahasia']);

        $this->prune();
        [, $second] = $this->prune();

        $this->assertStringContainsString('perlu diperiksa manual: 1.', $second, 'dilaporkan tiap eksekusi sampai diperiksa manual');
    }

    public function test_bentuk_standar_dan_payload_tanpa_bagian_pembeli_tetap_dibersihkan_seperti_semula(): void
    {
        $standard = $this->oldSentRow(['buyer' => ['name' => 'Budi Rahasia', 'email' => 'budi.rahasia@example.test'], 'company' => ['is_company_paid' => true, 'name' => 'PT Uji', 'npwp' => '012345678901000']]);
        $individual = $this->oldSentRow(['buyer' => ['name' => 'Siti Rahasia', 'email' => 'siti@example.test'], 'company' => null]);
        $anonymous = $this->oldSentRow(['buyer' => ['name' => null, 'email' => null], 'company' => null]);

        [$code, $output] = $this->prune();

        $this->assertSame(0, $code);
        foreach ([$standard, $individual, $anonymous] as $row) {
            $this->assertNotNull($row->fresh()->pii_purged_at);
        }
        $decoded = json_decode(FmsOutbox::find($standard->id)->payload_json, true);
        $this->assertNull($decoded['buyer']['name']);
        $this->assertNull($decoded['buyer']['email']);
        $this->assertNull($decoded['company']['npwp']);
        $this->assertNull($decoded['company']['name'], 'L-7b: nama perusahaan ikut dikosongkan (keputusan pemilik 22 Des 2026)');
        $this->assertStringNotContainsString('bentuk tak terduga', $output, 'tanpa baris aneh tidak ada peringatan');
    }

    public function test_bentuk_tak_terduga_diperiksa_sebagai_fungsi_murni(): void
    {
        $this->assertTrue(FmsOutboxPruner::hasUnexpectedShape('{"buyer":"teks"}'));
        $this->assertTrue(FmsOutboxPruner::hasUnexpectedShape('{"buyer":["a","b"]}'));
        $this->assertTrue(FmsOutboxPruner::hasUnexpectedShape('{"company":"teks"}'));
        $this->assertTrue(FmsOutboxPruner::hasUnexpectedShape('{"company":7}'));
        $this->assertFalse(FmsOutboxPruner::hasUnexpectedShape('{"buyer":{"name":"x","email":"y"},"company":null}'));
        $this->assertFalse(FmsOutboxPruner::hasUnexpectedShape('{"buyer":{"name":null,"email":null}}'));
        $this->assertFalse(FmsOutboxPruner::hasUnexpectedShape('{"buyer":{},"company":{}}'));
        $this->assertFalse(FmsOutboxPruner::hasUnexpectedShape('{"order_id":"TRX-1","items":[]}'), 'tanpa bagian pembeli: tidak ada yang bocor');
        $this->assertFalse(FmsOutboxPruner::hasUnexpectedShape('bukan json'), 'bukan JSON dilaporkan sebagai tidak terbaca, bukan bentuk');
    }

    public function test_tidak_ada_permintaan_keluar_dan_baris_lain_tidak_tersentuh(): void
    {
        $other = $this->outboxRow(['status' => FmsOutbox::STATUS_PENDING, 'alasan_kode' => null, 'alasan_catatan' => null]);
        $this->oldSentRow(['buyer' => 'Budi Rahasia']);

        $this->prune();

        Http::assertNothingSent();
        $this->assertSame($other->getAttributes(), FmsOutbox::find($other->id)->getAttributes());
        $this->assertSame(0, DB::table('fms_outbox')->whereNotNull('pii_purged_at')->count());
    }
}
