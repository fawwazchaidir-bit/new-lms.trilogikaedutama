<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseEdit;
use App\Models\Bundle;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\ConfiguresMidtransForTests;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\Feature\Security\PostsWebEnroll;
use Tests\TestCase;

/**
 * L-9 (tinjauan ketahanan RC-1; sebelumnya usulan L9-U11): transaksi perpanjangan yang SUDAH dibuat (status pending) dilunasi tanpa
 * memeriksa kursusnya lagi (CheckoutService, kode uang: tidak disentuh). Bila admin mengosongkan "Lama akses" kursus di antara
 * pembuatan dan pelunasan, Enrollment::grantByPurchase menghitung durasi 0 dan mengosongkan expires_at: peserta berbatas (mis. peserta
 * web 730 hari) menjadi TANPA BATAS. Satu-satunya penulis courses.access_duration_days adalah komponen admin CourseEdit, jadi
 * penjaganya di sana: pengosongan (nilai bergantung > 0 menjadi kosong) ditolak selama ada transaksi pending yang masih hidup (dibuat
 * <= 24 jam lalu, atau bertanda perlu tinjauan; aturan yang sama dengan CheckoutService::discardIfStale) milik peserta berbatas pada
 * kursus itu, langsung atau lewat bundel. Yang tidak berubah: mengubah angka, mengisi dari kosong, menyimpan kolom lain, pembeli baru,
 * peserta tanpa batas, transaksi yang sudah lunas atau kedaluwarsa, dan instruktur (tidak melihat isian ini).
 *
 * Aman untuk MariaDB dan MySQL 8; gateway Midtrans dipalsukan (fakeSnap); waktu dibekukan di 21 Des 2026 10.00.
 */
class KosongkanLamaAksesKursusTest extends TestCase
{
    use BuildsLmsFixtures;
    use ConfiguresMidtransForTests;
    use EnsuresFmsL7Schema;
    use PostsWebEnroll;
    use RefreshDatabase;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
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
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Kosongkan '.$n, 'slug' => 'kelas-kosongkan-'.$n, 'price' => 299000, 'access_duration_days' => 365], $attributes));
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

    /** Peserta web di jendela perpanjangan (hari 701) membuka checkout: transaksi perpanjangan pending dibuat. */
    private function transaksiPerpanjangan(User $user, Course $course): Transaction
    {
        $this->sebagai($user)->get(route('checkout.show', $course->slug))->assertRedirect();
        $transaksi = Transaction::where('user_id', $user->id)->where('course_id', $course->id)->latest('id')->firstOrFail();
        $this->assertSame('pending', $transaksi->status);

        return $transaksi;
    }

