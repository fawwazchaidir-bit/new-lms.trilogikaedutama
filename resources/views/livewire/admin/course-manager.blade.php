<div>
    <!-- Header -->
    <div class="flex items-center justify-between mb-8">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Course Management</h1>
            <p class="text-gray-500 text-sm mt-1">Manage your courses, content, and curriculum</p>
        </div>
        <button wire:click="create()" class="inline-flex items-center px-5 py-2.5 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white font-semibold rounded-lg shadow-lg shadow-indigo-500/25 hover:shadow-indigo-500/40 hover:from-indigo-500 hover:to-indigo-600 transition-all duration-200">
            <i class="fad fa-plus mr-2"></i> Add Course
        </button>
    </div>

    <!-- Alert -->
    @if(session()->has('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl mb-6 flex items-center gap-3 animate-fade-in">
            <div class="w-8 h-8 bg-emerald-100 rounded-full flex items-center justify-center flex-shrink-0">
                <i class="fad fa-check text-emerald-600"></i>
            </div>
            <p class="font-medium">{{ session('success') }}</p>
        </div>
    @endif

    <!-- Filters Card -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 mb-6">
        <div class="p-5 flex flex-wrap gap-4 items-center">
            <!-- Search -->
            <div class="relative flex-1 min-w-[280px]">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                    <i class="fad fa-search text-gray-400"></i>
                </div>
                <input wire:model.live.debounce.300ms="search" type="text" 
                    class="w-full pl-11 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none" 
                    placeholder="Search courses by title...">
            </div>
            <!-- Status Filter -->
            <div class="min-w-[180px]">
                <select wire:model.live="statusFilter" class="w-full py-3 px-4 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer">
                    <option value="">All Status</option>
                    <option value="published">✅ Published</option>
                    <option value="draft">📝 Draft</option>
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
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Course</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Category</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Price</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($courses as $course)
                    <tr wire:key="course-{{ $course->id }}" class="hover:bg-gray-50/50 transition-colors duration-150">
                        <!-- Course Info -->
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-4">
                                @if($course->thumbnail)
                                    <img src="{{ Storage::url($course->thumbnail) }}" class="w-20 h-12 object-cover rounded-lg shadow-sm ring-1 ring-gray-100">
                                @else
                                    <div class="w-20 h-12 bg-gradient-to-br from-gray-100 to-gray-200 rounded-lg flex items-center justify-center">
                                        <i class="fad fa-image text-gray-400"></i>
                                    </div>
                                @endif
                                <div class="min-w-0">
                                    <h3 class="font-semibold text-gray-900 truncate max-w-[300px]">{{ $course->title }}</h3>
                                    <p class="text-xs text-gray-500 mt-0.5">
                                        <i class="fad fa-user-tie mr-1"></i> {{ $course->instructor->name ?? 'Unknown' }}
                                    </p>
                                </div>
                            </div>
                        </td>
                        <!-- Category -->
                        <td class="px-6 py-4">
                            <span class="inline-flex items-center px-3 py-1.5 bg-indigo-50 text-indigo-700 rounded-lg text-xs font-semibold">
                                <i class="fad fa-folder mr-1.5"></i>
                                {{ $course->category->name ?? '-' }}
                            </span>
                        </td>
                        <!-- Price -->
                        <td class="px-6 py-4">
                            <span class="font-bold text-gray-900">Rp {{ number_format($course->price, 0, ',', '.') }}</span>
                        </td>
                        <!-- Status -->
                        <td class="px-6 py-4 text-center">
                            <button wire:click="toggleStatus({{ $course->id }})" 
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold transition-all duration-200 {{ $course->status == 'published' ? 'bg-emerald-100 text-emerald-700 hover:bg-emerald-200' : 'bg-amber-100 text-amber-700 hover:bg-amber-200' }}">
                                @if($course->status == 'published')
                                    <span class="w-2 h-2 bg-emerald-500 rounded-full animate-pulse"></span>
                                @else
                                    <span class="w-2 h-2 bg-amber-500 rounded-full"></span>
                                @endif
                                {{ ucfirst($course->status) }}
                            </button>
                        </td>
                        <!-- Actions -->
                        <td class="px-6 py-4">
                            <div class="flex items-center justify-center gap-1">
                                <button wire:click="edit({{ $course->id }})" 
                                    class="w-9 h-9 flex items-center justify-center rounded-lg text-gray-500 hover:text-indigo-600 hover:bg-indigo-50 transition-all" 
                                    title="Quick Edit">
                                    <i class="fad fa-pen text-sm"></i>
                                </button>
                                <a href="{{ route('admin.courses.edit', $course->id) }}" 
                                    class="w-9 h-9 flex items-center justify-center rounded-lg text-gray-500 hover:text-teal-600 hover:bg-teal-50 transition-all" 
                                    title="Edit + Curriculum">
                                    <i class="fad fa-book-open text-sm"></i>
                                </a>
                                <button onclick="confirm('Delete this course permanently?') || event.stopImmediatePropagation()" 
                                    wire:click="delete({{ $course->id }})" 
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
                                    <i class="fad fa-graduation-cap text-gray-400 text-2xl"></i>
                                </div>
                                <p class="text-gray-500 font-medium mb-1">No courses found</p>
                                <p class="text-gray-400 text-sm">Get started by creating your first course</p>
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
    <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; overflow-y: auto;">
        <!-- Backdrop -->
        <div wire:click="closeModal()" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); z-index: 9998;"></div>
        
        <!-- Modal Panel -->
        <div style="position: relative; z-index: 9999; width: 100%; max-width: 640px; margin: 20px; max-height: 90vh; overflow-y: auto;">
            <div class="bg-white rounded-2xl shadow-2xl">
                <!-- Header -->
                <div class="px-6 py-5 border-b border-gray-100">
                    <h3 class="text-xl font-bold text-gray-900">
                        {{ $courseId ? 'Edit Course' : 'Create New Course' }}
                    </h3>
                    <p class="text-sm text-gray-500 mt-1">Fill in the details below</p>
                </div>
                
                <form wire:submit.prevent="store()">
                    <div class="p-6 space-y-5">
                        <!-- Title -->
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                Course Title <span class="text-red-500">*</span>
                            </label>
                            <input type="text" wire:model="title" 
                                class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none" 
                                placeholder="e.g. Complete Web Development Bootcamp">
                            @error('title') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                        </div>

                        <!-- Category & Price -->
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Category <span class="text-red-500">*</span>
                                </label>
                                <select wire:model="category_id" 
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer">
                                    <option value="">Select Category</option>
                                    @foreach($categories as $category)
                                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                                    @endforeach
                                </select>
                                @error('category_id') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Price (Rp) <span class="text-red-500">*</span>
                                </label>
                                <input type="number" wire:model="price" 
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none" 
                                    placeholder="0">
                                @error('price') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <!-- Status & Thumbnail -->
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">Status</label>
                                <select wire:model="status" 
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer">
                                    <option value="draft">📝 Draft</option>
                                    <option value="published">✅ Published</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">Thumbnail</label>
                                <div class="flex items-center gap-3">
                                    @if($existingThumbnail && !$thumbnail)
                                        <img src="{{ Storage::url($existingThumbnail) }}" class="w-16 h-10 object-cover rounded-lg ring-1 ring-gray-200">
                                    @elseif($thumbnail)
                                        <img src="{{ $thumbnail->temporaryUrl() }}" class="w-16 h-10 object-cover rounded-lg ring-2 ring-indigo-400">
                                    @else
                                        <div class="w-16 h-10 bg-gray-100 rounded-lg flex items-center justify-center">
                                            <i class="fad fa-image text-gray-400 text-xs"></i>
                                        </div>
                                    @endif
                                    <label class="flex-1 cursor-pointer">
                                        <div class="px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg text-xs text-gray-600 hover:bg-gray-100 transition text-center">
                                            <i class="fad fa-upload mr-1"></i> Upload
                                        </div>
                                        <input type="file" wire:model="thumbnail" class="hidden" accept="image/*">
                                    </label>
                                </div>
                                <div wire:loading wire:target="thumbnail" class="text-xs text-indigo-600 mt-1">
                                    <i class="fad fa-spinner-third fa-spin mr-1"></i> Uploading...
                                </div>
                                @error('thumbnail') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <!-- Description -->
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                Description <span class="text-red-500">*</span>
                            </label>
                            <textarea wire:model="description" rows="4" 
                                class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none resize-none" 
                                placeholder="Describe what students will learn..."></textarea>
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
                            <span wire:loading.remove wire:target="store">
                                <i class="fad fa-save mr-2"></i> Save Course
                            </span>
                            <span wire:loading wire:target="store">
                                <i class="fad fa-spinner-third fa-spin mr-2"></i> Saving...
                            </span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
</div>
