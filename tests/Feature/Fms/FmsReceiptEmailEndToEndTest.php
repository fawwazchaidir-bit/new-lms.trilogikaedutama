<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\TransactionManager;
use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CheckoutService;
use App\Services\Fms\FmsOutboxActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\Feature\Fms\Concerns\MengamatiEmailPembeli;
use Tests\TestCase;

/**
 * L-8 email (C6): alur penuh dari pintu masuk sampai kotak masuk, tanpa jalan pintas: webhook Midtrans bertanda tangan -> pelunasan nyata ->
 * perintah `fms:send-outbox` (POST ke FMS tiruan) -> perintah `fms:send-receipt-email` (GET PDF ke FMS tiruan) -> email SAMPAI ke transport uji
 * (pesan MIME nyata, lampiran dari memori). Pipeline notifikasi SUNGGUHAN dipakai, jadi "dua email lama tidak terkirim" dibuktikan di transport,
 * bukan hanya pada catatan Notification::fake().
 */
class FmsReceiptEmailEndToEndTest extends TestCase
{
    use MembuatBarisEmailKwitansi;
    use MengamatiEmailPembeli;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKwitansi();
        $this->pipelineSungguhan();
    }

    protected function tearDown(): void
    {
        $this->bersihkanKwitansi();
        parent::tearDown();
    }

    private function cron(): void
    {
        Artisan::call('fms:send-outbox');
        Artisan::call('fms:send-receipt-email');
    }

    private function barisEmail(Transaction $transaksi): FmsReceiptEmail
    {
        return FmsReceiptEmail::where('transaction_id', $transaksi->id)->firstOrFail();
    }

    /** Subjek email LAMA (Bukti Pembayaran dan Selamat Bergabung) yang sampai ke pembeli. @return list<string> */
    private function subjekLama(User $pembeli): array
    {
        return array_values(array_filter($this->subjekUntuk($pembeli), fn (string $s) => str_contains($s, 'Bukti Pembayaran') || str_starts_with($s, 'Selamat Bergabung')));
    }

    private function jumlahNotifikasiDatabase(User $pembeli): int
    {
        return DB::table('notifications')->where('notifiable_id', $pembeli->id)->count();
    }

    // ---------------------------------------------------------------------------------------------------- lunas biasa

    public function test_pembelian_lunas_biasa_satu_email_l8_dengan_pdf_dan_dua_email_lama_tidak_terkirim(): void
    {
        $pembeli = $this->makeUser('student');
        $kursus = $this->fmsCourse(['title' => 'Dasar Akuntansi Pajak']);
        $trx = $this->checkoutCourse($pembeli, $kursus);

        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        // Saat lunas: akses terbuka, tidak ada email apa pun, notifikasi dalam aplikasi ada (Bukti Pembayaran dan Selamat Bergabung).
        $this->assertSame([], $this->emailUntuk($pembeli));
        $this->assertSame(2, $this->jumlahNotifikasiDatabase($pembeli));
        $this->assertSame(['menunggu'], [$this->barisEmail($trx)->status]);

        $this->cron();

        $email = $this->emailUntuk($pembeli);
        $this->assertCount(1, $email, 'tepat satu email untuk pembeli');
        $this->assertSame('Pendaftaran terkonfirmasi – Dasar Akuntansi Pajak', $email[0]->getSubject());

        $nomor = $this->fmsNomor($trx->id);
        $this->assertNotNull($nomor);
        $lampiran = $this->lampiranPdf($email[0]);
        $this->assertCount(1, $lampiran);
        $this->assertSame('application/pdf', $lampiran[0]['mime']);
        $this->assertSame(self::tinyPdf(), $lampiran[0]['isi']);
        $this->assertSame("Kwitansi-{$nomor}.pdf", $lampiran[0]['nama']);
        $this->assertStringContainsString($nomor, (string) $email[0]->getHtmlBody());
        $this->assertStringContainsString('Kwitansi resmi terlampir', (string) $email[0]->getHtmlBody());

        $this->assertSame([], $this->subjekLama($pembeli), 'dua email lama tidak terkirim');
        $this->assertSame(2, $this->jumlahNotifikasiDatabase($pembeli), 'notifikasi dalam aplikasi tetap dan tidak digandakan');
        $this->assertSame(['Bukti Pembayaran', 'Selamat Bergabung'], collect(DB::table('notifications')->where('notifiable_id', $pembeli->id)->pluck('data'))->map(fn ($d) => str_contains((string) $d, 'Bukti pembayaran') ? 'Bukti Pembayaran' : 'Selamat Bergabung')->sort()->values()->all());

        $baris = $this->barisEmail($trx);
        $this->assertSame('terkirim', $baris->status);
        $this->assertSame($nomor, $baris->receipt_number);
        $this->assertNull($baris->last_error);

        // PDF tidak pernah ke antrean atau tabel lain; hanya satu GET PDF.
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertCount(1, $this->fmsGetRequests());
        $this->assertSignedGetFor($this->fmsGetRequests()[0]['request'], 'produksi', $trx->id);

        // Diulang apa pun: tetap satu.
        $this->cron();
        $this->maju(300);
        $this->cron();
        $this->webhookFor($trx->code, '150000.00')->assertOk();
        $this->cron();
        $this->assertCount(1, $this->emailUntuk($pembeli));
        $this->assertCount(1, $this->fmsGetRequests());
    }

    public function test_webhook_midtrans_dua_kali_di_tengah_alur_tetap_satu_email(): void
    {
        $pembeli = $this->makeUser('student');
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());

        $this->pay($trx->code, '150000.00')->assertOk();
        $this->webhookFor($trx->code, '150000.00')->assertOk();
        Artisan::call('fms:send-outbox');
        $this->webhookFor($trx->code, '150000.00')->assertOk();
        Artisan::call('fms:send-receipt-email');
        $this->webhookFor($trx->code, '150000.00')->assertOk();
        $this->cron();

        $this->assertCount(1, $this->emailUntuk($pembeli));
        $this->assertSame([], $this->subjekLama($pembeli));
        $this->assertSame(1, FmsReceiptEmail::count());
        $this->assertSame(2, $this->jumlahNotifikasiDatabase($pembeli));
    }

    public function test_pembeli_lain_tidak_terpengaruh_dua_pembelian_dua_email_dengan_pdf_masing_masing(): void
    {
        $a = $this->makeUser('student');
        $b = $this->makeUser('student');
        $trxA = $this->checkoutCourse($a, $this->fmsCourse());
        $trxB = $this->checkoutCourse($b, $this->fmsCourse());
        $this->pay($trxA->code, '150000.00')->assertOk();
        $this->pay($trxB->code, '150000.00')->assertOk();

        $this->cron();

        $this->assertCount(1, $this->emailUntuk($a));
        $this->assertCount(1, $this->emailUntuk($b));
        $this->assertNotSame($this->fmsNomor($trxA->id), $this->fmsNomor($trxB->id));
        $this->assertStringContainsString((string) $this->fmsNomor($trxA->id), $this->lampiranPdf($this->emailUntuk($a)[0])[0]['nama']);
        $this->assertStringContainsString((string) $this->fmsNomor($trxB->id), $this->lampiranPdf($this->emailUntuk($b)[0])[0]['nama']);
    }

    // ---------------------------------------------------------------------------------------------------- jalur pelunasan lain

    public function test_pelunasan_lewat_halaman_sukses_dan_rekonsiliasi_cron_juga_masuk_jalur_kwitansi(): void
    {
        $lewatSukses = $this->makeUser('student');
        $lewatCron = $this->makeUser('student');
        $trxSukses = $this->checkoutCourse($lewatSukses, $this->fmsCourse());
        $trxCron = $this->checkoutCourse($lewatCron, $this->fmsCourse());

        $this->midtransHas($trxSukses->code, 'settlement', '150000.00');
        $this->assertTrue(app(CheckoutService::class)->handlePaymentSuccess($trxSukses));

        $this->midtransHas($trxCron->code, 'settlement', '150000.00');
        $this->maju(3600);
        Artisan::call('transactions:reconcile', ['--execute' => true, '--yes' => true, '--days' => 3, '--limit' => 100, '--delay-ms' => 0, '--ringkas' => true]);

        $this->assertSame('paid', $trxCron->fresh()->status);
        foreach ([$trxSukses, $trxCron] as $trx) {
            $this->assertSame('menunggu', $this->barisEmail($trx)->status);
        }
        $this->assertSame([], $this->emailUntuk($lewatSukses), 'tidak ada email saat lunas');
        $this->assertSame([], $this->emailUntuk($lewatCron));

        $this->cron();

        foreach ([$lewatSukses, $lewatCron] as $pembeli) {
            $this->assertCount(1, $this->emailUntuk($pembeli));
            $this->assertStringStartsWith('Pendaftaran terkonfirmasi', $this->subjekUntuk($pembeli)[0]);
            $this->assertSame([], $this->subjekLama($pembeli));
        }
    }

    // ---------------------------------------------------------------------------------------------------- FMS mati

    public function test_fms_mati_20_menit_dari_webhook_konfirmasi_tanpa_lampiran_di_menit_ke_15_lalu_kwitansi_susulan_setelah_fms_hidup(): void
    {
        $pembeli = $this->makeUser('student');
        $kursus = $this->fmsCourse(['title' => 'Kelas Uji FMS Mati']);
        $trx = $this->checkoutCourse($pembeli, $kursus);
        $this->fmsMode = 'timeout';

        $this->pay($trx->code, '150000.00')->assertOk();
        $menitKonfirmasi = null;
        $menitSusulan = null;

        for ($menit = 0; $menit <= 90; $menit++) {
            if ($menit === 21) {
                $this->fmsMode = null; // FMS hidup lagi sesudah 20 menit
            }

            $this->cron();
            $email = $this->emailUntuk($pembeli);

            if ($menitKonfirmasi === null && $email !== []) {
                $menitKonfirmasi = $menit;
            }

            if ($menitSusulan === null && count($email) >= 2) {
                $menitSusulan = $menit;
            }

            $this->maju(60);
        }

        $email = $this->emailUntuk($pembeli);
        $this->assertCount(2, $email, 'satu konfirmasi dan satu kwitansi susulan, tidak lebih');
        $this->assertSame(15, $menitKonfirmasi, 'konfirmasi tanpa lampiran tepat di menit ke-15 (eksekusi pertama sesudah created_at + 900 detik)');
        $this->assertGreaterThan(20, $menitSusulan, 'kwitansi susulan menyusul SESUDAH FMS hidup');

        $this->assertSame('Pendaftaran terkonfirmasi – Kelas Uji FMS Mati', $email[0]->getSubject());
        $this->assertSame([], $this->lampiranPdf($email[0]), 'konfirmasi tanpa lampiran');
        $this->assertStringContainsString('Kwitansi resmi akan kami kirim dalam email terpisah.', (string) $email[0]->getHtmlBody());

        $nomor = (string) $this->fmsNomor($trx->id);
        $this->assertNotSame('', $nomor);
        $this->assertSame("Kwitansi {$nomor} – Kelas Uji FMS Mati", $email[1]->getSubject());
        $this->assertSame(self::tinyPdf(), $this->lampiranPdf($email[1])[0]['isi']);

        $this->assertSame([], $this->subjekLama($pembeli), 'dua email lama tidak pernah terkirim');
        $this->assertSame('terkirim', $this->barisEmail($trx)->status);
        $this->assertSame(0, DB::table('jobs')->count());
    }

    // ---------------------------------------------------------------------------------------------------- tidak layak: email lama sampai

    /** @return array<string, array{0: string, 1: string}> */
    public static function kasusTidakLayak(): array
    {
        return [
            'di atas Rp 5.000.000' => ['atas_batas', 'DILEWATI_OUTBOX_OVER_LIMIT'],
            'pelunasan manual' => ['manual', 'DILEWATI_PELUNASAN_MANUAL'],
            'tanpa kode produk' => ['tanpa_kode', 'DILEWATI_OUTBOX_PRODUCT_CODE_MISSING'],
            'Rp 0' => ['rp0', 'DILEWATI_NOMINAL_NOL'],
            'tanda D3 saat lunas' => ['d3', 'DILEWATI_TANDA_D3'],
        ];
    }

    #[DataProvider('kasusTidakLayak')]
    public function test_tidak_layak_dua_email_lama_sampai_ke_transport_sekali_dan_tidak_ada_email_l8(string $kasus, string $kode): void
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
            'rp0' => tap($this->pendingTransaction($pembeli, $this->fmsCourse(), ['amount' => 0, 'discount_amount' => 150000]), fn ($t) => app(CheckoutService::class)->handlePaymentSuccess($t)),
        };

        $this->assertSame('paid', $trx->fresh()->status);
        $subjek = $this->subjekUntuk($pembeli);
        $this->assertCount(1, $this->subjekMemuat($subjek, 'Bukti Pembayaran'), json_encode($subjek));
        $this->assertCount(1, array_filter($subjek, fn (string $s) => str_starts_with($s, 'Selamat Bergabung')), json_encode($subjek));
        $this->assertCount(2, $subjek, 'persis dua email lama, tidak lebih');
        $this->assertSame($kode, $this->barisEmail($trx)->last_error);
        $this->assertSame('dilewati', $this->barisEmail($trx)->status);
        $this->assertSame(2, $this->jumlahNotifikasiDatabase($pembeli), 'notifikasi dalam aplikasi sekali');

        $this->cron();
        $this->maju(1800);
        $this->cron();

        $this->assertCount(2, $this->subjekUntuk($pembeli), 'perintah kirim tidak menambah email apa pun');
        $this->assertSame([], $this->fmsGetRequests());
        $this->assertSame([], $this->subjekMemuat($this->subjekUntuk($pembeli), 'Pendaftaran terkonfirmasi'));
    }

    public function test_baris_pindah_ke_perlu_ditinjau_setelah_lunas_email_lama_terkirim_sekali_dan_baris_dilewati(): void
    {
        $pembeli = $this->makeUser('student');
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk();
        $this->assertSame('menunggu', $this->barisEmail($trx)->status);
        $this->assertSame([], $this->emailUntuk($pembeli));

        // Finance menandai transaksi D3 sesudah lunas, sebelum cron sempat mengirim: baris outbox ditahan perlu_ditinjau.
        $trx->fresh()->markNeedsReview('Nominal tidak cocok, ditandai uji.');
        $this->assertSame('perlu_ditinjau', FmsOutbox::where('transaction_id', $trx->id)->where('target', 'produksi')->value('status'));

        $this->cron();
        $this->cron();
        $this->maju(120);
        $this->cron();

        $this->assertSame('dilewati', $this->barisEmail($trx)->status);
        $this->assertSame('DILEWATI_OUTBOX_PERLU_DITINJAU', $this->barisEmail($trx)->last_error);
        $subjek = $this->subjekUntuk($pembeli);
        $this->assertCount(2, $subjek, json_encode($subjek));
        $this->assertCount(1, $this->subjekMemuat($subjek, 'Bukti Pembayaran'));
        $this->assertCount(1, array_filter($subjek, fn (string $s) => str_starts_with($s, 'Selamat Bergabung')));
        $this->assertSame(2, $this->jumlahNotifikasiDatabase($pembeli), 'notifikasi dalam aplikasi tidak digandakan');
        $this->assertSame([], $this->fmsGetRequests());
    }

    public function test_outbox_ditutup_admin_setelah_lunas_email_lama_terkirim_sekali(): void
    {
        $pembeli = $this->makeUser('student');
        $admin = $this->makeUser('admin');
        $trx = $this->checkoutCourse($pembeli, $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk();
        $trx->fresh()->markNeedsReview('Nominal tidak cocok, ditandai uji.');
        $outboxId = (int) FmsOutbox::where('transaction_id', $trx->id)->where('target', 'produksi')->value('id');

        $hasil = app(FmsOutboxActions::class)->perform('tutup', $outboxId, $admin, 'Sudah dicek finance, uang dikembalikan.');
        $this->assertTrue($hasil->ok, $hasil->message);

        $this->cron();
        $this->cron();

        $this->assertSame('DILEWATI_OUTBOX_DITUTUP', $this->barisEmail($trx)->last_error);
        $this->assertCount(2, $this->subjekUntuk($pembeli));
        $this->assertSame([], $this->subjekMemuat($this->subjekUntuk($pembeli), 'Pendaftaran terkonfirmasi'));
    }

    // ---------------------------------------------------------------------------------------------------- email lama tetap utuh

    public function test_isi_email_lama_pengganti_sama_dengan_email_lama_biasa(): void
    {
        // Pembeli A lewat jalur lama (sakelar mati), pembeli B dikuras ke jalur lama sesudah lunas: kedua email sama subjek dan isinya.
        config(['services.fms_receipt_email.enabled' => false]);
        $a = $this->makeUser('student');
        $kursus = $this->fmsCourse(['title' => 'Kelas Pembanding']);
        $this->pay($this->checkoutCourse($a, $kursus)->code, '150000.00')->assertOk();

        config(['services.fms_receipt_email.enabled' => true]);
        $b = $this->makeUser('student');
        $this->pay($this->checkoutCourse($b, $kursus)->code, '150000.00')->assertOk();
        $this->assertSame([], $this->emailUntuk($b));
        config(['services.fms_receipt_email.enabled' => false]);
        $this->jalankan();

        $this->assertSame($this->subjekDiurut($a), $this->subjekDiurut($b), 'subjek email lama sama persis');
        $this->assertCount(2, $this->emailUntuk($b));
    }

    /** @return list<string> subjek yang diurutkan, kode transaksi (unik per pembeli) diseragamkan */
    private function subjekDiurut(User $pembeli): array
    {
        $subjek = array_map(fn (Email $email) => (string) preg_replace('/TRX-[A-Za-z0-9-]+/', 'TRX-X', (string) $email->getSubject()), $this->emailUntuk($pembeli));
        sort($subjek);

        return $subjek;
    }
}
