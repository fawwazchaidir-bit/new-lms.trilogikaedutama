<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\TransactionManager;
use App\Models\Enrollment;
use App\Models\FmsReceiptEmail;
use App\Models\User;
use App\Notifications\AdminPaymentReceivedNotification;
use App\Notifications\InstructorNewEnrollmentNotification;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\PaymentInvoiceNotification;
use App\Services\CheckoutService;
use App\Services\Fms\FmsReceiptEmailPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\Feature\Fms\Concerns\MengamatiEmailPembeli;
use Tests\TestCase;

/**
 * L-8 email (C6): sakelar FMS_RECEIPT_EMAIL_ENABLED mati = perilaku PERSIS seperti sebelum paket ini. Dibuktikan di tiga tingkat: (1) nol kueri
 * ke tabel baru dan nol permintaan ke FMS pada semua jalur lunas; (2) dua notifikasi lama tetap dua kanal (Notification::fake); (3) email nyata
 * sampai ke transport (pipeline notifikasi sungguhan): Bukti Pembayaran dan Selamat Bergabung terkirim, tidak ada email L-8. Ditambah: baris yang
 * sedang berjalan saat sakelar dimatikan dikuras ke jalur lama SEKALI.
 */
class FmsReceiptEmailOffTest extends TestCase
{
    use MembuatBarisEmailKwitansi;
    use MengamatiEmailPembeli;
    use RefreshDatabase;

