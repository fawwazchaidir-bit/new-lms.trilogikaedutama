@php
    $isAdmin = Auth::user()->hasAnyRole(['admin', 'instructor']);
@endphp

@extends($isAdmin ? 'layouts.admin' : 'layouts.user')

@section('content')
<div class="py-6">
    <!-- Profile Header -->
    <div class="bg-gradient-to-br from-white to-blue-50 dark:from-darkmode dark:to-secondary rounded-xl p-6 mb-6 shadow-sm">
        <div class="flex items-center gap-4">
            <a href="{{ $isAdmin ? route('admin.dashboard') : route('dashboard') }}" class="text-primary hover:underline">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                </svg>
            </a>
            <h1 class="text-base md:text-base font-bold text-midnight-navy dark:text-white">Edit Profile</h1>
        </div>
    </div>

    <!-- Profile Form -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <!-- Left Column - Profile Info -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Profile Information -->
            <div class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm">
                <h2 class="text-sm font-bold text-midnight-navy dark:text-white mb-4">Informasi Profil</h2>
                
                <form method="post" action="{{ route('profile.update') }}" class="space-y-4">
                    @csrf
                    @method('patch')
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Nama Lengkap</label>
                            <input type="text" name="name" value="{{ old('name', $user->name) }}" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white" required>
                            @error('name') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Email</label>
                            <input type="email" name="email" value="{{ old('email', $user->email) }}" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white" required>
                            @error('email') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">No. Telepon</label>
                            <input type="text" name="phone" value="{{ old('phone', $user->phone) }}" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white" placeholder="08xxxxxxxxxx">
                            @error('phone') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Tanggal Lahir</label>
                            <input type="date" name="birth_date" value="{{ old('birth_date', $user->birth_date) }}" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white">
                            @error('birth_date') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Jenis Kelamin</label>
                        <select name="gender" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white">
                            <option value="">Pilih</option>
                            <option value="male" {{ old('gender', $user->gender) == 'male' ? 'selected' : '' }}>Laki-laki</option>
                            <option value="female" {{ old('gender', $user->gender) == 'female' ? 'selected' : '' }}>Perempuan</option>
                            <option value="other" {{ old('gender', $user->gender) == 'other' ? 'selected' : '' }}>Lainnya</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Bio</label>
                        <textarea name="bio" rows="3" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white" placeholder="Ceritakan tentang dirimu...">{{ old('bio', $user->bio) }}</textarea>
                    </div>
                    
                    <div class="pt-4">
                        <button type="submit" class="bg-gray-100 py-2 px-6 rounded-lg font-medium hover:bg-gray-200 transition">
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>

            <!-- Address Information -->
            <div class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm">
                <h2 class="text-sm font-bold text-midnight-navy dark:text-white mb-4">Alamat</h2>
                
                <form method="post" action="{{ route('profile.update') }}" class="space-y-4">
                    @csrf
                    @method('patch')
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Alamat Lengkap</label>
                        <textarea name="address" rows="2" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white">{{ old('address', $user->address) }}</textarea>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Kota</label>
                            <input type="text" name="city" value="{{ old('city', $user->city) }}" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white">
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Provinsi</label>
                            <input type="text" name="province" value="{{ old('province', $user->province) }}" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white">
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Kode Pos</label>
                            <input type="text" name="postal_code" value="{{ old('postal_code', $user->postal_code) }}" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white">
                        </div>
                    </div>
                    
                    <div class="pt-4">
                        <button type="submit" class="bg-gray-100 text-gray-800 py-2 px-6 rounded-lg font-medium hover:bg-gray-200 transition">
                            Simpan Alamat
                        </button>
                    </div>
                </form>
            </div>

            <!-- Work Information -->
            <div class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm">
                <h2 class="text-sm font-bold text-midnight-navy dark:text-white mb-4">Pekerjaan</h2>
                
                <form method="post" action="{{ route('profile.update') }}" class="space-y-4">
                    @csrf
                    @method('patch')
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Pekerjaan</label>
                            <input type="text" name="occupation" value="{{ old('occupation', $user->occupation) }}" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white" placeholder="Software Engineer">
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Perusahaan</label>
                            <input type="text" name="company" value="{{ old('company', $user->company) }}" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white" placeholder="PT. Example">
                        </div>
                    </div>
                    
                    <div class="pt-4">
                        <button type="submit" class="bg-gray-100 text-gray-800 py-2 px-6 rounded-lg font-medium hover:bg-gray-200 transition">
                            Simpan Pekerjaan
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Right Column - Sidebar -->
        <div class="space-y-6">
            <!-- Profile Picture -->
            <div class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm text-center">
                <div class="w-24 h-24 bg-blue-100 rounded-full flex items-center justify-center text-white text-xl font-bold mx-auto mb-4">
                    {{ substr($user->name, 0, 1) }}
                </div>
                <h3 class="font-bold text-midnight-navy dark:text-white">{{ $user->name }}</h3>
                <p class="text-slate-blue dark:text-white/60 text-sm">{{ $user->email }}</p>
                <p class="text-xs text-slate-blue dark:text-white/40 mt-2">Bergabung sejak {{ $user->created_at->format('d M Y') }}</p>
            </div>

            <!-- Update Password -->
            <div id="password" class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm">
                <h3 class="text-sm font-bold text-midnight-navy dark:text-white mb-4">Ubah Password</h3>
                
                <form method="post" action="{{ route('password.update') }}" class="space-y-4">
                    @csrf
                    @method('put')
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Password Lama</label>
                        <input type="password" name="current_password" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white">
                        @error('current_password', 'updatePassword') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Password Baru</label>
                        <input type="password" name="password" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white">
                        @error('password', 'updatePassword') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Konfirmasi Password</label>
                        <input type="password" name="password_confirmation" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white">
                    </div>
                    
                    <button type="submit" class="w-full bg-gray-100 text-gray-800 py-2 px-4 rounded-lg font-medium hover:bg-gray-200 transition">
                        Ubah Password
                    </button>
                </form>
            </div>

            {{-- L-13a (usulan N4): hapus akun mandiri ditolak server (403) bagi admin, instruktur, dan pemilik kursus, jadi bagian ini
                 tidak dirender bagi mereka (Gate akun.hapus-sendiri yang sama dengan ProfileController::destroy). Tampilan bukan
                 pengganti pemeriksaan server. --}}
            @can('akun.hapus-sendiri')
            <!-- Danger Zone -->
            <div x-data="{ showDeleteModal: {{ $errors->userDeletion->isNotEmpty() ? 'true' : 'false' }} }" class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm border border-red-200 dark:border-red-900">
                <div class="flex items-center gap-2 mb-2">
                    <svg class="w-5 h-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"></path>
                    </svg>
                    <h3 class="font-bold text-red-600 text-sm">Zona Bahaya</h3>
                </div>
                <p class="text-slate-blue dark:text-white/60 text-sm mb-4">Setelah akun dihapus, semua data akan hilang secara permanen dan tidak dapat dikembalikan.</p>
                
                <button 
                    @click="showDeleteModal = true" 
                    type="button" 
                    class="w-full border-2 border-red-300 dark:border-red-800 text-red-600 dark:text-red-400 py-2 px-4 rounded-lg font-medium hover:bg-red-50 dark:hover:bg-red-900/30 transition text-sm"
                >
                    Hapus Akun Saya
                </button>

                <!-- Delete Account Modal -->
                <div 
                    x-show="showDeleteModal" 
                    x-cloak
                    class="fixed inset-0 z-50 flex items-center justify-center p-4"
                    x-transition:enter="transition ease-out duration-200"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    x-transition:leave="transition ease-in duration-150"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                >
                    <!-- Backdrop -->
                    <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" @click="showDeleteModal = false"></div>
                    
                    <!-- Modal Content -->
                    <div 
                        x-show="showDeleteModal"
                        x-transition:enter="transition ease-out duration-200"
                        x-transition:enter-start="opacity-0 scale-95"
                        x-transition:enter-end="opacity-100 scale-100"
                        x-transition:leave="transition ease-in duration-150"
                        x-transition:leave-start="opacity-100 scale-100"
                        x-transition:leave-end="opacity-0 scale-95"
                        class="relative bg-white dark:bg-secondary rounded-2xl shadow-2xl w-full max-w-md z-10 overflow-hidden"
                        x-data="{ 
                            confirmText: '', 
                            password: '', 
                            get isValid() { 
                                return this.confirmText === 'HAPUS AKUN' && this.password.length >= 1; 
                            } 
                        }"
                    >
                        <!-- Modal Header -->
                        <div class="bg-red-50 dark:bg-red-900/30 px-6 py-4 border-b border-red-100 dark:border-red-800">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 bg-red-100 dark:bg-red-800 rounded-full flex items-center justify-center flex-shrink-0">
                                    <svg class="w-5 h-5 text-red-600 dark:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="font-bold text-red-800 dark:text-red-300">Hapus Akun Permanen</h3>
                                    <p class="text-red-600/70 dark:text-red-400/70 text-xs">Tindakan ini tidak dapat dibatalkan</p>
                                </div>
                            </div>
                        </div>

                        <form method="post" action="{{ route('profile.destroy') }}" class="p-6 space-y-5">
                            @csrf
                            @method('delete')

                            <!-- Warning Box -->
                            <div class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3">
                                <p class="text-amber-800 dark:text-amber-300 text-xs leading-relaxed">
                                    <strong>Perhatian:</strong> Menghapus akun akan menghapus semua data Anda termasuk progres kursus, sertifikat, dan riwayat transaksi secara permanen.
                                </p>
                            </div>

                            <!-- Confirmation Text Input -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                                    Ketik <span class="font-bold text-red-600 bg-red-50 dark:bg-red-900/30 px-1.5 py-0.5 rounded text-xs tracking-wider">HAPUS AKUN</span> untuk mengkonfirmasi
                                </label>
                                <input 
                                    type="text" 
                                    x-model="confirmText"
                                    autocomplete="off"
                                    spellcheck="false"
                                    class="w-full px-4 py-2.5 border-2 rounded-lg text-sm font-mono tracking-wider transition-colors duration-200 dark:bg-gray-700 dark:text-white"
                                    :class="confirmText === 'HAPUS AKUN' 
                                        ? 'border-green-400 dark:border-green-600 bg-green-50 dark:bg-green-900/20 focus:ring-green-300' 
                                        : 'border-gray-300 dark:border-gray-600 focus:ring-red-300 focus:border-red-400'"
                                    placeholder="Ketik di sini..."
                                >
                                <p class="mt-1 text-xs" :class="confirmText === 'HAPUS AKUN' ? 'text-green-600 dark:text-green-400' : 'text-gray-400 dark:text-gray-500'">
                                    <span x-show="confirmText === 'HAPUS AKUN'">✓ Konfirmasi teks cocok</span>
                                    <span x-show="confirmText !== 'HAPUS AKUN' && confirmText.length > 0">✗ Teks belum sesuai</span>
                                </p>
                            </div>

                            <!-- Password Input -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                                    Masukkan password Anda
                                </label>
                                <input 
                                    type="password" 
                                    name="password"
                                    x-model="password"
                                    class="w-full px-4 py-2.5 border-2 border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-red-300 focus:border-red-400 dark:bg-gray-700 dark:text-white transition-colors duration-200"
                                    placeholder="Password akun Anda"
                                >
                                @if($errors->userDeletion->has('password'))
                                    <p class="text-red-500 text-xs mt-1">{{ $errors->userDeletion->first('password') }}</p>
                                @endif
                            </div>

                            <!-- Action Buttons -->
                            <div class="flex gap-3 pt-2">
                                <button 
                                    type="button" 
                                    @click="showDeleteModal = false; confirmText = ''; password = ''" 
                                    class="flex-1 py-2.5 px-4 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-lg font-medium hover:bg-gray-200 dark:hover:bg-gray-600 transition text-sm"
                                >
                                    Batalkan
                                </button>
                                <button 
                                    type="submit" 
                                    :disabled="!isValid"
                                    class="flex-1 py-2.5 px-4 rounded-lg font-medium transition text-sm flex items-center justify-center gap-2"
                                    :class="isValid 
                                        ? 'bg-red-600 text-white hover:bg-red-700 cursor-pointer' 
                                        : 'bg-gray-200 dark:bg-gray-700 text-gray-400 dark:text-gray-500 cursor-not-allowed'"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                    </svg>
                                    Hapus Akun
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            @else
            <div class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm border border-gray-200 dark:border-gray-700" data-profil-akun-staf>
                <h3 class="font-bold text-slate-blue dark:text-white text-sm mb-2">Penghapusan Akun</h3>
                <p class="text-slate-blue dark:text-white/60 text-sm">Akun ini tidak dapat dihapus sendiri. Hubungi admin bila akun perlu ditutup.</p>
            </div>
            @endcan
        </div>
    </div>
</div>
@endsection
