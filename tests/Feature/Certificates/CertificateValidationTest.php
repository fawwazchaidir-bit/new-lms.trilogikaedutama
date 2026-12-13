<?php

namespace Tests\Feature\Certificates;

use App\Livewire\Certificate\Validate;
use App\Models\Certificate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Tests\TestCase;

/**
 * Paket D2 (H6): verifikasi sertifikat.
 *
 * Keputusan pemilik (12 Des 2026): pencarian lewat NOMOR sertifikat hanya menampilkan nama TERSAMARKAN, nama kursus,
 * tanggal terbit, dan status valid. Pencarian lewat UUID/QR tetap menampilkan data lengkap. Nomor berurutan
 * (LMS-YYYY-NNNNN) tidak boleh menjadi jalan memanen nama atau UUID peserta, lewat jalur apa pun:
 * formulir, URL /certificate/validate/{nomor}, HTML, snapshot Livewire, maupun respons /livewire/update.
 */
class CertificateValidationTest extends TestCase
{
    use RefreshDatabase;
    use MakesCertificates;

    private const PESAN_LIMIT = 'Terlalu banyak percobaan. Coba lagi sebentar.';

    /** Potongan yang TIDAK BOLEH muncul ketika pencarian lewat nomor. */
    private function rahasia(Certificate $c): array
    {
        return [self::NAMA, self::EMAIL, $c->uuid, 'Wijaya', 'Andi'];
    }

    private function assertTidakBocor(string $isi, Certificate $c, string $konteks): void
    {
        foreach ($this->rahasia($c) as $potongan) {
            $this->assertStringNotContainsString($potongan, $isi, "[$konteks] bocor: $potongan");
        }
    }

    /** Satu request mentah ke /livewire/update seperti klien sungguhan. */
    private function updateRaw(array $snapshot, array $updates, array $calls): array
    {
        $response = $this->postJson(
            app(HandleRequests::class)->getUpdateUri(),
            ['components' => [['snapshot' => json_encode($snapshot), 'updates' => $updates, 'calls' => $calls]]],
            ['X-Livewire' => '']
        );
        $response->assertOk();

        return ['raw' => $response->getContent(), 'component' => $response->json('components.0')];
    }

    // ------------------------------------------------------------------ (b) nomor -> tersamarkan

    public function test_search_by_number_shows_masked_name_course_date_and_valid_status_only(): void
    {
        $c = $this->makeCertificate();

        $t = Livewire::test(Validate::class)
            ->set('searchQuery', self::KODE)
            ->call('search');

        $t->assertSee('A**i W****a')
            ->assertSee(self::JUDUL)
            ->assertSee('1 Desember 2026')
            ->assertSee('Valid')
            ->assertDontSee(self::NAMA)
            ->assertDontSee(self::EMAIL);

        $this->assertTidakBocor($t->html(), $c, 'HTML');
        $this->assertTidakBocor(json_encode($t->snapshot), $c, 'snapshot Livewire');
    }

    public function test_masked_result_has_no_pdf_preview_and_no_share_links(): void
    {
        $c = $this->makeCertificate();

        $html = Livewire::test(Validate::class)->set('searchQuery', self::KODE)->call('search')->html();

        // Pratinjau PDF dan tautan bagikan memuat UUID (dan PDF memuat nama penuh): tidak boleh ada pada jalur nomor.
        $this->assertSame(0, preg_match('~certificate(/|\\\\/)[0-9a-f]{8}-~i', $html), 'tidak ada URL pdf/show/validate berisi UUID');
        $this->assertStringNotContainsString($c->uuid, $html);
        $this->assertStringNotContainsString('pdfjsLib', $html);
        $this->assertStringNotContainsString('whatsapp', strtolower($html));
    }

    public function test_search_by_number_is_case_and_whitespace_tolerant_and_still_masked(): void
    {
        $c = $this->makeCertificate();

        $t = Livewire::test(Validate::class)
            ->set('searchQuery', '  ' . strtolower(self::KODE) . '  ')
            ->call('search')
            ->assertSee('A**i W****a');

        $this->assertTidakBocor($t->html(), $c, 'HTML (huruf kecil)');
    }

    // ------------------------------------------------------------------ (b) UUID -> lengkap

    public function test_search_by_uuid_keeps_the_full_result(): void
    {
        $c = $this->makeCertificate();

        $t = Livewire::test(Validate::class)
            ->set('searchQuery', self::UUID)
            ->call('search')
            ->assertSee(self::JUDUL);

        $html = $t->html();
        $this->assertStringContainsString(route('certificate.pdf', $c->uuid), $html, 'pratinjau PDF lengkap lewat UUID');
        $this->assertStringContainsString(urlencode(route('certificate.validate', $c->uuid)), $html, 'tautan bagikan memakai UUID');
        $this->assertStringNotContainsString('A**i W****a', $html, 'jalur UUID tidak memakai kartu tersamarkan');
        $this->assertStringNotContainsString(self::EMAIL, $html, 'email tidak pernah ditampilkan');
    }

