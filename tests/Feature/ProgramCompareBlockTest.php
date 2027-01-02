<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseEdit;
use App\Models\Course;
use App\Models\Transaction;
use App\Notifications\PaymentInvoiceNotification;
use App\Rules\MainSiteUrl;
use App\Support\ProgramClaims;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E11): blok perbandingan "E-Learning atau Sertifikasi BNSP?", field admin per kursus, validasi tautan web
 * utama, aturan klaim kode alumni (7.3), dan nama produk "E-Learning Mandiri" di email/layar sukses.
 */
class ProgramCompareBlockTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private function programCourse(array $attributes = []): Course
    {
        return $this->makeCourse(null, array_merge([
            'title' => 'Professional Trainer',
            'slug' => 'professional-trainer',
            'price' => 299000,
            'related_certification_url' => 'https://trilogikaedutama.id/program/tot-level-4',
            'certification_price_label' => 'mulai Rp2.025.000',
            'certification_requirements' => 'WNI min. 21 th · min. D3 atau SMA + 3 th kerja · mengajar min. 2 th',
            'alumni_discount_percent' => 10,
        ], $attributes));
    }

    // ------------------------------------------------------------ Rule MainSiteUrl

    #[DataProvider('urlProvider')]
    public function test_aturan_tautan_web_utama(string $url, bool $valid): void
    {
        $this->assertSame($valid, MainSiteUrl::isValid($url), $url);
    }

    public static function urlProvider(): array
    {
        return [
            'domain utama' => ['https://trilogikaedutama.id/program/tot', true],
            'tanpa path' => ['https://trilogikaedutama.id', true],
            'subdomain' => ['https://www.trilogikaedutama.id/tot-level-4', true],
            'huruf besar' => ['https://TrilogikaEdutama.ID/tot', true],
            'dengan query dan fragmen' => ['https://trilogikaedutama.id/tot?ref=a#harga', true],
            'http ditolak' => ['http://trilogikaedutama.id/tot', false],
            'domain lain' => ['https://contoh.com/tot', false],
            'domain menyerupai di ujung' => ['https://trilogikaedutama.id.penyerang.com/tot', false],
            'awalan menempel' => ['https://eviltrilogikaedutama.id/tot', false],
            'kredensial menyamar' => ['https://trilogikaedutama.id@penyerang.com/tot', false],
            'dengan port' => ['https://trilogikaedutama.id:8443/tot', false],
            'skema lain' => ['ftp://trilogikaedutama.id/tot', false],
            'javascript' => ['javascript:alert(1)', false],
            'tanpa skema' => ['trilogikaedutama.id/tot', false],
            'ada spasi' => ['https://trilogikaedutama.id/to t', false],
            'kosong' => ['', false],
        ];
    }

    // ------------------------------------------------------------ Form admin

    private function admin()
    {
        return $this->makeUser('admin');
    }

    public function test_admin_menyimpan_semua_isian_program_bnsp(): void
    {
        $course = $this->makeCourse(null, ['price' => 299000]);

        Livewire::actingAs($this->admin())
            ->test(CourseEdit::class, ['course' => $course])
            ->set('related_certification_url', ' https://trilogikaedutama.id/program/tot ')
            ->set('certification_price_label', 'mulai Rp2.025.000')
            ->set('certification_requirements', 'WNI min. 21 th')
            ->set('alumni_discount_percent', '15')
            ->call('update')
            ->assertHasNoErrors();

        $course->refresh();
        $this->assertSame('https://trilogikaedutama.id/program/tot', $course->related_certification_url);
        $this->assertSame('mulai Rp2.025.000', $course->certification_price_label);
        $this->assertSame('WNI min. 21 th', $course->certification_requirements);
        $this->assertSame(15, $course->alumni_discount_percent);
    }

    public function test_admin_mengosongkan_isian_menjadi_null(): void
    {
        $course = $this->programCourse();

        Livewire::actingAs($this->admin())
            ->test(CourseEdit::class, ['course' => $course])
            ->set('related_certification_url', '')
            ->set('certification_price_label', '')
            ->set('certification_requirements', '')
            ->set('alumni_discount_percent', '')
            ->call('update')
            ->assertHasNoErrors();

        $course->refresh();
        $this->assertNull($course->related_certification_url);
        $this->assertNull($course->certification_price_label);
        $this->assertNull($course->certification_requirements);
        $this->assertNull($course->alumni_discount_percent);
    }

    #[DataProvider('invalidUrlProvider')]
    public function test_form_menolak_tautan_di_luar_web_utama(string $url): void
    {
        $course = $this->makeCourse();

        Livewire::actingAs($this->admin())
            ->test(CourseEdit::class, ['course' => $course])
            ->set('related_certification_url', $url)
            ->call('update')
            ->assertHasErrors(['related_certification_url']);

        $this->assertNull($course->fresh()->related_certification_url);
    }

    public static function invalidUrlProvider(): array
    {
        return [
            ['http://trilogikaedutama.id/tot'],
            ['https://contoh.com/tot'],
            ['https://trilogikaedutama.id.penyerang.com/tot'],
            ['https://trilogikaedutama.id@penyerang.com/tot'],
        ];
    }

    #[DataProvider('invalidPercentProvider')]
    public function test_form_menolak_persen_alumni_di_luar_0_sampai_50($value): void
    {
        $course = $this->makeCourse();

        Livewire::actingAs($this->admin())
            ->test(CourseEdit::class, ['course' => $course])
            ->set('alumni_discount_percent', $value)
            ->call('update')
            ->assertHasErrors(['alumni_discount_percent']);
    }

    public static function invalidPercentProvider(): array
    {
        return [[51], [-1], ['abc'], ['10.5']];
    }

    public function test_instruktur_tidak_bisa_mengubah_isian_program_bnsp(): void
    {
        $instructor = $this->makeUser('instructor');
        $course = $this->programCourse(['instructor_id' => $instructor->id]);

        Livewire::actingAs($instructor)
            ->test(CourseEdit::class, ['course' => $course])
            ->set('related_certification_url', 'https://contoh.com/jahat') // bukan web utama: tetap tidak memblokir simpan
            ->set('certification_price_label', 'Rp1')
            ->set('certification_requirements', 'diubah')
            ->set('alumni_discount_percent', 50)
            ->call('update')
            ->assertHasNoErrors();

        $course->refresh();
        $this->assertSame('https://trilogikaedutama.id/program/tot-level-4', $course->related_certification_url);
        $this->assertSame('mulai Rp2.025.000', $course->certification_price_label);
        $this->assertSame(10, $course->alumni_discount_percent);
    }

    public function test_bagian_isian_hanya_tampil_untuk_admin(): void
    {
        $instructor = $this->makeUser('instructor');
        $course = $this->makeCourse($instructor);

        Livewire::actingAs($instructor)->test(CourseEdit::class, ['course' => $course])
            ->assertDontSee('Program Sertifikasi BNSP Terkait');

        Livewire::actingAs($this->admin())->test(CourseEdit::class, ['course' => $course])
            ->assertSee('Program Sertifikasi BNSP Terkait');
    }

    // ------------------------------------------------------------ Blok perbandingan di halaman program

    public function test_blok_tampil_di_halaman_program_dengan_dua_kartu(): void
    {
        $course = $this->programCourse();

        $html = $this->get('/courses/'.$course->slug)->assertOk()->getContent();

        $this->assertStringContainsString('data-program-compare', $html);
        $this->assertStringContainsString('E-Learning atau Sertifikasi BNSP?', $html);
        $this->assertStringContainsString('Halaman ini', $html);
        $this->assertStringContainsString('Rp299.000', $html);
        $this->assertStringContainsString('Beli Kelas Sekarang', $html);
        $this->assertStringContainsString('Program terpisah · web utama', $html);
        $this->assertStringContainsString('mulai Rp2.025.000', $html);
        // Syarat tampil sebagai poin (detail di ProgramSyaratBnspPoinTest): contoh di fixture dipecah pada " · ".
        $this->assertStringContainsString('data-compare-requirements', $html);
        $this->assertMatchesRegularExpression('#<li>WNI min\. 21 th</li>#', $html);
        $this->assertStringContainsString('Lihat di Web Utama', $html);
        $this->assertStringContainsString('Sertifikat penyelesaian ber-QR', $html);
    }

    public function test_tombol_beli_mengarah_ke_checkout_kursus_ini(): void
    {
        $course = $this->programCourse();

        $html = $this->get('/courses/'.$course->slug)->getContent();

        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('checkout.show', $course->slug), '#').'"[^>]*data-buy-button[^>]*data-track-source="compare"#', $html);
    }

    public function test_tombol_web_utama_membawa_utm_tetap(): void
    {
        $course = $this->programCourse();

        $html = $this->get('/courses/'.$course->slug)->getContent();

        $expected = 'https://trilogikaedutama.id/program/tot-level-4?utm_source=lms&amp;utm_medium=program_page&amp;utm_campaign=professional-trainer';
        $this->assertStringContainsString('href="'.$expected.'"', $html);
        $this->assertStringContainsString('rel="noopener"', $html);
    }

    public function test_tanpa_tautan_program_bnsp_blok_tidak_tampil(): void
    {
        $course = $this->programCourse(['related_certification_url' => null]);

        $html = $this->get('/courses/'.$course->slug)->assertOk()->getContent();

        $this->assertStringNotContainsString('data-program-compare', $html);
        $this->assertStringNotContainsString('E-Learning atau Sertifikasi BNSP?', $html);
    }

    public function test_harga_dan_syarat_kosong_disembunyikan_tanpa_placeholder(): void
    {
        $course = $this->programCourse(['certification_price_label' => null, 'certification_requirements' => null]);

        $html = $this->get('/courses/'.$course->slug)->getContent();

        $this->assertStringContainsString('data-program-compare', $html);
        $this->assertStringNotContainsString('data-compare-requirements', $html);
        $this->assertStringNotContainsString('Syarat:', $html);
        $this->assertStringNotContainsString('mulai Rp', $html);
    }

    public function test_peserta_terdaftar_melihat_lanjutkan_belajar_bukan_tombol_beli(): void
    {
        $course = $this->programCourse();
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $html = $this->actingAs($student)->get('/courses/'.$course->slug)->getContent();

        $compare = substr($html, strpos($html, 'data-program-compare'));
        $compare = substr($compare, 0, strpos($compare, '</section>'));
        $this->assertStringContainsString('Lanjutkan Belajar', $compare);
        $this->assertStringNotContainsString('data-track-source="compare"', $compare);
    }

    public function test_kursus_gratis_menampilkan_gratis_dan_bergabung(): void
    {
        $course = $this->programCourse(['price' => 0]);

        $html = $this->get('/courses/'.$course->slug)->getContent();

        $compare = substr($html, strpos($html, 'data-program-compare'));
        $compare = substr($compare, 0, strpos($compare, '</section>'));
        $this->assertStringContainsString('Gratis', $compare);
        $this->assertStringContainsString('Bergabung Gratis', $compare);
    }

    public function test_baris_keunggulan_program_bnsp_per_slug_dengan_cadangan_umum(): void
    {
        $tot = $this->programCourse();
        $this->get('/courses/'.$tot->slug)
            ->assertSee('Sesi live bersama Master Trainer + uji kompetensi')
            ->assertSee('Sertifikat Kompetensi BNSP + gelar CPT bila kompeten');

        // Kursus lain tidak boleh otomatis menjanjikan gelar CPT / Master Trainer.
        $lain = $this->programCourse(['title' => 'Skema Chef', 'slug' => 'skema-chef']);
        $html = $this->get('/courses/'.$lain->slug)->getContent();
        $this->assertStringContainsString('Sesi live bersama trainer + uji kompetensi', $html);
        $this->assertStringNotContainsString('CPT', $html);
        $this->assertStringNotContainsString('Master Trainer', $html);
    }

    public function test_isian_admin_di_blok_di_escape(): void
    {
        $course = $this->programCourse([
            'certification_price_label' => '<script>alert(1)</script>mulai Rp1',
            'certification_requirements' => '<img src=x onerror=alert(2)>',
        ]);

        $html = $this->get('/courses/'.$course->slug)->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror=alert(2)>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    // ------------------------------------------------------------ Aturan klaim 7.3: kode alumni

    public function test_klaim_alumni_tersembunyi_sebelum_kode_alumni_bisa_ditukar(): void
    {
        config(['program_pages.alumni_codes_redeemable' => false]);
        $course = $this->programCourse();

        $this->assertNull(ProgramClaims::alumniDiscount($course));
        $this->get('/courses/'.$course->slug)->assertOk()->assertDontSee('kode potongan')->assertDontSee('data-alumni-claim', false);
    }

    public function test_klaim_alumni_tampil_dengan_harga_setelah_potongan_seperti_desain(): void
    {
        config(['program_pages.alumni_codes_redeemable' => true]);
        $course = $this->programCourse();

        $this->assertSame(['percent' => 10, 'discounted_price' => 1822500], ProgramClaims::alumniDiscount($course));

        $html = $this->get('/courses/'.$course->slug)->getContent();
        $this->assertStringContainsString('data-alumni-claim', $html);
        $this->assertMatchesRegularExpression('/kode potongan 10%\s+— program Sertifikasi BNSP jadi sekitar Rp1\.822\.500\./', $html);
    }

    public function test_klaim_alumni_tanpa_angka_harga_tidak_mengarang_harga(): void
    {
        config(['program_pages.alumni_codes_redeemable' => true]);
        $course = $this->programCourse(['certification_price_label' => 'Hubungi kami']);

        $this->assertSame(['percent' => 10, 'discounted_price' => null], ProgramClaims::alumniDiscount($course));

        $html = $this->get('/courses/'.$course->slug)->getContent();
        $this->assertStringContainsString('kode potongan 10%', $html);
        $this->assertStringNotContainsString('jadi sekitar', $html);
    }

    #[DataProvider('noDiscountProvider')]
    public function test_klaim_alumni_tersembunyi_bila_persen_tidak_terisi($percent): void
    {
        config(['program_pages.alumni_codes_redeemable' => true]);
        $course = $this->programCourse(['alumni_discount_percent' => $percent]);

        $this->assertNull(ProgramClaims::alumniDiscount($course));
        $this->get('/courses/'.$course->slug)->assertDontSee('kode potongan');
    }

    public static function noDiscountProvider(): array
    {
        return [[null], [0]];
    }

    #[DataProvider('priceLabelProvider')]
    public function test_membaca_harga_dari_teks_bebas(?string $label, ?int $expected): void
    {
        $this->assertSame($expected, ProgramClaims::priceFromLabel($label));
    }

    public static function priceLabelProvider(): array
    {
        return [
            ['mulai Rp2.025.000', 2025000],
            ['Rp 2.025.000 per orang', 2025000],
            ['Rp500.000', 500000],
            ['rp1.500', 1500],
            ['Rp2.025.000 - Rp3.500.000', 2025000],
            ['Hubungi kami', null],
            ['2.025.000', null],
            ['Rp0', null],
            ['', null],
            [null, null],
        ];
    }

    public function test_tautan_web_utama_mempertahankan_query_dan_fragmen_milik_admin(): void
    {
        $course = $this->programCourse(['related_certification_url' => 'https://trilogikaedutama.id/tot?ref=abc&utm_source=lama#harga']);

        $url = ProgramClaims::certificationUrl($course);

        $this->assertSame(
            'https://trilogikaedutama.id/tot?ref=abc&utm_source=lms&utm_medium=program_page&utm_campaign=professional-trainer#harga',
            $url
        );
        $this->assertStringContainsString('utm_medium=checkout_success', ProgramClaims::certificationUrl($course, 'checkout_success'));
        $this->assertNull(ProgramClaims::certificationUrl($this->programCourse(['slug' => 'x-y', 'title' => 'X', 'related_certification_url' => null])));
    }

    // ------------------------------------------------------------ Nama produk: E-Learning Mandiri

    private function paidTransaction(Course $course): Transaction
    {
        $buyer = $this->makeUser('student');

        return Transaction::create([
            'user_id' => $buyer->id,
            'course_id' => $course->id,
            'code' => Transaction::generateCode('TRX'),
            'original_amount' => 299000,
            'amount' => 299000,
            'discount_amount' => 0,
            'status' => 'paid',
        ]);
    }

    public function test_layar_sukses_menyebut_e_learning_mandiri(): void
    {
        $course = $this->programCourse();
        $transaction = $this->paidTransaction($course);

        $this->actingAs($transaction->user)
            ->get(route('checkout.success', $transaction->code))
            ->assertOk()
            ->assertSee('E-Learning Mandiri')
            ->assertSee('Professional Trainer');
    }

    public function test_email_pembayaran_menyebut_e_learning_mandiri(): void
    {
        $course = $this->programCourse();
        $transaction = $this->paidTransaction($course);

        $html = (string) (new PaymentInvoiceNotification($transaction))->toMail($transaction->user)->render();

        $this->assertStringContainsString('E-Learning Mandiri', $html);
        $this->assertStringNotContainsString('📚 Kursus', $html);
    }
}
