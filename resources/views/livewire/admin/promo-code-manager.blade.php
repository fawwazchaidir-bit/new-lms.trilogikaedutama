<div class="py-6">
    <!-- Header -->
    <div class="flex items-center justify-between mb-8 max-lg:flex-wrap max-lg:gap-3">
        <div>
            <h1 class="text-base font-bold text-gray-900">Manajemen Kode Promo</h1>
            <p class="text-gray-500 text-sm mt-1">Kelola kode promo dan voucher diskon</p>
        </div>
        <button wire:click="create()" style="display: inline-flex;"
            class="items-center px-5 py-2.5 bg-secondary hover:bg-indigo-700 text-white font-semibold rounded-lg shadow-lg transition-all duration-200">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
            </svg> Buat Promo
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

    <!-- Filters -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 mb-6">
        <div class="p-5 flex flex-wrap gap-4 items-center">
            <div class="relative flex-1 min-w-[min(280px,100%)]">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                    <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </div>
                <input wire:model.live.debounce.300ms="search" type="search" name="cari-promo" autocomplete="off" autocapitalize="none" spellcheck="false"
                    class="w-full pl-11 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                    placeholder="Cari kode atau nama promo...">
            </div>
            <div class="min-w-[180px]">
                <select wire:model.live="statusFilter"
                    class="w-full py-3 px-4 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer">
                    <option value="">Semua Status</option>
                    <option value="active">Aktif</option>
                    <option value="inactive">Nonaktif</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-100">
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider max-lg:sticky max-lg:left-0 max-lg:z-[1] max-lg:shadow-[2px_0_4px_-2px_rgba(0,0,0,0.15)] max-lg:px-3 max-lg:bg-gray-50">Kode</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Nama</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider">Diskon</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider">Pemakaian</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider">Berlaku</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($promoCodes as $promo)
                        <tr wire:key="promo-{{ $promo->id }}" class="hover:bg-gray-50/50 transition-colors duration-150">
                            <td class="px-6 py-4 max-lg:sticky max-lg:left-0 max-lg:z-[1] max-lg:shadow-[2px_0_4px_-2px_rgba(0,0,0,0.15)] max-lg:px-3 max-lg:bg-white">
                                <span class="font-mono font-bold text-indigo-600 bg-indigo-50 px-3 py-1.5 rounded-lg text-sm">{{ $promo->code }}</span>
                            </td>
                            <td class="px-6 py-4">
                                <span class="text-sm font-medium text-gray-900">{{ $promo->name }}</span>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <span class="inline-flex items-center px-3 py-1.5 bg-emerald-50 text-emerald-700 rounded-lg text-xs font-bold">
                                    {{ $promo->discount_label }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <span class="text-sm text-gray-700 font-medium">
                                    {{ $promo->used_count }}
                                    @if($promo->max_uses)
                                        / {{ $promo->max_uses }}
                                    @else
                                        / ∞
                                    @endif
                                </span>
                            </td>
                            <td class="px-6 py-4 text-center">
                                @if($promo->end_date)
                                    @if($promo->isExpired())
                                        <span class="text-xs text-red-500 font-medium">Expired</span>
                                    @else
                                        <span class="text-xs text-gray-500">s.d. {{ $promo->end_date->format('d M Y') }}</span>
                                    @endif
                                @else
                                    <span class="text-xs text-gray-400">Selamanya</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-center">
                                <button wire:click="toggleStatus({{ $promo->id }})"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold transition-all duration-200 {{ $promo->is_active ? 'bg-emerald-100 text-emerald-700 hover:bg-emerald-200' : 'bg-gray-100 text-gray-500 hover:bg-gray-200' }}">
                                    @if($promo->is_active)
                                        <span class="w-2 h-2 bg-emerald-500 rounded-full animate-pulse"></span> Aktif
                                    @else
                                        <span class="w-2 h-2 bg-gray-400 rounded-full"></span> Nonaktif
                                    @endif
                                </button>
                            </td>
                            <td class="px-6 py-4">
                                <div style="display: flex; align-items: center; justify-content: center; gap: 0.25rem;">
                                    <button wire:click="edit({{ $promo->id }})"
                                        style="display: flex; width: 2.25rem; height: 2.25rem; align-items: center; justify-content: center; border-radius: 0.5rem; color: #6b7280; cursor: pointer; transition: all 0.2s;"
                                        onmouseover="this.style.color='#4f46e5'; this.style.background='#f0f4ff';"
                                        onmouseout="this.style.color='#6b7280'; this.style.background='transparent';"
                                        title="Edit">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path>
                                        </svg>
                                    </button>
                                    <button onclick="confirm('Hapus kode promo ini?') || event.stopImmediatePropagation()"
                                        wire:click="delete({{ $promo->id }})"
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
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path>
                                        </svg>
                                    </div>
                                    <p class="text-gray-500 font-medium mb-1">Belum ada kode promo</p>
                                    <p class="text-gray-400 text-sm">Buat kode promo pertama Anda</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($promoCodes->hasPages())
            <div class="px-6 py-4 border-t border-gray-100 bg-gray-50/50">
                {{ $promoCodes->links() }}
            </div>
        @endif
    </div>

    <!-- Modal -->
    @if($isOpen)
        <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 50; display: flex !important; align-items: center; justify-content: center; overflow-y: auto;">
            <div wire:click="closeModal()" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); z-index: 40;"></div>

            <div class="relative z-[9999] w-full max-w-[640px] m-5 max-h-[90vh] overflow-y-auto modal-hp">
                <div class="bg-white rounded-2xl shadow-2xl max-lg:rounded-none">
                    <div class="px-6 py-5 border-b border-gray-100">
                        <h3 class="text-xl font-bold text-gray-900">
                            {{ $promoId ? 'Edit Kode Promo' : 'Buat Kode Promo Baru' }}
                        </h3>
                    </div>

                    <form wire:submit.prevent="store()">
                        <div class="p-6 space-y-5">
                            <!-- Code & Name -->
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Kode <span class="text-red-500">*</span>
                                    </label>
                                    <div class="flex gap-2">
                                        <input type="text" wire:model="code"
                                            class="flex-1 px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none font-mono uppercase"
                                            placeholder="DISKON50">
                                        <button type="button" wire:click="generateCode"
                                            class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-600 rounded-xl text-xs font-medium transition-colors flex-shrink-0"
                                            title="Auto Generate">
                                            🎲
                                        </button>
                                    </div>
                                    @error('code') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Nama Promo <span class="text-red-500">*</span>
                                    </label>
                                    <input type="text" wire:model="name"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                        placeholder="Diskon Hari Kemerdekaan">
                                    @error('name') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <!-- Description and Terms Conditions -->
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Deskripsi Singkat
                                    </label>
                                    <textarea wire:model="description" rows="3"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none resize-none"
                                        placeholder="Tuliskan deskripsi singkat untuk promo ini..."></textarea>
                                    @error('description') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Syarat & Ketentuan
                                    </label>
                                    <textarea wire:model="terms_conditions" rows="3"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none resize-none"
                                        placeholder="Syarat dan ketentuan promo..."></textarea>
                                    @error('terms_conditions') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                </div>
                            </div>
                            
                            <!-- Image -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">Banner / Image Promo</label>
                                <div class="flex items-center gap-3">
                                    @if($existingImage && !$image)
                                        <img src="{{ Storage::url($existingImage) }}" class="w-16 h-10 object-cover rounded-lg ring-1 ring-gray-200">
                                    @elseif($image)
                                        <img src="{{ $image->temporaryUrl() }}" class="w-16 h-10 object-cover rounded-lg ring-2 ring-indigo-400">
                                    @else
                                        <div class="w-16 h-10 bg-gray-100 rounded-lg flex items-center justify-center">
                                            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                            </svg>
                                        </div>
                                    @endif
                                    <label class="flex-1 cursor-pointer">
                                        <div class="px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg text-xs text-gray-600 hover:bg-gray-100 transition text-center flex items-center justify-center">
                                            <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg> Upload Banner
                                        </div>
                                        <input type="file" wire:model="image" class="hidden" accept="image/*">
                                    </label>
                                </div>
                                <div wire:loading wire:target="image" class="text-xs text-indigo-600 mt-1 flex items-center">
                                    <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-indigo-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> Uploading...
                                </div>
                                @error('image') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>

                            <!-- Value & Type -->
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Nilai Diskon <span class="text-red-500">*</span>
                                    </label>
                                    <input type="number" wire:model="value" step="0.01"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                        placeholder="{{ $is_percentage ? '50' : '100000' }}">
                                    @error('value') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Tipe Diskon</label>
                                    <select wire:model.live="is_percentage"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer">
                                        <option value="1">Persentase (%)</option>
                                        <option value="0">Nominal Tetap (Rp)</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Start & End Date -->
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Tanggal Mulai</label>
                                    <input type="datetime-local" wire:model="start_date"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none">
                                    @error('start_date') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Tanggal Berakhir</label>
                                    <input type="datetime-local" wire:model="end_date"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none">
                                    @error('end_date') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <!-- Max Uses & Min Purchase -->
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Maks. Pemakaian</label>
                                    <input type="number" wire:model="max_uses" min="1"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                        placeholder="Kosongkan = Tak Terbatas">
                                    @error('max_uses') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Min. Pembelian (Rp)</label>
                                    <input type="number" wire:model="min_purchase_amount" min="0"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                        placeholder="0">
                                    @error('min_purchase_amount') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <!-- Assign to Courses -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">Terapkan Pada Kursus</label>
                                <div class="max-h-48 overflow-y-auto bg-gray-50 border border-gray-200 rounded-xl p-3 space-y-2">
                                    @forelse($courses as $course)
                                        <label class="flex items-center gap-3 p-2 hover:bg-white rounded-lg cursor-pointer transition">
                                            <input type="checkbox" wire:model="selected_courses" value="{{ $course->id }}"
                                                class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                                            <span class="text-sm text-gray-700 font-medium select-none">{{ $course->title }}</span>
                                        </label>
                                    @empty
                                        <p class="text-sm text-gray-500 italic text-center py-2">Tidak ada kursus yang diterbitkan.</p>
                                    @endforelse
                                </div>
                                <p class="text-xs text-gray-400 mt-2">Kosongkan jika promo ini tidak terikat kursus tertentu (berlaku global), atau pilih kursus tertentu untuk membatasi promo hanya pada kursus yang dipilih saja.</p>
                            </div>

                            <!-- Status -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">Status</label>
                                <select wire:model="is_active"
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer">
                                    <option value="1">Aktif</option>
                                    <option value="0">Nonaktif</option>
                                </select>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 rounded-b-2xl flex items-center justify-end gap-3 modal-hp-foot max-lg:rounded-none">
                            <button type="button" wire:click="closeModal()"
                                class="px-5 py-2.5 text-gray-700 font-medium hover:bg-gray-200 rounded-xl transition-all">
                                Batal
                            </button>
                            <button type="submit"
                                class="px-6 py-2.5 bg-secondary hover:bg-indigo-700 text-white font-semibold rounded-xl shadow-lg shadow-indigo-500/25 transition-all">
                                <span wire:loading.remove wire:target="store">Simpan Promo</span>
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
