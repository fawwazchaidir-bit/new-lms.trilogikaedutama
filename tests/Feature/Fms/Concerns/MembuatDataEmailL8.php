<?php

namespace Tests\Feature\Fms\Concerns;

use App\Mail\KwitansiSusulanMail;
use App\Mail\PendaftaranTerkonfirmasiMail;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\PaymentInvoiceNotification;
use App\Services\Fms\KonfirmasiPendaftaran;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Email;

/**
 * L-8 email: pembuat data siap pakai untuk dua email L-8 (PendaftaranTerkonfirmasiMail, KwitansiSusulanMail). Tanpa DB dan tanpa model
 * Eloquent (DTO KonfirmasiPendaftaran memang objek ringan), jadi dipakai tes email DAN harness pratinjau docs/paket-e/harness-l8/render-l8.php
 * (di sana lewat kelas anonim: `new class { use MembuatDataEmailL8; }` lalu pemanggilan statis).
 *
 * Nilai contoh memakai domain contoh.test. PDF di sini tiruan HANYA untuk menguji lampiran dan tampilan ukuran; PDF sah untuk uji perintah
 * pengirim ada di trait FakesFmsReceiptPdf milik tes backend.
 */
trait MembuatDataEmailL8
{
    /** Waktu bayar contoh: 12 Januari 2027 pukul 09.41 WIB. */
    public static function waktuBayarContoh(): Carbon
    {
        return Carbon::parse('2027-01-12 02:41:00', 'UTC');
    }

    /** Kalimat masa akses contoh: berbatas, dapat diperpanjang di LMS (kalimat asli accessLine). */
    public static function aksesContoh(): string
    {
        return NewEnrollmentNotification::accessLine(Carbon::parse('2028-01-12 16:59:00', 'UTC'), true);
    }

    /** PDF tiruan (bukan dokumen sah): awalan %PDF, isi pengisi, akhiran %%EOF; ukuran bisa diatur untuk uji tampilan "84 KB". */
    public static function pdfContoh(int $pengisi = 86000, string $tanda = ''): string
    {
        return "%PDF-1.4\n".($tanda !== '' ? "% {$tanda}\n" : '').str_repeat('0', $pengisi)."\n%%EOF";
    }

    /**
     * Satu kelas, akun lama, nomor kwitansi ada. $o menimpa: nama, email, judul, nomor (boleh null), metode, nominal, akunBaru, dibayar,
     * masaAkses, url.
     *
     * @param  array<string, mixed>  $o
     */
    public static function kelasTunggal(array $o = []): KonfirmasiPendaftaran
    {
        $judul = $o['judul'] ?? 'Teknik Fasilitasi Pelatihan yang Efektif';
        $url = $o['url'] ?? route('classroom.show', ['course' => 'teknik-fasilitasi']);

        return new KonfirmasiPendaftaran(
            nama: $o['nama'] ?? 'Rina Kusumawardani',
            email: $o['email'] ?? 'rina.kusumawardani@contoh.test',
            judul: $judul,
            bundel: false,
            kelas: [['judul' => $judul, 'url' => $url, 'masaAkses' => $o['masaAkses'] ?? self::aksesContoh()]],
            mulaiUrl: $url,
            nomorKwitansi: array_key_exists('nomor', $o) ? $o['nomor'] : 'KW-LMS-2027-000123',
            metode: $o['metode'] ?? PaymentInvoiceNotification::labelFor('bank_transfer'),
            nominal: $o['nominal'] ?? 1250000,
            dibayarPada: $o['dibayar'] ?? self::waktuBayarContoh(),
            akunBaru: $o['akunBaru'] ?? false,
        );
    }

    /**
     * Pembeli tamu baru yang kwitansinya belum ada (email konfirmasi tanpa lampiran).
     *
     * @param  array<string, mixed>  $o
     */
    public static function tanpaNomor(array $o = []): KonfirmasiPendaftaran
    {
        return self::kelasTunggal($o + [
            'nama' => 'Bagas Pratama',
            'email' => 'bagas.pratama@contoh.test',
            'nomor' => null,
            'metode' => PaymentInvoiceNotification::labelFor('qris'),
            'akunBaru' => true,
        ]);
    }

