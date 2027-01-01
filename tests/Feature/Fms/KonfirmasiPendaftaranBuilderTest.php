<?php

namespace Tests\Feature\Fms;

use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Notifications\NewEnrollmentNotification;
use App\Services\Fms\FmsReceiptEmailCodes;
use App\Services\Fms\FmsReceiptEmailDataException;
use App\Services\Fms\KonfirmasiPendaftaran;
use App\Services\Fms\KonfirmasiPendaftaranBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\TestCase;

/**
 * L-8 email (L8-3): pembangun data email dari transaksi, baris outbox, dan enrollment pembeli pada saat kirim. Hanya membaca.
 */
class KonfirmasiPendaftaranBuilderTest extends TestCase
{
    use MembuatBarisEmailKwitansi;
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

    private function bangun(Transaction $trx, ?string $nomor = 'KW-LMS-2027-000001'): KonfirmasiPendaftaran
    {
        $trx = Transaction::with(['user', 'course', 'bundle.courses'])->findOrFail($trx->id);

        return app(KonfirmasiPendaftaranBuilder::class)->dariTransaksi($trx, FmsOutbox::where('transaction_id', $trx->id)->where('target', 'produksi')->firstOrFail(), $nomor);
    }

    public function test_kursus_tunggal_semua_bidang_dari_sumber_yang_benar(): void
    {
        $pembeli = $this->makeUser('student');
        $pembeli->forceFill(['name' => 'Rina  Kusuma', 'email' => 'rina@contoh.test'])->save();
        [$trx] = $this->lunasDenganBaris(course: ['title' => 'Kelas Teknik Fasilitasi', 'slug' => 'kelas-teknik-fasilitasi'], pembeli: $pembeli);

        $dto = $this->bangun($trx);

        $this->assertSame('Rina Kusuma', $dto->nama, 'spasi ganda dilipat oleh DTO');
        $this->assertSame('rina@contoh.test', $dto->email);
        $this->assertSame('Kelas Teknik Fasilitasi', $dto->judul);
        $this->assertFalse($dto->bundel);
        $this->assertCount(1, $dto->kelas);
        $this->assertSame(route('classroom.show', 'kelas-teknik-fasilitasi'), $dto->kelas[0]['url']);
        $this->assertSame($dto->kelas[0]['url'], $dto->mulaiUrl);
        $this->assertSame('KW-LMS-2027-000001', $dto->nomorKwitansi);
        $this->assertSame('Transfer Bank', $dto->metode, 'PaymentInvoiceNotification::labelFor(payment_type)');
        $this->assertSame(150000, $dto->nominal);
        $this->assertFalse($dto->akunBaru);
        $this->assertSame('2027-01-13 03:00:00', $dto->dibayarPada->copy()->utc()->toDateTimeString());
        $this->assertSame('13 Januari 2027, 10:00 WIB', $dto->dibayarTeks());
    }

    public function test_masa_akses_per_kelas_memakai_access_line_apa_adanya(): void
    {
        [$trx] = $this->lunasDenganBaris();
        $enrollment = Enrollment::where('user_id', $trx->user_id)->firstOrFail();
        $kursus = $enrollment->course;
        $this->assertNotNull($enrollment->expires_at, 'prasyarat: kursus 365 hari memberi masa akses berbatas');

        $dto = $this->bangun($trx);

        $this->assertSame(NewEnrollmentNotification::accessLine($enrollment->expires_at, $kursus->renewableInLms()), $dto->kelas[0]['masaAkses']);
        $this->assertStringContainsString('Perpanjangan tersedia di LMS', $dto->kelas[0]['masaAkses']);

        // Tanpa batas: kalimat tanpa batas waktu.
        DB::table('enrollments')->where('id', $enrollment->id)->update(['expires_at' => null]);
        $this->assertSame('Akses ke semua materi kursus tanpa batas waktu.', $this->bangun($trx)->kelas[0]['masaAkses']);

        // Kursus yang tidak dapat diperpanjang di LMS: kalimat "Hubungi admin".
        DB::table('courses')->where('id', $kursus->id)->update(['status' => 'draft']);
        DB::table('enrollments')->where('id', $enrollment->id)->update(['expires_at' => '2028-01-12 16:59:00']);
        $this->assertSame('Akses ke semua materi kursus sampai 12 Januari 2028. Hubungi admin untuk perpanjangan.', $this->bangun($trx)->kelas[0]['masaAkses']);
    }

