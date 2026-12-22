{{--
    Paket E (E8): form "Minta penawaran in-house". Menggantikan tautan WhatsApp Gelombang 1 (aktif bila PROGRAM_INHOUSE_FORM=true).
    Tamu boleh mengisi. Honeypot "website" + penanda waktu "_started" (FormGuard). Setelah terkirim, halaman yang sama menampilkan
    konfirmasi dan memicu event Lead (satu kali, lewat flash track.lead); tidak ada event Purchase.

    Variabel: course, page (ProgramPage), startedAt, sent, sentEmail.
--}}
@php
    $backUrl = route('courses.show', $course->slug);
    $inputClass = 'w-full min-h-[48px] px-3.5 rounded-xl border border-line bg-white text-[16px] text-ink placeholder:text-muted/70 focus:border-primary focus:ring-4 focus:ring-primary/15 outline-none';
    // Pelacakan: produk = program yang diminta; Lead dari flash (event_id dipakai bersama Pixel dan GA4 generate_lead).
    $tracking = \App\Support\TrackingContext::current();
    $tracking->product($course->id, $course->title, 0);
    if ($flashLead = session('track.lead')) {
        $tracking->lead((string) $flashLead['event_id'], (int) $flashLead['value']);
    }
    $adminWhatsapp = $page->whatsappAdminUrl();
@endphp

