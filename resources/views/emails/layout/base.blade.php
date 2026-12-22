<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', config('app.name'))</title>
    <style>
        /* Dark Mode Support */
        @media (prefers-color-scheme: dark) {
            .dark-bg-outer { background-color: #0f172a !important; }
            .dark-bg-card { background-color: #1e293b !important; }
            .dark-bg-highlight { background-color: #334155 !important; }
            .dark-text-primary { color: #f1f5f9 !important; }
            .dark-text-secondary { color: #cbd5e1 !important; }
            .dark-text-muted { color: #94a3b8 !important; }
            .dark-border { border-color: #334155 !important; }
            .dark-divider { border-top-color: #334155 !important; }
        }
    </style>
</head>
<body style="margin: 0; padding: 0; background-color: #f0f4f8; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;" class="dark-bg-outer">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color: #f0f4f8; padding: 40px 0;" class="dark-bg-outer">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width: 600px; width: 100%;">

                    {{-- Header --}}
                    <tr>
                        <td style="background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%); border-radius: 16px 16px 0 0; padding: 40px 40px 30px;">
                            <table width="100%" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td>
                                        <h1 style="color: #ffffff; font-size: 24px; font-weight: 700; margin: 0 0 4px;">
                                            {{ config('app.name', 'LMS Trilogika') }}
                                        </h1>
                                        <p style="color: rgba(255,255,255,0.8); font-size: 13px; margin: 0;">Sistem Manajemen Pembelajaran</p>
                                    </td>
                                    @if(isset($headerBadge))
                                        <td align="right" style="vertical-align: top;">
                                            <div style="background: rgba(255,255,255,0.2); border-radius: 12px; padding: 10px 18px; display: inline-block;">
                                                {!! $headerBadge !!}
                                            </div>
                                        </td>
                                    @endif
                                </tr>
                            </table>
                        </td>
                    </tr>

                    @yield('content')

                    {{-- Divider --}}
                    <tr>
                        <td style="background-color: #ffffff; padding: 0 40px;" class="dark-bg-card">
                            <div style="border-top: 1px solid #e2e8f0;" class="dark-divider"></div>
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr>
                        <td style="background-color: #ffffff; border-radius: 0 0 16px 16px; padding: 24px 40px 32px;" class="dark-bg-card">
                            <p style="color: #94a3b8; font-size: 12px; margin: 0; line-height: 1.8; text-align: center;" class="dark-text-muted">
                                @yield('footer-message', 'Email ini dikirim secara otomatis oleh sistem.')<br>
                                Jika ada pertanyaan, hubungi kami di <a href="mailto:support@trilogikaedutama.id" style="color: #4f46e5; text-decoration: none;">support@trilogikaedutama.id</a>
                            </p>
                            <p style="color: #cbd5e1; font-size: 11px; margin: 16px 0 0; text-align: center;" class="dark-text-muted">
                                © {{ date('Y') }} {{ config('app.name', 'LMS Trilogika') }}. Semua hak dilindungi.
                            </p>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
