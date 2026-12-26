<?php

namespace Tests\Feature\Midtrans;

use App\Livewire\Admin\TransactionManager;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PengelolaAkun;
use App\Support\MidtransWebhookHealth;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-17 (2.3): indikator kesehatan notifikasi Midtrans di halaman Pembayaran (admin).
 *
 *  - baris kecil "Notifikasi Midtrans terakhir diterima: {waktu WIB} ({x} menit lalu)";
 *  - kotak kuning bila belum pernah ada notifikasi, atau bila lebih dari 7 hari padahal ada transaksi lunas sejak itu;
 *  - hanya pemegang kewenangan keuangan (L-13): admin dan superadmin; instruktur dan peserta tidak melihat apa pun.
 *
 * Waktu dibekukan (Carbon::setTestNow, dikembalikan di tearDown); disk local dipalsukan; Midtrans dipalsukan.
 */
class IndikatorWebhookPembayaranTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const SERVER_KEY = 'SB-Mid-server-test';

    /** Teks persis dari instruksi L-17 (2.3), ditulis ulang di sini (bukan dari konstanta) supaya perubahan teks ketahuan. */
    private const KOTAK_KUNING = 'LMS belum menerima notifikasi Midtrans. Periksa Payment notification URL di dashboard Midtrans (Settings → Payment → Notification URL) memuat https://lms.trilogikaedutama.id/api/midtrans/callback.';

    /** 26 Des 2026 03:28 UTC = 10:28 WIB. */
    private const SEKARANG = '2026-12-26 03:28:00';

    /** Zona waktu bawaan PHP sebelum tes (dipulihkan di tearDown bila sebuah tes menggantinya). */
    private string $zonaAsli;

    protected function setUp(): void
    {
        parent::setUp();

        $this->zonaAsli = date_default_timezone_get();

        config(['services.midtrans.server_key' => self::SERVER_KEY, 'services.midtrans.is_production' => false]);
        Notification::fake();
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse(self::SEKARANG, 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        date_default_timezone_set($this->zonaAsli);
        config(['app.timezone' => $this->zonaAsli]);

        // TransactionManager memakai WithPagination: Livewire menimpa tampilan bawaan Paginator dan hanya
        // mengembalikannya bila komponen selesai tanpa pengecualian. Komponen yang ditolak (403) meninggalkannya, dan tes lain
        // di proses yang sama (LocaleIndonesiaTest) lalu melihat 'livewire::tailwind' (aria-label Inggris). Pola pemulihan yang
        // sama dipakai tes lama (EnrollmentRenewalWindowTest, TeksMasaAksesPenjagaTest, ...).
        Paginator::defaultView('pagination::tailwind');
        Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    // ------------------------------------------------------------------ Helper

    /** Penanda "terakhir diterima" pada waktu UTC tertentu (seperti ditulis webhook). */
    private function tandai(string $utc): void
    {
        Storage::disk('local')->put(MidtransWebhookHealth::PATH, CarbonImmutable::parse($utc, 'UTC')->toIso8601String());
    }

    private function superadmin(): User
    {
        $admin = $this->makeUser('admin');
        app(PengelolaAkun::class)->jadikanSuperadmin(null, $admin);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $admin->fresh();
    }

    /** Transaksi pada status tertentu; paid_at diisi bila diminta (WIB tidak dipakai: kolom UTC). */
    private function trx(string $status, int $amount = 150000, ?string $paymentType = 'bank_transfer', ?string $paidAt = null, ?string $updatedAt = null): Transaction
    {
        $buyer = $this->makeUser('student');

        $trx = Transaction::create([
            'user_id' => $buyer->id,
            'course_id' => $this->makeCourse(null, ['price' => max($amount, 1)])->id,
            'code' => Transaction::generateCode('TRX'),
            'original_amount' => $amount,
            'amount' => $amount,
            'discount_amount' => 0,
            'status' => $status,
            'payment_type' => $paymentType,
            'snap_token' => 'tok-test',
        ]);

        // Tulis langsung: observer dan casts tidak boleh ikut mengubah paid_at / updated_at.
        DB::table('transactions')->where('id', $trx->id)->update([
            'paid_at' => $paidAt,
            'updated_at' => $updatedAt ?? self::SEKARANG,
        ]);

        return $trx->fresh();
    }

    /** Meniru APP_TIMEZONE selain UTC: Eloquent menulis jam dinding zona ini ke kolom tanggal. */
    private function pakaiZonaAplikasi(string $zona): void
    {
        config(['app.timezone' => $zona]);
        date_default_timezone_set($zona);
    }

    private function halaman(?User $aktor = null)
    {
        return Livewire::actingAs($aktor ?? $this->makeUser('admin'))->test(TransactionManager::class);
    }

    // ------------------------------------------------------------------ 1. Baris "terakhir diterima"

    public function test_admin_melihat_baris_waktu_wib_dan_menit_lalu(): void
    {
        $this->tandai('2026-12-26 03:23:00');

        $this->halaman()
            ->assertOk()
            ->assertSee('Notifikasi Midtrans terakhir diterima: 26 Des 2026 10:23 WIB (5 menit lalu)')
            ->assertDontSee(self::KOTAK_KUNING, false);
    }

    public function test_superadmin_juga_melihat_baris_waktu(): void
    {
        $this->tandai('2026-12-26 03:23:00');

        $this->halaman($this->superadmin())
            ->assertOk()
            ->assertSee('Notifikasi Midtrans terakhir diterima: 26 Des 2026 10:23 WIB (5 menit lalu)');
    }

    #[DataProvider('satuanWaktu')]
    public function test_satuan_menit_jam_dan_hari(string $terakhirUtc, string $lalu): void
    {
        $this->tandai($terakhirUtc);

        $teks = MidtransWebhookHealth::snapshot()['teks'];

        $this->assertStringEndsWith('WIB ('.$lalu.')', $teks);
        $this->halaman()->assertSee($lalu, false);
    }

    /** @return array<string, array{string, string}> sekarang = 2026-12-26 03:28:00 UTC */
    public static function satuanWaktu(): array
    {
        return [
            'baru saja (0 menit)' => ['2026-12-26 03:28:00', '0 menit lalu'],
            '59 detik masih 0 menit' => ['2026-12-26 03:27:01', '0 menit lalu'],
            '1 menit' => ['2026-12-26 03:27:00', '1 menit lalu'],
            '119 menit masih menit' => ['2026-12-26 01:29:00', '119 menit lalu'],
            '120 menit menjadi 2 jam' => ['2026-12-26 01:28:00', '2 jam lalu'],
            '47 jam 59 menit masih jam' => ['2026-12-24 03:29:00', '47 jam lalu'],
            '48 jam menjadi 2 hari' => ['2026-12-24 03:28:00', '2 hari lalu'],
            '10 hari' => ['2026-12-16 03:28:00', '10 hari lalu'],
        ];
    }

    public function test_jam_server_mundur_tidak_menghasilkan_menit_negatif(): void
    {
        $this->tandai('2026-12-26 03:58:00'); // 30 menit di masa depan

        $this->assertStringEndsWith('(0 menit lalu)', MidtransWebhookHealth::snapshot()['teks']);
        $this->assertStringNotContainsString('-', MidtransWebhookHealth::snapshot()['teks']);
    }

    public function test_teks_waktu_dipakai_zona_wib_bukan_utc(): void
    {
        $this->tandai('2026-12-25 20:00:00'); // 26 Des 03:00 WIB, lintas tengah malam

        $this->assertStringContainsString('26 Des 2026 03:00 WIB', MidtransWebhookHealth::snapshot()['teks']);
    }

    // ------------------------------------------------------------------ 2. Kotak kuning: belum pernah

    public function test_belum_pernah_ada_notifikasi_menampilkan_kotak_kuning_dengan_teks_persis_instruksi(): void
    {
        $this->halaman()
            ->assertOk()
            ->assertSee('Notifikasi Midtrans terakhir diterima: belum pernah')
            ->assertSee(self::KOTAK_KUNING, false)
            ->assertSeeHtml('data-webhook-peringatan');
    }

    public function test_kotak_kuning_belum_pernah_muncul_tanpa_syarat_transaksi_lunas(): void
    {
        // Hari rilis: belum ada pembayaran, tetapi admin tetap perlu diajak memeriksa Payment notification URL.
        $this->assertSame(0, Transaction::count());
        $this->assertTrue(MidtransWebhookHealth::snapshot()['warn']);
        $this->assertSame('Notifikasi Midtrans terakhir diterima: belum pernah', MidtransWebhookHealth::snapshot()['teks']);
    }

    public function test_teks_kotak_kuning_di_kode_sama_persis_dengan_instruksi(): void
    {
        $this->assertSame(self::KOTAK_KUNING, MidtransWebhookHealth::TEKS_PERINGATAN);
    }

    // ------------------------------------------------------------------ 3. Kotak kuning: lebih dari 7 hari

    public function test_lebih_dari_7_hari_dengan_transaksi_lunas_berbayar_sesudahnya_menampilkan_kotak_kuning(): void
    {
        $this->tandai('2026-12-18 03:00:00'); // 8 hari lalu
        $this->trx('paid', 150000, 'bank_transfer', '2026-12-20 03:00:00');

        $this->halaman()
            ->assertSee('Notifikasi Midtrans terakhir diterima: 18 Des 2026 10:00 WIB (8 hari lalu)')
            ->assertSee(self::KOTAK_KUNING, false);
    }

    public function test_tepat_7_hari_belum_dianggap_lebih_dari_7_hari_dan_sedetik_lebih_sudah(): void
    {
        $this->trx('paid', 150000, 'bank_transfer', '2026-12-26 03:00:00');

        $this->tandai('2026-12-19 03:28:00'); // tepat 7 hari
        $this->assertFalse(MidtransWebhookHealth::snapshot()['warn']);

        $this->tandai('2026-12-19 03:27:59'); // 7 hari lewat 1 detik
        $this->assertTrue(MidtransWebhookHealth::snapshot()['warn']);
    }

    public function test_lebih_dari_7_hari_tanpa_transaksi_lunas_tidak_menampilkan_kotak_kuning(): void
    {
        $this->tandai('2026-12-01 03:00:00');
        $this->trx('pending');
        $this->trx('expired');
        $this->trx('failed');

        $this->halaman()
            ->assertSee('Notifikasi Midtrans terakhir diterima: 01 Des 2026 10:00 WIB (25 hari lalu)')
            ->assertDontSee(self::KOTAK_KUNING, false);
    }

    public function test_lebih_dari_7_hari_hanya_lunas_gratis_atau_manual_tidak_menampilkan_kotak_kuning(): void
    {
        $this->tandai('2026-12-01 03:00:00');
        $this->trx('paid', 0, 'free', '2026-12-20 03:00:00'); // promo 100%: tidak lewat Midtrans
        $this->trx('paid', 150000, 'manual', '2026-12-21 03:00:00'); // admin melunasi sendiri: tidak ada notifikasi

        $this->halaman()->assertDontSee(self::KOTAK_KUNING, false);
        $this->assertFalse(MidtransWebhookHealth::snapshot()['warn']);
    }

    public function test_lunas_sebelum_penanda_terakhir_tidak_dihitung_sesudah(): void
    {
        $this->tandai('2026-12-10 03:00:00');
        $this->trx('paid', 150000, 'bank_transfer', '2026-12-09 03:00:00'); // sebelum notifikasi terakhir

        $this->assertFalse(MidtransWebhookHealth::snapshot()['warn']);
    }

    public function test_lunas_tanpa_paid_at_memakai_updated_at_sebagai_cadangan(): void
    {
        $this->tandai('2026-12-10 03:00:00');
        $this->trx('paid', 150000, 'bank_transfer', null, '2026-12-20 03:00:00');

        $this->assertTrue(MidtransWebhookHealth::snapshot()['warn']);
    }

    public function test_lunas_tanpa_jenis_pembayaran_dihitung_dan_status_success_lama_juga(): void
    {
        $this->tandai('2026-12-10 03:00:00');
        $this->trx('success', 150000, null, '2026-12-20 03:00:00'); // data lama: status success, payment_type kosong

        $this->assertTrue(MidtransWebhookHealth::snapshot()['warn']);
    }

    public function test_sampai_7_hari_dengan_lunas_sesudahnya_tidak_menampilkan_kotak_kuning(): void
    {
        $this->tandai('2026-12-22 03:28:00'); // 4 hari lalu
        $this->trx('paid', 150000, 'bank_transfer', '2026-12-25 03:00:00');

        $this->halaman()
            ->assertSee('(4 hari lalu)')
            ->assertDontSee(self::KOTAK_KUNING, false);
    }

    public function test_kueri_tambahan_hanya_ada_bila_penanda_lebih_dari_7_hari(): void
    {
        $hitung = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            MidtransWebhookHealth::snapshot();
            $n = count(array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'transactions')));
            DB::disableQueryLog();

            return $n;
        };

        $this->assertSame(0, $hitung(), 'belum pernah: tanpa kueri transaksi');

        $this->tandai('2026-12-26 03:00:00');
        $this->assertSame(0, $hitung(), 'baru saja: tanpa kueri transaksi');

        $this->tandai('2026-12-01 03:00:00');
        $this->assertSame(1, $hitung(), 'lebih dari 7 hari: satu kueri exists() ke transaksi');
    }

    // ------------------------------------------------------------------ 3b. Zona waktu aplikasi bukan UTC (Z2)

    public function test_zona_aplikasi_wib_lunas_sebelum_penanda_tidak_dihitung_sesudah(): void
    {
        $this->pakaiZonaAplikasi('Asia/Jakarta');
        $this->tandai('2026-12-18 03:00:00'); // 8 hari lalu: 10:00 WIB

        // Lunas 3 dan 6 jam SEBELUM penanda (00:00 UTC = 07:00 WIB; 21:00 UTC = 04:00 WIB). Kolom ditulis dengan jam dinding WIB.
        // Tanpa konversi zona, 07:00 dan 04:00 dibandingkan dengan 03:00 (UTC) dan terhitung "sesudah": kotak kuning palsu.
        $this->trx('paid', 150000, 'bank_transfer', '2026-12-18 07:00:00');
        $this->assertFalse(MidtransWebhookHealth::snapshot()['warn'], '3 jam sebelum penanda tidak boleh dihitung sesudah');

        $this->trx('paid', 150000, 'bank_transfer', '2026-12-18 04:00:00');
        $this->assertFalse(MidtransWebhookHealth::snapshot()['warn'], '6 jam sebelum penanda tidak boleh dihitung sesudah');

        $this->halaman()->assertDontSee(self::KOTAK_KUNING, false);
    }

    public function test_zona_aplikasi_wib_lunas_sesudah_penanda_tetap_menampilkan_kotak_kuning(): void
    {
        $this->pakaiZonaAplikasi('Asia/Jakarta');
        $this->tandai('2026-12-18 03:00:00'); // 10:00 WIB

        // 3 jam SESUDAH penanda: 06:00 UTC = 13:00 WIB.
        $this->trx('paid', 150000, 'bank_transfer', '2026-12-18 13:00:00');

        $this->assertTrue(MidtransWebhookHealth::snapshot()['warn']);
        $this->halaman()->assertSee(self::KOTAK_KUNING, false);
    }

    public function test_zona_aplikasi_wib_cadangan_updated_at_memakai_zona_yang_sama(): void
    {
        $this->pakaiZonaAplikasi('Asia/Jakarta');
        $this->tandai('2026-12-18 03:00:00'); // 10:00 WIB

        $this->trx('paid', 150000, 'bank_transfer', null, '2026-12-18 07:00:00'); // sebelum penanda, tanpa paid_at
        $this->assertFalse(MidtransWebhookHealth::snapshot()['warn']);

        $this->trx('paid', 150000, 'bank_transfer', null, '2026-12-18 13:00:00'); // sesudah penanda
        $this->assertTrue(MidtransWebhookHealth::snapshot()['warn']);
    }

    // ------------------------------------------------------------------ 3c. Kotak kuning terbaca di layar ponsel (Z1)

    public function test_teks_kotak_kuning_boleh_menyusut_dan_putus_baris_supaya_url_tidak_terpotong_di_ponsel(): void
    {
        // <span> di dalam flex tanpa min-w-0 melebar sebesar URL panjang tanpa spasi dan terpotong di tepi kotak (390 dan 360 px).
        $this->halaman()->assertSeeHtml('<span class="min-w-0 break-words">'.self::KOTAK_KUNING.'</span>');
    }

    public function test_kelas_penyusut_kotak_kuning_ada_di_css_hasil_build_jadi_tanpa_build_ulang(): void
    {
        $css = (string) file_get_contents(collect(glob(public_path('build/assets/app-*.css')))->first());

        $this->assertStringContainsString('.min-w-0{min-width:0px}', $css);
        $this->assertStringContainsString('.break-words{overflow-wrap:break-word}', $css);
    }

    // ------------------------------------------------------------------ 4. Notifikasi sah memperbarui indikator (ujung ke ujung)

    public function test_notifikasi_sah_memperbarui_baris_waktu_dan_menghapus_kotak_kuning(): void
    {
        $admin = $this->makeUser('admin');
        Livewire::actingAs($admin)->test(TransactionManager::class)->assertSee(self::KOTAK_KUNING, false);

        $buyer = $this->makeUser('student');
        $trx = Transaction::create([
            'user_id' => $buyer->id,
            'course_id' => $this->makeCourse(null, ['price' => 150000])->id,
            'code' => Transaction::generateCode('TRX'),
            'original_amount' => 150000, 'amount' => 150000, 'discount_amount' => 0,
            'status' => 'pending', 'snap_token' => 'tok-test',
        ]);
        Http::fake(function (Request $request) use ($trx) {
            return Http::response([
                'status_code' => '200', 'transaction_id' => 'mid-1', 'order_id' => $trx->code, 'gross_amount' => '150000.00',
                'payment_type' => 'bank_transfer', 'transaction_status' => 'settlement', 'fraud_status' => 'accept',
            ], 200);
        });

        $this->postJson(route('midtrans.callback'), [
            'order_id' => $trx->code, 'status_code' => '200', 'gross_amount' => '150000.00', 'transaction_status' => 'settlement',
            'signature_key' => hash('sha512', $trx->code.'200'.'150000.00'.self::SERVER_KEY),
        ])->assertOk()->assertJson(['result' => 'paid']);

        Livewire::actingAs($admin)->test(TransactionManager::class)
            ->assertSee('Notifikasi Midtrans terakhir diterima: 26 Des 2026 10:28 WIB (0 menit lalu)')
            ->assertDontSee(self::KOTAK_KUNING, false);

        // 25 menit kemudian halaman yang sama menghitung ulang "x menit lalu" saat render.
        Carbon::setTestNow(Carbon::parse('2026-12-26 03:53:00', 'UTC'));
        Livewire::actingAs($admin)->test(TransactionManager::class)->assertSee('(25 menit lalu)');
    }

    // ------------------------------------------------------------------ 5. Kewenangan (L-13): hanya admin

    public function test_instruktur_dan_peserta_tidak_bisa_membuka_halaman_dan_tidak_melihat_indikator(): void
    {
        $this->tandai('2026-12-26 03:23:00');

        foreach (['instructor', 'student'] as $peran) {
            $pengguna = $this->makeUser($peran);

            $respons = $this->actingAs($pengguna)->get(route('admin.transactions.index'));
            $respons->assertForbidden();
            $this->assertStringNotContainsString('Notifikasi Midtrans', $respons->getContent());
            $this->assertStringNotContainsString('LMS belum menerima notifikasi Midtrans', $respons->getContent());

            Livewire::actingAs($pengguna)->test(TransactionManager::class)->assertForbidden();
        }
    }

    public function test_gate_keuangan_lihat_dicabut_menyembunyikan_indikator_walau_peran_admin_masih_ada(): void
    {
        // Lapis kedua: hari ini Gate ini sama dengan penjaga admin, tetapi bila L-13 kelak memisahkan 'keuangan.lihat' dari peran
        // admin, indikator harus mengikuti Gate, bukan peran. Gate di render() adalah satu-satunya yang menjaganya.
        $admin = $this->makeUser('admin');
        $this->tandai('2026-12-26 03:23:00');

        Livewire::actingAs($admin)->test(TransactionManager::class)
            ->assertSee('Notifikasi Midtrans terakhir diterima'); // kontrol: admin melihatnya

        Gate::define('keuangan.lihat', fn () => false);
        Storage::disk('local')->delete(MidtransWebhookHealth::PATH); // supaya kotak kuning "belum pernah" juga tertahan oleh Gate

        Livewire::actingAs($admin)->test(TransactionManager::class)
            ->assertDontSee('Notifikasi Midtrans terakhir diterima')
            ->assertDontSee('LMS belum menerima notifikasi Midtrans');
    }

    public function test_tamu_diarahkan_ke_login_tanpa_indikator(): void
    {
        $respons = $this->get(route('admin.transactions.index'));

        $this->assertContains($respons->getStatusCode(), [301, 302, 403]);
        $this->assertStringNotContainsString('Notifikasi Midtrans', (string) $respons->getContent());
    }

    public function test_halaman_penuh_admin_menampilkan_indikator_lewat_rute(): void
    {
        $this->tandai('2026-12-26 03:23:00');

        $this->actingAs($this->makeUser('admin'))->get(route('admin.transactions.index'))
            ->assertOk()
            ->assertSee('Notifikasi Midtrans terakhir diterima: 26 Des 2026 10:23 WIB (5 menit lalu)');
    }

    public function test_data_indikator_bukan_properti_publik_livewire(): void
    {
        $this->tandai('2026-12-26 03:23:00');

        $komponen = $this->halaman();
        $publik = array_keys($komponen->snapshot['data'] ?? []);

        $this->assertNotContains('webhookHealth', $publik, 'tidak ikut diserialisasi ke browser');
        $this->assertStringNotContainsString('webhook-terakhir', json_encode($komponen->snapshot));
    }

    public function test_peran_admin_dicabut_di_tengah_sesi_indikator_tidak_bocor(): void
    {
        $admin = $this->makeUser('admin');
        $this->tandai('2026-12-26 03:23:00');
        $komponen = Livewire::actingAs($admin)->test(TransactionManager::class)->assertSee('Notifikasi Midtrans terakhir diterima');

        $admin->removeRole('admin');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $komponen->call('$refresh')->assertForbidden();
    }
}
