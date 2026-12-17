{{--
    Paket E (E16): layar 4 Desain D "Menunggu pembayaran" untuk Virtual Account. Data dari API status Midtrans (cache ±60 detik),
    nomor VA hanya dilihat pemilik transaksi atau admin. Tidak ada tombol "Ganti metode" dan tidak menyebut WhatsApp.
    Kalimat "Instruksi ini juga dikirim ke email Anda" hanya tampil bila config checkout.va_email_instruction menyala (E10).

    Variabel: transaction, state (waiting|verifying|no_charge|ended), va, steps, expiresAt, page, backUrl, emailInstruction.
--}}
@php
    $amount = (int) round($transaction->amount);
    $live = in_array($state, ['waiting', 'verifying'], true);
    $item = $transaction->bundle_id ? $transaction->bundle : $transaction->course;
    $box = 'flex items-center justify-between gap-3 rounded-xl border border-line bg-white px-4 py-3';
    $copyBtn = 'min-h-[44px] px-4 rounded-lg border-2 border-primary text-primary font-bold text-[14px] hover:bg-primary-tint shrink-0';
@endphp

<x-program-layout :title="'Menunggu pembayaran — '.config('app.name', 'LMS Trilogika')" :noindex="true" :with-footer="false" :step="2" :back-url="$backUrl">
    <div class="max-w-[1100px] mx-auto px-4 lg:px-6 pt-5 pb-10 lg:py-10 flex flex-col lg:flex-row lg:items-start gap-5 lg:gap-10" data-waiting-page data-state="{{ $state }}">

        {{-- Ringkasan pesanan (kanan pada desktop) --}}
        <div class="lg:order-2 lg:w-[380px] lg:shrink-0 lg:sticky lg:top-6">
            @if ($page)
                <x-checkout.summary :page="$page" :total="$amount" />
            @else
                <aside class="bg-white rounded-2xl border border-line p-4 lg:p-5" aria-label="Ringkasan pesanan">
                    <div class="text-[12px] font-extrabold tracking-[0.14em] text-muted mb-3">RINGKASAN PESANAN</div>
                    <div class="font-extrabold text-ink">{{ $item?->title ?? 'Pembelian bundle' }}</div>
                    <span class="inline-block mt-1 text-[12px] font-bold bg-primary-tint text-primary px-2 py-0.5 rounded-full">Bundle E-Learning Mandiri</span>
                    <div class="mt-4 pt-3 border-t border-line flex items-baseline justify-between">
                        <span class="text-[14px] text-muted font-semibold">Total</span>
                        <span class="text-[24px] font-extrabold text-ink">{{ \App\Support\ProgramClaims::rupiah($amount) }}</span>
                    </div>
                </aside>
            @endif
        </div>

        <div class="flex-1 min-w-0 lg:order-1">
            @if ($live)
                <h1 class="text-[26px] lg:text-[32px] leading-tight font-extrabold text-ink mb-1">Selesaikan pembayaran Anda</h1>
                <p class="text-[15px] text-muted mb-5">{{ $va['kind'] === 'mandiri' ? 'Bayar lewat Mandiri Bill Payment dengan kode di bawah ini.' : 'Transfer ke Virtual Account '.$va['label'].' di bawah ini.' }} Kelas terbuka otomatis setelah pembayaran terkonfirmasi.</p>

                @if ($state === 'verifying')
                    <div class="mb-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-[14px] p-3.5" role="status" data-verifying>Pembayaran terdeteksi dan sedang diverifikasi. Halaman ini akan berpindah otomatis.</div>
                @endif

                <div class="space-y-3 mb-5" data-va-details>
                    <div class="text-[12px] font-extrabold tracking-[0.14em] text-muted">{{ strtoupper($va['label']) }}</div>

                    @if ($va['kind'] === 'mandiri')
                        <div class="{{ $box }}">
                            <div class="min-w-0"><div class="text-[12px] text-muted font-semibold">Kode perusahaan</div><div class="font-mono font-extrabold text-ink text-[20px] break-all" data-biller>{{ $va['biller_code'] }}</div></div>
                            <button type="button" class="{{ $copyBtn }}" data-copy="{{ $va['biller_code'] }}" aria-label="Salin kode perusahaan">Salin</button>
                        </div>
                        <div class="{{ $box }}">
                            <div class="min-w-0"><div class="text-[12px] text-muted font-semibold">Kode pembayaran</div><div class="font-mono font-extrabold text-ink text-[20px] break-all" data-bill-key>{{ $va['bill_key'] }}</div></div>
                            <button type="button" class="{{ $copyBtn }}" data-copy="{{ $va['bill_key'] }}" aria-label="Salin kode pembayaran">Salin</button>
                        </div>
                    @else
                        <div class="{{ $box }}">
                            <div class="min-w-0"><div class="text-[12px] text-muted font-semibold">Nomor Virtual Account</div><div class="font-mono font-extrabold text-ink text-[22px] lg:text-[24px] break-all" data-va-number>{{ $va['va_number'] }}</div></div>
                            <button type="button" class="{{ $copyBtn }}" data-copy="{{ $va['va_number'] }}" aria-label="Salin nomor Virtual Account">Salin</button>
                        </div>
                    @endif

                    <div class="{{ $box }}">
                        <div class="min-w-0"><div class="text-[12px] text-muted font-semibold">Jumlah yang harus dibayar (tepat)</div><div class="font-extrabold text-ink text-[22px]" data-va-amount>{{ \App\Support\ProgramClaims::rupiah($va['amount']) }}</div></div>
                        <button type="button" class="{{ $copyBtn }}" data-copy="{{ $va['amount'] }}" aria-label="Salin jumlah">Salin</button>
                    </div>
                </div>

                {{-- Batas waktu + hitung mundur --}}
                @if ($va['expires_at'] ?? null)
                    <div class="mb-5 rounded-xl bg-amber-50 border border-amber-200 p-3.5 text-[14px] text-amber-900" data-expiry data-expires="{{ $expiresAt->toIso8601String() }}">
                        Bayar sebelum <strong>{{ $expiresAt->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB</strong>.
                        Sisa waktu <strong class="font-mono" data-countdown>…</strong>
                    </div>
                @else
                    {{-- Midtrans tidak mengirim batas waktu: tidak menampilkan tanggal atau hitung mundur yang bisa keliru. --}}
                    <div class="mb-5 rounded-xl bg-amber-50 border border-amber-200 p-3.5 text-[14px] text-amber-900" data-expiry data-estimate data-expires="{{ $expiresAt->toIso8601String() }}">
                        Tagihan Virtual Account umumnya berlaku 24 jam sejak dibuat. Cek batas waktu pastinya di aplikasi bank Anda.
                    </div>
                @endif

                {{-- Instruksi per bank (teks statis dari config) --}}
                <section class="mb-5 p-0" aria-labelledby="va-steps">
                    <h2 id="va-steps" class="text-[16px] font-extrabold text-ink mb-2">Cara membayar lewat {{ $va['label'] }}</h2>
                    <ol class="list-decimal pl-5 space-y-1.5 text-[14px] lg:text-[15px] text-body" data-va-steps>
                        @foreach ($steps as $step)
                            <li>{{ $step }}</li>
                        @endforeach
                    </ol>
                </section>

                <div class="mb-3">
                    <button type="button" id="check-status" data-check-status
                        class="w-full lg:w-auto min-h-[56px] lg:px-8 rounded-[14px] bg-cta hover:bg-cta-dark text-white font-extrabold text-[18px] disabled:opacity-60">
                        Saya Sudah Bayar — Cek Status
                    </button>
                    <p id="check-message" class="mt-2 text-[14px] text-muted hidden" role="status" aria-live="polite" data-check-message></p>
                </div>

                @if ($emailInstruction)
                    <p class="text-[13px] text-muted" data-email-instruction>Instruksi ini juga dikirim ke email Anda.</p>
                @endif
            @elseif ($state === 'ended')
                <h1 class="text-[26px] lg:text-[32px] leading-tight font-extrabold text-ink mb-2">Waktu pembayaran habis</h1>
                <p class="text-[15px] text-body mb-5" data-ended>
                    Tagihan Virtual Account untuk transaksi ini sudah kedaluwarsa atau dibatalkan, jadi tidak bisa dibayar lagi.
                    Kembali ke halaman kelas untuk memulai pembelian baru.
                </p>
                <a href="{{ $backUrl }}" data-back-to-program
                    class="inline-flex items-center justify-center min-h-[56px] px-8 rounded-[14px] bg-cta hover:bg-cta-dark text-white font-extrabold text-[18px]">Kembali ke halaman kelas</a>
            @else
                {{-- no_charge: belum ada tagihan di Midtrans, atau API sedang tidak menjawab --}}
                <h1 class="text-[26px] lg:text-[32px] leading-tight font-extrabold text-ink mb-2">Tagihan belum terbentuk</h1>
                <p class="text-[15px] text-body mb-5" data-no-charge>
                    Kami belum menemukan tagihan Virtual Account untuk transaksi ini. Selesaikan pemilihan bank di halaman pembayaran, atau coba lagi sebentar lagi.
                </p>
                <a href="{{ route('payment.show', $transaction->code) }}" data-back-to-payment
                    class="inline-flex items-center justify-center min-h-[56px] px-8 rounded-[14px] bg-cta hover:bg-cta-dark text-white font-extrabold text-[18px]">Kembali ke halaman pembayaran</a>
            @endif
        </div>
    </div>

    @if ($live)
        @push('scripts')
            <script>
                (function () {
                    const statusUrl = @json(route('checkout.waiting.status', $transaction->code));
                    const headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

                    // Salin: Clipboard API, dengan cadangan pilih teks bila izin ditolak.
                    document.querySelectorAll('[data-copy]').forEach((btn) => btn.addEventListener('click', async () => {
                        const original = btn.textContent;
                        try { await navigator.clipboard.writeText(btn.getAttribute('data-copy')); btn.textContent = 'Tersalin'; }
                        catch (e) {
                            const target = btn.parentElement.querySelector('.font-mono, [data-va-amount]');
                            if (target) { const r = document.createRange(); r.selectNodeContents(target); const s = getSelection(); s.removeAllRanges(); s.addRange(r); }
                            btn.textContent = 'Pilih & salin';
                        }
                        setTimeout(() => { btn.textContent = original; }, 1800);
                    }));

                    // Hitung mundur ke batas waktu.
                    const expiry = document.querySelector('[data-expiry]');
                    const countdown = document.querySelector('[data-countdown]');
                    if (expiry && countdown) {
                        const end = new Date(expiry.getAttribute('data-expires')).getTime();
                        const tick = () => {
                            const left = end - Date.now();
                            if (left <= 0) { countdown.textContent = 'habis'; return false; }
                            const h = Math.floor(left / 3600000), m = Math.floor((left % 3600000) / 60000), s = Math.floor((left % 60000) / 1000);
                            countdown.textContent = `${h}j ${String(m).padStart(2, '0')}m ${String(s).padStart(2, '0')}d`;
                            return true;
                        };
                        tick();
                        const timer = setInterval(() => { if (!tick()) { clearInterval(timer); poll(); } }, 1000);
                    }

                    const message = document.querySelector('[data-check-message]');
                    const show = (text) => { message.textContent = text; message.classList.remove('hidden'); };

                    const apply = (data) => {
                        if (data.redirect) { window.location.href = data.redirect; return true; }
                        if (data.state === 'ended') { window.location.reload(); return true; }
                        return false;
                    };

                    // Polling ±20 detik memakai cache yang sama dengan halaman; berhenti saat tab tersembunyi.
                    const poll = async () => {
                        if (document.hidden) return;
                        try { const r = await fetch(statusUrl, { headers, credentials: 'same-origin' }); if (r.ok) apply(await r.json()); } catch (e) { /* jaringan putus: coba lagi di putaran berikutnya */ }
                    };
                    setInterval(poll, 20000);

                    // Tombol: pengecekan langsung lewat jalur pelunasan yang ada (handlePaymentSuccess), dibatasi di server.
                    const button = document.querySelector('[data-check-status]');
                    button.addEventListener('click', async () => {
                        button.disabled = true;
                        show('Memeriksa status pembayaran…');
                        try {
                            const r = await fetch(statusUrl + '?check=1', { headers, credentials: 'same-origin' });
                            const data = r.ok ? await r.json() : null;
                            if (!data) show('Belum bisa memeriksa saat ini. Coba lagi sebentar lagi.');
                            else if (!apply(data)) show(data.message || 'Pembayaran belum terdeteksi. Pembayaran Virtual Account biasanya terkonfirmasi dalam beberapa menit setelah Anda transfer.');
                        } catch (e) { show('Belum bisa memeriksa saat ini. Periksa koneksi Anda lalu coba lagi.'); }
                        setTimeout(() => { button.disabled = false; }, 4000);
                    });
                })();
            </script>
        @endpush
    @endif
</x-program-layout>
