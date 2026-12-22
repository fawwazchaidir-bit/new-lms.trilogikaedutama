<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Services\Fms\FmsOutboxPruner;
use App\Services\Fms\SalePayloadBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\TestCase;

/**
 * L-7b (L7-2, keputusan pemilik 22 Des 2026, menutup U-12): nama perusahaan di payload IKUT dikosongkan bersama nama pembeli, email
 * pembeli, dan NPWP perusahaan, 90 hari sesudah 'terkirim' atau 'ditutup'. Pembeli perorangan (tanpa perusahaan) tetap dua bidang;
 * identitas penjualan tetap; payload_sha256 tetap (risikonya dicatat di dokumen, tidak diubah).
 *
 * Yang sudah diuji di tes PR #50 (FmsOutboxPruneTest, FmsPruneShapeTest, FmsL7PrivacyTest) dan disesuaikan: himpunan bidang pada alur
 * utuh. Berkas ini menambah: konstanta, kasus tepi (nama perusahaan sudah kosong, Unicode dan tanda kutip, bentuk tak terduga), dry-run,
 * idempotensi, dan keluaran/log tanpa nama perusahaan.
 */
class FmsPruneCompanyNameTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use RefreshDatabase;

    private const COMPANY = 'PT Uji Abadi Sentosa';

    private int $sequence = 810000;

    /** @var list<string> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse('2027-04-20 03:00:00', 'UTC'));
        Http::fake();
        Event::listen(MessageLogged::class, fn (MessageLogged $event) => $this->logged[] = $event->level.' '.$event->message.' '.json_encode($event->context));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array{0: int, 1: string} */
    private function prune(array $options = []): array
    {
        $code = Artisan::call('fms:outbox-prune', $options);

        return [$code, Artisan::output()];
    }

    private function oldRow(array $payloadOverrides = [], array $attributes = []): FmsOutbox
    {
        $id = ++$this->sequence;
        $row = $this->outboxRow(array_merge([
            'transaction_id' => $id,
            'status' => FmsOutbox::STATUS_SENT,
            'alasan_kode' => null,
            'alasan_catatan' => null,
            'receipt_number' => sprintf('LMS-2027-%06d', $id % 1000000),
            'sent_at' => now()->subDays(120),
        ], $attributes));

        $payload = $this->fixturePayload($id, 'TRX-UJI-'.$id, 150000, [
            'buyer' => ['name' => 'Budi Pembeli Uji', 'email' => 'budi.uji@example.test'],
        ]);

        return $this->freeze($row, array_replace($payload, $payloadOverrides));
    }

    private function company(array $overrides = []): array
    {
        return array_merge(['is_company_paid' => true, 'name' => self::COMPANY, 'npwp' => '012345678901000'], $overrides);
    }

    private function payloadOf(FmsOutbox|int $row): array
    {
        return json_decode((string) FmsOutbox::findOrFail($row instanceof FmsOutbox ? $row->id : $row)->payload_json, true, 512, JSON_THROW_ON_ERROR);
    }

    // ------------------------------------------------------------------------------------------------------------ konstanta

    public function test_daftar_bidang_pribadi_tepat_empat_dan_memuat_nama_perusahaan(): void
    {
        $this->assertSame([
            ['buyer', 'name'],
            ['buyer', 'email'],
            ['company', 'name'],
            ['company', 'npwp'],
        ], FmsOutboxPruner::PII_PATHS);
    }

    public function test_redact_murni_mengosongkan_empat_bidang_dan_mempertahankan_sisanya(): void
    {
        $payload = $this->fixturePayload(1, 'TRX-UJI-1', 150000, ['buyer' => ['name' => 'Budi', 'email' => 'b@example.test'], 'voucher_code' => 'HEMAT10']);
        $payload['company'] = $this->company();

        $result = FmsOutboxPruner::redact(SalePayloadBuilder::encode($payload));

        $this->assertNotNull($result);
        $this->assertSame(4, $result['fields']);

        $after = json_decode($result['json'], true);
        $this->assertSame(['name' => null, 'email' => null], $after['buyer']);
        $this->assertSame(['is_company_paid' => true, 'name' => null, 'npwp' => null], $after['company'], 'bendera is_company_paid tetap; nama dan NPWP kosong');
        $this->assertSame($payload['items'], $after['items']);
        $this->assertSame('HEMAT10', $after['voucher_code']);
    }

    // ------------------------------------------------------------------------------------------------------------- perilaku

    public function test_perusahaan_empat_bidang_dan_perorangan_dua_bidang(): void
    {
        $company = $this->oldRow(['company' => $this->company()]);
        $individual = $this->oldRow(['company' => null]);

        [$code, $output] = $this->prune();

        $this->assertSame(0, $code);
        $this->assertSame(['name' => null, 'email' => null], $this->payloadOf($company)['buyer']);
        $this->assertSame(['is_company_paid' => true, 'name' => null, 'npwp' => null], $this->payloadOf($company)['company']);
        $this->assertNull($this->payloadOf($individual)['company'], 'perorangan: company tetap null, tidak berubah menjadi objek');
        $this->assertSame(['name' => null, 'email' => null], $this->payloadOf($individual)['buyer']);
        $this->assertStringContainsString('bidang pribadi dikosongkan: 6', $output, '4 + 2');
        $this->assertNotNull($company->fresh()->pii_purged_at);
        $this->assertNotNull($individual->fresh()->pii_purged_at);
    }

    public function test_nama_perusahaan_yang_sudah_kosong_tidak_dihitung_dan_baris_tetap_ditandai_dibersihkan(): void
    {
        $row = $this->oldRow(['company' => $this->company(['name' => null])]);

        [, $output] = $this->prune();

        $this->assertStringContainsString('bidang pribadi dikosongkan: 3', $output, 'buyer.name, buyer.email, company.npwp');
        $this->assertNull($this->payloadOf($row)['company']['name']);
        $this->assertNotNull($row->fresh()->pii_purged_at);
    }

    public function test_nama_perusahaan_dengan_unicode_dan_tanda_kutip_hilang_seluruhnya_dan_json_tetap_sah(): void
    {
        $name = 'PT "Çağlar & Putra" — Ünïcode/Jaya';
        $row = $this->oldRow(['company' => $this->company(['name' => $name])]);

        $this->prune();

        $stored = (string) $row->fresh()->payload_json;
        $this->assertJson($stored);
        foreach (['Çağlar', 'Putra', 'Ünïcode', 'Jaya', 'PT "'] as $fragment) {
            $this->assertStringNotContainsString($fragment, $stored);
            $this->assertStringNotContainsString(substr(json_encode($fragment, JSON_UNESCAPED_UNICODE), 1, -1), $stored);
        }
        $this->assertNull($this->payloadOf($row)['company']['name']);
    }

    public function test_identitas_penjualan_dan_kolom_baris_tetap_dan_payload_sha256_tidak_berubah(): void
    {
        $row = $this->oldRow(['company' => $this->company()]);
        $before = $row->fresh();
        $payloadBefore = $this->payloadOf($row);

        $this->prune();

        $after = $row->fresh();
        $payloadAfter = $this->payloadOf($row);

        $this->assertSame($before->payload_sha256, $after->payload_sha256, 'payload_sha256 tetap (risiko dicatat di dokumen)');
        $this->assertNotSame($after->payload_sha256, hash('sha256', (string) $after->payload_json), 'payload tersimpan tidak lagi cocok dengan hash lama; pii_purged_at menjelaskannya');
        $this->assertSame($before->receipt_number, $after->receipt_number);
        $this->assertSame($before->order_id, $after->order_id);
        $this->assertSame((int) $before->gross_amount, (int) $after->gross_amount);

        foreach (['lms_transaction_id', 'order_id', 'midtrans_transaction_id', 'paid_at', 'payment_method', 'gross_amount', 'voucher_code', 'items', 'event', 'source'] as $key) {
            $this->assertSame($payloadBefore[$key], $payloadAfter[$key], $key);
        }

        // TEPAT empat bidang berbeda.
        $flatBefore = Arr::dot($payloadBefore);
        $flatAfter = Arr::dot($payloadAfter);
        $changed = array_keys(array_filter($flatBefore, fn ($value, string $key) => $flatAfter[$key] !== $value, ARRAY_FILTER_USE_BOTH));
        sort($changed);
        $this->assertSame(['buyer.email', 'buyer.name', 'company.name', 'company.npwp'], $changed);
    }

    public function test_baris_ditutup_juga_kehilangan_nama_perusahaan(): void
    {
        $row = $this->oldRow(['company' => $this->company()], [
            'status' => FmsOutbox::STATUS_CLOSED, 'sent_at' => null, 'receipt_number' => null, 'ditutup_at' => now()->subDays(95), 'alasan_kode' => FmsOutbox::REASON_OVER_LIMIT,
        ]);

        $this->prune();

        $this->assertNull($this->payloadOf($row)['company']['name']);
        $this->assertNotNull($row->fresh()->pii_purged_at);
    }

    public function test_belum_berumur_lebih_dari_batas_nama_perusahaan_tetap_utuh(): void
    {
        $row = $this->oldRow(['company' => $this->company()], ['sent_at' => now()->subDays(89)]);

        $this->prune();

        $this->assertSame(self::COMPANY, $this->payloadOf($row)['company']['name'], 'retensi belum jatuh tempo');
        $this->assertNull($row->fresh()->pii_purged_at);
    }

    public function test_dry_run_melaporkan_empat_bidang_tanpa_menulis(): void
    {
        $row = $this->oldRow(['company' => $this->company()]);
        $before = $row->fresh()->getAttributes();

        [$code, $output] = $this->prune(['--dry-run' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Akan dibersihkan: 1', $output);
        $this->assertStringContainsString('bidang pribadi dikosongkan: 4', $output);
        $this->assertSame($before, $row->fresh()->getAttributes(), 'dry-run tidak menulis apa pun');
        $this->assertSame(self::COMPANY, $this->payloadOf($row)['company']['name']);
    }

    public function test_idempoten_eksekusi_kedua_tidak_mengubah_apa_pun(): void
    {
        $row = $this->oldRow(['company' => $this->company()]);

        $this->prune();
        $afterFirst = $row->fresh()->getAttributes();
        Carbon::setTestNow(now()->addDay());
        [, $output] = $this->prune(['-v' => true]);

        $this->assertSame($afterFirst, $row->fresh()->getAttributes());
        $this->assertStringContainsString('Dibersihkan: 0', $output);
    }

    public function test_bentuk_company_tak_terduga_tetap_dilaporkan_dan_tidak_ditandai(): void
    {
        $row = $this->oldRow(['company' => self::COMPANY]);
        $before = (string) $row->fresh()->payload_json;

        [, $output] = $this->prune();

        $this->assertSame($before, (string) $row->fresh()->payload_json, 'byte sama: dibiarkan');
        $this->assertNull($row->fresh()->pii_purged_at, 'tidak ditandai dibersihkan');
        $this->assertStringContainsString('bentuk tak terduga', $output);
        $this->assertStringContainsString(self::COMPANY, $before, 'prasyarat: nama perusahaan masih ada (itulah mengapa tidak ditandai)');
    }

    public function test_keluaran_dan_log_tidak_memuat_nama_perusahaan_dan_hanya_hitungan(): void
    {
        $this->oldRow(['company' => $this->company()]);

        [, $dry] = $this->prune(['--dry-run' => true]);
        [, $real] = $this->prune(['-v' => true]);

        foreach ([$dry, $real, implode("\n", $this->logged)] as $text) {
            foreach (['PT Uji', 'Abadi', 'Sentosa', 'Budi', 'budi.uji', '012345678901000'] as $needle) {
                $this->assertStringNotContainsString($needle, $text);
            }
        }
        $this->assertStringNotContainsString('perusahaan', str_replace('nama perusahaan', '', $real), 'keluaran hanya menyebut hitungan (kecuali teks bidang)');
    }

    public function test_deskripsi_perintah_dan_pesan_menyebut_nama_perusahaan(): void
    {
        $this->assertStringContainsString('nama perusahaan', (string) \Illuminate\Support\Facades\Artisan::all()['fms:outbox-prune']->getDescription());
    }
}
