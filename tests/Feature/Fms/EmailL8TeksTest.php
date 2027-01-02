<?php

namespace Tests\Feature\Fms;

use App\Mail\KwitansiSusulanMail;
use App\Mail\PendaftaranTerkonfirmasiMail;
use App\Notifications\NewEnrollmentNotification;
use App\Services\Fms\KonfirmasiPendaftaran;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\MembuatDataEmailL8;
use Tests\TestCase;

/**
 * L-8 email: kalimat PERSIS dari instruksi pemilik (31 Des 2026), label dan urutan tabel, format nominal dan tanggal WIB, tiga kalimat
 * masa akses yang dipakai apa adanya, subjek, pre-header, paket, nomor kwitansi yang belum ada, akun lama dan baru, serta tidak adanya kata
 * promosi. Setiap kalimat diperiksa di HTML (teks terbaca) DAN di versi teks polos.
 */
class EmailL8TeksTest extends TestCase
{
    use MembuatDataEmailL8;

    private const PEMBUKA = 'Yth. Rina Kusumawardani, terima kasih. Pembayaran Anda sudah kami terima dan Anda resmi terdaftar di kelas Teknik Fasilitasi Pelatihan yang Efektif.';

    private const LAMPIRAN = 'Kwitansi resmi terlampir dalam format PDF. Mohon simpan sebagai bukti pembayaran.';

    private const TANPA_LAMPIRAN = 'Kwitansi resmi akan kami kirim dalam email terpisah.';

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

    // ------------------------------------------------------------------ subjek

    public function test_subjek_konfirmasi_persis_instruksi(): void
    {
        $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh());

