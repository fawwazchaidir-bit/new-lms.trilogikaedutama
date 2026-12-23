<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\User;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSchema;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsOutboxWriter;
use App\Services\Fms\FmsSendReport;
use App\Services\Fms\FmsTargetHold;
use App\Support\FmsConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7bSchema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7b (L7-1, MAYOR audit #50): kredensial yang ditolak FMS (401 AUTH_FAILED atau 403) TIDAK boleh lagi menghanguskan satu baris per
 * menit. Rancangan "baris penanda": baris pertama yang ditolak tetap 'gagal' (kontrak bagian 3 dan tes lama mengunci itu) dan
 * menyimpan sidik jari konfigurasi target; selama ada baris 'gagal' bersidik sama dengan konfigurasi SEKARANG target itu ditahan
 * (nol permintaan, baris lain tetap menunggu, target lain berjalan terus). Lepas otomatis saat URL, Key ID, atau rahasia berubah,
 * atau lewat "Coba lagi" atau "Tutup" pada baris penanda.
 *
 * FMS adalah Http::fake yang menjawab sesuai skenario; tidak ada jaringan sungguhan. Baris dibuat lewat alur nyata (webhook Midtrans
 * palsu) di tes dasar, dan langsung (outboxRow) di skenario panjang supaya ratusan menit dapat disimulasikan.
 */
class FmsAuthHoldTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7bSchema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NOTE = 'Kredensial sudah diperbaiki, coba lagi.';

    private int $sequence = 910000;

    private ?User $admin = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7bSchema();
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeFms();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------------------------------------------------------ pembantu

    private function sendOutbox(?int $limit = null, array $only = [], bool $dry = false): FmsSendReport
    {
        return app(FmsOutboxSender::class)->run($limit, $only, $dry);
    }

    /** Satu "menit" cron: waktu maju semenit, lalu pengirim berjalan. */
    private function nextMinute(): FmsSendReport
    {
        Carbon::setTestNow(now()->addMinute());

        return $this->sendOutbox();
    }

    /** @param  callable(Request, string, int): mixed  $responder */
    private function respond(callable $responder): void
    {
        $this->fmsResponder = \Closure::fromCallable($responder);
    }

    private function answerAuthFailed(string $target = 'staging'): void
    {
        $this->respond(fn (Request $request, string $t) => $t === $target ? Http::response(['error' => ['code' => 'AUTH_FAILED', 'message' => 'x']], 401) : self::created());
    }

    private function answerCreated(): void
    {
        $this->respond(fn () => self::created());
    }

    private function admin(): User
    {
        return $this->admin ??= $this->adminUser();
    }

    /** Baris penjualan menunggu langsung (tanpa transaksi nyata): id naik, jadi urutan kirim terjamin. */
    private function pendingRow(string $target = 'staging', array $attributes = []): FmsOutbox
    {
        return $this->outboxRow(array_merge([
            'transaction_id' => ++$this->sequence,
            'target' => $target,
            'status' => FmsOutbox::STATUS_PENDING,
            'alasan_kode' => null,
            'alasan_catatan' => null,
            'next_attempt_at' => null,
        ], $attributes));
    }

    /** @return list<FmsOutbox> */
    private function pendingRows(int $count, string $target = 'staging'): array
    {
        return array_map(fn () => $this->pendingRow($target), range(1, $count));
    }

    /** @return array<string, int> status => jumlah baris sale target ini */
    private function statusCounts(string $target = 'staging'): array
    {
        $counts = FmsOutbox::sales()->where('target', $target)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)->all();
        ksort($counts);

        return $counts;
    }

    private function requestsTo(string $target = 'staging'): int
    {
        return count(array_filter($this->fmsRequests, fn (array $entry) => $entry['target'] === $target));
    }

    private function stored(FmsOutbox $row): array
    {
        return (array) DB::table('fms_outbox')->find($row->id);
    }

    private function perform(string $action, FmsOutbox $row, string $note = self::NOTE): \App\Services\Fms\ActionResult
    {
        return app(FmsOutboxActions::class)->perform($action, $row->id, $this->admin(), $note);
    }

    private function marker(string $target = 'staging'): ?FmsOutbox
    {
        return FmsOutbox::sales()->where('target', $target)->where('status', FmsOutbox::STATUS_FAILED)->whereNotNull('sidik_kredensial')->orderBy('id')->first();
    }

    // ------------------------------------------------------------------------------------------------------------- penahanan

    public function test_401_auth_failed_menghanguskan_tepat_satu_baris_lalu_menahan_target_dan_baris_lain_tetap_menunggu(): void
    {
        $buyer = $this->makeUser('student');
        $sales = [$this->queueSale('150000.00', [], $buyer), $this->queueSale('150000.00', [], $buyer), $this->queueSale('150000.00', [], $buyer), $this->queueSale('150000.00', [], $buyer)];
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();

        $first = $this->sendOutbox();

        $this->assertSame(1, $first->failed, 'baris pertama ditolak: gagal (kontrak bagian 3)');
        $this->assertSame(['gagal' => 1, 'menunggu' => 3], $this->statusCounts());
        $marker = $this->marker();
        $this->assertNotNull($marker);
        $this->assertSame($this->saleRow($sales[0], 'staging')->id, $marker->id, 'penanda = baris yang pertama ditolak');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', (string) $marker->sidik_kredensial);
        $this->assertSame(FmsConfig::credentialFingerprint('staging'), $marker->sidik_kredensial);
        $this->assertSame(401, $marker->last_http_status);
        $this->assertSame('AUTH_FAILED', $marker->last_reason);
        $this->assertStringContainsString('HTTP 401', (string) $marker->alasan_catatan, 'awalan lama dipertahankan');
        $this->assertStringContainsString('Target ini ditahan', (string) $marker->alasan_catatan);
        $this->assertSame(1, $this->requestsTo('staging'));
        $this->assertArrayHasKey('staging', $first->halted);

        // Delapan menit berikutnya: nol permintaan, tidak ada baris baru yang hangus, semua tetap menunggu tanpa percobaan.
        for ($minute = 1; $minute <= 8; $minute++) {
            $report = $this->nextMinute();

            $this->assertSame(0, $report->attempted(), "menit {$minute}");
            $this->assertArrayHasKey('staging', $report->suspended);
            $this->assertSame([], $report->activeTargets());
        }

        $this->assertSame(1, $this->requestsTo('staging'), 'kredensial salah tidak membuat permintaan baru sama sekali');
        $this->assertSame(['gagal' => 1, 'menunggu' => 3], $this->statusCounts());
        $untouched = FmsOutbox::sales()->where('target', 'staging')->withStatus(FmsOutbox::STATUS_PENDING)->get();
        $this->assertCount(3, $untouched);
        foreach ($untouched as $row) {
            $this->assertSame(0, (int) $row->attempts, 'tidak diklaim dan tidak dicoba');
            $this->assertNull($row->locked_until);
            $this->assertNull($row->sidik_kredensial);
        }
    }

    #[DataProvider('markerResponses')]
    public function test_penolakan_kredensial_menjadi_penanda_dan_menahan_target(int $status, ?string $code): void
    {
        $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        $this->respond(fn () => $code === null ? Http::response('', $status) : Http::response(['error' => ['code' => $code, 'message' => 'x']], $status));

        $report = $this->sendOutbox();

        $this->assertSame(1, $report->failed);
        $this->assertSame(1, $this->requestsTo());
        $marker = $this->marker();
        $this->assertNotNull($marker, "{$status} {$code}");
        $this->assertSame($status, $marker->last_http_status);
        $this->assertStringContainsString('target ditahan', (string) $report->halted['staging']);
        $this->assertStringStartsWith('kredensial ditolak FMS (HTTP '.$status.')', (string) $report->halted['staging'], 'awalan teks lama dipertahankan');

        $this->nextMinute();
        $this->assertSame(1, $this->requestsTo(), 'menit berikutnya ditahan');
        $this->assertSame(['gagal' => 1, 'menunggu' => 2], $this->statusCounts());
    }

    /** @return array<string, array{0: int, 1: ?string}> */
    public static function markerResponses(): array
    {
        return [
            '401 AUTH_FAILED' => [401, 'AUTH_FAILED'],
            '401 tanpa kode (mis. dari proksi)' => [401, null],
            '401 kode lain yang tidak dikenal' => [401, 'UNKNOWN_KEY'],
            '403 FORBIDDEN' => [403, 'FORBIDDEN'],
            '403 FORBIDDEN_IP' => [403, 'FORBIDDEN_IP'],
        ];
    }

    #[DataProvider('nonMarkerResponses')]
    public function test_kegagalan_selain_kredensial_tidak_membuat_penanda_dan_tidak_menahan(string $kind, int $status, ?string $code): void
    {
        $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        $this->respond(function (Request $request) use ($kind, $status, $code) {
            if ($kind === 'timeout') {
                throw self::timeoutError($request);
            }

            return Http::response(['error' => ['code' => $code, 'message' => 'x']], $status);
        });

        $this->sendOutbox();

        $this->assertSame(0, FmsOutbox::whereNotNull('sidik_kredensial')->count(), "{$kind} {$status} {$code}: tanpa sidik");
        $this->assertNull(FmsTargetHold::activeFor(['staging'])['staging'] ?? null, 'tidak ada penahanan');

        Carbon::setTestNow(now()->addHours(2));
        $report = $this->sendOutbox();
        $this->assertSame([], $report->suspended, 'eksekusi berikutnya tidak menahan');
        $this->assertGreaterThan(0, $this->requestsTo(), 'pengiriman berjalan seperti biasa (retry atau baris lain)');
    }

    /** @return array<string, array{0: string, 1: int, 2: ?string}> */
    public static function nonMarkerResponses(): array
    {
        return [
            '401 TIMESTAMP_SKEW' => ['http', 401, 'TIMESTAMP_SKEW'],
            '401 NONCE_REPLAYED' => ['http', 401, 'NONCE_REPLAYED'],
            '400 permintaan salah' => ['http', 400, 'IDEMPOTENCY_KEY_INVALID'],
            // L-7c (U-38 = YA): 404 (juga 405 dan 3xx) kini MENAHAN target seperti kredensial salah, jadi bukan lagi kasus "tidak menahan".
            // Pengganti yang lebih ketat ada di FmsUrlHoldTest (404 NOT_FOUND, 405, 301, 302, 307, 308: satu penanda, target ditahan).
            '413 terlalu besar' => ['http', 413, 'PAYLOAD_TOO_LARGE'],
            '422 ditolak data' => ['http', 422, 'VALIDATION_FAILED'],
            '409 konflik' => ['http', 409, 'LMS_TRANSACTION_CONFLICT'],
            '429 batas laju' => ['http', 429, 'RATE_LIMITED'],
            '500 galat server' => ['http', 500, 'INTERNAL'],
            '503 tidak tersedia' => ['http', 503, 'UNAVAILABLE'],
            'timeout' => ['timeout', 0, null],
        ];
    }

    public function test_401_timestamp_skew_dan_nonce_replayed_tetap_dicoba_lagi_dan_tidak_menjadi_gagal(): void
    {
        $rows = $this->pendingRows(2);
        $this->enableFmsSync(['staging']);

        foreach (['TIMESTAMP_SKEW', 'NONCE_REPLAYED'] as $code) {
            $this->respond(fn () => Http::response(['error' => ['code' => $code, 'message' => 'x']], 401));
            $report = $this->sendOutbox();

            $this->assertSame(2, $report->retry, $code.': kedua baris dijadwalkan ulang (pemutus baru bekerja pada 3 gangguan beruntun)');
            $this->assertSame(0, $report->failed, $code);
            $this->assertSame([], $report->suspended);
            $this->assertSame([FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_PENDING], array_map(fn (FmsOutbox $row) => $row->fresh()->status, $rows), $code);
            Carbon::setTestNow(now()->addHours(3));
        }

        // Jam sudah benar: baris yang tadinya ditolak sementara terkirim.
        $this->answerCreated();
        $report = $this->sendOutbox();
        $this->assertSame(2, $report->sent);
    }

    public function test_baris_yang_kemudian_gagal_karena_alasan_lain_mengosongkan_sidik_lamanya(): void
    {
        $this->pendingRows(2);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();
        $marker = $this->marker();
        $this->assertNotNull($marker);

        // Admin Coba lagi; kali ini FMS menjawab 400 (alasan lain). Baris itu gagal lagi, tetapi bukan lagi penanda.
        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $marker)->ok);
        $this->respond(fn () => Http::response(['error' => ['code' => 'IDEMPOTENCY_KEY_INVALID', 'message' => 'x']], 400));
        $this->nextMinute();

        $fresh = $marker->fresh();
        $this->assertSame(FmsOutbox::STATUS_FAILED, $fresh->status);
        $this->assertSame(400, $fresh->last_http_status);
        $this->assertNull($fresh->sidik_kredensial, 'gagal karena 400 bukan penanda penahanan');
        $this->assertNull($this->marker());
        $this->assertStringNotContainsString('ditahan', (string) $fresh->alasan_catatan);
    }

    public function test_penahanan_bertahan_berhari_hari_tanpa_kedaluwarsa_dan_tanpa_probe(): void
    {
        $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();

        foreach ([3, 30, 400] as $days) {
            Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC')->addDays($days));
            $report = $this->sendOutbox();

            $this->assertSame(0, $report->attempted(), "{$days} hari kemudian");
        }

        $this->assertSame(1, $this->requestsTo(), 'gagal = berhenti sampai diperbaiki (kontrak bagian 3)');
    }

    // ----------------------------------------------------------------------------------------------------------------- lepas

    #[DataProvider('configChanges')]
    public function test_perubahan_url_key_id_atau_rahasia_melepas_penahanan_otomatis(string $field): void
    {
        $rows = $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();
        $this->nextMinute();
        $this->assertSame(1, $this->requestsTo(), 'prasyarat: ditahan');

        $connections = config('fms.connections');
        $connections['staging'][$field] = match ($field) {
            'url' => 'https://fms-staging.example.test/api/integration/v2/lms-sales',
            'key_id' => 'fmsk_baru0123456789abcdef',
            default => 'fmss_STAGING-palsu-uji-baru',
        };
        config(['fms.connections' => $connections]);
        $this->answerCreated();

        $report = $this->nextMinute();

        $this->assertSame([], $report->suspended, "{$field} berubah: lepas");
        $this->assertSame(1, $report->staleRequeued, 'penanda lama (sidik basi) dikembalikan ke antrean oleh pengirim (tinjauan RT-KEP-2)');
        $this->assertSame(3, $report->sent, 'penanda lama dan dua baris menunggu terkirim: tidak ada penjualan yang tertinggal gagal diam-diam');
        $this->assertSame(['terkirim' => 3], $this->statusCounts());
        $this->assertNull($this->marker(), 'tidak ada lagi penanda');
        $this->assertSame(FmsOutbox::STATUS_SENT, $rows[0]->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_SENT, $rows[1]->fresh()->status);

        if ($field === 'key_id') {
            $this->assertSame('fmsk_baru0123456789abcdef', $this->headerOf(end($this->fmsRequests)['request'], 'X-FMS-Key'), 'permintaan baru memakai Key ID baru');
        }
    }

    /** @return array<string, array{0: string}> */
    public static function configChanges(): array
    {
        return ['URL' => ['url'], 'Key ID' => ['key_id'], 'rahasia' => ['secret']];
    }

    public function test_normalisasi_spasi_dan_garis_miring_akhir_tidak_melepas_dan_target_lain_tidak_memengaruhi(): void
    {
        $this->pendingRows(2);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();

        $connections = config('fms.connections');
        $connections['staging']['url'] = '  '.$this->stagingUrl.'/ ';
        $connections['staging']['secret'] = ' '.$connections['staging']['secret']."\n";
        $connections['produksi']['secret'] = 'fmss_PRODUKSI-diganti-uji';
        config(['fms.connections' => $connections]);

        $report = $this->nextMinute();

        $this->assertArrayHasKey('staging', $report->suspended, 'spasi dan garis miring akhir tidak mengubah apa pun yang dikirim, dan mengganti target lain tidak melepas');
        $this->assertSame(1, $this->requestsTo());
    }

    public function test_konfigurasi_baru_yang_juga_salah_mencoba_ulang_penanda_yang_sama_lalu_menahan_lagi(): void
    {
        $rows = $this->pendingRows(4);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();
        $oldFingerprint = $this->marker()->sidik_kredensial;

        $connections = config('fms.connections');
        $connections['staging']['secret'] = 'fmss_STAGING-masih-salah';
        config(['fms.connections' => $connections]);

        $second = $this->nextMinute();
        $this->assertSame(1, $second->failed, 'satu penolakan per PERUBAHAN konfigurasi, bukan per menit');
        $this->assertSame(1, $second->staleRequeued);

        for ($minute = 1; $minute <= 5; $minute++) {
            $this->assertSame(0, $this->nextMinute()->attempted());
        }

        $this->assertSame(2, $this->requestsTo());
        $this->assertSame(['gagal' => 1, 'menunggu' => 3], $this->statusCounts(), 'penanda lama yang dicoba ulang, bukan baris baru yang hangus');
        $marker = $this->marker();
        $this->assertSame($rows[0]->id, $marker->id, 'baris yang SAMA menjadi penanda lagi');
        $this->assertNotSame($oldFingerprint, $marker->sidik_kredensial);
        $this->assertSame(FmsConfig::credentialFingerprint('staging'), $marker->sidik_kredensial);
        $this->assertSame(2, (int) $marker->attempts);
    }

    // ------------------------------------------------------------------------------------------------- tindakan admin

    public function test_coba_lagi_pada_penanda_diterima_melepas_penahanan_dan_antrean_mengalir_berurutan(): void
    {
        $rows = $this->pendingRows(4);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();
        $marker = $this->marker();
        $this->assertSame($rows[0]->id, $marker->id);

        // Perbaikan ada di sisi FMS (kredensial LMS tidak berubah): admin menekan Coba lagi.
        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $marker)->ok);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $marker->fresh()->status);
        $this->answerCreated();

        $report = $this->nextMinute();

        $this->assertSame([], $report->suspended);
        $this->assertSame(4, $report->sent, 'penanda dan tiga baris sesudahnya terkirim dalam satu eksekusi');
        $this->assertSame(['terkirim' => 4], $this->statusCounts());
        $this->assertSame(
            array_map(fn (FmsOutbox $row) => 'lms-tx:'.$row->transaction_id, $rows),
            array_slice($this->fmsKeysSentTo('staging'), 1),
            'urut id; permintaan pertama (yang ditolak) memakai kunci baris penanda lagi',
        );
        $this->assertSame('lms-tx:'.$rows[0]->transaction_id, $this->fmsKeysSentTo('staging')[1], 'penanda dicoba lagi dengan kunci yang sama');
    }

    public function test_coba_lagi_pada_penanda_ditolak_lagi_menghanguskan_baris_yang_sama_tanpa_menyentuh_baris_lain(): void
    {
        $this->pendingRows(4);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();
        $marker = $this->marker();
        $others = FmsOutbox::sales()->where('target', 'staging')->where('id', '!=', $marker->id)->orderBy('id')->get();
        $snapshots = $others->map(fn (FmsOutbox $row) => $this->stored($row))->all();

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $marker)->ok);
        $report = $this->nextMinute();

        $this->assertSame(1, $report->failed);
        $this->assertSame(2, $this->requestsTo(), 'tepat satu permintaan tambahan: penanda dicoba lagi');
        $again = $marker->fresh();
        $this->assertSame(FmsOutbox::STATUS_FAILED, $again->status, 'baris yang SAMA gagal lagi');
        $this->assertSame(2, (int) $again->attempts);
        $this->assertSame($marker->sidik_kredensial, $again->sidik_kredensial, 'sidik sama: target tetap ditahan');
        $this->assertSame($snapshots, $others->map(fn (FmsOutbox $row) => $this->stored($row))->all(), 'baris lain sama sekali tidak berubah');
        $this->assertSame(0, $this->nextMinute()->attempted(), 'menit berikutnya ditahan lagi');
        $this->assertSame(['gagal' => 1, 'menunggu' => 3], $this->statusCounts());
    }

    public function test_tutup_penanda_melepas_penahanan_dan_baris_menunggu_tertua_menjadi_penanda_baru_bila_masih_salah(): void
    {
        $rows = $this->pendingRows(4);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();
        $marker = $this->marker();

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_TUTUP, $marker)->ok);
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $marker->fresh()->status);
        $this->assertNull(FmsTargetHold::activeFor(['staging'])['staging'] ?? null, 'ditutup: tidak lagi penanda');

        $report = $this->nextMinute();
        $this->assertSame(1, $report->failed, 'kredensial masih salah: satu baris per tindakan admin, bukan per menit');
        $this->assertSame($rows[1]->id, $this->marker()->id, 'baris menunggu tertua berikutnya menjadi penanda');
        $this->assertSame(0, $this->nextMinute()->attempted());
        $this->assertSame(['ditutup' => 1, 'gagal' => 1, 'menunggu' => 2], $this->statusCounts());
    }

    public function test_tutup_penanda_dengan_fms_sudah_benar_membuat_antrean_mengalir(): void
    {
        $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();

        $this->perform(FmsTindakanAdmin::AKSI_TUTUP, $this->marker());
        $this->answerCreated();
        $report = $this->nextMinute();

        $this->assertSame(2, $report->sent);
        $this->assertSame(['ditutup' => 1, 'terkirim' => 2], $this->statusCounts());
    }

    public function test_penanda_yang_dipindah_ke_perlu_ditinjau_oleh_d3_melepas_penahanan(): void
    {
        $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();
        $marker = $this->marker();

        app(FmsOutboxWriter::class)->holdPending($marker, FmsOutbox::REASON_NEEDS_REVIEW, 'transaksi ditandai D3');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $marker->fresh()->status);

        $this->answerCreated();
        $report = $this->nextMinute();

        $this->assertSame([], $report->suspended);
        $this->assertSame(2, $report->sent);
    }

    // -------------------------------------------------------------------------------------------------- target dan saklar

    public function test_target_lain_tidak_ikut_tertahan_dan_sebaliknya(): void
    {
        $this->pendingRows(3, 'staging');
        $this->pendingRows(3, 'produksi');
        $this->enableFmsSync();
        $this->answerAuthFailed('staging');

        $first = $this->sendOutbox();
        $this->assertSame(1, $first->failed);
        $this->assertSame(['gagal' => 1, 'menunggu' => 2], $this->statusCounts('staging'));
        $this->assertSame(['terkirim' => 3], $this->statusCounts('produksi'), 'produksi berjalan terus');

        $this->pendingRows(2, 'produksi');
        $second = $this->nextMinute();
        $this->assertArrayHasKey('staging', $second->suspended);
        $this->assertArrayNotHasKey('produksi', $second->suspended);
        $this->assertSame(2, $second->sent);
        $this->assertSame(1, $this->requestsTo('staging'));

        // Sebaliknya: produksi ditolak, staging (kredensial sudah diperbaiki) tidak tertahan oleh penanda produksi.
        $this->answerCreated();
        $this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $this->marker('staging'));
        $this->pendingRows(2, 'produksi');
        $this->respond(fn (Request $request, string $target) => $target === 'produksi' ? Http::response(['error' => ['code' => 'FORBIDDEN_IP']], 403) : self::created());
        $third = $this->nextMinute();

        $this->assertArrayNotHasKey('staging', $third->suspended);
        $this->assertSame(3, FmsOutbox::sales()->where('target', 'staging')->withStatus(FmsOutbox::STATUS_SENT)->count(), 'staging mengalir');
        $this->assertSame(1, FmsOutbox::sales()->where('target', 'produksi')->withStatus(FmsOutbox::STATUS_FAILED)->count());
        $this->assertSame(FmsConfig::credentialFingerprint('produksi'), $this->marker('produksi')->sidik_kredensial, 'sidik per target');
        $this->assertNotSame($this->marker('produksi')->sidik_kredensial, FmsConfig::credentialFingerprint('staging'));
    }

    public function test_baris_gagal_tanpa_sidik_atau_dengan_sidik_lain_bukan_penanda(): void
    {
        $this->enableFmsSync(['staging']);
        // Baris gagal lama (sebelum L-7b, atau karena 400): tanpa sidik.
        $this->outboxRow(['target' => 'staging', 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'last_http_status' => 401, 'last_reason' => 'AUTH_FAILED']);
        // Sidik dari konfigurasi lain (kredensial sudah berubah sejak itu).
        $this->outboxRow(['target' => 'staging', 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'sidik_kredensial' => '0000000000000000']);
        // Sidik yang cocok tetapi di target lain: sidik memuat nama target, jadi tidak pernah cocok dengan target ini.
        $this->outboxRow(['target' => 'produksi', 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'sidik_kredensial' => FmsConfig::credentialFingerprint('staging')]);
        $pending = $this->pendingRow();

        $this->assertSame([], FmsTargetHold::activeFor(['staging', 'produksi']));

        $this->answerCreated();
        $report = $this->sendOutbox();

        $this->assertSame([], $report->suspended);
        $this->assertSame(FmsOutbox::STATUS_SENT, $pending->fresh()->status);
    }

    public function test_saklar_mati_dengan_penanda_nol_permintaan_dan_tanpa_kueri_penahanan(): void
    {
        $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();
        $this->assertNotNull($this->marker());
        $before = count($this->fmsRequests);

        config(['fms.sync_enabled' => false]);
        $statements = [];
        DB::listen(function ($query) use (&$statements) {
            $statements[] = strtolower($query->sql);
        });
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake();

        foreach ([false, true] as $dry) {
            Carbon::setTestNow(now()->addMinute());
            $report = $this->sendOutbox(null, [], $dry);

            $this->assertTrue($report->disabled);
            $this->assertSame([], $report->suspended);
            $this->assertSame(0, $report->attempted());
        }

        Http::assertNothingSent();
        $this->assertSame($before, count($this->fmsRequests));
        $this->assertSame([], array_values(array_filter($statements, fn (string $sql) => str_contains($sql, 'sidik_kredensial'))), 'saklar mati: penahanan tidak dibaca');
        $this->assertSame(['gagal' => 1, 'menunggu' => 2], $this->statusCounts());
    }

    public function test_dry_run_melaporkan_penahanan_tanpa_permintaan_dan_tanpa_mengubah_baris(): void
    {
        $this->pendingRows(3, 'staging');
        $this->pendingRows(2, 'produksi');
        $this->enableFmsSync();
        $this->respond(fn (Request $request, string $target) => $target === 'staging' ? Http::response(['error' => ['code' => 'AUTH_FAILED']], 401) : Http::response(['error' => ['code' => 'INTERNAL']], 500));
        $this->sendOutbox(1, ['staging']);
        $requestsBefore = count($this->fmsRequests);
        $snapshot = FmsOutbox::orderBy('id')->get()->map(fn (FmsOutbox $row) => $this->stored($row))->all();

        $report = $this->sendOutbox(null, [], true);

        $this->assertArrayHasKey('staging', $report->suspended);
        $this->assertSame(2, $report->suspended['staging']->pending);
        $this->assertSame(2, $report->wouldSend, 'hanya produksi yang akan dikirim; baris staging tidak dihitung');
        $this->assertSame(['produksi'], $report->activeTargets());
        $this->assertSame($requestsBefore, count($this->fmsRequests));
        $this->assertSame($snapshot, FmsOutbox::orderBy('id')->get()->map(fn (FmsOutbox $row) => $this->stored($row))->all(), 'dry-run tidak mengubah baris');
    }

    public function test_opsi_target_membatasi_pembacaan_penahanan(): void
    {
        $this->pendingRows(3, 'staging');
        $this->pendingRows(2, 'produksi');
        $this->enableFmsSync();
        $this->answerAuthFailed('staging');
        $this->sendOutbox();
        $this->assertNotNull($this->marker('staging'));

        $onlyProduksi = $this->sendOutbox(null, ['produksi']);
        $this->assertSame([], $onlyProduksi->suspended, 'staging tidak diminta: penahanannya tidak dibaca');

        $onlyStaging = $this->sendOutbox(null, ['staging']);
        $this->assertArrayHasKey('staging', $onlyStaging->suspended);
        $this->assertSame(0, $onlyStaging->attempted());
    }

    // -------------------------------------------------------------------------------------------------------- skenario

    public function test_kredensial_rusak_delapan_jam_semalam_menghanguskan_satu_baris_bukan_480(): void
    {
        $this->pendingRows(60);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();

        $this->sendOutbox();
        for ($minute = 1; $minute < 480; $minute++) {
            $this->nextMinute();
        }

        $this->assertSame(1, $this->requestsTo(), '480 menit cron: satu permintaan ke FMS, bukan 480');
        $this->assertSame(['gagal' => 1, 'menunggu' => 59], $this->statusCounts(), 'satu baris hangus (sementara), bukan 480');
        $this->assertSame(59, FmsOutbox::sales()->withStatus(FmsOutbox::STATUS_PENDING)->where('target', 'staging')->where('attempts', 0)->count());

        // Pagi hari .env diperbaiki: tanpa klik apa pun antrean (termasuk penanda yang basi) terkirim penuh dalam beberapa menit (batas 25 baris per eksekusi).
        $connections = config('fms.connections');
        $connections['staging']['secret'] = 'fmss_STAGING-sudah-benar';
        config(['fms.connections' => $connections]);
        $this->answerCreated();

        $sent = 0;
        for ($minute = 0; $minute < 4; $minute++) {
            $sent += $this->nextMinute()->sent;
        }

        $this->assertSame(60, $sent, 'penanda yang basi kembali ke antrean dan ikut terkirim: tanpa satu klik pun');
        $this->assertSame(['terkirim' => 60], $this->statusCounts());
    }

    public function test_perbaikan_di_sisi_fms_tanpa_ubah_lms_cukup_satu_klik_coba_lagi(): void
    {
        $this->pendingRows(30);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();
        for ($minute = 0; $minute < 120; $minute++) {
            $this->nextMinute();
        }
        $this->assertSame(1, $this->requestsTo());

        // FMS memperbaiki kuncinya. Tidak ada perubahan di LMS: satu klik Coba lagi pada penanda cukup.
        $this->answerCreated();
        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $this->marker())->ok);
        $total = 0;
        for ($minute = 0; $minute < 3; $minute++) {
            $total += $this->nextMinute()->sent;
        }

        $this->assertSame(30, $total);
        $this->assertSame(['terkirim' => 30], $this->statusCounts());
        $this->assertSame(1, FmsTindakanAdmin::count(), 'satu catatan admin untuk seluruh pemulihan');
    }

    // ------------------------------------------------------------------------------------------------------ skema lama

    public function test_tanpa_kolom_sidik_pengirim_berperilaku_seperti_pr_50_dan_tidak_menyebut_kolomnya(): void
    {
        $migration = require base_path('database/migrations/2026_12_27_100000_add_sidik_kredensial_to_fms_outbox_table.php');

        try {
            $migration->down();
            $this->assertFalse(FmsOutboxSchema::hasL7b());

            $this->pendingRows(5);
            $this->enableFmsSync(['staging']);
            $this->answerAuthFailed();
            $statements = [];
            DB::listen(function ($query) use (&$statements) {
                $statements[] = strtolower($query->sql);
            });

            $first = $this->sendOutbox();
            for ($minute = 1; $minute < 4; $minute++) {
                $this->nextMinute();
            }

            $this->assertSame(1, $first->failed);
            $this->assertSame([], $first->suspended);
            $this->assertStringStartsWith('kredensial ditolak FMS (HTTP 401)', (string) $first->halted['staging']);
            $this->assertStringNotContainsString('ditahan', (string) $first->halted['staging'], 'tanpa kolom: perilaku persis PR #50');
            $this->assertSame(4, $this->requestsTo(), 'tanpa migrasi L-7b satu baris per eksekusi seperti sebelumnya (jangan nyalakan saklar sebelum migrate)');
            $this->assertSame(['gagal' => 4, 'menunggu' => 1], $this->statusCounts());
            $this->assertSame([], array_values(array_filter($statements, fn (string $sql) => str_contains($sql, 'sidik_kredensial'))), 'kolom yang belum ada tidak pernah disebut');
            $this->assertStringNotContainsString('ditahan', (string) FmsOutbox::where('status', FmsOutbox::STATUS_FAILED)->first()->alasan_catatan);
        } finally {
            Carbon::setTestNow();
            $this->artisan('migrate:fresh', ['--force' => true]);
        }

        $this->assertTrue(FmsOutboxSchema::hasL7b(), 'skema dipulihkan');
    }

    // ------------------------------------------------------------------------------------------------------------ privasi

    public function test_kolom_log_dan_laporan_tidak_memuat_rahasia_key_id_url_atau_data_pembeli(): void
    {
        $buyer = $this->makeUser('student');
        $this->queueSale('150000.00', [], $buyer);
        $this->queueSale('150000.00', [], $buyer);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();

        $first = $this->sendOutbox();
        $this->nextMinute();
        $marker = $this->marker();
        $this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $marker);
        $this->nextMinute();

        $surfaces = [
            'kolom outbox' => DB::table('fms_outbox')->get(['alasan_catatan', 'last_error', 'last_reason', 'sidik_kredensial', 'alasan_kode'])->map(fn ($row) => json_encode($row, JSON_UNESCAPED_UNICODE))->implode("\n"),
            'log' => implode("\n", $this->loggedLines),
            'halted' => implode("\n", $first->halted),
            'riwayat' => DB::table('fms_tindakan_admin')->get()->map(fn ($row) => json_encode($row, JSON_UNESCAPED_UNICODE))->implode("\n"),
        ];

        $needles = array_merge($this->secretNeedles(), [$buyer->name, $buyer->email]);

        foreach ($surfaces as $label => $text) {
            $this->assertNotSame('', trim($text), "permukaan {$label} tidak kosong");
            foreach (array_filter($needles) as $needle) {
                $this->assertStringNotContainsString((string) $needle, $text, "{$label} memuat nilai yang tidak boleh dicatat");
            }
        }

        $this->assertStringContainsString('fms.target_held', $surfaces['log'], 'satu log kejadian penahanan');
        $this->assertGreaterThanOrEqual(1, substr_count($surfaces['log'], 'fms.target_held'));
    }

    public function test_log_penahanan_satu_per_kejadian_bukan_satu_per_menit(): void
    {
        $this->pendingRows(10);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();

        $this->sendOutbox();
        for ($minute = 1; $minute < 60; $minute++) {
            $this->nextMinute();
        }

        $this->assertSame(1, substr_count(implode("\n", $this->loggedLines), 'fms.target_held'), '60 menit cron, satu baris log');
    }
}
