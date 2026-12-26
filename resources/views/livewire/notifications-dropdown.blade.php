<div class="relative" x-data="{ open: false }" @click.outside="open = false" @close.stop="open = false">
    <div @click="open = ! open">
        <button aria-label="Notifikasi{{ $unreadCount > 0 ? ', '.$unreadCount.' belum dibaca' : '' }}" class="relative p-2 max-lg:p-2.5 max-lg:-m-0.5 text-cyan-500 hover:text-cyan-600 focus:outline-none transition duration-150 ease-in-out">
            <!-- Bell Icon -->
            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
            </svg>
            
            @if($unreadCount > 0)
                <span class="absolute top-0 right-0 inline-flex items-center justify-center px-2 py-1 text-xs font-bold leading-none text-red-100 transform translate-x-1/4 -translate-y-1/4 bg-red-600 rounded-full">
                    {{ $unreadCount }}
                </span>
            @endif
        </button>
    </div>

    <div x-show="open"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="transform opacity-0 scale-95"
            x-transition:enter-end="transform opacity-100 scale-100"
            x-transition:leave="transition ease-in duration-75"
            x-transition:leave-start="transform opacity-100 scale-100"
            x-transition:leave-end="transform opacity-0 scale-95"
            class="absolute right-0 z-50 mt-2 w-80 rounded-md shadow-lg origin-top-right bg-white dark:bg-gray-800 ring-1 ring-black ring-opacity-5 focus:outline-none"
            style="display: none;">
        <div class="py-1 divide-y divide-gray-100 dark:divide-gray-700">
            <div class="px-4 py-2 border-b border-gray-100 dark:border-gray-700 flex justify-between items-center">
                <span class="text-sm font-semibold text-gray-700 dark:text-gray-200">Notifikasi</span>
                @if($unreadCount > 0)
                    <button wire:click="markAllAsRead" class="text-xs text-blue-600 hover:text-blue-800 dark:text-blue-400">
                        Tandai semua dibaca
                    </button>
                @endif
            </div>

            @forelse($notifications as $notification)
                <button wire:click="markAsRead('{{ $notification->id }}')" class="block w-full text-left px-4 py-3 hover:bg-gray-50 dark:hover:bg-gray-700 transition duration-150 ease-in-out">
                    <p class="text-sm font-medium text-gray-900 dark:text-gray-100">
                        {{ $notification->data['title'] ?? 'Notifikasi' }}
                    </p>
                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                        {{ $notification->data['message'] ?? '' }}
                    </p>
                    <p class="text-xs text-gray-400 mt-2">
                        {{ $notification->created_at->diffForHumans() }}
                    </p>
                </button>
            @empty
                <div class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400 text-center">
                    Tidak ada notifikasi baru
                </div>
            @endforelse
            
            <div class="block px-4 py-2 text-xs text-center text-gray-500 bg-gray-50 dark:bg-gray-700">
                Menampilkan 5 notifikasi terbaru
            </div>
        </div>
    </div>
</div>
