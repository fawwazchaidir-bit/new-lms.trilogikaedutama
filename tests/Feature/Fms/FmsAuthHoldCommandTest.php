<?php

namespace Tests\Feature\Fms;

use App\Console\Commands\SendFmsOutbox;
use App\Models\FmsOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7bSchema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7b (L7-1): keluaran perintah `fms:send-outbox` untuk target yang DITAHAN. Keluaran masuk ke ~/fms-outbox.log (cron tiap menit):
 * hanya hitungan, nama target, status HTTP, dan kode FMS yang sudah disaring; tidak pernah URL, Key ID, rahasia, sidik jari, id baris,
 * atau data pembeli. Eksekusi yang hanya berisi penahanan mencetak sekali tiap 15 menit (atau selalu dengan -v dan --dry-run).
 */
class FmsAuthHoldCommandTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7bSchema;
    use FakesFmsServer;
    use RefreshDatabase;

    private int $sequence = 930000;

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

    private function authFailedFor(string $target = 'staging', int $status = 401, string $code = 'AUTH_FAILED'): void
    {
        $this->fmsResponder = fn (Request $request, string $t) => $t === $target ? Http::response(['error' => ['code' => $code]], $status) : self::created();
    }

    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-13 '.$time, 'UTC'));
    }

    /** Pemicu penahanan: satu eksekusi yang ditolak. Mengembalikan keluaran eksekusi itu. */
    private function triggerHold(int $pending = 3): string
    {
        $this->pendingRows($pending);
        $this->enableFmsSync(['staging']);
        $this->authFailedFor();

        return $this->run_()[1];
    }

    public function test_eksekusi_penolakan_mencetak_baris_dihentikan_dengan_awalan_lama_dan_keterangan_penahanan(): void
    {
        $output = $this->triggerHold();

        $this->assertStringContainsString('Target staging dihentikan: kredensial ditolak FMS (HTTP 401)', $output, 'awalan yang dikunci tes lama');
        $this->assertStringContainsString('target ditahan sampai URL, Key ID, atau rahasia berubah atau baris penanda dicoba lagi', $output);
        $this->assertStringContainsString('gagal 1', $output);
    }

    public function test_eksekusi_berikutnya_mencetak_baris_ditahan_dengan_status_kode_waktu_dan_jumlah_menunggu(): void
    {
        $this->triggerHold(3);
        $this->at('03:15:00');

        [$code, $output] = $this->run_();

        $this->assertSame(0, $code, 'kode keluar tetap 0: cron tidak boleh gagal');
        $this->assertStringContainsString('Target staging DITAHAN: FMS menolak kredensial (HTTP 401 AUTH_FAILED), penolakan terakhir 2027-01-13 10:00 WIB; 2 baris menunggu tidak dikirim.', $output);
        $this->assertStringContainsString('Lepas otomatis bila URL, Key ID, atau rahasia target berubah; atau pilih "Coba lagi" pada baris penanda di Admin > Outbox FMS.', $output);
        $this->assertStringContainsString('Target yang dikirimi: -', $output, 'target ditahan tidak tercantum sebagai dikirimi');
        $this->assertStringContainsString('Selesai: terkirim 0,', $output);
        $this->assertCount(1, $this->fmsRequests, 'tidak ada permintaan baru');
    }

    public function test_eksekusi_yang_hanya_berisi_penahanan_mencetak_pada_kelipatan_lima_belas_menit_saja(): void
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

        $this->assertSame([15, 30, 45], $printed, 'menit 15, 30, 45 (menit 0 = eksekusi pemicu): bukan 1.440 baris per hari');
        $this->assertSame(15, SendFmsOutbox::HOLD_LOG_EVERY_MINUTES);
        $this->assertCount(1, $this->fmsRequests);

        $this->at('04:00:00');
        $this->assertStringContainsString('DITAHAN', $this->run_()[1], 'menit 0 jam berikut');
    }

    public function test_verbose_dan_dry_run_selalu_mencetak_penahanan(): void
    {
        $this->triggerHold();
        $this->at('03:07:00');

        $this->assertSame('', trim($this->run_()[1]), 'prasyarat: menit 7 diam');

        $this->assertStringContainsString('Target staging DITAHAN', $this->run_(['-v' => true])[1]);

        [$code, $dry] = $this->run_(['--dry-run' => true]);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('[DRY-RUN]', $dry);
        $this->assertStringContainsString('Target staging DITAHAN', $dry);
        $this->assertStringContainsString('Menunggu di staging: 2', $dry);
        $this->assertStringContainsString('Akan dikirim pada eksekusi ini: 0', $dry, 'baris target tertahan tidak dihitung');
        $this->assertCount(1, $this->fmsRequests, 'dry-run tidak membuat permintaan');
    }

    public function test_target_lain_tetap_dikirimi_dan_ringkasan_tetap_dicetak_bersama_penahanan(): void
    {
        $this->pendingRows(3, 'staging');
        $this->pendingRows(2, 'produksi');
        $this->enableFmsSync();
        $this->authFailedFor('staging');
        $this->run_();
        $this->at('03:07:00');
        $this->pendingRows(2, 'produksi');

        [$code, $output] = $this->run_();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Target yang dikirimi: produksi', $output);
        $this->assertStringContainsString('Target staging DITAHAN', $output, 'eksekusi yang mencetak ringkasan juga memuat penahanan');
        $this->assertStringContainsString('Selesai: terkirim 2,', $output);
        $this->assertSame(4, FmsOutbox::sales()->where('target', 'produksi')->withStatus(FmsOutbox::STATUS_SENT)->count(), 'produksi mengalir terus selama staging ditahan');
    }

    public function test_403_tercantum_dengan_status_dan_kode_fms(): void
    {
        $this->pendingRows(2);
        $this->enableFmsSync(['staging']);
        $this->authFailedFor('staging', 403, 'FORBIDDEN_IP');
        $this->run_();
        $this->at('03:30:00');

        $this->assertStringContainsString('(HTTP 403 FORBIDDEN_IP)', $this->run_()[1]);
    }

    public function test_keluaran_tidak_memuat_rahasia_key_id_url_sidik_id_baris_atau_data_pembeli(): void
    {
        $buyer = $this->makeUser('student');
        $this->queueSale('150000.00', [], $buyer);
        $this->queueSale('150000.00', [], $buyer);
        $this->enableFmsSync(['staging']);
        $this->authFailedFor();

        $outputs = [$this->run_()[1]];
        $this->at('03:15:00');
        $outputs[] = $this->run_()[1];
        $outputs[] = $this->run_(['-v' => true])[1];
        $outputs[] = $this->run_(['--dry-run' => true])[1];

        $marker = FmsOutbox::where('status', FmsOutbox::STATUS_FAILED)->whereNotNull('sidik_kredensial')->first();
        $this->assertNotNull($marker);
        $forbidden = array_merge($this->secretNeedles(), [$buyer->name, $buyer->email, (string) $marker->sidik_kredensial, (string) $marker->order_id, (string) $marker->payload_sha256]);

        foreach ($outputs as $output) {
            $this->assertNotSame('', trim($output));
            foreach (array_filter($forbidden) as $needle) {
                $this->assertStringNotContainsString((string) $needle, $output);
            }
        }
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
        $this->assertSame(1, substr_count(trim($output), "\n") + 1);
        $this->assertSame($before, count($this->fmsRequests));
    }

    public function test_sesudah_perbaikan_konfigurasi_baris_ditahan_hilang_dan_pengiriman_dilaporkan(): void
    {
        $this->triggerHold(4);
        $connections = config('fms.connections');
        $connections['staging']['secret'] = 'fmss_STAGING-sudah-benar';
        config(['fms.connections' => $connections]);
        $this->fmsResponder = fn () => self::created();
        $this->at('03:07:00');

        [$code, $output] = $this->run_();

        $this->assertSame(0, $code);
        $this->assertStringNotContainsString('DITAHAN', $output);
        $this->assertStringContainsString('Target yang dikirimi: staging', $output);
        $this->assertStringContainsString('Dikembalikan ke antrean otomatis: 1 baris penanda basi', $output, 'penanda lama ikut dikembalikan (tinjauan RT-KEP-2)');
        $this->assertStringContainsString('Selesai: terkirim 4,', $output, 'penanda dan tiga baris sesudahnya');
    }
}
