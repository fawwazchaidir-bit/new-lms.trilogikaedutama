<?php

namespace Tests\Feature\Certificates;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\User;
use App\Services\CertificatePdfCache;
use App\Services\CertificatePdfGenerator;
use App\Support\QrPng;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * Paket D2 (H6): unduhan PDF sertifikat tidak lagi membuat PDF di setiap permintaan.
 *
 * Pembuat PDF dipalsukan (hitung panggilan) untuk menguji cache; tes (d) memakai Html2Pdf sungguhan.
 */
class CertificatePdfTest extends TestCase
{
    use RefreshDatabase;
    use MakesCertificates;

    /** @var array<int, string> */
    private array $panggilan = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /**
     * Ganti pembuat PDF dengan versi palsu yang mencatat setiap pemanggilan; isinya memuat nama pengguna saat dibuat.
     * $saatRender (opsional) dipanggil di tengah proses membuat, untuk meniru kejadian yang terjadi selama render.
     */
    private function fakeGenerator(?\Closure $saatRender = null): void
    {
        $this->panggilan = [];
        $this->app->bind(CertificatePdfGenerator::class, function () use ($saatRender) {
            return new class($this->panggilan, $saatRender) extends CertificatePdfGenerator
            {
                public function __construct(private array &$log, private ?\Closure $saatRender = null) {}

                public function render(Certificate $certificate): string
                {
                    $certificate->loadMissing(['user', 'course']);
                    $this->log[] = $certificate->user->name . '|' . $certificate->course->title;
                    if ($this->saatRender) {
                        ($this->saatRender)($certificate);
                    }

                    return '%PDF-1.4 palsu ' . $certificate->user->name . ' ' . count($this->log) . "\n%%EOF";
                }
            };
        });
    }

    /** Ganti Cache::lock(): get() menjalankan $saatGet (mengembalikan bool atau melempar); release() tidak berbuat apa pun. */
    private function swapLock(\Closure $saatGet): void
    {
        Cache::swap(new class(Cache::getFacadeRoot(), $saatGet)
        {
            public function __construct(private $asli, private \Closure $saatGet) {}

            public function lock(...$args)
            {
                return new class($this->saatGet) implements \Illuminate\Contracts\Cache\Lock
                {
                    public function __construct(private \Closure $saatGet) {}

                    public function get($callback = null)
                    {
                        return ($this->saatGet)();
                    }

                    public function block($seconds, $callback = null)
                    {
                        return true;
                    }

                    public function release()
                    {
                        return true;
                    }

                    public function owner()
                    {
                        return 'uji';
                    }

                    public function forceRelease(): void {}
                };
            }

            public function __call($metode, $args)
            {
                return $this->asli->$metode(...$args);
            }
        });
    }

    /**
     * Ganti disk 'local' dengan pembungkus yang mencatat setiap put(); mode 'false' membuat put() gagal (return false),
     * seperti disk dengan throw=false yang penuh/tidak bisa ditulis.
     */
    private function diskPencatat(string $mode = 'normal'): object
    {
        $asli = Storage::fake('local');
        $disk = new class($asli->getDriver(), $asli->getAdapter(), $asli->getConfig()) extends FilesystemAdapter
        {
            public string $mode = 'normal';

            /** @var array<int, string> */
            public array $puts = [];

            public function put($path, $contents, $options = [])
            {
                $this->puts[] = $path;

                return $this->mode === 'false' ? false : parent::put($path, $contents, $options);
            }
        };
        $disk->mode = $mode;
        Storage::set('local', $disk);

        return $disk;
    }

    private function unduh(Certificate $c, string $rute = 'certificate.pdf', array $header = [])
    {
        return $this->get(route($rute, $c->uuid), $header);
    }

    private function isiBerkas($response): string
    {
        return $response->baseResponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse
            ? file_get_contents($response->baseResponse->getFile()->getPathname())
            : $response->getContent();
    }

    // ------------------------------------------------------------------ (c) dibuat sekali

    public function test_two_consecutive_requests_build_the_pdf_only_once(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();

        $a = $this->unduh($c)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $b = $this->unduh($c, 'certificate.show')->assertOk();

        $this->assertCount(1, $this->panggilan, 'Html2Pdf (pembuat PDF) hanya dipanggil satu kali');
        $this->assertSame($this->isiBerkas($a), $this->isiBerkas($b));
        $this->assertStringStartsWith('%PDF', $this->isiBerkas($b));
    }

    // ------------------------------------------------------------------ penyimpanan privat

