<div class="py-6">
    <!-- Header -->
    <div class="flex items-center justify-between mb-8">
        <div>
            <h1 class="text-base font-bold text-gray-900">Bundle Management</h1>
            <p class="text-gray-500 text-sm mt-1">Kelola paket kursus dengan harga spesial</p>
        </div>
        <button wire:click="create()" style="display: inline-flex;"
            class="items-center px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-lg shadow-lg transition-all duration-200">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
            </svg> Buat Bundle
        </button>
    </div>

    <!-- Alert -->
    @if(session()->has('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl mb-6 flex items-center gap-3">
            <div class="w-8 h-8 bg-emerald-100 rounded-full flex items-center justify-center flex-shrink-0">
                <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                </svg>
            </div>
            <p class="font-medium">{{ session('success') }}</p>
        </div>
    @endif
    @if(session()->has('error'))
        <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl mb-6" role="alert">
            <p class="font-medium">{{ session('error') }}</p>
        </div>
    @endif

    <!-- Filters -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 mb-6">
        <div class="p-5 flex flex-wrap gap-4 items-center">
            <div class="relative flex-1 min-w-[280px]">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                    <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </div>
                <input wire:model.live.debounce.300ms="search" type="search" name="cari-bundel" autocomplete="off" autocapitalize="none" spellcheck="false"
                    class="w-full pl-11 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                    placeholder="Cari bundle...">
            </div>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-100">
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Bundle</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider">Kursus</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Harga Satuan</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Harga Bundle</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider">Hemat</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($bundles as $bundle)
                        <tr wire:key="bundle-{{ $bundle->id }}" class="hover:bg-gray-50/50 transition-colors duration-150">
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-4">
                                    @if($bundle->thumbnail)
                                        <img src="{{ Storage::url($bundle->thumbnail) }}" class="w-20 h-12 object-cover rounded-lg shadow-sm ring-1 ring-gray-100">
                                    @else
                                        <div class="w-20 h-12 bg-gradient-to-br from-indigo-100 to-purple-200 rounded-lg flex items-center justify-center">
                                            <svg class="w-6 h-6 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                                            </svg>
                                        </div>
                                    @endif
                                    <div class="min-w-0">
                                        <button wire:click="edit({{ $bundle->id }})"
                                            class="font-semibold text-gray-900 hover:text-indigo-600 truncate max-w-[300px] block transition-colors duration-150 cursor-pointer text-left">
                                            {{ $bundle->title }}
                                        </button>
                                        <p class="text-xs text-gray-500 mt-0.5">{{ $bundle->courses_count }} kursus</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <span class="inline-flex items-center px-3 py-1.5 bg-indigo-50 text-indigo-700 rounded-lg text-xs font-semibold">
                                    {{ $bundle->courses_count }} kursus
                                </span>
                            </td>
                            <td class="px-6 py-4">
                                <span class="text-gray-500 line-through text-sm">Rp {{ number_format($bundle->total_course_price, 0, ',', '.') }}</span>
                            </td>
                            <td class="px-6 py-4">
                                <span class="font-bold text-gray-900">Rp {{ number_format($bundle->price, 0, ',', '.') }}</span>
                            </td>
                            <td class="px-6 py-4 text-center">
                                @if($bundle->savings_percent > 0)
                                    <span class="inline-flex items-center px-2.5 py-1 bg-emerald-100 text-emerald-700 rounded-full text-xs font-bold">
                                        -{{ $bundle->savings_percent }}%
                                    </span>
                                @else
                                    <span class="text-gray-400 text-sm">-</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-center">
                                <button wire:click="toggleStatus({{ $bundle->id }})"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold transition-all duration-200 {{ $bundle->is_active ? 'bg-emerald-100 text-emerald-700 hover:bg-emerald-200' : 'bg-gray-100 text-gray-500 hover:bg-gray-200' }}">
                                    @if($bundle->is_active)
                                        <span class="w-2 h-2 bg-emerald-500 rounded-full animate-pulse"></span> Aktif
                                    @else
                                        <span class="w-2 h-2 bg-gray-400 rounded-full"></span> Nonaktif
                                    @endif
                                </button>
                            </td>
                            <td class="px-6 py-4">
                                <div style="display: flex; align-items: center; justify-content: center; gap: 0.25rem;">
                                    <button wire:click="edit({{ $bundle->id }})"
                                        style="display: flex; width: 2.25rem; height: 2.25rem; align-items: center; justify-content: center; border-radius: 0.5rem; color: #6b7280; cursor: pointer; transition: all 0.2s;"
                                        onmouseover="this.style.color='#4f46e5'; this.style.background='#f0f4ff';"
                                        onmouseout="this.style.color='#6b7280'; this.style.background='transparent';"
                                        title="Edit">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path>
                                        </svg>
                                    </button>
                                    <button onclick="confirm('Hapus bundle ini?') || event.stopImmediatePropagation()"
                                        wire:click="delete({{ $bundle->id }})"
                                        style="display: flex; width: 2.25rem; height: 2.25rem; align-items: center; justify-content: center; border-radius: 0.5rem; color: #6b7280; cursor: pointer; transition: all 0.2s;"
                                        onmouseover="this.style.color='#dc2626'; this.style.background='#fee2e2';"
                                        onmouseout="this.style.color='#6b7280'; this.style.background='transparent';"
                                        title="Delete">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                        </svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-16 text-center">
                                <div class="flex flex-col items-center">
                                    <div class="w-16 h-16 bg-gray-100 rounded-2xl flex items-center justify-center mb-4">
                                        <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                                        </svg>
                                    </div>
                                    <p class="text-gray-500 font-medium mb-1">Belum ada bundle</p>
                                    <p class="text-gray-400 text-sm">Buat paket kursus pertama Anda</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($bundles->hasPages())
            <div class="px-6 py-4 border-t border-gray-100 bg-gray-50/50">
                {{ $bundles->links() }}
            </div>
        @endif
    </div>

    <!-- Modal -->
    @if($isOpen)
        <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 50; display: flex !important; align-items: center; justify-content: center; overflow-y: auto;">
            <div wire:click="closeModal()" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); z-index: 40;"></div>

            <div style="position: relative; z-index: 9999; width: 100%; max-width: 640px; margin: 20px; max-height: 90vh; overflow-y: auto;">
                <div class="bg-white rounded-2xl shadow-2xl">
                    <div class="px-6 py-5 border-b border-gray-100">
                        <h3 class="text-xl font-bold text-gray-900">
                            {{ $bundleId ? 'Edit Bundle' : 'Buat Bundle Baru' }}
                        </h3>
                        <p class="text-sm text-gray-500 mt-1">Pilih kursus dan tentukan harga paket</p>
                    </div>

                    <form wire:submit.prevent="store()">
                        <div class="p-6 space-y-5">
                            <!-- Title -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Nama Bundle <span class="text-red-500">*</span>
                                </label>
                                <input type="text" wire:model="title"
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                    placeholder="e.g. Paket Full Stack Developer">
                                @error('title') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            </div>

                            <!-- Course Selection -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Pilih Kursus <span class="text-red-500">*</span>
                                    <span class="text-xs text-gray-400 font-normal">(min. 2 kursus)</span>
                                </label>
                                <div class="max-h-48 overflow-y-auto border border-gray-200 rounded-xl bg-gray-50 p-3 space-y-2">
                                    @foreach($courses as $course)
                                        <label class="flex items-center gap-3 p-2 rounded-lg hover:bg-white cursor-pointer transition-colors">
                                            <input type="checkbox" wire:model="selectedCourses" value="{{ $course->id }}"
                                                class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                            <div class="flex-1 min-w-0">
                                                <span class="text-sm text-gray-700 font-medium truncate block">{{ $course->title }}</span>
                                                <span class="text-xs text-gray-500">Rp {{ number_format($course->price, 0, ',', '.') }}</span>
                                            </div>
                                        </label>
                                    @endforeach
                                </div>
                                @error('selectedCourses') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            </div>

                            <!-- Price & Status -->
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Harga Bundle (Rp) <span class="text-red-500">*</span>
                                    </label>
                                    <input type="number" wire:model="price"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                        placeholder="0">
                                    @error('price') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Status</label>
                                    <select wire:model="is_active"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer">
                                        <option value="1">✅ Aktif</option>
                                        <option value="0">⏸️ Nonaktif</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Thumbnail -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">Thumbnail</label>
                                <div class="flex items-center gap-3">
                                    @if($existingThumbnail && !$thumbnail)
                                        <img src="{{ Storage::url($existingThumbnail) }}" class="w-16 h-10 object-cover rounded-lg ring-1 ring-gray-200">
                                    @elseif($thumbnail)
                                        <img src="{{ $thumbnail->temporaryUrl() }}" class="w-16 h-10 object-cover rounded-lg ring-2 ring-indigo-400">
                                    @endif
                                    <label class="flex-1 cursor-pointer">
                                        <div class="px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg text-xs text-gray-600 hover:bg-gray-100 transition text-center flex items-center justify-center">
                                            <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path>
                                            </svg> Upload
                                        </div>
                                        <input type="file" wire:model="thumbnail" class="hidden" accept="image/*">
                                    </label>
                                </div>
                                @error('thumbnail') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>

                            <!-- Description -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">Deskripsi</label>
                                <textarea wire:model="description" rows="3"
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none resize-none"
                                    placeholder="Deskripsi paket kursus..."></textarea>
                                @error('description') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 rounded-b-2xl flex items-center justify-end gap-3">
                            <button type="button" wire:click="closeModal()"
                                class="px-5 py-2.5 text-gray-700 font-medium hover:bg-gray-200 rounded-xl transition-all">
                                Batal
                            </button>
                            <button type="submit"
                                class="px-6 py-2.5 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white font-semibold rounded-xl shadow-lg shadow-indigo-500/25 hover:shadow-indigo-500/40 transition-all">
                                <span wire:loading.remove wire:target="store">Simpan Bundle</span>
                                <span wire:loading wire:target="store">
                                    <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white inline-block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg> Menyimpan...
                                </span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
