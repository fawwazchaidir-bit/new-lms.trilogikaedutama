<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-2 (D8): perintah `php artisan fms:send-outbox [--limit=N] [--dry-run] [--target=...]` yang dijalankan cron tiap menit.
 * Keluarannya masuk ke ~/fms-outbox.log: hanya hitungan dan nama target, tidak pernah rahasia, Key ID, URL, atau data pembeli.
 */
class FmsSendOutboxCommandTest extends TestCase
{
    use FakesFmsServer;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeFms();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function run_(array $options = []): array
    {
        $code = Artisan::call('fms:send-outbox', $options);

        return [$code, Artisan::output()];
    }

    public function test_terdaftar_dan_mengirim_lalu_melaporkan_hitungan(): void
    {
        $this->queueSale();
        $this->enableFmsSync();

        [$code, $output] = $this->run_();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Saklar FMS_SYNC_ENABLED: menyala', $output);
        $this->assertStringContainsString('Target yang dikirimi: staging, produksi', $output);
        $this->assertStringContainsString('Selesai: terkirim 2,', $output);
        $this->assertCount(2, $this->fmsRequests);
        $this->assertSame(2, FmsOutbox::withStatus(FmsOutbox::STATUS_SENT)->count());
    }

    public function test_saklar_mati_tidak_mengirim_dan_menyatakannya(): void
    {
        $this->queueSale();
        $this->enableFmsSync();
        config(['fms.sync_enabled' => false]);

        [$code, $output] = $this->run_();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('FMS_SYNC_ENABLED mati: tidak ada permintaan keluar, tidak ada yang dikirim.', $output);
        $this->assertSame(1, substr_count(trim($output), "\n") + 1, 'satu baris saja per eksekusi cron');
        $this->assertNoFmsRequests();
    }

    public function test_eksekusi_sehat_tanpa_pekerjaan_tidak_mencetak_apa_pun_kecuali_verbose(): void
    {
        $this->enableFmsSync();

        [$code, $output] = $this->run_();
        $this->assertSame(0, $code);
        $this->assertSame('', trim($output), 'cron tiap menit tidak memenuhi ~/fms-outbox.log');

        [, $verbose] = $this->run_(['-v' => true]);
        $this->assertStringContainsString('Saklar FMS_SYNC_ENABLED: menyala', $verbose);
        $this->assertStringContainsString('Selesai: terkirim 0,', $verbose);
        $this->assertNoFmsRequests();
    }