    public function test_pdf_is_stored_on_the_private_disk_with_a_relative_unguessable_name(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        $this->unduh($c)->assertOk();

        $c->refresh();
        $this->assertNotNull($c->pdf_path);
        $this->assertNotNull($c->pdf_generated_at);
        $this->assertTrue(Storage::disk('local')->exists($c->pdf_path), 'berkas ada di disk privat (local)');
        $this->assertFalse(Storage::disk('public')->exists($c->pdf_path), 'bukan di disk publik');
        $this->assertDoesNotMatchRegularExpression('~^/|\.\.|\\\\~', $c->pdf_path, 'path relatif tanpa traversal');
        $this->assertMatchesRegularExpression('~^certificate-pdf/[0-9a-f]{32}-[0-9a-f]{16}\.pdf$~', $c->pdf_path);
        $this->assertStringNotContainsString($c->uuid, $c->pdf_path, 'nama berkas tidak memuat UUID/kode yang bisa ditebak');
        $this->assertStringNotContainsString($c->certificate_code, $c->pdf_path);
        $this->assertFileDoesNotExist(public_path($c->pdf_path));
        $this->assertTrue($c->updated_at->lte($c->pdf_generated_at), 'menyimpan cache tidak boleh membuat updated_at lebih baru');
    }

    public function test_cache_columns_are_additive_and_nullable(): void
    {
        $c = $this->makeCertificate();
        $c->refresh();

        $this->assertNull($c->pdf_path);
        $this->assertNull($c->pdf_generated_at);
    }

    public function test_a_tampered_pdf_path_is_never_used_to_read_files(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        DB::table('certificates')->where('id', $c->id)->update([
            'pdf_path' => '../../../.env',
            'pdf_generated_at' => now()->addMinute(),
        ]);

        $response = $this->unduh($c)->assertOk();

        $this->assertStringStartsWith('%PDF', $this->isiBerkas($response));
        $this->assertStringNotContainsString('APP_KEY', $this->isiBerkas($response));
        $this->assertCount(1, $this->panggilan, 'path tidak sah dianggap tidak ada: PDF dibuat ulang');
    }

    // ------------------------------------------------------------------ header