    /** @var list<string> */
    private array $kueri = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKwitansi();
        config(['services.fms_receipt_email.enabled' => false]);
    }

    protected function tearDown(): void
    {
        $this->bersihkanKwitansi();
        parent::tearDown();
    }

    private function rekamKueri(): void
    {
        $this->kueri = [];
        DB::listen(function ($kueri) {
            $this->kueri[] = $kueri->sql;
        });
    }

    private function kueriTabelBaru(): array
    {
        return array_values(array_filter($this->kueri, fn (string $sql) => str_contains($sql, 'fms_receipt_emails') || str_contains($sql, 'enrollment_ids')));
    }

    // ---------------------------------------------------------------------------------------------------- nol efek

    public function test_sakelar_mati_tanpa_baris_tanpa_kueri_tabel_baru_tanpa_permintaan_dan_kanal_lama_utuh(): void
    {
        $this->rekamKueri();
        $pembeli = $this->makeUser('student');
        $kursus = $this->fmsCourse();
        $trx = $this->checkoutCourse($pembeli, $kursus);
        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame([], $this->kueriTabelBaru(), 'tidak ada satu pun kueri ke tabel baru pada jalur lunas');
        $this->assertSame(0, FmsReceiptEmail::count());
        $this->assertNoFmsRequests('pelunasan tidak memanggil FMS');
        $this->assertSame([], $this->fmsGetRequests());

        // Dua notifikasi lama: dua kanal, persis seperti sebelum paket ini; notifikasi lain tidak berubah.
        foreach ([PaymentInvoiceNotification::class, NewEnrollmentNotification::class] as $kelas) {
            $terkirim = Notification::sent($pembeli, $kelas);
            $this->assertCount(1, $terkirim);
            $this->assertSame(['mail', 'database'], $terkirim->first()->via($pembeli));
        }
        Notification::assertSentTo($kursus->instructor, InstructorNewEnrollmentNotification::class);
        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(1, Enrollment::where('user_id', $pembeli->id)->count());
    }

    public function test_planner_dan_pencatat_enrollment_tidak_membuat_kueri_apa_pun_bila_sakelar_mati(): void
    {
        $pembeli = $this->makeUser('student');
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk();
        $planner = app(FmsReceiptEmailPlanner::class);
        $segar = $trx->fresh();

        $this->rekamKueri();
        $this->assertFalse($planner->plan($segar));
        $planner->recordNewEnrollments($trx, []);

        $this->assertSame([], $this->kueri, 'sakelar mati: nol kueri');
    }

    public function test_semua_jalur_lunas_tanpa_kueri_tabel_baru_webhook_admin_dan_rp0(): void
    {
        $this->rekamKueri();
        $admin = $this->makeUser('admin');

        // 1. webhook Midtrans
        $a = $this->checkoutCourse($this->makeUser('student'), $this->fmsCourse());
        $this->pay($a->code, '150000.00')->assertOk();

        // 2. pelunasan manual admin
        $b = $this->checkoutCourse($this->makeUser('student'), $this->fmsCourse());
        Livewire::actingAs($admin)->test(TransactionManager::class)->call('openStatusModal', $b->id)->set('newStatus', 'paid')->set('statusNote', 'cek bank')->call('updateStatus');

        // 3. promo Rp 0 (handlePaymentSuccess)
        $c = $this->pendingTransaction($this->makeUser('student'), $this->fmsCourse(), ['amount' => 0, 'discount_amount' => 150000]);
        $this->assertTrue(app(CheckoutService::class)->handlePaymentSuccess($c));

        foreach ([$a, $b, $c] as $trx) {
            $this->assertSame('paid', $trx->fresh()->status);
        }
        $this->assertSame([], $this->kueriTabelBaru());
        $this->assertSame(0, FmsReceiptEmail::count());
        $this->assertSame([], $this->fmsGetRequests());
    }

    public function test_sakelar_mati_email_lama_sampai_ke_transport_dan_tidak_ada_email_l8(): void
    {
        $this->pipelineSungguhan();
        $pembeli = $this->makeUser('student');
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->kirimOutbox();
        $this->jalankan();
        $this->jalankan();

        $subjek = $this->subjekUntuk($pembeli);
        $this->assertCount(1, array_filter($subjek, fn (string $s) => str_contains($s, 'Bukti Pembayaran')), 'email Bukti Pembayaran lama terkirim: '.json_encode($subjek));
        $this->assertCount(1, array_filter($subjek, fn (string $s) => str_starts_with($s, 'Selamat Bergabung')), 'email Selamat Bergabung lama terkirim: '.json_encode($subjek));
        $this->assertSame([], array_filter($subjek, fn (string $s) => str_contains($s, 'Pendaftaran terkonfirmasi') || str_contains($s, 'Kwitansi')), 'tidak ada email L-8');
        $this->assertSame(2, DB::table('notifications')->where('notifiable_id', $pembeli->id)->count(), 'notifikasi dalam aplikasi tetap dibuat');
        $this->assertSame([], $this->fmsGetRequests(), 'perintah kirim tidak meminta PDF saat sakelar mati');
    }

    public function test_perintah_kirim_dengan_sakelar_mati_tidak_meminta_apa_pun_dan_tidak_menulis(): void
    {
        $pembeli = $this->makeUser('student');
        $this->pay($this->checkoutCourse($pembeli, $this->fmsCourse())->code, '150000.00')->assertOk();
        $this->kirimOutbox();
        $permintaan = count($this->fmsRequests);

        Artisan::call('fms:send-receipt-email');
        Artisan::call('fms:send-receipt-email', ['--dry-run' => true]);

        $this->assertSame($permintaan, count($this->fmsRequests), 'tidak ada permintaan baru ke FMS');
        $this->assertSame([], $this->fmsGetRequests());
        $this->assertSame(0, FmsReceiptEmail::count());
        $this->assertSame([], $this->emailTerkirim);
    }

    // ---------------------------------------------------------------------------------------------------- sakelar dimatikan saat berjalan

    public function test_sakelar_dimatikan_saat_baris_berjalan_dikuras_sekali_ke_jalur_lama_dan_pdf_tidak_diminta(): void
    {
        config(['services.fms_receipt_email.enabled' => true]);
        $this->pipelineSungguhan();
        $pembeli = $this->makeUser('student');
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk();
        $this->kirimOutbox();

        $baris = FmsReceiptEmail::where('transaction_id', $trx->id)->firstOrFail();
        $this->assertSame('menunggu', $baris->status);
        $this->assertSame([], $this->subjekUntuk($pembeli), 'saat lunas: tidak ada email apa pun (diurus jalur kwitansi)');

        // Pemilik mematikan sakelar sebelum cron sempat mengirim.
        config(['services.fms_receipt_email.enabled' => false]);
        $this->maju(60);
        $this->jalankan();
        $this->jalankan();
        $this->maju(120);
        $this->jalankan();

        $baris = $baris->fresh();
        $this->assertSame('dilewati', $baris->status);
        $this->assertSame('DILEWATI_SAKELAR_MATI', $baris->last_error);
        $subjek = $this->subjekUntuk($pembeli);
        $this->assertCount(1, array_filter($subjek, fn (string $s) => str_contains($s, 'Bukti Pembayaran')), json_encode($subjek));
        $this->assertCount(1, array_filter($subjek, fn (string $s) => str_starts_with($s, 'Selamat Bergabung')), json_encode($subjek));
        $this->assertCount(2, $subjek, 'tepat dua email lama, sekali');
        $this->assertSame([], $this->fmsGetRequests(), 'tanpa jaringan');
        $this->assertSame(2, DB::table('notifications')->where('notifiable_id', $pembeli->id)->count(), 'notifikasi dalam aplikasi tidak digandakan');
    }

    public function test_sakelar_menyala_kembali_tidak_menghidupkan_baris_yang_sudah_dilewati(): void
    {
        config(['services.fms_receipt_email.enabled' => true]);
        $pembeli = $this->makeUser('student');
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk();
        $this->kirimOutbox();

        config(['services.fms_receipt_email.enabled' => false]);
        $this->jalankan();
        config(['services.fms_receipt_email.enabled' => true]);
        $this->maju(60);
        $this->jalankan();
        $this->jalankan();

        $this->assertSame('dilewati', FmsReceiptEmail::where('transaction_id', $trx->id)->value('status'));
        $this->assertSame([], $this->emailDenganSubjek('Pendaftaran terkonfirmasi'), 'baris yang sudah dikuras tidak pernah menjadi email L-8');
        $this->assertSame([], $this->fmsGetRequests());
    }

    public function test_notifikasi_admin_tidak_terpengaruh_oleh_sakelar(): void
    {
        $admin = $this->makeUser('admin');
        $pembeli = $this->makeUser('student');
        $this->pay($this->checkoutCourse($pembeli, $this->fmsCourse())->code, '150000.00')->assertOk();

        Notification::assertSentTo($admin, AdminPaymentReceivedNotification::class);
    }
}
