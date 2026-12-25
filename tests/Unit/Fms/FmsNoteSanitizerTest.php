<?php

namespace Tests\Unit\Fms;

use App\Support\FmsNoteSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-7: pembersih catatan wajib tindakan admin. Catatan tampil di halaman dan tersimpan di riwayat: email dan NPWP disamarkan,
 * ruang putih dilipat, panjang 5 sampai 500 karakter. Nama orang tidak dapat dideteksi (risiko sisa yang dicatat).
 */
class FmsNoteSanitizerTest extends TestCase
{
    public function test_email_disamarkan_di_mana_pun_posisinya(): void
    {
        $this->assertSame('Pembeli [email] sudah dihubungi', FmsNoteSanitizer::clean('Pembeli budi.santoso+lms@contoh-mail.co.id sudah dihubungi'));
        $this->assertSame('[email] dan [email]', FmsNoteSanitizer::clean('a@b.example.test dan x_y@sub.domain.id'));
    }

    /** @return array<string, array{0: string}> */
    public static function npwpForms(): array
    {
        return [
            'format lama bertitik 15 angka' => ['01.234.567.8-901.000'],
            'format baru 16 angka polos' => ['0123456789012345'],
            '15 angka polos' => ['012345678901234'],
            'dipisah garis' => ['01-234-567-8-901-000'],
            '16 angka bertitik' => ['0123.4567.8901.2345'],
        ];
    }

    #[DataProvider('npwpForms')]
    public function test_npwp_disamarkan_dalam_berbagai_bentuk(string $npwp): void
    {
        $this->assertSame('NPWP [npwp] cocok', FmsNoteSanitizer::clean('NPWP '.$npwp.' cocok'));
    }

    public function test_angka_biasa_bukan_npwp_tidak_disamarkan(): void
    {
        $this->assertSame('Rp 150.000 dan Rp 135.000 cocok', FmsNoteSanitizer::clean('Rp 150.000 dan Rp 135.000 cocok'));
        $this->assertSame('kwitansi LMS-2027-000123 ada', FmsNoteSanitizer::clean('kwitansi LMS-2027-000123 ada'));
        // 12 angka bukan NPWP; sejak tinjauan SEC-3 nomor telepon disamarkan sebagai [telepon] (lihat FmsNoteSanitizerHardeningTest).
        $this->assertSame('telepon [telepon] dicek', FmsNoteSanitizer::clean('telepon 081234567890 dicek'));
        $this->assertSame('angka 12345678901234567 panjang', FmsNoteSanitizer::clean('angka 12345678901234567 panjang'), '17 angka: bukan NPWP');
    }

    public function test_ruang_putih_dilipat_dan_di_ujung_dibuang(): void
    {
        $this->assertSame('satu dua tiga', FmsNoteSanitizer::clean("  satu\n\n  dua\t\ttiga \r\n"));
        $this->assertSame('', FmsNoteSanitizer::clean(" \n\t "));
    }

    public function test_batas_panjang_lima_sampai_lima_ratus(): void
    {
        $this->assertSame(FmsNoteSanitizer::EMPTY, FmsNoteSanitizer::problem(''));
        $this->assertSame(FmsNoteSanitizer::EMPTY, FmsNoteSanitizer::problem('1234'));
        $this->assertNull(FmsNoteSanitizer::problem('12345'));
        $this->assertNull(FmsNoteSanitizer::problem(str_repeat('a', 500)));
        $this->assertSame(FmsNoteSanitizer::TOO_LONG, FmsNoteSanitizer::problem(str_repeat('a', 501)));
        $this->assertNull(FmsNoteSanitizer::problem(str_repeat('é', 500)), 'dihitung per karakter, bukan per bita');
    }

    public function test_catatan_yang_hanya_berisi_email_tetap_sah_tetapi_tidak_membocorkan_alamatnya(): void
    {
        // "[email]" sendiri 7 karakter: catatan sah, tetapi tidak membocorkan alamatnya.
        $clean = FmsNoteSanitizer::clean('a@b.example.test');

        $this->assertSame('[email]', $clean);
        $this->assertNull(FmsNoteSanitizer::problem($clean));
    }
}