    public function test_response_headers_private_cache_etag_and_no_cors(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();

        $r = $this->unduh($c)->assertOk();

        $cc = (string) $r->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cc);
        $this->assertStringContainsString('max-age=3600', $cc);
        $this->assertStringNotContainsString('public', $cc);
        $this->assertNotEmpty($r->headers->get('ETag'));
        $this->assertNull($r->headers->get('Access-Control-Allow-Origin'), 'tanpa CORS');
        $this->assertNull($r->headers->get('Access-Control-Allow-Credentials'));
        $this->assertStringContainsString('inline', (string) $r->headers->get('Content-Disposition'));
        $this->assertStringContainsString('certificate-' . self::KODE . '.pdf', (string) $r->headers->get('Content-Disposition'));
    }

    public function test_content_disposition_filename_cannot_inject_headers(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate(['certificate_code' => "LMS\r\nX-Evil: 1/../x"]);

        $r = $this->unduh($c)->assertOk();

        $this->assertNull($r->headers->get('X-Evil'));
        $this->assertStringNotContainsString("\n", (string) $r->headers->get('Content-Disposition'));
    }

    public function test_matching_etag_returns_304_without_building_or_reading_anything(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();

        $etag = $this->unduh($c)->assertOk()->headers->get('ETag');
        $this->assertCount(1, $this->panggilan);

        $r = $this->unduh($c, 'certificate.pdf', ['If-None-Match' => $etag])->assertStatus(304);
        $this->assertSame('', (string) $r->getContent());
        $this->assertSame($etag, $r->headers->get('ETag'));
        $this->assertStringContainsString('max-age=3600', (string) $r->headers->get('Cache-Control'));

        // Berkas cache hilang pun, validator yang cocok tetap 304 tanpa membuat ulang.
        Storage::disk('local')->deleteDirectory('certificate-pdf');
        $this->unduh($c, 'certificate.pdf', ['If-None-Match' => $etag])->assertStatus(304);
        $this->assertCount(1, $this->panggilan);

        // ETag lain -> 200 penuh (dibuat ulang karena berkas hilang).
        $this->unduh($c, 'certificate.pdf', ['If-None-Match' => '"lain"'])->assertOk();
        $this->assertCount(2, $this->panggilan);
    }

    // ------------------------------------------------------------------ pemulihan dan basi

    public function test_missing_cache_file_is_rebuilt(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        $this->unduh($c)->assertOk();
        $path = $c->fresh()->pdf_path;

        Storage::disk('local')->delete($path);
        $r = $this->unduh($c)->assertOk();

        $this->assertCount(2, $this->panggilan);
        $this->assertTrue(Storage::disk('local')->exists($path));
        $this->assertStringStartsWith('%PDF', $this->isiBerkas($r));
    }

    public function test_changing_the_user_name_produces_a_new_pdf_and_replaces_the_old_file(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        $etagLama = $this->unduh($c)->assertOk()->headers->get('ETag');
        $pathLama = $c->fresh()->pdf_path;

        // updated_at sertifikat TIDAK berubah, hanya tabel users.
        $c->user->update(['name' => 'Andi Pratama']);

        $r = $this->unduh($c)->assertOk();

        $this->assertCount(2, $this->panggilan);
        $this->assertStringContainsString('Andi Pratama', $this->isiBerkas($r));
        $this->assertNotSame($etagLama, $r->headers->get('ETag'), 'validator berubah sehingga browser tidak memakai salinan lama');
        $this->assertNotSame($pathLama, $c->fresh()->pdf_path);
        $this->assertFalse(Storage::disk('local')->exists($pathLama), 'berkas lama dihapus, bukan menumpuk');
        $this->assertCount(1, Storage::disk('local')->files('certificate-pdf'));
    }

    public function test_changing_the_course_title_or_certificate_data_rebuilds(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        $this->unduh($c)->assertOk();

        Course::whereKey($c->course_id)->update(['title' => 'Judul Baru Kursus']);
        $this->unduh($c)->assertOk();
        $this->assertCount(2, $this->panggilan);
        $this->assertStringContainsString('Judul Baru Kursus', end($this->panggilan));

        $this->travel(2)->seconds();
        $c->update(['grade' => 'Sangat Kompeten']);
        $this->unduh($c)->assertOk();
        $this->assertCount(3, $this->panggilan);

        $this->unduh($c)->assertOk();
        $this->assertCount(3, $this->panggilan, 'tanpa perubahan lagi: tetap dari cache');
        $this->assertCount(1, Storage::disk('local')->files('certificate-pdf'));
    }

    public function test_certificate_updated_after_generation_invalidates_even_when_content_is_identical(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        $this->unduh($c)->assertOk();

        // updated_at > pdf_generated_at (aturan dokumen) walau isi yang dirender sama.
        DB::table('certificates')->where('id', $c->id)->update(['updated_at' => now()->addHour()]);

        $this->unduh($c)->assertOk();
        $this->assertCount(2, $this->panggilan);
    }

    // ------------------------------------------------------------------ (e) bukan published -> 404

    public function test_certificates_that_are_not_published_return_404_and_never_leak_a_cached_file(): void
    {
        $this->fakeGenerator();

        foreach (['draft', 'revoked', 'pending', 'unpublished', ''] as $i => $status) {
            $c = $this->makeCertificate([
                'status' => $status,
                'uuid' => sprintf('00000000-0000-4000-8000-%012d', $i),
                'certificate_code' => 'LMS-2026-0010' . $i,
            ], ['email' => "peserta{$i}@contoh.test"]);
            foreach (['certificate.pdf', 'certificate.show'] as $rute) {
                $this->unduh($c, $rute)->assertNotFound();
            }
        }

        $this->assertCount(0, $this->panggilan, 'tidak ada PDF dibuat untuk sertifikat bukan published');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_certificate_revoked_after_caching_stops_being_served(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        $etag = $this->unduh($c)->assertOk()->headers->get('ETag');

        $c->update(['status' => 'revoked']);

        $this->unduh($c)->assertNotFound();
        $this->unduh($c, 'certificate.pdf', ['If-None-Match' => $etag])->assertNotFound();
        $this->assertCount(1, $this->panggilan);
    }

    public function test_pdf_routes_never_accept_the_certificate_number(): void
    {
        // Nomor berurutan tidak boleh menjadi jalan ke PDF (yang memuat nama penuh): hanya UUID.
        $this->fakeGenerator();
        $c = $this->makeCertificate();

        foreach (['certificate.pdf', 'certificate.show'] as $rute) {
            $this->get(route($rute, $c->certificate_code))->assertNotFound();
        }
        $this->assertCount(0, $this->panggilan);
    }

    public function test_unknown_uuid_is_404(): void
    {
        $this->get(route('certificate.pdf', '00000000-0000-4000-8000-000000000000'))->assertNotFound();
    }

    // ------------------------------------------------------------------ serentak (kunci)

    public function test_request_waiting_on_the_lock_serves_the_result_built_by_the_other_request(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        $kunci = Cache::lock('certpdf:' . $c->uuid, 30);
        $this->assertTrue($kunci->get(), 'proses lain sedang membuat PDF');

        Sleep::fake();
        $selesai = false;
        Sleep::whenFakingSleep(function () use ($c, $kunci, &$selesai) {
            if ($selesai) {
                return;
            }
            $selesai = true;
            // Proses lain selesai: berkas tersimpan, kolom terisi, kunci dilepas.
            $path = app(CertificatePdfCache::class)->pathFor($c);
            Storage::disk('local')->put($path, '%PDF-1.4 hasil proses lain');
            DB::table('certificates')->where('id', $c->id)->update(['pdf_path' => $path, 'pdf_generated_at' => now()->addSecond()]);
            $kunci->release();
        });

        $r = $this->unduh($c)->assertOk();

        $this->assertSame('%PDF-1.4 hasil proses lain', $this->isiBerkas($r));
        $this->assertCount(0, $this->panggilan, 'permintaan yang menunggu tidak membuat PDF sendiri');
        Sleep::assertSleptTimes(1);
    }

    public function test_request_does_not_fail_when_the_lock_is_never_released(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        $this->assertTrue(Cache::lock('certpdf:' . $c->uuid, 30)->get());
        Sleep::fake();

        $r = $this->unduh($c);

        $r->assertOk();
        $this->assertStringStartsWith('%PDF', $this->isiBerkas($r));
        $this->assertCount(1, $this->panggilan, 'setelah batas tunggu, tetap melayani (bukan 500)');
    }

    public function test_cache_without_lock_support_does_not_break_downloads(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        // Driver cache tanpa kunci: Cache::lock() melempar BadMethodCallException ("This cache store does not support locking").
        Cache::swap(new class(Cache::getFacadeRoot())
        {
            public function __construct(private $asli) {}

            public function lock(...$args)
            {
                throw new \BadMethodCallException('This cache store does not support locking.');
            }

            public function __call($metode, $args)
            {
                return $this->asli->$metode(...$args);
            }
        });

        $this->unduh($c)->assertOk();
        $this->assertCount(1, $this->panggilan);
    }

    public function test_download_still_works_when_the_migration_has_not_run_yet(): void
    {
        // SOP rilis: kode dipasang dulu, migrasi sesudah uji. Kolom pdf_* belum ada -> UPDATE penunjuk gagal;
        // unduhan tetap harus 200 (tanpa cache, seperti perilaku lama) dan bukan 500.
        $this->fakeGenerator();
        $this->app->bind(CertificatePdfCache::class, fn ($app) => new class($app->make(CertificatePdfGenerator::class)) extends CertificatePdfCache
        {
            protected function remember(Certificate $certificate, string $path, \DateTimeInterface $mulai): void
            {
                throw new \Illuminate\Database\QueryException('mysql', 'update certificates set pdf_path = ?', [], new \PDOException("Unknown column 'pdf_path'", 42));
            }
        });
        $c = $this->makeCertificate();

        $a = $this->unduh($c)->assertOk();
        $this->assertStringStartsWith('%PDF', $this->isiBerkas($a));
        $this->unduh($c)->assertOk();

        $this->assertCount(2, $this->panggilan, 'tanpa penunjuk, setiap permintaan membuat ulang (perilaku sebelum D2)');
        $this->assertCount(1, Storage::disk('local')->files('certificate-pdf'), 'berkas yang sama ditimpa, tidak menumpuk');
    }

    // ------------------------------------------------------------------ URL di QR

    public function test_qr_url_uses_app_url_and_not_the_request_host(): void
    {
        config(['app.url' => 'https://lms.trilogikaedutama.id']);
        $this->app->instance('request', \Illuminate\Http\Request::create('http://alias.contoh.net/certificate/x'));
        $c = $this->makeCertificate();

        $this->assertSame('https://lms.trilogikaedutama.id/certificate/validate/' . $c->uuid, CertificatePdfGenerator::validationUrl($c));
    }

    public function test_qr_url_falls_back_to_the_request_root_when_app_url_is_still_the_default(): void
    {
        config(['app.url' => 'http://localhost']);
        $this->app->instance('request', \Illuminate\Http\Request::create('https://lms.trilogikaedutama.id/certificate/x'));
        $c = $this->makeCertificate();

        $this->assertSame('https://lms.trilogikaedutama.id/certificate/validate/' . $c->uuid, CertificatePdfGenerator::validationUrl($c));
    }

    public function test_fixing_app_url_rebuilds_the_cached_pdf(): void
    {
        $this->fakeGenerator();
        config(['app.url' => 'http://lms.trilogikaedutama.id']);
        $c = $this->makeCertificate();
        $this->unduh($c)->assertOk();
        $this->unduh($c)->assertOk();
        $this->assertCount(1, $this->panggilan);

        config(['app.url' => 'https://lms.trilogikaedutama.id']); // koreksi APP_URL (D1/D11)
        $this->unduh($c)->assertOk();

        $this->assertCount(2, $this->panggilan, 'URL QR berubah -> PDF dibuat ulang');
        $this->assertCount(1, Storage::disk('local')->files('certificate-pdf'));
    }

    // ------------------------------------------------------------------ kegagalan membuat PDF

    public function test_generation_failure_returns_500_without_storing_a_broken_file(): void
    {
        $this->app->bind(CertificatePdfGenerator::class, fn () => new class extends CertificatePdfGenerator
        {
            public function render(Certificate $certificate): string
            {
                throw new \RuntimeException('gagal render');
            }
        });
        $c = $this->makeCertificate();

        $this->unduh($c)->assertStatus(500);

        $this->assertNull($c->fresh()->pdf_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertTrue(Cache::lock('certpdf:' . $c->uuid, 5)->get(), 'kunci dilepas setelah gagal');
    }

    // ------------------------------------------------------------------ gagal-aman: cache hanya optimasi

    public function test_unwritable_cache_folder_still_serves_the_pdf_instead_of_500(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        // Folder cache tidak bisa dibuat/ditulis (kuota, izin, disk penuh): BERKAS biasa menggantikan folder certificate-pdf.
        $penghalang = Storage::disk('local')->path('certificate-pdf');
        file_put_contents($penghalang, 'bukan folder');
        Log::spy();

        $r = $this->unduh($c)->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', $this->isiBerkas($r));
        $this->assertStringContainsString('private', (string) $r->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=3600', (string) $r->headers->get('Cache-Control'));
        $this->assertNotEmpty($r->headers->get('ETag'));
        $this->assertStringContainsString('certificate-' . self::KODE . '.pdf', (string) $r->headers->get('Content-Disposition'));
        $this->assertNull($c->fresh()->pdf_path, 'tidak ada penunjuk ke berkas yang tidak pernah ada');
        Log::shouldHaveReceived('warning')->withArgs(fn ($pesan) => $pesan === 'certificate.pdf.store_failed')->once();
        Log::shouldNotHaveReceived('error');

        // Setelah folder dipulihkan, unduhan berikutnya kembali disimpan dan disajikan dari cache.
        unlink($penghalang);
        $this->unduh($c)->assertOk();
        $this->assertNotNull($c->fresh()->pdf_path);
        $this->unduh($c)->assertOk();
        $this->assertCount(2, $this->panggilan, 'dibuat dua kali (gagal simpan, lalu berhasil), ketiga dari cache');
    }

    public function test_write_returning_false_still_serves_the_pdf_and_leaves_no_pointer(): void
    {
        $this->fakeGenerator();
        $this->diskPencatat('false');
        $c = $this->makeCertificate();

        $r = $this->unduh($c)->assertOk();

        $this->assertStringStartsWith('%PDF', $this->isiBerkas($r));
        $this->assertNull($c->fresh()->pdf_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_pdf_that_cannot_be_rendered_is_still_a_500(): void
    {
        // Gagal MENYIMPAN dimaafkan; gagal MEMBUAT PDF tetap 500 (tidak ada yang bisa disajikan).
        $this->app->bind(CertificatePdfGenerator::class, fn () => new class extends CertificatePdfGenerator
        {
            public function render(Certificate $certificate): string
            {
                return '<html>bukan pdf</html>';
            }
        });
        $c = $this->makeCertificate();

        $this->unduh($c)->assertStatus(500);

        $this->assertNull($c->fresh()->pdf_path);
        $this->assertSame([], Storage::disk('local')->allFiles(), 'keluaran yang bukan PDF tidak pernah disimpan');
    }

    public function test_lock_error_does_not_wait_and_logs_once(): void
    {
        // Kunci ERROR (mis. tabel cache_locks hilang) berbeda dari kunci DIPEGANG orang lain: menunggu 100 x 150 ms
        // (±16 detik) dan 101 baris log tidak akan menolong. Layani langsung tanpa kunci.
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        Sleep::fake();
        Log::spy();
        $this->swapLock(fn () => throw new \RuntimeException('tabel cache_locks tidak ada'));

        $r = $this->unduh($c)->assertOk();

        $this->assertStringStartsWith('%PDF', $this->isiBerkas($r));
        $this->assertCount(1, $this->panggilan);
        Sleep::assertNeverSlept();
        Log::shouldHaveReceived('warning')->withArgs(fn ($pesan) => $pesan === 'certificate.pdf.lock_unavailable')->once();
        $this->assertNotNull($c->fresh()->pdf_path, 'tetap disimpan ke cache');
    }

    public function test_lock_that_is_merely_held_is_still_waited_for(): void
    {
        // Pembeda dari kunci error: kunci dipegang (get() = false) memang ditunggu sampai batas, lalu dilayani sendiri.
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        Sleep::fake();
        $this->swapLock(fn () => false);

        $this->unduh($c)->assertOk();

        Sleep::assertSleptTimes(100);
        $this->assertCount(1, $this->panggilan);
    }

    public function test_a_pdf_finished_by_another_request_just_before_the_lock_is_acquired_is_served_not_rebuilt(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        $this->swapLock(function () use ($c) {
            // Permintaan lain menyelesaikan PDF persis di antara pemeriksaan jalur cepat dan perolehan kunci.
            $path = app(CertificatePdfCache::class)->pathFor($c);
            Storage::disk('local')->put($path, '%PDF-1.4 hasil proses lain');
            DB::table('certificates')->where('id', $c->id)->update(['pdf_path' => $path, 'pdf_generated_at' => now()->addSecond()]);

            return true;
        });

        $r = $this->unduh($c)->assertOk();

        $this->assertSame('%PDF-1.4 hasil proses lain', $this->isiBerkas($r));
        $this->assertCount(0, $this->panggilan, 'pemeriksaan ulang di dalam kunci: tidak membuat PDF kedua');
    }

    public function test_lock_held_while_building_expires_by_itself_if_the_holder_dies(): void
    {
        // Kunci tanpa TTL (0) pada store array tidak pernah kedaluwarsa; pemegang yang mati menahan sertifikat selamanya.
        $this->fakeGenerator(function (Certificate $c) {
            $sama = Cache::lock('certpdf:' . $c->uuid, 30);
            $this->assertFalse($sama->get(), 'kunci dipegang selama PDF dibuat');

            $this->travel(31)->seconds();

            $this->assertTrue($sama->get(), 'kunci kedaluwarsa sendiri sesudah 30 detik');
            $sama->release();
        });
        $c = $this->makeCertificate();

        $this->unduh($c)->assertOk();
    }

    public function test_certificate_changed_while_the_pdf_is_being_built_makes_the_cache_stale(): void
    {
        // pdf_generated_at dicatat SEBELUM render. Kalau dicatat sesudahnya, perubahan sertifikat selama render
        // (updated_at lebih baru dari awal render) tidak terdeteksi dan PDF lama disajikan.
        $this->fakeGenerator(function (Certificate $c) {
            $this->travel(5)->seconds();
            DB::table('certificates')->where('id', $c->id)->update(['updated_at' => now()]);
        });
        $c = $this->makeCertificate();

        $this->unduh($c)->assertOk();
        $this->unduh($c)->assertOk();

        $this->assertCount(2, $this->panggilan, 'diubah selama render -> unduhan berikutnya membuat ulang');
    }

    public function test_pdf_is_written_to_a_temp_file_and_moved_never_written_directly_to_its_final_name(): void
    {
        $this->fakeGenerator();
        $disk = $this->diskPencatat();
        $c = $this->makeCertificate();

        $this->unduh($c)->assertOk();

        $akhir = $c->fresh()->pdf_path;
        $this->assertNotEmpty($disk->puts);
        $this->assertNotContains($akhir, $disk->puts, 'pembaca tidak boleh melihat PDF setengah jadi pada nama akhir');
        $this->assertMatchesRegularExpression('~^certificate-pdf/\.tmp-~', $disk->puts[0]);
        $this->assertSame([$akhir], Storage::disk('local')->allFiles(), 'berkas sementara tidak tertinggal');
    }

    public function test_cache_file_name_is_a_keyed_hash_and_not_derivable_from_the_uuid(): void
    {
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        $this->unduh($c)->assertOk();

        $path = $c->fresh()->pdf_path;
        $nama = substr($path, strlen('certificate-pdf/'), 32);

        $this->assertNotSame(str_replace('-', '', $c->uuid), $nama, 'bukan UUID tanpa strip');
        $this->assertNotSame(md5($c->uuid), $nama);
        $this->assertNotSame(hash('sha256', $c->uuid), $nama . substr(hash('sha256', $c->uuid), 32));
        $this->assertSame(substr(hash_hmac('sha256', $c->uuid, config('app.key')), 0, 32), $nama, 'HMAC berkunci APP_KEY');

        // Tanpa APP_KEY nama tidak bisa dihitung ulang: kunci lain -> nama lain.
        $asli = app(CertificatePdfCache::class)->pathFor($c);
        config(['app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        $this->assertNotSame($asli, app(CertificatePdfCache::class)->pathFor($c));
    }

    // ------------------------------------------------------------------ sidik jari: locale, templat, versi

    public function test_changing_the_app_locale_rebuilds_the_cached_pdf(): void
    {
        // Nama bulan pada tanggal terbit mengikuti locale (October/Oktober). Tanpa locale di sidik jari, sertifikat
        // yang sama tampil berbeda tergantung kapan pertama kali diunduh (mis. setelah APP_LOCALE=id dipasang).
        $this->fakeGenerator();
        $c = $this->makeCertificate();
        $semula = app()->getLocale();

        try {
            app()->setLocale('en');
            $etagEn = $this->unduh($c)->assertOk()->headers->get('ETag');
            $this->unduh($c)->assertOk();
            $this->assertCount(1, $this->panggilan);

            app()->setLocale('id');
            $r = $this->unduh($c)->assertOk();

            $this->assertCount(2, $this->panggilan, 'locale berubah -> PDF dibuat ulang');
            $this->assertNotSame($etagEn, $r->headers->get('ETag'), 'validator HTTP ikut berubah');
            $this->assertCount(1, Storage::disk('local')->files('certificate-pdf'), 'berkas lama diganti, tidak menumpuk');
        } finally {
            app()->setLocale($semula);
        }
    }

    /** CertificatePdfCache yang daftar berkas templat/gambarnya diganti (dan versi templatnya, bila diberikan). */
    private function bindCache(array $berkas, int $versi = 1): void
    {
        $this->app->bind(CertificatePdfCache::class, function ($app) use ($berkas, $versi) {
            $kelas = $versi === 2
                ? new class($app->make(CertificatePdfGenerator::class), $berkas) extends CertificatePdfCache
                {
                    public const TEMPLATE_VERSION = 2;

                    public function __construct(CertificatePdfGenerator $g, private array $berkas)
                    {
                        parent::__construct($g);
                    }

                    protected function assetFiles(): array
                    {
                        return $this->berkas;
                    }
                }
                : new class($app->make(CertificatePdfGenerator::class), $berkas) extends CertificatePdfCache
                {
                    public function __construct(CertificatePdfGenerator $g, private array $berkas)
                    {
                        parent::__construct($g);
                    }

                    protected function assetFiles(): array
                    {
                        return $this->berkas;
                    }
                };

            return $kelas;
        });
    }

    public function test_changing_a_template_or_image_file_rebuilds_the_cached_pdf(): void
    {
        $this->fakeGenerator();
        Storage::disk('local')->put('uji/gambar-latar.png', 'versi 1');
        $this->bindCache([Storage::disk('local')->path('uji/gambar-latar.png')]);
        $c = $this->makeCertificate();

        $this->unduh($c)->assertOk();
        $this->unduh($c)->assertOk();
        $this->assertCount(1, $this->panggilan);

        Storage::disk('local')->put('uji/gambar-latar.png', 'versi 2 (gambar latar diganti)');
        $this->unduh($c)->assertOk();

        $this->assertCount(2, $this->panggilan, 'isi berkas templat/gambar berubah -> cache basi');
        $this->assertCount(1, Storage::disk('local')->files('certificate-pdf'));
    }

    public function test_a_missing_template_file_is_part_of_the_fingerprint_too(): void
    {
        $this->fakeGenerator();
        Storage::disk('local')->put('uji/ttd.png', 'ada');
        $this->bindCache([Storage::disk('local')->path('uji/ttd.png')]);
        $c = $this->makeCertificate();
        $this->unduh($c)->assertOk();

        Storage::disk('local')->delete('uji/ttd.png');
        $this->unduh($c)->assertOk();

        $this->assertCount(2, $this->panggilan);
    }

    public function test_bumping_the_template_version_rebuilds_the_cached_pdf(): void
    {
        $this->fakeGenerator();
        $this->bindCache([], 1);
        $c = $this->makeCertificate();
        $this->unduh($c)->assertOk();
        $this->unduh($c)->assertOk();
        $this->assertCount(1, $this->panggilan);

        $this->bindCache([], 2); // rilis berikutnya menaikkan TEMPLATE_VERSION
        $this->unduh($c)->assertOk();

        $this->assertCount(2, $this->panggilan, 'versi templat berubah -> cache basi');
    }

    // ------------------------------------------------------------------ (d) PDF sungguhan + QR

    /** PDF sungguhan (Html2Pdf) untuk sertifikat; APP_URL sengaja BUKAN host permintaan tes (http://localhost). */
    private function pdfSungguhan(): array
    {
        config(['app.url' => 'https://lms.contoh-verifikasi.test']);
        $c = $this->makeCertificate();

        return [$c, $this->isiBerkas($this->unduh($c)->assertOk())];
    }

    /** Gabungan data semua chunk IDAT sebuah PNG (TCPDF menanamkannya apa adanya ke objek gambar PDF). */
    private function idat(string $png): string
    {
        $idat = '';
        for ($o = 8; $o < strlen($png);) {
            $panjang = unpack('N', substr($png, $o, 4))[1];
            if (substr($png, $o + 4, 4) === 'IDAT') {
                $idat .= substr($png, $o + 8, $panjang);
            }
            $o += 12 + $panjang;
        }

        return $idat;
    }

    /** Teks isi halaman: semua aliran FlateDecode di PDF dibuka dan digabung. */
    private function isiHalaman(string $pdf): string
    {
        $isi = '';
        preg_match_all('~stream\r?\n(.*?)\r?\nendstream~s', $pdf, $m);
        foreach ($m[1] as $aliran) {
            $buka = @gzuncompress($aliran);
            if ($buka !== false) {
                $isi .= $buka . "\n";
            }
        }

        return $isi;
    }

    public function test_real_pdf_starts_with_pdf_header_and_embeds_the_qr_image(): void
    {
        [$c, $pdf] = $this->pdfSungguhan();

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(20_000, strlen($pdf));

        // Gambar QR: PNG GD persegi dengan sisi = (modul + zona tenang) x skala. Cari objek /Image dengan ukuran itu.
        $qr = QrPng::make(CertificatePdfGenerator::validationUrl($c));
        $this->assertSame(1, preg_match_all('~/Subtype\s*/Image\s*/Width\s+' . $qr['size'] . '\s*/Height\s+' . $qr['size'] . '~', $pdf), 'tepat satu gambar QR (' . $qr['size'] . 'px) di PDF');
    }

    public function test_real_pdf_qr_encodes_the_validation_url_built_from_app_url(): void
    {
        // Fungsi validationUrl() sendiri diuji terpisah; di sini yang dibuktikan adalah apa yang BENAR-BENAR tertanam
        // di PDF: QR menyandikan URL verifikasi berbasis APP_URL (bukan host permintaan, bukan URL PDF).
        [$c, $pdf] = $this->pdfSungguhan();

        $url = CertificatePdfGenerator::validationUrl($c);
        $this->assertSame('https://lms.contoh-verifikasi.test/certificate/validate/' . $c->uuid, $url);
        $this->assertNotSame('https://lms.contoh-verifikasi.test', request()->root(), 'APP_URL berbeda dari host permintaan tes');

        $this->assertTrue(str_contains($pdf, $this->idat(QrPng::make($url)['png'])), 'QR di PDF = URL verifikasi berbasis APP_URL');

        foreach ([
            'URL PDF' => route('certificate.pdf', $c->uuid),
            'URL verifikasi berbasis host permintaan' => route('certificate.validate', $c->uuid),
        ] as $nama => $salah) {
            $this->assertFalse(str_contains($pdf, $this->idat(QrPng::make($salah)['png'])), "QR di PDF bukan $nama");
        }
    }

    public function test_real_pdf_shows_the_qr_at_90px_square(): void
    {
        [, $pdf] = $this->pdfSungguhan();

        // 90 px = 67,5 pt. Gambar QR digambar persegi pada ukuran itu (QR yang terlalu kecil tidak terpindai).
        $this->assertSame(1, preg_match_all('~q 67\.5\d* 0 0 67\.5\d* [\d.]+ [\d.]+ cm /I\d+ Do Q~', $this->isiHalaman($pdf)), 'tepat satu gambar 67,5 x 67,5 pt');
    }

    public function test_real_pdf_text_has_the_holder_course_code_and_date_on_a_landscape_a4_page(): void
    {
        [$c, $pdf] = $this->pdfSungguhan();
        $isi = $this->isiHalaman($pdf);

        $this->assertStringContainsString('(' . self::NAMA . ')', $isi, 'nama peserta tercetak');
        $this->assertStringContainsString('(' . self::JUDUL . ')', $isi, 'judul kursus tercetak');
        $this->assertStringContainsString('(' . self::KODE . ')', $isi, 'nomor sertifikat tercetak');
        $this->assertStringContainsString('(Yogyakarta, ' . $c->issued_at->translatedFormat('d F Y') . ')', $isi, 'tanggal terbit tercetak');
        $this->assertSame(1, preg_match('~/MediaBox\s*\[0\.0+ 0\.0+ 841\.8\d+ 595\.2\d+\]~', $pdf), 'A4 lanskap (841,89 x 595,28 pt)');
        $this->assertSame(1, preg_match_all('~/Type\s*/Page[^s]~', $pdf), 'satu halaman');
    }

    public function test_real_pdf_second_download_is_served_from_cache_byte_for_byte(): void
    {
        $c = $this->makeCertificate();

        $a = $this->isiBerkas($this->unduh($c)->assertOk());
        $b = $this->isiBerkas($this->unduh($c)->assertOk());

        $this->assertSame($a, $b, 'unduhan kedua = berkas cache yang sama (tidak dibuat ulang)');
    }

    public function test_pdf_generation_does_not_touch_execution_time_limit(): void
    {
        $sumber = file_get_contents(app_path('Http/Controllers/CertificatePdfController.php'))
            . file_get_contents(app_path('Services/CertificatePdfGenerator.php'))
            . file_get_contents(app_path('Services/CertificatePdfCache.php'));

        $this->assertStringNotContainsString('max_execution_time', $sumber);
        $this->assertStringNotContainsString('set_time_limit', $sumber);
    }

    // ------------------------------------------------------------------ halaman web (bukan PDF) tanpa imagick

    public function test_certificate_view_renders_the_web_qr_as_svg_without_imagick(): void
    {
        $c = $this->makeCertificate()->load(['user', 'course']);

        $html = view('livewire.certificate.show', ['certificate' => $c, 'isValid' => true, 'isPdf' => false])->render();

        $this->assertStringContainsString('<svg', $html);
        $this->assertStringNotContainsString('data:image/png', $html);
    }
}