        $this->assertSame('Pendaftaran terkonfirmasi – Teknik Fasilitasi Pelatihan yang Efektif', $mail->envelope()->subject);
        $this->assertSame('Pendaftaran terkonfirmasi – Teknik Fasilitasi Pelatihan yang Efektif', $this->kirimKeArray($mail)->getSubject());
    }

    public function test_subjek_judul_panjang_dipotong_90_karakter_tanpa_baris_baru(): void
    {
        $panjang = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(['judul' => str_repeat('Pelatihan ', 40)]), self::pdfContoh());
        $subjek = $panjang->envelope()->subject;

        $this->assertStringStartsWith('Pendaftaran terkonfirmasi – Pelatihan ', $subjek);
        $this->assertStringEndsWith('...', $subjek);
        $this->assertLessThanOrEqual(mb_strlen('Pendaftaran terkonfirmasi – ') + 90, mb_strlen($subjek));
        $this->assertDoesNotMatchRegularExpression('/[\r\n]/', $subjek);

        $pendek = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(['judul' => 'Kelas Pendek']), self::pdfContoh());
        $this->assertSame('Pendaftaran terkonfirmasi – Kelas Pendek', $pendek->envelope()->subject, 'Judul pendek tidak diberi titik-titik.');
    }

    public function test_subjek_paket_memakai_judul_paket_dan_satu_email_per_transaksi(): void
    {
        $mail = new PendaftaranTerkonfirmasiMail(self::paket(3), self::pdfContoh());

        $this->assertSame('Pendaftaran terkonfirmasi – Paket Trainer Profesional', $mail->envelope()->subject);
    }

    public function test_subjek_kwitansi_susulan_persis_instruksi(): void
    {
        $mail = new KwitansiSusulanMail(self::kelasTunggal(), self::pdfContoh());

        $this->assertSame('Kwitansi KW-LMS-2027-000123 – Teknik Fasilitasi Pelatihan yang Efektif', $mail->envelope()->subject);
        $this->assertSame('Kwitansi KW-LMS-2027-000123 – Teknik Fasilitasi Pelatihan yang Efektif', $this->kirimKeArray($mail)->getSubject());
    }

    public function test_nomor_kwitansi_dua_seri_dipakai_apa_adanya_tanpa_validasi_pola(): void
    {
        // Kontrak LMS v1.1 menyebut KW-LMS-..., kontrak FMS v2 menyebut LMS-...; LMS tidak menyusun atau memvalidasi pola nomor.
        foreach (['KW-LMS-2027-000123', 'LMS-2027-000123', 'INV/2027/00123', 'ABC.123_x'] as $nomor) {
            $mail = new KwitansiSusulanMail(self::kelasTunggal(['nomor' => $nomor]), self::pdfContoh());

            $this->assertStringStartsWith("Kwitansi $nomor – ", $mail->envelope()->subject);
            $this->assertStringContainsString($nomor, $this->teksTerbaca($mail->render()));
        }
    }

    // ------------------------------------------------------------------ email konfirmasi: kalimat persis

    public function test_judul_pembuka_dan_tombol_persis_instruksi_di_html_dan_teks(): void
    {
        $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh());
        $html = $this->teksTerbaca($mail->render());
        $teks = $this->teksPolos($mail);

        $this->assertStringContainsString('Pendaftaran Anda terkonfirmasi', $html);
        $this->assertStringContainsString('<h1', $mail->render());
        $this->assertStringContainsString(self::PEMBUKA, $html);
        $this->assertStringContainsString('Mulai belajar', $html);

        $this->assertStringContainsString('PENDAFTARAN ANDA TERKONFIRMASI', $teks);
        $this->assertStringContainsString(self::PEMBUKA, $teks);
        $this->assertStringContainsString("MULAI BELAJAR\n".route('classroom.show', ['course' => 'teknik-fasilitasi']), $teks);
    }

    public function test_kalimat_lampiran_persis_bila_pdf_terlampir(): void
    {
        $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh());

        foreach ([$this->teksTerbaca($mail->render()), $this->teksPolos($mail)] as $isi) {
            $this->assertStringContainsString(self::LAMPIRAN, $isi);
            $this->assertStringNotContainsString(self::TANPA_LAMPIRAN, $isi);
        }
    }

    public function test_kalimat_tanpa_lampiran_persis_bila_pdf_belum_ada(): void
    {
        $mail = new PendaftaranTerkonfirmasiMail(self::tanpaNomor(), null);

        foreach ([$this->teksTerbaca($mail->render()), $this->teksPolos($mail)] as $isi) {
            $this->assertStringContainsString(self::TANPA_LAMPIRAN, $isi);
            $this->assertStringNotContainsString('terlampir dalam format PDF', $isi);
            $this->assertStringNotContainsString('Mohon simpan sebagai bukti pembayaran', $isi);
        }
    }

    public function test_label_tabel_rincian_lengkap_dan_berurutan_dengan_nilai_instruksi(): void
    {
        $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh());
        $diharapkan = [
            'Rincian pendaftaran',
            'Kelas', 'Teknik Fasilitasi Pelatihan yang Efektif',
            'Status kepesertaan', 'Terkonfirmasi – lunas',
            'Masa akses', self::aksesContoh(),
            'Nomor kwitansi', 'KW-LMS-2027-000123',
            'Metode pembayaran', 'Transfer Bank',
            'Nominal', 'Rp 1.250.000',
            'Tanggal pembayaran', '12 Januari 2027, 09:41 WIB',
        ];

        $this->assertUrutan($diharapkan, $this->teksTerbaca($mail->render()), 'HTML');
        $this->assertUrutan(array_slice($diharapkan, 1), $this->teksPolos($mail), 'teks polos');
    }

    public function test_status_kepesertaan_terkonfirmasi_lunas_tampil_sebagai_lencana(): void
    {
        $html = (new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh()))->render();

        $this->assertMatchesRegularExpression('/<span class="bg-lencana t-lencana"[^>]*>Terkonfirmasi – lunas<\/span>/u', $html);
    }

    /** @return array<string, array{int, string}> */
    public static function nominalContoh(): array
    {
        return [
            'seratus' => [100, 'Rp 100'],
            'seribu' => [1000, 'Rp 1.000'],
            'satu koma dua lima juta' => [1250000, 'Rp 1.250.000'],
            'lima juta (batas FMS)' => [5000000, 'Rp 5.000.000'],
            'dua belas juta' => [12345678, 'Rp 12.345.678'],
        ];
    }

    #[DataProvider('nominalContoh')]
    public function test_nominal_berformat_rupiah_titik_ribuan(int $nominal, string $tampil): void
    {
        $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(['nominal' => $nominal]), self::pdfContoh());

        $this->assertStringContainsString($tampil, $this->teksTerbaca($mail->render()));
        $this->assertStringContainsString("Nominal: $tampil\n", $this->teksPolos($mail));
    }

    /** @return array<string, array{string, string, string}> */
    public static function waktuBayarContoh2(): array
    {
        return [
            'UTC 02.41 menjadi 09.41 WIB' => ['2027-01-12 02:41:00', 'UTC', '12 Januari 2027, 09:41 WIB'],
            'UTC 17.30 melewati tengah malam WIB' => ['2027-01-12 17:30:00', 'UTC', '13 Januari 2027, 00:30 WIB'],
            'sudah dalam zona WIB tidak digeser dua kali' => ['2027-08-17 10:05:00', 'Asia/Jakarta', '17 Agustus 2027, 10:05 WIB'],
            'zona lain (Makassar) dikonversi ke WIB' => ['2027-12-31 23:59:00', 'Asia/Makassar', '31 Desember 2027, 22:59 WIB'],
            'bulan Februari' => ['2027-02-01 00:00:00', 'UTC', '01 Februari 2027, 07:00 WIB'],
        ];
    }

    #[DataProvider('waktuBayarContoh2')]
    public function test_tanggal_pembayaran_dirender_dalam_wib_apa_pun_zona_asalnya(string $waktu, string $zona, string $tampil): void
    {
        $dibayar = Carbon::parse($waktu, $zona);
        $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(['dibayar' => $dibayar]), self::pdfContoh());

        $this->assertStringContainsString($tampil, $this->teksTerbaca($mail->render()));
        $this->assertStringContainsString("Tanggal pembayaran: $tampil\n", $this->teksPolos($mail));
        $this->assertSame($zona, $dibayar->getTimezone()->getName(), 'Objek waktu milik pemanggil tidak diubah zonanya.');
    }

    public function test_tanggal_pembayaran_tidak_bergantung_zona_default_php_atau_waktu_beku(): void
    {
        $zonaAwal = date_default_timezone_get();
        Carbon::setTestNow(Carbon::parse('2030-06-01 00:00:00', 'UTC'));

        try {
            date_default_timezone_set('Pacific/Auckland');
            $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh());

            $this->assertStringContainsString('12 Januari 2027, 09:41 WIB', $this->teksTerbaca($mail->render()));
        } finally {
            date_default_timezone_set($zonaAwal);
            Carbon::setTestNow();
        }
    }

    /** @return array<string, array{string}> */
    public static function tigaKalimatMasaAkses(): array
    {
        return [
            'berbatas dan dapat diperpanjang' => [NewEnrollmentNotification::accessLine(Carbon::parse('2028-01-12 16:59:00', 'UTC'), true)],
            'berbatas tetapi tidak dapat diperpanjang' => [NewEnrollmentNotification::accessLine(Carbon::parse('2028-01-12 16:59:00', 'UTC'), false)],
            'tanpa batas waktu' => [NewEnrollmentNotification::accessLine(null, false)],
        ];
    }

    #[DataProvider('tigaKalimatMasaAkses')]
    public function test_kalimat_masa_akses_dari_access_line_dipakai_apa_adanya(string $kalimat): void
    {
        $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(['masaAkses' => $kalimat]), self::pdfContoh());

        $this->assertStringContainsString($kalimat, $this->teksTerbaca($mail->render()));
        $this->assertStringContainsString("Masa akses: $kalimat\n", $this->teksPolos($mail));
    }

    // ------------------------------------------------------------------ pre-header

    public function test_preheader_tiga_varian(): void
    {
        $lampiran = (new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh()))->render();
        $tanpa = (new PendaftaranTerkonfirmasiMail(self::tanpaNomor(), null))->render();
        $paket = (new PendaftaranTerkonfirmasiMail(self::paket(3), self::pdfContoh()))->render();

        $this->assertSame('Pembayaran diterima. Akses kelas Teknik Fasilitasi Pelatihan yang Efektif sudah aktif dan kwitansi resmi terlampir.', $this->praHeader($lampiran));
        $this->assertSame('Pembayaran diterima. Akses kelas Teknik Fasilitasi Pelatihan yang Efektif sudah aktif; kwitansi resmi menyusul.', $this->praHeader($tanpa));
        $this->assertSame('Pembayaran diterima. Akses 3 kelas (Paket Trainer Profesional) sudah aktif dan kwitansi resmi terlampir.', $this->praHeader($paket));
    }

    public function test_preheader_kwitansi_susulan(): void
    {
        $html = (new KwitansiSusulanMail(self::kelasTunggal(), self::pdfContoh()))->render();

        $this->assertSame('Kwitansi resmi KW-LMS-2027-000123 untuk pembayaran Anda terlampir dalam format PDF.', $this->praHeader($html));
    }

    // ------------------------------------------------------------------ paket

    public function test_paket_memakai_judul_paket_daftar_kelas_dan_kalimat_masa_akses_masing_masing(): void
    {
        $mail = new PendaftaranTerkonfirmasiMail(self::paket(3), self::pdfContoh());
        $html = $mail->render();
        $terbaca = $this->teksTerbaca($html);

        $this->assertStringContainsString('Yth. Siti Nurhaliza, terima kasih. Pembayaran Anda sudah kami terima dan Anda resmi terdaftar di 3 kelas (Paket Trainer Profesional).', $terbaca);
        $this->assertUrutan(['Paket', 'Paket Trainer Profesional', 'Status kepesertaan', 'Kelas dalam paket', 'Teknik Fasilitasi Pelatihan yang Efektif', self::aksesContoh(), 'Merancang Kurikulum Pelatihan Berbasis Kompetensi', 'Akses ke semua materi kursus tanpa batas waktu.', 'Nomor kwitansi', 'KW-LMS-2027-000124', 'Metode pembayaran', 'Kartu Kredit', 'Nominal', 'Rp 3.450.000'], $terbaca, 'paket');
        $this->assertStringNotContainsString('Masa akses', $terbaca, 'Paket tidak punya satu baris Masa akses: tiap kelas bisa berbeda.');
        $this->assertStringContainsString('href="'.route('classroom.show', ['course' => 'kelas-1']).'"', $html);
        $this->assertStringContainsString('href="'.route('classroom.show', ['course' => 'kelas-2']).'"', $html);

        $teks = $this->teksPolos($mail);
        $this->assertStringContainsString('Kelas dalam paket:', $teks);
        $this->assertStringContainsString('  - Merancang Kurikulum Pelatihan Berbasis Kompetensi', $teks);
        $this->assertStringContainsString(route('classroom.show', ['course' => 'kelas-3']), $teks);
    }

    public function test_tombol_mulai_belajar_menaut_ke_kelas_pertama_paket(): void
    {
        $html = (new PendaftaranTerkonfirmasiMail(self::paket(3), self::pdfContoh()))->render();

        $this->assertSame(1, preg_match('/<a href="([^"]+)" class="tombol-penuh"/', $html, $cocok));
        $this->assertSame(route('classroom.show', ['course' => 'kelas-1']), $cocok[1]);
        $this->assertStringContainsString('Tombol tidak berfungsi? Salin tautan ini ke peramban Anda:', $this->teksTerbaca($html));
    }

    // ------------------------------------------------------------------ nomor kwitansi belum ada

    public function test_nomor_kwitansi_belum_ada_tampil_menyusul_tanpa_kalimat_sebutkan_nomor(): void
    {
        $mail = new PendaftaranTerkonfirmasiMail(self::tanpaNomor(), null);
        $html = $mail->render();
        $terbaca = $this->teksTerbaca($html);

        $this->assertStringContainsString('Nomor kwitansi Menyusul, tertera pada kwitansi resmi', $terbaca);
        $this->assertStringNotContainsString('Sebutkan nomor kwitansi', $terbaca);
        $this->assertMatchesRegularExpression('/Kwitansi resmi\s+Menyusul/', $terbaca, 'Kartu lampiran: Kwitansi resmi + lencana Menyusul.');
        $this->assertStringNotContainsString('.pdf', $terbaca, 'Tanpa lampiran tidak ada nama berkas.');

        $teks = $this->teksPolos($mail);
        $this->assertStringContainsString('Nomor kwitansi: Menyusul, tertera pada kwitansi resmi', $teks);
        $this->assertStringNotContainsString('Sebutkan nomor kwitansi', $teks);
        $this->assertStringContainsString('Tim kami siap membantu.', $teks);
    }

    public function test_nomor_kwitansi_ada_disebut_di_blok_bantuan(): void
    {
        $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh());

        $this->assertStringContainsString('Tim kami siap membantu. Sebutkan nomor kwitansi KW-LMS-2027-000123 saat menghubungi kami.', $this->teksTerbaca($mail->render()));
        $this->assertStringContainsString('Sebutkan nomor kwitansi KW-LMS-2027-000123 saat menghubungi kami.', $this->teksPolos($mail));
    }

    // ------------------------------------------------------------------ cara masuk

    public function test_akun_lama_dapat_petunjuk_masuk_netral_dengan_tautan_login_dan_lupa_password(): void
    {
        $mail = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh());
        $html = $mail->render();
        $terbaca = $this->teksTerbaca($html);

        $this->assertStringContainsString('Cara masuk ke kelas', $terbaca);
        $this->assertStringContainsString('Masuk ke LMS dengan email rina.kusumawardani@contoh.test dan kata sandi Anda. Lupa kata sandi? Pilih “Lupa Kata Sandi?” di halaman masuk.', $terbaca);
        $this->assertStringNotContainsString('dibuat otomatis', $terbaca, 'Akun lama tidak boleh dibilang dibuat otomatis.');
        $this->assertStringContainsString('href="'.route('login').'"', $html);
        $this->assertStringContainsString('href="'.route('password.request').'"', $html);
    }

    public function test_akun_baru_diarahkan_ke_email_atur_kata_sandi_yang_sudah_terkirim(): void
    {
        $mail = new PendaftaranTerkonfirmasiMail(self::tanpaNomor(), null);

        foreach ([$this->teksTerbaca($mail->render()), $this->teksPolos($mail)] as $isi) {
            $this->assertStringContainsString('Akun LMS Anda dibuat otomatis saat pendaftaran dengan email bagas.pratama@contoh.test.', $isi);
            $this->assertStringContainsString('Atur Kata Sandi Akun Baru', $isi);
            $this->assertStringContainsString('periksa juga folder spam', $isi);
            $this->assertStringNotContainsString('Masuk ke LMS dengan email', $isi);
        }
    }

    // ------------------------------------------------------------------ kwitansi susulan

    public function test_kwitansi_susulan_satu_paragraf_pengantar_tanpa_tombol_dan_tanpa_tabel_rincian(): void
    {
        $mail = new KwitansiSusulanMail(self::kelasTunggal(), self::pdfContoh());
        $html = $mail->render();
        $terbaca = $this->teksTerbaca($html);
        $pengantar = 'Yth. Rina Kusumawardani, kwitansi resmi untuk pembayaran Anda di kelas Teknik Fasilitasi Pelatihan yang Efektif sudah terbit dan terlampir dalam format PDF pada email ini. Mohon simpan sebagai bukti pembayaran.';

        $this->assertStringContainsString('Kwitansi Anda sudah terbit', $terbaca);
        $this->assertStringContainsString($pengantar, $terbaca);
        $this->assertStringContainsString($pengantar, $this->teksPolos($mail));
        $this->assertStringContainsString('Kwitansi-KW-LMS-2027-000123.pdf', $terbaca);
        $this->assertStringContainsString('Dokumen PDF · 84 KB', $terbaca);
        $this->assertStringNotContainsString('Mulai belajar', $terbaca);
        $this->assertStringNotContainsString('Rincian pendaftaran', $terbaca);
        $this->assertStringNotContainsString('Status kepesertaan', $terbaca);
        $antaraHeroDanLampiran = substr($html, (int) strpos($html, '</h1>'), (int) strpos($html, '>Lampiran</div>') - (int) strpos($html, '</h1>'));
        $this->assertSame(1, preg_match_all('/<p\b/', $antaraHeroDanLampiran), 'Satu paragraf pengantar sebelum kartu lampiran.');
    }

    public function test_kwitansi_susulan_paket_menyebut_jumlah_kelas(): void
    {
        $mail = new KwitansiSusulanMail(self::paket(3), self::pdfContoh());

        $this->assertStringContainsString('kwitansi resmi untuk pembayaran Anda atas 3 kelas (Paket Trainer Profesional) sudah terbit', $this->teksTerbaca($mail->render()));
    }

    // ------------------------------------------------------------------ penutup dan promosi

    #[DataProvider('bentukSurat')]
    public function test_salam_penutup_dan_tanpa_kata_promosi(string $bentuk): void
    {
        $mail = $this->suratContoh($bentuk);

        foreach ([$this->teksTerbaca($mail->render()), $this->teksPolos($mail)] as $isi) {
            $this->assertStringContainsString('Salam,', $isi);
            $this->assertStringContainsString('Tim Trilogika Edutama', $isi);
            $this->assertMatchesRegularExpression('/butuh bantuan\?/i', $isi);
            $this->assertDoesNotMatchRegularExpression('/diskon|promo|potongan|gratis|kupon|voucher|penawaran|hemat|beli lagi|ikuti kami/i', $isi, 'Email transaksional tanpa promosi atau diskon.');
        }
    }

    public function test_dto_menolak_daftar_kelas_kosong(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new KonfirmasiPendaftaran('A', 'a@contoh.test', 'J', false, [], 'https://x.test', null, 'QRIS', 1, Carbon::now());
    }

    // ------------------------------------------------------------------ pembantu

    /** @param  list<string>  $potongan */
    private function assertUrutan(array $potongan, string $isi, string $konteks): void
    {
        $posisi = 0;
        foreach ($potongan as $bagian) {
            $ketemu = mb_strpos($isi, $bagian, $posisi);
            $this->assertNotFalse($ketemu, "[$konteks] \"$bagian\" tidak ditemukan sesudah posisi $posisi.");
            $posisi = $ketemu + mb_strlen($bagian);
        }
    }

    private function praHeader(string $html): string
    {
        $this->assertSame(1, preg_match('#<div style="display:none;[^>]*>(.*?)</div>#s', $html, $cocok));

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode((string) preg_replace('/(?:&#847;|&zwnj;|&nbsp;)+/', '', $cocok[1]), ENT_QUOTES | ENT_HTML5)));
    }
}
