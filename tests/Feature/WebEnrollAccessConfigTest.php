<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\WebEnrollAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\Feature\Security\PostsWebEnroll;
use Tests\TestCase;

/**
 * L-8: konfigurasi WEB_ENROLL_ACCESS_DAYS. Bawaan harus MATI (tanpa batas, perilaku E17), nilai dibaca lewat config() (aman untuk
 * config:cache), .env.example harus KOSONG (CI menyalinnya ke .env), dan nilai tidak valid hanya menghasilkan peringatan tanpa nilai
 * dan tanpa data pribadi.
 */
class WebEnrollAccessConfigTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;
    use PostsWebEnroll;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::WEB_NOW);
        Notification::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------ Bawaan

    public function test_konfigurasi_bawaan_suite_adalah_mode_mati(): void
    {
        // Penjaga: tes-tes lama (EnrollmentAccessExpiryTest dll.) mengunci perilaku E17 "tanpa batas". Bila tes ini gagal, env proses
        // tes memuat WEB_ENROLL_ACCESS_DAYS terisi (mis. salinan .env produksi): kosongkan atau jalankan dari shell bersih.
        $this->assertNull(WebEnrollAccess::days());
        $this->assertFalse(WebEnrollAccess::isMisconfigured(config('services.lms.web_enroll_access_days')));
    }

    public function test_env_example_memuat_kunci_dengan_nilai_kosong(): void
    {
        $contents = (string) file_get_contents(base_path('.env.example'));

        // Tepat satu baris yang tidak diberi komentar, dan nilainya KOSONG: CI menyalin berkas ini ke .env.
        $this->assertSame(1, preg_match_all('/^WEB_ENROLL_ACCESS_DAYS=[ \t]*\r?$/m', $contents));
        $this->assertSame(0, preg_match('/^WEB_ENROLL_ACCESS_DAYS=[ \t]*[^\s]/m', $contents), '.env.example tidak boleh mengisi WEB_ENROLL_ACCESS_DAYS.');
    }

    public function test_berkas_config_memuat_nilai_mentah_dan_mengikuti_env(): void
    {
        $script = 'require getcwd()."/vendor/autoload.php"; echo json_encode((require getcwd()."/config/services.php")["lms"]["web_enroll_access_days"]);';
        // Muat config/services.php di proses terpisah: menguji bawaan KODE, bukan .env. false = hapus variabel dari proses anak.
        $load = function (string|false $value) use ($script) {
            $process = new Process([PHP_BINARY, '-r', $script], base_path(), ['WEB_ENROLL_ACCESS_DAYS' => $value]);
            $process->mustRun();

            return json_decode($process->getOutput(), true);
        };

        $this->assertNull($load(false), 'env tidak ada -> null');
        $this->assertSame('', $load(''), 'env kosong -> string kosong (nilai mentah, tanpa cast)');
        $this->assertSame('730', $load('730'), 'nilai mentah tanpa cast');
        $this->assertSame('abc', $load('abc'), 'nilai tidak valid tetap mentah; penguraian ada di WebEnrollAccess');
        $this->assertNull(WebEnrollAccess::parse($load(false)));
        $this->assertNull(WebEnrollAccess::parse($load('')));
        $this->assertSame(730, WebEnrollAccess::parse($load('730')));
        $this->assertNull(WebEnrollAccess::parse($load('abc')));
    }

    public function test_kunci_ini_tidak_dibaca_lewat_env_di_luar_berkas_config(): void
    {
        // Setelah config:cache, env() di luar berkas config mengembalikan null. Kunci ini hanya boleh dibaca lewat config().
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $this->assertDoesNotMatchRegularExpression(
                    '/env\(\s*[\'"]WEB_ENROLL_ACCESS_DAYS/',
                    (string) file_get_contents($file->getPathname()),
                    $file->getPathname().' membaca env() langsung.'
                );
            }
        }

        $this->assertStringContainsString("env('WEB_ENROLL_ACCESS_DAYS')", (string) file_get_contents(config_path('services.php')));
    }

    // ------------------------------------------------------------ config:cache (proses terpisah, berkas cache sementara)

    public function test_config_cache_membekukan_nilai_dan_config_show_per_kunci_menampilkannya(): void
    {
        // Berkas cache sementara di storage (bukan bootstrap/cache milik aplikasi): memuat seluruh config, termasuk rahasia.
        @mkdir(storage_path('framework/testing'), 0775, true);
        $cache = storage_path('framework/testing/l8-config-'.bin2hex(random_bytes(4)).'.php');

        try {
            $artisan = function (array $arguments, array $env) use ($cache) {
                $process = new Process([PHP_BINARY, 'artisan', ...$arguments], base_path(), $env + ['APP_CONFIG_CACHE' => $cache]);
                $process->mustRun();

                // config:show per kunci mencetak "kunci ........ nilai": ambil nilainya (kata terakhir).
                return preg_match('/(\S+)\s*$/', $process->getOutput(), $match) === 1 ? $match[1] : '';
            };

            // Tanpa cache: nilai mengikuti env.
            $this->assertSame('730', $artisan(['config:show', 'services.lms.web_enroll_access_days'], ['WEB_ENROLL_ACCESS_DAYS' => '730']));

            // Cache dibuat dengan 730; sesudah itu mengubah env TIDAK berpengaruh sampai config:clear.
            $artisan(['config:cache'], ['WEB_ENROLL_ACCESS_DAYS' => '730']);
            $this->assertFileExists($cache);
            $this->assertSame('730', $artisan(['config:show', 'services.lms.web_enroll_access_days'], ['WEB_ENROLL_ACCESS_DAYS' => '0']));

            $artisan(['config:clear'], ['WEB_ENROLL_ACCESS_DAYS' => '0']);
            $this->assertFileDoesNotExist($cache);
            $this->assertSame('0', $artisan(['config:show', 'services.lms.web_enroll_access_days'], ['WEB_ENROLL_ACCESS_DAYS' => '0']));

            // Cache lama yang dibuat SEBELUM L-8 tidak memuat kuncinya: config() null = mode mati (aman, tetapi diam). Buat cache
            // baru, buang kuncinya dari berkas cache (meniru cache lama), lalu muat aplikasi dengan cache itu di proses terpisah
            // sementara env prosesnya sudah berisi 730 (env tidak dibaca ulang saat konfigurasi di-cache).
            $artisan(['config:cache'], ['WEB_ENROLL_ACCESS_DAYS' => '730']);
            $cached = require $cache;
            $this->assertSame('730', $cached['services']['lms']['web_enroll_access_days'], 'Prasyarat: cache baru memuat kuncinya.');
            unset($cached['services']['lms']['web_enroll_access_days']);
            file_put_contents($cache, '<?php return '.var_export($cached, true).';'.PHP_EOL);

            $boot = 'require getcwd()."/vendor/autoload.php"; $app = require getcwd()."/bootstrap/app.php";'
                .' $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();'
                .' echo json_encode([config()->has("services.lms.web_enroll_access_days"), App\\Support\\WebEnrollAccess::days()]);';
            $process = new Process([PHP_BINARY, '-r', $boot], base_path(), ['APP_CONFIG_CACHE' => $cache, 'WEB_ENROLL_ACCESS_DAYS' => '730']);
            $process->mustRun();

            $this->assertSame([false, null], json_decode($process->getOutput(), true), 'Cache lama: kunci tidak ada dan aturan MATI, tanpa galat.');
        } finally {
            @unlink($cache);
        }
    }

    // ------------------------------------------------------------ Peringatan log

    /**
     * Tangkap semua catatan log (level, pesan, konteks) lewat event MessageLogged: tidak bergantung pada saluran log yang dipakai.
     *
     * @return \ArrayObject<int, array{0: string, 1: string, 2: array}>
     */
    private function captureLogs(): \ArrayObject
    {
        $records = new \ArrayObject;
        Event::listen(MessageLogged::class, function (MessageLogged $log) use ($records) {
            $records[] = [$log->level, (string) $log->message, $log->context];
        });

        return $records;
    }

    /** @return list<array{0: string, 1: string, 2: array}> catatan pada level tertentu */
    private function atLevel(\ArrayObject $records, string $level): array
    {
        return array_values(array_filter($records->getArrayCopy(), fn (array $r) => $r[0] === $level));
    }

    /** @return array<string, array{0: mixed}> */
    public static function nilaiTanpaPeringatan(): array
    {
        return [
            'null' => [null],
            'kosong' => [''],
            'nol' => ['0'],
            '730' => ['730'],
            '1' => ['1'],
            '3650' => ['3650'],
            'int 730' => [730],
        ];
    }

    #[DataProvider('nilaiTanpaPeringatan')]
    public function test_nilai_kosong_nol_atau_valid_tidak_mencatat_apa_pun(mixed $value): void
    {
        $records = $this->captureLogs();
        config(['services.lms.web_enroll_access_days' => $value]);

        WebEnrollAccess::days();

        $this->assertCount(0, $records);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function nilaiDenganPeringatan(): array
    {
        return [
            'teks' => ['abc', WebEnrollAccess::REASON_NOT_POSITIVE_INTEGER],
            'negatif' => ['-5', WebEnrollAccess::REASON_NOT_POSITIVE_INTEGER],
            'pecahan' => ['730.5', WebEnrollAccess::REASON_NOT_POSITIVE_INTEGER],
            'di atas batas' => ['3651', WebEnrollAccess::REASON_ABOVE_LIMIT],
            'sangat besar' => ['99999', WebEnrollAccess::REASON_ABOVE_LIMIT],
        ];
    }

    #[DataProvider('nilaiDenganPeringatan')]
    public function test_nilai_terisi_tetapi_tidak_valid_mencatat_tepat_satu_peringatan_tanpa_nilai(string $value, string $reason): void
    {
        $records = $this->captureLogs();
        config(['services.lms.web_enroll_access_days' => $value]);

        $this->assertNull(WebEnrollAccess::days());

        $this->assertCount(1, $records);
        [$level, $message, $context] = $records[0];
        $this->assertSame('warning', $level);
        $this->assertSame(['alasan' => $reason], $context, 'Konteks log hanya memuat kode alasan.');
        $this->assertStringContainsString('WEB_ENROLL_ACCESS_DAYS', $message);
        $this->assertStringNotContainsString($value, $message);
    }

    public function test_peringatan_pada_permintaan_enroll_tidak_memuat_nama_atau_email_peserta(): void
    {
        $records = $this->captureLogs();
        $this->configureWebEnroll('tujuh-ratus-tiga-puluh');
        $course = $this->makeCourse();

        $this->postWebEnroll(['name' => 'Rahasia Pribadi Uji', 'email' => 'rahasia.pribadi@contoh.test'], $course)->assertOk();

        $this->assertCount(1, $this->atLevel($records, 'warning'), 'Satu peringatan per permintaan /enroll saat nilai salah.');
        $this->assertCount(0, $this->atLevel($records, 'error'));
        $semua = json_encode($records->getArrayCopy());
        foreach (['Rahasia Pribadi Uji', 'rahasia.pribadi@contoh.test', 'tujuh-ratus-tiga-puluh', self::WEB_KEY] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $semua);
        }

        // Pendaftaran tetap berhasil dan tanpa batas (gagal-terbuka, bukan galat).
        $user = User::where('email', 'rahasia.pribadi@contoh.test')->firstOrFail();
        $this->assertNull($this->rawEnrollment($user, $course)->expires_at);
    }

    /** @return array<string, array{0: mixed}> */
    public static function nilaiSalahIsi(): array
    {
        return [
            'teks' => ['abc'],
            'negatif' => ['-5'],
            'di atas batas' => ['3651'],
        ];
    }

    #[DataProvider('nilaiSalahIsi')]
    public function test_saluran_log_yang_gagal_menulis_tidak_menggagalkan_pendaftaran_bernilai_salah_isi(string $value): void
    {
        // Gagal-terbuka harus tetap berlaku bila peringatannya sendiri tidak bisa ditulis (mis. storage/logs tidak bisa ditulis):
        // salah ketik di .env tidak boleh memutus pendaftaran peserta yang sudah membayar. Pembanding: nilai kosong (tanpa log) tetap 200.
        config([
            'logging.default' => 'l8_rusak',
            'logging.channels.l8_rusak' => ['driver' => 'single', 'path' => '/proc/tidak-ada/l8/laravel.log'],
        ]);
        app('log')->forgetChannel('l8_rusak');
        $this->configureWebEnroll($value);
        $course = $this->makeCourse();

        // Prasyarat tes: saluran ini memang gagal menulis (bila tidak, tes ini tidak membuktikan apa pun).
        try {
            app('log')->warning('uji saluran rusak');
            $this->fail('Saluran log uji seharusnya gagal menulis.');
        } catch (\UnexpectedValueException) {
            // sesuai harapan
        }

        $this->assertNull(WebEnrollAccess::days(), 'days() tidak boleh melempar; nilai salah isi = mode mati.');

        $this->postWebEnroll(['name' => 'Peserta Log Rusak', 'email' => 'logrusak@contoh.test'], $course)->assertOk()->assertJsonPath('success', true);

        $user = User::where('email', 'logrusak@contoh.test')->firstOrFail();
        $row = $this->rawEnrollment($user, $course);
        $this->assertSame('active', $row->status);
        $this->assertNull($row->expires_at, 'Gagal-terbuka: tanpa batas, sama dengan perilaku E17.');
        $this->assertSame(1, $this->enrollmentCount($course));
    }

    public function test_konfigurasi_valid_atau_kosong_tidak_menambah_log_pada_permintaan_enroll(): void
    {
        $records = $this->captureLogs();
        $course = $this->makeCourse();

        foreach ([null, '', '0', '730'] as $i => $value) {
            $this->configureWebEnroll($value);

            $this->postWebEnroll(['name' => "Peserta {$i}", 'email' => "peserta{$i}@contoh.test"], $course)->assertOk();
        }

        $this->assertCount(0, $this->atLevel($records, 'warning'));
        $this->assertCount(0, $this->atLevel($records, 'error'));
    }
}