    // ------------------------------------------------------------------ URL /certificate/validate/{segmen}

    public function test_url_segment_with_number_is_masked_in_html_and_snapshot(): void
    {
        $c = $this->makeCertificate();

        $response = $this->get('/certificate/validate/' . self::KODE)->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('A**i W****a', $html);
        $this->assertStringContainsString(self::JUDUL, $html);
        // wire:snapshot ikut berada di dalam HTML (atribut), jadi satu pemeriksaan mencakup keduanya.
        $this->assertStringContainsString('wire:snapshot', $html);
        $this->assertTidakBocor(html_entity_decode($html, ENT_QUOTES), $c, 'GET /certificate/validate/{nomor}');
    }

    public function test_url_segment_with_uuid_shows_the_full_result(): void
    {
        $c = $this->makeCertificate();

        $html = $this->get('/certificate/validate/' . self::UUID)->assertOk()->getContent();

        $this->assertStringContainsString(self::JUDUL, $html);
        $this->assertStringContainsString(route('certificate.pdf', $c->uuid), $html);
        $this->assertStringNotContainsString('A**i W****a', $html);
    }

    // ------------------------------------------------------------------ respons /livewire/update (jalur nyata)

    public function test_livewire_update_response_for_number_search_has_no_full_data(): void
    {
        $c = $this->makeCertificate();
        $awal = Livewire::test(Validate::class);

        $r = $this->updateRaw(
            $awal->snapshot,
            ['searchQuery' => self::KODE],
            [['path' => '', 'method' => 'search', 'params' => []]]
        );

        $this->assertStringContainsString('A**i W****a', $r['component']['effects']['html']);
        $this->assertTidakBocor(html_entity_decode($r['raw'], ENT_QUOTES), $c, 'respons mentah /livewire/update');
        $this->assertTidakBocor(stripslashes($r['raw']), $c, 'respons mentah /livewire/update (unescaped)');
    }

    public function test_livewire_update_response_for_uuid_search_is_full(): void
    {
        $c = $this->makeCertificate();
        $awal = Livewire::test(Validate::class);

        $r = $this->updateRaw(
            $awal->snapshot,
            ['searchQuery' => self::UUID],
            [['path' => '', 'method' => 'search', 'params' => []]]
        );

        $this->assertStringContainsString(route('certificate.pdf', $c->uuid), $r['component']['effects']['html']);
    }

    public function test_result_cannot_be_forged_from_the_browser(): void
    {
        $c = $this->makeCertificate();

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(Validate::class)
            ->set('result', ['mode' => 'uuid', 'uuid' => $c->uuid, 'course_title' => 'palsu']);
    }

    // ------------------------------------------------------------------ penentuan mode oleh KOLOM yang cocok

    public function test_mode_is_decided_by_the_matching_column_not_by_the_shape_of_the_string(): void
    {
        // Teori: uuid sebuah sertifikat berbentuk seperti nomor, dan sama persis dengan certificate_code sertifikat lain.
        $a = $this->makeCertificate(['uuid' => 'LMS-2026-00077', 'certificate_code' => 'LMS-2026-00001'], ['name' => 'Budi Santoso', 'email' => 'budi@contoh.test']);
        $b = $this->makeCertificate(['uuid' => '11111111-2222-4333-8444-555555555555', 'certificate_code' => 'LMS-2026-00077'], ['name' => 'Citra Dewi', 'email' => 'citra@contoh.test']);

        // uuid benar-benar sama dengan milik A -> diperlakukan sebagai UUID (data A, lengkap).
        $html = Livewire::test(Validate::class)->set('searchQuery', 'LMS-2026-00077')->call('search')->html();
        $this->assertStringContainsString(route('certificate.pdf', $a->uuid), $html);
        $this->assertStringNotContainsString('C***a D**i', $html);

        // Nomor biasa milik B (tidak ada uuid yang sama) -> tersamarkan, UUID B tidak bocor.
        $b->update(['certificate_code' => 'LMS-2026-00088']);
        $html = Livewire::test(Validate::class)->set('searchQuery', 'LMS-2026-00088')->call('search')->html();
        $this->assertStringContainsString('C***a D**i', $html);
        $this->assertStringNotContainsString($b->uuid, $html);
        $this->assertStringNotContainsString('Citra', $html);
    }

    public function test_collation_lookalike_does_not_unmask(): void
    {
        $c = $this->makeCertificate();

        // Angka lebar-penuh dianggap sama oleh collation unicode_ci tetapi bukan nomor yang sama.
        $t = Livewire::test(Validate::class)->set('searchQuery', 'LMS-2026-0000１')->call('search');

        $t->assertDontSee('A**i W****a')->assertSee('tidak ditemukan');
        $this->assertTidakBocor($t->html(), $c, 'lookalike');
    }

