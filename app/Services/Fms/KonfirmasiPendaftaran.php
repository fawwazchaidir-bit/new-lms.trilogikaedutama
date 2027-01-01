<?php

namespace App\Services\Fms;

use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * L-8 email: data SIAP PAKAI untuk dua email L-8 (PendaftaranTerkonfirmasiMail, KwitansiSusulanMail). Objek ringan tanpa model Eloquent dan
 * tanpa DB: dibuat oleh pembangun di sisi LMS (dari transaksi + baris outbox + enrollment), dan dapat dibuat langsung oleh tes dan
 * harness pratinjau. Tidak membawa isi PDF (PDF dipegang Mailable di memori saja).
 *
 * Semua teks dibersihkan di sini (urutan byte tidak sah dibuang, spasi dirapikan, karakter kontrol dan pengatur arah tulisan dibuang),
 * jadi view tidak perlu membersihkan lagi dan versi teks polos aman dari baris baru yang disisipkan nama atau judul.
 */
final class KonfirmasiPendaftaran
{
    /** Nama berkas lampiran: dari nomor kwitansi, hanya [A-Za-z0-9._-]. Tidak pernah memuat nama pembeli. */
    public const AWALAN_BERKAS = 'Kwitansi-';

    public readonly string $nama;

    public readonly string $email;

    public readonly string $judul;

    /** @var list<array{judul: string, url: string, masaAkses: string}> */
    public readonly array $kelas;

    public readonly ?string $nomorKwitansi;

    /**
     * @param  list<array{judul: string, url: string, masaAkses: string}>  $kelas  minimal satu; url absolut (route('classroom.show')); masaAkses = NewEnrollmentNotification::accessLine()
     * @param  string|null  $nomorKwitansi  persis dari respons FMS (tidak divalidasi pola); null = belum ada (email konfirmasi tanpa lampiran)
     * @param  string  $metode  PaymentInvoiceNotification::labelFor($payment_type)
     * @param  int  $nominal  rupiah bulat
     * @param  bool  $akunBaru  akun dibuat checkout tamu (users.created_via = 'guest_checkout')
     */
    public function __construct(
        string $nama,
        string $email,
        string $judul,
        public readonly bool $bundel,
        array $kelas,
        public readonly string $mulaiUrl,
        ?string $nomorKwitansi,
        public readonly string $metode,
        public readonly int $nominal,
        public readonly CarbonInterface $dibayarPada,
        public readonly bool $akunBaru = false,
    ) {
        if ($kelas === []) {
            throw new InvalidArgumentException('Minimal satu kelas.');
        }

        $this->nama = self::bersih($nama) !== '' ? self::bersih($nama) : 'Peserta';
        $this->email = self::bersih($email);
        $this->judul = self::bersih($judul);
        $this->kelas = array_map(fn (array $k): array => [
            'judul' => self::bersih($k['judul']),
            'url' => $k['url'],
            'masaAkses' => self::bersih($k['masaAkses']),
        ], array_values($kelas));
        $nomor = $nomorKwitansi === null ? '' : self::bersih($nomorKwitansi);
        $this->nomorKwitansi = $nomor === '' ? null : $nomor;
    }

    /**
     * Rapikan teks bebas isi pengguna: byte UTF-8 tidak sah diganti (tanpa ini preg_replace mengembalikan null dan nama menjadi kosong
     * diam-diam), karakter kontrol (termasuk CR/LF) dan spasi beruntun dilipat menjadi satu spasi, dan pengatur arah tulisan
     * (U+202A sampai U+202E, U+2066 sampai U+2069) dibuang supaya nama tidak membalik urutan teks di sekitarnya.
     */
    public static function bersih(string $teks): string
    {
        $teks = (string) preg_replace('/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', mb_scrub($teks));

        return trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $teks));
    }

    public function nominalTeks(): string
    {
        return 'Rp '.number_format($this->nominal, 0, ',', '.');
    }

    /** Tanggal bayar dalam WIB: "12 Januari 2027, 09:41 WIB". */
    public function dibayarTeks(): string
    {
        return $this->dibayarPada->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i').' WIB';
    }

    /** Nama berkas aman dari nomor kwitansi, mis. Kwitansi-KW-LMS-2027-000123.pdf. Nomor kosong: Kwitansi.pdf. */
    public function namaBerkas(): string
    {
        $aman = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $this->nomorKwitansi), '-.');

        return $aman === '' ? 'Kwitansi.pdf' : self::AWALAN_BERKAS.mb_substr($aman, 0, 80).'.pdf';
    }

    /** Ukuran berkas yang ramah baca: "84 KB" atau "1,2 MB". */
    public static function ukuranTeks(int $byte): string
    {
        return $byte >= 1048576
            ? number_format($byte / 1048576, 1, ',', '.').' MB'
            : max(1, (int) round($byte / 1024)).' KB';
    }

    /**
     * Variabel view (kontrak templat). $pdfByte = ukuran lampiran, null = tanpa lampiran.
     *
     * @return array<string, mixed>
     */
    public function dataTampilan(?int $pdfByte): array
    {
        return [
            'nama' => $this->nama,
            'email' => $this->email,
            'judul' => $this->judul,
            'bundel' => $this->bundel,
            'kelas' => $this->kelas,
            'mulaiUrl' => $this->mulaiUrl,
            'nomorKwitansi' => $this->nomorKwitansi,
            'metode' => $this->metode,
            'nominal' => $this->nominalTeks(),
            'dibayar' => $this->dibayarTeks(),
            'akunBaru' => $this->akunBaru,
            'lampiran' => $pdfByte === null ? null : ['nama' => $this->namaBerkas(), 'ukuran' => self::ukuranTeks($pdfByte)],
        ];
    }
}
