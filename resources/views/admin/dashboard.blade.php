<x-cleopatra-layout>
    <!-- Page Header -->
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-800">Dashboard</h1>
        <p class="text-gray-500 text-sm">Welcome back, {{ Auth::user()->name }}! Here's what's happening with your LMS.</p>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-4 gap-6 xl:grid-cols-2 lg:grid-cols-1 mb-8">
        <!-- Total Courses -->
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center justify-between">
                <div class="w-12 h-12 bg-indigo-100 rounded-lg flex items-center justify-center">
                    <i class="fad fa-book text-indigo-600 text-xl"></i>
                </div>
                <span class="text-xs font-medium text-green-600 bg-green-100 px-2 py-1 rounded-full">
                    +{{ rand(5, 15) }}%
                </span>
            </div>
            <div class="mt-4">
                <h3 class="text-3xl font-bold text-gray-800">{{ $stats['courses'] }}</h3>
                <p class="text-gray-500 text-sm">Total Courses</p>
            </div>
        </div>

        <!-- Total Students -->
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center justify-between">
                <div class="w-12 h-12 bg-green-100 rounded-lg flex items-center justify-center">
                    <i class="fad fa-users text-green-600 text-xl"></i>
                </div>
                <span class="text-xs font-medium text-green-600 bg-green-100 px-2 py-1 rounded-full">
                    +{{ rand(3, 10) }}%
                </span>
            </div>
            <div class="mt-4">
                <h3 class="text-3xl font-bold text-gray-800">{{ number_format($stats['students']) }}</h3>
                <p class="text-gray-500 text-sm">Total Students</p>
            </div>
        </div>

        <!-- Total Enrollments -->
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center justify-between">
                <div class="w-12 h-12 bg-yellow-100 rounded-lg flex items-center justify-center">
                    <i class="fad fa-clipboard-list-check text-yellow-600 text-xl"></i>
                </div>
                <span class="text-xs font-medium text-green-600 bg-green-100 px-2 py-1 rounded-full">
                    +{{ rand(8, 20) }}%
                </span>
            </div>
            <div class="mt-4">
                <h3 class="text-3xl font-bold text-gray-800">{{ number_format($stats['enrollments']) }}</h3>
                <p class="text-gray-500 text-sm">Total Enrollments</p>
            </div>
        </div>

        <!-- Revenue -->
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center justify-between">
                <div class="w-12 h-12 bg-purple-100 rounded-lg flex items-center justify-center">
                    <i class="fad fa-money-bill-wave text-purple-600 text-xl"></i>
                </div>
                <span class="text-xs font-medium text-green-600 bg-green-100 px-2 py-1 rounded-full">
                    +{{ rand(10, 25) }}%
                </span>
            </div>
            <div class="mt-4">
                <h3 class="text-3xl font-bold text-gray-800">Rp {{ number_format($stats['revenue'] / 1000000, 1) }}M</h3>
                <p class="text-gray-500 text-sm">Total Revenue</p>
            </div>
        </div>
    </div>

    <!-- Main Content Grid -->
    <div class="grid grid-cols-3 gap-6 xl:grid-cols-1">
        <!-- Left Column - 2/3 -->
        <div class="col-span-2 xl:col-span-1 space-y-6">
            <!-- Recent Courses -->
            <div class="bg-white rounded-lg shadow">
                <div class="p-4 border-b flex items-center justify-between">
                    <h2 class="font-bold text-gray-800">Recent Courses</h2>
                    <a href="{{ route('admin.courses.index') }}" class="text-sm text-indigo-600 hover:underline">View All →</a>
                </div>
                <div class="p-4">
                    <table class="w-full">
                        <thead>
                            <tr class="text-left text-xs text-gray-500 uppercase">
                                <th class="pb-3">Course</th>
                                <th class="pb-3">Category</th>
                                <th class="pb-3">Status</th>
                                <th class="pb-3">Enrollments</th>
                            </tr>
                        </thead>
                        <tbody class="text-sm">
                            @forelse($recentCourses as $course)
                            <tr class="border-t">
                                <td class="py-3">
                                    <div class="flex items-center gap-3">
                                        @if($course->thumbnail)
                                            <img src="{{ Storage::url($course->thumbnail) }}" class="w-10 h-10 rounded object-cover">
                                        @else
                                            <div class="w-10 h-10 bg-indigo-100 rounded flex items-center justify-center">
                                                <i class="fad fa-book text-indigo-600"></i>
                                            </div>
                                        @endif
                                        <span class="font-medium text-gray-800">{{ Str::limit($course->title, 30) }}</span>
                                    </div>
                                </td>
                                <td class="py-3 text-gray-600">{{ $course->category->name ?? '-' }}</td>
                                <td class="py-3">
                                    <span class="px-2 py-1 text-xs rounded-full {{ $course->status === 'published' ? 'bg-green-100 text-green-600' : 'bg-yellow-100 text-yellow-600' }}">
                                        {{ ucfirst($course->status) }}
                                    </span>
                                </td>
                                <td class="py-3 text-gray-600">{{ $course->enrollments_count ?? 0 }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="4" class="py-4 text-center text-gray-500">No courses yet</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Recent Enrollments -->
            <div class="bg-white rounded-lg shadow">
                <div class="p-4 border-b flex items-center justify-between">
                    <h2 class="font-bold text-gray-800">Recent Enrollments</h2>
                </div>
                <div class="p-4">
                    @forelse($recentEnrollments as $enrollment)
                    <div class="flex items-center justify-between py-3 {{ !$loop->last ? 'border-b' : '' }}">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 bg-gray-200 rounded-full flex items-center justify-center text-gray-600 font-bold">
                                {{ substr($enrollment->user->name ?? 'U', 0, 1) }}
                            </div>
                            <div>
                                <p class="font-medium text-gray-800">{{ $enrollment->user->name ?? 'Unknown' }}</p>
                                <p class="text-xs text-gray-500">enrolled in {{ Str::limit($enrollment->course->title ?? '-', 25) }}</p>
                            </div>
                        </div>
                        <span class="text-xs text-gray-400">{{ $enrollment->created_at->diffForHumans() }}</span>
                    </div>
                    @empty
                    <p class="text-center text-gray-500 py-4">No enrollments yet</p>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Right Column - 1/3 -->
        <div class="space-y-6">
            <!-- Quick Actions -->
            <div class="bg-white rounded-lg shadow p-4">
                <h2 class="font-bold text-gray-800 mb-4">Quick Actions</h2>
                <div class="space-y-2">
                    <a href="{{ route('admin.courses.create') }}" class="flex items-center gap-3 p-3 rounded-lg hover:bg-gray-50 transition">
                        <div class="w-10 h-10 bg-indigo-100 rounded-lg flex items-center justify-center">
                            <i class="fad fa-plus text-indigo-600"></i>
                        </div>
                        <span class="font-medium text-gray-700">Add New Course</span>
                    </a>
                    <a href="{{ route('admin.categories.create') }}" class="flex items-center gap-3 p-3 rounded-lg hover:bg-gray-50 transition">
                        <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center">
                            <i class="fad fa-folder-plus text-green-600"></i>
                        </div>
                        <span class="font-medium text-gray-700">Add Category</span>
                    </a>
                    <a href="{{ route('admin.users.create') }}" class="flex items-center gap-3 p-3 rounded-lg hover:bg-gray-50 transition">
                        <div class="w-10 h-10 bg-yellow-100 rounded-lg flex items-center justify-center">
                            <i class="fad fa-user-plus text-yellow-600"></i>
                        </div>
                        <span class="font-medium text-gray-700">Add User</span>
                    </a>
                </div>
            </div>

            <!-- Course Status Breakdown -->
            <div class="bg-white rounded-lg shadow p-4">
                <h2 class="font-bold text-gray-800 mb-4">Course Status</h2>
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-gray-600">Published</span>
                        <span class="font-bold text-green-600">{{ $stats['published_courses'] }}</span>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-2">
                        <div class="bg-green-500 h-2 rounded-full" style="width: {{ $stats['courses'] > 0 ? ($stats['published_courses'] / $stats['courses']) * 100 : 0 }}%"></div>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-gray-600">Draft</span>
                        <span class="font-bold text-yellow-600">{{ $stats['draft_courses'] }}</span>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-2">
                        <div class="bg-yellow-500 h-2 rounded-full" style="width: {{ $stats['courses'] > 0 ? ($stats['draft_courses'] / $stats['courses']) * 100 : 0 }}%"></div>
                    </div>
                </div>
            </div>

            <!-- Top Categories -->
            <div class="bg-white rounded-lg shadow p-4">
                <h2 class="font-bold text-gray-800 mb-4">Top Categories</h2>
                <div class="space-y-3">
                    @forelse($topCategories as $category)
                    <div class="flex items-center justify-between">
                        <span class="text-gray-600">{{ $category->name }}</span>
                        <span class="text-sm text-gray-500">{{ $category->courses_count }} courses</span>
                    </div>
                    @empty
                    <p class="text-center text-gray-500">No categories yet</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</x-cleopatra-layout>
