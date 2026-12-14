<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket D (D1): banner "Antrean email macet" di panel admin. Aturan: job tertua menunggu > 30 menit, atau
 * failed_jobs > 10. Hanya untuk admin, dan tidak boleh menambah query berat di tiap muat halaman (cache 60 detik).
 */
class QueueStuckBannerTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const TEXT = 'Antrean email macet';

    private function jobAged(int $minutes, array $overrides = []): void
    {
        $at = time() - $minutes * 60;
        DB::table('jobs')->insert(array_merge([
            'queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null,
            'available_at' => $at, 'created_at' => $at,
        ], $overrides));
    }

    private function failedJobs(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            DB::table('failed_jobs')->insert(['uuid' => 'f-'.$i.'-'.microtime(true), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
        }
    }

    private function adminPage(string $role = 'admin')
    {
        return $this->actingAs($this->makeUser($role))->get(route('admin.dashboard'));
    }

    public function test_job_waiting_31_minutes_shows_the_banner(): void
    {
        $this->jobAged(31);

        $this->adminPage()->assertOk()->assertSee(self::TEXT);
    }

    public function test_job_waiting_5_minutes_does_not_show_the_banner(): void
    {
        $this->jobAged(5);

        $this->adminPage()->assertOk()->assertDontSee(self::TEXT);
    }

    public function test_empty_queue_does_not_show_the_banner(): void
    {
        $this->adminPage()->assertOk()->assertDontSee(self::TEXT);
    }

    public function test_more_than_10_failed_jobs_shows_the_banner_but_exactly_10_does_not(): void
    {
        $this->failedJobs(10);
        $this->adminPage()->assertOk()->assertDontSee(self::TEXT);

        $this->travel(2)->minutes(); // lewati cache 60 detik
        $this->failedJobs(1);
        $this->adminPage()->assertOk()->assertSee(self::TEXT);
    }

    public function test_delayed_future_job_is_not_stuck_even_if_created_long_ago(): void
    {
        $this->jobAged(300, ['available_at' => time() + 3600]);

        $this->adminPage()->assertOk()->assertDontSee(self::TEXT);
    }

    public function test_instructor_never_sees_the_banner(): void
    {
        $this->jobAged(120);

        $this->adminPage('instructor')->assertOk()->assertDontSee(self::TEXT);
    }

    public function test_banner_does_not_leak_to_pages_outside_the_admin_layout(): void
    {
        $this->jobAged(120);
        $admin = $this->makeUser('admin');

        // Halaman yang benar-benar dirender (200) untuk admin yang sudah masuk, BUKAN yang hanya mengalihkan:
        // /login oleh pengguna yang sudah masuk hanya 302, sehingga assertDontSee pada badan redirect selalu lulus.
        // Kontrol: di layout admin banner tampil; di layout guest (konfirmasi sandi) dan app (checkout) tidak.
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee(self::TEXT);
        $this->actingAs($admin)->get(route('password.confirm'))->assertOk()->assertDontSee(self::TEXT);
        $this->actingAs($admin)->get(route('courses.index'))->assertOk()->assertDontSee(self::TEXT);

        // layouts.app hanya dipakai halaman checkout (butuh gateway pembayaran), jadi dirender langsung.
        foreach (['layouts.app', 'layouts.guest'] as $layout) {
            $html = view($layout, ['slot' => new \Illuminate\Support\HtmlString('isi')])->render();
            $this->assertStringContainsString('isi', $html, $layout);
            $this->assertStringNotContainsString(self::TEXT, $html, "{$layout} tidak boleh memuat banner antrean.");
        }
    }

    public function test_banner_shows_on_other_admin_pages_too_because_it_lives_in_the_layout(): void
    {
        $this->jobAged(120);

        $this->actingAs($this->makeUser('admin'))->get(route('admin.transactions.index'))->assertOk()->assertSee(self::TEXT);
    }

    public function test_queue_tables_are_queried_once_per_minute_not_on_every_page_load(): void
    {
        $this->jobAged(5);
        $admin = $this->makeUser('admin');

        $count = 0;
        DB::listen(function ($query) use (&$count) {
            if (preg_match('/from\s+[`"]?(jobs|failed_jobs)[`"]?/i', $query->sql)) {
                $count++;
            }
        });

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $afterFirst = $count;
        $this->assertGreaterThan(0, $afterFirst, 'Muat pertama membaca tabel antrean.');

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('admin.transactions.index'))->assertOk();
        $this->assertSame($afterFirst, $count, 'Muat berikutnya dalam 60 detik memakai cache, tanpa query antrean.');

        $this->travel(61)->seconds();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->assertGreaterThan($afterFirst, $count, 'Lewat 60 detik dibaca ulang.');
    }

    public function test_banner_reflects_new_stuck_state_only_after_cache_expires(): void
    {
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertDontSee(self::TEXT);

        $this->jobAged(45);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertDontSee(self::TEXT);

        $this->travel(61)->seconds();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertSee(self::TEXT);
    }

    public function test_page_still_renders_when_the_queue_tables_are_unreadable(): void
    {
        // Jangan DROP TABLE sungguhan: DDL di MySQL meng-commit transaksi RefreshDatabase dan merusak tes lain.
        config(['queue.failed.table' => 'tabel_yang_tidak_ada']);

        $this->adminPage()->assertOk()->assertDontSee(self::TEXT);
    }
}
