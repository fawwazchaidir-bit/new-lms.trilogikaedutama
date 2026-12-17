{{-- Paket E (E8): permintaan penawaran In-House untuk tim sales. Semua nilai di-escape; teks Indonesia. --}}
@php
    $r = $inhouseRequest;
    $attribution = (array) $r->attribution;
    $source = collect(['utm_source', 'utm_medium', 'utm_campaign'])->map(fn ($k) => $attribution[$k] ?? null)->filter()->implode(' / ');
    $rows = [
        'Waktu (WIB)' => $r->created_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i'),
        'Program' => $r->course_title,
        'Nama' => $r->name,
        'Instansi' => $r->organization,
        'Jumlah peserta' => number_format((int) $r->participants, 0, ',', '.'),
        'WhatsApp' => '+'.$r->phone,
        'Email' => $r->email,
        'Catatan' => $r->notes ?: '-',
        'Sumber iklan' => $source !== '' ? $source : '-',
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><title>Permintaan penawaran in-house</title></head>
<body style="margin:0;padding:24px;background:#f0f4f8;font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;color:#1e293b;">
    <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;margin:0 auto;background:#ffffff;border-radius:12px;">
        <tr><td style="padding:28px 32px 8px;">
            <h1 style="font-size:20px;margin:0 0 6px;">Permintaan penawaran in-house</h1>
            <p style="font-size:14px;color:#64748b;margin:0;line-height:1.6;">
                Seseorang mengisi form "Minta penawaran in-house" di halaman program. Balas email ini untuk menghubungi pengirim,
                atau hubungi lewat WhatsApp di bawah. Daftar lengkap ada di Admin &rarr; Permintaan In-House.
            </p>
        </td></tr>
        <tr><td style="padding:16px 32px 28px;">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size:14px;">
                @foreach ($rows as $label => $value)
                    <tr>
                        <td style="padding:8px 12px 8px 0;color:#64748b;vertical-align:top;width:34%;border-bottom:1px solid #e2e8f0;">{{ $label }}</td>
                        <td style="padding:8px 0;font-weight:600;vertical-align:top;border-bottom:1px solid #e2e8f0;white-space:pre-line;">{{ $value }}</td>
                    </tr>
                @endforeach
            </table>
            <p style="margin:18px 0 0;">
                <a href="https://wa.me/{{ $r->phone }}" style="display:inline-block;background:#16a34a;color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;padding:11px 18px;border-radius:10px;">Hubungi lewat WhatsApp</a>
            </p>
            <p style="font-size:12px;color:#94a3b8;margin:16px 0 0;">Email otomatis dari {{ config('app.name', 'LMS Trilogika') }}. Dikirim satu kali per permintaan.</p>
        </td></tr>
    </table>
</body>
</html>
