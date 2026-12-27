<div class="py-6">
    @if (session()->has('success'))
        <div class="mb-4 p-3 bg-green-100 text-green-700 rounded-lg text-sm">
            {{ session('success') }}
        </div>
    @endif
    @if (session()->has('error'))
        <div class="mb-4 p-3 bg-red-100 text-red-700 rounded-lg text-sm">
            {{ session('error') }}
        </div>
    @endif

    <a href="{{ route('admin.courses.curriculum', $course->id) }}" class="inline-flex items-center text-indigo-600 mb-4 hover:underline max-lg:min-h-11">
        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
        </svg>
        Kembali ke Curriculum
    </a>

    <div class="mb-6">
        <h2 class="text-base font-bold text-gray-900">Pre-Test: {{ $course->title }}</h2>
        <p class="text-sm text-gray-500">Kelola Pre-Test dan soal-soal diagnostik untuk course ini</p>
        <br>
        <p class="text-xs text-amber-600 mt-1">
            <svg class="w-4 h-4 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            Pre-Test bersifat diagnostik — hanya untuk mengukur pemahaman awal, tidak mempengaruhi nilai akhir.
        </p>
    </div>

    <!-- Pre-Test Settings Card -->
    <div class="bg-white border border-gray-200 rounded-xl p-6 mb-6">
        <h3 class="text-lg font-semibold text-gray-900 mb-4">Pengaturan Pre-Test</h3>
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Judul Pre-Test</label>
                <input type="text" wire:model="title" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                @error('title') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Durasi (menit) - Kosongkan jika tidak ada batas</label>
                <input type="number" wire:model="duration_minutes" min="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500" placeholder="Contoh: 60">
            </div>
            
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi (opsional)</label>
                <textarea wire:model="description" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500" placeholder="Instruksi atau catatan untuk peserta..."></textarea>
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Passing Score (%)</label>
                <input type="number" wire:model="passing_score" min="0" max="100" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                <p class="text-xs text-gray-400 mt-1">Hanya untuk referensi, tidak mempengaruhi nilai akhir</p>
            </div>
            
            <div class="space-y-3">
                <label class="flex items-center gap-3 max-lg:min-h-11">
                    <input type="checkbox" wire:model="shuffle_questions" class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500 max-lg:w-6 max-lg:h-6">
                    <span class="text-sm text-gray-700">Acak Urutan Soal</span>
                </label>
                <label class="flex items-center gap-3 max-lg:min-h-11">
                    <input type="checkbox" wire:model="shuffle_options" class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500 max-lg:w-6 max-lg:h-6">
                    <span class="text-sm text-gray-700">Acak Pilihan Jawaban</span>
                </label>
                <label class="flex items-center gap-3 max-lg:min-h-11">
                    <input type="checkbox" wire:model="is_active" class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500 max-lg:w-6 max-lg:h-6">
                    <span class="text-sm text-gray-700">Aktif</span>
                </label>
            </div>

            {{-- L-11: Bank Soal Pre-Test. Peserta hanya menerima sejumlah soal acak dari bank, tidak melihat seluruh bank. --}}
            <div class="md:col-span-2 bg-amber-50 border border-amber-200 rounded-lg p-4" data-bank-soal>
                <label for="random_questions_count" class="block text-sm font-medium text-amber-800 mb-1">Jumlah soal per peserta</label>
                <input id="random_questions_count" type="number" wire:model="random_questions_count" min="1"
                    class="w-full md:w-48 border border-amber-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500 bg-white"
                    placeholder="Kosongkan = semua soal">
                @error('random_questions_count') <span class="text-red-500 text-xs block mt-1" data-bank-error>{{ $message }}</span> @enderror
                <p class="text-xs text-amber-700 mt-1">
                    Kosongkan untuk menampilkan semua soal. Isi lebih kecil dari jumlah soal di bank agar tiap peserta mendapat soal acak dari bank.
                    Total soal di bank saat ini: <strong>{{ $poolSize }}</strong>.
                </p>

                @if($preTest)
                    @if($poolSize === 0)
                        <p class="text-xs text-amber-700 mt-2 font-medium" data-bank-status>
                            Bank masih kosong. Jumlah soal per peserta berlaku setelah soal ditambahkan.
                        </p>
                    @elseif($effectiveBankCount)
                        <p class="text-xs text-emerald-700 mt-2 font-medium" data-bank-status>
                            Bank Soal aktif: tiap peserta mendapat {{ $effectiveBankCount }} dari {{ $poolSize }} soal.
                        </p>
                    @else
                        <p class="text-xs text-emerald-700 mt-2 font-medium" data-bank-status>
                            Semua {{ $poolSize }} soal ditampilkan.
                        </p>
                    @endif

                    {{-- Nilai TERSIMPAN (bukan isi kolom) tidak lebih kecil dari bank, mis. karena soal dihapus sesudahnya. Bank kosong tidak diperingatkan. --}}
                    @if($poolSize > 0 && $preTest->random_questions_count && (int) $preTest->random_questions_count >= $poolSize)
                        <p class="text-xs text-red-700 mt-2 font-medium" data-bank-warning>
                            Jumlah soal per peserta ({{ $preTest->random_questions_count }}) tidak lebih kecil dari jumlah soal di bank ({{ $poolSize }}); semua soal akan ditampilkan.
                        </p>
                    @endif
                @endif
            </div>
        </div>
        
        <div class="mt-4 pt-4 border-t flex justify-end">
            <button wire:click="savePreTest" class="px-4 py-2 bg-secondary text-white rounded-lg text-sm font-medium hover:bg-indigo-700 transition max-lg:min-h-11">
                Simpan Pengaturan
            </button>
        </div>
    </div>

    <!-- Questions Section -->
    <div class="bg-white border border-gray-200 rounded-xl p-6">
        <div class="flex items-center justify-between mb-4 max-lg:flex-wrap max-lg:gap-2">
            <div>
                <h3 class="text-lg font-semibold text-gray-900">Daftar Soal</h3>
                <p class="text-sm text-gray-500">{{ $questions->count() }} soal</p>
            </div>
            <div class="flex gap-2">
                <button wire:click="openBulkModal" class="px-4 py-2 bg-emerald-600 text-white rounded-lg text-sm font-medium hover:bg-emerald-700 transition flex items-center gap-2 max-lg:min-h-11">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                    Import Massal
                </button>
                <button wire:click="openQuestionModal" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700 transition max-lg:min-h-11">
                    + Tambah Soal
                </button>
            </div>
        </div>

        @if(!$preTest)
            <div class="text-center py-8 text-gray-500">
                <svg class="w-12 h-12 mx-auto mb-3 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                <p>Simpan pengaturan Pre-Test terlebih dahulu untuk menambah soal.</p>
            </div>
        @elseif($questions->count() > 0)
            <div class="space-y-3">
                @foreach($questions as $index => $question)
                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
                        <div class="flex items-start justify-between max-lg:flex-col max-lg:items-stretch max-lg:gap-3">
                            <div class="flex-1 max-lg:min-w-0">
                                <div class="flex items-center gap-2 mb-2">
                                    <span class="text-xs bg-indigo-100 text-indigo-700 px-2 py-0.5 rounded-full">{{ $question->point }} poin</span>
                                </div>
                                <p class="font-medium text-gray-900">{{ $index + 1 }}. {{ $question->question_text }}</p>
                                <div class="mt-2 grid grid-cols-2 max-sm:grid-cols-1 gap-2 text-sm">
                                    @foreach($question->options as $optIndex => $option)
                                        <div class="flex items-center gap-2 {{ $option->is_correct ? 'text-green-600 font-medium' : 'text-gray-600' }}">
                                            <span class="w-5 h-5 max-lg:flex-shrink-0 rounded-full border {{ $option->is_correct ? 'bg-green-500 border-green-500 text-white' : 'border-gray-300' }} flex items-center justify-center text-xs">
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
                            <div class="flex gap-2 ml-4 max-lg:ml-0 max-lg:flex-wrap">
                                <button wire:click="openQuestionModal({{ $question->id }})" class="text-indigo-600 hover:text-indigo-800 text-sm max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:rounded-lg max-lg:bg-white max-lg:border max-lg:border-gray-200">Edit</button>
                                <button wire:click="deleteQuestion({{ $question->id }})" wire:confirm="Hapus soal ini?" class="text-red-600 hover:text-red-800 text-sm max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:rounded-lg max-lg:bg-white max-lg:border max-lg:border-gray-200">Hapus</button>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="text-center py-8 text-gray-500">
                <svg class="w-12 h-12 mx-auto mb-3 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <p>Belum ada soal. Klik tombol di atas untuk menambah.</p>
            </div>
        @endif
    </div>

    <!-- Question Modal -->
    @if($showQuestionModal)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50" wire:click.self="closeQuestionModal">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg mx-4 max-h-[90vh] overflow-y-auto modal-hp max-lg:rounded-none">
            <div class="p-6">
                <h3 class="text-lg font-bold text-gray-900 mb-4">
                    {{ $editingQuestionId ? 'Edit Soal' : 'Tambah Soal' }}
                </h3>
                
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Pertanyaan</label>
                        <textarea wire:model="questionText" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500" placeholder="Tulis pertanyaan..."></textarea>
                        @error('questionText') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Poin</label>
                        <input type="number" wire:model="questionPoint" min="1" @disabled($optionsLocked) class="w-24 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    </div>

                    @if($optionsLocked)
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Pilihan Jawaban</label>
                        <div class="mb-2 p-3 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-800">
                            🔒 Soal ini sudah dikerjakan peserta, sehingga opsi jawaban, kunci jawaban, dan poinnya dikunci agar riwayat penilaian tetap
                            utuh. Hanya teks soal{{ isset($modules) ? ' dan UK' : '' }} yang masih bisa diubah. Untuk mengganti opsi, buat soal baru.
                        </div>
                        <div class="space-y-2">
                            @foreach($options as $index => $option)
                                <div class="flex items-center gap-3">
                                    <span class="w-8 h-8 max-lg:flex-shrink-0 rounded-full border-2 flex items-center justify-center text-sm font-bold
                                        {{ $correctOptionIndex === $index ? 'bg-green-500 border-green-500 text-white' : 'border-gray-300 text-gray-500' }}">
                                        {{ chr(65 + $index) }}
                                    </span>
                                    <span class="flex-1 border border-gray-200 bg-gray-50 rounded-lg px-3 py-2 text-sm text-gray-700">{{ $option['text'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    @else
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Pilihan Jawaban (klik huruf untuk jawaban benar)</label>
                        <div class="space-y-2">
                            @foreach($options as $index => $option)
                                <div class="flex items-center gap-3">
                                    <button type="button" wire:click="$set('correctOptionIndex', {{ $index }})" 
                                        class="w-8 h-8 max-lg:flex-shrink-0 max-lg:w-11 max-lg:h-11 rounded-full border-2 flex items-center justify-center text-sm font-bold transition
                                        {{ $correctOptionIndex === $index ? 'bg-green-500 border-green-500 text-white' : 'border-gray-300 text-gray-500 hover:border-indigo-400' }}">
                                        {{ chr(65 + $index) }}
                                    </button>
                                    <input type="text" wire:model="options.{{ $index }}.text" 
                                        class="flex-1 max-lg:min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500" 
                                        placeholder="Opsi {{ chr(65 + $index) }}">
                                    @if(count($options) > 2)
                                        <button type="button" wire:click="removeOption({{ $index }})" aria-label="Hapus opsi {{ chr(65 + $index) }}" class="text-red-500 hover:text-red-700 max-lg:flex-shrink-0 max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:w-11 max-lg:h-11">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                        </button>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        <button type="button" wire:click="addOption" class="mt-2 text-sm text-indigo-600 hover:text-indigo-800 max-lg:min-h-11 max-lg:inline-flex max-lg:items-center">
                            + Tambah Opsi
                        </button>
                    </div>
                    @endif
                </div>

                <div class="flex justify-end gap-3 mt-6 pt-4 border-t modal-hp-foot">
                    <button wire:click="closeQuestionModal" class="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg text-sm font-medium hover:bg-gray-200 transition max-lg:min-h-11">
                        Batal
                    </button>
                    <button wire:click="saveQuestion" class="px-4 py-2 bg-secondary text-white rounded-lg text-sm font-medium hover:bg-indigo-700 transition max-lg:min-h-11">
                        Simpan Soal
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
                    <h3 class="text-lg font-bold text-gray-900">Import Soal Massal</h3>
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
                            placeholder="Paste soal di sini...

1. Pertanyaan pertama?
A. Opsi A
B. Opsi B*
C. Opsi C
D. Opsi D"></textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-3 mt-4 pt-4 border-t modal-hp-foot">
                    <button wire:click="closeBulkModal" class="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg text-sm font-medium hover:bg-gray-200 transition max-lg:min-h-11">
                        Batal
                    </button>
                    <button wire:click="processBulkImport" class="px-4 py-2 bg-emerald-600 text-white rounded-lg text-sm font-medium hover:bg-emerald-700 transition flex items-center gap-2 max-lg:min-h-11">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        Import Soal
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>
