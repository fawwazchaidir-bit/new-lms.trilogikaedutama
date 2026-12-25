<?php

namespace Tests\Feature\Fms;

use App\Mail\FmsReviewSummaryMail;
use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Services\Fms\FmsOutboxSchema;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsSystemTrail;
use App\Services\Fms\FmsTargetHold;
use App\Support\FmsConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7bSchema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7c, tindak lanjut tinjauan dan audit mutasi (berkas baru; tes L-7c lain tidak diubah):
 *
 *  - F2/R-3: kode reason dari FMS yang berbentuk host (mengandung titik) tidak disimpan, tidak ditampilkan, tidak dicatat di log, dan tidak
 *    disalin ke riwayat permanen untuk sebab kredensial (401/403) seperti yang sudah berlaku untuk sebab URL; kode FMS yang sah tetap seperti L-7b;
 *  - F3/R-2: kalimat "dikembalikan ke antrean otomatis" netral terhadap sebab (URL, Key ID, atau rahasia berubah);
 *  - mutan yang selamat dari audit mutasi: penanda lama tidak diklaim ulang email (N02), urutan baris penahanan di email (X07), pecundang
 *    balapan penanda saudara tidak menulis jejak (X13), skema tanpa kolom finance_notified_at (X11), batas sebab URL 404/405/3xx pada seluruh
 *    rentang status dan 410 tetap gagal biasa (Y05), catatan lama dibersihkan dan dipotong 400 di baris (Y16, Y18).
 *
 * FMS adalah Http::fake; tidak ada jaringan sungguhan. Nilai uji hanya contoh (example.test).
 */
