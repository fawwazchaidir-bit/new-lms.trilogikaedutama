<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\ConfiguresMidtransForTests;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\Feature\Security\PostsWebEnroll;
use Tests\TestCase;

/**
 * L-9 (instruksi resmi 5 butir 2, "juga untuk bundel yang relevan"): pembelian bundel memanggil Enrollment::grantByPurchase untuk SETIAP
 * kursus bundel (CheckoutService::enrollFromTransaction), jadi bundel adalah jalur lain menuju perpanjangan: bundel yang memuat kursus yang
 * peserta web miliki (berbatas 730 hari) tetapi TIDAK dapat diperpanjang di LMS (draf, gratis, tanpa lama akses) akan memperpanjang kursus
 * itu atau, pada kursus tanpa lama akses, menjadikan akses tanpa batas.
 *
 * Aturan CheckoutController::showBundle (kebijakan konservatif, usulan L9-U12): bundel DITOLAK (302 ke kelas kursus penghalang dengan pesan
 * "Masa akses Anda berakhir {tanggal}. Hubungi admin untuk perpanjangan.", nol transaksi, expires_at tidak berubah) bila peserta berbatas
 * pada kursus bundel yang tidak dapat diperpanjang akan DIPERPANJANG (di jendela atau sudah habis) atau DILEPAS batasnya (lama akses <= 0,
 * juga di luar jendela). Di luar jendela dengan lama akses > 0 bundel tetap boleh (aturan E17 untuk semua pembeli, dibayar lewat harga bundel).
 *
 * Matriks (peserta web 730 hari pada kursus A; kursus B biasa belum dimiliki; hari 100 = di luar jendela, 701 = di jendela, 731 = habis):
 *   A gratis      : hari 100 boleh, 701 ditolak, 731 ditolak
 *   A tanpa durasi: ditolak di ketiganya
 *   A draf        : hari 100 boleh, 701 ditolak, 731 ditolak
 *   A dapat diperpanjang: boleh di ketiganya (tidak berubah)
 *
 * Gateway Midtrans dipalsukan (fakeSnap); tanggal dibandingkan sebagai teks kolom mentah; waktu dibekukan. Aman untuk MariaDB dan MySQL 8.
 */
class BundelKursusTakDapatDiperpanjangTest extends TestCase
{
    use BuildsLmsFixtures;
    use ConfiguresMidtransForTests;
    use PostsWebEnroll;
    use RefreshDatabase;

