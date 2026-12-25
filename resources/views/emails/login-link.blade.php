@extends('emails.layout.base')

{{-- Paket E (E1, 2.4): email tautan masuk. Semua data pengguna lewat {{ }} (di-escape). --}}

@section('title', 'Tautan Masuk LMS Trilogika')

@section('content')
    <tr>
        <td style="background-color: #ffffff; padding: 32px 40px 6px;" class="dark-bg-card">
            <h2 style="color: #1e293b; font-size: 22px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                {{ $name !== '' ? 'Halo, '.$name.'!' : 'Halo!' }}
            </h2>
            <p style="color: #64748b; font-size: 14px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                Klik tombol di bawah ini untuk masuk ke LMS Trilogika tanpa mengetik kata sandi.
            </p>
        </td>
    </tr>

    <tr>
        <td style="background-color: #ffffff; padding: 24px 40px 10px;" class="dark-bg-card">
            @include('emails.components.button', ['url' => $url, 'text' => 'Masuk ke LMS'])
        </td>
    </tr>

    <tr>
        <td style="background-color: #ffffff; padding: 14px 40px 6px;" class="dark-bg-card">
            <p style="color: #64748b; font-size: 14px; margin: 0 0 12px; line-height: 1.6;" class="dark-text-secondary">
                Tautan ini berlaku {{ $minutes }} menit dan hanya bisa dipakai satu kali.
                Jika Anda tidak merasa memintanya, abaikan saja email ini: tidak ada yang berubah di akun Anda.
            </p>
            <p style="color: #64748b; font-size: 14px; margin: 0;" class="dark-text-secondary">
                Salam, Tim Trilogika Edutama
            </p>
        </td>
    </tr>

    <tr>
        <td style="background-color: #ffffff; padding: 18px 40px 30px;" class="dark-bg-card">
            <div style="border-top: 1px solid #e2e8f0; padding-top: 16px;" class="dark-divider">
                <p style="color: #94a3b8; font-size: 12px; margin: 0 0 6px; line-height: 1.6;" class="dark-text-muted">
                    Jika tombol "Masuk ke LMS" tidak berfungsi, salin dan tempel tautan di bawah ini ke peramban web Anda:
                </p>
                <p style="color: #4f46e5; font-size: 12px; margin: 0; line-height: 1.6; word-break: break-all;">
                    <a href="{{ $url }}" style="color: #4f46e5; text-decoration: underline;">{{ $url }}</a>
                </p>
            </div>
        </td>
    </tr>
@endsection

@section('footer-message')
    Email ini dikirim otomatis karena ada permintaan tautan masuk untuk akun Anda.
@endsection
