<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsReceiptEmailPanel;
use App\Models\FmsReceiptEmail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\Feature\Fms\Concerns\MengamatiEmailPembeli;
use Tests\TestCase;

/**
 * L-8 email (C6 sampai C8): privasi di bagian pelunasan, admin, dan finance. Seluruh alur (lunas -> cron -> kirim ulang admin -> cron -> kegagalan
 * -> ringkasan finance) dijalankan dengan pembeli bernama dan beralamat khas, lalu log, semua kolom tabel email kwitansi dan riwayat tindakan, jobs,
 * failed_jobs, cache, dan HTML panel dipindai: tidak boleh memuat nama, email, atau isi PDF (juga dalam base64). Ditambah pemindai sumber untuk
 * berkas baru milik bagian ini. (Bagian perintah kirim dan pengirimnya dijaga FmsReceiptEmailPrivacyTest.)
 */
class FmsReceiptEmailPrivasiLunasDanAdminTest extends TestCase
{
    use MembuatBarisEmailKwitansi;
    use MengamatiEmailPembeli;
    use RefreshDatabase;

    private const NAMA = 'Zulkarnain Sangat Rahasia';

    private const EMAIL = 'zulkarnain-rahasia@contoh.test';

    private const PENANDA_PDF = 'ISI-RAHASIA-KWITANSI-4410';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKwitansi();
        config(['fms.review_notify_email' => 'finance.uji@example.test', 'fms.review_notify_interval' => 60]);
    }

    protected function tearDown(): void
    {
        $this->bersihkanKwitansi();
        parent::tearDown();
    }

    /** @return list<string> */
    private function jarum(): array
    {
        $pdf = self::tinyPdf(self::PENANDA_PDF);

        return [self::NAMA, 'Zulkarnain', self::EMAIL, 'zulkarnain-rahasia', self::PENANDA_PDF, $pdf, base64_encode($pdf), substr(base64_encode($pdf), 0, 24), 'JVBERi0', '%PDF-'];
    }

    private function pembeli(): User
    {
        $pembeli = $this->makeUser('student');
        $pembeli->forceFill(['name' => self::NAMA, 'email' => self::EMAIL])->save();

        return $pembeli;
    }

    public function test_seluruh_alur_lunas_kirim_ulang_admin_dan_ringkasan_finance_tidak_membocorkan_data_pembeli_atau_pdf(): void
    {
        $admin = $this->makeUser('admin');
        $pembeli = $this->pembeli();
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk();
        $this->kirimOutbox();
        // PDF yang dijawab FMS tiruan memuat penanda khas, jadi jarum "isi PDF" di bawah benar-benar ada di alur ini.
        $this->fmsPdfOverride[$trx->id] = fn ($request, string $nomor) => $this->fmsPdfResponse($nomor, self::tinyPdf(self::PENANDA_PDF));
        $this->jalankan();
        $outbox = $this->saleRow($trx, 'produksi')->fresh();
        $this->assertSame(self::tinyPdf(self::PENANDA_PDF), $this->lampiranPdf($this->emailUntuk($pembeli)[0])[0]['isi'], 'prasyarat: PDF berpenanda memang terkirim ke pembeli (satu-satunya tempat yang sah)');

        // Kirim ulang oleh admin lewat komponen sungguhan, lalu cron.
        $this->maju(120);
        $panel = Livewire::actingAs($admin)->test(FmsReceiptEmailPanel::class, ['outbox' => $outbox->id])->set('catatan', 'Pembeli melapor email tidak masuk.')->call('kirimUlangEmail');
        $htmlPanel = $panel->html().json_encode($panel->snapshot);
        $this->jalankan();

        // Kegagalan nyata berikutnya: kirim ulang lagi, lalu PDF ditolak izin sampai enam percobaan habis, lalu ringkasan finance.
        $this->maju(120);
        Livewire::actingAs($admin)->test(FmsReceiptEmailPanel::class, ['outbox' => $outbox->id])->set('catatan', 'Kirim ulang untuk uji kegagalan.')->call('kirimUlangEmail');
        $this->fmsPdfOverride[$trx->id] = self::skenario403Izin();

        for ($putaran = 0; $putaran < 9; $putaran++) {
            $this->maju(13 * 3600);
            $this->jalankan();
        }

        $this->assertSame('gagal', FmsReceiptEmail::where('transaction_id', $trx->id)->value('status'));
        Artisan::call('fms:notify-review');
        $keluaranNotify = Artisan::output();
        $ringkasan = implode("\n", array_map(fn ($email) => (string) $email->getHtmlBody().(string) $email->getTextBody(), array_values(array_filter($this->emailTerkirim, fn ($e) => str_starts_with((string) $e->getSubject(), 'Outbox FMS')))));
        $this->assertStringContainsString('FMS_403_IZIN', $ringkasan, 'prasyarat: ringkasan finance terkirim');

        $this->assertNotEmpty($this->loggedLines, 'prasyarat: ada baris log yang dipindai');
        $permukaan = [
            'log aplikasi' => implode("\n", $this->loggedLines),
            'tabel email kwitansi' => json_encode(DB::table('fms_receipt_emails')->get()),
            'riwayat tindakan admin' => json_encode(DB::table('fms_tindakan_admin')->get()),
            'jobs' => json_encode(DB::table('jobs')->get()),
            'failed_jobs' => json_encode(DB::table('failed_jobs')->get()),
            'cache' => json_encode(DB::table('cache')->get()),
            'html dan snapshot panel' => $htmlPanel,
            'ringkasan finance' => $ringkasan,
            'keluaran notify-review' => $keluaranNotify,
        ];

        foreach ($permukaan as $nama => $isi) {
            foreach ($this->jarum() as $jarum) {
                $this->assertStringNotContainsString($jarum, $isi, "{$nama} tidak boleh memuat: {$jarum}");
            }
        }

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_pelunasan_dan_planner_tidak_mencatat_data_pembeli_ke_log_walau_gagal(): void
    {
        FmsReceiptEmail::creating(function () {
            throw new \RuntimeException('galat uji memuat '.self::EMAIL.' dan '.self::NAMA);
        });

        $pembeli = $this->pembeli();
        $this->pay($this->checkoutCourse($pembeli, $this->fmsCourse())->code, '150000.00')->assertOk();

        $this->assertNotEmpty(array_filter($this->loggedLines, fn (string $baris) => str_contains($baris, 'fms.receipt_email_plan_failed')));
        $this->assertLogsAreClean([self::EMAIL, self::NAMA, 'zulkarnain', 'galat uji']);
    }

    /** @return list<string> */
    private function berkasBagianIni(): array
    {
        return [
            'app/Services/Fms/FmsReceiptEmailPlanner.php',
            'app/Services/Fms/FmsReceiptEmailActions.php',
            'app/Livewire/Admin/FmsReceiptEmailPanel.php',
            'resources/views/livewire/admin/fms-receipt-email-panel.blade.php',
        ];
    }

    private function sumber(string $jalur): string
    {
        // Komentar dibuang: yang dipindai adalah kode, bukan penjelasan.
        return (string) preg_replace('~/\*.*?\*/|(?<![:\'"])//[^\n]*|\{\{--.*?--\}\}~s', '', (string) file_get_contents(base_path($jalur)));
    }

    public function test_berkas_bagian_ini_tidak_mengirim_email_tidak_memanggil_fms_tidak_menulis_disk_dan_tidak_membaca_payload_atau_pembeli(): void
    {
        foreach ($this->berkasBagianIni() as $jalur) {
            $kode = $this->sumber($jalur);

            foreach (['Mail::', 'Http::', 'FmsClient', 'Storage::', 'file_put_contents', 'fopen(', 'tempnam', 'ShouldQueue', 'Bus::', '::dispatch(', 'dispatch(new', 'Queue::', 'payload_json', 'pdfBase64', "->user->", '->email', '->name', 'Cache::put', 'session('] as $terlarang) {
                $this->assertStringNotContainsString($terlarang, $kode, "{$jalur} tidak boleh memakai {$terlarang}");
            }
        }

        // Tidak ada penulisan ke tabel outbox, transaksi, atau enrollment dari layanan, panel, atau planner.
        foreach (['app/Services/Fms/FmsReceiptEmailActions.php', 'app/Livewire/Admin/FmsReceiptEmailPanel.php', 'app/Services/Fms/FmsReceiptEmailPlanner.php'] as $jalur) {
            $kode = $this->sumber($jalur);

            foreach (['FmsOutbox::create', 'FmsOutbox::query()->update', 'Transaction::create', 'Transaction::query()->update', 'Enrollment::create', "table('fms_outbox')", "table('transactions')", "table('enrollments')", 'markNeedsReview', 'needs_review_at', 'applyGatewayStatus'] as $terlarang) {
                $this->assertStringNotContainsString($terlarang, $kode, "{$jalur} tidak boleh menyentuh {$terlarang}");
            }
        }
    }

    public function test_tidak_ada_properti_publik_panel_yang_memuat_model_atau_data_pembeli(): void
    {
        $refleksi = new \ReflectionClass(FmsReceiptEmailPanel::class);

        $this->assertSame(
            ['outboxId' => 'int', 'catatan' => 'string', 'pesan' => 'string', 'pesanOk' => 'bool', 'pesanKode' => 'string'],
            collect($refleksi->getProperties(\ReflectionProperty::IS_PUBLIC))->mapWithKeys(fn (\ReflectionProperty $p) => [$p->getName() => (string) $p->getType()])->all(),
            'properti publik panel: hanya id, catatan, dan pesan hasil (tanpa model Eloquent)',
        );

        // Hook boot{NamaTrait} milik penjaga RequiresAdmin tidak dihitung (hook Livewire, bukan tindakan yang dapat dipanggil klien).
        $metode = array_values(array_map(
            fn (\ReflectionMethod $m) => $m->getName(),
            array_filter($refleksi->getMethods(\ReflectionMethod::IS_PUBLIC), fn (\ReflectionMethod $m) => $m->getDeclaringClass()->getName() === FmsReceiptEmailPanel::class && ! preg_match('/^boot[A-Z]/', $m->getName())),
        ));
        sort($metode);
        $this->assertSame(['kirimUlangEmail', 'mount', 'render'], $metode, 'metode publik panel: mount, satu tindakan tanpa parameter, dan render');
        $this->assertSame(0, $refleksi->getMethod('kirimUlangEmail')->getNumberOfParameters());
    }
}
