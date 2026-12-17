<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseFaqManager;
use App\Livewire\Admin\CourseInstructorProfile;
use App\Livewire\Admin\CourseProgramContent;
use App\Livewire\Admin\CourseTestimonialManager;
use App\Models\Course;
use App\Models\CourseFaq;
use App\Models\CourseModule;
use App\Models\CourseTestimonial;
use App\Models\InstructorProfile;
use App\Models\Lesson;
use App\Support\ProgramContent;
use App\Support\ProgramPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E5): konten halaman program di admin. Halaman publik memakai isian admin lebih dulu dan config sebagai cadangan;
 * hanya admin yang bisa mengubahnya; isinya di-escape; bagian yang kosong disembunyikan rapi.
 */
class CourseProgramContentAdminTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['program_pages.admin_whatsapp' => '', 'tracking.meta.pixel_id' => null]);
    }

    /** Kursus tanpa isi config sendiri (slug tidak ada di config/program_pages.php), dengan satu modul agar halaman terbentuk. */
    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Uji E5', 'slug' => 'kelas-uji-e5', 'price' => 250000, 'description' => 'Deskripsi singkat kelas uji untuk halaman.'], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'v1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course->fresh();
    }

    private function html(Course $course, string $query = ''): string
    {
        return $this->get('/courses/'.$course->slug.$query)->assertOk()->getContent();
    }

    private function png(string $name = 'foto.png', int $kb = 50): UploadedFile
    {
        return UploadedFile::fake()->image($name, 600, 400)->size($kb);
    }

    // ------------------------------------------------------------ Halaman publik: isian admin lebih dulu, config cadangan

    public function test_isian_admin_tampil_dan_mengalahkan_config(): void
    {
        $course = $this->course([
            'headline' => 'Kuasai Dasar K3',
            'target_audience' => ['Supervisor lapangan', 'Petugas K3'],
            'requirements' => ['Laptop atau HP'],
            'includes' => ['Akses materi', 'Kuis per modul'],
            'price_compare' => 400000,
            'price_note' => 'Belum termasuk ujian',
            'page_content' => ['subtitle' => 'Subjudul dari admin.', 'persona_intro' => 'Untuk yang bekerja di lapangan.', 'closing_title' => 'Ayo Mulai K3', 'learn_intro' => 'Pengantar belajar.',
                'learn_cards' => [['title' => 'Kartu Satu', 'text' => 'Isi kartu satu.', 'image' => '', 'image_alt' => 'alt']]],
        ]);

        $html = $this->html($course);

        foreach (['Kuasai Dasar K3', 'Subjudul dari admin.', 'Supervisor lapangan', 'Petugas K3', 'Laptop atau HP', 'Akses materi', 'Kuis per modul', 'Belum termasuk ujian', 'Ayo Mulai K3', 'Kartu Satu', 'Untuk yang bekerja di lapangan.'] as $text) {
            $this->assertStringContainsString($text, $html, $text);
        }
        $this->assertStringContainsString('data-price-compare', $html);
        $this->assertStringContainsString('Rp400.000', $html);
        $this->assertStringContainsString('data-requirements', $html);
        $this->assertStringContainsString('data-section="includes"', $html);
    }

    public function test_isian_admin_untuk_slug_ber_config_mengalahkan_config_dan_kosong_yang_disengaja_menyembunyikan(): void
    {
        // professional-trainer punya config sendiri (headline, persona, kartu materi, ...).
        $course = $this->course(['slug' => 'professional-trainer', 'title' => 'Professional Trainer']);
        $this->assertStringContainsString('Jadi Instruktur Profesional', $this->html($course));

        $course->update(['headline' => 'Judul Baru Admin', 'target_audience' => []]); // judul diganti, persona dikosongkan
        $html = $this->html($course->fresh());

        $this->assertStringContainsString('Judul Baru Admin', $html);
        $this->assertStringNotContainsString('Jadi Instruktur Profesional', $html);
        $this->assertStringNotContainsString('data-section="persona"', $html);     // kosong disengaja: config TIDAK dipakai lagi
        $this->assertStringNotContainsString('Guru &amp; dosen', $html);
    }

    public function test_isian_yang_belum_diisi_tetap_memakai_config(): void
    {
        $course = $this->course(['slug' => 'professional-trainer', 'title' => 'Professional Trainer']);
        $html = $this->html($course);

        $this->assertStringContainsString('Jadi Instruktur Profesional', $html);
        $this->assertStringContainsString('data-section="persona"', $html);
        $this->assertSame('Jadi Instruktur Profesional', ProgramContent::get($course, 'headline'));
    }

    public function test_halaman_rapi_saat_semua_kosong(): void
    {
        $html = $this->html($this->course());

        foreach (['data-section="testimonials"', 'data-section="facilitator"', 'data-section="includes"', 'data-requirements', 'data-price-compare', 'data-price-note', 'Kata Peserta', 'Yang Anda Dapatkan', 'Yang perlu disiapkan'] as $absent) {
            $this->assertStringNotContainsString($absent, $html, $absent);
        }
    }

    public function test_long_description_cadangan_hanya_untuk_kursus_tanpa_isi_sendiri(): void
    {
        $course = $this->course(['long_description' => 'Penjelasan panjang dari admin lama.']);
        $this->assertStringContainsString('Penjelasan panjang dari admin lama.', $this->html($course));

        $course->update(['includes' => ['Akses materi']]); // admin mulai mengisi konten halaman (E5)
        $this->assertStringNotContainsString('Penjelasan panjang dari admin lama.', $this->html($course->fresh()));
    }

    public function test_harga_coret_hanya_bila_lebih_besar_dan_tanpa_promo(): void
    {
        $course = $this->course(['price_compare' => 250000]); // sama dengan harga: bukan harga coret
        $this->assertStringNotContainsString('data-price-compare', $this->html($course));

        $course->update(['price_compare' => 100000]); // lebih kecil: ditolak
        $this->assertStringNotContainsString('data-price-compare', $this->html($course->fresh()));

        $course->update(['price_compare' => 500000]);
        $this->assertStringContainsString('data-price-compare', $this->html($course->fresh()));

        $promo = \App\Models\PromoCode::create(['code' => 'HEMAT', 'slug' => 'hemat-uji', 'name' => 'Hemat', 'is_percentage' => true, 'value' => 10, 'is_active' => true, 'used_count' => 0, 'start_date' => now()->subDay(), 'end_date' => now()->addDay()]);
        $html = $this->html($course->fresh(), '?promo=HEMAT');
        $this->assertStringContainsString('data-price-original', $html);          // promo: harga daftar yang dicoret
        $this->assertStringNotContainsString('data-price-compare', $html);       // tidak dobel coret
    }

    public function test_harga_coret_tidak_tampil_untuk_kelas_gratis(): void
    {
        $course = $this->course(['price' => 0, 'price_compare' => 500000]);

        $this->assertStringNotContainsString('data-price-compare', $this->html($course));
    }

    public function test_video_perkenalan_menjadi_video_kartu_beli_dan_yang_tidak_sah_diabaikan(): void
    {
        $course = $this->course(['intro_video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']);

        $page = new ProgramPage($course->load('modules.lessons'));
        $this->assertSame('dQw4w9WgXcQ', $page->preview['video_id']);
        $this->assertSame('Video perkenalan', $page->preview['title']);
        $this->assertStringContainsString('data-video-id="dQw4w9WgXcQ"', $this->html($course));

        $course->update(['intro_video_url' => 'https://evil.example/video']);
        $this->assertNull((new ProgramPage($course->fresh()->load('modules.lessons')))->preview);
    }

    // ------------------------------------------------------------ FAQ

    public function test_faq_admin_mengalahkan_config_nonaktif_disembunyikan_dan_semua_nonaktif_tanpa_faq(): void
    {
        $course = $this->course();
        CourseFaq::create(['course_id' => $course->id, 'question' => 'Apa itu kelas ini?', 'answer' => 'Kelas e-learning mandiri.', 'sort_order' => 1]);
        CourseFaq::create(['course_id' => $course->id, 'question' => 'Pertanyaan tersembunyi?', 'answer' => 'Rahasia.', 'sort_order' => 0, 'is_active' => false]);

        $html = $this->html($course);
        $this->assertStringContainsString('Apa itu kelas ini?', $html);
        $this->assertStringNotContainsString('Pertanyaan tersembunyi?', $html);
        $this->assertStringNotContainsString('Berapa lama masa akses kelas?', $html); // FAQ config tidak ikut bila ada baris admin

        CourseFaq::where('course_id', $course->id)->update(['is_active' => false]);
        $html = $this->html($course->fresh());
        $this->assertStringNotContainsString('data-section="faq"', $html);
        $this->assertStringNotContainsString('FAQPage', $html);
    }

    public function test_tanpa_baris_faq_admin_memakai_faq_config_dan_json_ld_mengikuti_sumber_yang_sama(): void
    {
        $course = $this->course();
        $html = $this->html($course);
        $this->assertStringContainsString('Berapa lama masa akses kelas?', $html);
        $this->assertStringContainsString('FAQPage', $html);

        CourseFaq::create(['course_id' => $course->id, 'question' => 'Pertanyaan admin?', 'answer' => 'Jawaban <b>admin</b> & lain.']);
        $html = $this->html($course->fresh());
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $ld = json_decode($m[1], true);
        $faqPage = collect($ld)->firstWhere('@type', 'FAQPage');

        $this->assertSame('Pertanyaan admin?', $faqPage['mainEntity'][0]['name']);
        $this->assertSame('Jawaban <b>admin</b> & lain.', $faqPage['mainEntity'][0]['acceptedAnswer']['text']); // teks apa adanya di JSON...
        $this->assertStringNotContainsString('</script><', $m[1]);                                              // ...tetapi tidak bisa menutup <script>
        $this->assertStringContainsString('Jawaban &lt;b&gt;admin&lt;/b&gt; &amp; lain.', $html);              // dan di-escape di HTML
        $this->assertStringNotContainsString('Jawaban <b>admin</b>', $html);
    }

    // ------------------------------------------------------------ Testimoni dan fasilitator

    public function test_testimoni_hanya_tampil_bila_ada_yang_aktif_dan_di_escape(): void
    {
        $course = $this->course();
        $this->assertStringNotContainsString('data-section="testimonials"', $this->html($course));

        CourseTestimonial::create(['course_id' => $course->id, 'name' => '<script>alert(1)</script>Budi', 'role_org' => 'PT <b>Maju</b>', 'quote' => 'Materinya jelas <img src=x onerror=alert(2)>.', 'sort_order' => 0]);
        CourseTestimonial::create(['course_id' => $course->id, 'name' => 'Tersembunyi', 'quote' => 'Tidak tampil.', 'is_active' => false, 'sort_order' => 1]);
        $html = $this->html($course->fresh());

        $this->assertStringContainsString('data-section="testimonials"', $html);
        $this->assertSame(1, substr_count($html, 'data-testimonial'));
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;Budi', $html);
        $this->assertStringNotContainsString('Tidak tampil.', $html);
    }

    public function test_foto_testimoni_lazy_dan_hanya_bila_berkasnya_ada(): void
    {
        $course = $this->course();
        Storage::disk('public')->put('program/'.$course->id.'/testimonials/ada.png', 'x');
        CourseTestimonial::create(['course_id' => $course->id, 'name' => 'Ani', 'quote' => 'Bagus.', 'photo_path' => 'storage/program/'.$course->id.'/testimonials/ada.png', 'sort_order' => 0]);
        CourseTestimonial::create(['course_id' => $course->id, 'name' => 'Beni', 'quote' => 'Bagus juga.', 'photo_path' => 'storage/program/'.$course->id.'/testimonials/hilang.png', 'sort_order' => 1]);

        $html = $this->html($course);

        $this->assertSame(1, substr_count($html, 'testimonials/ada.png'));
        $this->assertStringNotContainsString('hilang.png', $html); // berkas tidak ada: tanpa gambar patah
        $this->assertMatchesRegularExpression('#<img src="[^"]*ada\.png"[^>]*loading="lazy"#', $html);
    }

    public function test_fasilitator_hanya_dari_profil_publik_bukan_bio_atau_avatar_akun(): void
    {
        $course = $this->course();
        $course->instructor->forceFill(['bio' => 'Bio pribadi akun', 'avatar' => 'avatars/pribadi.jpg'])->save();
        $this->assertStringNotContainsString('data-section="facilitator"', $this->html($course));

        InstructorProfile::create(['user_id' => $course->instructor_id, 'title' => 'Master Trainer', 'bio' => "Pengalaman 10 tahun.\nBaris dua <b>x</b>."]);
        $html = $this->html($course->fresh());

        $this->assertStringContainsString('data-section="facilitator"', $html);
        $this->assertStringContainsString($course->instructor->name, $html);
        $this->assertStringContainsString('Master Trainer', $html);
        $this->assertStringContainsString('Pengalaman 10 tahun.<br />', $html);
        $this->assertStringContainsString('Baris dua &lt;b&gt;x&lt;/b&gt;.', $html);
        $this->assertStringNotContainsString('Bio pribadi akun', $html);
        $this->assertStringNotContainsString('avatars/pribadi.jpg', $html);
    }

    public function test_profil_fasilitator_tanpa_isi_tidak_menampilkan_bagian(): void
    {
        $course = $this->course();
        InstructorProfile::create(['user_id' => $course->instructor_id]);

        $this->assertStringNotContainsString('data-section="facilitator"', $this->html($course));
    }

    // ------------------------------------------------------------ Otorisasi: hanya admin

    public function test_non_admin_tidak_bisa_memuat_atau_memakai_komponen_admin_konten(): void
    {
        $course = $this->course();
        $instructor = $course->instructor;
        $student = $this->makeUser('student');

        foreach ([CourseProgramContent::class, CourseFaqManager::class, CourseTestimonialManager::class, CourseInstructorProfile::class] as $component) {
            Livewire::actingAs($instructor)->test($component, ['course' => $course])->assertForbidden();
            Livewire::actingAs($student)->test($component, ['course' => $course])->assertForbidden();
            Livewire::test($component, ['course' => $course])->assertForbidden(); // tamu
        }
    }

    public function test_request_lanjutan_non_admin_juga_ditolak_dan_tidak_mengubah_data(): void
    {
        $course = $this->course();
        $admin = $this->makeUser('admin');
        $instructor = $course->instructor;

        // Komponen dimuat sebagai admin, lalu sesi berpindah ke instruktur: request lanjutan (bukan hanya muat awal) tetap 403.
        $component = Livewire::actingAs($admin)->test(CourseProgramContent::class, ['course' => $course])->set('headline', 'Dari admin');
        $component->call('save');
        $this->assertSame('Dari admin', $course->fresh()->headline);

        $component->set('headline', 'Diretas'); // masih sebagai admin, belum disimpan
        $this->actingAs($instructor);
        $component->call('save')->assertForbidden(); // request lanjutan oleh non-admin
        $this->assertSame('Dari admin', $course->fresh()->headline);
    }

    public function test_halaman_edit_menampilkan_blok_konten_hanya_untuk_admin(): void
    {
        $course = $this->course();
        $admin = $this->makeUser('admin');

        $adminHtml = $this->actingAs($admin)->get(route('admin.courses.edit', $course))->assertOk()->getContent();
        foreach (['data-admin-program-content', 'data-admin-faq', 'data-admin-testimonials', 'data-admin-instructor-profile'] as $marker) {
            $this->assertStringContainsString($marker, $adminHtml, $marker);
        }

        $this->app['auth']->forgetGuards();
        $instructorHtml = $this->actingAs($course->instructor)->get(route('admin.courses.edit', $course))->assertOk()->getContent();
        foreach (['data-admin-program-content', 'data-admin-faq', 'data-admin-testimonials', 'data-admin-instructor-profile'] as $marker) {
            $this->assertStringNotContainsString($marker, $instructorHtml, $marker);
        }
    }

    // ------------------------------------------------------------ Form isi halaman

    public function test_form_diisi_dengan_nilai_yang_tampil_dan_simpan_tanpa_ubah_tidak_menulis_apa_pun(): void
    {
        $course = $this->course(['slug' => 'professional-trainer', 'title' => 'Professional Trainer']);
        $admin = $this->makeUser('admin');

        $component = Livewire::actingAs($admin)->test(CourseProgramContent::class, ['course' => $course]);
        $component->assertSet('headline', 'Jadi Instruktur Profesional')->assertSet('target_audience', ['Guru & dosen', 'Trainer & coach', 'HR / L&D internal', 'Praktisi & mentor']);
        $component->call('save')->assertHasNoErrors();

        $fresh = $course->fresh();
        $this->assertNull($fresh->headline);          // tidak berbeda dari config: tetap mengikuti config
        $this->assertNull($fresh->target_audience);
        $this->assertNull($fresh->page_content);
        $this->assertNull($fresh->price_compare);
    }

    public function test_perubahan_disimpan_dan_dikosongkan_menjadi_kosong_yang_disengaja(): void
    {
        $course = $this->course(['slug' => 'professional-trainer', 'title' => 'Professional Trainer']);
        $admin = $this->makeUser('admin');

        Livewire::actingAs($admin)->test(CourseProgramContent::class, ['course' => $course])
            ->set('headline', 'Judul Admin')
            ->set('subtitle', '')                       // dikosongkan padahal config punya isi
            ->set('closing_title', 'Penutup Admin')
            ->set('target_audience', ['Satu', 'Dua', ''])
            ->set('includes', ['Akses materi'])
            ->call('save')->assertHasNoErrors();

        $fresh = $course->fresh();
        $this->assertSame('Judul Admin', $fresh->headline);
        $this->assertSame(['Satu', 'Dua'], $fresh->target_audience);
        $this->assertSame(['Akses materi'], $fresh->includes);
        $this->assertSame('', $fresh->page_content['subtitle']);
        $this->assertSame('Penutup Admin', $fresh->page_content['closing_title']);
        $this->assertArrayNotHasKey('learn_intro', $fresh->page_content); // tidak diubah: tetap config

        // Halaman: subjudul config tidak tampil lagi (kosong disengaja) dan jatuh ke deskripsi kursus.
        $html = $this->html($fresh);
        $this->assertStringNotContainsString('Kuasai cara menyusun program', $html);
        $this->assertStringContainsString('Penutup Admin', $html);
    }

    public function test_kembali_ke_isi_bawaan_menghapus_semua_isian_dan_unggahan(): void
    {
        $course = $this->course();
        $admin = $this->makeUser('admin');

        $component = Livewire::actingAs($admin)->test(CourseProgramContent::class, ['course' => $course])
            ->set('headline', 'Judul')->set('price_note', 'Catatan')->set('uploads.persona_photo', $this->png())->call('save');
        $path = $course->fresh()->page_content['persona_photo'];
        Storage::disk('public')->assertExists(substr($path, 8));

        $component->call('resetToDefaults');

        $fresh = $course->fresh();
        $this->assertNull($fresh->headline);
        $this->assertNull($fresh->page_content);
        $this->assertNull($fresh->price_note);
        Storage::disk('public')->assertMissing(substr($path, 8));
    }

    public function test_validasi_frasa_terlarang_penyangkalan_lolos_dan_batas_panjang(): void
    {
        $course = $this->course();
        $admin = $this->makeUser('admin');
        $component = Livewire::actingAs($admin)->test(CourseProgramContent::class, ['course' => $course]);

        $component->set('subtitle', 'Ikuti sesi live bersama trainer setiap minggu.')->call('save')->assertHasErrors('subtitle');
        $component->set('subtitle', 'Dapatkan sertifikat kompetensi BNSP langsung.')->call('save')->assertHasErrors('subtitle');
        $component->set('subtitle', 'Belajar mandiri, tanpa sesi live.')->call('save')->assertHasNoErrors('subtitle'); // penyangkalan lolos
        $component->set('includes', ['Bonus 16 JPL pelatihan'])->call('save')->assertHasErrors('includes.0');
        $component->set('includes', [])->set('headline', str_repeat('x', 161))->call('save')->assertHasErrors('headline');
        $component->set('headline', 'ok')->set('certification_lines', ['Sesi live bersama trainer'])->call('save')->assertHasNoErrors('certification_lines.0'); // baris BNSP memang boleh
    }

    public function test_validasi_harga_video_jadwal(): void
    {
        $course = $this->course();
        $component = Livewire::actingAs($this->makeUser('admin'))->test(CourseProgramContent::class, ['course' => $course]);

        $component->set('price_compare', '-5')->call('save')->assertHasErrors('price_compare');
        $component->set('price_compare', 'abc')->call('save')->assertHasErrors('price_compare');
        $component->set('price_compare', '')->set('intro_video_url', 'https://evil.example/x')->call('save')->assertHasErrors('intro_video_url');
        $component->set('intro_video_url', 'https://youtu.be/dQw4w9WgXcQ')->set('seats_left', '1.5')->call('save')->assertHasErrors('seats_left');
        $component->set('seats_left', '12')->set('next_batch_at', '2027-01-15T09:00')->call('save')->assertHasNoErrors();

        $fresh = $course->fresh();
        $this->assertSame(12, $fresh->seats_left);
        $this->assertSame('2027-01-15 09:00', $fresh->next_batch_at->format('Y-m-d H:i'));
        $this->assertSame('https://youtu.be/dQw4w9WgXcQ', $fresh->intro_video_url);
    }

    public function test_unggahan_gambar_hanya_jpg_png_webp_maks_1mb_dan_berkas_lama_dihapus(): void
    {
        $course = $this->course();
        $component = Livewire::actingAs($this->makeUser('admin'))->test(CourseProgramContent::class, ['course' => $course]);

        $component->set('uploads.persona_photo', UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml'))->call('save')->assertHasErrors('uploads.persona_photo');
        $component->set('uploads.persona_photo', UploadedFile::fake()->create('x.pdf', 5, 'application/pdf'))->call('save')->assertHasErrors('uploads.persona_photo');
        $component->set('uploads.persona_photo', $this->png('besar.png', 1500))->call('save')->assertHasErrors('uploads.persona_photo');
        $this->assertNull($course->fresh()->page_content);

        $component->set('uploads.persona_photo', $this->png('satu.png'))->call('save')->assertHasNoErrors();
        $first = $course->fresh()->page_content['persona_photo'];
        $this->assertStringStartsWith('storage/program/'.$course->id.'/', $first);
        Storage::disk('public')->assertExists(substr($first, 8));

        // Diganti: berkas lama dihapus.
        $component->set('target_audience', ['Guru'])->set('uploads.persona_photo', UploadedFile::fake()->image('dua.jpg', 300, 200)->size(40))->call('save')->assertHasNoErrors();
        $second = $course->fresh()->page_content['persona_photo'];
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing(substr($first, 8));
        Storage::disk('public')->assertExists(substr($second, 8));
        $this->assertStringContainsString(substr($second, 8), $this->html($course->fresh())); // tampil di halaman (bagian persona)

        // Dihapus: kosong yang disengaja dan berkas hilang.
        $component->call('removeImage', 'persona_photo')->call('save');
        $this->assertSame('', $course->fresh()->page_content['persona_photo']);
        Storage::disk('public')->assertMissing(substr($second, 8));
    }

    public function test_aset_config_tidak_pernah_dihapus_saat_gambar_diganti(): void
    {
        $course = $this->course(['slug' => 'professional-trainer', 'title' => 'Professional Trainer']);
        $asset = public_path('images/program/professional-trainer/poster.webp');
        $existed = is_file($asset);
        @mkdir(dirname($asset), 0777, true);
        file_put_contents($asset, 'aset-config');

        try {
            Livewire::actingAs($this->makeUser('admin'))->test(CourseProgramContent::class, ['course' => $course])
                ->set('uploads.preview_poster', $this->png())->call('save')->assertHasNoErrors();

            $this->assertFileExists($asset); // aset berkas milik config tidak disentuh
        } finally {
            if (! $existed) {
                @unlink($asset);
            }
        }
    }

    public function test_jalur_gambar_dari_klien_tidak_dipercaya(): void
    {
        $course = $this->course();
        $other = $this->makeCourse(null, ['slug' => 'kursus-lain', 'title' => 'Kursus Lain']);
        $component = Livewire::actingAs($this->makeUser('admin'))->test(CourseProgramContent::class, ['course' => $course]);

        $component->set('persona_photo', 'images/../.env')
            ->set('class_screenshot', 'storage/program/'.$other->id.'/milik-lain.png')
            ->set('preview_poster', 'index.php')
            ->call('addCard')->set('learn_cards.0.title', 'A')->set('learn_cards.0.text', 'Isi A')->set('learn_cards.0.image', '../../etc/passwd')
            ->call('save')->assertHasNoErrors();

        $content = $course->fresh()->page_content;
        $this->assertSame('', $content['persona_photo'] ?? '');
        $this->assertSame('', $content['class_screenshot'] ?? '');
        $this->assertSame('', $content['preview_poster'] ?? '');
        $this->assertSame('', $content['learn_cards'][0]['image']);
    }

    public function test_kartu_materi_maksimal_enam_dan_kartu_kosong_dibuang(): void
    {
        $course = $this->course();
        $component = Livewire::actingAs($this->makeUser('admin'))->test(CourseProgramContent::class, ['course' => $course]);

        for ($i = 0; $i < 8; $i++) {
            $component->call('addCard');
        }
        $component->assertCount('learn_cards', 6);

        $component->set('learn_cards.0.title', 'A')->set('learn_cards.0.text', 'Isi A')->call('save')->assertHasNoErrors();

        $cards = $course->fresh()->page_content['learn_cards'];
        $this->assertCount(1, $cards);
        $this->assertSame('A', $cards[0]['title']);
        $this->assertSame('A', $cards[0]['image_alt']); // alt jatuh ke judul bila kosong
    }

    // ------------------------------------------------------------ FAQ manager

    public function test_faq_disimpan_berurutan_diurut_ulang_dan_dihapus(): void
    {
        $course = $this->course();
        $component = Livewire::actingAs($this->makeUser('admin'))->test(CourseFaqManager::class, ['course' => $course]);

        $component->call('addRow')->call('addRow')->call('addRow')
            ->set('rows.0.question', 'Satu?')->set('rows.0.answer', 'Jawab satu.')
            ->set('rows.1.question', 'Dua?')->set('rows.1.answer', 'Jawab dua.')
            ->set('rows.2.question', 'Tiga?')->set('rows.2.answer', 'Jawab tiga.')
            ->call('save')->assertHasNoErrors();
        $this->assertSame(['Satu?', 'Dua?', 'Tiga?'], $course->faqs()->pluck('question')->all());

        $component->call('moveDown', 0)->call('save'); // Dua, Satu, Tiga
        $this->assertSame(['Dua?', 'Satu?', 'Tiga?'], $course->faqs()->pluck('question')->all());

        $component->call('removeRow', 1)->call('save'); // Satu dihapus
        $this->assertSame(['Dua?', 'Tiga?'], $course->faqs()->pluck('question')->all());
    }

    public function test_faq_wajib_isi_frasa_terlarang_dan_id_milik_kursus_lain_tidak_dipercaya(): void
    {
        $course = $this->course();
        $other = $this->makeCourse(null, ['slug' => 'kursus-lain', 'title' => 'Kursus Lain']);
        $foreign = CourseFaq::create(['course_id' => $other->id, 'question' => 'Milik lain?', 'answer' => 'Jangan diubah.']);
        $component = Livewire::actingAs($this->makeUser('admin'))->test(CourseFaqManager::class, ['course' => $course]);

        $component->call('addRow')->call('save')->assertHasErrors(['rows.0.question', 'rows.0.answer']);
        $component->set('rows.0.question', 'Ada sesi live?')->set('rows.0.answer', 'Ya, ada sesi live bersama trainer.')->call('save')->assertHasErrors('rows.0.answer');

        // Klien memalsukan id baris milik kursus lain: tidak mengubahnya, hanya membuat baris baru untuk kursus ini.
        $component->set('rows.0.answer', 'Tidak ada, belajar mandiri.')->set('rows.0.id', $foreign->id)->call('save')->assertHasNoErrors();
        $this->assertSame('Milik lain?', $foreign->fresh()->question);
        $this->assertSame('Jangan diubah.', $foreign->fresh()->answer);
        $this->assertSame(1, $course->faqs()->count());
        $this->assertSame(1, CourseFaq::where('course_id', $other->id)->count());
    }

    public function test_muat_faq_bawaan_menyalin_config_hanya_bila_belum_ada_baris(): void
    {
        $course = $this->course();
        $component = Livewire::actingAs($this->makeUser('admin'))->test(CourseFaqManager::class, ['course' => $course]);

        $component->call('loadDefaults');
        $questions = array_column($component->get('rows'), 'question');
        $this->assertContains('Berapa lama masa akses kelas?', $questions);
        $this->assertNotContains('Apakah saya langsung mendapat sertifikat BNSP?', $questions); // hanya untuk kursus bertautan BNSP

        $count = count($questions);
        $component->call('loadDefaults');
        $this->assertCount($count, $component->get('rows')); // tidak menggandakan
    }

    // ------------------------------------------------------------ Testimoni manager

    public function test_testimoni_disimpan_dengan_foto_dan_validasi_unggahan(): void
    {
        $course = $this->course();
        $component = Livewire::actingAs($this->makeUser('admin'))->test(CourseTestimonialManager::class, ['course' => $course]);

        $component->call('addRow')->set('rows.0.name', 'Ani')->set('rows.0.quote', 'Sangat membantu.')
            ->set('photos.0', UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml'))->call('save')->assertHasErrors('photos.0');
        $component->set('photos.0', $this->png('besar.png', 1500))->call('save')->assertHasErrors('photos.0');
        $this->assertSame(0, CourseTestimonial::count());

        $component->set('photos.0', $this->png('ani.png'))->call('save')->assertHasNoErrors();
        $row = CourseTestimonial::firstOrFail();
        $this->assertStringStartsWith('storage/program/'.$course->id.'/testimonials/', $row->photo_path);
        Storage::disk('public')->assertExists(substr($row->photo_path, 8));
    }

    public function test_testimoni_wajib_nama_dan_isi_dan_hapus_membuang_foto(): void
    {
        $course = $this->course();
        $component = Livewire::actingAs($this->makeUser('admin'))->test(CourseTestimonialManager::class, ['course' => $course]);

        $component->call('addRow')->call('save')->assertHasErrors(['rows.0.name', 'rows.0.quote']);

        $component->set('rows.0.name', 'Ani')->set('rows.0.quote', 'Bagus.')->set('photos.0', $this->png())->call('save')->assertHasNoErrors();
        $path = CourseTestimonial::firstOrFail()->photo_path;
        Storage::disk('public')->assertExists(substr($path, 8));

        $component->call('removeRow', 0)->call('save');
        $this->assertSame(0, CourseTestimonial::count());
        Storage::disk('public')->assertMissing(substr($path, 8));
    }

    public function test_jalur_foto_dan_id_dari_klien_tidak_dipercaya(): void
    {
        $course = $this->course();
        $other = $this->makeCourse(null, ['slug' => 'kursus-lain', 'title' => 'Kursus Lain']);
        Storage::disk('public')->put('program/'.$other->id.'/testimonials/milik-lain.png', 'x');
        $foreign = CourseTestimonial::create(['course_id' => $other->id, 'name' => 'Lain', 'quote' => 'Milik kursus lain.', 'photo_path' => 'storage/program/'.$other->id.'/testimonials/milik-lain.png']);
        $component = Livewire::actingAs($this->makeUser('admin'))->test(CourseTestimonialManager::class, ['course' => $course]);

        // Baris baru dengan jalur foto & id palsu menunjuk milik kursus lain.
        $component->call('addRow')->set('rows.0.name', 'Ani')->set('rows.0.quote', 'Bagus.')
            ->set('rows.0.photo_path', $foreign->photo_path)->set('rows.0.id', $foreign->id)->call('save')->assertHasNoErrors();

        $mine = CourseTestimonial::where('course_id', $course->id)->firstOrFail();
        $this->assertNull($mine->photo_path);                                  // jalur palsu diabaikan
        $this->assertSame('Milik kursus lain.', $foreign->fresh()->quote);      // baris kursus lain tidak berubah
        Storage::disk('public')->assertExists('program/'.$other->id.'/testimonials/milik-lain.png');
    }

    // ------------------------------------------------------------ Profil fasilitator

    public function test_profil_fasilitator_disimpan_untuk_instruktur_kursus_dengan_foto(): void
    {
        $course = $this->course();
        $component = Livewire::actingAs($this->makeUser('admin'))->test(CourseInstructorProfile::class, ['course' => $course]);

        $component->set('title', 'Master Trainer')->set('bio', 'Pengalaman 10 tahun.')->set('photo', $this->png('foto.png'))->call('save')->assertHasNoErrors();

        $profile = InstructorProfile::where('user_id', $course->instructor_id)->firstOrFail();
        $this->assertSame('Master Trainer', $profile->title);
        $this->assertStringStartsWith('storage/program/instructors/', $profile->photo_path);
        Storage::disk('public')->assertExists(substr($profile->photo_path, 8));

        $old = $profile->photo_path;
        $component->call('removePhoto')->call('save');
        $this->assertNull($profile->fresh()->photo_path);
        Storage::disk('public')->assertMissing(substr($old, 8));
    }

    public function test_profil_fasilitator_validasi_frasa_terlarang_dan_foto(): void
    {
        $course = $this->course();
        $component = Livewire::actingAs($this->makeUser('admin'))->test(CourseInstructorProfile::class, ['course' => $course]);

        $component->set('bio', 'Memimpin sesi live setiap minggu.')->call('save')->assertHasErrors('bio');
        $component->set('bio', 'ok')->set('photo', UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml'))->call('save')->assertHasErrors('photo');
        $this->assertSame(0, InstructorProfile::count());
    }

    // ------------------------------------------------------------ Migrasi aditif

    public function test_kolom_dan_tabel_baru_aditif_dan_nullable(): void
    {
        foreach (['headline', 'target_audience', 'requirements', 'includes', 'price_compare', 'price_note', 'intro_video_url', 'next_batch_at', 'seats_left', 'page_content'] as $column) {
            $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('courses', $column), $column);
        }
        $course = $this->course();
        foreach (['headline', 'target_audience', 'requirements', 'includes', 'price_compare', 'page_content', 'seats_left'] as $column) {
            $this->assertNull($course->{$column}, $column); // kursus lama tidak berubah
        }
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('course_faqs'));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('course_testimonials'));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('instructor_profiles'));
    }
}
