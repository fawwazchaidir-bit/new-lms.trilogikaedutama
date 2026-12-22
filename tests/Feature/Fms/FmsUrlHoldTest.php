<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\User;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSchema;
use App\Services\Fms\FmsOutboxSender;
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
 * L-7c (U-38 = YA, keputusan pemilik 22 Des 2026): URL FMS yang salah (HTTP 404, 405, atau 3xx; redirect tidak diikuti) MENAHAN target
 * persis seperti kredensial salah (L-7b): satu baris penanda 'gagal', baris lain tetap 'menunggu', target ditahan pada eksekusi berikutnya,
 * lepas otomatis saat URL/Key ID/rahasia berubah atau lewat Coba lagi/Tutup, probe opsional yang sama, per target.
 *
 * Sebelum L-7c satu eksekusi dengan URL salah menghanguskan SELURUH batch (sampai 25 baris) per menit: 60 baris hangus dalam 3 menit,
 * 108 baris dalam 5 menit. FMS adalah Http::fake yang menjawab sesuai skenario; tidak ada jaringan sungguhan.
 */
class FmsUrlHoldTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7bSchema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NOTE = 'URL target sudah diperbaiki, coba lagi.';

    private const FIXED_URL = 'https://fms-staging.example.test/api/integration/v2/lms-sales';

    private int $sequence = 940000;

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

    private function nextMinute(?int $limit = null): FmsSendReport
    {
        Carbon::setTestNow(now()->addMinute());

        return $this->sendOutbox($limit);
    }

    /** @param  callable(Request, string, int): mixed  $responder */
    private function respond(callable $responder): void
    {
        $this->fmsResponder = \Closure::fromCallable($responder);
    }

    /** Jawaban FMS untuk URL yang salah: status ini (dengan Location untuk 3xx) selama URL staging masih yang lama; URL baru (/v2/) dan target lain: 201. */
    private function answerWrongUrl(int $status, ?string $code = null, string $target = 'staging'): void
    {
        $this->respond(function (Request $request, string $t) use ($status, $code, $target) {
            if ($t !== $target || str_contains($request->url(), '/v2/')) {
                return self::created();
            }

            return $this->wrongUrlResponse($status, $code);
        });
    }

    private function wrongUrlResponse(int $status, ?string $code = null): \GuzzleHttp\Promise\PromiseInterface
    {
        $headers = $status >= 300 && $status < 400 ? ['Location' => 'https://lain.example.test/halaman-lain?token=rahasia-lokasi'] : [];

        return $code === null
            ? Http::response('', $status, $headers)
            : Http::response(['error' => ['code' => $code, 'message' => 'x']], $status, $headers);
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

    /** Baris penanda buatan: gagal dengan sidik konfigurasi target saat ini dan status HTTP tertentu (seperti yang ditulis pengirim). */
    private function markerRow(int $status, string $target = 'staging', array $attributes = []): FmsOutbox
    {
        return $this->outboxRow(array_merge([
            'transaction_id' => ++$this->sequence,
            'target' => $target,
            'status' => FmsOutbox::STATUS_FAILED,
            'alasan_kode' => null,
            'alasan_catatan' => 'FMS menolak permintaan (HTTP '.$status.'). Berhenti sampai diperbaiki.'.FmsTargetHold::NOTE_SENTENCE,
            'attempts' => 1,
            'last_http_status' => $status,
            'last_attempt_at' => now(),
            'next_attempt_at' => null,
            'sidik_kredensial' => FmsConfig::credentialFingerprint($target),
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

    private function marker(string $target = 'staging'): ?FmsOutbox
    {
        return FmsOutbox::sales()->where('target', $target)->where('status', FmsOutbox::STATUS_FAILED)->whereNotNull('sidik_kredensial')->orderBy('id')->first();
    }

    private function fixUrl(string $target = 'staging'): void
    {
        $connections = config('fms.connections');
        $connections[$target]['url'] = self::FIXED_URL;
        config(['fms.connections' => $connections]);
    }

    private function perform(string $action, FmsOutbox $row, string $note = self::NOTE): \App\Services\Fms\ActionResult
    {
        return app(FmsOutboxActions::class)->perform($action, $row->id, $this->admin(), $note);
    }

    private function logText(): string
    {
        return implode("\n", $this->loggedLines);
    }

    /** @return array<string, array{0: int, 1: ?string}> */
    public static function wrongUrlAnswers(): array
    {
        return [
            '404 NOT_FOUND' => [404, 'NOT_FOUND'],
            '404 tanpa isi' => [404, null],
            '405 metode tidak diizinkan' => [405, null],
            '301 dipindah permanen' => [301, null],
            '302 dialihkan' => [302, null],
            '307 dialihkan sementara' => [307, null],
            '308 dipindah permanen' => [308, null],
        ];
    }

    // ----------------------------------------------------------------------------------------- satu baris per target (60 dan 108)

    #[DataProvider('wrongUrlAnswers')]
    public function test_url_salah_menghanguskan_tepat_satu_baris_dari_enam_puluh_lalu_menahan_target(int $status, ?string $code): void
    {
        $rows = $this->pendingRows(60);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl($status, $code);

        $first = $this->sendOutbox();

        $this->assertSame(1, $first->failed, 'hanya satu baris yang ditolak (sebelum L-7c: 25 baris per eksekusi)');
        $this->assertSame(1, $this->requestsTo(), 'redirect tidak diikuti dan baris berikutnya tidak dicoba: satu permintaan');
        $this->assertSame(24, $first->deferred, 'sisa batch (24 dari 25) ditunda tanpa dicoba');
        $this->assertSame(['gagal' => 1, 'menunggu' => 59], $this->statusCounts());
        $this->assertStringStartsWith('URL target tidak ditemukan atau ditolak FMS (HTTP '.$status.')', (string) $first->halted['staging']);
        $this->assertStringContainsString('target ditahan', (string) $first->halted['staging']);

        $marker = $this->marker();
        $this->assertNotNull($marker);
        $this->assertSame($rows[0]->id, $marker->id, 'penanda = baris yang pertama ditolak');
        $this->assertSame(FmsConfig::credentialFingerprint('staging'), $marker->sidik_kredensial);
        $this->assertSame($status, $marker->last_http_status);
        $this->assertNull($marker->last_reason, 'kode reason dari URL yang salah tidak disimpan (U-51)');
        $this->assertStringContainsString('URL target tidak ditemukan atau ditolak FMS (HTTP '.$status, (string) $marker->alasan_catatan);
        $this->assertStringContainsString(FmsTargetHold::NOTE_SENTENCE, (string) $marker->alasan_catatan);

        $untouched = FmsOutbox::sales()->where('target', 'staging')->withStatus(FmsOutbox::STATUS_PENDING)->get();
        $this->assertCount(59, $untouched);
        foreach ($untouched as $row) {
            $this->assertSame(0, (int) $row->attempts, 'baris lain tidak diklaim dan tidak dicoba');
            $this->assertNull($row->locked_until);
            $this->assertNull($row->sidik_kredensial);
            $this->assertNull($row->alasan_catatan);
        }

        // Eksekusi 2 dan 3 (dan sesudahnya): target ditahan, nol permintaan, sebabnya url.
        foreach ([1, 2, 3, 10] as $minute) {
            $report = $this->nextMinute();

            $this->assertSame(0, $report->attempted(), "menit {$minute}");
            $this->assertSame(0, $report->deferred);
            $this->assertArrayHasKey('staging', $report->suspended);
            $this->assertSame(FmsTargetHold::CAUSE_URL, $report->suspended['staging']->cause);
            $this->assertSame(59, $report->suspended['staging']->pending);
            $this->assertSame([], $report->activeTargets());
        }

        $this->assertSame(1, $this->requestsTo(), 'URL salah tidak membuat permintaan baru sama sekali');
        $this->assertSame(['gagal' => 1, 'menunggu' => 59], $this->statusCounts());
        $this->assertNotContains('lain.example.test', array_map(fn (string $url) => (string) parse_url($url, PHP_URL_HOST), $this->outbound), 'redirect tidak diikuti');
    }

    #[DataProvider('wrongUrlAnswers')]
    public function test_url_salah_dengan_seratus_delapan_baris_dan_batas_kecil_tetap_satu_baris_gagal(int $status, ?string $code): void
    {
        $this->pendingRows(108);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl($status, $code);

        $this->sendOutbox(7);
        for ($minute = 1; $minute <= 6; $minute++) {
            $this->nextMinute(7);
        }

        $this->assertSame(1, $this->requestsTo(), 'tujuh eksekusi: satu permintaan (sebelum L-7c seluruh 108 baris hangus dalam 5 menit)');
        $this->assertSame(['gagal' => 1, 'menunggu' => 107], $this->statusCounts());
    }

    public function test_penanda_tertulis_dengan_catatan_redirect_hanya_untuk_3xx(): void
    {
        $this->pendingRows(2);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl(302);
        $this->sendOutbox();

        $this->assertStringContainsString('HTTP 302; redirect tidak diikuti', (string) $this->marker()->alasan_catatan);

        $this->perform(FmsTindakanAdmin::AKSI_TUTUP, $this->marker());
        $this->answerWrongUrl(404, 'NOT_FOUND');
        $this->nextMinute();

        $this->assertStringNotContainsString('redirect', (string) $this->marker()->alasan_catatan);
    }

    // ------------------------------------------------------------------------------------------------------------- lepas otomatis

    #[DataProvider('wrongUrlAnswers')]
    public function test_url_diperbaiki_di_env_melepas_penahanan_sendiri_dan_baris_terkirim_dengan_kunci_dan_isi_yang_sama(int $status, ?string $code): void
    {
        $rows = $this->pendingRows(60);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl($status, $code);
        $this->sendOutbox();
        $this->nextMinute();
        $this->assertSame(1, $this->requestsTo(), 'prasyarat: ditahan');
        $firstRequest = $this->fmsRequests[0]['request'];
        $firstKey = $this->headerOf($firstRequest, 'Idempotency-Key');
        $firstBody = $firstRequest->body();

        $this->fixUrl();
        $sent = 0;
        $stale = 0;

        for ($minute = 1; $minute <= 3; $minute++) {
            $report = $this->nextMinute();
            $sent += $report->sent;
            $stale += $report->staleRequeued;
        }

        $this->assertSame(1, $stale, 'penanda lama (sidik basi) dikembalikan ke antrean oleh pengirim');
        $this->assertSame(60, $sent, 'seluruh antrean terkirim tanpa satu klik pun');
        $this->assertSame(['terkirim' => 60], $this->statusCounts());
        $this->assertNull($this->marker(), 'tidak ada lagi penanda');

        $marker = $rows[0]->fresh();
        $this->assertSame(FmsOutbox::STATUS_SENT, $marker->status);
        $this->assertSame(2, (int) $marker->attempts, 'percobaan pertama ditolak, kedua diterima');
        $this->assertNull($marker->sidik_kredensial);

        $retried = collect($this->fmsRequests)->first(fn (array $entry) => $entry !== $this->fmsRequests[0] && $this->headerOf($entry['request'], 'Idempotency-Key') === $firstKey);
        $this->assertNotNull($retried, 'penanda dikirim lagi');
        $this->assertSame($firstKey, $this->headerOf($retried['request'], 'Idempotency-Key'), 'kunci Idempotency sama');
        $this->assertSame($firstBody, $retried['request']->body(), 'isi beku sama byte demi byte');
        $this->assertStringContainsString('/v2/', $retried['request']->url(), 'percobaan kedua memakai URL yang sudah diperbaiki');
    }

    #[DataProvider('configChanges')]
    public function test_perubahan_url_key_id_atau_rahasia_semuanya_melepas_penahanan_sebab_url(string $field): void
    {
        $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl(404);
        $this->sendOutbox();
        $this->nextMinute();
        $this->assertSame(1, $this->requestsTo());

        $connections = config('fms.connections');
        $connections['staging'][$field] = match ($field) {
            'url' => self::FIXED_URL,
            'key_id' => 'fmsk_baru0123456789abcdef',
            default => 'fmss_STAGING-palsu-uji-baru',
        };
        config(['fms.connections' => $connections]);
        $this->answerCreated();

        $report = $this->nextMinute();

        $this->assertSame([], $report->suspended, "{$field} berubah: lepas");
        $this->assertSame(1, $report->staleRequeued);
        $this->assertSame(3, $report->sent);
    }

    /** @return array<string, array{0: string}> */
    public static function configChanges(): array
    {
        return ['URL' => ['url'], 'Key ID' => ['key_id'], 'rahasia' => ['secret']];
    }

    public function test_url_baru_yang_juga_salah_menolak_baris_penanda_yang_sama_lalu_menahan_lagi_tanpa_menghanguskan_baris_lain(): void
    {
        $rows = $this->pendingRows(40);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl(404);
        $this->sendOutbox();
        $oldFingerprint = $this->marker()->sidik_kredensial;

        // URL "diperbaiki" ke alamat lain yang juga salah (tidak memuat /v2/).
        $connections = config('fms.connections');
        $connections['staging']['url'] = 'https://fms-staging.example.test/api/integration/v1/lms-penjualan';
        config(['fms.connections' => $connections]);

        $second = $this->nextMinute();
        $this->assertSame(1, $second->failed, 'satu penolakan per PERUBAHAN konfigurasi, bukan per menit');
        $this->assertSame(1, $second->staleRequeued);

        for ($minute = 1; $minute <= 5; $minute++) {
            $this->assertSame(0, $this->nextMinute()->attempted());
        }

        $this->assertSame(2, $this->requestsTo());
        $this->assertSame(['gagal' => 1, 'menunggu' => 39], $this->statusCounts());
        $marker = $this->marker();
        $this->assertSame($rows[0]->id, $marker->id, 'baris yang SAMA menjadi penanda lagi');
        $this->assertNotSame($oldFingerprint, $marker->sidik_kredensial);
        $this->assertSame(FmsConfig::credentialFingerprint('staging'), $marker->sidik_kredensial);
    }

    // ----------------------------------------------------------------------------------------------------- Coba lagi dan Tutup

    public function test_perbaikan_di_sisi_fms_tanpa_ubah_lms_cukup_satu_klik_coba_lagi_pada_penanda_url(): void
    {
        $rows = $this->pendingRows(30);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl(404, 'NOT_FOUND');
        $this->sendOutbox();
        for ($minute = 0; $minute < 120; $minute++) {
            $this->nextMinute();
        }
        $this->assertSame(1, $this->requestsTo());

        $this->answerCreated();
        $result = $this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $this->marker());
        $this->assertTrue($result->ok);
        $this->assertStringNotContainsString('masih ditahan', $result->message, 'penanda tunggal dikembalikan: tidak ada lagi yang menahan target');

        $total = 0;
        for ($minute = 0; $minute < 3; $minute++) {
            $total += $this->nextMinute()->sent;
        }

        $this->assertSame(30, $total);
        $this->assertSame(['terkirim' => 30], $this->statusCounts());
        $this->assertSame(FmsOutbox::STATUS_SENT, $rows[0]->fresh()->status);
    }

    public function test_coba_lagi_pada_penanda_url_yang_ditolak_lagi_menghanguskan_baris_yang_sama_tanpa_menyentuh_baris_lain(): void
    {
        $this->pendingRows(4);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl(405);
        $this->sendOutbox();
        $marker = $this->marker();
        $others = FmsOutbox::sales()->where('target', 'staging')->where('id', '!=', $marker->id)->orderBy('id')->get();
        $snapshots = $others->map(fn (FmsOutbox $row) => (array) DB::table('fms_outbox')->find($row->id))->all();

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $marker)->ok);
        $report = $this->nextMinute();

        $this->assertSame(1, $report->failed);
        $this->assertSame(2, $this->requestsTo(), 'tepat satu permintaan tambahan: penanda dicoba lagi');
        $again = $marker->fresh();
        $this->assertSame(FmsOutbox::STATUS_FAILED, $again->status, 'baris yang SAMA gagal lagi');
        $this->assertSame(2, (int) $again->attempts);
        $this->assertSame($marker->sidik_kredensial, $again->sidik_kredensial);
        $this->assertSame($snapshots, $others->map(fn (FmsOutbox $row) => (array) DB::table('fms_outbox')->find($row->id))->all(), 'baris lain sama sekali tidak berubah');
        $this->assertSame(0, $this->nextMinute()->attempted());
    }

    public function test_tutup_penanda_url_melepas_penahanan_dan_baris_tertua_berikutnya_menjadi_penanda_bila_url_masih_salah(): void
    {
        $rows = $this->pendingRows(4);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl(302);
        $this->sendOutbox();
        $marker = $this->marker();

        $result = $this->perform(FmsTindakanAdmin::AKSI_TUTUP, $marker);
        $this->assertTrue($result->ok);
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $marker->fresh()->status);
        $this->assertNull(FmsTargetHold::activeFor(['staging'])['staging'] ?? null);

        $report = $this->nextMinute();
        $this->assertSame(1, $report->failed, 'URL masih salah: satu baris per tindakan admin, bukan per menit');
        $this->assertSame($rows[1]->id, $this->marker()->id);
        $this->assertSame(0, $this->nextMinute()->attempted());
        $this->assertSame(['ditutup' => 1, 'gagal' => 1, 'menunggu' => 2], $this->statusCounts());
    }

    public function test_pesan_hasil_coba_lagi_dan_tutup_menyebut_sebab_url_bila_target_masih_ditahan(): void
    {
        $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl(404);
        $this->sendOutbox();
        $first = $this->marker();
        // Penanda kedua (mis. dua eksekusi yang tumpang tindih) supaya target masih ditahan sesudah Tutup pada penanda pertama.
        $second = $this->markerRow(404);

        $closed = $this->perform(FmsTindakanAdmin::AKSI_TUTUP, $first);

        $this->assertTrue($closed->ok);
        $this->assertStringContainsString('Target staging masih ditahan oleh baris penanda #'.$second->id, $closed->message);

        $retry = $this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $second);
        $this->assertTrue($retry->ok);
        $this->assertStringNotContainsString('masih ditahan', $retry->message, 'Coba lagi pada penanda terakhir melepas penahanan');

        // Coba lagi pada baris menunggu biasa di target yang ditahan menyebut sebab URL.
        $this->markerRow(404);
        $failedPlain = $this->outboxRow([
            'transaction_id' => ++$this->sequence, 'target' => 'staging', 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null,
            'attempts' => 1, 'last_http_status' => 400, 'alasan_catatan' => 'FMS menolak permintaan (HTTP 400).',
        ]);
        $remark = $this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $failedPlain);

        $this->assertTrue($remark->ok);
        $this->assertStringContainsString('masih ditahan (URL target tidak ditemukan atau ditolak FMS; baris penanda #', $remark->message);
        $this->assertStringNotContainsString('FMS menolak kredensial', $remark->message);
    }

    // ---------------------------------------------------------------------------------------------------------- target lain

    public function test_target_lain_dengan_konfigurasi_benar_tetap_terkirim_selama_satu_target_ditahan(): void
    {
        $this->pendingRows(10, 'staging');
        $this->pendingRows(10, 'produksi');
        $this->enableFmsSync();
        $this->answerWrongUrl(404, null, 'staging');

        $first = $this->sendOutbox();
        $this->assertSame(1, $first->failed, 'staging: satu baris');
        $this->assertSame(10, $first->sent, 'produksi berjalan terus dalam eksekusi yang sama');
        $this->assertSame(['gagal' => 1, 'menunggu' => 9], $this->statusCounts('staging'));

        $this->pendingRows(5, 'produksi');
        $second = $this->nextMinute();
        $this->assertArrayHasKey('staging', $second->suspended);
        $this->assertArrayNotHasKey('produksi', $second->suspended);
        $this->assertSame(5, $second->sent, 'produksi tetap mengalir pada eksekusi berikutnya selagi staging ditahan');
        $this->assertSame(1, $this->requestsTo('staging'));
        $this->assertSame(['terkirim' => 15], $this->statusCounts('produksi'));
    }

    public function test_dua_target_dengan_sebab_berbeda_tercatat_terpisah(): void
    {
        $this->pendingRows(5, 'staging');
        $this->pendingRows(5, 'produksi');
        $this->enableFmsSync();
        $this->respond(fn (Request $request, string $target) => $target === 'staging'
            ? $this->wrongUrlResponse(404)
            : Http::response(['error' => ['code' => 'AUTH_FAILED']], 401));

        $this->sendOutbox();
        $report = $this->nextMinute();

        $this->assertSame(FmsTargetHold::CAUSE_URL, $report->suspended['staging']->cause);
        $this->assertSame(FmsTargetHold::CAUSE_CREDENTIAL, $report->suspended['produksi']->cause);
        $this->assertSame('HTTP 404', $report->suspended['staging']->describe());
        $this->assertSame('HTTP 401 AUTH_FAILED', $report->suspended['produksi']->describe());
        $this->assertSame(1, $this->requestsTo('staging'));
        $this->assertSame(1, $this->requestsTo('produksi'));
    }

    // ------------------------------------------------------------------------------------------------- kredensial: tidak berubah

    #[DataProvider('credentialAnswers')]
    public function test_401_auth_failed_dan_403_tetap_menahan_dengan_sebab_kredensial_dan_teks_l7b(int $status, ?string $code): void
    {
        $this->pendingRows(60);
        $this->enableFmsSync(['staging']);
        $this->respond(fn () => $code === null ? Http::response('', $status) : Http::response(['error' => ['code' => $code, 'message' => 'x']], $status));

        $first = $this->sendOutbox();
        $report = $this->nextMinute();

        $this->assertSame(1, $first->failed);
        $this->assertSame(1, $this->requestsTo());
        $this->assertSame(
            'kredensial ditolak FMS (HTTP '.$status.'): target ditahan sampai URL, Key ID, atau rahasia berubah atau baris penanda dicoba lagi; sisa baris tidak dikirim',
            $first->halted['staging'],
            'teks L-7b tidak berubah satu byte',
        );
        $this->assertSame(FmsTargetHold::CAUSE_CREDENTIAL, $report->suspended['staging']->cause);
        $marker = $this->marker();
        $this->assertSame($code, $marker->last_reason, 'kode reason sebab kredensial tetap disimpan seperti L-7b');
        $this->assertSame(
            'FMS menolak permintaan (HTTP '.$status.($code !== null ? ', '.$code : '').'; kredensial ditolak). Berhenti sampai diperbaiki: periksa URL, Key ID, dan rahasia target di .env.'.FmsTargetHold::NOTE_SENTENCE,
            $marker->alasan_catatan,
            'catatan penanda menyebut sebab: kredensial ditolak',
        );
    }

    /** @return array<string, array{0: int, 1: ?string}> */
    public static function credentialAnswers(): array
    {
        return [
            '401 AUTH_FAILED' => [401, 'AUTH_FAILED'],
            '401 tanpa kode' => [401, null],
            '403 FORBIDDEN' => [403, 'FORBIDDEN'],
            '403 FORBIDDEN_IP' => [403, 'FORBIDDEN_IP'],
        ];
    }

    // ----------------------------------------------------------------------------------------------- yang TIDAK menahan target

    #[DataProvider('nonHoldAnswers')]
    public function test_jawaban_selain_kredensial_dan_url_tidak_membuat_penanda_dan_tidak_menahan(string $kind, int $status, ?string $code): void
    {
        $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        $this->respond(function (Request $request) use ($kind, $status, $code) {
            if ($kind === 'timeout') {
                throw self::timeoutError($request);
            }

            return $code === null ? Http::response('', $status) : Http::response(['error' => ['code' => $code, 'message' => 'x']], $status);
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
    public static function nonHoldAnswers(): array
    {
        return [
            '401 TIMESTAMP_SKEW' => ['http', 401, 'TIMESTAMP_SKEW'],
            '401 NONCE_REPLAYED' => ['http', 401, 'NONCE_REPLAYED'],
            '400 permintaan salah' => ['http', 400, 'IDEMPOTENCY_KEY_INVALID'],
            '409 konflik' => ['http', 409, 'LMS_TRANSACTION_CONFLICT'],
            '409 sedang diproses' => ['http', 409, 'IDEMPOTENCY_IN_PROGRESS'],
            '410 hilang' => ['http', 410, null],
            '413 terlalu besar' => ['http', 413, 'PAYLOAD_TOO_LARGE'],
            '421 salah alamat' => ['http', 421, null],
            '422 ditolak data' => ['http', 422, 'VALIDATION_FAILED'],
            '429 batas laju' => ['http', 429, 'RATE_LIMITED'],
            '500 galat server' => ['http', 500, 'INTERNAL'],
            '503 tidak tersedia' => ['http', 503, 'UNAVAILABLE'],
            '299 2xx tak terduga' => ['http', 299, null],
            'timeout' => ['timeout', 0, null],
        ];
    }

    #[DataProvider('boundaryAnswers')]
    public function test_batas_status_299_300_399_dan_400(int $status, bool $holds): void
    {
        $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        $this->respond(fn () => Http::response('', $status));

        $this->sendOutbox();

        $this->assertSame($holds, FmsOutbox::whereNotNull('sidik_kredensial')->exists(), "HTTP {$status}");
        $this->assertSame($holds, isset(FmsTargetHold::activeFor(['staging'])['staging']), "HTTP {$status}");
    }

    /** @return array<string, array{0: int, 1: bool}> */
    public static function boundaryAnswers(): array
    {
        return [
            '299 bukan masalah URL' => [299, false],
            '300 batas bawah 3xx' => [300, true],
            '399 batas atas 3xx' => [399, true],
            '400 bukan masalah URL' => [400, false],
            '404' => [404, true],
            '405' => [405, true],
            '406 bukan masalah URL' => [406, false],
        ];
    }

    public function test_400_pada_satu_baris_tetap_hanya_menggagalkan_baris_itu_dan_tidak_menghentikan_baris_lain(): void
    {
        $rows = $this->pendingRows(4);
        $this->enableFmsSync(['staging']);
        $this->respond(fn (Request $request, string $t, int $nth) => $nth === 1 ? Http::response(['error' => ['code' => 'IDEMPOTENCY_KEY_INVALID']], 400) : self::created());

        $report = $this->sendOutbox();

        $this->assertSame(1, $report->failed);
        $this->assertSame(3, $report->sent, 'baris lain tetap dikirim (400 tidak berubah)');
        $this->assertSame([], $report->halted);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $rows[0]->fresh()->status);
        $this->assertNull($rows[0]->fresh()->sidik_kredensial);
    }

    public function test_baris_gagal_biasa_dengan_status_404_tanpa_sidik_atau_sidik_lain_bukan_penanda(): void
    {
        $this->enableFmsSync(['staging']);
        $this->outboxRow(['target' => 'staging', 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'last_http_status' => 404]);
        $this->outboxRow(['target' => 'staging', 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'last_http_status' => 404, 'sidik_kredensial' => '0000000000000000']);
        $pending = $this->pendingRow();

        $this->assertSame([], FmsTargetHold::activeFor(['staging']));

        $this->answerCreated();
        $report = $this->sendOutbox();

        $this->assertSame([], $report->suspended);
        $this->assertSame(FmsOutbox::STATUS_SENT, $pending->fresh()->status);
    }

    // ------------------------------------------------------------------------------------------------- penanda L-7b lama dan campuran

    public function test_penanda_l7b_lama_dibaca_sebab_kredensial_apa_pun_statusnya(): void
    {
        $this->enableFmsSync(['staging', 'produksi']);

        foreach ([['staging', 401, 'AUTH_FAILED'], ['produksi', null, null]] as [$target, $status, $reason]) {
            $this->markerRow($status ?? 401, $target, ['last_http_status' => $status, 'last_reason' => $reason, 'alasan_catatan' => 'FMS menolak permintaan (HTTP 401, AUTH_FAILED). Berhenti sampai diperbaiki.'.FmsTargetHold::NOTE_SENTENCE]);
        }

        $holds = FmsTargetHold::activeFor(['staging', 'produksi']);

        $this->assertSame(FmsTargetHold::CAUSE_CREDENTIAL, $holds['staging']->cause);
        $this->assertSame('HTTP 401 AUTH_FAILED', $holds['staging']->describe(), 'teks L-7b tidak berubah');
        $this->assertSame(FmsTargetHold::CAUSE_CREDENTIAL, $holds['produksi']->cause, 'status kosong dibaca kredensial');
        $this->assertSame('HTTP ?', $holds['produksi']->describe());
    }

    public function test_dua_penanda_sebab_berbeda_pada_satu_target_sebab_tertua_tampil_dan_semua_sebab_tercatat(): void
    {
        $this->enableFmsSync(['staging']);
        $older = $this->markerRow(401, 'staging', ['last_reason' => 'AUTH_FAILED']);
        $newer = $this->markerRow(404);
        $this->pendingRows(3);

        $hold = FmsTargetHold::activeFor(['staging'])['staging'];

        $this->assertSame($older->id, $hold->outboxId, 'penanda tertua jadi acuan');
        $this->assertSame(FmsTargetHold::CAUSE_CREDENTIAL, $hold->cause);
        $this->assertSame([FmsTargetHold::CAUSE_CREDENTIAL, FmsTargetHold::CAUSE_URL], $hold->allCauses());
        $this->assertTrue($hold->mixedCauses());
        $this->assertSame(2, $hold->markers);

        // Tutup penanda tertua: penahanan tersisa oleh penanda URL, dan sebab yang tampil berganti.
        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_TUTUP, $older)->ok);
        $left = FmsTargetHold::activeFor(['staging'])['staging'];
        $this->assertSame($newer->id, $left->outboxId);
        $this->assertSame(FmsTargetHold::CAUSE_URL, $left->cause);
        $this->assertFalse($left->mixedCauses());
    }

    public function test_coba_lagi_pada_salah_satu_penanda_campuran_melepas_semuanya_sekaligus(): void
    {
        $this->enableFmsSync(['staging']);
        $url = $this->markerRow(404);
        $credential = $this->markerRow(403, 'staging', ['last_reason' => 'FORBIDDEN']);
        $pending = $this->pendingRows(2);

        $result = $this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $url);

        $this->assertTrue($result->ok);
        $this->assertStringContainsString('1 baris penanda lain target staging ikut dikembalikan', $result->message);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $credential->fresh()->status);
        $this->assertNull(FmsTargetHold::activeFor(['staging'])['staging'] ?? null);

        $this->answerCreated();
        $report = $this->sendOutbox();
        $this->assertSame(4, $report->sent);
        $this->assertSame(FmsOutbox::STATUS_SENT, $pending[0]->fresh()->status);
    }

    public function test_dua_penanda_campuran_lepas_otomatis_serentak_karena_sidik_sama(): void
    {
        $this->enableFmsSync(['staging']);
        $a = $this->markerRow(401);
        $b = $this->markerRow(404);
        $this->fixUrl();
        $this->answerCreated();

        $report = $this->sendOutbox();

        $this->assertSame(2, $report->staleRequeued);
        $this->assertSame(2, $report->sent);
        $this->assertSame(FmsOutbox::STATUS_SENT, $a->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_SENT, $b->fresh()->status);
    }

    // ----------------------------------------------------------------------------------------------------------------- probe

    public function test_probe_pada_sebab_url_hanya_mengirim_baris_penanda_dan_tidak_menghanguskan_baris_lain(): void
    {
        config(['fms.hold_probe_minutes' => 30]);
        $this->pendingRows(40);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl(404);
        $this->sendOutbox();
        $marker = $this->marker();
        $this->assertSame(1, $this->requestsTo());

        // Sebelum 30 menit: tidak ada probe.
        Carbon::setTestNow(now()->addMinutes(29));
        $this->assertSame(0, $this->sendOutbox()->probed);
        $this->assertSame(1, $this->requestsTo());

        // Sesudah 30 menit: SATU permintaan, hanya ke baris penanda; ditolak lagi = tetap ditahan.
        Carbon::setTestNow(now()->addMinutes(2));
        $report = $this->sendOutbox();

        $this->assertSame(1, $report->probed);
        $this->assertSame(2, $this->requestsTo(), 'tepat satu permintaan probe');
        $this->assertSame(1, $report->failed);
        $this->assertSame($marker->id, $this->marker()->id, 'baris yang SAMA menjadi penanda lagi');
        $this->assertSame(['gagal' => 1, 'menunggu' => 39], $this->statusCounts(), 'tidak ada baris lain yang hangus');
        $this->assertArrayHasKey('staging', $report->suspended);
        $this->assertSame(FmsTargetHold::CAUSE_URL, $report->suspended['staging']->cause);

        // Menit berikutnya: probe belum jatuh tempo lagi.
        $this->assertSame(0, $this->nextMinute()->probed);
        $this->assertSame(2, $this->requestsTo());
    }

    public function test_probe_diterima_sesudah_url_benar_di_sisi_fms_melepas_penahanan_dan_antrean_mengalir(): void
    {
        config(['fms.hold_probe_minutes' => 30]);
        $rows = $this->pendingRows(10);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl(302);
        $this->sendOutbox();

        // FMS atau proksi pulih (URL sama): probe diterima.
        $this->answerCreated();
        Carbon::setTestNow(now()->addMinutes(31));
        $report = $this->sendOutbox();

        $this->assertSame(1, $report->probed);
        $this->assertSame([], $report->suspended);
        $this->assertSame(10, $report->sent, 'penanda dan sembilan baris sesudahnya terkirim dalam eksekusi yang sama');
        $this->assertSame(['terkirim' => 10], $this->statusCounts());
        $this->assertSame('lms-tx:'.$rows[0]->transaction_id, $this->fmsKeysSentTo('staging')[1], 'probe memakai kunci Idempotency baris penanda');
    }

    public function test_probe_yang_dijawab_401_mengganti_sebab_baris_penanda_yang_sama_dari_url_ke_kredensial(): void
    {
        config(['fms.hold_probe_minutes' => 30]);
        $this->pendingRows(5);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl(404);
        $this->sendOutbox();
        $this->assertSame(FmsTargetHold::CAUSE_URL, FmsTargetHold::activeFor(['staging'])['staging']->cause);

        $this->respond(fn () => Http::response(['error' => ['code' => 'AUTH_FAILED']], 401));
        Carbon::setTestNow(now()->addMinutes(31));
        $report = $this->sendOutbox();

        $this->assertSame(1, $report->probed);
        $this->assertSame(FmsTargetHold::CAUSE_CREDENTIAL, $report->suspended['staging']->cause, 'jawaban berganti: sebab ikut berganti');
        $this->assertSame(1, FmsOutbox::sales()->withStatus(FmsOutbox::STATUS_FAILED)->count());
        $this->assertSame('AUTH_FAILED', $this->marker()->last_reason);
    }

    // ------------------------------------------------------------------------------------------------------ skema lama dan saklar

    public function test_tanpa_kolom_sidik_url_salah_menghentikan_sisa_baris_eksekusi_itu_tanpa_menyebut_kolomnya(): void
    {
        $migration = require base_path('database/migrations/2026_12_27_100000_add_sidik_kredensial_to_fms_outbox_table.php');

        try {
            $migration->down();
            $this->assertFalse(FmsOutboxSchema::hasL7b());

            $this->pendingRows(60);
            $this->enableFmsSync(['staging']);
            $this->answerWrongUrl(404);
            $statements = [];
            DB::listen(function ($query) use (&$statements) {
                $statements[] = strtolower($query->sql);
            });

            $first = $this->sendOutbox();

            $this->assertSame(1, $first->failed, 'satu baris hangus, bukan satu batch (U-52)');
            $this->assertSame(1, $this->requestsTo());
            $this->assertSame(24, $first->deferred);
            $this->assertSame([], $first->suspended);
            $this->assertSame(
                'URL target tidak ditemukan atau ditolak FMS (HTTP 404): sisa baris target ini tidak dikirim pada eksekusi ini',
                $first->halted['staging'],
            );
            $this->assertStringNotContainsString('ditahan', (string) $first->halted['staging'], 'tanpa kolom tidak ada penahanan lintas eksekusi');
            $this->assertSame([], array_values(array_filter($statements, fn (string $sql) => str_contains($sql, 'sidik_kredensial'))), 'kolom yang belum ada tidak pernah disebut');
            $this->assertStringNotContainsString('ditahan', (string) FmsOutbox::where('status', FmsOutbox::STATUS_FAILED)->first()->alasan_catatan);
        } finally {
            Carbon::setTestNow();
            $this->artisan('migrate:fresh', ['--force' => true]);
        }

        $this->assertTrue(FmsOutboxSchema::hasL7b(), 'skema dipulihkan');
    }

    public function test_saklar_mati_dengan_penanda_url_nol_permintaan_dan_tanpa_kueri_penahanan(): void
    {
        $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl(404);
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

    public function test_dry_run_melaporkan_penahanan_url_tanpa_permintaan_dan_tanpa_mengubah_baris(): void
    {
        $this->pendingRows(3, 'staging');
        $this->pendingRows(2, 'produksi');
        $this->enableFmsSync();
        $this->respond(fn (Request $request, string $target) => $target === 'staging' ? $this->wrongUrlResponse(405) : Http::response(['error' => ['code' => 'INTERNAL']], 500));
        $this->sendOutbox(1, ['staging']);
        $requestsBefore = count($this->fmsRequests);
        $snapshot = FmsOutbox::orderBy('id')->get()->map(fn (FmsOutbox $row) => (array) DB::table('fms_outbox')->find($row->id))->all();

        $report = $this->sendOutbox(null, [], true);

        $this->assertArrayHasKey('staging', $report->suspended);
        $this->assertSame(FmsTargetHold::CAUSE_URL, $report->suspended['staging']->cause);
        $this->assertSame(2, $report->suspended['staging']->pending);
        $this->assertSame(2, $report->wouldSend, 'hanya produksi yang akan dikirim; baris staging tidak dihitung');
        $this->assertSame($requestsBefore, count($this->fmsRequests));
        $this->assertSame($snapshot, FmsOutbox::orderBy('id')->get()->map(fn (FmsOutbox $row) => (array) DB::table('fms_outbox')->find($row->id))->all(), 'dry-run tidak mengubah baris');
    }

    // ---------------------------------------------------------------------------------------------------------- log dan privasi

    public function test_log_penahanan_memuat_sebab_tanpa_kode_reason_dan_hanya_satu_per_kejadian(): void
    {
        $this->pendingRows(10);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl(404, 'NOT_FOUND');

        $this->sendOutbox();
        for ($minute = 1; $minute < 60; $minute++) {
            $this->nextMinute();
        }

        $held = array_values(array_filter($this->loggedLines, fn (string $line) => str_contains($line, 'fms.target_held')));
        $this->assertCount(1, $held, '60 menit cron, satu baris log');
        $this->assertStringContainsString('"cause":"url"', $held[0]);
        $this->assertStringContainsString('"http":404', $held[0]);
        $this->assertStringContainsString('"reason":null', $held[0]);
        $this->assertStringNotContainsString('NOT_FOUND', $this->logText(), 'kode reason dari URL yang salah tidak dicatat');
    }

    public function test_log_penahanan_sebab_kredensial_memuat_sebab_dan_kode_reason_seperti_l7b(): void
    {
        $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        $this->respond(fn () => Http::response(['error' => ['code' => 'AUTH_FAILED']], 401));

        $this->sendOutbox();

        $held = array_values(array_filter($this->loggedLines, fn (string $line) => str_contains($line, 'fms.target_held')));
        $this->assertCount(1, $held);
        $this->assertStringContainsString('"cause":"kredensial"', $held[0]);
        $this->assertStringContainsString('"reason":"AUTH_FAILED"', $held[0]);
    }

    public function test_respons_berisi_location_host_nama_pembeli_dan_kode_berbentuk_host_tidak_masuk_kolom_log_atau_laporan(): void
    {
        $buyer = $this->makeUser('student');
        $this->queueSale('150000.00', [], $buyer);
        $this->queueSale('150000.00', [], $buyer);
        $this->enableFmsSync(['staging']);
        $this->respond(fn () => Http::response(
            ['error' => ['code' => 'fms-lain.example.test', 'reason' => 'host.dalam.reason', 'message' => 'Halaman milik '.$buyer->name.' '.$buyer->email.' ada di https://lain.example.test/x']],
            302,
            ['Location' => 'https://lain.example.test/halaman-lain?token=rahasia-lokasi'],
        ));

        $first = $this->sendOutbox();
        $second = $this->nextMinute();
        $this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $this->marker());
        $this->nextMinute();

        $surfaces = [
            'kolom outbox' => DB::table('fms_outbox')->get(['alasan_catatan', 'last_error', 'last_reason', 'sidik_kredensial', 'alasan_kode'])->map(fn ($row) => json_encode($row, JSON_UNESCAPED_UNICODE))->implode("\n"),
            'log' => $this->logText(),
            'halted' => implode("\n", $first->halted),
            'ditahan' => implode("\n", array_map(fn ($hold) => $hold->describe().' '.$hold->cause.' '.$hold->mixedNote(), $second->suspended)),
            'riwayat' => DB::table('fms_tindakan_admin')->get()->map(fn ($row) => json_encode($row, JSON_UNESCAPED_UNICODE))->implode("\n"),
        ];

        $needles = array_merge($this->secretNeedles(), [$buyer->name, $buyer->email, 'rahasia-lokasi', 'lain.example.test', 'host.dalam.reason', 'halaman-lain']);

        foreach ($surfaces as $label => $text) {
            $this->assertNotSame('', trim($text), "permukaan {$label} tidak kosong");
            foreach (array_filter($needles) as $needle) {
                $this->assertStringNotContainsString((string) $needle, $text, "{$label} memuat nilai yang tidak boleh dicatat");
            }
        }

        $this->assertNull(FmsOutbox::sales()->where('target', 'staging')->whereNotNull('last_reason')->first(), 'kode reason dari URL yang salah tidak disimpan di baris mana pun');
    }

    public function test_permintaan_tidak_pernah_mengikuti_redirect_ke_host_lain(): void
    {
        $this->pendingRows(5);
        $this->enableFmsSync(['staging']);
        $this->answerWrongUrl(301);

        $this->sendOutbox();
        $this->nextMinute();

        $hosts = array_unique(array_map(fn (string $url) => (string) parse_url($url, PHP_URL_HOST), $this->outbound));
        $this->assertSame(['fms-staging.example.test'], array_values($hosts), 'tidak ada permintaan ke host tujuan redirect');
    }

    // --------------------------------------------------------------------------------------------- jawaban berurutan campuran

    public function test_urutan_nyata_timeout_lalu_404_menahan_target_dan_baris_dengan_percobaan_dua_menjadi_penanda(): void
    {
        $rows = $this->pendingRows(5);
        $this->enableFmsSync(['staging']);
        $this->respond(function (Request $request, string $t, int $nth) {
            if ($nth === 1) {
                throw self::timeoutError($request);
            }

            return $this->wrongUrlResponse(404);
        });

        $first = $this->sendOutbox(1);
        $this->assertSame(1, $first->retry, 'timeout: dijadwalkan ulang');
        $this->assertNull($this->marker());

        // Jadwal retry baris pertama jatuh tempo; URL kini menjawab 404: baris yang sama menjadi penanda (attempts 2).
        Carbon::setTestNow(now()->addHour());
        $second = $this->sendOutbox();

        $this->assertSame(1, $second->failed);
        $marker = $this->marker();
        $this->assertSame($rows[0]->id, $marker->id);
        $this->assertSame(2, (int) $marker->attempts);
        $this->assertSame(404, $marker->last_http_status);
        $this->assertSame('HTTP 404', $marker->last_error, 'jejak timeout percobaan pertama tertimpa; satu-satunya jejak tersisa adalah attempts (U-55)');
    }
}
