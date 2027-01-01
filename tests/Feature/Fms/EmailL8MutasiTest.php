<?php

namespace Tests\Feature\Fms;

use App\Mail\KwitansiSusulanMail;
use App\Mail\PendaftaranTerkonfirmasiMail;
use App\Services\Fms\KonfirmasiPendaftaran;
use Tests\Feature\Fms\Concerns\MembuatDataEmailL8;
use Tests\TestCase;

/**
 * L-8 email: tes pembunuh mutan untuk isi dua email. Audit mutasi (mengubah satu kalimat, label, atau atribut pada templat dan DTO) menemukan
 * bagian yang tidak dikunci tes mana pun: lencana lunas di hero, judul halaman (title), nomor kwitansi di hero kwitansi susulan, teks pengganti
 * ikon PDF, tautan masuk dan nama berkas di versi teks, dan format ukuran lampiran.
 */
class EmailL8MutasiTest extends TestCase
{
    use MembuatDataEmailL8;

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

    private function judulHalaman(string $html): string
    {
        $this->assertSame(1, preg_match('#<title>(.*?)</title>#s', $html, $cocok));

        return html_entity_decode($cocok[1], ENT_QUOTES | ENT_HTML5);
    }

    public function test_lencana_lunas_ada_di_hero_dan_di_kartu_rincian_html_dan_teks(): void
    {
        $surat = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh());
        $html = $this->teksTerbaca($surat->render());

        $this->assertStringContainsString('Pembayaran lunas Pendaftaran Anda terkonfirmasi', $html, 'lencana hero tepat di atas judul');
        $this->assertStringContainsString('Status kepesertaan Terkonfirmasi – lunas', $html, 'lencana kartu rincian');
        $this->assertStringContainsString('Status kepesertaan: Terkonfirmasi – lunas', $this->teksPolos($surat));
    }

    public function test_judul_halaman_html_memuat_judul_kelas_dan_nomor_kwitansi_untuk_kedua_email(): void
    {
        $konfirmasi = new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh());
        $susulan = new KwitansiSusulanMail(self::kelasTunggal(), self::pdfContoh());

        $this->assertSame('Pendaftaran terkonfirmasi – Teknik Fasilitasi Pelatihan yang Efektif', $this->judulHalaman($konfirmasi->render()));
        $this->assertSame('Kwitansi KW-LMS-2027-000123 – Teknik Fasilitasi Pelatihan yang Efektif', $this->judulHalaman($susulan->render()));
    }

    public function test_hero_kwitansi_susulan_menampilkan_nomor_kwitansi_di_bawah_judul(): void
    {
        $html = $this->teksTerbaca((new KwitansiSusulanMail(self::kelasTunggal(), self::pdfContoh()))->render());

        $this->assertStringContainsString('Kwitansi Anda sudah terbit KW-LMS-2027-000123 Yth.', $html);
    }

    public function test_ikon_pdf_di_email_konfirmasi_punya_teks_pengganti_untuk_klien_yang_memblokir_gambar(): void
    {
        $html = (new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh()))->render();

        $this->assertStringContainsString('alt="Berkas PDF"', $html);
    }

    public function test_versi_teks_memuat_tautan_masuk_lupa_kata_sandi_dan_nama_berkas_lampiran(): void
    {
        $teks = $this->teksPolos(new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh()));

        $this->assertStringContainsString('Halaman masuk: '.route('login'), $teks);
        $this->assertStringContainsString('Lupa kata sandi: '.route('password.request'), $teks);
        $this->assertStringContainsString('Berkas: Kwitansi-KW-LMS-2027-000123.pdf (84 KB)', $teks);
    }

    public function test_ukuran_lampiran_ramah_baca_minimal_satu_kb_dan_satu_mb_tepat_di_batasnya(): void
    {
        $this->assertSame('1 KB', KonfirmasiPendaftaran::ukuranTeks(100), 'berkas kecil tidak tampil "0 KB"');
        $this->assertSame('1 KB', KonfirmasiPendaftaran::ukuranTeks(0));
        $this->assertSame('84 KB', KonfirmasiPendaftaran::ukuranTeks(86015));
        $this->assertSame('1,0 MB', KonfirmasiPendaftaran::ukuranTeks(1048576), 'tepat 1 MiB sudah dalam MB');
        $this->assertSame('1024 KB', KonfirmasiPendaftaran::ukuranTeks(1048575));
        $this->assertSame('2,0 MB', KonfirmasiPendaftaran::ukuranTeks(2097152));
    }
}
