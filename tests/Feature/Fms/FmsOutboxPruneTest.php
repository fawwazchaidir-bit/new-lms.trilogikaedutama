<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxPruner;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsOutboxTransitions;
use App\Services\Fms\SalePayloadBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7 (butir f, keputusan pemilik K-U2): `php artisan fms:outbox-prune [--dry-run] [--days=90] [--limit=1000]`.
 *
 * Baris 'sale' berstatus terkirim atau ditutup yang berumur LEBIH DARI N hari kehilangan TEPAT empat bidang pribadi di payload_json
 * (buyer.name, buyer.email, company.name, company.npwp: diganti null; L-7b menambahkan company.name, keputusan pemilik 22 Des 2026)
 * dan mendapat pii_purged_at. Identitas penjualan (lms_transaction_id, order_id,
 * nominal, kode produk, periode akses, receipt_number) dan kolom baris lain tetap. Baris menunggu, gagal, perlu_ditinjau dan entri
 * 'review' tidak pernah disentuh. Yang sudah dibersihkan final (tidak dapat dilepas atau dikirim ulang), idempoten, tanpa jaringan.
 *
 * Baris dibuat langsung (BuildsFmsL7Fixtures::outboxRow): yang diuji adalah retensinya, bukan pelunasannya.
 */
class FmsOutboxPruneTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NOW = '2027-04-20 03:00:00'; // UTC

    private int $sequence = 700000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC'));
        $this->setUpFms();
        $this->fakeStatefulFms();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------------------------------------------------------------ pembantu

    /** @return array{0: int, 1: string} */
    private function prune(array $options = []): array
    {
        $code = Artisan::call('fms:outbox-prune', $options);

        return [$code, Artisan::output()];
    }

    /** Payload penjualan lengkap yang memuat data pembeli (nilai palsu), dengan atau tanpa perusahaan. */
    private function piiPayload(int $transactionId, bool $company = true): array
    {
        return $this->withCompany($this->fixturePayload($transactionId, 'TRX-UJI-'.$transactionId, 150000, [
            'buyer' => ['name' => 'Budi Pembeli Uji', 'email' => 'budi.uji@example.test'],
            'voucher_code' => 'HEMAT10',
            'items' => [['title' => 'Kursus Pajak — PPh 21/23']],
        ]), $company);
    }

    private function withCompany(array $payload, bool $company): array
    {
        $payload['company'] = $company ? ['is_company_paid' => true, 'name' => 'PT Uji Abadi', 'npwp' => '012345678901000'] : null;

        return $payload;
    }

    /** Baris terkirim berumur $daysAgo hari (sent_at) dengan payload yang memuat data pembeli. */
    private function sentRow(int|float $daysAgo = 91, array $attributes = [], bool $company = true): FmsOutbox
    {
        $id = $attributes['transaction_id'] ?? ++$this->sequence;
        $row = $this->outboxRow(array_merge([
            'transaction_id' => $id,
            'status' => FmsOutbox::STATUS_SENT,
            'alasan_kode' => null,
            'alasan_catatan' => null,
            'attempts' => 1,
            'receipt_number' => sprintf('LMS-2027-%06d', $id % 1000000),
            'sent_at' => now()->subDays($daysAgo),
        ], $attributes));

        return $this->freeze($row, $this->piiPayload((int) $id, $company));
    }

    /** Baris ditutup berumur $daysAgo hari (ditutup_at). */
    private function closedRow(int|float $daysAgo = 91, array $attributes = []): FmsOutbox
    {
        $id = $attributes['transaction_id'] ?? ++$this->sequence;
        $row = $this->outboxRow(array_merge([
            'transaction_id' => $id,
            'status' => FmsOutbox::STATUS_CLOSED,
            'alasan_kode' => FmsOutbox::REASON_OVER_LIMIT,
            'ditutup_at' => now()->subDays($daysAgo),
        ], $attributes));

        return $this->freeze($row, $this->piiPayload((int) $id));
    }

    private function ageColumns(FmsOutbox $row, string $when): void
    {
        DB::table('fms_outbox')->where('id', $row->id)->update(['created_at' => $when, 'updated_at' => $when]);
    }

    private function attributesOf(FmsOutbox|int $row): array
    {
        return FmsOutbox::query()->findOrFail($row instanceof FmsOutbox ? $row->id : $row)->getAttributes();
    }

    private function isPurged(FmsOutbox $row): bool
    {
        return $row->fresh()->pii_purged_at !== null;
    }

    // ------------------------------------------------------------------------------------------------------------------- umur

    public function test_hanya_baris_terkirim_yang_berumur_lebih_dari_90_hari_dibersihkan_batasnya_tepat(): void
    {
        $at89 = $this->sentRow(89);
        $exactly90 = $this->sentRow(90);
        $justOver90 = $this->sentRow(90, ['sent_at' => now()->subDays(90)->subSecond()]);
        $at91 = $this->sentRow(91);
        $at400 = $this->sentRow(400);

        [$code, $output] = $this->prune();

        $this->assertSame(0, $code);
        $this->assertFalse($this->isPurged($at89), '89 hari: belum');
        $this->assertFalse($this->isPurged($exactly90), 'tepat 90 hari: belum (berumur LEBIH DARI 90 hari)');
        $this->assertTrue($this->isPurged($justOver90), '90 hari lebih satu detik: sudah');
        $this->assertTrue($this->isPurged($at91));
        $this->assertTrue($this->isPurged($at400));
        $this->assertStringContainsString('Dibersihkan: 3 (terkirim 3, ditutup 0)', $output);
    }

    public function test_baris_ditutup_dibersihkan_dengan_batas_yang_sama(): void
    {
        $at89 = $this->closedRow(89);
        $exactly90 = $this->closedRow(90);
        $justOver90 = $this->closedRow(90, ['ditutup_at' => now()->subDays(90)->subSecond()]);
        $at200 = $this->closedRow(200);

        [, $output] = $this->prune();

        $this->assertFalse($this->isPurged($at89));
        $this->assertFalse($this->isPurged($exactly90));
        $this->assertTrue($this->isPurged($justOver90));
        $this->assertTrue($this->isPurged($at200));
        $this->assertStringContainsString('Dibersihkan: 2 (terkirim 0, ditutup 2)', $output);
    }

    public function test_umur_terkirim_dari_sent_at_dan_umur_ditutup_dari_ditutup_at_bukan_dari_pembuatan_baris(): void
    {
        $longAgoButSentRecently = $this->sentRow(10);
        $this->ageColumns($longAgoButSentRecently, '2026-06-01 00:00:00');
        $newlyMadeButSentLongAgo = $this->sentRow(200);
        $closedRecently = $this->closedRow(5);
        $this->ageColumns($closedRecently, '2026-06-01 00:00:00');
        $closedLongAgo = $this->closedRow(150);

        $this->prune();

        $this->assertFalse($this->isPurged($longAgoButSentRecently), 'baris dibuat lama tetapi baru terkirim 10 hari lalu');
        $this->assertTrue($this->isPurged($newlyMadeButSentLongAgo));
        $this->assertFalse($this->isPurged($closedRecently), 'ditutup 5 hari lalu');
        $this->assertTrue($this->isPurged($closedLongAgo));
    }

    public function test_tanpa_sent_at_atau_ditutup_at_umur_memakai_updated_at(): void
    {
        $sentNoStamp = $this->sentRow(0, ['sent_at' => null]);
        $this->ageColumns($sentNoStamp, '2026-10-01 00:00:00'); // 201 hari lalu
        $sentNoStampRecent = $this->sentRow(0, ['sent_at' => null]);
        $closedNoStamp = $this->closedRow(0, ['ditutup_at' => null]);
        $this->ageColumns($closedNoStamp, '2026-10-01 00:00:00');

        $this->prune();

        $this->assertTrue($this->isPurged($sentNoStamp));
        $this->assertFalse($this->isPurged($sentNoStampRecent));
        $this->assertTrue($this->isPurged($closedNoStamp));
    }

    // ---------------------------------------------------------------------------------------------- yang TIDAK boleh disentuh

    public function test_menunggu_gagal_perlu_ditinjau_dan_entri_review_tidak_disentuh_walau_sangat_tua(): void
    {
        $old = now()->subDays(400);
        $untouched = [];

        foreach ([FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_FAILED, FmsOutbox::STATUS_NEEDS_REVIEW] as $status) {
            // Semua penanda umur dibuat tua: hanya STATUS yang melindungi baris ini.
            $row = $this->outboxRow([
                'status' => $status, 'alasan_kode' => $status === FmsOutbox::STATUS_NEEDS_REVIEW ? FmsOutbox::REASON_OVER_LIMIT : null,
                'sent_at' => $old, 'ditutup_at' => $old, 'next_attempt_at' => $status === FmsOutbox::STATUS_PENDING ? now() : null,
            ]);
            $row = $this->freeze($row, $this->piiPayload((int) $row->transaction_id));
            $this->ageColumns($row, $old->format('Y-m-d H:i:s'));
            $untouched[$status] = $row->id;
        }

        // Entri tinjauan internal (tanpa payload) dan baris terkirim yang payload-nya kosong (tidak ada yang dibersihkan).
        $review = $this->outboxRow([
            'kind' => FmsOutbox::KIND_REVIEW, 'target' => FmsOutbox::TARGET_REVIEW, 'dedupe_key' => 'dup:TRX-KODE-GANDA-UJI',
            'payload_json' => null, 'payload_sha256' => null, 'sent_at' => $old, 'ditutup_at' => $old,
        ]);
        $this->ageColumns($review, $old->format('Y-m-d H:i:s'));
        $untouched['review'] = $review->id;
        $before = array_map(fn (int $id) => $this->attributesOf($id), $untouched);

        [$code, $output] = $this->prune();

        $this->assertSame(0, $code);
        $this->assertSame('', trim($output), 'tidak ada pekerjaan: cron harian tidak mencetak apa pun');
        foreach ($untouched as $name => $id) {
            $this->assertSame($before[$name], $this->attributesOf($id), "baris {$name} tidak berubah satu atribut pun");
            $this->assertNull(FmsOutbox::find($id)->pii_purged_at);
        }
        $this->assertStringContainsString('Budi Pembeli Uji', (string) FmsOutbox::find($untouched[FmsOutbox::STATUS_NEEDS_REVIEW])->payload_json, 'data pembeli baris belum final tetap utuh');
    }

    public function test_baris_tanpa_payload_aman_dilewati_dan_bukan_galat(): void
    {
        $noPayload = $this->sentRow(200);
        DB::table('fms_outbox')->where('id', $noPayload->id)->update(['payload_json' => null, 'payload_sha256' => null]);
        $emptyPayload = $this->closedRow(200);
        DB::table('fms_outbox')->where('id', $emptyPayload->id)->update(['payload_json' => '']);
        $before = [$this->attributesOf($noPayload), $this->attributesOf($emptyPayload)];

        [$code, $output] = $this->prune(['-v' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Dibersihkan: 0', $output);
        $this->assertStringContainsString('Galat 0', str_replace('galat', 'Galat', $output));
        $this->assertSame($before, [$this->attributesOf($noPayload), $this->attributesOf($emptyPayload)], 'tanpa payload: tidak ada yang dibersihkan dan tidak ditandai');
    }

    // ----------------------------------------------------------------------------------------- TEPAT empat bidang pribadi

    public function test_tepat_empat_bidang_pribadi_dikosongkan_dan_semua_identitas_penjualan_utuh(): void
    {
        $row = $this->sentRow(120);
        $before = $row->getAttributes();
        $payloadBefore = json_decode($row->payload_json, true);
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->addHour()); // pembersihan terjadi sejam kemudian: updated_at ikut bergeser

        [, $output] = $this->prune();

        $after = FmsOutbox::find($row->id);
        $payloadAfter = json_decode($after->payload_json, true, 512, JSON_THROW_ON_ERROR);
        $flatBefore = Arr::dot($payloadBefore);
        $flatAfter = Arr::dot($payloadAfter);

        $this->assertSame(array_keys($flatBefore), array_keys($flatAfter), 'tidak ada bidang yang ditambah atau dibuang');
        $changed = array_keys(array_filter($flatBefore, fn ($value, string $key) => $flatAfter[$key] !== $value, ARRAY_FILTER_USE_BOTH));
        sort($changed);
        $this->assertSame(['buyer.email', 'buyer.name', 'company.name', 'company.npwp'], $changed, 'TEPAT empat bidang berubah');
        foreach ($changed as $key) {
            $this->assertNull($flatAfter[$key], "{$key} dikosongkan (null)");
        }

        // Identitas penjualan di payload.
        $this->assertSame($payloadBefore['lms_transaction_id'], $payloadAfter['lms_transaction_id']);
        $this->assertSame($payloadBefore['order_id'], $payloadAfter['order_id']);
        $this->assertSame($payloadBefore['paid_at'], $payloadAfter['paid_at']);
        $this->assertSame($payloadBefore['gross_amount'], $payloadAfter['gross_amount']);
        $this->assertSame($payloadBefore['voucher_code'], $payloadAfter['voucher_code']);
        $this->assertSame($payloadBefore['items'], $payloadAfter['items'], 'kode produk, judul, nilai, dan periode akses utuh');
        $this->assertNull($payloadAfter['company']['name'], 'L-7b: nama perusahaan ikut dikosongkan (keputusan pemilik 22 Des 2026)');
        $this->assertTrue($payloadAfter['company']['is_company_paid']);

        // Kolom baris: hanya payload_json, pii_purged_at, updated_at yang berubah.
        $changedColumns = array_keys(array_filter($after->getAttributes(), fn ($value, string $key) => ($before[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));
        sort($changedColumns);
        $this->assertSame(['payload_json', 'pii_purged_at', 'updated_at'], $changedColumns);
        $this->assertSame($row->receipt_number, $after->receipt_number);
        $this->assertSame($row->order_id, $after->order_id);
        $this->assertSame((int) $row->gross_amount, (int) $after->gross_amount);
        $this->assertSame($row->payload_sha256, $after->payload_sha256, 'bukti byte yang dulu dikirim dipertahankan');
        $this->assertNotSame($after->payload_sha256, hash('sha256', $after->payload_json), 'sesudah dibersihkan payload tersimpan memang tidak lagi sama dengan hash lama; pii_purged_at menjelaskannya');
        $this->assertSame(FmsOutbox::STATUS_SENT, $after->status);
        $this->assertTrue($after->pii_purged_at->equalTo(now()), 'waktu pembersihan dicatat');
        $this->assertTrue($after->isPurged());
        $this->assertStringContainsString('bidang pribadi dikosongkan: 4', $output);
    }

    public function test_pembeli_perorangan_tanpa_perusahaan_hanya_dua_bidang_dan_company_tetap_null(): void
    {
        $row = $this->sentRow(120, [], false);
        $payloadBefore = json_decode($row->payload_json, true);
        $this->assertNull($payloadBefore['company'], 'prasyarat: perorangan');

        [, $output] = $this->prune();

        $payloadAfter = json_decode(FmsOutbox::find($row->id)->payload_json, true, 512, JSON_THROW_ON_ERROR);
        $this->assertNull($payloadAfter['buyer']['name']);
        $this->assertNull($payloadAfter['buyer']['email']);
        $this->assertNull($payloadAfter['company']);
        $expected = $payloadBefore;
        $expected['buyer'] = ['name' => null, 'email' => null];
        $this->assertSame($expected, $payloadAfter);
        $this->assertTrue($this->isPurged($row));
        $this->assertStringContainsString('bidang pribadi dikosongkan: 2', $output);
    }

    public function test_json_hasil_valid_dengan_urutan_kunci_dan_karakter_yang_sama_dengan_pembangun(): void
    {
        $row = $this->sentRow(120);
        $payloadBefore = json_decode($row->payload_json, true);

        $this->prune();

        $after = (string) FmsOutbox::find($row->id)->payload_json;
        $this->assertJson($after);
        $expected = $payloadBefore;
        $expected['buyer']['name'] = null;
        $expected['buyer']['email'] = null;
        $expected['company']['name'] = null;
        $expected['company']['npwp'] = null;
        $this->assertSame(SalePayloadBuilder::encode($expected), $after, 'byte persis yang dihasilkan pembangun untuk isi itu (bendera JSON sama)');
        $this->assertStringContainsString('Kursus Pajak — PPh 21/23', $after, 'Unicode dan garis miring tidak di-escape');
        $this->assertSame(['event', 'source', 'lms_transaction_id', 'order_id', 'midtrans_transaction_id', 'paid_at', 'payment_method', 'gross_amount', 'voucher_code', 'buyer', 'company', 'items'], array_keys(json_decode($after, true)));
        $this->assertStringNotContainsString('budi.uji@example.test', $after);
        $this->assertStringNotContainsString('PT Uji Abadi', $after);
        $this->assertStringNotContainsString('012345678901000', $after);
    }

    // ------------------------------------------------------------------------------------- idempoten, dry-run, opsi

    public function test_dijalankan_lagi_membersihkan_nol_baris_dan_tidak_mengubah_apa_pun(): void
    {
        $this->sentRow(120);
        $this->closedRow(120);
        $this->prune();
        $snapshot = FmsOutbox::query()->orderBy('id')->get()->map(fn (FmsOutbox $row) => $row->getAttributes())->all();
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->addDays(3));

        [$code, $output] = $this->prune(['-v' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Dibersihkan: 0', $output);
        $this->assertSame($snapshot, FmsOutbox::query()->orderBy('id')->get()->map(fn (FmsOutbox $row) => $row->getAttributes())->all(), 'pii_purged_at pertama dipertahankan; tidak ada penulisan');
    }

    public function test_dry_run_menghitung_tanpa_mengubah_apa_pun_dan_sama_dengan_yang_kemudian_dibersihkan(): void
    {
        $this->sentRow(120);
        $this->sentRow(120);
        $this->closedRow(120);
        $this->sentRow(30);
        $before = FmsOutbox::query()->orderBy('id')->get()->map(fn (FmsOutbox $row) => $row->getAttributes())->all();

        [$code, $dry] = $this->prune(['--dry-run' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('[DRY-RUN] Hanya menghitung: tidak ada baris yang diubah.', $dry);
        $this->assertStringContainsString('Akan dibersihkan: 3 (terkirim 2, ditutup 1)', $dry);
        $this->assertSame($before, FmsOutbox::query()->orderBy('id')->get()->map(fn (FmsOutbox $row) => $row->getAttributes())->all());
        $this->assertSame(0, FmsOutbox::whereNotNull('pii_purged_at')->count());

        [, $real] = $this->prune();
        $this->assertStringContainsString('Dibersihkan: 3 (terkirim 2, ditutup 1)', $real);
        $this->assertSame(3, FmsOutbox::whereNotNull('pii_purged_at')->count());
    }

    public function test_days_kustom_dan_bawaan_dari_pengaturan_retensi(): void
    {
        $at20 = $this->sentRow(20);
        $at40 = $this->sentRow(40);

        // L-7b: --days di bawah batas aman 60 hari butuh --force.
        $this->prune(['--days' => '30', '--force' => true]);
        $this->assertFalse($this->isPurged($at20), '--days=30: 20 hari belum');
        $this->assertTrue($this->isPurged($at40), '--days=30: 40 hari sudah');

        // L-7b: FMS_RETENTION_DAYS di bawah 60 tidak berlaku, jadi bawaan diuji dengan 75 (baris 20 hari tetap, baris 80 hari dibersihkan).
        $at80 = $this->sentRow(80);
        config(['fms.retention_days' => 75]); // FMS_RETENTION_DAYS
        [, $output] = $this->prune();
        $this->assertFalse($this->isPurged($at20), 'tanpa --days: bawaan dari FMS_RETENTION_DAYS (75 hari): 20 hari belum');
        $this->assertTrue($this->isPurged($at80), 'tanpa --days: bawaan dari FMS_RETENTION_DAYS (75 hari): 80 hari sudah');
        $this->assertStringContainsString('berumur lebih dari 75 hari', $output);
    }

    public function test_bawaan_90_hari_bila_pengaturan_tidak_diisi_atau_tidak_sah(): void
    {
        $at80 = $this->sentRow(80);
        $at100 = $this->sentRow(100);

        foreach ([null, 0, -5] as $setting) {
            config(['fms.retention_days' => $setting]);
            [, $output] = $this->prune(['--dry-run' => true]);
            $this->assertStringContainsString('berumur lebih dari 90 hari', $output);
        }

        $this->prune();
        $this->assertFalse($this->isPurged($at80));
        $this->assertTrue($this->isPurged($at100));
    }

    public function test_opsi_days_dan_limit_yang_tidak_sah_ditolak_tanpa_mengubah_apa_pun(): void
    {
        $row = $this->sentRow(200);

        foreach (['--days' => ['0', '-3', 'abc', '', '1.5', '100000'], '--limit' => ['0', '-1', 'abc', '', '1.5', '9999999']] as $option => $values) {
            foreach ($values as $value) {
                [$code, $output] = $this->prune([$option => $value]);
                $this->assertSame(1, $code, "{$option}={$value}");
                $this->assertStringContainsString("{$option} harus bilangan bulat positif", $output);
            }
        }

        $this->assertFalse($this->isPurged($row));
    }

    public function test_limit_membatasi_baris_per_eksekusi_dan_sisanya_dikerjakan_eksekusi_berikutnya(): void
    {
        $rows = [];
        for ($i = 0; $i < 5; $i++) {
            $rows[] = $this->sentRow(120);
        }

        [, $first] = $this->prune(['--limit' => '2']);
        $this->assertSame(2, FmsOutbox::whereNotNull('pii_purged_at')->count());
        $this->assertStringContainsString('Batas per eksekusi tercapai', $first);

        $this->prune(['--limit' => '2']);
        $this->assertSame(4, FmsOutbox::whereNotNull('pii_purged_at')->count());

        [, $last] = $this->prune(['--limit' => '2']);
        $this->assertSame(5, FmsOutbox::whereNotNull('pii_purged_at')->count());
        $this->assertStringNotContainsString('Batas per eksekusi tercapai', $last, 'tinggal satu: batas tidak tercapai');
    }

    public function test_bongkahan_kecil_membersihkan_semua_baris_tepat_sekali(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->sentRow(120);
        }
        $this->closedRow(120);
        $this->sentRow(10); // belum cukup tua: di tengah bongkahan, tidak boleh ikut

        $report = app(FmsOutboxPruner::class)->run(90, false, 1000, 2);

        $this->assertSame(6, $report->purged);
        $this->assertSame(['terkirim' => 5, 'ditutup' => 1], $report->byStatus);
        $this->assertSame(6, FmsOutbox::whereNotNull('pii_purged_at')->count());
        $this->assertSame(0, app(FmsOutboxPruner::class)->run(90, false, 1000, 2)->purged);
    }

    // ------------------------------------------------------------------------------------------------------ JSON rusak

    public function test_payload_yang_bukan_json_dilaporkan_dibiarkan_dan_tidak_menghalangi_baris_lain(): void
    {
        $broken = $this->sentRow(120);
        DB::table('fms_outbox')->where('id', $broken->id)->update(['payload_json' => '{"buyer":{"name":"Budi Pembeli Uji", rusak']);
        $literalNull = $this->sentRow(120);
        DB::table('fms_outbox')->where('id', $literalNull->id)->update(['payload_json' => 'null']);
        $scalar = $this->closedRow(120);
        DB::table('fms_outbox')->where('id', $scalar->id)->update(['payload_json' => '"Budi Pembeli Uji"']);
        $good = $this->sentRow(120);
        $before = [$this->attributesOf($broken), $this->attributesOf($literalNull), $this->attributesOf($scalar)];

        [$code, $output] = $this->prune();

        $this->assertSame(0, $code, 'payload rusak bukan galat perintah');
        $this->assertStringContainsString('Payload tidak terbaca (bukan JSON), dibiarkan dan perlu diperiksa manual: 3.', $output);
        $this->assertSame($before, [$this->attributesOf($broken), $this->attributesOf($literalNull), $this->attributesOf($scalar)], 'tidak diubah dan tidak ditandai');
        $this->assertTrue($this->isPurged($good), 'baris lain tetap dibersihkan');
        $this->assertStringContainsString('Dibersihkan: 1', $output);
    }

    public function test_payload_valid_tanpa_bidang_pribadi_berisi_ditandai_tanpa_mengubah_byte(): void
    {
        $row = $this->sentRow(120);
        $anonymous = json_encode($this->withCompany($this->fixturePayload((int) $row->transaction_id, 'TRX-UJI-'.$row->transaction_id, 150000, ['buyer' => ['name' => null, 'email' => null]]), false), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        DB::table('fms_outbox')->where('id', $row->id)->update(['payload_json' => $anonymous]);

        $this->prune();

        $after = FmsOutbox::find($row->id);
        $this->assertSame($anonymous, $after->payload_json, 'tidak ada bidang berisi: byte tidak ditulis ulang');
        $this->assertNotNull($after->pii_purged_at, 'tetap ditandai selesai');
    }

    public function test_redact_pada_payload_tanpa_bagian_pembeli_tidak_menambah_bidang(): void
    {
        $result = FmsOutboxPruner::redact('{"order_id":"TRX-1","items":[]}');

        $this->assertSame(['json' => '{"order_id":"TRX-1","items":[]}', 'fields' => 0], $result);
        $this->assertNull(FmsOutboxPruner::redact('bukan json'));
        $this->assertNull(FmsOutboxPruner::redact('"teks"'));
        $this->assertNull(FmsOutboxPruner::redact('12'));
        $this->assertNull(FmsOutboxPruner::redact(''));
    }

    // ----------------------------------------------------------------------------------- yang sudah dibersihkan itu final

    public function test_baris_yang_sudah_dibersihkan_tidak_dapat_dilepas_dikirim_ulang_ditutup_atau_dicoba_lagi(): void
    {
        $admin = $this->adminUser();
        $sent = $this->sentRow(120);
        $closed = $this->closedRow(120);
        $this->prune();
        // Keadaan yang tidak seharusnya ada, tetapi harus tetap aman: baris yang sudah dibersihkan dipaksa berstatus bisa ditindak.
        $stuck = $this->outboxRow(['status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => FmsOutbox::REASON_OVER_LIMIT, 'pii_purged_at' => now()]);
        $failed = $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'pii_purged_at' => now()]);
        $rows = [$sent->id, $closed->id, $stuck->id, $failed->id];
        $before = array_map(fn (int $id) => $this->attributesOf($id), $rows);

        foreach ($rows as $id) {
            $this->assertSame([], FmsOutboxTransitions::actionsFor(FmsOutbox::findOrFail($id)), 'tombol tidak ditawarkan untuk baris yang sudah dibersihkan');

            foreach (FmsTindakanAdmin::AKSI as $action) {
                $result = app(FmsOutboxActions::class)->perform($action, $id, $admin, 'Catatan uji yang sah untuk tindakan ini.', true);

                $this->assertFalse($result->ok, "{$action} pada baris yang sudah dibersihkan");
                $this->assertSame('sudah_dibersihkan', $result->code, $action);
                $this->assertStringContainsString('dibersihkan', $result->message);
            }
        }

        $this->assertSame($before, array_map(fn (int $id) => $this->attributesOf($id), $rows), 'penolakan tanpa efek samping');
        $this->assertSame(0, FmsTindakanAdmin::count(), 'penolakan tidak menulis riwayat');
    }

    public function test_pengirim_tidak_pernah_mengirim_baris_yang_sudah_dibersihkan(): void
    {
        $this->sentRow(120);
        $this->closedRow(120);
        $this->prune();
        $this->enableFmsSync();
        $this->fmsRequests = [];

        $report = app(FmsOutboxSender::class)->run();

        $this->assertSame(0, $report->attempted());
        $this->assertNoFmsRequests();
    }

    // ----------------------------------------------------------------------------------- nol permintaan keluar, privasi

    public function test_berjalan_tanpa_permintaan_http_baik_saklar_mati_maupun_menyala(): void
    {
        foreach ([false, true] as $syncEnabled) {
            $this->sentRow(120);
            $this->closedRow(120);

            if ($syncEnabled) {
                $this->enableFmsSync();
            } else {
                $this->assertFalse(config('fms.sync_enabled'));
            }
            $this->outbound = [];
            $this->fmsRequests = [];

            $this->prune(['--dry-run' => true]);
            [$code] = $this->prune();

            $this->assertSame(0, $code);
            $this->assertSame([], $this->outbound, 'tidak ada permintaan HTTP keluar sama sekali');
            $this->assertNoFmsRequests();
            $this->assertSame($syncEnabled ? 4 : 2, FmsOutbox::whereNotNull('pii_purged_at')->count(), 'pembersihan berjalan terlepas dari saklar pengiriman');
        }
    }

    public function test_keluaran_dan_log_hanya_hitungan_tanpa_data_pembeli_atau_identitas_baris(): void
    {
        $row = $this->sentRow(120);
        $closed = $this->closedRow(120);

        [, $dry] = $this->prune(['--dry-run' => true]);
        [, $real] = $this->prune(['-v' => true]);

        foreach ([$dry, $real] as $output) {
            foreach (['Budi', 'Pembeli', 'budi.uji', '@example.test', 'PT Uji', 'Abadi', '012345678901000', 'TRX-UJI', (string) $row->receipt_number, 'LMS-2027', 'HEMAT10', 'Kursus'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $output, "keluaran memuat '{$forbidden}'");
            }
        }
        $this->assertLogsAreClean(['Budi Pembeli Uji', 'budi.uji@example.test', '012345678901000', 'PT Uji Abadi', $closed->order_id]);
    }

    public function test_galat_database_pada_satu_baris_tidak_menghentikan_yang_lain_dan_log_tanpa_data_pembeli(): void
    {
        $first = $this->sentRow(120);
        $broken = $this->sentRow(120);
        $last = $this->sentRow(120);
        // Menyimpan baris ini selalu gagal seperti galat database sungguhan (deadlock, disk penuh); pesannya memuat data pembeli.
        // Pendengar event hanya hidup di aplikasi tes ini (dispatcher dibuat baru untuk tiap tes).
        FmsOutbox::updating(function (FmsOutbox $row) use ($broken) {
            if ($row->getKey() === $broken->id) {
                throw new \PDOException('SQLSTATE[40001]: Deadlock found; bindings: Budi Pembeli Uji budi.uji@example.test 012345678901000');
            }
        });

        [$code, $output] = $this->prune();

        $this->assertSame(1, $code, 'ada galat: perintah menutup dengan status gagal');
        $this->assertStringContainsString('Galat database pada 1 baris', $output);
        $this->assertTrue($this->isPurged($first), 'sebelum yang gagal: tetap dibersihkan');
        $this->assertTrue($this->isPurged($last), 'sesudah yang gagal: tetap dibersihkan');
        $this->assertFalse($this->isPurged($broken), 'yang gagal tidak setengah jadi (transaksi dibatalkan)');
        $this->assertStringContainsString('Budi Pembeli Uji', (string) FmsOutbox::find($broken->id)->payload_json);
        $this->assertTrue(collect($this->loggedLines)->contains(fn (string $line) => str_contains($line, 'fms.prune_failed')));
        $this->assertStringNotContainsString('Budi', $output);
        $this->assertLogsAreClean(['Budi Pembeli Uji', 'budi.uji@example.test', '012345678901000', 'Deadlock']);
    }

    // -------------------------------------------------------------------------------------- isDue (syarat tanpa database)

    public function test_syarat_retensi_per_baris_tanpa_database(): void
    {
        $cutoff = now()->subDays(90);
        $old = now()->subDays(100);
        $row = fn (array $attributes) => (new FmsOutbox)->forceFill(array_merge(['kind' => 'sale', 'status' => 'terkirim', 'payload_json' => '{"a":1}', 'sent_at' => $old], $attributes));

        $this->assertTrue(FmsOutboxPruner::isDue($row([]), $cutoff));
        $this->assertTrue(FmsOutboxPruner::isDue($row(['status' => 'ditutup', 'sent_at' => null, 'ditutup_at' => $old]), $cutoff));
        $this->assertFalse(FmsOutboxPruner::isDue($row(['pii_purged_at' => now()]), $cutoff), 'sudah dibersihkan');
        $this->assertFalse(FmsOutboxPruner::isDue($row(['kind' => 'review']), $cutoff), 'entri tinjauan');
        $this->assertFalse(FmsOutboxPruner::isDue($row(['payload_json' => '']), $cutoff));
        $this->assertFalse(FmsOutboxPruner::isDue($row(['payload_json' => null]), $cutoff));
        $this->assertFalse(FmsOutboxPruner::isDue($row(['sent_at' => $cutoff]), $cutoff), 'tepat pada batas');
        foreach (['menunggu', 'gagal', 'perlu_ditinjau'] as $status) {
            $this->assertFalse(FmsOutboxPruner::isDue($row(['status' => $status]), $cutoff), $status);
        }
    }
}
