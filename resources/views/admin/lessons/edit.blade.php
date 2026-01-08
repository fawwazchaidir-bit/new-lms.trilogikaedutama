<x-cleopatra-layout>
    <div class="mb-6">
        <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
            <a href="{{ route('admin.courses.index') }}" class="hover:text-indigo-600">Courses</a>
            <span>/</span>
            <a href="{{ route('admin.courses.edit', ['course' => $course, 'tab' => 'curriculum']) }}" class="hover:text-indigo-600">{{ $course->title }}</a>
            <span>/</span>
            <span>{{ $module->title }}</span>
            <span>/</span>
            <span class="text-gray-800">Edit Lesson</span>
        </div>
        <h1 class="h5">Edit Lesson: {{ $lesson->title }}</h1>
    </div>

    <div class="card p-6 bg-white rounded-lg shadow">
        <form action="{{ route('admin.lessons.update', [$course, $module, $lesson]) }}" method="POST">
            @csrf
            @method('PUT')
            
            <div class="mb-4">
                <label for="title" class="block text-sm font-medium text-gray-700 mb-1">Lesson Title</label>
                <input type="text" name="title" id="title" value="{{ old('title', $lesson->title) }}" 
                       class="w-full p-2 border rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500" 
                       placeholder="e.g. Introduction to Variables" required>
                @error('title') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-2 gap-4 mb-4">
                <div>
                    <label for="type" class="block text-sm font-medium text-gray-700 mb-1">Lesson Type</label>
                    <select name="type" id="type" class="w-full p-2 border rounded-lg focus:ring-2 focus:ring-indigo-500" required>
                        <option value="video" {{ old('type', $lesson->type) == 'video' ? 'selected' : '' }}>📹 Video</option>
                        <option value="text" {{ old('type', $lesson->type) == 'text' ? 'selected' : '' }}>📄 Text/Article</option>
                        <option value="quiz" {{ old('type', $lesson->type) == 'quiz' ? 'selected' : '' }}>❓ Quiz</option>
                    </select>
                </div>
                
                <div>
                    <label for="duration" class="block text-sm font-medium text-gray-700 mb-1">Duration (seconds)</label>
                    <input type="number" name="duration" id="duration" value="{{ old('duration', $lesson->duration) }}" 
                           class="w-full p-2 border rounded-lg focus:ring-2 focus:ring-indigo-500" 
                           placeholder="e.g. 600 for 10 minutes">
                </div>
            </div>

            <div class="mb-4">
                <label for="content" class="block text-sm font-medium text-gray-700 mb-1">Content</label>
                <p class="text-xs text-gray-500 mb-2">For video: paste YouTube/Vimeo URL. For text: write your content.</p>
                <textarea name="content" id="content" rows="8" 
                          class="w-full p-2 border rounded-lg focus:ring-2 focus:ring-indigo-500" 
                          placeholder="https://www.youtube.com/watch?v=... or write your text content here">{{ old('content', $lesson->content) }}</textarea>
            </div>

            <div class="mb-6">
                <label class="flex items-center gap-2">
                    <input type="checkbox" name="is_preview" value="1" {{ old('is_preview', $lesson->is_preview) ? 'checked' : '' }}
                           class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    <span class="text-sm text-gray-700">Allow Preview (non-enrolled users can view this lesson)</span>
                </label>
            </div>

            <div class="flex items-center justify-end gap-4">
                <a href="{{ route('admin.courses.edit', ['course' => $course, 'tab' => 'curriculum']) }}" 
                   class="px-4 py-2 text-gray-600 hover:text-gray-800">Cancel</a>
                <button type="submit" class="px-6 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition">
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</x-cleopatra-layout>
