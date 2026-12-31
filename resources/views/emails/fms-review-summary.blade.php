@extends('emails.layout.base')

{{-- L-7 (butir e): ringkasan baris outbox FMS yang perlu ditinjau. HANYA hitungan, alasan, dan tautan: tanpa data pembeli, kode transaksi, atau nominal. Semua nilai lewat {{ }} (di-escape).
     L-7c: ditambah bagian "Target ditahan" (nama target dan kode sebab saja).
     L-8 email: ditambah bagian "Email kwitansi gagal" (hitungan per kode galat dan tanggal tertua saja). --}}

@section('title', $total > 0 ? 'Outbox FMS perlu ditinjau' : (($receiptRows ?? []) !== [] && $holdRows === [] ? 'Outbox FMS: email kwitansi gagal' : 'Outbox FMS: target ditahan'))

@section('content')
    @if ($total > 0)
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
    @endif

    {{-- L-7c: target yang ditahan. HANYA nama target, kode sebab, dan label tetap: tanpa status HTTP, jumlah baris, URL, host, atau data pembeli. --}}
    @if ($holdRows !== [])
        <tr>
            <td style="background-color: #ffffff; padding: {{ $total > 0 ? '22px' : '32px' }} 40px 6px;" class="dark-bg-card">
                <h2 style="color: #1e293b; font-size: 22px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                    {{ count($holdRows) }} target FMS ditahan
                </h2>
                <p style="color: #64748b; font-size: 14px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                    Pengiriman ke target ini berhenti sampai penyebabnya diperbaiki. Baris penjualan lain tetap menunggu dan tidak hilang.
                </p>
            </td>
        </tr>
        <tr>
            <td style="background-color: #ffffff; padding: 18px 40px 6px;" class="dark-bg-card">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size: 14px;" data-holds>
                    @foreach ($holdRows as $hold)
                        <tr>
                            <td style="padding: 8px 12px 8px 0; color: #1e293b; border-bottom: 1px solid #e2e8f0;" class="dark-text-primary dark-border">
                                {{ $hold['target'] }}: {{ $hold['label'] }}
                                <span style="color: #94a3b8; font-size: 12px;" class="dark-text-muted">({{ $hold['code'] }})</span>
                            </td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    @endif

    {{-- L-8 email: email konfirmasi atau kwitansi ke pembeli yang gagal. HANYA kode galat tetap, label tetap, jumlah, dan tanggal tertua: tanpa nama, email, kode transaksi, atau nominal. Akses kelas pembeli tidak terpengaruh. --}}
    @if (($receiptRows ?? []) !== [])
        <tr>
            <td style="background-color: #ffffff; padding: {{ ($total > 0 || $holdRows !== []) ? '22px' : '32px' }} 40px 6px;" class="dark-bg-card">
                <h2 style="color: #1e293b; font-size: 22px; font-weight: 700; margin: 0 0 8px;" class="dark-text-primary">
                    {{ $receiptTotal }} email kwitansi gagal
                </h2>
                <p style="color: #64748b; font-size: 14px; margin: 0; line-height: 1.6;" class="dark-text-secondary">
                    Email "Pendaftaran terkonfirmasi" atau kwitansi ke pembeli tidak terkirim, atau terkirim dengan hasil yang tidak pasti. Akses kelas pembeli tidak terpengaruh.
                    @if ($receiptOldestLabel !== null)
                        Yang tertua dibuat {{ $receiptOldestLabel }}.
                    @endif
                </p>
            </td>
        </tr>
        <tr>
            <td style="background-color: #ffffff; padding: 18px 40px 6px;" class="dark-bg-card">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size: 14px;" data-receipt-failed>
                    @foreach ($receiptRows as $receipt)
                        <tr>
                            <td style="padding: 8px 12px 8px 0; color: #1e293b; border-bottom: 1px solid #e2e8f0;" class="dark-text-primary dark-border">
                                {{ $receipt['label'] }}
                                <span style="color: #94a3b8; font-size: 12px;" class="dark-text-muted">({{ $receipt['code'] }})</span>
                            </td>
                            <td align="right" style="padding: 8px 0; font-weight: 700; color: #1e293b; border-bottom: 1px solid #e2e8f0;" class="dark-text-primary dark-border">{{ $receipt['count'] }}</td>
                        </tr>
                    @endforeach
                </table>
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
                @if ($total > 0)
                    Di halaman itu pilih filter Status "perlu ditinjau".
                @endif
                @if ($holdRows !== [])
                    Penyebab penahanan dan cara melepasnya ada di banner halaman itu dan di rincian baris penanda.
                @endif
                @if (($receiptRows ?? []) !== [])
                    Email kwitansi yang gagal: buka rincian baris penjualan yang terkirim di halaman itu (tanggalnya sekitar tanggal tertua di atas), lihat kotak "Email konfirmasi dan kwitansi", lalu pakai "Kirim ulang email".
                @endif
                Data pembeli sengaja tidak dimuat di email ini.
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
