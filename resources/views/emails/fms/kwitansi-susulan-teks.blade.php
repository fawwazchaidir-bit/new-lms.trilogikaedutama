{{-- Versi teks polos email kwitansi susulan. Lihat catatan {!! !!} di pendaftaran-terkonfirmasi-teks. --}}
KWITANSI ANDA SUDAH TERBIT
{!! config('email_brand.nama') !!}

Yth. {!! $nama !!}, kwitansi resmi untuk pembayaran Anda @if ($bundel)atas {{ count($kelas) }} kelas ({!! $judul !!})@else{!! 'di kelas '.$judul !!}@endif sudah terbit dan terlampir dalam format PDF pada email ini. Mohon simpan sebagai bukti pembayaran.

Nomor kwitansi: {!! $nomorKwitansi !!}
Berkas: {!! $lampiran['nama'] !!} ({!! $lampiran['ukuran'] !!})

BUTUH BANTUAN?
Tim kami siap membantu. Sebutkan nomor kwitansi {!! $nomorKwitansi !!} saat menghubungi kami.

@if (! empty(config('email_brand.email_bantuan')))
Email: {!! config('email_brand.email_bantuan') !!}
@endif
@if (\App\Support\ProgramContent::whatsappUrl() !== null)
WhatsApp: {!! \App\Support\EmailBrand::whatsappTampil() !!} ({!! \App\Support\ProgramContent::whatsappUrl() !!})
@endif
@if (! empty(config('email_brand.jam_layanan')))
Jam layanan: {!! config('email_brand.jam_layanan') !!}
@endif

Salam,
Tim Trilogika Edutama

--
Email ini dikirim otomatis karena kwitansi resmi untuk pembayaran Anda di LMS {!! config('email_brand.nama') !!} sudah terbit. Kami tidak pernah meminta kata sandi, kode OTP, atau data kartu lewat email. Email ini memuat data pembayaran Anda, jadi mohon tidak meneruskannya kepada orang lain.
{!! config('email_brand.nama') !!}
@if (! empty(config('email_brand.alamat')))
{!! config('email_brand.alamat') !!}
@endif
(c) {{ \App\Support\EmailBrand::tahun() }} {!! config('email_brand.nama') !!}. Semua hak dilindungi.