    public function test_nominal_dari_baris_outbox_bukan_dari_transaksi(): void
    {
        [$trx] = $this->lunasDenganBaris();
        FmsOutbox::where('transaction_id', $trx->id)->update(['gross_amount' => 123456]);
        DB::table('transactions')->where('id', $trx->id)->update(['amount' => 99999.50]);

        $this->assertSame(123456, $this->bangun($trx)->nominal, 'rupiah bulat yang ditagih Midtrans, sama dengan PDF');
    }

    public function test_nomor_kwitansi_null_untuk_email_tanpa_lampiran(): void
    {
        [$trx] = $this->lunasDenganBaris();

        $this->assertNull($this->bangun($trx, null)->nomorKwitansi);
        $this->assertNull($this->bangun($trx, '   ')->nomorKwitansi, 'nomor kosong dibersihkan DTO menjadi null');
    }

    public function test_paket_judul_paket_dan_kelas_menurut_urutan_relasi(): void
    {
        $pembeli = $this->makeUser('student');
        $kursus = [$this->fmsCourse(['title' => 'Satu', 'slug' => 'satu']), $this->fmsCourse(['title' => 'Dua', 'slug' => 'dua']), $this->fmsCourse(['title' => 'Tiga', 'slug' => 'tiga'])];
        $paket = $this->fmsBundle($kursus, 450000, 'paket-pembangun');
        $trx = $this->checkoutBundle($pembeli, $paket);
        $this->pay($trx->code, '450000.00')->assertOk();

        $dto = $this->bangun($trx);

        $this->assertTrue($dto->bundel);
        $this->assertSame('Paket Uji', $dto->judul, 'judul paket, bukan judul kursus');
        $this->assertSame(['Satu', 'Dua', 'Tiga'], array_column($dto->kelas, 'judul'));
        $this->assertSame(route('classroom.show', 'satu'), $dto->mulaiUrl, 'kelas pertama paket');
        $this->assertSame(450000, $dto->nominal);
    }

    public function test_kursus_tanpa_enrollment_atau_dibatalkan_dilewati_dan_semuanya_hilang_menjadi_kelas_hilang(): void
    {
        $pembeli = $this->makeUser('student');
        $kursus = [$this->fmsCourse(['title' => 'Aktif', 'slug' => 'aktif']), $this->fmsCourse(['title' => 'Dibatalkan', 'slug' => 'dibatalkan']), $this->fmsCourse(['title' => 'Hilang', 'slug' => 'hilang'])];
        $paket = $this->fmsBundle($kursus, 450000, 'paket-sebagian');
        $trx = $this->checkoutBundle($pembeli, $paket);
        $this->pay($trx->code, '450000.00')->assertOk();
        DB::table('enrollments')->where('user_id', $pembeli->id)->where('course_id', $kursus[1]->id)->update(['status' => 'cancelled']);
        DB::table('enrollments')->where('user_id', $pembeli->id)->where('course_id', $kursus[2]->id)->delete();

        $this->assertSame(['Aktif'], array_column($this->bangun($trx)->kelas, 'judul'), 'tidak ada baris "Anda resmi terdaftar" untuk kelas tanpa akses');

        DB::table('enrollments')->where('user_id', $pembeli->id)->delete();

        try {
            $this->bangun($trx);
            $this->fail('seharusnya KELAS_HILANG');
        } catch (FmsReceiptEmailDataException $e) {
            $this->assertSame(FmsReceiptEmailCodes::COURSE_MISSING, $e->errorCode);
            $this->assertSame('KELAS_HILANG', $e->getMessage(), 'pesan = kode saja, tanpa nama atau judul');
        }
    }

    public function test_enrollment_selesai_tetap_memberi_kelas(): void
    {
        [$trx] = $this->lunasDenganBaris();
        DB::table('enrollments')->where('user_id', $trx->user_id)->update(['status' => 'completed']);

        $this->assertCount(1, $this->bangun($trx)->kelas);
    }

