<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\PromoCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Audit Paket E, Gelombang 1: perbaikan E6-1 (isi admin hilang), E6-2 (kartu promo), E6-3 (blok perbandingan) dan MINOR E6.
 */
class ProgramPageAuditFixesTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private function plain(array $attributes = []): Course
    {
        return $this->makeCourse(null, array_merge([
            'title' => 'Dasar K3', 'slug' => 'dasar-k3', 'price' => 150000,
            'description' => '<p>Belajar <b>keselamatan</b> kerja dari dasar.</p>',
            'long_description' => "Baris satu penjelasan kelas.\nBaris dua <script>alert(1)</script> & uji.",
            'key_takeaways' => ['Mengenali bahaya kerja', 'Menyusun <i>prosedur</i> aman'],
        ], $attributes));
    }

    private function module(Course $course, array $types = ['video', 'document']): CourseModule
    {
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        foreach ($types as $n => $type) {
            Lesson::create(['module_id' => $module->id, 'title' => "P{$n}", 'slug' => "p-{$course->id}-{$n}", 'type' => $type, 'content' => 'x', 'duration' => 1, 'order' => $n + 1]);
        }

        return $module;
    }

    private function html(Course $course, string $query = ''): string
    {
        return $this->get('/courses/'.$course->slug.$query)->assertOk()->getContent();
    }

    private function promo(array $attributes = []): PromoCode
    {
        return PromoCode::create(array_merge([
            'code' => 'HEMAT10', 'slug' => 'hemat10-'.uniqid(), 'name' => 'Hemat Akhir Tahun', 'value' => 10, 'is_percentage' => true,
            'is_active' => true, 'used_count' => 0, 'start_date' => now()->subDay(), 'end_date' => now()->addDays(5),
        ], $attributes));
    }

    // ------------------------------------------------------------ E6-1: isi kursus dari admin

    public function test_kursus_tanpa_config_menampilkan_deskripsi_manfaat_dan_tentang_kelas_dari_admin(): void
    {
        $course = $this->plain();
        $this->module($course);

        $html = $this->html($course);

        // Subjudul hero = deskripsi (teks biasa), juga meta description.
        $this->assertStringContainsString('Belajar keselamatan kerja dari dasar.', $html);
        $this->assertStringNotContainsString('<b>keselamatan</b>', $html);
        $this->assertStringContainsString('<meta name="description" content="Belajar keselamatan kerja dari dasar.">', $html);

        // key_takeaways -> daftar "Apa yang Akan Anda Pelajari?", di-escape.
        $this->assertStringContainsString('data-section="learn-list"', $html);
        $this->assertStringContainsString('Mengenali bahaya kerja', $html);
        $this->assertStringContainsString('Menyusun &lt;i&gt;prosedur&lt;/i&gt; aman', $html);

        // long_description -> "Tentang Kelas Ini", di-escape, baris baru jadi <br>.
        $this->assertStringContainsString('data-section="about"', $html);
        $this->assertStringContainsString('Tentang Kelas Ini', $html);
        $this->assertStringContainsString('Baris satu penjelasan kelas.<br />', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; &amp; uji.', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_kursus_tanpa_isi_admin_menyembunyikan_bagian_tanpa_placeholder(): void
    {
        $course = $this->plain(['description' => '', 'long_description' => null, 'key_takeaways' => null]);
        $this->module($course);

        $html = $this->html($course);

        $this->assertStringNotContainsString('data-section="learn-list"', $html);
        $this->assertStringNotContainsString('data-section="about"', $html);
        $this->assertStringNotContainsString('Tentang Kelas Ini', $html);
        $this->assertStringNotContainsString('Apa yang Akan Anda Pelajari?', $html);
    }

    public function test_deskripsi_panjang_dipotong_untuk_subjudul(): void
    {
        $course = $this->plain(['description' => str_repeat('kata ', 200)]);

        $html = $this->html($course);

        preg_match('#<p class="text-\[16px\][^>]*>\s*(kata[^<]*)</p>#', $html, $m);
        $this->assertLessThanOrEqual(300, mb_strlen(trim($m[1])));
        $this->assertStringContainsString('...', $m[1]);
    }

    public function test_kursus_ber_config_tetap_memakai_isi_config_dan_tidak_menampilkan_long_description(): void
    {
        $course = $this->plain([
            'title' => 'Professional Trainer', 'slug' => 'professional-trainer',
            'description' => 'Deskripsi admin yang tidak boleh menggantikan subjudul config.',
            'long_description' => 'Anda mendapat Sertifikat Kompetensi BNSP dan gelar CPT.', // klaim lama yang perlu dibersihkan (E0 konten)
            'key_takeaways' => ['Poin admin yang tidak dipakai'],
        ]);
        $this->module($course);

        $html = $this->html($course);

        $this->assertStringContainsString('Kuasai cara menyusun program', $html);                 // subjudul dari config
        $this->assertStringNotContainsString('Deskripsi admin yang tidak boleh', $html);
        $this->assertStringContainsString('data-section="learn"', $html);                         // kartu materi dari config
        $this->assertStringNotContainsString('data-section="learn-list"', $html);
        $this->assertStringNotContainsString('data-section="about"', $html);
        $this->assertStringNotContainsString('Sertifikat Kompetensi BNSP dan gelar CPT', $html);
        $this->assertStringNotContainsString('Poin admin yang tidak dipakai', $html);
    }

    // ------------------------------------------------------------ E6-2: kartu promo aktif

    public function test_kartu_promo_aktif_tampil_dengan_kode_salin_dan_tombol_gunakan_promo(): void
    {
        $course = $this->plain();
        $this->module($course);
        $promo = $this->promo();
        $promo->courses()->attach($course->id);

        $html = $this->html($course);

        $this->assertStringContainsString('data-promo-card', $html);
        $this->assertStringContainsString('PROMO • 10%', $html);
        $this->assertStringContainsString('Hemat Akhir Tahun', $html);
        $this->assertStringContainsString('data-promo-code>HEMAT10</code>', $html);
        $this->assertStringContainsString('data-copy="HEMAT10"', $html);
        // Tombol "Gunakan Promo Ini" = komponen tombol beli yang sama, membawa kode ke checkout dan ke event pelacakan.
        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('checkout.show', ['course' => $course->slug, 'promo' => 'HEMAT10']), '#').'"[^>]*data-buy-button[^>]*data-track-source="promo"[^>]*>\s*Gunakan Promo Ini#s', $html);
    }

    public function test_promo_yang_tidak_bisa_dipakai_tidak_ditampilkan(): void
    {
        $course = $this->plain();
        $this->module($course);

        $inactive = $this->promo(['code' => 'MATI', 'is_active' => false]);
        $expired = $this->promo(['code' => 'LEWAT', 'end_date' => now()->subDay()]);
        $notStarted = $this->promo(['code' => 'BELUM', 'start_date' => now()->addDay()]);
        $full = $this->promo(['code' => 'HABIS', 'max_uses' => 1, 'used_count' => 1]);
        $minimum = $this->promo(['code' => 'MINIM', 'min_purchase_amount' => 999999999]);
        $notLinked = $this->promo(['code' => 'LAIN']);
        foreach ([$inactive, $expired, $notStarted, $full, $minimum] as $p) {
            $p->courses()->attach($course->id);
        }

        $html = $this->html($course);

        $this->assertStringNotContainsString('data-promo-card', $html);
        foreach (['MATI', 'LEWAT', 'BELUM', 'HABIS', 'MINIM', 'LAIN'] as $code) {
            $this->assertStringNotContainsString('data-copy="'.$code.'"', $html, $code);
        }
    }

    public function test_promo_terhubung_ke_kursus_lain_tidak_bocor_dan_maksimal_dua_kartu(): void
    {
        $course = $this->plain();
        $other = $this->plain(['title' => 'Lain', 'slug' => 'lain']);
        foreach (['A1', 'B2', 'C3'] as $code) {
            $this->promo(['code' => $code])->courses()->attach($course->id);
        }
        $this->promo(['code' => 'DILUAR'])->courses()->attach($other->id);

        $html = $this->html($course);

        $this->assertSame(2, substr_count($html, 'data-promo-card'));
        $this->assertStringNotContainsString('DILUAR', $html);
    }

    public function test_kartu_promo_tersembunyi_untuk_kursus_gratis_peserta_terdaftar_dan_promo_yang_sedang_diterapkan(): void
    {
        $course = $this->plain();
        $this->promo()->courses()->attach($course->id);

        // Diterapkan lewat ?promo=: tidak diulang sebagai kartu.
        $this->assertStringNotContainsString('data-promo-card', $this->html($course, '?promo=hemat10'));

        $student = $this->makeUser('student');
        $this->enroll($student, $course);
        $this->assertStringNotContainsString('data-promo-card', $this->actingAs($student)->get('/courses/'.$course->slug)->getContent());

        $free = $this->plain(['title' => 'Gratis', 'slug' => 'gratis', 'price' => 0]);
        $this->promo(['code' => 'GRATISPROMO'])->courses()->attach($free->id);
        $this->assertStringNotContainsString('data-promo-card', $this->html($free));
    }

    public function test_tombol_salin_ditangani_skrip_halaman(): void
    {
        $js = file_get_contents(base_path('resources/js/program-page.js'));

        $this->assertStringContainsString('[data-copy]', $js);
        $this->assertStringContainsString('navigator.clipboard.writeText', $js);
    }

    // ------------------------------------------------------------ E6-3: blok perbandingan sepadan dengan kartu beli

    public function test_blok_perbandingan_memakai_harga_dan_promo_yang_sama_dengan_kartu_beli(): void
    {
        $course = $this->plain(['related_certification_url' => 'https://trilogikaedutama.id/p']);
        $this->module($course);
        $this->promo();

        $html = $this->html($course, '?promo=HEMAT10');

        $compare = substr($html, strpos($html, 'data-program-compare'));
        $compare = substr($compare, 0, strpos($compare, '</section>'));
        $this->assertStringContainsString('Rp135.000', $compare);                       // 150.000 - 10%, sama dengan kartu beli
        $this->assertStringContainsString('data-compare-promo', $compare);
        $this->assertStringContainsString('Kode HEMAT10 diterapkan (harga daftar Rp150.000)', $compare);
        $this->assertStringContainsString('promo=HEMAT10', $compare);                   // tombolnya tidak menghilangkan promo
        $this->assertSame(substr_count($html, 'Rp135.000') >= 3, true);                 // kartu beli, blok perbandingan, bar/penutup
    }

    public function test_klaim_kartu_e_learning_di_blok_perbandingan_mengikuti_data_dan_claims(): void
    {
        config(['program_pages.certificate_two_pages' => false]);
        $withQuiz = $this->plain(['related_certification_url' => 'https://trilogikaedutama.id/p']);
        $this->module($withQuiz, ['video', 'quiz']);
        $noQuiz = $this->plain(['title' => 'Tanpa Kuis', 'slug' => 'tanpa-kuis', 'related_certification_url' => 'https://trilogikaedutama.id/p']);
        $this->module($noQuiz, ['video', 'document']);
        $empty = $this->plain(['title' => 'Kosong', 'slug' => 'kosong', 'related_certification_url' => 'https://trilogikaedutama.id/p']);

        $this->assertStringContainsString('Video & materi PDF per modul, plus kuis — tanpa sesi live', html_entity_decode($this->html($withQuiz)));
        $noQuizHtml = html_entity_decode($this->html($noQuiz));
        $this->assertStringContainsString('Video & materi PDF per modul — tanpa sesi live', $noQuizHtml);
        $this->assertStringNotContainsString('plus kuis', $noQuizHtml);
        $this->assertStringContainsString('Kelas e-learning mandiri — tanpa sesi live', html_entity_decode($this->html($empty)));

        // "(2 halaman)" ikut berubah di blok perbandingan bersama kartu beli (satu sumber: ProgramClaims).
        $this->assertStringNotContainsString('2 halaman', $this->html($withQuiz));
        config(['program_pages.certificate_two_pages' => true]);
        $html = $this->html($withQuiz);
        $compare = substr($html, strpos($html, 'data-program-compare'));
        $this->assertStringContainsString('Sertifikat penyelesaian ber-QR (2 halaman)', substr($compare, 0, strpos($compare, '</section>')));
    }

    // ------------------------------------------------------------ MINOR E6

    public function test_silabus_kosong_tidak_menampilkan_judul(): void
    {
        $course = $this->plain();

        $html = $this->html($course);

        $this->assertStringNotContainsString('Silabus Kelas', $html);
        $this->assertStringNotContainsString('id="silabus"', $html);
        $this->assertStringNotContainsString('belum tersedia', $html);
    }

    public function test_kursus_gratis_tidak_menyebut_metode_pembayaran(): void
    {
        $free = $this->plain(['price' => 0, 'title' => 'Gratis', 'slug' => 'gratis']);
        $paid = $this->plain();

        $freeHtml = $this->html($free);
        $this->assertStringContainsString('Tanpa perlu daftar akun dulu', $freeHtml);
        $this->assertStringNotContainsString('QRIS', $freeHtml);
        $this->assertStringContainsString('QRIS, VA, e-wallet, kartu', $this->html($paid));
    }

    public function test_tautan_beda_hanya_ada_bila_blok_perbandingan_ada(): void
    {
        $with = $this->plain(['related_certification_url' => 'https://trilogikaedutama.id/p']);
        $without = $this->plain(['title' => 'Tanpa BNSP', 'slug' => 'tanpa-bnsp']);

        $withHtml = $this->html($with);
        $this->assertStringContainsString('href="#beda"', $withHtml);
        $this->assertStringContainsString('id="beda"', $withHtml);

        $withoutHtml = $this->html($without);
        $this->assertStringNotContainsString('href="#beda"', $withoutHtml);   // tidak ada tautan mati
        $this->assertStringContainsString('Sertifikasi BNSP adalah program terpisah.', $withoutHtml);
    }
}
