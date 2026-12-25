<?php

namespace Tests\Feature;

use App\Livewire\Classroom\Show;
use App\Livewire\User\Dashboard;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\Lesson;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\ConfiguresMidtransForTests;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\Feature\Security\PostsWebEnroll;
use Tests\TestCase;

/**
 * L-9 (instruksi resmi bagian 2, 3.2, dan "Selesai bila" butir 2): peserta web berbatas (WEB_ENROLL_ACCESS_DAYS = 730) pada kursus yang
 * TIDAK dapat diperpanjang di LMS (draf, gratis, tanpa lama akses NULL atau 0) yang aksesnya tinggal <= 30 hari (hari ke-701) atau sudah
 * habis (hari ke-731):
 *  - tidak ada tombol "Perpanjang Akses" atau "Beli" di dasbor, halaman kelas, maupun halaman program;
 *  - gantinya teks "Masa akses Anda berakhir {tanggal}. Hubungi admin untuk perpanjangan." dengan tautan WhatsApp admin (tersembunyi bila
 *    ADMIN_WHATSAPP kosong), tanpa data pribadi peserta di pesan terisi;
 *  - checkout lewat URL mengarah ke halaman kelas dengan pesan yang sama: bukan 404, tanpa transaksi, tanpa panggilan Snap, expires_at
 *    tidak berubah (tidak ada akses gratis dan tidak pernah akses tanpa batas), rantai pengalihannya berujung di halaman yang hidup;
 *  - kontrol: kursus yang dapat diperpanjang pada keadaan peserta yang sama tidak berubah; peserta tanpa batas, peserta di luar jendela,
 *    pembeli baru, dan pendaftar ulang yang dibatalkan tidak terpengaruh.
 *
 * Gateway Midtrans dipalsukan (fakeSnap); tanggal dibandingkan sebagai teks kolom mentah; waktu dibekukan di 21 Des 2026 10.00 (WEB_NOW).
 * Aman untuk MariaDB dan MySQL 8.
 */
class PerpanjanganKursusTakDapatDiperpanjangTest extends TestCase
{
    use BuildsLmsFixtures;
    use ConfiguresMidtransForTests;
    use PostsWebEnroll;
    use RefreshDatabase;

    private const KALIMAT = 'Masa akses Anda berakhir 20 Desember 2028. Hubungi admin untuk perpanjangan.';

