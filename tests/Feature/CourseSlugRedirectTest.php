<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseSlugRedirect;
use App\Livewire\Admin\CourseEdit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Paket E (E0): ganti slug kursus tidak boleh memutus tautan lama. /courses/{slug-lama} -> 301 ke slug baru dengan
 * query string (UTM, fbclid, promo) utuh.
 */
class CourseSlugRedirectTest extends TestCase
{
    use RefreshDatabase;

    private function course(array $attributes = []): Course
    {
        return Course::factory()->create(array_merge([
            'category_id' => Category::factory()->create()->id,
            'instructor_id' => User::factory()->create()->id,
            'status' => 'published',
            'slug' => 'professional-trainer-tot-level-4',
            'title' => 'Professional Trainer',
            'price' => 299000,
        ], $attributes));
    }

    public function test_ganti_slug_lalu_url_lama_301_ke_url_baru_dengan_utm_utuh(): void
    {
        $course = $this->course();

        $course->update(['slug' => 'professional-trainer']);

        $this->assertDatabaseHas('course_slug_redirects', [
            'old_slug' => 'professional-trainer-tot-level-4',
            'course_id' => $course->id,
        ]);

        $query = 'utm_source=meta&utm_medium=paid&utm_campaign=tot%20level%204&fbclid=IwAR0abc&promo=HEMAT10';
        $response = $this->get('/courses/professional-trainer-tot-level-4?'.$query);

        $response->assertStatus(301);
        $this->assertSame(url('/courses/professional-trainer?'.$query), $response->headers->get('Location'));
    }

    public function test_url_lama_tanpa_query_dialihkan_tanpa_tanda_tanya(): void
    {
        $course = $this->course();
        $course->update(['slug' => 'professional-trainer']);

        $response = $this->get('/courses/professional-trainer-tot-level-4');

        $response->assertStatus(301);
        $this->assertSame(url('/courses/professional-trainer'), $response->headers->get('Location'));
    }

    public function test_url_baru_tetap_tampil_langsung_tanpa_pengalihan(): void
    {
        $course = $this->course();
        $course->update(['slug' => 'professional-trainer']);

        $this->get('/courses/professional-trainer')->assertOk();
    }

    public function test_ganti_slug_dua_kali_semua_slug_lama_menuju_slug_terbaru(): void
    {
        $course = $this->course(['slug' => 'a']);
        $course->update(['slug' => 'b']);
        $course->update(['slug' => 'c']);

        foreach (['a', 'b'] as $old) {
            $response = $this->get("/courses/{$old}?utm_source=x");
            $response->assertStatus(301);
            $this->assertSame(url('/courses/c?utm_source=x'), $response->headers->get('Location'), "slug {$old}");
        }
    }

    public function test_kembali_ke_slug_semula_tidak_membuat_pengalihan_ke_diri_sendiri(): void
    {
        $course = $this->course(['slug' => 'a']);
        $course->update(['slug' => 'b']);
        $course->update(['slug' => 'a']);

        $this->assertDatabaseMissing('course_slug_redirects', ['old_slug' => 'a']);
        $this->assertDatabaseHas('course_slug_redirects', ['old_slug' => 'b', 'course_id' => $course->id]);
        $this->get('/courses/a')->assertOk();
        $this->get('/courses/b')->assertStatus(301);
    }

    public function test_simpan_tanpa_mengganti_slug_tidak_mencatat_riwayat(): void
    {
        $course = $this->course();

        $course->update(['title' => 'Judul baru']);

        $this->assertSame(0, CourseSlugRedirect::count());
    }

    public function test_slug_tidak_dikenal_tetap_404(): void
    {
        $this->get('/courses/tidak-pernah-ada?utm_source=x')->assertNotFound();
    }

    public function test_pengalihan_ke_kursus_draf_tidak_dilakukan(): void
    {
        $course = $this->course();
        $course->update(['slug' => 'baru', 'status' => 'draft']);

        $this->get('/courses/professional-trainer-tot-level-4')->assertNotFound();
    }

    public function test_slug_lama_yang_kini_dipakai_kursus_lain_dilayani_kursus_itu(): void
    {
        $first = $this->course(['slug' => 'dipakai-ulang']);
        $first->update(['slug' => 'pindah']);

        $second = $this->course(['slug' => 'dipakai-ulang', 'title' => 'Kursus Lain']);

        // Riwayat untuk slug itu dibuang saat kursus lain memakainya; URL-nya tampil langsung, bukan dialihkan.
        $this->assertDatabaseMissing('course_slug_redirects', ['old_slug' => 'dipakai-ulang']);
        $this->get('/courses/dipakai-ulang')->assertOk();
        $this->assertNotSame($first->id, $second->id);
    }

