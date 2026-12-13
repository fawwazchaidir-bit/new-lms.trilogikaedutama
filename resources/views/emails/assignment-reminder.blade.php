@extends('emails.layout.base')

@section('title', 'Pengingat Batas Waktu Tugas - ' . $assignment->title)

@section('content')
    {{-- Status Badge --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px;" class="dark-bg-card">
            @include('emails.components.badge', [
                'type' => $daysLeft <= 1 ? 'error' : ($daysLeft <= 3 ? 'warning' : 'info'),
                'text' => $daysLeft <= 1 ? 'Batas Waktu Besok!' : ($daysLeft <= 3 ? 'Batas Waktu Dekat' : 'Pengingat Tugas')
            ])
        </td>
    </tr>

    {{-- Greeting --}}
    <tr>
        <td style="background-color: #ffffff; padding: 24px 40px 6px;" class="dark-bg-card">
            <h2 style="color: #1e293b; font-size: 22px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                Halo, {{ $student->name }}! 👋
            </h2>
            <p style="color: #64748b; font-size: 14px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                @if($daysLeft <= 1)
                    ⚠️ Perhatian! Tugas Anda akan <strong style="color: #dc2626;">berakhir besok</strong>. Segera kumpulkan sebelum terlambat!
                @else
                    Jangan lupa untuk mengerjakan tugas yang akan segera berakhir.
                @endif
            </p>
        </td>
    </tr>

    {{-- Countdown Card --}}
    <tr>
        <td style="background-color: #ffffff; padding: 20px 40px;" class="dark-bg-card">
            <div style="background: linear-gradient(135deg, {{ $daysLeft <= 1 ? '#fee2e2' : ($daysLeft <= 3 ? '#fef3c7' : '#dbeafe') }} 0%, {{ $daysLeft <= 1 ? '#fecaca' : ($daysLeft <= 3 ? '#fde68a' : '#bfdbfe') }} 100%); border-radius: 12px; padding: 24px; text-align: center;" class="dark-bg-highlight">
                <p style="color: {{ $daysLeft <= 1 ? '#991b1b' : ($daysLeft <= 3 ? '#92400e' : '#1e40af') }}; font-size: 13px; font-weight: 600; margin: 0 0 8px; text-transform: uppercase; letter-spacing: 1px;" class="dark-text-muted">
                    ⏰ Sisa Waktu
                </p>
                <div style="color: {{ $daysLeft <= 1 ? '#dc2626' : ($daysLeft <= 3 ? '#f59e0b' : '#2563eb') }}; font-size: 48px; font-weight: 800; margin: 0 0 8px; line-height: 1;">
                    {{ $daysLeft }}
                </div>
                <p style="color: {{ $daysLeft <= 1 ? '#991b1b' : ($daysLeft <= 3 ? '#92400e' : '#1e40af') }}; font-size: 15px; font-weight: 600; margin: 0;" class="dark-text-secondary">
                    {{ $daysLeft === 1 ? 'Hari' : 'Hari' }}
                </p>
            </div>
        </td>
    </tr>

    {{-- Assignment Details --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px 20px;" class="dark-bg-card">
            @component('emails.components.card', ['title' => 'Detail Tugas', 'icon' => '📝'])
                <h3 style="color: #1e293b; font-size: 18px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                    {{ $assignment->title }}
                </h3>
                
                <p style="color: #64748b; font-size: 13px; margin: 0 0 4px;" class="dark-text-secondary">
                    Kursus: <strong style="color: #4f46e5;">{{ $course->title }}</strong>
                </p>

                @if($assignment->description)
                    <p style="color: #475569; font-size: 13px; margin: 12px 0 0; line-height: 1.6;" class="dark-text-secondary">
                        {{ Str::limit(strip_tags($assignment->description), 200) }}
                    </p>
                @endif

                {{-- Info batas waktu --}}
                <table width="100%" cellspacing="0" cellpadding="0" style="margin-top: 16px; background-color: #f1f5f9; border-radius: 8px; padding: 12px;" class="dark-bg-highlight">
                    <tr>
                        <td style="padding: 4px 0;">
                            <table width="100%" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td style="color: #64748b; font-size: 12px;" class="dark-text-muted">
                                        📅 Batas Waktu
                                    </td>
                                    <td align="right" style="color: #dc2626; font-size: 13px; font-weight: 700;">
                                        {{ $deadline->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    @if(isset($points))
                        <tr>
                            <td style="padding: 4px 0;">
                                <table width="100%" cellspacing="0" cellpadding="0">
                                    <tr>
                                        <td style="color: #64748b; font-size: 12px;" class="dark-text-muted">
                                            🎯 Nilai Maksimal
                                        </td>
                                        <td align="right" style="color: #1e293b; font-size: 13px; font-weight: 600;" class="dark-text-primary">
                                            {{ $points }} poin
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    @endif
                </table>
            @endcomponent
        </td>
    </tr>

    {{-- CTA Button --}}
    <tr>
        <td style="background-color: #ffffff; padding: 10px 40px 30px;" class="dark-bg-card">
            @include('emails.components.button', [
                'url' => route('classroom.show', [$course->slug, $assignment->id]),
                'text' => 'Kerjakan Tugas',
                'icon' => '✍️'
            ])
        </td>
    </tr>

    {{-- Tips --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px 30px;" class="dark-bg-card">
            <div style="background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%); border-left: 4px solid #3b82f6; border-radius: 8px; padding: 16px 20px;" class="dark-bg-highlight dark-border">
                <p style="color: #1e40af; font-size: 13px; font-weight: 700; margin: 0 0 6px;" class="dark-text-primary">
                    💡 Tips Mengerjakan Tugas
                </p>
                <p style="color: #1e40af; font-size: 12px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                    @if($daysLeft <= 1)
                        Jangan menunda! Segera kerjakan tugas Anda sekarang untuk menghindari keterlambatan.
                    @else
                        Baca instruksi dengan teliti, review materi yang relevan, dan jangan ragu untuk bertanya jika ada yang kurang jelas.
                    @endif
                </p>
            </div>
        </td>
    </tr>
@endsection

@section('footer-message')
    Semoga sukses dengan tugas Anda! Jangan lupa kumpulkan sebelum batas waktu.
@endsection
