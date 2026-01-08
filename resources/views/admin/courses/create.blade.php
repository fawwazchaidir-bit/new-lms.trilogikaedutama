<x-cleopatra-layout>
    <div class="flex items-center justify-between mb-6">
        <h1 class="h5 font-bold text-gray-800">Create Course</h1>
        <a href="{{ route('admin.courses.index') }}" class="text-gray-600 hover:text-gray-800 transition">
            <i class="fad fa-arrow-left mr-1"></i> Back to List
        </a>
    </div>

    <div class="bg-white rounded-lg shadow-md overflow-hidden">
        <div class="bg-gradient-to-r from-indigo-500 to-purple-600 px-6 py-4">
            <h2 class="text-white font-semibold"><i class="fad fa-book-open mr-2"></i>Course Information</h2>
        </div>
        
        <form action="{{ route('admin.courses.store') }}" method="POST" enctype="multipart/form-data" class="p-6">
            @csrf
            
            @if ($errors->any())
                <div class="mb-6 bg-red-50 border-l-4 border-red-500 p-4 rounded">
                    <div class="flex items-center">
                        <i class="fad fa-exclamation-circle text-red-500 mr-2"></i>
                        <span class="text-red-700 font-medium">Please fix the following errors:</span>
                    </div>
                    <ul class="mt-2 list-disc list-inside text-red-600 text-sm">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="space-y-6">
                <!-- Row 1: Title & Category -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label for="title" class="block text-sm font-semibold text-gray-700 mb-2">
                            <i class="fad fa-heading text-indigo-500 mr-1"></i> Course Title <span class="text-red-500">*</span>
                        </label>
                        <input type="text" 
                               name="title" 
                               id="title" 
                               value="{{ old('title') }}"
                               placeholder="Enter course title..."
                               class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200" 
                               required>
                    </div>

                    <div>
                        <label for="category_id" class="block text-sm font-semibold text-gray-700 mb-2">
                            <i class="fad fa-folder text-indigo-500 mr-1"></i> Category <span class="text-red-500">*</span>
                        </label>
                        <select name="category_id" 
                                id="category_id" 
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 bg-white" 
                                required>
                            <option value="">-- Select Category --</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" {{ old('category_id') == $category->id ? 'selected' : '' }}>
                                    {{ $category->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Row 2: Price -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label for="price" class="block text-sm font-semibold text-gray-700 mb-2">
                            <i class="fad fa-money-bill-wave text-indigo-500 mr-1"></i> Price (IDR) <span class="text-red-500">*</span>
                        </label>
                        <input type="number" 
                               name="price" 
                               id="price" 
                               value="{{ old('price', 0) }}"
                               placeholder="0"
                               min="0"
                               class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200" 
                               required>
                        <p class="mt-1 text-xs text-gray-500">Set to 0 for free courses.</p>
                    </div>

                    <div>
                        <label for="thumbnail" class="block text-sm font-semibold text-gray-700 mb-2">
                            <i class="fad fa-image text-indigo-500 mr-1"></i> Thumbnail Image
                        </label>
                        <div class="relative">
                            <input type="file" 
                                   name="thumbnail" 
                                   id="thumbnail" 
                                   accept="image/*"
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                        </div>
                        <p class="mt-1 text-xs text-gray-500">Recommended: 800x450px (16:9 ratio). Max 2MB.</p>
                    </div>
                </div>

                <!-- Row 3: Description -->
                <div>
                    <label for="description" class="block text-sm font-semibold text-gray-700 mb-2">
                        <i class="fad fa-align-left text-indigo-500 mr-1"></i> Description <span class="text-red-500">*</span>
                    </label>
                    <textarea name="description" 
                              id="description" 
                              rows="5" 
                              placeholder="Describe what students will learn in this course..."
                              class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 resize-none" 
                              required>{{ old('description') }}</textarea>
                </div>
            </div>

            <div class="flex items-center justify-end mt-8 pt-6 border-t border-gray-200">
                <a href="{{ route('admin.courses.index') }}" class="px-6 py-3 text-gray-600 hover:text-gray-800 font-medium transition mr-4">
                    Cancel
                </a>
                <button type="submit" class="px-6 py-3 bg-gradient-to-r from-indigo-600 to-purple-600 text-white font-semibold rounded-lg hover:from-indigo-700 hover:to-purple-700 shadow-md hover:shadow-lg transition duration-200">
                    <i class="fad fa-save mr-2"></i> Create Course
                </button>
            </div>
        </form>
    </div>
</x-cleopatra-layout>
