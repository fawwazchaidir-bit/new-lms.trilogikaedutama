<div>
    {{-- Flash Messages --}}
    @if (session()->has('success'))
        <div class="mb-4 p-3 bg-green-100 text-green-700 rounded-lg text-sm font-medium">
            {{ session('success') }}
        </div>
    @endif
    @if (session()->has('error'))
        <div class="mb-4 p-3 bg-red-100 text-red-700 rounded-lg text-sm font-medium">
            {{ session('error') }}
        </div>
    @endif

    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
        <div>
            <h2 class="text-lg font-bold text-gray-900">Tugas Harian Materi - {{ $course->title }}</h2>
            <p class="text-sm text-gray-500 mt-1">
                Kelola dan nilai berkas tugas harian (task) yang dikirimkan oleh peserta kelas.
            </p>
        </div>
    </div>

    {{-- Filters & Selector --}}
    <div class="bg-gray-50 p-4 rounded-xl mb-6 border border-gray-200">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            {{-- Lesson selector --}}
            <div class="md:col-span-2">
                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">Pilih Materi Tugas</label>
                <select wire:model.live="selectedLessonId"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    <option value="">Semua Materi Tugas</option>
                    @foreach($lessons as $lesson)
                        <option value="{{ $lesson->id }}">{{ $lesson->title }} ({{ $lesson->module->title }})</option>
                    @endforeach
                </select>
            </div>

            {{-- Status Filter --}}
            <div>
                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">Status Penilaian</label>
                <select wire:model.live="statusFilter"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    <option value="all">Semua Status</option>
                    <option value="pending">Pending (Menunggu Nilai)</option>
                    <option value="graded">Graded (Sudah Dinilai)</option>
                </select>
            </div>

            {{-- Search Bar --}}
            <div>
                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">Cari Peserta</label>
                <input wire:model.live.debounce.300ms="search" type="search" name="cari-peserta-tugas" autocomplete="off" autocapitalize="none" spellcheck="false"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                    placeholder="Nama atau email...">
            </div>
        </div>
    </div>

    {{-- Submissions Table --}}
    {{-- L-16d (3): di bawah lg tabel yang SAMA (satu loop, satu DOM) tampil sebagai kartu lewat utilitas max-lg: saja. Kartu = baris tabel: tidak ada
         kolom atau tombol baru, kueri (courseSubmissions(): hanya pelajaran tugas di kursus ini) dan aksi Livewire tidak berubah. --}}
    @if($submissions->count() > 0)
        <div class="bg-white border border-gray-200 rounded-lg overflow-hidden shadow-sm max-lg:bg-transparent max-lg:border-0 max-lg:shadow-none max-lg:rounded-none max-lg:overflow-visible">
            <div class="overflow-x-auto max-lg:overflow-visible">
                <table class="w-full max-lg:block">
                    <thead class="bg-gray-50 border-b border-gray-200 max-lg:hidden">
                        <tr>
                            <th class="px-6 py-3.5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Materi Tugas</th>
                            <th class="px-6 py-3.5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Siswa</th>
                            <th class="px-6 py-3.5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Berkas Tugas</th>
                            <th class="px-6 py-3.5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Tanggal Kirim</th>
                            <th class="px-6 py-3.5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Status</th>
                            <th class="px-6 py-3.5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Nilai</th>
                            <th class="px-6 py-3.5 text-right text-xs font-bold text-gray-500 uppercase tracking-wider">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 max-lg:block max-lg:divide-y-0 max-lg:space-y-3">
                        @foreach($submissions as $submission)
                            <tr class="hover:bg-gray-50/50 transition-colors max-lg:grid max-lg:grid-cols-[1fr_auto] max-lg:gap-x-3 max-lg:gap-y-2 max-lg:p-4 max-lg:bg-white max-lg:rounded-xl max-lg:border max-lg:border-gray-200 max-lg:shadow-sm">
                                <td data-label="Materi tugas" class="px-6 py-4 max-lg:p-0 max-lg:col-span-2 max-lg:row-start-2 max-lg:min-w-0 max-lg:before:content-[attr(data-label)] max-lg:before:block max-lg:before:text-[11px] max-lg:before:font-semibold max-lg:before:uppercase max-lg:before:tracking-wide max-lg:before:text-gray-500">
                                    <span class="text-sm font-semibold text-gray-900">{{ $submission->lesson->title }}</span>
                                    <span class="block text-xs text-gray-400 mt-0.5">{{ $submission->lesson->module->title }}</span>
                                </td>
                                <td class="px-6 py-4 max-lg:p-0 max-lg:col-start-1 max-lg:row-start-1 max-lg:min-w-0">
                                    <span class="text-sm font-medium text-gray-900 block">{{ $submission->user->name }}</span>
                                    <span class="text-xs text-gray-500 block max-lg:break-all">{{ $submission->user->email }}</span>
                                </td>
                                <td data-label="Berkas" class="px-6 py-4 max-lg:p-0 max-lg:col-span-2 max-lg:row-start-3 max-lg:min-w-0 max-lg:before:content-[attr(data-label)] max-lg:before:block max-lg:before:text-[11px] max-lg:before:font-semibold max-lg:before:uppercase max-lg:before:tracking-wide max-lg:before:text-gray-500">
                                    <button wire:click="downloadFile({{ $submission->id }})" aria-label="{{ Str::limit($submission->file_name, 20) }}, unduh berkas tugas {{ $submission->user->name }}"
                                        class="inline-flex items-center gap-1.5 text-indigo-600 hover:text-indigo-800 text-sm font-semibold hover:underline max-lg:min-h-11 max-lg:max-w-full max-lg:break-all max-lg:text-left">
                                        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                            </path>
                                        </svg>
                                        {{ Str::limit($submission->file_name, 20) }}
                                    </button>
                                    <span class="block text-xs text-gray-400 mt-1">{{ $submission->file_size_formatted }}</span>
                                </td>
                                <td data-label="Tanggal kirim" class="px-6 py-4 whitespace-nowrap max-lg:p-0 max-lg:col-start-1 max-lg:row-start-4 max-lg:before:content-[attr(data-label)] max-lg:before:block max-lg:before:text-[11px] max-lg:before:font-semibold max-lg:before:uppercase max-lg:before:tracking-wide max-lg:before:text-gray-500">
                                    <span class="text-sm text-gray-900 block">{{ $submission->created_at->format('d M Y') }}</span>
                                    <span class="text-xs text-gray-400 block">{{ $submission->created_at->format('H:i') }}</span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap max-lg:p-0 max-lg:col-start-2 max-lg:row-start-1 max-lg:self-start max-lg:text-right">
                                    @if($submission->status === 'pending')
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-yellow-50 text-yellow-700 border border-yellow-200">
                                            <span class="w-1.5 h-1.5 bg-yellow-500 rounded-full animate-pulse"></span>
                                            Pending
                                        </span>
                                    @elseif($submission->status === 'graded')
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path>
                                            </svg>
                                            Graded
                                        </span>
                                    @endif
                                </td>
                                <td data-label="Nilai" class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 max-lg:p-0 max-lg:col-start-2 max-lg:row-start-4 max-lg:text-right max-lg:before:content-[attr(data-label)] max-lg:before:block max-lg:before:text-[11px] max-lg:before:font-semibold max-lg:before:uppercase max-lg:before:tracking-wide max-lg:before:text-gray-500">
                                    @if($submission->score !== null)
                                        <span class="text-lg font-black text-indigo-600">{{ number_format($submission->score, 0) }}</span>
                                    @else
                                        <span class="text-gray-400">-</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-right whitespace-nowrap max-lg:p-0 max-lg:pt-3 max-lg:border-t max-lg:border-gray-100 max-lg:col-span-2 max-lg:row-start-5">
                                    <button wire:click="openGradingModal({{ $submission->id }})" 
                                        wire:loading.attr="disabled" aria-label="Nilai tugas {{ $submission->user->name }}"
                                        class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-bold transition-all shadow-sm max-lg:w-full max-lg:min-h-11 max-lg:text-sm">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                            </path>
                                        </svg>
                                        Nilai Tugas
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Pagination --}}
            @if($submissions->hasPages())
                <div class="px-6 py-4 border-t border-gray-200 bg-gray-50">
                    {{ $submissions->links() }}
                </div>
            @endif
        </div>
    @else
        <div class="text-center py-16 bg-white border border-gray-200 rounded-lg shadow-sm">
            <svg class="w-16 h-16 mx-auto mb-4 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                </path>
            </svg>
            <h3 class="text-lg font-bold text-gray-900 mb-1">Belum Ada Submission Tugas</h3>
            <p class="text-gray-500 text-sm max-w-md mx-auto">Siswa belum mengunggah hasil pekerjaan tugas harian untuk filter kriteria ini.</p>
        </div>
    @endif

    {{-- Grading Modal --}}
    @if($showGradingModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60" wire:click.self="closeGradingModal">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-xl mx-4 overflow-hidden transform transition-all modal-hp max-lg:rounded-none">
                <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                    <h3 class="text-lg font-bold text-gray-900">Beri Nilai Tugas Harian</h3>
                    <button wire:click="closeGradingModal" class="text-gray-400 hover:text-gray-600 transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>

                {{-- Rapi-rapi A5: form ini membungkus kotak info DAN isian DAN bilah Simpan. Bilah sticky hanya menempel selama kotak
                     pembungkusnya (induk terdekat) mencakup seluruh isi panel; dulu form hanya membungkus isian sehingga di HP dibuat `display: contents`
                     (margin space-y hilang dan pembaca layar tidak mengenalinya sebagai formulir). Setiap tombol di dalam form ini WAJIB bertipe eksplisit (tanpa type, Unduh menjadi submit implisit). --}}
                <form wire:submit.prevent="saveGrading" class="p-6 space-y-6">
                    @php
                        $currentSubmission = \App\Models\LessonTaskSubmission::with(['user', 'lesson'])->find($gradingSubmissionId);
                    @endphp

                    @if($currentSubmission)
                        <div class="bg-indigo-50/50 border border-indigo-100 rounded-xl p-4 space-y-3">
                            <div class="flex items-center justify-between">
                                <div>
                                    <span class="text-xs font-bold text-indigo-700 uppercase tracking-wider block">Materi Tugas</span>
                                    <span class="text-sm font-semibold text-gray-900">{{ $currentSubmission->lesson->title }}</span>
                                </div>
                                <button type="button" wire:click="downloadFile({{ $currentSubmission->id }})"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 bg-white border border-gray-200 text-indigo-600 hover:text-indigo-800 rounded-lg text-xs font-bold shadow-sm transition-colors">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                                    </svg>
                                    Unduh Hasil Tugas
                                </button>
                            </div>

                            <div class="border-t border-indigo-100/50 pt-2 flex items-center gap-3">
                                <div class="w-8 h-8 rounded-full bg-indigo-100 flex items-center justify-center font-bold text-indigo-700 text-sm">
                                    {{ mb_substr($currentSubmission->user->name, 0, 1) }}
                                </div>
                                <div>
                                    <span class="text-sm font-bold text-gray-900 block leading-tight">{{ $currentSubmission->user->name }}</span>
                                    <span class="text-xs text-gray-500 block">{{ $currentSubmission->user->email }}</span>
                                </div>
                            </div>

                            @if($currentSubmission->notes)
                                <div class="bg-white p-3 rounded-lg border border-gray-150 text-sm text-gray-700">
                                    <span class="text-xs font-bold text-gray-400 block mb-1">Catatan Siswa:</span>
                                    {{ $currentSubmission->notes }}
                                </div>
                            @endif
                        </div>
                    @endif

                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nilai Tugas (0-100)</label>
                            <input type="number" wire:model="gradingScore" min="0" max="100" step="1"
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                placeholder="Contoh: 85">
                            @error('gradingScore') <span class="text-red-500 text-xs mt-1 block font-medium">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">Feedback / Catatan Penilai</label>
                            <textarea wire:model="gradingFeedback" rows="4"
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                placeholder="Berikan feedback atau ulasan dari tugas ini..."></textarea>
                            @error('gradingFeedback') <span class="text-red-500 text-xs mt-1 block font-medium">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    {{-- !mt-4: jarak isian ke bilah tetap 16 px seperti sebelum form dipindah (tanpa ini space-y-6 pembungkus memberi 24 px). --}}
                    <div class="flex justify-end gap-3 pt-4 border-t border-gray-100 modal-hp-foot !mt-4">
                        <button type="button" wire:click="closeGradingModal"
                            class="px-4 py-2.5 text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg text-sm font-bold transition-colors">
                            Batal
                        </button>
                        <button type="submit"
                            class="px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-sm font-bold shadow-md shadow-indigo-500/20 hover:shadow-indigo-500/30 transition-all">
                            Simpan Nilai
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
