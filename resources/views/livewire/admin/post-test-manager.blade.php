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
        <h2 class="text-base font-bold text-gray-900">Post-Test: {{ $course->title }}</h2>
        <p class="text-sm text-gray-500">Kelola Post-Test dan soal-soal untuk course ini</p>
    </div>

    <!-- Post-Test Settings Card -->
    <div class="bg-white border border-gray-200 rounded-xl p-6 mb-6">
        <h3 class="text-lg font-semibold text-gray-900 mb-4">Pengaturan Post-Test</h3>
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Judul Post-Test</label>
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
            </div>
            
            <div class="space-y-3">
                <label class="flex items-center gap-3 max-lg:min-h-11">
                    <input type="checkbox" wire:model.live="allow_retry" class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500 max-lg:w-6 max-lg:h-6">
                    <span class="text-sm text-gray-700">Boleh Mengulang</span>
                </label>
                @if($allow_retry)
                    <div class="ml-7">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Maksimal percobaan (termasuk percobaan pertama)</label>
                        @if($course->is_self_paced)
                            {{-- Paket E (E12): kursus e-learning mandiri, Post-Test tanpa batas percobaan. --}}
                            <span class="inline-flex items-center px-3 py-1.5 rounded-lg bg-gray-100 text-sm font-semibold text-gray-700" data-unlimited-attempts>Tanpa batas</span>
                            <p class="text-xs text-gray-500 mt-1">Kursus ini ditandai e-learning mandiri: Post-Test boleh diulang tanpa batas percobaan dan nilai terbaik yang dipakai. Batas percobaan (kebijakan BNSP) hanya berlaku untuk kursus yang bukan e-learning mandiri.</p>
                        @elseif($canEditMaxAttempts)
                            <input type="number" wire:model="max_attempts" min="1" max="5"
                                class="w-24 border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            @error('max_attempts') <span class="text-red-500 text-xs block">{{ $message }}</span> @enderror
                        @else
                            <span class="inline-flex items-center px-3 py-1.5 rounded-lg bg-gray-100 text-sm font-semibold text-gray-700">{{ $max_attempts }}x</span>
                            <p class="text-xs text-gray-500 mt-1">Ditetapkan kebijakan ujian BNSP. Hanya admin yang dapat mengubahnya.</p>
                        @endif
                    </div>
                @endif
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
        </div>

        {{-- Bank Soal --}}
        <div class="md:col-span-2 bg-amber-50 border border-amber-200 rounded-lg p-4 mt-4">
            <label class="block text-sm font-medium text-amber-800 mb-1">
                🎲 Bank Soal — Jumlah soal per percobaan (total)
            </label>
            <input type="number" wire:model="random_questions_count" min="1"
                class="w-full md:w-48 border border-amber-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500 bg-white"
                placeholder="Kosongkan = semua soal">
            @error('random_questions_count') <span class="text-red-500 text-xs block mt-1">{{ $message }}</span> @enderror
            <p class="text-xs text-amber-700 mt-1">
                Setiap percobaan peserta mendapat soal acak dari bank. Total soal di bank saat ini: <strong>{{ $poolSize }}</strong>.
            </p>

            @if($moduleBankActive && $totalSummary)
                {{-- L-11: jumlah total terisi + ada soal terpetakan = dibagi rata ke semua UK. Semua angka dari PostTest::moduleQuotaPlan() yang sama dengan pengundian. --}}
                @php
                    $sebaranUk = collect($totalSummary['groups'])->map(fn ($g) => "{$g[0]} UK × {$g[1]} soal")->implode(', ');
                @endphp
                <p class="text-xs text-emerald-700 mt-2 font-medium" data-status-total>
                    ✅ Tiap percobaan mendapat {{ $totalSummary['per_attempt'] }} dari {{ $poolSize }} soal, dibagi rata ke {{ $totalSummary['modules'] }} UK ({{ $sebaranUk }}){{ $totalSummary['unmapped'] > 0 ? ", ditambah {$totalSummary['unmapped']} soal belum dipetakan" : '' }}.
                </p>
                @if($totalSummary['below_minimum'])
                    <p class="mt-2 p-3 bg-white border border-amber-300 rounded-lg text-xs text-amber-800" data-peringatan-total-minimum>
                        ⚠️ Jumlah tersimpan ({{ $totalSummary['n'] }}) kurang dari minimum {{ $totalSummary['minimum'] }}: {{ $totalSummary['modules'] }} UK masing-masing 1 soal, ditambah {{ $totalSummary['unmapped'] }} soal yang belum dipetakan
                        (soal diarsipkan, dihapus, atau dipindah sesudah disimpan). Peserta tetap mendapat {{ $totalSummary['per_attempt'] }} soal. Ubah angka di atas lalu simpan.
                    </p>
                @endif
                @if($totalSummary['above_bank'])
                    <p class="mt-2 p-3 bg-white border border-amber-300 rounded-lg text-xs text-amber-800" data-peringatan-total-bank>
                        ⚠️ Jumlah tersimpan ({{ $totalSummary['n'] }}) lebih besar dari jumlah soal di bank ({{ $totalSummary['bank'] }})
                        (soal diarsipkan atau dihapus sesudah disimpan). Peserta mendapat semua {{ $totalSummary['bank'] }} soal. Ubah angka di atas lalu simpan.
                    </p>
                @endif
                @if($allow_retry && $totalSummary['all_full'])
                    <p class="mt-2 p-3 bg-white border border-amber-300 rounded-lg text-xs text-amber-800" data-peringatan-total-variasi>
                        ⚠️ Tiap UK mengambil semua soalnya, sehingga percobaan berikutnya berisi soal yang sama (tidak ada variasi).
                        Isi jumlah yang lebih kecil dari {{ $totalSummary['bank'] }} agar tiap percobaan berbeda.
                    </p>
                @endif
            @elseif($moduleBankActive)
                <p class="text-xs text-emerald-700 mt-2 font-medium">
                    ✅ Bank Soal per Unit Kompetensi aktif: tiap percobaan mendapat {{ $questionsPerAttempt }} dari {{ $poolSize }} soal,
                    diambil acak dari tiap UK sesuai kuota di bagian "Daftar Soal"; soal yang belum dipetakan selalu ikut semua pada tiap percobaan.
                    Isi jumlah total di atas untuk membagi rata ke semua UK.
                </p>
            @elseif($allow_retry)
                @if($postTest && $effectiveBankCount)
                    <p class="text-xs text-emerald-700 mt-2 font-medium">
                        ✅ Bank Soal aktif: tiap percobaan mendapat {{ $effectiveBankCount }} dari {{ $poolSize }} soal.
                        @if(!$random_questions_count) (diatur otomatis ±70% sesuai kebijakan BNSP; petakan soal ke UK agar tiap UK teruji) @endif
                    </p>
                @else
                    <p class="text-xs text-red-700 mt-2 font-medium">
                        ⚠️ Post-Test yang boleh diulang wajib memakai Bank Soal. Petakan soal ke Unit Kompetensi
                        (kuota dihitung otomatis per UK), atau isi jumlah soal per percobaan di atas dengan angka
                        yang lebih kecil dari jumlah soal di bank ({{ $poolSize }}).
                        Selama belum diatur, peserta melihat soal yang sama di setiap percobaan{{ $modules->count() > 0 ? ' (semua UK tetap tercakup, tetapi tidak ada variasi)' : '' }}.
                    </p>
                @endif
            @endif
        </div>

        <div class="mt-4 pt-4 border-t flex justify-end">
            <button wire:click="savePostTest" class="px-4 py-2 bg-secondary text-white rounded-lg text-sm font-medium hover:bg-indigo-700 transition max-lg:min-h-11">
                Simpan Pengaturan
            </button>
        </div>
    </div>

    <!-- Grading Settings Card -->
    <div class="bg-gradient-to-r from-emerald-50 to-teal-50 border border-emerald-200 rounded-xl p-6 mb-6">
        <h3 class="text-lg font-semibold text-gray-900 mb-2 flex items-center gap-2">
            <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
            Pengaturan Bobot Nilai
        </h3>
        <p class="text-sm text-gray-600 mb-4">Atur proporsi nilai Quiz dan Post-Test untuk menghitung nilai akhir. Total harus = 100%.</p>
        
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Bobot Quiz (%)</label>
                <input type="number" wire:model="quiz_weight" min="0" max="100" class="w-full border border-emerald-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 bg-white">
                <p class="text-xs text-gray-500 mt-1">Rata-rata nilai quiz di lesson</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Bobot Post-Test (%)</label>
                <input type="number" wire:model="post_test_weight" min="0" max="100" class="w-full border border-emerald-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 bg-white">
                <p class="text-xs text-gray-500 mt-1">Nilai post-test terbaik</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nilai Minimum Lulus (%)</label>
                <input type="number" wire:model="passing_grade" min="0" max="100" class="w-full border border-emerald-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 bg-white">
                <p class="text-xs text-gray-500 mt-1">Minimal untuk bisa dapat sertifikat</p>
            </div>
        </div>
        
        <div class="mt-4 p-3 bg-white/70 rounded-lg border border-emerald-100">
            <p class="text-sm text-gray-700">
                <strong>Rumus:</strong> Nilai Akhir = (Quiz Avg × <span class="text-emerald-600 font-bold">{{ $quiz_weight }}%</span>) + (Post-Test × <span class="text-emerald-600 font-bold">{{ $post_test_weight }}%</span>)
            </p>
            <p class="text-xs text-gray-500 mt-1">
                Total bobot saat ini: <span class="font-bold {{ ($quiz_weight + $post_test_weight) == 100 ? 'text-emerald-600' : 'text-red-600' }}">{{ $quiz_weight + $post_test_weight }}%</span>
                @if(($quiz_weight + $post_test_weight) != 100)
                    <span class="text-red-500">(harus 100%)</span>
                @endif
            </p>
        </div>
        
        <div class="mt-4 flex justify-end">
            <button wire:click="saveGradingSettings" class="px-4 py-2 bg-secondary text-white rounded-lg text-sm font-medium hover:bg-emerald-700 transition max-lg:min-h-11">
                Simpan Bobot Nilai
            </button>
        </div>
    </div>

    <!-- Questions Section -->
    <div class="bg-white border border-gray-200 rounded-xl p-6">
        <div class="flex items-center justify-between mb-4 max-lg:flex-wrap max-lg:gap-2">
            <div>
                <h3 class="text-lg font-semibold text-gray-900">Daftar Soal</h3>
                <p class="text-sm text-gray-500" data-hitungan-soal>{{ $activeCount }} soal aktif{{ $archiveReady ? ", {$archivedCount} arsip" : '' }}</p>
                @if($archiveReady && $postTest)
                    <div class="mt-2 inline-flex gap-1" role="group" aria-label="Filter soal">
                        <button type="button" wire:click="setStatusFilter('aktif')" data-filter-aktif aria-pressed="{{ $showArchive ? 'false' : 'true' }}"
                            class="px-3 py-1.5 rounded-lg text-xs font-medium max-lg:min-h-11 {{ $showArchive ? 'bg-gray-100 text-gray-700 hover:bg-gray-200' : 'bg-indigo-600 text-white' }}">Aktif ({{ $activeCount }})</button>
                        <button type="button" wire:click="setStatusFilter('arsip')" data-filter-arsip aria-pressed="{{ $showArchive ? 'true' : 'false' }}"
                            class="px-3 py-1.5 rounded-lg text-xs font-medium max-lg:min-h-11 {{ $showArchive ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">Arsip ({{ $archivedCount }})</button>
                    </div>
                @endif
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

        {{-- Di luar rantai @if di bawah: kursus TANPA UK yang semua soalnya diarsipkan (tab Aktif kosong) juga harus diberi tahu. --}}
        @if($postTest && $archiveReady && $activeCount === 0 && $archivedCount > 0)
            <div class="mb-3 p-3 bg-red-50 border border-red-200 rounded-lg text-xs text-red-700" data-semua-arsip>
                🔴 Semua soal diarsipkan. Peserta belum bisa memulai Post-Test ini sampai ada soal aktif (tambah soal baru atau pulihkan soal arsip).
            </div>
        @endif

        @if(!$postTest)
            <div class="text-center py-8 text-gray-500">
                <svg class="w-12 h-12 mx-auto mb-3 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                <p>Simpan pengaturan Post-Test terlebih dahulu untuk menambah soal.</p>
            </div>
        @elseif($questions->count() > 0 || $modules->count() > 0)
            @if($showArchive)
                <div class="mb-3 p-3 bg-gray-50 border border-gray-200 rounded-lg text-xs text-gray-600" data-keterangan-arsip>
                    Soal arsip tidak diundi dan tidak dihitung di pool/kuota; nilai dan ulasan percobaan lama tetap utuh. Soal arsip tidak bisa
                    diubah atau dipindah UK sebelum dipulihkan.
                </div>
            @else
                {{-- Peringatan non-blocking: selalu dari soal AKTIF --}}
                @if(count($emptyModules) > 0 && $moduleBankActive)
                    <div class="mb-3 p-3 bg-red-50 border border-red-200 rounded-lg text-xs text-red-700">
                        🔴 UK berikut belum punya soal sehingga tidak diuji: <strong>{{ implode(', ', $emptyModules) }}</strong>.
                    </div>
                @endif
                @if($unmappedCount > 0 && $modules->count() > 0)
                    <div class="mb-3 p-3 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-800">
                        ⚠️ {{ $unmappedCount }} soal belum dipetakan ke Unit Kompetensi.
                        @if($moduleBankActive) Soal ini selalu ikut semua pada tiap percobaan (tidak diacak){{ $totalSummary ? ' dan dihitung di dalam jumlah total' : '' }}. @endif
                        Pilih soal lalu pindahkan ke UK yang sesuai.
                    </div>
                @endif
            @endif

            {{-- Aksi untuk soal terpilih: pindah UK, arsipkan, atau pulihkan --}}
            <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
                <span class="text-gray-600">{{ count($selectedQuestionIds) }} soal dipilih →</span>
                @if($modules->count() > 0)
                    <select wire:model="moveTargetModuleId" class="min-w-0 max-w-full border border-gray-300 rounded-lg px-2 py-1.5 text-sm" aria-label="UK tujuan">
                        {{-- Placeholder TIDAK disabled: nilai server kosong (null) harus tampil sebagai placeholder, bukan UK pertama (opsi non-disabled pertama dipilih browser bila tak ada yang cocok). --}}
                        <option value="">— {{ $showArchive ? 'UK tujuan (untuk soal yang UK-nya sudah dihapus)' : 'Pilih UK tujuan' }} —</option>
                        @if(!$showArchive)
                            <option value="none">Lepas pemetaan (belum dipetakan)</option>
                        @endif
                        @foreach($modules as $m)
                            <option value="{{ $m->id }}">{{ $m->title }}</option>
                        @endforeach
                    </select>
                    @if(!$showArchive)
                        <button wire:click="moveSelectedQuestions"
                            @if(!$moduleBankActive) wire:confirm="Memetakan soal ke UK mengaktifkan Bank Soal per UK: jumlah soal per percobaan di Pengaturan (bila diisi) menjadi jumlah total yang dibagi rata ke semua UK, dan soal yang belum dipetakan akan selalu ikut semua. Lanjutkan?" @endif
                            class="px-3 py-1.5 bg-gray-800 text-white rounded-lg text-xs font-medium hover:bg-gray-900 max-lg:min-h-11">Pindahkan ke UK</button>
                    @endif
                @endif
                @if($archiveReady && !$showArchive)
                    <button wire:click="archiveSelected" data-arsipkan-terpilih
                        wire:confirm="Arsipkan soal yang dipilih? Soal arsip tidak diundi lagi pada percobaan baru dan tidak dihitung di pool/kuota. Nilai dan ulasan percobaan lama tetap utuh. Soal bisa dipulihkan kapan saja."
                        class="px-3 py-1.5 bg-amber-100 text-amber-700 rounded-lg text-xs font-medium hover:bg-amber-200 max-lg:min-h-11">Arsipkan terpilih</button>
                @endif
                @if($archiveReady && $showArchive)
                    <button wire:click="restoreSelected" data-pulihkan-terpilih
                        wire:confirm="Pulihkan soal yang dipilih? Soal akan kembali masuk pengundian percobaan baru."
                        class="px-3 py-1.5 bg-indigo-600 text-white rounded-lg text-xs font-medium hover:bg-indigo-700 max-lg:min-h-11">Pulihkan terpilih</button>
                @endif
            </div>

            @php $number = 0; @endphp
            <div class="space-y-6">
                @foreach($sections as $section)
                    <div wire:key="uk-{{ $section['module_id'] }}">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2 pb-2 border-b border-gray-200">
                            <div class="flex items-center gap-2">
                                @if($section['module_id'] !== 0 && !$showArchive)
                                    <span title="{{ $section['pool'] === 0 ? 'Belum ada soal' : ($section['pool'] === 1 ? 'Hanya 1 soal: selalu muncul' : 'Cukup untuk diacak') }}">
                                        {{ $section['pool'] === 0 ? '🔴' : ($section['pool'] === 1 ? '🟠' : '🟢') }}
                                    </span>
                                @endif
                                <h4 class="font-semibold text-gray-900 text-sm">{{ $section['title'] }}</h4>
                                <span class="text-xs text-gray-500">{{ $section['pool'] }} soal di bank</span>
                                @if($showArchive)
                                    <span class="text-xs text-gray-500">· {{ $section['questions']->count() }} arsip</span>
                                @endif
                            </div>
                            @if($section['module_id'] !== 0 && $moduleBankActive && !$showArchive)
                                <div class="flex items-center gap-2 text-xs text-gray-600">
                                    <span>Per percobaan:
                                        <strong>{{ $section['quota'] ?? 0 }}</strong>
                                        <span class="text-gray-400">({{ $totalSummary ? 'bagi rata' : ($section['manual'] ? 'manual' : 'otomatis') }})</span>
                                    </span>
                                    @if($section['pool'] > 0)
                                        @if($totalSummary)
                                            {{-- L-11: jumlah total terisi, kuota per UK diatur dari sana. Kuota manual tersimpan tidak dihapus dan berlaku lagi bila jumlah total dikosongkan. --}}
                                            <input type="number" disabled data-kuota-input
                                                class="w-16 border border-gray-300 rounded px-2 py-1 text-xs bg-gray-100 text-gray-400 cursor-not-allowed" placeholder="auto"
                                                title="Kuota manual yang tersimpan tidak dihapus dan berlaku lagi bila jumlah total dikosongkan.">
                                            <button type="button" disabled data-kuota-atur class="px-2 py-1 bg-gray-200 text-gray-500 rounded text-xs cursor-not-allowed max-lg:min-h-11 max-lg:px-3">Atur</button>
                                            <span class="text-gray-400" data-kuota-diatur-total>diatur dari jumlah total</span>
                                        @else
                                            <input type="number" min="1" max="{{ $section['pool'] }}"
                                                wire:model="quotaInputs.{{ $section['module_id'] }}"
                                                class="w-16 border border-gray-300 rounded px-2 py-1 text-xs" placeholder="auto">
                                            <button wire:click="saveQuota({{ $section['module_id'] }})" class="px-2 py-1 bg-indigo-600 text-white rounded text-xs hover:bg-indigo-700 max-lg:min-h-11 max-lg:px-3">Atur</button>
                                        @endif
                                    @endif
                                </div>
                                @error('quotaInputs.' . $section['module_id']) <span class="text-red-500 text-xs w-full">{{ $message }}</span> @enderror
                            @endif
                        </div>

                        @if($section['questions']->isEmpty())
                            <p class="text-xs text-gray-400 italic py-2">Belum ada soal untuk UK ini.</p>
                        @endif

                        <div class="space-y-3">
                            @foreach($section['questions'] as $question)
                                @php
                                    $number++;
                                    $isArchived = $archiveReady && $question->archived_at !== null;
                                @endphp
                                <div class="{{ $isArchived ? 'bg-gray-100 border border-dashed border-gray-300' : 'bg-gray-50 border border-gray-200' }} rounded-lg p-4 max-lg:relative" wire:key="q-{{ $question->id }}" @if($isArchived) data-soal-arsip @endif>
                                    <div class="flex items-start justify-between max-lg:flex-col max-lg:items-stretch max-lg:gap-3">
                                        <div class="flex items-start gap-3 flex-1">
                                            {{-- L-16d (T15): di bawah lg kotak pilih-soal 24 px dalam label 44 px di pojok kanan atas kartu soal (teks soal memakai lebar penuh);
                                                 dari lg label tidak membentuk kotak (contents) dan kotak tetap di kiri seperti semula. --}}
                                            <label class="max-lg:absolute max-lg:top-1 max-lg:right-1 max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:min-h-11 max-lg:min-w-11 lg:contents">
                                                <input type="checkbox" class="mt-1 rounded border-gray-300 max-lg:mt-0 max-lg:w-6 max-lg:h-6"
                                                    wire:model="selectedQuestionIds" value="{{ $question->id }}" aria-label="Pilih soal {{ $number }}">
                                            </label>
                                            <div class="flex-1 max-lg:min-w-0">
                                                <div class="flex items-center gap-2 mb-2">
                                                    <span class="text-xs bg-indigo-100 text-indigo-700 px-2 py-0.5 rounded-full">{{ $question->point }} poin</span>
                                                    @if($isArchived)
                                                        <span class="text-xs bg-gray-200 text-gray-700 px-2 py-0.5 rounded-full whitespace-nowrap">Arsip · {{ $question->archived_at->translatedFormat('d M Y') }}</span>
                                                    @endif
                                                </div>
                                                <p class="font-medium text-gray-900">{{ $number }}. {{ $question->question_text }}</p>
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
                                        </div>
                                        <div class="flex gap-2 ml-4 max-lg:ml-0 max-lg:flex-wrap">
                                            @if($isArchived)
                                                {{-- Soal arsip: tidak bisa diubah atau dipindah UK sebelum dipulihkan --}}
                                                <button wire:click="restoreQuestion({{ $question->id }})"
                                                    wire:confirm="Pulihkan soal ini? Soal akan kembali masuk pengundian percobaan baru."
                                                    class="text-indigo-600 hover:text-indigo-800 text-sm max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:rounded-lg max-lg:bg-white max-lg:border max-lg:border-gray-200">Pulihkan</button>
                                                @if(in_array($question->id, $lockedQuestionIds))
                                                    <span class="text-gray-400 text-sm cursor-not-allowed" title="Sudah tercatat pada percobaan peserta yang selesai: tidak dapat dihapus">🔒 Terkunci</span>
                                                @elseif(in_array($question->id, $runningQuestionIds))
                                                    <span class="text-gray-500 text-sm cursor-not-allowed" data-soal-sedang-dikerjakan title="Masih ada di percobaan peserta yang sedang berjalan: hapus setelah percobaan itu selesai">⏳ Sedang dikerjakan</span>
                                                @else
                                                    <button wire:click="deleteQuestion({{ $question->id }})" wire:confirm="Hapus soal arsip ini secara permanen?" class="text-red-600 hover:text-red-800 text-sm max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:rounded-lg max-lg:bg-white max-lg:border max-lg:border-gray-200">Hapus</button>
                                                @endif
                                            @else
                                                <button wire:click="openQuestionModal({{ $question->id }})" class="text-indigo-600 hover:text-indigo-800 text-sm max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:rounded-lg max-lg:bg-white max-lg:border max-lg:border-gray-200">Edit</button>
                                                @if($archiveReady)
                                                    <button wire:click="archiveQuestion({{ $question->id }})"
                                                        wire:confirm="Arsipkan soal ini? Soal arsip tidak diundi lagi pada percobaan baru dan tidak dihitung di pool/kuota. Nilai dan ulasan percobaan lama tetap utuh."
                                                        class="text-amber-700 hover:underline text-sm max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:rounded-lg max-lg:bg-white max-lg:border max-lg:border-gray-200">Arsipkan</button>
                                                @endif
                                                @if(in_array($question->id, $lockedQuestionIds))
                                                    <span class="text-gray-400 text-sm cursor-not-allowed" title="Sudah tercatat pada percobaan peserta yang selesai: tidak dapat dihapus.{{ $archiveReady ? ' Gunakan Arsipkan agar soal tidak diundi lagi.' : '' }}">🔒 Terkunci</span>
                                                @else
                                                    <button wire:click="deleteQuestion({{ $question->id }})" wire:confirm="Hapus soal ini?" class="text-red-600 hover:text-red-800 text-sm max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:rounded-lg max-lg:bg-white max-lg:border max-lg:border-gray-200">Hapus</button>
                                                @endif
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                @if($showArchive && $questions->isEmpty())
                    <p class="text-sm text-gray-500 text-center py-6" data-arsip-kosong>Tidak ada soal arsip.</p>
                @endif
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
                    
                    @if($modules->count() > 0)
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Unit Kompetensi</label>
                        <select wire:model="questionModuleId" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            <option value="">— Pilih UK —</option>
                            @foreach($modules as $m)
                                <option value="{{ $m->id }}">{{ $m->title }}</option>
                            @endforeach
                        </select>
                        @error('questionModuleId') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                    </div>
                    @endif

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
                
                @if($modules->count() > 0)
                    <div class="mb-3">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Unit Kompetensi (untuk semua soal yang diimpor)</label>
                        <select wire:model="bulkModuleId" class="w-full md:w-80 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            <option value="">— Pilih UK —</option>
                            @foreach($modules as $m)
                                <option value="{{ $m->id }}">{{ $m->title }}</option>
                            @endforeach
                        </select>
                        @error('bulkModuleId') <span class="text-red-500 text-xs block">{{ $message }}</span> @enderror
                    </div>
                @endif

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
                    <button wire:click="processBulkImport" class="px-4 py-2 bg-secondary text-white rounded-lg text-sm font-medium hover:bg-emerald-700 transition flex items-center gap-2 max-lg:min-h-11">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        Import Soal
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>
