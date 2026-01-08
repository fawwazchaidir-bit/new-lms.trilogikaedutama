<x-cleopatra-layout>
    <!-- Page Header -->
    <div style="margin-bottom: 2rem;">
        <h1 class="h5" style="margin-bottom: 0.5rem;">Dashboard</h1>
        <p style="color: #6b7280; font-size: 0.875rem;">Welcome back, {{ Auth::user()->name }}! Here's what's happening with your LMS.</p>
    </div>

    <!-- Stats Cards - Using inline flex for guaranteed layout -->
    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 1.5rem; margin-bottom: 2rem;">
        <!-- Total Courses -->
        <div class="card" style="padding: 1.5rem;">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem;">
                <div style="width: 3rem; height: 3rem; background-color: #e0e7ff; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center;">
                    <i class="fad fa-book" style="color: #4f46e5; font-size: 1.25rem;"></i>
                </div>
                <span style="font-size: 0.75rem; font-weight: 500; color: #059669; background-color: #d1fae5; padding: 0.25rem 0.5rem; border-radius: 9999px;">
                    +{{ rand(5, 15) }}%
                </span>
            </div>
            <h3 style="font-size: 2rem; font-weight: 700; color: #1f2937;">{{ $stats['courses'] }}</h3>
            <p style="color: #6b7280; font-size: 0.875rem; margin-top: 0.25rem;">Total Courses</p>
        </div>

        <!-- Total Students -->
        <div class="card" style="padding: 1.5rem;">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem;">
                <div style="width: 3rem; height: 3rem; background-color: #d1fae5; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center;">
                    <i class="fad fa-users" style="color: #059669; font-size: 1.25rem;"></i>
                </div>
                <span style="font-size: 0.75rem; font-weight: 500; color: #059669; background-color: #d1fae5; padding: 0.25rem 0.5rem; border-radius: 9999px;">
                    +{{ rand(3, 10) }}%
                </span>
            </div>
            <h3 style="font-size: 2rem; font-weight: 700; color: #1f2937;">{{ number_format($stats['students']) }}</h3>
            <p style="color: #6b7280; font-size: 0.875rem; margin-top: 0.25rem;">Total Students</p>
        </div>

        <!-- Total Enrollments -->
        <div class="card" style="padding: 1.5rem;">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem;">
                <div style="width: 3rem; height: 3rem; background-color: #fef3c7; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center;">
                    <i class="fad fa-clipboard-list-check" style="color: #d97706; font-size: 1.25rem;"></i>
                </div>
                <span style="font-size: 0.75rem; font-weight: 500; color: #059669; background-color: #d1fae5; padding: 0.25rem 0.5rem; border-radius: 9999px;">
                    +{{ rand(8, 20) }}%
                </span>
            </div>
            <h3 style="font-size: 2rem; font-weight: 700; color: #1f2937;">{{ number_format($stats['enrollments']) }}</h3>
            <p style="color: #6b7280; font-size: 0.875rem; margin-top: 0.25rem;">Total Enrollments</p>
        </div>

        <!-- Revenue -->
        <div class="card" style="padding: 1.5rem;">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem;">
                <div style="width: 3rem; height: 3rem; background-color: #ede9fe; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center;">
                    <i class="fad fa-money-bill-wave" style="color: #7c3aed; font-size: 1.25rem;"></i>
                </div>
                <span style="font-size: 0.75rem; font-weight: 500; color: #059669; background-color: #d1fae5; padding: 0.25rem 0.5rem; border-radius: 9999px;">
                    +{{ rand(10, 25) }}%
                </span>
            </div>
            <h3 style="font-size: 2rem; font-weight: 700; color: #1f2937;">Rp {{ number_format($stats['revenue'] / 1000000, 1) }}M</h3>
            <p style="color: #6b7280; font-size: 0.875rem; margin-top: 0.25rem;">Total Revenue</p>
        </div>
    </div>

    <!-- Main Content - 2 column layout -->
    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 1.5rem;">
        <!-- Left Column -->
        <div style="display: flex; flex-direction: column; gap: 1.5rem;">
            <!-- Recent Courses -->
            <div class="card">
                <div style="padding: 1rem 1.5rem; border-bottom: 1px solid #e5e7eb; display: flex; align-items: center; justify-content: space-between;">
                    <h2 style="font-weight: 700; color: #1f2937;">Recent Courses</h2>
                    <a href="{{ route('admin.courses.index') }}" style="font-size: 0.875rem; color: #4f46e5;">View All →</a>
                </div>
                <div style="overflow-x: auto;">
                    <table style="width: 100%;">
                        <thead style="background-color: #f9fafb;">
                            <tr>
                                <th style="padding: 0.75rem 1rem; text-align: left; font-size: 0.75rem; color: #6b7280; text-transform: uppercase;">Course</th>
                                <th style="padding: 0.75rem 1rem; text-align: left; font-size: 0.75rem; color: #6b7280; text-transform: uppercase;">Category</th>
                                <th style="padding: 0.75rem 1rem; text-align: left; font-size: 0.75rem; color: #6b7280; text-transform: uppercase;">Status</th>
                                <th style="padding: 0.75rem 1rem; text-align: left; font-size: 0.75rem; color: #6b7280; text-transform: uppercase;">Enrollments</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentCourses as $course)
                            <tr style="border-top: 1px solid #e5e7eb;">
                                <td style="padding: 0.75rem 1rem;">
                                    <div style="display: flex; align-items: center; gap: 0.75rem;">
                                        @if($course->thumbnail)
                                            <img src="{{ Storage::url($course->thumbnail) }}" style="width: 2.5rem; height: 2.5rem; border-radius: 0.25rem; object-fit: cover;">
                                        @else
                                            <div style="width: 2.5rem; height: 2.5rem; background-color: #e0e7ff; border-radius: 0.25rem; display: flex; align-items: center; justify-content: center;">
                                                <i class="fad fa-book" style="color: #4f46e5;"></i>
                                            </div>
                                        @endif
                                        <span style="font-weight: 500; color: #1f2937;">{{ Str::limit($course->title, 25) }}</span>
                                    </div>
                                </td>
                                <td style="padding: 0.75rem 1rem; color: #6b7280;">{{ $course->category->name ?? '-' }}</td>
                                <td style="padding: 0.75rem 1rem;">
                                    <span style="padding: 0.25rem 0.5rem; font-size: 0.75rem; border-radius: 9999px; {{ $course->status === 'published' ? 'background-color: #d1fae5; color: #059669;' : 'background-color: #fef3c7; color: #d97706;' }}">
                                        {{ ucfirst($course->status) }}
                                    </span>
                                </td>
                                <td style="padding: 0.75rem 1rem; color: #6b7280;">{{ $course->enrollments_count ?? 0 }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="4" style="padding: 2rem; text-align: center; color: #6b7280;">No courses yet</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Recent Enrollments -->
            <div class="card">
                <div style="padding: 1rem 1.5rem; border-bottom: 1px solid #e5e7eb;">
                    <h2 style="font-weight: 700; color: #1f2937;">Recent Enrollments</h2>
                </div>
                <div style="padding: 1rem 1.5rem;">
                    @forelse($recentEnrollments as $enrollment)
                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 0.75rem 0; {{ !$loop->last ? 'border-bottom: 1px solid #e5e7eb;' : '' }}">
                        <div style="display: flex; align-items: center; gap: 0.75rem;">
                            <div style="width: 2.5rem; height: 2.5rem; background-color: #e5e7eb; border-radius: 9999px; display: flex; align-items: center; justify-content: center; font-weight: 700; color: #6b7280;">
                                {{ substr($enrollment->user->name ?? 'U', 0, 1) }}
                            </div>
                            <div>
                                <p style="font-weight: 500; color: #1f2937;">{{ $enrollment->user->name ?? 'Unknown' }}</p>
                                <p style="font-size: 0.75rem; color: #6b7280;">enrolled in {{ Str::limit($enrollment->course->title ?? '-', 20) }}</p>
                            </div>
                        </div>
                        <span style="font-size: 0.75rem; color: #9ca3af;">{{ $enrollment->created_at->diffForHumans() }}</span>
                    </div>
                    @empty
                    <p style="text-align: center; color: #6b7280; padding: 1rem;">No enrollments yet</p>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Right Column -->
        <div style="display: flex; flex-direction: column; gap: 1.5rem;">
            <!-- Quick Actions -->
            <div class="card" style="padding: 1.5rem;">
                <h2 style="font-weight: 700; color: #1f2937; margin-bottom: 1rem;">Quick Actions</h2>
                <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                    <a href="{{ route('admin.courses.create') }}" style="display: flex; align-items: center; gap: 0.75rem; padding: 0.75rem; border-radius: 0.5rem; border: 1px solid #e5e7eb; text-decoration: none;">
                        <div style="width: 2.5rem; height: 2.5rem; background-color: #e0e7ff; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center;">
                            <i class="fad fa-plus" style="color: #4f46e5;"></i>
                        </div>
                        <span style="font-weight: 500; color: #374151;">Add New Course</span>
                    </a>
                    <a href="{{ route('admin.categories.index') }}" style="display: flex; align-items: center; gap: 0.75rem; padding: 0.75rem; border-radius: 0.5rem; border: 1px solid #e5e7eb; text-decoration: none;">
                        <div style="width: 2.5rem; height: 2.5rem; background-color: #d1fae5; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center;">
                            <i class="fad fa-folder-plus" style="color: #059669;"></i>
                        </div>
                        <span style="font-weight: 500; color: #374151;">Manage Categories</span>
                    </a>
                    <a href="{{ route('admin.users.create') }}" style="display: flex; align-items: center; gap: 0.75rem; padding: 0.75rem; border-radius: 0.5rem; border: 1px solid #e5e7eb; text-decoration: none;">
                        <div style="width: 2.5rem; height: 2.5rem; background-color: #fef3c7; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center;">
                            <i class="fad fa-user-plus" style="color: #d97706;"></i>
                        </div>
                        <span style="font-weight: 500; color: #374151;">Add User</span>
                    </a>
                </div>
            </div>

            <!-- Course Status -->
            <div class="card" style="padding: 1.5rem;">
                <h2 style="font-weight: 700; color: #1f2937; margin-bottom: 1rem;">Course Status</h2>
                <div style="margin-bottom: 1rem;">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.5rem;">
                        <span style="font-size: 0.875rem; color: #6b7280;">Published</span>
                        <span style="font-size: 0.875rem; font-weight: 700; color: #059669;">{{ $stats['published_courses'] }}</span>
                    </div>
                    <div style="width: 100%; background-color: #e5e7eb; border-radius: 9999px; height: 0.5rem;">
                        <div style="background-color: #10b981; height: 0.5rem; border-radius: 9999px; width: {{ $stats['courses'] > 0 ? ($stats['published_courses'] / $stats['courses']) * 100 : 0 }}%;"></div>
                    </div>
                </div>
                <div>
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.5rem;">
                        <span style="font-size: 0.875rem; color: #6b7280;">Draft</span>
                        <span style="font-size: 0.875rem; font-weight: 700; color: #d97706;">{{ $stats['draft_courses'] }}</span>
                    </div>
                    <div style="width: 100%; background-color: #e5e7eb; border-radius: 9999px; height: 0.5rem;">
                        <div style="background-color: #f59e0b; height: 0.5rem; border-radius: 9999px; width: {{ $stats['courses'] > 0 ? ($stats['draft_courses'] / $stats['courses']) * 100 : 0 }}%;"></div>
                    </div>
                </div>
            </div>

            <!-- Top Categories -->
            <div class="card" style="padding: 1.5rem;">
                <h2 style="font-weight: 700; color: #1f2937; margin-bottom: 1rem;">Top Categories</h2>
                @forelse($topCategories as $category)
                <div style="display: flex; align-items: center; justify-content: space-between; padding: 0.5rem 0; {{ !$loop->last ? 'border-bottom: 1px solid #e5e7eb;' : '' }}">
                    <span style="font-size: 0.875rem; color: #6b7280;">{{ $category->name }}</span>
                    <span style="font-size: 0.75rem; color: #6b7280; background-color: #f3f4f6; padding: 0.25rem 0.5rem; border-radius: 0.25rem;">{{ $category->courses_count }} courses</span>
                </div>
                @empty
                <p style="text-align: center; color: #6b7280; font-size: 0.875rem;">No categories yet</p>
                @endforelse
            </div>
        </div>
    </div>
</x-cleopatra-layout>
