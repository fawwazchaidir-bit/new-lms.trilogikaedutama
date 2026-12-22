@extends('emails.layout.base')

{{-- L-7 (butir e): ringkasan baris outbox FMS yang perlu ditinjau. HANYA hitungan, alasan, dan tautan: tanpa data pembeli, kode transaksi, atau nominal. Semua nilai lewat {{ }} (di-escape). --}}

@section('title', 'Outbox FMS perlu ditinjau')

@section('content')
    <tr>
        <td style="background-color: #ffffff; padding: 32px 40px 6px;" class="dark-bg-card">
            <h2 style="color: #1e293b; font-size: 22px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                {{ $total }} baris outbox FMS perlu ditinjau
            </h2>
            <p style="color: #64748b; font-size: 14px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                Baris-baris ini tidak dikirim ke FMS secara otomatis dan menunggu keputusan finance atau admin.
                @if ($oldestLabel !== null)
                    Yang tertua dibuat {{ $oldestLabel }}.
                @endif
            </p>
        </td>
    </tr>

    <tr>
        <td style="background-color: #ffffff; padding: 18px 40px 6px;" class="dark-bg-card">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size: 14px;">
                @foreach ($rows as $row)
                    <tr>
                        <td style="padding: 8px 12px 8px 0; color: #1e293b; border-bottom: 1px solid #e2e8f0;" class="dark-text-primary dark-border">
                            {{ $row['label'] }}
                            <span style="color: #94a3b8; font-size: 12px;" class="dark-text-muted">({{ $row['code'] }})</span>
                        </td>
                        <td align="right" style="padding: 8px 0; font-weight: 700; color: #1e293b; border-bottom: 1px solid #e2e8f0;" class="dark-text-primary dark-border">{{ $row['count'] }}</td>
                    </tr>
                @endforeach
                @if ($internalReviews > 0)
                    <tr>
                        <td style="padding: 8px 12px 8px 0; color: #1e293b; border-bottom: 1px solid #e2e8f0;" class="dark-text-primary dark-border">
                            Tinjauan internal (tidak pernah dikirim ke FMS)
                        </td>
                        <td align="right" style="padding: 8px 0; font-weight: 700; color: #1e293b; border-bottom: 1px solid #e2e8f0;" class="dark-text-primary dark-border">{{ $internalReviews }}</td>
                    </tr>
                @endif
            </table>
        </td>
    </tr>

    @if ($byTarget !== [])
        <tr>
            <td style="background-color: #ffffff; padding: 12px 40px 6px;" class="dark-bg-card">
                <p style="color: #64748b; font-size: 14px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                    Per target:
                    @foreach ($byTarget as $target => $count)
                        {{ $target }} {{ $count }}{{ $loop->last ? '.' : ',' }}
                    @endforeach
                </p>
            </td>
        </tr>
    @endif

    <tr>
        <td style="background-color: #ffffff; padding: 22px 40px 10px;" class="dark-bg-card">
            @include('emails.components.button', ['url' => $url, 'text' => 'Buka Outbox FMS'])
        </td>
    </tr>

    <tr>
        <td style="background-color: #ffffff; padding: 14px 40px 28px;" class="dark-bg-card">
            <p style="color: #64748b; font-size: 14px; margin: 0 0 8px; line-height: 1.6;" class="dark-text-secondary">
                Di halaman itu pilih filter Status "perlu ditinjau". Data pembeli sengaja tidak dimuat di email ini.
            </p>
            <p style="color: #94a3b8; font-size: 12px; margin: 0; line-height: 1.6; word-break: break-all;" class="dark-text-muted">
                Tautan: <a href="{{ $url }}" style="color: #4f46e5; text-decoration: underline;">{{ $url }}</a>
            </p>
        </td>
    </tr>
@endsection

@section('footer-message')
    Email ini dikirim otomatis ke alamat yang diatur di FMS_REVIEW_NOTIFY_EMAIL. Kosongkan pengaturan itu untuk mematikannya.
@endsection
