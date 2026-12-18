<div class="min-h-screen flex items-center justify-center py-4">
    {{-- Confetti Animation --}}
    <div class="fixed inset-0 pointer-events-none overflow-hidden">
        @for($i = 0; $i < 50; $i++)
            <div class="absolute animate-confetti"
                style="left: {{ rand(0, 100) }}%; animation-delay: {{ rand(0, 3000) }}ms; animation-duration: {{ rand(3000, 6000) }}ms;">
                <div
                    class="w-3 h-3 {{ ['bg-yellow-400', 'bg-pink-400', 'bg-blue-400', 'bg-green-400', 'bg-purple-400'][rand(0, 4)] }} rounded-sm transform rotate-{{ rand(0, 360) }}">
                </div>
            </div>
        @endfor
    </div>

    <div class="relative z-10 max-w-2xl w-full">
        {{-- Main Card --}}
        <div class="bg-white rounded-3xl shadow-2xl overflow-hidden">
            {{-- Trophy Header --}}
            <div
                class="bg-gradient-to-r from-yellow-400 via-yellow-500 to-amber-500 p-8 text-center relative overflow-hidden">
                {{-- Decorative circles --}}
                <div class="absolute top-0 right-0 w-32 h-32 bg-white/10 rounded-full -translate-y-1/2 translate-x-1/2">
                </div>
                <div
                    class="absolute bottom-0 left-0 w-24 h-24 bg-white/10 rounded-full translate-y-1/2 -translate-x-1/2">
                </div>

                {{-- Trophy Icon --}}
                <div
                    class="mx-auto w-24 h-24 bg-white rounded-full flex items-center justify-center mb-4 shadow-lg animate-bounce-slow">
                    <span class="text-5xl">🏆</span>
                </div>

                <h1 class="text-3xl md:text-4xl font-bold text-white mb-2">Selamat!</h1>
                <p class="text-white/90 text-lg">Anda telah menyelesaikan kursus</p>
            </div>

            {{-- Content --}}
            <div class="p-8 text-center">
                {{-- Course Title --}}
                <h2 class="text-2xl font-bold text-gray-900 mb-6">{{ $course->title }}</h2>

                {{-- Certificate Details --}}
                @if($certificate)
                    <div class="bg-gradient-to-r from-indigo-50 to-purple-50 rounded-xl p-6 mb-6 border border-indigo-100">
                        <p class="text-sm text-gray-500 mb-1">Nomor Sertifikat</p>
                        <p class="text-xl font-mono font-bold text-indigo-600 mb-4">{{ $certificate->certificate_code }}</p>

                        {{-- Grade Display --}}
                        @if($certificate->final_score)
                            <div class="grid grid-cols-2 gap-4 mb-4 p-4 bg-white rounded-lg border border-indigo-200">
                                <div class="text-center">
                                    <p class="text-xs text-gray-500 uppercase tracking-wide">Nilai Akhir</p>
                                    <p class="text-xl font-bold text-indigo-600">
                                        {{ \App\Models\CourseGrade::formatScore($certificate->final_score) }}
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-xs text-gray-500 uppercase tracking-wide">Predikat</p>
                                    @php
                                        // Predikat lama tetap berwarna sesuai (model CourseGrade yang memetakannya); predikat baru Very Good/Good/Sufficient.
                                        $gradeText = ['green' => 'text-green-600', 'blue' => 'text-emerald-600', 'cyan' => 'text-green-600', 'yellow' => 'text-amber-600', 'red' => 'text-red-600'][(new \App\Models\CourseGrade(['grade' => $certificate->grade]))->badgeTone()];
                                    @endphp
                                    <p class="text-base md:text-xs font-bold {{ $gradeText }}">
                                        {{ $certificate->grade ?? 'N/A' }}
                                    </p>
                                </div>
                            </div>
                        @endif

                        <div class="flex items-center justify-center gap-4 text-sm text-gray-600">
                            <span class="flex items-center gap-1">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                                {{ auth()->user()->name }}
                            </span>
                            <span class="flex items-center gap-1">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                                {{ $certificate->issued_at->translatedFormat('d F Y') }}
                            </span>
                        </div>
                    </div>

                    {{-- Syarat Kelulusan Terpenuhi --}}
                    @php
                        $courseGrade = \App\Models\CourseGrade::where('user_id', auth()->id())
                            ->where('course_id', $course->id)
                            ->first();
                        $totalLessons = $course->lessons->count();
                    @endphp
                    
                    <div class="bg-white rounded-xl p-6 mb-6 border border-gray-200">
                        <h3 class="text-lg font-bold text-gray-900 mb-4">Syarat Kelulusan Terpenuhi</h3>
                        <div class="space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="flex items-center gap-2 text-gray-700">
                                    <span class="text-emerald-500">✅</span> Semua Materi
                                </span>
                                <span class="font-semibold text-gray-900">{{ $totalLessons }}/{{ $totalLessons }}</span>
                            </div>
                            
                            @if($courseGrade && $courseGrade->post_test_score)
                                <div class="flex items-center justify-between">
                                    <span class="flex items-center gap-2 text-gray-700">
                                        <span class="text-emerald-500">✅</span> Post Test
                                    </span>
                                    <span class="font-semibold text-gray-900">{{ \App\Models\CourseGrade::formatScore($courseGrade->post_test_score) }}%</span>
                                </div>
                            @endif
                            
                            <div class="flex items-center justify-between">
                                <span class="flex items-center gap-2 text-gray-700">
                                    <span class="text-emerald-500">✅</span> Nilai Akhir
                                </span>
                                <span class="font-semibold text-emerald-600">{{ \App\Models\CourseGrade::formatScore($certificate->final_score) }}%</span>
                            </div>
                        </div>
                    </div>

                    {{-- Action Buttons --}}
                    <div class="flex flex-col sm:flex-row gap-4 justify-center">
                        <a href="{{ route('certificate.show', $certificate->uuid) }}"
                            class="inline-flex items-center justify-center gap-2 px-6 py-3 bg-gradient-to-r from-indigo-600 to-purple-600 text-white rounded-xl font-semibold hover:from-indigo-700 hover:to-purple-700 transition shadow-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            Lihat Sertifikat
                        </a>

                        <a href="{{ route('certificate.pdf', $certificate->uuid) }}" download data-download-certificate
                            class="inline-flex items-center justify-center gap-2 px-6 py-3 border-2 border-indigo-600 text-indigo-600 rounded-xl font-semibold hover:bg-indigo-50 transition">
                            Unduh Sertifikat (PDF)
                        </a>

                        <a href="{{ route('dashboard') }}"
                            class="inline-flex items-center justify-center gap-2 px-6 py-3 bg-gray-100 text-gray-700 rounded-xl font-semibold hover:bg-gray-200 transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                            </svg>
                            Ke Dashboard
                        </a>
                    </div>

                    {{-- Paket E (E13): jembatan ke program BNSP di web utama. Kode potongan tampil sejak sertifikat terbit (keputusan pemilik
                         18 Des 2026), tidak menunggu saklar; tanpa tautan BNSP pun kode tetap tampil. --}}
                    @if($certificationUrl || $alumniCode)
                        <div class="mt-8 text-left rounded-2xl border border-indigo-100 bg-indigo-50/50 p-6" data-bridge>
                            <h3 class="text-lg font-bold text-gray-900 mb-1">Langkah berikutnya: program sertifikasi BNSP</h3>
                            <p class="text-sm text-gray-600 mb-4">Kelas ini memberi sertifikat penyelesaian e-learning. Program sertifikasi BNSP dijual terpisah di web utama, lengkap dengan uji kompetensinya.</p>

                            @if($alumniCode)
                                <div class="mb-4 rounded-xl bg-white p-4 border border-indigo-100" data-alumni-code data-alumni-status="{{ $alumniCode['status'] }}">
                                    @if($alumniCode['status'] === 'valid')
                                        <p class="text-sm text-gray-700">Kode potongan alumni <strong>{{ $alumniCode['percent'] }}%</strong> untuk program Pelatihan &amp; Sertifikasi BNSP.</p>
                                        <p class="my-2 font-mono text-2xl font-extrabold tracking-wider text-indigo-700" data-alumni-code-value>{{ $alumniCode['code'] }}</p>
                                        <p class="text-xs text-gray-500">Berlaku s.d. {{ $alumniCode['valid_until'] }}. Sebutkan kode ini ke admin saat mendaftar.</p>
                                    @elseif($alumniCode['status'] === 'redeemed')
                                        <p class="text-sm text-gray-700">Kode potongan alumni Anda sudah dipakai.</p>
                                    @else
                                        <p class="text-sm text-gray-700">Kode potongan alumni Anda sudah kedaluwarsa pada {{ $alumniCode['valid_until'] }}.</p>
                                    @endif
                                </div>
                            @endif

                            @if($certificationUrl)
                                <div class="flex flex-col sm:flex-row gap-3">
                                    <a href="{{ $certificationUrl }}" target="_blank" rel="noopener" data-bnsp-link
                                        class="inline-flex items-center justify-center px-6 py-3 bg-indigo-600 text-white rounded-xl font-semibold hover:bg-indigo-700 transition">Lihat Program Sertifikasi BNSP</a>

                                    @if($notified)
                                        <p class="inline-flex items-center text-sm font-semibold text-emerald-700" data-notified role="status">Terima kasih, kami akan mengabari Anda tentang jadwal batch berikutnya.</p>
                                    @else
                                        <button type="button" wire:click="notifyMe" wire:loading.attr="disabled" data-notify-me
                                            class="inline-flex items-center justify-center px-6 py-3 border-2 border-indigo-600 text-indigo-600 rounded-xl font-semibold hover:bg-indigo-50 transition disabled:opacity-60">Kabari saya jadwal batch berikutnya</button>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endif
                @endif
            </div>
        </div>

        {{-- BNSP Certification Recommendation --}}
        @if($showBnspRecommendation && $bnspLink)
            <div class="mt-8">
                <div
                    class="bg-gradient-to-r from-amber-500 via-yellow-500 to-amber-400 rounded-2xl p-6 shadow-xl relative overflow-hidden">
                    {{-- Decorative elements --}}
                    <div class="absolute top-0 right-0 w-24 h-24 bg-white/10 rounded-full -translate-y-1/2 translate-x-1/2">
                    </div>
                    <div
                        class="absolute bottom-0 left-0 w-16 h-16 bg-white/10 rounded-full translate-y-1/2 -translate-x-1/2">
                    </div>

                    <div class="relative z-10 text-center">
                        <div class="inline-flex items-center justify-center w-16 h-16 bg-white rounded-full mb-4 shadow-lg">
                            <span class="text-3xl">🎯</span>
                        </div>

                        <h3 class="text-xl font-bold text-white mb-2">Tingkatkan Kompetensi Anda!</h3>
                        <p class="text-white/90 mb-4">Anda memenuhi syarat untuk mengikuti Sertifikasi Kompetensi BNSP</p>

                        <div class="flex flex-wrap justify-center gap-3 mb-5 text-sm">
                            <span class="inline-flex items-center gap-1.5 bg-white/20 text-white px-3 py-1.5 rounded-full">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M5 13l4 4L19 7" />
                                </svg>
                                Diakui Nasional
                            </span>
                            <span class="inline-flex items-center gap-1.5 bg-white/20 text-white px-3 py-1.5 rounded-full">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M5 13l4 4L19 7" />
                                </svg>
                                Meningkatkan Daya Saing
                            </span>
                            <span class="inline-flex items-center gap-1.5 bg-white/20 text-white px-3 py-1.5 rounded-full">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M5 13l4 4L19 7" />
                                </svg>
                                Berlaku di Seluruh Indonesia
                            </span>
                        </div>

                        <a href="{{ $bnspLink }}" target="_blank" rel="noopener noreferrer"
                            class="inline-flex items-center justify-center gap-2 px-8 py-3 bg-white text-amber-600 rounded-xl font-bold hover:bg-gray-100 transition shadow-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            Daftar Sertifikasi BNSP
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                            </svg>
                        </a>
                    </div>
                </div>
            </div>
        @endif

        {{-- Recommended Courses --}}
        @if(count($recommendedCourses) > 0)
            <div class="mt-8">
                <h3 class="text-xl font-bold text-black mb-4 text-center">Lanjutkan Perjalanan Belajarmu</h3>
                <div class="grid gap-4">
                    @foreach($recommendedCourses as $rec)
                        <a href="{{ route('courses.show', $rec['slug']) }}"
                            class="flex items-center gap-4 bg-white/10 backdrop-blur rounded-xl p-4 hover:bg-white/20 transition group">
                            @if($rec['thumbnail'])
                                <img src="{{ Storage::url($rec['thumbnail']) }}" alt="{{ $rec['title'] }}"
                                    class="w-16 h-16 object-cover rounded-lg flex-shrink-0">
                            @else
                                <div class="w-16 h-16 bg-gradient-to-br from-indigo-400 to-purple-400 rounded-lg flex-shrink-0">
                                </div>
                            @endif
                            <div class="flex-1 min-w-0">
                                <h4 class="font-semibold text-black truncate group-hover:text-yellow-300 transition">
                                    {{ $rec['title'] }}
                                </h4>
                                <p class="text-sm text-black/70">Mulai belajar sekarang →</p>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <style>
        @keyframes confetti-fall {
            0% {
                transform: translateY(-100vh) rotate(0deg);
                opacity: 1;
            }

            100% {
                transform: translateY(100vh) rotate(720deg);
                opacity: 0;
            }
        }

        .animate-confetti {
            animation: confetti-fall 5s linear infinite;
        }

        .animate-bounce-slow {
            animation: bounce 2s infinite;
        }

        @keyframes bounce {

            0%,
            100% {
                transform: translateY(-5%);
            }

            50% {
                transform: translateY(0);
            }
        }
    </style>
</div>