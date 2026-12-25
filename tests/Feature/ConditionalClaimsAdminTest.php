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
use App\Models\Lesson;
use App\Rules\NoForbiddenClaims;
use App\Support\ProgramClaims;
use App\Support\ProgramPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E5), audit #31:
 *  - E5-1: FAQ bawaan program BNSP bisa dimuat lalu disimpan dari admin, dan hanya tampil di kursus bertautan BNSP;
 *  - keputusan pemilik 17 Des 2026 (bagian 3.1): klaim "sertifikat 2 halaman", "bonus", "kode potongan/diskon/alumni"
 *    diblokir otomatis di semua teks bebas admin selama kondisinya belum terpenuhi, dengan pesan yang menyebut alasan;
 *  - MINOR: berkas gambar baru dihapus saat Simpan, bukan saat klik Hapus.
 */
class ConditionalClaimsAdminTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const BNSP_URL = 'https://trilogikaedutama.id/pelatihan-dan-sertifikasi/professional-trainer';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config([
            'program_pages.admin_whatsapp' => '', 'tracking.meta.pixel_id' => null,
            'program_pages.certificate_two_pages' => false, 'program_pages.alumni_codes_redeemable' => false,
        ]);
    }

    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Uji Klaim', 'slug' => 'kelas-uji-klaim', 'price' => 250000, 'description' => 'Deskripsi singkat kelas uji untuk halaman.'], $attributes));
        $this->addLesson($course, ['type' => 'video']);

        return $course->fresh();
    }

    private function addLesson(Course $course, array $attributes = []): Lesson
    {
        $module = CourseModule::firstOrCreate(['course_id' => $course->id, 'title' => 'Modul 1'], ['order' => 1]);

        return Lesson::create(array_merge(['module_id' => $module->id, 'title' => 'Pelajaran', 'slug' => 'p-'.uniqid(), 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1], $attributes));
    }

    private function admin(): \App\Models\User
    {
        return $this->makeUser('admin');
    }

    /** @return array<string, array{0: string, 1: string}> kunci => [teks, alasan galat yang diharapkan] */
    public static function claimSamples(): array
    {
        $twoPages = "Klaim 'sertifikat 2 halaman' baru boleh ditulis setelah sertifikat e-learning 2 halaman (E12) aktif.";
        $bonus = "Klaim 'bonus' baru boleh ditulis setelah pelajaran bonus terbit di kursus ini.";
        $code = "Klaim 'kode potongan/diskon alumni' baru boleh ditulis setelah kode alumni bisa ditukar di checkout (E13).";

        return [
            '2 halaman' => ['Dapatkan Sertifikat 2 halaman setelah lulus', $twoPages],
            'dua halaman' => ['Sertifikat penyelesaian ber-QR dua halaman', $twoPages],
            '(2 halaman) bergaya kartu' => ['Sertifikat penyelesaian ber-QR (2 halaman)', $twoPages],
            '2 halaman sebelum sertifikat' => ['Berkas 2 halaman berupa sertifikat penyelesaian', $twoPages],
            'bonus' => ['Bonus template dokumen pelatihan', $bonus],
            'bonus huruf besar' => ['DAPAT BONUS TEMPLATE', $bonus],
            'bonusnya' => ['Bonusnya lengkap sekali', $bonus],
            'kode potongan' => ['Pakai kode potongan 20% untuk alumni', $code],
            'kode diskon' => ['Ada Kode Diskon khusus', $code],
            'kode alumni' => ['Masukkan kode alumni di checkout', $code],
            'potongan alumni' => ['Nikmati potongan alumni 15%', $code],
            'diskon alumni' => ['Diskon alumni untuk program BNSP', $code],
        ];
    }

    private function messageFor(string $text, int|array|null $courseIds = null, array $rule = []): ?string
    {
        $validator = Validator::make(['t' => $text], ['t' => [new NoForbiddenClaims($courseIds, ...$rule)]]);

        return $validator->fails() ? $validator->errors()->first('t') : null;
    }

    // ------------------------------------------------------------ Aturan: tiap pola ditolak lalu diterima

    #[DataProvider('claimSamples')]
    public function test_tiap_pola_ditolak_dengan_alasan_saat_syarat_belum_terpenuhi(string $text, string $reason): void
    {
        $course = $this->course();

        $this->assertSame($reason, $this->messageFor($text, $course->id), $text);
    }

    public function test_sertifikat_2_halaman_diterima_setelah_e12_aktif(): void
    {
        config(['program_pages.certificate_two_pages' => true]);

        foreach (['Dapatkan Sertifikat 2 halaman', 'Sertifikat dua halaman ber-QR', 'Berkas 2 halaman berupa sertifikat'] as $text) {
            $this->assertNull($this->messageFor($text, $this->course(['slug' => 'k-'.md5($text)])->id), $text);
        }
    }

    public function test_dua_halaman_yang_tidak_terkait_sertifikat_tidak_diblokir(): void
    {
        $id = $this->course()->id;

        foreach (['Modul PDF 2 halaman per bab', 'Lembar kerja dua halaman', 'Baca 2 halaman sehari. Sertifikat diberikan setelah lulus'] as $text) {
            $this->assertNull($this->messageFor($text, $id), $text);
        }
    }

    public function test_bonus_diterima_hanya_bila_kursus_punya_pelajaran_bonus(): void
    {
        $course = $this->course();
        $other = $this->course(['slug' => 'kursus-lain-bonus']);
        $this->addLesson($other, ['is_bonus' => true, 'slug' => 'bonus-lain']);

        // Bonus di kursus LAIN tidak membuka kursus ini.
        $this->assertNotNull($this->messageFor('Bonus template dokumen', $course->id));

        $this->addLesson($course, ['is_bonus' => true, 'slug' => 'bonus-ini']);
        $this->assertNull($this->messageFor('Bonus template dokumen', $course->id));
        $this->assertNull($this->messageFor('Bonus template dokumen', $other->id));
    }

    public function test_tanpa_kursus_bonus_dianggap_belum_ada(): void
    {
        $this->assertNotNull($this->messageFor('Ada bonus template'));
        $this->assertFalse(ProgramClaims::everyCourseHasBonus(null));
        $this->assertFalse(ProgramClaims::everyCourseHasBonus([]));
    }

    public function test_bentuk_penyangkalan_lolos(): void
    {
        $id = $this->course()->id;

        foreach (['Kelas ini tanpa bonus', 'Tidak ada bonus pada kelas ini', 'Ini bukan bonus', 'Tanpa kode potongan', 'Tidak ada kode alumni'] as $text) {
            $this->assertNull($this->messageFor($text, $id), $text);
        }
    }

    public function test_kode_alumni_diterima_setelah_dapat_ditukar(): void
    {
        config(['program_pages.alumni_codes_redeemable' => true]);
        $id = $this->course()->id;

        foreach (['Pakai kode potongan 20%', 'Kode diskon alumni', 'Masukkan kode alumni', 'Potongan alumni 15%'] as $text) {
            $this->assertNull($this->messageFor($text, $id), $text);
        }
    }

    public function test_teks_biasa_tetap_lolos_dan_frasa_terlarang_lama_tetap_ditolak(): void
    {
        $id = $this->course()->id;

        $this->assertNull($this->messageFor('Belajar mandiri lewat video, PDF, dan kuis.', $id));
        $this->assertStringContainsString('sesi live', (string) $this->messageFor('Ada sesi live bersama trainer', $id));
        // Mode "hanya bersyarat" tidak memeriksa frasa BNSP (dipakai untuk pertanyaan FAQ dan testimoni).
        $this->assertNull($this->messageFor('Apakah ada sesi live?', $id, ['conditionalOnly' => true]));
        $this->assertNotNull($this->messageFor('Apakah ada bonus?', $id, ['conditionalOnly' => true]));
    }

    public function test_pengecualian_per_klaim_dan_semua_pola_valid(): void
    {
        $id = $this->course()->id;

        $this->assertNull($this->messageFor('Bonus template', $id, ['except' => ['bonus']]));
        $this->assertNotNull($this->messageFor('Kode alumni', $id, ['except' => ['bonus']]));

        foreach (ProgramClaims::blockedClaims(null) as $claim) {
            $this->assertNotFalse(@preg_match('/'.$claim['pattern'].'/iu', ''), $claim['pattern']);
        }
        $this->assertSame(['two_pages', 'bonus', 'alumni_code'], array_keys(ProgramClaims::blockedClaims(null)));
    }

    // ------------------------------------------------------------ Berlaku untuk semua teks bebas admin (halaman program)

    /** @return array<string, array{0: string, 1: mixed, 2: string}> nama bidang di Livewire => nilai uji, kunci galat */
    public static function programFields(): array
    {
        return [
            'headline' => ['headline', 'Judul dengan bonus', 'headline'],
            'subtitle' => ['subtitle', 'Dapat sertifikat 2 halaman', 'subtitle'],
            'learn_intro' => ['learn_intro', 'Pengantar dengan kode alumni', 'learn_intro'],
            'persona_intro' => ['persona_intro', 'Untuk alumni dengan potongan alumni', 'persona_intro'],
            'closing_title' => ['closing_title', 'Ambil bonusnya', 'closing_title'],
            'price_note' => ['price_note', 'Pakai kode diskon', 'price_note'],
            'persona_photo_alt' => ['persona_photo_alt', 'Foto bonus', 'persona_photo_alt'],
            'class_screenshot_alt' => ['class_screenshot_alt', 'Sertifikat 2 halaman', 'class_screenshot_alt'],
            'target_audience' => ['target_audience', ['Peserta bonus'], 'target_audience.0'],
            'requirements' => ['requirements', ['Siapkan kode alumni'], 'requirements.0'],
            'includes' => ['includes', ['Bonus template'], 'includes.0'],
            'kartu judul' => ['learn_cards', [['title' => 'Bonus', 'text' => 'Isi', 'image' => '', 'image_alt' => '']], 'learn_cards.0.title'],
            'kartu teks' => ['learn_cards', [['title' => 'Judul', 'text' => 'Dapat kode potongan', 'image' => '', 'image_alt' => '']], 'learn_cards.0.text'],
            'kartu alt' => ['learn_cards', [['title' => 'Judul', 'text' => 'Isi', 'image' => '', 'image_alt' => 'Sertifikat dua halaman']], 'learn_cards.0.image_alt'],
        ];
    }

    #[DataProvider('programFields')]
    public function test_halaman_program_menolak_klaim_bersyarat_di_setiap_teks_bebas(string $field, mixed $value, string $errorKey): void
    {
        $course = $this->course();
        $component = Livewire::actingAs($this->admin())->test(CourseProgramContent::class, ['course' => $course]);

        $component->set($field, $value)->call('save')->assertHasErrors($errorKey);
        $this->assertNull($course->fresh()->headline);
        $this->assertNull($course->fresh()->page_content);
    }

    public function test_halaman_program_menerima_klaim_setelah_syaratnya_terpenuhi(): void
    {
        config(['program_pages.certificate_two_pages' => true, 'program_pages.alumni_codes_redeemable' => true]);
        $course = $this->course();
        $this->addLesson($course, ['is_bonus' => true, 'slug' => 'bonus-halaman']);

        $component = Livewire::actingAs($this->admin())->test(CourseProgramContent::class, ['course' => $course]);
        $component->set('headline', 'Kelas dengan bonus')->set('subtitle', 'Sertifikat 2 halaman dan kode alumni')
            ->set('includes', ['Bonus template'])->call('save')->assertHasNoErrors();

        $this->assertSame('Kelas dengan bonus', $course->fresh()->headline);
    }

    public function test_baris_klaim_program_bnsp_tetap_bebas_dan_teks_rincian_bonus_mengikuti_tampilannya(): void
    {
        $course = $this->course();
        $component = Livewire::actingAs($this->admin())->test(CourseProgramContent::class, ['course' => $course]);

        // certification_lines memang membicarakan program BNSP terpisah: pengecualian lama tetap berlaku.
        $component->set('certification_lines', ['Sesi live + sertifikat 2 halaman + bonus + kode alumni'])->call('save')->assertHasNoErrors();

        // Rincian bonus hanya tampil bila ada pelajaran bonus, jadi kata "bonus" di sana tidak dipersoalkan; klaim lain tetap.
        $component->set('class_bonus_text', 'Bonus template: program pelatihan')->call('save')->assertHasNoErrors();
        $component->set('class_bonus_text', 'Bonus plus kode alumni')->call('save')->assertHasErrors('class_bonus_text');
    }

    public function test_isi_bawaan_config_yang_tampil_di_form_tetap_bisa_disimpan_tanpa_pelajaran_bonus(): void
    {
        $course = $this->course(['slug' => 'professional-trainer', 'title' => 'Professional Trainer']);
        $component = Livewire::actingAs($this->admin())->test(CourseProgramContent::class, ['course' => $course]);

        $component->set('price_note', 'Belum termasuk ujian')->call('save')->assertHasNoErrors();
    }

    // ------------------------------------------------------------ FAQ

    public function test_faq_pertanyaan_dan_jawaban_menolak_klaim_bersyarat_dan_pertanyaan_boleh_menanyakan_hal_terlarang(): void
    {
        $course = $this->course();
        $component = Livewire::actingAs($this->admin())->test(CourseFaqManager::class, ['course' => $course]);

        $component->call('addRow')->set('rows.0.question', 'Apakah ada bonus?')->set('rows.0.answer', 'Belajar mandiri saja.')
            ->call('save')->assertHasErrors('rows.0.question');
        $component->set('rows.0.question', 'Ada kode diskon?')->call('save')->assertHasErrors('rows.0.question');
        $component->set('rows.0.question', 'Apakah ada sesi live?')->set('rows.0.answer', 'Dapat sertifikat 2 halaman.')
            ->call('save')->assertHasErrors('rows.0.answer');
        $component->set('rows.0.answer', 'Ada bonus template.')->call('save')->assertHasErrors('rows.0.answer');
        $component->set('rows.0.answer', 'Gunakan kode alumni di checkout.')->call('save')->assertHasErrors('rows.0.answer');

        // Pertanyaan tentang sesi live tetap boleh; jawabannya penyangkalan.
        $component->set('rows.0.answer', 'Tidak. Ini kelas mandiri tanpa jadwal live.')->call('save')->assertHasNoErrors();
        $this->assertSame(1, $course->faqs()->count());
    }

    public function test_faq_diterima_setelah_syarat_terpenuhi(): void
    {
        config(['program_pages.certificate_two_pages' => true, 'program_pages.alumni_codes_redeemable' => true]);
        $course = $this->course();
        $this->addLesson($course, ['is_bonus' => true, 'slug' => 'bonus-faq']);
        $component = Livewire::actingAs($this->admin())->test(CourseFaqManager::class, ['course' => $course]);

        $component->call('addRow')->set('rows.0.question', 'Apa saja bonusnya?')->set('rows.0.answer', 'Template, dan kode alumni untuk sertifikat 2 halaman.')
            ->call('save')->assertHasNoErrors();
    }

    // ------------------------------------------------------------ E5-1: FAQ bawaan program BNSP

    public function test_muat_faq_bawaan_pada_kursus_bertautan_bnsp_lalu_simpan_tanpa_galat(): void
    {
        $course = $this->course(['related_certification_url' => self::BNSP_URL]);
        $component = Livewire::actingAs($this->admin())->test(CourseFaqManager::class, ['course' => $course]);

        $component->call('loadDefaults');
        $rows = $component->get('rows');
        $bnsp = collect($rows)->firstWhere('question', 'Apakah saya langsung mendapat sertifikat BNSP?');
        $this->assertNotNull($bnsp);
        $this->assertTrue($bnsp['only_with_certification']);
        $this->assertStringContainsString('Sertifikat Kompetensi BNSP', $bnsp['answer']);

        $component->call('save')->assertHasNoErrors();

        $saved = CourseFaq::where('course_id', $course->id)->where('question', 'Apakah saya langsung mendapat sertifikat BNSP?')->firstOrFail();
        $this->assertTrue($saved->only_with_certification);
        $this->assertSame(count($rows), $course->faqs()->count());
        // Baris lain bawaan tidak bertanda.
        $this->assertSame(1, $course->faqs()->where('only_with_certification', true)->count());
    }

    public function test_baris_bnsp_tersimpan_tetap_dikecualikan_saat_diedit_dan_di_form_diberi_penanda(): void
    {
        $course = $this->course(['related_certification_url' => self::BNSP_URL]);
        $component = Livewire::actingAs($this->admin())->test(CourseFaqManager::class, ['course' => $course]);
        $component->call('loadDefaults')->call('save')->assertHasNoErrors();

        $index = collect($component->get('rows'))->search(fn ($row) => $row['only_with_certification']);
        $component->assertSeeHtml('data-faq-certification-only');
        $component->set("rows.$index.answer", 'Tidak. Sertifikat Kompetensi BNSP diperoleh lewat program Pelatihan & Sertifikasi di web utama.')
            ->call('save')->assertHasNoErrors();
        $this->assertStringStartsWith('Tidak. Sertifikat Kompetensi BNSP', CourseFaq::where('only_with_certification', true)->firstOrFail()->answer);
    }

    public function test_baris_baru_dari_faq_bawaan_boleh_diubah_jawabannya_sebelum_simpan(): void
    {
        $course = $this->course(['related_certification_url' => self::BNSP_URL]);
        $component = Livewire::actingAs($this->admin())->test(CourseFaqManager::class, ['course' => $course]);
        $component->call('loadDefaults');
        $index = collect($component->get('rows'))->search(fn ($row) => $row['only_with_certification']);

        $component->set("rows.$index.answer", 'Tidak. Sertifikat Kompetensi BNSP hanya lewat program terpisah di web utama.')->call('save')->assertHasNoErrors();
        $this->assertTrue(CourseFaq::where('course_id', $course->id)->where('only_with_certification', true)->exists());
    }

    public function test_penanda_dari_formulir_tidak_dipercaya_dan_frasa_bnsp_di_baris_biasa_tetap_ditolak(): void
    {
        $course = $this->course(['related_certification_url' => self::BNSP_URL]);
        $component = Livewire::actingAs($this->admin())->test(CourseFaqManager::class, ['course' => $course]);

        // Klien memalsukan penanda pada baris baru berpertanyaan lain: tetap diperiksa.
        $component->call('addRow')->set('rows.0.question', 'Dapat apa?')->set('rows.0.answer', 'Anda mendapat Sertifikat Kompetensi BNSP.')
            ->set('rows.0.only_with_certification', true)->call('save')->assertHasErrors('rows.0.answer');
        $this->assertSame(0, $course->faqs()->count());

        // Baris tersimpan tanpa penanda tidak bisa dibuat bertanda lewat formulir.
        $row = CourseFaq::create(['course_id' => $course->id, 'question' => 'Dapat apa?', 'answer' => 'Sertifikat penyelesaian.']);
        $fresh = Livewire::actingAs($this->admin())->test(CourseFaqManager::class, ['course' => $course]);
        $fresh->set('rows.0.answer', 'Anda mendapat Sertifikat Kompetensi BNSP.')->set('rows.0.only_with_certification', true)->call('save')->assertHasErrors('rows.0.answer');
        $this->assertFalse($row->fresh()->only_with_certification);
    }

    public function test_faq_bertanda_bnsp_hanya_tampil_di_kursus_bertautan_program_bnsp(): void
    {
        $course = $this->course(['related_certification_url' => self::BNSP_URL]);
        CourseFaq::create(['course_id' => $course->id, 'question' => 'Apakah saya langsung mendapat sertifikat BNSP?', 'answer' => 'Tidak. Itu program terpisah di web utama.', 'only_with_certification' => true, 'sort_order' => 0]);
        CourseFaq::create(['course_id' => $course->id, 'question' => 'Berapa lama akses?', 'answer' => 'Dua belas bulan penuh.', 'sort_order' => 1]);

        $this->get('/courses/'.$course->slug)->assertOk()
            ->assertSee('Apakah saya langsung mendapat sertifikat BNSP?')->assertSee('Dua belas bulan penuh.');

        $course->forceFill(['related_certification_url' => null])->save();

        $this->get('/courses/'.$course->slug)->assertOk()
            ->assertDontSee('Apakah saya langsung mendapat sertifikat BNSP?')->assertSee('Dua belas bulan penuh.');
    }

    public function test_kolom_penanda_aditif_dengan_bawaan_false(): void
    {
        $this->assertTrue(Schema::hasColumn('course_faqs', 'only_with_certification'));

        $course = $this->course();
        $faq = CourseFaq::create(['course_id' => $course->id, 'question' => 'Q?', 'answer' => 'A.']);

        $this->assertFalse($faq->fresh()->only_with_certification);
    }

    // ------------------------------------------------------------ Testimoni

    public function test_testimoni_nama_jabatan_dan_kutipan_menolak_klaim_bersyarat(): void
    {
        $course = $this->course();
        $component = Livewire::actingAs($this->admin())->test(CourseTestimonialManager::class, ['course' => $course]);

        $component->call('addRow')->set('rows.0.name', 'Ani')->set('rows.0.quote', 'Kelasnya bagus.');

        $component->set('rows.0.quote', 'Bonus templatenya sangat membantu.')->call('save')->assertHasErrors('rows.0.quote');
        $component->set('rows.0.quote', 'Sertifikat 2 halamannya rapi.')->call('save')->assertHasErrors('rows.0.quote');
        $component->set('rows.0.quote', 'Pakai kode alumni jadi hemat.')->call('save')->assertHasErrors('rows.0.quote');

        $component->set('rows.0.quote', 'Kelasnya bagus.')->set('rows.0.role_org', 'Penerima bonus tahunan')->call('save')->assertHasErrors('rows.0.role_org');
        $component->set('rows.0.role_org', 'HR')->set('rows.0.name', 'Ani (kode diskon)')->call('save')->assertHasErrors('rows.0.name');
        $this->assertSame(0, CourseTestimonial::count());

        $component->set('rows.0.name', 'Ani')->call('save')->assertHasNoErrors();
        $this->assertSame(1, CourseTestimonial::count());
    }

    public function test_testimoni_diterima_setelah_pelajaran_bonus_terbit(): void
    {
        $course = $this->course();
        $this->addLesson($course, ['is_bonus' => true, 'slug' => 'bonus-testi']);
        $component = Livewire::actingAs($this->admin())->test(CourseTestimonialManager::class, ['course' => $course]);

        $component->call('addRow')->set('rows.0.name', 'Ani')->set('rows.0.quote', 'Bonus templatenya sangat membantu.')->call('save')->assertHasNoErrors();
        $this->assertSame(1, CourseTestimonial::count());
    }

    // ------------------------------------------------------------ Profil fasilitator (berlaku di semua kursus instruktur)

    public function test_profil_fasilitator_menolak_klaim_bersyarat_dan_bonus_harus_ada_di_semua_kursus_instruktur(): void
    {
        $course = $this->course();
        $second = $this->makeCourse($course->instructor, ['slug' => 'kursus-kedua', 'title' => 'Kursus Kedua']);
        $this->addLesson($second, ['type' => 'video']);
        $component = Livewire::actingAs($this->admin())->test(CourseInstructorProfile::class, ['course' => $course]);

        $component->set('title', 'Pemberi bonus')->call('save')->assertHasErrors('title');
        $component->set('title', 'Master Trainer')->set('bio', 'Sertifikat 2 halaman untuk alumni.')->call('save')->assertHasErrors('bio');
        $component->set('bio', 'Kode alumni tersedia.')->call('save')->assertHasErrors('bio');

        // Bonus hanya di satu dari dua kursus instruktur: profil tampil di keduanya, jadi tetap ditolak.
        $this->addLesson($course, ['is_bonus' => true, 'slug' => 'bonus-satu']);
        $component->set('bio', 'Menyusun bonus template.')->call('save')->assertHasErrors('bio');

        $this->addLesson($second, ['is_bonus' => true, 'slug' => 'bonus-dua']);
        $component->set('bio', 'Menyusun bonus template.')->call('save')->assertHasNoErrors();
    }

    public function test_form_profil_fasilitator_menjelaskan_cakupannya(): void
    {
        $course = $this->course();
        $this->makeCourse($course->instructor, ['slug' => 'kursus-kedua', 'title' => 'Kursus Kedua']);

        Livewire::actingAs($this->admin())->test(CourseInstructorProfile::class, ['course' => $course])
            ->assertSeeHtml('data-instructor-scope')->assertSee('semua 2 kursus');
    }

    // ------------------------------------------------------------ MINOR: berkas gambar dihapus saat Simpan, bukan saat klik Hapus

    public function test_hapus_kartu_tidak_menghapus_gambar_sebelum_simpan(): void
    {
        $course = $this->course();
        $component = Livewire::actingAs($this->admin())->test(CourseProgramContent::class, ['course' => $course]);

        $component->call('addCard')->set('learn_cards.0.title', 'Kartu')->set('learn_cards.0.text', 'Isi')
            ->set('uploads.card_0', UploadedFile::fake()->image('k.png', 600, 400)->size(50))->call('save')->assertHasNoErrors();
        $path = $course->fresh()->page_content['learn_cards'][0]['image'];
        Storage::disk('public')->assertExists(substr($path, 8));

        // Klik "Hapus kartu" lalu batal (muat ulang): gambar harus masih ada.
        $component->call('removeCard', 0);
        Storage::disk('public')->assertExists(substr($path, 8));
        $this->assertSame($path, $course->fresh()->page_content['learn_cards'][0]['image']);

        // Setelah Simpan, barulah berkasnya dibuang.
        $component->call('save')->assertHasNoErrors();
        Storage::disk('public')->assertMissing(substr($path, 8));
    }

    public function test_hapus_testimoni_tidak_menghapus_foto_sebelum_simpan(): void
    {
        $course = $this->course();
        $component = Livewire::actingAs($this->admin())->test(CourseTestimonialManager::class, ['course' => $course]);

        $component->call('addRow')->set('rows.0.name', 'Ani')->set('rows.0.quote', 'Bagus.')
            ->set('photos.0', UploadedFile::fake()->image('f.png', 600, 400)->size(50))->call('save')->assertHasNoErrors();
        $path = CourseTestimonial::firstOrFail()->photo_path;

        $component->call('removeRow', 0);
        Storage::disk('public')->assertExists(substr($path, 8));
        $this->assertSame(1, CourseTestimonial::count());

        $component->call('save');
        Storage::disk('public')->assertMissing(substr($path, 8));
        $this->assertSame(0, CourseTestimonial::count());
    }

    // ------------------------------------------------------------ MINOR: relasi halaman dimuat sekali

    public function test_relasi_halaman_program_dimuat_di_depan(): void
    {
        $course = $this->course();
        CourseFaq::create(['course_id' => $course->id, 'question' => 'Q?', 'answer' => 'A.']);

        $page = ProgramPage::forCourse(Course::findOrFail($course->id));

        foreach (['faqs', 'testimonials', 'instructor', 'modules'] as $relation) {
            $this->assertTrue($page->course->relationLoaded($relation), $relation);
        }
        $this->assertTrue($page->course->instructor->relationLoaded('instructorProfile'));
    }
}
