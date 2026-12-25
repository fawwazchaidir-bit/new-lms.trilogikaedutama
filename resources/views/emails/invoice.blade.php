<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bukti Pembayaran {{ $transaction->code }}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f0f4f8; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color: #f0f4f8; padding: 40px 0;">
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
                                    <td align="right" style="vertical-align: top;">
                                        <div style="background: rgba(255,255,255,0.2); border-radius: 12px; padding: 10px 18px; display: inline-block;">
                                            <p style="color: #ffffff; font-size: 11px; margin: 0 0 2px; text-transform: uppercase; letter-spacing: 1px;">Bukti Pembayaran</p>
                                            <p style="color: #ffffff; font-size: 14px; font-weight: 700; margin: 0;">{{ $transaction->code }}</p>
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Status Badge --}}
                    <tr>
                        <td style="background-color: #ffffff; padding: 0 40px;">
                            <table width="100%" cellspacing="0" cellpadding="0" style="margin-top: -15px;">
                                <tr>
                                    <td align="center">
                                        <div style="background-color: #ecfdf5; border: 2px solid #a7f3d0; border-radius: 50px; padding: 10px 28px; display: inline-block;">
                                            <span style="color: #059669; font-size: 14px; font-weight: 700;">✅ Pembayaran Berhasil</span>
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Greeting --}}
                    <tr>
                        <td style="background-color: #ffffff; padding: 24px 40px 6px;">
                            <p style="color: #1e293b; font-size: 16px; margin: 0;">Halo, <strong>{{ $transaction->user->name }}</strong>!</p>
                            <p style="color: #64748b; font-size: 14px; margin: 8px 0 0; line-height: 1.6;">
                                Terima kasih atas pembayaran Anda. Berikut adalah bukti pembayaran transaksi Anda.
                            </p>
                        </td>
                    </tr>

                    {{-- Item Details --}}
                    <tr>
                        <td style="background-color: #ffffff; padding: 20px 40px;">
                            <table width="100%" cellspacing="0" cellpadding="0" style="background-color: #f8fafc; border-radius: 12px; overflow: hidden;">
                                {{-- Item Header --}}
                                <tr>
                                    <td style="padding: 16px 20px 8px;">
                                        <p style="color: #94a3b8; font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin: 0; font-weight: 600;">
                                            {{-- Paket E (E11): nama produk yang dijual LMS --}}
                                            @if($transaction->bundle_id)
                                                📦 Bundle E-Learning Mandiri
                                            @else
                                                📚 E-Learning Mandiri
                                            @endif
                                        </p>
                                    </td>
                                </tr>

                                {{-- Item Name --}}
                                <tr>
                                    <td style="padding: 0 20px 16px;">
                                        <h2 style="color: #1e293b; font-size: 18px; font-weight: 700; margin: 0;">
                                            {{ $itemName }}
                                        </h2>

                                        @if($transaction->bundle_id && $transaction->bundle)
                                            <p style="color: #64748b; font-size: 13px; margin: 8px 0 0;">
                                                Termasuk {{ $transaction->bundle->courses->count() }} kursus:
                                            </p>
                                            <table width="100%" cellspacing="0" cellpadding="0" style="margin-top: 8px;">
                                                @foreach($transaction->bundle->courses as $course)
                                                    <tr>
                                                        <td style="padding: 4px 0; font-size: 13px; color: #475569;">
                                                            <span style="color: #22c55e; margin-right: 6px;">✓</span>
                                                            {{ $course->title }}
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </table>
                                        @else
                                            @if($transaction->course && $transaction->course->instructor)
                                                <p style="color: #64748b; font-size: 13px; margin: 6px 0 0;">
                                                    Oleh {{ $transaction->course->instructor->name }}
                                                </p>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Price Breakdown --}}
                    <tr>
                        <td style="background-color: #ffffff; padding: 0 40px 20px;">
                            <table width="100%" cellspacing="0" cellpadding="0" style="border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden;">
                                {{-- Info Rows --}}
                                <tr>
                                    <td style="padding: 14px 20px; border-bottom: 1px solid #f1f5f9;">
                                        <table width="100%" cellspacing="0" cellpadding="0">
                                            <tr>
                                                <td style="color: #64748b; font-size: 13px;">Tanggal</td>
                                                <td align="right" style="color: #1e293b; font-size: 13px; font-weight: 600;">
                                                    {{ $transaction->updated_at->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding: 14px 20px; border-bottom: 1px solid #f1f5f9;">
                                        <table width="100%" cellspacing="0" cellpadding="0">
                                            <tr>
                                                <td style="color: #64748b; font-size: 13px;">Metode Pembayaran</td>
                                                <td align="right" style="color: #1e293b; font-size: 13px; font-weight: 600;">
                                                    {{ $paymentLabel }}
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>

                                {{-- Subtotal --}}
                                @if($transaction->discount_amount > 0)
                                    <tr>
                                        <td style="padding: 14px 20px; border-bottom: 1px solid #f1f5f9;">
                                            <table width="100%" cellspacing="0" cellpadding="0">
                                                <tr>
                                                    <td style="color: #64748b; font-size: 13px;">Harga Asli</td>
                                                    <td align="right" style="color: #94a3b8; font-size: 13px; text-decoration: line-through;">
                                                        Rp {{ number_format($transaction->original_amount, 0, ',', '.') }}
                                                    </td>
                                                </tr>
                                            </table>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td style="padding: 14px 20px; border-bottom: 1px solid #f1f5f9;">
                                            <table width="100%" cellspacing="0" cellpadding="0">
                                                <tr>
                                                    <td style="color: #059669; font-size: 13px;">
                                                        🎟️ Diskon Promo
                                                        @if($transaction->promoCode)
                                                            <span style="background: #ecfdf5; border-radius: 4px; padding: 2px 6px; font-size: 11px; font-weight: 700; margin-left: 4px;">
                                                                {{ $transaction->promoCode->code }}
                                                            </span>
                                                        @endif
                                                    </td>
                                                    <td align="right" style="color: #059669; font-size: 13px; font-weight: 600;">
                                                        - Rp {{ number_format($transaction->discount_amount, 0, ',', '.') }}
                                                    </td>
                                                </tr>
                                            </table>
                                        </td>
                                    </tr>
                                @endif

                                {{-- Total --}}
                                <tr>
                                    <td style="padding: 18px 20px; background-color: #f8fafc;">
                                        <table width="100%" cellspacing="0" cellpadding="0">
                                            <tr>
                                                <td style="color: #1e293b; font-size: 15px; font-weight: 700;">Total Dibayar</td>
                                                <td align="right" style="color: #4f46e5; font-size: 20px; font-weight: 800;">
                                                    Rp {{ number_format($transaction->amount, 0, ',', '.') }}
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- CTA Button --}}
                    <tr>
                        <td style="background-color: #ffffff; padding: 10px 40px 30px;">
                            <table width="100%" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td align="center">
                                        <a href="{{ $ctaUrl }}"
                                            style="background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%); color: #ffffff; text-decoration: none; padding: 14px 40px; border-radius: 12px; font-size: 15px; font-weight: 700; display: inline-block; box-shadow: 0 4px 14px rgba(79, 70, 229, 0.4);">
                                            🚀 Mulai Belajar Sekarang
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Divider --}}
                    <tr>
                        <td style="background-color: #ffffff; padding: 0 40px;">
                            <div style="border-top: 1px solid #e2e8f0;"></div>
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr>
                        <td style="background-color: #ffffff; border-radius: 0 0 16px 16px; padding: 24px 40px 32px;">
                            <p style="color: #94a3b8; font-size: 12px; margin: 0; line-height: 1.8; text-align: center;">
                                Bukti pembayaran ini dibuat secara otomatis oleh sistem. Invoice atau faktur pajak resmi (bila diminta) diterbitkan oleh tim finance, bukan oleh LMS.<br>
                                Simpan email ini sebagai bukti pembayaran Anda.<br>
                                Jika ada pertanyaan, hubungi kami di <a href="mailto:support@trilogikaedutama.id" style="color: #4f46e5; text-decoration: none;">support@trilogikaedutama.id</a>
                            </p>
                            <p style="color: #cbd5e1; font-size: 11px; margin: 16px 0 0; text-align: center;">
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
