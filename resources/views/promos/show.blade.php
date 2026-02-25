<x-symposium-layout>
    <section class="pt-32 pb-16 bg-gradient-to-br from-white to-blue-50 dark:from-darkmode dark:to-secondary min-h-screen">
        <div class="container mx-auto px-7 max-w-[60rem]">
            
            <!-- Breadcrumb / Back Link -->
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('courses.index') }}" class="inline-flex items-center text-primary mb-8 hover:underline font-medium">
                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                </svg>
                Kembali
            </a>

            <div class="bg-white dark:bg-secondary rounded-3xl shadow-xl border border-gray-100 dark:border-gray-800 overflow-hidden">
                <!-- Promo Image Banner -->
                @if($promo->image)
                    <div class="w-full h-64 md:h-80 lg:h-96 relative">
                        <img src="{{ str_starts_with($promo->image, 'http') ? $promo->image : Storage::url($promo->image) }}" alt="{{ $promo->name }}" class="w-full h-full object-cover">
                        <div class="absolute inset-0 bg-gradient-to-t from-black/60 to-transparent"></div>
                        <div class="absolute bottom-6 left-8 right-8 flex justify-between items-end">
                            <span class="inline-block px-4 py-2 bg-rose-600 text-white font-bold rounded-xl shadow-lg">
                                {{ $promo->discount_label }}
                            </span>
                        </div>
                    </div>
                @else
                    <div class="w-full h-48 bg-gradient-to-r from-rose-500 to-indigo-600 flex items-center justify-center p-8">
                        <h1 class="text-3xl md:text-5xl font-bold text-white text-center">{{ $promo->discount_label }}</h1>
                    </div>
                @endif

                <div class="p-8 md:p-12">
                    <div class="flex flex-col md:flex-row md:items-start justify-between gap-6 mb-8">
                        <div>
                            <h1 class="text-3xl md:text-4xl font-bold text-midnight-navy dark:text-white mb-4">{{ $promo->name }}</h1>
                            <div class="flex flex-wrap items-center gap-4 text-sm text-slate-blue dark:text-gray-300">
                                <div class="flex items-center gap-2">
                                    <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                    </svg>
                                    @if($promo->start_date && $promo->end_date)
                                        Berlaku: {{ $promo->start_date->format('d M') }} - {{ $promo->end_date->format('d M Y') }}
                                    @elseif($promo->end_date)
                                        Berlaku s.d. {{ $promo->end_date->format('d M Y') }}
                                    @else
                                        Berlaku Selamanya
                                    @endif
                                </div>
                                @if($promo->min_purchase_amount > 0)
                                <div class="flex items-center gap-2">
                                    <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2zM10 8.5a.5.5 0 11-1 0 .5.5 0 011 0zm5 5a.5.5 0 11-1 0 .5.5 0 011 0z"></path>
                                    </svg>
                                    Min. Trx: Rp {{ number_format($promo->min_purchase_amount, 0, ',', '.') }}
                                </div>
                                @endif
                            </div>
                        </div>

                        <!-- Code Copy Block -->
                        <div class="shrink-0">
                            <div class="bg-gray-50 dark:bg-darkmode border border-gray-200 dark:border-gray-700 p-4 rounded-2xl flex items-center justify-between gap-6 shadow-sm">
                                <div>
                                    <p class="text-xs uppercase tracking-wider text-slate-blue dark:text-gray-400 font-semibold mb-1">Kode Promo</p>
                                    <span class="font-mono text-2xl font-bold text-midnight-navy dark:text-white">{{ $promo->code }}</span>
                                </div>
                                <button onclick="navigator.clipboard.writeText('{{ $promo->code }}'); alert('Kode promo {{ $promo->code }} berhasil disalin!');" class="p-3 bg-white dark:bg-secondary border border-gray-200 dark:border-gray-600 text-primary hover:bg-blue-50 dark:hover:bg-primary/20 rounded-xl transition-all shadow-sm" title="Salin Kode Promo">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <hr class="border-gray-100 dark:border-gray-800 mb-8">

                    <!-- Promo Description -->
                    <div class="mb-10">
                        <h2 class="text-xl font-bold text-midnight-navy dark:text-white mb-4">Deskripsi Promo</h2>
                        <div class="prose dark:prose-invert max-w-none text-slate-blue dark:text-gray-300">
                            {!! nl2br(e($promo->description ?? 'Nikmati potongan harga menggunakan kode promo ini untuk kursus-kursus pilihan!')) !!}
                        </div>
                    </div>

                    <!-- Applicable Courses -->
                    @if($promo->courses->isNotEmpty())
                    <div class="mb-10">
                        <h2 class="text-xl font-bold text-midnight-navy dark:text-white mb-4">Berlaku Untuk Kursus</h2>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            @foreach($promo->courses as $course)
                                <a href="{{ route('courses.show', $course->slug) }}" class="flex items-center gap-4 p-4 rounded-xl border border-gray-100 dark:border-gray-800 hover:border-primary dark:hover:border-primary hover:shadow-md transition-all group bg-gray-50 dark:bg-darkmode/50">
                                    @if($course->thumbnail)
                                        <img src="{{ str_starts_with($course->thumbnail, 'http') ? $course->thumbnail : Storage::url($course->thumbnail) }}" alt="{{ $course->title }}" class="w-16 h-16 rounded-lg object-cover shrink-0">
                                    @else
                                        <div class="w-16 h-16 bg-primary/10 rounded-lg flex items-center justify-center shrink-0">
                                            <svg class="w-8 h-8 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path></svg>
                                        </div>
                                    @endif
                                    <div>
                                        <h3 class="font-bold text-midnight-navy dark:text-white group-hover:text-primary transition-colors line-clamp-2 text-sm">{{ $course->title }}</h3>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                    @else
                    <div class="mb-10">
                        <h2 class="text-xl font-bold text-midnight-navy dark:text-white mb-4">Berlaku Untuk Kursus</h2>
                        <div class="p-4 rounded-xl border border-emerald-100 bg-emerald-50 dark:bg-emerald-900/10 dark:border-emerald-900/30 text-emerald-700 dark:text-emerald-400 font-medium">
                            ✅ Promo ini berlaku untuk <strong>semua kursus</strong>.
                        </div>
                    </div>
                    @endif

                    <!-- Terms and Conditions -->
                    @if($promo->terms_conditions)
                    <div>
                        <h2 class="text-xl font-bold text-midnight-navy dark:text-white mb-4">Syarat & Ketentuan</h2>
                        <div class="prose dark:prose-invert max-w-none text-sm text-slate-blue dark:text-gray-400 bg-gray-50 dark:bg-darkmode/50 p-6 rounded-2xl border border-gray-100 dark:border-gray-800">
                            {!! nl2br(e($promo->terms_conditions)) !!}
                        </div>
                    </div>
                    @endif

                </div>
            </div>
            
        </div>
    </section>
</x-symposium-layout>
