<?php

namespace Tests\Feature\Certificates;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\User;
use App\Services\CertificatePdfCache;
use App\Services\CertificatePdfGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

    /** Ganti pembuat PDF dengan versi palsu yang mencatat setiap pemanggilan; isinya memuat nama pengguna saat dibuat. */
    private function fakeGenerator(): void
    {
        $this->panggilan = [];
        $this->app->bind(CertificatePdfGenerator::class, function () {
            return new class($this->panggilan) extends CertificatePdfGenerator
            {
                public function __construct(private array &$log) {}

                public function render(Certificate $certificate): string
                {
                    $certificate->loadMissing(['user', 'course']);
                    $this->log[] = $certificate->user->name . '|' . $certificate->course->title;

                    return '%PDF-1.4 palsu ' . $certificate->user->name . ' ' . count($this->log) . "\n%%EOF";
                }
            };
        });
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

    // ------------------------------------------------------------------ (d) PDF sungguhan + QR

    public function test_real_pdf_starts_with_pdf_header_and_embeds_the_qr_image(): void
    {
        $c = $this->makeCertificate();

        $r = $this->unduh($c)->assertOk();
        $pdf = $this->isiBerkas($r);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(20_000, strlen($pdf));

        // Gambar QR: PNG GD persegi dengan sisi = (modul + zona tenang) x skala. Cari objek /Image dengan ukuran itu.
        $qr = \App\Support\QrPng::make(CertificatePdfGenerator::validationUrl($c));
        $this->assertSame(1, preg_match_all('~/Subtype\s*/Image\s*/Width\s+' . $qr['size'] . '\s*/Height\s+' . $qr['size'] . '~', $pdf), 'tepat satu gambar QR (' . $qr['size'] . 'px) di PDF');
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
