<x-cleopatra-layout>
    <!-- Header -->
    <div class="mb-8">
        <div class="flex items-center justify-between">
            <div>
                <a href="{{ route('admin.courses.index') }}" class="inline-flex items-center text-sm text-gray-500 hover:text-indigo-600 transition mb-2">
                    <i class="fad fa-arrow-left mr-2"></i> Back to Courses
                </a>
                <h1 class="text-2xl font-bold text-gray-900">{{ $course->title }}</h1>
            </div>
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center px-3 py-1.5 rounded-full text-xs font-bold {{ $course->status == 'published' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                    @if($course->status == 'published')
                        <span class="w-2 h-2 bg-emerald-500 rounded-full mr-1.5"></span>
                    @else
                        <span class="w-2 h-2 bg-amber-500 rounded-full mr-1.5"></span>
                    @endif
                    {{ ucfirst($course->status) }}
                </span>
            </div>
        </div>
    </div>

    <!-- Tabs -->
    <div class="mb-6">
        <div class="border-b border-gray-200">
            <nav class="-mb-px flex space-x-1">
                <a href="{{ route('admin.courses.edit', $course) }}" 
                    class="inline-flex items-center gap-2 py-3 px-4 border-b-2 font-medium text-sm transition-all {{ request('tab') !== 'curriculum' 
                        ? 'border-indigo-500 text-indigo-600 bg-indigo-50/50' 
                        : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                    <i class="fad fa-info-circle"></i>
                    Course Info
                </a>
                <a href="{{ route('admin.courses.edit', ['course' => $course, 'tab' => 'curriculum']) }}" 
                    class="inline-flex items-center gap-2 py-3 px-4 border-b-2 font-medium text-sm transition-all {{ request('tab') === 'curriculum' 
                        ? 'border-indigo-500 text-indigo-600 bg-indigo-50/50' 
                        : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                    <i class="fad fa-book-open"></i>
                    Curriculum
                    <span class="inline-flex items-center justify-center w-6 h-6 text-xs bg-gray-200 text-gray-600 rounded-full font-bold">{{ $course->modules->count() }}</span>
                </a>
            </nav>
        </div>
    </div>

    @if(request('tab') === 'curriculum')
        <!-- Curriculum Tab (Livewire) -->
        <livewire:admin.course-curriculum :course="$course" />
    @else
        <!-- Course Info Tab -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-5 border-b border-gray-100 bg-gradient-to-r from-slate-50 to-gray-50">
                <h2 class="font-bold text-gray-900 flex items-center gap-2">
                    <i class="fad fa-edit text-indigo-600"></i>
                    Edit Course Information
                </h2>
            </div>
            
            <form action="{{ route('admin.courses.update', $course->id) }}" method="POST" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                
                <div class="p-6 space-y-6 max-w-4xl">
                    <!-- Title -->
                    <div>
                        <label for="title" class="block text-sm font-semibold text-gray-700 mb-2">
                            Course Title <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="title" id="title" value="{{ $course->title }}" 
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none" 
                            required>
                        @error('title') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                    </div>

                    <!-- Category & Status -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label for="category_id" class="block text-sm font-semibold text-gray-700 mb-2">
                                Category <span class="text-red-500">*</span>
                            </label>
                            <select name="category_id" id="category_id" 
                                class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer" 
                                required>
                                @foreach($categories as $category)
                                    <option value="{{ $category->id }}" {{ $course->category_id == $category->id ? 'selected' : '' }}>
                                        {{ $category->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="status" class="block text-sm font-semibold text-gray-700 mb-2">Status</label>
                            <select name="status" id="status" 
                                class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer" 
                                required>
                                <option value="draft" {{ $course->status == 'draft' ? 'selected' : '' }}>📝 Draft</option>
                                <option value="published" {{ $course->status == 'published' ? 'selected' : '' }}>✅ Published</option>
                            </select>
                        </div>
                    </div>

                    <!-- Price -->
                    <div class="max-w-xs">
                        <label for="price" class="block text-sm font-semibold text-gray-700 mb-2">
                            Price (Rp) <span class="text-red-500">*</span>
                        </label>
                        <input type="number" name="price" id="price" value="{{ $course->price }}" 
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none" 
                            required>
                    </div>

                    <!-- Thumbnail -->
                    <div>
                        <label for="thumbnail" class="block text-sm font-semibold text-gray-700 mb-2">Thumbnail</label>
                        <div class="flex items-start gap-4">
                            @if($course->thumbnail)
                                <img src="{{ Storage::url($course->thumbnail) }}" class="w-32 h-20 object-cover rounded-xl ring-1 ring-gray-200">
                            @else
                                <div class="w-32 h-20 bg-gray-100 rounded-xl flex items-center justify-center">
                                    <i class="fad fa-image text-gray-400 text-xl"></i>
                                </div>
                            @endif
                            <div class="flex-1">
                                <label class="cursor-pointer">
                                    <div class="px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-100 transition text-center">
                                        <i class="fad fa-upload mr-2"></i> Choose new thumbnail
                                    </div>
                                    <input type="file" name="thumbnail" id="thumbnail" class="hidden" accept="image/*">
                                </label>
                                <p class="text-xs text-gray-500 mt-2">PNG, JPG, or GIF. Max 2MB.</p>
                            </div>
                        </div>
                    </div>

                    <!-- Description -->
                    <div>
                        <label for="description" class="block text-sm font-semibold text-gray-700 mb-2">
                            Description <span class="text-red-500">*</span>
                        </label>
                        <textarea name="description" id="description" rows="5" 
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none resize-none" 
                            required>{{ $course->description }}</textarea>
                    </div>
                </div>

                <!-- Footer -->
                <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex items-center justify-end gap-3">
                    <a href="{{ route('admin.courses.index') }}" 
                        class="px-5 py-2.5 text-gray-700 font-medium hover:bg-gray-200 rounded-xl transition-all">
                        Cancel
                    </a>
                    <button type="submit" 
                        class="px-6 py-2.5 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white font-semibold rounded-xl shadow-lg shadow-indigo-500/25 hover:shadow-indigo-500/40 transition-all">
                        <i class="fad fa-save mr-2"></i> Update Course
                    </button>
                </div>
            </form>
        </div>
    @endif
</x-cleopatra-layout>
