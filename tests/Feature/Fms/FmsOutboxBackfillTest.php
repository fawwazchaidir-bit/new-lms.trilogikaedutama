<?php

namespace Tests\Feature\Fms;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Models\User;
use App\Services\Fms\AccessPeriodSource;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxBackfill;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsOutboxWriter;
use App\Services\Fms\PostPurchasePeriodResolver;
use App\Services\Fms\SalePayloadBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7 (butir d): `php artisan fms:outbox-backfill [--dry-run] [--apply] [--from=YYYY-MM-DD] [--chunk=N]`.
 *
 * Bawaan HANYA MELAPORKAN; --apply menulis. Idempoten (dua kali --apply: nol baris baru). Memakai pembangun payload, alasan, dan
 * penyisipan yang SAMA dengan observer. Periode akses: cabang 1 dari enrollments.expires_at, cabang 2 tanggal bayar + 365 hari
 * DENGAN catatan "perlu persetujuan finance" (baris tidak terkirim sebelum finance menyetujui lewat tombol Lepas). Tidak ada
 * permintaan jaringan, dan keluaran hanya hitungan (tanpa id transaksi, order_id, nama, email, NPWP).
 *
 * "Observer belum terpasang" ditiru dengan melunasi lewat webhook SUNGGUHAN selagi daftar target kosong (observer berjalan tetapi
 * tidak membuat baris), atau dengan membuat transaksi lunas langsung (tanpa pelunasan, jadi tanpa enrollment).
 */
class FmsOutboxBackfillTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NOW = '2027-01-12 07:03:22'; // UTC = 14:03:22 WIB

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC'));
        $this->setUpFms();
        $this->fakeStatefulFms();
        config(['fms.start_at' => '2027-01-01T00:00:00+07:00']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------------------------------------------------------------ pembantu

    /** @return array{0: int, 1: string} */
    private function backfill(array $options = []): array
    {
        $code = Artisan::call('fms:outbox-backfill', $options);

        return [$code, Artisan::output()];
    }

    /** Dilunasi lewat webhook SUNGGUHAN tetapi tanpa baris outbox: meniru transaksi yang lunas sebelum observer terpasang. */
    private function paidBeforeObserver(?User $buyer = null, ?Course $course = null, string $gross = '150000.00'): Transaction
    {
        $buyer ??= $this->makeUser('student');
        $course ??= $this->fmsCourse();
        $targets = config('fms.targets');
        config(['fms.targets' => []]);

        try {
            $trx = $this->checkoutCourse($buyer, $course);
            $this->pay($trx->code, $gross)->assertOk()->assertJson(['result' => 'paid']);
        } finally {
            config(['fms.targets' => $targets]);
        }

        $this->assertSame(0, $this->outboxOf($trx)->count(), 'prasyarat: pelunasan tidak membuat baris outbox');

        return $trx->fresh();
    }

    /** Transaksi lunas langsung (tanpa alur pembayaran): tidak ada enrollment dan tidak ada baris outbox. */
    private function directPaid(User $buyer, ?Course $course, array $attributes = []): Transaction
    {
        $code = $attributes['code'] ?? Transaction::generateCode('TRX');
        $gross = (int) ($attributes['amount'] ?? 150000);

        return Transaction::create(array_merge([
            'user_id' => $buyer->id,
            'course_id' => $course?->id,
            'code' => $code,
            'original_amount' => $gross,
            'amount' => $gross,
            'discount_amount' => 0,
            'status' => 'paid',
            'snap_token' => 'tok-uji',
            'payment_type' => 'bank_transfer',
            'paid_at' => now(),
            'raw_response' => [
                'order_id' => $code,
                'transaction_id' => 'mid-'.substr(md5($code), 0, 8),
                'gross_amount' => number_format($gross, 2, '.', ''),
                'payment_type' => 'bank_transfer',
                'transaction_status' => 'settlement',
            ],
        ], $attributes))->fresh();
    }

    private function snapshot(): array
    {
        return FmsOutbox::query()->orderBy('id')->get()->map(fn (FmsOutbox $row) => $row->getAttributes())->all();
    }

    private function noRequests(): void
    {
        $this->outbound = [];
        $this->fmsRequests = [];
    }

    private function assertNoOutboundRequests(): void
    {
        $this->assertSame([], $this->outbound, 'tidak boleh ada permintaan HTTP keluar sama sekali (juga bukan ke Midtrans)');
        $this->assertSame([], $this->fmsRequests, 'tidak boleh ada permintaan ke FMS');
    }

    // ------------------------------------------------------------------------------------------------------ lapor saja / tulis

    public function test_bawaan_hanya_melapor_dan_tidak_menulis_apa_pun(): void
    {
        $this->paidBeforeObserver();
        $this->paidBeforeObserver();

        [$code, $output] = $this->backfill();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('MODE LAPOR SAJA (bawaan): tidak ada baris ditulis.', $output);
        $this->assertStringContainsString('kandidat (kurang baris untuk setidaknya satu target): 2', $output);
        $this->assertStringContainsString('Baris yang akan dibuat: 4', $output);
        $this->assertStringContainsString('LAPOR SAJA: tidak ada baris ditulis. Jalankan dengan --apply', $output);
        $this->assertSame(0, FmsOutbox::count(), 'lapor saja tidak menulis baris');
        $this->assertSame(0, FmsTindakanAdmin::count());
    }

    public function test_dry_run_sama_dengan_bawaan_dan_tidak_menulis(): void
    {
        $this->paidBeforeObserver();

        [, $default] = $this->backfill();
        [$code, $dry] = $this->backfill(['--dry-run' => true]);

        $this->assertSame(0, $code);
        $this->assertSame(0, FmsOutbox::count());
        $strip = fn (string $text) => preg_replace('/^\[[^\]]+\]/m', '[waktu]', $text);
        $this->assertSame($strip($default), $strip($dry), '--dry-run adalah sinonim eksplisit lapor-saja');
    }

    public function test_apply_dan_dry_run_bersamaan_ditolak_tanpa_menulis(): void
    {
        $this->paidBeforeObserver();

        [$code, $output] = $this->backfill(['--apply' => true, '--dry-run' => true]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Pilih salah satu', $output);
        $this->assertSame(0, FmsOutbox::count());
    }

    public function test_apply_membuat_satu_baris_per_target_dan_laporannya_sama_persis_dengan_yang_ditulis(): void
    {
        $first = $this->paidBeforeObserver();
        $second = $this->paidBeforeObserver();
        $service = app(FmsOutboxBackfill::class);

        $plan = $service->run(false);
        $this->assertSame(0, FmsOutbox::count());
        $done = $service->run(true);

        $this->assertSame(4, FmsOutbox::count());
        foreach ([$first, $second] as $trx) {
            $rows = $this->saleRows($trx);
            $this->assertSame(['produksi', 'staging'], $rows->pluck('target')->sort()->values()->all(), 'satu baris per target');
            foreach ($rows as $row) {
                $this->assertSame(FmsOutbox::DEDUPE_SALE, $row->dedupe_key);
                $this->assertSame((int) $trx->amount, (int) $row->gross_amount);
                $this->assertJson((string) $row->payload_json);
                $this->assertSame(hash('sha256', $row->payload_json), $row->payload_sha256);
                $this->assertSame(0, (int) $row->attempts);
            }
        }

        // Laporan mode lapor = laporan sesudah --apply (kecuali penanda mode): angka yang dilihat admin adalah yang ditulis.
        $planned = (array) $plan;
        $written = (array) $done;
        unset($planned['apply'], $written['apply']);
        $this->assertEquals($planned, $written);
        $this->assertSame($done->byStatus, FmsOutbox::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n)->all());
        $this->assertSame(4, $done->rows);
    }

    public function test_apply_dua_kali_menghasilkan_nol_baris_baru_dan_tidak_mengubah_baris_yang_ada(): void
    {
        $this->paidBeforeObserver();
        $this->paidBeforeObserver();

        [$firstCode, $firstOutput] = $this->backfill(['--apply' => true]);
        $before = $this->snapshot();
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->addHour()); // andaikan dijalankan lagi sejam kemudian
        [$secondCode, $secondOutput] = $this->backfill(['--apply' => true]);

        $this->assertSame(0, $firstCode);
        $this->assertStringContainsString('Dibuat: 4 baris.', $firstOutput);
        $this->assertSame(0, $secondCode);
        $this->assertStringContainsString('Dibuat: 0 baris.', $secondOutput);
        $this->assertStringContainsString('sudah punya baris untuk semua target (dilewati, tidak diubah): 2', $secondOutput);
        $this->assertStringContainsString('kandidat (kurang baris untuk setidaknya satu target): 0', $secondOutput);
        $this->assertSame(4, FmsOutbox::count(), 'dua kali --apply: nol baris baru');
        $this->assertSame($before, $this->snapshot(), 'baris yang sudah ada tidak berubah satu atribut pun (updated_at juga)');

        [, $report] = $this->backfill();
        $this->assertStringContainsString('Baris yang akan dibuat: 0', $report, 'lapor sesudah backfill: tidak ada lagi yang kurang');
    }

    public function test_transaksi_yang_sudah_punya_baris_dilewati_dan_hanya_target_yang_kurang_dibuat(): void
    {
        config(['fms.targets' => ['staging']]);
        $trx = $this->queueSale(); // observer: hanya target staging yang ada saat itu
        $existing = $this->saleRow($trx, 'staging');
        $this->assertCount(1, $this->saleRows($trx));
        $before = $existing->getAttributes();
        config(['fms.targets' => ['staging', 'produksi']]); // target baru ditambahkan sesudahnya

        [$code, $output] = $this->backfill(['--apply' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Baris dibuat: 1', $output);
        $rows = $this->saleRows($trx);
        $this->assertSame(['produksi', 'staging'], $rows->pluck('target')->sort()->values()->all());
        $this->assertSame($before, $rows->firstWhere('target', 'staging')->getAttributes(), 'baris yang sudah ada tidak disentuh');
        $this->assertNotNull($rows->firstWhere('target', 'produksi')->catatan_backfill);
        $this->assertNull($rows->firstWhere('target', 'staging')->catatan_backfill, 'catatan backfill hanya pada baris hasil backfill');
    }

    public function test_banyak_target_menghasilkan_satu_baris_per_target(): void
    {
        config(['fms.targets' => ['staging', 'produksi', 'bayangan']]);
        $trx = $this->paidBeforeObserver();

        $this->backfill(['--apply' => true]);

        $rows = $this->saleRows($trx);
        $this->assertSame(['bayangan', 'produksi', 'staging'], $rows->pluck('target')->sort()->values()->all());
        $this->assertSame(1, $rows->pluck('payload_sha256')->unique()->count(), 'payload yang sama dibekukan untuk semua target');
    }

    // --------------------------------------------------------------------------------------------------------------- cakupan

    public function test_batas_fms_sync_start_at_inklusif_dan_transaksi_sebelumnya_dilewati(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        $before = $this->directPaid($buyer, $course, ['paid_at' => Carbon::parse('2026-12-31 16:59:59', 'UTC')]); // 23.59.59 WIB: sebelum tanggal mulai
        $atStart = $this->directPaid($buyer, $course, ['paid_at' => Carbon::parse('2026-12-31 17:00:00', 'UTC')]); // 00.00.00 WIB: tepat tanggal mulai
        $after = $this->directPaid($buyer, $course, ['paid_at' => Carbon::parse('2027-01-15 03:00:00', 'UTC')]);

        [$code, $output] = $this->backfill(['--apply' => true]);

        $this->assertSame(0, $code);
        $this->assertCount(0, $this->saleRows($before), 'lunas sebelum FMS_SYNC_START_AT: tidak diberi baris');
        $this->assertCount(2, $this->saleRows($atStart), 'tepat pada tanggal mulai: ikut');
        $this->assertCount(2, $this->saleRows($after));
        $this->assertStringContainsString('transaksi lunas sejak 2027-01-01 00:00 WIB', $output);
    }

    public function test_from_hanya_memajukan_batas_dan_tidak_pernah_memundurkannya(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        $beforeStart = $this->directPaid($buyer, $course, ['paid_at' => Carbon::parse('2026-12-31 16:59:59', 'UTC')]);
        $earlyJan = $this->directPaid($buyer, $course, ['paid_at' => Carbon::parse('2027-01-03 03:00:00', 'UTC')]);
        $lastSecond = $this->directPaid($buyer, $course, ['paid_at' => Carbon::parse('2027-01-09 16:59:59', 'UTC')]); // 9 Jan 23.59.59 WIB
        $firstSecond = $this->directPaid($buyer, $course, ['paid_at' => Carbon::parse('2027-01-09 17:00:00', 'UTC')]); // 10 Jan 00.00.00 WIB

        // --from lebih awal dari tanggal mulai: tanggal mulai tetap berlaku (yang lebih akhir menang).
        [, $earlier] = $this->backfill(['--from' => '2026-06-01']);
        $this->assertStringContainsString('transaksi lunas sejak 2027-01-01 00:00 WIB', $earlier);
        $this->assertStringContainsString('Baris yang akan dibuat: 6', $earlier, 'tiga transaksi masuk (bukan yang sebelum 1 Jan)');

        [$code, $output] = $this->backfill(['--from' => '2027-01-10', '--apply' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('transaksi lunas sejak 2027-01-10 00:00 WIB', $output);
        $this->assertStringContainsString('--from 2027-01-10', $output);
        $this->assertCount(0, $this->saleRows($beforeStart));
        $this->assertCount(0, $this->saleRows($earlyJan));
        $this->assertCount(0, $this->saleRows($lastSecond), 'sedetik sebelum --from: dilewati');
        $this->assertCount(2, $this->saleRows($firstSecond), 'tepat pada --from: ikut');
    }

    public function test_waktu_lunas_pasti_dari_settlement_time_bila_paid_at_kosong_bukan_dari_updated_at(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        // paid_at kosong (data lama): paidMoment() memakai settlement_time WIB. updated_at jatuh SESUDAH batas, tetapi lunasnya sebelum.
        $settledBefore = $this->directPaid($buyer, $course, ['paid_at' => null, 'raw_response' => ['order_id' => 'TRX-A', 'transaction_id' => 'mid-a', 'gross_amount' => '150000.00', 'settlement_time' => '2026-12-31 23:00:00']]);
        $settledAfter = $this->directPaid($buyer, $course, ['paid_at' => null, 'raw_response' => ['order_id' => 'TRX-B', 'transaction_id' => 'mid-b', 'gross_amount' => '150000.00', 'settlement_time' => '2027-01-02 10:00:00']]);

        [$code, $output] = $this->backfill(['--apply' => true]);

        $this->assertSame(0, $code);
        $this->assertCount(0, $this->saleRows($settledBefore), 'settlement_time 31 Des 23.00 WIB: sebelum tanggal mulai walau updated_at sesudahnya');
        $this->assertCount(2, $this->saleRows($settledAfter));
        $this->assertStringContainsString('di luar cakupan sesudah pemeriksaan waktu lunas: 1', $output);
    }

    #[DataProvider('invalidFromValues')]
    public function test_from_yang_tidak_sah_ditolak_tanpa_menulis(string $value): void
    {
        $this->paidBeforeObserver();

        [$code, $output] = $this->backfill(['--from' => $value, '--apply' => true]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('--from harus tanggal WIB berformat YYYY-MM-DD yang sah', $output);
        $this->assertSame(0, FmsOutbox::count());
    }

    public static function invalidFromValues(): array
    {
        return [
            'bulan 13' => ['2027-13-01'],
            'tanggal tidak ada di kalender' => ['2027-02-31'],
            'bukan tanggal' => ['kemarin'],
            'tanpa nol di depan' => ['2027-1-1'],
            'kosong' => [''],
            'dengan jam' => ['2027-01-01 10:00'],
        ];
    }

    public function test_chunk_di_luar_1_sampai_1000_ditolak(): void
    {
        $this->paidBeforeObserver();

        foreach (['0', '1001', '-5', 'abc', ''] as $value) {
            [$code, $output] = $this->backfill(['--chunk' => $value, '--apply' => true]);
            $this->assertSame(1, $code, "--chunk={$value}");
            $this->assertStringContainsString('--chunk harus bilangan bulat 1 sampai 1000', $output);
        }

        $this->assertSame(0, FmsOutbox::count());
    }

    public function test_transaksi_rp_0_dan_yang_belum_lunas_dilewati_sedangkan_status_success_ikut(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        $free = $this->directPaid($buyer, $course, ['amount' => 0, 'original_amount' => 150000, 'discount_amount' => 150000]);
        $skipped = [];
        foreach (['pending', 'failed', 'expired', 'cancelled'] as $status) {
            $skipped[$status] = $this->directPaid($buyer, $course, ['status' => $status]);
        }
        $success = $this->directPaid($buyer, $course, ['status' => 'success']);

        [$code, $output] = $this->backfill(['--apply' => true]);

        $this->assertSame(0, $code);
        $this->assertCount(0, $this->saleRows($free), 'Rp 0 tidak dikirim dan tidak ada kwitansi');
        foreach ($skipped as $status => $trx) {
            $this->assertCount(0, $this->saleRows($trx), "status {$status}: belum lunas, tidak diberi baris");
        }
        $this->assertCount(2, $this->saleRows($success), "status 'success' termasuk lunas");
        $this->assertStringContainsString('Transaksi lunas bernominal > 0 pada jendela waktu: 1', $output);
    }

    public function test_tanpa_target_yang_dikonfigurasi_tidak_melakukan_apa_apa(): void
    {
        $this->paidBeforeObserver();
        config(['fms.targets' => []]);

        [$code, $output] = $this->backfill(['--apply' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Tidak ada target yang dikonfigurasi', $output);
        $this->assertSame(0, FmsOutbox::count());
    }

    // ------------------------------------------------------------------------------------------------------ payload sama

    public function test_payload_hasil_backfill_sama_dengan_payload_observer_untuk_transaksi_serupa(): void
    {
        $course = $this->fmsCourse();
        $observed = $this->checkoutCourse($this->makeUser('student'), $course);
        $this->pay($observed->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $late = $this->paidBeforeObserver($this->makeUser('student'), $course);

        $this->backfill(['--apply' => true]);

        $observerRow = $this->saleRow($observed);
        $backfillRow = $this->saleRow($late);
        $a = $this->payloadOf($observerRow);
        $b = $this->payloadOf($backfillRow);
        $this->assertSame(array_keys($a), array_keys($b), 'urutan kunci payload sama');
        foreach (['lms_transaction_id', 'order_id', 'midtrans_transaction_id', 'buyer'] as $identity) {
            unset($a[$identity], $b[$identity]);
        }
        $this->assertSame($a, $b, 'isi payload sama (selain identitas transaksi dan pembeli): periode, nominal, kode produk, judul');
        $this->assertSame($late->id, $this->payloadOf($backfillRow)['lms_transaction_id']);
        $this->assertSame($late->code, $backfillRow->order_id, 'order_id = kode yang dibayar');
        $this->assertSame(hash('sha256', $backfillRow->payload_json), $backfillRow->payload_sha256);
        $this->assertNull($observerRow->catatan_backfill, 'baris observer tidak membawa catatan backfill');
        $this->assertNotNull($backfillRow->catatan_backfill);
    }

    public function test_bundle_terbagi_dengan_jumlah_net_sama_dengan_gross_dan_sama_dengan_observer(): void
    {
        $courses = [$this->fmsCourse(), $this->fmsCourse(), $this->fmsCourse()];
        $bundle = $this->fmsBundle($courses, 100000, 'paket-tiga');
        $observed = $this->checkoutBundle($this->makeUser('student'), $bundle);
        $this->pay($observed->code, '100000.00')->assertOk();

        $targets = config('fms.targets');
        config(['fms.targets' => []]);
        $late = $this->checkoutBundle($this->makeUser('student'), $bundle);
        $this->pay($late->code, '100000.00')->assertOk();
        config(['fms.targets' => $targets]);

        $this->backfill(['--apply' => true]);

        $a = $this->payloadOf($this->saleRow($observed));
        $b = $this->payloadOf($this->saleRow($late));
        $this->assertCount(3, $b['items']);
        $this->assertSame(100000, array_sum(array_column($b['items'], 'net_amount')), 'jumlah net_amount = gross_amount');
        $this->assertSame(100000, $b['gross_amount']);
        $this->assertSame($a['items'], $b['items'], 'pembagian bundle dan periode sama dengan yang dibekukan observer');
    }

    // ------------------------------------------------------------------------------------------------------------- periode

    public function test_cabang_1_periode_diturunkan_dari_enrollment_bila_belum_berubah_sejak_pembelian(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse(['access_duration_days' => 365]);
        $trx = $this->paidBeforeObserver($buyer, $course);
        $enrollment = Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->firstOrFail();

        [$code, $output] = $this->backfill(['--apply' => true]);

        $this->assertSame(0, $code);
        $rows = $this->saleRows($trx);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(FmsOutbox::STATUS_PENDING, $row->status, 'periode dapat diturunkan: langsung antre');
            $this->assertNull($row->alasan_kode);
            $this->assertNotNull($row->next_attempt_at);
            $item = $this->payloadOf($row)['items'][0];
            $this->assertSame($enrollment->expires_at->getTimestamp(), Carbon::parse($item['access_end'])->getTimestamp(), 'access_end = enrollments.expires_at');
            $this->assertSame($enrollment->expires_at->copy()->subDays(365)->getTimestamp(), Carbon::parse($item['access_start'])->getTimestamp(), 'access_start = access_end - durasi');
            $this->assertStringStartsWith('Backfill: ', (string) $row->catatan_backfill);
            $this->assertStringContainsString(PostPurchasePeriodResolver::NOTE_DERIVED, (string) $row->catatan_backfill);
            $this->assertStringNotContainsString('perlu persetujuan finance', (string) $row->catatan_backfill);
        }
        $this->assertStringContainsString('diturunkan dari enrollment 1; cadangan', $output);
    }

    public function test_cabang_2_periode_cadangan_paid_at_sampai_paid_at_plus_365_hari_perlu_persetujuan_finance(): void
    {
        $trx = $this->directPaid($this->makeUser('student'), $this->fmsCourse()); // tanpa enrollment: periode tidak dapat diturunkan
        $paid = $trx->paidMoment()->copy()->startOfSecond();

        [$code, $output] = $this->backfill(['--apply' => true]);

        $this->assertSame(0, $code);
        $rows = $this->saleRows($trx);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status, 'periode cadangan: tidak boleh terkirim tanpa persetujuan finance');
            $this->assertSame(FmsOutbox::REASON_ACCESS_PERIOD_MISSING, $row->alasan_kode);
            $this->assertNull($row->next_attempt_at);
            $this->assertStringContainsString('perlu persetujuan finance', (string) $row->catatan_backfill);
            $this->assertStringContainsString(PostPurchasePeriodResolver::NOTE_FALLBACK, (string) $row->catatan_backfill);
            $item = $this->payloadOf($row)['items'][0];
            $this->assertSame($paid->getTimestamp(), Carbon::parse($item['access_start'])->getTimestamp(), 'access_start = tanggal bayar');
            $this->assertSame($paid->copy()->addDays(365)->getTimestamp(), Carbon::parse($item['access_end'])->getTimestamp(), 'access_end = tanggal bayar + 365 hari');
        }
        $this->assertStringContainsString('cadangan tanggal bayar + 365 hari (perlu persetujuan finance) 1', $output);
    }

    public function test_pembelian_yang_bukan_yang_terakhir_memakai_periode_cadangan_sedangkan_yang_terakhir_diturunkan(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        $first = $this->paidBeforeObserver($buyer, $course);
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->addDays(5));
        $second = $this->paidBeforeObserver($buyer, $course); // perpanjangan: expires_at sekarang mencerminkan pembelian ini

        $this->backfill(['--apply' => true]);

        $this->assertSame(FmsOutbox::REASON_ACCESS_PERIOD_MISSING, $this->saleRow($first)->alasan_kode, 'expires_at sudah bergeser oleh pembelian berikutnya: tidak dapat diturunkan');
        $this->assertSame(FmsOutbox::STATUS_PENDING, $this->saleRow($second)->status);
    }

    public function test_baris_periode_cadangan_dilepas_dengan_persetujuan_lalu_terkirim_lewat_fms_tiruan(): void
    {
        $derived = $this->paidBeforeObserver();
        $fallback = $this->directPaid($this->makeUser('student'), $this->fmsCourse());
        $this->backfill(['--apply' => true]);
        $admin = $this->adminUser();
        $row = $this->saleRow($fallback);

        $refused = app(FmsOutboxActions::class)->perform('lepas', $row->id, $admin, 'Mencoba melepas tanpa menyetujui periode.');
        $this->assertFalse($refused->ok);
        $this->assertSame('perlu_persetujuan_periode', $refused->code, 'periode cadangan wajib disetujui eksplisit (kontrak bagian 7)');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->fresh()->status);

        $released = app(FmsOutboxActions::class)->perform('lepas', $row->id, $admin, 'Finance menyetujui periode cadangan untuk transaksi ini.', true);
        $this->assertTrue($released->ok, $released->message);

        $this->enableFmsSync(['staging']);
        $this->fmsRequests = [];
        $report = app(FmsOutboxSender::class)->run();

        $this->assertSame(2, $report->sent, 'baris berperiode turunan dan baris cadangan yang disetujui sama-sama terkirim');
        $this->assertSame(FmsOutbox::STATUS_SENT, $this->saleRow($derived)->status);
        $this->assertSame(FmsOutbox::STATUS_SENT, $row->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $this->saleRow($fallback, 'produksi')->status, 'target lain yang belum dilepas tetap ditahan');
        $this->assertSame(2, $this->fmsReceiptCount('staging'));
        $paid = $fallback->paidMoment()->copy()->startOfSecond();
        $body = collect($this->fmsRequests)->map(fn (array $entry) => json_decode($entry['request']->body(), true))->firstWhere('lms_transaction_id', $fallback->id);
        $this->assertSame($paid->copy()->addDays(365)->getTimestamp(), Carbon::parse($body['items'][0]['access_end'])->getTimestamp());
    }

    // ----------------------------------------------------------------------------------------------------------------- alasan

    public function test_pembayaran_manual_menjadi_perlu_ditinjau_manual_payment(): void
    {
        $trx = $this->directPaid($this->makeUser('student'), $this->fmsCourse(), ['payment_type' => 'manual']);

        [, $output] = $this->backfill(['--apply' => true]);

        $this->assertCount(2, $this->saleRows($trx));
        foreach ($this->saleRows($trx) as $row) {
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
            $this->assertSame(FmsOutbox::REASON_MANUAL_PAYMENT, $row->alasan_kode, 'MANUAL_PAYMENT berprioritas di atas ACCESS_PERIOD_MISSING');
            $this->assertStringContainsString('MANUAL_PAYMENT', (string) $row->alasan_catatan);
            $this->assertStringContainsString('ACCESS_PERIOD_MISSING', (string) $row->alasan_catatan, 'semua alasan dicatat');
            $this->assertNull($row->next_attempt_at);
        }
        $this->assertStringContainsString('MANUAL_PAYMENT 2', $output);
    }

    public function test_alasan_lain_over_limit_kode_produk_kosong_tanda_d3_dan_pembayaran_ganda(): void
    {
        $buyer = $this->makeUser('student');
        $over = $this->directPaid($buyer, $this->fmsCourse(['price' => 6000000]), ['amount' => 6000000]);
        $noCode = $this->directPaid($buyer, $this->fmsCourse(['fms_product_code' => null]));
        $flagged = $this->directPaid($buyer, $this->fmsCourse(), ['needs_review_at' => now(), 'needs_review_note' => 'Nominal tidak cocok, ditandai uji.']);
        $duplicate = $this->directPaid($buyer, $this->fmsCourse());
        TransactionCode::create(['transaction_id' => $duplicate->id, 'code' => 'TRX-KODE-GANDA-UJI', 'amount' => 150000, 'discount_amount' => 0, 'settled_at' => now(), 'settled_outcome' => TransactionCode::OUTCOME_DUPLICATE]);

        [$code, $output] = $this->backfill(['--apply' => true]);

        $this->assertSame(0, $code);
        $expected = [
            [$over, FmsOutbox::REASON_OVER_LIMIT],
            [$noCode, FmsOutbox::REASON_PRODUCT_CODE_MISSING],
            [$flagged, FmsOutbox::REASON_NEEDS_REVIEW],
            [$duplicate, FmsOutbox::REASON_DUPLICATE_PAYMENT],
        ];
        foreach ($expected as [$trx, $reason]) {
            $this->assertCount(2, $this->saleRows($trx), $reason);
            foreach ($this->saleRows($trx) as $row) {
                $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status, $reason);
                $this->assertSame($reason, $row->alasan_kode);
                $this->assertNull($row->next_attempt_at, 'tidak dikirim sebelum finance menindak');
            }
        }
        foreach ([FmsOutbox::REASON_OVER_LIMIT, FmsOutbox::REASON_PRODUCT_CODE_MISSING, FmsOutbox::REASON_NEEDS_REVIEW, FmsOutbox::REASON_DUPLICATE_PAYMENT] as $reason) {
            $this->assertStringContainsString("{$reason} 2", $output);
        }
    }

    // --------------------------------------------------------------------------------------------------------- data cacat

    public function test_data_cacat_tidak_melempar_dan_menjadi_perlu_ditinjau(): void
    {
        $buyer = $this->makeUser('student');
        $bundle = $this->fmsBundle([$this->fmsCourse(), $this->fmsCourse()], 150000, 'paket-akan-dihapus');
        $orphan = $this->directPaid($buyer, null, ['bundle_id' => $bundle->id]);
        $bundle->delete(); // bundle terhapus sesudah dibeli (transactions.bundle_id: nullOnDelete)
        $this->assertNull($orphan->fresh()->bundle_id, 'prasyarat: transaksi masih ada, tanpa bundle');
        $weird = $this->directPaid($buyer, $this->fmsCourse(), ['raw_response' => ['order_id' => ['bukan', 'teks'], 'gross_amount' => 'abc', 'transaction_id' => ['x']]]);
        $noRaw = $this->directPaid($buyer, $this->fmsCourse(), ['raw_response' => null]);

        [$code, $output] = $this->backfill(['--apply' => true]);

        $this->assertSame(0, $code, 'data cacat bukan galat perintah');
        $this->assertStringContainsString('Galat: 0', $output);
        $this->assertCount(2, $this->saleRows($orphan));
        foreach ($this->saleRows($orphan) as $row) {
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
            $this->assertSame(FmsOutbox::REASON_PRODUCT_CODE_MISSING, $row->alasan_kode);
            $this->assertNull($row->payload_json, 'bundle terhapus: payload tidak dapat disusun');
            $this->assertNull($row->payload_sha256);
            $this->assertSame((int) $orphan->amount, (int) $row->gross_amount, 'nominal tetap dicatat supaya finance melihat uangnya');
        }
        foreach ([$weird, $noRaw] as $trx) {
            $this->assertCount(2, $this->saleRows($trx));
            foreach ($this->saleRows($trx) as $row) {
                $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
                $this->assertStringContainsString('GROSS_AMOUNT_INVALID', (string) $row->alasan_catatan, 'nominal Midtrans tidak terbaca: dicatat, bukan galat');
            }
        }
        $this->assertStringContainsString('tanpa payload 1', $output);
    }

    public function test_galat_saat_menyusun_payload_menjadi_perlu_ditinjau_dan_tidak_menjatuhkan_perintah(): void
    {
        $trx = $this->directPaid($this->makeUser('student'), $this->fmsCourse());
        $this->app->bind(SalePayloadBuilder::class, fn ($app) => new class($app->make(\App\Services\Fms\AccessPeriodCalculator::class)) extends SalePayloadBuilder
        {
            public function buildUsing(Transaction $transaction, AccessPeriodSource $periods): \App\Services\Fms\SalePayloadResult
            {
                throw new \RuntimeException('galat uji untuk pembeli.rahasia@example.test');
            }
        });

        [$code, $output] = $this->backfill(['--apply' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Galat: 0', $output);
        $this->assertCount(2, $this->saleRows($trx));
        foreach ($this->saleRows($trx) as $row) {
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
            $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $row->alasan_kode);
            $this->assertStringContainsString('galat data', (string) $row->alasan_catatan);
            $this->assertStringNotContainsString('pembeli.rahasia@example.test', (string) $row->alasan_catatan, 'pesan galat tidak disalin ke catatan');
        }
        $this->assertLogsAreClean(['pembeli.rahasia@example.test']);
    }

    // ----------------------------------------------------------------------------------------------------- bongkahan, galat

    public function test_bongkahan_kecil_tetap_memproses_semua_kandidat_tepat_sekali(): void
    {
        $transactions = [];
        for ($i = 0; $i < 5; $i++) {
            $transactions[] = $this->paidBeforeObserver();
        }

        [$code, $output] = $this->backfill(['--apply' => true, '--chunk' => '2']);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('kandidat (kurang baris untuk setidaknya satu target): 5', $output);
        $this->assertSame(10, FmsOutbox::count());
        foreach ($transactions as $trx) {
            $this->assertCount(2, $this->saleRows($trx), 'tiap transaksi tepat dua baris (satu per target)');
        }
    }

    public function test_galat_database_pada_satu_transaksi_tidak_menghentikan_yang_lain_dan_perintah_gagal(): void
    {
        $buyer = $this->makeUser('student');
        $first = $this->directPaid($buyer, $this->fmsCourse());
        $broken = $this->directPaid($buyer, $this->fmsCourse());
        $third = $this->directPaid($buyer, $this->fmsCourse());
        $failId = $broken->id;
        $this->app->bind(FmsOutboxWriter::class, fn ($app) => new class($app->make(SalePayloadBuilder::class), $failId) extends FmsOutboxWriter
        {
            public function __construct(SalePayloadBuilder $builder, private int $failId)
            {
                parent::__construct($builder);
            }

            public function recordBackfill(Transaction $transaction, AccessPeriodSource $periods): int
            {
                if ($transaction->getKey() === $this->failId) {
                    throw new \PDOException('SQLSTATE[40001]: Deadlock found; bindings: Pembeli Rahasia pembeli.rahasia@example.test');
                }

                return parent::recordBackfill($transaction, $periods);
            }
        });

        [$code, $output] = $this->backfill(['--apply' => true]);

        $this->assertSame(1, $code, 'ada galat: perintah menutup dengan status gagal');
        $this->assertStringContainsString('Galat: 1', $output);
        $this->assertStringNotContainsString('Pembeli Rahasia', $output);
        $this->assertCount(2, $this->saleRows($first), 'transaksi sebelum yang gagal tetap diproses');
        $this->assertCount(0, $this->saleRows($broken), 'yang gagal tidak meninggalkan baris setengah jadi');
        $this->assertCount(2, $this->saleRows($third), 'transaksi sesudah yang gagal tetap diproses');
        $this->assertTrue(collect($this->loggedLines)->contains(fn (string $line) => str_contains($line, 'fms.backfill_failed')), 'galat dicatat');
        $this->assertLogsAreClean(['Pembeli Rahasia', 'pembeli.rahasia@example.test', 'Deadlock']);
    }

    // ------------------------------------------------------------------------------------------------ privasi, tanpa jaringan

    public function test_keluaran_hanya_hitungan_tanpa_nama_email_npwp_kode_atau_nominal_transaksi(): void
    {
        $buyer = $this->makeUser('student');
        $buyer->forceFill(['name' => 'Budi Rahasia Pembeli', 'email' => 'budi.rahasia@example.test'])->save();
        $trx = $this->directPaid($buyer, $this->fmsCourse(), [
            'amount' => 187654, 'invoice_requested' => true,
            'company_name' => 'PT Rahasia Abadi', 'company_npwp' => '012345678901000',
        ]);

        [$planCode, $plan] = $this->backfill();
        [$applyCode, $apply] = $this->backfill(['--apply' => true]);

        $this->assertSame([0, 0], [$planCode, $applyCode]);
        $payload = $this->payloadOf($this->saleRow($trx));
        $this->assertSame('Budi Rahasia Pembeli', $payload['buyer']['name'], 'prasyarat: payload beku memang memuat data pembeli');
        foreach ([$plan, $apply] as $output) {
            foreach (['Budi', 'Rahasia', 'budi.rahasia', '@example.test', 'PT ', 'Abadi', '01.234.567', '012345678901000', '187654', '187.654', $trx->code] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $output, "keluaran memuat '{$forbidden}'");
            }
        }
        $this->assertLogsAreClean(['Budi Rahasia', 'budi.rahasia@example.test', '012345678901000']);
    }

    public function test_tidak_ada_permintaan_http_saat_saklar_pengiriman_mati(): void
    {
        $this->paidBeforeObserver();
        $this->directPaid($this->makeUser('student'), $this->fmsCourse());
        $this->assertFalse(config('fms.sync_enabled'));
        $this->noRequests();

        $this->backfill();
        $this->backfill(['--apply' => true]);
        $this->backfill(['--apply' => true]);

        $this->assertNoOutboundRequests();
        $this->assertSame(4, FmsOutbox::count());
    }

    public function test_saklar_menyala_diperingatkan_tetapi_backfill_tetap_tidak_mengirim_apa_pun(): void
    {
        $this->paidBeforeObserver();
        $this->enableFmsSync();
        $this->noRequests();

        [$code, $output] = $this->backfill(['--apply' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('FMS_SYNC_ENABLED menyala', $output);
        $this->assertStringContainsString('SEBELUM pengiriman dinyalakan', $output);
        $this->assertNoOutboundRequests();
        $this->assertSame(2, FmsOutbox::count());
        foreach (FmsOutbox::all() as $row) {
            $this->assertSame(FmsOutbox::STATUS_PENDING, $row->status, 'baris diantrekan; yang mengirim hanya fms:send-outbox');
            $this->assertSame(0, (int) $row->attempts);
        }
    }

    public function test_saklar_mati_tidak_menampilkan_peringatan(): void
    {
        $this->paidBeforeObserver();

        [, $output] = $this->backfill();

        $this->assertStringNotContainsString('FMS_SYNC_ENABLED menyala', $output);
    }
}
