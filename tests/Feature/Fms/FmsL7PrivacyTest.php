<?php

namespace Tests\Feature\Fms;

use App\Mail\FmsReviewSummaryMail;
use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\Transaction;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7, aturan keras 5 (privasi): satu alur UTUH dengan pembeli ber-PII khas (nama, email, nama perusahaan, NPWP) melewati semua
 * jalur baru: pelunasan, email ringkasan, Lepas dengan catatan admin yang (keliru) memuat email dan NPWP, pengiriman, tanda D3 sesudah
 * terkirim, halaman daftar dan rincian, backfill, dan prune K-U2. Sesudahnya TIDAK ADA nama, email, NPWP, atau nama perusahaan di:
 * log, keluaran semua perintah, HTML kedua halaman admin, isi email, kolom catatan baris outbox, dan riwayat tindakan.
 *
 * Pengecualian yang SAH dan diuji sebagai pembanding: payload yang dikirim ke FMS memang memuat data pembeli (itu isi kontrak).
 * Nama perusahaan ikut dikosongkan oleh prune (L-7b, keputusan pemilik 22 Des 2026, menutup U-12). Pengamatan ini membuktikan tes
 * tidak kosong.
 */
class FmsL7PrivacyTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NAME = 'Budi Privasi Uji';

    private const EMAIL = 'budi.privasi.uji@example.test';

    private const COMPANY = 'PT Privasi Palsu';

    private const NPWP = '998877665544332';

    private const NPWP_FORMATTED = '99.887.766.5-544.332';

    /** @var array<string, string> label permukaan => teks yang diperiksa */
    private array $surfaces = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse('2027-02-10 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeStatefulFms();
        Mail::fake();
        config(['fms.review_notify_email' => 'finance.uji@example.test']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function needles(): array
    {
        return [self::NAME, self::EMAIL, self::COMPANY, self::NPWP, self::NPWP_FORMATTED, '99.887.766', 'Budi Privasi'];
    }

    private function artisanOut(string $label, string $command, array $options = []): string
    {
        $this->assertSame(0, Artisan::call($command, $options), $label);
        $output = Artisan::output();
        $this->surfaces['keluaran '.$label] = $output;

        return $output;
    }

    private function visit(string $label, string $url, \App\Models\User $admin): void
    {
        $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();
        $this->surfaces['halaman '.$label] = (string) $html;
    }

    public function test_alur_utuh_dengan_pembeli_ber_pii_tidak_membocorkan_nama_email_atau_npwp_ke_permukaan_mana_pun(): void
    {
        $admin = $this->adminUser();
        $buyer = $this->makeUser('student');
        $buyer->forceFill(['name' => self::NAME, 'email' => self::EMAIL])->save();

        // 1. Pelunasan nyata di atas batas: dua baris perlu_ditinjau OVER_LIMIT, pembeli perusahaan ber-NPWP.
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse(['price' => 6000000, 'title' => 'Kursus Privasi Uji']));
        $trx->update(['invoice_requested' => true, 'company_name' => self::COMPANY, 'company_npwp' => self::NPWP, 'company_address' => 'Jl. Privasi 1']);
        $this->pay($trx->code, '6000000.00')->assertOk();
        $staging = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $staging->status);
        $stagingPayload = $this->payloadOf($staging);
        $this->assertSame(self::EMAIL, $stagingPayload['buyer']['email'], 'pembanding: payload beku memang memuat data pembeli');

        // 2. Email ringkasan: hanya hitungan.
        $this->artisanOut('notify', 'fms:notify-review');
        Mail::assertSentCount(1);
        Mail::sent(FmsReviewSummaryMail::class)->each(function (FmsReviewSummaryMail $mail) {
            $this->surfaces['email ringkasan'] = $mail->render()."\n".$mail->envelope()->subject;
        });

        // 3. Lepas dengan catatan admin yang keliru memuat email dan NPWP: disamarkan sebelum disimpan.
        $result = app(FmsOutboxActions::class)->perform(
            FmsTindakanAdmin::AKSI_LEPAS, $staging->id, $admin,
            'Dicek dengan '.self::EMAIL.', NPWP '.self::NPWP_FORMATTED.' dan '.self::NPWP.' aman.',
        );
        $this->assertTrue($result->ok, $result->message);
        $note = (string) FmsTindakanAdmin::where('outbox_id', $staging->id)->value('catatan');
        $this->assertStringContainsString('[email]', $note);
        $this->assertStringContainsString('[npwp]', $note);

        // 4. Pengiriman ke FMS tiruan: badan permintaan memuat data pembeli (isi kontrak), log dan keluaran tidak.
        $this->enableFmsSync(['staging']);
        $report = app(FmsOutboxSender::class)->run();
        $this->assertSame(1, $report->sent);
        $this->assertStringContainsString(self::EMAIL, $this->fmsRequests[0]['request']->body(), 'pembanding: yang terkirim ke FMS memuat email pembeli');
        $this->artisanOut('send-outbox', 'fms:send-outbox', ['--dry-run' => true]);

        // 5. Tanda D3 sesudah terkirim, lalu halaman daftar dan rincian (baris terkirim, baris perlu ditinjau).
        Transaction::find($trx->id)->markNeedsReview('Nominal pembayaran tidak sama dengan tagihan.');
        $sent = $this->saleRow($trx, 'staging');
        $this->assertNotNull($sent->ditandai_setelah_kirim_at);
        $held = $this->saleRow($trx, 'produksi');
        $this->visit('daftar', route('admin.fms-outbox.index'), $admin);
        $this->visit('rincian terkirim', route('admin.fms-outbox.show', $sent->id), $admin);
        $this->visit('rincian perlu ditinjau', route('admin.fms-outbox.show', $held->id), $admin);

        // 6. Backfill: transaksi lunas tanpa baris (pembeli yang sama).
        $second = $this->queueSale('150000.00', [], $buyer);
        $second->update(['invoice_requested' => true, 'company_name' => self::COMPANY, 'company_npwp' => self::NPWP]);
        FmsOutbox::where('transaction_id', $second->id)->delete();
        $this->artisanOut('backfill lapor', 'fms:outbox-backfill');
        $this->artisanOut('backfill apply', 'fms:outbox-backfill', ['--apply' => true]);
        $this->assertSame(2, FmsOutbox::where('transaction_id', $second->id)->count());

        // 7. Prune K-U2 sesudah melewati umur retensi, lalu notifikasi lagi dan halaman baris yang sudah dibersihkan.
        Carbon::setTestNow(Carbon::parse('2027-02-10 03:00:00', 'UTC')->addDays(91));
        $this->artisanOut('prune dry-run', 'fms:outbox-prune', ['--dry-run' => true]);
        $this->artisanOut('prune', 'fms:outbox-prune', ['-v' => true]);
        $purged = $sent->fresh();
        $this->assertNotNull($purged->pii_purged_at);
        $purgedPayload = $this->payloadOf($purged);
        $this->assertNull($purgedPayload['buyer']['name']);
        $this->assertNull($purgedPayload['buyer']['email']);
        $this->assertNull($purgedPayload['company']['npwp']);
        $this->assertNull($purgedPayload['company']['name'], 'L-7b (keputusan pemilik 22 Des 2026, U-12): nama perusahaan ikut dikosongkan');
        $this->artisanOut('notify sesudah prune', 'fms:notify-review', ['-v' => true]);
        $this->visit('rincian dibersihkan', route('admin.fms-outbox.show', $purged->id), $admin);
        $this->visit('daftar dibersihkan', route('admin.fms-outbox.index'), $admin);

        // 8. Kolom catatan baris dan riwayat tindakan.
        $this->surfaces['kolom catatan outbox'] = DB::table('fms_outbox')->get(['alasan_catatan', 'ditandai_setelah_kirim_catatan', 'catatan_backfill', 'last_error', 'last_reason', 'alasan_kode'])
            ->map(fn ($row) => json_encode($row, JSON_UNESCAPED_UNICODE))->implode("\n");
        $this->surfaces['riwayat tindakan'] = DB::table('fms_tindakan_admin')->get()->map(fn ($row) => json_encode($row, JSON_UNESCAPED_UNICODE))->implode("\n");
        $this->assertNotSame('', $this->surfaces['riwayat tindakan'], 'riwayat ada (tes tidak kosong)');
        $this->assertNotSame('', trim($this->surfaces['kolom catatan outbox']));

        // 9. Tidak satu pun permukaan memuat data pembeli.
        $this->assertGreaterThanOrEqual(12, count($this->surfaces));

        foreach ($this->surfaces as $label => $text) {
            foreach ($this->needles() as $needle) {
                $this->assertStringNotContainsString($needle, $text, 'permukaan "'.$label.'" memuat data pembeli');
            }
        }

        $this->assertLogsAreClean(array_merge($this->secretNeedles(), $this->needles()));
    }
}
