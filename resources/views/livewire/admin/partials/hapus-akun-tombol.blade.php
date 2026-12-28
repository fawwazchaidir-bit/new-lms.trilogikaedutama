{{-- L-18b: tampil untuk setiap akun yang BOLEH dihapus pelaku (Gate); akun berriwayat mendapat penjelasan saat ditekan, jadi daftar tidak
     memuat kueri tambahan per baris. --}}
@can('akun.hapus', $user)
    <button wire:click="konfirmasiHapus({{ $user->id }})"
        class="p-2 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:gap-1.5 max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:bg-gray-50 max-lg:text-gray-600"
        title="Hapus permanen (hanya akun tanpa riwayat)" aria-label="Hapus permanen akun {{ $user->name }}">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
            </path>
        </svg>
        <span class="hidden max-lg:inline text-sm font-medium">Hapus</span>
    </button>
@endcan
