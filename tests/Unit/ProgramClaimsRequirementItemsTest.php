<?php

namespace Tests\Unit;

use App\Support\ProgramClaims;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Permintaan pemilik (2 Januari 2027): syarat program BNSP di kartu "Program terpisah" tampil sebagai poin-poin, bukan satu paragraf
 * panjang. Pemecahan hanya penyajian (teks di database tidak diubah); aturan lengkap di ProgramClaims::requirementItems.
 */
class ProgramClaimsRequirementItemsTest extends TestCase
{
    /** Teks asli dari pemilik (tangkapan layar kartu), persis satu paragraf. */
    private const TEKS_PEMILIK = 'Warga Negara Indonesia (WNI). Berusia minimal 21 tahun. Pendidikan minimal Diploma III (D3) semua jurusan Atau lulusan SMA/sederajat dengan pengalaman kerja minimal 3 tahun. Memiliki pengalaman mengajar, melatih, membimbing, atau menjadi fasilitator minimal 2 tahun. Pengalaman dapat berasal dari berbagai bidang, seperti guru, dosen, trainer, mentor, instruktur, coach, atau fasilitator.';

    public function test_teks_pemilik_dipecah_menjadi_lima_poin_per_kalimat_tanpa_mengubah_kata(): void
    {
        $items = ProgramClaims::requirementItems(self::TEKS_PEMILIK);

        $this->assertSame([
            'Warga Negara Indonesia (WNI).',
            'Berusia minimal 21 tahun.',
            'Pendidikan minimal Diploma III (D3) semua jurusan Atau lulusan SMA/sederajat dengan pengalaman kerja minimal 3 tahun.',
            'Memiliki pengalaman mengajar, melatih, membimbing, atau menjadi fasilitator minimal 2 tahun.',
            'Pengalaman dapat berasal dari berbagai bidang, seperti guru, dosen, trainer, mentor, instruktur, coach, atau fasilitator.',
        ], $items);

        // Tidak ada kata yang hilang atau berubah: gabungan poin sama dengan teks asli.
        $this->assertSame(self::TEKS_PEMILIK, implode(' ', $items));
    }

    /** @param  list<string>  $diharapkan */
    #[DataProvider('kasus')]
    public function test_kasus(?string $teks, array $diharapkan): void
    {
        $this->assertSame($diharapkan, ProgramClaims::requirementItems($teks));
    }

