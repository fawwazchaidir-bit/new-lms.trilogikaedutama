{{-- Blok bantuan (kontak YANG SUDAH ADA di repo): email dari layout email lama, WhatsApp dari ADMIN_WHATSAPP (ProgramContent::whatsappUrl,
     disembunyikan bila kosong, tanpa nomor tiruan), jam layanan dari footer web. Parameter: $nomorKwitansi (null = tidak disebut).
     Nomor kwitansi pendek (<= 22 karakter, bentuk lazim) tidak dipenggal baris; nomor panjang atau berspasi dibungkus biasa (tinjauan RE-6:
     nowrap pada nomor 80 karakter melebarkan seluruh email menjadi 850 px). --}}
@php
    $b = config('email_brand');
    $wa = \App\Support\ProgramContent::whatsappUrl();
    $waTampil = \App\Support\EmailBrand::whatsappTampil();
@endphp
<table role="presentation" class="bg-lembut gr" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#F6F8FA;border:1px solid #D8DEE5;border-radius:12px;border-collapse:separate;">
    <tr>
        <td style="padding:20px 22px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;">
            <div class="t-utama" style="font-size:16px;line-height:22px;font-weight:700;color:#0F1A2B;">Butuh bantuan?</div>
            <p class="t-isi" style="margin:6px 0 0;font-size:14px;line-height:22px;color:#263347;">
                Tim kami siap membantu.@if ($nomorKwitansi !== null) Sebutkan nomor kwitansi @if (mb_strlen($nomorKwitansi) <= 22)<strong style="white-space:nowrap;">{{ $nomorKwitansi }}</strong>@else<strong>{{ $nomorKwitansi }}</strong>@endif saat menghubungi kami.@endif
            </p>
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-top:10px;">
                @if (! empty($b['email_bantuan']))
                    <tr>
                        <td class="tumpuk bt-lbl t-redup" valign="top" style="padding:3px 14px 3px 0;font-size:14px;line-height:22px;color:#596474;white-space:nowrap;">Email</td>
                        <td class="tumpuk" valign="top" style="padding:3px 0;font-size:14px;line-height:22px;"><a href="mailto:{{ $b['email_bantuan'] }}" class="t-tautan" style="color:#8C1C1C;font-weight:700;text-decoration:underline;">{{ $b['email_bantuan'] }}</a></td>
                    </tr>
                @endif
                @if ($wa !== null)
                    <tr>
                        <td class="tumpuk bt-lbl t-redup" valign="top" style="padding:3px 14px 3px 0;font-size:14px;line-height:22px;color:#596474;white-space:nowrap;">WhatsApp</td>
                        <td class="tumpuk" valign="top" style="padding:3px 0;font-size:14px;line-height:22px;"><a href="{{ $wa }}" class="t-tautan" style="color:#8C1C1C;font-weight:700;text-decoration:underline;">{{ $waTampil }}</a></td>
                    </tr>
                @endif
                @if (! empty($b['jam_layanan']))
                    <tr>
                        <td class="tumpuk bt-lbl t-redup" valign="top" style="padding:3px 14px 3px 0;font-size:14px;line-height:22px;color:#596474;white-space:nowrap;">Jam layanan</td>
                        <td class="tumpuk t-isi" valign="top" style="padding:3px 0;font-size:14px;line-height:22px;color:#263347;">{{ $b['jam_layanan'] }}</td>
                    </tr>
                @endif
            </table>
        </td>
    </tr>
</table>
