@extends('emails.layout.brand')

{{-- L-8: email kwitansi susulan (App\Mail\KwitansiSusulanMail): hanya kwitansi, dikirim setelah email konfirmasi tanpa lampiran.
     Satu paragraf pengantar, blok lampiran, bantuan, salam. Tanpa tombol dan tanpa promosi.
     Variabel: $nama, $judul, $bundel, $nomorKwitansi, $lampiran {nama, ukuran}. --}}

@section('judul', 'Kwitansi '.$nomorKwitansi.' – '.$judul)

@section('preheader')
    Kwitansi resmi {{ $nomorKwitansi }} untuk pembayaran Anda terlampir dalam format PDF.
@endsection

@section('label', 'Kwitansi')

@section('content')
    {{-- Hero --}}
    <tr>
        <td class="px bg-hero" align="center" bgcolor="#102C46" style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;background-color:#102C46;background-image:linear-gradient(160deg,#17405F 0%,#102C46 60%,#0D2339 100%);padding:42px 40px 40px;">
            <table role="presentation" align="center" cellspacing="0" cellpadding="0" border="0" style="margin:0 auto 18px;"><tr>
                <td style="background-color:#FFFFFF;border-radius:16px;padding:10px;"><img src="{{ \App\Support\EmailBrand::aset('ikon-pdf.png') }}" width="52" height="52" alt="" style="display:block;width:52px;height:52px;border:0;"></td>
            </tr></table>
            <div style="font-size:12px;line-height:16px;font-weight:700;letter-spacing:0.14em;text-transform:uppercase;color:#8FE3B0;" class="t-lencana">Kwitansi resmi</div>
            <h1 class="judul" style="margin:10px 0 0;font-size:30px;line-height:38px;font-weight:700;color:#FFFFFF;">Kwitansi Anda sudah terbit</h1>
            <div style="margin:14px auto 0;max-width:440px;font-size:16px;line-height:24px;color:#C9D6E4;font-family:Consolas,'Courier New',monospace;">{{ $nomorKwitansi }}</div>
        </td>
    </tr>

    {{-- Satu paragraf pengantar --}}
    <tr>
        <td class="px bg-kartu" style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;background-color:#FFFFFF;padding:36px 40px 8px;">
            <p class="t-isi" style="margin:0;font-size:16px;line-height:26px;color:#263347;">
                Yth. <strong class="t-utama" style="color:#0F1A2B;">{{ $nama }}</strong>, kwitansi resmi untuk pembayaran Anda
                @if ($bundel)
                    atas {{ count($kelas) }} kelas (<strong class="t-utama" style="color:#0F1A2B;">{{ $judul }}</strong>)
                @else
                    di kelas <strong class="t-utama" style="color:#0F1A2B;">{{ $judul }}</strong>
                @endif
                sudah terbit dan terlampir dalam format PDF pada email ini. Mohon simpan sebagai bukti pembayaran.
            </p>
        </td>
    </tr>

    {{-- Lampiran --}}
    <tr>
        <td class="px bg-kartu" style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;background-color:#FFFFFF;padding:22px 40px 6px;">
            <table role="presentation" class="bg-lembut gr" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#F6F8FA;border:1px solid #D8DEE5;border-radius:12px;border-collapse:separate;">
                <tr>
                    <td width="72" valign="middle" style="width:72px;padding:16px 0 16px 18px;">
                        <table role="presentation" cellspacing="0" cellpadding="0" border="0"><tr>
                            <td class="bg-ubin" style="background-color:#FFFFFF;border-radius:10px;padding:5px;border:1px solid #E3E8EE;">
                                <img src="{{ \App\Support\EmailBrand::aset('ikon-pdf.png') }}" width="44" height="44" alt="Berkas PDF" style="display:block;width:44px;height:44px;border:0;font-size:12px;color:#8C1C1C;">
                            </td>
                        </tr></table>
                    </td>
                    <td valign="middle" style="padding:16px 18px 16px 14px;">
                        <div class="t-redup" style="font-size:12px;line-height:16px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#596474;">Lampiran</div>
                        <div class="t-utama" style="font-size:15px;line-height:21px;font-weight:700;color:#0F1A2B;overflow-wrap:anywhere;word-break:break-word;padding-top:3px;">{{ $lampiran['nama'] }}</div>
                        <div class="t-redup" style="font-size:13px;line-height:19px;color:#596474;">Dokumen PDF &middot; {{ $lampiran['ukuran'] }}</div>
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
    Email ini dikirim otomatis karena kwitansi resmi untuk pembayaran Anda di LMS {{ config('email_brand.nama') }} sudah terbit.
@endsection
