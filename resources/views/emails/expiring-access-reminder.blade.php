@extends('emails.layout.base')

@section('title', 'Masa akses kelas segera berakhir - ' . $course->title)

@section('content')
    <tr>
        <td style="background-color: #ffffff; padding: 0 40px;" class="dark-bg-card">
            @include('emails.components.badge', ['type' => 'info', 'text' => 'Pengingat Masa Akses'])
        </td>
    </tr>

    <tr>
        <td style="background-color: #ffffff; padding: 24px 40px 6px;" class="dark-bg-card">
            <h2 style="color: #1e293b; font-size: 22px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                Halo, {{ $student->name }}!
            </h2>
            <p style="color: #64748b; font-size: 14px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                Masa akses kelas <strong style="color: #4f46e5;">{{ $course->title }}</strong> berakhir pada
                <strong>{{ $expiresAt->translatedFormat('d F Y') }}</strong>
                @if ($daysLeft > 0)({{ $daysLeft }} hari lagi)@endif.
            </p>
        </td>
    </tr>

    <tr>
        <td style="background-color: #ffffff; padding: 20px 40px;" class="dark-bg-card">
            <div style="background-color: #f8fafc; border-radius: 8px; padding: 16px;" class="dark-bg-highlight">
                <p style="color: #475569; font-size: 14px; margin: 0 0 8px; line-height: 1.6;" class="dark-text-secondary">
                    Setelah tanggal itu materi, kuis, dan tugas terkunci. Nilai, progres belajar, dan sertifikat yang sudah terbit tetap tersimpan, dan sertifikat tetap bisa diunduh.
                </p>
                @if ($renewable)
                    <p style="color: #475569; font-size: 14px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                        Ingin lanjut belajar lebih lama? Perpanjang akses sebelum tanggal tersebut: masa akses baru dihitung dari tanggal berakhirnya, jadi tidak ada hari yang hilang.
                    </p>
                @else
                    <p style="color: #475569; font-size: 14px; margin: 0; line-height: 1.6;" class="dark-text-secondary" data-access-admin>
                        {{ $adminMessage }}
                    </p>
                @endif
            </div>
        </td>
    </tr>

    <tr>
        <td style="background-color: #ffffff; padding: 10px 40px 30px;" class="dark-bg-card">
            @if ($renewable)
                @include('emails.components.button', ['url' => $renewUrl, 'text' => 'Perpanjang Akses', 'icon' => '🔁'])
            @elseif ($adminUrl)
                @include('emails.components.button', ['url' => $adminUrl, 'text' => 'Hubungi Admin', 'icon' => '💬'])
            @endif
            <p style="color: #94a3b8; font-size: 12px; margin: 16px 0 0; text-align: center;" class="dark-text-muted">
                Atau <a href="{{ $continueUrl }}" style="color: #4f46e5;">lanjutkan belajar</a> selagi akses Anda masih berlaku.
            </p>
        </td>
    </tr>
@endsection
