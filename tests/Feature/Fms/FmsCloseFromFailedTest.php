<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsOutboxDetail;
use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\User;
use App\Services\Fms\ActionResult;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsOutboxTransitions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7b (minor #50, keputusan pemilik 22 Des 2026, menutup U-4): tindakan "Tutup tanpa kwitansi" kini sah juga dari status 'gagal'
 * (penjualan yang tidak pernah dapat dikirim, mis. FMS menjawab 413 atau target dibuang). Baris menjadi 'ditutup' (final), tercatat
 * di riwayat seperti tindakan lain (catatan wajib, admin, waktu), tidak pernah dikirim, dan ikut retensi K-U2 dengan umur dari
 * ditutup_at. Tidak ada permintaan jaringan. Tutup dari 'gagal' berlaku untuk penjualan saja (entri review tidak pernah 'gagal').
 *
 * Matriks transisi lengkap ada di FmsOutboxTransitionsTest (kasus "tutup dari gagal" disesuaikan); di sini layanan, halaman, dan retensi.
 */
class FmsCloseFromFailedTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NOTE = 'Finance memutuskan penjualan ini dicatat manual di FMS.';

    private ?User $admin = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeStatefulFms();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function admin(): User
    {
        return $this->admin ??= $this->adminUser();
    }

    private function failedRow(array $attributes = []): FmsOutbox
    {
        return $this->outboxRow(array_merge([
            'status' => FmsOutbox::STATUS_FAILED,
            'alasan_kode' => null,
            'alasan_catatan' => 'FMS menolak permintaan (HTTP 413). Berhenti sampai diperbaiki: periksa URL, Key ID, dan rahasia target di .env.',
            'attempts' => 1,
            'last_http_status' => 413,
            'last_reason' => 'PAYLOAD_TOO_LARGE',
            'next_attempt_at' => null,
        ], $attributes));
    }

    private function close(FmsOutbox|int $row, string $note = self::NOTE, ?User $actor = null): ActionResult
    {
        return app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_TUTUP, $row instanceof FmsOutbox ? $row->id : $row, $actor ?? $this->admin(), $note);
    }

    /** Kode penolakan transisi; gagal dengan pesan yang jelas (bukan galat "array offset on null") bila tindakan ternyata sah. */
    private function refusalCode(string $action, FmsOutbox $row): string
    {
        $refusal = FmsOutboxTransitions::refusal($action, $row);

        $this->assertNotNull($refusal, "tindakan {$action} pada baris {$row->status}/{$row->kind} seharusnya ditolak, tetapi sah");

        return $refusal[0];
    }

    /** @return array<string, mixed> */
    private function stored(FmsOutbox $row): array
    {
        return (array) DB::table('fms_outbox')->find($row->id);
    }

    private function history(FmsOutbox $row): \Illuminate\Support\Collection
    {
        return FmsTindakanAdmin::where('outbox_id', $row->id)->orderBy('id')->get();
    }

    // ------------------------------------------------------------------------------------------------------------ transisi

    public function test_transisi_menawarkan_tutup_dan_coba_lagi_untuk_penjualan_gagal(): void
    {
        $row = $this->failedRow();

        $this->assertNull(FmsOutboxTransitions::refusal(FmsTindakanAdmin::AKSI_TUTUP, $row));
        $this->assertNull(FmsOutboxTransitions::refusal(FmsTindakanAdmin::AKSI_COBA_LAGI, $row));
        $this->assertSame([FmsTindakanAdmin::AKSI_TUTUP, FmsTindakanAdmin::AKSI_COBA_LAGI], FmsOutboxTransitions::actionsFor($row));
        $this->assertSame('status_tidak_sah', $this->refusalCode(FmsTindakanAdmin::AKSI_LEPAS, $row), 'Lepas tetap hanya dari perlu_ditinjau');
        $this->assertSame('status_tidak_sah', $this->refusalCode(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row));
    }

    public function test_entri_review_berstatus_gagal_tidak_dapat_ditutup_dan_tutup_dari_status_lain_tetap_ditolak(): void
    {
        $review = $this->failedRow(['kind' => FmsOutbox::KIND_REVIEW, 'target' => FmsOutbox::TARGET_REVIEW, 'dedupe_key' => 'dup:K-GAGAL']);

        $this->assertSame('status_tidak_sah', $this->refusalCode(FmsTindakanAdmin::AKSI_TUTUP, $review), 'review tidak pernah gagal: tidak sah');

        foreach ([FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_SENT, FmsOutbox::STATUS_CLOSED] as $status) {
            $this->assertSame('status_tidak_sah', $this->refusalCode(FmsTindakanAdmin::AKSI_TUTUP, $this->failedRow(['status' => $status])), $status);
        }

        // Yang sudah sah dari perlu_ditinjau tetap sah (penjualan dan review).
        $this->assertNull(FmsOutboxTransitions::refusal(FmsTindakanAdmin::AKSI_TUTUP, $this->failedRow(['status' => FmsOutbox::STATUS_NEEDS_REVIEW])));
        $this->assertNull(FmsOutboxTransitions::refusal(FmsTindakanAdmin::AKSI_TUTUP, $this->failedRow(['kind' => FmsOutbox::KIND_REVIEW, 'target' => FmsOutbox::TARGET_REVIEW, 'dedupe_key' => 'dup:K-OK', 'status' => FmsOutbox::STATUS_NEEDS_REVIEW])));
    }

    public function test_syarat_umum_tetap_berlaku_dibersihkan_dan_sedang_dikirim_ditolak(): void
    {
        $purged = $this->failedRow(['pii_purged_at' => now()->subDay()]);
        $sending = $this->failedRow(['locked_until' => now()->addMinutes(2)]);

        $this->assertSame('sudah_dibersihkan', $this->close($purged)->code);
        $this->assertSame('sedang_dikirim', $this->close($sending)->code);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $purged->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $sending->fresh()->status);
        $this->assertSame(0, FmsTindakanAdmin::count());
    }

    // ------------------------------------------------------------------------------------------------------------- layanan

    public function test_tutup_dari_gagal_mengubah_status_dan_menulis_satu_riwayat(): void
    {
        $row = $this->failedRow(['alasan_kode' => FmsOutbox::REASON_FMS_REJECTED]);
        $before = $this->stored($row);
        Carbon::setTestNow(now()->addMinutes(5)); // updated_at ikut bergeser: yang berubah dapat dibedakan

        $result = $this->close($row);

        $this->assertTrue($result->ok, $result->message);
        $closed = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $closed->status);
        $this->assertTrue($closed->ditutup_at->equalTo(now()), 'ditutup_at = sekarang (pangkal umur retensi)');
        $this->assertNull($closed->next_attempt_at);
        $this->assertNull($closed->locked_until);

        // Hanya status, ditutup_at, updated_at yang berubah; payload, hash, percobaan, dan galat terakhir utuh.
        $after = $this->stored($row);
        $changed = array_keys(array_filter($after, fn ($value, string $key) => ($before[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));
        sort($changed);
        $this->assertSame(['ditutup_at', 'status', 'updated_at'], $changed);

        $history = $this->history($row);
        $this->assertCount(1, $history);
        $entry = $history->first();
        $this->assertSame(FmsTindakanAdmin::AKSI_TUTUP, $entry->aksi);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $entry->dari_status);
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $entry->ke_status);
        $this->assertSame(FmsOutbox::REASON_FMS_REJECTED, $entry->alasan_sebelum);
        $this->assertSame(self::NOTE, $entry->catatan);
        $this->assertSame($this->admin()->id, $entry->user_id);
        $this->assertNull($entry->kunci_idempotensi);
    }

    public function test_catatan_wajib_dan_disamarkan_seperti_tindakan_lain(): void
    {
        $row = $this->failedRow();
        $before = $this->stored($row);

        foreach (['', '   ', 'abc', str_repeat('x', 501)] as $note) {
            $this->assertFalse($this->close($row, $note)->ok, strlen($note).' karakter');
            $this->assertSame($before, $this->stored($row), 'catatan tidak sah: tanpa efek samping');
        }
        $this->assertSame(0, FmsTindakanAdmin::count());

        $this->assertTrue($this->close($row, 'Sudah dicek dengan budi@example.test dan NPWP 01.234.567.8-901.000 oleh finance.')->ok);
        $note = (string) $this->history($row)->first()->catatan;
        $this->assertStringNotContainsString('budi@example.test', $note);
        $this->assertStringNotContainsString('01.234.567.8-901.000', $note);
        $this->assertStringContainsString('[email]', $note);
        $this->assertStringContainsString('[npwp]', $note);
    }

    public function test_hanya_admin_dan_peran_dibaca_ulang_dari_database(): void
    {
        $row = $this->failedRow();
        $before = $this->stored($row);
        $student = $this->makeUser('student');

        try {
            $this->close($row, self::NOTE, $student);
            $this->fail('non-admin harus ditolak');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame($before, $this->stored($row), 'ditolak tanpa efek samping');

        // Peran dicabut sesudah instans model dimuat: tidak boleh lolos lewat instans yang basi.
        $stale = $this->adminUser();
        $stale->removeRole('admin');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->expectException(AuthorizationException::class);
        $this->close($row, self::NOTE, $stale);
    }

    public function test_klik_ganda_menghasilkan_satu_riwayat_dan_penolakan_kedua_tanpa_efek(): void
    {
        $row = $this->failedRow();

        $this->assertTrue($this->close($row)->ok);
        $afterFirst = $this->stored($row);
        Carbon::setTestNow(now()->addMinutes(5));
        $second = $this->close($row);

        $this->assertFalse($second->ok);
        $this->assertSame('status_tidak_sah', $second->code);
        $this->assertStringContainsString(FmsOutbox::STATUS_CLOSED, $second->message);
        $this->assertSame($afterFirst, $this->stored($row), 'penolakan kedua tidak mengubah apa pun (termasuk ditutup_at dan updated_at)');
        $this->assertCount(1, $this->history($row));
    }

    public function test_baris_dikunci_for_update_di_dalam_transaksi_tindakan(): void
    {
        $row = $this->failedRow();
        $levels = [];
        DB::listen(function ($query) use (&$levels) {
            if (str_contains(strtolower($query->sql), 'fms_outbox') && str_contains(strtolower($query->sql), 'for update')) {
                $levels[] = DB::transactionLevel();
            }
        });
        $outside = DB::transactionLevel();

        $this->close($row);

        $this->assertNotEmpty($levels, 'baris dikunci (lockForUpdate) sebelum status diperiksa dan diubah');
        // Tes ini sendiri berjalan di dalam satu transaksi (RefreshDatabase): kunci yang dibaca DI DALAM transaksi layanan berada satu
        // tingkat lebih dalam. Tanpa DB::transaction di layanan, tingkatnya sama dengan di luar dan tes ini gagal (tinjauan R-05).
        foreach ($levels as $level) {
            $this->assertGreaterThan($outside, $level, 'FOR UPDATE harus dijalankan di dalam transaksi yang dibuka layanan tindakan');
        }
    }

    // ----------------------------------------------------------------------------------------------------------- jaringan

    public function test_tutup_tidak_membuat_permintaan_dan_pengirim_tidak_pernah_mengirim_baris_ditutup(): void
    {
        $this->enableFmsSync();
        $row = $this->failedRow();

        $this->close($row);
        $report = app(FmsOutboxSender::class)->run();

        $this->assertSame(0, $report->attempted());
        $this->assertNoFmsRequests('baris ditutup tidak pernah dikirim');
        Http::assertNothingSent();
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $row->fresh()->status);
    }

    // ------------------------------------------------------------------------------------------------------------ halaman

    public function test_halaman_rincian_baris_gagal_menawarkan_coba_lagi_dan_tutup_dan_tutup_bekerja(): void
    {
        $row = $this->failedRow();

        $page = Livewire::actingAs($this->admin())->test(FmsOutboxDetail::class, ['outbox' => $row->id]);
        preg_match_all('/<button[^>]*data-action="([a-z_]+)"/', $page->html(), $matches);
        $this->assertEqualsCanonicalizing(['coba_lagi', 'tutup'], $matches[1]);

        $page->call('tutup')->assertHasErrors(['catatan' => 'required']);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $row->fresh()->status, 'tanpa catatan: tidak berubah');

        $page->set('catatan', self::NOTE)->call('tutup')->assertSee('Baris ditutup tanpa kwitansi.')->assertSeeHtml('data-action-ok="1"');

        $this->assertSame(FmsOutbox::STATUS_CLOSED, $row->fresh()->status);
        $this->assertCount(1, $this->history($row));
        $this->assertNoFmsRequests();
    }

    public function test_non_admin_tidak_dapat_menutup_lewat_halaman(): void
    {
        $row = $this->failedRow();
        $student = $this->makeUser('student');

        $this->actingAs($student)->get(route('admin.fms-outbox.show', $row->id))->assertForbidden();

        $this->assertSame(FmsOutbox::STATUS_FAILED, $row->fresh()->status);
        $this->assertSame(0, FmsTindakanAdmin::count());
    }

    public function test_peran_admin_dicabut_di_tengah_sesi_menolak_tutup_di_permintaan_berikutnya(): void
    {
        $row = $this->failedRow();
        $admin = $this->adminUser();
        $page = Livewire::actingAs($admin)->test(FmsOutboxDetail::class, ['outbox' => $row->id])->set('catatan', self::NOTE);

        $admin->removeRole('admin');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $page->call('tutup')->assertForbidden();
        $this->assertSame(FmsOutbox::STATUS_FAILED, $row->fresh()->status);
        $this->assertSame(0, FmsTindakanAdmin::count());
    }

    // ------------------------------------------------------------------------------------------------------------ retensi

    private function purge(array $options = []): string
    {
        Artisan::call('fms:outbox-prune', $options);

        return Artisan::output();
    }

    public function test_baris_ditutup_dari_gagal_ikut_retensi_dengan_umur_dari_ditutup_at(): void
    {
        $row = $this->failedRow();
        // Baris sudah lama dibuat dan terakhir diubah, tetapi baru ditutup SEKARANG: umur retensi dihitung dari ditutup_at.
        DB::table('fms_outbox')->where('id', $row->id)->update(['created_at' => '2026-06-01 00:00:00', 'updated_at' => '2026-06-01 00:00:00']);
        $this->close($row);

        $this->purge();
        $this->assertNull($row->fresh()->pii_purged_at, 'ditutup hari ini: belum');

        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC')->addDays(89));
        $this->purge();
        $this->assertNull($row->fresh()->pii_purged_at, '89 hari sesudah ditutup: belum');

        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC')->addDays(91));
        $output = $this->purge();
        $this->assertNotNull($row->fresh()->pii_purged_at, '91 hari sesudah ditutup: dibersihkan');
        $this->assertStringContainsString('ditutup 1', $output);

        $payload = json_decode((string) $row->fresh()->payload_json, true);
        $this->assertNull($payload['buyer']['name']);
        $this->assertNull($payload['buyer']['email']);
        $this->assertSame($this->history($row)->first()->dari_status, FmsOutbox::STATUS_FAILED);
    }

    public function test_baris_gagal_yang_tidak_pernah_ditutup_tidak_disentuh_retensi(): void
    {
        $failed = $this->failedRow();
        DB::table('fms_outbox')->where('id', $failed->id)->update(['created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00']);

        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC')->addDays(400));
        $this->purge();

        $this->assertNull($failed->fresh()->pii_purged_at, 'gagal belum final: finance masih membutuhkan datanya');
        $this->assertSame(FmsOutbox::STATUS_FAILED, $failed->fresh()->status);
        $this->assertStringContainsString('Pembeli Uji', (string) $failed->fresh()->payload_json);
    }

    public function test_baris_ditutup_dari_gagal_yang_sudah_dibersihkan_final(): void
    {
        $row = $this->failedRow();
        $this->close($row);
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC')->addDays(120));
        $this->purge();

        foreach (FmsTindakanAdmin::AKSI as $action) {
            $result = app(FmsOutboxActions::class)->perform($action, $row->id, $this->admin(), self::NOTE);
            $this->assertFalse($result->ok, $action);
            $this->assertSame('sudah_dibersihkan', $result->code, $action);
        }
    }
}