    public function test_pengguna_hilang_dan_email_tidak_sah_menjadi_pengecualian_data_dengan_kode(): void
    {
        [$trx] = $this->lunasDenganBaris();
        $dimuat = Transaction::with(['user', 'course', 'bundle.courses'])->findOrFail($trx->id);
        $sale = FmsOutbox::where('transaction_id', $trx->id)->where('target', 'produksi')->firstOrFail();
        $builder = app(KonfirmasiPendaftaranBuilder::class);

        $dimuat->setRelation('user', null);
        $this->assertSame('PENGGUNA_HILANG', $this->kodePengecualian(fn () => $builder->dariTransaksi($dimuat, $sale, 'X-1')));

        DB::table('users')->where('id', $trx->user_id)->update(['email' => 'bukan-email']);
        $segar = Transaction::with(['user', 'course', 'bundle.courses'])->findOrFail($trx->id);
        $this->assertSame('EMAIL_TIDAK_SAH', $this->kodePengecualian(fn () => $builder->dariTransaksi($segar, $sale, 'X-1')));
    }

    private function kodePengecualian(\Closure $aksi): string
    {
        try {
            $aksi();
        } catch (FmsReceiptEmailDataException $e) {
            return $e->errorCode;
        }

        return 'TIDAK_MELEMPAR';
    }

    // ---------------------------------------------------------------------------------------------------- akun baru

    public function test_akun_baru_hanya_untuk_checkout_tamu_pada_pembelian_lunas_pertama(): void
    {
        $biasa = $this->makeUser('student');
        $tamu = $this->makeUser('student');
        DB::table('users')->where('id', $tamu->id)->update(['created_via' => 'guest_checkout']);

        [$trxBiasa] = $this->lunasDenganBaris(pembeli: $biasa);
        [$trxTamu1] = $this->lunasDenganBaris(pembeli: $tamu);
        [$trxTamu2] = $this->lunasDenganBaris(pembeli: $tamu);

        $this->assertFalse($this->bangun($trxBiasa)->akunBaru, 'akun biasa');
        $this->assertTrue($this->bangun($trxTamu1)->akunBaru, 'tamu, pembelian lunas pertama');
        $this->assertFalse($this->bangun($trxTamu2)->akunBaru, 'tamu yang membeli lagi bukan akun baru');
    }

    public function test_pembelian_lama_yang_belum_lunas_tidak_menggagalkan_akun_baru(): void
    {
        $tamu = $this->makeUser('student');
        DB::table('users')->where('id', $tamu->id)->update(['created_via' => 'guest_checkout']);
        $this->checkoutCourse($tamu, $this->fmsCourse());
        [$trx] = $this->lunasDenganBaris(pembeli: $tamu);

        $this->assertTrue($this->bangun($trx)->akunBaru, 'transaksi tertunda sebelumnya bukan pembelian lunas');
    }

    // ---------------------------------------------------------------------------------------------------- hanya membaca

    public function test_pembangun_hanya_membaca_tidak_menulis_apa_pun(): void
    {
        [$trx] = $this->lunasDenganBaris();
        $tabel = ['users', 'courses', 'enrollments', 'transactions', 'fms_outbox', 'fms_receipt_emails'];
        $salinan = fn () => array_map(fn (string $t) => DB::table($t)->orderBy('id')->get()->map(fn ($b) => (array) $b)->all(), $tabel);
        $sebelum = $salinan();

        $this->bangun($trx);
        $this->bangun($trx, null);

        $this->assertSame($sebelum, $salinan());
        $this->assertTrue(Schema::hasTable('fms_receipt_emails'));
    }

    public function test_pembangun_tidak_menyentuh_atau_memuat_payload_outbox_pembeli(): void
    {
        $sumber = (string) file_get_contents(base_path('app/Services/Fms/KonfirmasiPendaftaranBuilder.php'));

        $this->assertStringNotContainsString('payload_json', $sumber);
        $this->assertStringNotContainsString('->update(', $sumber);
        $this->assertStringNotContainsString('->save(', $sumber);
        $this->assertStringNotContainsString('->delete(', $sumber);
    }
}
