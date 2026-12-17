{{-- Paket E (E7): permintaan invoice resmi untuk tim finance. Semua nilai di-escape; teks Indonesia. --}}
@php
    $rupiah = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    $paidAt = $transaction->paidMoment()->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i').' WIB';
    $rows = [
        'Kode transaksi' => $transaction->code,
        'Tanggal pembayaran' => $paidAt,
        'Produk' => ($isBundle ? 'Bundle E-Learning Mandiri: ' : 'E-Learning Mandiri: ').$itemName,
        'Nominal dibayar' => $rupiah($transaction->amount),
        'Harga sebelum promo' => $rupiah($transaction->original_amount),
        'Promo' => $transaction->promoCode ? $transaction->promoCode->code.' (potongan '.$rupiah($transaction->discount_amount).')' : 'Tidak ada',
        'Metode pembayaran' => $paymentLabel,
        'Nama pembeli' => $transaction->user->name,
        'Email pembeli' => $transaction->user->email,
        'Nama perusahaan' => $transaction->company_name,
        'NPWP' => \App\Support\CompanyBilling::formatNpwp($transaction->company_npwp),
        'Alamat perusahaan' => $transaction->company_address,
        'Email penagihan' => \App\Support\CompanyBilling::billingEmail($transaction),
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><title>Permintaan invoice resmi {{ $transaction->code }}</title></head>
<body style="margin:0;padding:24px;background:#f0f4f8;font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;color:#1e293b;">
    <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;margin:0 auto;background:#ffffff;border-radius:12px;">
        <tr><td style="padding:28px 32px 8px;">
            <h1 style="font-size:20px;margin:0 0 6px;">Permintaan invoice resmi</h1>
            <p style="font-size:14px;color:#64748b;margin:0;line-height:1.6;">
                Pembeli mencentang "Dibayar oleh perusahaan" dan pembayarannya sudah lunas. Mohon terbitkan invoice / faktur pajak
                dari sistem finance. LMS tidak menerbitkan nomor invoice.
            </p>
        </td></tr>
        <tr><td style="padding:16px 32px 28px;">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size:14px;">
                @foreach ($rows as $label => $value)
                    <tr>
                        <td style="padding:8px 12px 8px 0;color:#64748b;vertical-align:top;width:38%;border-bottom:1px solid #e2e8f0;">{{ $label }}</td>
                        <td style="padding:8px 0;font-weight:600;vertical-align:top;border-bottom:1px solid #e2e8f0;">{{ $value }}</td>
                    </tr>
                @endforeach
            </table>
            <p style="font-size:12px;color:#94a3b8;margin:16px 0 0;">Email otomatis dari {{ config('app.name', 'LMS Trilogika') }}. Dikirim satu kali per transaksi.</p>
        </td></tr>
    </table>
</body>
</html>
