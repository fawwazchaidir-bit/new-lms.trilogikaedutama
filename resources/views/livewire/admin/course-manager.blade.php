<div class="py-6">
    <!-- Header -->
    <div class="flex items-center justify-between mb-8 max-lg:flex-wrap max-lg:gap-3">
        <div>
            <h1 class="text-base font-bold text-gray-900">Manajemen Kursus</h1>
            <p class="text-gray-500 text-sm mt-1">Kelola kursus, konten, dan kurikulum Anda</p>
        </div>
        {{-- L-13a (U2): hanya admin yang membuat kursus; instruktur mengelola kursus yang ditugaskan kepadanya. --}}
        @can('kursus.buat')
        <button wire:click="create()" style="display: inline-flex;"
            class="items-center px-5 py-2.5 bg-secondary hover:bg-indigo-700 text-white font-semibold rounded-lg shadow-lg transition-all duration-200">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
            </svg> Tambah Kursus
        </button>
        @endcan
    </div>

    <!-- Alert -->
    @if(session()->has('success'))
        <div
            class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl mb-6 flex items-center gap-3 animate-fade-in">
            <div class="w-8 h-8 bg-emerald-100 rounded-full flex items-center justify-center flex-shrink-0">
                <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                </svg>
            </div>
            <p class="font-medium">{{ session('success') }}</p>
        </div>
    @endif

    <!-- Filters Card -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 mb-6">
        <div class="p-5 flex flex-wrap gap-4 items-center">
            <!-- Search -->
            <div class="relative flex-1 min-w-[min(280px,100%)]">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                    <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </div>
                <input wire:model.live.debounce.300ms="search" type="search" name="cari-kursus" autocomplete="off" autocapitalize="none" spellcheck="false"
                    class="w-full pl-11 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                    placeholder="Cari kursus berdasarkan judul...">
            </div>
            <!-- Status Filter -->
            <div class="min-w-[180px]">
                <select wire:model.live="statusFilter"
                    class="w-full py-3 px-4 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer">
                    <option value="">Semua Status</option>
                    <option value="published">Dipublikasikan</option>
                    <option value="draft">Draf</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Table Card -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-100">
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider max-lg:sticky max-lg:left-0 max-lg:z-[1] max-lg:bg-gray-50 max-lg:shadow-[2px_0_4px_-2px_rgba(0,0,0,0.15)] max-lg:px-3">Kursus
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                            Kategori</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider">
                            Peserta
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Harga
                        </th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider">
                            Status</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider">
                            Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($courses as $course)
                        <tr wire:key="course-{{ $course->id }}" class="hover:bg-gray-50/50 transition-colors duration-150">
                            <!-- Course Info (L-16d: di bawah lg kolom ini menempel di kiri saat tabel digulir; sampul ditumpuk di atas judul, bukan disembunyikan) -->
                            <td class="px-6 py-4 max-lg:sticky max-lg:left-0 max-lg:z-[1] max-lg:bg-white max-lg:shadow-[2px_0_4px_-2px_rgba(0,0,0,0.15)] max-lg:px-3">
                                <div class="flex items-center gap-4 max-lg:flex-col max-lg:items-start max-lg:gap-2">
                                    @if($course->thumbnail)
                                        <img src="{{ Storage::url($course->thumbnail) }}"
                                            class="w-20 h-12 object-cover rounded-lg shadow-sm ring-1 ring-gray-100">
                                    @else
                                        <div
                                            class="w-20 h-12 bg-gradient-to-br from-gray-100 to-gray-200 rounded-lg flex items-center justify-center">
                                            <svg class="w-6 h-6 text-gray-400" fill="none" stroke="currentColor"
                                                viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z">
                                                </path>
                                            </svg>
                                        </div>
                                    @endif
                                    <div class="max-lg:min-w-0 max-lg:max-w-[8rem]">
                                        <button wire:click="edit({{ $course->id }})"
                                            class="font-semibold text-gray-900 hover:text-indigo-600 truncate max-w-[300px] max-lg:max-w-full max-lg:whitespace-normal max-lg:line-clamp-2 max-lg:break-words block transition-colors duration-150 cursor-pointer text-left">
                                            {{ $course->title }}
                                        </button>
                                        <p class="text-xs text-gray-500 mt-0.5 flex flex-wrap items-center">
                                            <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z">
                                                </path>
                                            </svg> {{ $course->instructor->name ?? 'Unknown' }}
                                            {{-- L-13b (3.7): kursus instruktur nonaktif tetap tayang; admin diberi penanda untuk memindahkannya. --}}
                                            @can('kursus.atur-harga')
                                                @if(\App\Support\AkunNonaktif::nonaktif($course->instructor))
                                                    <span class="ml-2 inline-flex items-center px-2 py-0.5 rounded-lg text-xs font-semibold bg-gray-100 text-gray-500 whitespace-nowrap" data-instruktur-nonaktif>Instruktur nonaktif</span>
                                                @endif
                                            @endcan
                                        </p>
                                        {{-- Di HP kolom Aksi ada 3,9 lebar layar jauhnya: pintu masuk ke Kurikulum (pekerjaan harian instruktur) ikut kolom pertama yang menempel. Tautan yang sama dengan kolom Aksi, tanpa kondisi baru; tersembunyi di desktop. --}}
                                        <a href="{{ route('admin.courses.curriculum', $course->id) }}" aria-label="Kurikulum: {{ $course->title }}"
                                            class="hidden max-lg:inline-flex max-lg:items-center max-lg:min-h-11 text-sm font-semibold text-emerald-700 hover:text-emerald-800">Kurikulum</a>
                                    </div>
                                </div>
                            </td>
                            <!-- Category -->
                            <td class="px-6 py-4">
                                <span
                                    class="inline-flex items-center px-3 py-1.5 bg-indigo-50 text-indigo-700 rounded-lg text-xs font-semibold">
                                    <svg class="w-3 h-3 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z">
                                        </path>
                                    </svg>
                                    {{ $course->category->name ?? '-' }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <button wire:click="viewStudents({{ $course->id }})"
                                    class="inline-flex items-center gap-1 font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 px-2 py-1 rounded-md transition-colors cursor-pointer"
                                    title="View Enrolled Students">
                                    <svg class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z">
                                        </path>
                                    </svg>
                                    {{ $course->enrollments_count }}
                                </button>
                            </td>
                            <!-- Price -->
                            <td class="px-6 py-4">
                                <span class="font-bold text-gray-900">Rp
                                    {{ number_format($course->price, 0, ',', '.') }}</span>
                            </td>
                            <!-- Status -->
                            <td class="px-6 py-4 text-center">
                                @can('kursus.atur-harga', $course)
                                    <button wire:click="toggleStatus({{ $course->id }})"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold transition-all duration-200 {{ $course->status == 'published' ? 'bg-emerald-100 text-emerald-700 hover:bg-emerald-200' : 'bg-amber-100 text-amber-700 hover:bg-amber-200' }}">
                                        @if($course->status == 'published')
                                            <span class="w-2 h-2 bg-emerald-500 rounded-full animate-pulse"></span>
                                        @else
                                            <span class="w-2 h-2 bg-amber-500 rounded-full"></span>
                                        @endif
                                        {{ ucfirst($course->status) }}
                                    </button>
                                @else
                                    <span
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold {{ $course->status == 'published' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                                        @if($course->status == 'published')
                                            <span class="w-2 h-2 bg-emerald-500 rounded-full animate-pulse"></span>
                                        @else
                                            <span class="w-2 h-2 bg-amber-500 rounded-full"></span>
                                        @endif
                                        {{ $course->status == 'published' ? 'Terbit' : 'Menunggu Approval' }}
                                    </span>
                                @endcan
                            </td>
                            <!-- Actions -->
                            <td class="px-6 py-4">
                                <div style="display: flex; align-items: center; justify-content: center; gap: 0.25rem;">
                                    <a href="{{ route('admin.courses.curriculum', $course->id) }}"
                                        style="display: flex; width: 2.25rem; height: 2.25rem; align-items: center; justify-content: center; border-radius: 0.5rem; color: #6b7280; cursor: pointer; transition: all 0.2s; text-decoration: none;"
                                        onmouseover="this.style.color='#059669'; this.style.background='#d1fae5';"
                                        onmouseout="this.style.color='#6b7280'; this.style.background='transparent';"
                                        title="Kelola Kurikulum (Modul & Pelajaran)">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                                            </path>
                                        </svg>
                                    </a>
                                    {{-- Halaman Edit lengkap: isian yang tidak ada di popup (masa akses, e-learning mandiri, sertifikasi BNSP, konten program). --}}
                                    <a href="{{ route('admin.courses.edit', $course->id) }}"
                                        style="display: flex; width: 2.25rem; height: 2.25rem; align-items: center; justify-content: center; border-radius: 0.5rem; color: #6b7280; cursor: pointer; transition: all 0.2s; text-decoration: none;"
                                        onmouseover="this.style.color='#d97706'; this.style.background='#fef3c7';"
                                        onmouseout="this.style.color='#6b7280'; this.style.background='transparent';"
                                        title="{{ Gate::allows('kursus.atur-harga', $course) ? 'Pengaturan lengkap (masa akses, e-learning, sertifikasi, konten program)' : 'Pengaturan lengkap (deskripsi, thumbnail, usulan harga, dan tugas)' }}"
                                        aria-label="Pengaturan lengkap {{ $course->title }}"
                                        data-testid="course-full-settings">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z">
                                            </path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        </svg>
                                    </a>
                                    <button wire:click="edit({{ $course->id }})"
                                        style="display: flex; width: 2.25rem; height: 2.25rem; align-items: center; justify-content: center; border-radius: 0.5rem; color: #6b7280; cursor: pointer; transition: all 0.2s;"
                                        onmouseover="this.style.color='#4f46e5'; this.style.background='#f0f4ff';"
                                        onmouseout="this.style.color='#6b7280'; this.style.background='transparent';"
                                        title="Edit">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z">
                                            </path>
                                        </svg>
                                    </button>
                                    {{-- L-13a: hanya admin (kursus.hapus); server menolak instruktur dengan 403 dan hanya menghapus kursus tanpa peserta/transaksi. --}}
                                    @can('kursus.hapus', $course)
                                    <button
                                        onclick="confirm('Hapus kursus ini secara permanen? Hanya kursus tanpa peserta dan transaksi yang dapat dihapus.') || event.stopImmediatePropagation()"
                                        wire:click="delete({{ $course->id }})"
                                        style="display: flex; width: 2.25rem; height: 2.25rem; align-items: center; justify-content: center; border-radius: 0.5rem; color: #6b7280; cursor: pointer; transition: all 0.2s;"
                                        onmouseover="this.style.color='#dc2626'; this.style.background='#fee2e2';"
                                        onmouseout="this.style.color='#6b7280'; this.style.background='transparent';"
                                        title="Hapus">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                            </path>
                                        </svg>
                                    </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-16 text-center">
                                <div class="flex flex-col items-center">
                                    <div class="w-16 h-16 bg-gray-100 rounded-2xl flex items-center justify-center mb-4">
                                        <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path d="M12 14l9-5-9-5-9 5 9 5z"></path>
                                            <path
                                                d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z">
                                            </path>
                                        </svg>
                                    </div>
                                    <p class="text-gray-500 font-medium mb-1">Tidak ada kursus</p>
                                    <p class="text-gray-400 text-sm">
                                        @can('kursus.buat')
                                            Mulai dengan membuat kursus pertama Anda
                                        @else
                                            Belum ada kursus yang ditugaskan kepada Anda. Hubungi admin.
                                        @endcan
                                    </p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        @if($courses->hasPages())
            <div class="px-6 py-4 border-t border-gray-100 bg-gray-50/50">
                {{ $courses->links() }}
            </div>
        @endif
    </div>

    <!-- Modal -->
    @if($isOpen)
        <div
            style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 50; display: flex !important; align-items: center; justify-content: center; overflow-y: auto;">
            <!-- Backdrop -->
            <div wire:click="closeModal()"
                style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); z-index: 40;">
            </div>

            <!-- Modal Panel -->
            <div class="relative z-[9999] w-full max-w-[640px] m-5 max-h-[90vh] overflow-y-auto modal-hp">
                <div class="bg-white rounded-2xl shadow-2xl max-lg:rounded-none">
                    <!-- Header -->
                    <div class="px-6 py-5 border-b border-gray-100">
                        <h3 class="text-xl font-bold text-gray-900">
                            {{ $courseId ? 'Edit Kursus' : 'Buat Kursus Baru' }}
                        </h3>
                        <p class="text-sm text-gray-500 mt-1">Isi detail di bawah ini</p>
                        @if($courseId)
                            {{-- Popup ini hanya isian dasar; masa akses, e-learning mandiri, sertifikasi BNSP, dan konten program ada di halaman Edit lengkap. --}}
                            <a href="{{ route('admin.courses.edit', $courseId) }}"
                                style="display: inline-flex; align-items: center; gap: 0.375rem; margin-top: 0.75rem; padding: 0.375rem 0.75rem; border-radius: 0.5rem; border: 1px solid #fcd34d; background: #fffbeb; color: #92400e; font-size: 0.8125rem; font-weight: 600; text-decoration: none;"
                                data-testid="course-modal-full-settings">
                                <svg style="width: 1rem; height: 1rem;" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                </svg>
                                Pengaturan lengkap
                            </a>
                            {{-- L-13a: masa akses, e-learning, sertifikasi, dan konten program hanya milik admin (kursus.atur-harga, kursus.ubah-halaman-program); instruktur tidak dijanjikan isian yang tidak ada baginya. --}}
                            @can('kursus.atur-harga')
                                <p style="margin-top: 0.375rem; font-size: 0.75rem; color: #6b7280;">Masa akses, e-learning mandiri, sertifikasi BNSP, dan konten program. Simpan dulu perubahan di popup ini sebelum pindah halaman.</p>
                            @else
                                <p style="margin-top: 0.375rem; font-size: 0.75rem; color: #6b7280;">Deskripsi lengkap, thumbnail, usulan harga, dan tugas. Simpan dulu perubahan di popup ini sebelum pindah halaman.</p>
                            @endcan
                        @endif
                    </div>

                    <form wire:submit.prevent="store()">
                        <div class="p-6 space-y-5">
                            <!-- Title -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Judul Kursus <span class="text-red-500">*</span>
                                </label>
                                <input type="text" wire:model="title"
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                    placeholder="Contoh: Webinar Training of Trainer (TOT)">
                                @error('title') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            </div>

                            <!-- Category & Price -->
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Kategori <span class="text-red-500">*</span>
                                    </label>
                                    <select wire:model="category_id"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer">
                                        <option value="">Pilih Kategori</option>
                                        @foreach($categories as $category)
                                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('category_id') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        {{ Gate::allows('kursus.atur-harga') ? 'Harga Final (Rp)' : 'Usulan Harga (Rp)' }}
                                        <span class="text-red-500">*</span>
                                    </label>
                                    <input type="number" wire:model="price"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                        placeholder="0">
                                    @cannot('kursus.atur-harga')
                                        <p class="text-xs text-gray-400 mt-1">Harga final akan ditentukan oleh Admin.</p>
                                    @endcannot
                                    @error('price') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <!-- Instructor & Validity Days -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                @can('kursus.atur-harga')
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Instruktur <span class="text-red-500">*</span>
                                    </label>
                                    <select wire:model="instructor_id"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer">
                                        <option value="">Pilih Instruktur</option>
                                        @foreach($instructors as $instructor)
                                            <option value="{{ $instructor->id }}">{{ $instructor->name }} ({{ $instructor->email }}){{ \App\Support\AkunNonaktif::nonaktif($instructor) ? ' - nonaktif' : '' }}</option>
                                        @endforeach
                                    </select>
                                    @error('instructor_id') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                </div>
                                @endcan
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Masa Berlaku Tugas (Hari)
                                    </label>
                                    <input type="number" wire:model="submission_validity_days" min="1"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                        placeholder="30">
                                    <p class="text-xs text-gray-400 mt-1">Batas waktu pengumpulan tugas dihitung dari tanggal mulai kursus.</p>
                                    @error('submission_validity_days') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <!-- Status & Thumbnail -->
                            <div class="grid grid-cols-2 gap-4">
                                @can('kursus.atur-harga')
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-700 mb-2">Status</label>
                                        <select wire:model="status"
                                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer">
                                            <option value="draft">Draf</option>
                                            <option value="published">Terbit</option>
                                        </select>
                                    </div>
                                @else
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-700 mb-2">Status</label>
                                        <div
                                            class="w-full px-4 py-3 bg-gray-100 border border-gray-200 rounded-xl text-sm text-gray-600">
                                            {{ $status == 'published' ? 'Terbit' : 'Draf (Menunggu Persetujuan Admin)' }}
                                        </div>
                                    </div>
                                @endcan
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Thumbnail</label>
                                    <div class="flex items-center gap-3">
                                        @if($existingThumbnail && !$thumbnail)
                                            <img src="{{ Storage::url($existingThumbnail) }}"
                                                class="w-16 h-10 object-cover rounded-lg ring-1 ring-gray-200">
                                        @elseif($thumbnail)
                                            <img src="{{ $thumbnail->temporaryUrl() }}"
                                                class="w-16 h-10 object-cover rounded-lg ring-2 ring-indigo-400">
                                        @else
                                            <div class="w-16 h-10 bg-gray-100 rounded-lg flex items-center justify-center">
                                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z">
                                                    </path>
                                                </svg>
                                            </div>
                                        @endif
                                        <label class="flex-1 cursor-pointer">
                                            <div
                                                class="px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg text-xs text-gray-600 hover:bg-gray-100 transition text-center flex items-center justify-center">
                                                <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12">
                                                    </path>
                                                </svg> Upload
                                            </div>
                                            <input type="file" wire:model="thumbnail" class="hidden" accept="image/*">
                                            <p class="text-xs text-gray-400 mt-1">Rekomendasi rasio gambar: 1:1</p>
                                        </label>
                                    </div>
                                    <div wire:loading wire:target="thumbnail"
                                        class="text-xs text-indigo-600 mt-1 flex items-center">
                                        <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-indigo-600"
                                            xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor"
                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                            </path>
                                        </svg> Uploading...
                                    </div>
                                    @error('thumbnail') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <!-- Description -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Deskripsi (Singkat) <span class="text-red-500">*</span>
                                </label>
                                <textarea wire:model="description" rows="2"
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none resize-none"
                                    placeholder="Deskripsikan secara singkat apa yang akan dipelajari..."></textarea>
                                @error('description') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            </div>

                            <!-- Long Description -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Deskripsi Lengkap (Detail Kursus)
                                </label>
                                <textarea wire:model="long_description" rows="5"
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none resize-none"
                                    placeholder="Tuliskan deskripsi lengkap mengenai kursus ini..."></textarea>
                                @error('long_description') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p>
                                @enderror
                            </div>

                            <!-- Key Takeaways -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Apa yang didapat dari kursus ini? (Key Takeaways)
                                </label>
                                <div class="space-y-2 mb-3">
                                    @foreach($key_takeaways as $index => $takeaway)
                                        <div class="flex items-center gap-2">
                                            <div
                                                class="flex-1 px-4 py-2 bg-indigo-50 border border-indigo-100 rounded-lg text-sm text-indigo-900 flex items-start gap-2">
                                                <svg class="w-4 h-4 text-indigo-500 mt-0.5 flex-shrink-0" fill="none"
                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                </svg>
                                                <span>{{ $takeaway }}</span>
                                            </div>
                                            <button type="button" wire:click="removeTakeaway({{ $index }})"
                                                class="p-2 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-lg transition">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                                    </path>
                                                </svg>
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                                <div class="flex gap-2">
                                    <input type="text" wire:model.defer="new_takeaway"
                                        wire:keydown.enter.prevent="addTakeaway"
                                        class="max-lg:min-w-0 flex-1 px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                        placeholder="Ketik poin lalu tekan Enter atau klik Tambah">
                                    <button type="button" wire:click="addTakeaway"
                                        class="px-4 py-2.5 bg-secondary hover:bg-indigo-700 text-white rounded-xl text-sm font-medium transition-colors whitespace-nowrap">
                                        + Tambah
                                    </button>
                                </div>
                                <p class="text-xs text-gray-400 mt-1.5">Contoh: "Mampu membuat website responsive",
                                    "Memahami dasar-dasar Laravel", dll.</p>
                                @error('key_takeaways') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            </div>

                            <!-- Final Assignment Settings -->
                            <div class="border-t border-gray-200 pt-5 mt-5">
                                <h4 class="text-sm font-bold text-gray-900 mb-3 flex items-center gap-2">
                                    <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                        </path>
                                    </svg>
                                    Tugas Akhir (Final Assignment)
                                </h4>

                                <!-- Enable Toggle -->
                                <div class="flex items-center gap-3 mb-3">
                                    <label class="relative inline-flex items-center cursor-pointer">
                                        <input type="checkbox" wire:model.live="submission_enabled" class="sr-only peer">
                                        <div
                                            class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-indigo-100 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600">
                                        </div>
                                    </label>
                                    <span class="text-sm font-medium text-gray-700">Aktifkan Tugas Akhir</span>
                                </div>

                                @if($submission_enabled)
                                    <div class="bg-indigo-50 rounded-xl p-4 space-y-4">
                                        <!-- Deadline -->
                                        <div>
                                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                                Batas Waktu Pengumpulan
                                            </label>
                                            <input type="datetime-local" wire:model="submission_deadline"
                                                class="w-full px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none">
                                            @error('submission_deadline') <p class="text-red-500 text-xs mt-1.5">{{ $message }}
                                            </p> @enderror
                                            <p class="text-xs text-gray-500 mt-1">Kosongkan jika tidak ada deadline.</p>
                                        </div>

                                        <!-- Instructions -->
                                        <div>
                                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                                Instruksi untuk Siswa
                                            </label>
                                            <textarea wire:model="submission_instructions" rows="3"
                                                class="w-full px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none resize-none"
                                                placeholder="Jelaskan tugas akhir yang harus dikumpulkan, format file, dll..."></textarea>
                                            @error('submission_instructions') <p class="text-red-500 text-xs mt-1.5">
                                                {{ $message }}
                                            </p> @enderror
                                        </div>

                                        <!-- BNSP Certification Link -->
                                        <div>
                                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                                Link Sertifikasi BNSP
                                            </label>
                                            <input type="url" wire:model="bnsp_certification_link"
                                                class="w-full px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                                placeholder="https://lsp.trilogika.id/register/...">
                                            @error('bnsp_certification_link') <p class="text-red-500 text-xs mt-1.5">
                                                {{ $message }}
                                            </p> @enderror
                                            <p class="text-xs text-gray-500 mt-1">Opsional, cara lama. Dipakai hanya bila kolom "Tautan program BNSP di web utama" kosong. Tombol tampil setelah peserta lulus (dan tugas akhirnya disetujui, bila tugas akhir aktif).
                                            </p>
                                        </div>

                                        <div
                                            class="flex items-center gap-2 text-sm text-indigo-700 bg-indigo-100 px-3 py-2 rounded-lg">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                            </svg>
                                            Siswa yang sudah enroll akan melihat form pengumpulan tugas di halaman materi.
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <!-- Footer -->
                        <div
                            class="px-6 py-4 bg-gray-50 border-t border-gray-100 rounded-b-2xl flex items-center justify-end gap-3 modal-hp-foot max-lg:rounded-none">
                            <button type="button" wire:click="closeModal()"
                                class="px-5 py-2.5 text-gray-700 font-medium hover:bg-gray-200 rounded-xl transition-all">
                                Batal
                            </button>
                            <button type="submit"
                                class="px-6 py-2.5 bg-secondary hover:bg-indigo-700 text-white font-semibold rounded-xl shadow-lg shadow-indigo-500/25 transition-all">
                                <span wire:loading.remove wire:target="store">
                                    <svg class="w-5 h-5 mr-2 inline-block" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4">
                                        </path>
                                    </svg> Simpan Kursus
                                </span>
                                <span wire:loading wire:target="store">
                                    <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white inline-block"
                                        xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                            stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor"
                                            d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                        </path>
                                    </svg> Menyimpan...
                                </span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <!-- Students Modal -->
    @if($showStudentsModal)
        <div
            style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 50; display: flex !important; align-items: center; justify-content: center; overflow-y: auto;">
            <!-- Backdrop -->
            <div wire:click="closeStudentsModal()"
                style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); z-index: 40;">
            </div>

            <!-- Modal Panel -->
            <div class="relative z-[9999] w-full max-w-[768px] m-5 max-h-[90vh] overflow-y-auto modal-hp">
                <div class="bg-white rounded-2xl shadow-2xl overflow-hidden max-lg:rounded-none">
                    <!-- Header -->
                    <div class="px-6 py-5 border-b border-gray-100 flex justify-between items-center bg-gray-50">
                        <div>
                            <h3 class="text-xl font-bold text-gray-900">Peserta Kursus</h3>
                            <p class="text-sm text-gray-500 mt-1">{{ $selectedCourseTitle }}</p>
                        </div>
                        <button wire:click="closeStudentsModal()" aria-label="Tutup"
                            class="text-gray-400 hover:text-gray-600 transition-colors max-lg:p-3 max-lg:-m-3">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>

                    <!-- Content -->
                    <div class="p-0 overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-gray-50 border-b border-gray-100">
                                <tr>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                                        Peserta</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                                        Tanggal Bergabung</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                                        Progres</th>
                                    <th
                                        class="px-6 py-3 text-center text-xs font-bold text-gray-500 uppercase tracking-wider">
                                        Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                @forelse($selectedCourseStudents as $student)
                                    <tr class="hover:bg-gray-50/50">
                                        <td class="px-6 py-4">
                                            <div class="flex items-center">
                                                <div
                                                    class="h-10 w-10 rounded-full bg-indigo-100 flex items-center justify-center text-indigo-600 font-bold text-sm mr-3">
                                                    {{ substr($student['name'], 0, 1) }}
                                                </div>
                                                <div>
                                                    <div class="text-sm font-medium text-gray-900">{{ $student['name'] }}</div>
                                                    <div class="text-xs text-gray-500">{{ $student['email'] }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-500">
                                            {{ $student['joined_at'] }}
                                        </td>
                                        <td class="px-6 py-4 w-1/4">
                                            <div class="flex items-center">
                                                <div class="flex-1 bg-gray-100 rounded-full h-2 mr-3">
                                                    <div class="bg-indigo-600 h-2 rounded-full transition-all duration-500"
                                                        style="width: {{ $student['progress'] }}%"></div>
                                                </div>
                                                <span
                                                    class="text-xs font-semibold text-gray-700">{{ $student['progress'] }}%</span>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            @if($student['status'] == 'completed')
                                                <span
                                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-100 text-emerald-800">
                                                    Completed
                                                </span>
                                            @else
                                                <span
                                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                                    Active
                                                </span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-6 py-12 text-center text-gray-500">
                                            <div class="flex flex-col items-center">
                                                <svg class="w-12 h-12 text-gray-300 mb-3" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z">
                                                    </path>
                                                </svg>
                                                <p>Belum ada peserta yang mendaftar.</p>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <!-- Footer -->
                    <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex justify-end">
                        <button wire:click="closeStudentsModal()"
                            class="px-4 py-2 bg-white border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50 shadow-sm transition-colors">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>