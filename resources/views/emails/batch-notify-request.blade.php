<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><title>Permintaan kabar jadwal batch</title></head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #1e293b; font-size: 14px; line-height: 1.6;">
    <p>Seorang lulusan e-learning meminta dikabari jadwal batch berikutnya.</p>

    <table cellpadding="6" cellspacing="0" style="border-collapse: collapse;">
        <tr><td style="color: #64748b;">Program asal</td><td><strong>{{ $courseTitle }}</strong></td></tr>
        <tr><td style="color: #64748b;">Nama</td><td>{{ $lead->name }}</td></tr>
        <tr><td style="color: #64748b;">Email</td><td>{{ $lead->email }}</td></tr>
        <tr><td style="color: #64748b;">WhatsApp</td><td>{{ $lead->whatsapp ?: '-' }}</td></tr>
        <tr><td style="color: #64748b;">Waktu permintaan</td><td>{{ $lead->requested_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') }} WIB</td></tr>
        <tr><td style="color: #64748b;">ID permintaan</td><td>#{{ $lead->id }}</td></tr>
    </table>

    <p style="color: #64748b; font-size: 12px;">Tercatat di tabel lead_requests (jenis batch_notify). Satu permintaan per peserta per kursus.</p>
</body>
</html>
