<div class="py-6">
    <!-- Header -->
    <div class="flex items-center justify-between mb-8 max-lg:flex-wrap max-lg:gap-3">
        <div>
            <h1 class="text-base font-bold text-gray-900">Kategori Bantuan</h1>
            <p class="text-gray-500 text-sm mt-1">Pengaturan kategori untuk artikel bantuan</p>
        </div>
        <button wire:click="create()"
            class="inline-flex items-center px-5 py-2.5 bg-secondary text-white font-semibold rounded-lg shadow-lg shadow-indigo-500/25 hover:shadow-indigo-500/40 hover:bg-indigo-700 transition-all duration-200">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
            </svg> Tambah Kategori
        </button>
    </div>

    <!-- Alert -->
    @if(session()->has('success'))
        <div
            class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl mb-6 flex items-center gap-3">
            <div class="w-8 h-8 bg-emerald-100 rounded-full flex items-center justify-center flex-shrink-0">
                <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                </svg>
            </div>
            <p class="font-medium">{{ session('success') }}</p>
        </div>
    @endif

    <!-- Table Card -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-100">
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider w-20">
                            Order
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Nama
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Slug
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Icon
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Visibility
                        </th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider w-32">
                            Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($categories as $category)
                        <tr wire:key="category-{{ $category->id }}"
                            class="hover:bg-gray-50/50 transition-colors duration-150">
                            <td class="px-6 py-4 text-sm text-gray-500 font-mono">
                                {{ $category->order }}
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <div
                                        class="w-10 h-10 bg-gradient-to-br from-indigo-500 to-purple-600 rounded-xl flex items-center justify-center shadow-lg shadow-indigo-500/20">
                                        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z">
                                            </path>
                                        </svg>
                                    </div>
                                    <span class="font-semibold text-gray-900">{{ $category->name }}</span>
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                <code
                                    class="px-3 py-1.5 bg-gray-100 text-gray-600 rounded-lg text-xs font-mono">{{ $category->slug }}</code>
                            </td>
                            <td class="px-6 py-4">
                                @if($category->icon)
                                    <span class="inline-block p-2 bg-gray-100 rounded-lg text-lg">{{ $category->icon }}</span>
                                @else
                                    <span class="text-gray-400">-</span>
                                @endif
                            </td>
                            <td class="px-6 py-4">
                                @if($category->is_admin_only)
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-medium bg-red-100 text-red-800 border border-red-200">
                                        Hanya Admin
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-medium bg-emerald-100 text-emerald-800 border border-emerald-200">
                                        Semua Role
                                    </span>
                                @endif
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex items-center justify-center gap-1">
                                    <button wire:click="edit({{ $category->id }})"
                                        class="w-9 h-9 flex items-center justify-center rounded-lg text-gray-500 hover:text-indigo-600 hover:bg-indigo-50 transition-all"
                                        title="Edit">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z">
                                            </path>
                                        </svg>
                                    </button>
                                    <button onclick="confirm('Delete this category?') || event.stopImmediatePropagation()"
                                        wire:click="delete({{ $category->id }})"
                                        class="w-9 h-9 flex items-center justify-center rounded-lg text-gray-500 hover:text-red-600 hover:bg-red-50 transition-all"
                                        title="Delete">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                            </path>
                                        </svg>
                                    </button>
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
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M5 19a2 2 0 01-2-2V7a2 2 0 012-2h4l2 2h4a2 2 0 012 2v1M5 19h14a2 2 0 002-2v-5a2 2 0 00-2-2H9a2 2 0 00-2 2v5a2 2 0 01-2 2z">
                                            </path>
                                        </svg>
                                    </div>
                                    <p class="text-gray-500 font-medium mb-1">Tidak ada kategori</p>
                                    <p class="text-gray-400 text-sm">Buat kategori pertama untuk mengatur artikel bantuan
                                    </p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="px-6 py-4 border-t border-gray-100 bg-gray-50/50">
            {{ $categories->links() }}
        </div>
    </div>

    <!-- Modal -->
    @if($isOpen)
        <div
            style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 9999; display: flex; align-items: center; justify-content: center;">
            <!-- Backdrop -->
            <div wire:click="closeModal()"
                style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); z-index: 9998;">
            </div>

            <!-- Modal Panel -->
            <div class="relative z-[9999] w-full max-w-[480px] m-5 modal-hp">
                <div class="bg-white rounded-2xl shadow-2xl max-lg:rounded-none">
                    <!-- Header -->
                    <div class="px-6 py-5 border-b border-gray-100">
                        <h3 class="text-xl font-bold text-gray-900">
                            {{ $categoryId ? 'Edit Kategori' : 'Tambah Kategori Baru' }}
                        </h3>
                    </div>

                    <form wire:submit.prevent="store()">
                        <div class="p-6 space-y-5">
                            <!-- Name -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Nama Kategori <span class="text-red-500">*</span>
                                </label>
                                <input type="text" wire:model.live="name"
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                    placeholder="e.g. Pengelolaan Akun">
                                @error('name') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            </div>

                            <!-- Slug -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Slug <span class="text-gray-400 font-normal">(Auto-generated)</span>
                                </label>
                                <input type="text" wire:model="slug" readonly
                                    class="w-full px-4 py-3 bg-gray-100 border border-gray-200 rounded-xl text-sm text-gray-500 cursor-not-allowed outline-none">
                                @error('slug') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            </div>

                            <!-- Icon -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Icon <span class="text-gray-400 font-normal">(Optional, e.g. 📚)</span>
                                </label>
                                <input type="text" wire:model="icon"
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                    placeholder="Masukkan karakter icon atau emoji">
                                @error('icon') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            </div>

                            <!-- Order -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Urutan
                                </label>
                                <input type="number" wire:model="order"
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                    placeholder="0">
                                @error('order') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            </div>

                            <!-- Visibility -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Visibilitas
                                </label>
                                <select wire:model="is_admin_only"
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none">
                                    <option value="0">Semua Role</option>
                                    <option value="1">Hanya Admin</option>
                                </select>
                                @error('is_admin_only') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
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
                                class="px-6 py-2.5 bg-secondary text-white font-semibold rounded-xl shadow-lg shadow-indigo-500/25 hover:bg-indigo-700 transition-all">
                                <svg class="w-5 h-5 mr-2 inline-block" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4">
                                    </path>
                                </svg> Simpan Kategori
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>