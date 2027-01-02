@extends('emails.layout.brand')

{{-- L-8: email "Pendaftaran Anda terkonfirmasi" (App\Mail\PendaftaranTerkonfirmasiMail). Tampilan murni: semua nilai SUDAH JADI dari Mailable
     (rupiah, tanggal WIB, label metode, kalimat masa akses), tidak ada kueri atau format di sini. Semua lewat {{ }} (di-escape).
     Variabel: $nama, $email, $judul, $bundel, $kelas[{judul,url,masaAkses}], $mulaiUrl, $nomorKwitansi (null = menyusul), $metode, $nominal,
     $dibayar, $akunBaru, $lampiran (null atau {nama, ukuran}). --}}

@section('judul', 'Pendaftaran terkonfirmasi – '.$judul)

@section('preheader')
    @if ($lampiran !== null)
        Pembayaran diterima. Akses {{ $bundel ? count($kelas).' kelas' : 'kelas' }} {{ $bundel ? '('.$judul.')' : $judul }} sudah aktif dan kwitansi resmi terlampir.
    @else
        Pembayaran diterima. Akses {{ $bundel ? count($kelas).' kelas' : 'kelas' }} {{ $bundel ? '('.$judul.')' : $judul }} sudah aktif; kwitansi resmi menyusul.
    @endif
@endsection

@section('label', 'Konfirmasi')

