<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\User;
use App\Services\Fms\ActionResult;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsSendReport;
use App\Services\Fms\FmsTargetHold;
use App\Support\FmsConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7bSchema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7b, tindak lanjut tinjauan atas penahanan target (L7-1). Menutup sisa risiko yang ditemukan tinjauan:
 *
 *  - R1 (major): penahanan tanpa kedaluwarsa. Probe OPSIONAL FMS_HOLD_PROBE_MINUTES (bawaan 0 = mati): sesudah N menit HANYA baris
 *    penanda dicoba ulang (satu permintaan), jadi 403/401 sesaat tidak menghentikan aliran selamanya. Bawaan mati karena tes lama
 *    menegaskan "tiga hari kemudian tidak ada permintaan baru".
 *  - RT-KEP-2 dan R6: penanda BASI (kredensial sudah berubah) tidak lagi tertinggal 'gagal' diam-diam: pengirim mengembalikannya ke
 *    antrean (isi dan kunci Idempotency sama) sebagai bagian dari pemulihan otomatis.
 *  - RT-KEP-3, R3, dan X03: beberapa penanda aktif sekaligus (eksekusi tumpang tindih) dilepas oleh SATU klik Coba lagi.
 *  - R5: kalimat "Target ini ditahan" tidak tertinggal pada baris yang sudah dicoba lagi atau ditutup.
 *  - R7: log fms.target_held hanya bila penanda benar-benar tertulis.
 *  - R-02: Coba lagi pada baris biasa di target yang ditahan memberi tahu bahwa target masih ditahan.
 *  - X10: target tanpa kredensial lengkap tidak pernah ditahan oleh baris gagal tanpa sidik.
 *
 * FMS adalah Http::fake; tidak ada jaringan sungguhan.
 */
class FmsHoldFollowUpTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7bSchema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NOTE = 'Kredensial sudah diperbaiki, coba lagi.';

    private int $sequence = 930000;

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

    private function nextMinutes(int $minutes): FmsSendReport
    {
        Carbon::setTestNow(now()->addMinutes($minutes));

        return $this->sendOutbox();
    }

    private function nextMinute(): FmsSendReport
    {
        return $this->nextMinutes(1);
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

    /** Baris penanda buatan: gagal dengan sidik konfigurasi target saat ini (seperti yang ditulis pengirim sesudah 401). */
    private function markerRow(string $target = 'staging', array $attributes = []): FmsOutbox
    {
        return $this->outboxRow(array_merge([
            'transaction_id' => ++$this->sequence,
            'target' => $target,
            'status' => FmsOutbox::STATUS_FAILED,
            'alasan_kode' => null,
            'alasan_catatan' => 'FMS menolak permintaan (HTTP 401, AUTH_FAILED). Berhenti sampai diperbaiki.'.FmsTargetHold::NOTE_SENTENCE,
            'attempts' => 1,
            'last_http_status' => 401,
            'last_reason' => 'AUTH_FAILED',
            'last_attempt_at' => now(),
            'next_attempt_at' => null,
            'sidik_kredensial' => FmsConfig::credentialFingerprint($target),
        ], $attributes));
    }

    /** Baris gagal BIASA (tanpa sidik): mis. 413 atau 400, bukan penanda penahanan. */
    private function failedRow(string $target = 'staging', array $attributes = []): FmsOutbox
    {
        return $this->outboxRow(array_merge([
            'transaction_id' => ++$this->sequence,
            'target' => $target,
            'status' => FmsOutbox::STATUS_FAILED,
            'alasan_kode' => null,
            'alasan_catatan' => 'FMS menolak permintaan (HTTP 400). Berhenti sampai diperbaiki.',
            'attempts' => 1,
            'last_http_status' => 400,
            'next_attempt_at' => null,
        ], $attributes));
    }

    /** @return array<string, int> */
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

    private function changeSecret(string $value = 'fmss_STAGING-diperbaiki-uji', string $target = 'staging'): void
    {
        $connections = config('fms.connections');
        $connections[$target]['secret'] = $value;
        config(['fms.connections' => $connections]);
    }

    private function perform(string $action, FmsOutbox $row, string $note = self::NOTE): ActionResult
    {
        return app(FmsOutboxActions::class)->perform($action, $row->id, $this->admin(), $note);
    }

    private function logText(): string
    {
        return implode("\n", $this->loggedLines);
    }

    // ----------------------------------------------------------------------------------- penanda basi kembali ke antrean

    public function test_penanda_basi_otomatis_kembali_ke_antrean_dan_terkirim_saat_kredensial_diperbaiki(): void
    {
        $rows = $this->pendingRows(4);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();
        $marker = FmsOutbox::find($rows[0]->id);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $marker->status);

        $this->changeSecret();
        $this->answerCreated();
        $report = $this->nextMinute();

        $this->assertSame(1, $report->staleRequeued, 'satu penanda basi dikembalikan ke antrean');
        $this->assertSame(4, $report->sent, 'penanda dan tiga baris sesudahnya terkirim; tidak ada penjualan yang tertinggal diam-diam');
        $this->assertSame(['terkirim' => 4], $this->statusCounts());
        $sent = $marker->fresh();
        $this->assertSame(FmsOutbox::STATUS_SENT, $sent->status);
        $this->assertNull($sent->alasan_catatan, 'catatan penolakan lama tidak tertinggal pada baris terkirim');
        $this->assertSame('lms-tx:'.$rows[0]->transaction_id, $this->fmsKeysSentTo('staging')[1], 'penanda dikirim dengan kunci Idempotency yang sama');
        $this->assertStringContainsString('fms.stale_markers_requeued', $this->logText());
        // L-7c (catatan audit #55): pelepasan otomatis kini meninggalkan jejak aktor SISTEM (user_id NULL, aksi lepas_otomatis), tetap bukan
        // tindakan admin: tidak ada riwayat aksi admin (AKSI) dan tepat satu jejak sistem untuk penanda yang dikembalikan.
        $this->assertSame(0, FmsTindakanAdmin::whereIn('aksi', FmsTindakanAdmin::AKSI)->count(), 'pemulihan otomatis bukan tindakan admin');
        $this->assertSame(1, FmsTindakanAdmin::where('aksi', 'lepas_otomatis')->whereNull('user_id')->count(), 'satu jejak sistem untuk penanda yang dikembalikan');
    }

    public function test_penanda_basi_dengan_kredensial_baru_yang_juga_salah_menghanguskan_baris_yang_sama_bukan_baris_baru(): void
    {
        $rows = $this->pendingRows(4);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();

        $this->changeSecret('fmss_STAGING-masih-salah');
        $second = $this->nextMinute();

        $this->assertSame(1, $second->staleRequeued);
        $this->assertSame(1, $second->failed);
        $this->assertSame(2, $this->requestsTo(), 'satu permintaan: penanda lama dicoba lagi dengan kredensial baru');
        $again = FmsOutbox::find($rows[0]->id);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $again->status, 'baris yang SAMA gagal lagi, bukan baris baru');
        $this->assertSame(2, (int) $again->attempts);
        $this->assertSame(FmsConfig::credentialFingerprint('staging'), $again->sidik_kredensial);
        $this->assertSame(['gagal' => 1, 'menunggu' => 3], $this->statusCounts());
        $this->assertSame(3, FmsOutbox::sales()->withStatus(FmsOutbox::STATUS_PENDING)->where('attempts', 0)->count(), 'baris lain tidak tersentuh');

        for ($minute = 1; $minute <= 5; $minute++) {
            $this->assertSame(0, $this->nextMinute()->attempted(), 'ditahan lagi dengan sidik baru');
        }
    }

    public function test_penanda_basi_tidak_dikembalikan_bila_saklar_mati_atau_dry_run_dan_target_bukan_target_kirim(): void
    {
        $this->pendingRows(3);
        $this->pendingRows(2, 'produksi');
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();
        $staleOther = $this->markerRow('produksi');
        $this->changeSecret();
        $before = (array) DB::table('fms_outbox')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();

        // Dry-run: melaporkan berapa yang akan dikembalikan, tanpa mengubah apa pun dan tanpa permintaan.
        $dry = $this->sendOutbox(null, [], true);
        $this->assertSame(1, $dry->staleRequeued);
        $this->assertSame($before, DB::table('fms_outbox')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());

        // Saklar mati: nol permintaan dan tanpa perubahan.
        config(['fms.sync_enabled' => false]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake();
        $off = $this->sendOutbox();
        $this->assertSame(0, $off->staleRequeued);
        Http::assertNothingSent();
        $this->assertSame($before, DB::table('fms_outbox')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());

        // Produksi bukan target kirim (mode bayangan): penanda produksi tidak disentuh walau sidiknya basi.
        config(['fms.sync_enabled' => true]);
        $this->fakeFms();
        $this->answerCreated();
        $this->changeSecret('fmss_PRODUKSI-berubah-uji', 'produksi');
        $report = $this->sendOutbox();
        $this->assertSame(1, $report->staleRequeued, 'hanya penanda staging');
        $this->assertSame(FmsOutbox::STATUS_FAILED, $staleOther->fresh()->status);
    }

    public function test_penanda_gagal_karena_alasan_lain_atau_tanpa_sidik_tidak_pernah_dikembalikan_otomatis(): void
    {
        $this->enableFmsSync(['staging']);
        $this->answerCreated();
        // Gagal karena 413 (tanpa sidik) dan gagal dengan sidik aktif milik target yang konfigurasinya tidak berubah.
        $plain = $this->failedRow('staging', ['last_http_status' => 413, 'last_reason' => 'PAYLOAD_TOO_LARGE']);
        $active = $this->markerRow('staging');

        $report = $this->sendOutbox();

        $this->assertSame(0, $report->staleRequeued);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $plain->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $active->fresh()->status);
        $this->assertArrayHasKey('staging', $report->suspended);
    }

    // ------------------------------------------------------------------------------------------- probe opsional (R1)

    public function test_probe_mati_bawaan_dan_tidak_ada_permintaan_walau_berhari_hari(): void
    {
        $this->assertSame(0, FmsConfig::holdProbeMinutes());
        $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        $this->answerAuthFailed();
        $this->sendOutbox();
        $this->answerCreated();

        foreach ([1, 3, 30] as $days) {
            $report = $this->nextMinutes($days * 24 * 60);
            $this->assertSame(0, $report->attempted(), "{$days} hari kemudian tanpa probe");
            $this->assertSame(0, $report->probed);
        }

        $this->assertSame(1, $this->requestsTo());
    }

    public function test_probe_aktif_mencoba_ulang_hanya_penanda_setelah_interval_dan_antrean_pulih_sendiri(): void
    {
        $rows = $this->pendingRows(20);
        $this->enableFmsSync(['staging']);
        config(['fms.hold_probe_minutes' => 30]);
        // FMS menolak SEKALI (mis. 403 WAF sesaat), lalu sehat kembali.
        $this->respond(fn (Request $request, string $t, int $nth) => $nth === 1 ? Http::response(['error' => ['code' => 'FORBIDDEN']], 403) : self::created($nth));
        $this->sendOutbox();
        $this->assertSame(1, $this->requestsTo());
        $this->assertSame(['gagal' => 1, 'menunggu' => 19], $this->statusCounts());

        $early = $this->nextMinutes(29);
        $this->assertSame(0, $early->attempted(), 'sebelum interval: tidak ada permintaan');
        $this->assertSame(1, $this->requestsTo());

        $probe = $this->nextMinutes(1);

        $this->assertSame(1, $probe->probed);
        $this->assertSame(20, $probe->sent, 'probe diterima: penanda terkirim dan 19 baris menunggu mengalir dalam eksekusi yang sama (batas 25)');
        $this->assertSame([], $probe->suspended);
        $this->assertSame(['terkirim' => 20], $this->statusCounts());
        $this->assertSame('lms-tx:'.$rows[0]->transaction_id, $this->fmsKeysSentTo('staging')[1], 'permintaan probe = baris penanda dengan kunci yang sama');
        $this->assertSame(21, $this->requestsTo());
    }

    public function test_probe_ditolak_lagi_menahan_dengan_satu_permintaan_per_interval_dan_tanpa_menghanguskan_baris_lain(): void
    {
        $this->pendingRows(10);
        $this->enableFmsSync(['staging']);
        config(['fms.hold_probe_minutes' => 30]);
        $this->answerAuthFailed();
        $this->sendOutbox();
        $marker = FmsOutbox::sales()->where('status', FmsOutbox::STATUS_FAILED)->first();

        $first = $this->nextMinutes(30);
        $this->assertSame(1, $first->probed);
        $this->assertSame(1, $first->failed);
        $this->assertSame(2, $this->requestsTo(), 'satu permintaan probe');
        $this->assertArrayHasKey('staging', $first->suspended, 'masih ditahan');
        $this->assertSame(['gagal' => 1, 'menunggu' => 9], $this->statusCounts());
        $again = $marker->fresh();
        $this->assertSame(FmsOutbox::STATUS_FAILED, $again->status, 'baris yang sama gagal lagi');
        $this->assertSame(2, (int) $again->attempts);
        $this->assertSame(FmsConfig::credentialFingerprint('staging'), $again->sidik_kredensial);
        $this->assertStringContainsString('ditahan', (string) $again->alasan_catatan);

        $this->assertSame(0, $this->nextMinutes(29)->attempted());
        $this->assertSame(1, $this->nextMinutes(1)->probed, 'interval berikut dihitung dari probe terakhir');
        $this->assertSame(3, $this->requestsTo());
        $this->assertSame(9, FmsOutbox::sales()->withStatus(FmsOutbox::STATUS_PENDING)->where('attempts', 0)->count(), 'tidak ada baris lain yang hangus');
    }

    public function test_probe_tidak_konklusif_5xx_tidak_menghanguskan_baris_dan_mengikuti_pemutus_biasa(): void
    {
        $this->pendingRows(10);
        $this->enableFmsSync(['staging']);
        config(['fms.hold_probe_minutes' => 30]);
        $this->answerAuthFailed();
        $this->sendOutbox();
        $this->respond(fn () => Http::response(['error' => ['code' => 'INTERNAL']], 503));

        $report = $this->nextMinutes(30);

        $this->assertSame(1, $report->probed);
        $this->assertSame(0, $report->failed, 'FMS sedang gangguan: tidak ada baris yang hangus');
        $this->assertSame(0, FmsOutbox::sales()->withStatus(FmsOutbox::STATUS_FAILED)->count(), 'penanda kembali ke jalur retry biasa (menunggu dengan jadwal ulang)');
        $this->assertArrayHasKey('staging', $report->halted, 'tiga gangguan beruntun menghentikan sisa baris seperti biasa');
        $this->assertSame(1 + 3, $this->requestsTo());
    }

    public function test_probe_tidak_berjalan_saat_saklar_mati_dry_run_atau_target_tidak_diminta(): void
    {
        $this->pendingRows(3);
        $this->enableFmsSync(['staging', 'produksi']);
        config(['fms.hold_probe_minutes' => 5]);
        $this->answerAuthFailed();
        $this->sendOutbox();
        $this->answerCreated();
        Carbon::setTestNow(now()->addHour());

        $dry = $this->sendOutbox(null, [], true);
        $this->assertSame(0, $dry->probed, 'dry-run tidak pernah memprobe');

        $onlyProduksi = $this->sendOutbox(null, ['produksi']);
        $this->assertSame(0, $onlyProduksi->probed, 'staging tidak diminta lewat --target: tidak diprobe');

        config(['fms.sync_enabled' => false]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake();
        $off = $this->sendOutbox();
        $this->assertSame(0, $off->probed);
        Http::assertNothingSent();

        $this->assertSame(1, $this->requestsTo('staging'), 'hanya permintaan awal yang ditolak');
        $this->assertSame(['gagal' => 1, 'menunggu' => 2], $this->statusCounts(), 'penanda tidak disentuh');
    }

    public function test_probe_diterima_juga_melepas_penanda_aktif_lain_pada_target_dan_sidik_yang_sama(): void
    {
        $this->enableFmsSync(['staging']);
        config(['fms.hold_probe_minutes' => 15]);
        $first = $this->markerRow('staging', ['last_attempt_at' => now()->subMinutes(20)]);
        $second = $this->markerRow('staging', ['last_attempt_at' => now()->subMinutes(20)]);
        $pending = $this->pendingRows(3);
        $this->answerCreated();

        $report = $this->sendOutbox();

        $this->assertSame(1, $report->probed);
        $this->assertSame(5, $report->sent, 'dua penanda dan tiga baris menunggu terkirim; target tidak tertahan oleh penanda kedua');
        $this->assertSame(['terkirim' => 5], $this->statusCounts());
        $this->assertSame([], $report->suspended);
        $this->assertSame(FmsOutbox::STATUS_SENT, $first->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_SENT, $second->fresh()->status, 'penanda kedua ikut dilepas dan terkirim');
        $this->assertCount(3, $pending);
    }

    public function test_probe_tidak_menimpa_baris_yang_sementara_itu_dipindah_d3_ke_perlu_ditinjau(): void
    {
        $this->enableFmsSync(['staging']);
        config(['fms.hold_probe_minutes' => 15]);
        $marker = $this->markerRow('staging', ['last_attempt_at' => now()->subHour()]);
        $this->answerCreated();
        $moved = false;
        // Tepat setelah penahanan dibaca (kueri penanda), D3 menahan baris itu: UPDATE probe yang bersyarat harus mengenai nol baris.
        DB::listen(function ($query) use (&$moved, $marker) {
            $sql = strtolower($query->sql);

            if ($moved || ! str_starts_with($sql, 'select') || ! str_contains($sql, 'sidik_kredensial') || ! str_contains($sql, 'last_attempt_at')) {
                return;
            }

            $moved = true;
            DB::table('fms_outbox')->where('id', $marker->id)->update(['status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => FmsOutbox::REASON_NEEDS_REVIEW]);
        });

        $report = $this->sendOutbox();

        $this->assertTrue($moved, 'prasyarat: penanda dipindah D3 sesudah penahanan dibaca');
        $this->assertSame(0, $report->probed);
        $this->assertSame(0, $this->requestsTo(), 'baris yang ditahan D3 tidak boleh dikirim oleh probe');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $marker->fresh()->status, 'status D3 tidak ditimpa');
    }

    public function test_pemulihan_penanda_basi_tidak_menimpa_baris_yang_sementara_itu_dipindah_d3_ke_perlu_ditinjau(): void
    {
        $this->enableFmsSync(['staging']);
        $stale = $this->markerRow('staging', ['sidik_kredensial' => '0123456789abcdef']);
        $this->answerCreated();
        $moved = false;
        DB::listen(function ($query) use (&$moved, $stale) {
            $sql = strtolower($query->sql);

            if ($moved || ! str_starts_with($sql, 'select') || ! str_contains($sql, 'sidik_kredensial') || ! str_contains($sql, '!=') && ! str_contains($sql, '<>')) {
                return;
            }

            $moved = true;
            DB::table('fms_outbox')->where('id', $stale->id)->update(['status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => FmsOutbox::REASON_NEEDS_REVIEW]);
        });

        $report = $this->sendOutbox();

        $this->assertTrue($moved, 'prasyarat: baris dipindah D3 sesudah daftar penanda basi dibaca');
        $this->assertSame(0, $report->staleRequeued);
        $this->assertSame(0, $this->requestsTo());
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $stale->fresh()->status, 'status D3 tidak ditimpa');
    }

    // ---------------------------------------------------------------- beberapa penanda aktif (RT-KEP-3, R3, X03)

    public function test_dua_penanda_aktif_penanda_tertua_menjadi_acuan_dan_jumlahnya_dilaporkan(): void
    {
        $this->enableFmsSync(['staging']);
        $older = $this->markerRow('staging', ['last_attempt_at' => now()->subMinutes(10), 'last_http_status' => 403, 'last_reason' => 'FORBIDDEN']);
        $newer = $this->markerRow('staging', ['last_attempt_at' => now()->subMinutes(2)]);
        $this->pendingRows(2);

        $hold = FmsTargetHold::activeFor(['staging'])['staging'] ?? null;

        $this->assertNotNull($hold);
        $this->assertSame($older->id, $hold->outboxId, 'penanda TERTUA menjadi acuan (alasan yang paling lama berlaku)');
        $this->assertSame(403, $hold->httpStatus);
        $this->assertSame('FORBIDDEN', $hold->reason);
        $this->assertSame(2, $hold->markers, 'jumlah penanda aktif ikut dilaporkan');
        $this->assertSame(2, $hold->pending);
        $this->assertLessThan($newer->id, $older->id);
    }

    public function test_coba_lagi_pada_satu_penanda_mengembalikan_semua_penanda_aktif_target_dan_sidik_sama_dengan_satu_catatan(): void
    {
        $this->enableFmsSync();
        $first = $this->markerRow('staging');
        $second = $this->markerRow('staging');
        $otherTarget = $this->markerRow('produksi');
        $stale = $this->markerRow('staging', ['sidik_kredensial' => '0123456789abcdef']);
        $plain = $this->failedRow('staging', ['last_http_status' => 413]);

        $result = $this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $second);

        $this->assertTrue($result->ok, $result->message);
        $this->assertStringContainsString('1 baris penanda lain', $result->message);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $first->fresh()->status, 'penanda pertama ikut dikembalikan');
        $this->assertSame(FmsOutbox::STATUS_PENDING, $second->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $otherTarget->fresh()->status, 'target lain tidak tersentuh');
        $this->assertSame(FmsOutbox::STATUS_FAILED, $stale->fresh()->status, 'penanda basi bukan urusan tindakan ini (pengirim yang mengembalikannya)');
        $this->assertSame(FmsOutbox::STATUS_FAILED, $plain->fresh()->status, 'baris gagal biasa tidak ikut');
        $this->assertSame([], FmsTargetHold::activeFor(['staging']), 'satu klik melepas penahanan');

        $this->assertSame(1, FmsTindakanAdmin::where('outbox_id', $second->id)->count());
        $sibling = FmsTindakanAdmin::where('outbox_id', $first->id)->get();
        $this->assertCount(1, $sibling, 'baris yang ikut dikembalikan punya jejak riwayatnya sendiri');
        $this->assertSame(FmsTindakanAdmin::AKSI_COBA_LAGI, $sibling[0]->aksi);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $sibling[0]->dari_status);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $sibling[0]->ke_status);
        $this->assertSame(self::NOTE, $sibling[0]->catatan, 'catatan yang sama (satu catatan admin)');
        $this->assertSame($this->admin()->id, (int) $sibling[0]->user_id);
        $this->assertSame(0, FmsTindakanAdmin::where('outbox_id', $otherTarget->id)->count());
    }

    public function test_satu_klik_coba_lagi_dengan_dua_penanda_membuat_antrean_mengalir(): void
    {
        $this->enableFmsSync(['staging']);
        $this->markerRow('staging');
        $second = $this->markerRow('staging');
        $this->pendingRows(4);
        $this->answerCreated();

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $second)->ok);
        $report = $this->nextMinute();

        $this->assertSame(6, $report->sent, 'dua penanda dan empat baris menunggu');
        $this->assertSame([], $report->suspended);
        $this->assertSame(['terkirim' => 6], $this->statusCounts());
    }

    public function test_tutup_satu_penanda_saat_ada_penanda_lain_hanya_menutup_baris_itu_dan_pesan_menyebut_penahanan(): void
    {
        $this->enableFmsSync(['staging']);
        $first = $this->markerRow('staging');
        $second = $this->markerRow('staging');

        $result = $this->perform(FmsTindakanAdmin::AKSI_TUTUP, $first);

        $this->assertTrue($result->ok, $result->message);
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $first->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $second->fresh()->status, 'Tutup tidak menyentuh penanda lain');
        $this->assertStringContainsString('masih ditahan', $result->message);
        $this->assertStringContainsString('#'.$second->id, $result->message);
        $this->assertSame($second->id, FmsTargetHold::activeFor(['staging'])['staging']->outboxId);
    }

    public function test_tutup_penanda_terakhir_tidak_menyebut_penahanan(): void
    {
        $this->enableFmsSync(['staging']);
        $only = $this->markerRow('staging');

        $result = $this->perform(FmsTindakanAdmin::AKSI_TUTUP, $only);

        $this->assertTrue($result->ok);
        $this->assertSame('Baris ditutup tanpa kwitansi.', $result->message);
    }

    // ------------------------------------------------------------------------------------------------- catatan basi (R5)

    public function test_kalimat_penahanan_tidak_tertinggal_pada_baris_yang_dicoba_lagi_atau_ditutup(): void
    {
        $this->enableFmsSync(['staging']);
        $retry = $this->markerRow('staging');
        $close = $this->markerRow('staging');
        $this->assertStringContainsString('Target ini ditahan', (string) $retry->alasan_catatan, 'prasyarat');

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $retry)->ok);

        $afterRetry = $retry->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $afterRetry->status);
        $this->assertStringNotContainsString('ditahan', (string) $afterRetry->alasan_catatan);
        $this->assertStringContainsString('HTTP 401', (string) $afterRetry->alasan_catatan, 'sisa catatan penolakan tetap ada');
        $this->assertStringNotContainsString('ditahan', (string) $close->fresh()->alasan_catatan, 'penanda saudara yang ikut dikembalikan juga dibersihkan');

        $other = $this->markerRow('staging');
        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_TUTUP, $other)->ok);
        $this->assertStringNotContainsString('ditahan', (string) $other->fresh()->alasan_catatan);
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $other->fresh()->status);
    }

    public function test_catatan_hanya_kalimat_penahanan_menjadi_kosong_bukan_string_kosong(): void
    {
        $this->assertNull(FmsTargetHold::stripNote(null));
        $this->assertNull(FmsTargetHold::stripNote(FmsTargetHold::NOTE_SENTENCE));
        $this->assertSame('FMS menolak permintaan (HTTP 403).', FmsTargetHold::stripNote('FMS menolak permintaan (HTTP 403).'.FmsTargetHold::NOTE_SENTENCE));
        $this->assertSame('Catatan lain tanpa kalimat itu.', FmsTargetHold::stripNote('Catatan lain tanpa kalimat itu.'));
    }

    // ------------------------------------------------------------------------------------------------ log penahanan (R7)

    public function test_log_penahanan_tidak_ditulis_bila_baris_dipindah_selagi_permintaan_berjalan(): void
    {
        $rows = $this->pendingRows(2);
        $this->enableFmsSync(['staging']);
        // Selagi permintaan berjalan, D3 memindahkan baris ke perlu_ditinjau; jawaban FMS 401 tidak boleh menulis penanda.
        $this->respond(function (Request $request) use ($rows) {
            DB::table('fms_outbox')->where('id', $rows[0]->id)->update([
                'status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => FmsOutbox::REASON_NEEDS_REVIEW, 'locked_until' => null,
            ]);

            return Http::response(['error' => ['code' => 'AUTH_FAILED']], 401);
        });

        $this->sendOutbox();

        $this->assertSame(0, FmsOutbox::whereNotNull('sidik_kredensial')->count(), 'tidak ada penanda tertulis');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $rows[0]->fresh()->status, 'baris D3 tidak ditimpa');
        $this->assertStringNotContainsString('fms.target_held', $this->logText(), 'tidak ada penahanan yang dilaporkan bila tidak ada penanda');
    }

    // ------------------------------------------------------------------------------ Coba lagi pada baris biasa (R-02)

    public function test_coba_lagi_pada_baris_gagal_biasa_di_target_yang_ditahan_memberi_tahu_bahwa_target_masih_ditahan(): void
    {
        $this->enableFmsSync(['staging']);
        $marker = $this->markerRow('staging');
        $plain = $this->failedRow('staging', ['last_http_status' => 400, 'last_reason' => 'IDEMPOTENCY_KEY_INVALID']);

        $result = $this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $plain);

        $this->assertTrue($result->ok);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $plain->fresh()->status);
        $this->assertStringContainsString('Baris dikembalikan ke antrean', $result->message);
        $this->assertStringContainsString('staging', $result->message);
        $this->assertStringContainsString('ditahan', $result->message);
        $this->assertStringContainsString('#'.$marker->id, $result->message, 'menunjuk baris penanda yang harus dilepas lebih dulu');
        $this->assertStringContainsString('tidak dikirim sampai', $result->message);
    }

    public function test_coba_lagi_pada_baris_gagal_biasa_di_target_sehat_tetap_pesan_lama(): void
    {
        $this->enableFmsSync(['staging']);
        $plain = $this->failedRow('staging');

        $result = $this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $plain);

        $this->assertSame('Baris dikembalikan ke antrean; cron pengiriman akan mencobanya lagi.', $result->message);
    }

    // -------------------------------------------------------------------------------------------------- tanpa kredensial (X10)

    public function test_target_tanpa_kredensial_lengkap_tidak_pernah_ditahan_oleh_baris_gagal_tanpa_sidik(): void
    {
        $this->enableFmsSync(['staging'], ['staging']);
        $this->assertNull(FmsConfig::credentialFingerprint('staging'), 'prasyarat: kredensial staging tidak lengkap');
        // Gagal karena 404 (tanpa sidik) dan baris gagal bersidik dari konfigurasi lama.
        $this->failedRow('staging', ['last_http_status' => 404]);
        $this->failedRow('staging', ['sidik_kredensial' => '0123456789abcdef']);

        $this->assertSame([], FmsTargetHold::activeFor(['staging']));
        $this->assertSame([], FmsTargetHold::activeFor(['staging'], ['staging' => null]));
        $this->assertSame([], FmsTargetHold::activeFor(['staging'], ['staging' => '']));

        // Target berkredensial lengkap tetap ditahan oleh penandanya sendiri, bersama target tanpa kredensial dalam satu panggilan.
        $this->enableFmsSync(['staging', 'produksi'], ['staging']);
        $marker = $this->markerRow('produksi');
        $holds = FmsTargetHold::activeFor(['staging', 'produksi']);
        $this->assertSame(['produksi'], array_keys($holds));
        $this->assertSame($marker->id, $holds['produksi']->outboxId);
    }

    // ------------------------------------------------------------------------------------------- keluaran perintah

    public function test_keluaran_perintah_melaporkan_penanda_basi_dan_probe_sebagai_hitungan_saja(): void
    {
        $rows = $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        config(['fms.hold_probe_minutes' => 30]);
        $this->answerAuthFailed();
        $this->sendOutbox();

        // Dry-run sesudah kredensial berubah: hanya melaporkan, tidak mengubah baris.
        $this->changeSecret();
        $this->answerCreated();
        Carbon::setTestNow(now()->addMinutes(31));
        $code = \Illuminate\Support\Facades\Artisan::call('fms:send-outbox', ['--dry-run' => true]);
        $dry = \Illuminate\Support\Facades\Artisan::output();
        $this->assertSame(0, $code);
        $this->assertStringContainsString('Akan dikembalikan ke antrean: 1 baris penanda basi', $dry);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $rows[0]->fresh()->status);

        // Eksekusi nyata: hitungan penanda basi.
        \Illuminate\Support\Facades\Artisan::call('fms:send-outbox');
        $real = \Illuminate\Support\Facades\Artisan::output();
        $this->assertStringContainsString('Dikembalikan ke antrean otomatis: 1 baris penanda basi', $real);
        $this->assertStringContainsString('Selesai: terkirim 3,', $real);

        // Probe: penahanan baru (kredensial salah lagi), lalu 30 menit kemudian satu permintaan ke baris penanda.
        $this->pendingRows(2);
        $this->answerAuthFailed();
        Carbon::setTestNow(now()->addMinute());
        $this->sendOutbox();
        Carbon::setTestNow(now()->addMinutes(31));
        \Illuminate\Support\Facades\Artisan::call('fms:send-outbox');
        $probe = \Illuminate\Support\Facades\Artisan::output();
        $this->assertStringContainsString('Probe penahanan (FMS_HOLD_PROBE_MINUTES): 1 target dicoba ulang dengan satu permintaan ke baris penanda.', $probe);
        $this->assertStringContainsString('DITAHAN', $probe);

        foreach ([$dry, $real, $probe] as $output) {
            foreach ($this->secretNeedles() as $needle) {
                $this->assertStringNotContainsString($needle, $output);
            }
            $this->assertStringNotContainsString((string) FmsConfig::credentialFingerprint('staging'), $output, 'sidik tidak pernah dicetak');
        }
    }
}
