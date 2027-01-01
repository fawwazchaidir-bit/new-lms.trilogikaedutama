<?php

namespace App\Support;

/**
 * L-8 email: pembantu kecil untuk layout email bermerek (emails.layout.brand dan emails.fms.*). Hanya membaca config('email_brand')
 * dan config('program_pages.admin_whatsapp'), tanpa DB dan tanpa jaringan, supaya view dapat dirender di harness pratinjau.
 */
final class EmailBrand
{
    /** Nama berkas gambar email di public/img/email (hasil ubah ukuran dari logo milik repo; lihat docs/paket-e/L8E-EMAIL-KONFIRMASI-KWITANSI-FMS.md). */
    public const BERKAS_ASET = ['logo-trilogika.png', 'centang-lunas.png', 'ikon-pdf.png'];

    /**
     * URL absolut sebuah gambar email. Bawaan asset('img/email/...') berbasis APP_URL (di CLI/cron juga: AppServiceProvider::forceCanonicalUrl
     * memaksa akar APP_URL); config('email_brand.aset_url') menimpanya (dipakai harness pratinjau dengan jalur relatif).
     */
    public static function aset(string $berkas): string
    {
        $dasar = (string) config('email_brand.aset_url');

        return rtrim($dasar !== '' ? $dasar : asset('img/email'), '/').'/'.ltrim($berkas, '/');
    }

    /**
     * Tahun hak cipta di footer (HTML dan teks polos). Dihitung saat surat dirender, jadi surat yang dikirim sejak 1 Januari 2027 tertulis
     * 2027 dan tahun berikutnya berganti sendiri tanpa sunting berkas. Memakai WIB, zona yang sama dengan semua tanggal di isi surat
     * (KonfirmasiPendaftaran::dibayarTeks), bukan zona server: APP_TIMEZONE bawaan .env.example adalah UTC, yang akan menahan footer
     * di tahun lama selama tujuh jam pertama tahun baru WIB. now() (bukan date()) supaya dapat dibekukan di tes dengan Carbon::setTestNow.
     */
    public static function tahun(): int
    {
        return now('Asia/Jakarta')->year;
    }

    /**
     * Nomor WhatsApp untuk tampilan, DIAMBIL dari sumber yang sama dengan tautannya (ProgramContent::whatsappUrl, ADMIN_WHATSAPP), supaya teks
     * dan tautan tidak pernah beda nomor. null bila ADMIN_WHATSAPP kosong (baris disembunyikan, tanpa nomor tiruan).
     * Contoh: 6285701246319 menjadi "+62 857 0124 6319".
     */
    public static function whatsappTampil(): ?string
    {
        $digit = preg_replace('/\D+/', '', (string) config('program_pages.admin_whatsapp'));

        if ($digit === null || $digit === '') {
            return null;
        }

        return preg_match('/^62(\d{3})(\d{4})(\d{3,})$/', $digit, $m) === 1 ? "+62 {$m[1]} {$m[2]} {$m[3]}" : '+'.$digit;
    }
}
