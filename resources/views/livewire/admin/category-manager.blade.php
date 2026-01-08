<div>
    <!-- Header -->
    <div class="flex items-center justify-between mb-8">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Category Management</h1>
            <p class="text-gray-500 text-sm mt-1">Organize your courses into categories</p>
        </div>
        <button wire:click="create()" class="inline-flex items-center px-5 py-2.5 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white font-semibold rounded-lg shadow-lg shadow-indigo-500/25 hover:shadow-indigo-500/40 hover:from-indigo-500 hover:to-indigo-600 transition-all duration-200">
            <i class="fad fa-plus mr-2"></i> Add Category
        </button>
    </div>

    <!-- Alert -->
    @if(session()->has('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl mb-6 flex items-center gap-3">
            <div class="w-8 h-8 bg-emerald-100 rounded-full flex items-center justify-center flex-shrink-0">
                <i class="fad fa-check text-emerald-600"></i>
            </div>
            <p class="font-medium">{{ session('success') }}</p>
        </div>
    @endif

    <!-- Search Card -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 mb-6">
        <div class="p-5">
            <div class="relative max-w-md">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                    <i class="fad fa-search text-gray-400"></i>
                </div>
                <input wire:model.live.debounce.300ms="search" type="text" 
                    class="w-full pl-11 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none" 
                    placeholder="Search categories...">
            </div>
        </div>
    </div>

    <!-- Table Card -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-100">
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider w-20">ID</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Name</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Slug</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Description</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider w-32">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($categories as $category)
                    <tr wire:key="category-{{ $category->id }}" class="hover:bg-gray-50/50 transition-colors duration-150">
                        <td class="px-6 py-4 text-sm text-gray-500 font-mono">
                            #{{ $category->id }}
                        </td>
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 bg-gradient-to-br from-indigo-500 to-purple-600 rounded-xl flex items-center justify-center shadow-lg shadow-indigo-500/20">
                                    <i class="fad fa-folder text-white"></i>
                                </div>
                                <span class="font-semibold text-gray-900">{{ $category->name }}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <code class="px-3 py-1.5 bg-gray-100 text-gray-600 rounded-lg text-xs font-mono">{{ $category->slug }}</code>
                        </td>
                        <td class="px-6 py-4">
                            <p class="text-sm text-gray-500 max-w-xs truncate">{{ $category->description ?: '-' }}</p>
                        </td>
                        <td class="px-6 py-4">
                            <div class="flex items-center justify-center gap-1">
                                <button wire:click="edit({{ $category->id }})" 
                                    class="w-9 h-9 flex items-center justify-center rounded-lg text-gray-500 hover:text-indigo-600 hover:bg-indigo-50 transition-all" 
                                    title="Edit">
                                    <i class="fad fa-pen text-sm"></i>
                                </button>
                                <button onclick="confirm('Delete this category?') || event.stopImmediatePropagation()" 
                                    wire:click="delete({{ $category->id }})" 
                                    class="w-9 h-9 flex items-center justify-center rounded-lg text-gray-500 hover:text-red-600 hover:bg-red-50 transition-all" 
                                    title="Delete">
                                    <i class="fad fa-trash text-sm"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-6 py-16 text-center">
                            <div class="flex flex-col items-center">
                                <div class="w-16 h-16 bg-gray-100 rounded-2xl flex items-center justify-center mb-4">
                                    <i class="fad fa-folder-open text-gray-400 text-2xl"></i>
                                </div>
                                <p class="text-gray-500 font-medium mb-1">No categories found</p>
                                <p class="text-gray-400 text-sm">Create your first category to organize courses</p>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        @if($categories->hasPages())
        <div class="px-6 py-4 border-t border-gray-100 bg-gray-50/50">
            {{ $categories->links() }}
        </div>
        @endif
    </div>

    <!-- Modal -->
    @if($isOpen)
    <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 9999; display: flex; align-items: center; justify-content: center;">
        <!-- Backdrop -->
        <div wire:click="closeModal()" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); z-index: 9998;"></div>
        
        <!-- Modal Panel -->
        <div style="position: relative; z-index: 9999; width: 100%; max-width: 480px; margin: 20px;">
            <div class="bg-white rounded-2xl shadow-2xl">
                <!-- Header -->
                <div class="px-6 py-5 border-b border-gray-100">
                    <h3 class="text-xl font-bold text-gray-900">
                        {{ $categoryId ? 'Edit Category' : 'Create New Category' }}
                    </h3>
                </div>
                
                <form wire:submit.prevent="store()">
                    <div class="p-6 space-y-5">
                        <!-- Name -->
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                Category Name <span class="text-red-500">*</span>
                            </label>
                            <input type="text" wire:model="name" 
                                class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none" 
                                placeholder="e.g. Web Development">
                            @error('name') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                        </div>

                        <!-- Description -->
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                Description <span class="text-gray-400 font-normal">(optional)</span>
                            </label>
                            <textarea wire:model="description" rows="3" 
                                class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none resize-none" 
                                placeholder="Brief description of this category..."></textarea>
                            @error('description') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <!-- Footer -->
                    <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 rounded-b-2xl flex items-center justify-end gap-3">
                        <button type="button" wire:click="closeModal()" 
                            class="px-5 py-2.5 text-gray-700 font-medium hover:bg-gray-200 rounded-xl transition-all">
                            Cancel
                        </button>
                        <button type="submit" 
                            class="px-6 py-2.5 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white font-semibold rounded-xl shadow-lg shadow-indigo-500/25 hover:shadow-indigo-500/40 transition-all">
                            <i class="fad fa-save mr-2"></i> Save Category
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
</div>