    private const NOMOR = '6281200000000';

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
        config(['program_pages.admin_whatsapp' => self::NOMOR, 'tracking.meta.pixel_id' => null, 'checkout.renewal_window_days' => 30]);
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
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Tak Layak '.$n, 'slug' => 'kelas-tak-layak-'.$n, 'price' => 299000, 'access_duration_days' => 365], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'video-1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course->fresh();
    }

    private function atDay(int $days): void
    {
        Carbon::setTestNow(Carbon::parse(self::WEB_NOW)->addDays($days));
    }

    private function plus(int $days): string
    {
        return Carbon::parse(self::WEB_NOW)->addDays($days)->format('Y-m-d H:i:s');
    }

    /** Peserta dibuat oleh web utama lewat POST /api/v1/enroll yang NYATA (berbatas 730 hari). */
    private function daftarWeb(Course $course): User
    {
        $email = 'peserta'.$course->id.'@contoh.test';
        $this->postWebEnroll(['name' => 'Peserta Web Contoh', 'email' => $email], $course)->assertOk();

        return User::where('email', $email)->firstOrFail();
    }

    private function sebagai(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }

    private function teks(TestResponse|string $response): string
    {
        $html = $response instanceof TestResponse ? $response->getContent() : $response;

        return preg_replace('/\s+/', ' ', $html);
    }

    private function dasbor(User $user): string
    {
        return $this->teks(Livewire::actingAs($user)->test(Dashboard::class)->html());
    }

    private function halamanKelas(User $user, Course $course): TestResponse
    {
        return $this->sebagai($user)->get(route('classroom.show', [$course->slug, $course->lessons()->firstOrFail()->slug]));
    }

    private function tujuanAkhir(Course $course): string
    {
        return $course->status === 'published' ? route('courses.show', $course->slug) : route('dashboard');
    }

    /** Semua tautan WhatsApp di HTML: pesan terisinya hanya boleh memuat judul kursus. */
    private function periksaTautanWhatsapp(string $html, Course $course, User $peserta): int
    {
        preg_match_all('~href="(https://wa\.me/[^"]+)"~', $html, $cocok);
        foreach (array_unique($cocok[1]) as $url) {
            parse_str((string) parse_url(html_entity_decode($url), PHP_URL_QUERY), $kueri);
            if (str_contains($url, 'text=') && str_contains($kueri['text'] ?? '', 'memperpanjang')) {
                $this->assertSame('Halo Admin, saya ingin memperpanjang akses kelas '.$course->title, $kueri['text']);
                $this->assertStringNotContainsString($peserta->name, $kueri['text']);
                $this->assertStringNotContainsString($peserta->email, $kueri['text']);
            }
        }

        return count($cocok[1]);
    }

    // ---------------------------------------------------------------- data

    /**
     * Kursus tidak dapat diperpanjang x keadaan akses x nomor admin. Hari 701 = 29 hari sebelum habis (di jendela, akses masih berlaku);
     * hari 731 = sudah habis. Nomor kosong menyembunyikan tautan WhatsApp (instruksi 3.2).
     *
     * @return array<string, array{0: array<string, mixed>, 1: int, 2: string}>
     */
    public static function kasus(): array
    {
        $kursus = ['draf' => ['status' => 'draft'], 'gratis' => ['price' => 0], 'tanpa durasi (NULL)' => ['access_duration_days' => null], 'durasi 0' => ['access_duration_days' => 0]];
        $hari = ['di jendela (hari 701)' => 701, 'sudah habis (hari 731)' => 731];
        $nomor = ['nomor admin ada' => self::NOMOR, 'nomor admin kosong' => ''];
        $kasus = [];

        foreach ($kursus as $namaKursus => $atribut) {
            foreach ($hari as $namaHari => $h) {
                foreach ($nomor as $namaNomor => $n) {
                    $kasus["{$namaKursus}, {$namaHari}, {$namaNomor}"] = [$atribut, $h, $n];
                }
            }
        }

        return $kasus;
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function kursusTakLayak(): array
    {
        return [
            'draf' => [['status' => 'draft']],
            'gratis' => [['price' => 0]],
            'tanpa durasi (NULL)' => [['access_duration_days' => null]],
            'durasi 0' => [['access_duration_days' => 0]],
        ];
    }

    // ---------------------------------------------------------------- checkout lewat URL

    #[DataProvider('kasus')]
    public function test_checkout_lewat_url_dialihkan_ke_kelas_dengan_pesan_admin_bukan_404_dan_tidak_memberi_akses(array $atribut, int $hari, string $nomor): void
    {
        config(['program_pages.admin_whatsapp' => $nomor]);
        $kursus = $this->kursus($atribut);
        $user = $this->daftarWeb($kursus);
        $awal = $this->rawEnrollment($user, $kursus);
        $this->assertSame($this->plus(730), $awal->expires_at);
        $this->atDay($hari);

        $this->sebagai($user)->get(route('checkout.show', $kursus->slug))
            ->assertRedirect(route('classroom.show', $kursus->slug))
            ->assertSessionHas('error', self::KALIMAT);

        $this->assertSame(0, Transaction::count(), 'Tidak ada transaksi.');
        $this->assertSame([], $this->snapCalls, 'Snap tidak dipanggil.');
        $this->assertSame(0, FmsOutbox::query()->count(), 'Tidak ada penjualan, jadi tidak ada baris outbox.');
        $this->assertSame(1, $this->enrollmentCount($kursus));
        $sesudah = $this->rawEnrollment($user, $kursus);
        $this->assertSame($awal->id, $sesudah->id);
        $this->assertSame($this->plus(730), $sesudah->expires_at, 'expires_at mentah tidak berubah: tidak diperpanjang gratis dan tidak NULL.');
        $this->assertSame($awal->status, $sesudah->status);
        $this->assertSame($hari === 701, Enrollment::userHasAccess($user->id, $kursus->id), 'Akses di jendela tetap sampai tanggalnya; sesudah habis tidak dipulihkan.');
    }

    #[DataProvider('kasus')]
    public function test_rantai_pengalihan_checkout_berujung_di_halaman_yang_hidup_dan_memuat_kalimat_resmi(array $atribut, int $hari, string $nomor): void
    {
        config(['program_pages.admin_whatsapp' => $nomor]);
        $kursus = $this->kursus($atribut);
        $user = $this->daftarWeb($kursus);
        $this->atDay($hari);

        $akhir = $this->sebagai($user)->followingRedirects()->get(route('checkout.show', $kursus->slug));

        $akhir->assertOk();
        $this->assertStringContainsString(self::KALIMAT, $this->teks($akhir), 'Pesan yang sama sampai ke peserta di ujung rantai.');
        $this->assertStringNotContainsString('Perpanjang Akses', $this->teks($akhir));
        $this->assertSame(0, Transaction::count());
    }

    #[DataProvider('kursusTakLayak')]
    public function test_klik_berulang_dan_parameter_promo_tidak_mengubah_hasilnya(array $atribut): void
    {
        $kursus = $this->kursus($atribut);
        $user = $this->daftarWeb($kursus);
        $this->atDay(731);

        foreach ([route('checkout.show', $kursus->slug), route('checkout.show', $kursus->slug).'?promo=ABC123', route('checkout.show', $kursus->slug).'?promo='] as $url) {
            $this->sebagai($user)->get($url)->assertRedirect(route('classroom.show', $kursus->slug))->assertSessionHas('error', self::KALIMAT);
        }

        $this->assertSame(0, Transaction::count());
        $this->assertSame($this->plus(730), $this->rawEnrollment($user, $kursus)->expires_at);
    }

    #[DataProvider('kursusTakLayak')]
    public function test_enrollment_berstatus_completed_diperlakukan_sama_dengan_active(array $atribut): void
    {
        $kursus = $this->kursus($atribut);
        $user = $this->daftarWeb($kursus);
        Enrollment::where('user_id', $user->id)->where('course_id', $kursus->id)->update(['status' => 'completed']);
        $this->atDay(701);

        $this->sebagai($user)->get(route('checkout.show', $kursus->slug).'?promo=ABC')
            ->assertRedirect(route('classroom.show', $kursus->slug))->assertSessionHas('error', self::KALIMAT);

        $this->assertSame(0, Transaction::count());
        $this->assertSame($this->plus(730), $this->rawEnrollment($user, $kursus)->expires_at);
    }

    // ---------------------------------------------------------------- dasbor

    #[DataProvider('kasus')]
    public function test_dasbor_tanpa_tombol_perpanjang_dengan_teks_dan_tautan_admin_yang_tersembunyi_bila_nomor_kosong(array $atribut, int $hari, string $nomor): void
    {
        config(['program_pages.admin_whatsapp' => $nomor]);
        $kursus = $this->kursus($atribut);
        $user = $this->daftarWeb($kursus);
        $this->atDay($hari);

        $dasbor = $this->dasbor($user);

        $this->assertStringContainsString($kursus->title, $dasbor, 'Kelas tetap tampil di daftar peserta.');
        $this->assertStringContainsString('data-access-admin', $dasbor);
        $this->assertStringContainsString(self::KALIMAT, $dasbor);
        $this->assertStringNotContainsString('data-renew-access', $dasbor);
        $this->assertStringNotContainsString('Perpanjang akses', $dasbor);
        $this->assertStringNotContainsString('/checkout/'.$kursus->slug, $dasbor);

        if ($nomor === '') {
            $this->assertStringNotContainsString('data-contact-admin', $dasbor);
            $this->assertStringNotContainsString('wa.me', $dasbor);
        } else {
            $this->assertStringContainsString('data-contact-admin', $dasbor);
            $this->assertSame(1, $this->periksaTautanWhatsapp($dasbor, $kursus, $user));
        }

        if ($hari === 701) {
            $this->assertStringContainsString('Lanjutkan belajar', $dasbor, 'Akses masih berlaku: tombol belajar tetap ada.');
        }
    }

    // ---------------------------------------------------------------- halaman kelas

    #[DataProvider('kasus')]
    public function test_halaman_kelas_menampilkan_teks_admin_saat_di_jendela_dan_mengalihkan_ke_tujuan_yang_hidup_saat_habis(array $atribut, int $hari, string $nomor): void
    {
        config(['program_pages.admin_whatsapp' => $nomor]);
        $kursus = $this->kursus($atribut);
        $user = $this->daftarWeb($kursus);
        $this->atDay($hari);

        $respons = $this->halamanKelas($user, $kursus);

        if ($hari === 701) {
            $kelas = $this->teks($respons->assertOk());
            $this->assertStringContainsString('Akses berlaku s.d. 20 Desember 2028', $kelas);
            $this->assertStringContainsString('data-access-admin', $kelas);
            $this->assertStringContainsString(self::KALIMAT, $kelas);
            $this->assertStringNotContainsString('data-renew-access', $kelas);
            $this->assertStringNotContainsString('/checkout/'.$kursus->slug, $kelas);
            $this->assertSame($nomor === '' ? 0 : 1, substr_count($kelas, 'data-contact-admin'), 'Tautan admin hanya bila nomor terisi.');
            if ($nomor !== '') {
                $this->periksaTautanWhatsapp($kelas, $kursus, $user);
            }
        } else {
            // Akses sudah habis: kelas tidak dibuka. Halaman program kursus terbit hidup; kursus draf diantar ke dasbor (halaman programnya 404).
            $respons->assertRedirect($this->tujuanAkhir($kursus))->assertSessionHas('error', self::KALIMAT);
            $this->assertFalse(Enrollment::userHasAccess($user->id, $kursus->id));
        }
    }

    #[DataProvider('kursusTakLayak')]
    public function test_blok_pratinjau_bagi_peserta_yang_habis_tidak_menawarkan_beli_full_course(array $atribut): void
    {
        config(['program_pages.admin_whatsapp' => self::NOMOR]);
        $kursus = $this->kursus($atribut);
        $kursus->lessons()->firstOrFail()->update(['is_preview' => true]);
        $user = $this->daftarWeb($kursus);
        $this->atDay(731);

        // Pelajaran pratinjau tetap terbuka bagi peserta yang aksesnya habis; blok "Beli Full Course" diganti teks + tautan admin.
        $kelas = $this->teks($this->halamanKelas($user, $kursus)->assertOk());

        $this->assertStringContainsString('data-access-admin', $kelas);
        $this->assertStringContainsString(self::KALIMAT, $kelas);
        $this->assertStringNotContainsString('Beli Full Course', $kelas);
        $this->assertStringNotContainsString('/checkout/'.$kursus->slug, $kelas);
        $this->assertStringContainsString('data-contact-admin', $kelas);
        $this->periksaTautanWhatsapp($kelas, $kursus, $user);
    }

    /** Isi respons 403 dari komponen Livewire (halaman galat memuat pesan abort). Membaca properti terlindung milik Testable. */
    private function isiGalat(\Livewire\Features\SupportTesting\Testable $komponen): string
    {
        return (string) (new \ReflectionProperty($komponen, 'lastState'))->getValue($komponen)->getResponse()->getContent();
    }

    #[DataProvider('kursusTakLayak')]
    public function test_aksi_dari_tab_kelas_yang_terbuka_ditolak_dengan_pesan_hubungi_admin_bila_akses_habis(array $atribut): void
    {
        $kursus = $this->kursus($atribut);
        $user = $this->daftarWeb($kursus);
        $pelajaran = $kursus->lessons()->firstOrFail();
        $this->atDay(100);

        $komponen = Livewire::actingAs($user)->test(Show::class, ['course' => $kursus, 'lesson' => $pelajaran->slug]);
        $this->atDay(731); // akses habis saat tab masih terbuka

        $komponen->call('toggleComplete', true)->assertForbidden();

        $this->assertStringContainsString('Masa akses kelas ini sudah berakhir. Hubungi admin untuk perpanjangan.', $this->isiGalat($komponen));
        $this->assertStringNotContainsString('Muat ulang halaman untuk memperpanjang akses.', $this->isiGalat($komponen));
        $this->assertSame(0, \App\Models\LessonProgress::where('user_id', $user->id)->where('is_completed', true)->count(), 'Progres tidak tersimpan.');
    }

    public function test_kontrol_tab_kelas_kursus_yang_dapat_diperpanjang_tetap_meminta_muat_ulang_untuk_memperpanjang(): void
    {
        $kursus = $this->kursus();
        $user = $this->daftarWeb($kursus);
        $this->atDay(100);

        $komponen = Livewire::actingAs($user)->test(Show::class, ['course' => $kursus, 'lesson' => $kursus->lessons()->firstOrFail()->slug]);
        $this->atDay(731);

        $komponen->call('toggleComplete', true)->assertForbidden();

        $this->assertStringContainsString('Masa akses kelas ini sudah berakhir. Muat ulang halaman untuk memperpanjang akses.', $this->isiGalat($komponen));
    }

    // ---------------------------------------------------------------- halaman selesai (sertifikat)

    #[DataProvider('kursusTakLayak')]
    public function test_halaman_selesai_tanpa_sertifikat_dialihkan_dengan_pesan_admin_ke_tujuan_yang_hidup(array $atribut): void
    {
        $kursus = $this->kursus($atribut);
        $user = $this->daftarWeb($kursus);
        $this->atDay(731);

        $this->sebagai($user)->get(route('course.completed', $kursus->slug))
            ->assertRedirect($this->tujuanAkhir($kursus))
            ->assertSessionHas('error', self::KALIMAT);
    }

    // ---------------------------------------------------------------- halaman program

    #[DataProvider('kasus')]
    public function test_halaman_program_kursus_terbit_tanpa_tombol_beli_dengan_banner_dan_tombol_hubungi_admin_sedangkan_draf_tetap_404(array $atribut, int $hari, string $nomor): void
    {
        config(['program_pages.admin_whatsapp' => $nomor]);
        $kursus = $this->kursus($atribut);
        $user = $this->daftarWeb($kursus);
        $this->atDay($hari);

        if ($kursus->status !== 'published') {
            $this->sebagai($user)->get(route('courses.show', $kursus->slug))->assertNotFound();

            return;
        }

        $program = $this->teks($this->sebagai($user)->get(route('courses.show', $kursus->slug))->assertOk());

        $this->assertSame(1, substr_count($program, 'data-access-admin'));
        $this->assertSame(1, substr_count($program, self::KALIMAT), 'Pesan tampil sekali (blok galat merah ditahan).');
        $this->assertStringNotContainsString('data-renew-access', $program);
        $this->assertStringNotContainsString('data-access-expiring', $program);
        $this->assertStringNotContainsString('data-access-expired', $program);
        $this->assertStringNotContainsString('/checkout/'.$kursus->slug, $program, 'Tidak ada tautan checkout di kartu, bar ponsel, penutup, maupun perbandingan.');
        $this->assertStringNotContainsString('Perpanjang Akses', $program);
        $this->assertStringNotContainsString('data-promo-card', $program);

        if ($hari === 731) {
            // Habis: tombol beli diganti "Hubungi Admin" di setiap posisi (atau hilang bila nomor kosong); tidak ada "Lanjutkan Belajar".
            $this->assertSame(0, substr_count($program, 'data-buy-button'));
            $this->assertStringContainsString('Nilai, progres, dan sertifikat Anda tetap tersimpan.', $program);
            $this->assertStringNotContainsString('data-access-rule', $program, 'Aturan "12 bulan sejak pembelian" tidak ditawarkan kepada peserta yang tidak bisa membeli.');
            $this->assertStringNotContainsString('data-buy-note', $program);
            if ($nomor === '') {
                $this->assertSame(0, substr_count($program, 'data-contact-admin'));
            } else {
                $this->assertGreaterThanOrEqual(2, substr_count($program, 'data-contact-admin'));
            }
        } else {
            // Di jendela: akses masih berlaku, jadi "Lanjutkan Belajar" tetap; hanya banner yang memuat tautan admin.
            $this->assertStringContainsString('data-enrolled', $program);
            $this->assertSame($nomor === '' ? 0 : 1, substr_count($program, 'data-contact-admin'));
        }

        if ($nomor !== '') {
            $this->periksaTautanWhatsapp($program, $kursus, $user);
        }
    }

    /**
     * Pesan yang di-flash ke halaman program tidak digandakan oleh banner admin (survivor audit mutasi M23): tes di atas memuat halaman
     * TANPA flash, jadi "tampil sekali" di sana benar walau blok galat merah tidak ditahan. Di sini flash-nya ada.
     *
     * @return array<string, array{0: array<string, mixed>, 1: int}>
     */
    public static function kursusTerbitTakLayakDanHari(): array
    {
        $kursus = ['gratis' => ['price' => 0], 'tanpa durasi (NULL)' => ['access_duration_days' => null], 'durasi 0' => ['access_duration_days' => 0]];
        $kasus = [];

        foreach ($kursus as $namaKursus => $atribut) {
            $kasus["{$namaKursus}, di jendela (hari 701)"] = [$atribut, 701];
            $kasus["{$namaKursus}, sudah habis (hari 731)"] = [$atribut, 731];
        }

        return $kasus;
    }

    #[DataProvider('kursusTerbitTakLayakDanHari')]
    public function test_pesan_galat_yang_di_flash_tidak_digandakan_oleh_banner_admin_di_halaman_program(array $atribut, int $hari): void
    {
        $kursus = $this->kursus($atribut);
        $user = $this->daftarWeb($kursus);
        $this->atDay($hari);

        $program = $this->teks($this->sebagai($user)->withSession(['error' => self::KALIMAT])->get(route('courses.show', $kursus->slug))->assertOk());

        $this->assertSame(1, substr_count($program, self::KALIMAT), 'Kalimat tampil sekali: di banner, bukan juga di blok galat merah.');
        $this->assertSame(1, substr_count($program, 'data-access-admin'));
        $this->assertStringNotContainsString('data-checkout-error', $program, 'Blok galat checkout ditahan bila banner admin yang membawa pesannya.');
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function kursusTerbitTakLayak(): array
    {
        return ['gratis' => [['price' => 0]], 'tanpa durasi (NULL)' => [['access_duration_days' => null]], 'durasi 0' => [['access_duration_days' => 0]]];
    }

    #[DataProvider('kursusTerbitTakLayak')]
    public function test_rantai_pengalihan_dari_checkout_menampilkan_kalimat_resmi_tepat_sekali_di_halaman_program_peserta_yang_habis(array $atribut): void
    {
        $kursus = $this->kursus($atribut);
        $user = $this->daftarWeb($kursus);
        $this->atDay(731);

        // checkout -> kelas -> halaman program (flash dibawa sepanjang rantai): satu kalimat di banner, tanpa blok galat merah.
        $akhir = $this->teks($this->sebagai($user)->followingRedirects()->get(route('checkout.show', $kursus->slug))->assertOk());

        $this->assertSame(1, substr_count($akhir, self::KALIMAT), 'Pesan tampil sekali di ujung rantai.');
        $this->assertStringNotContainsString('data-checkout-error', $akhir);
        $this->assertStringContainsString('data-access-admin', $akhir);
    }

    // ---------------------------------------------------------------- kontrol: kursus yang dapat diperpanjang tidak berubah

    /** @return array<string, array{0: int}> */
    public static function hariJendelaDanHabis(): array
    {
        return ['di jendela (hari 701)' => [701], 'sudah habis (hari 731)' => [731]];
    }

    #[DataProvider('hariJendelaDanHabis')]
    public function test_kursus_yang_dapat_diperpanjang_pada_keadaan_peserta_yang_sama_tetap_menampilkan_tombol_dan_checkout_membuat_transaksi(int $hari): void
    {
        $kursus = $this->kursus();
        $this->assertTrue($kursus->renewableInLms());
        $user = $this->daftarWeb($kursus);
        $this->atDay($hari);

        $dasbor = $this->dasbor($user);
        $this->assertStringContainsString('data-renew-access', $dasbor);
        $this->assertStringNotContainsString('data-access-admin', $dasbor);
        $this->assertStringNotContainsString('Hubungi admin untuk perpanjangan', $dasbor);

        $program = $this->teks($this->sebagai($user)->get(route('courses.show', $kursus->slug))->assertOk());
        $this->assertStringNotContainsString('data-access-admin', $program);
        $this->assertStringNotContainsString('Hubungi admin untuk perpanjangan', $program);
        $this->assertGreaterThanOrEqual(3, substr_count($program, 'data-renew-access') + ($hari === 731 ? substr_count($program, 'Perpanjang Akses') : 0));
        $this->assertStringContainsString('/checkout/'.$kursus->slug, $program);

        if ($hari === 701) {
            $this->assertStringNotContainsString('data-contact-admin', $this->teks($this->halamanKelas($user, $kursus)->assertOk()));
        }

        $tujuan = (string) $this->sebagai($user)->get(route('checkout.show', $kursus->slug))->assertRedirect()->assertSessionMissing('error')->headers->get('Location');
        $this->assertSame(1, Transaction::count());
        $this->assertStringContainsString('/payment/'.Transaction::firstOrFail()->code, $tujuan, 'Menuju layar pembayaran, seperti pembeli LMS biasa.');
        $this->assertSame($this->plus(730), $this->rawEnrollment($user, $kursus)->expires_at, 'Belum dibayar: belum berubah.');
    }

    // ---------------------------------------------------------------- kontrol: yang tidak boleh berubah

    #[DataProvider('kursusTakLayak')]
    public function test_peserta_tanpa_batas_dan_peserta_di_luar_jendela_tidak_melihat_teks_admin_dan_checkout_ke_kelas_tanpa_pesan(array $atribut): void
    {
        $kursus = $this->kursus($atribut);
        $tanpaBatas = $this->makeUser('student');
        $this->enrollmentState($tanpaBatas, $kursus, 'active', null);
        $luarJendela = $this->daftarWeb($kursus);
        $this->atDay(100);

        foreach ([$tanpaBatas, $luarJendela] as $peserta) {
            $this->sebagai($peserta)->get(route('checkout.show', $kursus->slug))
                ->assertRedirect(route('classroom.show', $kursus->slug))
                ->assertSessionMissing('error');

            $dasbor = $this->dasbor($peserta);
            $this->assertStringNotContainsString('data-access-admin', $dasbor);
            $this->assertStringNotContainsString('Hubungi admin untuk perpanjangan', $dasbor);
            $this->assertStringNotContainsString('data-renew-access', $dasbor);
        }

        $this->assertSame(0, Transaction::count());
        $this->assertNull($this->rawEnrollment($tanpaBatas, $kursus)->expires_at, 'Peserta tanpa batas tetap tanpa batas.');
        $this->assertSame($this->plus(730), $this->rawEnrollment($luarJendela, $kursus)->expires_at);
    }

    public function test_pembeli_baru_kursus_tanpa_durasi_tetap_bisa_membeli_dan_kursus_draf_tetap_404(): void
    {
        // Syarat "dapat diperpanjang" hanya untuk peserta berbatas yang masuk jendela atau habis: pembeli baru tidak berubah.
        $tanpaDurasi = $this->kursus(['access_duration_days' => null]);
        $draf = $this->kursus(['status' => 'draft']);
        $pembeli = $this->makeUser('student');

        $this->sebagai($pembeli)->get(route('checkout.show', $tanpaDurasi->slug))->assertRedirect()->assertSessionMissing('error');
        $this->assertSame(1, Transaction::where('user_id', $pembeli->id)->count());
        $this->assertNull($this->rawEnrollment($pembeli, $tanpaDurasi), 'Belum dibayar: belum terdaftar.');

        $this->sebagai($pembeli)->get(route('checkout.show', $draf->slug))->assertNotFound();
    }

    public function test_pembeli_baru_kursus_gratis_bergabung_dan_pendaftar_ulang_yang_dibatalkan_bergabung_lagi(): void
    {
        $gratis = $this->kursus(['price' => 0]);
        $baru = $this->makeUser('student');
        $dibatalkan = $this->makeUser('student');
        $this->enrollmentState($dibatalkan, $gratis, 'cancelled', '2026-01-01 00:00:00');

        $this->sebagai($baru)->get(route('checkout.show', $gratis->slug))->assertRedirect(route('classroom.show', $gratis->slug))->assertSessionMissing('error');
        $this->assertSame('active', $this->rawEnrollment($baru, $gratis)->status);

        $this->sebagai($dibatalkan)->get(route('checkout.show', $gratis->slug))->assertRedirect(route('classroom.show', $gratis->slug))->assertSessionMissing('error');
        $this->assertSame('active', $this->rawEnrollment($dibatalkan, $gratis)->status, 'Yang dibatalkan bukan peserta: boleh bergabung ulang (perilaku lama).');
        $this->assertSame(0, Transaction::count());
    }

    public function test_pembeli_lms_biasa_berbatas_pada_kursus_gratis_di_jendela_diarahkan_ke_admin_bukan_web_saja(): void
    {
        // L9-U13: aturannya berlaku bagi SEMUA peserta berbatas pada kursus gratis, bukan hanya peserta web (dicatat jujur di usulan).
        $gratis = $this->kursus(['price' => 0]);
        $peserta = $this->makeUser('student');
        $this->enrollmentState($peserta, $gratis, 'active', '2027-01-10 10:00:00');

        $this->sebagai($peserta)->get(route('checkout.show', $gratis->slug))
            ->assertRedirect(route('classroom.show', $gratis->slug))
            ->assertSessionHas('error', 'Masa akses Anda berakhir 10 Januari 2027. Hubungi admin untuk perpanjangan.');

        $this->assertSame('2027-01-10 10:00:00', $this->rawEnrollment($peserta, $gratis)->expires_at, 'Tidak diperpanjang gratis.');
        $this->assertSame(0, Transaction::count());
    }

    public function test_pesan_tidak_memuat_data_pribadi_dan_tidak_ada_log_baru_untuk_percobaan_checkout(): void
    {
        $kursus = $this->kursus(['price' => 0]);
        $user = $this->daftarWeb($kursus);
        $this->atDay(701);
        $records = new \ArrayObject;
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Log\Events\MessageLogged::class, function (\Illuminate\Log\Events\MessageLogged $log) use ($records) {
            $records[] = [$log->level, (string) $log->message, $log->context];
        });

        $this->sebagai($user)->get(route('checkout.show', $kursus->slug))->assertRedirect(route('classroom.show', $kursus->slug));

        $semua = json_encode($records->getArrayCopy());
        $this->assertSame([], $records->getArrayCopy(), 'Percobaan checkout yang dialihkan tidak menulis log apa pun (privasi, tanpa nama atau email peserta).');
        $this->assertStringNotContainsString($user->email, $semua);
        $this->assertStringNotContainsString($user->name, $semua);
        $this->assertStringNotContainsString($user->email, self::KALIMAT);
    }
}
