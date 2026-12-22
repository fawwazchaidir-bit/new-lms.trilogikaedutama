@extends('emails.layout.base')

@section('title', 'Selamat Bergabung - ' . $course->title)

@section('content')
    {{-- Status Badge --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px;" class="dark-bg-card">
            @include('emails.components.badge', ['type' => 'success', 'text' => 'Pendaftaran Berhasil'])
        </td>
    </tr>

    {{-- Greeting --}}
    <tr>
        <td style="background-color: #ffffff; padding: 24px 40px 6px;" class="dark-bg-card">
            <h2 style="color: #1e293b; font-size: 22px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                Halo, {{ $student->name }}! 👋
            </h2>
            <p style="color: #64748b; font-size: 14px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                Selamat! Anda telah berhasil terdaftar di kursus <strong style="color: #4f46e5;">{{ $course->title }}</strong>.
                Mari mulai perjalanan belajar Anda!
            </p>
        </td>
    </tr>

    {{-- Course Card --}}
    <tr>
        <td style="background-color: #ffffff; padding: 20px 40px;" class="dark-bg-card">
            @component('emails.components.card', ['title' => 'Detail Kursus', 'icon' => '📚'])
                <h3 style="color: #1e293b; font-size: 18px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                    {{ $course->title }}
                </h3>
                
                @if($course->instructor)
                    <p style="color: #64748b; font-size: 13px; margin: 0 0 12px;" class="dark-text-secondary">
                        Oleh <strong>{{ $course->instructor->name }}</strong>
                    </p>
                @endif

                @if($course->description)
                    <p style="color: #475569; font-size: 13px; margin: 0 0 16px; line-height: 1.6;" class="dark-text-secondary">
                        {{ Str::limit(strip_tags($course->description), 150) }}
                    </p>
                @endif

                {{-- Course Stats --}}
                <table width="100%" cellspacing="0" cellpadding="0" style="margin-top: 12px;">
                    <tr>
                        <td style="padding: 8px 0;">
                            <table cellspacing="0" cellpadding="0">
                                <tr>
                                    <td style="padding-right: 20px;">
                                        <span style="color: #94a3b8; font-size: 12px;" class="dark-text-muted">📖 Materi:</span>
                                        <strong style="color: #1e293b; font-size: 13px; margin-left: 4px;" class="dark-text-primary">{{ $totalLessons ?? 0 }}</strong>
                                    </td>
                                    <td style="padding-right: 20px;">
                                        <span style="color: #94a3b8; font-size: 12px;" class="dark-text-muted">⏱️ Durasi:</span>
                                        <strong style="color: #1e293b; font-size: 13px; margin-left: 4px;" class="dark-text-primary">{{ $course->duration ?? '-' }}</strong>
                                    </td>
                                    <td>
                                        <span style="color: #94a3b8; font-size: 12px;" class="dark-text-muted">📊 Tingkat:</span>
                                        <strong style="color: #1e293b; font-size: 13px; margin-left: 4px;" class="dark-text-primary">{{ ['beginner' => 'Pemula', 'intermediate' => 'Menengah', 'advanced' => 'Mahir'][strtolower((string) ($course->level ?? 'beginner'))] ?? ucfirst((string) $course->level) }}</strong>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            @endcomponent
        </td>
    </tr>

    {{-- What's Included --}}
    <tr>
        <td style="background-color: #ffffff; padding: 10px 40px 20px;" class="dark-bg-card">
            @component('emails.components.card', ['title' => 'Yang Akan Anda Dapatkan', 'icon' => '✨'])
                <table width="100%" cellspacing="0" cellpadding="0">
                    <tr>
                        <td style="padding: 4px 0; font-size: 13px; color: #475569;" class="dark-text-secondary">
                            <span style="color: #22c55e; margin-right: 8px;">✓</span>
                            {{ $accessLine ?? 'Akses selamanya ke semua materi kursus' }}
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 4px 0; font-size: 13px; color: #475569;" class="dark-text-secondary">
                            <span style="color: #22c55e; margin-right: 8px;">✓</span>
                            Video pembelajaran berkualitas tinggi
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 4px 0; font-size: 13px; color: #475569;" class="dark-text-secondary">
                            <span style="color: #22c55e; margin-right: 8px;">✓</span>
                            Tugas dan latihan praktis
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 4px 0; font-size: 13px; color: #475569;" class="dark-text-secondary">
                            <span style="color: #22c55e; margin-right: 8px;">✓</span>
                            Sertifikat setelah menyelesaikan kursus
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 4px 0; font-size: 13px; color: #475569;" class="dark-text-secondary">
                            <span style="color: #22c55e; margin-right: 8px;">✓</span>
                            Dukungan dari instruktur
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
                'url' => route('classroom.show', $course->slug),
                'text' => 'Mulai Belajar Sekarang',
                'icon' => '🚀'
            ])
        </td>
    </tr>

    {{-- Tips Section --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px 30px;" class="dark-bg-card">
            <div style="background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%); border-left: 4px solid #3b82f6; border-radius: 8px; padding: 16px 20px;" class="dark-bg-highlight dark-border">
                <p style="color: #1e40af; font-size: 13px; font-weight: 700; margin: 0 0 6px;" class="dark-text-primary">
                    💡 Tips Belajar Efektif
                </p>
                <p style="color: #1e40af; font-size: 12px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                    Luangkan waktu 20-30 menit setiap hari untuk belajar. Konsistensi adalah kunci kesuksesan!
                </p>
            </div>
        </td>
    </tr>
@endsection

@section('footer-message')
    Terima kasih telah bergabung dengan {{ config('app.name') }}. Selamat belajar dan semoga sukses!
@endsection
