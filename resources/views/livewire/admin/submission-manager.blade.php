<div>
    {{-- Flash Messages --}}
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

    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
        <div>
            <h2 class="text-lg font-bold text-gray-900">Tugas Akhir - {{ $course->title }}</h2>
            <p class="text-sm text-gray-500 mt-1">
                Kelola submission tugas akhir dari siswa
                @if($course->submission_deadline)
                    <span class="text-indigo-600 font-medium ml-2">
                        Deadline: {{ $course->submission_deadline->format('d M Y H:i') }}
                    </span>
                @endif
            </p>
        </div>

        <a href="{{ route('admin.courses.index') }}"
            class="inline-flex items-center gap-2 text-indigo-600 hover:text-indigo-700 text-sm max-lg:min-h-11">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z">
                </path>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
            </svg>
            Pengaturan Tugas Akhir
        </a>
    </div>

    {{-- Filters --}}
    <div class="flex flex-col sm:flex-row gap-3 mb-4">
        <div class="flex-1">
            <input wire:model.live.debounce.300ms="search" type="search" name="cari-peserta-pengumpulan" autocomplete="off" autocapitalize="none" spellcheck="false"
                class="w-full border border-gray-300 rounded-lg px-4 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                placeholder="Cari nama atau email siswa...">
        </div>
        <select wire:model.live="statusFilter"
            class="border border-gray-300 rounded-lg px-4 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
            <option value="all">Semua Status</option>
            <option value="pending">Pending</option>
            <option value="graded">Sudah Dinilai</option>
            <option value="revision">Perlu Revisi</option>
        </select>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-6">
        @php
            $totalSubmissions = $submissions->total();
            $pendingCount = \App\Models\Submission::where('course_id', $course->id)->where('status', 'pending')->count();
            $gradedCount = \App\Models\Submission::where('course_id', $course->id)->where('status', 'graded')->count();
            $revisionCount = \App\Models\Submission::where('course_id', $course->id)->where('status', 'revision')->count();
        @endphp
        <div class="bg-gray-50 rounded-lg p-3 text-center">
            <p class="text-2xl font-bold text-gray-900">{{ $totalSubmissions }}</p>
            <p class="text-xs text-gray-500">Total Submission</p>
        </div>
        <div class="bg-yellow-50 rounded-lg p-3 text-center">
            <p class="text-2xl font-bold text-yellow-600">{{ $pendingCount }}</p>
            <p class="text-xs text-gray-500">Pending</p>
        </div>
        <div class="bg-green-50 rounded-lg p-3 text-center">
            <p class="text-2xl font-bold text-green-600">{{ $gradedCount }}</p>
            <p class="text-xs text-gray-500">Sudah Dinilai</p>
        </div>
        <div class="bg-orange-50 rounded-lg p-3 text-center">
            <p class="text-2xl font-bold text-orange-600">{{ $revisionCount }}</p>
            <p class="text-xs text-gray-500">Perlu Revisi</p>
        </div>
    </div>

    {{-- Submissions Table --}}
    {{-- L-16d (3): di bawah lg tabel yang SAMA (satu loop, satu DOM) tampil sebagai kartu lewat utilitas max-lg: saja. Kartu = baris tabel: tidak ada
         kolom atau tombol baru, kueri (hanya pengumpulan kursus ini) dan aksi Livewire tidak berubah. --}}
    @if($submissions->count() > 0)
        <div class="bg-white border border-gray-200 rounded-lg overflow-hidden max-lg:bg-transparent max-lg:border-0 max-lg:rounded-none max-lg:overflow-visible">
            <div class="overflow-x-auto max-lg:overflow-visible">
                <table class="w-full max-lg:block">
                    <thead class="bg-gray-50 border-b border-gray-200 max-lg:hidden">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Siswa</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">File</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Tanggal Submit</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nilai</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 max-lg:block max-lg:divide-y-0 max-lg:space-y-3">
                        @foreach($submissions as $submission)
                            <tr class="hover:bg-gray-50 max-lg:grid max-lg:grid-cols-[1fr_auto] max-lg:gap-x-3 max-lg:gap-y-2 max-lg:p-4 max-lg:bg-white max-lg:rounded-xl max-lg:border max-lg:border-gray-200 max-lg:shadow-sm">
                                <td class="px-4 py-3 max-lg:p-0 max-lg:col-start-1 max-lg:row-start-1 max-lg:min-w-0">
                                    <div>
                                        <p class="font-medium text-gray-900 text-sm">{{ $submission->user->name }}</p>
                                        <p class="text-xs text-gray-500 max-lg:break-all">{{ $submission->user->email }}</p>
                                    </div>
                                </td>
                                <td data-label="File" class="px-4 py-3 max-lg:p-0 max-lg:col-span-2 max-lg:row-start-2 max-lg:min-w-0 max-lg:before:content-[attr(data-label)] max-lg:before:block max-lg:before:text-[11px] max-lg:before:font-semibold max-lg:before:uppercase max-lg:before:tracking-wide max-lg:before:text-gray-500">
                                    <a href="{{ route('submission.download', $submission) }}" target="_blank" aria-label="{{ Str::limit($submission->file_name, 25) }}, unduh file tugas akhir {{ $submission->user->name }}"
                                        class="inline-flex items-center gap-2 text-indigo-600 hover:text-indigo-700 text-sm max-lg:min-h-11 max-lg:max-w-full max-lg:break-all">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                            </path>
                                        </svg>
                                        {{ Str::limit($submission->file_name, 25) }}
                                    </a>
                                    <p class="text-xs text-gray-400 mt-1">{{ $submission->file_size_formatted }}</p>
                                </td>
                                <td data-label="Tanggal submit" class="px-4 py-3 max-lg:p-0 max-lg:col-start-1 max-lg:row-start-3 max-lg:before:content-[attr(data-label)] max-lg:before:block max-lg:before:text-[11px] max-lg:before:font-semibold max-lg:before:uppercase max-lg:before:tracking-wide max-lg:before:text-gray-500">
                                    <p class="text-sm text-gray-900">{{ $submission->created_at->format('d M Y') }}</p>
                                    <p class="text-xs text-gray-500">{{ $submission->created_at->format('H:i') }}</p>
                                    @if($submission->is_late)
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-700 mt-1">
                                            Terlambat
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 max-lg:p-0 max-lg:col-start-2 max-lg:row-start-1 max-lg:self-start max-lg:text-right">
                                    @if($submission->status === 'pending')
                                        <span
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                                            Pending
                                        </span>
                                    @elseif($submission->status === 'graded')
                                        <span
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                            Dinilai
                                        </span>
                                    @else
                                        <span
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-orange-100 text-orange-800">
                                            Revisi
                                        </span>
                                    @endif
                                </td>
                                <td data-label="Nilai" class="px-4 py-3 max-lg:p-0 max-lg:col-start-2 max-lg:row-start-3 max-lg:text-right max-lg:before:content-[attr(data-label)] max-lg:before:block max-lg:before:text-[11px] max-lg:before:font-semibold max-lg:before:uppercase max-lg:before:tracking-wide max-lg:before:text-gray-500">
                                    @if($submission->score !== null)
                                        <span
                                            class="text-lg font-bold {{ $submission->score >= 70 ? 'text-green-600' : 'text-red-600' }}">
                                            {{ number_format($submission->score, 0) }}
                                        </span>
                                    @else
                                        <span class="text-gray-400 text-sm">-</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right max-lg:p-0 max-lg:pt-3 max-lg:border-t max-lg:border-gray-100 max-lg:col-span-2 max-lg:row-start-4">
                                    <button wire:click="openGradingModal({{ $submission->id }})" wire:loading.attr="disabled"
                                        wire:target="openGradingModal({{ $submission->id }})" aria-label="Beri nilai tugas akhir {{ $submission->user->name }}"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 bg-indigo-600 text-white rounded-lg text-xs font-medium hover:bg-indigo-700 transition disabled:opacity-50 max-lg:justify-center max-lg:w-full max-lg:min-h-11 max-lg:text-sm">
                                        <span wire:loading.remove wire:target="openGradingModal({{ $submission->id }})">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                                </path>
                                            </svg>
                                        </span>
                                        <svg wire:loading wire:target="openGradingModal({{ $submission->id }})"
                                            class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor"
                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                        </svg>
                                        <span wire:loading.remove wire:target="openGradingModal({{ $submission->id }})">Beri
                                            Nilai</span>
                                        <span wire:loading
                                            wire:target="openGradingModal({{ $submission->id }})">Loading...</span>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Pagination --}}
            @if($submissions->hasPages())
                <div class="px-4 py-3 border-t border-gray-200">
                    {{ $submissions->links() }}
                </div>
            @endif
        </div>
    @else
        <div class="text-center py-12 bg-gray-50 rounded-lg">
            <svg class="w-16 h-16 mx-auto mb-4 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                </path>
            </svg>
            <h3 class="text-lg font-medium text-gray-900 mb-1">Belum Ada Submission</h3>
            <p class="text-gray-500 text-sm">Siswa belum ada yang mengumpulkan tugas akhir.</p>
        </div>
    @endif

    {{-- Grading Modal --}}
    @if($showGradingModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50" wire:click.self="closeGradingModal">
            <div class="bg-white rounded-xl shadow-xl w-full max-w-lg mx-4 max-h-[90vh] overflow-y-auto modal-hp max-lg:rounded-none">
                <div class="p-6">
                    <h3 class="text-lg font-bold text-gray-900 mb-4">Beri Nilai Submission</h3>

                    @php
                        $currentSubmission = \App\Models\Submission::with('user')->find($gradingSubmissionId);
                    @endphp

                    @if($currentSubmission)
                        <div class="bg-gray-50 rounded-lg p-3 mb-4">
                            <p class="text-sm font-medium text-gray-900">{{ $currentSubmission->user->name }}</p>
                            <p class="text-xs text-gray-500">{{ $currentSubmission->user->email }}</p>
                            <a href="{{ route('submission.download', $currentSubmission) }}" target="_blank"
                                class="inline-flex items-center gap-1 text-indigo-600 hover:text-indigo-700 text-sm mt-2">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                    </path>
                                </svg>
                                Download File
                            </a>
                            @if($currentSubmission->notes)
                                <div class="mt-2 pt-2 border-t border-gray-200">
                                    <p class="text-xs text-gray-500">Catatan Siswa:</p>
                                    <p class="text-sm text-gray-700">{{ $currentSubmission->notes }}</p>
                                </div>
                            @endif
                        </div>
                    @endif

                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Nilai (0-100)</label>
                            <input type="number" wire:model="gradingScore" min="0" max="100" step="0.5"
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                placeholder="Contoh: 85">
                            @error('gradingScore') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                            <select wire:model="gradingStatus"
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                                <option value="graded">Selesai Dinilai</option>
                                <option value="revision">Perlu Revisi</option>
                            </select>
                            @error('gradingStatus') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Feedback untuk Siswa</label>
                            <textarea wire:model="gradingFeedback" rows="4"
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                placeholder="Berikan feedback atau catatan untuk siswa..."></textarea>
                            @error('gradingFeedback') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="flex justify-end gap-3 mt-6 pt-4 border-t modal-hp-foot">
                        <button wire:click="closeGradingModal"
                            class="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg text-sm font-medium hover:bg-gray-200 transition">
                            Batal
                        </button>
                        <button wire:click="saveGrading"
                            class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700 transition">
                            Simpan Nilai
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>