    public function test_dry_run_tidak_mengirim_dan_tidak_mengubah_apa_pun(): void
    {
        $this->queueSale();
        $this->queueSale();
        $this->enableFmsSync(['staging']);
        $before = FmsOutbox::orderBy('id')->get()->map->getAttributes()->all();
        Carbon::setTestNow(now()->addMinutes(10));

        [$code, $output] = $this->run_(['--dry-run' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('[DRY-RUN]', $output);
        $this->assertStringContainsString('Menunggu di staging: 2', $output);
        $this->assertStringContainsString('Menunggu di produksi: 2', $output);
        $this->assertStringContainsString('Akan dikirim pada eksekusi ini: 2', $output);
        $this->assertStringContainsString('dipindah ke perlu ditinjau oleh pemeriksaan ulang: 0', $output);
        $this->assertNoFmsRequests();
        $this->assertSame($before, FmsOutbox::orderBy('id')->get()->map->getAttributes()->all(), 'baris tidak berubah sama sekali');
    }

    public function test_dry_run_dengan_saklar_mati_tetap_melaporkan_antrean_tanpa_mengirim(): void
    {
        $this->queueSale();
        $this->enableFmsSync();
        config(['fms.sync_enabled' => false]);

        [, $output] = $this->run_(['--dry-run' => true]);

        $this->assertStringContainsString('MATI', $output);
        $this->assertStringContainsString('[DRY-RUN]', $output);
        $this->assertStringContainsString('Menunggu di staging: 1', $output);
        $this->assertStringNotContainsString('Akan dikirim', $output);
        $this->assertNoFmsRequests();
    }

    public function test_limit_membatasi_dan_nilai_tidak_sah_ditolak_dengan_kode_keluar_1(): void
    {
        foreach (range(1, 3) as $ignored) {
            $this->queueSale();
        }
        $this->enableFmsSync(['staging']);

        [$code] = $this->run_(['--limit' => '2']);
        $this->assertSame(0, $code);
        $this->assertCount(2, $this->fmsRequests);

        foreach (['0', '-1', 'abc', '1.5', '', ' 3', '1000000'] as $bad) {
            [$code, $output] = $this->run_(['--limit' => $bad]);

            $this->assertSame(1, $code, 'nilai --limit tidak sah: "'.$bad.'"');
            $this->assertStringContainsString('--limit harus bilangan bulat positif', $output);
        }

        $this->assertCount(2, $this->fmsRequests, 'nilai tidak sah tidak mengirim apa pun');
    }

    public function test_opsi_target_membatasi_dan_target_asing_dilaporkan(): void
    {
        $this->queueSale();
        $this->enableFmsSync();

        [$code, $output] = $this->run_(['--target' => 'produksi,tidak-ada']);

        $this->assertSame(0, $code);
        $this->assertSame(['produksi'], array_map(fn (array $r) => $r['target'], $this->fmsRequests));
        $this->assertStringContainsString('Target tidak-ada (--target) diabaikan', $output);

        [$code] = $this->run_(['--target' => ',,']);
        $this->assertSame(1, $code);
    }

    public function test_target_tanpa_kredensial_dilaporkan_bukan_galat_fatal(): void
    {
        $this->queueSale();
        $this->enableFmsSync(['staging', 'produksi'], without: ['produksi']);

        [$code, $output] = $this->run_();

        $this->assertSame(0, $code, 'kredensial belum lengkap bukan kegagalan perintah');
        $this->assertStringContainsString('Target produksi tidak dikirimi: kredensial belum lengkap', $output);
        $this->assertSame(['staging'], array_map(fn (array $r) => $r['target'], $this->fmsRequests));
    }

    public function test_keluaran_tidak_memuat_rahasia_key_id_url_atau_data_pembeli(): void
    {
        $buyer = $this->makeUser('student');
        $this->queueSale(buyer: $buyer);
        $this->queueSale();
        $this->queueSale();
        $this->enableFmsSync();
        $this->respond401For('staging');

        [, $real] = $this->run_();
        [, $dry] = $this->run_(['--dry-run' => true]);
        config(['fms.connections.produksi.secret' => '']);
        [, $partial] = $this->run_();

        foreach ([$real, $dry, $partial] as $output) {
            foreach (array_merge($this->secretNeedles(), [$buyer->email, $buyer->name, 'fms-staging', 'lms-sales']) as $needle) {
                $this->assertStringNotContainsString($needle, $output);
            }
        }

        $this->assertStringContainsString('Target staging dihentikan: kredensial ditolak FMS (HTTP 401)', $real);
    }

    public function test_tabel_belum_ada_dilaporkan_tanpa_menyentuh_tabel(): void
    {
        $this->enableFmsSync();
        $real = Schema::getFacadeRoot();
        Schema::swap(new class($real)
        {
            public function __construct(private object $real) {}

            public function hasTable($table)
            {
                return $table === 'fms_outbox' ? false : $this->real->hasTable($table);
            }

            public function __call($method, $arguments)
            {
                return $this->real->$method(...$arguments);
            }
        });
        $touched = [];
        DB::listen(function ($query) use (&$touched) {
            if (str_contains($query->sql, 'fms_outbox')) {
                $touched[] = $query->sql;
            }
        });

        [$code, $output] = $this->run_();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Tabel fms_outbox belum ada: jalankan php artisan migrate', $output);
        $this->assertSame([], $touched);
        $this->assertNoFmsRequests();
    }

    private function respond401For(string $target): void
    {
        $this->respond(fn ($request, string $t, int $nth) => $t === $target ? Http::response(['error' => ['code' => 'AUTH_FAILED', 'message' => 'Key '.$this->fmsCredentials[$target]['key_id']]], 401) : self::created($nth));
    }

    private function respond(\Closure $responder): void
    {
        $this->fmsResponder = $responder;
    }
}
