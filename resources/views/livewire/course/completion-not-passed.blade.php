{{-- Paket E (E12): materi sudah selesai tetapi nilai belum cukup untuk sertifikat. Hanya data peserta ini sendiri. --}}
<div class="min-h-screen flex items-center justify-center py-4" data-not-passed>
    <div class="relative z-10 max-w-2xl w-full">
        <div class="bg-white rounded-3xl shadow-2xl overflow-hidden">
            <div class="bg-gradient-to-r from-amber-400 to-amber-500 p-8 text-center">
                <h1 class="text-3xl font-bold text-white mb-2">Sedikit lagi!</h1>
                <p class="text-white/90 text-lg">Semua materi sudah selesai, tetapi nilai Anda belum cukup untuk sertifikat.</p>
            </div>

            <div class="p-8">
                <h2 class="text-2xl font-bold text-gray-900 mb-6 text-center">{{ $course->title }}</h2>

                <div class="bg-gray-50 rounded-xl p-6 mb-6 border border-gray-200">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-gray-700">Nilai akhir Anda</span>
                        <span class="text-xl font-bold text-amber-600" data-final-score>{{ \App\Models\CourseGrade::formatScore($summary['final_score']) }}</span>
                    </div>
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-gray-700">Nilai akhir minimum</span>
                        <span class="font-semibold text-gray-900">{{ $summary['minimum'] }}</span>
                    </div>
                    @if ($summary['post_test_passing'] !== null)
                        <div class="flex items-center justify-between">
                            <span class="text-gray-700">Nilai terbaik Post-Test (lulus {{ $summary['post_test_passing'] }})</span>
                            <span class="font-semibold text-gray-900" data-post-test-best>{{ $summary['post_test_best'] !== null ? \App\Models\CourseGrade::formatScore($summary['post_test_best']) : 'belum dikerjakan' }}</span>
                        </div>
                    @endif
                </div>

                @if ($summary['units'] !== [])
                    <div class="mb-6" data-weak-units>
                        <h3 class="text-lg font-bold text-gray-900 mb-2">Bagian yang perlu diulang</h3>
                        <p class="text-sm text-gray-500 mb-2">Skor per unit pada percobaan Post-Test terbaik Anda:</p>
                        <ul class="space-y-1.5">
                            @foreach ($summary['units'] as $unit)
                                <li class="flex items-center justify-between text-sm"><span class="text-gray-700">{{ $unit['title'] }}</span><span class="font-semibold text-red-600">{{ \App\Models\CourseGrade::formatScore($unit['percent']) }}%</span></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($summary['quizzes'] !== [])
                    <div class="mb-6" data-weak-quizzes>
                        <h3 class="text-lg font-bold text-gray-900 mb-2">Kuis yang belum lulus</h3>
                        <ul class="space-y-1.5">
                            @foreach ($summary['quizzes'] as $quiz)
                                <li class="flex items-center justify-between text-sm"><span class="text-gray-700">{{ $quiz['title'] }}</span><span class="font-semibold text-red-600">{{ $quiz['best'] !== null ? \App\Models\CourseGrade::formatScore($quiz['best']) : '-' }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="flex flex-col sm:flex-row gap-3 justify-center">
                    @if ($summary['can_retry'])
                        <a href="{{ $summary['retry_url'] }}" data-retry-post-test
                            class="inline-flex items-center justify-center px-6 py-3 bg-indigo-600 text-white font-semibold rounded-xl hover:bg-indigo-700 transition">Ulangi Post-Test</a>
                        @if ($summary['unlimited'])
                            <p class="text-sm text-gray-500 sm:self-center">Post-Test boleh diulang tanpa batas; nilai terbaik yang dipakai.</p>
                        @endif
                    @elseif ($summary['post_test_passing'] !== null && !$summary['post_test_passed'])
                        <p class="text-sm text-gray-600" data-no-retry>Kesempatan Post-Test sudah habis. Silakan hubungi instruktur atau admin untuk langkah selanjutnya.</p>
                    @endif
                    <a href="{{ $summary['learn_url'] }}" data-review-learning
                        class="inline-flex items-center justify-center px-6 py-3 border-2 border-indigo-600 text-indigo-600 font-semibold rounded-xl hover:bg-indigo-50 transition">Ulangi Pembelajaran</a>
                </div>
            </div>
        </div>
    </div>
</div>
