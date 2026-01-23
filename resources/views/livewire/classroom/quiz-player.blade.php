<div
    class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 p-8 lg:p-12 w-full max-w-4xl mx-auto">

    @if (session()->has('error'))
        <div class="mb-6 p-4 bg-red-100 text-red-700 rounded-lg">
            {{ session('error') }}
        </div>
    @endif

    <!-- Quiz Header -->
    <div class="mb-8 text-center">
        <h2 class="text-xl font-bold text-gray-900 dark:text-white mb-2">{{ $lesson->title }}</h2>
        <p class="text-gray-600 dark:text-gray-400">
            {{ $questions->count() }} pertanyaan • Nilai minimum: {{ $lesson->passing_score }}%
        </p>
    </div>

    @if($submitted)
        <!-- Results -->
        <div class="text-center py-8">
            <div class="w-32 h-32 mx-auto mb-6 rounded-full flex items-center justify-center text-xl font-bold
                                    {{ $passed ? 'bg-green-100 text-green-600' : 'bg-red-100 text-red-600' }}">
                {{ $score }}%
            </div>

            @if($passed)
                <div class="mb-6">
                    <svg class="w-16 h-16 mx-auto text-green-500 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <h3 class="text-base font-bold text-green-600 mb-2">Selamat! Anda Lulus!</h3>
                    <p class="text-gray-600 dark:text-gray-400">Quiz ini telah ditandai sebagai selesai.</p>
                </div>
            @else
                <div class="mb-6">
                    <svg class="w-16 h-16 mx-auto text-red-500 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <h3 class="text-base font-bold text-red-600 mb-2">Belum Lulus</h3>
                    <p class="text-gray-600 dark:text-gray-400">Skor Anda belum mencapai {{ $lesson->passing_score }}%. Silakan
                        coba lagi.</p>
                </div>
                <button wire:click="retryQuiz"
                    class="px-6 py-3 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition">
                    Coba Lagi
                </button>
            @endif

            <!-- Answer Review -->
            <div class="mt-8 text-left">
                <h4 class="font-bold text-gray-900 dark:text-white mb-4">Review Jawaban:</h4>
                <div class="space-y-4">
                    @foreach($questions as $index => $question)
                        @php
                            $selectedId = $answers[$question->id] ?? null;
                            $correctOption = $question->options->where('is_correct', true)->first();
                            $isCorrect = $selectedId == $correctOption?->id;
                        @endphp
                        <div
                            class="p-4 rounded-lg {{ $isCorrect ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200' }}">
                            <p class="font-medium text-gray-900 mb-2">{{ $index + 1 }}. {{ $question->question_text }}</p>
                            <div class="text-sm">
                                <span class="{{ $isCorrect ? 'text-green-600' : 'text-red-600' }}">
                                    Jawaban Anda:
                                    {{ $question->options->where('id', $selectedId)->first()?->option_text ?? '-' }}
                                </span>
                                @if(!$isCorrect)
                                    <!-- <span class="text-green-600 ml-4">
                                                    Jawaban Benar: {{ $correctOption?->option_text }}
                                                </span> -->
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @else
        <!-- Paginated Quiz with Alpine.js -->
        <div x-data="{ 
                                currentQuestion: 0,
                                totalQuestions: {{ $questions->count() }},
                                answers: {},
                                questionIds: @js($questions->pluck('id')->toArray()),
                                storageKey: 'quiz_answers_{{ $lesson->id }}',

                                init() {
                                    // Load saved answers from localStorage
                                    const saved = localStorage.getItem(this.storageKey);
                                    if (saved) {
                                        try {
                                            this.answers = JSON.parse(saved);
                                            // Sync saved answers to Livewire
                                            Object.keys(this.answers).forEach(qId => {
                                                if (this.answers[qId]) {
                                                    $wire.set('answers.' + qId, this.answers[qId], false);
                                                }
                                            });
                                        } catch (e) {
                                            this.answers = @js($answers);
                                        }
                                    } else {
                                        this.answers = @js($answers);
                                    }
                                },

                                selectAnswer(questionId, optionId) {
                                    this.answers[questionId] = optionId;
                                    localStorage.setItem(this.storageKey, JSON.stringify(this.answers));
                                    $wire.set('answers.' + questionId, optionId, false);
                                },

                                goToQuestion(index) {
                                    this.currentQuestion = index;
                                },

                                nextQuestion() {
                                    if (this.currentQuestion < this.totalQuestions - 1) {
                                        this.currentQuestion++;
                                    }
                                },

                                prevQuestion() {
                                    if (this.currentQuestion > 0) {
                                        this.currentQuestion--;
                                    }
                                },

                                isAnswered(qId) {
                                    return this.answers[qId] != null;
                                },

                                get answeredCount() {
                                    return Object.values(this.answers).filter(v => v != null).length;
                                },

                                clearSaved() {
                                    localStorage.removeItem(this.storageKey);
                                }
                            }" @quiz-submitted.window="clearSaved()">

            <!-- Progress & Navigation Header -->
            <div class="mb-8 bg-gray-50 dark:bg-gray-700/50 rounded-xl p-4 border border-gray-100 dark:border-gray-700">
                <div class="flex items-center justify-between text-sm font-medium text-gray-500 dark:text-gray-400 mb-3">
                    <span class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-indigo-600"></span>
                        Soal <span class="text-gray-900 dark:text-white font-bold text-base"
                            x-text="currentQuestion + 1"></span> <span class="text-xs opacity-75">/
                            {{ $questions->count() }}</span>
                    </span>
                    <span
                        class="bg-white dark:bg-gray-800 px-3 py-1 rounded-full shadow-sm border border-gray-200 dark:border-gray-600 text-xs">
                        <span x-text="answeredCount"></span> selesai
                    </span>
                </div>

                <div class="relative">
                    <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-1.5 mb-6">
                        <div class="bg-indigo-600 h-1.5 rounded-full transition-all duration-300 shadow-[0_0_10px_rgba(79,70,229,0.3)]"
                            :style="'width: ' + ((currentQuestion + 1) / totalQuestions * 100) + '%'"></div>
                    </div>

                    <!-- Scrollable Question Numbers -->
                    <div class="relative -mx-4 px-4" x-data="{ scrollToActive() { 
                                                this.$nextTick(() => { 
                                                    const activeEl = this.$refs.scrollContainer.querySelector('.active-nav-item');
                                                    if (activeEl) {
                                                        activeEl.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
                                                    }
                                                });
                                            }}"
                        x-init="$watch('currentQuestion', () => scrollToActive()); scrollToActive()">

                        <!-- Gradient Masks -->
                        <div
                            class="absolute left-0 top-0 bottom-0 w-8 bg-gradient-to-r from-gray-50 dark:from-gray-800 to-transparent z-10 pointer-events-none">
                        </div>
                        <div
                            class="absolute right-0 top-0 bottom-0 w-8 bg-gradient-to-l from-gray-50 dark:from-gray-800 to-transparent z-10 pointer-events-none">
                        </div>

                        <div x-ref="scrollContainer"
                            class="flex overflow-x-auto gap-2 pb-2 px-4 no-scrollbar scroll-smooth snap-x">
                            @foreach($questions as $index => $question)
                                <button @click="goToQuestion({{ $index }})" :class="{
                                                                                'bg-indigo-600 text-white shadow-lg shadow-indigo-500/30 scale-110 active-nav-item': currentQuestion === {{ $index }},
                                                                                'bg-emerald-500 text-white shadow-emerald-500/20': currentQuestion !== {{ $index }} && isAnswered({{ $question->id }}),
                                                                                'bg-white dark:bg-gray-800 text-gray-500 border border-gray-200 dark:border-gray-600 hover:border-indigo-300': currentQuestion !== {{ $index }} && !isAnswered({{ $question->id }})
                                                                            }"
                                    class="flex-shrink-0 w-10 h-10 rounded-xl font-bold text-sm transition-all duration-200 flex items-center justify-center snap-center hover:-translate-y-0.5">
                                    {{ $index + 1 }}

                                    <!-- Status Dot -->
                                    <template x-if="currentQuestion === {{ $index }}">
                                        <div class="absolute -bottom-1 w-1 h-1 bg-indigo-600 rounded-full"></div>
                                    </template>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <!-- Question Cards -->
            @foreach($questions as $index => $question)
                <div x-show="currentQuestion === {{ $index }}" x-transition:enter="transition ease-out duration-200"
                    x-transition:enter-start="opacity-0 transform translate-x-4"
                    x-transition:enter-end="opacity-100 transform translate-x-0" class="min-h-[280px]">
                    <div class="text-center mb-6">
                        <span
                            class="inline-block px-3 py-1 bg-indigo-100 text-indigo-700 rounded-full text-sm font-medium mb-4">
                            Pertanyaan {{ $index + 1 }}
                        </span>
                        <p class="text-xl font-semibold text-gray-900 dark:text-white">
                            {{ $question->question_text }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 max-w-2xl mx-auto">
                        @foreach($question->shuffledOptions as $optIndex => $option)
                            <button type="button" @click="selectAnswer({{ $question->id }}, {{ $option->id }})"
                                :class="answers[{{ $question->id }}] == {{ $option->id }} 
                                                                                                ? 'border-indigo-600 bg-indigo-50 dark:bg-indigo-900/20 ring-2 ring-indigo-600' 
                                                                                                : 'border-gray-200 dark:border-gray-600 hover:border-indigo-300 hover:bg-gray-50'"
                                class="flex items-center gap-3 p-4 rounded-xl border-2 text-left transition-all duration-150">
                                <span
                                    :class="answers[{{ $question->id }}] == {{ $option->id }} 
                                                                                                    ? 'bg-indigo-600 text-white scale-110' 
                                                                                                    : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300'"
                                    class="w-10 h-10 rounded-full flex items-center justify-center text-sm font-bold transition-all duration-150 flex-shrink-0">
                                    {{ chr(65 + $optIndex) }}
                                </span>
                                <span class="text-gray-700 dark:text-gray-200">{{ $option->option_text }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endforeach

            <!-- Navigation Buttons -->
            <div class="flex items-center justify-between mt-8 pt-6 border-t border-gray-200 dark:border-gray-700">
                <button @click="prevQuestion()" :disabled="currentQuestion === 0"
                    :class="currentQuestion === 0 ? 'opacity-40 cursor-not-allowed' : 'hover:bg-gray-100'"
                    class="flex items-center gap-2 px-5 py-3 rounded-xl text-gray-700 dark:text-gray-300 font-medium transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                    Sebelumnya
                </button>

                <template x-if="currentQuestion < totalQuestions - 1">
                    <button @click="nextQuestion()"
                        class="flex items-center gap-2 px-5 py-3 bg-indigo-600 text-white rounded-xl font-medium hover:bg-indigo-700 transition shadow-lg shadow-indigo-500/20">
                        Selanjutnya
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </button>
                </template>

                <template x-if="currentQuestion === totalQuestions - 1">
                    <button wire:click="submitQuiz" wire:loading.attr="disabled" :disabled="answeredCount < totalQuestions"
                        :class="answeredCount < totalQuestions ? 'opacity-50 cursor-not-allowed' : 'hover:bg-emerald-700'"
                        class="flex items-center gap-2 px-6 py-3 bg-emerald-600 text-white rounded-xl font-bold transition shadow-lg shadow-emerald-500/20">
                        <span wire:loading.remove>
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7">
                                </path>
                            </svg>
                        </span>
                        <span wire:loading.remove>Submit Quiz</span>
                        <span wire:loading>Memproses...</span>
                    </button>
                </template>
            </div>

            <!-- Answered Status Hint -->
            <p x-show="answeredCount < totalQuestions" class="text-center text-sm text-amber-600 mt-4">
                ⚠️ <span x-text="totalQuestions - answeredCount"></span> soal belum dijawab
            </p>
        </div>
    @endif
</div>