<x-symposium-layout>
    {{-- <div> --}}
        <!-- Header -->
        <!-- <section class="pt-32 pb-12 bg-gradient-to-br from-white to-blue-50 dark:from-darkmode dark:to-secondary">
        <div class="container mx-auto px-7 max-w-[75rem]">
            <h1 class="text-4xl font-bold text-midnight-navy dark:text-white mb-4">Semua Course</h1>
            <p class="text-slate-blue dark:text-white/70">Temukan course yang sesuai dengan minat dan kebutuhan Anda</p>
        </div>
    </section> -->

        <!-- Filters & Catalog -->
        <section class="pt-32 pb-12 bg-gradient-to-br from-white to-red-50">
            <div class="container mx-auto px-7 max-w-[75rem]">
                <img src="{{ asset('img/symposium/images/hero/bg-hero-multisquare.png') }}" alt="Student"
                    class="absolute top-0 right-0 h-auto w-full overflow-hidden pointer-events-none">
                <!-- Filters -->
                <div class="flex flex-wrap gap-4 mb-8">
                    <form action="{{ url('/courses') }}" method="GET" class="flex flex-col md:flex-row gap-4 w-full">
                        <input type="text" name="search" placeholder="Cari course..." value="{{ request('search') }}"
                            class="w-full md:w-64 px-4 py-2 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary dark:bg-secondary dark:border-gray-600 dark:text-white">

                        <select name="category"
                            class="w-full md:w-48 px-4 py-2 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary dark:bg-secondary dark:border-gray-600 dark:text-white">
                            <option value="">Semua Kategori</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" {{ request('category') == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                            @endforeach
                        </select>

                        <button type="submit"
                            class="w-full md:w-auto px-6 py-2 bg-primary text-white text-sm rounded-lg hover:bg-primary/90 transition">
                            Filter
                        </button>
                    </form>
                </div>

                <!-- Course Grid -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                    @forelse($courses as $course)
                        <a href="{{ url('/courses/' . $course->slug) }}"
                            class="course-card bg-white dark:bg-secondary/50 rounded-xl overflow-hidden shadow-lg hover:shadow-xl transition-all hover:-translate-y-2 block">
                            <div class="h-48 overflow-hidden">
                                @if($course->thumbnail)
                                    <img src="{{ str_starts_with($course->thumbnail, 'http') ? $course->thumbnail : Storage::url($course->thumbnail) }}"
                                        alt="{{ $course->title }}" class="w-full h-full object-cover">
                                @else
                                    <div
                                        class="w-full h-full bg-gradient-to-br from-primary to-electric-aqua flex items-center justify-center">
                                        <svg class="w-16 h-16 text-white/50" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                                            </path>
                                        </svg>
                                    </div>
                                @endif
                            </div>
                            <div class="p-6">
                                <span
                                    class="text-sm text-primary font-medium">{{ $course->category->name ?? 'Uncategorized' }}</span>
                                <h3 class="text-lg font-bold text-midnight-navy dark:text-white mt-2 mb-3">
                                    {{ $course->title }}
                                </h3>
                                <p class="text-slate-blue dark:text-white/60 text-sm mb-4 line-clamp-2">
                                    {{ Str::limit($course->description, 80) }}
                                </p>
                                <div class="flex items-center justify-between">
                                    <span class="text-xl font-bold text-primary">
                                        @if($course->price > 0)
                                            Rp {{ number_format($course->price, 0, ',', '.') }}
                                        @else
                                            Gratis
                                        @endif
                                    </span>
                                    <span class="text-primary font-medium text-sm">
                                        Lihat Detail →
                                    </span>
                                </div>
                            </div>
                        </a>
                    @empty
                        <div class="col-span-3 text-center py-12">
                            <p class="text-slate-blue">Tidak ada course ditemukan.</p>
                        </div>
                    @endforelse
                </div>

                <!-- Pagination -->
                <div class="mt-12">
                    {{ $courses->links() }}
                </div>
            </div>
        </section>
</x-symposium-layout>
{{-- </div> --}}