{{-- Versi teks polos (multipart/alternative) email L-8. {!! !!} DISENGAJA: di teks polos "{{ }}" mengubah & menjadi &amp; yang terbaca
     peserta apa adanya. Aman karena bukan HTML; Mailable membersihkan karakter kontrol dan baris baru dari nilai pengguna sebelum sampai sini. --}}
PENDAFTARAN ANDA TERKONFIRMASI
{!! config('email_brand.nama') !!}

Yth. {!! $nama !!}, terima kasih. Pembayaran Anda sudah kami terima dan Anda resmi terdaftar di @if ($bundel){{ count($kelas) }} kelas ({!! $judul !!})@else{!! 'kelas '.$judul !!}@endif.

RINCIAN PENDAFTARAN
{{ $bundel ? 'Paket' : 'Kelas' }}: {!! $judul !!}
Status kepesertaan: Terkonfirmasi – lunas
@if ($bundel)
Kelas dalam paket:
@foreach ($kelas as $item)
  - {!! $item['judul'] !!}
    {!! $item['masaAkses'] !!}
    {!! $item['url'] !!}
@endforeach
@else
Masa akses: {!! $kelas[0]['masaAkses'] !!}
@endif
Nomor kwitansi: {!! $nomorKwitansi ?? 'Menyusul, tertera pada kwitansi resmi' !!}
Metode pembayaran: {!! $metode !!}
Nominal: {!! $nominal !!}
Tanggal pembayaran: {!! $dibayar !!}

MULAI BELAJAR
{!! $mulaiUrl !!}

CARA MASUK KE KELAS
@if ($akunBaru)
Akun LMS Anda dibuat otomatis saat pendaftaran dengan email {!! $email !!}. Buat kata sandi lewat tautan di email "Atur Kata Sandi Akun Baru" yang kami kirim sebelumnya (periksa juga folder spam). Tautannya sudah tidak berlaku? Pilih "Lupa Kata Sandi?" di halaman masuk.
@else
Masuk ke LMS dengan email {!! $email !!} dan kata sandi Anda. Lupa kata sandi? Pilih "Lupa Kata Sandi?" di halaman masuk.
@endif
Halaman masuk: {!! route('login') !!}
Lupa kata sandi: {!! route('password.request') !!}

KWITANSI
@if ($lampiran !== null)
Kwitansi resmi terlampir dalam format PDF. Mohon simpan sebagai bukti pembayaran.
Berkas: {!! $lampiran['nama'] !!} ({!! $lampiran['ukuran'] !!})
@else
Kwitansi resmi akan kami kirim dalam email terpisah.
@endif

BUTUH BANTUAN?
Tim kami siap membantu.@if ($nomorKwitansi !== null) Sebutkan nomor kwitansi {!! $nomorKwitansi !!} saat menghubungi kami.@endif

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
Email ini dikirim otomatis karena Anda menyelesaikan pembayaran di LMS {!! config('email_brand.nama') !!}. Kami tidak pernah meminta kata sandi, kode OTP, atau data kartu lewat email. Email ini memuat data pembayaran Anda, jadi mohon tidak meneruskannya kepada orang lain.
{!! config('email_brand.nama') !!}
@if (! empty(config('email_brand.alamat')))
{!! config('email_brand.alamat') !!}
@endif
(c) {{ \App\Support\EmailBrand::tahun() }} {!! config('email_brand.nama') !!}. Semua hak dilindungi.
