<div class="py-6">
    <!-- Header -->
    <div class="flex items-center justify-between mb-8 max-lg:flex-wrap max-lg:gap-3">
        <div>
            <h1 class="text-base font-bold text-gray-900">Artikel Bantuan</h1>
            <p class="text-gray-500 text-sm mt-1">Pengelolaan artikel bantuan</p>
        </div>
        <button wire:click="create()"
            class="inline-flex items-center px-5 py-2.5 bg-secondary text-white font-semibold rounded-lg shadow-lg shadow-indigo-500/25 hover:bg-indigo-700 transition-all duration-200">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
            </svg> Tambah Artikel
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

    <!-- Search & Filters -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 mb-6">
        <div class="p-5">
            <div class="flex flex-col md:flex-row gap-4">
                <div class="flex-1 relative">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                        <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                        </svg>
                    </div>
                    <input wire:model.live.debounce.300ms="search" type="search" name="cari-artikel" autocomplete="off" autocapitalize="none" spellcheck="false"
                        class="w-full pl-11 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                        placeholder="Cari berdasarkan judul...">
                </div>
                <div class="w-full md:w-1/3">
                    <select wire:model.live="filterCategory"
                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none">
                        <option value="">Semua Kategori</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- Table Card -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-100">
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider max-lg:sticky max-lg:left-0 max-lg:z-[1] max-lg:shadow-[2px_0_4px_-2px_rgba(0,0,0,0.15)] max-lg:px-3 max-lg:bg-gray-50">Judul
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                            Kategori
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Status
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Dilihat
                        </th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider w-32">
                            Tindakan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($articles as $article)
                        <tr wire:key="article-{{ $article->id }}"
                            class="hover:bg-gray-50/50 transition-colors duration-150">
                            <td class="px-6 py-4 max-lg:sticky max-lg:left-0 max-lg:z-[1] max-lg:shadow-[2px_0_4px_-2px_rgba(0,0,0,0.15)] max-lg:px-3 max-lg:bg-white">
                                <div class="max-lg:max-w-[8.5rem]">
                                <div class="text-sm font-semibold text-gray-900 max-lg:line-clamp-2 max-lg:break-words">{{ $article->title }}</div>
                                <div class="text-xs text-gray-500 mt-0.5 font-mono max-lg:line-clamp-2 max-lg:break-all">{{ $article->slug }}</div>
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                @if($article->category)
                                    <span
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-50 text-indigo-700">
                                        {{ $article->category->name }}
                                    </span>
                                @else
                                    <span class="text-gray-400 text-sm">-</span>
                                @endif
                            </td>
                            <td class="px-6 py-4">
                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $article->is_published ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' }}">
                                    <span
                                        class="w-1.5 h-1.5 rounded-full mr-1.5 {{ $article->is_published ? 'bg-green-600' : 'bg-gray-500' }}"></span>
                                    {{ $article->is_published ? 'Published' : 'Draft' }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-500">
                                {{ number_format($article->view_count) }}
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex items-center justify-center gap-1">
                                    <button wire:click="edit({{ $article->id }})"
                                        class="w-9 h-9 flex items-center justify-center rounded-lg text-gray-500 hover:text-indigo-600 hover:bg-indigo-50 transition-all"
                                        title="Edit">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z">
                                            </path>
                                        </svg>
                                    </button>
                                    <button onclick="confirm('Delete this article?') || event.stopImmediatePropagation()"
                                        wire:click="delete({{ $article->id }})"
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
                            <td colspan="5" class="px-6 py-16 text-center">
                                <div class="flex flex-col items-center">
                                    <div class="w-16 h-16 bg-gray-100 rounded-2xl flex items-center justify-center mb-4">
                                        <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                            </path>
                                        </svg>
                                    </div>
                                    <p class="text-gray-500 font-medium mb-1">Tidak ada artikel ditemukan</p>
                                    <p class="text-gray-400 text-sm">Buat artikel pertama untuk membantu pengguna</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="px-6 py-4 border-t border-gray-100 bg-gray-50/50">
            {{ $articles->links() }}
        </div>
    </div>

    <!-- Modal -->
    @if($isOpen)
        <div
            style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; overflow-y: auto;">
            <!-- Backdrop -->
            <div wire:click="closeModal()"
                style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); z-index: 9998;">
            </div>

            <!-- Modal Panel -->
            <div class="relative z-[9999] w-full max-w-[720px] m-5 max-h-[90vh] overflow-y-auto modal-hp">
                <div class="relative w-full bg-white rounded-2xl shadow-2xl max-lg:rounded-none">
                    <!-- Header -->
                    <div class="px-6 py-5 border-b border-gray-100">
                        <h3 class="text-xl font-bold text-gray-900">
                            {{ $articleId ? 'Edit Article' : 'Create New Article' }}
                        </h3>
                    </div>

                    <form wire:submit.prevent="store()">
                        <div class="p-6 space-y-5">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                <!-- Title -->
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Title <span class="text-red-500">*</span>
                                    </label>
                                    <input type="text" wire:model.live="title"
                                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                        placeholder="Article Title">
                                    @error('title') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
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
                            </div>

                            <!-- Category -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Category <span class="text-red-500">*</span>
                                </label>
                                <select wire:model="category_id"
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none">
                                    <option value="">Select Category</option>
                                    @foreach($categories as $category)
                                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                                    @endforeach
                                </select>
                                @error('category_id') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            </div>

                            <!-- Content -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Content <span class="text-red-500">*</span>
                                </label>
                                
                                <div class="bg-gray-50 border border-gray-100 rounded-xl p-4">
                                    <!-- Image Upload Section -->
                                    <div class="mb-6 p-4 bg-white border border-dashed border-indigo-200 rounded-xl">
                                        <label class="block text-sm font-semibold text-gray-700 mb-2">Tambahkan Gambar ke Artikel</label>
                                        <div class="flex items-center gap-3">
                                            <div class="flex-1">
                                                <input type="file" wire:model="articleImage" 
                                                    class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 transition-all"
                                                    accept="image/*">
                                            </div>
                                            <button type="button" wire:click="uploadArticleImage" wire:loading.attr="disabled"
                                                class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700 transition disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2">
                                                <svg wire:loading.remove wire:target="uploadArticleImage" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                                                <svg wire:loading wire:target="uploadArticleImage" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                                Upload & Insert
                                            </button>
                                        </div>
                                        
                                        <!-- Validation Error -->
                                        @error('articleImage') <p class="text-red-500 text-xs mt-2">{{ $message }}</p> @enderror
                                        
                                        <!-- Success Message -->
                                        @if(session()->has('success_upload'))
                                            <p class="text-emerald-600 text-xs mt-2 flex items-center">
                                                <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                                {{ session('success_upload') }}
                                            </p>
                                        @endif
                                        
                                        <p class="text-xs text-gray-500 mt-2">
                                            <span class="font-medium text-indigo-600">Note:</span> Gambar akan otomatis di-resize (max 1200px) dan dikonversi ke format <strong>WebP</strong> untuk menghemat bandwidth.
                                        </p>
                                    </div>

                                    <!-- Uploaded Images Preview Section -->
                                    @php
                                        preg_match_all('/<img[^>]+src=["\']([^"\']+)["\']/', $content ?? '', $matches);
                                        $existingImages = $matches[1] ?? [];
                                    @endphp
                                    @if(count($existingImages) > 0)
                                    <div class="mb-4 p-3 bg-gray-100 rounded-xl">
                                        <p class="text-xs font-semibold text-gray-600 mb-2 flex items-center gap-1">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                            Gambar dalam Artikel ({{ count($existingImages) }})
                                        </p>
                                        <div class="flex flex-wrap gap-2 max-lg:pt-3">
                                            @foreach($existingImages as $imgUrl)
                                            <div class="relative group">
                                                <img src="{{ $imgUrl }}" class="w-20 h-20 object-cover rounded-lg border border-gray-200 shadow-sm">
                                                <button type="button" wire:click="removeArticleImage('{{ $imgUrl }}')" 
                                                    class="absolute -top-2 -right-2 w-6 h-6 max-lg:-top-5 max-lg:-right-5 max-lg:w-11 max-lg:h-11 max-lg:z-[1] bg-red-500 text-white rounded-full group-focus-within:opacity-100 opacity-0 group-hover:opacity-100 [@media(hover:none)]:opacity-100 transition-opacity flex items-center justify-center shadow-lg"
                                                    title="Hapus gambar">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                                </button>
                                            </div>
                                            @endforeach
                                        </div>
                                    </div>
                                    @endif

                                    <!-- Trix Editor Setup -->
                                    <div wire:ignore 
                                         x-data="{ 
                                            value: @entangle('content'),
                                            isUpdating: false,
                                            editorInitialized: false
                                         }"
                                         x-init="
                                            // Initialize editor on first load
                                            $nextTick(() => {
                                                if ($refs.trix && $refs.trix.editor && value) {
                                                    $refs.trix.editor.loadHTML(value);
                                                    editorInitialized = true;
                                                }
                                            });
                                            
                                            // Watch for external value changes
                                            $watch('value', val => {
                                                if (!isUpdating && $refs.trix && $refs.trix.editor) {
                                                    $refs.trix.editor.loadHTML(val || '');
                                                }
                                            });
                                         ">
                                        <!-- Hidden input for Trix -->
                                        <input id="article-trix-input" type="hidden" :value="value">
                                        <trix-editor x-ref="trix" input="article-trix-input" 
                                            @trix-initialize="if(value) { $refs.trix.editor.loadHTML(value); }"
                                            @trix-change="isUpdating = true; $wire.set('content', $event.target.value); setTimeout(() => isUpdating = false, 100)"
                                            class="trix-content prose max-w-none w-full border-gray-200 focus:border-indigo-500 focus:ring-indigo-500 rounded-xl shadow-sm min-h-[300px]"
                                            placeholder="Start writing nicely formatted content here...">
                                        </trix-editor>
                                        
                                        <p class="text-xs text-gray-500 mt-2">
                                            <span class="font-bold">Tips:</span> Gunakan toolbar di atas untuk H1, Bold, Quote, List, dll. Gambar yang diupload di atas akan otomatis muncul di baris pertama editor.
                                        </p>
                                    </div>
                                </div>
                                
                                @error('content') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            </div>

                            <!-- Published Toggle -->
                            <div>
                                <label class="inline-flex items-center cursor-pointer">
                                    <input type="checkbox" wire:model="is_published" class="sr-only peer">
                                    <div
                                        class="relative w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-indigo-100 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600">
                                    </div>
                                    <span class="ms-3 text-sm font-medium text-gray-700">Publish Article</span>
                                </label>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div
                            class="px-6 py-4 bg-gray-50 border-t border-gray-100 rounded-b-2xl flex items-center justify-end gap-3 modal-hp-foot max-lg:rounded-none">
                            <button type="button" wire:click="closeModal()"
                                class="px-5 py-2.5 text-gray-700 font-medium hover:bg-gray-200 rounded-xl transition-all">
                                Cancel
                            </button>
                            <button type="submit"
                                class="px-6 py-2.5 bg-secondary text-white font-semibold rounded-xl shadow-lg shadow-indigo-500/25 hover:bg-indigo-700 transition-all">
                                <svg class="w-5 h-5 mr-2 inline-block" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4">
                                    </path>
                                </svg> Save Article
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>