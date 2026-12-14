<?php

namespace Tests\Feature\Certificates;

use App\Livewire\Certificate\Validate;
use App\Models\Certificate;
use App\Models\User;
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

    /** Judul kartu merah "tidak ditemukan" (T dan D kapital). assertSee/assertDontSee peka huruf besar-kecil. */
    private const KARTU_TIDAK_DITEMUKAN = 'Sertifikat Tidak Ditemukan';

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
    private function updateRaw(array $snapshot, array $updates, array $calls, array $headers = []): array
    {
        $response = $this->postJson(
            app(HandleRequests::class)->getUpdateUri(),
            ['components' => [['snapshot' => json_encode($snapshot), 'updates' => $updates, 'calls' => $calls]]],
            ['X-Livewire' => ''] + $headers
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

        $t->assertDontSee('A**i W****a')->assertSee('tidak ditemukan')->assertSee(self::KARTU_TIDAK_DITEMUKAN);
        $this->assertTidakBocor($t->html(), $c, 'lookalike');
    }

    // ------------------------------------------------------------------ tidak ditemukan

    public function test_unknown_and_not_published_certificates_are_not_found(): void
    {
        $this->makeCertificate(['status' => 'revoked']);

        foreach ([self::KODE, self::UUID, 'LMS-2026-99999', str_repeat('A', 500)] as $q) {
            $t = Livewire::test(Validate::class)->set('searchQuery', $q)->call('search');
            $t->assertSee('tidak ditemukan')->assertSee(self::KARTU_TIDAK_DITEMUKAN)->assertDontSee('A**i W****a');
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
        // Kartu merah berjudul "Sertifikat Tidak Ditemukan" (huruf kapital) tidak boleh muncul: pengunjung yang kena
        // batas belum mencari apa pun, jadi kartu itu menyesatkan.
        $t->assertSee(self::PESAN_LIMIT)
            ->assertDontSee('A**i W****a')
            ->assertDontSee(self::JUDUL)
            ->assertDontSee('tidak ditemukan')
            ->assertDontSee(self::KARTU_TIDAK_DITEMUKAN);
    }

    public function test_initial_page_and_url_without_a_query_show_no_not_found_card(): void
    {
        // Render awal (belum ada pencarian) tidak boleh memuat kartu merah, baik lewat komponen maupun HTTP.
        Livewire::test(Validate::class)->assertDontSee(self::KARTU_TIDAK_DITEMUKAN)->assertDontSee('tidak ditemukan');

        $html = $this->get('/certificate/validate')->assertOk()->getContent();
        $this->assertStringNotContainsString(self::KARTU_TIDAK_DITEMUKAN, $html);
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
        $t->assertSee(self::PESAN_LIMIT)->assertDontSee(self::JUDUL)->assertDontSee(self::KARTU_TIDAK_DITEMUKAN);
        $this->assertSame([], $t->get('result'), 'tidak ada hasil (UUID/nama/kursus) yang tersisa di state komponen');
    }

    /** Satu POST /livewire/update sungguhan dari IP koneksi $ip (REMOTE_ADDR) dengan header tambahan; mengembalikan HTML. */
    private function cariLewatHttp(array $snapshot, string $ip, array $headers = []): string
    {
        $this->withServerVariables(['REMOTE_ADDR' => $ip]);

        $r = $this->updateRaw(
            $snapshot,
            ['searchQuery' => self::KODE],
            [['path' => '', 'method' => 'search', 'params' => []]],
            $headers
        );

        return (string) $r['component']['effects']['html'];
    }

    public function test_search_limit_is_keyed_by_the_real_ip_and_not_bypassed_by_forwarded_headers_over_real_http(): void
    {
        $this->makeCertificate();
        $snapshot = Livewire::test(Validate::class)->snapshot;
        $penyerang = '203.0.113.50';
        $lain = '203.0.113.51';
        $palsu = ['192.0.2.1', '192.0.2.2', '192.0.2.3', '192.0.2.4', '192.0.2.5', '192.0.2.6', '192.0.2.7', '192.0.2.8', '192.0.2.9', '192.0.2.10'];

        // 10 pencarian pertama lolos, masing-masing membawa X-Forwarded-For yang berbeda.
        foreach ($palsu as $ip) {
            $html = $this->cariLewatHttp($snapshot, $penyerang, ['X-Forwarded-For' => $ip]);
            $this->assertStringContainsString('A**i W****a', $html);
        }

        // Ke-11 ditolak walau semua header "IP klien" yang umum dipalsukan.
        $html = $this->cariLewatHttp($snapshot, $penyerang, [
            'X-Forwarded-For' => '192.0.2.99, 192.0.2.98',
            'X-Real-IP' => '192.0.2.97',
            'CF-Connecting-IP' => '192.0.2.96',
            'Forwarded' => 'for=192.0.2.95',
        ]);
        $this->assertStringContainsString(self::PESAN_LIMIT, $html);
        $this->assertStringNotContainsString('A**i W****a', $html);

        // Kunci yang terpakai adalah IP koneksi, bukan nilai header.
        $dipakai = RateLimiter::attempts(Validate::throttleKey($penyerang));
        $this->assertGreaterThanOrEqual(10, $dipakai);
        foreach (array_merge($palsu, ['192.0.2.99', '192.0.2.97', '192.0.2.96', '192.0.2.95']) as $ip) {
            $this->assertSame(0, RateLimiter::attempts(Validate::throttleKey($ip)), "header $ip tidak boleh menjadi kunci");
        }

        // Sebaliknya, pengunjung lain tidak bisa dikunci dengan memalsukan IP penyerang di header.
        $html = $this->cariLewatHttp($snapshot, $lain, ['X-Forwarded-For' => $penyerang]);
        $this->assertStringContainsString('A**i W****a', $html);
        $this->assertSame(1, RateLimiter::attempts(Validate::throttleKey($lain)));
        $this->assertSame($dipakai, RateLimiter::attempts(Validate::throttleKey($penyerang)), 'IP penyerang di header tidak menambah hitungan penyerang');
    }

    public function test_search_limit_of_one_ip_does_not_affect_other_ips(): void
    {
        $this->makeCertificate();

        // IP lain sudah kehabisan jatah: tidak memengaruhi pengunjung ini (127.0.0.1).
        Cache::put(Validate::throttleKey('198.51.100.7'), 12, 60);
        $this->assertSame(12, RateLimiter::attempts(Validate::throttleKey('198.51.100.7')));

        Livewire::test(Validate::class)->set('searchQuery', self::KODE)->call('search')->assertSee('A**i W****a');
    }

    /** Ganti Cache: add() dan increment() mengembalikan nilai yang ditentukan tes; panggilan lain diteruskan. */
    private function swapCounter(bool $add, int|false $increment): void
    {
        Cache::swap(new class(Cache::getFacadeRoot(), $add, $increment)
        {
            public function __construct(private $asli, private bool $add, private int|false $increment) {}

            public function add($key, $value, $ttl = null)
            {
                return $this->add;
            }

            public function increment($key, $by = 1)
            {
                return $this->increment;
            }

            public function __call($metode, $args)
            {
                return $this->asli->$metode(...$args);
            }
        });
    }

    public function test_search_limit_decision_comes_from_the_atomic_counter_and_not_from_a_separate_check(): void
    {
        // Memeriksa lalu mencatat adalah dua langkah: permintaan paralel dari satu IP sama-sama lolos pemeriksaan
        // sebelum ada yang tercatat (terukur: 12-13 hasil dari batas 10 pada cache database). increment() atomik
        // mengembalikan hitungan baru, jadi keputusan hanya boleh diambil dari nilai itu. Di sini penghitung "sudah ada"
        // dan hitungan barunya 11, sedangkan nilai tersimpan masih 0 (yang dilihat pemeriksaan terpisah): harus ditolak.
        $this->makeCertificate();
        $this->swapCounter(false, 11);

        Livewire::test(Validate::class)->set('searchQuery', self::KODE)->call('search')
            ->assertSee(self::PESAN_LIMIT)->assertDontSee('A**i W****a');
    }

    public function test_search_limit_allows_exactly_ten_from_the_atomic_counter(): void
    {
        $this->makeCertificate();
        $this->swapCounter(false, 10);

        Livewire::test(Validate::class)->set('searchQuery', self::KODE)->call('search')
            ->assertSee('A**i W****a')->assertDontSee(self::PESAN_LIMIT);
    }

    public function test_counter_that_expires_between_add_and_increment_does_not_break_the_search(): void
    {
        // add() gagal (kunci ada), lalu kunci kedaluwarsa sebelum increment() (mengembalikan false): jangan galat.
        $this->makeCertificate();
        $this->swapCounter(false, false);

        Livewire::test(Validate::class)->set('searchQuery', self::KODE)->call('search')
            ->assertSee('A**i W****a')->assertDontSee(self::PESAN_LIMIT);
    }

    public function test_every_search_is_counted_including_rejected_ones_under_the_same_key_the_rate_limiter_reads(): void
    {
        $this->makeCertificate();
        $t = Livewire::test(Validate::class);

        for ($i = 1; $i <= 12; $i++) {
            $t->set('searchQuery', self::KODE)->call('search');
            $this->assertSame($i, RateLimiter::attempts(Validate::throttleKey('127.0.0.1')), "hitungan setelah pencarian ke-$i");
        }
    }

    public function test_search_limit_window_resets_after_a_minute(): void
    {
        $this->makeCertificate();
        $t = Livewire::test(Validate::class);
        for ($i = 0; $i < 11; $i++) {
            $t->set('searchQuery', self::KODE)->call('search');
        }
        $t->assertSee(self::PESAN_LIMIT);

        // Jendela 60 detik dihitung dari pencarian pertama; permintaan yang ditolak tidak memperpanjangnya.
        $this->travel(61)->seconds();

        $t->set('searchQuery', self::KODE)->call('search')->assertDontSee(self::PESAN_LIMIT)->assertSee('A**i W****a');
    }

    public function test_throttle_key_is_a_fixed_length_hash_and_never_contains_user_input(): void
    {
        $kunci = Validate::throttleKey(str_repeat('9', 5000));

        $this->assertLessThan(80, strlen($kunci));
        $this->assertStringNotContainsString('999', $kunci);
    }

    // ------------------------------------------------------------------ (a) throttle HTTP: 20/menit per IP

    private const TAK_DIKENAL = '00000000-0000-4000-8000-000000000000';

    private function cariNomor(int $i): string
    {
        return '/certificate/validate/LMS-2026-9' . str_pad((string) $i, 4, '0', STR_PAD_LEFT);
    }

    public function test_validate_route_is_limited_to_20_requests_per_minute(): void
    {
        $this->makeCertificate();

        for ($i = 1; $i <= 20; $i++) {
            $this->get($this->cariNomor($i))->assertOk();
        }

        $this->get('/certificate/validate/' . self::KODE)->assertStatus(429);
    }

    public function test_pdf_and_show_routes_are_limited_to_20_requests_per_minute(): void
    {
        foreach (['certificate.pdf', 'certificate.show'] as $nama) {
            Cache::flush(); // jatah dihitung ulang untuk rute berikutnya

            for ($i = 1; $i <= 20; $i++) {
                $this->get(route($nama, self::TAK_DIKENAL))->assertNotFound();
            }
            $this->get(route($nama, self::TAK_DIKENAL))->assertStatus(429);
        }
    }

    public function test_pdf_and_show_routes_share_one_counter(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->get(route('certificate.pdf', self::TAK_DIKENAL))->assertNotFound();
            $this->get(route('certificate.show', self::TAK_DIKENAL))->assertNotFound();
        }

        $this->get(route('certificate.pdf', self::TAK_DIKENAL))->assertStatus(429);
        $this->get(route('certificate.show', self::TAK_DIKENAL))->assertStatus(429);
    }

    public function test_validate_and_pdf_routes_have_separate_counters(): void
    {
        $this->makeCertificate();
        for ($i = 1; $i <= 20; $i++) {
            $this->get($this->cariNomor($i))->assertOk();
        }
        $this->get($this->cariNomor(21))->assertStatus(429);

        // Jatah pencarian habis, tetapi PDF memakai penghitung lain: 404 biasa, bukan 429.
        $this->get(route('certificate.pdf', self::TAK_DIKENAL))->assertNotFound();
        $this->get(route('certificate.show', self::TAK_DIKENAL))->assertNotFound();
    }

    public function test_route_limits_reset_after_a_minute(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->get($this->cariNomor($i))->assertOk();
            $this->get(route('certificate.pdf', self::TAK_DIKENAL))->assertNotFound();
        }
        $this->get($this->cariNomor(21))->assertStatus(429);
        $this->get(route('certificate.pdf', self::TAK_DIKENAL))->assertStatus(429);

        $this->travel(61)->seconds();

        $this->get($this->cariNomor(21))->assertOk();
        $this->get(route('certificate.pdf', self::TAK_DIKENAL))->assertNotFound();
    }

    public function test_validate_route_limit_is_per_ip_and_not_per_account(): void
    {
        // Pendaftaran terbuka tanpa verifikasi: kalau jatah berkunci akun, N akun dari satu IP = N kali jatah.
        $this->makeCertificate();
        [$a, $b, $c] = [User::factory()->create(), User::factory()->create(), User::factory()->create()];

        // Tamu 5 + akun A 10 + akun B 5 = 20 dari IP yang sama: satu penghitung.
        for ($i = 1; $i <= 5; $i++) {
            $this->get($this->cariNomor($i))->assertOk();
        }
        for ($i = 6; $i <= 15; $i++) {
            $this->actingAs($a)->get($this->cariNomor($i))->assertOk();
        }
        for ($i = 16; $i <= 20; $i++) {
            $this->actingAs($b)->get($this->cariNomor($i))->assertOk();
        }

        // Akun mana pun dari IP ini (termasuk akun yang belum pernah mencari) kini ditolak.
        foreach ([$a, $b, $c] as $akun) {
            $this->actingAs($akun)->get($this->cariNomor(21))->assertStatus(429);
        }

        // IP lain tidak terpengaruh.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])->actingAs($a)->get($this->cariNomor(21))->assertOk();
    }

    public function test_pdf_routes_limit_is_per_ip_and_not_per_account(): void
    {
        [$a, $b] = [User::factory()->create(), User::factory()->create()];

        foreach (['certificate.pdf', 'certificate.show'] as $i => $nama) {
            for ($n = 1; $n <= 10; $n++) {
                $this->actingAs($i === 0 ? $a : $b)->get(route($nama, self::TAK_DIKENAL))->assertNotFound();
            }
        }

        foreach ([$a, $b] as $akun) {
            $this->actingAs($akun)->get(route('certificate.pdf', self::TAK_DIKENAL))->assertStatus(429);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.78'])->actingAs($b)
            ->get(route('certificate.pdf', self::TAK_DIKENAL))->assertNotFound();
    }

    public function test_route_limit_ignores_forwarded_headers_over_real_http(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->withHeaders(['X-Forwarded-For' => "192.0.2.$i"])->get($this->cariNomor($i))->assertOk();
        }

        $this->withHeaders(['X-Forwarded-For' => '192.0.2.250', 'X-Real-IP' => '192.0.2.251'])
            ->get($this->cariNomor(21))->assertStatus(429);
    }
}
