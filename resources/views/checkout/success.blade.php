{{--
    Paket E (E1): layar 5 Desain D "Berhasil". Bagian yang belum dibangun disembunyikan (bukan placeholder):
    "Akses berlaku s.d." (E17) tampil bila enrollment punya batas akses. E7: unduh Bukti Pembayaran (PDF), catatan invoice resmi bila diminta, dan kotak
    "Butuh invoice resmi?" (tautan WhatsApp admin; disembunyikan bila ADMIN_WHATSAPP kosong). LMS tidak menerbitkan invoice.
--}}
@php
    $user = $transaction->user;
    $course = $transaction->course;
    $item = $course ?? $transaction->bundle;
    $firstName = \Illuminate\Support\Str::of((string) $user->name)->trim()->before(' ')->toString();
    $page = $course ? \App\Support\ProgramPage::forCourse($course, true) : null;
    $startUrl = $course ? route('classroom.show', $course->slug) : route('dashboard');
    $guestAccount = $user->created_via === 'guest_checkout';
    $amount = (int) round($transaction->amount);
    $method = $transaction->payment_type ? \App\Notifications\PaymentInvoiceNotification::labelFor($transaction->payment_type) : null;
    $alumni = $course ? \App\Support\ProgramClaims::alumniDiscount($course) : null;
    $certUrl = $course ? \App\Support\ProgramClaims::certificationUrl($course, 'checkout_success') : null;
    // E17: batas akses kursus yang baru dibeli (bundle: tidak ditampilkan, tiap kursusnya bisa berbeda).
    $accessUntil = $course ? \App\Models\Enrollment::where('user_id', $transaction->user_id)->where('course_id', $course->id)->first()?->expires_at : null;
    $hasReceipt = $transaction->isPaid() && $amount > 0 && $transaction->needs_review_at === null;
    $invoiceHelpUrl = (! $transaction->invoice_requested && $hasReceipt)
        ? \App\Support\ProgramContent::whatsappUrl('Halo Admin, saya butuh invoice resmi / faktur pajak untuk transaksi '.$transaction->code)
        : null;
@endphp

