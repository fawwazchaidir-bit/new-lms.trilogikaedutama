{{-- L-8: layout email BERMEREK, khusus dua email L-8 (emails.fms.*). TIDAK menggantikan emails.layout.base (email lain tidak berubah).
     Aturan rancangan (lihat docs/paket-e/L8E-EMAIL-KONFIRMASI-KWITANSI-FMS.md): HTML tabel (role=presentation), semua gaya penting INLINE (Gmail untuk akun non-Google
     membuang <style>), <style> hanya untuk peningkatan (responsif <=480 px, mode gelap). Tanpa flex/grid/position/float/script/link css/@import/SVG/font web.
     Semua nilai dari pengguna lewat {{ }} (di-escape). Nama lembaga dan kontak dari config('email_brand'), BUKAN dari APP_NAME.
     Section: judul (judul tab), preheader, label (pil kecil di header), content, alasan (kalimat "mengapa email ini dikirim").
     Muat di layar sempit TANPA <style> (tinjauan ronde 2, RE-2 sampai RE-7): tabel pembungkus membawa overflow-wrap:anywhere dan word-break:break-word
     (diwariskan ke semua isi, jadi email, nomor kwitansi, dan judul satu kata tidak melebarkan email); tidak ada nowrap atau min-width pada data;
     lencana header hanya tampil di layar lebar; tautan footer menumpuk di HP.
     PERHATIAN pemindai Tailwind: tailwind.config.js memindai resources/views/**/*.blade.php. Nilai CSS yang kebetulan juga nama kelas utilitas Tailwind
     (mis. nilai untuk garis tepi fokus atau tampilan sel tabel) menambah aturan baru ke public/build bila ditulis dengan spasi sesudah titik dua, dan
     JANGAN menulis kata itu sebagai teks biasa di komentar. Tulis tanpa spasi, persis seperti yang sudah ada di bawah; tes EmailL8LintStatisTest menjaganya
     dan docs/paket-e/L8E-EMAIL-KONFIRMASI-KWITANSI-FMS.md memuat buktinya (build segar identik dengan public/build). --}}
@php
    $b = config('email_brand');
    $merek = $b['warna']['merek'];
    $navy = $b['warna']['navy'];
