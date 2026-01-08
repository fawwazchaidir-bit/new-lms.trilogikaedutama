<x-cleopatra-layout>
    <div class="flex items-center justify-between mb-6">
        <h1 class="h5 font-bold text-gray-800">Courses</h1>
        <a href="{{ route('admin.courses.create') }}" class="px-5 py-2.5 bg-gradient-to-r from-indigo-600 to-purple-600 text-white font-semibold rounded-lg hover:from-indigo-700 hover:to-purple-700 shadow-md hover:shadow-lg transition duration-200">
            <i class="fad fa-plus mr-2"></i> Add Course
        </a>
    </div>

    @if(session('success'))
        <div class="mb-6 bg-green-50 border-l-4 border-green-500 p-4 rounded flex items-center">
            <i class="fad fa-check-circle text-green-500 mr-3 text-lg"></i>
            <span class="text-green-700 font-medium">{{ session('success') }}</span>
        </div>
    @endif

    <div class="bg-white rounded-lg shadow-md overflow-hidden">
        <div class="bg-gradient-to-r from-gray-700 to-gray-800 px-6 py-4 flex items-center justify-between">
            <h2 class="text-white font-semibold"><i class="fad fa-book mr-2"></i>All Courses</h2>
            <span class="px-3 py-1 bg-white/20 text-white text-sm rounded-full">{{ $courses->total() }} items</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Course</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Category</th>
                        <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Price</th>
                        <th class="px-6 py-4 text-center text-xs font-semibold text-gray-600 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-4 text-center text-xs font-semibold text-gray-600 uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($courses as $course)
                    <tr class="hover:bg-gray-50 transition duration-150">
                        <td class="px-6 py-4">
                            <div class="flex items-center">
                                @if($course->thumbnail)
                                    <img src="{{ Storage::url($course->thumbnail) }}" class="w-16 h-10 object-cover rounded-lg shadow-sm mr-4">
                                @else
                                    <div class="w-16 h-10 bg-gray-200 rounded-lg flex items-center justify-center mr-4">
                                        <i class="fad fa-image text-gray-400"></i>
                                    </div>
                                @endif
                                <div>
                                    <p class="font-semibold text-gray-800">{{ Str::limit($course->title, 40) }}</p>
                                    <p class="text-xs text-gray-500">{{ Str::limit($course->slug, 30) }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if($course->category)
                                <span class="px-3 py-1 bg-indigo-50 text-indigo-700 rounded-full text-xs font-medium">
                                    {{ $course->category->name }}
                                </span>
                            @else
                                <span class="text-gray-400 text-sm">-</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if($course->price > 0)
                                <span class="font-semibold text-gray-800">Rp {{ number_format($course->price, 0, ',', '.') }}</span>
                            @else
                                <span class="px-2 py-1 bg-green-100 text-green-700 rounded-full text-xs font-semibold">FREE</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-center">
                            @if($course->status == 'published')
                                <span class="px-3 py-1 bg-green-100 text-green-800 rounded-full text-xs font-semibold inline-flex items-center">
                                    <span class="w-2 h-2 bg-green-500 rounded-full mr-1.5"></span> Published
                                </span>
                            @else
                                <span class="px-3 py-1 bg-gray-100 text-gray-600 rounded-full text-xs font-semibold inline-flex items-center">
                                    <span class="w-2 h-2 bg-gray-400 rounded-full mr-1.5"></span> Draft
                                </span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-center">
                            <div class="flex items-center justify-center space-x-2">
                                <a href="{{ route('admin.courses.edit', $course->id) }}" 
                                   class="p-2 text-indigo-600 hover:bg-indigo-50 rounded-lg transition" 
                                   title="Edit">
                                    <i class="fad fa-edit"></i>
                                </a>
                                <form action="{{ route('admin.courses.destroy', $course->id) }}" method="POST" class="inline" onsubmit="return confirm('Are you sure you want to delete this course?')">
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
                                    <i class="fad fa-book-open text-gray-400 text-2xl"></i>
                                </div>
                                <p class="text-gray-500 font-medium">No courses found</p>
                                <a href="{{ route('admin.courses.create') }}" class="mt-3 text-indigo-600 hover:text-indigo-800 text-sm font-medium">
                                    <i class="fad fa-plus mr-1"></i> Create your first course
                                </a>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($courses->hasPages())
        <div class="px-6 py-4 border-t border-gray-200 bg-gray-50">
            {{ $courses->links() }}
        </div>
        @endif
    </div>
</x-cleopatra-layout>
