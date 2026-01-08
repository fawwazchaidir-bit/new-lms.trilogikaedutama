<x-cleopatra-layout>
    <div class="flex items-center justify-between mb-6">
        <h1 class="h5 font-bold text-gray-800">Edit Category</h1>
        <a href="{{ route('admin.categories.index') }}" class="text-gray-600 hover:text-gray-800 transition">
            <i class="fad fa-arrow-left mr-1"></i> Back to List
        </a>
    </div>

    <div class="bg-white rounded-lg shadow-md overflow-hidden">
        <div class="bg-gradient-to-r from-teal-500 to-cyan-600 px-6 py-4">
            <h2 class="text-white font-semibold"><i class="fad fa-edit mr-2"></i>Edit Category Information</h2>
        </div>
        
        <form action="{{ route('admin.categories.update', $category->id) }}" method="POST" class="p-6">
            @csrf
            @method('PUT')
            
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
                <div>
                    <label for="name" class="block text-sm font-semibold text-gray-700 mb-2">
                        <i class="fad fa-tag text-teal-500 mr-1"></i> Category Name <span class="text-red-500">*</span>
                    </label>
                    <input type="text" 
                           name="name" 
                           id="name" 
                           value="{{ old('name', $category->name) }}"
                           placeholder="Enter category name..."
                           class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:border-teal-500 transition duration-200 @error('name') border-red-500 @enderror" 
                           required>
                    @error('name')
                        <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="description" class="block text-sm font-semibold text-gray-700 mb-2">
                        <i class="fad fa-align-left text-teal-500 mr-1"></i> Description
                    </label>
                    <textarea name="description" 
                              id="description" 
                              rows="4" 
                              placeholder="Enter category description (optional)..."
                              class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:border-teal-500 transition duration-200 resize-none">{{ old('description', $category->description) }}</textarea>
                    <p class="mt-1 text-xs text-gray-500">A brief description to help identify this category.</p>
                </div>
            </div>

            <div class="flex items-center justify-end mt-8 pt-6 border-t border-gray-200">
                <a href="{{ route('admin.categories.index') }}" class="px-6 py-3 text-gray-600 hover:text-gray-800 font-medium transition mr-4">
                    Cancel
                </a>
                <button type="submit" class="px-6 py-3 bg-gradient-to-r from-teal-600 to-cyan-600 text-white font-semibold rounded-lg hover:from-teal-700 hover:to-cyan-700 shadow-md hover:shadow-lg transition duration-200">
                    <i class="fad fa-save mr-2"></i> Update Category
                </button>
            </div>
        </form>
    </div>
</x-cleopatra-layout>
