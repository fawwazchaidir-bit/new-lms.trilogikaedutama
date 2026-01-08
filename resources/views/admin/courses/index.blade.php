<x-cleopatra-layout>
    <div class="flex justify-between items-center mb-6">
        <h1 class="h5">Courses</h1>
        <a href="{{ route('admin.courses.create') }}" class="px-4 py-2 bg-indigo-600 text-white rounded hover:bg-indigo-700 transition">
            <i class="fad fa-plus mr-2"></i> Add Course
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success mb-6">
            {{ session('success') }}
        </div>
    @endif

    <div class="card">
        <div class="card-header">All Courses</div>
        <table class="table-auto w-full text-left">
            <thead>
                <tr>
                    <th class="px-4 py-2 border-r">Thumb</th>
                    <th class="px-4 py-2 border-r">Title</th>
                    <th class="px-4 py-2 border-r">Category</th>
                    <th class="px-4 py-2 border-r">Price</th>
                    <th class="px-4 py-2 border-r">Status</th>
                    <th class="px-4 py-2">Actions</th>
                </tr>
            </thead>
            <tbody class="text-gray-600">
                @foreach($courses as $course)
                <tr>
                    <td class="border border-l-0 px-4 py-2">
                        @if($course->thumbnail)
                            <img src="{{ Storage::url($course->thumbnail) }}" class="w-16 h-10 object-cover rounded">
                        @else
                            <span class="text-xs text-gray-500">No Img</span>
                        @endif
                    </td>
                    <td class="border border-l-0 px-4 py-2 font-bold">{{ $course->title }}</td>
                    <td class="border border-l-0 px-4 py-2">{{ $course->category->name ?? '-' }}</td>
                    <td class="border border-l-0 px-4 py-2">{{ number_format($course->price) }}</td>
                    <td class="border border-l-0 px-4 py-2">
                        <span class="px-2 py-1 rounded text-xs {{ $course->status == 'published' ? 'bg-green-200 text-green-800' : 'bg-gray-200 text-gray-800' }}">
                            {{ ucfirst($course->status) }}
                        </span>
                    </td>
                    <td class="border border-l-0 border-r-0 px-4 py-2">
                        <a href="{{ route('admin.courses.edit', $course->id) }}" class="text-indigo-600 hover:text-indigo-800 mr-2"><i class="fad fa-edit"></i></a>
                        <form action="{{ route('admin.courses.destroy', $course->id) }}" method="POST" class="inline-block" onsubmit="return confirm('Are you sure?')">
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
            {{ $courses->links() }}
        </div>
    </div>
</x-cleopatra-layout>
