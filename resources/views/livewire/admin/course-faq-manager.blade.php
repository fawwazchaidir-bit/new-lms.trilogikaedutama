@php
    $input = 'w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 outline-none';
    $btnSm = 'px-3 py-1.5 text-xs font-semibold rounded-lg border border-gray-200 text-gray-700 hover:bg-gray-100';
@endphp
<div class="mt-8 bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden" data-admin-faq>
    <div class="px-6 py-5 border-b border-gray-100 bg-gradient-to-r from-slate-50 to-gray-50">
        <h3 class="text-lg font-bold text-gray-900">Pertanyaan umum (FAQ)</h3>
        <p class="text-sm text-gray-600 mt-1">Tanpa baris di sini, halaman memakai FAQ bawaan. Ada baris = hanya daftar ini yang tampil. Nonaktifkan semua baris untuk tidak menampilkan FAQ.
            Jawaban berupa teks biasa; <code>{akses}</code> diganti kalimat masa akses kelas.
            Klaim "sertifikat 2 halaman", "bonus", dan "kode potongan/alumni" otomatis ditolak selama fiturnya belum aktif di kursus ini.</p>
    </div>

    @if (session()->has('faq_status'))
        <div class="mx-6 mt-5 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-sm" role="status">{{ session('faq_status') }}</div>
    @endif

    <form wire:submit.prevent="save" class="p-6 space-y-4 max-w-4xl">
        @forelse ($rows as $i => $row)
            <div class="border border-gray-200 rounded-xl p-4 space-y-2 {{ ($row['is_active'] ?? true) ? '' : 'bg-gray-50 opacity-75' }}" wire:key="faq-{{ $row['id'] ?? 'new' }}-{{ $i }}">
                <input type="text" wire:model="rows.{{ $i }}.question" maxlength="255" class="{{ $input }} font-semibold" placeholder="Pertanyaan" aria-label="Pertanyaan {{ $i + 1 }}">
                @error('rows.'.$i.'.question') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                <textarea wire:model="rows.{{ $i }}.answer" rows="3" maxlength="2000" class="{{ $input }}" placeholder="Jawaban (teks biasa)" aria-label="Jawaban {{ $i + 1 }}"></textarea>
                @error('rows.'.$i.'.answer') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                <div class="flex flex-wrap items-center gap-2">
                    <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="rows.{{ $i }}.is_active" class="rounded"> Tampilkan</label>
                    @if (! empty($row['only_with_certification']))
                        <span class="text-xs text-indigo-700 bg-indigo-50 border border-indigo-100 rounded-full px-2.5 py-1" data-faq-certification-only>Hanya tampil bila kursus punya tautan program BNSP</span>
                    @endif
                    <span class="ml-auto flex gap-2">
                        <button type="button" wire:click="moveUp({{ $i }})" class="{{ $btnSm }}" @disabled($i === 0) aria-label="Naikkan">↑</button>
                        <button type="button" wire:click="moveDown({{ $i }})" class="{{ $btnSm }}" @disabled($i === count($rows) - 1) aria-label="Turunkan">↓</button>
                        <button type="button" wire:click="removeRow({{ $i }})" class="{{ $btnSm }} text-red-600">Hapus</button>
                    </span>
                </div>
            </div>
        @empty
            <p class="text-sm text-gray-500">Belum ada FAQ khusus: halaman memakai FAQ bawaan.</p>
        @endforelse

        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="addRow" class="{{ $btnSm }}">+ Tambah pertanyaan</button>
            @if ($rows === [])
                <button type="button" wire:click="loadDefaults" class="{{ $btnSm }}">Muat FAQ bawaan untuk diubah</button>
            @endif
        </div>

        <div class="pt-3 border-t border-gray-100">
            <button type="submit" class="px-6 py-2.5 bg-indigo-600 text-white font-semibold rounded-xl hover:bg-indigo-700">Simpan FAQ</button>
        </div>
    </form>
</div>
