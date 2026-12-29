{{--
    Banner galat konfigurasi Midtrans untuk admin. Pemeriksanya (MidtransConfigCheck) hanya membaca config() di
    memori (tanpa DB/jaringan), jadi tidak perlu cache; nilai kunci tidak pernah dibaca ke tampilan.
    Hanya untuk admin: layout admin juga dipakai instruktur, yang tidak perlu melihat urusan pembayaran.
--}}
@php
    $midtransReport = auth()->user()?->hasRole('admin')
        ? app(\App\Services\MidtransConfigCheck::class)->run()
        : null;
@endphp
@if ($midtransReport && $midtransReport->hasErrors())
    <div class="container mx-auto px-6 pt-6 max-lg:!px-4" data-midtrans-config-alert>
        <div class="bg-red-50 border-l-4 border-red-500 p-4 rounded-lg" role="alert">
            <div class="flex items-start gap-3">
                <svg class="w-5 h-5 text-red-500 shrink-0" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                    <path fill-rule="evenodd"
                        d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 6a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 6zm0 9a1 1 0 100-2 1 1 0 000 2z"
                        clip-rule="evenodd" />
                </svg>
                <div class="text-sm text-red-800">
                    <p class="font-semibold">Konfigurasi pembayaran Midtrans bermasalah</p>
                    @if ($midtransReport->blocksCheckout())
                        <p class="mt-1">Selama belum diperbaiki, peserta tidak bisa membuat transaksi baru dan melihat pesan
                            "Pembayaran sedang tidak tersedia". Transaksi pending yang sudah punya token tetap bisa dibuka dan dibayar.</p>
                        <p class="mt-1">Perhatian: bila yang salah adalah server key, notifikasi pembayaran (webhook) dari Midtrans
                            dan pengecekan status ke Midtrans juga bisa ditolak, jadi pembayaran yang masuk selama kunci salah
                            mungkin <strong>belum tercatat</strong>. Setelah diperbaiki, periksa dasbor Midtrans (daftar Settlement)
                            dan cocokkan dengan transaksi pending di LMS.</p>
                    @endif
                    @foreach ($midtransReport->errors() as $issue)
                        <p class="mt-1">&bull; {{ $issue['message'] }}</p>
                    @endforeach
                    @foreach ($midtransReport->warnings() as $issue)
                        <p class="mt-1 text-amber-700">&bull; (peringatan) {{ $issue['message'] }}</p>
                    @endforeach
                    <p class="mt-2 text-xs text-red-700">Perbaiki nilai MIDTRANS_* / APP_URL di .env, lalu jalankan
                        <code>php artisan midtrans:check</code> untuk memastikan (nilai kunci tidak pernah ditampilkan).</p>
                </div>
            </div>
        </div>
    </div>
@endif
