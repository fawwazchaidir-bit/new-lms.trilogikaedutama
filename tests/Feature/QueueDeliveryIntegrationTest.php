<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\AdminPaymentReceivedNotification;
use App\Notifications\PaymentInvoiceNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket D (D1): pembuktian dengan WORKER NYATA (QUEUE_CONNECTION=database + queue:work), bukan Notification::fake().
 *
 * Mengapa bukan Mail::fake(): notifikasi bertipe MailMessage mengirim lewat `Mailer::send(array $view, ...)`, dan
 * MailFake hanya mencatat Mailable (view bertipe array diabaikan diam-diam). Maka email yang benar-benar keluar dibaca
 * dari transport `array` (mailer uji bawaan phpunit.xml), yang menyimpan pesan Symfony utuh.
 */
class QueueDeliveryIntegrationTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const SERVER_KEY = 'SB-Mid-server-test';

    private array $gatewayBody = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.midtrans.server_key' => self::SERVER_KEY,
            'services.midtrans.is_production' => false,
            'queue.default' => 'database',
            'mail.default' => 'array',
        ]);
        Http::fake(fn () => Http::response($this->gatewayBody, 200));
    }

    /** @return array{0: User, 1: Transaction} pembeli dan transaksi pending 150.000 */
    private function pendingTransaction(): array
    {
        $buyer = $this->makeUser('student');
        $trx = Transaction::create([
            'user_id' => $buyer->id,
            'course_id' => $this->makeCourse()->id,
            'code' => Transaction::generateCode('TRX'),
            'original_amount' => 150000, 'amount' => 150000, 'discount_amount' => 0,
            'status' => 'pending', 'snap_token' => 'tok-test',
        ]);

        return [$buyer, $trx];
    }

    private function settle(Transaction $trx): void
    {
        $gross = number_format((float) $trx->amount, 2, '.', '');
        $this->gatewayBody = [
            'status_code' => '200', 'transaction_id' => 'mid-'.$trx->id, 'order_id' => $trx->code, 'gross_amount' => $gross,
            'payment_type' => 'bank_transfer', 'transaction_status' => 'settlement', 'fraud_status' => 'accept',
        ];

        $this->postJson(route('midtrans.callback'), [
            'order_id' => $trx->code, 'status_code' => '200', 'gross_amount' => $gross,
            'transaction_status' => 'settlement', 'payment_type' => 'bank_transfer',
            'signature_key' => hash('sha512', $trx->code.'200'.$gross.self::SERVER_KEY),
        ])->assertOk()->assertJsonPath('result', 'paid');
    }

    /** @return list<\Symfony\Component\Mime\Email> */
    private function sentEmails(): array
    {
        $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();

        return array_map(fn (SentMessage $m) => $m->getOriginalMessage(), $transport->messages()->all());
    }

    private function work(int $tries = 1): void
    {
        // --memory: bawaan queue:work 128 MB diperiksa terhadap memori PROSES PHPUnit (bukan hanya worker). Pada suite
        // penuh berurutan acak proses sudah melewati itu, worker keluar tanpa memproses satu job pun, dan tes gagal
        // secara acak ("Worker menguras antrean: 4 vs 0"). Batas dinaikkan agar tes tidak bergantung pada urutan.
        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--tries' => $tries, '--sleep' => 0, '--memory' => 1024]);
    }

    /** @return list<array{level: string, message: string, context: array}> */
    private function captureLogs(): \ArrayObject
    {
        $logs = new \ArrayObject();
        Log::listen(function (MessageLogged $e) use ($logs) {
            $logs[] = ['level' => $e->level, 'message' => $e->message, 'context' => $e->context];
        });

        return $logs;
    }

    public function test_paid_transaction_queues_the_invoice_and_the_real_worker_delivers_the_email(): void
    {
        [$buyer, $trx] = $this->pendingTransaction();

        $this->settle($trx);

        // Sebelum worker: pekerjaan menunggu di tabel jobs dan belum ada email keluar.
        $classes = DB::table('jobs')->pluck('payload')->map(fn ($p) => json_decode($p, true)['displayName'])->unique()->values()->all();
        $this->assertContains(PaymentInvoiceNotification::class, $classes);
        $this->assertCount(0, $this->sentEmails(), 'Email tidak boleh terkirim sebelum worker jalan.');
        $this->assertSame('paid', $trx->fresh()->status);

        $this->work();

        $this->assertSame(0, DB::table('jobs')->count(), 'Worker menguras antrean.');
        $this->assertSame(0, DB::table('failed_jobs')->count());

        $invoice = collect($this->sentEmails())->first(fn ($m) => str_contains((string) $m->getSubject(), $trx->code));
        $this->assertNotNull($invoice, 'Email invoice untuk transaksi lunas harus terkirim oleh worker.');
        $this->assertStringContainsString('Bukti Pembayaran', $invoice->getSubject()); // E7: istilah "Invoice" diganti "Bukti Pembayaran"
        $this->assertSame($buyer->email, $invoice->getTo()[0]->getAddress());
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $buyer->id, 'type' => PaymentInvoiceNotification::class]);
        $this->assertTrue(Enrollment::where('user_id', $buyer->id)->exists(), 'Akses kursus diberikan.');
    }

    public function test_final_delivery_failure_is_logged_with_transaction_code_without_email_and_keeps_the_transaction_paid(): void
    {
        // Transport yang selalu gagal dan pesan galatnya memuat alamat penerima (seperti penolakan SMTP sungguhan).
        Mail::extend('selalu-gagal', fn () => new class extends AbstractTransport {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('Expected response code "250" but got code "550", with message "550 5.1.1 <'.$message->getEnvelope()->getRecipients()[0]->getAddress().'> Recipient address rejected".');
            }

            public function __toString(): string
            {
                return 'selalu-gagal';
            }
        });
        config(['mail.mailers.selalu-gagal' => ['transport' => 'selalu-gagal'], 'mail.default' => 'selalu-gagal']);

        [$buyer, $trx] = $this->pendingTransaction();
        $this->settle($trx);
        $logs = $this->captureLogs();

        $this->work(tries: 2);

        $this->assertSame('paid', $trx->fresh()->status, 'Gagal kirim invoice tidak boleh mengubah status transaksi.');
        $this->assertTrue(Enrollment::where('user_id', $buyer->id)->exists());
        $this->assertGreaterThanOrEqual(1, DB::table('failed_jobs')->count(), 'Job email yang gagal tersimpan di failed_jobs.');

        $mine = collect($logs)->filter(fn ($l) => ($l['context']['transaction_code'] ?? null) === $trx->code)->values();
        $this->assertCount(1, $mine, 'Satu catatan log per job yang gagal PERMANEN (bukan tiap percobaan).');
        $this->assertSame('error', $mine[0]['level']);
        $dump = json_encode($mine[0]);
        $this->assertStringNotContainsString($buyer->email, $dump, 'Log tidak boleh memuat alamat email.');
        $this->assertStringNotContainsString($buyer->name, $dump);
        $this->assertStringContainsString('PaymentInvoiceNotification', $dump);
    }

    public function test_queue_dispatch_failure_after_payment_is_logged_once_per_site_with_transaction_code_and_without_pii(): void
    {
        // Tabel antrean tidak bisa ditulis: notify() melempar galat. Pembayaran yang sudah lunas tidak boleh ikut gagal.
        config(['queue.connections.database.table' => 'tabel_antrean_hilang']);
        $admin = $this->makeUser('admin'); // tanpa admin, situs "pembayaran masuk" tidak pernah dijalankan
        [$buyer, $trx] = $this->pendingTransaction();
        $logs = $this->captureLogs();

        $this->settle($trx);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertTrue(Enrollment::where('user_id', $buyer->id)->exists());

        // Empat situs di CheckoutService (butir 5 D1): masing-masing TEPAT satu baris, memuat kode transaksi, tanpa email/nama.
        foreach ([
            'Failed to send enrollment notification',
            'Failed to send instructor enrollment notification',
            'Failed to send invoice notification',
            'Failed to send admin payment notification',
        ] as $message) {
            $rows = collect($logs)->where('message', $message)->values();
            $this->assertCount(1, $rows, "Situs log '{$message}' harus tercatat tepat satu kali.");
            $this->assertSame('error', $rows[0]['level'], $message);
            $this->assertSame($trx->code, $rows[0]['context']['transaction_code'] ?? null, "{$message}: wajib memuat kode transaksi.");
            $dump = json_encode($rows[0]);
            foreach ([$buyer->email, $buyer->name, $admin->email] as $secret) {
                $this->assertStringNotContainsString($secret, $dump, "{$message}: log tidak boleh memuat data pribadi.");
            }
        }
    }

    public function test_every_transactional_notification_logs_its_final_failure_with_the_transaction_code(): void
    {
        [$buyer, $trx] = $this->pendingTransaction();
        $logs = $this->captureLogs();

        foreach ([PaymentInvoiceNotification::class, AdminPaymentReceivedNotification::class] as $class) {
            $notification = new $class($trx);
            $this->assertTrue(method_exists($notification, 'failed'), "{$class} harus mencatat kegagalan permanennya.");
            $notification->failed(new TransportException('550 <'.$buyer->email.'> rejected'));
        }

        $rows = collect($logs)->where('message', 'Notifikasi transaksi gagal terkirim')->values();
        $this->assertCount(2, $rows);
        $this->assertEqualsCanonicalizing(['PaymentInvoiceNotification', 'AdminPaymentReceivedNotification'], $rows->pluck('context.notification')->all());
        foreach ($rows as $row) {
            $this->assertSame($trx->code, $row['context']['transaction_code']);
            $this->assertStringNotContainsString($buyer->email, json_encode($row), 'Pesan galat SMTP memuat alamat penerima: tidak boleh ikut dicatat.');
        }
    }
}
