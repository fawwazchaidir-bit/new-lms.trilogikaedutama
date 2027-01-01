<?php

namespace Tests\Feature\Fms;

use App\Models\Enrollment;
use App\Models\Transaction;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\PaymentInvoiceNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-8 email: dua notifikasi lama (NewEnrollmentNotification, PaymentInvoiceNotification) dapat dibatasi kanalnya lewat hanyaKanal().
 * Dipakai email lama pengganti (kanal email saja) dan, oleh jalur lunas, untuk melewati kanal email pada transaksi yang layak. Bawaan
 * TETAP dua kanal: semua pemakai lama tidak berubah.
 */
class FmsReceiptEmailKanalNotifikasiTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private function notifikasi(string $kelas): object
    {
        $pembeli = $this->makeUser('student');
        $kursus = $this->makeCourse();
        $enrollment = $this->enroll($pembeli, $kursus);

        if ($kelas === NewEnrollmentNotification::class) {
            return new NewEnrollmentNotification($enrollment);
        }

        $transaksi = Transaction::create([
            'user_id' => $pembeli->id, 'course_id' => $kursus->id, 'code' => Transaction::generateCode('TRX'), 'original_amount' => 150000, 'amount' => 150000,
            'discount_amount' => 0, 'status' => 'paid',
        ]);

        return new PaymentInvoiceNotification($transaksi);
    }

    public static function kelasNotifikasi(): array
    {
        return [
            'Selamat Bergabung' => [NewEnrollmentNotification::class],
            'Bukti Pembayaran' => [PaymentInvoiceNotification::class],
        ];
    }

    #[DataProvider('kelasNotifikasi')]
    public function test_bawaan_tetap_dua_kanal_persis_seperti_sebelumnya(string $kelas): void
    {
        $notifikasi = $this->notifikasi($kelas);

        $this->assertSame(['mail', 'database'], $notifikasi->via($this->makeUser('student')));
        $this->assertSame(['mail', 'database'], $notifikasi->kanal);
    }

    #[DataProvider('kelasNotifikasi')]
    public function test_hanya_kanal_membatasi_dan_mengembalikan_instans_yang_sama(string $kelas): void
    {
        $notifikasi = $this->notifikasi($kelas);
        $penerima = $this->makeUser('student');

        $this->assertSame($notifikasi, $notifikasi->hanyaKanal(['database']), 'fluent');
        $this->assertSame(['database'], $notifikasi->via($penerima));

        $notifikasi->hanyaKanal(['mail']);
        $this->assertSame(['mail'], $notifikasi->via($penerima));

        $notifikasi->hanyaKanal([1 => 'mail', 5 => 'database']);
        $this->assertSame(['mail', 'database'], $notifikasi->via($penerima), 'daftar dirapikan ke indeks berurutan');
    }

    #[DataProvider('kelasNotifikasi')]
    public function test_kanal_tercatat_saat_dikirim_dan_selamat_dari_serialisasi_antrean(string $kelas): void
    {
        Notification::fake();
        $penerima = $this->makeUser('student');

        $penerima->notify($this->notifikasi($kelas)->hanyaKanal(['database']));
        $penerima->notify($this->notifikasi($kelas));
        $penerima->notify($this->notifikasi($kelas)->hanyaKanal(['mail']));

        $kanal = [];
        foreach (Notification::sent($penerima, $kelas) as $n) {
            $kanal[] = $n->kanal;
        }
        $this->assertSame([['database'], ['mail', 'database'], ['mail']], $kanal);

        Notification::assertSentTo($penerima, $kelas, fn ($n, array $channels) => $channels === ['database'] && $n->kanal === ['database']);
        Notification::assertSentTo($penerima, $kelas, fn ($n, array $channels) => $channels === ['mail', 'database']);
        Notification::assertSentTo($penerima, $kelas, fn ($n, array $channels) => $channels === ['mail']);

        // Antrean database menserialkan objek notifikasi: kanal harus ikut.
        $pulih = unserialize(serialize($this->notifikasi($kelas)->hanyaKanal(['mail'])));
        $this->assertSame(['mail'], $pulih->kanal);
    }

    #[DataProvider('kelasNotifikasi')]
    public function test_antrean_mendapat_satu_job_per_kanal_dan_database_saja_menghemat_satu_job(string $kelas): void
    {
        Queue::fake();
        $penerima = $this->makeUser('student');

        $penerima->notify($this->notifikasi($kelas));
        Queue::assertPushed(SendQueuedNotifications::class, 2);

        Queue::fake();
        $penerima->notify($this->notifikasi($kelas)->hanyaKanal(['database']));
        Queue::assertPushed(SendQueuedNotifications::class, 1);
        Queue::assertPushed(SendQueuedNotifications::class, fn ($job) => $job->channels === ['database']);

        Queue::fake();
        $penerima->notify($this->notifikasi($kelas)->hanyaKanal(['mail']));
        Queue::assertPushed(SendQueuedNotifications::class, 1);
        Queue::assertPushed(SendQueuedNotifications::class, fn ($job) => $job->channels === ['mail']);
    }

    public function test_isi_email_dan_notifikasi_dalam_aplikasi_tidak_berubah_oleh_pembatasan_kanal(): void
    {
        $penerima = $this->makeUser('student');
        $bukti = $this->notifikasi(PaymentInvoiceNotification::class);
        $bukti2 = $this->notifikasi(PaymentInvoiceNotification::class)->hanyaKanal(['database']);

        $this->assertSame($bukti->toArray($penerima)['type'], $bukti2->toArray($penerima)['type']);
        $this->assertSame('payment_invoice', $bukti2->toArray($penerima)['type']);
        $this->assertSame('Pembayaran Berhasil', $bukti2->toArray($penerima)['title']);

        $selamat = $this->notifikasi(NewEnrollmentNotification::class)->hanyaKanal(['database']);
        $this->assertSame('enrollment', $selamat->toArray($penerima)['type']);
        $this->assertSame('Pendaftaran Berhasil', $selamat->toArray($penerima)['title']);
    }

    public function test_enrollment_dibuat_dengan_status_aktif_untuk_uji_ini(): void
    {
        $this->assertSame('active', $this->notifikasi(NewEnrollmentNotification::class)->enrollment->status);
        $this->assertInstanceOf(Enrollment::class, $this->notifikasi(NewEnrollmentNotification::class)->enrollment);
    }
}
