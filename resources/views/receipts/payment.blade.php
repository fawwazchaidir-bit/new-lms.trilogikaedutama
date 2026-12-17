{{--
    Paket E (E7): PDF "Bukti Pembayaran" (Html2Pdf: tabel + gaya inline saja). Ini BUKAN invoice dan BUKAN faktur pajak: LMS tidak
    menerbitkan nomor invoice; invoice resmi diterbitkan tim finance. Semua nilai di-escape.
    Variabel: transaction, itemName, isBundle, paymentLabel.
--}}
@php
    $rupiah = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    $paidAt = $transaction->paidMoment()->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i').' WIB';
    $rows = [
        'No. transaksi' => $transaction->code,
        'Tanggal pembayaran' => $paidAt,
        'Status' => 'Lunas',
        'Produk' => ($isBundle ? 'Bundle E-Learning Mandiri: ' : 'E-Learning Mandiri: ').$itemName,
        'Nama pembeli' => $transaction->user->name,
        'Email pembeli' => $transaction->user->email,
        'Metode pembayaran' => $paymentLabel,
    ];
    // Potongan tampil selama nominalnya ada, juga bila kode promonya sudah dihapus dari sistem (harga - potongan harus sama dengan total).
    $hasPromo = (float) $transaction->discount_amount > 0;
@endphp
<page backtop="14mm" backbottom="14mm" backleft="16mm" backright="16mm">
    <h1 style="font-size: 22px; margin: 0 0 4px 0;">Bukti Pembayaran</h1>
    <div style="font-size: 12px; color: #555555; margin-bottom: 18px;">{{ config('app.name', 'LMS Trilogika') }}</div>

    <table cellspacing="0" cellpadding="6" style="width: 100%; font-size: 12px;">
        @foreach ($rows as $label => $value)
            <tr>
                <td style="width: 32%; color: #555555; border-bottom: 1px solid #dddddd;">{{ $label }}</td>
                <td style="width: 68%; font-weight: bold; border-bottom: 1px solid #dddddd;">{{ $value }}</td>
            </tr>
        @endforeach
        <tr>
            <td style="color: #555555; border-bottom: 1px solid #dddddd;">Harga</td>
            <td style="border-bottom: 1px solid #dddddd;">{{ $rupiah($transaction->original_amount) }}</td>
        </tr>
        @if ($hasPromo)
            <tr>
                <td style="color: #555555; border-bottom: 1px solid #dddddd;">Potongan promo{{ $transaction->promoCode ? ' '.$transaction->promoCode->code : '' }}</td>
                <td style="border-bottom: 1px solid #dddddd;">- {{ $rupiah($transaction->discount_amount) }}</td>
            </tr>
        @endif
        <tr>
            <td style="color: #555555; font-weight: bold;">Total dibayar</td>
            <td style="font-size: 16px; font-weight: bold;">{{ $rupiah($transaction->amount) }}</td>
        </tr>
    </table>

    @if ($transaction->invoice_requested)
        <h2 style="font-size: 14px; margin: 22px 0 6px 0;">Data perusahaan (permintaan invoice resmi)</h2>
        <table cellspacing="0" cellpadding="6" style="width: 100%; font-size: 12px;">
            <tr><td style="width: 32%; color: #555555; border-bottom: 1px solid #dddddd;">Nama perusahaan</td><td style="width: 68%; border-bottom: 1px solid #dddddd;">{{ $transaction->company_name }}</td></tr>
            <tr><td style="color: #555555; border-bottom: 1px solid #dddddd;">NPWP</td><td style="border-bottom: 1px solid #dddddd;">{{ \App\Support\CompanyBilling::formatNpwp($transaction->company_npwp) }}</td></tr>
            <tr><td style="color: #555555; border-bottom: 1px solid #dddddd;">Alamat</td><td style="border-bottom: 1px solid #dddddd;">{{ $transaction->company_address }}</td></tr>
            <tr><td style="color: #555555;">Email penagihan</td><td>{{ \App\Support\CompanyBilling::billingEmail($transaction) }}</td></tr>
        </table>
    @endif

    <p style="font-size: 10px; color: #777777; margin-top: 26px;">
        Dokumen ini adalah bukti pembayaran, bukan invoice atau faktur pajak. Invoice resmi (bila diminta) diterbitkan oleh tim finance
        Trilogika Edutama. Dibuat otomatis oleh sistem dan sah tanpa tanda tangan.
    </p>
</page>
