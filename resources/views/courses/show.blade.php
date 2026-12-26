{{--
    Paket E (E6): halaman program Desain D, untuk SEMUA kursus. Mobile-first (390 px lebih dulu).
    Data dari App\Support\ProgramPage; klaim bersyarat dari App\Support\ProgramClaims (aturan 7.3); isi per program
    dari admin (E5: kolom courses, FAQ, testimoni) dengan config/program_pages.php sebagai cadangan. Bagian tanpa isi DISEMBUNYIKAN (tanpa judul kosong,
    tanpa kotak abu-abu placeholder).
--}}
@php
    /** @var \App\Support\ProgramPage $page */
    $course = $page->course;

    // Paket E (E2/E3): konteks pelacakan. ViewContent saat halaman dibuka; product dipakai InitiateCheckout/Lead/AddPaymentInfo.
    \App\Support\TrackingContext::current()->product($course->id, $course->title, $page->finalPrice);
    \App\Support\TrackingContext::current()->event('ViewContent', [
        'content_ids' => [(string) $course->id], 'content_name' => $course->title, 'content_type' => 'product',
        'value' => $page->finalPrice, 'currency' => 'IDR',
    ]);
    $headline = $page->headline();
    $h1 = $headline ?? $course->title;
    $h1Size = mb_strlen($h1) > 30 ? 'text-[32px] lg:text-[48px]' : 'text-[38px] lg:text-[64px]';
    $alumni = \App\Support\ProgramClaims::alumniNetwork();
    $learnCards = $page->learnCards();
    $learnItems = $page->learnItems();   // key_takeaways dari admin, bila tidak ada kartu materi di config (E6-1)
    $about = $page->aboutText();           // long_description, hanya untuk kursus tanpa config sendiri (E6-1)
    $persona = $page->persona();
    $requirements = $page->requirements();   // "Yang perlu disiapkan" dari admin (E5), bukan syarat membeli
    $includes = $page->includes();            // "Yang Anda dapatkan" dari admin (E5)
    $facilitator = $page->facilitator();      // profil fasilitator, hanya bila diisi admin (E5)
    $testimonials = $page->testimonials();    // hanya testimoni aktif (E5)
    $personaPhoto = \App\Support\ProgramContent::image(\App\Support\ProgramContent::get($course, 'persona_photo'));
    $classLines = $page->classLines();
    $classShot = \App\Support\ProgramContent::image(\App\Support\ProgramContent::get($course, 'class_screenshot'));
    $closingTitle = (string) \App\Support\ProgramContent::get($course, 'closing_title', 'Siap Mulai Belajar?');
    $adminWa = $page->whatsappAdminUrl();
    $promoCode = $page->promo['code'] ?? null;
@endphp

