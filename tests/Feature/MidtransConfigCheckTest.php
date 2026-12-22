<?php

namespace Tests\Feature;

use App\Services\MidtransConfigCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\ConfiguresMidtransForTests;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * D11: pemeriksa konfigurasi Midtrans (MidtransConfigCheck), perintah `midtrans:check`, dan banner admin.
 * Kunci pada tes ini ACAK dan unik per tes: nilainya tidak boleh muncul di keluaran perintah maupun halaman admin.
 */
class MidtransConfigCheckTest extends TestCase
{
    use BuildsLmsFixtures;
    use ConfiguresMidtransForTests;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->setUpMidtransKeys();
    }

    // ------------------------------------------------------------------ Helper

    protected function codes(?string $level = null): array
    {
        $report = app(MidtransConfigCheck::class)->run();
        $issues = match ($level) {
            'error' => $report->errors(),
            'warning' => $report->warnings(),
            default => $report->issues,
        };

        return array_column($issues, 'code');
    }

    // ------------------------------------------------------------------ Pemeriksa: yang benar lolos

    public function test_correct_sandbox_configuration_passes(): void
    {
        $report = app(MidtransConfigCheck::class)->run();

        $this->assertFalse($report->hasErrors());
        $this->assertFalse($report->blocksCheckout());
        $this->assertSame([], $report->issues);
        $this->assertTrue($report->serverKeyFilled);
        $this->assertTrue($report->clientKeyFilled);
        $this->assertSame('sandbox', $report->serverKeyKind);
        $this->assertSame('sandbox', $report->clientKeyKind);
        $this->assertSame('sandbox', $report->mode);
    }

    public function test_correct_production_configuration_passes(): void
    {
        $this->validProduction();

        $report = app(MidtransConfigCheck::class)->run();

        $this->assertFalse($report->hasErrors());
        $this->assertSame([], $report->issues);
        $this->assertSame('production', $report->serverKeyKind);
        $this->assertSame('production', $report->mode);
    }

    // ------------------------------------------------------------------ Pemeriksa: yang salah terdeteksi

    public function test_sandbox_server_key_with_production_mode_is_detected(): void
    {
        $this->midtrans(['production' => true]);

        $report = app(MidtransConfigCheck::class)->run();

        $this->assertContains('server_key_beda_mode', $this->codes('error'));
        $this->assertContains('client_key_beda_mode', $this->codes('error'));
        $this->assertTrue($report->blocksCheckout());
        $this->assertSame('production', $report->mode);
        $this->assertSame('sandbox', $report->serverKeyKind);
    }

    public function test_production_server_key_with_sandbox_mode_is_detected(): void
    {
        $this->midtrans(['server' => 'Mid-server-'.strtoupper(bin2hex(random_bytes(10))), 'client' => 'Mid-client-'.strtoupper(bin2hex(random_bytes(10))), 'production' => false]);

        $report = app(MidtransConfigCheck::class)->run();

        $this->assertContains('server_key_beda_mode', $this->codes('error'));
        $this->assertTrue($report->blocksCheckout());
    }

    public function test_empty_client_key_is_detected(): void
    {
        foreach ([null, '', '   '] as $kosong) {
            $this->midtrans(['client' => $kosong]);
            $report = app(MidtransConfigCheck::class)->run();

            $this->assertFalse($report->clientKeyFilled, 'client key kosong (atau hanya spasi) harus terdeteksi');
            $this->assertTrue($report->blocksCheckout());
        }

        $this->midtrans(['client' => null]);
        $this->assertContains('client_key_kosong', $this->codes('error'));
    }

    public function test_empty_server_key_is_detected(): void
    {
        $this->midtrans(['server' => null]);

        $report = app(MidtransConfigCheck::class)->run();

        $this->assertFalse($report->serverKeyFilled);
        $this->assertContains('server_key_kosong', $this->codes('error'));
        $this->assertTrue($report->blocksCheckout());
    }

    public function test_keys_from_different_environments_are_detected(): void
    {
        // Server key sandbox (cocok dengan mode sandbox) + client key production: popup Snap akan gagal.
        $this->midtrans(['client' => 'Mid-client-'.strtoupper(bin2hex(random_bytes(10))), 'production' => false]);

        $this->assertContains('kunci_beda_jenis', $this->codes('error'));
        $this->assertContains('client_key_beda_mode', $this->codes('error'));
        $this->assertTrue(app(MidtransConfigCheck::class)->run()->blocksCheckout(), 'kunci beda lingkungan PASTI gagal di gateway');
    }

    public function test_mixed_key_kinds_are_listed_among_the_blocking_codes(): void
    {
        // Server key production + client key sandbox pada mode production: `kunci_beda_jenis` menyala bersama
        // `client_key_beda_mode`. Kode pertama tidak pernah menyala sendirian (selalu salah satu kunci juga beda mode),
        // jadi sifat "memblokir"-nya hanya teramati lewat daftar kode pemblokir.
        $this->midtrans([
            'server' => 'Mid-server-'.strtoupper(bin2hex(random_bytes(10))),
            'client' => 'SB-Mid-client-'.strtoupper(bin2hex(random_bytes(10))),
            'production' => true,
        ]);

        $report = app(MidtransConfigCheck::class)->run();

        $this->assertContains('kunci_beda_jenis', $report->blockingCodes());
        $this->assertContains('client_key_beda_mode', $report->blockingCodes());
        $this->assertNotContains('server_key_beda_mode', $report->blockingCodes());
        $this->assertTrue($report->blocksCheckout());
    }

    public function test_whitespace_inside_a_key_is_detected(): void
    {
        $this->midtrans(['server' => $this->serverKey."\n", 'client' => ' '.$this->clientKey]);

        $this->assertContains('server_key_berspasi', $this->codes('error'));
        $this->assertContains('client_key_berspasi', $this->codes('error'));
        $this->assertTrue(app(MidtransConfigCheck::class)->run()->blocksCheckout(), 'kunci berspasi ditolak gateway (401)');
    }

    public function test_whitespace_in_only_one_key_blocks_checkout_with_just_that_code(): void
    {
        $this->midtrans(['server' => $this->serverKey.' ']);

        $report = app(MidtransConfigCheck::class)->run();

        $this->assertSame(['server_key_berspasi'], $report->blockingCodes());
        $this->assertTrue($report->blocksCheckout());
    }

    #[DataProvider('nonBooleanModes')]
    public function test_non_boolean_is_production_is_an_error_that_blocks_checkout(mixed $nilai): void
    {
        $this->midtrans(['production' => $nilai]);

        $report = app(MidtransConfigCheck::class)->run();

        $this->assertContains('is_production_bukan_boolean', $this->codes('error'));
        $this->assertTrue($report->blocksCheckout());
        $this->assertNull($report->mode);
    }

    public static function nonBooleanModes(): array
    {
        return [
            'yes' => ['yes'], 'no (truthy di PHP!)' => ['no'], 'off' => ['off'], 'teks production' => ['production'],
            'array' => [['true']],
        ];
    }

    /** @return array<string, array{0: mixed}> */
    public static function emptyModes(): array
    {
        return ['kosong (baris "MIDTRANS_IS_PRODUCTION=")' => [''], 'null (tertulis "null")' => [null]];
    }

    #[DataProvider('emptyModes')]
    public function test_empty_or_null_is_production_is_read_as_sandbox_with_a_warning_and_does_not_block_checkout(mixed $nilai): void
    {
        // PHP membaca '' dan null sebagai falsy: SDK dan view memakai sandbox. Sebelum D11 konfigurasi sandbox/staging
        // seperti ini berjalan normal, jadi tidak boleh tiba-tiba ditolak (F4 peninjau).
        $this->midtrans(['production' => $nilai]);

        $report = app(MidtransConfigCheck::class)->run();

        $this->assertSame('sandbox', $report->mode);
        $this->assertFalse($report->hasErrors());
        $this->assertFalse($report->blocksCheckout());
        $this->assertSame(['is_production_kosong'], $this->codes('warning'));
        $this->assertSame([], $this->codes('error'));
        $this->assertFalse((bool) $nilai, 'jaminan tafsir PHP yang menjadi dasar peringatan ini (bukan galat)');
    }

    public function test_empty_is_production_with_production_keys_is_still_blocked_by_the_mode_mismatch(): void
    {
        // Kunci production + nilai kosong = SDK memakai host sandbox dengan kunci production: pasti gagal.
        $this->midtrans([
            'server' => 'Mid-server-'.strtoupper(bin2hex(random_bytes(10))),
            'client' => 'Mid-client-'.strtoupper(bin2hex(random_bytes(10))),
            'production' => '',
        ]);

        $report = app(MidtransConfigCheck::class)->run();

        $this->assertContains('server_key_beda_mode', $report->blockingCodes());
        $this->assertTrue($report->blocksCheckout());
    }

    public function test_command_exits_zero_with_a_warning_for_empty_is_production_and_does_not_mention_no_or_off(): void
    {
        $this->midtrans(['production' => '']);

        $exit = Artisan::call('midtrans:check');
        $output = Artisan::output();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('is_production_kosong', $output);
        $this->assertStringContainsString('mode sandbox', $output);
        $this->assertStringNotContainsString('"no"', $output, 'pesan "no/off dibaca production" salah untuk nilai kosong');
        $this->assertStringNotContainsString('TIDAK VALID', $output);
    }

    public function test_text_non_boolean_message_does_not_claim_the_value_is_empty(): void
    {
        $this->midtrans(['production' => 'no']);

        $message = app(MidtransConfigCheck::class)->run()->errors()[0]['message'];

        $this->assertStringContainsString('berupa teks', $message);
        $this->assertStringNotContainsString('kosong', $message);
    }

    public function test_numeric_one_and_zero_are_accepted_with_a_warning_only(): void
    {
        $this->midtrans(['production' => '0']);
        $report = app(MidtransConfigCheck::class)->run();
        $this->assertSame('sandbox', $report->mode);
        $this->assertFalse($report->hasErrors());
        $this->assertFalse($report->blocksCheckout(), '"0" berperilaku sama dengan false: tidak boleh memblokir checkout');
        $this->assertContains('is_production_angka', $this->codes('warning'));

        $this->midtrans(['server' => 'Mid-server-'.strtoupper(bin2hex(random_bytes(10))), 'client' => 'Mid-client-'.strtoupper(bin2hex(random_bytes(10))), 'production' => '1']);
        $report = app(MidtransConfigCheck::class)->run();
        $this->assertSame('production', $report->mode);
        $this->assertFalse($report->hasErrors());
        $this->assertFalse($report->blocksCheckout(), '"1" berperilaku sama dengan true: tidak boleh memblokir checkout');
        $this->assertContains('is_production_angka', $this->codes('warning'));
    }

    public function test_unrecognized_key_format_is_only_a_warning(): void
    {
        $this->midtrans(['server' => 'VT-server-'.bin2hex(random_bytes(8)), 'client' => 'VT-client-'.bin2hex(random_bytes(8))]);

        $report = app(MidtransConfigCheck::class)->run();

        $this->assertFalse($report->hasErrors());
        $this->assertFalse($report->blocksCheckout());
        $this->assertContains('server_key_tidak_dikenali', $this->codes('warning'));
        $this->assertSame('tidak dikenali', $report->serverKeyKind);
    }

    public function test_app_url_not_https_is_an_error_only_in_production_mode_and_never_blocks_checkout(): void
    {
        // Production + http: galat (dilaporkan, kode keluar != 0, banner), tetapi tidak memblokir checkout karena
        // APP_URL tidak dipakai untuk membuat token.
        $this->validProduction();
        config(['app.url' => 'http://lms.contoh.test']);
        $report = app(MidtransConfigCheck::class)->run();
        $this->assertContains('app_url_bukan_https', $this->codes('error'));
        $this->assertTrue($report->hasErrors());
        $this->assertFalse($report->blocksCheckout());

        // Sandbox + http: hanya peringatan.
        $this->midtrans(['url' => 'http://localhost']);
        $report = app(MidtransConfigCheck::class)->run();
        $this->assertContains('app_url_bukan_https', $this->codes('warning'));
        $this->assertFalse($report->hasErrors());
    }

    public function test_sandbox_in_production_environment_is_a_warning(): void
    {
        $this->midtrans(['env' => 'production']);

        $report = app(MidtransConfigCheck::class)->run();

        $this->assertContains('sandbox_di_produksi', $this->codes('warning'));
        $this->assertFalse($report->hasErrors());
        $this->assertFalse($report->blocksCheckout(), 'server staging berAPP_ENV=production yang memakai sandbox adalah konfigurasi sah');
    }

    public function test_checker_reads_config_and_never_env(): void
    {
        // Setelah `php artisan config:cache`, env() di luar config/ mengembalikan null: pemeriksa yang membacanya
        // akan melaporkan "kosong" padahal kunci terisi. Pastikan tidak ada pemanggilan env() di kode pemeriksa.
        foreach (['app/Services/MidtransConfigCheck.php', 'app/Services/MidtransConfigReport.php', 'app/Console/Commands/MidtransCheck.php'] as $file) {
            $tokens = token_get_all(file_get_contents(base_path($file)));
            foreach ($tokens as $i => $token) {
                if (is_array($token) && $token[0] === T_STRING && in_array(strtolower($token[1]), ['env', 'getenv'], true)) {
                    $next = $tokens[$i + 1] ?? null;
                    $this->assertNotSame('(', $next, "{$file} memanggil {$token[1]}()");
                }
            }
        }
        $this->addToAssertionCount(1);
    }

    // ------------------------------------------------------------------ Perintah midtrans:check

    public function test_command_passes_with_exit_code_zero_on_correct_configuration(): void
    {
        $exit = Artisan::call('midtrans:check');
        $output = Artisan::output();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('terisi (jenis sandbox)', $output);
        $this->assertStringContainsString('konfigurasi valid', $output);
        $this->assertStringContainsString(route('midtrans.callback'), $output, 'URL notifikasi yang harus terpasang di dasbor ditampilkan');
    }

    public function test_command_fails_with_non_zero_exit_code_on_wrong_configuration(): void
    {
        $this->midtrans(['production' => true]);

        $exit = Artisan::call('midtrans:check');
        $output = Artisan::output();

        $this->assertNotSame(0, $exit);
        $this->assertStringContainsString('GALAT', $output);
        $this->assertStringContainsString('mode production', $output);
        $this->assertStringContainsString('TIDAK VALID', $output);
        $this->assertStringContainsString('DITOLAK', $output);
    }

    public function test_command_reports_empty_client_key_and_exits_non_zero(): void
    {
        $this->midtrans(['client' => '']);

        $exit = Artisan::call('midtrans:check');
        $output = Artisan::output();

        $this->assertNotSame(0, $exit);
        $this->assertStringContainsString('Client key', $output);
        $this->assertStringContainsString('KOSONG', $output);
        $this->assertStringContainsString('MIDTRANS_CLIENT_KEY kosong', $output);
    }

    public function test_command_exits_non_zero_for_app_url_error_in_production_even_though_checkout_is_not_blocked(): void
    {
        $this->validProduction();
        config(['app.url' => 'http://lms.contoh.test']);

        $exit = Artisan::call('midtrans:check');
        $output = Artisan::output();

        $this->assertNotSame(0, $exit);
        $this->assertStringContainsString('app_url_bukan_https', $output);
        $this->assertStringNotContainsString('DITOLAK', $output);
    }

    public function test_command_exits_zero_with_only_warnings(): void
    {
        $this->midtrans(['url' => 'http://localhost']);

        $exit = Artisan::call('midtrans:check');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('PERINGATAN', Artisan::output());
    }

    #[DataProvider('commandScenarios')]
    public function test_command_output_never_contains_any_part_of_the_keys(string $skenario): void
    {
        $server = 'SB-Mid-server-'.strtoupper(bin2hex(random_bytes(16)));
        $client = 'SB-Mid-client-'.strtoupper(bin2hex(random_bytes(16)));
        $production = $skenario === 'mode_salah' ? true : false;
        if ($skenario === 'production_benar') {
            $server = 'Mid-server-'.strtoupper(bin2hex(random_bytes(16)));
            $client = 'Mid-client-'.strtoupper(bin2hex(random_bytes(16)));
            $production = true;
        }
        if ($skenario === 'berspasi') {
            $server .= ' ';
        }
        $this->midtrans(['server' => $server, 'client' => $client, 'production' => $production]);

        Artisan::call('midtrans:check');
        $output = Artisan::output();

        $this->assertNotSame('', $output);
        $this->assertNoKeyFragment($output, trim($server), 'keluaran perintah');
        $this->assertNoKeyFragment($output, trim($client), 'keluaran perintah');
        // Kata "SB-"/"Mid-" sebagai teks kunci pun tidak ditulis: jenis hanya sebagai kata sandbox/production.
        $this->assertStringNotContainsString('SB-', $output);
        $this->assertStringNotContainsString('Mid-', $output);
    }

    public static function commandScenarios(): array
    {
        return ['benar sandbox' => ['sandbox_benar'], 'benar production' => ['production_benar'], 'mode salah' => ['mode_salah'], 'berspasi' => ['berspasi']];
    }

    public function test_command_never_prints_a_misplaced_key_typed_into_is_production(): void
    {
        $salahTempat = 'Mid-server-'.strtoupper(bin2hex(random_bytes(16)));
        $this->midtrans(['production' => $salahTempat]);

        $exit = Artisan::call('midtrans:check');
        $output = Artisan::output();

        $this->assertNotSame(0, $exit);
        $this->assertNoKeyFragment($output, $salahTempat, 'keluaran perintah');
        $this->assertNoKeyFragment(app(MidtransConfigCheck::class)->run()->errors()[0]['message'], $salahTempat, 'pesan galat');
    }


    // ------------------------------------------------------------------ Banner admin

    public function test_admin_sees_the_banner_when_configuration_has_errors(): void
    {
        $this->midtrans(['client' => '', 'production' => true]);
        $admin = $this->makeUser('admin');

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

        $response->assertSee('data-midtrans-config-alert', false)
            ->assertSee('Konfigurasi pembayaran Midtrans bermasalah')
            ->assertSee('MIDTRANS_CLIENT_KEY kosong');
        // Potongan 12 karakter, bukan 4: 4 karakter heksa acak bisa kebetulan sama dengan data heksa di HTML satu halaman
        // penuh (±0,1% per jalan, tes gagal acak). Pemeriksaan 4 karakter dilakukan pada TEKS banner saja (di bawah).
        $this->assertNoLongKeyFragment($response->getContent(), $this->serverKey, 'halaman admin');
        $this->assertNoLongKeyFragment($response->getContent(), $this->clientKey, 'halaman admin');
    }

    /** Teks banner saja (komponen dirender sendiri, tanpa halaman admin penuh), dipakai sebagai admin yang sedang login. */
    private function bannerText(): string
    {
        $this->actingAs($this->makeUser('admin'));

        return html_entity_decode(strip_tags(Blade::render('<x-admin.midtrans-config-alert />')), ENT_QUOTES);
    }

    #[DataProvider('bannerScenarios')]
    public function test_banner_text_never_contains_any_part_of_the_keys_not_even_four_middle_characters(string $skenario): void
    {
        match ($skenario) {
            'mode_salah' => $this->midtrans(['production' => true]),
            'client_kosong' => $this->midtrans(['client' => '', 'production' => true]),
            'berspasi' => $this->midtrans(['server' => $this->serverKey.' ']),
            'production_salah' => $this->midtrans(['server' => 'Mid-server-'.strtoupper(bin2hex(random_bytes(14))), 'client' => 'Mid-client-'.strtoupper(bin2hex(random_bytes(14))), 'production' => false]),
        };
        $server = trim((string) config('services.midtrans.server_key'));
        $client = trim((string) config('services.midtrans.client_key'));

        $text = $this->bannerText();

        $this->assertStringContainsString('Konfigurasi pembayaran Midtrans bermasalah', $text, 'banner harus tampil agar pemeriksaan ini bermakna');
        foreach (array_filter([$server, $client]) as $key) {
            $this->assertNoKeyFragment($text, $key, 'teks banner');
        }
    }

    public static function bannerScenarios(): array
    {
        return ['mode salah' => ['mode_salah'], 'client kosong' => ['client_kosong'], 'berspasi' => ['berspasi'], 'production salah' => ['production_salah']];
    }

    public function test_banner_for_a_blocking_error_explains_the_impact_on_buyers_and_incoming_payments_accurately(): void
    {
        $this->breakConfig();
        $admin = $this->makeUser('admin');

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

        $response->assertSee('peserta tidak bisa membuat transaksi baru')
            ->assertSee('belum tercatat')
            ->assertSee('Settlement')
            ->assertDontSee('webhook tetap diproses');
    }

    public function test_banner_shows_a_non_blocking_error_but_without_the_checkout_impact_paragraph(): void
    {
        // Production + APP_URL http: galat (kode keluar 1) tetapi tidak memblokir checkout. Banner mengikuti hasErrors(),
        // bukan blocksCheckout() (spesifikasi D11 butir 2: banner bila pemeriksa mendeteksi galat).
        $this->validProduction();
        config(['app.url' => 'http://lms.contoh.test']);
        $admin = $this->makeUser('admin');

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

        $response->assertSee('data-midtrans-config-alert', false)
            ->assertSee('APP_URL bukan https')
            ->assertDontSee('peserta tidak bisa membuat transaksi baru')
            ->assertDontSee('belum tercatat');
    }

    public function test_banner_lists_warnings_next_to_the_errors(): void
    {
        $this->midtrans(['client' => '', 'env' => 'production']); // galat client key kosong + peringatan sandbox di production
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('MIDTRANS_CLIENT_KEY kosong')
            ->assertSee('(peringatan)')
            ->assertSee('APP_ENV=production tetapi Midtrans masih mode sandbox');
    }

    public function test_banner_sits_before_the_content_container_not_inside_it(): void
    {
        $this->breakConfig();
        $admin = $this->makeUser('admin');

        $html = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->getContent();

        $banner = strpos($html, 'data-midtrans-config-alert');
        $container = strpos($html, 'container mx-auto px-6 py-8');
        $this->assertNotFalse($banner);
        $this->assertNotFalse($container);
        $this->assertLessThan($container, $banner);
    }

    public function test_admin_does_not_see_the_banner_when_configuration_is_valid_or_has_only_warnings(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertDontSee('data-midtrans-config-alert', false);

        $this->midtrans(['url' => 'http://localhost', 'env' => 'production']);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertDontSee('data-midtrans-config-alert', false);
    }

    public function test_instructor_never_sees_the_banner(): void
    {
        $this->breakConfig();
        $instructor = $this->makeUser('instructor');

        $this->actingAs($instructor)->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee('data-midtrans-config-alert', false)
            ->assertDontSee('Konfigurasi pembayaran Midtrans bermasalah');
    }
}
