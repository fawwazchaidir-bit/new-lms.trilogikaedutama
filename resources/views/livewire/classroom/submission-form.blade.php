<div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
    {{-- Header --}}
    <div class="bg-gradient-to-r from-indigo-600 to-purple-600 px-5 py-4">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 bg-white/20 rounded-lg flex items-center justify-center">
                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
            </div>
            <div>
                <h3 class="text-lg font-bold text-white">Tugas Akhir</h3>
                <p class="text-sm text-white/80">Final Assignment</p>
            </div>
        </div>
    </div>

    {{-- Flash Messages --}}
    @if (session()->has('success'))
        <div class="mx-5 mt-4 p-3 bg-green-100 text-green-700 rounded-lg text-sm">
            {{ session('success') }}
        </div>
    @endif
    @if (session()->has('error'))
        <div class="mx-5 mt-4 p-3 bg-red-100 text-red-700 rounded-lg text-sm">
            {{ session('error') }}
        </div>
    @endif

    <div class="p-5">
        {{-- Deadline Info --}}
        @php
            $deadline = $course->getUserSubmissionDeadline(auth()->id());
            $isExpired = $course->isSubmissionExpiredForUser(auth()->id());
        @endphp

        @if($deadline)
        <div class="flex items-center gap-3 p-3 rounded-lg mb-4 {{ $isExpired ? 'bg-red-50 border border-red-200' : 'bg-blue-50 border border-blue-200' }}">
            <svg class="w-5 h-5 {{ $isExpired ? 'text-red-500' : 'text-blue-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
            <div>
                <p class="text-sm font-medium {{ $isExpired ? 'text-red-700' : 'text-blue-700' }}">
                    Batas Waktu: {{ $deadline->format('d M Y, H:i') }} WIB
                </p>
                @if($isExpired)
                    <p class="text-xs text-red-600 mt-0.5">⚠️ Batas waktu pengumpulan sudah lewat.</p>
                @else
                    <p class="text-xs text-blue-600 mt-0.5">Sisa waktu: {{ $deadline->diffForHumans() }}</p>
                @endif
            </div>
        </div>
        @endif

        {{-- Instructions --}}
        @if($course->submission_instructions)
        <div class="bg-gray-50 rounded-lg p-4 mb-4">
            <p class="text-sm font-medium text-gray-700 mb-2">Instruksi:</p>
            <div class="text-sm text-gray-600 prose prose-sm max-w-none">
                {!! nl2br(e($course->submission_instructions)) !!}
            </div>
        </div>
        @endif

        {{-- Current Submission Status --}}
        @if($submission)
        <div class="border border-gray-200 rounded-lg p-4 mb-4">
            <div class="flex items-start justify-between">
                <div class="flex-1">
                    <p class="text-sm font-medium text-gray-900 mb-1">Submission Terakhir</p>
                    <div class="flex items-center gap-2 mb-2">
                        <a href="{{ route('submission.download', $submission) }}" target="_blank" 
                           class="inline-flex items-center gap-1.5 text-indigo-600 hover:text-indigo-700 text-sm font-medium">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                            {{ $submission->file_name }}
                        </a>
                        <span class="text-xs text-gray-400">({{ $submission->file_size_formatted }})</span>
                    </div>
                    <p class="text-xs text-gray-500">
                        Dikumpulkan: {{ $submission->created_at->format('d M Y, H:i') }}
                        @if($submission->is_late)
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-red-100 text-red-700 ml-1">Terlambat</span>
                        @endif
                    </p>
                </div>
                <div class="text-right">
                    @if($submission->status === 'pending')
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                            <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            Menunggu Penilaian
                        </span>
                    @elseif($submission->status === 'graded')
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800">
                            <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                            </svg>
                            Sudah Dinilai
                        </span>
                    @else
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-orange-100 text-orange-800">
                            <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                            </svg>
                            Perlu Revisi
                        </span>
                    @endif
                </div>
            </div>

            {{-- Score & Feedback --}}
            @if($submission->status === 'graded' || $submission->status === 'revision')
            <div class="mt-4 pt-4 border-t border-gray-200">
                @if($submission->score !== null)
                <div class="flex items-center gap-3 mb-3">
                    <p class="text-sm text-gray-500">Nilai:</p>
                    <span class="text-2xl font-bold {{ $submission->score >= 70 ? 'text-green-600' : 'text-red-600' }}">
                        {{ number_format($submission->score, 0) }}
                    </span>
                    <span class="text-sm text-gray-400">/ 100</span>
                </div>
                @endif
                @if($submission->feedback)
                <div class="bg-gray-50 rounded-lg p-3">
                    <p class="text-xs font-medium text-gray-500 mb-1">Feedback dari Pengajar:</p>
                    <p class="text-sm text-gray-700">{{ $submission->feedback }}</p>
                </div>
                @endif
            </div>
            @endif
        </div>

        {{-- Resubmit button if revision needed --}}
        @if($submission->status === 'revision')
        <div class="mt-4 p-4 bg-orange-50 border-2 border-orange-300 rounded-lg">
            <div class="flex items-center gap-2 text-orange-700 mb-3">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                </svg>
                <span class="font-semibold">Revisi Diperlukan</span>
            </div>
            <p class="text-sm text-orange-600 mb-3">Silakan upload ulang tugas Anda sesuai feedback di atas.</p>
            <button wire:click="toggleForm" class="w-full py-3 bg-orange-500 text-white rounded-lg font-bold hover:bg-orange-600 transition flex items-center justify-center gap-2 shadow-lg">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path>
                </svg>
                Upload Revisi Sekarang
            </button>
        </div>
        @elseif($submission->status === 'pending')
        <button wire:click="toggleForm" class="w-full py-3 bg-gray-600 text-white rounded-lg font-medium hover:bg-gray-700 transition flex items-center justify-center gap-2 mt-4">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
            </svg>
            Ganti File (Upload Ulang)
        </button>
        @endif

        @else
        {{-- No submission yet --}}
        <button wire:click="toggleForm" class="w-full py-3 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition flex items-center justify-center gap-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path>
            </svg>
            Kumpulkan Tugas Akhir
        </button>
        @endif

        {{-- Upload Form --}}
        @if($showForm)
        <div class="mt-4 border border-gray-200 rounded-lg p-4 bg-gray-50">
            <form wire:submit="submit">
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Upload File</label>
                    <div class="border-2 border-dashed border-gray-300 rounded-lg p-6 text-center hover:border-indigo-400 transition cursor-pointer"
                         x-data="{ dragging: false }"
                         x-on:dragover.prevent="dragging = true"
                         x-on:dragleave.prevent="dragging = false"
                         x-on:drop.prevent="dragging = false; $refs.fileInput.files = $event.dataTransfer.files; $refs.fileInput.dispatchEvent(new Event('change'));"
                         :class="{ 'border-indigo-400 bg-indigo-50': dragging }">
                        <input type="file" wire:model="file" class="hidden" x-ref="fileInput" id="file-upload" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.zip,.rar,.jpg,.jpeg,.png">
                        <label for="file-upload" class="cursor-pointer">
                            <svg class="w-10 h-10 mx-auto mb-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path>
                            </svg>
                            <p class="text-sm text-gray-600 mb-1">
                                <span class="text-indigo-600 font-medium hover:text-indigo-700">Klik untuk upload</span>
                                atau drag & drop
                            </p>
                            <p class="text-xs text-gray-400">Maksimal 10MB. Format: PDF, Word, Excel, PowerPoint, ZIP/RAR, JPG/PNG.</p>
                        </label>
                    </div>
                    
                    @if($file)
                    <div class="mt-3 flex items-center gap-2 p-2 bg-green-50 border border-green-200 rounded-lg">
                        <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <span class="text-sm text-green-700">{{ $file->getClientOriginalName() }}</span>
                    </div>
                    @endif
                    
                    <div wire:loading wire:target="file" class="mt-3 flex items-center gap-2 text-indigo-600">
                        <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>
                        <span class="text-sm">Mengupload file...</span>
                    </div>
                    
                    @error('file') <p class="text-red-500 text-xs mt-2">{{ $message }}</p> @enderror
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Catatan (Opsional)</label>
                    <textarea wire:model="notes" rows="3" 
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                        placeholder="Tambahkan catatan untuk pengajar..."></textarea>
                    @error('notes') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>

                <div class="flex gap-3">
                    <button type="button" wire:click="toggleForm" class="flex-1 py-2.5 bg-gray-200 text-gray-700 rounded-lg font-medium hover:bg-gray-300 transition">
                        Batal
                    </button>
                    <button type="submit" 
                        class="flex-1 py-2.5 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2"
                        wire:loading.attr="disabled"
                        wire:target="submit">
                        <span wire:loading.remove wire:target="submit">Kumpulkan</span>
                        <span wire:loading wire:target="submit" class="flex items-center gap-2">
                            <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            Menyimpan...
                        </span>
                    </button>
                </div>
            </form>
        </div>
        @endif
    </div>
</div>
