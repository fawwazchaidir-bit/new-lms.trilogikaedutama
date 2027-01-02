<div x-data class="py-6">
    {{-- Flash Messages with auto-dismiss --}}
    @if (session()->has('success'))
        <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 5000)"
            x-transition:leave="transition ease-in duration-300"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 -translate-y-2"
            class="mb-4 p-4 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl text-sm flex items-center gap-2">
            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span class="flex-1">{{ session('success') }}</span>
            <button @click="show = false" class="p-0.5 hover:bg-emerald-100 rounded">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    @endif
    @if (session()->has('error'))
        <div x-data="{ show: true }" x-show="show"
            class="mb-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl text-sm flex items-center gap-2">
            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span class="flex-1">{{ session('error') }}</span>
            <button @click="show = false" class="p-0.5 hover:bg-red-100 rounded">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    @endif

    {{-- Header --}}
    <div class="mb-6">
        <h1 class="text-base font-bold text-gray-900">Manual Enrollment</h1>
        <p class="text-sm text-gray-500 mt-1">Daftarkan user ke kursus secara manual jika terjadi kesalahan sistem</p>
    </div>

    {{-- Stats Cards --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-xl border border-gray-100 p-4 shadow-sm">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Total Enrollment</p>
            <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($stats['total']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-emerald-100 p-4 shadow-sm">
            <p class="text-xs text-emerald-500 uppercase tracking-wide">Aktif</p>
            <p class="text-2xl font-bold text-emerald-600 mt-1">{{ number_format($stats['active']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-blue-100 p-4 shadow-sm">
            <p class="text-xs text-blue-500 uppercase tracking-wide">Selesai</p>
            <p class="text-2xl font-bold text-blue-600 mt-1">{{ number_format($stats['completed']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 p-4 shadow-sm">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Dibatalkan</p>
            <p class="text-2xl font-bold text-gray-600 mt-1">{{ number_format($stats['cancelled']) }}</p>
        </div>
    </div>

    {{-- ==================== ENROLLMENT FORM ==================== --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-6 mb-6">
        <h2 class="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
            <svg class="w-5 h-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
            </svg>
            Daftarkan User ke Kursus
        </h2>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            {{-- User Search --}}
            <div class="relative" @click.away="$wire.showUserDropdown = false">
                <label class="block text-sm font-medium text-gray-700 mb-1">Cari User <span class="text-red-500">*</span></label>
                @if($selectedUserId)
                    <div class="flex items-center gap-2 px-4 py-2.5 bg-indigo-50 border border-indigo-200 rounded-lg">
                        <svg class="w-4 h-4 text-indigo-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                        </svg>
                        <span class="text-sm text-indigo-800 font-medium flex-1">{{ $selectedUserName }}</span>
                        <button wire:click="clearUser" class="p-0.5 hover:bg-indigo-100 rounded transition-colors" title="Hapus pilihan">
                            <svg class="w-4 h-4 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                @else
                    <div class="relative">
                        <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <input wire:model.live.debounce.300ms="searchUser" type="search" name="cari-pengguna-enrollment" autocomplete="off" autocapitalize="none" spellcheck="false" data-lpignore="true" data-1p-ignore data-bwignore placeholder="Ketik nama atau email user (min. 2 karakter)..."
                            class="w-full pl-10 pr-10 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none transition-all">
                        {{-- Loading indicator --}}
                        <div wire:loading wire:target="searchUser" class="absolute right-3 top-1/2 -translate-y-1/2">
                            <svg class="animate-spin w-4 h-4 text-indigo-400" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                        </div>
                    </div>

                    {{-- User Dropdown --}}
                    @if($showUserDropdown && $userResults->count() > 0)
                        <div class="absolute z-20 w-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-48 overflow-y-auto">
                            @foreach($userResults as $user)
                                <button wire:click="selectUser({{ $user->id }})" type="button"
                                    class="w-full flex items-center gap-3 px-4 py-2.5 hover:bg-indigo-50 transition-colors text-left">
                                    <div class="w-8 h-8 bg-gray-200 rounded-full flex items-center justify-center text-gray-600 text-xs font-bold flex-shrink-0">
                                        {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-gray-900">{{ $user->name }}</p>
                                        <p class="text-xs text-gray-500">{{ $user->email }}</p>
                                    </div>
                                </button>
                            @endforeach
                        </div>
                    @elseif($showUserDropdown && strlen($searchUser) >= 2)
                        <div class="absolute z-20 w-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg p-4 text-center">
                            <p class="text-sm text-gray-400">User tidak ditemukan</p>
                        </div>
                    @endif
                @endif
                @error('selectedUserId') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
            </div>

            {{-- Course Search --}}
            <div class="relative" @click.away="$wire.showCourseDropdown = false">
                <label class="block text-sm font-medium text-gray-700 mb-1">Cari Kursus <span class="text-red-500">*</span></label>
                @if($selectedCourseId)
                    <div class="flex items-center gap-2 px-4 py-2.5 bg-emerald-50 border border-emerald-200 rounded-lg">
                        <svg class="w-4 h-4 text-emerald-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                        </svg>
                        <span class="text-sm text-emerald-800 font-medium flex-1">{{ $selectedCourseName }}</span>
                        <button wire:click="clearCourse" class="p-0.5 hover:bg-emerald-100 rounded transition-colors" title="Hapus pilihan">
                            <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                @else
                    <div class="relative">
                        <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <input wire:model.live.debounce.300ms="searchCourse" type="search" name="cari-kursus-enrollment" autocomplete="off" autocapitalize="none" spellcheck="false"
                            placeholder="{{ $selectedUserId ? 'Ketik judul kursus (min. 2 karakter)...' : 'Pilih user terlebih dahulu' }}"
                            {{ !$selectedUserId ? 'disabled' : '' }}
                            class="w-full pl-10 pr-10 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none transition-all disabled:opacity-50 disabled:cursor-not-allowed">
                        {{-- Loading indicator --}}
                        <div wire:loading wire:target="searchCourse" class="absolute right-3 top-1/2 -translate-y-1/2">
                            <svg class="animate-spin w-4 h-4 text-emerald-400" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                        </div>
                    </div>

                    {{-- Course Dropdown --}}
                    @if($showCourseDropdown && $courseResults->count() > 0)
                        <div class="absolute z-20 w-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-48 overflow-y-auto">
                            @foreach($courseResults as $course)
                                <button wire:click="selectCourse({{ $course->id }})" type="button"
                                    class="w-full flex items-center justify-between gap-3 px-4 py-2.5 hover:bg-emerald-50 transition-colors text-left">
                                    <div class="flex items-center gap-2">
                                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                                        </svg>
                                        <span class="text-sm font-medium text-gray-900">{{ $course->title }}</span>
                                    </div>
                                    @if($course->price > 0)
                                        <span class="text-xs text-gray-400">Rp {{ number_format($course->price, 0, ',', '.') }}</span>
                                    @else
                                        <span class="text-xs text-emerald-500 font-medium">Gratis</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    @elseif($showCourseDropdown && strlen($searchCourse) >= 2)
                        <div class="absolute z-20 w-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg p-4 text-center">
                            <p class="text-sm text-gray-400">
                                {{ $selectedUserId ? 'Kursus tidak ditemukan atau user sudah terdaftar di semua kursus' : 'Kursus tidak ditemukan' }}
                            </p>
                        </div>
                    @endif
                @endif
                @error('selectedCourseId') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
            </div>

            {{-- Reason --}}
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Alasan Enrollment <span class="text-red-500">*</span></label>
                <textarea wire:model="reason" rows="2"
                    class="w-full px-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none resize-none transition-all"
                    placeholder="Contoh: Pembayaran berhasil di main site tapi enrollment gagal tersinkron..."></textarea>
                @error('reason') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
            </div>

            {{-- Paket E (E17): batas akses --}}
            <div class="md:col-span-2" data-expires-on>
                <label class="block text-sm font-medium text-gray-700 mb-1">Akses berlaku sampai (opsional)</label>
                <input type="date" wire:model="expiresOn"
                    class="px-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none transition-all">
                <p class="text-xs text-gray-500 mt-1">Kosongkan untuk akses tanpa batas waktu (bawaan pendaftaran manual).</p>
                @error('expiresOn') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
            </div>
        </div>

        {{-- Preview & Submit --}}
        @if($selectedUserId && $selectedCourseId)
            <div class="mt-4 p-4 bg-indigo-50/50 border border-indigo-100 rounded-xl">
                <p class="text-xs text-indigo-500 uppercase tracking-wide font-semibold mb-2">Preview Enrollment</p>
                <div class="flex flex-col sm:flex-row sm:items-center gap-2 text-sm">
                    <div class="flex items-center gap-2">
                        <div class="w-6 h-6 bg-indigo-200 rounded-full flex items-center justify-center text-indigo-700 text-[10px] font-bold">
                            {{ mb_strtoupper(mb_substr($selectedUserName, 0, 1)) }}
                        </div>
                        <span class="font-medium text-gray-900">{{ $selectedUserName }}</span>
                    </div>
                    <svg class="w-4 h-4 text-gray-400 hidden sm:block" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                    </svg>
                    <span class="text-gray-400 sm:hidden">→</span>
                    <div class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                        </svg>
                        <span class="font-medium text-gray-900">{{ $selectedCourseName }}</span>
                    </div>
                </div>
            </div>
        @endif

        <div class="flex justify-end mt-4">
            <button wire:click="enroll"
                wire:confirm="Yakin ingin mendaftarkan {{ $selectedUserName }} ke kursus {{ $selectedCourseName }}?"
                wire:loading.attr="disabled"
                @if(!$selectedUserId || !$selectedCourseId) disabled @endif
                class="inline-flex items-center gap-2 px-5 py-2.5 bg-secondary text-white text-sm font-medium rounded-lg hover:bg-indigo-700 focus:ring-2 focus:ring-indigo-200 transition-all disabled:opacity-40 disabled:cursor-not-allowed max-lg:min-h-11">
                <svg wire:loading.remove wire:target="enroll" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
                </svg>
                <svg wire:loading wire:target="enroll" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
                <span wire:loading.remove wire:target="enroll">Enroll Sekarang</span>
                <span wire:loading wire:target="enroll">Memproses...</span>
            </button>
        </div>
    </div>

    {{-- ==================== ENROLLMENT TABLE ==================== --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        {{-- Table Header --}}
        <div class="p-4 border-b border-gray-100">
            <h2 class="text-lg font-bold text-gray-900 mb-3">Daftar Enrollment</h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                {{-- Search --}}
                <div class="md:col-span-2">
                    <div class="relative">
                        <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <input wire:model.live.debounce.300ms="search" type="search" name="cari-enrollment" autocomplete="off" autocapitalize="none" spellcheck="false" data-lpignore="true" data-1p-ignore data-bwignore placeholder="Cari nama user, email, atau judul kursus..."
                            class="w-full pl-10 pr-10 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none transition-all">
                        <div wire:loading wire:target="search" class="absolute right-3 top-1/2 -translate-y-1/2">
                            <svg class="animate-spin w-4 h-4 text-gray-400" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                        </div>
                    </div>
                </div>

                {{-- Course Filter (Searchable) --}}
                <div class="relative" @click.away="$wire.showCourseFilterDropdown = false">
                    @if($selectedCourseFilterId)
                        <div class="flex items-center gap-2 px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg">
                            <span class="text-sm text-gray-700 flex-1 truncate">{{ $selectedCourseFilterName }}</span>
                            <button wire:click="clearCourseFilter" class="p-0.5 hover:bg-gray-200 rounded transition-colors flex-shrink-0" title="Hapus filter">
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>
                    @else
                        <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                        </svg>
                        <input wire:model.live.debounce.300ms="searchCourseFilter" type="search" name="cari-kursus-filter" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="Filter kursus..."
                            class="w-full pl-10 pr-10 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none transition-all">
                        <div wire:loading wire:target="searchCourseFilter" class="absolute right-3 top-1/2 -translate-y-1/2">
                            <svg class="animate-spin w-4 h-4 text-gray-400" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                        </div>

                        {{-- Course Filter Dropdown --}}
                        @if($showCourseFilterDropdown && $courseFilterResults->count() > 0)
                            <div class="absolute z-20 w-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-48 overflow-y-auto">
                                @foreach($courseFilterResults as $course)
                                    <button wire:click="selectCourseFilter({{ $course->id }})" type="button"
                                        class="w-full flex items-center gap-2 px-4 py-2.5 hover:bg-gray-50 transition-colors text-left">
                                        <span class="text-sm text-gray-700">{{ $course->title }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @elseif($showCourseFilterDropdown && strlen($searchCourseFilter) >= 2)
                            <div class="absolute z-20 w-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg p-3 text-center">
                                <p class="text-xs text-gray-400">Kursus tidak ditemukan</p>
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        </div>

        {{-- Table --}}
        {{-- L-16d (3): di bawah lg tabel yang SAMA (satu loop, satu DOM) tampil sebagai kartu lewat utilitas max-lg: saja; editor batas akses sebaris
             tetap satu-satunya (tidak ada salinan kedua). Kartu = baris tabel: tidak ada kolom atau tombol baru, kueri dan aksi Livewire tidak berubah. --}}
        <div class="overflow-x-auto max-lg:overflow-visible max-lg:p-3 max-lg:bg-gray-50">
            <table class="w-full text-sm max-lg:block">
                <thead class="max-lg:hidden">
                    <tr class="bg-gray-50 border-b border-gray-100">
                        <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">User</th>
                        <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Kursus</th>
                        <th class="text-center px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Status</th>
                        <th class="text-center px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Tanggal Enroll</th>
                        <th class="text-center px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Akses s.d.</th>
                        <th class="text-center px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50 max-lg:block max-lg:divide-y-0 max-lg:space-y-3">
                    @forelse($enrollments as $enrollment)
                        <tr class="hover:bg-gray-50/50 transition-colors max-lg:grid max-lg:grid-cols-[1fr_auto] max-lg:gap-x-3 max-lg:gap-y-2 max-lg:p-4 max-lg:bg-white max-lg:rounded-xl max-lg:border max-lg:border-gray-100 max-lg:shadow-sm" wire:key="enroll-{{ $enrollment->id }}">
                            {{-- User --}}
                            <td class="px-4 py-3 max-lg:p-0 max-lg:col-span-2 max-lg:row-start-1 max-lg:min-w-0">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 bg-gray-200 rounded-full flex items-center justify-center text-gray-600 text-xs font-bold flex-shrink-0">
                                        {{ mb_strtoupper(mb_substr($enrollment->user->name ?? '?', 0, 1)) }}
                                    </div>
                                    <div class="max-lg:min-w-0">
                                        <p class="font-medium text-gray-900 text-sm">{{ $enrollment->user->name ?? '-' }}</p>
                                        <p class="text-xs text-gray-400 max-lg:break-all">{{ $enrollment->user->email ?? '' }}</p>
                                    </div>
                                </div>
                            </td>

                            {{-- Course --}}
                            <td data-label="Kursus" class="px-4 py-3 max-lg:p-0 max-lg:col-span-2 max-lg:row-start-2 max-lg:min-w-0 max-lg:before:content-[attr(data-label)] max-lg:before:block max-lg:before:text-[11px] max-lg:before:font-semibold max-lg:before:uppercase max-lg:before:tracking-wide max-lg:before:text-gray-500">
                                <span class="text-gray-700 text-sm">{{ Str::limit($enrollment->course->title ?? '-', 40) }}</span>
                            </td>

                            {{-- Status --}}
                            <td data-label="Status" class="px-4 py-3 text-center max-lg:p-0 max-lg:text-left max-lg:col-start-1 max-lg:row-start-3 max-lg:before:content-[attr(data-label)] max-lg:before:block max-lg:before:text-[11px] max-lg:before:font-semibold max-lg:before:uppercase max-lg:before:tracking-wide max-lg:before:text-gray-500">
                                @php
                                    $statusConfig = match($enrollment->status) {
                                        'active' => ['bg' => 'bg-emerald-100', 'text' => 'text-emerald-700', 'label' => 'Aktif'],
                                        'completed' => ['bg' => 'bg-blue-100', 'text' => 'text-blue-700', 'label' => 'Selesai'],
                                        'cancelled' => ['bg' => 'bg-gray-100', 'text' => 'text-gray-700', 'label' => 'Dibatalkan'],
                                        default => ['bg' => 'bg-gray-100', 'text' => 'text-gray-700', 'label' => ucfirst($enrollment->status)],
                                    };
                                @endphp
                                <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $statusConfig['bg'] }} {{ $statusConfig['text'] }}">
                                    {{ $statusConfig['label'] }}
                                </span>
                            </td>

                            {{-- Date --}}
                            <td data-label="Tanggal enroll" class="px-4 py-3 text-center max-lg:p-0 max-lg:text-right max-lg:col-start-2 max-lg:row-start-3 max-lg:before:content-[attr(data-label)] max-lg:before:block max-lg:before:text-[11px] max-lg:before:font-semibold max-lg:before:uppercase max-lg:before:tracking-wide max-lg:before:text-gray-500">
                                <p class="text-xs text-gray-500">{{ $enrollment->enrolled_at?->timezone('Asia/Jakarta')->format('d M Y') ?? '-' }}</p>
                                <p class="text-[10px] text-gray-400">{{ $enrollment->enrolled_at?->timezone('Asia/Jakarta')->format('H:i') ?? '' }}</p>
                            </td>

                            {{-- Paket E (E17): batas akses, bisa diubah admin --}}
                            <td data-label="Akses s.d." class="px-4 py-3 text-center max-lg:p-0 max-lg:text-left max-lg:col-span-2 max-lg:row-start-4 max-lg:before:content-[attr(data-label)] max-lg:before:block max-lg:before:text-[11px] max-lg:before:font-semibold max-lg:before:uppercase max-lg:before:tracking-wide max-lg:before:text-gray-500" data-enrollment-expiry>
                                @if($editingExpiryId === $enrollment->id)
                                    <div class="flex flex-col items-center gap-1.5 max-lg:items-stretch">
                                        <input type="date" wire:model="editingExpiryDate"
                                            class="px-2 py-1 text-xs bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 outline-none max-lg:min-h-11">
                                        @error('editingExpiryDate') <span class="text-xs text-red-500">{{ $message }}</span> @enderror
                                        <p class="text-[10px] text-gray-400">Kosong = tanpa batas. Tanggal lampau = langsung berakhir.</p>
                                        <div class="flex gap-2">
                                            <button wire:click="saveExpiry" class="px-2.5 py-1 text-xs font-semibold text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 max-lg:min-h-11 max-lg:px-4">Simpan</button>
                                            <button wire:click="cancelEditExpiry" class="px-2.5 py-1 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 max-lg:min-h-11 max-lg:px-4">Batal</button>
                                        </div>
                                    </div>
                                @else
                                    @if($enrollment->expires_at)
                                        <p class="text-xs {{ $enrollment->isExpired() ? 'text-red-600 font-semibold' : 'text-gray-500' }}">
                                            {{ $enrollment->expires_at->timezone('Asia/Jakarta')->format('d M Y') }}{{ $enrollment->isExpired() ? ' (habis)' : '' }}
                                        </p>
                                    @else
                                        <p class="text-xs text-gray-400">Tanpa batas</p>
                                    @endif
                                    <button wire:click="startEditExpiry({{ $enrollment->id }})" aria-label="Ubah batas akses {{ $enrollment->user->name ?? '' }}" class="mt-1 text-[11px] font-semibold text-indigo-600 hover:text-indigo-800 max-lg:mt-0 max-lg:inline-flex max-lg:items-center max-lg:min-h-11 max-lg:px-3 max-lg:text-sm max-lg:bg-gray-50 max-lg:rounded-lg">Ubah</button>
                                @endif
                            </td>

                            {{-- Actions --}}
                            <td class="px-4 py-3 text-center max-lg:p-0 max-lg:pt-3 max-lg:text-left max-lg:border-t max-lg:border-gray-100 max-lg:col-span-2 max-lg:row-start-5">
                                <button wire:click="removeEnrollment({{ $enrollment->id }})"
                                    wire:confirm="Yakin ingin menghapus enrollment {{ $enrollment->user->name ?? '' }} dari kursus {{ $enrollment->course->title ?? '' }}?"
                                    title="Hapus Enrollment" aria-label="Hapus enrollment {{ $enrollment->user->name ?? '' }}"
                                    class="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:gap-1.5 max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:bg-gray-50 max-lg:text-gray-600">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                    </svg>
                                    <span class="hidden max-lg:inline text-sm font-medium">Hapus</span>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr class="max-lg:block">
                            <td colspan="6" class="px-4 py-12 text-center max-lg:block max-lg:bg-white max-lg:rounded-xl max-lg:border max-lg:border-gray-100">
                                <svg class="w-12 h-12 text-gray-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                                </svg>
                                <p class="text-gray-400 text-sm">Tidak ada enrollment ditemukan</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if($enrollments->hasPages())
            <div class="px-4 py-3 border-t border-gray-100">
                {{ $enrollments->links() }}
            </div>
        @endif
    </div>
</div>