    private const KALIMAT = 'Masa akses Anda berakhir 20 Desember 2028. Hubungi admin untuk perpanjangan.';

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::WEB_NOW);
        Storage::fake('local');
        Storage::fake('public');
        Notification::fake();
        $this->setUpMidtransKeys();
        $this->fakeSnap();
        $this->configureWebEnroll('730');
        config(['program_pages.admin_whatsapp' => '6281200000000', 'tracking.meta.pixel_id' => null, 'checkout.renewal_window_days' => 30]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        \Illuminate\Pagination\Paginator::defaultView('pagination::tailwind');
        \Illuminate\Pagination\Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    // ---------------------------------------------------------------- pembantu

    private function kursus(array $attributes = []): Course
    {
        $n = ++$this->urut;
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Bundel '.$n, 'slug' => 'kelas-bundel-'.$n, 'price' => 299000, 'access_duration_days' => 365], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'video-1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course->fresh();
    }

    private function paket(Course ...$kursus): Bundle
    {
        $paket = Bundle::create(['title' => 'Paket Uji '.$kursus[0]->id, 'slug' => 'paket-uji-'.$kursus[0]->id, 'price' => 450000, 'is_active' => true]);
        $paket->courses()->attach(array_map(fn (Course $c) => $c->id, $kursus));

        return $paket;
    }

    private function atDay(int $days): void
    {
        Carbon::setTestNow(Carbon::parse(self::WEB_NOW)->addDays($days));
    }

    private function plus(int $days): string
    {
        return Carbon::parse(self::WEB_NOW)->addDays($days)->format('Y-m-d H:i:s');
    }

    private function daftarWeb(Course $course, string $email = 'peserta@contoh.test'): User
    {
        $this->postWebEnroll(['name' => 'Peserta Web Contoh', 'email' => $email], $course)->assertOk();

        return User::where('email', $email)->firstOrFail();
    }

    private function sebagai(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }

    private function lunasi(Transaction $transaction): void
    {
        app(CheckoutService::class)->applyGatewayStatus($transaction->fresh(), [
            'transaction_status' => 'settlement', 'fraud_status' => 'accept', 'order_id' => $transaction->code,
            'gross_amount' => (int) $transaction->amount.'.00', 'payment_type' => 'qris',
        ]);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: int, 2: bool}> atribut kursus A, hari, apakah bundel boleh dibeli */
    public static function matriks(): array
    {
        $kasus = [];
        $izin = [
            'gratis' => [['price' => 0], [100 => true, 701 => false, 731 => false]],
            'tanpa durasi' => [['access_duration_days' => null], [100 => false, 701 => false, 731 => false]],
            'durasi 0' => [['access_duration_days' => 0], [100 => false, 701 => false, 731 => false]],
            'draf' => [['status' => 'draft'], [100 => true, 701 => false, 731 => false]],
            'dapat diperpanjang' => [[], [100 => true, 701 => true, 731 => true]],
        ];

        foreach ($izin as $nama => [$atribut, $perHari]) {
            foreach ($perHari as $hari => $boleh) {
                $kasus["A {$nama}, hari {$hari}: ".($boleh ? 'boleh' : 'ditolak')] = [$atribut, $hari, $boleh];
            }
        }

        return $kasus;
    }

    // ---------------------------------------------------------------- matriks

    #[DataProvider('matriks')]
    public function test_bundel_dengan_kursus_milik_peserta_web_mengikuti_matriks(array $atribut, int $hari, bool $boleh): void
    {
        $a = $this->kursus($atribut);
        $b = $this->kursus();
        $paket = $this->paket($a, $b);
        $user = $this->daftarWeb($a);
        $this->atDay($hari);

        $respons = $this->sebagai($user)->get(route('checkout.bundle', $paket->slug));

        if (! $boleh) {
            // Ke kelas kursus penghalang (layout kelas menampilkan pesan; kelas yang sudah habis meneruskan ke halaman program atau dasbor).
            $respons->assertRedirect(route('classroom.show', $a->slug))->assertSessionHas('error', self::KALIMAT);
            $this->assertSame(0, Transaction::count(), 'Nol transaksi.');
            $this->assertSame([], $this->snapCalls, 'Snap tidak dipanggil.');
            $this->assertSame($this->plus(730), $this->rawEnrollment($user, $a)->expires_at, 'expires_at tidak berubah: tidak diperpanjang dan tidak dilepas.');
            $this->assertNull($this->rawEnrollment($user, $b), 'Kursus B tidak ikut terdaftar.');

            // Bukan 404 dan bukan daftar kursus: rantai pengalihan berujung di halaman yang hidup.
            $akhir = $this->sebagai($user)->followingRedirects()->get(route('checkout.bundle', $paket->slug));
            $akhir->assertOk();
            $this->assertStringContainsString(self::KALIMAT, preg_replace('/\s+/', ' ', $akhir->getContent()));
            $this->assertSame(0, Transaction::count());

            return;
        }

        $respons->assertRedirect()->assertSessionMissing('error');
        $this->assertStringContainsString('/payment/', (string) $respons->headers->get('Location'));
        $this->assertSame(1, Transaction::count());
        $this->lunasi(Transaction::firstOrFail());

        // Aturan E17 yang sama untuk semua pembeli: di luar jendela atau di jendela diperpanjang dari tanggal habis; yang sudah habis dari sekarang.
        $this->assertSame($hari === 731 ? $this->plus(731 + 365) : $this->plus(730 + 365), $this->rawEnrollment($user, $a)->expires_at);
        $this->assertSame($this->plus($hari + 365), $this->rawEnrollment($user, $b)->expires_at, 'Kursus B baru: sekarang + lama akses.');
        $this->assertSame(1, $this->enrollmentCount($a));
    }

    // ---------------------------------------------------------------- kursus tanpa durasi: tidak pernah menjadi tanpa batas lewat bundel

    #[DataProvider('hariBundel')]
    public function test_bundel_tidak_pernah_menjadikan_peserta_berbatas_tanpa_batas_pada_kursus_tanpa_durasi(int $hari): void
    {
        $a = $this->kursus(['access_duration_days' => null]);
        $b = $this->kursus();
        $paket = $this->paket($a, $b);
        $user = $this->daftarWeb($a);
        $this->atDay($hari);

        $this->sebagai($user)->get(route('checkout.bundle', $paket->slug))->assertRedirect(route('classroom.show', $a->slug));

        $this->assertSame(0, Transaction::count());
        $this->assertNotNull($this->rawEnrollment($user, $a)->expires_at, 'Batas 730 hari tetap ada.');
        $this->assertSame($this->plus(730), $this->rawEnrollment($user, $a)->expires_at);
    }

    /** @return array<string, array{0: int}> */
    public static function hariBundel(): array
    {
        return ['hari 100 (di luar jendela)' => [100], 'hari 701 (di jendela)' => [701], 'hari 731 (habis)' => [731]];
    }

    public function test_pesan_bundel_menyebut_kursus_penghalang_dan_bukan_data_pribadi(): void
    {
        $a = $this->kursus(['price' => 0]);
        $b = $this->kursus();
        $paket = $this->paket($a, $b);
        $user = $this->daftarWeb($a);
        $this->atDay(731);

        $this->sebagai($user)->get(route('checkout.bundle', $paket->slug))
            ->assertRedirect(route('classroom.show', $a->slug))
            ->assertSessionHas('error', fn (string $pesan) => ! str_contains($pesan, $user->email) && ! str_contains($pesan, $user->name));
    }

    // ---------------------------------------------------------------- kontrol: yang tidak boleh berubah

    public function test_pembeli_baru_bundel_yang_memuat_kursus_tak_layak_tetap_bisa_membeli(): void
    {
        $a = $this->kursus(['access_duration_days' => null]);
        $b = $this->kursus(['price' => 0]);
        $c = $this->kursus(['status' => 'draft']);
        $paket = $this->paket($a, $b, $c);
        $pembeli = $this->makeUser('student');

        $respons = $this->sebagai($pembeli)->get(route('checkout.bundle', $paket->slug));

        $respons->assertRedirect()->assertSessionMissing('error');
        $this->assertStringContainsString('/payment/', (string) $respons->headers->get('Location'));
        $this->assertSame(1, Transaction::where('user_id', $pembeli->id)->count());
    }

    public function test_peserta_tanpa_batas_pada_kursus_tak_layak_tidak_diblokir_dan_tetap_tanpa_batas(): void
    {
        $a = $this->kursus(['access_duration_days' => null]);
        $b = $this->kursus();
        $paket = $this->paket($a, $b);
        $user = $this->makeUser('student');
        $this->enrollmentState($user, $a, 'active', null);
        $this->atDay(731);

        $respons = $this->sebagai($user)->get(route('checkout.bundle', $paket->slug));

        $respons->assertRedirect()->assertSessionMissing('error');
        $this->assertStringContainsString('/payment/', (string) $respons->headers->get('Location'));
        $this->lunasi(Transaction::firstOrFail());
        $this->assertNull($this->rawEnrollment($user, $a)->expires_at, 'Yang sudah tanpa batas tetap tanpa batas.');
        $this->assertSame($this->plus(731 + 365), $this->rawEnrollment($user, $b)->expires_at);
    }

    public function test_bundel_semua_kursus_dimiliki_di_luar_jendela_tetap_ke_katalog_walau_ada_kursus_tak_layak(): void
    {
        // Perilaku lama: semua kursus bundel dimiliki dan masih di luar jendela (atau tanpa batas) -> daftar kursus, tanpa pesan baru.
        $a = $this->kursus(['price' => 0]);
        $b = $this->kursus();
        $paket = $this->paket($a, $b);
        $user = $this->daftarWeb($a);
        $this->postWebEnroll($user, $b)->assertOk();
        $this->atDay(100);

        // A gratis di luar jendela dengan lama akses > 0: tidak diblokir oleh aturan baru; semua dimiliki di luar jendela -> katalog.
        $this->sebagai($user)->get(route('checkout.bundle', $paket->slug))->assertRedirect(route('courses.index'));

        $this->assertSame(0, Transaction::count());
    }

    public function test_bundel_kursus_dapat_diperpanjang_dengan_kursus_baru_tidak_berubah(): void
    {
        $a = $this->kursus();
        $b = $this->kursus(['access_duration_days' => 180]);
        $paket = $this->paket($a, $b);
        $user = $this->daftarWeb($a);
        $this->atDay(701);

        $this->sebagai($user)->get(route('checkout.bundle', $paket->slug))->assertRedirect()->assertSessionMissing('error');
        $this->lunasi(Transaction::firstOrFail());

        $this->assertSame($this->plus(730 + 365), $this->rawEnrollment($user, $a)->expires_at);
        $this->assertSame($this->plus(701 + 180), $this->rawEnrollment($user, $b)->expires_at);
    }
}
