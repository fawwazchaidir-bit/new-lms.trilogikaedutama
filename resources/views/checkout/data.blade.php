{{--
    Paket E (E1): checkout Desain D, layar 1 (data peserta) dan layar 2 (email sudah terdaftar), hanya untuk TAMU.
    Pengguna login memakai alur yang sudah ada (CheckoutController::show) dan mencentang persetujuan di layar 3.

    Variabel: course, page (ProgramPage), prefill, registered, promo, startedAt, ackText.
    E7: kursus berbayar menampilkan bagian lipat "Dibayar oleh perusahaan / butuh invoice resmi?" (partials/company).
--}}
@php
    $paid = $page->listPrice > 0;
    $backUrl = route('courses.show', $course->slug);
    // Tujuan setelah masuk (magic link / kata sandi): kembali ke checkout INI dengan promo dan UTM utuh.
    $checkoutQuery = array_filter(['promo' => $promo] + (\App\Support\Attribution::current() ?? []));
    $checkoutPath = route('checkout.show', ['course' => $course->slug] + $checkoutQuery, false);
    $inputClass = 'w-full min-h-[48px] px-3.5 rounded-xl border border-line bg-white text-[16px] text-ink placeholder:text-muted/70 focus:border-primary focus:ring-4 focus:ring-primary/15 outline-none';
@endphp

