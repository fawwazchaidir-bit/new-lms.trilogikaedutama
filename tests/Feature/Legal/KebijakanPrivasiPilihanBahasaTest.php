<?php

namespace Tests\Feature\Legal;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Permintaan pemilik (2 Januari 2027, "Tahap 1"): Kebijakan Privasi memuat layanan pilihan bahasa (Google Translate) sebelum sakelar
 * TRANSLATE_SWITCHER_ENABLED dinyalakan: paragraf di bagian 4 (Pihak yang Menerima Data), satu baris di bagian 1e (cookie), bagian 5
 * (cookie dan pilihan), dan bagian 7 (masa simpan), serta tanggal "Terakhir diperbarui". Tes ini juga menjaga agar klaim masa berlaku
 * cookie di kebijakan selalu sama dengan kode skrip pilihan bahasa.
 */
class KebijakanPrivasiPilihanBahasaTest extends TestCase
{
    use RefreshDatabase;

    private const BERKAS = 'resources/content/kebijakan-privasi.md';

    private function sumber(): string
    {
        return (string) file_get_contents(base_path(self::BERKAS));
    }

    /** Isi satu bagian bernomor (dari "## N. " sampai bagian berikutnya). */
    private function bagian(int $nomor): string
    {
        $this->assertSame(1, preg_match('/^## '.$nomor.'\. .*?(?=^## \d+\. |\z)/ms', $this->sumber(), $cocok), "Bagian $nomor tidak ditemukan.");

        return $cocok[0];
    }

    public function test_bagian_4_memuat_paragraf_pilihan_bahasa_tepat_sekali_setelah_butir_google(): void
    {
        $bagian = $this->bagian(4);

        $this->assertSame(1, substr_count($bagian, '- **Pilihan bahasa (English).**'));
        foreach ([
            'Bila Anda memilih "English" di menu bahasa, peramban Anda memuat layanan Google Translate',
            'pada kunjungan itu dan pada kunjungan berikutnya sampai Anda kembali ke Bahasa Indonesia',
            'Google menerima teks halaman yang sedang dibuka (termasuk nama pemegang tersamarkan dan judul kelas pada halaman verifikasi sertifikat dan katalog) dan alamat IP Anda',
            'cookie lms_bahasa (pilihan bahasa, berlaku 1 tahun) dan googtrans (perintah terjemahan bagi Google, hilang saat peramban ditutup atau bila Anda memilih Bahasa Indonesia lagi)',
            'Layanan ini tidak dimuat selama Anda memakai Bahasa Indonesia dan hanya berjalan atas pilihan Anda sendiri',
            'terjemahannya otomatis (mesin) sehingga dapat keliru, dan teks Indonesia tetap yang berlaku',
            'Kebijakan Google: https://policies.google.com/privacy',
        ] as $kalimat) {
            $this->assertStringContainsString($kalimat, $bagian, "Paragraf memuat: $kalimat");
        }

        // Urutan butir: Google (GA4/Ads) lalu Pilihan bahasa lalu Penyedia server; butir Google lama tidak berubah.
        $this->assertLessThan(strpos($bagian, '- **Pilihan bahasa (English).**'), strpos($bagian, '- **Google** (Google Analytics 4 dan Google Ads), hanya dengan persetujuan cookie'));
        $this->assertLessThan(strpos($bagian, '- **Penyedia server/hosting'), strpos($bagian, '- **Pilihan bahasa (English).**'));
    }

    public function test_baris_pendukung_di_bagian_1e_5_dan_7(): void
    {
        $this->assertStringContainsString('- Cookie **pilihan bahasa** (lms_bahasa dan googtrans), **hanya bila Anda memilih "English"** di menu bahasa (lihat bagian 4).', $this->bagian(1));
        $this->assertStringContainsString('- **Pilihan bahasa (English)** terpisah dari banner cookie ini:', $this->bagian(5));
        $this->assertStringContainsString('bukan karena Anda menekan "Setuju" atau "Tolak" pada banner (lihat bagian 4).', $this->bagian(5));
        $this->assertStringContainsString('- **Cookie pilihan bahasa:** lms_bahasa selama **1 (satu) tahun**; googtrans hanya selama sesi peramban', $this->bagian(7));

        // Kalimat lama bagian 5 yang dibatasi pada pengukuran iklan tetap utuh (klaim itu masih benar).
        $this->assertStringContainsString('- **Tolak:** keduanya tidak dimuat, dan tidak ada permintaan dari peramban Anda ke Meta maupun Google untuk pengukuran iklan.', $this->bagian(5));
    }

    public function test_tanggal_berlaku_tetap_dan_tanggal_pembaruan_sesudahnya(): void
    {
        $this->assertSame(1, preg_match('/^Berlaku sejak: (.+?) · Terakhir diperbarui: (.+)$/m', $this->sumber(), $cocok));
        $this->assertSame('1 Januari 2027', $cocok[1], 'Tanggal berlaku awal tidak berubah.');
        $this->assertNotSame('1 Januari 2027', $cocok[2], '"Terakhir diperbarui" harus diganti bersama perubahan isi (paragraf pilihan bahasa).');
    }

    public function test_masa_berlaku_cookie_di_kebijakan_sama_dengan_kode_skrip_pilihan_bahasa(): void
    {
        $skrip = (string) file_get_contents(resource_path('views/components/frontend/pilihan-bahasa-skrip.blade.php'));

        // Nama cookie di kode.
        $this->assertStringContainsString("var PILIHAN = 'lms_bahasa';", $skrip);
        $this->assertStringContainsString("'googtrans'", $skrip);
        // lms_bahasa berumur 365 hari = "1 (satu) tahun"; googtrans tanpa max-age = cookie sesi.
        $this->assertStringContainsString('tulisKuki(PILIHAN, TARGET, 365)', $skrip);
        $this->assertStringContainsString("tulisKuki('googtrans', '/id/' + TARGET, 0)", $skrip);
        $this->assertStringContainsString("(hari ? '; max-age=' + (hari * 86400) : '')", $skrip, 'Hari 0 berarti tanpa max-age (cookie sesi).');
        // Layanan Google hanya dimuat bila pengunjung memilih English.
        $this->assertStringContainsString('if (sekarang() === TARGET) {', $skrip);

        $kebijakan = $this->sumber();
        $this->assertStringContainsString('lms_bahasa', $kebijakan);
        $this->assertStringContainsString('googtrans', $kebijakan);
    }

    public function test_halaman_kebijakan_menampilkan_paragraf_dan_tautan_google(): void
    {
        $html = $this->get('/kebijakan-privasi')->assertOk()->getContent();
        $teks = (string) preg_replace('/\s+/u', ' ', strip_tags($html));

        $this->assertSame(2, substr_count($teks, 'Pilihan bahasa (English)'), 'Paragraf di bagian 4 dan butir di bagian 5.');
        $this->assertStringContainsString('Terakhir diperbarui: 2 Januari 2027', $teks);
        // Dua tautan kebijakan Google (butir GA4/Ads dan butir pilihan bahasa), keduanya eksternal aman.
        $this->assertSame(2, preg_match_all('#<a rel="noopener noreferrer" target="_blank" href="https://policies\.google\.com/privacy">https://policies\.google\.com/privacy</a>#', $html));
    }
}
