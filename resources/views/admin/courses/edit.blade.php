<x-cleopatra-layout>
    <div class="mb-6">
        <div class="flex items-center justify-between">
            <h1 class="h5">Edit Course: {{ $course->title }}</h1>
            <a href="{{ route('admin.courses.index') }}" class="text-sm text-gray-600 hover:text-gray-800">
                ← Back to Courses
            </a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
    {{-- <div class="bg-white rounded-lg shadow-md overflow-hidden"> --}}
        <div class="bg-gradient-to-r from-teal-500 to-cyan-600 px-6 py-4">
            <h2 class="text-black font-semibold"><i class="fad fa-edit mr-2"></i>Edit Course Information</h2>
        </div>
    @endif

    <!-- Tabs -->
    <div class="mb-6">
        <div class="border-b border-gray-200">
            <nav class="-mb-px flex space-x-8">
                <a href="{{ route('admin.courses.edit', $course) }}" 
                   class="py-4 px-1 border-b-2 font-medium text-sm {{ request('tab') !== 'curriculum' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                    Course Info
                </a>
                <a href="{{ route('admin.courses.edit', ['course' => $course, 'tab' => 'curriculum']) }}" 
                   class="py-4 px-1 border-b-2 font-medium text-sm {{ request('tab') === 'curriculum' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                    Curriculum
                    <span class="ml-2 py-0.5 px-2 text-xs bg-gray-200 rounded-full">{{ $course->modules->count() }} modules</span>
                </a>
            </nav>
        </div>
    </div>

    @if(request('tab') === 'curriculum')
        <!-- Curriculum Tab -->
        <div class="space-y-4">
            <!-- Add Module Button -->
            <div class="flex justify-end mb-4">
                <button onclick="document.getElementById('addModuleModal').classList.remove('hidden')" 
                        class="px-4 py-2 bg-indigo-600 text-white rounded hover:bg-indigo-700 transition flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                    </svg>
                    Add Module
                </button>
            </div>

            <!-- Modules List -->
            @forelse($course->modules()->orderBy('order')->get() as $module)
            <div class="card bg-white rounded-lg shadow">
                <div class="p-4 bg-gray-50 border-b flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <span class="w-8 h-8 bg-indigo-100 text-indigo-600 rounded-full flex items-center justify-center font-bold text-sm">{{ $loop->iteration }}</span>
                        <div>
                            <h3 class="font-semibold text-gray-800">{{ $module->title }}</h3>
                            <p class="text-xs text-gray-500">{{ $module->lessons->count() }} lessons</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button onclick="editModule({{ $module->id }}, '{{ $module->title }}')" class="text-gray-500 hover:text-indigo-600 p-1">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                            </svg>
                        </button>
                        <form action="{{ route('admin.modules.destroy', [$course, $module]) }}" method="POST" class="inline" onsubmit="return confirm('Delete this module and all lessons?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-gray-500 hover:text-red-600 p-1">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                </svg>
                            </button>
                        </form>
                    </div>
                </div>
                
                <!-- Lessons -->
                <div class="p-4 space-y-2">
                    @foreach($module->lessons as $lesson)
                    <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition">
                        <div class="flex items-center gap-3">
                            @if($lesson->type === 'video')
                                <span class="w-8 h-8 bg-red-100 text-red-600 rounded flex items-center justify-center">
                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                </span>
                            @elseif($lesson->type === 'text')
                                <span class="w-8 h-8 bg-blue-100 text-blue-600 rounded flex items-center justify-center">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                    </svg>
                                </span>
                            @else
                                <span class="w-8 h-8 bg-yellow-100 text-yellow-600 rounded flex items-center justify-center">?</span>
                            @endif
                            <div>
                                <p class="font-medium text-gray-800">{{ $lesson->title }}</p>
                                <div class="flex items-center gap-2 text-xs text-gray-500">
                                    <span>{{ ucfirst($lesson->type) }}</span>
                                    @if($lesson->duration)
                                        <span>• {{ gmdate('i:s', $lesson->duration) }}</span>
                                    @endif
                                    @if($lesson->is_preview)
                                        <span class="bg-green-100 text-green-600 px-1.5 py-0.5 rounded">Preview</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('admin.lessons.edit', [$course, $module, $lesson]) }}" class="text-gray-500 hover:text-indigo-600 p-1">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                </svg>
                            </a>
                            <form action="{{ route('admin.lessons.destroy', [$course, $module, $lesson]) }}" method="POST" class="inline" onsubmit="return confirm('Delete this lesson?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-gray-500 hover:text-red-600 p-1">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                    </svg>
                                </button>
                            </form>
                        </div>
                    </div>
                    @endforeach
                    
                    <!-- Add Lesson Button -->
                    <a href="{{ route('admin.lessons.create', [$course, $module]) }}" 
                       class="flex items-center justify-center gap-2 p-3 border-2 border-dashed border-gray-300 rounded-lg text-gray-500 hover:border-indigo-400 hover:text-indigo-600 transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                        </svg>
                        Add Lesson
                    </a>
                </div>
            </div>
            @empty
            <div class="text-center py-12 bg-white rounded-lg shadow">
                <svg class="w-16 h-16 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                </svg>
                <p class="text-gray-500 mb-4">No modules yet. Start building your curriculum!</p>
                <button onclick="document.getElementById('addModuleModal').classList.remove('hidden')" 
                        class="px-4 py-2 bg-indigo-600 text-white rounded hover:bg-indigo-700 transition">
                    Add First Module
                </button>
            </div>
            @endforelse
        </div>

        <!-- Add Module Modal -->
        <div id="addModuleModal" class="hidden fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-center justify-center min-h-screen px-4">
                <div class="fixed inset-0 bg-black opacity-50" onclick="document.getElementById('addModuleModal').classList.add('hidden')"></div>
                <div class="relative bg-white rounded-lg shadow-xl max-w-md w-full p-6">
                    <h3 class="text-lg font-semibold mb-4">Add New Module</h3>
                    <form action="{{ route('admin.modules.store', $course) }}" method="POST">
                        @csrf
                        <div class="mb-4">
                            <label class="block text-sm font-medium text-gray-700 mb-1">Module Title</label>
                            <input type="text" name="title" class="w-full p-2 border rounded-lg focus:ring-2 focus:ring-indigo-500" placeholder="e.g. Introduction" required>
                        </div>
                        <div class="flex justify-end gap-2">
                            <button type="button" onclick="document.getElementById('addModuleModal').classList.add('hidden')" class="px-4 py-2 text-gray-600 hover:text-gray-800">Cancel</button>
                            <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded hover:bg-indigo-700">Add Module</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Edit Module Modal -->
        <div id="editModuleModal" class="hidden fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-center justify-center min-h-screen px-4">
                <div class="fixed inset-0 bg-black opacity-50" onclick="document.getElementById('editModuleModal').classList.add('hidden')"></div>
                <div class="relative bg-white rounded-lg shadow-xl max-w-md w-full p-6">
                    <h3 class="text-lg font-semibold mb-4">Edit Module</h3>
                    <form id="editModuleForm" method="POST">
                        @csrf
                        @method('PUT')
                        <div class="mb-4">
                            <label class="block text-sm font-medium text-gray-700 mb-1">Module Title</label>
                            <input type="text" name="title" id="editModuleTitle" class="w-full p-2 border rounded-lg focus:ring-2 focus:ring-indigo-500" required>
                        </div>
                        <div class="flex justify-end gap-2">
                            <button type="button" onclick="document.getElementById('editModuleModal').classList.add('hidden')" class="px-4 py-2 text-gray-600 hover:text-gray-800">Cancel</button>
                            <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded hover:bg-indigo-700">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <script>
            function editModule(moduleId, title) {
                document.getElementById('editModuleTitle').value = title;
                document.getElementById('editModuleForm').action = "{{ url('admin/courses/' . $course->id . '/modules') }}/" + moduleId;
                document.getElementById('editModuleModal').classList.remove('hidden');
            }
        </script>
    @else
        <!-- Course Info Tab -->
        <div class="card p-6">
            <form action="{{ route('admin.courses.update', $course->id) }}" method="POST" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                
                <div class="grid grid-cols-2 gap-6">
                    <div class="mb-4">
                        <label for="title" class="block text-sm font-medium text-gray-700">Course Title</label>
                        <input type="text" name="title" id="title" value="{{ $course->title }}" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring focus:ring-indigo-500 focus:ring-opacity-50 p-2 border" required>
                    </div>

                    <div class="mb-4">
                        <label for="category_id" class="block text-sm font-medium text-gray-700">Category</label>
                        <select name="category_id" id="category_id" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring focus:ring-indigo-500 focus:ring-opacity-50 p-2 border" required>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" {{ $course->category_id == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-6">
                    <div class="mb-4">
                        <label for="price" class="block text-sm font-medium text-gray-700">Price</label>
                        <input type="number" name="price" id="price" value="{{ $course->price }}" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring focus:ring-indigo-500 focus:ring-opacity-50 p-2 border" required>
                    </div>

                    <div class="mb-4">
                        <label for="status" class="block text-sm font-medium text-gray-700">Status</label>
                        <select name="status" id="status" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring focus:ring-indigo-500 focus:ring-opacity-50 p-2 border" required>
                            <option value="draft" {{ $course->status == 'draft' ? 'selected' : '' }}>Draft</option>
                            <option value="published" {{ $course->status == 'published' ? 'selected' : '' }}>Published</option>
                        </select>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="thumbnail" class="block text-sm font-medium text-gray-700">Thumbnail</label>
                    @if($course->thumbnail)
                        <div class="mb-2">
                            <img src="{{ Storage::url($course->thumbnail) }}" class="w-32 h-20 object-cover rounded">
                        </div>
                    @endif
                    <input type="file" name="thumbnail" id="thumbnail" class="mt-1 block w-full p-2 border">
                </div>

                <div class="mb-4">
                    <label for="description" class="block text-sm font-medium text-gray-700">Description</label>
                    <textarea name="description" id="description" rows="5" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring focus:ring-indigo-500 focus:ring-opacity-50 p-2 border" required>{{ $course->description }}</textarea>
                </div>

            <div class="flex items-center justify-end mt-8 pt-6 border-t border-gray-200">
                <a href="{{ route('admin.courses.index') }}" class="px-6 py-3 text-gray-600 hover:text-gray-800 font-medium transition mr-4">
                    Cancel
                </a>
                <button type="submit" class="btn-gray">
                    <i class="fad fa-save mr-2"></i> Update Course
                </button>
            </div>
        </form>
    </div>
</div>
</x-cleopatra-layout>