@section('content')
    {{-- Hero --}}
    <tr>
        <td class="px bg-hero" align="center" bgcolor="#102C46" style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;background-color:#102C46;background-image:linear-gradient(160deg,#17405F 0%,#102C46 60%,#0D2339 100%);padding:42px 40px 40px;">
            <img src="{{ \App\Support\EmailBrand::aset('centang-lunas.png') }}" width="56" height="56" alt="" style="display:block;margin:0 auto 18px;width:56px;height:56px;border:0;">
            <div style="font-size:12px;line-height:16px;font-weight:700;letter-spacing:0.14em;text-transform:uppercase;color:#8FE3B0;" class="t-lencana">Pembayaran lunas</div>
            <h1 class="judul" style="margin:10px 0 0;font-size:30px;line-height:38px;font-weight:700;color:#FFFFFF;">Pendaftaran Anda terkonfirmasi</h1>
            <div style="margin:14px auto 0;max-width:440px;font-size:16px;line-height:24px;color:#C9D6E4;">{{ $judul }}</div>
        </td>
    </tr>

    {{-- Pembuka --}}
    <tr>
        <td class="px bg-kartu" style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;background-color:#FFFFFF;padding:36px 40px 8px;">
            <p class="t-isi" style="margin:0;font-size:16px;line-height:26px;color:#263347;">
                Yth. <strong class="t-utama" style="color:#0F1A2B;">{{ $nama }}</strong>, terima kasih. Pembayaran Anda sudah kami terima dan Anda resmi terdaftar di
                @if ($bundel)
                    {{ count($kelas) }} kelas (<strong class="t-utama" style="color:#0F1A2B;">{{ $judul }}</strong>).
                @else
                    kelas <strong class="t-utama" style="color:#0F1A2B;">{{ $judul }}</strong>.
                @endif
            </p>
        </td>
    </tr>

    {{-- Kartu rincian --}}
    <tr>
        <td class="px bg-kartu" style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;background-color:#FFFFFF;padding:22px 40px 6px;">
            <table role="presentation" class="bg-lembut gr" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#F6F8FA;border:1px solid #D8DEE5;border-radius:12px;border-collapse:separate;">
                <tr>
                    <td style="padding:16px 22px 12px;">
                        <div class="t-redup" style="font-size:12px;line-height:16px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#596474;">Rincian pendaftaran</div>
                    </td>
                </tr>

                <tr>
                    <td class="gr" style="padding:13px 22px;border-top:1px solid #E3E8EE;">
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr>
                            <td class="tumpuk lbl t-redup" width="36%" valign="top" style="width:36%;font-size:14px;line-height:22px;color:#596474;padding-right:8px;overflow-wrap:normal;word-break:normal;">{{ $bundel ? 'Paket' : 'Kelas' }}</td>
                            <td class="tumpuk t-utama" valign="top" style="font-size:15px;line-height:22px;font-weight:700;color:#0F1A2B;">{{ $judul }}</td>
                        </tr></table>
                    </td>
                </tr>

                <tr>
                    <td class="gr" style="padding:13px 22px;border-top:1px solid #E3E8EE;">
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr>
                            <td class="tumpuk lbl t-redup" width="36%" valign="top" style="width:36%;font-size:14px;line-height:22px;color:#596474;padding-right:8px;overflow-wrap:normal;word-break:normal;">Status kepesertaan</td>
                            <td class="tumpuk" valign="top" style="font-size:14px;line-height:22px;">
                                <span class="bg-lencana t-lencana" style="display:inline-block;background-color:#E6F5EC;color:#14673A;border:1px solid #B7DFC6;border-radius:14px;padding:2px 10px;font-size:14px;line-height:22px;font-weight:700;">Terkonfirmasi – lunas</span>
                            </td>
                        </tr></table>
                    </td>
                </tr>

                @if ($bundel)
                    <tr>
                        <td class="gr" style="padding:13px 22px;border-top:1px solid #E3E8EE;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr>
                                <td class="tumpuk lbl t-redup" width="36%" valign="top" style="width:36%;font-size:14px;line-height:22px;color:#596474;padding-right:8px;overflow-wrap:normal;word-break:normal;">Kelas dalam paket</td>
                                <td class="tumpuk" valign="top" style="font-size:14px;line-height:22px;">
                                    @foreach ($kelas as $item)
                                        <div style="{{ $loop->first ? '' : 'padding-top:12px;' }}">
                                            <a href="{{ $item['url'] }}" class="t-tautan" style="font-size:15px;line-height:22px;font-weight:700;color:#8C1C1C;text-decoration:underline;">{{ $item['judul'] }}</a>
                                            <div class="t-redup" style="font-size:13px;line-height:19px;color:#596474;">{{ $item['masaAkses'] }}</div>
                                        </div>
                                    @endforeach
                                </td>
                            </tr></table>
                        </td>
                    </tr>
                @else
                    <tr>
                        <td class="gr" style="padding:13px 22px;border-top:1px solid #E3E8EE;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr>
                                <td class="tumpuk lbl t-redup" width="36%" valign="top" style="width:36%;font-size:14px;line-height:22px;color:#596474;padding-right:8px;overflow-wrap:normal;word-break:normal;">Masa akses</td>
                                <td class="tumpuk t-isi" valign="top" style="font-size:14px;line-height:22px;color:#263347;">{{ $kelas[0]['masaAkses'] }}</td>
                            </tr></table>
                        </td>
                    </tr>
                @endif

                <tr>
                    <td class="gr" style="padding:13px 22px;border-top:1px solid #E3E8EE;">
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr>
                            <td class="tumpuk lbl t-redup" width="36%" valign="top" style="width:36%;font-size:14px;line-height:22px;color:#596474;padding-right:8px;overflow-wrap:normal;word-break:normal;">Nomor kwitansi</td>
                            @if ($nomorKwitansi !== null)
                                <td class="tumpuk t-utama" valign="top" style="font-family:Consolas,'Courier New',monospace;font-size:15px;line-height:22px;font-weight:700;color:#0F1A2B;">{{ $nomorKwitansi }}</td>
                            @else
                                <td class="tumpuk t-isi" valign="top" style="font-size:14px;line-height:22px;color:#263347;">Menyusul, tertera pada kwitansi resmi</td>
                            @endif
                        </tr></table>
                    </td>
                </tr>

                <tr>
                    <td class="gr" style="padding:13px 22px;border-top:1px solid #E3E8EE;">
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr>
                            <td class="tumpuk lbl t-redup" width="36%" valign="top" style="width:36%;font-size:14px;line-height:22px;color:#596474;padding-right:8px;overflow-wrap:normal;word-break:normal;">Metode pembayaran</td>
                            <td class="tumpuk t-isi" valign="top" style="font-size:14px;line-height:22px;color:#263347;">{{ $metode }}</td>
                        </tr></table>
                    </td>
                </tr>

                <tr>
                    <td class="gr" style="padding:13px 22px;border-top:1px solid #E3E8EE;">
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr>
                            <td class="tumpuk lbl t-redup" width="36%" valign="middle" style="width:36%;font-size:14px;line-height:22px;color:#596474;padding-right:8px;overflow-wrap:normal;word-break:normal;">Nominal</td>
                            <td class="tumpuk t-merek" valign="middle" style="font-size:22px;line-height:28px;font-weight:700;color:#8C1C1C;">{{ $nominal }}</td>
                        </tr></table>
                    </td>
                </tr>

                <tr>
                    <td class="gr" style="padding:13px 22px 16px;border-top:1px solid #E3E8EE;">
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr>
                            <td class="tumpuk lbl t-redup" width="36%" valign="top" style="width:36%;font-size:14px;line-height:22px;color:#596474;padding-right:8px;overflow-wrap:normal;word-break:normal;">Tanggal pembayaran</td>
                            <td class="tumpuk t-isi" valign="top" style="font-size:14px;line-height:22px;color:#263347;">{{ $dibayar }}</td>
                        </tr></table>
                    </td>
                </tr>
            </table>
        </td>
    </tr>

    {{-- Tombol --}}
    <tr>
        <td class="px bg-kartu" align="center" style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;background-color:#FFFFFF;padding:30px 40px 6px;">
            @include('emails.brand.tombol', ['url' => $mulaiUrl, 'label' => 'Mulai belajar'])
            <p class="t-redup rata-hp" style="margin:14px 0 0;font-size:13px;line-height:20px;color:#596474;">
                Tombol tidak berfungsi? Salin tautan ini ke peramban Anda:<br>
                <a href="{{ $mulaiUrl }}" class="t-tautan" style="color:#8C1C1C;text-decoration:underline;word-break:break-all;">{{ $mulaiUrl }}</a>
            </p>
        </td>
    </tr>

    {{-- Petunjuk masuk: teks tetap dengan tautan ke halaman masuk dan lupa kata sandi, TANPA tautan token (tautan atur kata sandi hanya dikirim jalur resminya, GuestAccountService). --}}
    <tr>
        <td class="px bg-kartu" style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;background-color:#FFFFFF;padding:24px 40px 6px;">
            <table role="presentation" class="bg-lembut bd-aksen" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#F6F8FA;border-left:4px solid #102C46;border-radius:0 10px 10px 0;">
                <tr>
                    <td style="padding:16px 20px;">
                        <div class="t-utama" style="font-size:15px;line-height:22px;font-weight:700;color:#0F1A2B;">Cara masuk ke kelas</div>
                        <p class="t-isi" style="margin:6px 0 0;font-size:14px;line-height:22px;color:#263347;">
                            @if ($akunBaru)
                                Akun LMS Anda dibuat otomatis saat pendaftaran dengan email <strong>{{ $email }}</strong>. Buat kata sandi lewat tautan di email &ldquo;Atur Kata Sandi Akun Baru&rdquo; yang kami kirim sebelumnya (periksa juga folder spam). Tautannya sudah tidak berlaku? Pilih <a href="{{ route('password.request') }}" class="t-tautan" style="color:#8C1C1C;font-weight:700;text-decoration:underline;">&ldquo;Lupa Kata Sandi?&rdquo;</a> di <a href="{{ route('login') }}" class="t-tautan" style="color:#8C1C1C;font-weight:700;text-decoration:underline;">halaman masuk</a>.
                            @else
                                Masuk ke LMS dengan email <strong>{{ $email }}</strong> dan kata sandi Anda. Lupa kata sandi? Pilih <a href="{{ route('password.request') }}" class="t-tautan" style="color:#8C1C1C;font-weight:700;text-decoration:underline;">&ldquo;Lupa Kata Sandi?&rdquo;</a> di <a href="{{ route('login') }}" class="t-tautan" style="color:#8C1C1C;font-weight:700;text-decoration:underline;">halaman masuk</a>.
                            @endif
                        </p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>

    {{-- Lampiran --}}
    <tr>
        <td class="px bg-kartu" style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;background-color:#FFFFFF;padding:26px 40px 6px;">
            <p class="t-isi" style="margin:0 0 12px;font-size:15px;line-height:24px;color:#263347;">
                @if ($lampiran !== null)
                    Kwitansi resmi terlampir dalam format PDF. Mohon simpan sebagai bukti pembayaran.
                @else
                    Kwitansi resmi akan kami kirim dalam email terpisah.
                @endif
            </p>
            <table role="presentation" class="bg-lembut gr" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#F6F8FA;border:1px solid #D8DEE5;border-radius:12px;border-collapse:separate;">
                <tr>
                    <td width="72" valign="middle" style="width:72px;padding:14px 0 14px 16px;">
                        <table role="presentation" cellspacing="0" cellpadding="0" border="0"><tr>
                            <td class="bg-ubin" style="background-color:#FFFFFF;border-radius:10px;padding:5px;border:1px solid #E3E8EE;">
                                <img src="{{ \App\Support\EmailBrand::aset('ikon-pdf.png') }}" width="44" height="44" alt="Berkas PDF" style="display:block;width:44px;height:44px;border:0;font-size:12px;color:#8C1C1C;">
                            </td>
                        </tr></table>
                    </td>
                    <td valign="middle" style="padding:14px 18px 14px 14px;">
                        @if ($lampiran !== null)
                            <div class="t-utama" style="font-size:15px;line-height:21px;font-weight:700;color:#0F1A2B;overflow-wrap:anywhere;word-break:break-word;">{{ $lampiran['nama'] }}</div>
                            <div class="t-redup" style="font-size:13px;line-height:19px;color:#596474;">Dokumen PDF &middot; {{ $lampiran['ukuran'] }}</div>
                        @else
                            <div class="t-utama" style="font-size:15px;line-height:21px;font-weight:700;color:#0F1A2B;">Kwitansi resmi</div>
                            <div style="padding-top:4px;"><span style="display:inline-block;background-color:#FFF1CC;color:#6B4400;border:1px solid #F0D58A;border-radius:999px;padding:1px 10px;font-size:13px;line-height:20px;font-weight:700;">Menyusul</span></div>
                        @endif
                    </td>
                </tr>
            </table>
        </td>
    </tr>

    {{-- Bantuan --}}
    <tr>
        <td class="px bg-kartu" style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;background-color:#FFFFFF;padding:26px 40px 8px;">
            @include('emails.brand.bantuan', ['nomorKwitansi' => $nomorKwitansi])
        </td>
    </tr>

    {{-- Penutup --}}
    <tr>
        <td class="px bg-kartu" style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;background-color:#FFFFFF;padding:18px 40px 38px;">
            <p class="t-isi" style="margin:0;font-size:16px;line-height:26px;color:#263347;">Salam,<br><strong class="t-utama" style="color:#0F1A2B;">Tim Trilogika Edutama</strong></p>
        </td>
    </tr>
@endsection

@section('alasan')
    Email ini dikirim otomatis karena Anda menyelesaikan pembayaran di LMS {{ config('email_brand.nama') }}.
@endsection
