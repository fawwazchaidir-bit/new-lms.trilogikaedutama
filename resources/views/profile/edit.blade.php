@php
    // L-13b: pemeriksaan lewat Gate (satu sumber kewenangan), bukan hasAnyRole langsung. `panel.masuk` = admin atau instruktur (aktif).
    $isAdmin = \Illuminate\Support\Facades\Gate::allows('panel.masuk');
@endphp

@extends($isAdmin ? 'layouts.admin' : 'layouts.user')

@section('content')
<div class="py-6">
    <!-- Profile Header -->
    <div class="bg-gradient-to-br from-white to-blue-50 dark:from-darkmode dark:to-secondary rounded-xl p-6 mb-6 shadow-sm">
        <div class="flex items-center gap-4">
            <a href="{{ $isAdmin ? route('admin.dashboard') : route('dashboard') }}" aria-label="{{ $isAdmin ? 'Kembali ke dasbor admin' : 'Kembali ke dasbor' }}" class="-m-3 p-3 text-primary hover:underline">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                </svg>
            </a>
            <h1 class="text-base md:text-base font-bold text-midnight-navy dark:text-white">Ubah Profil</h1>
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
                            <input type="text" name="name" autocomplete="name" value="{{ old('name', $user->name) }}" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white" required>
                            @error('name') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Email</label>
                            <input type="email" name="email" autocomplete="email" value="{{ old('email', $user->email) }}" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white" required>
                            @error('email') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">No. Telepon</label>
                            <input type="tel" inputmode="tel" autocomplete="tel" name="phone" value="{{ old('phone', $user->phone) }}" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white" placeholder="08xxxxxxxxxx">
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
                        <button type="submit" class="bg-gray-100 py-2 px-6 max-md:min-h-touch rounded-lg font-medium hover:bg-gray-200 transition">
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
                        <button type="submit" class="bg-gray-100 text-gray-800 py-2 px-6 max-md:min-h-touch rounded-lg font-medium hover:bg-gray-200 transition">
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
                            <input type="text" name="company" value="{{ old('company', $user->company) }}" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white" placeholder="PT Contoh">
                        </div>
                    </div>
                    
                    <div class="pt-4">
                        <button type="submit" class="bg-gray-100 text-gray-800 py-2 px-6 max-md:min-h-touch rounded-lg font-medium hover:bg-gray-200 transition">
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
                    {{ mb_substr($user->name, 0, 1) }}
                </div>
                <h3 class="font-bold text-midnight-navy dark:text-white">{{ $user->name }}</h3>
                <p class="text-slate-blue dark:text-white/60 text-sm">{{ $user->email }}</p>
                <p class="text-xs text-slate-blue dark:text-white/40 mt-2">Bergabung sejak {{ $user->created_at->translatedFormat('d M Y') }}</p>
            </div>

            @can('profil.ubah-foto-fasilitator')
                <livewire:user.foto-profil-fasilitator />
            @endcan

            <!-- Ubah Kata Sandi -->
            <div id="password" class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm">
                <h3 class="text-sm font-bold text-midnight-navy dark:text-white mb-4">Ubah Kata Sandi</h3>
                
                <form method="post" action="{{ route('password.update') }}" class="space-y-4">
                    @csrf
                    @method('put')
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Kata Sandi Lama</label>
                        <input type="password" name="current_password" autocomplete="current-password" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white">
                        @error('current_password', 'updatePassword') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Kata Sandi Baru</label>
                        <input type="password" name="password" autocomplete="new-password" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white">
                        @error('password', 'updatePassword') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">Konfirmasi Kata Sandi</label>
                        <input type="password" name="password_confirmation" autocomplete="new-password" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:text-white">
                    </div>
                    
                    <button type="submit" class="w-full bg-gray-100 text-gray-800 py-2 px-4 max-md:min-h-touch rounded-lg font-medium hover:bg-gray-200 transition">
                        Ubah Kata Sandi
                    </button>
                </form>
            </div>

            {{-- L-13b (usulan N12): hapus akun mandiri DIHILANGKAN untuk semua peran (DELETE /profile selalu 403; hapus akun kosong hanya
                 di panel admin, L-18b). Tampilan hanya menjelaskan; penghapusan data pribadi = prosedur terpisah (U5). --}}
            <div class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm border border-gray-200 dark:border-gray-700" data-profil-akun-staf>
                <h3 class="font-bold text-slate-blue dark:text-white text-sm mb-2">Penghapusan Akun</h3>
                <p class="text-slate-blue dark:text-white/60 text-sm">Akun ini tidak dapat dihapus sendiri. Hubungi admin bila akun perlu ditutup atau data pribadi Anda perlu dihapus.</p>
                <p class="text-slate-blue dark:text-white/60 text-sm mt-2">Akun yang punya riwayat dinonaktifkan oleh admin, sedangkan riwayat transaksi dan sertifikatnya tetap tersimpan. Permintaan penghapusan data pribadi ditangani admin lewat prosedur terpisah.</p>
                <a href="{{ route('help-center.index') }}" class="inline-block mt-3 max-lg:mt-2 max-lg:-mb-1 max-lg:py-1 text-sm font-medium text-primary hover:underline">Buka Pusat Bantuan</a>
            </div>
        </div>
    </div>
</div>
@endsection