    /** Admin menyimpan halaman suntingan kursus dengan "Lama akses" diganti; mengembalikan komponennya untuk asersi galat. */
    private function simpanLamaAkses(Course $course, mixed $nilai): \Livewire\Features\SupportTesting\Testable
    {
        $admin = $this->makeUser('admin');
        $this->app['auth']->forgetGuards();

        return Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $course->fresh()])->set('access_duration_days', $nilai)->call('update');
    }

    private function durasiTersimpan(Course $course): mixed
    {
        return DB::table('courses')->where('id', $course->id)->value('access_duration_days');
    }

    /** Ubah umur transaksi tanpa memicu penjaga lain: created_at mentah. */
    private function umurkan(Transaction $transaksi, string $waktu): void
    {
        DB::table('transactions')->where('id', $transaksi->id)->update(['created_at' => $waktu]);
    }

    // ---------------------------------------------------------------- bahaya yang dibuktikan, lalu ditutup

    public function test_mengosongkan_lama_akses_ditolak_selama_ada_transaksi_perpanjangan_pending_dan_pelunasannya_tetap_memperpanjang_bukan_tanpa_batas(): void
    {
        $kursus = $this->kursus();
        $peserta = $this->daftarWeb($kursus);
        $this->assertSame($this->plus(730), $this->rawEnrollment($peserta, $kursus)->expires_at);
        $this->atDay(701);
        $transaksi = $this->transaksiPerpanjangan($peserta, $kursus);

        $this->simpanLamaAkses($kursus, '')
            ->assertHasErrors('access_duration_days');

        $this->assertSame(365, (int) $this->durasiTersimpan($kursus), 'Pengosongan ditolak: lama akses di basis data tetap 365.');

        $this->lunasi($transaksi);

        $sesudah = $this->rawEnrollment($peserta, $kursus);
        $this->assertNotNull($sesudah->expires_at, 'Peserta berbatas TIDAK menjadi tanpa batas.');
        $this->assertSame(Carbon::parse($this->plus(730))->addDays(365)->format('Y-m-d H:i:s'), $sesudah->expires_at, 'Perpanjangan dari tanggal habis lama + 365 hari.');
    }

    public function test_galat_menyebut_transaksi_menunggu_dan_jalan_keluarnya_dan_tampil_di_bawah_isian_lama_akses(): void
    {
        $kursus = $this->kursus();
        $peserta = $this->daftarWeb($kursus);
        $this->atDay(701);
        $this->transaksiPerpanjangan($peserta, $kursus);

        $komponen = $this->simpanLamaAkses($kursus, '')->assertHasErrors('access_duration_days');
        $pesan = $komponen->errors()->first('access_duration_days');

        $this->assertStringContainsString('transaksi', $pesan);
        $this->assertStringContainsString('menunggu pembayaran', $pesan);
        $this->assertStringContainsString('tanpa batas', $pesan);
        $this->assertStringContainsString('24 jam', $pesan, 'Jalan keluarnya: tunggu lunas atau kedaluwarsa (24 jam).');
        $this->assertStringNotContainsString($peserta->email, $pesan, 'Tanpa data pribadi peserta di pesan.');
        $this->assertStringNotContainsString($peserta->name, $pesan);
        $this->assertStringContainsString($pesan, preg_replace('/\s+/', ' ', html_entity_decode($komponen->html())), 'Pesan terlihat di bawah isian.');
    }

    public function test_penolakan_tidak_menyimpan_kolom_lain_dan_tidak_menyentuh_baris_kursus(): void
    {
        $kursus = $this->kursus();
        $peserta = $this->daftarWeb($kursus);
        $this->atDay(701);
        $this->transaksiPerpanjangan($peserta, $kursus);
        $sebelum = (array) DB::table('courses')->where('id', $kursus->id)->first();

        $admin = $this->makeUser('admin');
        $this->app['auth']->forgetGuards();
        Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $kursus->fresh()])
            ->set('title', 'Judul Baru Yang Tidak Boleh Tersimpan')
            ->set('access_duration_days', '')
            ->call('update')
            ->assertHasErrors('access_duration_days');

        $this->assertSame($sebelum, (array) DB::table('courses')->where('id', $kursus->id)->first(), 'Tidak satu pun kolom kursus berubah.');
    }

    public function test_transaksi_bundel_pending_yang_memuat_kursus_juga_menahan_pengosongan(): void
    {
        $a = $this->kursus();
        $b = $this->kursus();
        $paket = Bundle::create(['title' => 'Paket Kosongkan', 'slug' => 'paket-kosongkan', 'price' => 450000, 'is_active' => true]);
        $paket->courses()->attach([$a->id, $b->id]);
        $peserta = $this->daftarWeb($a);
        $this->atDay(701);

        $this->sebagai($peserta)->get(route('checkout.bundle', $paket->slug))->assertRedirect();
        $transaksi = Transaction::where('user_id', $peserta->id)->where('bundle_id', $paket->id)->firstOrFail();
        $this->assertSame('pending', $transaksi->status);
        $this->assertNull($transaksi->course_id);

        $this->simpanLamaAkses($a, '')->assertHasErrors('access_duration_days');
        $this->assertSame(365, (int) $this->durasiTersimpan($a));

        // Kursus lain dalam bundel yang sama: peserta ini belum berbatas di sana, jadi tidak ada bahaya bagi dia.
        $this->simpanLamaAkses($b, '')->assertHasNoErrors();
        $this->assertNull($this->durasiTersimpan($b));

        $this->lunasi($transaksi);
        $this->assertSame(Carbon::parse($this->plus(730))->addDays(365)->format('Y-m-d H:i:s'), $this->rawEnrollment($peserta, $a)->expires_at);
    }

    // ---------------------------------------------------------------- yang tetap boleh

    public function test_pengosongan_boleh_bila_tidak_ada_transaksi_pending(): void
    {
        $kursus = $this->kursus();
        $this->daftarWeb($kursus);
        $this->atDay(701);

        $this->simpanLamaAkses($kursus, '')->assertHasNoErrors();

        $this->assertNull($this->durasiTersimpan($kursus));
    }

    public function test_pengosongan_boleh_sesudah_transaksi_lunas_dan_tidak_menghapus_batas_peserta_yang_sudah_ada(): void
    {
        $kursus = $this->kursus();
        $peserta = $this->daftarWeb($kursus);
        $this->atDay(701);
        $transaksi = $this->transaksiPerpanjangan($peserta, $kursus);
        $this->lunasi($transaksi);
        $diperpanjang = $this->rawEnrollment($peserta, $kursus)->expires_at;

        $this->simpanLamaAkses($kursus, '')->assertHasNoErrors();

        $this->assertNull($this->durasiTersimpan($kursus));
        $this->assertSame($diperpanjang, $this->rawEnrollment($peserta, $kursus)->expires_at, 'Enrollment yang sudah ada tidak berubah (E17).');
    }

    #[DataProvider('statusSelainPending')]
    public function test_transaksi_yang_bukan_pending_tidak_menahan_pengosongan(string $status): void
    {
        $kursus = $this->kursus();
        $peserta = $this->daftarWeb($kursus);
        $this->atDay(701);
        $transaksi = $this->transaksiPerpanjangan($peserta, $kursus);
        DB::table('transactions')->where('id', $transaksi->id)->update(['status' => $status]);

        $this->simpanLamaAkses($kursus, '')->assertHasNoErrors();

        $this->assertNull($this->durasiTersimpan($kursus));
    }

    /** @return array<string, array{0: string}> */
    public static function statusSelainPending(): array
    {
        return ['dibatalkan' => ['cancelled'], 'kedaluwarsa' => ['expired'], 'gagal' => ['failed']];
    }

    public function test_transaksi_pending_lebih_dari_24_jam_dianggap_basi_seperti_di_checkout_dan_tidak_menahan(): void
    {
        $kursus = $this->kursus();
        $peserta = $this->daftarWeb($kursus);
        $this->atDay(701);
        $transaksi = $this->transaksiPerpanjangan($peserta, $kursus);

        // Tepat di batas: 23 jam 59 menit masih hidup, 24 jam lewat sudah basi.
        $this->umurkan($transaksi, Carbon::now()->subHours(23)->subMinutes(59)->format('Y-m-d H:i:s'));
        $this->simpanLamaAkses($kursus, '')->assertHasErrors('access_duration_days');
        $this->assertSame(365, (int) $this->durasiTersimpan($kursus));

        $this->umurkan($transaksi, Carbon::now()->subHours(24)->subMinute()->format('Y-m-d H:i:s'));
        $this->simpanLamaAkses($kursus, '')->assertHasNoErrors();
        $this->assertNull($this->durasiTersimpan($kursus));
    }

    public function test_transaksi_pending_bertanda_perlu_tinjauan_tetap_menahan_walau_lebih_dari_24_jam(): void
    {
        $kursus = $this->kursus();
        $peserta = $this->daftarWeb($kursus);
        $this->atDay(701);
        $transaksi = $this->transaksiPerpanjangan($peserta, $kursus);
        $this->umurkan($transaksi, Carbon::now()->subDays(5)->format('Y-m-d H:i:s'));
        DB::table('transactions')->where('id', $transaksi->id)->update(['needs_review_at' => Carbon::now()->subDays(4)->format('Y-m-d H:i:s'), 'needs_review_note' => 'uji']);

        // Aturan CheckoutService::discardIfStale: transaksi bertanda tinjauan tidak dibuang, admin yang memutuskan.
        $this->simpanLamaAkses($kursus, '')->assertHasErrors('access_duration_days');
        $this->assertSame(365, (int) $this->durasiTersimpan($kursus));
    }

    public function test_pembeli_baru_dan_peserta_tanpa_batas_dengan_transaksi_pending_tidak_menahan_pengosongan(): void
    {
        $kursus = $this->kursus();
        $pembeliBaru = User::factory()->create();
        $tanpaBatas = User::factory()->create();
        $this->enrollmentState($tanpaBatas, $kursus, 'active', null);

        foreach ([$pembeliBaru, $tanpaBatas] as $i => $user) {
            Transaction::create(['user_id' => $user->id, 'course_id' => $kursus->id, 'code' => 'TRX-UJI-BAHAYA-'.$i, 'original_amount' => 299000, 'amount' => 299000, 'discount_amount' => 0, 'status' => 'pending']);
        }
        $this->assertSame(2, Transaction::where('status', 'pending')->count());

        $this->simpanLamaAkses($kursus, '')->assertHasNoErrors();

        $this->assertNull($this->durasiTersimpan($kursus), 'Kosong = pembelian baru tanpa batas waktu: tidak ada batas yang hilang dari siapa pun.');
    }

    public function test_pendaftar_yang_dibatalkan_dengan_transaksi_pending_tidak_menahan_karena_itu_pembeli_baru(): void
    {
        $kursus = $this->kursus();
        $pembeli = User::factory()->create();
        $this->enrollmentState($pembeli, $kursus, 'cancelled', $this->plus(10));
        Transaction::create(['user_id' => $pembeli->id, 'course_id' => $kursus->id, 'code' => 'TRX-UJI-BATAL', 'original_amount' => 299000, 'amount' => 299000, 'discount_amount' => 0, 'status' => 'pending']);

        // Enrollment cancelled bukan peserta: pelunasan memulainya dari awal sebagai pembeli baru (aturan "kosong = tanpa batas waktu").
        $this->simpanLamaAkses($kursus, '')->assertHasNoErrors();

        $this->assertNull($this->durasiTersimpan($kursus));
    }

    public function test_transaksi_pending_kursus_lain_tidak_menahan(): void
    {
        $kursus = $this->kursus();
        $lain = $this->kursus();
        $peserta = $this->daftarWeb($lain);
        $this->enrollmentState($peserta, $kursus, 'active', $this->plus(10));
        $this->atDay(701);
        $this->transaksiPerpanjangan($peserta, $lain);

        $this->simpanLamaAkses($kursus, '')->assertHasNoErrors();

        $this->assertNull($this->durasiTersimpan($kursus));
        $this->assertSame(365, (int) $this->durasiTersimpan($lain), 'Kursus yang punya transaksi pending tidak ikut berubah.');
    }

    public function test_mengubah_angka_atau_menyimpan_kolom_lain_tetap_boleh_walau_ada_transaksi_pending(): void
    {
        $kursus = $this->kursus();
        $peserta = $this->daftarWeb($kursus);
        $this->atDay(701);
        $this->transaksiPerpanjangan($peserta, $kursus);

        // Mengganti angka: tetap berbatas, jadi bahaya tanpa batas tidak ada.
        $this->simpanLamaAkses($kursus, '90')->assertHasNoErrors();
        $this->assertSame(90, (int) $this->durasiTersimpan($kursus));

        // Tanpa mengubah lama akses (tetap 90): menyimpan judul dan lainnya jalan seperti biasa.
        $admin = $this->makeUser('admin');
        $this->app['auth']->forgetGuards();
        Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $kursus->fresh()])
            ->set('title', 'Judul Diganti Admin')
            ->call('update')
            ->assertHasNoErrors();
        $this->assertSame('Judul Diganti Admin', Course::find($kursus->id)->title);
        $this->assertSame(90, (int) $this->durasiTersimpan($kursus));
    }

    public function test_kursus_yang_memang_tanpa_durasi_tetap_bisa_disimpan_dengan_isian_kosong_walau_ada_transaksi_pending(): void
    {
        $kursus = $this->kursus(['access_duration_days' => null]);
        $pembeli = User::factory()->create();
        $this->enrollmentState($pembeli, $kursus, 'active', $this->plus(10));
        Transaction::create(['user_id' => $pembeli->id, 'course_id' => $kursus->id, 'code' => 'TRX-UJI-KOSONG', 'original_amount' => 299000, 'amount' => 299000, 'discount_amount' => 0, 'status' => 'pending']);

        // Bukan pengosongan (sudah kosong): menyimpan kolom lain tidak boleh gagal hanya karena isian yang tidak berubah.
        $admin = $this->makeUser('admin');
        $this->app['auth']->forgetGuards();
        Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $kursus->fresh()])
            ->set('title', 'Judul Diganti Lagi')
            ->call('update')
            ->assertHasNoErrors();

        $this->assertSame('Judul Diganti Lagi', Course::find($kursus->id)->title);
        $this->assertNull($this->durasiTersimpan($kursus));
    }

    public function test_instruktur_tidak_melihat_isian_dan_tidak_terpengaruh_penjaga(): void
    {
        $instruktur = $this->makeUser('instructor');
        $kursus = $this->makeCourse($instruktur, ['title' => 'Kelas Instruktur', 'slug' => 'kelas-instruktur', 'price' => 299000, 'access_duration_days' => 365]);
        $peserta = User::factory()->create();
        $this->enrollmentState($peserta, $kursus, 'active', $this->plus(10));
        Transaction::create(['user_id' => $peserta->id, 'course_id' => $kursus->id, 'code' => 'TRX-UJI-INSTRUKTUR', 'original_amount' => 299000, 'amount' => 299000, 'discount_amount' => 0, 'status' => 'pending']);

        $this->app['auth']->forgetGuards();
        Livewire::actingAs($instruktur)->test(CourseEdit::class, ['course' => $kursus->fresh()])
            ->set('access_duration_days', '')
            ->set('title', 'Judul Dari Instruktur')
            ->call('update')
            ->assertHasNoErrors();

        $this->assertSame(365, (int) $this->durasiTersimpan($kursus), 'Isian ini milik admin: instruktur tidak mengubahnya.');
        $this->assertSame('Judul Dari Instruktur', Course::find($kursus->id)->title);
    }

    public function test_mengisi_dari_kosong_dan_pengosongan_tanpa_transaksi_tetap_seperti_di_tes_lama(): void
    {
        // Cermin tes lama EnrollmentAccessExpiryTest (tidak diubah): kosong -> 365 -> kosong tanpa transaksi pending selalu boleh.
        $kursus = $this->kursus(['access_duration_days' => null]);

        $this->simpanLamaAkses($kursus, '365')->assertHasNoErrors();
        $this->assertSame(365, (int) $this->durasiTersimpan($kursus));

        $this->simpanLamaAkses($kursus, 0)->assertHasErrors('access_duration_days');
        $this->assertSame(365, (int) $this->durasiTersimpan($kursus));

        $this->simpanLamaAkses($kursus, '')->assertHasNoErrors();
        $this->assertNull($this->durasiTersimpan($kursus));
    }

    public function test_tanpa_penjaga_bahaya_nyata_dikunci_lewat_basis_data_pelunasan_pada_durasi_kosong_membuat_peserta_tanpa_batas(): void
    {
        // Kunci kenyataan di balik penjaga (CheckoutService tidak disentuh): bila durasi kosong lewat jalur mana pun (SQL langsung,
        // impor, kode lain), pelunasan transaksi pending mengosongkan expires_at. Itu sebabnya penjaga ada di satu-satunya penulis
        // (CourseEdit) dan SQL pemeriksaan tetap ada di dokumen L-9 bagian 7.
        $kursus = $this->kursus();
        $peserta = $this->daftarWeb($kursus);
        $this->atDay(701);
        $transaksi = $this->transaksiPerpanjangan($peserta, $kursus);

        DB::table('courses')->where('id', $kursus->id)->update(['access_duration_days' => null]);
        $this->lunasi($transaksi);

        $this->assertNull($this->rawEnrollment($peserta, $kursus)->expires_at);
        $this->assertSame(1, Enrollment::where('user_id', $peserta->id)->where('course_id', $kursus->id)->count());
    }
}
