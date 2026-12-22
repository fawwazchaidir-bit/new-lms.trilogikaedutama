@extends('emails.layout.base')

@section('title', 'Selamat! Kursus Selesai - ' . $course->title)

@php
    $headerBadge = '<p style="color: #ffffff; font-size: 11px; margin: 0 0 2px; text-transform: uppercase; letter-spacing: 1px;">Sertifikat</p>
                    <p style="color: #ffffff; font-size: 14px; font-weight: 700; margin: 0;">🏆 Siap</p>';
@endphp

@section('content')
    {{-- Status Badge --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px;" class="dark-bg-card">
            @include('emails.components.badge', ['type' => 'success', 'text' => 'Kursus Selesai'])
        </td>
    </tr>

    {{-- Greeting --}}
    <tr>
        <td style="background-color: #ffffff; padding: 24px 40px 6px;" class="dark-bg-card">
            <h2 style="color: #1e293b; font-size: 26px; font-weight: 700; margin: 0 0 8px; text-align: center;" class="dark-text-primary">
                🎉 Selamat, {{ $student->name }}! 🎉
            </h2>
            <p style="color: #64748b; font-size: 15px; margin: 0; line-height: 1.6; text-align: center;" class="dark-text-secondary">
                Anda telah berhasil menyelesaikan kursus<br>
                <strong style="color: #4f46e5; font-size: 17px;">{{ $course->title }}</strong>
            </p>
        </td>
    </tr>

    {{-- Achievement Banner --}}
    <tr>
        <td style="background-color: #ffffff; padding: 20px 40px;" class="dark-bg-card">
            <div style="background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%); border-radius: 16px; padding: 30px 24px; text-align: center;">
                <div style="font-size: 64px; margin-bottom: 12px;">🏆</div>
                <h3 style="color: #ffffff; font-size: 20px; font-weight: 700; margin: 0 0 8px;">
                    Sertifikat Anda Sudah Siap!
                </h3>
                <p style="color: rgba(255,255,255,0.9); font-size: 13px; margin: 0;">
                    Bukti pencapaian Anda telah tersedia untuk diunduh
                </p>
            </div>
        </td>
    </tr>

    {{-- Certificate Info --}}
    <tr>
        <td style="background-color: #ffffff; padding: 10px 40px 20px;" class="dark-bg-card">
            @component('emails.components.card', ['title' => 'Detail Sertifikat', 'icon' => '📜'])
                <table width="100%" cellspacing="0" cellpadding="0">
                    <tr>
                        <td style="padding: 8px 0; border-bottom: 1px solid #f1f5f9;" class="dark-border">
                            <table width="100%" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td style="color: #64748b; font-size: 13px;" class="dark-text-muted">Nomor Sertifikat</td>
                                    <td align="right" style="color: #1e293b; font-size: 13px; font-weight: 600; font-family: monospace;" class="dark-text-primary">
                                        {{ $certificate->certificate_code }}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 8px 0; border-bottom: 1px solid #f1f5f9;" class="dark-border">
                            <table width="100%" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td style="color: #64748b; font-size: 13px;" class="dark-text-muted">Tanggal Penerbitan</td>
                                    <td align="right" style="color: #1e293b; font-size: 13px; font-weight: 600;" class="dark-text-primary">
                                        {{ $certificate->issued_at->timezone('Asia/Jakarta')->translatedFormat('d M Y') }}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 8px 0;">
                            <table width="100%" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td style="color: #64748b; font-size: 13px;" class="dark-text-muted">Instruktur</td>
                                    <td align="right" style="color: #1e293b; font-size: 13px; font-weight: 600;" class="dark-text-primary">
                                        {{ $course->instructor->name ?? '-' }}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            @endcomponent
        </td>
    </tr>

    {{-- Achievement Summary --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px 20px;" class="dark-bg-card">
            @component('emails.components.card', ['title' => 'Pencapaian Anda', 'icon' => '📊'])
                <table width="100%" cellspacing="0" cellpadding="0">
                    <tr>
                        <td align="center" style="padding: 12px; background-color: #f1f5f9; border-radius: 8px;" class="dark-bg-highlight">
                            <table cellspacing="0" cellpadding="0">
                                <tr>
                                    <td style="padding: 0 20px; text-align: center;">
                                        <div style="font-size: 28px; margin-bottom: 4px;">📚</div>
                                        <div style="color: #4f46e5; font-size: 20px; font-weight: 700; margin-bottom: 2px;">
                                            {{ $totalLessons ?? 0 }}
                                        </div>
                                        <div style="color: #64748b; font-size: 11px; text-transform: uppercase;" class="dark-text-muted">
                                            Materi
                                        </div>
                                    </td>
                                    <td style="padding: 0 20px; text-align: center;">
                                        <div style="font-size: 28px; margin-bottom: 4px;">⏱️</div>
                                        <div style="color: #4f46e5; font-size: 20px; font-weight: 700; margin-bottom: 2px;">
                                            {{ $duration ?? '-' }}
                                        </div>
                                        <div style="color: #64748b; font-size: 11px; text-transform: uppercase;" class="dark-text-muted">
                                            Durasi
                                        </div>
                                    </td>
                                    <td style="padding: 0 20px; text-align: center;">
                                        <div style="font-size: 28px; margin-bottom: 4px;">✅</div>
                                        <div style="color: #4f46e5; font-size: 20px; font-weight: 700; margin-bottom: 2px;">
                                            100%
                                        </div>
                                        <div style="color: #64748b; font-size: 11px; text-transform: uppercase;" class="dark-text-muted">
                                            Selesai
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            @endcomponent
        </td>
    </tr>

    {{-- Tombol unduh --}}
    <tr>
        <td style="background-color: #ffffff; padding: 10px 40px 30px;" class="dark-bg-card">
            @include('emails.components.button', [
                'url' => route('certificate.show', $certificate->uuid),
                'text' => 'Unduh Sertifikat',
                'icon' => '📥'
            ])
        </td>
    </tr>

    {{-- Paket E (E13): kode potongan alumni untuk program BNSP (hanya bila kursus punya potongan dan kodenya masih berlaku). --}}
    @if (! empty($alumni))
        <tr>
            <td style="background-color: #ffffff; padding: 0 40px 24px;" class="dark-bg-card" data-alumni-email>
                <div style="background-color: #eef2ff; border: 1px solid #c7d2fe; border-radius: 12px; padding: 18px 20px; text-align: center;" class="dark-bg-highlight dark-border">
                    <p style="color: #3730a3; font-size: 13px; font-weight: 700; margin: 0 0 6px;">🎓 Kode potongan alumni {{ $alumni['percent'] }}%</p>
                    <p style="color: #475569; font-size: 13px; margin: 0 0 10px; line-height: 1.6;">untuk program Pelatihan &amp; Sertifikasi BNSP</p>
                    <p style="color: #4338ca; font-size: 24px; font-weight: 800; font-family: monospace; letter-spacing: 2px; margin: 0 0 10px;">{{ $alumni['code'] }}</p>
                    <p style="color: #64748b; font-size: 12px; margin: 0; line-height: 1.6;">Berlaku s.d. {{ $alumni['valid_until'] }}. Sebutkan kode ini ke admin saat mendaftar.</p>
                </div>
                @if (! empty($alumni['url']))
                    <div style="padding-top: 14px;">
                        @include('emails.components.button', ['url' => $alumni['url'], 'text' => 'Lihat Program Sertifikasi BNSP', 'icon' => '🎯'])
                    </div>
                @endif
            </td>
        </tr>
    @endif

    {{-- Next Steps --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px 30px;" class="dark-bg-card">
            <div style="background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%); border-left: 4px solid #22c55e; border-radius: 8px; padding: 16px 20px;" class="dark-bg-highlight dark-border">
                <p style="color: #166534; font-size: 13px; font-weight: 700; margin: 0 0 6px;" class="dark-text-primary">
                    🎯 Langkah Selanjutnya
                </p>
                <p style="color: #166534; font-size: 12px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                    Bagikan pencapaian Anda di LinkedIn atau media sosial! Lanjutkan perjalanan belajar Anda dengan kursus lanjutan yang tersedia.
                </p>
            </div>
        </td>
    </tr>
@endsection

@section('footer-message')
    Kami bangga dengan pencapaian Anda! Teruslah belajar dan berkembang bersama {{ config('app.name') }}.
@endsection
