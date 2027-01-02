{{--
    Paket E (E11): blok "E-Learning atau Sertifikasi BNSP?" (dua kartu). Dipakai halaman program (E6).

    Tampil hanya bila kursus punya `related_certification_url`. Satu-satunya tempat di LMS yang boleh menyebut sesi
    live / Sertifikat Kompetensi BNSP (pengecualian di tests/Feature/ElearningClaimsScanTest): kartu kanan menyebutnya
    sebagai PROGRAM TERPISAH di web utama, bukan isi pembelian e-learning.

    Props:
      course   : App\Models\Course
      enrolled : bool, peserta yang sudah punya akses melihat "Lanjutkan Belajar", bukan tombol beli.
      page     : App\Support\ProgramPage (opsional). Harga, promo, dan klaim memakai sumber yang SAMA dengan kartu beli
                 (audit E6-3); tanpa ini dibuat dari kursus.
--}}
@props(['course', 'enrolled' => false, 'page' => null])

@php
    $certificationUrl = \App\Support\ProgramClaims::certificationUrl($course);
    $alumni = \App\Support\ProgramClaims::alumniDiscount($course);
    $lines = (array) \App\Support\ProgramContent::get($course, 'certification_lines', []);
    // Syarat program BNSP: teks admin ditampilkan sebagai poin (satu poin bila hanya satu syarat), bukan satu paragraf panjang.
    $requirements = \App\Support\ProgramClaims::requirementItems($course->certification_requirements);
    $page ??= \App\Support\ProgramPage::forCourse($course, $enrolled);
    $isFree = $page->isFree;
    // Klaim kartu e-learning dari ProgramClaims/data, bukan teks tetap: "kuis" hanya bila kursus punya kuis, tanpa "2 halaman"
    // sebelum E12 (aturan 7.3).
    $materialLine = $page->hasMaterial
        ? 'Video & materi PDF per modul'.($page->hasQuiz ? ', plus kuis' : '').' — tanpa sesi live'
        : 'Kelas e-learning mandiri — tanpa sesi live';
@endphp

@if ($certificationUrl)
    <section id="beda" data-program-compare class="bg-white dark:bg-darkmode p-0 scroll-mt-20">
        <div class="max-w-[1200px] mx-auto px-4 lg:px-6 py-10 md:py-14">
            <h2 class="text-[28px] md:text-[40px] leading-tight font-extrabold text-midnight-navy dark:text-white mb-2 tracking-normal">
                E-Learning atau Sertifikasi BNSP?
            </h2>
            <p class="text-[16px] md:text-[18px] leading-relaxed text-slate-blue dark:text-white/70 mb-6">
                Dua program terpisah. Mulai dari e-learning, lanjutkan ke sertifikasi saat Anda siap.
            </p>

            <div class="grid gap-5 md:grid-cols-2">
                {{-- Kartu 1: e-learning (halaman ini) --}}
                <div data-compare-elearning class="border-2 border-primary rounded-[20px] p-5 md:p-6 flex flex-col gap-2.5 bg-white dark:bg-secondary">
                    <span class="self-start bg-primary text-white text-[12px] font-bold px-2.5 py-1 rounded-full leading-none">Halaman ini</span>
                    <h3 class="text-[22px] md:text-[24px] font-extrabold text-midnight-navy dark:text-white leading-snug">E-Learning Mandiri</h3>
                    <div class="text-[28px] md:text-[30px] font-extrabold text-midnight-navy dark:text-white leading-tight">
                        {{ $isFree ? 'Gratis' : \App\Support\ProgramClaims::rupiah($page->finalPrice) }}
                    </div>
                    @if ($page->promo)
                        <div class="text-[13px] font-bold text-primary" data-compare-promo>Kode {{ $page->promo['code'] }} diterapkan (harga daftar {{ \App\Support\ProgramClaims::rupiah($page->listPrice) }})</div>
                    @endif
                    <ul class="text-[16px] leading-[1.8] text-gray-700 dark:text-white/80 space-y-0.5">
                        <li>{{ $materialLine }}</li>
                        <li>Belajar kapan saja, tanpa syarat khusus</li>
                        <li>{{ \App\Support\ProgramClaims::certificateBenefit() }}</li>
                    </ul>

                    <x-program.buy-button :course="$course" :enrolled="$enrolled" source="compare" :renewal="(bool) $page->accessExpiredAt" :renewable="(bool) $page->accessExpiresAt" :contact-admin="$page->contactAdmin()" :promo="$page->promo['code'] ?? null"
                        class="mt-1.5 min-h-[52px] text-[18px]" />
                </div>

                {{-- Kartu 2: program BNSP (terpisah, di web utama) --}}
                <div data-compare-bnsp class="bg-secondary text-white rounded-[20px] p-5 md:p-6 flex flex-col gap-2.5">
                    <span class="self-start border border-white/45 text-[12px] font-bold px-2.5 py-1 rounded-full leading-none">Program terpisah · web utama</span>
                    <h3 class="text-[22px] md:text-[24px] font-extrabold leading-snug">Pelatihan &amp; Sertifikasi BNSP</h3>
                    @if (filled($course->certification_price_label))
                        <div class="text-[28px] md:text-[30px] font-extrabold leading-tight">{{ $course->certification_price_label }}</div>
                    @endif
                    <ul class="text-[16px] leading-[1.8] text-[#C9D5E2] space-y-0.5">
                        @foreach ($lines as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                        @if (count($requirements) === 1)
                            <li data-compare-requirements>Syarat: {{ $requirements[0] }}</li>
                        @elseif ($requirements !== [])
                            <li data-compare-requirements>
                                <span class="font-bold text-white">Syarat:</span>
                                <ul data-compare-requirements-list class="mt-1 list-disc pl-5 space-y-1">
                                    @foreach ($requirements as $requirement)
                                        <li>{{ $requirement }}</li>
                                    @endforeach
                                </ul>
                            </li>
                        @endif
                    </ul>
                    <a href="{{ $certificationUrl }}" target="_blank" rel="noopener" data-compare-bnsp-link
                        class="mt-1.5 flex items-center justify-center min-h-[52px] rounded-[14px] border-2 border-white text-white font-bold text-[17px] hover:bg-white/10 transition">
                        Lihat di Web Utama ↗
                    </a>
                </div>
            </div>

            @if ($alumni)
                <p data-alumni-claim class="mt-3.5 text-[14px] leading-relaxed text-slate-blue dark:text-white/70">
                    Lulus e-learning? Dapatkan kode potongan {{ $alumni['percent'] }}%
                    @if ($alumni['discounted_price'])
                        — program Sertifikasi BNSP jadi sekitar {{ \App\Support\ProgramClaims::rupiah($alumni['discounted_price']) }}.
                    @else
                        untuk program Sertifikasi BNSP.
                    @endif
                </p>
            @endif
        </div>
    </section>
@endif
