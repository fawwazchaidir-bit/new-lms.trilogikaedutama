<?php

namespace Tests\Feature\Akun;

use App\Livewire\Admin\CourseManager;
use App\Livewire\Classroom\PostTestPlayer;
use App\Livewire\Classroom\PreTestPlayer;
use App\Livewire\Classroom\QuizPlayer;
use App\Livewire\Classroom\Show as ClassroomShow;
use App\Models\Course;
use App\Models\InstructorProfile;
use App\Models\Lesson;
use App\Models\User;
use App\Notifications\InstructorNewEnrollmentNotification;
use App\Notifications\InstructorNewSubmissionNotification;
use App\Services\PengelolaAkun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L-13b (instruksi 3.7 dan butir 5.7): instruktur yang dinonaktifkan. Kursus miliknya tetap tayang, peserta tetap belajar (kelas, kuis,
 * Pre/Post-Test, sertifikat, verifikasi publik), data tetap; admin melihat penanda dan bisa memindahkan kursus lewat kolom instruktur
 * yang sudah ada; akun nonaktif tidak muncul di pilihan instruktur (usulan N21).
 */
class InstrukturNonaktifTest extends TestCase
{
    use RefreshDatabase;
    use BangunAkun;

    private Course $kursusTayang;

    private Lesson $kuis;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAkun();

