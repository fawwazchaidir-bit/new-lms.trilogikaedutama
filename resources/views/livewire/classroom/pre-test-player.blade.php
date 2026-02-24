<div>
    @if (session()->has('error'))
        <div class="mb-4 p-3 bg-red-100 text-red-700 rounded-lg text-sm">
            {{ session('error') }}
        </div>
    @endif

    <!-- Header -->
    <div class="mb-6">
        <h2 class="text-xl font-bold text-gray-900">{{ $preTest->title }}</h2>
        @if($preTest->description)
            <p class="text-sm text-gray-600 mt-1">{{ $preTest->description }}</p>
        @endif
        <div class="flex items-center gap-4 mt-2 text-sm text-gray-500">
            <span>{{ $questions->count() }} Soal</span>
            @if($preTest->duration_minutes)
                <span>Durasi: {{ $preTest->duration_minutes }} menit</span>
            @endif
            <span class="text-amber-600 font-medium">Diagnostik — tidak mempengaruhi nilai akhir</span>
        </div>
    </div>

    @if($submitted)
        <!-- Results -->
        <div class="bg-white border border-gray-200 rounded-xl p-6 text-center">
            <div class="mb-4">
                <div class="w-20 h-20 mx-auto bg-blue-100 rounded-full flex items-center justify-center mb-4">
                    <svg class="w-10 h-10 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01">
                        </path>
                    </svg>
                </div>
                <h3 class="text-2xl font-bold text-gray-900">Pre-Test Selesai</h3>
            </div>

            <div class="text-4xl font-bold text-gray-900 mb-2">{{ number_format($score, 1) }}%</div>
            <p class="text-gray-500 mb-2">Skor pemahaman awal Anda</p>
            <p class="text-sm text-amber-600">
                <svg class="w-4 h-4 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                Skor ini hanya sebagai referensi. Bandingkan nanti dengan hasil Post-Test Anda.
            </p>

            {{-- Button to navigate to first module --}}
            @php
                $course = $preTest->course;
                $firstModule = $course->modules()->orderBy('order')->first();
                $firstLesson = $firstModule ? $firstModule->lessons()->orderBy('order')->first() : null;
            @endphp
            @if($firstLesson)
                <a href="{{ route('classroom.show', [$course->slug, $firstLesson->slug]) }}"
                    class="inline-flex items-center gap-2 mt-5 px-6 py-3 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition shadow-sm">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z">
                        </path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    Mulai Belajar
                </a>
            @endif
        </div>

        <!-- Review Answers -->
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
                        @foreach($question->shuffledOptions as $option)
                            @php
                                $isSelected = $selectedOptionId == $option->id;
                                $isOptionCorrect = $option->is_correct;
                            @endphp
                            <div class="flex items-center gap-2 p-2 rounded-lg text-sm
                                            @if($isOptionCorrect) bg-green-50 text-green-800 border border-green-200
                                            @elseif($isSelected && !$isOptionCorrect) bg-red-50 text-red-800 border border-red-200
                                            @else text-gray-600
                                            @endif">
                                <span class="w-5 h-5 rounded-full border flex items-center justify-center text-xs
                                                @if($isOptionCorrect) bg-green-500 border-green-500 text-white
                                                @elseif($isSelected && !$isOptionCorrect) bg-red-500 border-red-500 text-white
                                                @else border-gray-300
                                                @endif">
                                    @if($isSelected)✓@endif
                                </span>
                                {{ $option->option_text }}
                                @if($isOptionCorrect)
                                    <span class="text-xs">(Jawaban Benar)</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

    @elseif($currentAttempt)
        <!-- Active Attempt -->
        @if($remainingSeconds !== null)
            <div class="sticky top-0 z-10 bg-yellow-50 border border-yellow-200 rounded-lg p-3 mb-4 flex items-center justify-between"
                wire:poll.30s="refreshRemainingTime" wire:poll.5s="saveAnswers">
                <span class="text-sm font-medium text-yellow-800">Waktu Tersisa:</span>
                <span class="text-lg font-bold text-yellow-800" x-data="{ 
                                seconds: {{ $remainingSeconds }},
                                formatTime(secs) {
                                    const mins = Math.floor(secs / 60);
                                    const remainingSecs = secs % 60;
                                    return mins + ':' + String(remainingSecs).padStart(2, '0');
                                }
                            }" x-init="
                                $watch('seconds', value => {
                                    if (value <= 0) {
                                        $wire.submitPreTest();
                                    }
                                });
                                setInterval(() => {
                                    if (seconds > 0) {
                                        seconds--;
                                    }
                                }, 1000);
                            " x-text="formatTime(seconds)">
                </span>
            </div>
        @endif

        <div class="space-y-4">
            @foreach($questions as $index => $question)
                <div class="bg-white border border-gray-200 rounded-lg p-4">
                    <div class="flex items-start gap-2 mb-3">
                        <span
                            class="w-6 h-6 rounded-full bg-blue-500 text-white flex items-center justify-center text-xs font-medium">
                            {{ $index + 1 }}
                        </span>
                        <div class="flex-1">
                            <p class="text-gray-900 font-medium">{{ $question->question_text }}</p>
                            <span class="text-xs text-gray-400">{{ $question->point }} poin</span>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2 ml-8">
                        @foreach($question->shuffledOptions as $option)
                            <button wire:click="selectOption({{ $question->id }}, {{ $option->id }})" class="flex items-center gap-2 p-3 rounded-lg text-sm text-left transition
                                                {{ ($answers[$question->id] ?? null) == $option->id
                            ? 'bg-blue-100 border-2 border-blue-500 text-blue-800'
                            : 'bg-gray-50 border border-gray-200 hover:border-blue-300 text-gray-700' }}">
                                <span class="w-5 h-5 rounded-full border-2 flex items-center justify-center text-xs
                                                {{ ($answers[$question->id] ?? null) == $option->id
                            ? 'bg-blue-500 border-blue-500 text-white'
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
                <button wire:click="submitPreTest" wire:confirm="Yakin ingin submit? Pre-Test hanya bisa dikerjakan 1 kali."
                    class="px-6 py-3 bg-blue-600 text-white rounded-lg font-medium hover:bg-blue-700 transition">
                    Submit Pre-Test
                </button>
            </div>
        </div>

    @else
        <!-- Start Screen -->
        <div class="bg-white border border-gray-200 rounded-xl p-8 text-center">
            <div class="w-20 h-20 mx-auto bg-blue-100 rounded-full flex items-center justify-center mb-4">
                <svg class="w-10 h-10 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01">
                    </path>
                </svg>
            </div>

            <h3 class="text-xl font-bold text-gray-900 mb-2">Siap Mengerjakan Pre-Test?</h3>
            <p class="text-gray-500 mb-1">{{ $questions->count() }} soal pilihan ganda</p>
            <p class="text-sm text-amber-600 mb-6">Pre-Test ini untuk mengukur pemahaman awal Anda sebelum memulai course.
            </p>

            <div class="bg-gray-50 rounded-lg p-4 text-sm text-gray-600 mb-6 text-left max-w-md mx-auto">
                <ul class="space-y-2">
                    @if($preTest->duration_minutes)
                        <li class="flex items-center gap-2">
                            <svg class="w-4 h-4 text-blue-500" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd"
                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z"
                                    clip-rule="evenodd"></path>
                            </svg>
                            Waktu: {{ $preTest->duration_minutes }} menit
                        </li>
                    @endif
                    <li class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-blue-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd"
                                d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                clip-rule="evenodd"></path>
                        </svg>
                        Hanya 1x percobaan
                    </li>
                    <li class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-amber-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd"
                                d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z"
                                clip-rule="evenodd"></path>
                        </svg>
                        Tidak mempengaruhi nilai akhir
                    </li>
                </ul>
            </div>

            @if($preTest->canUserRetry(auth()->id()))
                <button wire:click="startAttempt"
                    class="px-6 py-3 bg-blue-600 text-white rounded-lg font-medium hover:bg-blue-700 transition">
                    Mulai Pre-Test
                </button>
            @else
                <p class="text-gray-500">Anda sudah pernah mengerjakan Pre-Test ini.</p>
            @endif
        </div>
    @endif
</div>