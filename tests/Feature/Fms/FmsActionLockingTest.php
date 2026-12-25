<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\User;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxWriteException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7 (tinjauan F3, mutan M25, M26, M56): aturan keras 7 (pelajaran PR #49) mewajibkan status baris dibaca ulang DENGAN kunci baris
 * di dalam transaksi DB. Tes yang berjalan berurutan dalam satu proses tidak dapat melihat kunci yang hilang, jadi tes ini
 * menangkap kueri nyata (DB::listen) dan menegaskan urutannya: SELECT ... FOR UPDATE atas baris itu terjadi di dalam transaksi
 * SEBELUM UPDATE baris dan SEBELUM INSERT riwayat. Tes atomisitas memaksa galat database di tengah tindakan dan menegaskan tidak
 * ada perubahan setengah jalan. Hal yang sama untuk retensi K-U2 (dry-run tanpa kunci dan tanpa transaksi).
 */
class FmsActionLockingTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NOTE = 'Sudah dicek finance, boleh dilanjutkan.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeStatefulFms();
        $this->fmsPromo();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Jalankan $work dan kembalikan semua kueri (huruf kecil) bersama tingkat transaksi saat kueri dijalankan.
     *
     * @return array{0: list<array{sql: string, level: int}>, 1: int} kueri, tingkat transaksi dasar (di luar pekerjaan)
     */
    private function capture(callable $work): array
    {
        $base = DB::transactionLevel();
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = ['sql' => strtolower($query->sql), 'level' => DB::transactionLevel()];
        });

        $work();

        return [$queries, $base];
    }

    /** Indeks kueri pertama yang cocok dengan pola, atau null. */
    private function firstIndex(array $queries, string $pattern): ?int
    {
        foreach ($queries as $index => $query) {
            if (preg_match($pattern, $query['sql']) === 1) {
                return $index;
            }
        }

        return null;
    }

    private function assertLockedBeforeWrites(array $queries, int $base, string $label): void
    {
        $lock = $this->firstIndex($queries, '/^select .* from `fms_outbox` where `fms_outbox`\.`id` = \? .*for update/');
        $this->assertNotNull($lock, $label.': baris dibaca dengan SELECT ... FOR UPDATE');
        $this->assertGreaterThan($base, $queries[$lock]['level'], $label.': kunci diambil di DALAM transaksi tindakan');

        foreach ([
            'update outbox' => '/^update `fms_outbox` set/',
            'insert riwayat' => '/^insert into `fms_tindakan_admin`/',
        ] as $name => $pattern) {
            $write = $this->firstIndex($queries, $pattern);

            if ($write !== null) {
                $this->assertLessThan($write, $lock, $label.': kunci mendahului '.$name);
                $this->assertGreaterThan($base, $queries[$write]['level'], $label.': '.$name.' di dalam transaksi');
            }
        }
    }

    // ------------------------------------------------------------------------------------------------------- kunci baris

    public function test_tutup_lepas_dan_coba_lagi_mengunci_baris_di_dalam_transaksi_sebelum_menulis(): void
    {
        $admin = $this->adminUser();
        $cases = [
            'tutup' => ['aksi' => FmsTindakanAdmin::AKSI_TUTUP, 'row' => []],
            'lepas' => ['aksi' => FmsTindakanAdmin::AKSI_LEPAS, 'row' => []],
            'coba_lagi' => ['aksi' => FmsTindakanAdmin::AKSI_COBA_LAGI, 'row' => ['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'alasan_catatan' => null]],
        ];

        foreach ($cases as $label => $case) {
            $row = $this->outboxRow($case['row']);

            [$queries, $base] = $this->capture(function () use ($case, $row, $admin) {
                $result = app(FmsOutboxActions::class)->perform($case['aksi'], $row->id, $admin, self::NOTE);
                $this->assertTrue($result->ok, $result->message);
            });

            $this->assertLockedBeforeWrites($queries, $base, $label);
            $this->assertNotNull($this->firstIndex($queries, '/^update `fms_outbox` set/'), $label.': ada penulisan yang diperiksa urutannya');
            $this->assertNotNull($this->firstIndex($queries, '/^insert into `fms_tindakan_admin`/'), $label.': riwayat tertulis');
        }
    }

    public function test_kirim_ulang_mengunci_baris_di_dalam_transaksi_sebelum_menulis(): void
    {
        $trx = $this->queueSale();
        $this->fmsRejectReason = 'AMOUNT_MISMATCH';
        $this->enableFmsSync(['staging']);
        app(\App\Services\Fms\FmsOutboxSender::class)->run();
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame('AMOUNT_MISMATCH', $row->alasan_kode);
        $admin = $this->adminUser();

        [$queries, $base] = $this->capture(function () use ($row, $admin) {
            $result = app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row->id, $admin, self::NOTE);
            $this->assertTrue($result->ok, $result->message);
        });

        $this->assertLockedBeforeWrites($queries, $base, 'kirim_ulang');
        $this->assertNotNull($this->firstIndex($queries, '/^update `fms_outbox` set/'));
    }

    public function test_penolakan_transisi_tidak_sah_tetap_membaca_baris_dengan_kunci_dan_tidak_menulis(): void
    {
        $row = $this->outboxRow(['status' => FmsOutbox::STATUS_PENDING, 'alasan_kode' => null, 'alasan_catatan' => null]);
        $admin = $this->adminUser();

        [$queries, $base] = $this->capture(function () use ($row, $admin) {
            $result = app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_TUTUP, $row->id, $admin, self::NOTE);
            $this->assertFalse($result->ok);
            $this->assertSame('status_tidak_sah', $result->code);
        });

        $this->assertLockedBeforeWrites($queries, $base, 'penolakan');
        $this->assertNull($this->firstIndex($queries, '/^update `fms_outbox`/'), 'penolakan tanpa penulisan baris');
        $this->assertNull($this->firstIndex($queries, '/^insert into `fms_tindakan_admin`/'), 'penolakan tanpa riwayat');
    }

    // ------------------------------------------------------------------------------------------------------- atomisitas

    private function failingQuery(): QueryException
    {
        return new QueryException('mysql', 'insert into fms_tindakan_admin (catatan) values (?)', ['catatan rahasia'], new \Exception('deadlock simulasi'));
    }

    public function test_galat_menulis_riwayat_membatalkan_perubahan_baris_tutup(): void
    {
        $row = $this->outboxRow();
        $before = (array) DB::table('fms_outbox')->find($row->id);
        Event::listen('eloquent.creating: '.FmsTindakanAdmin::class, fn () => throw $this->failingQuery());

        try {
            app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_TUTUP, $row->id, $this->adminUser(), self::NOTE);
            $this->fail('galat database seharusnya naik');
        } catch (FmsOutboxWriteException $e) {
            $this->assertStringNotContainsString('catatan rahasia', $e->getMessage(), 'pesan galat tanpa bindings');
        }

        $this->assertSame($before, (array) DB::table('fms_outbox')->find($row->id), 'baris kembali seperti semula: tidak ada tutup tanpa riwayat');
        $this->assertSame(0, FmsTindakanAdmin::count());
    }

    public function test_galat_menulis_riwayat_membatalkan_perubahan_baris_lepas_dan_coba_lagi(): void
    {
        $release = $this->outboxRow();
        $retry = $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'alasan_catatan' => null]);
        $before = [(array) DB::table('fms_outbox')->find($release->id), (array) DB::table('fms_outbox')->find($retry->id)];
        Event::listen('eloquent.creating: '.FmsTindakanAdmin::class, fn () => throw $this->failingQuery());
        $admin = $this->adminUser();

        foreach ([[FmsTindakanAdmin::AKSI_LEPAS, $release], [FmsTindakanAdmin::AKSI_COBA_LAGI, $retry]] as [$action, $row]) {
            try {
                app(FmsOutboxActions::class)->perform($action, $row->id, $admin, self::NOTE);
                $this->fail($action.': galat database seharusnya naik');
            } catch (FmsOutboxWriteException) {
                // diharapkan
            }
        }

        $this->assertSame($before, [(array) DB::table('fms_outbox')->find($release->id), (array) DB::table('fms_outbox')->find($retry->id)]);
        $this->assertSame(0, FmsTindakanAdmin::count());
    }

    public function test_galat_menulis_entri_uang_kedua_sesudah_baris_dilepas_membatalkan_pelepasan(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $oldCode = $trx->code;
        $newCode = $this->applyPromoTo($buyer, $oldCode);
        $this->pay($newCode, '135000.00')->assertOk();
        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);
        $staging = $this->saleRow($trx, 'staging');
        $before = (array) DB::table('fms_outbox')->find($staging->id);
        $reviewsBefore = FmsOutbox::reviews()->count();

        // Penyisipan entri tinjauan uang kedua terjadi SESUDAH baris dilepas (save): galatnya harus ikut membatalkan pelepasan.
        Event::listen('eloquent.creating: '.FmsOutbox::class, function (FmsOutbox $model) {
            if (str_starts_with((string) $model->dedupe_key, 'dup:')) {
                throw $this->failingQuery();
            }
        });

        try {
            app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_LEPAS, $staging->id, $this->adminUser(), self::NOTE);
            $this->fail('galat database seharusnya naik');
        } catch (FmsOutboxWriteException) {
            // diharapkan
        }

        $after = (array) DB::table('fms_outbox')->find($staging->id);
        $this->assertSame($before, $after, 'baris tetap perlu_ditinjau: tidak ada pelepasan setengah jalan');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $after['status']);
        $this->assertNull($after['dilepas_at']);
        $this->assertNull($after['alasan_disetujui']);
        $this->assertSame($reviewsBefore, FmsOutbox::reviews()->count());
        $this->assertSame(0, FmsTindakanAdmin::count());
    }

    // ----------------------------------------------------------------------------------------------------- retensi K-U2

    private function oldSentRow(): FmsOutbox
    {
        return $this->outboxRow([
            'status' => FmsOutbox::STATUS_SENT,
            'alasan_kode' => null,
            'alasan_catatan' => null,
            'receipt_number' => 'LMS-2027-000011',
            'sent_at' => now()->subDays(100),
        ]);
    }

    public function test_prune_mengunci_baris_di_dalam_transaksi_sebelum_menulis_payload(): void
    {
        $row = $this->oldSentRow();

        [$queries, $base] = $this->capture(fn () => $this->assertSame(0, Artisan::call('fms:outbox-prune')));

        $lock = $this->firstIndex($queries, '/^select .* from `fms_outbox` where `fms_outbox`\.`id` = \? .*for update/');
        $write = $this->firstIndex($queries, '/^update `fms_outbox` set `payload_json`/');
        $this->assertNotNull($lock, 'baris dibaca dengan SELECT ... FOR UPDATE');
        $this->assertNotNull($write, 'payload ditulis');
        $this->assertLessThan($write, $lock);
        $this->assertGreaterThan($base, $queries[$lock]['level']);
        $this->assertGreaterThan($base, $queries[$write]['level']);
        $this->assertNotNull($row->fresh()->pii_purged_at);
    }

    public function test_prune_dry_run_tanpa_kunci_tanpa_transaksi_dan_tanpa_penulisan(): void
    {
        $row = $this->oldSentRow();

        [$queries, $base] = $this->capture(fn () => $this->assertSame(0, Artisan::call('fms:outbox-prune', ['--dry-run' => true])));

        $this->assertNotEmpty($queries);
        foreach ($queries as $query) {
            $this->assertStringNotContainsString('for update', $query['sql'], 'dry-run tanpa kunci baris');
            $this->assertSame($base, $query['level'], 'dry-run tanpa transaksi');
            $this->assertDoesNotMatchRegularExpression('/^(update|insert|delete)/', $query['sql'], 'dry-run tidak menulis');
        }
        $this->assertNull($row->fresh()->pii_purged_at);
    }

    public function test_admin_yang_dibaca_ulang_dari_database_dicek_sebelum_kueri_baris(): void
    {
        $row = $this->outboxRow();
        $nobody = User::factory()->create();

        [$queries] = $this->capture(function () use ($row, $nobody) {
            try {
                app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_TUTUP, $row->id, $nobody, self::NOTE);
            } catch (\Illuminate\Auth\Access\AuthorizationException) {
                // diharapkan
            }
        });

        $this->assertNull($this->firstIndex($queries, '/from `fms_outbox`/'), 'non-admin ditolak sebelum satu kueri pun ke outbox');
    }
}
