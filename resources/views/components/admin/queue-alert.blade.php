{{--
    Paket D (D1): peringatan "Antrean email macet" di panel admin. Hanya untuk admin (instruktur memakai layout yang
    sama tetapi tidak perlu melihatnya). Angkanya dari QueueHealth::status() yang di-cache 60 detik, jadi tidak ada
    query berat di tiap muat halaman. Detail lengkap: `php artisan queue:summary`.
--}}
@php
    $queueHealth = auth()->user()?->hasRole('admin') ? app(\App\Services\QueueHealth::class)->status() : null;
@endphp
@if ($queueHealth && $queueHealth['stuck'])
    <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
        <p class="font-semibold">Antrean email macet</p>
        <p class="mt-1">
            Email bukti pembayaran, pendaftaran, dan sertifikat mungkin tidak terkirim.
            @foreach ($queueHealth['reasons'] as $reason)
                {{ $reason }}{{ $loop->last ? '.' : ';' }}
            @endforeach
            Jalankan <code class="rounded bg-red-100 px-1">php artisan queue:summary</code> atau lihat
            <code class="rounded bg-red-100 px-1">docs/ops/CRON-CPANEL.md</code>.
        </p>
    </div>
@endif