class FmsL7cFollowUpTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7bSchema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const HOST_CODE = 'api.other-app.example';

    private int $sequence = 970000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7bSchema();
        Carbon::setTestNow(Carbon::parse('2027-02-10 03:05:03', 'UTC'));
        $this->setUpFms();
        $this->fakeFms();
        $this->enableFmsSync(['staging', 'produksi']);
        config(['fms.review_notify_email' => 'finance.uji@example.test', 'fms.review_notify_interval' => 60]);
        Mail::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------------------------------------------------------ pembantu

    private function pending(string $target = 'staging'): FmsOutbox
    {
        return $this->outboxRow([
            'transaction_id' => ++$this->sequence, 'target' => $target, 'status' => FmsOutbox::STATUS_PENDING, 'alasan_kode' => null,
            'alasan_catatan' => null, 'next_attempt_at' => null,
        ]);
    }

    /** Penanda AKTIF: sidik cocok dengan konfigurasi target sekarang (seperti yang ditulis pengirim). */
    private function activeMarker(string $target, int $status = 404): FmsOutbox
    {
        return $this->outboxRow([
            'transaction_id' => ++$this->sequence, 'target' => $target, 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null,
            'alasan_catatan' => FmsTargetHold::failureNote(FmsTargetHold::causeFor($status), $status, null, true),
            'attempts' => 1, 'last_http_status' => $status, 'last_attempt_at' => now(), 'sidik_kredensial' => FmsConfig::credentialFingerprint($target),
        ]);
    }

    /** Penanda BASI: sidik dari konfigurasi lama (sidik konfigurasi sekarang berbeda). */
    private function staleMarker(int $status, string $note, ?string $reason = null): FmsOutbox
    {
        return $this->outboxRow([
            'transaction_id' => ++$this->sequence, 'target' => 'staging', 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null,
            'alasan_catatan' => $note.FmsTargetHold::NOTE_SENTENCE, 'attempts' => 1, 'last_http_status' => $status, 'last_reason' => $reason,
            'last_attempt_at' => now(), 'sidik_kredensial' => '0123456789abcdef',
        ]);
    }

    private function fixUrl(): void
    {
        $connections = config('fms.connections');
        $connections['staging']['url'] = 'https://fms-staging.example.test/api/integration/v2/lms-sales';
        config(['fms.connections' => $connections]);
    }

    private function logText(): string
    {
        return implode("\n", $this->loggedLines);
    }

    /** @return array{0: int, 1: string} */
    private function command(string $name, array $options = []): array
    {
        $exit = Artisan::call($name, $options);

        return [$exit, Artisan::output()];
    }

    // ------------------------------------------------------------------------ F2/R-3: kode reason berbentuk host tidak ke mana-mana

    /** @return array<string, array{0: int}> */
    public static function authStatuses(): array
    {
        return ['401' => [401], '403' => [403]];
    }

    #[DataProvider('authStatuses')]
    public function test_kode_reason_berbentuk_host_pada_sebab_kredensial_tidak_disimpan_ditampilkan_atau_dicatat_dan_riwayat_bersih(int $status): void
    {
        $row = $this->pending();
        $this->pending();
        $this->fmsResponder = fn () => Http::response(['error' => ['code' => self::HOST_CODE, 'message' => 'x']], $status);

        $first = $this->sendOutbox();

        $this->assertSame(1, $first->failed);
        $marker = FmsOutbox::whereKey($row->id)->first();
        $this->assertSame(FmsOutbox::STATUS_FAILED, $marker->status);
        $this->assertNotNull($marker->sidik_kredensial, 'tetap menjadi penanda penahanan seperti L-7b');
        $this->assertSame($status, (int) $marker->last_http_status);
        $this->assertNull($marker->last_reason, 'token berbentuk host tidak disimpan');
        $this->assertStringContainsString("FMS menolak permintaan (HTTP {$status}; kredensial ditolak).", (string) $marker->alasan_catatan);
        $this->assertStringNotContainsString(self::HOST_CODE, (string) $marker->alasan_catatan);
        $this->assertStringNotContainsString(self::HOST_CODE, $this->logText(), 'log tidak memuat kode berbentuk host');

        $second = $this->nextMinute();
        $this->assertSame("HTTP {$status}", $second->suspended['staging']->describe(), 'banner tanpa kode berbentuk host');
        $this->assertStringNotContainsString(self::HOST_CODE, implode("\n", array_merge($first->halted, $second->halted)));

        // Perintah dan riwayat sesudah URL diperbaiki: penanda basi kembali, jejak sistem tanpa host.
        $this->fixUrl();
        $this->fmsResponder = fn () => self::created();
        [, $output] = $this->command('fms:send-outbox', ['-v' => true]);

        $this->assertStringNotContainsString(self::HOST_CODE, $output);
        $trail = FmsTindakanAdmin::where('aksi', FmsTindakanAdmin::AKSI_LEPAS_OTOMATIS)->get();
        $this->assertCount(1, $trail);
        $this->assertStringContainsString("Catatan penolakan sebelumnya: FMS menolak permintaan (HTTP {$status}; kredensial ditolak).", (string) $trail->first()->catatan);
        $this->assertStringNotContainsString(self::HOST_CODE, (string) $trail->first()->catatan);
        $this->assertStringNotContainsString(self::HOST_CODE, json_encode(DB::table('fms_outbox')->get(), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString(self::HOST_CODE, $this->logText());
    }

    public function test_kode_fms_yang_sah_tetap_disimpan_dan_ditampilkan_seperti_l7b_untuk_sebab_kredensial(): void
    {
        $row = $this->pending();
        $this->fmsResponder = fn () => Http::response(['error' => ['code' => 'AUTH_FAILED', 'message' => 'x']], 401);

        $this->sendOutbox();
        $report = $this->nextMinute();

        $marker = FmsOutbox::whereKey($row->id)->first();
        $this->assertSame('AUTH_FAILED', $marker->last_reason);
        $this->assertStringContainsString('FMS menolak permintaan (HTTP 401, AUTH_FAILED; kredensial ditolak).', (string) $marker->alasan_catatan);
        $this->assertSame('HTTP 401 AUTH_FAILED', $report->suspended['staging']->describe());
    }

    public function test_kode_reason_berbentuk_host_pada_penolakan_selain_penahanan_tidak_berubah(): void
    {
        $row = $this->pending();
        $this->fmsResponder = fn () => Http::response(['error' => ['code' => 'ERR.DETAIL', 'message' => 'x']], 400);

        $this->sendOutbox();

        $fresh = FmsOutbox::whereKey($row->id)->first();
        $this->assertSame(FmsOutbox::STATUS_FAILED, $fresh->status);
        $this->assertNull($fresh->sidik_kredensial, 'bukan penanda');
        $this->assertSame('ERR.DETAIL', $fresh->last_reason, 'perilaku L-7b untuk penolakan lain tidak berubah');
    }

    public function test_catatan_lama_berkode_host_dari_penanda_yang_sudah_tersimpan_tidak_disalin_ke_riwayat_atau_baris(): void
    {
        $note = 'FMS menolak permintaan (HTTP 403, '.self::HOST_CODE.'; kredensial ditolak). Berhenti sampai diperbaiki: periksa URL, Key ID, dan rahasia target di .env.';
        $marker = $this->staleMarker(403, $note, self::HOST_CODE);
        // 503: baris kembali menunggu dan catatan yang disimpan pelepasan otomatis tetap terbaca (terkirim akan mengosongkannya).
        $this->fmsResponder = fn () => Http::response('', 503);

        $this->sendOutbox();

        $row = (string) $marker->fresh()->alasan_catatan;
        $entry = FmsTindakanAdmin::where('aksi', FmsTindakanAdmin::AKSI_LEPAS_OTOMATIS)->sole();

        foreach ([$row, (string) $entry->catatan] as $text) {
            $this->assertStringNotContainsString(self::HOST_CODE, $text);
            $this->assertStringContainsString('Catatan penolakan sebelumnya: FMS menolak permintaan (HTTP 403; kredensial ditolak).', $text);
        }
    }

    public function test_kode_fms_yang_sah_pada_catatan_lama_tetap_tersimpan_di_riwayat(): void
    {
        $note = 'FMS menolak permintaan (HTTP 401, AUTH_FAILED; kredensial ditolak). Berhenti sampai diperbaiki.';
        $marker = $this->staleMarker(401, $note, 'AUTH_FAILED');
        $this->fmsResponder = fn () => self::created();

        $this->sendOutbox();

        $entry = FmsTindakanAdmin::where('aksi', FmsTindakanAdmin::AKSI_LEPAS_OTOMATIS)->where('outbox_id', $marker->id)->sole();
        $this->assertStringContainsString('Catatan penolakan sebelumnya: '.$note, (string) $entry->catatan);
    }

    // ------------------------------------------------------------------------------------ F3/R-2: kalimat pengembalian netral

    /** @return array<string, array{0: int}> */
    public static function staleCauses(): array
    {
        return ['sebab url (404)' => [404], 'sebab url (302)' => [302], 'sebab kredensial (401)' => [401], 'sebab kredensial (403)' => [403]];
    }

    #[DataProvider('staleCauses')]
    public function test_kalimat_pengembalian_penanda_basi_netral_terhadap_sebab_baik_nyata_maupun_dry_run(int $status): void
    {
        $this->staleMarker($status, 'FMS menolak permintaan (HTTP '.$status.').');
        $this->fmsResponder = fn () => self::created();

        [$code, $dry] = $this->command('fms:send-outbox', ['--dry-run' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Akan dikembalikan ke antrean: 1 baris penanda basi (URL, Key ID, atau rahasia target berubah sejak ditolak FMS).', $dry);
        $this->assertStringNotContainsString('kredensial target berubah', $dry);

        [$code, $real] = $this->command('fms:send-outbox');

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Dikembalikan ke antrean otomatis: 1 baris penanda basi (URL, Key ID, atau rahasia target berubah sejak ditolak FMS).', $real);
        $this->assertStringNotContainsString('kredensial target berubah', $real);
    }

    // ----------------------------------------------------------------------------------- N02: penanda lama tidak diklaim ulang

    public function test_penanda_yang_sudah_diumumkan_tidak_diklaim_ulang_saat_baris_tinjauan_baru_datang(): void
    {
        $marker = $this->activeMarker('staging');

        Artisan::call('fms:notify-review');
        Mail::assertSentCount(1);
        $stamp = DB::table('fms_outbox')->where('id', $marker->id)->value('finance_notified_at');
        $this->assertNotNull($stamp);

        Carbon::setTestNow(now()->addMinutes(61));
        $review = $this->outboxRow([]);
        [$exit, $output] = $this->command('fms:notify-review');

        $this->assertSame(0, $exit, $output);
        Mail::assertSentCount(2);
        $this->assertSame($stamp, DB::table('fms_outbox')->where('id', $marker->id)->value('finance_notified_at'), 'cap penanda lama tidak berubah');
        $this->assertNotSame($stamp, DB::table('fms_outbox')->where('id', $review->id)->value('finance_notified_at'));
        $this->assertStringContainsString('Selesai: 1 email ringkasan untuk 1 baris.', $output);
        $this->assertStringNotContainsString('penanda penahanan target.', $output);
    }

    public function test_email_gagal_tidak_melepas_penanda_lama_yang_sudah_diumumkan(): void
    {
        $old = $this->activeMarker('staging');
        Artisan::call('fms:notify-review');
        $stamp = DB::table('fms_outbox')->where('id', $old->id)->value('finance_notified_at');
        $this->assertNotNull($stamp);

        Carbon::setTestNow(now()->addMinutes(61));
        $new = $this->activeMarker('produksi', 401);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp mati'));

        Artisan::call('fms:notify-review');

        $this->assertSame($stamp, DB::table('fms_outbox')->where('id', $old->id)->value('finance_notified_at'), 'penanda lama tetap sudah diumumkan');
        $this->assertNull(DB::table('fms_outbox')->where('id', $new->id)->value('finance_notified_at'), 'penanda baru dilepas dan dicoba lagi');
    }

    // ------------------------------------------------------------------------------------------- X07: urutan baris di email

    public function test_baris_target_ditahan_di_email_urut_menurut_nama_target_bukan_urutan_konfigurasi(): void
    {
        $this->activeMarker('staging');
        $this->activeMarker('produksi');

        Artisan::call('fms:notify-review');

        Mail::assertSentCount(1);
        $mail = Mail::sent(FmsReviewSummaryMail::class)->first();
        $this->assertSame(['staging', 'produksi'], array_keys($mail->holds), 'urutan konfigurasi send_targets');
        $html = html_entity_decode($mail->render(), ENT_QUOTES);
        $this->assertNotFalse(strpos($html, 'produksi:'));
        $this->assertNotFalse(strpos($html, 'staging:'));
        $this->assertLessThan(strpos($html, 'staging:'), strpos($html, 'produksi:'), 'produksi muncul sebelum staging (urut nama)');
    }

    // ------------------------------------------------------------------ X13: pecundang balapan penanda saudara tidak menulis jejak

    public function test_penanda_saudara_yang_kalah_balapan_tidak_menulis_jejak_dan_tidak_mengubah_baris(): void
    {
        $sibling = $this->activeMarker('staging');
        $before = FmsOutbox::sales()->whereKey($sibling->id)->first(FmsSystemTrail::COLUMNS);

        // Admin menutup baris itu sesudah eksekusi membaca daftar saudara dan sebelum UPDATE bersyarat.
        DB::table('fms_outbox')->where('id', $sibling->id)->update(['status' => FmsOutbox::STATUS_CLOSED]);

        $method = new \ReflectionMethod(FmsOutboxSender::class, 'releaseSibling');
        $method->invoke(app(FmsOutboxSender::class), $before, FmsConfig::credentialFingerprint('staging'));

        $this->assertSame(FmsOutbox::STATUS_CLOSED, FmsOutbox::whereKey($sibling->id)->value('status'));
        $this->assertSame(0, FmsTindakanAdmin::where('aksi', FmsTindakanAdmin::AKSI_LEPAS_OTOMATIS)->count(), 'yang kalah tidak menulis jejak');
    }

    // ------------------------------------------------------------------------- X11: skema tanpa kolom finance_notified_at

    public function test_url_salah_pada_skema_tanpa_kolom_finance_notified_at_tetap_menahan_tanpa_galat_database(): void
    {
        try {
            $row = $this->pending();
            $this->fmsResponder = fn () => Http::response('', 404);

            Schema::table('fms_outbox', fn ($table) => $table->dropColumn('finance_notified_at'));
            $this->assertFalse(Schema::hasColumn('fms_outbox', 'finance_notified_at'));
            $this->assertTrue(FmsOutboxSchema::hasL7b());

            $report = app(FmsOutboxSender::class)->run();

            $this->assertSame(1, $report->failed);
            $fresh = FmsOutbox::whereKey($row->id)->first();
            $this->assertSame(FmsOutbox::STATUS_FAILED, $fresh->status);
            $this->assertNotNull($fresh->sidik_kredensial, 'tetap menjadi penanda penahanan');
        } finally {
            Carbon::setTestNow();
            $this->artisan('migrate:fresh', ['--force' => true]);
        }

        $this->assertTrue(Schema::hasColumn('fms_outbox', 'finance_notified_at'), 'skema dipulihkan');
    }

    // ------------------------------------------------------------------------ Y05: batas sebab URL dan 410 tetap gagal biasa

    public function test_sebab_url_hanya_untuk_404_405_dan_3xx_pada_seluruh_rentang_status_http(): void
    {
        foreach (range(100, 599) as $status) {
            $expected = in_array($status, [404, 405], true) || ($status >= 300 && $status <= 399) ? FmsTargetHold::CAUSE_URL : FmsTargetHold::CAUSE_CREDENTIAL;
            $this->assertSame($expected, FmsTargetHold::causeFor($status), "status {$status}");
        }

        $this->assertSame(FmsTargetHold::CAUSE_CREDENTIAL, FmsTargetHold::causeFor(null));
    }

    public function test_410_tetap_gagal_biasa_dengan_catatan_lama_bukan_catatan_sebab_url(): void
    {
        $row = $this->pending();
        $this->fmsResponder = fn () => Http::response('', 410);

        $this->sendOutbox();

        $fresh = FmsOutbox::whereKey($row->id)->first();
        $this->assertSame(FmsOutbox::STATUS_FAILED, $fresh->status);
        $this->assertNull($fresh->sidik_kredensial, 'bukan penanda');
        $this->assertStringStartsWith('FMS menolak permintaan (HTTP 410', (string) $fresh->alasan_catatan);
        $this->assertStringNotContainsString('URL target', (string) $fresh->alasan_catatan);
    }

    // ------------------------------------------------------------------------------------------------------- Y16 dan Y18

    public function test_catatan_baris_yang_kembali_dibersihkan_dan_bagian_catatan_lama_dipotong_empat_ratus(): void
    {
        $note = 'FMS menolak permintaan (HTTP 401). Hubungi pembeli.uji@example.test atau 081234567890 '.str_repeat('panjang ', 120);
        $marker = $this->staleMarker(401, $note, 'AUTH_FAILED');
        $this->fmsResponder = fn () => Http::response('', 503);

        $this->sendOutbox();

        $row = (string) $marker->fresh()->alasan_catatan;
        $this->assertStringNotContainsString('pembeli.uji@example.test', $row);
        $this->assertStringNotContainsString('081234567890', $row);
        $this->assertStringContainsString('[email]', $row);
        $previous = Str::after($row, 'Catatan penolakan sebelumnya: ');
        $this->assertLessThanOrEqual(FmsSystemTrail::PREVIOUS_LIMIT, mb_strlen($previous), 'bagian catatan lama dipotong 400 karakter');
        $this->assertSame(400, FmsSystemTrail::PREVIOUS_LIMIT);

        $entry = FmsTindakanAdmin::where('aksi', FmsTindakanAdmin::AKSI_LEPAS_OTOMATIS)->where('outbox_id', $marker->id)->sole();
        $this->assertLessThanOrEqual(400, mb_strlen(Str::after($entry->catatan, 'Catatan penolakan sebelumnya: ')));
    }

    private function sendOutbox(): \App\Services\Fms\FmsSendReport
    {
        return app(FmsOutboxSender::class)->run();
    }

    private function nextMinute(): \App\Services\Fms\FmsSendReport
    {
        Carbon::setTestNow(now()->addMinute());

        return $this->sendOutbox();
    }
}