<x-program-layout :title="'Checkout — '.$course->title" :noindex="true" :with-footer="false" :step="1" :back-url="$backUrl">
    <div class="max-w-[1100px] mx-auto px-4 lg:px-6 pt-5 pb-28 lg:py-10 flex flex-col lg:flex-row lg:items-start gap-5 lg:gap-10">

        {{-- Ringkasan pesanan: di atas pada ponsel, di kanan (tetap terlihat) pada desktop. --}}
        <x-checkout.summary :page="$page" class="lg:order-2 lg:w-[380px] lg:shrink-0 lg:sticky lg:top-6" />

        <div class="flex-1 min-w-0 lg:order-1">
            <h1 class="text-[26px] lg:text-[32px] leading-tight font-extrabold text-ink mb-1.5">Data peserta</h1>

                <p class="text-[15px] leading-normal text-muted mb-5">
                    Tidak perlu daftar akun dulu — akun dibuat otomatis dari data ini. Sudah punya akun?
                    <a href="{{ route('login', ['email' => $prefill['email']]) }}" class="text-primary font-bold underline inline-flex items-center min-h-[44px]">Masuk</a>
                </p>

            @if (session('login_link_status'))
                <div class="mb-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-[14px] p-3.5" role="status" data-login-link-status>{{ session('login_link_status') }}</div>
            @endif
            @if (session('error'))
                <div class="mb-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-[14px] p-3.5" role="alert">{{ session('error') }}</div>
            @endif
            @error('throttle')
                <div class="mb-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-[14px] p-3.5" role="alert" data-throttle-message>{{ $message }}</div>
            @enderror

                <form method="POST" action="{{ route('checkout.guest', $course->slug) }}" class="space-y-5" data-checkout-form="guest" novalidate>
                    @csrf
                    @if ($promo)<input type="hidden" name="promo" value="{{ $promo }}">@endif
                    {{-- Penanda waktu terenkripsi (pengisian < 2 detik ditolak diam-diam) dan honeypot yang tidak terlihat. --}}
                    <input type="hidden" name="_started" value="{{ $startedAt }}">
                    <div class="absolute -left-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true">
                        <label>Situs web <input type="text" name="website" tabindex="-1" autocomplete="off" value=""></label>
                    </div>

                    <div>
                        <label for="name" class="block text-[14px] font-bold text-ink mb-1.5">Nama lengkap untuk sertifikat</label>
                        <input id="name" name="name" type="text" value="{{ $prefill['name'] }}" autocomplete="name" required minlength="3" maxlength="100" class="{{ $inputClass }}" @error('name') aria-invalid="true" @enderror>
                        <p class="text-[12px] text-muted mt-1">Dicetak persis seperti ini di sertifikat</p>
                        @error('name') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="email" class="block text-[14px] font-bold text-ink mb-1.5">Email</label>
                        <input id="email" name="email" type="email" value="{{ $prefill['email'] }}" placeholder="nama@email.com" autocomplete="email" required class="{{ $inputClass }}" @error('email') aria-invalid="true" @enderror>
                        <p class="text-[12px] text-muted mt-1">Akses kelas &amp; bukti pembayaran dikirim ke sini</p>
                        @error('email') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror

                        @if ($registered)
                            {{-- Layar 2: email sudah terdaftar. Tidak membuat akun dan tidak login otomatis. --}}
                            <div class="mt-3 rounded-xl bg-amber-50 border border-amber-200 p-3.5" data-registered-box>
                                <p class="font-bold text-ink text-[14px]">Email ini sudah punya akun.</p>
                                <p class="text-[14px] text-body mt-0.5">Masuk dulu supaya kelas tercatat di akun yang sama — progres dan sertifikat tidak terpisah. Isian Anda tetap tersimpan.</p>
                                <div class="mt-3 flex flex-col sm:flex-row gap-2.5">
                                    <button type="submit" form="login-link-form" class="min-h-[48px] px-4 rounded-xl bg-primary hover:bg-primary-dark text-white font-extrabold text-[15px]" data-send-login-link>Kirim link masuk ke email</button>
                                    <a href="{{ route('login', ['email' => $prefill['email']]) }}" class="min-h-[48px] px-4 rounded-xl border-2 border-primary text-primary font-bold text-[15px] flex items-center justify-center hover:bg-primary-tint" data-login-password>Masuk dengan kata sandi</a>
                                </div>
                                <a href="{{ route('password.request') }}" class="inline-flex items-center min-h-[44px] text-[13px] text-primary underline">Lupa kata sandi?</a>
                            </div>
                        @endif
                    </div>

                    <div>
                        <label for="phone" class="block text-[14px] font-bold text-ink mb-1.5">No. WhatsApp</label>
                        <div class="flex">
                            <span class="min-h-[48px] px-3.5 flex items-center rounded-l-xl border border-r-0 border-line bg-soft-gray text-[16px] text-muted font-semibold">+62</span>
                            <input id="phone" name="phone" type="tel" inputmode="tel" value="{{ $prefill['phone'] }}" placeholder="812 3456 7890" autocomplete="tel-national" required class="{{ $inputClass }} rounded-l-none" @error('phone') aria-invalid="true" @enderror>
                        </div>
                        <p class="text-[12px] text-muted mt-1">Untuk pengingat pembayaran &amp; belajar</p>
                        @error('phone') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
                    </div>

                    @if ($registered)
                        <p class="text-[14px] text-muted">Bukan email Anda?
                            <a href="{{ route('checkout.show', array_filter(['course' => $course->slug, 'ganti_email' => 1, 'promo' => $promo])) }}" class="text-primary font-bold underline inline-flex items-center min-h-[44px]">Ganti email</a>
                        </p>
                    @else
                        @if ($paid && \App\Support\CompanyBilling::available())
                            @include('checkout.partials.company', ['inputClass' => $inputClass])
                        @endif
                        @include('checkout.partials.ack', ['ackText' => $ackText, 'paid' => $paid])
                        {{-- L-20: pemberitahuan persetujuan (BUKAN isian/centang; validasi dan alur tidak berubah). Tab baru supaya isian tidak hilang. --}}
                        <p class="text-[13px] leading-normal text-muted" data-privacy-consent>Dengan melanjutkan, Anda menyetujui <a href="{{ route('privacy') }}" target="_blank" rel="noopener noreferrer" class="text-primary font-bold underline whitespace-nowrap">Kebijakan Privasi</a>.</p>
                        @include('checkout.partials.submit', ['label' => $paid ? 'Lanjut ke Pembayaran' : 'Gabung Sekarang', 'back' => $backUrl])
                    @endif
                </form>

                @if ($registered)
                    {{-- Formulir terpisah (di luar <form> utama): tombol "Kirim link masuk" memakainya lewat atribut form=. --}}
                    <form id="login-link-form" method="POST" action="{{ route('login.link') }}" class="hidden">
                        @csrf
                        <input type="hidden" name="email" value="{{ $prefill['email'] }}">
                        <input type="hidden" name="redirect_to" value="{{ $checkoutPath }}">
                    </form>
                @endif
        </div>
    </div>
@push('scripts')
    <script>
        // Audit E1: klik ganda pada "Lanjut ke Pembayaran" / "Kirim link masuk" tidak mengirim dua kali. Tombol dikunci saat
        // formulir dikirim dan dibuka lagi bila halaman dipulihkan dari cache tombol Kembali (pageshow).
        (function () {
            const forms = document.querySelectorAll('[data-checkout-form="guest"], #login-link-form');
            const buttons = () => document.querySelectorAll('form[data-checkout-form] button[type="submit"], button[form="login-link-form"]');
            forms.forEach((form) => form.addEventListener('submit', (event) => {
                if (form.dataset.submitting === '1') { event.preventDefault(); return; }
                form.dataset.submitting = '1';
                buttons().forEach((b) => { b.setAttribute('aria-busy', 'true'); b.classList.add('opacity-60', 'pointer-events-none'); });
            }));
            window.addEventListener('pageshow', (event) => {
                if (!event.persisted) return;
                forms.forEach((form) => { delete form.dataset.submitting; });
                buttons().forEach((b) => { b.removeAttribute('aria-busy'); b.classList.remove('opacity-60', 'pointer-events-none'); });
            });
        })();
    </script>
@endpush
</x-program-layout>
