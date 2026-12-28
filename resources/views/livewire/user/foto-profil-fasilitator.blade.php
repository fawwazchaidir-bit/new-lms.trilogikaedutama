<div class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm" data-foto-fasilitator>
    <h3 class="text-sm font-bold text-midnight-navy dark:text-white mb-2">Foto profil fasilitator</h3>
    <p class="text-slate-blue dark:text-white/60 text-sm mb-4">Foto ini tampil di halaman program kursus yang Anda ampu. Gunakan foto wajah yang jelas, rasio persegi, minimal 400×400 px.</p>

    <div class="flex items-center gap-4 mb-4">
        @if ($fotoUrl)
            <img src="{{ $fotoUrl }}" alt="Foto fasilitator Anda saat ini" class="h-16 w-16 rounded-full object-cover border border-gray-200">
            <button type="button" wire:click="hapus" wire:confirm="Hapus foto fasilitator? Foto juga hilang dari halaman program."
                wire:loading.attr="disabled" class="text-sm font-medium text-red-600 hover:underline max-md:min-h-touch">Hapus foto</button>
        @else
            <p class="text-sm text-gray-500">Belum ada foto.</p>
        @endif
    </div>

    <form wire:submit="simpan" class="space-y-3">
        <div>
            <label for="foto-fasilitator" class="block text-sm font-medium text-slate-blue dark:text-white/70 mb-1">{{ $fotoUrl ? 'Ganti foto' : 'Pilih foto' }}</label>
            <input id="foto-fasilitator" type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="w-full min-w-0 text-xs">
            <p class="text-xs text-gray-500 mt-1">JPG, PNG, atau WebP, maksimal 1 MB.</p>
            <p wire:loading wire:target="photo" class="text-xs text-gray-500 mt-1" role="status">Mengunggah…</p>
            @error('photo') <p class="text-red-500 text-xs mt-1" role="alert">{{ $message }}</p> @enderror
        </div>
        <button type="submit" wire:loading.attr="disabled" class="w-full bg-gray-100 text-gray-800 py-2 px-4 max-md:min-h-touch rounded-lg font-medium hover:bg-gray-200 transition">
            Simpan foto
        </button>
    </form>
</div>
