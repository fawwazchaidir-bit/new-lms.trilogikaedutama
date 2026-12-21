<?php

namespace Tests\Feature;

use App\Livewire\Payment\Show as PaymentShow;
use App\Models\Bundle;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Transaction;
use App\Services\CheckoutService;
use App\Support\ProgramClaims;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Feature\Concerns\ConfiguresMidtransForTests;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-4: aturan masa akses ("Akses 12 bulan sejak pembelian") tampil di halaman produk, ringkasan checkout, dan syarat
 * pembelian (pernyataan e-learning di layar 1 tamu dan layar 3 pembayaran) HANYA bila courses.access_duration_days terisi.
 * Kursus tanpa batas waktu tidak menampilkan apa pun (pembeli lama dan kursus lama tidak berubah).
 */
class AccessRuleTextTest extends TestCase
{
    use BuildsLmsFixtures;
    use ConfiguresMidtransForTests;
    use RefreshDatabase;

    private const RULE = 'Akses 12 bulan sejak pembelian.';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->setUpMidtransKeys();
        $this->fakeSnap();
    }

    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course;
    }

    // ------------------------------------------------------------ kalimatnya

    public function test_kalimat_aturan_mengikuti_durasi_kursus_dan_kosong_bila_tanpa_batas(): void
    {
        foreach ([[365, 'Akses 12 bulan sejak pembelian'], [90, 'Akses 3 bulan sejak pembelian'], [45, 'Akses 45 hari sejak pembelian']] as [$days, $expected]) {
            $this->assertSame($expected, ProgramClaims::accessRule($this->course(['slug' => 'k-'.$days, 'title' => 'K '.$days, 'access_duration_days' => $days])), (string) $days);
        }

        $this->assertNull(ProgramClaims::accessRule($this->course(['slug' => 'k-null', 'title' => 'K null', 'access_duration_days' => null])));
        $this->assertNull(ProgramClaims::accessRule($this->course(['slug' => 'k-nol', 'title' => 'K nol', 'access_duration_days' => 0])));
        $this->assertNull(ProgramClaims::accessRule(null));
    }

    public function test_sebelum_kolom_masa_akses_ada_tidak_ada_klaim_tambahan(): void
    {
        $course = new Course(['title' => 'Tanpa kolom']);

        $this->assertNull(ProgramClaims::accessRule($course), 'atribut tidak dimuat: jangan menebak');
    }

    public function test_aturan_untuk_beberapa_kursus(): void
    {
        $a = $this->course(['slug' => 'a', 'title' => 'A', 'access_duration_days' => 365]);
        $b = $this->course(['slug' => 'b', 'title' => 'B', 'access_duration_days' => 365]);
        $c = $this->course(['slug' => 'c', 'title' => 'C', 'access_duration_days' => 90]);
        $d = $this->course(['slug' => 'd', 'title' => 'D', 'access_duration_days' => null]);

        $this->assertSame('Akses 12 bulan sejak pembelian', ProgramClaims::accessRuleForCourses([$a, $b]));
        $this->assertNull(ProgramClaims::accessRuleForCourses([$d]));
        $this->assertNull(ProgramClaims::accessRuleForCourses([]));
        $this->assertStringContainsString('Masa akses tiap kelas dihitung sejak pembelian', (string) ProgramClaims::accessRuleForCourses([$a, $c]));
        $this->assertStringContainsString('Masa akses tiap kelas dihitung sejak pembelian', (string) ProgramClaims::accessRuleForCourses([$a, $d]));
    }

    // ------------------------------------------------------------ halaman produk

    public function test_halaman_produk_menampilkan_aturan_hanya_bila_durasi_terisi(): void
    {
        $course = $this->course(['access_duration_days' => 365]);

        $html = $this->get('/courses/'.$course->slug)->assertOk()->getContent();
        $this->assertStringContainsString('data-access-rule', $html);
        $this->assertStringContainsString(self::RULE, $html);

        $course->update(['access_duration_days' => null]);
        $html = $this->get('/courses/'.$course->slug)->assertOk()->getContent();
        $this->assertStringNotContainsString('data-access-rule', $html);
        $this->assertStringNotContainsString('sejak pembelian.', $html);
    }

    public function test_peserta_yang_sudah_punya_akses_tidak_melihat_aturan_di_kartu_beli(): void
    {
        $course = $this->course(['access_duration_days' => 365]);
        $user = $this->makeUser('student');
        $this->enroll($user, $course);

        $html = $this->actingAs($user)->get('/courses/'.$course->slug)->assertOk()->getContent();

        $this->assertStringNotContainsString('data-access-rule', $html);
    }

    // ------------------------------------------------------------ ringkasan checkout dan syarat pembelian (tamu, layar 1)

    public function test_layar_1_tamu_memuat_aturan_di_ringkasan_dan_di_syarat_pembelian(): void
    {
        $course = $this->course(['access_duration_days' => 365]);

        $html = $this->get('/checkout/'.$course->slug)->assertOk()->getContent();

        // Dua kemunculan: ringkasan pesanan dan di bawah pernyataan e-learning (syarat pembelian).
        $this->assertSame(2, substr_count($html, 'data-access-rule'));
        $this->assertSame(2, substr_count($html, self::RULE));
        $this->assertMatchesRegularExpression('/data-elearning-ack.*?'.preg_quote(config('checkout.elearning_ack_text'), '/').'<span class="block mt-1 text-\[13px\] text-muted" data-access-rule>'.preg_quote(self::RULE, '/').'/s', $html);
        // Teks pernyataan yang dicatat sebagai bukti persetujuan tidak berubah.
        $this->assertStringContainsString(config('checkout.elearning_ack_text'), $html);
    }

    public function test_layar_1_tamu_tanpa_durasi_tidak_memuat_aturan(): void
    {
        $course = $this->course(['access_duration_days' => null]);

        $html = $this->get('/checkout/'.$course->slug)->assertOk()->getContent();

        $this->assertStringNotContainsString('data-access-rule', $html);
        $this->assertStringContainsString(config('checkout.elearning_ack_text'), $html);
    }

    // ------------------------------------------------------------ layar 3 pembayaran (pengguna login)

    public function test_layar_pembayaran_kursus_memuat_aturan_di_ringkasan_dan_syarat_pembelian(): void
    {
        $course = $this->course(['access_duration_days' => 365]);
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $course);

        $html = Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $trx])->html();

        $this->assertSame(2, substr_count($html, 'data-access-rule'));
        $this->assertSame(2, substr_count($html, self::RULE));
        $this->assertStringContainsString(config('checkout.elearning_ack_text'), $html);
    }

    public function test_layar_pembayaran_kursus_tanpa_durasi_tidak_memuat_aturan(): void
    {
        $course = $this->course(['access_duration_days' => null]);
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, $course);

        $html = Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $trx])->html();

        $this->assertStringNotContainsString('data-access-rule', $html);
    }

    public function test_layar_pembayaran_bundle_memuat_aturan_bersama_atau_kalimat_umum(): void
    {
        $buyer = $this->makeUser('student');
        $a = $this->course(['slug' => 'a', 'title' => 'A', 'access_duration_days' => 365]);
        $b = $this->course(['slug' => 'b', 'title' => 'B', 'access_duration_days' => 365]);
        $bundle = Bundle::create(['title' => 'Paket', 'slug' => 'paket', 'price' => 500000, 'is_active' => true]);
        $bundle->courses()->attach([$a->id, $b->id]);
        $trx = app(CheckoutService::class)->findOrCreateBundleTransaction($buyer, $bundle->load('courses'))['transaction'];

        $html = Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $trx])->html();
        $this->assertSame(2, substr_count($html, self::RULE), 'ringkasan bundle dan syarat pembelian');

        $b->update(['access_duration_days' => 90]);
        $html = Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => Transaction::find($trx->id)])->html();
        $this->assertStringNotContainsString(self::RULE, $html);
        $this->assertSame(2, substr_count($html, 'Masa akses tiap kelas dihitung sejak pembelian'));

        $a->update(['access_duration_days' => null]);
        $b->update(['access_duration_days' => null]);
        $html = Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => Transaction::find($trx->id)])->html();
        $this->assertStringNotContainsString('data-access-rule', $html);
    }
}
