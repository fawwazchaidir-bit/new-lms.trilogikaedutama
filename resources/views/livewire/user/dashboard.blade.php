<div class="space-y-8 [font-family:'Outfit','Segoe_UI',sans-serif]">
    <a href="#program-aktif"
        class="sr-only focus:not-sr-only focus:absolute focus:left-6 focus:top-6 focus:z-50 focus:rounded-lg focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-white">
        Lewati ke daftar program aktif
    </a>

    <div wire:loading class="space-y-6" aria-live="polite">
        <div class="h-56 animate-pulse rounded-3xl bg-white"></div>
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <div class="h-64 animate-pulse rounded-3xl bg-white xl:col-span-2"></div>
            <div class="h-64 animate-pulse rounded-3xl bg-white"></div>
        </div>
        <div class="h-44 animate-pulse rounded-3xl bg-white"></div>
    </div>

    <div wire:loading.remove class="flex flex-col gap-8 md:block md:space-y-8">
        <header
            class="relative overflow-hidden rounded-3xl border border-maroon-100 bg-gradient-to-br from-white via-cream-50 to-maroon-50/30 p-6 shadow-[0_24px_60px_-42px_rgba(128,0,32,0.55)] max-md:contents md:p-8">
            <div class="pointer-events-none absolute -right-16 -top-16 h-52 w-52 rounded-full bg-maroon-100/70 blur-3xl max-md:hidden"></div>
            <div class="pointer-events-none absolute -bottom-14 left-20 h-40 w-40 rounded-full bg-maroon-200/50 blur-3xl max-md:hidden"></div>

            <div class="relative flex flex-col gap-8 max-md:contents xl:flex-row xl:items-end xl:justify-between">
                <div class="max-w-2xl max-md:order-1 max-md:relative max-md:max-w-none max-md:overflow-hidden max-md:rounded-3xl max-md:border max-md:border-maroon-100 max-md:bg-gradient-to-br max-md:from-white max-md:via-cream-50 max-md:to-maroon-50/30 max-md:p-5 max-md:shadow-[0_24px_60px_-42px_rgba(128,0,32,0.55)]">
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-maroon-700/70">Dashboard siswa</p>
                    <h1 class="mt-3 text-3xl font-semibold tracking-[-0.03em] text-midnight-navy md:text-4xl"
                        style="text-wrap: balance;">
                        Halo, {{ Auth::user()->name }}.
                    </h1>
                    <p class="mt-3 max-w-[65ch] text-sm leading-relaxed text-slate-blue md:text-base">
                        Kamu bisa lihat progres, lanjutkan kelas, dan cek sertifikat dari satu halaman ini.
                    </p>
                </div>

                @if($nextCourse)
                    {{-- L-16c (butir 6): hanya di HP. Kartu "Program aktif" setinggi ±700 px per kursus (thumbnail persegi dikunci L-12), jadi tombol
                         belajarnya tidak pernah masuk layar pertama. Kartu ringkas ini memakai $nextCourse yang sama dengan "Langkah berikutnya"
                         (kelas aktif berprogres tertinggi) dan diletakkan tepat sesudah sapaan, di DOM maupun visual. Teks tombolnya SENGAJA bukan
                         "Lanjutkan belajar": tes lama menghitung frasa itu tepat satu per kursus. Dari md ke atas disembunyikan (desktop tidak berubah). --}}
                    <div data-kelas-ringkas
                        class="rounded-3xl bg-white p-4 shadow-sm ring-1 ring-maroon-100 md:hidden max-md:order-2">
                        <p class="text-xs font-semibold uppercase tracking-[0.14em] text-maroon-700/70">Kelas prioritas</p>
                        <p class="mt-1 line-clamp-2 text-base font-semibold text-midnight-navy">{{ $nextCourse->course->title }}</p>

                        <div class="mt-3 flex items-center gap-3">
                            <div class="h-2 flex-1 rounded-full bg-maroon-100">
                                <div class="h-2 rounded-full bg-primary" style="width: {{ $nextCourse->progress ?? 0 }}%"></div>
                            </div>
                            <span class="text-sm font-semibold tabular-nums text-midnight-navy">{{ $nextCourse->progress ?? 0 }}%</span>
                        </div>

                        <a href="{{ route('classroom.show', $nextCourse->course->slug) }}"
                            class="mt-3 inline-flex w-full min-h-touch items-center justify-center rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white transition duration-200 hover:bg-maroon-900 active:translate-y-px focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-maroon-300">
                            Lanjutkan kelas
                        </a>
                    </div>
                @endif

                <div class="grid w-full max-w-xl grid-cols-2 gap-3 max-md:order-4 sm:grid-cols-4">
                    <div class="rounded-2xl bg-white/90 p-4 shadow-sm ring-1 ring-maroon-100">
                        <p class="text-xs text-slate-blue">Program aktif</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-midnight-navy">
                            {{ $stats['active_courses'] ?? 0 }}
                        </p>
                    </div>

                    <div class="rounded-2xl bg-white/90 p-4 shadow-sm ring-1 ring-maroon-100">
                        <p class="text-xs text-slate-blue">Program selesai</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-midnight-navy">
                            {{ $stats['completed_courses'] ?? 0 }}
                        </p>
                    </div>

                    <div class="rounded-2xl bg-white/90 p-4 shadow-sm ring-1 ring-maroon-100">
                        <p class="text-xs text-slate-blue">Jam belajar</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-midnight-navy">
                            {{ $stats['hours'] ?? 0 }}
                        </p>
                    </div>

                    <div class="rounded-2xl bg-white/90 p-4 shadow-sm ring-1 ring-maroon-100">
                        <p class="text-xs text-slate-blue">Progres rata-rata</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-midnight-navy">
                            {{ $stats['overall_progress'] ?? 0 }}%
                        </p>
                    </div>
                </div>
            </div>

            <div class="relative mt-8 grid grid-cols-1 gap-3 max-md:order-5 max-md:mt-0 sm:grid-cols-3">
                <a href="{{ route('courses.index') }}"
                    class="inline-flex items-center justify-center rounded-xl bg-primary px-4 py-3 text-sm font-medium text-white transition duration-200 hover:-translate-y-0.5 hover:bg-maroon-900 active:translate-y-px focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-maroon-300">
                    Jelajahi program baru
                </a>

                <a href="#program-selesai"
                    class="inline-flex items-center justify-center rounded-xl bg-white px-4 py-3 text-sm font-medium text-midnight-navy ring-1 ring-maroon-100 transition duration-200 hover:-translate-y-0.5 hover:bg-maroon-50 active:translate-y-px focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-maroon-300">
                    Lihat program yang selesai
                </a>

                <a href="{{ route('help-center.index') }}"
                    class="inline-flex items-center justify-center rounded-xl bg-white px-4 py-3 text-sm font-medium text-midnight-navy ring-1 ring-maroon-100 transition duration-200 hover:-translate-y-0.5 hover:bg-maroon-50 active:translate-y-px focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-maroon-300">
                    Buka pusat bantuan
                </a>
            </div>
        </header>

        <div class="grid grid-cols-1 gap-6 max-md:order-3 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <article id="program-aktif" class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-maroon-100 md:p-7">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.14em] text-maroon-700/70">Belajar sekarang</p>
                        <h2 class="mt-2 text-2xl font-semibold tracking-[-0.02em] text-midnight-navy"
                            style="text-wrap: balance;">
                            Program aktif
                        </h2>
                    </div>
                    <a href="{{ route('courses.index') }}"
                        class="inline-flex items-center max-md:min-h-touch rounded-lg px-3 py-2 text-sm font-medium text-primary transition duration-200 hover:bg-maroon-50 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-maroon-200">
                        Tambah program
                    </a>
                </div>

                @if($enrolledCourses->isNotEmpty())
                    <div class="mt-6 space-y-5">
                        @foreach($enrolledCourses as $enrollment)
                            @php
                                $progress = $enrollment->progress ?? 0;
                                $completedLessons = $enrollment->completedLessonsCount ?? 0;
                                $totalLessons = $enrollment->totalLessonsCount ?? 0;
                                $remainingLessons = $enrollment->remainingLessonsCount ?? max($totalLessons - $completedLessons, 0);
                                $isPostTestRequired = $enrollment->isPostTestRequired ?? false;
                                $hasPassedPostTest = $enrollment->hasPassedPostTest ?? true;
                                $isReadyForCertificate = $enrollment->isReadyForCertificate ?? false;
                            @endphp

                            <article
                                class="group overflow-hidden rounded-2xl bg-gray-50 transition duration-300 hover:-translate-y-0.5 hover:bg-maroon-50/40">
                                <div class="grid grid-cols-1 md:grid-cols-[13rem_minmax(0,1fr)]">
                                    {{-- L-12: thumbnail kursus berbentuk persegi 1:1 (sama dengan katalog dan beranda). Kotak ikut rasio, tidak lagi melar
                                         mengikuti tinggi kartu; di ponsel kecil dan di kiri atas supaya layar pertama tidak habis. --}}
                                    <a href="{{ route('classroom.show', $enrollment->course->slug) }}"
                                        class="relative mx-5 mt-4 block aspect-square w-36 self-start overflow-hidden rounded-xl md:mx-0 md:mt-0 md:w-full md:rounded-none">
                                        @if($enrollment->course->thumbnail)
                                            <img src="{{ Storage::url($enrollment->course->thumbnail) }}"
                                                alt="Thumbnail {{ $enrollment->course->title }}"
                                                class="h-full w-full object-cover transition duration-500 group-hover:scale-105">
                                        @else
                                            <div
                                                class="h-full w-full bg-gradient-to-br from-maroon-200 via-maroon-100 to-cream-100">
                                            </div>
                                        @endif
                                    </a>

                                    <div class="flex h-full flex-col p-5">
                                        <div class="flex items-start justify-between gap-4">
                                            <div>
                                                <p class="text-xs font-medium text-maroon-700">
                                                    {{ $enrollment->course->category->name ?? 'Program' }}
                                                </p>
                                                <h3 class="mt-1 text-lg font-semibold tracking-[-0.015em] text-midnight-navy">
                                                    <a href="{{ route('classroom.show', $enrollment->course->slug) }}"
                                                        class="transition duration-200 hover:text-primary focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-maroon-200">
                                                        {{ $enrollment->course->title }}
                                                    </a>
                                                </h3>
                                            </div>

                                            <span
                                                class="rounded-lg bg-white px-3 py-1 text-sm font-semibold tabular-nums text-midnight-navy ring-1 ring-maroon-100">
                                                {{ $progress }}%
                                            </span>
                                        </div>

                                        @if($enrollment->expires_at)
                                            <p class="mt-2 text-xs font-medium {{ $enrollment->isExpired() ? 'text-red-700' : 'text-slate-blue' }}" data-access-until>
                                                {{ $enrollment->isExpired() ? 'Masa akses berakhir pada' : 'Akses berlaku s.d.' }}
                                                {{ $enrollment->expires_at->timezone('Asia/Jakarta')->translatedFormat('d F Y') }}
                                            </p>
                                        @endif

                                        @php
                                            $renewOffer = \App\Support\AccessRenewal::offer($enrollment, $enrollment->course);
                                        @endphp
                                        @if($renewOffer === \App\Support\AccessRenewal::OFFER_ADMIN)
                                            <p class="mt-1 text-xs font-medium text-slate-blue" data-access-admin>
                                                {{ \App\Support\AccessRenewal::adminMessage($enrollment->expires_at) }}
                                                @if($adminUrl = \App\Support\AccessRenewal::adminUrl($enrollment->course))
                                                    <a href="{{ $adminUrl }}" target="_blank" rel="noopener" data-contact-admin class="font-semibold text-primary underline">Hubungi Admin</a>
                                                @endif
                                            </p>
                                        @endif

                                        <p class="mt-3 text-sm text-slate-blue">
                                            {{ $completedLessons }}/{{ $totalLessons }} materi selesai.
                                            {{ $remainingLessons > 0 ? $remainingLessons . ' materi lagi untuk selesai.' : 'Semua materi sudah selesai.' }}
                                        </p>

                                        <div class="mt-4 h-2 rounded-full bg-maroon-100">
                                            <div class="h-2 rounded-full bg-primary transition-all duration-500"
                                                style="width: {{ $progress }}%"></div>
                                        </div>

                                        <div class="mt-4 flex flex-wrap gap-2 text-xs">
                                            <span class="rounded-md bg-white px-2.5 py-1 text-slate-blue ring-1 ring-maroon-100">
                                                Materi: {{ $completedLessons }}/{{ $totalLessons }}
                                            </span>

                                            @if($isPostTestRequired)
                                                <span
                                                    class="rounded-md px-2.5 py-1 ring-1 {{ $hasPassedPostTest ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-amber-50 text-amber-700 ring-amber-200' }}">
                                                    {{ $hasPassedPostTest ? 'Post-test lulus' : 'Post-test belum lulus' }}
                                                </span>
                                            @endif

                                            <span
                                                class="rounded-md px-2.5 py-1 ring-1 {{ $isReadyForCertificate ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-white text-slate-blue ring-maroon-100' }}">
                                                {{ $isReadyForCertificate ? 'Siap klaim sertifikat' : 'Belum siap sertifikat' }}
                                            </span>
                                        </div>

                                        <div class="mt-auto flex items-center justify-between gap-3 pt-5">
                                            <p class="text-sm text-slate-blue">
                                                {{ $progress >= 100 ? 'Kelas sudah tuntas, cek bagian sertifikat di bawah.' : 'Lanjutkan materi terakhir untuk menambah progres.' }}
                                            </p>

                                            @if($renewOffer === \App\Support\AccessRenewal::OFFER_ADMIN && $enrollment->isExpired())
                                            {{-- L-9: kursus tidak dapat diperpanjang di LMS: tanpa tombol; teks dan tautan hubungi admin ada di atas. --}}
                                            @elseif($enrollment->isExpired())
                                            <a href="{{ route('checkout.show', $enrollment->course->slug) }}" data-renew-access
                                                class="inline-flex items-center max-md:min-h-touch whitespace-nowrap rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white transition duration-200 hover:bg-maroon-900 active:translate-y-px">
                                                Perpanjang akses
                                            </a>
                                            @else
                                            <a href="{{ route('classroom.show', $enrollment->course->slug) }}"
                                                class="inline-flex items-center max-md:min-h-touch whitespace-nowrap rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white transition duration-200 hover:bg-maroon-900 active:translate-y-px focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-maroon-300">
                                                Lanjutkan belajar
                                            </a>
                                            @if($enrollment->inRenewalWindow() && $renewOffer === \App\Support\AccessRenewal::OFFER_RENEW)
                                            <a href="{{ route('checkout.show', $enrollment->course->slug) }}" data-renew-access
                                                class="ml-2 inline-flex items-center max-md:min-h-touch whitespace-nowrap rounded-lg border border-primary px-4 py-2 text-sm font-medium text-primary transition duration-200 hover:bg-maroon-50 active:translate-y-px">
                                                Perpanjang akses
                                            </a>
                                            @endif
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @else
                    <div class="mt-6 rounded-2xl bg-gray-50 p-8 text-center">
                        <h3 class="text-xl font-semibold tracking-[-0.015em] text-midnight-navy">Belum ada program aktif</h3>
                        <p class="mx-auto mt-2 max-w-[60ch] text-sm leading-relaxed text-slate-blue">
                            Mulai dari satu program dulu. Setelah enroll, progres belajarmu akan langsung muncul di dashboard ini.
                        </p>
                        <a href="{{ route('courses.index') }}"
                            class="mt-5 inline-flex items-center max-md:min-h-touch rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white transition duration-200 hover:bg-maroon-900 active:translate-y-px focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-maroon-300">
                            Jelajahi program
                        </a>
                    </div>
                @endif
            </article>

            <aside class="space-y-6">
                <article class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-maroon-100">
                    <p class="text-xs font-semibold uppercase tracking-[0.14em] text-maroon-700/70">Prioritas hari ini</p>
                    <h2 class="mt-2 text-xl font-semibold tracking-[-0.015em] text-midnight-navy" style="text-wrap: balance;">
                        Langkah berikutnya
                    </h2>

                    @if($nextCourse)
                        <div class="mt-4 rounded-2xl bg-gray-50 p-4">
                            <p class="text-xs font-medium text-maroon-700">{{ $nextCourse->course->category->name ?? 'Program' }}</p>
                            <p class="mt-1 text-sm font-semibold text-midnight-navy">{{ $nextCourse->course->title }}</p>

                            <div class="mt-3 h-2 rounded-full bg-maroon-100">
                                <div class="h-2 rounded-full bg-primary"
                                    style="width: {{ $nextCourse->progress ?? 0 }}%"></div>
                            </div>

                            <p class="mt-2 text-sm text-slate-blue">
                                Progres sekarang {{ $nextCourse->progress ?? 0 }}%.
                            </p>
                        </div>

                        <a href="{{ route('classroom.show', $nextCourse->course->slug) }}"
                            class="mt-4 inline-flex w-full items-center max-md:min-h-touch justify-center rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white transition duration-200 hover:bg-maroon-900 active:translate-y-px focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-maroon-300">
                            Buka kelas prioritas
                        </a>
                    @else
                        <p class="mt-4 text-sm leading-relaxed text-slate-blue">
                            Belum ada kelas yang diprioritaskan. Kamu bisa pilih program baru dari katalog.
                        </p>
                        <a href="{{ route('courses.index') }}"
                            class="mt-4 inline-flex w-full items-center max-md:min-h-touch justify-center rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white transition duration-200 hover:bg-maroon-900 active:translate-y-px focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-maroon-300">
                            Pilih program
                        </a>
                    @endif
                </article>

                <article class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-maroon-100">
                    <p class="text-xs font-semibold uppercase tracking-[0.14em] text-maroon-700/70">Akun dan bantuan</p>
                    <h2 class="mt-2 text-xl font-semibold tracking-[-0.015em] text-midnight-navy">Aksi cepat</h2>

                    <div class="mt-4 space-y-3 text-sm">
                        <a href="{{ route('profile.edit') }}"
                            class="flex items-center justify-between rounded-xl bg-gray-50 px-4 py-3 text-midnight-navy transition duration-200 hover:bg-maroon-50 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-maroon-200">
                            <span>Perbarui profil</span>
                            <span class="text-primary">Buka</span>
                        </a>

                        <a href="{{ route('help-center.index') }}"
                            class="flex items-center justify-between rounded-xl bg-gray-50 px-4 py-3 text-midnight-navy transition duration-200 hover:bg-maroon-50 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-maroon-200">
                            <span>Lihat panduan penggunaan</span>
                            <span class="text-primary">Buka</span>
                        </a>

                        <a href="{{ route('courses.index') }}"
                            class="flex items-center justify-between rounded-xl bg-gray-50 px-4 py-3 text-midnight-navy transition duration-200 hover:bg-maroon-50 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-maroon-200">
                            <span>Cari program lain</span>
                            <span class="text-primary">Buka</span>
                        </a>
                    </div>
                </article>

                <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-primary to-maroon-900 p-6 shadow-lg shadow-maroon-900/20 ring-1 ring-maroon-900">
                    <div class="pointer-events-none absolute -right-8 -top-8 h-32 w-32 rounded-full bg-white/10 blur-2xl"></div>
                    <div class="relative">
                        <p class="text-xs font-semibold uppercase tracking-[0.14em] text-white/80">Poin belajar</p>
                        <p class="mt-2 text-4xl font-semibold text-white">{{ $stats['points'] ?? 0 }}</p>
                        <p class="mt-2 text-sm leading-relaxed text-white/90">
                            Poin bertambah saat kamu menyelesaikan materi dan aktivitas kelas.
                        </p>
                    </div>
