@extends('emails.layout.base')

@section('title', 'Tugas Baru Masuk - ' . $submission->lesson->title)

@section('content')
    {{-- Status Badge --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px;" class="dark-bg-card">
            @include('emails.components.badge', ['type' => 'info', 'text' => 'Tugas Baru Masuk'])
        </td>
    </tr>

    {{-- Greeting --}}
    <tr>
        <td style="background-color: #ffffff; padding: 24px 40px 6px;" class="dark-bg-card">
            <h2 style="color: #1e293b; font-size: 22px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                Halo, {{ $instructor->name }}! 👋
            </h2>
            <p style="color: #64748b; font-size: 14px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                Seorang siswa baru saja mengumpulkan tugas di kursus Anda. Mohon review dan berikan penilaian.
            </p>
        </td>
    </tr>

    {{-- Student Info --}}
    <tr>
        <td style="background-color: #ffffff; padding: 20px 40px;" class="dark-bg-card">
            @component('emails.components.card', ['title' => 'Informasi Siswa', 'icon' => '👤'])
                <table width="100%" cellspacing="0" cellpadding="0">
                    <tr>
                        <td style="padding-bottom: 12px;">
                            <h3 style="color: #1e293b; font-size: 18px; font-weight: 700; margin: 0;" class="dark-text-primary">
                                {{ $submission->user->name }}
                            </h3>
                            @if($submission->user->email)
                                <p style="color: #64748b; font-size: 13px; margin: 4px 0 0;" class="dark-text-secondary">
                                    ✉️ {{ $submission->user->email }}
                                </p>
                            @endif
                        </td>
                    </tr>
                </table>
            @endcomponent
        </td>
    </tr>

    {{-- Detail tugas --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px 20px;" class="dark-bg-card">
            @component('emails.components.card', ['title' => 'Detail Tugas', 'icon' => '📝'])
                <h3 style="color: #1e293b; font-size: 18px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                    {{ $submission->lesson->title }}
                </h3>
                
                <p style="color: #64748b; font-size: 13px; margin: 0 0 4px;" class="dark-text-secondary">
                    Kursus: <strong style="color: #4f46e5;">{{ $submission->course->title }}</strong>
                </p>

                <p style="color: #64748b; font-size: 13px; margin: 0 0 16px;" class="dark-text-secondary">
                    ⏰ Dikumpulkan: {{ $submission->created_at->translatedFormat('d M Y, H:i') }} WIB
                </p>

                {{-- Pratinjau jawaban --}}
                @if($submission->content)
                    <div style="background-color: #f8fafc; border-left: 3px solid #4f46e5; border-radius: 4px; padding: 12px 16px; margin-top: 12px;" class="dark-bg-highlight dark-border">
                        <p style="color: #94a3b8; font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin: 0 0 6px; font-weight: 600;" class="dark-text-muted">
                            Jawaban Siswa
                        </p>
                        <p style="color: #475569; font-size: 13px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                            {{ Str::limit(strip_tags($submission->content), 200) }}
                        </p>
                    </div>
                @endif

                {{-- Attachments --}}
                @if(isset($hasAttachment) && $hasAttachment)
                    <div style="background-color: #f1f5f9; border-radius: 8px; padding: 10px 14px; margin-top: 12px;" class="dark-bg-highlight">
                        <p style="color: #64748b; font-size: 12px; margin: 0;" class="dark-text-muted">
                            📎 File terlampir (lihat detail di dashboard)
                        </p>
                    </div>
                @endif

                {{-- Status penilaian --}}
                <table width="100%" cellspacing="0" cellpadding="0" style="margin-top: 16px;">
                    <tr>
                        <td style="padding: 12px; background-color: #f8fafc; border-radius: 8px; text-align: center;" class="dark-bg-highlight">
                            <p style="color: #94a3b8; font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin: 0 0 4px;" class="dark-text-muted">
                                Status
                            </p>
                            <p style="color: #f59e0b; font-size: 15px; font-weight: 700; margin: 0;">
                                ⏳ Menunggu Penilaian
                            </p>
                        </td>
                    </tr>
                </table>
            @endcomponent
        </td>
    </tr>

    {{-- CTA Button --}}
    <tr>
        <td style="background-color: #ffffff; padding: 10px 40px 30px;" class="dark-bg-card">
            @include('emails.components.button', [
                'url' => route('admin.courses'),
                'text' => 'Tinjau & Nilai Tugas',
                'icon' => '✅'
            ])
        </td>
    </tr>

    {{-- Reminder --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px 30px;" class="dark-bg-card">
            <div style="background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%); border-left: 4px solid #f59e0b; border-radius: 8px; padding: 16px 20px;" class="dark-bg-highlight dark-border">
                <p style="color: #92400e; font-size: 13px; font-weight: 700; margin: 0 0 6px;" class="dark-text-primary">
                    💡 Catatan Penting
                </p>
                <p style="color: #92400e; font-size: 12px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                    Berikan feedback yang konstruktif dan detail untuk membantu siswa berkembang. Siswa menunggu penilaian Anda!
                </p>
            </div>
        </td>
    </tr>
@endsection

@section('footer-message')
    Terima kasih atas dedikasi Anda sebagai instruktur di {{ config('app.name') }}.
@endsection
