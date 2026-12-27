@php
    $input = 'w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 outline-none';
    $btnSm = 'px-3 py-1.5 text-xs font-semibold rounded-lg border border-gray-200 text-gray-700 hover:bg-gray-100';
@endphp
<div class="mt-8 bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden" data-admin-testimonials>
    <div class="px-6 py-5 border-b border-gray-100 bg-gradient-to-r from-slate-50 to-gray-50">
        <h3 class="text-lg font-bold text-gray-900">Testimoni</h3>
        <p class="text-sm text-gray-600 mt-1">Bagian "Kata Peserta" hanya tampil bila ada testimoni yang ditampilkan. Isi hanya testimoni asli dan sudah terverifikasi (izin tertulis peserta untuk nama dan foto). Teks biasa.</p>
    </div>

    @if (session()->has('testimonial_status'))
        <div class="mx-6 mt-5 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-sm" role="status">{{ session('testimonial_status') }}</div>
    @endif

    <form wire:submit.prevent="save" class="p-6 space-y-4 max-w-4xl">
        @forelse ($rows as $i => $row)
            <div class="border border-gray-200 rounded-xl p-4 space-y-2 {{ ($row['is_active'] ?? true) ? '' : 'bg-gray-50 opacity-75' }}" wire:key="testi-{{ $row['id'] ?? 'new' }}-{{ $i }}">
                <div class="grid md:grid-cols-2 gap-2">
                    <input type="text" wire:model="rows.{{ $i }}.name" maxlength="120" class="{{ $input }} font-semibold" placeholder="Nama" aria-label="Nama {{ $i + 1 }}">
                    <input type="text" wire:model="rows.{{ $i }}.role_org" maxlength="160" class="{{ $input }}" placeholder="Jabatan / instansi (opsional)" aria-label="Jabatan {{ $i + 1 }}">
                </div>
                @error('rows.'.$i.'.name') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                <textarea wire:model="rows.{{ $i }}.quote" rows="3" maxlength="600" class="{{ $input }}" placeholder="Isi testimoni (teks biasa)" aria-label="Testimoni {{ $i + 1 }}"></textarea>
                @error('rows.'.$i.'.quote') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                <div class="flex flex-wrap items-center gap-3">
                    @if ($photoUrls[$i] ?? null)
                        <img src="{{ $photoUrls[$i] }}" alt="" class="h-12 w-12 rounded-full object-cover border border-gray-200" loading="lazy">
                        <button type="button" wire:click="removePhoto({{ $i }})" class="{{ $btnSm }}">Hapus foto</button>
                    @endif
                    <input type="file" wire:model="photos.{{ $i }}" accept="image/jpeg,image/png,image/webp" class="text-xs max-lg:w-full max-lg:min-w-0">
                    @error('photos.'.$i) <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="rows.{{ $i }}.is_active" class="rounded"> Tampilkan</label>
                    <span class="ml-auto flex gap-2">
                        <button type="button" wire:click="moveUp({{ $i }})" class="{{ $btnSm }}" @disabled($i === 0) aria-label="Naikkan">↑</button>
                        <button type="button" wire:click="moveDown({{ $i }})" class="{{ $btnSm }}" @disabled($i === count($rows) - 1) aria-label="Turunkan">↓</button>
                        <button type="button" wire:click="removeRow({{ $i }})" class="{{ $btnSm }} text-red-600">Hapus</button>
                    </span>
                </div>
            </div>
        @empty
            <p class="text-sm text-gray-500">Belum ada testimoni: bagian ini tidak tampil di halaman.</p>
        @endforelse

        <div><button type="button" wire:click="addRow" class="{{ $btnSm }}">+ Tambah testimoni</button><span class="text-xs text-gray-500 ml-2">Foto: jpg/png/webp, maks 1 MB.</span></div>

        <div class="pt-3 border-t border-gray-100">
            <button type="submit" class="px-6 py-2.5 bg-indigo-600 text-white font-semibold rounded-xl hover:bg-indigo-700">Simpan testimoni</button>
        </div>
    </form>
</div>
