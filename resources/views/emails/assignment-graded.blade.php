@extends('emails.layout.base')

@section('title', 'Tugas Dinilai - ' . $course->title)

{{-- Data dari AssignmentGradedNotification: $score (float|null), $scoreLabel (teks Indonesia, mis. "87,5"), $needsRevision.
     Tingkat nilai: >= 75 sangat baik, >= 60 cukup, di bawahnya rendah; tanpa nilai tidak ada tingkat. --}}
@php
    $tier = $score === null ? 'none' : ($score >= 75 ? 'high' : ($score >= 60 ? 'mid' : 'low'));
    $lulus = $tier === 'high';
@endphp

@section('content')
    {{-- Status Badge --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px;" class="dark-bg-card">
            @include('emails.components.badge', [
                'type' => $needsRevision ? 'warning' : ($score === null ? 'info' : ($tier === 'high' ? 'success' : ($tier === 'mid' ? 'warning' : 'error'))),
                'text' => $needsRevision ? 'Tugas Perlu Direvisi' : ($score === null ? 'Tugas Sudah Dinilai' : 'Nilai: ' . $scoreLabel)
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
                @if($needsRevision)
                    Instruktur meminta Anda memperbaiki tugas. Lihat masukan di bawah ini, lalu kumpulkan kembali.
                @else
                    Tugas Anda telah dinilai oleh instruktur. Lihat detail penilaian di bawah ini.
                @endif
            </p>
        </td>
    </tr>

    {{-- Assignment Info Card --}}
    <tr>
        <td style="background-color: #ffffff; padding: 20px 40px;" class="dark-bg-card">
            @component('emails.components.card', ['title' => 'Detail Tugas', 'icon' => '📝'])
                <h3 style="color: #1e293b; font-size: 18px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                    Tugas Akhir
                </h3>
                
                <p style="color: #64748b; font-size: 13px; margin: 0 0 4px;" class="dark-text-secondary">
                    Kursus: <strong style="color: #4f46e5;">{{ $course->title }}</strong>
                </p>
                
                <p style="color: #64748b; font-size: 13px; margin: 0;" class="dark-text-secondary">
                    Dikumpulkan: {{ $submission->created_at->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB
                </p>
            @endcomponent
        </td>
    </tr>

    {{-- Grade Breakdown --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px 20px;" class="dark-bg-card">
            <table width="100%" cellspacing="0" cellpadding="0" style="border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden;" class="dark-border">
                {{-- Grade Row --}}
                <tr>
                    <td style="padding: 16px 20px; background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);" class="dark-bg-highlight">
                        <table width="100%" cellspacing="0" cellpadding="0">
                            <tr>
                                <td>
                                    <p style="color: #94a3b8; font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin: 0 0 4px; font-weight: 600;" class="dark-text-muted">
                                        {{ $score === null ? 'Hasil Penilaian' : 'Nilai Anda' }}
                                    </p>
                                    <p style="color: #4f46e5; font-size: {{ $score === null ? '22px' : '32px' }}; font-weight: 800; margin: 0; line-height: 1;">
                                        {{ $score === null ? ($needsRevision ? 'Perlu Revisi' : 'Sudah Dinilai') : $scoreLabel }}
                                    </p>
                                </td>
                                <td align="right" style="vertical-align: top;">
                                    @if($needsRevision)
                                        <div style="background: #fef3c7; border-radius: 8px; padding: 8px 16px; display: inline-block;">
                                            <span style="color: #d97706; font-size: 13px; font-weight: 700;">✏️ Perlu Revisi</span>
                                        </div>
                                    @elseif($tier === 'high')
                                        <div style="background: #ecfdf5; border-radius: 8px; padding: 8px 16px; display: inline-block;">
                                            <span style="color: #059669; font-size: 13px; font-weight: 700;">🎉 Luar Biasa!</span>
                                        </div>
                                    @elseif($tier === 'mid')
                                        <div style="background: #fef3c7; border-radius: 8px; padding: 8px 16px; display: inline-block;">
                                            <span style="color: #d97706; font-size: 13px; font-weight: 700;">👍 Kerja Bagus!</span>
                                        </div>
                                    @elseif($tier === 'low')
                                        <div style="background: #fee2e2; border-radius: 8px; padding: 8px 16px; display: inline-block;">
                                            <span style="color: #dc2626; font-size: 13px; font-weight: 700;">💪 Terus Berusaha!</span>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- Baris masukan --}}
                @if($submission->feedback)
                    <tr>
                        <td style="padding: 16px 20px; border-top: 1px solid #e2e8f0;" class="dark-border dark-bg-card">
                            <p style="color: #94a3b8; font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin: 0 0 8px; font-weight: 600;" class="dark-text-muted">
                                💬 Masukan dari Instruktur
                            </p>
                            <p style="color: #475569; font-size: 13px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                                {{ $submission->feedback }}
                            </p>
                        </td>
                    </tr>
                @endif

                {{-- Graded By & Date --}}
                <tr>
                    <td style="padding: 14px 20px; border-top: 1px solid #f1f5f9; background-color: #f8fafc;" class="dark-border dark-bg-highlight">
                        <table width="100%" cellspacing="0" cellpadding="0">
                            <tr>
                                <td style="color: #64748b; font-size: 12px;" class="dark-text-muted">
                                    Dinilai pada: {{ ($submission->graded_at ?? $submission->updated_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB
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
        <td style="background-color: #ffffff; padding: 10px 40px 30px;" class="dark-bg-card">
            @include('emails.components.button', [
                'url' => route('classroom.show', $course->slug),
                'text' => 'Lihat Detail Tugas',
                'icon' => '📋'
            ])
        </td>
    </tr>

    {{-- Motivational Message --}}
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px 30px;" class="dark-bg-card">
            <div style="background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%); border-left: 4px solid #f59e0b; border-radius: 8px; padding: 16px 20px;" class="dark-bg-highlight dark-border">
                <p style="color: #92400e; font-size: 13px; font-weight: 700; margin: 0 0 6px;" class="dark-text-primary">
                    💡 {{ $needsRevision ? 'Perbaiki dan Kumpulkan Kembali' : ($lulus ? 'Pertahankan Prestasi Anda!' : 'Jangan Menyerah!') }}
                </p>
                <p style="color: #92400e; font-size: 12px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                    @if($needsRevision)
                        Baca masukan instruktur dengan teliti, perbaiki tugas Anda, lalu kumpulkan kembali dari halaman kursus.
                    @elseif($lulus)
                        Kerja bagus! Terus tingkatkan kemampuan Anda dengan mengerjakan tugas-tugas berikutnya.
                    @else
                        Belajar adalah proses. Tinjau kembali materi dan jangan ragu untuk bertanya kepada instruktur.
                    @endif
                </p>
            </div>
        </td>
    </tr>
@endsection

@section('footer-message')
    Terus semangat belajar! Setiap usaha Anda membawa Anda lebih dekat ke tujuan.
@endsection