@endphp
<!DOCTYPE html>
<html lang="id" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>@yield('judul')</title>
    <!--[if mso]><xml><o:OfficeDocumentSettings><o:AllowPNG/><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml><![endif]-->
    <style>
        :root { color-scheme: light dark; supported-color-schemes: light dark; }
        body, table, td, a { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        body, table, td, p, div, span, a, strong, h1 { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Helvetica, Arial, sans-serif; }
        table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
        img { -ms-interpolation-mode: bicubic; border: 0; outline:none; text-decoration: none; }
        a[x-apple-data-detectors] { color: inherit !important; text-decoration: none !important; }
        u + #isi a { color: inherit; }

        @media screen and (max-width: 480px) {
            .wadah { width: 100% !important; }
            .px { padding-left: 20px !important; padding-right: 20px !important; }
            .judul { font-size: 26px !important; line-height: 33px !important; }
            .tumpuk { display: block !important; width: 100% !important; }
            .lbl { padding-bottom: 2px !important; }
            .bt-lbl { padding-right: 0 !important; padding-top: 8px !important; padding-bottom: 0 !important; }
            .tbl-penuh { width: 100% !important; max-width: none !important; }
            .kaki-blok { display: block !important; }
            .kaki-sep { display: none !important; }
            .tombol-penuh { display: block !important; padding-left: 0 !important; padding-right: 0 !important; }
            .rata-hp { text-align: center !important; }
        }

        @media screen and (min-width: 521px) {
            .lencana-lebar { display:table-cell!important; }
        }

        @media (prefers-color-scheme: dark) {
            .bg-halaman { background-color: #0A1220 !important; }
            .bg-kartu { background-color: #101B2D !important; }
            .bg-lembut { background-color: #16243A !important; }
            .bg-hero { background-color: #0C2238 !important; background-image: none !important; }
            .bg-kaki { background-color: #070E19 !important; }
            .bg-lencana { background-color: #12301F !important; border-color: #1F5A38 !important; }
            .bg-ubin { background-color: #FFFFFF !important; }
            .gr { border-color: #27384F !important; }
            .bd-aksen { border-left-color: #5B8DB8 !important; }
            .t-utama { color: #E9EEF4 !important; }
            .t-isi { color: #CBD5E1 !important; }
            .t-redup { color: #9FB0C4 !important; }
            .t-merek { color: #F2A9A9 !important; }
            .t-lencana { color: #86E0AA !important; }
            .t-tautan { color: #F2A9A9 !important; }
            .bg-tombol { background-color: #B02A2E !important; border-color: #7E1B1F !important; }
        }
        [data-ogsc] .t-utama { color: #E9EEF4 !important; }
        [data-ogsc] .t-isi { color: #CBD5E1 !important; }
        [data-ogsc] .t-redup { color: #9FB0C4 !important; }
        [data-ogsc] .t-merek, [data-ogsc] .t-tautan { color: #F2A9A9 !important; }
        [data-ogsc] .t-lencana { color: #86E0AA !important; }
        [data-ogsb] .bg-halaman { background-color: #0A1220 !important; }
        [data-ogsb] .bg-kartu { background-color: #101B2D !important; }
        [data-ogsb] .bg-lembut { background-color: #16243A !important; }
        [data-ogsb] .bg-hero { background-color: #0C2238 !important; background-image: none !important; }
        [data-ogsb] .bg-kaki { background-color: #070E19 !important; }
        [data-ogsb] .bg-lencana { background-color: #12301F !important; }
        [data-ogsb] .bg-tombol { background-color: #B02A2E !important; }
    </style>
</head>
<body id="isi" class="bg-halaman" style="margin:0;padding:0;width:100%;background-color:#EEF1F5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;">

    {{-- Pre-header: ringkasan yang tampil di daftar kotak masuk; sisa baris diisi spasi tak terlihat supaya teks isi email tidak ikut terbaca. --}}
    <div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">@yield('preheader'){!! str_repeat('&#847;&zwnj;&nbsp;', 70) !!}</div>

    <table role="presentation" class="bg-halaman" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#EEF1F5;">
        <tr>
            <td align="center" style="padding:28px 12px 36px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;">
                <!--[if mso]><table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" align="center"><tr><td><![endif]-->
                <table role="presentation" class="wadah" width="600" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:600px;border-collapse:separate;overflow-wrap:anywhere;word-break:break-word;">

                    {{-- Pita merek --}}
                    <tr>
                        <td height="6" style="height:6px;font-size:0;line-height:0;background-color:{{ $merek }};border-radius:16px 16px 0 0;">&nbsp;</td>
                    </tr>

                    {{-- Header: logo + nama lembaga (teks sungguhan, tetap terbaca bila gambar diblokir) --}}
                    <tr>
                        <td class="px bg-kartu gr" style="background-color:#FFFFFF;padding:22px 40px;border-bottom:1px solid #E3E8EE;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td width="56" valign="middle" style="width:56px;overflow-wrap:normal;word-break:normal;">
                                        <a href="{{ url('/') }}" style="text-decoration:none;"><img src="{{ \App\Support\EmailBrand::aset('logo-trilogika.png') }}" width="56" height="56" alt="Logo {{ $b['nama'] }}" style="display:block;width:56px;height:56px;border:0;font-size:12px;line-height:14px;color:{{ $merek }};"></a>
                                    </td>
                                    <td valign="middle" style="padding-left:14px;">
                                        <div class="t-merek" style="font-size:17px;line-height:22px;font-weight:700;letter-spacing:0.05em;color:{{ $merek }};text-transform:uppercase;">{{ $b['nama'] }}</div>
                                        @if (! empty($b['tagline']))
                                            <div class="t-redup" style="font-size:13px;line-height:18px;color:#596474;padding-top:2px;">{{ $b['tagline'] }}</div>
                                        @endif
                                    </td>
                                    {{-- Lencana jenis email: PENINGKATAN layar lebar. Tanpa <style> (Gmail aplikasi akun non-Google) atau di HP ia tersembunyi,
                                         karena kolom ini memaksa lebar minimum header sebesar lencana itu sendiri dan membuat email meluap di layar 320 sampai 375 px
                                         (tinjauan RE-4, RE-5). Outlook desktop (tanpa media query) mendapat salinan lewat komentar bersyarat. --}}
                                    <td class="lencana-lebar" align="right" valign="middle" style="display:none;mso-hide:all;padding-left:12px;">
                                        <span class="t-redup gr" style="display:inline-block;font-size:12px;line-height:16px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#596474;border:1px solid #D8DEE5;border-radius:999px;padding:6px 12px;white-space:nowrap;">@yield('label')</span>
                                    </td>
                                    <!--[if mso]><td align="right" valign="middle" style="padding-left:12px;"><span style="display:inline-block;font-size:12px;line-height:16px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#596474;border:1px solid #D8DEE5;padding:6px 12px;">@yield('label')</span></td><![endif]-->
                                </tr>
                            </table>
                        </td>
                    </tr>

                    @yield('content')

                    {{-- Footer --}}
                    <tr>
                        <td class="px bg-kaki" style="background-color:{{ $navy }};padding:32px 40px 30px;border-radius:0 0 16px 16px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;">
                            <!-- FOOTER -->
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td width="44" valign="top" style="width:44px;">
                                        <img src="{{ \App\Support\EmailBrand::aset('logo-trilogika.png') }}" width="44" height="44" alt="" style="display:block;width:44px;height:44px;border:0;">
                                    </td>
                                    <td valign="top" style="padding-left:12px;">
                                        <div style="font-size:15px;line-height:20px;font-weight:700;letter-spacing:0.06em;color:#FFFFFF;text-transform:uppercase;">{{ $b['nama'] }}</div>
                                        @if (! empty($b['deskripsi']))
                                            <div style="font-size:13px;line-height:19px;color:#B9C7D6;padding-top:4px;" class="t-redup">{{ $b['deskripsi'] }}</div>
                                        @endif
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-top:20px;">
                                <tr>
                                    <td style="border-top:1px solid #2C4863;padding-top:18px;font-size:13px;line-height:24px;color:#B9C7D6;" class="t-redup gr">
                                        {{-- Tiap tautan (selain yang pertama) dibungkus bersama pemisahnya, dengan pemisah di DEPAN: pemisah tidak pernah tertinggal di ujung
                                             baris (tinjauan RE-7). Di HP (<=480 px) tautan menumpuk satu per baris dan pemisahnya disembunyikan. --}}
                                        <span class="kaki-blok" style="white-space:nowrap;"><a href="{{ route('help-center.index') }}" style="color:#FFFFFF;text-decoration:underline;">Pusat Bantuan</a></span>
                                        <span class="kaki-blok" style="white-space:nowrap;"><span class="kaki-sep" style="color:#6F8AA3;">&nbsp;&nbsp;|&nbsp;&nbsp;&nbsp;</span><a href="{{ route('help-center.index', ['article' => 'kebijakan-privasi-trilogika-edutama']) }}" style="color:#FFFFFF;text-decoration:underline;">Kebijakan Privasi</a></span>
                                        <span class="kaki-blok" style="white-space:nowrap;"><span class="kaki-sep" style="color:#6F8AA3;">&nbsp;&nbsp;|&nbsp;&nbsp;&nbsp;</span><a href="{{ route('about') }}" style="color:#FFFFFF;text-decoration:underline;">Tentang Kami</a></span>
                                        @if ($b['sosial_tampil'] && ! empty($b['sosial']))
                                            <br>
                                            <span style="color:#B9C7D6;">Ikuti kami:</span>
                                            @foreach ($b['sosial'] as $nama => $tautan)
                                                <span style="white-space:nowrap;">@if (! $loop->first)<span style="color:#6F8AA3;">&nbsp;|&nbsp;&nbsp;&nbsp;</span>@endif<a href="{{ $tautan }}" style="color:#FFFFFF;text-decoration:underline;">{{ $nama }}</a></span>
                                            @endforeach
                                        @endif
                                    </td>
                                </tr>
                                @if (! empty($b['alamat']) || ! empty($b['email_bantuan']))
                                    <tr>
                                        <td style="padding-top:14px;font-size:13px;line-height:20px;color:#B9C7D6;" class="t-redup">
                                            @if (! empty($b['alamat'])){{ $b['alamat'] }}@if (! empty($b['email_bantuan']))<br>@endif @endif
                                            @if (! empty($b['email_bantuan']))<a href="mailto:{{ $b['email_bantuan'] }}" style="color:#FFFFFF;text-decoration:underline;">{{ $b['email_bantuan'] }}</a>@endif
                                        </td>
                                    </tr>
                                @endif
                                <tr>
                                    <td style="padding-top:16px;font-size:13px;line-height:20px;color:#9FB2C6;" class="t-redup">
                                        @yield('alasan')
                                        Kami tidak pernah meminta kata sandi, kode OTP, atau data kartu lewat email. Email ini memuat data pembayaran Anda, jadi mohon tidak meneruskannya kepada orang lain.
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding-top:16px;font-size:12px;line-height:18px;color:#8FA4BA;" class="t-redup">
                                        &copy; {{ \App\Support\EmailBrand::tahun() }} {{ $b['nama'] }}. Semua hak dilindungi.
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                </table>
                <!--[if mso]></td></tr></table><![endif]-->
            </td>
        </tr>
    </table>
</body>
</html>
