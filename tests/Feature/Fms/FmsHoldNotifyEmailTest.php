<?php

namespace Tests\Feature\Fms;

use App\Mail\FmsReviewSummaryMail;
use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSchema;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsReviewNotifier;
use App\Services\Fms\FmsTargetHold;
use App\Support\FmsConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7bSchema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7c (U-39 sebagian, saran auditor butir 4): email ringkasan `fms:notify-review` ikut menyebut TARGET YANG SEDANG DITAHAN (FmsTargetHold:
 * kredensial ditolak atau URL target salah), hanya nama target dan kode sebab (KREDENSIAL_DITOLAK atau URL_TARGET_SALAH). Penahanan karena
 * URL salah tidak menghasilkan satu pun baris perlu_ditinjau, jadi tanpa ini email tidak pernah menyebutnya.
 *
 * Tanpa saluran atau kunci .env baru (tetap mati bila FMS_REVIEW_NOTIFY_EMAIL kosong). Tanda "sudah diumumkan" = finance_notified_at pada
 * baris penanda sendiri; satu kejadian penahanan diumumkan sekali (ulangan probe tidak mengirim lagi). Penahanan hanya dihitung bila saklar
 * FMS_SYNC_ENABLED menyala (saklar mati = nol kueri penahanan). Semua email diuji dengan Mail::fake atau transport tiruan.
 */
class FmsHoldNotifyEmailTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7bSchema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const ALAMAT = 'finance.uji@example.test';

    private const NOW = '2027-02-10 03:05:03'; // UTC

    private int $sequence = 990000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7bSchema();
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC'));
        $this->setUpFms();
        $this->fakeFms();
        $this->enableFmsSync(['staging', 'produksi']);
        config(['fms.review_notify_email' => self::ALAMAT, 'fms.review_notify_interval' => 60]);
        Mail::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------------------------------------------------------------ pembantu

    /** @return array{0: int, 1: string} */
    private function notify(array $options = []): array
    {
        $code = Artisan::call('fms:notify-review', $options);

        return [$code, Artisan::output()];
    }

    private function later(int $minutes = 61): void
    {
        Carbon::setTestNow(now()->addMinutes($minutes));
    }

    private function pending(string $target = 'staging'): FmsOutbox
    {
        return $this->outboxRow([
            'transaction_id' => ++$this->sequence, 'target' => $target, 'status' => FmsOutbox::STATUS_PENDING,
            'alasan_kode' => null, 'alasan_catatan' => null, 'next_attempt_at' => null,
        ]);
    }

    /** Penanda aktif langsung: gagal, sidik sama dengan konfigurasi target SEKARANG, belum diumumkan. */
    private function marker(string $target = 'staging', int $status = 404, array $attributes = []): FmsOutbox
    {
        return $this->outboxRow(array_merge([
            'transaction_id' => ++$this->sequence, 'target' => $target, 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null,
            'alasan_catatan' => FmsTargetHold::failureNote(FmsTargetHold::causeFor($status), $status, null, true),
            'attempts' => 1, 'last_http_status' => $status, 'last_attempt_at' => now(), 'sidik_kredensial' => FmsConfig::credentialFingerprint($target),
        ], $attributes));
    }

    private function review(array $attributes = []): FmsOutbox
    {
        return $this->outboxRow($attributes);
    }

    private function notifiedAt(FmsOutbox|int $row): ?string
    {
        return DB::table('fms_outbox')->where('id', $row instanceof FmsOutbox ? $row->id : $row)->value('finance_notified_at');
    }

    private function send(): void
    {
        app(FmsOutboxSender::class)->run();
    }

    private function respondWrongUrl(int $status = 404): void
    {
        $this->fmsResponder = fn () => Http::response('', $status);
    }

    private function sentHolds(int $index = 0): array
    {
        $mails = Mail::sent(FmsReviewSummaryMail::class);

        return $mails->values()->get($index)->holds;
    }

    /** @param  array<string, mixed>  $holds */
    private function assertOneMailWithHolds(array $holds, int $total = 0): FmsReviewSummaryMail
    {
        Mail::assertSentCount(1);
        $mail = Mail::sent(FmsReviewSummaryMail::class)->first();
        $this->assertTrue($mail->hasTo(self::ALAMAT));
        $this->assertEquals($holds, $mail->holds);
        $this->assertSame($total, $mail->total);

        return $mail;
    }

    // ---------------------------------------------------------------------------------------------- hanya penahanan: satu email

    public function test_hanya_penahanan_mengirim_satu_email_berisi_nama_target_dan_kode_sebab_saja(): void
    {
        $url = $this->marker('staging', 404);
        $credential = $this->marker('produksi', 401, ['last_reason' => 'AUTH_FAILED']);

        [$code, $output] = $this->notify();

        $this->assertSame(0, $code, $output);
        $mail = $this->assertOneMailWithHolds(['staging' => 'URL_TARGET_SALAH', 'produksi' => 'KREDENSIAL_DITOLAK']);
        $this->assertSame('Outbox FMS: 2 target ditahan', $mail->envelope()->subject);
        $this->assertSame([], $mail->byReason);
        $this->assertNotNull($this->notifiedAt($url), 'penanda diumumkan');
        $this->assertNotNull($this->notifiedAt($credential));
        $this->assertSame($this->notifiedAt($url), $this->notifiedAt($credential), 'satu eksekusi, satu cap');

        $html = $mail->render();
        $this->assertStringContainsString('2 target FMS ditahan', $html);
        $this->assertStringContainsString('staging: URL target tidak ditemukan atau ditolak FMS', $html);
        $this->assertStringContainsString('URL_TARGET_SALAH', $html);
        $this->assertStringContainsString('produksi: Kredensial ditolak FMS', $html);
        $this->assertStringContainsString('KREDENSIAL_DITOLAK', $html);
        $this->assertStringNotContainsString('baris outbox FMS perlu ditinjau', $html, 'tanpa judul bagian perlu ditinjau');
        $this->assertStringNotContainsString('Di halaman itu pilih filter Status', $html);
    }

    public function test_isi_email_tanpa_status_http_jumlah_baris_url_host_key_id_sidik_atau_data_pembeli(): void
    {
        $buyer = $this->makeUser('student');
        $this->queueSale('150000.00', [], $buyer);
        $this->queueSale('150000.00', [], $buyer);
        $this->respondWrongUrl(404);
        $this->send();
        $this->assertNotNull(FmsOutbox::sales()->where('status', FmsOutbox::STATUS_FAILED)->whereNotNull('sidik_kredensial')->first());

        $this->notify();

        $mail = Mail::sent(FmsReviewSummaryMail::class)->first();
        $this->assertNotNull($mail);
        $marker = FmsOutbox::sales()->where('status', FmsOutbox::STATUS_FAILED)->whereNotNull('sidik_kredensial')->first();
        $text = html_entity_decode($mail->render(), ENT_QUOTES)."\n".$mail->envelope()->subject."\n".json_encode([$mail->holds, $mail->byReason, $mail->byTarget, $mail->total, $mail->url]);

        $needles = array_merge(
            array_diff($this->secretNeedles(), ['example.test']),
            [$buyer->name, $buyer->email, (string) $marker->sidik_kredensial, (string) $marker->order_id, 'HTTP 404', 'fms-staging.example.test', '/api/integration', 'baris menunggu'],
        );

        foreach (array_filter($needles) as $needle) {
            $this->assertStringNotContainsString((string) $needle, $text, "email memuat {$needle}");
        }

        $this->assertStringContainsString('URL_TARGET_SALAH', $text);
    }

    public function test_keluaran_perintah_menyebut_nama_target_dan_kode_sebab_dan_tanpa_data_lain(): void
    {
        $this->marker('staging', 404);
        $this->marker('staging', 404);

        [$code, $output] = $this->notify();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Baris perlu ditinjau yang belum diberi tahu: 0.', $output);
        $this->assertStringContainsString('Penanda penahanan target yang belum diumumkan: 2.', $output);
        $this->assertStringContainsString('  target ditahan staging: URL_TARGET_SALAH', $output);
        $this->assertStringContainsString('Selesai: 1 email ringkasan untuk 0 baris dan 2 penanda penahanan target.', $output);

        foreach (array_merge($this->secretNeedles(), [self::ALAMAT, 'HTTP 404', 'smtp']) as $needle) {
            $this->assertStringNotContainsString((string) $needle, $output);
        }
    }

    // ---------------------------------------------------------------------------------------------------------- tidak berulang

    public function test_keadaan_yang_sama_tidak_diumumkan_lagi_sesudah_jeda(): void
    {
        $marker = $this->marker();
        $this->notify();
        Mail::assertSentCount(1);
        $stamp = $this->notifiedAt($marker);

        foreach ([61, 120, 600] as $minutes) {
            $this->later($minutes);
            [$code, $output] = $this->notify();

            $this->assertSame(0, $code);
            $this->assertSame('', trim($output), 'tidak ada baris baru: tidak mencetak apa pun');
        }

        Mail::assertSentCount(1);
        $this->assertSame($stamp, $this->notifiedAt($marker), 'penanda tidak berubah');
    }

    public function test_ulangan_probe_yang_ditolak_lagi_tidak_mengosongkan_penanda_dan_tidak_mengirim_email_lagi(): void
    {
        config(['fms.hold_probe_minutes' => 30]);
        $this->pending();
        $this->pending();
        $this->respondWrongUrl(404);
        $this->send();
        $this->notify();
        Mail::assertSentCount(1);
        $marker = FmsOutbox::sales()->where('status', FmsOutbox::STATUS_FAILED)->whereNotNull('sidik_kredensial')->first();
        $stamp = $this->notifiedAt($marker);
        $this->assertNotNull($stamp);

        // Tiga probe berturut-turut ditolak lagi dengan sidik dan sebab yang sama.
        for ($round = 1; $round <= 3; $round++) {
            $this->later(61);
            $report = app(FmsOutboxSender::class)->run();
            $this->assertSame(1, $report->probed, "probe {$round}");
            $this->assertSame($stamp, $this->notifiedAt($marker), 'ulangan probe tidak mengosongkan penanda');
            $this->notify();
        }

        Mail::assertSentCount(1);
    }

    public function test_coba_lagi_lalu_penahanan_baru_diumumkan_lagi(): void
    {
        $this->pending();
        $this->pending();
        $this->respondWrongUrl(404);
        $this->send();
        $this->notify();
        Mail::assertSentCount(1);
        $marker = FmsOutbox::sales()->where('status', FmsOutbox::STATUS_FAILED)->first();

        $admin = $this->adminUser();
        $this->assertTrue(app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $marker->id, $admin, 'Sudah dicek, coba lagi.')->ok);
        $this->assertNull($this->notifiedAt($marker), 'Coba lagi mengosongkan penanda diumumkan');

        $this->later(61);
        $this->send();
        $this->assertSame(FmsOutbox::STATUS_FAILED, $marker->fresh()->status, 'URL masih salah: ditolak lagi');
        $this->notify();

        Mail::assertSentCount(2);
        $this->assertSame(['staging' => 'URL_TARGET_SALAH'], $this->sentHolds(1));
    }

    public function test_penanda_baru_sesudah_penanda_basi_dengan_url_yang_juga_salah_diumumkan_lagi(): void
    {
        $this->pending();
        $this->pending();
        $this->respondWrongUrl(404);
        $this->send();
        $this->notify();
        $marker = FmsOutbox::sales()->where('status', FmsOutbox::STATUS_FAILED)->first();
        $oldFingerprint = $marker->sidik_kredensial;

        // URL "diperbaiki" tetapi juga salah: penanda lama basi, dikembalikan, ditolak lagi dengan sidik baru.
        $connections = config('fms.connections');
        $connections['staging']['url'] = 'https://fms-staging.example.test/api/integration/v1/lms-penjualan';
        config(['fms.connections' => $connections]);
        $this->later(61);
        $this->send();

        $again = $marker->fresh();
        $this->assertSame(FmsOutbox::STATUS_FAILED, $again->status);
        $this->assertNotSame($oldFingerprint, $again->sidik_kredensial, 'penanda baru');
        $this->assertNull($this->notifiedAt($again), 'penanda baru belum diumumkan');

        $this->notify();

        Mail::assertSentCount(2);
        $this->assertNotNull($this->notifiedAt($again));
    }

    public function test_jawaban_berganti_dari_url_ke_kredensial_pada_baris_yang_sama_diumumkan_dengan_kode_baru(): void
    {
        config(['fms.hold_probe_minutes' => 30]);
        $this->pending();
        $this->pending();
        $this->respondWrongUrl(404);
        $this->send();
        $this->notify();
        $this->assertSame(['staging' => 'URL_TARGET_SALAH'], $this->sentHolds(0));

        $this->fmsResponder = fn () => Http::response(['error' => ['code' => 'AUTH_FAILED']], 401);
        $this->later(61);
        $report = app(FmsOutboxSender::class)->run();
        $this->assertSame(1, $report->probed);
        $this->notify();

        Mail::assertSentCount(2);
        $this->assertSame(['staging' => 'KREDENSIAL_DITOLAK'], $this->sentHolds(1));
    }

    public function test_penahanan_target_lain_yang_baru_diumumkan_bersama_penahanan_lama_dalam_ringkasan_keadaan(): void
    {
        $this->marker('staging', 404);
        $this->notify();
        $this->assertSame(['staging' => 'URL_TARGET_SALAH'], $this->sentHolds(0));

        $this->marker('produksi', 403);
        $this->later(61);
        $this->notify();

        Mail::assertSentCount(2);
        $this->assertEquals(['staging' => 'URL_TARGET_SALAH', 'produksi' => 'KREDENSIAL_DITOLAK'], $this->sentHolds(1), 'ringkasan keadaan: semua target yang sedang ditahan');
    }

    // ------------------------------------------------------------------------------------------------- bersama perlu_ditinjau

    public function test_penahanan_dan_baris_perlu_ditinjau_digabung_dalam_satu_email_dengan_subjek_gabungan(): void
    {
        $this->review();
        $this->review(['alasan_kode' => FmsOutbox::REASON_MANUAL_PAYMENT, 'alasan_catatan' => 'MANUAL_PAYMENT: uji']);
        $this->marker('staging', 404);

        [$code, $output] = $this->notify();

        $this->assertSame(0, $code, $output);
        $mail = $this->assertOneMailWithHolds(['staging' => 'URL_TARGET_SALAH'], 2);
        $this->assertSame('Outbox FMS: 2 baris perlu ditinjau, 1 target ditahan', $mail->envelope()->subject);
        $this->assertSame(['MANUAL_PAYMENT' => 1, 'OVER_LIMIT' => 1], $mail->byReason);

        $html = $mail->render();
        $this->assertStringContainsString('2 baris outbox FMS perlu ditinjau', $html);
        $this->assertStringContainsString('1 target FMS ditahan', $html);
        $this->assertStringContainsString('Di halaman itu pilih filter Status "perlu ditinjau".', $html);
        $this->assertStringContainsString('Selesai: 1 email ringkasan untuk 2 baris dan 1 penanda penahanan target.', $output);
    }

    public function test_subjek_dan_isi_lama_utuh_bila_tidak_ada_penahanan(): void
    {
        $this->review();
        $this->review();
        $this->review(['target' => 'produksi']);

        $this->notify();

        $mail = $this->assertOneMailWithHolds([], 3);
        $this->assertSame('Outbox FMS: 3 baris perlu ditinjau', $mail->envelope()->subject, 'subjek persis seperti sebelum L-7c');
        $html = $mail->render();
        $this->assertStringNotContainsString('ditahan', $html);
        $this->assertStringContainsString('Di halaman itu pilih filter Status "perlu ditinjau". Data pembeli sengaja tidak dimuat di email ini.', preg_replace('/\s+/', ' ', $html));
    }

    public function test_jeda_anti_banjir_berlaku_lintas_dua_jenis_pengumuman(): void
    {
        $this->review();
        $this->notify();
        Mail::assertSentCount(1);

        // Penahanan baru datang dalam jeda: belum diumumkan, ditunda sampai jeda lewat.
        $marker = $this->marker('staging', 404);
        $this->later(10);
        [$code, $output] = $this->notify();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Ditunda: email terakhir masih dalam jeda', $output);
        Mail::assertSentCount(1);
        $this->assertNull($this->notifiedAt($marker), 'tetap baru dan masuk email berikutnya');

        $this->later(60);
        $this->notify();

        Mail::assertSentCount(2);
        $this->assertSame(['staging' => 'URL_TARGET_SALAH'], $this->sentHolds(1));
        $this->assertNotNull($this->notifiedAt($marker));
    }

    public function test_pengumuman_penahanan_juga_menunda_ringkasan_perlu_ditinjau_berikutnya_dalam_jeda(): void
    {
        $this->marker('staging', 404);
        $this->notify();
        Mail::assertSentCount(1);

        $review = $this->review();
        $this->later(20);
        $this->notify();

        Mail::assertSentCount(1);
        $this->assertNull($this->notifiedAt($review));

        $this->later(45);
        $this->notify();

        Mail::assertSentCount(2);
        $this->assertSame(1, Mail::sent(FmsReviewSummaryMail::class)->values()->get(1)->total);
    }

    // ------------------------------------------------------------------------------------------------------- saklar dan alamat

    public function test_saklar_mati_tidak_menyebut_penahanan_dan_tidak_membaca_penanda_tetapi_email_lama_tetap_terkirim(): void
    {
        $marker = $this->marker('staging', 404);
        $review = $this->review();
        config(['fms.sync_enabled' => false]);
        $statements = [];
        DB::listen(function ($query) use (&$statements) {
            $statements[] = strtolower($query->sql);
        });

        $this->notify();

        $mail = $this->assertOneMailWithHolds([], 1);
        $this->assertStringNotContainsString('ditahan', $mail->render());
        $this->assertNull($this->notifiedAt($marker), 'penanda tidak diumumkan bila saklar mati');
        $this->assertNotNull($this->notifiedAt($review));
        $this->assertSame([], array_values(array_filter($statements, fn (string $sql) => str_contains($sql, 'sidik_kredensial'))), 'saklar mati: nol kueri penahanan');
    }

    public function test_tanpa_kolom_sidik_email_perlu_ditinjau_tetap_terkirim_dan_kolom_tidak_pernah_disebut(): void
    {
        $migration = require base_path('database/migrations/2026_12_27_100000_add_sidik_kredensial_to_fms_outbox_table.php');

        try {
            $migration->down();
            $this->assertFalse(FmsOutboxSchema::hasL7b());
            $this->review();
            $this->review();
            $statements = [];
            DB::listen(function ($query) use (&$statements) {
                $statements[] = strtolower($query->sql);
            });

            [$code, $output] = $this->notify();

            $this->assertSame(0, $code, $output);
            $mail = $this->assertOneMailWithHolds([], 2);
            $this->assertSame('Outbox FMS: 2 baris perlu ditinjau', $mail->envelope()->subject);
            $this->assertSame([], array_values(array_filter($statements, fn (string $sql) => str_contains($sql, 'sidik_kredensial'))), 'kolom yang belum ada tidak pernah disebut');
        } finally {
            Carbon::setTestNow();
            $this->artisan('migrate:fresh', ['--force' => true]);
        }

        $this->assertTrue(FmsOutboxSchema::hasL7b(), 'skema dipulihkan');
    }

    public function test_saklar_mati_dengan_hanya_penanda_tidak_mengirim_email_sama_sekali(): void
    {
        $marker = $this->marker('staging', 404);
        config(['fms.sync_enabled' => false]);

        [$code, $output] = $this->notify();

        $this->assertSame(0, $code);
        $this->assertSame('', trim($output));
        Mail::assertNothingSent();
        $this->assertNull($this->notifiedAt($marker));
    }

    public function test_alamat_kosong_mematikan_semuanya_termasuk_penanda_penahanan(): void
    {
        config(['fms.review_notify_email' => '']);
        $marker = $this->marker('staging', 404);
        $updatedAt = DB::table('fms_outbox')->pluck('updated_at', 'id')->all();

        [$code, $output] = $this->notify();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('MATI', $output);
        Mail::assertNothingSent();
        $this->assertNull($this->notifiedAt($marker), 'tidak ada penanda yang ditulis');
        $this->assertSame($updatedAt, DB::table('fms_outbox')->pluck('updated_at', 'id')->all());
    }

    public function test_target_bukan_target_kirim_atau_tanpa_kredensial_lengkap_tidak_diumumkan(): void
    {
        $outside = $this->marker('staging', 404);
        $incomplete = $this->marker('produksi', 404);
        $this->enableFmsSync(['produksi'], ['produksi']);

        [$code, $output] = $this->notify();

        $this->assertSame(0, $code);
        $this->assertSame('', trim($output));
        Mail::assertNothingSent();
        $this->assertNull($this->notifiedAt($outside), 'staging bukan target kirim (mode bayangan)');
        $this->assertNull($this->notifiedAt($incomplete), 'produksi tanpa kredensial lengkap tidak punya sidik');
    }

    public function test_penanda_basi_atau_baris_gagal_biasa_tidak_diumumkan_sebagai_penahanan(): void
    {
        $this->marker('staging', 404, ['sidik_kredensial' => '0123456789abcdef']);
        $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'last_http_status' => 404, 'attempts' => 1]);
        $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'last_http_status' => 413, 'attempts' => 1]);

        $this->notify();

        Mail::assertNothingSent();
    }

    public function test_penanda_yang_sudah_ditutup_atau_dikembalikan_tidak_masuk_ringkasan(): void
    {
        $closed = $this->marker('staging', 404, ['status' => FmsOutbox::STATUS_CLOSED, 'ditutup_at' => now()]);
        $this->marker('staging', 404);
        $this->marker('produksi', 403);

        $this->notify();

        $this->assertEquals(['staging' => 'URL_TARGET_SALAH', 'produksi' => 'KREDENSIAL_DITOLAK'], $this->sentHolds(0));
        $this->assertNull($this->notifiedAt($closed));
    }

    // --------------------------------------------------------------------------------------------------------------- dry-run

    public function test_dry_run_menghitung_tanpa_menulis_penanda_dan_tanpa_email(): void
    {
        $marker = $this->marker('staging', 404);
        $updatedAt = DB::table('fms_outbox')->pluck('updated_at', 'id')->all();

        [$code, $output] = $this->notify(['--dry-run' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('[DRY-RUN]', $output);
        $this->assertStringContainsString('Penanda penahanan target yang belum diumumkan: 1.', $output);
        $this->assertStringContainsString('  target ditahan staging: URL_TARGET_SALAH', $output);
        $this->assertStringContainsString('Akan dikirim pada eksekusi ini: 1 email ringkasan.', $output);
        Mail::assertNothingSent();
        $this->assertNull($this->notifiedAt($marker));
        $this->assertSame($updatedAt, DB::table('fms_outbox')->pluck('updated_at', 'id')->all());
    }

    public function test_dry_run_tanpa_pekerjaan_tetap_melaporkan_penahanan_yang_sudah_diumumkan_tanpa_akan_mengirim(): void
    {
        $this->marker('staging', 404);
        $this->notify();
        Mail::assertSentCount(1);
        $this->later(61);

        [$code, $output] = $this->notify(['--dry-run' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Penanda penahanan target yang belum diumumkan: 0.', $output);
        $this->assertStringContainsString('Tidak ada yang akan dikirim: tidak ada baris baru.', $output);
        Mail::assertSentCount(1);
    }

    // ------------------------------------------------------------------------------------------------------- email gagal

    public function test_email_gagal_melepas_klaim_penanda_dan_mengulang_pada_eksekusi_berikutnya(): void
    {
        $marker = $this->marker('staging', 404);
        $review = $this->review();
        // Mail::fake() (setUp) mengganti pengelola email; pasang pengelola asli lagi supaya transport yang gagal benar-benar dipakai.
        Mail::clearResolvedInstance('mail.manager');
        $this->app->singleton('mail.manager', fn ($app) => new \Illuminate\Mail\MailManager($app));
        Mail::extend('gagal-penahanan', fn () => new GagalKirimPenahananTransport);
        config(['mail.default' => 'gagal-penahanan', 'mail.mailers.gagal-penahanan' => ['transport' => 'gagal-penahanan']]);

        [$code, $output] = $this->notify();

        $this->assertSame(0, $code, 'kegagalan email tidak menjatuhkan perintah: '.$output);
        $this->assertStringContainsString('Email GAGAL dikirim', $output);
        $this->assertNull($this->notifiedAt($marker), 'klaim penanda dilepas');
        $this->assertNull($this->notifiedAt($review), 'klaim baris dilepas');

        $log = implode("\n", $this->loggedLines);
        $this->assertStringContainsString('fms.notify_failed', $log);
        $this->assertStringNotContainsString(self::ALAMAT, $log);
        $this->assertStringNotContainsString('smtp.example.test', $log);

        // Email pulih: baris dan penanda yang sama dikirim, sekali.
        config(['mail.default' => 'array']);
        Mail::fake();
        $this->notify();

        $mail = $this->assertOneMailWithHolds(['staging' => 'URL_TARGET_SALAH'], 1);
        $this->assertNotNull($this->notifiedAt($marker));
        $this->assertNotNull($mail);
    }

    // ------------------------------------------------------------------------------------------------------ kelas notifier

    public function test_laporan_notifier_memuat_penahanan_dan_hitungan_penanda_baru(): void
    {
        $this->marker('staging', 404);
        $this->marker('produksi', 401);

        $dry = app(FmsReviewNotifier::class)->run(true);

        $this->assertSame(['staging' => 'URL_TARGET_SALAH', 'produksi' => 'KREDENSIAL_DITOLAK'], $dry->holds);
        $this->assertSame(2, $dry->heldNew);
        $this->assertSame(0, $dry->heldNotified);
        $this->assertSame(0, $dry->pending);

        $real = app(FmsReviewNotifier::class)->run();

        $this->assertSame(2, $real->heldNotified);
        $this->assertSame(0, $real->notified);
        $this->assertTrue($real->mailSent);
    }

    public function test_pengguna_lama_mailable_tanpa_argumen_penahanan_tetap_sah(): void
    {
        $mail = new FmsReviewSummaryMail(['OVER_LIMIT' => 2], ['staging' => 2], 0, 2, null, 'https://lms.example.test/admin/fms-outbox');

        $this->assertSame([], $mail->holds);
        $this->assertSame('Outbox FMS: 2 baris perlu ditinjau', $mail->envelope()->subject);
        $this->assertStringNotContainsString('ditahan', $mail->render());
    }

    public function test_kode_sebab_tak_dikenal_pada_mailable_jatuh_ke_kredensial_dan_nama_target_di_escape(): void
    {
        $mail = new FmsReviewSummaryMail([], [], 0, 0, null, 'https://lms.example.test/admin/fms-outbox', ['<b>x</b>' => 'KODE_ASING']);

        $html = $mail->render();

        $this->assertStringContainsString('KREDENSIAL_DITOLAK', $html);
        $this->assertStringNotContainsString('<b>x</b>', $html, 'nilai di-escape');
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
    }

    public function test_pengumuman_tidak_menulis_riwayat_tindakan(): void
    {
        $this->marker('staging', 404);

        $this->notify();

        $this->assertSame(0, FmsTindakanAdmin::count(), 'pengumuman bukan tindakan admin dan bukan jejak sistem');
    }
}

/** Transport email tiruan yang selalu gagal; pesannya memuat alamat dan host (untuk membuktikan tidak masuk log). */
class GagalKirimPenahananTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        throw new TransportException('Connection to smtp.example.test:587 refused while sending to finance.uji@example.test');
    }

    public function __toString(): string
    {
        return 'gagal-penahanan://';
    }
}
