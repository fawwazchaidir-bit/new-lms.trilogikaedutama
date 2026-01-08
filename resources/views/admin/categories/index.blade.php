<x-cleopatra-layout>
    

    <div class="flex items-center justify-between mb-6">
        <h1 class="h5 font-bold text-gray-800">Categories</h1>
        <a href="{{ route('admin.categories.create') }}" >
            <i class="fad fa-plus mr-2"></i> Add Category
        </a>
    </div>

    @if(session('success'))
        <div class="mb-6 bg-green-50 border-l-4 border-green-500 p-4 rounded flex items-center">
            <i class="fad fa-check-circle text-green-500 mr-3 text-lg"></i>
            <span class="text-green-700 font-medium">{{ session('success') }}</span>
        </div>
    @endif

    <div class="card">
            <div class="card-body">
    {{-- <div class="bg-white rounded-lg shadow-md overflow-hidden"> --}}
        <div class="bg-gradient-to-r from-gray-700 to-gray-800 px-6 py-4 flex items-center justify-between">
            <h2 class="text-black font-semibold"><i class="fad fa-tags mr-2"></i>All Categories</h2>
            <span class="px-3 py-1 bg-white/20 text-black text-sm rounded-full">{{ $categories->total() }} items</span>
        </div>

        
                <div class="px-6 py-6">
                    <table class="w-full max-w-5xl mx-auto table-auto">
                        <thead class="bg-gray-50 border-b border-gray-200">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">ID</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Name</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Slug</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Description</th>
                                <th class="px-6 py-4 text-center text-xs font-semibold text-gray-600 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse($categories as $category)
                            <tr class="hover:bg-gray-50 transition duration-150">
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <span class="px-2.5 py-1 rounded-full font-mono text-xs">{{ $category->id }}</span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="w-8 h-8 bg-indigo-100 rounded-lg flex items-center justify-center mr-3">
                                            <i class="fad fa-folder text-indigo-600 text-sm"></i>
                                        </div>
                                        <span class="font-semibold text-gray-800">{{ $category->name }}</span>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <code class="px-2 py-1 bg-gray-100 text-gray-600 rounded text-xs">{{ $category->slug }}</code>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-500 max-w-xs truncate">
                                    {{ Str::limit($category->description, 50) ?: '-' }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-center">
                                    <div class="flex items-center justify-around space-x-2">
                                        <a href="{{ route('admin.categories.edit', $category->id) }}" 
                                        class="p-2 text-indigo-600 hover:bg-indigo-50 rounded-lg transition" 
                                        title="Edit">
                                            <i class="fad fa-edit"></i>
                                        </a>
                                        <form action="{{ route('admin.categories.destroy', $category->id) }}" method="POST" class="inline" onsubmit="return confirm('Are you sure you want to delete this category?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" 
                                                    class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition" 
                                                    title="Delete">
                                                <i class="fad fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="5" class="px-6 py-12 text-center">
                                    <div class="flex flex-col items-center">
                                        <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mb-4">
                                            <i class="fad fa-folder-open text-gray-400 text-2xl"></i>
                                        </div>
                                        <p class="text-gray-500 font-medium">No categories found</p>
                                        <a href="{{ route('admin.categories.create') }}" class="mt-3 text-indigo-600 hover:text-indigo-800 text-sm font-medium">
                                            <i class="fad fa-plus mr-1"></i> Create your first category
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        {{-- </div> --}}

        @if($categories->hasPages())
        <div class="px-6 py-4 border-t border-gray-200 bg-gray-50">
            {{ $categories->links() }}
        </div>
        @endif
    </div>

    
    
</x-cleopatra-layout>