        $this->kursusTayang = $this->makeCourse($this->pemilik, ['title' => 'Kursus Tayang', 'slug' => 'kursus-tayang', 'status' => 'published', 'price' => 150000]);
        $this->kuis = $this->makeQuizLesson($this->kursusTayang, 2);
        $this->makeTest($this->kursusTayang, 'pre_test', 2);
        $this->makeTest($this->kursusTayang, 'post_test', 2);
        $this->enroll($this->peserta, $this->kursusTayang);
        InstructorProfile::create(['user_id' => $this->pemilik->id, 'title' => 'Ahli Pelatihan', 'bio' => 'Biografi fasilitator uji.']);
    }

    private function nonaktifkanPemilik(): void
    {
        app(PengelolaAkun::class)->nonaktifkan($this->admin, $this->pemilik);
        $this->assertNotNull($this->pemilik->fresh()->deactivated_at);
    }

    private function pilihanInstruktur(User $pelaku, ?int $kursusId = null): array
    {
        $c = Livewire::actingAs($pelaku)->test(CourseManager::class);

        if ($kursusId !== null) {
            $c->call('edit', $kursusId);
        } else {
            $c->call('create');
        }

        return $c->viewData('instructors')->pluck('id')->all();
    }

    // ------------------------------------------------------------------ kursus tetap tayang dan peserta tetap belajar

    public function test_kursus_instruktur_nonaktif_tetap_tayang_dan_halaman_publik_berfungsi(): void
    {
        $this->nonaktifkanPemilik();

        $this->assertSame('published', $this->kursusTayang->fresh()->status);
        $this->assertSame($this->pemilik->id, (int) $this->kursusTayang->fresh()->instructor_id, 'instruktur kursus tidak berubah sendiri');

        $this->bertindakSebagai(null);
        $this->get(route('courses.index'))->assertOk()->assertSee('Kursus Tayang');
        $this->get(route('courses.show', $this->kursusTayang->slug))->assertOk()->assertSee('Kursus Tayang');
    }

    public function test_halaman_program_tetap_memuat_nama_dan_profil_fasilitator_tanpa_aturan_sembunyi_dari_publik(): void
    {
        $this->nonaktifkanPemilik();

        // U4: pemilik kembali ke "Nonaktifkan" dan tidak menambah aturan sembunyi-dari-publik di L-13.
        $html = $this->bertindakSebagai(null)->get(route('courses.show', $this->kursusTayang->slug))->assertOk()->getContent();

        $this->assertStringContainsString($this->pemilik->name, $html);
        $this->assertStringContainsString('Ahli Pelatihan', $html);
        $this->assertStringContainsString('Biografi fasilitator uji.', $html);
    }

    public function test_peserta_tetap_membuka_kelas_kuis_pre_test_dan_post_test(): void
    {
        $this->nonaktifkanPemilik();

        $this->bertindakSebagai($this->peserta)->get(route('classroom.show', ['course' => $this->kursusTayang->slug]))->assertOk();

        Livewire::actingAs($this->peserta)->test(ClassroomShow::class, ['course' => $this->kursusTayang])->assertSet('isEnrolled', true);

        Livewire::actingAs($this->peserta)->test(QuizPlayer::class, ['lesson' => $this->kuis])->call('startQuiz')->assertOk();
        Livewire::actingAs($this->peserta)->test(PreTestPlayer::class, ['preTest' => $this->kursusTayang->preTest ?? \App\Models\PostTest::where('course_id', $this->kursusTayang->id)->where('type', 'pre_test')->first()])->call('startAttempt')->assertOk();
        Livewire::actingAs($this->peserta)->test(PostTestPlayer::class, ['postTest' => \App\Models\PostTest::where('course_id', $this->kursusTayang->id)->where('type', 'post_test')->first()])->call('startAttempt')->assertOk();
    }

    public function test_sertifikat_peserta_tetap_terverifikasi_di_halaman_publik(): void
    {
        $sertifikat = $this->tambahSertifikat($this->kursusTayang, $this->peserta);
        $this->nonaktifkanPemilik();

        $this->bertindakSebagai(null)->get(route('certificate.validate', $sertifikat->uuid))->assertOk()->assertSee('Kursus Tayang');
        $this->assertSame(1, $this->kursusTayang->enrollments()->count(), 'enrollment tetap');
    }

    // ------------------------------------------------------------------ yang tidak bisa dilakukan instruktur nonaktif

    public function test_instruktur_nonaktif_tidak_bisa_mengelola_kursusnya_policy_mengikuti(): void
    {
        $this->nonaktifkanPemilik();
        $akun = $this->segarkan($this->pemilik);

        foreach (['kursus.ubah-info', 'kursus.kelola-isi', 'kursus.nilai-peserta', 'kursus.usul-harga'] as $gate) {
            $this->assertFalse(\Illuminate\Support\Facades\Gate::forUser($akun)->allows($gate, $this->kursusTayang), $gate);
        }

        $this->assertFalse(\Illuminate\Support\Facades\Gate::forUser($akun)->allows('panel.masuk'));
        $this->assertFalse(\App\Support\Kewenangan::pemilikKursus($akun, $this->kursusTayang));
    }

    public function test_instruktur_nonaktif_tidak_menerima_notifikasi_aplikasi(): void
    {
        $this->nonaktifkanPemilik();
        $nonaktif = $this->segarkan($this->pemilik);

        $this->assertSame([], (new InstructorNewEnrollmentNotification($this->peserta, $this->kursusTayang))->via($nonaktif));
        $this->assertSame([], (new InstructorNewSubmissionNotification(new \stdClass))->via($nonaktif));

        // Instruktur aktif tetap menerimanya.
        $this->assertSame(['database'], (new InstructorNewEnrollmentNotification($this->peserta, $this->kursusTayang))->via($this->lain));
        $this->assertSame(['mail', 'database'], (new InstructorNewSubmissionNotification(new \stdClass))->via($this->lain));

        $nonaktif->notify(new InstructorNewEnrollmentNotification($this->peserta, $this->kursusTayang));
        $this->assertSame(0, $nonaktif->notifications()->count());
        $this->lain->notify(new InstructorNewEnrollmentNotification($this->peserta, $this->kursusTayang));
        $this->assertSame(1, $this->lain->notifications()->count());
    }

    // ------------------------------------------------------------------ admin: penanda dan pemindahan

    public function test_admin_melihat_penanda_instruktur_nonaktif_di_daftar_kursus_dan_instruktur_aktif_tidak(): void
    {
        $this->nonaktifkanPemilik();
        $kursusLain = $this->makeCourse($this->lain, ['title' => 'Kursus Instruktur Aktif', 'slug' => 'kursus-aktif']);

        foreach ([$this->admin, $this->superadmin] as $pelaku) {
            $html = Livewire::actingAs($pelaku)->test(CourseManager::class)->html();

            // Satu penanda per kursus milik instruktur nonaktif (kursus tayang dan kursus draf pembangun data), tidak untuk kursus aktif.
            $this->assertSame(Course::where('instructor_id', $this->pemilik->id)->count(), substr_count($html, 'data-instruktur-nonaktif'));
            $this->assertStringContainsString('Instruktur nonaktif', $html);
        }

        $this->assertNotNull($kursusLain);
    }

    public function test_pilihan_instruktur_hanya_akun_aktif_ditambah_instruktur_saat_ini_yang_nonaktif(): void
    {
        $this->nonaktifkanPemilik();
        $this->nonaktifkanLangsung($this->adminLain);

        // Modal "Buat kursus": akun nonaktif tidak muncul sama sekali.
        $baru = $this->pilihanInstruktur($this->admin);
        $this->assertNotContains($this->pemilik->id, $baru);
        $this->assertNotContains($this->adminLain->id, $baru);
        $this->assertContains($this->lain->id, $baru);
        $this->assertContains($this->admin->id, $baru);
        $this->assertContains($this->superadmin->id, $baru);

        // Mengedit kursus milik instruktur nonaktif: instruktur itu tetap ada di pilihan (dilabeli) supaya formulir tidak rusak.
        $edit = $this->pilihanInstruktur($this->admin, $this->kursusTayang->id);
        $this->assertContains($this->pemilik->id, $edit);
        $this->assertNotContains($this->adminLain->id, $edit, 'akun nonaktif lain tetap tidak muncul');

        $html = Livewire::actingAs($this->admin)->test(CourseManager::class)->call('edit', $this->kursusTayang->id)->html();
        $this->assertStringContainsString($this->pemilik->name.' ('.$this->pemilik->email.') - nonaktif', html_entity_decode($html));
    }

    public function test_edit_kursus_milik_instruktur_nonaktif_tetap_bisa_disimpan_tanpa_memindahkan(): void
    {
        $this->nonaktifkanPemilik();

        Livewire::actingAs($this->admin)->test(CourseManager::class)->call('edit', $this->kursusTayang->id)
            ->set('description', 'Deskripsi diubah admin untuk kursus instruktur nonaktif')->call('store')->assertHasNoErrors();

        $segar = $this->kursusTayang->fresh();
        $this->assertSame('Deskripsi diubah admin untuk kursus instruktur nonaktif', $segar->description);
        $this->assertSame($this->pemilik->id, (int) $segar->instructor_id, 'instruktur tidak berubah');
    }

    public function test_admin_memindahkan_kursus_ke_instruktur_aktif_lewat_kolom_instruktur(): void
    {
        $this->nonaktifkanPemilik();

        Livewire::actingAs($this->admin)->test(CourseManager::class)->call('edit', $this->kursusTayang->id)
            ->set('instructor_id', $this->lain->id)->call('store')->assertHasNoErrors();

        $this->assertSame($this->lain->id, (int) $this->kursusTayang->fresh()->instructor_id);
        $this->assertTrue(\App\Support\Kewenangan::pemilikKursus($this->segarkan($this->lain), $this->kursusTayang->fresh()), 'pemilik baru bisa mengelola');
        $this->assertSame($this->peserta->id, $this->kursusTayang->enrollments()->first()->user_id, 'peserta tetap terdaftar');
    }

    public function test_memilih_instruktur_nonaktif_sebagai_instruktur_baru_ditolak_validasi_tanpa_efek(): void
    {
        $this->nonaktifkanLangsung($this->lain);
        $sebelum = $this->hitungBaris();
        $asli = $this->kursusTayang->instructor_id;

        // Memindahkan ke akun nonaktif: ditolak. Kursus yang sedang diedit atau baru dibuat, sama saja.
        Livewire::actingAs($this->admin)->test(CourseManager::class)->call('edit', $this->kursusTayang->id)
            ->set('instructor_id', $this->lain->id)->call('store')->assertHasErrors(['instructor_id']);
        $this->assertSame($asli, $this->kursusTayang->fresh()->instructor_id);

        Livewire::actingAs($this->admin)->test(CourseManager::class)->call('create')
            ->set('title', 'Kursus Baru Nonaktif')->set('category_id', \App\Models\Category::factory()->create()->id)
            ->set('instructor_id', $this->lain->id)->set('description', 'Deskripsi yang cukup panjang')->set('price', 0)
            ->call('store')->assertHasErrors(['instructor_id']);

        $this->assertFalse(Course::where('title', 'Kursus Baru Nonaktif')->exists());
        // Satu-satunya perubahan: kategori yang dibuat tes ini sendiri untuk formulir.
        $this->assertSame(\Illuminate\Support\Arr::except($sebelum, 'categories'), \Illuminate\Support\Arr::except($this->hitungBaris(), 'categories'));
    }

    public function test_instruktur_nonaktif_tidak_bisa_masuk_jadi_tidak_bisa_mengelola(): void
    {
        $this->nonaktifkanPemilik();

        $this->post('/login', ['email' => $this->pemilik->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->bertindakSebagai($this->segarkan($this->pemilik))->get(route('admin.courses.curriculum', $this->kursusTayang))->assertRedirect(route('login'));
    }

    public function test_aktifkan_kembali_memulihkan_hak_kelola_dan_penanda_hilang(): void
    {
        $this->nonaktifkanPemilik();
        app(PengelolaAkun::class)->aktifkan($this->admin, $this->pemilik);

        $akun = $this->segarkan($this->pemilik);
        $this->assertTrue(\App\Support\Kewenangan::pemilikKursus($akun, $this->kursusTayang));
        $this->assertStringNotContainsString('data-instruktur-nonaktif', Livewire::actingAs($this->admin)->test(CourseManager::class)->html());
    }
}
