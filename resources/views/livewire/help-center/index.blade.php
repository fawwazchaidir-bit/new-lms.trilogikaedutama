<div class="bg-gradient-to-br from-white to-blue-50 mx-auto pt-32 pb-12">
    <!-- <div class="container mx-auto px-7 max-w-[75rem]"> -->
    <div class="mx-auto px-7 max-w-4xl pb-12">
        <div class="mb-8 relative">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari Bantuan"
                class="w-full pl-4 pr-12 py-3 border-none rounded-lg shadow-sm focus:ring-2 focus:ring-blue-500 focus:outline-none text-gray-700">
            <!-- <div
                class="absolute right-0 top-0 h-full w-12 bg-blue-500 rounded-r-lg flex items-center justify-center pointer-events-none">
                <svg class="w-5 h-5 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
            </div> -->
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <!-- <div class="flex flex-col md:flex-row gap-6"> -->
            <div class="">
                <!-- <div class="w-full md:w-1/4"> -->
                <div class="bg-white rounded-lg shadow-sm overflow-hidden">
                    <ul>
                        @foreach($categories as $category)
                            <li class="border-b last:border-b-0 border-gray-100">
                                <button wire:click="selectCategory({{ $category->id }})"
                                    class="w-full text-left px-4 py-3 flex items-center justify-between transition-colors duration-150 {{ $activeCategoryId == $category->id && !$search ? 'bg-blue-50 text-primary font-medium' : 'text-gray-600 hover:bg-gray-50' }}">
                                    <span class="flex items-center">
                                        @if($category->icon)
                                            <span class="mr-2">{{ $category->icon }}</span>
                                        @endif
                                        {{ $category->name }}
                                    </span>
                                    @if($activeCategoryId == $category->id && !$search)
                                        <!-- <div class="h-full w-1 bg-blue-500 absolute left-0 top-0 rounded-r"></div> -->
                                    @endif
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <!-- Main Content: Articles -->
            <div class="md:col-span-2">
                <!-- <div class="w-full md:w-3/4"> -->
                <div class="bg-white rounded-lg shadow-sm">
                    @if($articles->count() > 0)
                        <div class="divide-y divide-gray-100" x-data="{ active: {{ $targetArticleId ?? 'null' }} }" x-init="
                                                if(active) {
                                                    $nextTick(() => {
                                                        const el = document.getElementById('article-' + active);
                                                        if(el) {
                                                            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                                                            el.classList.add('bg-primary/10');
                                                            setTimeout(() => el.classList.remove('bg-primary/10'), 2000);
                                                        }
                                                    });
                                                }
                                             ">
                            @foreach($articles as $article)
                                <div id="article-{{ $article->id }}" class="px-6 py-4 transition-colors duration-500">
                                    <button @click="active = active === {{ $article->id }} ? null : {{ $article->id }}"
                                        class="w-full flex justify-between items-center text-left focus:outline-none group">
                                        <span class="text-primary font-medium hover:text-primary/80 transition-colors">
                                            {{ $article->title }}
                                        </span>
                                        <span class="ml-6 flex-shrink-0">
                                            <svg class="w-4 h-4 text-gray-400 group-hover:text-primary/80 transition-transform duration-200"
                                                :class="active === {{ $article->id }} ? 'transform rotate-180' : ''" fill="none"
                                                viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M19 9l-7 7-7-7" />
                                            </svg>
                                        </span>
                                    </button>
                                    <div x-show="active === {{ $article->id }}" x-collapse x-cloak
                                        class="mt-4 text-gray-600 text-sm leading-relaxed wysiwyg-content prose prose-sm max-w-none">
                                        {!! \App\Support\RichText::clean($article->content) !!}
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="px-6 py-4 border-t border-gray-100">
                            {{ $articles->links() }}
                        </div>
                    @else
                        <div class="p-8 text-center text-gray-500">
                            No help articles found.
                        </div>
                    @endif
                </div>

                <!-- <div class="mt-4 text-right">
                    <a href="#" class="text-blue-500 text-sm hover:underline flex items-center justify-end">
                        Pusat Bantuan
                        <svg class="w-4 h-4 ml-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M17 8l4 4m0 0l-4 4m4-4H3" />
                        </svg>
                    </a>
                </div> -->
            </div>
        </div>
    </div>
</div>