</div>
            </aside>
        </div>

        <article id="program-selesai" class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-maroon-100 max-md:order-6 md:p-7">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.14em] text-maroon-700/70">Riwayat belajar</p>
                    <h2 class="mt-2 text-2xl font-semibold tracking-[-0.02em] text-midnight-navy"
                        style="text-wrap: balance;">
                        Program selesai dan sertifikat
                    </h2>
                </div>
            </div>

            @if($completedCourses->isNotEmpty())
                <div class="mt-6 grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">
                    @foreach($completedCourses as $enrollment)
                        @php
                            $certificate = $certificatesByCourse->get($enrollment->course_id);
                        @endphp

                        <article class="flex h-full flex-col overflow-hidden rounded-2xl bg-gray-50">
                            {{-- L-12: kotak persegi 1:1 (bukan h-36 yang memotong atas-bawah); di ponsel kecil di kiri atas, di layar lebar selebar kartu. shrink-0: kartu ini
                                 kolom flex setinggi baris grid, tanpa shrink-0 kotak menyusut tingginya dan tidak lagi persegi. --}}
                            <a href="{{ route('classroom.show', $enrollment->course->slug) }}"
                                class="relative mx-4 mt-4 block aspect-square w-36 shrink-0 overflow-hidden rounded-xl md:mx-0 md:mt-0 md:w-full md:rounded-none">
                                @if($enrollment->course->thumbnail)
                                    <img src="{{ Storage::url($enrollment->course->thumbnail) }}"
                                        alt="Thumbnail {{ $enrollment->course->title }}"
                                        class="h-full w-full object-cover transition duration-500 hover:scale-105">
                                @else
                                    <div class="h-full w-full bg-gradient-to-br from-maroon-200 via-maroon-100 to-cream-100"></div>
                                @endif
                            </a>

                            <div class="flex h-full flex-col p-4">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-md bg-white px-2.5 py-1 text-xs text-maroon-700 ring-1 ring-maroon-100">
                                        {{ $enrollment->course->category->name ?? 'Program' }}
                                    </span>
                                    <span class="rounded-md bg-emerald-50 px-2.5 py-1 text-xs text-emerald-700 ring-1 ring-emerald-200">
                                        Selesai
                                    </span>
                                </div>

                                <h3 class="mt-3 text-base font-semibold tracking-[-0.01em] text-midnight-navy">
                                    {{ $enrollment->course->title }}
                                </h3>
                                <p class="mt-2 text-sm text-slate-blue">Program sudah kamu selesaikan. Cek sertifikat untuk bukti kelulusan.</p>
                                @if($enrollment->expires_at)
                                    <p class="mt-1 text-xs text-slate-blue" data-access-until>
                                        {{ $enrollment->isExpired() ? 'Masa akses materi berakhir pada' : 'Akses materi berlaku s.d.' }}
                                        {{ $enrollment->expires_at->timezone('Asia/Jakarta')->translatedFormat('d F Y') }}. Sertifikat tetap bisa dibuka.
                                    </p>
                                @endif

                                <div class="mt-auto pt-4">
                                    @if($certificate)
                                        <a href="{{ route('certificate.show', $certificate->uuid) }}" target="_blank" rel="noopener"
                                            class="inline-flex w-full items-center max-md:min-h-touch justify-center rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white transition duration-200 hover:bg-maroon-900 active:translate-y-px focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-maroon-300">
                                            Lihat sertifikat
                                        </a>
                                    @else
                                        <p class="rounded-lg bg-white px-4 py-2 text-center text-sm text-slate-blue ring-1 ring-maroon-100">
                                            Sertifikat sedang diproses
                                        </p>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="mt-6 rounded-2xl bg-gray-50 p-8 text-center">
                    <h3 class="text-xl font-semibold tracking-[-0.015em] text-midnight-navy">Belum ada program selesai</h3>
                    <p class="mx-auto mt-2 max-w-[60ch] text-sm leading-relaxed text-slate-blue">
                        Selesaikan satu program aktif dulu. Setelah semua syarat terpenuhi, sertifikat akan muncul di sini.
                    </p>
                </div>
            @endif
        </article>
    </div>
</div>