    /**
     * Paket berisi $n kelas (judul paket "Paket Trainer Profesional"). Kelas kedua memakai kalimat masa akses tanpa batas dan tidak dapat
     * diperpanjang, supaya tiga kalimat accessLine() muncul di contoh.
     *
     * @param  array<string, mixed>  $o
     */
    public static function paket(int $n = 3, array $o = []): KonfirmasiPendaftaran
    {
        $kelas = [];
        for ($i = 1; $i <= $n; $i++) {
            $kelas[] = [
                'judul' => $i === 1 ? 'Teknik Fasilitasi Pelatihan yang Efektif' : ($i === 2 ? 'Merancang Kurikulum Pelatihan Berbasis Kompetensi' : "Kelas ke-$i dalam paket dengan judul yang cukup panjang untuk menguji pembungkusan baris"),
                'url' => route('classroom.show', ['course' => "kelas-$i"]),
                'masaAkses' => $i === 2 ? NewEnrollmentNotification::accessLine(null, false) : self::aksesContoh(),
            ];
        }

        return new KonfirmasiPendaftaran(
            nama: $o['nama'] ?? 'Siti Nurhaliza',
            email: $o['email'] ?? 'siti.nurhaliza@contoh.test',
            judul: $o['judul'] ?? 'Paket Trainer Profesional',
            bundel: true,
            kelas: $kelas,
            mulaiUrl: $kelas[0]['url'],
            nomorKwitansi: array_key_exists('nomor', $o) ? $o['nomor'] : 'KW-LMS-2027-000124',
            metode: $o['metode'] ?? PaymentInvoiceNotification::labelFor('credit_card'),
            nominal: $o['nominal'] ?? 3450000,
            dibayarPada: $o['dibayar'] ?? self::waktuBayarContoh(),
            akunBaru: $o['akunBaru'] ?? false,
        );
    }

    /**
     * Kirim lewat pengirim `array` (bukan Mail::fake) lalu kembalikan pesan MIME akhir, supaya tes memeriksa apa yang SUNGGUH akan keluar
     * (lampiran, bagian teks dan HTML, header), bukan hanya objek Mailable. Hanya untuk tes (butuh MAIL_MAILER=array, bawaan phpunit.xml).
     */
    protected function kirimKeArray(Mailable $mail, string $kepada = 'rina.kusumawardani@contoh.test'): Email
    {
        Mail::mailer('array')->to($kepada)->send($mail);

        $pesan = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $pesan);

        return $pesan;
    }

    /** Teks polos sebuah Mailable, seperti yang diterima pembeli (bagian text/plain pesan akhir). */
    protected function teksPolos(Mailable $mail): string
    {
        return (string) $this->kirimKeArray($mail)->getTextBody();
    }

    /**
     * Penyedia data: nama keempat bentuk surat contoh (konfirmasi dengan lampiran, tanpa lampiran, kwitansi susulan, paket 40 kelas).
     *
     * @return array<string, array{string}>
     */
    public static function bentukSurat(): array
    {
        return [
            'konfirmasi dengan lampiran' => ['konfirmasi-lampiran'],
            'konfirmasi tanpa lampiran' => ['konfirmasi-tanpa-lampiran'],
            'kwitansi susulan' => ['kwitansi-susulan'],
            'konfirmasi paket 40 kelas' => ['konfirmasi-paket-40'],
        ];
    }

    protected function suratContoh(string $bentuk): Mailable
    {
        return match ($bentuk) {
            'konfirmasi-lampiran' => new PendaftaranTerkonfirmasiMail(self::kelasTunggal(), self::pdfContoh()),
            'konfirmasi-tanpa-lampiran' => new PendaftaranTerkonfirmasiMail(self::tanpaNomor(), null),
            'kwitansi-susulan' => new KwitansiSusulanMail(self::kelasTunggal(), self::pdfContoh()),
            'konfirmasi-paket-40' => new PendaftaranTerkonfirmasiMail(self::paket(40), self::pdfContoh()),
        };
    }

    /**
     * Keadaan produksi untuk tes tampilan: APP_URL https (AppServiceProvider::forceCanonicalUrl dilewati di tes karena APP_URL bawaan
     * http://localhost, jadi dipasang manual), gambar dari asset(), WhatsApp admin terisi, tautan sosial mati (bawaan).
     */
    protected function pasangLingkunganEmail(): void
    {
        config([
            'app.url' => 'https://lms.contoh.test',
            'email_brand.aset_url' => null,
            'email_brand.sosial_tampil' => false,
            'program_pages.admin_whatsapp' => '6285701246319',
        ]);
        URL::forceRootUrl('https://lms.contoh.test');
        URL::forceScheme('https');
    }

    protected function lepasLingkunganEmail(): void
    {
        URL::forceRootUrl(null);
        URL::forceScheme(null);
    }

    /** HTML hasil render sebuah Mailable (tanpa mengirim). */
    protected function htmlSurat(Mailable $mail): string
    {
        return $mail->render();
    }

    /** Teks yang terbaca peserta dari HTML: kepala dokumen dibuang, tag dibuang, entitas diterjemahkan, spasi dilipat. */
    protected function teksTerbaca(string $html): string
    {
        $tanpaKepala = (string) preg_replace('#<head>.*?</head>#s', '', $html);
        $tanpaPraHeader = (string) preg_replace('#<div style="display:none;[^>]*>.*?</div>#s', '', $tanpaKepala);

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($tanpaPraHeader), ENT_QUOTES | ENT_HTML5)));
    }
}
