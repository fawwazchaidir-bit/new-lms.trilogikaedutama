<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Services\Fms\FmsTargetHold;
use App\Support\FmsConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7bSchema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7c (U-38 = YA): keluaran perintah `fms:send-outbox` untuk target yang DITAHAN karena URL salah (404, 405, 3xx). Keluaran masuk ke
 * ~/fms-outbox.log (cron tiap menit): hanya hitungan, nama target, status HTTP, dan teks tetap buatan LMS; tidak pernah URL, host, Location,
 * Key ID, rahasia, sidik jari, id baris, isi respons, atau data pembeli. Teks sebab kredensial L-7b tidak berubah.
 */
class FmsUrlHoldCommandTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7bSchema;
    use FakesFmsServer;
    use RefreshDatabase;

    private int $sequence = 960000;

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

    /** @return array{0: int, 1: string} */
    private function run_(array $options = []): array
    {
        $code = Artisan::call('fms:send-outbox', $options);

        return [$code, Artisan::output()];
    }

    private function pendingRows(int $count, string $target = 'staging'): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->outboxRow([
                'transaction_id' => ++$this->sequence, 'target' => $target, 'status' => FmsOutbox::STATUS_PENDING, 'alasan_kode' => null, 'alasan_catatan' => null,
            ]);
        }
    }

    private function wrongUrlFor(string $target = 'staging', int $status = 404, ?string $code = 'NOT_FOUND'): void
    {
        $this->fmsResponder = function (Request $request, string $t) use ($target, $status, $code) {
            if ($t !== $target) {
                return self::created();
            }

            $headers = $status >= 300 && $status < 400 ? ['Location' => 'https://lain.example.test/x'] : [];

            return $code === null ? Http::response('', $status, $headers) : Http::response(['error' => ['code' => $code]], $status, $headers);
        };
    }

    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-13 '.$time, 'UTC'));
    }

    private function triggerHold(int $pending = 3, int $status = 404, ?string $code = 'NOT_FOUND'): string
    {
        $this->pendingRows($pending);
        $this->enableFmsSync(['staging']);
        $this->wrongUrlFor('staging', $status, $code);

        return $this->run_()[1];
    }

    /** @return array<string, array{0: int, 1: ?string}> */
    public static function wrongUrlAnswers(): array
    {
        return ['404' => [404, 'NOT_FOUND'], '405' => [405, null], '301' => [301, null], '302' => [302, null], '308' => [308, null]];
    }

    #[DataProvider('wrongUrlAnswers')]
    public function test_eksekusi_url_salah_mencetak_baris_dihentikan_dengan_sebab_url_dan_keterangan_penahanan(int $status, ?string $code): void
    {
        $output = $this->triggerHold(3, $status, $code);

        $this->assertStringContainsString('Target staging dihentikan: URL target tidak ditemukan atau ditolak FMS (HTTP '.$status.')', $output);
        $this->assertStringContainsString('target ditahan sampai URL, Key ID, atau rahasia berubah atau baris penanda dicoba lagi', $output);
        $this->assertStringContainsString('gagal 1', $output);
        $this->assertStringNotContainsString('kredensial ditolak', $output, 'sebab URL tidak disebut kredensial');
    }

    public function test_eksekusi_berikutnya_mencetak_baris_ditahan_sebab_url_dengan_teks_persis(): void
    {
        $this->triggerHold(3);
        $this->at('03:15:00');

        [$code, $output] = $this->run_();

        $this->assertSame(0, $code, 'kode keluar tetap 0: cron tidak boleh gagal');
        $this->assertStringContainsString(
            'Target staging DITAHAN: URL target tidak ditemukan atau ditolak FMS (HTTP 404), penolakan terakhir 2027-01-13 10:00 WIB; 2 baris menunggu tidak dikirim. '
            .'Periksa URL target di .env: lepas otomatis bila URL, Key ID, atau rahasia target berubah; atau pilih "Coba lagi" pada baris penanda di Admin > Outbox FMS.',
            $output,
        );
        $this->assertStringContainsString('Target yang dikirimi: -', $output);
        $this->assertStringNotContainsString('NOT_FOUND', $output, 'kode reason dari URL yang salah tidak ditampilkan');
        $this->assertStringNotContainsString('FMS menolak kredensial', $output);
        $this->assertCount(1, $this->fmsRequests, 'tidak ada permintaan baru');
    }

    public function test_sebab_kredensial_l7b_tidak_berubah_satu_byte(): void
    {
        $this->pendingRows(3);
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = fn () => Http::response(['error' => ['code' => 'AUTH_FAILED']], 401);
        $first = $this->run_()[1];
        $this->at('03:15:00');
        $second = $this->run_()[1];

        $this->assertStringContainsString('Target staging dihentikan: kredensial ditolak FMS (HTTP 401): target ditahan sampai URL, Key ID, atau rahasia berubah atau baris penanda dicoba lagi; sisa baris tidak dikirim', $first);
        $this->assertStringContainsString(
            'Target staging DITAHAN: FMS menolak kredensial (HTTP 401 AUTH_FAILED), penolakan terakhir 2027-01-13 10:00 WIB; 2 baris menunggu tidak dikirim. '
            .'Lepas otomatis bila URL, Key ID, atau rahasia target berubah; atau pilih "Coba lagi" pada baris penanda di Admin > Outbox FMS.',
            $second,
        );
        $this->assertStringNotContainsString('URL target', $second);
    }

    public function test_dua_target_dengan_sebab_berbeda_masing_masing_dengan_kalimatnya(): void
    {
        $this->pendingRows(3, 'staging');
        $this->pendingRows(3, 'produksi');
        $this->enableFmsSync();
        $this->fmsResponder = fn (Request $request, string $t) => $t === 'staging' ? Http::response('', 404) : Http::response(['error' => ['code' => 'FORBIDDEN']], 403);
        $this->run_();
        $this->at('03:15:00');

        $output = $this->run_()[1];

        $this->assertStringContainsString('Target staging DITAHAN: URL target tidak ditemukan atau ditolak FMS (HTTP 404)', $output);
        $this->assertStringContainsString('Target produksi DITAHAN: FMS menolak kredensial (HTTP 403 FORBIDDEN)', $output);
    }

    public function test_penanda_campuran_pada_satu_target_menambah_kalimat_tetap(): void
    {
        $this->enableFmsSync(['staging']);
        $fingerprint = FmsConfig::credentialFingerprint('staging');
        foreach ([401, 404] as $status) {
            $this->outboxRow([
                'transaction_id' => ++$this->sequence, 'target' => 'staging', 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null,
                'attempts' => 1, 'last_http_status' => $status, 'last_attempt_at' => now(), 'sidik_kredensial' => $fingerprint,
            ]);
        }
        $this->pendingRows(2);
        $this->at('03:15:00');

        $output = $this->run_()[1];

        $this->assertStringContainsString('Target staging DITAHAN: FMS menolak kredensial (HTTP 401)', $output, 'penanda tertua yang tampil');
        $this->assertStringContainsString('Ada penanda lain dengan sebab berbeda (kredensial dan URL target)', $output);
    }

    public function test_eksekusi_yang_hanya_berisi_penahanan_url_mencetak_pada_kelipatan_lima_belas_menit_saja(): void
    {
        $this->triggerHold();
        $printed = [];

        for ($minute = 1; $minute < 60; $minute++) {
            $this->at(sprintf('03:%02d:00', $minute));
            [$code, $output] = $this->run_();

            $this->assertSame(0, $code);
            if (trim($output) !== '') {
                $printed[] = $minute;
            }
        }

        $this->assertSame([15, 30, 45], $printed);
        $this->assertCount(1, $this->fmsRequests);
    }

    public function test_dry_run_dan_verbose_selalu_mencetak_penahanan_url(): void
    {
        $this->triggerHold();
        $this->at('03:07:00');

        $this->assertSame('', trim($this->run_()[1]), 'prasyarat: menit 7 diam');
        $this->assertStringContainsString('Target staging DITAHAN: URL target tidak ditemukan', $this->run_(['-v' => true])[1]);

        [$code, $dry] = $this->run_(['--dry-run' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('[DRY-RUN]', $dry);
        $this->assertStringContainsString('Target staging DITAHAN: URL target tidak ditemukan', $dry);
        $this->assertStringContainsString('Akan dikirim pada eksekusi ini: 0', $dry);
        $this->assertCount(1, $this->fmsRequests, 'dry-run tidak membuat permintaan');
    }

    public function test_dry_run_melaporkan_penanda_basi_akan_dikembalikan_setelah_url_diperbaiki(): void
    {
        $this->triggerHold(4);
        $connections = config('fms.connections');
        $connections['staging']['url'] = 'https://fms-staging.example.test/api/integration/v2/lms-sales';
        config(['fms.connections' => $connections]);
        $this->at('03:07:00');

        [$code, $dry] = $this->run_(['--dry-run' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Akan dikembalikan ke antrean: 1 baris penanda basi', $dry);
        $this->assertStringNotContainsString('DITAHAN', $dry, 'konfigurasi sudah berubah: tidak lagi ditahan');
        $this->assertSame(['gagal' => 1, 'menunggu' => 3], FmsOutbox::sales()->selectRaw('status, count(*) as total')->groupBy('status')->orderBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n)->all(), 'dry-run tidak mengubah baris');
    }

    public function test_sesudah_url_diperbaiki_penahanan_hilang_dan_pengiriman_dilaporkan(): void
    {
        $this->triggerHold(4);
        $connections = config('fms.connections');
        $connections['staging']['url'] = 'https://fms-staging.example.test/api/integration/v2/lms-sales';
        config(['fms.connections' => $connections]);
        $this->fmsResponder = fn () => self::created();
        $this->at('03:07:00');

        [$code, $output] = $this->run_();

        $this->assertSame(0, $code);
        $this->assertStringNotContainsString('DITAHAN', $output);
        $this->assertStringContainsString('Target yang dikirimi: staging', $output);
        $this->assertStringContainsString('Dikembalikan ke antrean otomatis: 1 baris penanda basi', $output);
        $this->assertStringContainsString('Selesai: terkirim 4,', $output);
    }

    public function test_saklar_mati_tetap_satu_baris_tanpa_penahanan_dan_tanpa_permintaan(): void
    {
        $this->triggerHold();
        config(['fms.sync_enabled' => false]);
        $this->at('03:30:00');
        $before = count($this->fmsRequests);

        [$code, $output] = $this->run_();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('FMS_SYNC_ENABLED mati: tidak ada permintaan keluar, tidak ada yang dikirim.', $output);
        $this->assertStringNotContainsString('DITAHAN', $output);
        $this->assertSame($before, count($this->fmsRequests));
    }

    public function test_keluaran_tidak_memuat_url_host_location_rahasia_key_id_sidik_id_baris_isi_respons_atau_data_pembeli(): void
    {
        $buyer = $this->makeUser('student');
        $this->queueSale('150000.00', [], $buyer);
        $this->queueSale('150000.00', [], $buyer);
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = fn () => Http::response(
            ['error' => ['code' => 'fms-lain.example.test', 'message' => 'milik '.$buyer->name.' '.$buyer->email]],
            301,
            ['Location' => 'https://lain.example.test/halaman-lain?token=rahasia-lokasi'],
        );

        $outputs = [$this->run_()[1]];
        $this->at('03:15:00');
        $outputs[] = $this->run_()[1];
        $outputs[] = $this->run_(['-v' => true])[1];
        $outputs[] = $this->run_(['--dry-run' => true])[1];

        $marker = FmsOutbox::where('status', FmsOutbox::STATUS_FAILED)->whereNotNull('sidik_kredensial')->first();
        $this->assertNotNull($marker);
        $this->assertSame(FmsTargetHold::CAUSE_URL, FmsTargetHold::causeOf($marker));
        $forbidden = array_merge(
            $this->secretNeedles(),
            [$buyer->name, $buyer->email, (string) $marker->sidik_kredensial, (string) $marker->order_id, (string) $marker->payload_sha256, 'lain.example.test', 'rahasia-lokasi', 'halaman-lain', '/api/integration', 'https://'],
        );

        foreach ($outputs as $output) {
            $this->assertNotSame('', trim($output));
            foreach (array_filter($forbidden) as $needle) {
                $this->assertStringNotContainsString((string) $needle, $output);
            }
        }
    }
}
