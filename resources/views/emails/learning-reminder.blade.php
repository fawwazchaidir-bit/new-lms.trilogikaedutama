@extends('emails.layout.base')

@section('title', 'Ayo Lanjutkan Belajar - ' . $course->title)

@section('content')
    {{-- Status Badge --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px;" class="dark-bg-card">
            @include('emails.components.badge', ['type' => 'info', 'text' => 'Pengingat Belajar'])
        </td>
    </tr>

    {{-- Greeting --}}
    <tr>
        <td style="background-color: #ffffff; padding: 24px 40px 6px;" class="dark-bg-card">
            <h2 style="color: #1e293b; font-size: 22px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                Halo, {{ $student->name }}! 👋
            </h2>
            <p style="color: #64748b; font-size: 14px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                Kami perhatikan Anda belum melanjutkan kursus <strong style="color: #4f46e5;">{{ $course->title }}</strong> akhir-akhir ini.
                Jangan biarkan semangat belajar Anda padam!
            </p>
        </td>
    </tr>

    {{-- Kartu kemajuan --}}
    <tr>
        <td style="background-color: #ffffff; padding: 20px 40px;" class="dark-bg-card">
            @component('emails.components.card', ['title' => 'Kemajuan Anda', 'icon' => '📊'])
                <table width="100%" cellspacing="0" cellpadding="0">
                    {{-- Bilah kemajuan --}}
                    <tr>
                        <td style="padding-bottom: 16px;">
                            <div style="background-color: #e2e8f0; border-radius: 50px; height: 12px; overflow: hidden; position: relative;" class="dark-bg-highlight">
                                <div style="background: linear-gradient(90deg, #4f46e5 0%, #7c3aed 100%); height: 100%; width: {{ $progress }}%; border-radius: 50px; transition: width 0.3s ease;"></div>
                            </div>
                            <div style="text-align: center; margin-top: 8px;">
                                <span style="color: #4f46e5; font-size: 24px; font-weight: 800;">{{ $progress }}%</span>
                                <span style="color: #94a3b8; font-size: 13px; margin-left: 4px;" class="dark-text-muted">Selesai</span>
                            </div>
                        </td>
                    </tr>

                    {{-- Stats --}}
                    <tr>
                        <td>
                            <table width="100%" cellspacing="0" cellpadding="0" style="background-color: #f8fafc; border-radius: 8px; padding: 16px;" class="dark-bg-highlight">
                                <tr>
                                    <td width="50%" style="padding: 8px; text-align: center; border-right: 1px solid #e2e8f0;" class="dark-border">
                                        <div style="color: #22c55e; font-size: 28px; font-weight: 800; margin-bottom: 4px;">
                                            {{ $completedLessons }}
                                        </div>
                                        <div style="color: #64748b; font-size: 12px;" class="dark-text-muted">
                                            Materi Selesai
                                        </div>
                                    </td>
                                    <td width="50%" style="padding: 8px; text-align: center;">
                                        <div style="color: #f59e0b; font-size: 28px; font-weight: 800; margin-bottom: 4px;">
                                            {{ $totalLessons - $completedLessons }}
                                        </div>
                                        <div style="color: #64748b; font-size: 12px;" class="dark-text-muted">
                                            Materi Tersisa
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Last Activity --}}
                    @if(isset($lastActivity))
                        <tr>
                            <td style="padding-top: 12px;">
                                <p style="color: #94a3b8; font-size: 12px; margin: 0; text-align: center;" class="dark-text-muted">
                                    ⏰ Aktivitas terakhir: {{ $lastActivity }}
                                </p>
                            </td>
                        </tr>
                    @endif
                </table>
            @endcomponent
        </td>
    </tr>

    {{-- Motivation --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px 20px;" class="dark-bg-card">
            <div style="background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%); border-left: 4px solid #f59e0b; border-radius: 8px; padding: 20px; text-align: center;" class="dark-bg-highlight dark-border">
                <div style="font-size: 48px; margin-bottom: 12px;">💪</div>
                <p style="color: #92400e; font-size: 15px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                    Konsistensi adalah Kunci Kesuksesan
                </p>
                <p style="color: #92400e; font-size: 13px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                    Luangkan waktu 15-20 menit hari ini untuk melanjutkan pelajaran berikutnya.
                    Setiap langkah kecil membawa Anda lebih dekat ke tujuan!
                </p>
            </div>
        </td>
    </tr>

    {{-- CTA Button --}}
    <tr>
        <td style="background-color: #ffffff; padding: 10px 40px 30px;" class="dark-bg-card">
            @include('emails.components.button', [
                'url' => route('classroom.show', $course->slug),
                'text' => 'Lanjutkan Belajar',
                'icon' => '🚀'
            ])
        </td>
    </tr>

    {{-- Learning Tips --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px 30px;" class="dark-bg-card">
            @component('emails.components.card', ['title' => 'Tips Belajar Efektif', 'icon' => '💡'])
                <table width="100%" cellspacing="0" cellpadding="0">
                    <tr>
                        <td style="padding: 6px 0; font-size: 13px; color: #475569;" class="dark-text-secondary">
                            <span style="color: #3b82f6; margin-right: 8px;">1.</span>
                            Buat jadwal belajar rutin setiap hari
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 6px 0; font-size: 13px; color: #475569;" class="dark-text-secondary">
                            <span style="color: #3b82f6; margin-right: 8px;">2.</span>
                            Fokus pada satu topik sampai tuntas
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 6px 0; font-size: 13px; color: #475569;" class="dark-text-secondary">
                            <span style="color: #3b82f6; margin-right: 8px;">3.</span>
                            Praktek langsung setiap materi yang dipelajari
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 6px 0; font-size: 13px; color: #475569;" class="dark-text-secondary">
                            <span style="color: #3b82f6; margin-right: 8px;">4.</span>
                            Jangan ragu bertanya jika ada yang kurang jelas
                        </td>
                    </tr>
                </table>
            @endcomponent
        </td>
    </tr>
@endsection

@section('footer-message')
    Kami mendukung perjalanan belajar Anda. Tetap semangat dan terus maju!
@endsection
