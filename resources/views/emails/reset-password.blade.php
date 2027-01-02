@extends('emails.layout.base')

{{-- Email tautan atur/reset kata sandi (App\Notifications\QueuedResetPassword). Semua data pengguna lewat {{ }} (di-escape):
     jangan kembali ke email markdown bawaan Laravel, karena nama pengguna (bebas diisi saat daftar) ikut diurai sebagai markdown. --}}

@section('title', $newAccount ? 'Atur Kata Sandi Akun Baru' : 'Atur Ulang Kata Sandi')

@section('content')
    {{-- Sapaan dan penjelasan --}}
    <tr>
        <td style="background-color: #ffffff; padding: 32px 40px 6px;" class="dark-bg-card">
            <h2 style="color: #1e293b; font-size: 22px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                {{ $name !== '' ? 'Halo, '.$name.'!' : 'Halo!' }} 👋
            </h2>
            <p style="color: #64748b; font-size: 14px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                @if($newAccount)
                    Akun Anda di LMS Trilogika sudah dibuat. Klik tombol di bawah ini untuk membuat kata sandi, lalu masuk dan mulai belajar.
                @else
                    Kami menerima permintaan untuk mengatur ulang kata sandi akun Anda di LMS Trilogika. Klik tombol di bawah ini untuk membuat kata sandi yang baru.
                @endif
            </p>
        </td>
    </tr>

    {{-- Tombol --}}
    <tr>
        <td style="background-color: #ffffff; padding: 24px 40px 10px;" class="dark-bg-card">
            @include('emails.components.button', [
                'url' => $url,
                'text' => $newAccount ? 'Atur Kata Sandi' : 'Atur Ulang Kata Sandi',
            ])
        </td>
    </tr>

    {{-- Masa berlaku dan catatan --}}
    <tr>
        <td style="background-color: #ffffff; padding: 14px 40px 6px;" class="dark-bg-card">
            <p style="color: #64748b; font-size: 14px; margin: 0 0 12px; line-height: 1.6;" class="dark-text-secondary">
                @if($newAccount)
                    Tautan ini berlaku selama {{ $expire }} menit. Setelah itu, Anda dapat meminta tautan yang baru lewat "Lupa Kata Sandi?" di halaman masuk.
                @else
                    Tautan ini berlaku selama {{ $expire }} menit. Setelah itu, Anda perlu meminta tautan yang baru.
                @endif
            </p>
            @unless($newAccount)
                <p style="color: #64748b; font-size: 14px; margin: 0 0 12px; line-height: 1.6;" class="dark-text-secondary">
                    Jika Anda tidak merasa meminta pengaturan ulang kata sandi, abaikan saja email ini. Kata sandi Anda tidak akan berubah.
                </p>
            @endunless
            <p style="color: #64748b; font-size: 14px; margin: 0;" class="dark-text-secondary">
                Salam, Tim Trilogika Edutama
            </p>
        </td>
    </tr>

    {{-- Tautan cadangan --}}
    <tr>
        <td style="background-color: #ffffff; padding: 18px 40px 30px;" class="dark-bg-card">
            <div style="border-top: 1px solid #e2e8f0; padding-top: 16px;" class="dark-divider">
                <p style="color: #94a3b8; font-size: 12px; margin: 0 0 6px; line-height: 1.6;" class="dark-text-muted">
                    Jika tombol "{{ $newAccount ? 'Atur Kata Sandi' : 'Atur Ulang Kata Sandi' }}" tidak berfungsi, salin dan tempel tautan di bawah ini ke peramban web Anda:
                </p>
                <p style="color: #4f46e5; font-size: 12px; margin: 0; line-height: 1.6; word-break: break-all;">
                    <a href="{{ $url }}" style="color: #4f46e5; text-decoration: underline;">{{ $url }}</a>
                </p>
            </div>
        </td>
    </tr>
@endsection

@section('footer-message')
    {{ $newAccount ? 'Email ini dikirim otomatis karena akun Anda baru dibuat di LMS Trilogika.' : 'Email ini dikirim otomatis karena ada pengajuan atur ulang kata sandi untuk akun Anda.' }}
@endsection
