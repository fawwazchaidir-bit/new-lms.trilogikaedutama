<?php

namespace Tests\Feature\Fms;

use App\Mail\KwitansiSusulanMail;
use App\Mail\PendaftaranTerkonfirmasiMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Attachment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionProperty;
use Tests\Feature\Fms\Concerns\MembuatDataEmailL8;
use Tests\TestCase;

/**
 * L-8 email: kontrak dua Mailable (PendaftaranTerkonfirmasiMail, KwitansiSusulanMail).
 *
 * Aturan keras yang dikunci di sini: lampiran PDF dari MEMORI (Attachment::fromData) dengan nama berkas aman dari nomor kwitansi (tidak pernah
 * nama pembeli, tidak pernah nama dari FMS); bukan ShouldQueue dan antrean DITOLAK (queue, later, serialize) supaya PDF tidak pernah masuk tabel
 * jobs; tabel jobs dan failed_jobs tetap kosong; PDF tidak tertulis ke storage maupun direktori temp; properti Mailable tidak publik (publik
 * otomatis ikut ke data view); templat murni tampilan (nol kueri).
 */
class EmailL8MailableTest extends TestCase
{
    use MembuatDataEmailL8;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pasangLingkunganEmail();
    }

    protected function tearDown(): void
    {
        $this->lepasLingkunganEmail();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ lampiran

    public function test_konfirmasi_membawa_tepat_satu_lampiran_pdf_dengan_byte_persis(): void
    {
        $pdf = self::pdfContoh(1200, 'isi-uji');
        $pesan = $this->kirimKeArray(new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), $pdf));

        $this->assertCount(1, $pesan->getAttachments());
        $lampiran = $pesan->getAttachments()[0];
        $this->assertSame('Kwitansi-KW-LMS-2027-000123.pdf', $lampiran->getFilename());
        $this->assertSame('application/pdf', $lampiran->getMediaType().'/'.$lampiran->getMediaSubtype());
        $this->assertSame($pdf, $lampiran->getBody());
    }

    public function test_kwitansi_susulan_membawa_tepat_satu_lampiran_pdf_dengan_byte_persis(): void
    {
        $pdf = self::pdfContoh(3000, 'isi-susulan');
        $pesan = $this->kirimKeArray(new KwitansiSusulanMail(self::kelasTunggal(), $pdf));

        $this->assertCount(1, $pesan->getAttachments());
        $this->assertSame('Kwitansi-KW-LMS-2027-000123.pdf', $pesan->getAttachments()[0]->getFilename());
        $this->assertSame('application/pdf', $pesan->getAttachments()[0]->getMediaType().'/'.$pesan->getAttachments()[0]->getMediaSubtype());
        $this->assertSame($pdf, $pesan->getAttachments()[0]->getBody());
    }

    public function test_tanpa_pdf_tidak_ada_lampiran_sama_sekali(): void
    {
        $pesan = $this->kirimKeArray(new PendaftaranTerkonfirmasiMail(self::tanpaNomor(), null), 'bagas.pratama@contoh.test');

        $this->assertCount(0, $pesan->getAttachments());
        $this->assertSame([], (new PendaftaranTerkonfirmasiMail(self::tanpaNomor(), null))->attachments());
    }

    public function test_pesan_multipart_berisi_bagian_teks_dan_html(): void
    {
        foreach (['konfirmasi-lampiran', 'konfirmasi-tanpa-lampiran', 'kwitansi-susulan'] as $bentuk) {
            $pesan = $this->kirimKeArray($this->suratContoh($bentuk));

            $this->assertNotNull($pesan->getTextBody(), $bentuk);
            $this->assertNotNull($pesan->getHtmlBody(), $bentuk);
            $this->assertStringContainsString('<html lang="id"', (string) $pesan->getHtmlBody());
            $this->assertStringNotContainsString('<html', (string) $pesan->getTextBody());
        }
    }

    /** @return array<string, array{string, string}> */
    public static function nomorDanNamaBerkas(): array
    {
        return [
            'biasa' => ['KW-LMS-2027-000123', 'Kwitansi-KW-LMS-2027-000123.pdf'],
            'seri kontrak FMS v2' => ['LMS-2027-000123', 'Kwitansi-LMS-2027-000123.pdf'],
            'garis miring' => ['INV/2027/00123', 'Kwitansi-INV-2027-00123.pdf'],
            'penyusupan jalur' => ['../../etc/passwd; KW 1/2', 'Kwitansi-etc-passwd-KW-1-2.pdf'],
            'spasi dan titik koma' => ['KW 2027; 001', 'Kwitansi-KW-2027-001.pdf'],
            'en dash dan huruf non-ASCII' => ['KW–2027–é001', 'Kwitansi-KW-2027-001.pdf'],
            'titik dan strip di ujung' => ['..--KW-1--..', 'Kwitansi-KW-1.pdf'],
            'tanda kutip dan kurung' => ['KW"1"(2)', 'Kwitansi-KW-1-2.pdf'],
            'hanya karakter tidak aman' => ['///', 'Kwitansi.pdf'],
            'sangat panjang dipotong 80 karakter' => [str_repeat('A', 200), 'Kwitansi-'.str_repeat('A', 80).'.pdf'],
        ];
    }

    #[DataProvider('nomorDanNamaBerkas')]
    public function test_nama_berkas_lampiran_disanitasi_dari_nomor_kwitansi(string $nomor, string $diharapkan): void
    {
        $pesan = $this->kirimKeArray(new KwitansiSusulanMail(self::kelasTunggal(['nomor' => $nomor]), self::pdfContoh(100)));
        $nama = $pesan->getAttachments()[0]->getFilename();

        $this->assertSame($diharapkan, $nama);
        $this->assertMatchesRegularExpression('/^Kwitansi(-[A-Za-z0-9._-]+)?\.pdf$/', $nama);
        $this->assertStringNotContainsString('..', $nama);
        $this->assertStringNotContainsString('/', $nama);
    }

    public function test_nama_berkas_tidak_pernah_memuat_nama_pembeli_atau_email(): void
    {
        $dto = self::kelasTunggal(['nama' => 'Rina Kusumawardani', 'email' => 'rina@contoh.test']);
        $pesan = $this->kirimKeArray(new PendaftaranTerkonfirmasiMail($dto, self::pdfContoh(100)));

        $this->assertStringNotContainsStringIgnoringCase('rina', $pesan->getAttachments()[0]->getFilename());
        $this->assertStringNotContainsString('contoh', $pesan->getAttachments()[0]->getFilename());
    }

    public function test_dengan_mail_fake_lampiran_dikenali_lewat_has_attachment(): void
    {
        Mail::fake();
        $pdf = self::pdfContoh(500);

        Mail::to('rina.kusumawardani@contoh.test')->send(new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), $pdf));
        Mail::to('rina.kusumawardani@contoh.test')->send(new PendaftaranTerkonfirmasiMail(self::tanpaNomor(), null));

        Mail::assertSent(PendaftaranTerkonfirmasiMail::class, 2);
        Mail::assertSent(PendaftaranTerkonfirmasiMail::class, fn (PendaftaranTerkonfirmasiMail $m): bool => $m->hasAttachment(
            Attachment::fromData(fn () => $pdf, 'Kwitansi-KW-LMS-2027-000123.pdf')->withMime('application/pdf')
        ));
        Mail::assertNothingQueued();
    }

    // ------------------------------------------------------------------ tanpa antrean

    #[DataProvider('duaMailable')]
    public function test_bukan_should_queue(string $kelas): void
    {
        $this->assertNotInstanceOf(ShouldQueue::class, $this->buat($kelas));
        $this->assertFalse((new ReflectionClass($kelas))->implementsInterface(ShouldQueue::class));
    }

    #[DataProvider('duaMailable')]
    public function test_queue_dan_later_melempar_dan_tidak_ada_job_dibuat(string $kelas): void
    {
        Queue::fake();

        $this->assertThrowsLogic(fn () => Mail::mailer('array')->to('rina@contoh.test')->queue($this->buat($kelas)));
        $this->assertThrowsLogic(fn () => Mail::mailer('array')->to('rina@contoh.test')->later(60, $this->buat($kelas)));
        $this->assertThrowsLogic(fn () => $this->buat($kelas)->queue(app('queue')));
        $this->assertThrowsLogic(fn () => $this->buat($kelas)->later(60, app('queue')));

        Queue::assertNothingPushed();
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    #[DataProvider('duaMailable')]
    public function test_serialize_melempar_supaya_pdf_tidak_dapat_masuk_payload_job(string $kelas): void
    {
        $this->assertThrowsLogic(fn () => serialize($this->buat($kelas)));
        $this->assertThrowsLogic(fn () => $this->buat($kelas)->__serialize());
    }

    #[DataProvider('duaMailable')]
    public function test_tabel_jobs_dan_failed_jobs_tetap_kosong_setelah_kirim_sinkron(string $kelas): void
    {
        Mail::mailer('array')->to('rina@contoh.test')->send($this->buat($kelas));

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_pdf_tidak_pernah_tertulis_ke_storage_atau_direktori_temp(): void
    {
        $tanda = 'TANDA-PDF-'.bin2hex(random_bytes(8));
        $pdf = self::pdfContoh(2000, $tanda);
        $sebelumTemp = $this->berkasTemp();

        $this->kirimKeArray(new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), $pdf));
        $this->kirimKeArray(new KwitansiSusulanMail(self::kelasTunggal(), $pdf));
        (new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), $pdf))->render();

        $bocor = [];
        foreach ($this->berkasKecil(storage_path()) as $berkas) {
            $isi = (string) @file_get_contents($berkas);
            if (str_contains($isi, $tanda) || str_contains($isi, base64_encode($tanda))) {
                $bocor[] = $berkas;
            }
        }
        foreach (array_diff($this->berkasTemp(), $sebelumTemp) as $berkas) {
            $isi = (string) @file_get_contents($berkas);
            if (str_contains($isi, $tanda) || str_contains($isi, base64_encode($tanda))) {
                $bocor[] = $berkas;
            }
        }

        $this->assertSame([], $bocor, 'Isi PDF tidak boleh ada di disk.');
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_properti_mailable_tidak_publik_karena_publik_otomatis_masuk_data_view(): void
    {
        foreach ([PendaftaranTerkonfirmasiMail::class, KwitansiSusulanMail::class] as $kelas) {
            $ref = new ReflectionClass($kelas);
            $milikSendiri = array_filter($ref->getProperties(), fn (ReflectionProperty $p): bool => $p->getDeclaringClass()->getName() === $kelas);

            $this->assertNotEmpty($milikSendiri, $kelas);
            foreach ($milikSendiri as $properti) {
                $this->assertFalse($properti->isPublic(), "$kelas::\${$properti->getName()} tidak boleh publik.");
            }
        }
    }

    public function test_data_view_tidak_memuat_byte_pdf_atau_objek_konfirmasi(): void
    {
        $tanda = 'TANDA-VIEW-'.bin2hex(random_bytes(6));
        $pdf = self::pdfContoh(300, $tanda);

        foreach ([new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), $pdf), new KwitansiSusulanMail(self::kelasTunggal(), $pdf)] as $mail) {
            $data = $mail->content()->with;

            $this->assertArrayNotHasKey('pdf', $data);
            $this->assertArrayNotHasKey('konfirmasi', $data);
            $this->assertStringNotContainsString($tanda, serialize($data));
            $this->assertStringNotContainsString($tanda, serialize($mail->buildViewData()));
            $this->assertSame(['nama', 'email', 'judul', 'bundel', 'kelas', 'mulaiUrl', 'nomorKwitansi', 'metode', 'nominal', 'dibayar', 'akunBaru', 'lampiran'], array_keys($data));
            $this->assertSame(['nama', 'ukuran'], array_keys($data['lampiran']));
            $this->assertStringNotContainsString($tanda, $mail->render());
        }
    }

    public function test_render_hanya_menampilkan_nilai_jadi_tanpa_satu_pun_kueri(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        foreach (['konfirmasi-lampiran', 'konfirmasi-tanpa-lampiran', 'kwitansi-susulan', 'konfirmasi-paket-40'] as $bentuk) {
            $this->suratContoh($bentuk)->render();
        }

        $this->assertSame([], DB::getQueryLog(), 'Templat murni tampilan: tidak ada kueri.');
    }

    public function test_kwitansi_susulan_menolak_nomor_kosong(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new KwitansiSusulanMail(self::kelasTunggal(['nomor' => null]), self::pdfContoh(10));
    }

    public function test_kwitansi_susulan_menolak_pdf_kosong(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new KwitansiSusulanMail(self::kelasTunggal(), '');
    }

    public function test_kwitansi_susulan_menolak_nomor_yang_hanya_spasi(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new KwitansiSusulanMail(self::kelasTunggal(['nomor' => " \t\r\n "]), self::pdfContoh(10));
    }

    /** @return array<string, array{string}> */
    public static function duaMailable(): array
    {
        return [
            'PendaftaranTerkonfirmasiMail' => [PendaftaranTerkonfirmasiMail::class],
            'KwitansiSusulanMail' => [KwitansiSusulanMail::class],
        ];
    }

    // ------------------------------------------------------------------ pembantu

    private function buat(string $kelas): PendaftaranTerkonfirmasiMail|KwitansiSusulanMail
    {
        return new $kelas(self::kelasTunggal(), self::pdfContoh(200));
    }

    private function assertThrowsLogic(callable $aksi): void
    {
        try {
            $aksi();
        } catch (LogicException $e) {
            $this->assertStringContainsString('tidak boleh diantrekan', $e->getMessage());

            return;
        }

        $this->fail('LogicException diharapkan: Mailable L-8 tidak boleh diantrekan atau diserialkan.');
    }

    /** @return list<string> */
    private function berkasTemp(): array
    {
        return array_values(array_filter(glob(rtrim(sys_get_temp_dir(), '/').'/*') ?: [], fn (string $f): bool => is_file($f) && filesize($f) <= 1048576));
    }

    /** @return list<string> berkas <= 1 MB di bawah $akar (berkas besar seperti unggahan video dilewati). */
    private function berkasKecil(string $akar): array
    {
        $hasil = [];
        if (! is_dir($akar)) {
            return $hasil;
        }

        $iter = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($akar, \FilesystemIterator::SKIP_DOTS));
        foreach ($iter as $f) {
            if ($f->isFile() && $f->getSize() <= 1048576) {
                $hasil[] = $f->getPathname();
            }
        }

        return $hasil;
    }
}
