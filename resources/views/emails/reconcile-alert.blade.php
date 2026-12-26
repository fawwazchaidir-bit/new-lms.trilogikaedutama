@extends('emails.layout.base')

{{-- L-17 (2.2): peringatan rekonsiliasi Midtrans per jam. HANYA kode transaksi, kategori, dan label tetap: tanpa nama, email, user_id, atau nominal. Semua nilai lewat {{ }} (di-escape). --}}

@section('title', 'Rekonsiliasi Midtrans perlu perhatian')

@section('content')
    <tr>
        <td style="background-color: #ffffff; padding: 32px 40px 6px;" class="dark-bg-card">
            <h2 style="color: #1e293b; font-size: 22px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                {{ $total > 0 ? $total.' transaksi perlu perhatian' : 'Pemeriksaan per jam terpotong' }}
            </h2>
            <p style="color: #64748b; font-size: 14px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                Ditemukan oleh pemeriksaan otomatis terhadap Midtrans (jaring pengaman per jam). Peringatan yang sama untuk kode yang sama dikirim paling banyak sekali sehari.
            </p>
        </td>
    </tr>

    <tr>
        <td style="background-color: #ffffff; padding: 18px 40px 6px;" class="dark-bg-card">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size: 14px;" data-reconcile>
                @foreach ($rows as $row)
                    <tr>
                        <td style="padding: 8px 12px 8px 0; color: #1e293b; border-bottom: 1px solid #e2e8f0;" class="dark-text-primary dark-border">
                            <strong>{{ $row['code'] }}</strong><br>
                            {{ $row['label'] }}
                            <span style="color: #94a3b8; font-size: 12px;" class="dark-text-muted">({{ $row['category'] }})</span>
                        </td>
                    </tr>
                @endforeach
            </table>
        </td>
    </tr>

    <tr>
        <td style="background-color: #ffffff; padding: 22px 40px 10px;" class="dark-bg-card">
            @include('emails.components.button', ['url' => $tautan, 'text' => 'Buka Pembayaran'])
        </td>
    </tr>

    <tr>
        <td style="background-color: #ffffff; padding: 14px 40px 28px;" class="dark-bg-card">
            <p style="color: #64748b; font-size: 14px; margin: 0 0 8px; line-height: 1.6;" class="dark-text-secondary">
                Cari kode di halaman itu untuk rincian dan tindakannya. Data pembeli sengaja tidak dimuat di email ini.
            </p>
            <p style="color: #94a3b8; font-size: 12px; margin: 0; line-height: 1.6; word-break: break-all;" class="dark-text-muted">
                Tautan: <a href="{{ $tautan }}" style="color: #4f46e5; text-decoration: underline;">{{ $tautan }}</a>
            </p>
        </td>
    </tr>
@endsection

@section('footer-message')
    Email ini dikirim otomatis ke alamat yang diatur di RECONCILE_NOTIFY_EMAIL (atau FMS_REVIEW_NOTIFY_EMAIL bila itu kosong). Kosongkan keduanya untuk mematikannya.
@endsection
