@section('title', 'User Management')

<div class="py-6">
    <!-- Header & Controls -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-8">
        <div>
            <h1 class="text-base font-bold text-gray-900">Manajemen User</h1>
            <p class="text-gray-500 text-sm mt-1">Kelola platform users dan peran mereka</p>
        </div>
        <div class="flex flex-col sm:flex-row max-lg:flex-wrap gap-4">
            <!-- Search -->
            <div class="relative">
                <span class="absolute inset-y-0 left-0 flex items-center pl-3">
                    <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </span>
                <input wire:model.live.debounce.300ms="search" type="search" name="cari-pengguna" autocomplete="off" autocapitalize="none" spellcheck="false" data-lpignore="true" data-1p-ignore data-bwignore placeholder="Cari user..."
                    class="w-full sm:w-64 pl-10 pr-4 py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 outline-none transition-all">
            </div>

            <!-- Role Filter -->
            <select wire:model.live="roleFilter" aria-label="Filter peran"
                class="px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 outline-none cursor-pointer">
                <option value="">Semua Peran</option>
                <option value="student">Peserta</option>
                <option value="instructor">Instruktur</option>
                <option value="admin">Admin</option>
                <option value="superadmin">Superadmin</option>
            </select>

            <!-- Status Filter (kolom nonaktif ada setelah migrasi L-13b) -->
            @if($skemaSiap)
                <select wire:model.live="statusFilter" aria-label="Filter status"
                    class="px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 outline-none cursor-pointer">
                    <option value="">Semua Status</option>
                    <option value="aktif">Aktif</option>
                    <option value="nonaktif">Nonaktif</option>
                </select>
            @endif

            <!-- Add Button -->
            @can('akun.buat', 'student')
                <button wire:click="create"
                    class="inline-flex items-center justify-center px-5 py-2 bg-secondary text-white font-semibold rounded-lg hover:bg-indigo-700 transition-all shadow-lg shadow-indigo-500/20 max-lg:min-h-11">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                    </svg>
                    Tambah User
                </button>
            @endcan
        </div>
    </div>

    {{-- Notifikasi (berhasil/galat/aturan) lewat toast `fixed` di layout admin (<x-admin.toast />), bukan banner di atas halaman. --}}

    <!-- Table Card -->
    {{-- L-16d (3): di bawah lg tabel yang SAMA (satu loop, satu DOM) tampil sebagai kartu lewat utilitas max-lg: saja. Kartu = baris tabel, jadi
         kolom dan tombol yang tidak dirender untuk suatu peran (kelima @can per baris) tidak ada di kartu; kueri dan aksi Livewire tidak berubah. --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden max-lg:bg-transparent max-lg:border-0 max-lg:shadow-none max-lg:rounded-none max-lg:overflow-visible">
        <div class="overflow-x-auto max-lg:overflow-visible">
            <table class="w-full max-lg:block">
                <thead class="max-lg:hidden">
                    <tr class="bg-gray-50 border-b border-gray-100">
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider w-20">ID
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Nama
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Email
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Peran
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Bergabung
                        </th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-gray-500 uppercase tracking-wider w-40">
                            Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50 max-lg:block max-lg:divide-y-0 max-lg:space-y-3">
                    @forelse($users as $user)
                        @php
                            $peranAkun = \App\Support\Kewenangan::namaPeran($user);
                            $nonaktif = \App\Support\AkunNonaktif::nonaktif($user);
                            $diriSendiri = $user->id === auth()->id();
                        @endphp
                        <tr class="hover:bg-gray-50 transition-colors {{ $nonaktif ? 'opacity-60 max-lg:opacity-100 max-lg:bg-gray-50' : 'max-lg:bg-white' }} max-lg:grid max-lg:grid-cols-[1fr_auto] max-lg:gap-x-3 max-lg:gap-y-2 max-lg:p-4 max-lg:rounded-xl max-lg:border max-lg:border-gray-100 max-lg:shadow-sm" data-akun-baris="{{ $user->id }}">
                            <td data-label="ID" class="px-6 py-4 max-lg:p-0 max-lg:col-start-2 max-lg:row-start-1 max-lg:self-center max-lg:text-right max-lg:before:content-[attr(data-label)] max-lg:before:block max-lg:before:text-[11px] max-lg:before:font-semibold max-lg:before:uppercase max-lg:before:tracking-wide max-lg:before:text-gray-500">
                                <span class="text-sm font-medium text-gray-900">{{ $user->id }}</span>
                            </td>
                            <td class="px-6 py-4 max-lg:p-0 max-lg:col-start-1 max-lg:row-start-1 max-lg:self-center max-lg:min-w-0">
                                <div class="flex items-center gap-3">
                                    <div
                                        class="w-10 h-10 bg-gradient-to-br from-indigo-500 to-purple-600 rounded-full flex items-center justify-center shadow-lg shadow-indigo-500/20 flex-shrink-0 text-white font-bold text-sm">
                                        {{ mb_substr($user->name, 0, 1) }}
                                    </div>
                                    <span class="text-sm font-semibold text-gray-900">{{ $user->name }}</span>
                                </div>
                            </td>
                            <td class="px-6 py-4 max-lg:p-0 max-lg:col-span-2 max-lg:row-start-2 max-lg:min-w-0">
                                <span class="text-sm text-gray-600 max-lg:break-all">{{ $user->email }}</span>
                            </td>
                            <td class="px-6 py-4 max-lg:p-0 max-lg:col-start-1 max-lg:row-start-3 max-lg:self-center max-lg:min-w-0">
                                @if($peranAkun === 'superadmin')
                                    <span
                                        class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-indigo-100 text-indigo-700" data-peran="superadmin">
                                        <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z">
                                            </path>
                                        </svg>
                                        Superadmin
                                    </span>
                                @elseif($peranAkun === 'admin')
                                    <span
                                        class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-purple-100 text-purple-700" data-peran="admin">
                                        <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z">
                                            </path>
                                        </svg>
                                        Admin
                                    </span>
                                @elseif($peranAkun === 'instructor')
                                    <span
                                        class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-blue-100 text-blue-700" data-peran="instructor">
                                        <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z">
                                            </path>
                                        </svg>
                                        Instruktur
                                    </span>
                                @else
                                    <span
                                        class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-100 text-emerald-700" data-peran="student">
                                        <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 14l9-5-9-5-9 5 9 5z"></path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z">
                                            </path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14zm-4 6v-7.5l4-2.222">
                                            </path>
                                        </svg>
                                        Peserta
                                    </span>
                                @endif
                                @if($nonaktif)
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-gray-100 text-gray-500 max-lg:text-gray-600 ml-1" data-status-akun="nonaktif">Nonaktif</span>
                                @endif
                            </td>
                            <td data-label="Bergabung" class="px-6 py-4 max-lg:p-0 max-lg:col-start-2 max-lg:row-start-3 max-lg:self-center max-lg:text-right max-lg:before:content-[attr(data-label)] max-lg:before:block max-lg:before:text-[11px] max-lg:before:font-semibold max-lg:before:uppercase max-lg:before:tracking-wide max-lg:before:text-gray-500">
                                <span class="text-sm text-gray-600">{{ $user->created_at->format('d M Y') }}</span>
                            </td>
                            <td class="px-6 py-4 text-center max-lg:p-0 max-lg:pt-3 max-lg:text-left max-lg:border-t max-lg:border-gray-100 max-lg:col-span-2 max-lg:row-start-4">
                                @if($diriSendiri)
                                    {{-- Akun sendiri tidak dikelola di sini (usulan N13): nama, email, dan kata sandi lewat halaman Profil. --}}
                                    <span class="text-xs text-gray-400" data-akun-anda>Anda</span>
                                @else
                                <div class="inline-flex items-center gap-2 max-lg:flex max-lg:flex-wrap">
                                    @can('akun.lihat', $user)
                                        <button wire:click="edit({{ $user->id }})"
                                            class="p-2 text-gray-400 hover:text-indigo-600 hover:bg-indigo-50 rounded-lg transition-colors max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:gap-1.5 max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:bg-gray-50 max-lg:text-gray-600"
                                            title="Ubah" aria-label="Ubah akun {{ $user->name }}">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z">
                                                </path>
                                            </svg>
                                            <span class="hidden max-lg:inline text-sm font-medium">Ubah</span>
                                        </button>
                                    @endcan
                                    @if($skemaSiap && ! $nonaktif)
                                        @can('akun.nonaktifkan', $user)
                                            <button wire:click="nonaktifkan({{ $user->id }})"
                                                wire:confirm="Nonaktifkan akun {{ $user->name }}? Akun tidak bisa masuk lagi dan sesinya diputus. Data, transaksi, sertifikat{{ $user->courses_count > 0 ? ', dan '.$user->courses_count.' kursus miliknya (tetap tayang; pindahkan instrukturnya di menu Kursus)' : '' }} tetap utuh dan akun bisa diaktifkan kembali."
                                                class="p-2 text-gray-400 hover:text-amber-600 hover:bg-amber-50 rounded-lg transition-colors max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:gap-1.5 max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:bg-gray-50 max-lg:text-gray-600"
                                                title="Nonaktifkan" aria-label="Nonaktifkan akun {{ $user->name }}">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636">
                                                    </path>
                                                </svg>
                                                <span class="hidden max-lg:inline text-sm font-medium">Nonaktifkan</span>
                                            </button>
                                        @endcan
                                    @endif
                                    @if($skemaSiap && $nonaktif)
                                        @can('akun.aktifkan', $user)
                                            <button wire:click="aktifkan({{ $user->id }})"
                                                wire:confirm="Aktifkan kembali akun {{ $user->name }}? Akun bisa masuk lagi."
                                                class="p-2 text-gray-400 hover:text-emerald-600 hover:bg-emerald-50 rounded-lg transition-colors max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:gap-1.5 max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:bg-gray-50 max-lg:text-gray-600"
                                                title="Aktifkan kembali" aria-label="Aktifkan kembali akun {{ $user->name }}">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M5 13l4 4L19 7"></path>
                                                </svg>
                                                <span class="hidden max-lg:inline text-sm font-medium">Aktifkan kembali</span>
                                            </button>
                                        @endcan
                                    @endif
                                    @include('livewire.admin.partials.hapus-akun-tombol')
                                    @if(! $nonaktif)
                                        @can('akun.jadikan-superadmin', $user)
                                            <button wire:click="jadikanSuperadmin({{ $user->id }})"
                                                wire:confirm="Jadikan {{ $user->name }} superadmin? Superadmin mengelola akun admin dan superadmin lain. Akun tetap berperan admin."
                                                class="p-2 text-gray-400 hover:text-indigo-600 hover:bg-indigo-50 rounded-lg transition-colors max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:gap-1.5 max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:bg-gray-50 max-lg:text-gray-600"
                                                title="Jadikan superadmin" aria-label="Jadikan superadmin: {{ $user->name }}">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M5 15l7-7 7 7"></path>
                                                </svg>
                                                <span class="hidden max-lg:inline text-sm font-medium">Jadikan superadmin</span>
                                            </button>
                                        @endcan
                                    @endif
                                    @can('akun.cabut-superadmin', $user)
                                        <button wire:click="cabutSuperadmin({{ $user->id }})"
                                            wire:confirm="Cabut peran superadmin dari {{ $user->name }}? Akun tetap berperan admin."
                                            class="p-2 text-gray-400 hover:text-amber-600 hover:bg-amber-50 rounded-lg transition-colors max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:gap-1.5 max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:bg-gray-50 max-lg:text-gray-600"
                                            title="Cabut superadmin" aria-label="Cabut superadmin dari {{ $user->name }}">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M19 9l-7 7-7-7"></path>
                                            </svg>
                                            <span class="hidden max-lg:inline text-sm font-medium">Cabut superadmin</span>
                                        </button>
                                    @endcan
                                </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr class="max-lg:block">
                            <td colspan="6" class="px-6 py-12 text-center text-gray-500 max-lg:block max-lg:bg-white max-lg:rounded-xl max-lg:border max-lg:border-gray-100">
                                <div class="flex flex-col items-center justify-center">
                                    <svg class="w-12 h-12 text-gray-300 mb-3" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z">
                                        </path>
                                    </svg>
                                    <p class="text-base font-medium">Tidak ada pengguna</p>
                                    <p class="text-sm mt-1">Ubah kata pencarian atau filter</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="bg-gray-50 px-6 py-4 border-t border-gray-100">
            {{ $users->links() }}
        </div>
    </div>

    <!-- Create/Edit Modal -->
    {{-- L-18a: pengelola kata sandi browser tidak boleh mengisi formulir ini dengan data admin yang sedang login. `wire:key` per akun membuat
         isian selalu dibangun ulang, jadi tidak ada nilai lama di DOM. Jaring pengaman server: UserManager::rules() dan PengelolaAkun. --}}
    @if($isOpen)
        <div wire:key="modal-akun-{{ $userId ?? 'baru' }}" class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
            {{-- L-16d (6): di bawah lg panel selebar dan setinggi layar (kelas modal-hp); pembungkus dipaksa flex-tengah tanpa padding (sm:block dan
                     trik span 100vh hanya untuk desktop). --}}
            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0 max-lg:!flex max-lg:items-center max-lg:!min-h-full max-lg:p-0">
                <!-- Backdrop -->
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true"
                    wire:click="closeModal"></div>

                <span class="hidden sm:inline-block sm:align-middle sm:h-screen max-lg:!hidden" aria-hidden="true">&#8203;</span>

                <!-- Modal Panel -->
                <div
                    class="inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg w-full modal-hp max-lg:rounded-none">
                    <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                        <div class="mb-4">
                            <h3 class="text-lg leading-6 font-medium text-gray-900" id="modal-title">
                                {{ $userId ? 'Ubah Akun' : 'Tambah User' }}
                            </h3>
                        </div>

                        <div class="space-y-4">
                            <!-- Name -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Nama</label>
                                <input type="text" name="nama-akun-target" autocomplete="off" wire:model="name"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                                @error('name') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- Email -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                                <input type="email" name="email-akun-target" autocomplete="off" autocapitalize="none" spellcheck="false" data-lpignore="true" data-1p-ignore data-bwignore wire:model="email"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                                @error('email') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- Role -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Peran</label>
                                <select wire:model="role"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                                    {{-- Pilihan dihitung server dari kewenangan pelaku (Gate akun.buat); admin tidak melihat Admin. --}}
                                    @foreach($peranBolehDipilih as $opsiPeran)
                                        <option value="{{ $opsiPeran }}">{{ ['student' => 'Peserta', 'instructor' => 'Instruktur', 'admin' => 'Admin'][$opsiPeran] }}</option>
                                    @endforeach
                                </select>
                                @error('role') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- Password -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    Kata Sandi
                                    @if($userId) <span class="text-gray-400 text-xs font-normal">(Biarkan kosong untuk tetap sama)</span> @endif
                                </label>
                                <input type="password" name="password-baru-akun" autocomplete="new-password" data-lpignore="true" data-1p-ignore data-bwignore wire:model="password"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                                @error('password') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- Confirm Password -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Konfirmasi Kata Sandi</label>
                                <input type="password" name="konfirmasi-password-baru-akun" autocomplete="new-password" data-lpignore="true" data-1p-ignore data-bwignore wire:model="password_confirmation"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                            </div>
                        </div>
                    </div>
                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse gap-2 modal-hp-foot">
                        <button wire:click="store" type="button"
                            class="w-full inline-flex justify-center rounded-lg border border-transparent shadow-sm px-4 py-2 bg-secondary text-base font-medium text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 sm:ml-3 sm:w-auto sm:text-sm">
                            Simpan Perubahan
                        </button>
                        <button wire:click="closeModal" type="button"
                            class="mt-3 w-full inline-flex justify-center rounded-lg border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">
                            Batal
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if($hapusId)
        @include('livewire.admin.partials.hapus-akun-modal')
    @endif
</div>