<x-program-layout :title="'Pembayaran berhasil — '.config('app.name', 'LMS Trilogika')" :noindex="true" :with-footer="false" :step="3" :back-url="route('dashboard')">
    <div class="max-w-[760px] mx-auto px-4 lg:px-6 py-6 lg:py-10">

        <div class="text-center mb-6">
            <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full bg-emerald-100 mb-4">
                <svg class="h-9 w-9 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
            </div>
            <h1 class="text-[28px] lg:text-[36px] leading-tight font-extrabold text-ink mb-2" data-success-title>Pembayaran berhasil, {{ $firstName }}!</h1>
            <p class="text-[16px] text-muted">{{ $course ? 'Kelas '.$course->title.' sudah terbuka di akun Anda.' : 'Kursus dalam bundle ini sudah terbuka di akun Anda.' }}</p>
            <a href="{{ $startUrl }}" data-start-learning
                class="mt-5 inline-flex items-center justify-center gap-2.5 min-h-[56px] px-8 rounded-[14px] bg-cta hover:bg-cta-dark text-white font-extrabold text-[19px]">
                Mulai Belajar <span aria-hidden="true">→</span>
            </a>
        </div>

        @if (session('resend_status'))
            <div class="mb-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-[14px] p-3.5" role="status" data-resend-status>{{ session('resend_status') }}</div>
        @endif

        {{-- Langkah berikutnya --}}
        <section class="p-0 rounded-2xl border border-line p-4 lg:p-5 mb-5" aria-labelledby="next-steps">
            <h2 id="next-steps" class="text-[18px] font-extrabold text-ink mb-3">Langkah berikutnya</h2>
            <ol class="space-y-4 text-[15px]">
                <li class="flex gap-3">
                    <span class="w-7 h-7 shrink-0 rounded-full bg-primary text-white font-extrabold text-[13px] flex items-center justify-center">1</span>
                    <div><div class="font-bold text-ink">Mulai pelajaran pertama sekarang.</div><div class="text-muted text-[14px]">Anda sudah masuk otomatis — tidak perlu login.</div></div>
                </li>
                @if ($guestAccount)
                    <li class="flex gap-3" data-step-password>
                        <span class="w-7 h-7 shrink-0 rounded-full bg-primary text-white font-extrabold text-[13px] flex items-center justify-center">2</span>
                        <div>
                            <div class="font-bold text-ink">Buat kata sandi lewat email dari kami.</div>
                            <div class="text-muted text-[14px]">Tautan atur kata sandi dikirim ke <strong class="text-ink break-all" data-account-email>{{ $user->email }}</strong>. Salah email? Hubungi admin. Supaya bisa masuk lagi dari HP atau perangkat lain.</div>
                            <form method="POST" action="{{ route('checkout.resend-password', $transaction->code) }}" class="inline">
                                @csrf
                                <button type="submit" class="min-h-[44px] text-primary font-bold underline text-[14px]">Kirim ulang</button>
                            </form>
                        </div>
                    </li>
                @endif
                @if ($page && $page->moduleCount > 0)
                    <li class="flex gap-3">
                        <span class="w-7 h-7 shrink-0 rounded-full bg-primary text-white font-extrabold text-[13px] flex items-center justify-center">{{ $guestAccount ? 3 : 2 }}</span>
                        <div>
                            <div class="font-bold text-ink" data-step-modules>Tuntaskan {{ $page->moduleCount }} modul dalam masa akses {{ \App\Support\ProgramClaims::accessDuration($course) }}.</div>
                            <div class="text-muted text-[14px]">Sertifikat penyelesaian ber-QR terbit otomatis setelah nilai akhir minimal {{ (int) ($course->passing_grade ?: 60) }}.</div>
                        </div>
                    </li>
                @endif
            </ol>
        </section>

        {{-- Detail transaksi --}}
        <section class="p-0 rounded-2xl border border-line p-4 lg:p-5 mb-5" aria-labelledby="trx-detail">
            <h2 id="trx-detail" class="text-[12px] font-extrabold tracking-[0.14em] text-muted mb-3">DETAIL TRANSAKSI</h2>
            <dl class="text-[15px] space-y-2">
                <div class="flex justify-between gap-4"><dt class="text-muted">Produk</dt><dd class="font-bold text-ink text-right" data-product-label>{{ $transaction->bundle_id ? 'Bundle E-Learning Mandiri' : 'E-Learning Mandiri' }}@if ($item) · {{ $item->title }}@endif</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted">No. transaksi</dt><dd class="font-mono font-bold text-ink" data-trx-code>{{ $transaction->code }}</dd></div>
                @if ($accessUntil)
                    <div class="flex justify-between gap-4"><dt class="text-muted">Akses berlaku s.d.</dt><dd class="font-bold text-ink" data-access-until>{{ $accessUntil->copy()->timezone('Asia/Jakarta')->translatedFormat('d F Y') }}</dd></div>
                @endif
                <div class="flex justify-between gap-4"><dt class="text-muted">Dibayar</dt><dd class="font-bold text-ink" data-trx-paid>{{ $amount > 0 ? \App\Support\ProgramClaims::rupiah($amount) : 'Gratis' }}@if ($method && $amount > 0) · {{ $method }}@endif</dd></div>
            </dl>
            @if ($hasReceipt)
                <a href="{{ route('checkout.receipt', $transaction->code) }}" data-receipt-download
                    class="mt-4 inline-flex items-center justify-center min-h-[48px] px-5 rounded-xl border-2 border-primary text-primary font-bold text-[15px] hover:bg-primary-tint">Unduh Bukti Pembayaran (PDF)</a>
            @endif
            {{-- Hanya bila email ke finance memang akan terkirim: bukan Rp 0, tidak bertanda tinjauan, dan FINANCE_EMAIL terisi (audit E7-1). --}}
            @if (app(\App\Services\FinanceInvoiceMailer::class)->expectsInvoice($transaction))
                <p class="mt-3 text-[14px] text-body bg-soft-rose-2 rounded-xl px-3.5 py-2.5" data-invoice-note>
                    Invoice resmi dikirim tim finance maks. 1×24 jam kerja ke <strong class="break-all">{{ \App\Support\CompanyBilling::billingEmail($transaction) }}</strong>.
                </p>
            @endif
        </section>

        @if ($invoiceHelpUrl)
            <section class="p-0 rounded-2xl border border-line p-4 lg:p-5 mb-5" data-invoice-help>
                <h2 class="text-[16px] font-extrabold text-ink">Butuh invoice resmi / faktur pajak?</h2>
                <p class="text-[14px] text-muted mt-1">Hubungi admin dengan menyebut nomor transaksi <span class="font-mono font-bold text-ink">{{ $transaction->code }}</span>.</p>
                <a href="{{ $invoiceHelpUrl }}" target="_blank" rel="noopener" class="mt-2 inline-flex items-center min-h-[44px] text-primary font-bold underline">Hubungi admin ↗</a>
            </section>
        @endif

        {{-- Upsell program BNSP (hanya bila kursus punya tautan; teks per program dari config) --}}
        @if ($certUrl)
            <section class="p-0 rounded-2xl bg-secondary text-white p-4 lg:p-5 flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-5" data-upsell>
                <div class="flex-1">
                    <h2 class="text-[18px] font-extrabold text-white">{{ \App\Support\ProgramContent::get($course, 'upsell_title') }}</h2>
                    <p class="text-[14px] text-[#C9D5E2] mt-1">
                        {{ \App\Support\ProgramContent::get($course, 'upsell_text') }}
                        @if (filled($course->certification_price_label)) {{ ucfirst($course->certification_price_label) }}.@endif
                        @if ($alumni) Lulus e-learning, dapat kode potongan {{ $alumni['percent'] }}%.@endif
                    </p>
                </div>
                <a href="{{ $certUrl }}" target="_blank" rel="noopener" class="min-h-[48px] px-5 rounded-xl border-2 border-white text-white font-bold text-[15px] flex items-center justify-center hover:bg-white/10 shrink-0">Pelajari programnya ↗</a>
            </section>
        @endif
    </div>
</x-program-layout>
