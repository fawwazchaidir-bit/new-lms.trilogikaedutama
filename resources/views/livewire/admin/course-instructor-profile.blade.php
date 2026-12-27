@php
    $input = 'w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 outline-none';
    $btnSm = 'px-3 py-1.5 text-xs font-semibold rounded-lg border border-gray-200 text-gray-700 hover:bg-gray-100';
@endphp
<div class="mt-8 bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden" data-admin-instructor-profile>
    <div class="px-6 py-5 border-b border-gray-100 bg-gradient-to-r from-slate-50 to-gray-50">
        <h3 class="text-lg font-bold text-gray-900">Fasilitator di halaman program</h3>
        <p class="text-sm text-gray-600 mt-1">
            @if ($instructorName)
                Profil publik untuk <strong>{{ $instructorName }}</strong> (instruktur kursus ini). Bagian "Fasilitator" tampil bila salah satu isian di bawah terisi; foto dan bio akun pribadi tidak dipakai.
                <strong data-instructor-scope>Profil ini milik instruktur, bukan per kursus: perubahan tampil di {{ $instructorCourseCount > 1 ? 'semua '.$instructorCourseCount.' kursus yang diajar '.$instructorName : 'halaman kursus ini (satu-satunya kursus '.$instructorName.')' }}.</strong>
            @else
                Kursus ini belum punya instruktur. Pilih instruktur dulu agar profilnya bisa diisi.
            @endif
        </p>
    </div>

    @if (session()->has('instructor_status'))
        <div class="mx-6 mt-5 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-sm" role="status">{{ session('instructor_status') }}</div>
    @endif

    @if ($instructorName)
        <form wire:submit.prevent="save" class="p-6 space-y-4 max-w-4xl">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5" for="ip-title">Gelar / jabatan</label>
                <input id="ip-title" type="text" wire:model="title" maxlength="160" class="{{ $input }}" placeholder="Master Trainer, Konsultan SDM">
                @error('title') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5" for="ip-bio">Ringkasan pengalaman</label>
                <textarea id="ip-bio" wire:model="bio" rows="4" maxlength="1000" class="{{ $input }}"></textarea>
                @error('bio') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div class="flex flex-wrap items-center gap-3">
                @if ($photoUrl)
                    <img src="{{ $photoUrl }}" alt="" class="h-16 w-16 rounded-full object-cover border border-gray-200">
                    <button type="button" wire:click="removePhoto" class="{{ $btnSm }}">Hapus foto</button>
                @endif
                <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="text-xs max-lg:w-full max-lg:min-w-0">
                <span class="text-xs text-gray-500">jpg/png/webp, maks 1 MB. Gunakan foto yang sudah dapat izin tampil.</span>
                @error('photo') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
            </div>
            <div class="pt-3 border-t border-gray-100">
                <button type="submit" class="px-6 py-2.5 bg-indigo-600 text-white font-semibold rounded-xl hover:bg-indigo-700">Simpan profil fasilitator</button>
            </div>
        </form>
    @endif
</div>
