<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\TransactionManager;
use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\InstructorNewEnrollmentNotification;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\PaymentInvoiceNotification;
use App\Notifications\QueuedResetPassword;
use App\Services\CheckoutService;
use App\Services\Fms\FmsReceiptEmailPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\Feature\Security\PostsWebEnroll;
use Tests\TestCase;

/**
 * L-8 email (C6): keputusan jalur email SAAT lunas, lewat alur NYATA (webhook Midtrans bertanda tangan, CheckoutService, admin). Yang dibuktikan:
 * transaksi layak membuat SATU baris `menunggu` dan melewati kanal email dua notifikasi lama (notifikasi dalam aplikasi tetap dibuat);
 * transaksi tidak layak mendapat baris `dilewati` berkode alasan dan email lama seperti sekarang; webhook ganda tidak menggandakan apa pun;
 * kegagalan planner tidak menyentuh pelunasan atau akses; enrollment Web utama tidak berubah. Dua metode privat notifikasi adalah SATU-SATUNYA
 * perubahan di CheckoutService (jalur uang byte-identik, dikunci hash).
 */
class FmsReceiptEmailCheckoutTest extends TestCase
{
    use MembuatBarisEmailKwitansi;
    use PostsWebEnroll;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKwitansi();
    }

    protected function tearDown(): void
    {
        $this->bersihkanKwitansi();
        parent::tearDown();
    }

    /** Kanal setiap notifikasi $kelas yang dikirim ke $pengguna, berurutan. @return list<list<string>> */
    private function kanal(User $pengguna, string $kelas): array
    {
        return Notification::sent($pengguna, $kelas)->map(fn ($notifikasi) => $notifikasi->via($pengguna))->values()->all();
    }

    private function barisEmail(Transaction $transaksi): ?FmsReceiptEmail
    {
        return FmsReceiptEmail::where('transaction_id', $transaksi->id)->first();
    }

    private function jumlahBaris(): int
    {
        return FmsReceiptEmail::count();
    }

    // ---------------------------------------------------------------------------------------------------- layak

    public function test_transaksi_layak_membuat_baris_menunggu_dan_melewati_kanal_email_lama_tetapi_notifikasi_database_tetap_ada(): void
    {
        $pembeli = $this->makeUser('student');
        $kursus = $this->fmsCourse();
        $trx = $this->checkoutCourse($pembeli, $kursus);
        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $baris = $this->barisEmail($trx);
        $this->assertNotNull($baris, 'satu baris email kwitansi dibuat saat lunas');
        $this->assertSame(FmsReceiptEmail::STATUS_PENDING, $baris->status);
        $this->assertSame(0, (int) $baris->attempts);
        $this->assertNull($baris->last_error);
        $this->assertNull($baris->fallback_sent_at);
        $this->assertNull($baris->confirmation_sent_at);
        $this->assertNull($baris->receipt_sent_at);
        $this->assertTrue($baris->created_at->equalTo(now()), 'jangkar tenggat 15 menit = saat LMS memutuskan, bukan paidMoment()');
        $this->assertTrue($baris->next_attempt_at->equalTo(now()));

        $enrollment = Enrollment::where('user_id', $pembeli->id)->where('course_id', $kursus->id)->firstOrFail();
        $this->assertSame([$enrollment->id], $baris->enrollmentIds(), 'id enrollment baru dicatat untuk email lama pengganti');

        // Email lama dilewati, notifikasi dalam aplikasi tetap dibuat (satu per notifikasi).
        $this->assertSame([['database']], $this->kanal($pembeli, PaymentInvoiceNotification::class));
        $this->assertSame([['database']], $this->kanal($pembeli, NewEnrollmentNotification::class));
        Notification::assertNotSentTo($pembeli, PaymentInvoiceNotification::class, fn ($n, array $kanal) => in_array('mail', $kanal, true));
        Notification::assertNotSentTo($pembeli, NewEnrollmentNotification::class, fn ($n, array $kanal) => in_array('mail', $kanal, true));
        $this->assertSame([], $this->emailTerkirim, 'tidak ada email apa pun yang keluar saat lunas');

        // Notifikasi lain tidak berubah.
        Notification::assertSentTo($kursus->instructor, InstructorNewEnrollmentNotification::class);

        // Akses kelas tidak ditunda dan transaksi lunas seperti biasa.
        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertContains($enrollment->status, Enrollment::ACCESS_STATUSES);

        // Pelunasan tidak memanggil FMS (yang mengirim hanya cron outbox) dan tidak mengambil PDF.
        $this->assertNoFmsRequests();
    }

    public function test_baris_email_ikut_menggunakan_baris_outbox_target_kwitansi_bukan_target_lain(): void
    {
        $trx = $this->queueSale();

        $this->assertNotNull($this->barisEmail($trx));
        $this->assertSame(['produksi', 'staging'], $this->saleRows($trx)->pluck('target')->sort()->values()->all(), 'dua baris outbox, satu baris email');
        $this->assertSame(1, $this->jumlahBaris());
    }

    public function test_webhook_midtrans_dua_kali_tetap_satu_baris_dan_satu_email(): void
    {
        $pembeli = $this->makeUser('student');
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());

        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->webhookFor($trx->code, '150000.00')->assertOk();
        $this->webhookFor($trx->code, '150000.00')->assertOk();

        $this->assertSame(1, $this->jumlahBaris());
        $this->assertCount(1, $this->kanal($pembeli, PaymentInvoiceNotification::class), 'webhook kedua tidak membuat notifikasi lagi');
        $this->assertCount(1, $this->kanal($pembeli, NewEnrollmentNotification::class));

        $this->kirimOutbox();
        $this->jalankan();
        $this->jalankan();
        $this->webhookFor($trx->code, '150000.00')->assertOk();
        $this->jalankan();

        $this->assertCount(1, $this->emailTerkirim, 'tetap satu email konfirmasi walau webhook dan cron berulang');
        $this->assertSame(1, $this->jumlahBaris());
        $this->assertSame(FmsReceiptEmail::STATUS_SENT, $this->barisEmail($trx)->status);
    }

    public function test_pelunasan_ulang_oleh_admin_tidak_menggandakan_baris_dan_tidak_membuka_email_lama(): void
    {
        $admin = $this->makeUser('admin');
        $pembeli = $this->makeUser('student');
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk();

        // Admin menurunkan lalu melunasi lagi (perilaku lama: paid KEDUA dan notifikasi lama terkirim lagi).
        DB::table('transactions')->where('id', $trx->id)->update(['status' => 'pending']);
        Livewire::actingAs($admin)->test(TransactionManager::class)
            ->call('openStatusModal', $trx->id)->set('newStatus', 'paid')->set('statusNote', 'cek bank')->call('updateStatus');

        $this->assertSame(1, $this->jumlahBaris());
        $this->assertSame(FmsReceiptEmail::STATUS_PENDING, $this->barisEmail($trx)->status, 'baris pertama tidak diubah planner');
        foreach ($this->kanal($pembeli, PaymentInvoiceNotification::class) as $kanal) {
            $this->assertSame(['database'], $kanal, 'tidak ada email Bukti Pembayaran pada kedua pelunasan');
        }
    }

    public function test_baris_sudah_ada_planner_true_kecuali_dilewati(): void
    {
        $trx = $this->queueSale();
        $planner = app(FmsReceiptEmailPlanner::class);

        $this->assertTrue($planner->plan($trx->fresh()), 'baris menunggu sudah ada: jalur kwitansi');
        $this->assertTrue($planner->plan($trx->fresh()));
        $this->assertSame(1, $this->jumlahBaris());

        foreach ([FmsReceiptEmail::STATUS_CONFIRMED, FmsReceiptEmail::STATUS_SENT, FmsReceiptEmail::STATUS_FAILED] as $status) {
            FmsReceiptEmail::where('transaction_id', $trx->id)->update(['status' => $status]);
            $this->assertTrue($planner->plan($trx->fresh()), "status {$status}: tetap milik jalur kwitansi, email lama tidak dibuka lagi");
        }

        FmsReceiptEmail::where('transaction_id', $trx->id)->update(['status' => FmsReceiptEmail::STATUS_SKIPPED]);
        $this->assertFalse($planner->plan($trx->fresh()), 'baris dilewati: jalur lama, seperti pada pelunasan pertama');
        $this->assertSame(1, $this->jumlahBaris());
    }

    public function test_dua_proses_serentak_menulis_baris_hanya_satu_dan_yang_kalah_mengikuti_pemenang(): void
    {
        $pembeli = $this->makeUser('student');
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());
        $this->midtransHas($trx->code, 'settlement', '150000.00');
        $this->webhookFor($trx->code, '150000.00')->assertOk();
        DB::table('fms_receipt_emails')->where('transaction_id', $trx->id)->delete();

        // Proses lain menulis barisnya tepat di antara pemeriksaan dan penulisan planner ini.
        $disisipkan = false;
        FmsReceiptEmail::creating(function () use ($trx, &$disisipkan) {
            if (! $disisipkan) {
                $disisipkan = true;
                DB::table('fms_receipt_emails')->insert(['transaction_id' => $trx->id, 'status' => 'menunggu', 'attempts' => 0, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        $this->assertTrue(app(FmsReceiptEmailPlanner::class)->plan($trx->fresh()));
        $this->assertTrue($disisipkan);
        $this->assertSame(1, $this->jumlahBaris(), 'kunci unik transaction_id menolak baris kedua');
    }

    // ---------------------------------------------------------------------------------------------------- tidak layak

    /** @return array<string, array{0: string, 1: string}> */
    public static function kasusTidakLayak(): array
    {
        return [
            'di atas Rp 5.000.000' => ['atas_batas', 'DILEWATI_OUTBOX_OVER_LIMIT'],
            'pelunasan manual admin' => ['manual', 'DILEWATI_PELUNASAN_MANUAL'],
            'kursus tanpa kode produk' => ['tanpa_kode', 'DILEWATI_OUTBOX_PRODUCT_CODE_MISSING'],
            'Rp 0 (promo)' => ['rp0', 'DILEWATI_NOMINAL_NOL'],
            'ditandai perlu tinjauan D3' => ['d3', 'DILEWATI_TANDA_D3'],
        ];
    }

    #[DataProvider('kasusTidakLayak')]
    public function test_tidak_layak_email_lama_terkirim_dan_baris_dilewati(string $kasus, string $kode): void
    {
        $pembeli = $this->makeUser('student');

        $trx = match ($kasus) {
            'atas_batas' => tap($this->checkoutCourse($pembeli, $this->fmsCourse(['price' => 6000000])), fn ($t) => $this->pay($t->code, '6000000.00')->assertOk()),
            'tanpa_kode' => tap($this->checkoutCourse($pembeli, $this->fmsCourse(['fms_product_code' => null])), fn ($t) => $this->pay($t->code, '150000.00')->assertOk()),
            'd3' => tap($this->checkoutCourse($pembeli, $this->fmsCourse()), function ($t) {
                $t->markNeedsReview('Nominal tidak cocok, ditandai uji.');
                $this->pay($t->code, '150000.00')->assertOk();
            }),
            'manual' => tap($this->checkoutCourse($pembeli, $this->fmsCourse()), function ($t) {
                Livewire::actingAs($this->makeUser('admin'))->test(TransactionManager::class)
                    ->call('openStatusModal', $t->id)->set('newStatus', 'paid')->set('statusNote', 'cek bank')->call('updateStatus');
            }),
            'rp0' => tap($this->pendingTransaction($pembeli, $this->fmsCourse(), ['amount' => 0, 'discount_amount' => 150000]), function ($t) {
                $this->assertTrue(app(CheckoutService::class)->handlePaymentSuccess($t));
            }),
        };

        $this->assertSame('paid', $trx->fresh()->status);
        $baris = $this->barisEmail($trx);
        $this->assertNotNull($baris, 'jejak mengapa pembeli ini mendapat email lama');
        $this->assertSame(FmsReceiptEmail::STATUS_SKIPPED, $baris->status);
        $this->assertSame($kode, $baris->last_error);
        $this->assertNotNull($baris->fallback_sent_at);
        $this->assertNull($baris->next_attempt_at);

        // Email lama persis seperti sekarang: dua kanal pada kedua notifikasi.
        $this->assertSame([['mail', 'database']], $this->kanal($pembeli, PaymentInvoiceNotification::class));
        $this->assertSame([['mail', 'database']], $this->kanal($pembeli, NewEnrollmentNotification::class));
        $this->assertSame(1, Enrollment::where('user_id', $pembeli->id)->count(), 'akses tetap diberikan');

        // Perintah kirim tidak menyentuh baris itu lagi dan tidak menambah email.
        $this->kirimOutbox();
        $this->jalankan();
        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame(FmsReceiptEmail::STATUS_SKIPPED, $baris->fresh()->status);
        $this->assertSame([], $this->fmsGetRequests(), 'tidak ada PDF yang diminta untuk transaksi yang dilewati');
    }

    public function test_bundel_satu_baris_dan_enrollment_ids_semua_kursus(): void
    {
        $pembeli = $this->makeUser('student');
        $kursus = [$this->fmsCourse(), $this->fmsCourse(), $this->fmsCourse()];
        $trx = $this->checkoutBundle($pembeli, $this->fmsBundle($kursus, 400000));
        $this->pay($trx->code, '400000.00')->assertOk()->assertJson(['result' => 'paid']);

        $baris = $this->barisEmail($trx);
        $this->assertSame(1, $this->jumlahBaris(), 'satu transaksi, satu baris');
        $this->assertSame(FmsReceiptEmail::STATUS_PENDING, $baris->status);

        $idEnrollment = Enrollment::where('user_id', $pembeli->id)->orderBy('id')->pluck('id')->all();
        $this->assertCount(3, $idEnrollment);
        $this->assertSame($idEnrollment, $baris->enrollmentIds());

        $this->assertSame([['database']], $this->kanal($pembeli, PaymentInvoiceNotification::class));
        $this->assertSame([['database'], ['database'], ['database']], $this->kanal($pembeli, NewEnrollmentNotification::class), 'satu notifikasi dalam aplikasi per kursus, tanpa kanal email');
    }

    public function test_perpanjangan_akses_aktif_enrollment_ids_kosong_dan_tanpa_selamat_bergabung(): void
    {
        $pembeli = $this->makeUser('student');
        $kursus = $this->fmsCourse();
        $this->enrollmentState($pembeli, $kursus, 'active', now()->addDays(100)->toDateTimeString());

        $trx = $this->checkoutCourse($pembeli, $kursus);
        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $baris = $this->barisEmail($trx);
        $this->assertNotNull($baris);
        $this->assertSame(FmsReceiptEmail::STATUS_PENDING, $baris->status);
        $this->assertSame([], $baris->enrollmentIds(), '[] = perpanjangan: tidak ada pendaftaran baru, bukan "tidak diketahui"');
        $this->assertNotNull($baris->getRawOriginal('enrollment_ids'));
        Notification::assertNotSentTo($pembeli, NewEnrollmentNotification::class);
        $this->assertSame([['database']], $this->kanal($pembeli, PaymentInvoiceNotification::class));
    }

    // ---------------------------------------------------------------------------------------------------- pembeli tamu dan Web utama

    public function test_pembeli_tamu_baru_email_atur_password_terpisah_tidak_disentuh(): void
    {
        $pembeli = $this->makeUser('student');
        DB::table('users')->where('id', $pembeli->id)->update(['created_via' => 'guest_checkout']);
        $tokenSebelum = DB::table('password_reset_tokens')->count();

        $trx = $this->queueSale('150000.00', [], $pembeli->fresh());
        $this->kirimOutbox();
        $this->jalankan();

        $this->assertNotNull($this->barisEmail($trx));
        Notification::assertNotSentTo($pembeli, QueuedResetPassword::class);
        $this->assertSame($tokenSebelum, DB::table('password_reset_tokens')->count(), 'jalur L-8 tidak membuat token atur password');
        $this->assertCount(1, $this->emailTerkirim, 'satu email konfirmasi');
        $this->assertStringContainsString('dibuat otomatis', (string) $this->emailTerkirim[0]->getHtmlBody());
    }

    public function test_enroll_web_utama_tidak_membuat_baris_dan_tidak_ada_email_l8(): void
    {
        $this->configureWebEnroll(null);
        config(['services.api_reset_mail.mode' => 'queue']);
        $kursus = $this->fmsCourse();

        $this->postWebEnroll(['name' => 'Peserta Web', 'email' => 'peserta-web@contoh.test'], $kursus)->assertOk()->assertJson(['success' => true]);

        $peserta = User::where('email', 'peserta-web@contoh.test')->firstOrFail();
        $this->assertSame(0, $this->jumlahBaris());
        $this->assertSame([['mail', 'database']], $this->kanal($peserta, NewEnrollmentNotification::class), 'enrollment Web utama: dua kanal seperti sekarang');

        $this->kirimOutbox();
        $this->jalankan();
        $this->assertSame([], $this->emailTerkirim);
        $this->assertSame(0, $this->jumlahBaris());
    }

    // ---------------------------------------------------------------------------------------------------- galat tidak menyentuh pelunasan

    public function test_planner_melempar_pelunasan_dan_akses_tetap_berjalan_dan_email_lama_dipakai(): void
    {
        FmsReceiptEmail::creating(function () {
            throw new \RuntimeException('galat uji: nama Zulkarnain dan zul@contoh.test tidak boleh bocor');
        });

        $pembeli = $this->makeUser('student');
        $kursus = $this->fmsCourse();
        $trx = $this->checkoutCourse($pembeli, $kursus);
        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status, 'pelunasan tidak gagal karena email');
        $this->assertSame(1, Enrollment::where('user_id', $pembeli->id)->where('course_id', $kursus->id)->count(), 'akses tetap diberikan');
        $this->assertSame(0, $this->jumlahBaris());
        $this->assertSame([['mail', 'database']], $this->kanal($pembeli, PaymentInvoiceNotification::class), 'galat planner: jalur lama');
        $this->assertSame([['mail', 'database']], $this->kanal($pembeli, NewEnrollmentNotification::class));

        $this->assertCount(1, array_filter($this->loggedLines, fn (string $baris) => str_contains($baris, 'fms.receipt_email_plan_failed')));
        $this->assertLogsAreClean(['Zulkarnain', 'zul@contoh.test', 'galat uji']);
    }

    public function test_planner_yang_gagal_dibuat_pun_tidak_menggagalkan_pelunasan(): void
    {
        $this->app->bind(FmsReceiptEmailPlanner::class, fn () => throw new \RuntimeException('galat uji: planner tidak dapat dibuat'));

        $pembeli = $this->makeUser('student');
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(1, Enrollment::where('user_id', $pembeli->id)->count());
        $this->assertSame([['mail', 'database']], $this->kanal($pembeli, PaymentInvoiceNotification::class));
        $this->assertSame([['mail', 'database']], $this->kanal($pembeli, NewEnrollmentNotification::class));
        $this->assertCount(2, array_filter($this->loggedLines, fn (string $baris) => str_contains($baris, 'fms.receipt_email_plan_failed')), 'satu catatan per metode notifikasi');
        $this->assertLogsAreClean(['galat uji']);
    }

    // ---------------------------------------------------------------------------------------------------- jalur belum siap

    /** @return array<string, array{0: \Closure, 1: string}> */
    public static function jalurBelumSiap(): array
    {
        return [
            'sync mati' => [fn () => config(['fms.sync_enabled' => false]), 'SYNC_MATI'],
            'mode bayangan' => [fn () => config(['fms.send_targets' => ['staging'], 'fms.targets' => ['staging', 'produksi']]), 'TARGET_TIDAK_JELAS'],
            'kredensial belum lengkap' => [fn () => config(['fms.connections.produksi' => ['url' => null, 'key_id' => null, 'secret' => null]]), 'KREDENSIAL_TIDAK_SIAP'],
        ];
    }

    #[DataProvider('jalurBelumSiap')]
    public function test_sakelar_menyala_tetapi_jalur_belum_siap_pembeli_tetap_dapat_email_lama_tanpa_baris(\Closure $ubah, string $kode): void
    {
        $ubah();
        $pembeli = $this->makeUser('student');
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame(0, $this->jumlahBaris(), 'belum siap: tidak ada baris');
        $this->assertSame([['mail', 'database']], $this->kanal($pembeli, PaymentInvoiceNotification::class));
        $this->assertSame([['mail', 'database']], $this->kanal($pembeli, NewEnrollmentNotification::class));
        $this->assertNotEmpty(array_filter($this->loggedLines, fn (string $baris) => str_contains($baris, 'fms.receipt_email_not_ready') && str_contains($baris, $kode)), 'alasannya tercatat (kode saja)');
    }

    public function test_transaksi_lunas_sebelum_batas_awal_sinkron_tidak_punya_outbox_dan_mendapat_email_lama(): void
    {
        config(['fms.start_at' => '2030-01-01T00:00:00+07:00']);
        $pembeli = $this->makeUser('student');
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk();

        $this->assertSame(0, FmsOutbox::where('transaction_id', $trx->id)->count());
        $baris = $this->barisEmail($trx);
        $this->assertSame(FmsReceiptEmail::STATUS_SKIPPED, $baris?->status);
        $this->assertSame('DILEWATI_TANPA_OUTBOX', $baris?->last_error);
        $this->assertSame([['mail', 'database']], $this->kanal($pembeli, PaymentInvoiceNotification::class));
    }

    // ---------------------------------------------------------------------------------------------------- struktur CheckoutService

    /**
     * Hash sumber metode jalur uang pada 9ad934c (dasar paket ini): berubah berarti kode uang D3 tersentuh.
     *
     * Penjaga PAKET INI, bukan aturan abadi (tinjauan TSU-09): bila main bergerak dan PR lain yang SAH mengubah salah satu metode ini (atau
     * menambah metode di CheckoutService), tes ini merah pada PR yang sudah siap digabung. Itu bukan kelalaian paket ini. Setelah memastikan
     * dengan `git diff -U0 <dasar>...HEAD -- app/Services/CheckoutService.php` bahwa paket ini sendiri hanya menyentuh dua metode notifikasi
     * dan satu properti, bangun ulang nilai di bawah (dan daftar nama metode di tes berikut) dari sumber main yang baru:
     *
     *   php -r '$s=file_get_contents("app/Services/CheckoutService.php"); foreach(["applyGatewayStatus","applyOldCodePayment","handlePaymentSuccess","handleFreeEnrollment"] as $n){ preg_match("/^    (?:public|private|protected)(?: static)? function ".$n."\(/m",$s,$m,PREG_OFFSET_CAPTURE); $a=$m[0][1]; $b=strpos($s,"\n    }\n",$a); echo $n," ",hash("sha256",substr($s,$a,$b+7-$a)),"\n";}'
     */
    private const HASH_JALUR_UANG = [
        'applyGatewayStatus' => 'ea618916cac7f047bbda6758bc2b3a641fb6a3c58391cb7bca8fc33e2b605020',
        'applyOldCodePayment' => '83492319a456d0a71ee369a5311205b8f5f61e511b7c799746a467fe115cf5eb',
        'handlePaymentSuccess' => 'f76635a972c277add75b7fe352c247195fefdc9dde23abe3efa22d6866da3dec',
        'handleFreeEnrollment' => '37a2c995838135206dc85a53ed66e65c2bdec21b25fa99092d6a4efa815cb142',
    ];

    /** Sumber satu metode (dari baris tanda tangan sampai kurung kurawal penutup berindentasi 4 spasi). */
    private function sumberMetode(string $sumber, string $nama): string
    {
        $cocok = [];
        $this->assertSame(1, preg_match('/^    (?:public|private|protected)(?: static)? function '.preg_quote($nama, '/').'\(/m', $sumber, $cocok, PREG_OFFSET_CAPTURE), "metode {$nama} ada");
        $awal = $cocok[0][1];
        $akhir = strpos($sumber, "\n    }\n", $awal);
        $this->assertNotFalse($akhir);

        return substr($sumber, $awal, $akhir + strlen("\n    }\n") - $awal);
    }

    public function test_hanya_dua_metode_notifikasi_yang_berubah_dan_jalur_uang_byte_identik(): void
    {
        $sumber = (string) file_get_contents(base_path('app/Services/CheckoutService.php'));

        foreach (self::HASH_JALUR_UANG as $metode => $hash) {
            $this->assertSame($hash, hash('sha256', $this->sumberMetode($sumber, $metode)), "{$metode} harus tetap byte-identik dengan 9ad934c (kode uang D3 tidak disentuh paket L-8 email)");
        }

        // Tidak ada metode baru dan tidak ada yang hilang; satu-satunya properti baru adalah memo jalur kwitansi.
        preg_match_all('/^    (?:public|private|protected)(?: static)? function (\w+)\(/m', $sumber, $semua);
        $this->assertSame(
            ['__construct', 'handleFreeEnrollment', 'discardIfStale', 'findOrCreateCourseTransaction', 'findOrCreateBundleTransaction', 'requestSnapToken', 'itemName', 'checkoutMeta', 'fillMissingCheckoutMeta', 'enabledPaymentsFor', 'methodAvailableFor', 'availableMethods', 'generateSnapToken', 'assertPromoAppliesTo', 'regenerateSnap', 'lockForPromoChange', 'applyPromoCode', 'removePromoCode', 'cancelSupersededOrder', 'cancelGatewayOrder', 'handlePaymentSuccess', 'requestMidtransStatus', 'fetchMidtransStatusCached', 'fetchMidtransStatus', 'applyGatewayStatus', 'applyOldCodePayment', 'flagPromoQuotaExceeded', 'isDuplicateOfOtherCode', 'flagDuplicatePayment', 'rupiah', 'recordPromoUsage', 'enrollFromTransaction', 'notifyEnrollment', 'trackPurchase', 'sendPaymentNotifications'],
            $semua[1],
        );
        $this->assertSame(['jalurKwitansi'], array_map(fn (\ReflectionProperty $p) => $p->getName(), (new \ReflectionClass(CheckoutService::class))->getProperties()));

        // Kata kunci L-8 dipakai KEDUA metode notifikasi dan tidak muncul di metode lain mana pun.
        $dua = ['notifyEnrollment', 'sendPaymentNotifications'];

        foreach ($dua as $nama) {
            $metode = $this->sumberMetode($sumber, $nama);

            foreach (['FmsReceiptEmailPlanner', 'hanyaKanal', 'jalurKwitansi'] as $kata) {
                $this->assertStringContainsString($kata, $metode, "{$nama} memakai {$kata}");
            }
        }

        foreach (array_diff($semua[1], $dua) as $nama) {
            $metode = $this->sumberMetode($sumber, $nama);

            foreach (['FmsReceiptEmail', 'hanyaKanal', 'jalurKwitansi', 'receipt_email'] as $kata) {
                $this->assertStringNotContainsString($kata, $metode, "{$nama} tidak boleh menyebut {$kata}");
            }
        }
    }

    public function test_berkas_inti_uang_dan_outbox_tidak_menyebut_jalur_kwitansi(): void
    {
        foreach (['app/Models/Transaction.php', 'app/Models/TransactionCode.php', 'app/Observers/TransactionFmsObserver.php', 'app/Services/Fms/FmsOutboxWriter.php', 'app/Services/Fms/FmsOutboxSender.php', 'app/Services/Fms/FmsOutboxActions.php', 'app/Services/Fms/FmsOutboxTransitions.php', 'app/Models/FmsOutbox.php', 'config/fms.php'] as $jalur) {
            $isi = (string) file_get_contents(base_path($jalur));

            foreach (['receipt_email', 'FmsReceiptEmail', 'RECEIPT_EMAIL'] as $kata) {
                $this->assertStringNotContainsString($kata, $isi, "{$jalur} tidak boleh tahu jalur email kwitansi");
            }
        }
    }
}
