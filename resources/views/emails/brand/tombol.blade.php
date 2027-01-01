{{-- Tombol ajakan bertindak "bulletproof". Parameter: $url (https absolut), $label.
     Klien modern: <a> blok dengan padding di dalam tabel selebar 260 px yang menyusut mengikuti layar (lebar 100%, maksimum 260 px; tanpa <style> pun muat di 320 px, tinjauan RE-5; area ketuk 54 px tinggi, >= 44 px). Outlook desktop (mesin Word): VML roundrect. Tabel pembungkus
     bergaya role=presentation. Warna dari config('email_brand.warna').
     Outlook desktop (mesin Word) mengabaikan max-width dan menuruti width:100%, sehingga latar marun di belakang VML bisa melebar sepanjang sel:
     tabel hantu 260 px (komentar bersyarat mso, klien lain tidak melihatnya) mengunci lebar itu (tinjauan R2E-3 dan R2-01; perilaku di Outlook
     nyata unverified). --}}
@php($warna = config('email_brand.warna'))
<!--[if mso]><table role="presentation" width="260" cellspacing="0" cellpadding="0" border="0" align="center"><tr><td><![endif]-->
<table role="presentation" class="tbl-penuh" width="260" cellspacing="0" cellpadding="0" border="0" align="center" style="width:100%;max-width:260px;margin:0 auto;">
    <tr>
        <td align="center" class="bg-tombol" bgcolor="{{ $warna['merek'] }}" style="border-radius:10px;background-color:{{ $warna['merek'] }};border-bottom:3px solid {{ $warna['merek_gelap'] }};">
            <!--[if mso]>
            <v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="{{ $url }}" style="height:54px;v-text-anchor:middle;width:260px;" arcsize="19%" strokecolor="{{ $warna['merek_gelap'] }}" strokeweight="2px" fillcolor="{{ $warna['merek'] }}">
                <w:anchorlock/>
                <center style="color:#FFFFFF;font-family:Arial,sans-serif;font-size:17px;font-weight:bold;">{{ $label }}</center>
            </v:roundrect>
            <![endif]-->
            <!--[if !mso]><!-- -->
            <a href="{{ $url }}" class="tombol-penuh" style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif;display:block;padding:16px 12px;font-size:17px;line-height:20px;font-weight:700;letter-spacing:0.01em;color:#FFFFFF;text-decoration:none;border-radius:10px;text-align:center;">{{ $label }}</a>
            <!--<![endif]-->
        </td>
    </tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->