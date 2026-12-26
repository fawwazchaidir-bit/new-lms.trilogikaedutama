<?php

namespace Tests\Feature\Security;

use App\Mail\ReconcileAlertMail;
use App\Models\Enrollment;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Services\ReconcileAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Security\Concerns\MenjalankanRekonsiliasi;
use Tests\TestCase;

/**
 * L-17 (2.2): peringatan dan email dari rekonsiliasi terjadwal (`transactions:reconcile --ringkas --execute --yes`).
 *
 * `lunas-cocok` yang diterapkan cron berarti webhook GAGAL untuk transaksi itu; lunas-selisih/lunas-ganda tidak boleh diterapkan
 * otomatis. Admin harus tahu, tanpa banjir (satu per kode per hari) dan tanpa data pembeli (hanya kode transaksi + kategori).
 * Email dan Midtrans dipalsukan; tidak ada pengiriman nyata.
 */
class ReconcilePeringatanTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;
    use MenjalankanRekonsiliasi;

    private const ALAMAT = 'peninjau-rekonsiliasi@contoh.test';

    private const ALAMAT_FMS = 'peninjau-fms@contoh.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeMidtransStatusApi();
        Notification::fake();
        Mail::fake();
        config([
            'services.midtrans.reconcile_notify_email' => self::ALAMAT,
            'fms.review_notify_email' => '',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ Helper

    /** Satu transaksi yang lunas di Midtrans dengan nominal sama (lunas-cocok). */
    private function cocok(?int $amount = 150000): Transaction
    {
        $trx = $this->pending($this->makeUser('student'), $amount);
        $this->midtrans($trx->code, 'settlement', number_format($amount, 2, '.', ''));

        return $trx;
    }

    /** Satu transaksi yang lunas di Midtrans dengan nominal BEDA (lunas-selisih). */
    private function selisih(): Transaction
    {
        $trx = $this->pending($this->makeUser('student'), 150000);
        $this->midtrans($trx->code, 'settlement', '100000.00');

        return $trx;
    }

    /** Transaksi dengan kode aktif dan kode lama, dua-duanya lunas di Midtrans (lunas-ganda). */
    private function ganda(): Transaction
    {
        $trx = $this->pending($this->makeUser('student'), 150000);
        $lama = $trx->code;
        $trx->update(['code' => Transaction::generateCode('TRX')]);
        $this->midtrans($lama, 'settlement', '150000.00');
        $this->midtrans($trx->code, 'settlement', '150000.00');

        return $trx;
    }

    private function emailTerkirim(): array
    {
        return Mail::sent(ReconcileAlertMail::class)->all();
    }

    /** @return list<array{code: string, category: string}> */
    private function temuanEmail(int $index = 0): array
    {
        return $this->emailTerkirim()[$index]->findings;
    }

    // ------------------------------------------------------------------ Lunas-cocok yang diterapkan cron

    public function test_lunas_cocok_diterapkan_cron_menerapkan_mencatat_warning_dan_mengirim_satu_email(): void
    {
        Log::spy();
        $trx = $this->cocok();

        [$exit, $out] = $this->cron();

        $this->assertSame(0, $exit);
        $this->assertSame(1, substr_count($out, "\n"), 'baris ringkasan tetap satu; peringatan tidak mencetak apa pun');
        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(1, Enrollment::where('user_id', $trx->user_id)->count());

        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => $message === 'midtrans.reconcile.perlu_perhatian'
            && $context === ['kode' => $trx->code, 'kategori' => 'lunas-cocok-diterapkan'])->once();

        Mail::assertSent(ReconcileAlertMail::class, 1);
        Mail::assertSent(ReconcileAlertMail::class, fn (ReconcileAlertMail $mail) => $mail->hasTo(self::ALAMAT)
            && $mail->findings === [['code' => $trx->code, 'category' => 'lunas-cocok-diterapkan']]);
    }

    public function test_run_kedua_tidak_mengirim_email_lagi_untuk_kode_yang_sama(): void
    {
        $trx = $this->cocok();

        $this->cron();
        $this->cron();
        $this->cron();

        Mail::assertSent(ReconcileAlertMail::class, 1);
        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(1, Enrollment::where('user_id', $trx->user_id)->count(), 'tidak ada akses ganda');
    }

    public function test_webhook_yang_mendahului_tidak_menimbulkan_peringatan(): void
    {
        $trx = $this->cocok();
        $this->onAsk[$trx->code] = function () use ($trx) {
            Transaction::whereKey($trx->id)->update(['status' => 'paid', 'payment_type' => 'bank_transfer']);
            TransactionCode::where('code', $trx->code)->update(['settled_at' => now(), 'settled_outcome' => TransactionCode::OUTCOME_APPLIED]);
        };
        Log::spy();

        $this->cron();

        Mail::assertNothingSent();
        Log::shouldNotHaveReceived('warning');
    }

    // ------------------------------------------------------------------ Selisih dan ganda: satu per kode per hari

    public function test_lunas_selisih_berulang_setiap_putaran_hanya_satu_email_dan_satu_warning_per_hari(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-26 01:23:00', 'UTC'));
        Log::spy();
        $trx = $this->selisih();

        for ($jam = 0; $jam < 6; $jam++) {
            Carbon::setTestNow(Carbon::parse('2026-12-26 01:23:00', 'UTC')->addHours($jam));
            $this->cron();
        }

        Mail::assertSent(ReconcileAlertMail::class, 1);
        $this->assertSame([['code' => $trx->code, 'category' => 'lunas-selisih']], $this->temuanEmail());
        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => $message === 'midtrans.reconcile.perlu_perhatian')->once();
        $this->assertSame('pending', $trx->fresh()->status, 'selisih tidak pernah diterapkan otomatis');
    }

    public function test_lunas_ganda_dilaporkan_sekali_dengan_kode_aktif_dan_tidak_diterapkan(): void
    {
        $trx = $this->ganda();

        $this->cron();
        $this->cron();

        Mail::assertSent(ReconcileAlertMail::class, 1);
        $this->assertSame([['code' => $trx->code, 'category' => 'lunas-ganda']], $this->temuanEmail(), 'dua baris kode, satu transaksi: satu temuan dengan kode aktif');
        $this->assertSame('pending', $trx->fresh()->status);
    }

    public function test_hari_berikutnya_waktu_wib_mengirim_lagi_bila_masih_bermasalah(): void
    {
        $trx = $this->selisih();

        // 23:10 WIB (16:10 UTC) dan 23:50 WIB: satu hari WIB.
        Carbon::setTestNow(Carbon::parse('2026-12-26 16:10:00', 'UTC'));
        $this->cron();
        Carbon::setTestNow(Carbon::parse('2026-12-26 16:50:00', 'UTC'));
        $this->cron();
        Mail::assertSent(ReconcileAlertMail::class, 1);

        // 00:10 WIB berikutnya (17:10 UTC): hari baru, kunci baru, email lagi.
        Carbon::setTestNow(Carbon::parse('2026-12-26 17:10:00', 'UTC'));
        $this->cron();
        Mail::assertSent(ReconcileAlertMail::class, 2);

        // Dalam hari WIB yang sama (27 Des) tidak lagi.
        Carbon::setTestNow(Carbon::parse('2026-12-27 10:10:00', 'UTC'));
        $this->cron();
        Mail::assertSent(ReconcileAlertMail::class, 2);
        $this->assertSame('pending', $trx->fresh()->status);
    }

    public function test_beberapa_temuan_dalam_satu_putaran_menjadi_satu_email_ringkasan(): void
    {
        Log::spy();
        $a = $this->cocok();
        $b = $this->selisih();
        $c = $this->ganda();

        $this->cron();

        Mail::assertSent(ReconcileAlertMail::class, 1);
        $temuan = collect($this->temuanEmail())->map(fn ($f) => $f['code'].'|'.$f['category'])->sort()->values()->all();
        $this->assertSame(collect([
            $a->code.'|lunas-cocok-diterapkan',
            $b->code.'|lunas-selisih',
            $c->code.'|lunas-ganda',
        ])->sort()->values()->all(), $temuan);
        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => $message === 'midtrans.reconcile.perlu_perhatian')->times(3);
    }

    public function test_kode_baru_pada_putaran_berikut_masuk_email_kedua_tanpa_mengulang_yang_lama(): void
    {
        $lama = $this->selisih();
        $this->cron();

        $baru = $this->selisih();
        $this->cron();

        Mail::assertSent(ReconcileAlertMail::class, 2);
        $this->assertSame([['code' => $baru->code, 'category' => 'lunas-selisih']], $this->temuanEmail(1), 'hanya kode yang baru hari ini');
        $this->assertNotContains($lama->code, array_column($this->temuanEmail(1), 'code'));
    }

    public function test_lunas_perlu_tinjauan_diperingatkan_ketika_penerapan_menandai_transaksi(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pending($buyer, 150000);
        $lama = $trx->code;
        $trx->update(['code' => Transaction::generateCode('TRX')]);
        $aktif = $trx->code;
        $this->midtrans($lama, 'settlement', '150000.00'); // kode lama lunas (lunas-cocok); kode aktif belum
        // Selagi cron menunggu jawaban kode lama, pembeli melunasi lewat kode aktif: kode lama yang cocok kini ganda.
        $this->onAsk[$lama] = function () use ($trx, $aktif) {
            Transaction::whereKey($trx->id)->update(['status' => 'paid', 'payment_type' => 'bank_transfer']);
            TransactionCode::where('code', $aktif)->update(['settled_at' => now(), 'settled_outcome' => TransactionCode::OUTCOME_APPLIED]);
        };

        [, $out] = $this->cron();

        $this->assertSame('1', $this->tokens($out)['lunas-perlu-tinjauan']);
        Mail::assertSent(ReconcileAlertMail::class, 1);
        $this->assertSame([['code' => $aktif, 'category' => 'lunas-perlu-tinjauan']], $this->temuanEmail());
    }

    // ------------------------------------------------------------------ Kapan TIDAK memperingatkan

    public function test_tanpa_execute_tidak_ada_peringatan_email_atau_penahan(): void
    {
        Log::spy();
        $this->cocok();
        $this->selisih();
        $this->ganda();

        $this->ringkas(['--days' => 3]);

        Mail::assertNothingSent();
        Log::shouldNotHaveReceived('warning');
    }

    public function test_execute_tanpa_ringkas_tidak_mengirim_peringatan_jalan_manual_pemilik(): void
    {
        Log::spy();
        $trx = $this->cocok();
        $this->selisih();

        [$exit] = $this->reconcile(['--execute' => true, '--yes' => true]);

        $this->assertSame(0, $exit);
        $this->assertSame('paid', $trx->fresh()->status, 'tetap diterapkan seperti sebelumnya');
        Mail::assertNothingSent();
        Log::shouldNotHaveReceived('warning');
    }

    public function test_hanya_pending_ditutup_dan_tidak_ditemukan_tidak_memperingatkan(): void
    {
        Log::spy();
        $buyer = $this->makeUser('student');
        $a = $this->pending($buyer, 100000);
        $this->midtrans($a->code, 'pending', '100000.00');
        $b = $this->pending($buyer, 110000);
        $this->midtrans($b->code, 'expire', '110000.00');
        $this->pending($buyer, 120000); // Midtrans tidak mengenal

        [, $out] = $this->cron();

        $this->assertSame('3', $this->tokens($out)['diperiksa']);
        Mail::assertNothingSent();
        Log::shouldNotHaveReceived('warning');
    }

    public function test_execute_tanpa_yes_ditolak_tanpa_peringatan(): void
    {
        $this->cocok();

        [$exit] = $this->ringkas(['--execute' => true]);

        $this->assertSame(1, $exit);
        Mail::assertNothingSent();
    }

    // ------------------------------------------------------------------ Penerima

    public function test_penerima_memakai_reconcile_notify_email_lebih_dulu_lalu_fms_review_notify_email(): void
    {
        config(['services.midtrans.reconcile_notify_email' => self::ALAMAT, 'fms.review_notify_email' => self::ALAMAT_FMS]);
        $this->assertSame(self::ALAMAT, app(ReconcileAlert::class)->recipient());

        config(['services.midtrans.reconcile_notify_email' => '']);
        $this->assertSame(self::ALAMAT_FMS, app(ReconcileAlert::class)->recipient());

        config(['services.midtrans.reconcile_notify_email' => 'bukan-alamat']);
        $this->assertSame(self::ALAMAT_FMS, app(ReconcileAlert::class)->recipient(), 'alamat tidak sah jatuh ke alamat FMS');

        config(['fms.review_notify_email' => 'juga bukan alamat']);
        $this->assertNull(app(ReconcileAlert::class)->recipient());

        config(['services.midtrans.reconcile_notify_email' => '', 'fms.review_notify_email' => '']);
        $this->assertNull(app(ReconcileAlert::class)->recipient());
    }

    public function test_email_dikirim_ke_alamat_fms_bila_kunci_baru_kosong(): void
    {
        config(['services.midtrans.reconcile_notify_email' => '', 'fms.review_notify_email' => self::ALAMAT_FMS]);
        $this->cocok();

        $this->cron();

        Mail::assertSent(ReconcileAlertMail::class, fn (ReconcileAlertMail $mail) => $mail->hasTo(self::ALAMAT_FMS) && ! $mail->hasTo(self::ALAMAT));
    }

    public function test_tanpa_alamat_tidak_ada_email_tetapi_warning_log_tetap_ditulis(): void
    {
        config(['services.midtrans.reconcile_notify_email' => '', 'fms.review_notify_email' => '']);
        Log::spy();
        $trx = $this->cocok();

        [$exit] = $this->cron();

        $this->assertSame(0, $exit);
        Mail::assertNothingSent();
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => $message === 'midtrans.reconcile.perlu_perhatian'
            && ($context['kode'] ?? null) === $trx->code)->once();
    }

    // ------------------------------------------------------------------ Kegagalan tidak menggagalkan rekonsiliasi

    public function test_email_gagal_tidak_mengubah_kode_keluar_atau_keluaran_dan_dicoba_lagi_putaran_berikut(): void
    {
        Log::spy();
        Mail::shouldReceive('to')->andReturnSelf();
        Mail::shouldReceive('send')->andThrow(new \RuntimeException('SMTP gagal ke smtp-rahasia.contoh.test untuk '.self::ALAMAT));
        $trx = $this->selisih();

        [$exit, $out] = $this->cron();

        $this->assertSame(0, $exit, 'kegagalan email tidak menggagalkan rekonsiliasi');
        $this->assertSame(1, substr_count($out, "\n"));
        $this->assertStringNotContainsString('SMTP', $out);
        $this->assertStringNotContainsString(self::ALAMAT, $out);
        // Hanya kelas galat yang dicatat: pesan galat bisa memuat alamat atau host.
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => $message === 'midtrans.reconcile.email_gagal'
            && $context === ['exception' => \RuntimeException::class])->once();

        // Penahan dilepas: putaran berikut (email pulih) mencoba lagi.
        $this->app->forgetInstance('mail.manager');
        Mail::clearResolvedInstance('mail.manager');
        Mail::fake();
        $this->cron();
        Mail::assertSent(ReconcileAlertMail::class, 1);
        $this->assertSame([['code' => $trx->code, 'category' => 'lunas-selisih']], $this->temuanEmail());
    }

    public function test_cache_yang_gagal_tidak_menggagalkan_dan_dianggap_baru(): void
    {
        $trx = $this->selisih();
        Cache::shouldReceive('add')->andThrow(new \RuntimeException('tabel cache hilang'));

        [$exit] = $this->cron();

        $this->assertSame(0, $exit);
        Mail::assertSent(ReconcileAlertMail::class, 1);
        $this->assertSame($trx->code, $this->temuanEmail()[0]['code']);
    }

    public function test_galat_di_dalam_peringatan_tidak_mengubah_hasil_rekonsiliasi(): void
    {
        $this->mock(ReconcileAlert::class, fn ($mock) => $mock->shouldReceive('handle')->once()->andThrow(new \RuntimeException('rusak')));
        $trx = $this->cocok();

        [$exit, $out] = $this->cron();

        $this->assertSame(0, $exit);
        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(1, substr_count($out, "\n"));
    }

    public function test_rate_limit_setelah_menerapkan_satu_tetap_memperingatkan_yang_sudah_diterapkan(): void
    {
        $a = $this->cocok();
        $b = $this->pending($this->makeUser('student'), 110000);
        $this->behaviors[$b->code] = ['http' => 429, 'body' => ['message' => 'Too many requests']];

        [$exit, $out] = $this->cron();

        $this->assertSame(1, $exit);
        $this->assertSame('rate-limit', $this->tokens($out)['dihentikan']);
        $this->assertSame('paid', $a->fresh()->status);
        Mail::assertSent(ReconcileAlertMail::class, 1);
        $this->assertSame($a->code, $this->temuanEmail()[0]['code']);
    }

    public function test_cache_clear_saat_rilis_paling_banyak_menambah_satu_email_ekstra_tanpa_efek_uang(): void
    {
        $trx = $this->selisih();
        $this->cron();
        Mail::assertSent(ReconcileAlertMail::class, 1);

        // Langkah baku rilis (optimize:clear) memanggil cache:clear: penahan hilang. Batas yang DITERIMA: satu email ekstra.
        Artisan::call('cache:clear');
        $this->cron();
        $this->cron();

        Mail::assertSent(ReconcileAlertMail::class, 2);
        $this->assertSame('pending', $trx->fresh()->status, 'tidak ada efek ke uang atau akses');
    }

    // ------------------------------------------------------------------ Isi email: tanpa data pembeli

    public function test_isi_email_hanya_kode_dan_kategori_tanpa_data_pembeli_atau_nominal(): void
    {
        $buyer = $this->makeUser('student');
        $buyer->forceFill(['name' => 'Peserta Rahasia Tujuh', 'email' => 'rahasia.peserta7@example.test'])->save();
        $trx = $this->pending($buyer, 123456);
        $this->midtrans($trx->code, 'settlement', '123456.00');
        $kurang = $this->pending($buyer, 987654);
        $this->midtrans($kurang->code, 'settlement', '555555.00');

        $this->cron();

        Mail::assertSent(ReconcileAlertMail::class, 1);
        $mail = $this->emailTerkirim()[0];
        $html = $mail->render();

        $this->assertStringContainsString($trx->code, $html);
        $this->assertStringContainsString($kurang->code, $html);
        $this->assertStringContainsString('lunas-cocok-diterapkan', $html);
        $this->assertStringContainsString('lunas-selisih', $html);
        $this->assertStringContainsString(route('admin.transactions.index'), $html);
        $this->assertSame('Rekonsiliasi Midtrans: 2 transaksi perlu perhatian', $mail->envelope()->subject);

        foreach (['Peserta Rahasia', 'rahasia.peserta7', $buyer->email, (string) $buyer->id.'@', 'user_id', '123456', '123.456', '987654', '987.654', '555555', '555.555', self::SERVER_KEY] as $rahasia) {
            $this->assertStringNotContainsString($rahasia, $html, "tidak boleh memuat: {$rahasia}");
        }
    }

    public function test_email_sinkron_bukan_antrean_dan_label_lengkap_untuk_setiap_kategori(): void
    {
        $this->assertNotInstanceOf(\Illuminate\Contracts\Queue\ShouldQueue::class, new ReconcileAlertMail([], 'https://contoh.test'));

        foreach ([ReconcileAlert::DITERAPKAN, ReconcileAlert::SELISIH, ReconcileAlert::GANDA, ReconcileAlert::PERLU_TINJAUAN] as $kategori) {
            $this->assertArrayHasKey($kategori, ReconcileAlertMail::LABELS);
        }

        // Kategori di perintah dan di peringatan harus sama persis (satu kamus).
        $this->assertSame(\App\Console\Commands\ReconcileTransactions::SELISIH, ReconcileAlert::SELISIH);
        $this->assertSame(\App\Console\Commands\ReconcileTransactions::GANDA, ReconcileAlert::GANDA);
    }

    // ------------------------------------------------------------------ Konfigurasi

    public function test_kunci_baru_ada_di_services_dan_contoh_env_kosong_bukan_di_config_fms(): void
    {
        $services = (string) file_get_contents(base_path('config/services.php'));
        $this->assertStringContainsString("'reconcile_notify_email' => (string) env('RECONCILE_NOTIFY_EMAIL', '')", $services);

        $this->assertStringNotContainsString('RECONCILE_NOTIFY_EMAIL', (string) file_get_contents(base_path('config/fms.php')), 'config/fms.php hanya untuk integrasi FMS');

        $env = (string) file_get_contents(base_path('.env.example'));
        $this->assertMatchesRegularExpression('/^RECONCILE_NOTIFY_EMAIL=$/m', $env, 'contoh .env: kunci ada dan KOSONG');
    }
}
