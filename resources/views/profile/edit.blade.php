<x-symposium-layout>
    <!-- Profile Header -->
    <section class="pt-28 pb-8 bg-gradient-to-br from-white to-blue-50 dark:from-darkmode dark:to-secondary">
        <div class="container mx-auto px-7 max-w-[75rem]">
            <div class="flex items-center gap-4">
                <a href="{{ url('/dashboard') }}" class="text-primary hover:underline">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                </a>
                <h1 class="text-2xl md:text-3xl font-bold text-midnight-navy dark:text-white">Edit Profile</h1>
            </div>
        </div>
    </section>

    <!-- Profile Form -->
    <section class="py-8 bg-gray-50 dark:bg-darkmode min-h-screen">
        <div class="container mx-auto px-7 max-w-[75rem]">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Left Column - Profile Info -->
                <div class="lg:col-span-2 space-y-6">
                    <!-- Profile Information -->
                    <div class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm">
                        <h2 class="text-lg font-bold text-midnight-navy dark:text-white mb-4">Informasi Profil</h2>
                        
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
                                <button type="submit" class="bg-primary text-white py-2 px-6 rounded-lg font-medium hover:bg-primary/90 transition">
                                    Simpan Perubahan
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Address Information -->
                    <div class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm">
                        <h2 class="text-lg font-bold text-midnight-navy dark:text-white mb-4">Alamat</h2>
                        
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
                                <button type="submit" class="bg-primary text-white py-2 px-6 rounded-lg font-medium hover:bg-primary/90 transition">
                                    Simpan Alamat
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Work Information -->
                    <div class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm">
                        <h2 class="text-lg font-bold text-midnight-navy dark:text-white mb-4">Pekerjaan</h2>
                        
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
                                <button type="submit" class="bg-primary text-white py-2 px-6 rounded-lg font-medium hover:bg-primary/90 transition">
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
                        <div class="w-24 h-24 bg-primary rounded-full flex items-center justify-center text-white text-3xl font-bold mx-auto mb-4">
                            {{ substr($user->name, 0, 1) }}
                        </div>
                        <h3 class="font-bold text-midnight-navy dark:text-white">{{ $user->name }}</h3>
                        <p class="text-slate-blue dark:text-white/60 text-sm">{{ $user->email }}</p>
                        <p class="text-xs text-slate-blue dark:text-white/40 mt-2">Bergabung sejak {{ $user->created_at->format('d M Y') }}</p>
                    </div>

                    <!-- Update Password -->
                    <div class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm">
                        <h3 class="font-bold text-midnight-navy dark:text-white mb-4">Ubah Password</h3>
                        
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
                            
                            <button type="submit" class="w-full bg-primary text-white py-2 px-4 rounded-lg font-medium hover:bg-primary/90 transition">
                                Ubah Password
                            </button>
                        </form>
                    </div>

                    <!-- Danger Zone -->
                    <div class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm border border-red-200 dark:border-red-900">
                        <h3 class="font-bold text-red-600 mb-2">Zona Bahaya</h3>
                        <p class="text-slate-blue dark:text-white/60 text-sm mb-4">Setelah akun dihapus, semua data akan hilang secara permanen.</p>
                        
                        <form method="post" action="{{ route('profile.destroy') }}" onsubmit="return confirm('Apakah Anda yakin ingin menghapus akun?')">
                            @csrf
                            @method('delete')
                            
                            <button type="submit" class="w-full bg-red-600 text-white py-2 px-4 rounded-lg font-medium hover:bg-red-700 transition">
                                Hapus Akun
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>
</x-symposium-layout>