    // ------------------------------------------------------------------ tidak ditemukan

    public function test_unknown_and_not_published_certificates_are_not_found(): void
    {
        $this->makeCertificate(['status' => 'revoked']);

        foreach ([self::KODE, self::UUID, 'LMS-2026-99999', str_repeat('A', 500)] as $q) {
            $t = Livewire::test(Validate::class)->set('searchQuery', $q)->call('search');
            $t->assertSee('tidak ditemukan')->assertDontSee('A**i W****a');
            $this->assertStringNotContainsString(self::UUID, $t->html());
        }
    }

    public function test_empty_query_shows_the_existing_hint(): void
    {
        Livewire::test(Validate::class)->set('searchQuery', '   ')->call('search')
            ->assertSee('Silakan masukkan Cert ID atau Nomor Sertifikat');
    }

    // ------------------------------------------------------------------ (a) throttle pencarian Livewire (10/menit/IP)

    public function test_eleventh_livewire_search_in_a_minute_is_rejected_and_previous_result_is_dropped(): void
    {
        $this->makeCertificate();
        $t = Livewire::test(Validate::class);

        // 10 pencarian pertama lolos; yang pertama menghasilkan kartu tersamarkan.
        $t->set('searchQuery', self::KODE)->call('search')->assertSee('A**i W****a');
        for ($i = 2; $i <= 10; $i++) {
            $t->set('searchQuery', 'LMS-2026-9' . str_pad((string) $i, 4, '0', STR_PAD_LEFT))->call('search');
            $t->assertDontSee(self::PESAN_LIMIT);
        }

        // Ke-11: ditolak dengan pesan persis, dan hasil sebelumnya TIDAK boleh tersisa di komponen.
        $t->set('searchQuery', self::KODE)->call('search');
        $t->assertSee(self::PESAN_LIMIT)
            ->assertDontSee('A**i W****a')
            ->assertDontSee(self::JUDUL)
            ->assertDontSee('tidak ditemukan');
    }

    public function test_throttled_search_does_not_keep_a_previous_full_result(): void
    {
        $this->makeCertificate();
        $t = Livewire::test(Validate::class);

        $t->set('searchQuery', self::UUID)->call('search')->assertSee(self::JUDUL);
        for ($i = 2; $i <= 10; $i++) {
            $t->call('search');
        }

        $t->call('search');
        $t->assertSee(self::PESAN_LIMIT)->assertDontSee(self::JUDUL);
        $this->assertSame([], $t->get('result'), 'tidak ada hasil (UUID/nama/kursus) yang tersisa di state komponen');
    }

    public function test_search_limit_is_per_ip_and_not_bypassed_by_forwarded_headers(): void
    {
        $this->makeCertificate();

        // IP lain sudah kehabisan jatah: tidak memengaruhi pengunjung ini.
        for ($i = 0; $i < 12; $i++) {
            RateLimiter::hit(Validate::throttleKey('198.51.100.7'), 60);
        }
        $this->assertTrue(RateLimiter::tooManyAttempts(Validate::throttleKey('198.51.100.7'), 10));

        Livewire::test(Validate::class)->set('searchQuery', self::KODE)->call('search')->assertSee('A**i W****a');

        // Tanpa proxy tepercaya, X-Forwarded-For dari klien tidak mengubah kunci (tidak bisa dipakai menghindari batas).
        $normal = \Illuminate\Http\Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.9']);
        $spoof = \Illuminate\Http\Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.9', 'HTTP_X_FORWARDED_FOR' => '192.0.2.1']);
        $this->assertSame($normal->ip(), $spoof->ip());
    }

    public function test_throttle_key_is_a_fixed_length_hash_and_never_contains_user_input(): void
    {
        $kunci = Validate::throttleKey(str_repeat('9', 5000));

        $this->assertLessThan(80, strlen($kunci));
        $this->assertStringNotContainsString('999', $kunci);
    }

    // ------------------------------------------------------------------ (a) throttle HTTP: throttle:20,1

    public function test_validate_route_is_limited_to_20_requests_per_minute(): void
    {
        $this->makeCertificate();

        for ($i = 1; $i <= 20; $i++) {
            $this->get('/certificate/validate/LMS-2026-9' . str_pad((string) $i, 4, '0', STR_PAD_LEFT))->assertOk();
        }

        $this->get('/certificate/validate/' . self::KODE)->assertStatus(429);
    }

    public function test_pdf_and_show_routes_are_limited_to_20_requests_per_minute(): void
    {
        foreach (['certificate.pdf', 'certificate.show'] as $nama) {
            Cache::flush(); // jatah dihitung ulang untuk rute berikutnya

            $unknown = '00000000-0000-4000-8000-000000000000';
            for ($i = 1; $i <= 20; $i++) {
                $this->get(route($nama, $unknown))->assertNotFound();
            }
            $this->get(route($nama, $unknown))->assertStatus(429);
        }
    }
}