<x-program-layout :title="'Penawaran In-House — '.$course->title" :noindex="true" :back-url="$backUrl">
    <div class="max-w-[640px] mx-auto px-4 lg:px-6 pt-6 pb-16 lg:py-12">

        @if ($sent)
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 lg:p-7" role="status" data-inhouse-sent>
                <h1 class="text-[24px] lg:text-[30px] leading-tight font-extrabold text-ink">Permintaan Anda sudah terkirim</h1>
                <p class="text-[15px] lg:text-[16px] text-body mt-2 leading-relaxed">
                    Terima kasih. Tim kami akan menghubungi Anda melalui WhatsApp atau email
                    @if ($sentEmail !== '')<strong class="text-ink break-all">{{ $sentEmail }}</strong>@endif
                    untuk membahas kebutuhan pelatihan <strong class="text-ink">{{ $course->title }}</strong> di perusahaan Anda.
                </p>
                <div class="mt-5 flex flex-col sm:flex-row gap-3">
                    <a href="{{ $backUrl }}" class="min-h-[48px] px-5 rounded-xl bg-primary hover:bg-primary-dark text-white font-extrabold text-[15px] flex items-center justify-center">Kembali ke halaman kelas</a>
                    @if ($adminWhatsapp)
                        <a href="{{ $adminWhatsapp }}" target="_blank" rel="noopener" data-track="contact" data-track-source="inhouse-sent"
                            class="min-h-[48px] px-5 rounded-xl border-2 border-primary text-primary font-bold text-[15px] flex items-center justify-center hover:bg-primary-tint">Ingin lebih cepat? Chat admin</a>
                    @endif
                </div>
            </div>
        @else
            <a href="{{ $backUrl }}" class="inline-flex items-center min-h-[44px] text-[14px] font-semibold text-muted hover:text-primary">← Kembali ke halaman kelas</a>

            <h1 class="text-[26px] lg:text-[32px] leading-tight font-extrabold text-ink mt-1 mb-1.5">Minta penawaran in-house</h1>
            <p class="text-[15px] leading-normal text-muted mb-1">
                Untuk tim perusahaan atau instansi yang ingin mengikutkan beberapa peserta pada <strong class="text-ink">{{ $course->title }}</strong>.
                Isi data singkat di bawah, tim kami menghubungi Anda untuk penawaran.
            </p>

            @error('throttle')
                <div class="my-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-[14px] p-3.5" role="alert" data-throttle-message>{{ $message }}</div>
            @enderror

            <form method="POST" action="{{ route('inhouse.store', $course->slug) }}" class="space-y-5 mt-5" data-inhouse-form novalidate>
                @csrf
                {{-- Penanda waktu terenkripsi (pengisian < 2 detik ditolak diam-diam) dan honeypot yang tidak terlihat. --}}
                <input type="hidden" name="_started" value="{{ $startedAt }}">
                <div class="absolute -left-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true">
                    <label>Situs web <input type="text" name="website" tabindex="-1" autocomplete="off" value=""></label>
                </div>

                <div>
                    <label for="name" class="block text-[14px] font-bold text-ink mb-1.5">Nama Anda</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" required minlength="3" maxlength="100" class="{{ $inputClass }}" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="organization" class="block text-[14px] font-bold text-ink mb-1.5">Instansi / perusahaan</label>
                    <input id="organization" name="organization" type="text" value="{{ old('organization') }}" autocomplete="organization" required maxlength="150" class="{{ $inputClass }}" @error('organization') aria-invalid="true" @enderror>
                    @error('organization') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="participants" class="block text-[14px] font-bold text-ink mb-1.5">Perkiraan jumlah peserta</label>
                    <input id="participants" name="participants" type="number" inputmode="numeric" min="1" max="100000" value="{{ old('participants') }}" required class="{{ $inputClass }} sm:max-w-[200px]" @error('participants') aria-invalid="true" @enderror>
                    <p class="text-[12px] text-muted mt-1">Perkiraan saja, boleh berubah saat pembahasan penawaran</p>
                    @error('participants') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="phone" class="block text-[14px] font-bold text-ink mb-1.5">No. WhatsApp</label>
                    <div class="flex">
                        <span class="min-h-[48px] px-3.5 flex items-center rounded-l-xl border border-r-0 border-line bg-soft-gray text-[16px] text-muted font-semibold">+62</span>
                        <input id="phone" name="phone" type="tel" inputmode="tel" value="{{ old('phone') }}" placeholder="812 3456 7890" autocomplete="tel-national" required class="{{ $inputClass }} rounded-l-none" @error('phone') aria-invalid="true" @enderror>
                    </div>
                    @error('phone') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="email" class="block text-[14px] font-bold text-ink mb-1.5">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="nama@perusahaan.com" autocomplete="email" required class="{{ $inputClass }}" @error('email') aria-invalid="true" @enderror>
                    @error('email') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="notes" class="block text-[14px] font-bold text-ink mb-1.5">Catatan <span class="font-normal text-muted">(opsional)</span></label>
                    <textarea id="notes" name="notes" rows="4" maxlength="1000" placeholder="Mis. target waktu pelaksanaan, kebutuhan khusus tim Anda" class="{{ $inputClass }} py-3 min-h-[110px]" @error('notes') aria-invalid="true" @enderror>{{ old('notes') }}</textarea>
                    @error('notes') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
                </div>

                <button type="submit" data-inhouse-submit
                    class="w-full min-h-[56px] rounded-[14px] bg-cta hover:bg-cta-dark text-white font-extrabold text-[18px] flex items-center justify-center gap-2.5">
                    Kirim permintaan <span aria-hidden="true">→</span>
                </button>
                <p class="text-[12px] text-muted text-center">Data Anda hanya dipakai untuk menghubungi Anda tentang penawaran ini.
                    <a href="{{ route('privacy') }}" class="underline hover:text-primary">Kebijakan privasi</a></p>
            </form>
        @endif
    </div>

@push('scripts')
    <script>
        // Klik ganda pada "Kirim permintaan" tidak mengirim dua kali. Dibuka lagi bila halaman dipulihkan dari cache tombol Kembali.
        (function () {
            const form = document.querySelector('[data-inhouse-form]');
            if (!form) return;
            const button = () => form.querySelector('[data-inhouse-submit]');
            form.addEventListener('submit', (event) => {
                if (form.dataset.submitting === '1') { event.preventDefault(); return; }
                form.dataset.submitting = '1';
                const b = button();
                if (b) { b.setAttribute('aria-busy', 'true'); b.classList.add('opacity-60', 'pointer-events-none'); }
            });
            window.addEventListener('pageshow', (event) => {
                if (!event.persisted) return;
                delete form.dataset.submitting;
                const b = button();
                if (b) { b.removeAttribute('aria-busy'); b.classList.remove('opacity-60', 'pointer-events-none'); }
            });
        })();
    </script>
@endpush
</x-program-layout>
