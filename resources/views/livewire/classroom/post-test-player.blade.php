<div>
    @php
        // Sebelum mulai, $questions berisi seluruh bank (pratinjau): tampilkan jumlah soal PER PERCOBAAN.
        $soalCount = ($currentAttempt || $submitted) ? $questions->count() : $postTest->questionsPerAttempt();
    @endphp
    @if (session()->has('error'))
        <div class="mb-4 p-3 bg-red-100 text-red-700 rounded-lg text-sm">
            {{ session('error') }}
        </div>
    @endif

    <!-- Header -->
    <div class="mb-6">
        <h2 class="text-xl font-bold text-gray-900">{{ $postTest->title }}</h2>
        @if($postTest->description)
            <p class="text-sm text-gray-600 mt-1">{{ $postTest->description }}</p>
        @endif
        <div class="flex items-center gap-4 mt-2 text-sm text-gray-500">
            <span>{{ $soalCount }} Soal</span>
            <span>Passing: {{ $postTest->passing_score }}%</span>
            @if($postTest->duration_minutes)
                <span>Durasi: {{ $postTest->duration_minutes }} menit</span>
            @endif
        </div>
    </div>

    @if($submitted)
        <!-- Results -->
        <div class="bg-white border border-gray-200 rounded-xl p-6 text-center">
            <div class="mb-4">
                @if($passed)
                    <div class="w-20 h-20 mx-auto bg-green-100 rounded-full flex items-center justify-center mb-4">
                        <svg class="w-10 h-10 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                        </svg>
                    </div>
                    <h3 class="text-2xl font-bold text-green-600">Selamat, Anda Lulus!</h3>
                @else
                    <div class="w-20 h-20 mx-auto bg-red-100 rounded-full flex items-center justify-center mb-4">
                        <svg class="w-10 h-10 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                            </path>
                        </svg>
                    </div>
                    <h3 class="text-2xl font-bold text-red-600">Belum Lulus</h3>
                @endif
            </div>

            <div class="text-4xl font-bold text-gray-900 mb-2">{{ number_format($score, 1) }}%</div>
            <p class="text-gray-500 mb-6">Nilai minimum: {{ $postTest->passing_score }}%</p>

            @if(count($moduleScores) > 0)
                <div class="max-w-md mx-auto mb-6 text-left">
                    <p class="text-sm font-semibold text-gray-700 mb-1">Hasil per Unit Kompetensi</p>
                    <p class="text-xs text-gray-500 mb-2">Informasi untuk belajar; bukan syarat kelulusan terpisah.</p>
                    <div class="space-y-2">
                        @foreach($moduleScores as $row)
                            <div>
                                <div class="flex justify-between text-xs text-gray-600 mb-1">
                                    <span>{{ $row['title'] }}</span>
                                    <span>{{ $row['earned'] }}/{{ $row['total'] }} poin ({{ number_format($row['percent'], 0) }}%)</span>
                                </div>
                                <div class="w-full bg-gray-200 rounded-full h-2">
                                    <div class="h-2 rounded-full bg-indigo-500" style="width: {{ $row['percent'] }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if(!$passed && $postTest->allow_retry)
                @if($postTest->canUserRetry(auth()->id()))
                    <button wire:click="retryPostTest"
                        class="px-6 py-3 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition">
                        Coba Lagi
                    </button>
                    <p class="text-sm text-gray-500 mt-3">
                        @if($postTest->hasUnlimitedAttempts())
                            Anda boleh mengulang Post-Test sampai lulus (percobaan ke-{{ $postTest->completedAttemptsCount(auth()->id()) + 1 }} berikutnya).
                        @else
                            Sisa kesempatan: {{ $postTest->remainingAttempts(auth()->id()) }} dari {{ $postTest->maxAttempts() }} percobaan.
                        @endif
                        @if($postTest->usesModuleBank() || $postTest->effectiveBankCount())
                            Soal pada percobaan berikutnya diambil ulang dari bank soal.
                        @endif
                    </p>
                @else
                    <p class="text-red-500 font-medium">Kesempatan mengerjakan Post-Test telah habis ({{ $postTest->maxAttempts() }}x percobaan).</p>
                    <p class="text-sm text-gray-500 mt-1">Silakan hubungi instruktur atau admin untuk langkah selanjutnya.</p>
                @endif
            @endif
        </div>

        {{-- Pre-Test vs Post-Test Comparison --}}
        @if($preTestScore !== null)
            @php
                $gain = $score - $preTestScore;
                $normalizedGain = $preTestScore < 100 ? round(($score - $preTestScore) / (100 - $preTestScore) * 100, 1) : 0;
            @endphp
            <div class="bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-200 rounded-xl p-6 mt-4">
                <h4 class="text-sm font-semibold text-blue-800 mb-4 flex items-center gap-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z">
                        </path>
                    </svg>
                    Perbandingan Hasil Belajar
                </h4>
                <div class="grid grid-cols-3 gap-4 text-center">
                    <!-- Pre-Test -->
                    <div class="bg-white rounded-lg p-4 shadow-sm">
                        <p class="text-xs text-gray-500 mb-1">Pre-Test</p>
                        <p class="text-2xl font-bold text-blue-600">{{ number_format($preTestScore, 1) }}%</p>
                        <p class="text-xs text-gray-400">Pemahaman Awal</p>
                    </div>
                    <!-- Post-Test -->
                    <div class="bg-white rounded-lg p-4 shadow-sm">
                        <p class="text-xs text-gray-500 mb-1">Post-Test</p>
                        <p class="text-2xl font-bold text-indigo-600">{{ number_format($score, 1) }}%</p>
                        <p class="text-xs text-gray-400">Hasil Akhir</p>
                    </div>
                    <!-- Learning Gain -->
                    <div class="bg-white rounded-lg p-4 shadow-sm">
                        <p class="text-xs text-gray-500 mb-1">Peningkatan</p>
                        <p
                            class="text-2xl font-bold {{ $gain > 0 ? 'text-green-600' : ($gain < 0 ? 'text-red-600' : 'text-gray-600') }}">
                            {{ $gain > 0 ? '+' : '' }}{{ number_format($gain, 1) }}
                        </p>
                        <p class="text-xs text-gray-400">poin</p>
                    </div>
                </div>
                <!-- Progress Bar -->
                <div class="mt-4">
                    <div class="flex items-center justify-between text-xs text-gray-500 mb-1">
                        <span>Pre-Test: {{ number_format($preTestScore, 1) }}%</span>
                        <span>Post-Test: {{ number_format($score, 1) }}%</span>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-3 relative overflow-hidden">
                        <div class="absolute left-0 top-0 h-full bg-blue-300 rounded-full transition-all"
                            style="width: {{ $preTestScore }}%"></div>
                        <div class="absolute left-0 top-0 h-full bg-indigo-500 rounded-full transition-all"
                            style="width: {{ $score }}%"></div>
                    </div>
                </div>
                <p class="text-xs text-center mt-3 {{ $gain > 0 ? 'text-green-700' : 'text-gray-600' }}">
                    @if($gain > 20)
                        🎉 Peningkatan yang luar biasa! Anda telah banyak belajar.
                    @elseif($gain > 0)
                        📈 Bagus! Pemahaman Anda meningkat setelah mengikuti course ini.
                    @elseif($gain == 0)
                        ➡️ Skor Anda tetap sama. Coba review materi yang belum dikuasai.
                    @else
                        💡 Skor Anda menurun. Mungkin perlu mengulang beberapa materi.
                    @endif
                </p>
            </div>
        @endif

        <!-- Review Answers: kunci jawaban baru dibuka setelah lulus (kebijakan ujian BNSP) -->
        @if(!$passed)
            <div class="mt-6 bg-gray-50 border border-gray-200 rounded-lg p-4 text-sm text-gray-600">
                🔒 Rincian jawaban benar/salah per soal dibuka setelah Anda lulus. Gunakan hasil per Unit Kompetensi di atas sebagai
                petunjuk materi yang perlu dipelajari ulang.
            </div>
        @else
        <div class="mt-6 space-y-4">
            <h3 class="text-lg font-semibold text-gray-900">Review Jawaban</h3>
            @foreach($questions as $index => $question)
                @php
                    $selectedOptionId = $answers[$question->id] ?? null;
                    $correctOption = $question->options->firstWhere('is_correct', true);
                    $isCorrect = $selectedOptionId && $correctOption && $selectedOptionId == $correctOption->id;
                @endphp
                <div class="bg-white border {{ $isCorrect ? 'border-green-200' : 'border-red-200' }} rounded-lg p-4">
                    <div class="flex items-start gap-2 mb-3">
                        <span
                            class="w-6 h-6 rounded-full {{ $isCorrect ? 'bg-green-500' : 'bg-red-500' }} text-white flex items-center justify-center text-xs font-medium">
                            {{ $index + 1 }}
                        </span>
                        <p class="text-gray-900 font-medium flex-1">{{ $question->question_text }}</p>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2 ml-8">
                        @foreach($this->getShuffledOptions($question) as $option)
                            @php
                                $isSelected = $selectedOptionId == $option->id;
                                $isOptionCorrect = $option->is_correct;
                            @endphp
                            <div class="flex items-center gap-2 p-2 rounded-lg text-sm
                                            @if($isSelected && $isOptionCorrect) bg-green-50 text-green-800 border border-green-200
                                            @elseif($isSelected && !$isOptionCorrect) bg-red-50 text-red-800 border border-red-200
                                            @else text-gray-600
                                            @endif">
                                <span class="w-5 h-5 rounded-full border flex items-center justify-center text-xs
                                                @if($isSelected && $isOptionCorrect) bg-green-500 border-green-500 text-white
                                                @elseif($isSelected && !$isOptionCorrect) bg-red-500 border-red-500 text-white
                                                @else border-gray-300
                                                @endif">
                                    @if($isSelected)✓@endif
                                </span>
                                {{ $option->option_text }}
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
        @endif

    @elseif($currentAttempt)
        <!-- Active Attempt -->
        @if($remainingSeconds !== null)
            <div class="sticky top-0 z-10 bg-yellow-50 border border-yellow-200 rounded-lg p-3 mb-4 flex items-center justify-between"
                wire:poll.30s="refreshRemainingTime" wire:poll.5s="saveAnswers">
                <span class="text-sm font-medium text-yellow-800">Waktu Tersisa:</span>
                <span class="text-lg font-bold text-yellow-800" x-data="{ 
                                seconds: {{ (int) $remainingSeconds }},
                                deadline: Date.now() + {{ (int) $remainingSeconds }} * 1000,
                                formatTime(secs) {
                                    const mins = Math.floor(secs / 60);
                                    const remainingSecs = secs % 60;
                                    return mins + ':' + String(remainingSecs).padStart(2, '0');
                                }
                            }" x-init="
                                $watch('seconds', value => {
                                    if (value <= 0) {
                                        $wire.submitPostTest();
                                    }
                                });
                                // Hitung dari deadline absolut: tab/HP yang tidur tidak membuat timer melenceng
                                const tick = () => { seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000)); };
                                setInterval(tick, 1000);
                                document.addEventListener('visibilitychange', () => { if (!document.hidden) tick(); });
                            " x-text="formatTime(seconds)">
                </span>
            </div>
        @endif

        <div class="space-y-4">
            @foreach($questions as $index => $question)
                <div class="bg-white border border-gray-200 rounded-lg p-4">
                    <div class="flex items-start gap-2 mb-3">
                        <span
                            class="w-6 h-6 rounded-full bg-indigo-500 text-white flex items-center justify-center text-xs font-medium">
                            {{ $index + 1 }}
                        </span>
                        <div class="flex-1">
                            <p class="text-gray-900 font-medium">{{ $question->question_text }}</p>
                            <span class="text-xs text-gray-400">{{ $question->point }} poin</span>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2 ml-8">
                        @foreach($this->getShuffledOptions($question) as $option)
                            <button wire:click="selectOption({{ $question->id }}, {{ $option->id }})"
                                class="flex items-center gap-2 p-3 rounded-lg text-sm text-left transition
                                                {{ ($answers[$question->id] ?? null) == $option->id
                            ? 'bg-indigo-100 border-2 border-indigo-500 text-indigo-800'
                            : 'bg-gray-50 border border-gray-200 hover:border-indigo-300 text-gray-700' }}">
                                <span class="w-5 h-5 rounded-full border-2 flex items-center justify-center text-xs
                                                {{ ($answers[$question->id] ?? null) == $option->id
                            ? 'bg-indigo-500 border-indigo-500 text-white'
                            : 'border-gray-300' }}">
                                    @if(($answers[$question->id] ?? null) == $option->id)✓@endif
                                </span>
                                {{ $option->option_text }}
                            </button>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        <!-- Submit Button -->
        <div class="sticky bottom-0 bg-white border-t border-gray-200 p-4 mt-6 -mx-4 -mb-4">
            <div class="flex items-center justify-between">
                <div class="text-sm text-gray-500">
                    @php
                        $answered = collect($answers)->filter(fn($v) => !is_null($v))->count();
                    @endphp
                    {{ $answered }}/{{ $questions->count() }} soal dijawab
                </div>
                <button wire:click="submitPostTest"
                    wire:confirm="Yakin ingin submit? Jawaban tidak dapat diubah setelah submit."
                    class="px-6 py-3 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition">
                    Submit Post-Test
                </button>
            </div>
        </div>

    @else
        <!-- Start Screen -->
        <div class="bg-white border border-gray-200 rounded-xl p-8 text-center">
            <div class="w-20 h-20 mx-auto bg-indigo-100 rounded-full flex items-center justify-center mb-4">
                <svg class="w-10 h-10 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
            </div>

            <h3 class="text-xl font-bold text-gray-900 mb-2">Siap Mengerjakan Post-Test?</h3>
            <p class="text-gray-500 mb-6">{{ $soalCount }} soal pilihan ganda</p>

            <div class="bg-gray-50 rounded-lg p-4 text-sm text-gray-600 mb-6 text-left max-w-md mx-auto">
                <ul class="space-y-2">
                    <li class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-indigo-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd"
                                d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                clip-rule="evenodd"></path>
                        </svg>
                        Nilai minimum kelulusan: {{ $postTest->passing_score }}%
                    </li>
                    @if($postTest->duration_minutes)
                        <li class="flex items-center gap-2">
                            <svg class="w-4 h-4 text-indigo-500" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd"
                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z"
                                    clip-rule="evenodd"></path>
                            </svg>
                            Waktu: {{ $postTest->duration_minutes }} menit
                        </li>
                    @endif
                    <li class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-indigo-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd"
                                d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                clip-rule="evenodd"></path>
                        </svg>
                        @if($postTest->allow_retry && $postTest->hasUnlimitedAttempts())
                            Percobaan tanpa batas (percobaan ke-{{ $postTest->completedAttemptsCount(auth()->id()) + 1 }}); nilai terbaik yang dipakai, soal diacak dari bank soal pada tiap percobaan
                        @elseif($postTest->allow_retry)
                            Maksimal {{ $postTest->maxAttempts() }}x percobaan (sisa {{ $postTest->remainingAttempts(auth()->id()) }}x); soal diacak dari bank soal pada tiap percobaan
                        @else
                            Hanya 1x percobaan
                        @endif
                    </li>
                </ul>
            </div>

            @if($postTest->canUserRetry(auth()->id()))
                <button wire:click="startAttempt"
                    class="px-6 py-3 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition">
                    Mulai Post-Test
                </button>
            @else
                <p class="text-red-500">Anda sudah tidak dapat mengerjakan Post-Test ini.</p>
            @endif
        </div>
    @endif
</div>