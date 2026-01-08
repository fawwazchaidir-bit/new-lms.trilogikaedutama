<x-cleopatra-layout>
    <div class="flex justify-between items-center mb-6">
        <h1 class="h5">Categories</h1>
        <a href="{{ route('admin.categories.create') }}" class="px-4 py-2 bg-indigo-600 text-white rounded hover:bg-indigo-700 transition">
            <i class="fad fa-plus mr-2"></i> Add Category
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success mb-6">
            {{ session('success') }}
        </div>
    @endif

    <div class="card">
        <div class="card-header">All Categories</div>
        <table class="table-auto w-full text-left">
            <thead>
                <tr>
                    <th class="px-4 py-2 border-r">ID</th>
                    <th class="px-4 py-2 border-r">Name</th>
                    <th class="px-4 py-2 border-r">Slug</th>
                    <th class="px-4 py-2 border-r">Description</th>
                    <th class="px-4 py-2">Actions</th>
                </tr>
            </thead>
            <tbody class="text-gray-600">
                @foreach($categories as $category)
                <tr>
                    <td class="border border-l-0 px-4 py-2">{{ $category->id }}</td>
                    <td class="border border-l-0 px-4 py-2 font-bold">{{ $category->name }}</td>
                    <td class="border border-l-0 px-4 py-2">{{ $category->slug }}</td>
                    <td class="border border-l-0 px-4 py-2">{{ Str::limit($category->description, 50) }}</td>
                    <td class="border border-l-0 border-r-0 px-4 py-2">
                        <a href="{{ route('admin.categories.edit', $category->id) }}" class="text-indigo-600 hover:text-indigo-800 mr-2"><i class="fad fa-edit"></i></a>
                        <form action="{{ route('admin.categories.destroy', $category->id) }}" method="POST" class="inline-block" onsubmit="return confirm('Are you sure?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-600 hover:text-red-800"><i class="fad fa-trash"></i></button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        <div class="p-4">
            {{ $categories->links() }}
        </div>
    </div>
</x-cleopatra-layout>