    public function test_hapus_kursus_menghapus_riwayat_slugnya(): void
    {
        $course = $this->course();
        $course->update(['slug' => 'baru']);

        $course->delete();

        $this->assertSame(0, CourseSlugRedirect::count());
        $this->get('/courses/professional-trainer-tot-level-4')->assertNotFound();
    }

    public function test_admin_ganti_judul_di_form_edit_mengganti_slug_dan_mencatat_riwayat(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $course = $this->course(['title' => 'Professional Trainer TOT Level 4', 'slug' => 'professional-trainer-tot-level-4']);

        Livewire::actingAs($admin)
            ->test(CourseEdit::class, ['course' => $course])
            ->set('title', 'Professional Trainer')
            ->call('update')
            ->assertHasNoErrors();

        $this->assertSame('professional-trainer', $course->fresh()->slug);
        $this->assertDatabaseHas('course_slug_redirects', [
            'old_slug' => 'professional-trainer-tot-level-4',
            'course_id' => $course->id,
        ]);

        $response = $this->get('/courses/professional-trainer-tot-level-4?utm_source=meta&utm_campaign=tot');
        $response->assertStatus(301);
        $this->assertSame(url('/courses/professional-trainer?utm_source=meta&utm_campaign=tot'), $response->headers->get('Location'));
    }

    private function runMigrationSeed(): void
    {
        // Tabel sudah ada (RefreshDatabase), jadi up() hanya menjalankan pengisian data awal: tanpa DDL, aman di dalam
        // transaksi tes.
        (require base_path('database/migrations/2026_12_17_100000_create_course_slug_redirects_table.php'))->up();
    }

    public function test_migrasi_mengisi_slug_lama_tot_level_4_bila_kursus_sekarang_ada(): void
    {
        $course = $this->course(['slug' => 'professional-trainer']);

        $this->runMigrationSeed();
        $this->runMigrationSeed(); // idempoten

        $this->assertSame(1, CourseSlugRedirect::count());
        $this->get('/courses/professional-trainer-tot-level-4?utm_source=iklan')
            ->assertStatus(301)
            ->assertRedirect(url('/courses/professional-trainer?utm_source=iklan'));
        $this->assertSame($course->id, CourseSlugRedirect::first()->course_id);
    }

    public function test_migrasi_tidak_mengisi_apa_pun_di_database_tanpa_kursus_itu(): void
    {
        $this->course(['slug' => 'kursus-lain']);

        $this->runMigrationSeed();

        $this->assertSame(0, CourseSlugRedirect::count());
    }

    public function test_migrasi_tidak_mengalihkan_slug_lama_yang_dipakai_kursus_lain(): void
    {
        $this->course(['slug' => 'professional-trainer']);
        $this->course(['slug' => 'professional-trainer-tot-level-4', 'title' => 'Kursus Lain']);

        $this->runMigrationSeed();

        $this->assertSame(0, CourseSlugRedirect::count());
    }

    public function test_perintah_manual_mengisi_pengalihan_dan_dry_run_tidak_menyimpan(): void
    {
        $course = $this->course(['slug' => 'professional-trainer']);

        $this->artisan('courses:slug-redirect', [
            'old_slug' => 'professional-trainer-tot-level-4',
            'course_slug' => 'professional-trainer',
            '--dry-run' => true,
        ])->assertSuccessful();
        $this->assertSame(0, CourseSlugRedirect::count());

        $this->artisan('courses:slug-redirect', [
            'old_slug' => 'professional-trainer-tot-level-4',
            'course_slug' => 'professional-trainer',
        ])->assertSuccessful();

        $this->assertDatabaseHas('course_slug_redirects', [
            'old_slug' => 'professional-trainer-tot-level-4',
            'course_id' => $course->id,
        ]);
        $this->get('/courses/professional-trainer-tot-level-4?utm_source=wa')->assertStatus(301);
    }

    public function test_perintah_manual_menolak_slug_yang_dipakai_kursus_lain_dan_kursus_tak_ada(): void
    {
        $this->course(['slug' => 'ada']);
        $this->course(['slug' => 'dipakai', 'title' => 'Lain']);

        $this->artisan('courses:slug-redirect', ['old_slug' => 'dipakai', 'course_slug' => 'ada'])->assertFailed();
        $this->artisan('courses:slug-redirect', ['old_slug' => 'lama', 'course_slug' => 'tidak-ada'])->assertFailed();
        $this->artisan('courses:slug-redirect', ['old_slug' => 'ada', 'course_slug' => 'ada'])->assertFailed();
        $this->assertSame(0, CourseSlugRedirect::count());
    }
}
