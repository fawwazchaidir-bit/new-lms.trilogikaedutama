<div class="py-6">
    @if (session()->has('message'))
        <div class="mb-4 p-3 bg-green-100 text-green-700 rounded-lg text-sm">
            {{ session('message') }}
        </div>
    @endif
    @if (session()->has('error'))
        <div class="mb-4 p-3 bg-red-100 text-red-700 rounded-lg text-sm">
            {{ session('error') }}
        </div>
    @endif

    <a href="{{ route('admin.courses.curriculum', $lesson->module->course_id) }}" class="inline-flex items-center text-indigo-600 mb-4 hover:underline">
        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
        </svg>
        Back to Curriculum
    </a>

    <div class="flex items-center justify-between mb-4 max-lg:flex-wrap max-lg:gap-2">
        <h3 class="text-lg font-bold text-gray-900">Kelola Pertanyaan Quiz</h3>
        <div class="flex gap-2">
            <button wire:click="openBulkModal" class="px-4 py-2 bg-emerald-600 text-white rounded-lg text-sm font-medium hover:bg-emerald-700 transition flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                Import Massal
            </button>
            <button wire:click="openModal" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700 transition">
                + Tambah Pertanyaan
            </button>
        </div>
    </div>

    @if($questions->count() > 0)
        <div class="space-y-3">
            @foreach($questions as $index => $question)
                <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
                    <div class="flex items-start justify-between">
                        <div class="flex-1">
                            <p class="font-medium text-gray-900">{{ $index + 1 }}. {{ $question->question_text }}</p>
                            <div class="mt-2 grid grid-cols-2 gap-2 text-sm">
                                @foreach($question->options as $optIndex => $option)
                                    <div class="flex items-center gap-2 {{ $option->is_correct ? 'text-green-600 font-medium' : 'text-gray-600' }}">
                                        <span class="w-5 h-5 rounded-full border {{ $option->is_correct ? 'bg-green-500 border-green-500 text-white' : 'border-gray-300' }} flex items-center justify-center text-xs">
                                            {{ chr(65 + $optIndex) }}
                                        </span>
                                        {{ $option->option_text }}
                                        @if($option->is_correct)
                                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"></path></svg>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="flex gap-2 ml-4">
                            <button wire:click="editQuestion({{ $question->id }})" class="text-indigo-600 hover:text-indigo-800 text-sm">Edit</button>
                            <button wire:click="deleteQuestion({{ $question->id }})" wire:confirm="Hapus pertanyaan ini?" class="text-red-600 hover:text-red-800 text-sm">Hapus</button>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="text-center py-8 text-gray-500">
            <svg class="w-12 h-12 mx-auto mb-3 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            <p>Belum ada pertanyaan. Klik tombol di atas untuk menambah.</p>
        </div>
    @endif

    <!-- Modal -->
    @if($showModal)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50" wire:click.self="closeModal">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg mx-4 max-h-[90vh] overflow-y-auto modal-hp max-lg:rounded-none">
            <div class="p-6">
                <h3 class="text-lg font-bold text-gray-900 mb-4">
                    {{ $editingQuestionId ? 'Edit Pertanyaan' : 'Tambah Pertanyaan' }}
                </h3>
                
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Pertanyaan</label>
                        <textarea wire:model="questionText" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500" placeholder="Tulis pertanyaan..."></textarea>
                        @error('questionText') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Pilihan Jawaban (klik radio untuk jawaban benar)</label>
                        <div class="space-y-2">
                            @foreach($options as $index => $option)
                                <div class="flex items-center gap-3">
                                    <button type="button" wire:click="setCorrectOption({{ $index }})" 
                                        class="w-8 h-8 max-lg:flex-shrink-0 rounded-full border-2 flex items-center justify-center text-sm font-bold transition
                                        {{ $option['is_correct'] ? 'bg-green-500 border-green-500 text-white' : 'border-gray-300 text-gray-500 hover:border-indigo-400' }}">
                                        {{ chr(65 + $index) }}
                                    </button>
                                    <input type="text" wire:model="options.{{ $index }}.text" 
                                        class="flex-1 max-lg:min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500" 
                                        placeholder="Opsi {{ chr(65 + $index) }}">
                                </div>
                                @error("options.{$index}.text") <span class="text-red-500 text-xs ml-11">{{ $message }}</span> @enderror
                            @endforeach
                        </div>
                        <p class="text-xs text-gray-500 mt-2">Klik huruf A/B/C/D untuk menandai jawaban yang benar.</p>
                    </div>
                </div>

                <div class="flex justify-end gap-3 mt-6 pt-4 border-t modal-hp-foot">
                    <button wire:click="closeModal" class="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg text-sm font-medium hover:bg-gray-200 transition">
                        Batal
                    </button>
                    <button wire:click="saveQuestion" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700 transition">
                        Simpan Pertanyaan
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- Bulk Import Modal --}}
    @if($showBulkModal)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50" wire:click.self="closeBulkModal">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-4xl mx-4 modal-hp max-lg:rounded-none">
            <div class="p-5">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-bold text-gray-900">Import Pertanyaan Massal</h3>
                    <span class="text-xs bg-blue-100 text-blue-700 px-2 py-1 rounded-full">
                        💡 Tandai jawaban benar: <code class="font-mono">*</code> atau <code class="font-mono">[benar]</code>
                    </span>
                </div>
                
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    {{-- Left: Example --}}
                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-3 text-xs font-mono leading-relaxed">
                        <p class="text-gray-500 text-[10px] uppercase tracking-wider mb-2 font-sans font-medium">Contoh Format:</p>
                        <p class="text-gray-700">1. Apa ibu kota Indonesia?</p>
                        <p class="text-gray-500">A. Surabaya</p>
                        <p class="text-green-600 font-medium">B. Jakarta*</p>
                        <p class="text-gray-500">C. Bandung</p>
                        <p class="text-gray-500">D. Semarang</p>
                        <div class="border-t border-gray-200 my-2"></div>
                        <p class="text-gray-700">2. Presiden pertama RI?</p>
                        <p class="text-gray-500">A. Soeharto</p>
                        <p class="text-green-600 font-medium">B. Soekarno [benar]</p>
                        <p class="text-gray-500">C. Habibie</p>
                        <p class="text-gray-500">D. Megawati</p>
                    </div>
                    
                    {{-- Right: Textarea --}}
                    <div>
                        <textarea wire:model="bulkText" rows="10" 
                            class="w-full h-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 resize-none"
                            placeholder="Paste pertanyaan di sini...

1. Pertanyaan pertama?
A. Opsi A
B. Opsi B*
C. Opsi C
D. Opsi D"></textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-3 mt-4 pt-4 border-t modal-hp-foot">
                    <button wire:click="closeBulkModal" class="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg text-sm font-medium hover:bg-gray-200 transition">
                        Batal
                    </button>
                    <button wire:click="processBulkImport" class="px-4 py-2 bg-emerald-600 text-white rounded-lg text-sm font-medium hover:bg-emerald-700 transition flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        Import Pertanyaan
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>