    public static function kasus(): array
    {
        return [
            'null' => [null, []],
            'kosong' => ['', []],
            'hanya spasi dan baris kosong' => ["  \n \r\n\t ", []],
            'satu syarat tanpa titik' => ['WNI min. 21 th', ['WNI min. 21 th']],
            'pemisah titik tengah (contoh lama admin)' => [
                'WNI min. 21 th · min. D3 atau SMA + 3 th kerja · mengajar min. 2 th',
                ['WNI min. 21 th', 'min. D3 atau SMA + 3 th kerja', 'mengajar min. 2 th'],
            ],
            'pemisah bullet' => ['WNI • Usia 21 tahun•Pendidikan D3', ['WNI', 'Usia 21 tahun', 'Pendidikan D3']],
            'satu syarat per baris dipatuhi persis, penanda daftar dibuang' => [
                "- Warga Negara Indonesia (WNI)\n* Usia minimal 21 tahun\n1. Pendidikan D3\n2) Pengalaman mengajar\n\n   • Bersedia uji kompetensi  ",
                ['Warga Negara Indonesia (WNI)', 'Usia minimal 21 tahun', 'Pendidikan D3', 'Pengalaman mengajar', 'Bersedia uji kompetensi'],
            ],
            'baris CRLF (Windows)' => ["WNI\r\nUsia 21 tahun\r\n", ['WNI', 'Usia 21 tahun']],
            'per baris: kalimat di dalam satu baris tidak dipecah lagi' => [
                "Usia minimal 21 tahun. Sehat jasmani.\nWNI",
                ['Usia minimal 21 tahun. Sehat jasmani.', 'WNI'],
            ],
            'awalan "Syarat:" dibuang' => ['Syarat: WNI. Usia 21 tahun.', ['WNI.', 'Usia 21 tahun.']],
            'awalan "syarat :" huruf kecil dan spasi' => ["syarat : WNI\nUsia 21 tahun", ['WNI', 'Usia 21 tahun']],
            'hanya "Syarat:"' => ['Syarat:', []],
            'singkatan min., maks., s.d., No. bukan batas kalimat' => [
                'Usia min. 21 tahun. Pendidikan min. D3 atau setara. Usia maks. 40 tahun. Pengalaman kerja dll. minimal 3 tahun. Lulus uji s.d. Desember. Membawa KTP No. 12345 asli.',
                ['Usia min. 21 tahun.', 'Pendidikan min. D3 atau setara.', 'Usia maks. 40 tahun.', 'Pengalaman kerja dll. minimal 3 tahun.', 'Lulus uji s.d. Desember.', 'Membawa KTP No. 12345 asli.'],
            ],
            'singkatan di tengah kalimat dengan huruf besar sesudahnya tetap satu poin' => [
                'Pendidikan min. D3 semua jurusan.',
                ['Pendidikan min. D3 semua jurusan.'],
            ],
            'tanda tanya dan seru juga batas kalimat' => ['Siap ujian? Ya! Mulai sekarang.', ['Siap ujian?', 'Ya!', 'Mulai sekarang.']],
            'huruf kecil sesudah titik tidak memecah' => ['Usia 21 tahun. atau lebih', ['Usia 21 tahun. atau lebih']],
            'kalimat yang diawali angka jadi poin sendiri' => [
                'Memiliki ijazah S1. 3 tahun pengalaman kerja. Usia min. 21 tahun.',
                ['Memiliki ijazah S1.', '3 tahun pengalaman kerja.', 'Usia min. 21 tahun.'],
            ],
            'angka desimal, jam, dan harga tidak memecah' => [
                'IPK minimal 3.5 dari skala 4.00. Hadir pukul 08.00 WIB. Biaya Rp. 1.000.000 dibayar lunas.',
                ['IPK minimal 3.5 dari skala 4.00.', 'Hadir pukul 08.00 WIB.', 'Biaya Rp. 1.000.000 dibayar lunas.'],
            ],
            'singkatan yang lazim mengakhiri kalimat (th., SD., dll.) tidak menelan kalimat berikutnya' => [
                'Usia min. 21 th. Sehat jasmani dan rohani. Lulus SD. Lulus SMP. Guru, dosen, dll. Bersedia ikut uji.',
                ['Usia min. 21 th.', 'Sehat jasmani dan rohani.', 'Lulus SD.', 'Lulus SMP.', 'Guru, dosen, dll.', 'Bersedia ikut uji.'],
            ],
            'gelar dan huruf tunggal di akhir kalimat memecah' => [
                'Bergelar S.E. Bersedia ditempatkan. Lulusan S2 M.M. Pengalaman 3 tahun. SIM A. Atau SIM C.',
                ['Bergelar S.E.', 'Bersedia ditempatkan.', 'Lulusan S2 M.M.', 'Pengalaman 3 tahun.', 'SIM A.', 'Atau SIM C.'],
            ],
            'gelar depan dan alamat tetap satu poin (Dr., Jl., No.)' => [
                'Dr. Ahmad mengajar. Jl. Merdeka No. 5. KTP No. 12345 asli.',
                ['Dr. Ahmad mengajar.', 'Jl. Merdeka No. 5.', 'KTP No. 12345 asli.'],
            ],
            'tanda kutip dan kurung siku membuka kalimat' => [
                'Peserta wajib hadir. "Asesmen" dilakukan daring. (Sertifikat) wajib. [Lampiran] ok.',
                ['Peserta wajib hadir.', '"Asesmen" dilakukan daring.', '(Sertifikat) wajib.', '[Lampiran] ok.'],
            ],
            'nomor urut sebaris menjadi poin tanpa nomornya' => [
                'Syarat: 1. Punya KTP. 2. Punya NPWP. 3. Punya Ijazah.',
                ['Punya KTP.', 'Punya NPWP.', 'Punya Ijazah.'],
            ],
            'nomor urut sebaris tanpa awalan Syarat' => ['1. Punya KTP. 2) Punya NPWP. 3. Ijazah.', ['Punya KTP.', 'Punya NPWP.', 'Ijazah.']],
            'penanda daftar sendirian per baris dibuang' => ["-\n*\nWNI\n1.\n", ['WNI']],
            'poin tanpa huruf atau angka dibuang' => ['. ', []],
            'hanya tanda baca per baris' => ["- \n- \n...", []],
            'UTF-8 rusak tidak dipecah dan tidak error' => ["WNI min. 21 th. Sehat jasmani. \xC3\x28 lulus.", ["WNI min. 21 th. Sehat jasmani. \xC3\x28 lulus."]],
            'kalimat diawali kurung buka' => ['Lulus uji. (Bukti: sertifikat lama) Diterima.', ['Lulus uji.', '(Bukti: sertifikat lama) Diterima.']],
            'HTML tidak dieksekusi, hanya dikembalikan sebagai teks polos (view yang meng-escape)' => [
                '<img src=x onerror=alert(2)>',
                ['<img src=x onerror=alert(2)>'],
            ],
        ];
    }

    public function test_tidak_pernah_mengembalikan_poin_kosong(): void
    {
        foreach (['.', ' . ', '·', ' · · ', "\n\n", '• •', '- ', "-\n*\n", '...', "\0", '1.', 'Syarat: 1.'] as $teks) {
            $this->assertSame([], ProgramClaims::requirementItems($teks), 'Harus tidak ada poin dari: '.json_encode($teks));
        }
    }
}
