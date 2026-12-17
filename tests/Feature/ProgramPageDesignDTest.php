<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseCurriculum;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\PromoCode;
use App\Support\ProgramClaims;
use App\Support\ProgramContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E6 + E4): halaman program Desain D. Yang dijaga di sini: aturan klaim bersyarat 7.3 (setiap klaim hanya
 * tampil bila benar), bagian tanpa isi tersembunyi, pratinjau gratis tidak membocorkan materi lain, satu komponen
 * tombol beli di semua posisi, bar beli ponsel, WhatsApp dari config, dan JSON-LD yang aman.
 */
class ProgramPageDesignDTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const PREVIEW_ID = 'dQw4w9WgXcQ';

    private const OTHER_ID = 'AAAAAAAAAAA';

    private function course(array $attributes = []): Course
    {
        return $this->makeCourse(null, array_merge([
            'title' => 'Professional Trainer',
            'slug' => 'professional-trainer',
            'description' => 'Kelas e-learning mandiri.',
            'price' => 299000,
        ], $attributes));
    }

    /** @return array<int, CourseModule> */
    private function modules(Course $course, int $count = 4, array $lessonsPerModule = ['video', 'document']): array
    {
        $modules = [];
        for ($i = 1; $i <= $count; $i++) {
            $module = CourseModule::create(['course_id' => $course->id, 'title' => "Modul {$i}", 'order' => $i]);
            foreach ($lessonsPerModule as $n => $type) {
                Lesson::create([
                    'module_id' => $module->id, 'title' => "Pelajaran {$i}-{$n}", 'slug' => "p-{$course->id}-{$i}-{$n}", 'type' => $type,
                    'content' => $type === 'video' ? 'https://www.youtube.com/watch?v='.self::OTHER_ID : "private/rahasia-{$i}-{$n}.pdf",
                    'duration' => 60, 'order' => $n + 1,
                ]);
            }
            $modules[] = $module;
        }

        return $modules;
    }

    private function html(Course $course, string $query = ''): string
    {
        return $this->get('/courses/'.$course->slug.$query)->assertOk()->getContent();
    }

    // ------------------------------------------------------------ Aturan klaim 7.3

    public function test_sertifikat_tanpa_2_halaman_sebelum_e12_dan_dengan_2_halaman_sesudahnya(): void
    {
        $course = $this->course();
        $this->modules($course);

        config(['program_pages.certificate_two_pages' => false]);
        $html = $this->html($course);
        $this->assertStringContainsString('Sertifikat penyelesaian ber-QR', $html);
        $this->assertStringNotContainsString('2 halaman', $html);

        config(['program_pages.certificate_two_pages' => true]);
        $this->assertStringContainsString('Sertifikat penyelesaian ber-QR (2 halaman)', $this->html($course));
    }

    public function test_bonus_template_hanya_bila_ada_pelajaran_bonus(): void
    {
        $course = $this->course();
        [$module] = $this->modules($course, 1);

        $this->assertStringNotContainsString('Bonus', $this->html($course));

        Lesson::create(['module_id' => $module->id, 'title' => 'Template', 'slug' => 'tpl-'.$course->id, 'type' => 'document', 'content' => 'x.zip', 'duration' => 0, 'order' => 9, 'is_bonus' => true]);

        $html = $this->html($course);
        $this->assertStringContainsString('Bonus paket template dokumen', $html);
        $this->assertStringContainsString('Bonus template: program pelatihan', $html); // teks "Isi Kelas" ikut hanya saat bonus ada
    }

    public function test_masa_akses_mengikuti_config_sebelum_e17_dan_data_kursus_sesudahnya(): void
    {
        $course = $this->course();

        // Sebelum E17: kolom belum ada -> teks config.
        $this->assertSame('12 bulan', ProgramClaims::accessDuration($course));
        $this->assertSame('Akses materi 12 bulan — kapan saja, dari HP', ProgramClaims::accessBenefit($course));

        // Setelah E17: nilai dari kursus.
        foreach ([[365, '12 bulan'], [90, '3 bulan'], [45, '45 hari'], [null, 'tanpa batas waktu']] as [$days, $expected]) {
            $course->setAttribute('access_duration_days', $days);
            $this->assertSame($expected, ProgramClaims::accessDuration($course), (string) $days);
        }

        $course->setAttribute('access_duration_days', null);
        $this->assertSame('Akses tanpa batas waktu — kapan saja, dari HP', ProgramClaims::accessBenefit($course));
    }

    public function test_jawaban_faq_masa_akses_memakai_klaim_yang_sama(): void
    {
        $course = $this->course();
        $this->modules($course, 1);

        $this->assertStringContainsString('Masa akses kelas 12 bulan sejak pembelian', $this->html($course));
    }

    public function test_jejaring_alumni_teks_saja_tanpa_foto_dan_avatar_hanya_bila_berkas_ada(): void
    {
        $course = $this->course();
        $this->modules($course, 1);

        $html = $this->html($course);
        $this->assertStringContainsString('Jejaring 1.000+ alumni Trilogika Edutama', $html);
        $this->assertStringNotContainsString('rounded-full border-[3px]', $html);

        $dir = public_path('images/program/uji');
        File::ensureDirectoryExists($dir);
        File::put($dir.'/a.webp', 'RIFFxxxxWEBP');
        try {
            config(['program_pages.alumni_avatars' => ['images/program/uji/a.webp', 'images/program/uji/tidak-ada.webp']]);
            $html = $this->html($course);
            $this->assertStringContainsString('images/program/uji/a.webp', $html);
            $this->assertStringNotContainsString('tidak-ada.webp', $html);
        } finally {
            File::deleteDirectory($dir);
        }

        config(['program_pages.alumni_network_text' => '']);
        $this->assertStringNotContainsString('data-alumni-network', $this->html($course));
    }

    public function test_klaim_video_dan_kuis_mengikuti_data_dan_tidak_menjanjikan_video_di_setiap_modul(): void
    {
        // Kursus hanya berisi dokumen: tidak ada klaim video/kuis sama sekali.
        $docs = $this->course(['title' => 'Dokumen', 'slug' => 'dokumen']);
        $this->modules($docs, 2, ['document']);
        $html = $this->html($docs);
        $this->assertStringNotContainsString('Kuis', $html);
        $this->assertStringContainsString('Video pembelajaran & materi PDF per modul', html_entity_decode($html));

        // Kuis di setiap modul -> boleh "di setiap modul"; kuis hanya sebagian -> kalimat umum.
        $all = $this->course(['title' => 'Semua Kuis', 'slug' => 'semua-kuis']);
        $this->modules($all, 2, ['video', 'quiz']);
        $this->assertStringContainsString('Kuis di setiap modul untuk mengukur pemahaman', $this->html($all));

        $some = $this->course(['title' => 'Sebagian Kuis', 'slug' => 'sebagian-kuis']);
        [$first] = $this->modules($some, 2, ['video']);
        Lesson::create(['module_id' => $first->id, 'title' => 'Kuis', 'slug' => 'k-'.$some->id, 'type' => 'quiz', 'content' => '', 'duration' => 0, 'order' => 5]);
        $html = $this->html($some);
        $this->assertStringContainsString('Kuis untuk mengukur pemahaman', $html);
        $this->assertStringNotContainsString('Kuis di setiap modul', $html);

        foreach ([$docs, $all, $some] as $c) {
            $this->assertStringNotContainsString('video di setiap modul', mb_strtolower($this->html($c)));
        }
    }

    public function test_angka_modul_dan_pelajaran_dari_data_dan_tombol_lihat_semua(): void
    {
        $course = $this->course();
        $this->modules($course, 12, ['video', 'document', 'quiz']);

        $html = $this->html($course);
        $this->assertStringContainsString('12 Modul • 36 Pelajaran', $html);
        $this->assertStringContainsString('Lihat semua 12 modul', $html);
        $this->assertSame(12, substr_count($html, 'bg-primary-tint text-primary font-extrabold rounded-md'));

        $small = $this->course(['title' => 'Kecil', 'slug' => 'kecil']);
        $this->modules($small, 3);
        $html = $this->html($small);
        $this->assertStringContainsString('3 Modul • 6 Pelajaran', $html);
        $this->assertStringNotContainsString('Lihat semua', $html);
    }

    // ------------------------------------------------------------ Bagian tanpa isi disembunyikan

    public function test_program_tanpa_isi_config_menyembunyikan_bagian_dan_tidak_ada_placeholder(): void
    {
        $course = $this->course(['title' => 'Kursus Polos', 'slug' => 'kursus-polos', 'related_certification_url' => null]);

        $html = $this->html($course);

        foreach (['Apa yang Akan Anda Pelajari?', 'Untuk Siapa Kelas Ini?', 'Lihat Isi Kelas', 'E-Learning atau Sertifikasi BNSP?'] as $heading) {
            $this->assertStringNotContainsString($heading, $html, $heading);
        }
        $this->assertStringNotContainsString('data-picture-slot', $html);
        $this->assertStringNotContainsString('Foto dokumentasi', $html);
        $this->assertStringNotContainsString('Tangkapan layar', $html);
        $this->assertStringNotContainsString('data-alumni-claim', $html);
        // H1 = judul kursus bila tidak ada headline, dan tidak ada baris kicker ganda.
        $this->assertMatchesRegularExpression('#<h1[^>]*>\s*Kursus Polos\s*</h1>#', $html);
        // Bawaan umum tetap tampil: FAQ tanpa pertanyaan BNSP (tidak ada program BNSP terkait).
        $this->assertStringContainsString('Pertanyaan Umum', $html);
        $this->assertStringNotContainsString('sertifikat BNSP?', $html);
        $this->assertStringContainsString('Apakah ada sesi live dengan trainer?', $html);
        $this->assertStringContainsString('Siap Mulai Belajar?', $html);
    }

    public function test_program_dengan_tautan_bnsp_menampilkan_pertanyaan_sertifikat_bnsp(): void
    {
        $course = $this->course(['title' => 'Lain', 'slug' => 'lain', 'related_certification_url' => 'https://trilogikaedutama.id/p']);

        $this->assertStringContainsString('Apakah saya langsung mendapat sertifikat BNSP?', $this->html($course));
    }

    public function test_gambar_yang_berkasnya_belum_ada_tidak_dirender(): void
    {
        $course = $this->course();
        $this->modules($course);

        $html = $this->html($course);

        // Kartu materi tampil sebagai teks (isi ada), tetapi tanpa <img> karena WebP belum diunggah.
        $this->assertStringContainsString('Menyusun Program Pelatihan', $html);
        $this->assertStringNotContainsString('images/program/professional-trainer/video.webp', $html);
        $this->assertStringNotContainsString('images/program/professional-trainer/kelas.webp', $html);
        $this->assertStringNotContainsString('halaman-kelas.webp', $html);
        $this->assertNull(ProgramContent::image('images/program/tidak-ada.webp'));
        $this->assertNull(ProgramContent::image('../.env'));
    }

    public function test_h1_memakai_headline_dan_judul_kursus_jadi_kicker(): void
    {
        $course = $this->course(['title' => 'Professional Trainer • ToT Level 4']);

        $html = $this->html($course);

        $this->assertStringContainsString('Jadi Instruktur Profesional', $html);
        $this->assertMatchesRegularExpression('#<h1[^>]*>\s*Jadi Instruktur Profesional\s*</h1>#', $html);
        $this->assertStringContainsString('E-Learning Mandiri', $html);
    }

    // ------------------------------------------------------------ Pratinjau gratis

    public function test_pratinjau_memakai_pelajaran_video_bertanda_preview_dan_tidak_membocorkan_materi_lain(): void
    {
        $course = $this->course();
        $modules = $this->modules($course, 3);
        $previewLesson = $modules[0]->lessons()->where('type', 'video')->first();
        $previewLesson->update(['is_preview' => true, 'content' => 'https://youtu.be/'.self::PREVIEW_ID]);

        $html = $this->html($course);

        $this->assertStringContainsString('data-preview-open', $html);
        $this->assertStringContainsString('data-video-id="'.self::PREVIEW_ID.'"', $html);
        $this->assertStringContainsString('https://i.ytimg.com/vi/'.self::PREVIEW_ID.'/hqdefault.jpg', $html);
        // Tidak ada iframe/permintaan ke YouTube sebelum klik.
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringNotContainsString('youtube-nocookie.com/embed', $html);
        // Tautan video pelajaran lain, jalur PDF, dan tautan pelajaran tidak pernah sampai ke halaman.
        $this->assertStringNotContainsString(self::OTHER_ID, $html);
        $this->assertStringNotContainsString('private/rahasia', $html);
        $this->assertStringNotContainsString('/learn/', $html);
        $this->assertStringNotContainsString('lesson-document', $html);
    }

    #[DataProvider('noPreviewProvider')]
    public function test_tanpa_pelajaran_pratinjau_yang_sah_kartu_beli_tanpa_area_video(string $case): void
    {
        $course = $this->course();
        $modules = $this->modules($course, 2);

        match ($case) {
            'tidak ada yang ditandai' => null,
            'bukan video' => $modules[0]->lessons()->where('type', 'document')->first()->update(['is_preview' => true]),
            'tautan bukan YouTube' => $modules[0]->lessons()->where('type', 'video')->first()->update(['is_preview' => true, 'content' => 'uploads/video.mp4']),
        };

        $html = $this->html($course);

        $this->assertStringNotContainsString('data-preview-open', $html);
        $this->assertStringNotContainsString('Pratinjau Kelas', $html);
        $this->assertStringContainsString('data-buy-hero', $html); // kartu beli tetap ada
    }

    public static function noPreviewProvider(): array
    {
        return [['tidak ada yang ditandai'], ['bukan video'], ['tautan bukan YouTube']];
    }

    public function test_poster_dari_config_dipakai_bila_berkasnya_ada(): void
    {
        $course = $this->course();
        $modules = $this->modules($course, 1);
        $modules[0]->lessons()->where('type', 'video')->first()->update(['is_preview' => true, 'content' => 'https://youtu.be/'.self::PREVIEW_ID]);

        $dir = public_path('images/program/professional-trainer');
        File::ensureDirectoryExists($dir);
        File::put($dir.'/poster.webp', 'RIFFxxxxWEBP');
        try {
            $html = $this->html($course);
            $this->assertStringContainsString('images/program/professional-trainer/poster.webp', $html);
            $this->assertStringNotContainsString('ytimg.com', $html);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    // ------------------------------------------------------------ Tombol beli, kartu, bar (E4)

    public function test_semua_tombol_beli_satu_komponen_dengan_tujuan_dan_event_sama(): void
    {
        $course = $this->course(['related_certification_url' => 'https://trilogikaedutama.id/p']);
        $this->modules($course);
        $checkout = route('checkout.show', $course->slug);

        $html = $this->html($course);

        preg_match_all('#<a href="([^"]+)" data-buy-button\s+data-track="initiate_checkout" data-track-source="(\w+)"#', $html, $m);
        $this->assertEqualsCanonicalizing(['card', 'bar', 'closing', 'compare'], $m[2]); // kartu, bar ponsel, penutup, blok perbandingan
        foreach ($m[1] as $href) {
            $this->assertSame($checkout, html_entity_decode($href));
        }
        // Hanya SATU tombol yang diamati bar (tombol hero pada kartu).
        $this->assertSame(1, substr_count($html, 'data-buy-hero="'));
    }

    public function test_bar_beli_ponsel_markup_dan_ruang_bawah(): void
    {
        $course = $this->course();
        $this->modules($course);

        $html = $this->html($course);

        $this->assertStringContainsString('data-buy-bar data-visible="false"', $html);
        $this->assertMatchesRegularExpression('#<div data-buy-bar[^>]*class="[^"]*lg:hidden[^"]*fixed[^"]*bottom-0#', $html);
        $this->assertStringContainsString('env(safe-area-inset-bottom)', $html);
        $this->assertStringContainsString('min-h-[48px]', $html); // tombol bar >= 44 px
        $this->assertStringContainsString('Rp299.000', $html);
        // Ruang bawah di footer supaya konten terakhir tidak tertutup bar, dan footer diamati JS untuk menyembunyikan bar.
        $this->assertStringContainsString('data-program-footer', $html);
        $this->assertStringContainsString('pb-[calc(88px+env(safe-area-inset-bottom))]', $html);
    }

    public function test_kartu_beli_sticky_di_desktop(): void
    {
        $course = $this->course();
        $this->modules($course);

        $html = $this->html($course);

        $this->assertMatchesRegularExpression('#<aside aria-label="Harga dan pembelian"[^>]*lg:sticky lg:top-6#', $html);
    }

    public function test_peserta_terdaftar_melihat_lanjutkan_belajar_di_semua_posisi(): void
    {
        $course = $this->course(['related_certification_url' => 'https://trilogikaedutama.id/p']);
        $this->modules($course);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $html = $this->actingAs($student)->get('/courses/'.$course->slug)->assertOk()->getContent();

        $this->assertSame(4, substr_count($html, 'data-enrolled'));
        $this->assertStringNotContainsString('data-track="initiate_checkout"', $html);
        $this->assertStringNotContainsString('Beli Kelas Sekarang', $html);
        $this->assertStringNotContainsString('Tanpa perlu daftar akun dulu', $html);
        $this->assertStringContainsString(route('classroom.show', $course->slug), $html);
    }

    public function test_kursus_gratis_di_semua_posisi(): void
    {
        $course = $this->course(['price' => 0]);
        $this->modules($course);

        $html = $this->html($course);

        $this->assertStringContainsString('data-price>Gratis', $html);
        $this->assertStringContainsString('Bergabung Gratis', $html);
        $this->assertStringNotContainsString('Rp0', $html);
        $this->assertStringContainsString('"price":"0"', $html);
    }

    public function test_harga_setelah_promo_dari_parameter_url_dan_diteruskan_ke_checkout(): void
    {
        $course = $this->course();
        $this->modules($course);
        PromoCode::create(['code' => 'HEMAT10', 'slug' => 'hemat10', 'name' => 'Hemat', 'value' => 10, 'is_percentage' => true, 'is_active' => true, 'used_count' => 0, 'start_date' => now()->subDay(), 'end_date' => now()->addDay()]);

        $html = $this->html($course, '?promo=hemat10&utm_source=meta');

        $this->assertStringContainsString('Rp269.100', $html); // 299.000 - 10%
        $this->assertStringContainsString('line-through', $html);
        $this->assertStringContainsString('Kode HEMAT10 diterapkan: hemat Rp29.900', $html);
        $this->assertStringContainsString('promo=HEMAT10', $html); // tombol beli membawa kode ke checkout
        // JSON-LD memakai harga daftar, bukan harga promo perorangan.
        $this->assertStringContainsString('"price":"299000"', $html);
    }

    public function test_promo_tidak_valid_atau_milik_kursus_lain_diabaikan(): void
    {
        $course = $this->course();
        $other = $this->course(['title' => 'Lain', 'slug' => 'lain-lagi']);
        $this->modules($course, 1);
        $promo = PromoCode::create(['code' => 'KHUSUS', 'slug' => 'khusus', 'name' => 'Khusus', 'value' => 50, 'is_percentage' => true, 'is_active' => true, 'used_count' => 0, 'start_date' => now()->subDay(), 'end_date' => now()->addDay()]);
        $promo->courses()->attach($other->id);
        PromoCode::create(['code' => 'MATI', 'slug' => 'mati', 'name' => 'Mati', 'value' => 50, 'is_percentage' => true, 'is_active' => false, 'used_count' => 0]);

        foreach (['KHUSUS', 'MATI', 'TIDAKADA', str_repeat('A', 80)] as $code) {
            $html = $this->html($course, '?promo='.$code);
            $this->assertStringContainsString('Rp299.000', $html, $code);
            $this->assertStringNotContainsString('diterapkan', $html, $code);
            $this->assertStringNotContainsString('promo='.$code, $html, $code);
        }
    }

    public function test_galat_checkout_ditampilkan_di_halaman_program(): void
    {
        $course = $this->course();

        $html = $this->withSession(['error' => 'Pembayaran sedang tidak tersedia, hubungi admin.'])->get('/courses/'.$course->slug)->getContent();

        $this->assertStringContainsString('data-checkout-error', $html);
        $this->assertStringContainsString('Pembayaran sedang tidak tersedia, hubungi admin.', $html);
    }

    // ------------------------------------------------------------ WhatsApp

    public function test_tanpa_admin_whatsapp_tidak_ada_tautan_whatsapp_dan_tidak_ada_nomor_tiruan(): void
    {
        config(['program_pages.admin_whatsapp' => '']);
        $course = $this->course();
        $this->modules($course);

        $html = $this->html($course);

        $this->assertStringNotContainsString('wa.me', $html);
        $this->assertStringNotContainsString('6281234567890', $html);
        $this->assertStringNotContainsString('Minta penawaran in-house', $html);
        $this->assertStringNotContainsString('Hubungi Admin', $html);
        $this->assertNull(ProgramContent::whatsappUrl('x'));
    }

    public function test_whatsapp_inhouse_dan_hubungi_admin_memakai_nomor_config_dengan_pesan_terisi(): void
    {
        config(['program_pages.admin_whatsapp' => '+62 812-3456-7890']);
        $course = $this->course();
        $this->modules($course);

        $html = $this->html($course);

        $this->assertStringContainsString('https://wa.me/6281234567890?text='.rawurlencode('Saya ingin penawaran in-house untuk Professional Trainer'), $html);
        $this->assertStringContainsString('Minta penawaran in-house', $html);
        $this->assertStringContainsString('Hubungi Admin', $html);
        $this->assertSame(2, substr_count($html, 'data-track="contact"'));
    }

    public function test_tidak_ada_tombol_whatsapp_mengambang_di_halaman_program(): void
    {
        config(['program_pages.admin_whatsapp' => '6281234567890']);
        $course = $this->course();

        $html = $this->html($course);

        $this->assertStringNotContainsString('Butuh Bantuan?', $html);
        $this->assertStringNotContainsString('fixed bottom-6 right-6', $html);
    }

    public function test_komponen_lama_footer_dan_floating_whatsapp_memakai_config_bukan_placeholder(): void
    {
        config(['program_pages.admin_whatsapp' => '']);
        $this->assertStringNotContainsString('wa.me', \Illuminate\Support\Facades\Blade::render('<x-footer />'));
        $this->assertSame('', trim(\Illuminate\Support\Facades\Blade::render('<x-floating-whatsapp />')));

        config(['program_pages.admin_whatsapp' => '6285700000000']);
        $footer = \Illuminate\Support\Facades\Blade::render('<x-footer />');
        $this->assertStringContainsString('https://wa.me/6285700000000', $footer);
        $this->assertStringNotContainsString('6281234567890', $footer);
        $this->assertStringContainsString('https://wa.me/6285700000000?text=', \Illuminate\Support\Facades\Blade::render('<x-floating-whatsapp />'));
    }

    // ------------------------------------------------------------ JSON-LD dan SEO

    private function jsonLd(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m), 'JSON-LD tidak ditemukan');

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_json_ld_course_offer_dan_faqpage(): void
    {
        $course = $this->course();
        $this->modules($course);

        $graph = $this->jsonLd($this->html($course));

        $this->assertCount(2, $graph);
        $courseLd = $graph[0];
        $this->assertSame('Course', $courseLd['@type']);
        $this->assertSame('Professional Trainer', $courseLd['name']);
        $this->assertSame('Offer', $courseLd['offers']['@type']);
        $this->assertSame('IDR', $courseLd['offers']['priceCurrency']);
        $this->assertSame('299000', $courseLd['offers']['price']);
        $this->assertSame(route('courses.show', $course->slug), $courseLd['url']);

        $faq = $graph[1];
        $this->assertSame('FAQPage', $faq['@type']);
        $this->assertGreaterThanOrEqual(3, count($faq['mainEntity']));
        $this->assertSame('Question', $faq['mainEntity'][0]['@type']);
    }

    public function test_json_ld_aman_dari_judul_berbahaya_dan_title_canonical_ada(): void
    {
        $course = $this->course(['title' => 'Kelas </script><script>alert(1)</script> & "uji"', 'slug' => 'berbahaya']);
        $this->modules($course, 1);

        $html = $this->html($course);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $graph = $this->jsonLd($html);
        $this->assertSame('Kelas </script><script>alert(1)</script> & "uji"', $graph[0]['name']);
        $this->assertStringContainsString('<link rel="canonical" href="'.route('courses.show', 'berbahaya').'">', $html);
        $this->assertStringContainsString('<meta name="description"', $html);
    }

    // ------------------------------------------------------------ Teknis

    public function test_halaman_tidak_memuat_livewire_alpine_dan_hanya_skrip_halaman_program(): void
    {
        $course = $this->course();
        $this->modules($course);

        $html = $this->html($course);

        $this->assertStringNotContainsString('livewire', strtolower($html));
        $this->assertStringNotContainsString('alpine', strtolower($html));
        $this->assertStringNotContainsString('js.stripe', $html);
        $this->assertStringNotContainsString('midtrans', strtolower($html)); // skrip Snap hanya di checkout
        $this->assertStringContainsString('program-page', $html);
    }

    public function test_isi_pelajaran_tidak_dimuat_oleh_controller(): void
    {
        $course = $this->course();
        $this->modules($course, 2);

        $loaded = $this->get('/courses/'.$course->slug)->viewData('course');

        $lesson = $loaded->modules->first()->lessons->first();
        $this->assertArrayNotHasKey('content', $lesson->getAttributes());
        $this->assertArrayHasKey('is_bonus', $lesson->getAttributes());
    }

    public function test_kursus_draf_tetap_404(): void
    {
        $course = $this->course(['status' => 'draft']);

        $this->get('/courses/'.$course->slug)->assertNotFound();
    }

    public function test_tiga_program_berbeda_semuanya_tampil(): void
    {
        $full = $this->course(['related_certification_url' => 'https://trilogikaedutama.id/p', 'alumni_discount_percent' => 10]);
        $this->modules($full, 5);
        $empty = $this->course(['title' => 'Config Kosong', 'slug' => 'config-kosong', 'related_certification_url' => null]);
        $this->modules($empty, 2);
        $noModules = $this->course(['title' => 'Tanpa Modul', 'slug' => 'tanpa-modul', 'related_certification_url' => null]);

        foreach ([$full, $empty, $noModules] as $course) {
            $html = $this->html($course);
            $this->assertStringContainsString('E-Learning Mandiri', $html, $course->slug);
            $this->assertStringContainsString('data-buy-hero', $html, $course->slug);
        }

        $this->assertStringContainsString('E-Learning atau Sertifikasi BNSP?', $this->html($full));
        // Audit E6 (MINOR): silabus kosong menyembunyikan seluruh bagian, bukan judul + pesan "belum tersedia".
        $this->assertStringNotContainsString('Silabus Kelas', $this->html($noModules));
    }

    // ------------------------------------------------------------ Admin: penanda bonus

    public function test_admin_menandai_pelajaran_sebagai_bonus_lewat_editor_kurikulum(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->course();
        [$module] = $this->modules($course, 1, ['video']);

        Livewire::actingAs($admin)
            ->test(CourseCurriculum::class, ['course' => $course])
            ->call('openLessonModal', $module->id)
            ->set('lessonTitle', 'Paket Template Dokumen')
            ->set('lessonType', 'text')
            ->set('lessonContent', 'Unduh template di bawah.')
            ->set('lessonIsBonus', true)
            ->call('saveLesson')
            ->assertHasNoErrors();

        $lesson = Lesson::where('title', 'Paket Template Dokumen')->first();
        $this->assertNotNull($lesson);
        $this->assertTrue($lesson->is_bonus);
        $this->assertFalse(Lesson::where('title', '!=', 'Paket Template Dokumen')->where('is_bonus', true)->exists());

        $this->assertStringContainsString('Bonus paket template dokumen', $this->html($course));
    }
}
