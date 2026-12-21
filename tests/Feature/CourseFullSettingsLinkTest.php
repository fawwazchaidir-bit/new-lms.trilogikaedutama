<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseManager;
use App\Models\Category;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Tombol "Pengaturan lengkap": popup Edit di daftar kursus hanya memuat isian dasar, sedangkan masa akses (E17),
 * e-learning mandiri (E12), sertifikasi BNSP (E11), dan konten program (E5) hanya ada di halaman admin.courses.edit.
 * Halaman itu sebelumnya tidak punya tautan dari daftar kursus, jadi admin harus mengetik URL.
 */
class CourseFullSettingsLinkTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        // Daftar instruktur di popup memanggil role('instructor'), jadi kedua role harus ada.
        foreach (['admin', 'instructor'] as $name) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function course(User $instructor, array $attributes = []): Course
    {
        return Course::factory()->create(array_merge([
            'category_id' => Category::factory()->create()->id,
            'instructor_id' => $instructor->id,
            'status' => 'published',
        ], $attributes));
    }

    public function test_daftar_kursus_menautkan_tiap_kursus_ke_halaman_edit_lengkap(): void
    {
        $admin = $this->user('admin');
        $a = $this->course($admin, ['title' => 'Kursus A']);
        $b = $this->course($admin, ['title' => 'Kursus B']);

        Livewire::actingAs($admin)->test(CourseManager::class)
            ->assertSeeHtml('href="'.route('admin.courses.edit', $a->id).'"')
            ->assertSeeHtml('href="'.route('admin.courses.edit', $b->id).'"')
            ->assertSeeHtml('data-testid="course-full-settings"');
    }

    public function test_popup_edit_menampilkan_tautan_pengaturan_lengkap_untuk_kursus_itu(): void
    {
        $admin = $this->user('admin');
        $course = $this->course($admin);

        Livewire::actingAs($admin)->test(CourseManager::class)
            ->call('edit', $course->id)
            ->assertSeeHtml('data-testid="course-modal-full-settings"')
            ->assertSee('Pengaturan lengkap');
    }

    public function test_popup_buat_kursus_baru_tidak_menampilkan_tautan(): void
    {
        $admin = $this->user('admin');

        Livewire::actingAs($admin)->test(CourseManager::class)
            ->call('create')
            ->assertDontSeeHtml('data-testid="course-modal-full-settings"');
    }

    public function test_tautan_membuka_halaman_dengan_isian_masa_akses_untuk_admin(): void
    {
        $admin = $this->user('admin');
        $course = $this->course($admin);

        $this->actingAs($admin)->get(route('admin.courses.edit', $course->id))
            ->assertOk()
            ->assertSee('Lama akses (hari)');
    }

    public function test_instruktur_hanya_melihat_tautan_kursusnya_sendiri_dan_halaman_lain_tetap_403(): void
    {
        $instructor = $this->user('instructor');
        $other = $this->user('instructor');
        $own = $this->course($instructor);
        $foreign = $this->course($other);

        Livewire::actingAs($instructor)->test(CourseManager::class)
            ->assertSeeHtml('href="'.route('admin.courses.edit', $own->id).'"')
            ->assertDontSeeHtml('href="'.route('admin.courses.edit', $foreign->id).'"');

        $this->actingAs($instructor)->get(route('admin.courses.edit', $foreign->id))->assertForbidden();
    }
}