<x-program-layout
    :title="$course->title.' — E-Learning Mandiri | '.config('app.name', 'LMS Trilogika')"
    :description="$page->subtitle() ?? \Illuminate\Support\Str::limit(strip_tags((string) $course->description), 155)"
    :canonical="route('courses.show', $course->slug)">

    @push('head')
        <script type="application/ld+json">{!! $page->jsonLd() !!}</script>
    @endpush

    {{-- Galat checkout (mis. "Pembayaran sedang tidak tersedia, hubungi admin."): CheckoutController mengembalikan
         pembeli ke halaman ini dengan ->with('error'); tanpa blok ini pesannya tidak terlihat. --}}
    {{-- (Pesan masa akses habis sudah ada di banner di bawah; jangan tampil dua kali.) --}}
    @if (session('error') && ! $page->accessExpiredAt && ! $page->accessAdminAt)
        <div class="max-w-[1200px] mx-auto px-4 lg:px-6 mt-3">
            <div class="bg-red-50 border border-red-200 text-red-700 rounded-lg p-4 text-[15px]" role="alert" data-checkout-error>
                {{ session('error') }}
            </div>
        </div>
    @endif

    {{-- Paket E (E17): masa akses peserta ini sudah habis. Nilai, progres, dan sertifikat tetap ada; kembali setelah diperpanjang. --}}
    @if ($page->accessExpiredAt)
        <div class="max-w-[1200px] mx-auto px-4 lg:px-6 mt-3">
            <div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-lg p-4 text-[15px]" role="status" data-access-expired>
                Masa akses kelas Anda berakhir pada <strong>{{ $page->accessExpiredAt->copy()->timezone('Asia/Jakarta')->translatedFormat('d F Y') }}</strong>.
                Nilai, progres, dan sertifikat Anda tetap tersimpan dan kembali bisa dibuka setelah akses diperpanjang.
            </div>
        </div>
    @endif

    {{-- L-9: akses habis atau tinggal <= jendela perpanjangan, tetapi kursus ini tidak dapat diperpanjang di LMS: teks dan tautan admin, tanpa tombol. --}}
    @if ($page->accessAdminAt)
        <div class="max-w-[1200px] mx-auto px-4 lg:px-6 mt-3">
            <div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-lg p-4 text-[15px]" role="status" data-access-admin>
                {{ \App\Support\AccessRenewal::adminMessage($page->accessAdminAt) }}
                @unless ($page->enrolled)
                    Nilai, progres, dan sertifikat Anda tetap tersimpan.
                @endunless
                @if ($renewAdminUrl = \App\Support\AccessRenewal::adminUrl($course))
                    <a href="{{ $renewAdminUrl }}" target="_blank" rel="noopener" data-contact-admin class="font-bold text-primary underline">Hubungi Admin ↗</a>
                @endif
            </div>
        </div>
    @endif

    {{-- Paket E (E17): akses masih berlaku tetapi tinggal <= jendela perpanjangan: boleh diperpanjang, dihitung dari tanggal habis. --}}
    @if ($page->accessExpiresAt)
        <div class="max-w-[1200px] mx-auto px-4 lg:px-6 mt-3">
            <div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-lg p-4 text-[15px]" role="status" data-access-expiring>
                Akses kelas Anda berlaku sampai <strong>{{ $page->accessExpiresAt->copy()->timezone('Asia/Jakarta')->translatedFormat('d F Y') }}</strong>.
                Perpanjang sekarang: masa akses baru dihitung dari tanggal itu, jadi tidak ada hari yang hilang.
            </div>
        </div>
    @endif

    {{-- ============================ 1-3. Hero + kartu beli + silabus ============================ --}}
    <section class="relative p-0">
        <div class="max-w-[1200px] mx-auto lg:px-6 lg:grid lg:grid-cols-[minmax(0,1fr)_400px] lg:grid-rows-[auto_1fr] lg:gap-x-12">

            {{-- Hero marun. Di desktop pita marun membentang penuh lebar layar (box-shadow + clip-path) selama tinggi hero.
                 L-14: bila kursus punya video pratinjau, pemutarnya (facade; iframe baru dibuat saat diklik) ada di kolom kiri ini,
                 di bawah subjudul dan di atas baris alumni; tinggi hero mengikuti isinya (min-h hanya batas bawah). Ponsel memakai
                 salinan pemutar di kartu beli (lihat components/program/buy-card). Tanpa video, tidak ada yang dirender. --}}
            <div class="bg-primary text-white px-4 pt-6 pb-14 lg:px-0 lg:pt-[52px] lg:pb-12 lg:col-start-1 lg:row-start-1 lg:min-h-[440px]
                        lg:shadow-[0_0_0_100vmax_#8C1C1C] lg:[clip-path:inset(0_-100vmax)]">
                <div class="flex flex-wrap items-center gap-1.5 lg:gap-2 mb-3 lg:mb-[18px]">
                    @if ($headline)
                        <span class="text-[11px] lg:text-[13px] font-extrabold tracking-[0.14em] uppercase">{{ $course->title }}</span>
                    @endif
                    <span class="text-[11px] lg:text-[12px] font-bold bg-white text-primary px-2 lg:px-2.5 py-0.5 lg:py-[3px] rounded-full">E-Learning Mandiri</span>
                </div>

                <h1 class="{{ $h1Size }} text-white leading-[1.04] lg:leading-none font-extrabold tracking-[-0.04em] mb-3 lg:mb-4">{{ $h1 }}</h1>

                @if ($subtitle = $page->subtitle())
                    <p class="text-[16px] lg:text-[20px] leading-6 lg:leading-[30px] font-medium text-[#F6DCDC] mb-4 lg:mb-[22px] lg:max-w-[560px]">{{ $subtitle }}</p>
                @endif

                {{-- L-14: pemutar pratinjau (desktop, lg ke atas). Di ponsel salinan ini tersembunyi dan tidak memuat gambar apa pun. --}}
                <x-program.preview-player :preview="$page->preview" variant="hero" />

                @if ($alumni)
                    <div class="flex items-center gap-2.5 lg:gap-3.5 font-bold text-[14px] lg:text-[16px]" data-alumni-network>
                        @if ($alumni['avatars'] !== [])
                            <div class="flex">
                                @foreach ($alumni['avatars'] as $avatar)
                                    <img src="{{ $avatar }}" alt="" width="44" height="44" loading="lazy"
                                        class="w-9 h-9 lg:w-11 lg:h-11 rounded-full border-[3px] border-white object-cover {{ ! $loop->first ? '-ml-2.5 lg:-ml-3' : '' }}">
                                @endforeach
                            </div>
                        @endif
                        <span>{{ $alumni['text'] }}</span>
                    </div>
                @endif
            </div>

            {{-- Kartu beli: ponsel di bawah hero (menimpa tepinya); desktop sticky di kanan (E4 butir 1). --}}
            <x-program.buy-card :page="$page"
                class="mx-3 -mt-8 sm:mx-auto sm:max-w-[440px] sm:w-full lg:max-w-none lg:mx-0 lg:mt-9
                       lg:col-start-2 lg:row-start-1 lg:row-span-2 lg:self-start lg:sticky lg:top-6" />

            {{-- Silabus: "{N} Modul • {M} Pelajaran" dari data terbit, 3 modul pertama + "Lihat semua". --}}
            @if ($page->moduleCount > 0)
            <div class="px-4 pt-8 pb-2 lg:px-0 lg:pt-11 lg:pb-4 lg:col-start-1 lg:row-start-2" id="silabus">
                <div class="flex justify-between items-baseline gap-4 flex-wrap mb-3 lg:mb-[18px]">
                    <h2 class="text-[26px] lg:text-[36px] font-extrabold text-ink">Silabus Kelas</h2>
                    <span class="text-[13px] lg:text-[16px] text-muted font-semibold" data-syllabus-count>{{ $page->moduleCount }} Modul • {{ $page->lessonCount }} Pelajaran</span>
                </div>

                    <div class="border-t border-line">
                        @foreach ($page->modules->take(3) as $module)
                            @include('courses.partials.module-row', ['module' => $module, 'number' => $loop->iteration])
                        @endforeach

                        @if ($page->moduleCount > 3)
                            <details class="group">
                                <summary class="list-none [&::-webkit-details-marker]:hidden cursor-pointer min-h-[44px] flex items-center text-primary font-bold text-[15px] lg:text-[16px] pt-3.5 pb-1" data-modules-toggle>
                                    <span class="group-open:hidden">Lihat semua {{ $page->moduleCount }} modul ↓</span>
                                    <span class="hidden group-open:inline">Sembunyikan modul ↑</span>
                                </summary>
                                <div class="border-t border-line mt-2">
                                    @foreach ($page->modules->slice(3) as $module)
                                        @include('courses.partials.module-row', ['module' => $module, 'number' => $loop->iteration + 3])
                                    @endforeach
                                </div>
                            </details>
                        @endif
                    </div>
            </div>
            @endif
        </div>
    </section>

    {{-- ============================ 4. Apa yang akan dipelajari ============================ --}}
    @if ($learnCards !== [])
        <section class="bg-soft-gray p-0 mt-4 lg:mt-10" data-section="learn">
            <div class="max-w-[1240px] mx-auto px-4 lg:px-6 py-8 lg:py-14">
                <h2 class="text-[26px] lg:text-[44px] leading-[1.15] font-extrabold text-ink lg:text-center mb-2">Apa yang Akan Anda Pelajari?</h2>
                @if ($intro = \App\Support\ProgramContent::get($course, 'learn_intro'))
                    <p class="hidden lg:block text-center text-[18px] text-muted mb-8">{{ $intro }}</p>
                @endif
                <div class="mt-4 lg:mt-0 -mx-4 px-4 lg:mx-0 lg:px-0 flex gap-3 overflow-x-auto snap-x pb-1.5 lg:grid lg:grid-cols-3 lg:gap-6 lg:overflow-visible">
                    @foreach ($learnCards as $card)
                        <div class="snap-start flex-none w-[260px] lg:w-auto bg-white rounded-[14px] lg:rounded-2xl overflow-hidden shadow-[0_4px_12px_rgba(7,13,27,0.10)]">
                            @if ($card['image'])
                                <img src="{{ $card['image'] }}" alt="{{ $card['image_alt'] }}" width="640" height="360" loading="lazy" decoding="async" class="w-full aspect-video object-cover bg-[#DDE3EA]">
                            @endif
                            <div class="px-3.5 lg:px-5 pt-3 lg:pt-[18px] pb-4 lg:pb-[22px]">
                                <h3 class="text-[17px] lg:text-[22px] font-extrabold text-ink mb-1 lg:mb-1.5">{{ $card['title'] }}</h3>
                                <p class="text-[13px] lg:text-[15px] leading-[1.55] text-body">{{ $card['text'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if ($learnCards === [] && $learnItems !== [])
        {{-- Kursus tanpa kartu materi di config: manfaat yang diisi admin (key_takeaways), teks biasa di-escape. --}}
        <section class="bg-soft-gray p-0 mt-4 lg:mt-10" data-section="learn-list">
            <div class="max-w-[1200px] mx-auto px-4 lg:px-6 py-8 lg:py-14">
                <h2 class="text-[26px] lg:text-[44px] leading-[1.15] font-extrabold text-ink mb-4 lg:mb-6">Apa yang Akan Anda Pelajari?</h2>
                <ul class="grid gap-3 lg:grid-cols-2 lg:gap-x-8 text-[15px] lg:text-[17px] text-ink font-semibold">
                    @foreach ($learnItems as $item)
                        <li class="flex gap-3 items-start bg-white rounded-xl px-4 py-3 shadow-[0_2px_8px_rgba(7,13,27,0.06)]">
                            <span class="mt-0.5 w-[22px] h-[22px] rounded-full bg-primary flex items-center justify-center shrink-0">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="3" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
                            </span>
                            <span>{{ $item }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    @if ($about)
        {{-- "Tentang kelas": long_description dari admin (teks biasa, di-escape), hanya untuk kursus tanpa config sendiri. --}}
        <section id="tentang" class="bg-white p-0" data-section="about">
            <div class="max-w-[860px] mx-auto px-4 lg:px-6 py-8 lg:py-12">
                <h2 class="text-[26px] lg:text-[40px] leading-[1.15] font-extrabold text-ink mb-3 lg:mb-4">Tentang Kelas Ini</h2>
                <div class="text-[16px] lg:text-[18px] leading-[1.7] text-body">{!! nl2br(e($about)) !!}</div>
            </div>
        </section>
    @endif

    {{-- ============================ 5. Untuk siapa kelas ini ============================ --}}
    @if ($persona !== [])
        <section class="bg-soft-rose p-0" data-section="persona">
            <div class="max-w-[1200px] mx-auto px-4 lg:px-6 py-8 lg:py-14 lg:grid lg:gap-10 lg:items-center {{ $personaPhoto ? 'lg:grid-cols-[43fr_57fr]' : '' }}">
                <div class="{{ $personaPhoto ? '' : 'lg:max-w-[720px]' }}">
                    <div class="text-[12px] lg:text-[14px] font-extrabold tracking-[0.16em] text-primary mb-1.5 lg:mb-2">PESERTA</div>
                    <h2 class="text-[26px] lg:text-[44px] leading-[1.1] font-extrabold text-ink mb-2 lg:mb-3">Untuk Siapa Kelas Ini?</h2>
                    @if ($personaIntro = \App\Support\ProgramContent::get($course, 'persona_intro'))
                        <p class="text-[15px] lg:text-[18px] leading-normal lg:leading-[1.55] mb-3.5 lg:mb-[18px]">{{ $personaIntro }}</p>
                    @endif
                    <ul class="grid grid-cols-2 gap-2.5 lg:gap-3 text-[14px] lg:text-[16px] font-bold lg:font-semibold text-ink mb-4 lg:mb-0">
                        @foreach ($persona as $item)
                            <li class="flex gap-2.5 items-center">
                                <span class="w-[22px] h-[22px] rounded-full bg-primary flex items-center justify-center shrink-0">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="3" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
                                </span>
                                {{ $item }}
                            </li>
                        @endforeach
                    </ul>
                    @if ($requirements !== [])
                        <div class="mt-4 lg:mt-5" data-requirements>
                            <h3 class="text-[15px] lg:text-[17px] font-extrabold text-ink mb-1.5">Yang perlu disiapkan</h3>
                            <ul class="list-disc pl-5 text-[14px] lg:text-[16px] text-body space-y-1">
                                @foreach ($requirements as $item)
                                    <li>{{ $item }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
                @if ($personaPhoto)
                    <img src="{{ $personaPhoto }}" alt="{{ \App\Support\ProgramContent::get($course, 'persona_photo_alt', 'Dokumentasi kelas') }}" width="1100" height="700" loading="lazy" decoding="async"
                        class="w-full aspect-[11/7] object-cover rounded-[18px] lg:rounded-[22px] bg-[#E9D3D3]">
                @endif
            </div>
        </section>
    @endif

    {{-- ============================ 6. E-Learning atau Sertifikasi BNSP (E11) ============================ --}}
    <x-program.compare :course="$course" :enrolled="$page->enrolled" :page="$page" />

    {{-- ============================ 7. Lihat isi kelas ============================ --}}
    @if ($classLines !== [] || $classShot)
        <section class="bg-soft-blue p-0" data-section="class">
            <div class="max-w-[1200px] mx-auto px-4 lg:px-6 py-8 lg:py-14 lg:grid lg:gap-10 lg:items-center {{ $classShot ? 'lg:grid-cols-[52fr_48fr]' : '' }}">
                @if ($classShot)
                    <img src="{{ $classShot }}" alt="{{ \App\Support\ProgramContent::get($course, 'class_screenshot_alt', 'Halaman kelas di LMS') }}" width="800" height="600" loading="lazy" decoding="async"
                        class="hidden lg:block w-full aspect-[4/3] object-contain rounded-[20px] bg-[#D3DEEA] lg:order-first">
                @endif
                <div>
                    <div class="text-[12px] lg:text-[14px] font-extrabold tracking-[0.16em] text-primary mb-1.5 lg:mb-2">ISI KELAS</div>
                    <h2 class="text-[26px] lg:text-[44px] leading-[1.1] font-extrabold text-ink mb-2 lg:mb-3">Lihat Isi Kelas</h2>
                    @if ($classIntro = $page->classIntro())
                        <p class="hidden lg:block text-[18px] leading-[1.55] mb-[18px]">{{ $classIntro }}</p>
                    @endif
                    @if ($classLines !== [])
                        <ul class="flex flex-col gap-2 lg:gap-2.5 text-[14px] lg:text-[16px] font-bold text-ink mb-3.5 lg:mb-0">
                            @foreach ($classLines as $line)
                                <li class="bg-white rounded-[10px] lg:rounded-xl px-3.5 lg:px-4 py-2.5 lg:py-3">{{ $line }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($classShot)
                        <img src="{{ $classShot }}" alt="" width="800" height="600" loading="lazy" decoding="async"
                            class="lg:hidden w-full aspect-[4/3] object-contain rounded-2xl bg-[#D3DEEA] mt-1">
                    @endif
                </div>
            </div>
        </section>
    @endif

    {{-- ============================ Yang Anda dapatkan (E5, admin) ============================ --}}
    @if ($includes !== [])
        <section class="bg-white p-0" data-section="includes">
            <div class="max-w-[1200px] mx-auto px-4 lg:px-6 py-8 lg:py-14">
                <h2 class="text-[26px] lg:text-[40px] leading-[1.15] font-extrabold text-ink mb-4 lg:mb-6">Yang Anda Dapatkan</h2>
                <ul class="grid gap-3 lg:grid-cols-2 lg:gap-x-8 text-[15px] lg:text-[17px] text-ink font-semibold">
                    @foreach ($includes as $item)
                        <li class="flex gap-3 items-start">
                            <span class="mt-0.5 w-[22px] h-[22px] rounded-full bg-primary flex items-center justify-center shrink-0">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="3" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
                            </span>
                            <span>{{ $item }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- ============================ Fasilitator (E5, admin) ============================ --}}
    @if ($facilitator)
        <section class="bg-soft-gray p-0" data-section="facilitator">
            <div class="max-w-[1000px] mx-auto px-4 lg:px-6 py-8 lg:py-14">
                <h2 class="text-[26px] lg:text-[40px] leading-[1.15] font-extrabold text-ink mb-4 lg:mb-6">Fasilitator</h2>
                <div class="flex gap-4 lg:gap-6 items-start">
                    @if ($facilitator['photo'])
                        <img src="{{ $facilitator['photo'] }}" alt="Foto {{ $facilitator['name'] }}" width="160" height="160" loading="lazy" decoding="async"
                            class="w-20 h-20 lg:w-32 lg:h-32 rounded-full object-cover shrink-0 bg-[#DDE3EA]">
                    @endif
                    <div class="min-w-0">
                        <div class="text-[18px] lg:text-[24px] font-extrabold text-ink">{{ $facilitator['name'] }}</div>
                        @if ($facilitator['title'])
                            <div class="text-[14px] lg:text-[16px] font-bold text-primary mb-1.5">{{ $facilitator['title'] }}</div>
                        @endif
                        @if ($facilitator['bio'])
                            <p class="text-[14px] lg:text-[16px] leading-[1.6] text-body">{!! nl2br(e($facilitator['bio'])) !!}</p>
                        @endif
                    </div>
                </div>
            </div>
        </section>
    @endif

    {{-- ============================ 8. Testimoni (E5): hanya bila ada testimoni aktif ============================ --}}
    @if ($testimonials !== [])
        <section class="bg-soft-rose p-0" data-section="testimonials">
            <div class="max-w-[1200px] mx-auto px-4 lg:px-6 py-8 lg:py-14">
                <h2 class="text-[26px] lg:text-[44px] leading-[1.1] font-extrabold text-ink lg:text-center mb-4 lg:mb-8">Kata Peserta</h2>
                <div class="grid gap-3.5 lg:grid-cols-3 lg:gap-6">
                    @foreach ($testimonials as $item)
                        <figure class="bg-white rounded-2xl p-4 lg:p-6 shadow-[0_4px_12px_rgba(7,13,27,0.08)] flex flex-col gap-3" data-testimonial>
                            <blockquote class="text-[15px] lg:text-[16px] leading-[1.6] text-body">“{{ $item['quote'] }}”</blockquote>
                            <figcaption class="flex items-center gap-3 mt-auto">
                                @if ($item['photo'])
                                    <img src="{{ $item['photo'] }}" alt="" width="96" height="96" loading="lazy" decoding="async" class="w-12 h-12 rounded-full object-cover bg-[#E9D3D3]">
                                @endif
                                <span>
                                    <span class="block font-extrabold text-ink text-[14px] lg:text-[15px]">{{ $item['name'] }}</span>
                                    @if ($item['role_org'])
                                        <span class="block text-[13px] text-muted">{{ $item['role_org'] }}</span>
                                    @endif
                                </span>
                            </figcaption>
                        </figure>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- ============================ 9. Pertanyaan umum ============================ --}}
    @if ($page->faq !== [])
        <section id="faq" class="bg-white p-0 scroll-mt-4" data-section="faq">
            <div class="max-w-[860px] mx-auto px-4 lg:px-6 py-8 lg:py-14">
                <h2 class="text-[26px] lg:text-[40px] font-extrabold text-ink lg:text-center mb-3.5 lg:mb-[22px]">Pertanyaan Umum</h2>
                <div class="border border-rose-line rounded-xl lg:rounded-[14px] overflow-hidden text-[15px] lg:text-[17px]">
                    @foreach ($page->faq as $item)
                        <details class="group border-b border-rose-line last:border-b-0 open:bg-soft-rose-2" @if ($loop->first) open @endif>
                            <summary class="list-none [&::-webkit-details-marker]:hidden cursor-pointer min-h-[52px] flex justify-between items-center gap-2.5 px-3.5 lg:px-5 py-2.5 lg:py-3 font-bold text-ink group-open:text-primary">
                                {{ $item['q'] }}
                                <span aria-hidden="true" class="group-open:hidden">+</span>
                                <span aria-hidden="true" class="hidden group-open:inline">−</span>
                            </summary>
                            <p class="px-3.5 lg:px-5 pb-3.5 lg:pb-4 text-[14px] lg:text-[16px] leading-[1.55] lg:leading-relaxed">{!! nl2br(e($item['a'])) !!}</p>
                        </details>
                    @endforeach
                </div>
                @if ($adminWa)
                    <p class="mt-3.5 lg:mt-[18px] text-center text-[14px] lg:text-[16px]">
                        Masih ada pertanyaan?
                        <a href="{{ $adminWa }}" target="_blank" rel="noopener" data-track="contact" data-track-source="faq" class="font-bold text-primary underline">Hubungi Admin ↗</a>
                    </p>
                @endif
            </div>
        </section>
    @endif

    {{-- ============================ 10. Penutup + tombol beli kedua (E4 butir 4) ============================ --}}
    <section class="bg-primary-dark text-white p-0" data-section="closing">
        <div class="max-w-[1200px] mx-auto px-4 lg:px-6 py-8 lg:py-12 lg:flex lg:items-center lg:justify-between lg:gap-6">
            <div class="mb-3.5 lg:mb-0">
                <h2 class="text-[32px] lg:text-[48px] text-white leading-[1.08] lg:leading-[1.05] font-extrabold tracking-[-0.03em] mb-1 lg:mb-1.5">{{ $closingTitle }}</h2>
                <div class="text-[14px] lg:text-[18px] text-[#F6DCDC]">{{ $course->title }} · E-Learning Mandiri</div>
            </div>
            <div class="lg:flex lg:items-center lg:gap-6">
                <div class="text-[34px] lg:text-[44px] font-extrabold mb-3 lg:mb-0" data-closing-price>{{ $page->isFree ? 'Gratis' : \App\Support\ProgramClaims::rupiah($page->finalPrice) }}</div>
                <x-program.buy-button :course="$course" :enrolled="$page->enrolled" source="closing" :renewal="(bool) $page->accessExpiredAt" :renewable="(bool) $page->accessExpiresAt" :contact-admin="$page->contactAdmin()" :promo="$promoCode"
                    class="min-h-[56px] lg:min-h-[58px] lg:px-7 text-[20px] lg:text-[21px]" />
            </div>
        </div>
    </section>

    {{-- ============================ 11. Bar beli ponsel (E4) ============================ --}}
    <x-program.buy-bar :page="$page" />

    @push('scripts')
        @vite(['resources/js/program-page.js'])
    @endpush
</x-program-layout>
