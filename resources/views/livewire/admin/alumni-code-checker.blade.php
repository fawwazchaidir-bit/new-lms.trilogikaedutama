<div class="py-6 max-w-2xl" data-alumni-checker>
    @if (session()->has('success'))
        <div class="mb-4 p-4 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl text-sm" role="status">{{ session('success') }}</div>
    @endif
    @if (session()->has('error'))
        <div class="mb-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl text-sm" role="alert">{{ session('error') }}</div>
    @endif

    <div class="mb-6">
        <h1 class="text-base font-bold text-gray-900">Cek Kode Alumni</h1>
        <p class="text-sm text-gray-500 mt-1">Periksa kode potongan alumni e-learning yang disebutkan calon peserta program BNSP, lalu tandai dipakai dengan referensi pesanan web utama.</p>
    </div>

    <form wire:submit.prevent="check" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
        <label class="block text-sm font-medium text-gray-700" for="alumni-code">Kode</label>
        <div class="flex gap-2">
            <input id="alumni-code" type="text" wire:model="code" maxlength="40" autocomplete="off" placeholder="ALM-XXXXXXXX"
                class="flex-1 max-lg:min-w-0 px-4 py-2.5 text-sm font-mono uppercase bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none">
            <button type="submit" class="px-5 py-2.5 text-sm font-semibold text-white bg-indigo-600 rounded-lg hover:bg-indigo-700">Periksa</button>
        </div>
        @error('code') <p class="text-xs text-red-500">{{ $message }}</p> @enderror
    </form>

    @if ($result)
        <div class="mt-5 bg-white rounded-xl border border-gray-100 shadow-sm p-5" data-alumni-result>
            @if (! $result['found'])
                <p class="text-sm text-red-600" data-status="not_found">Kode <span class="font-mono">{{ $result['code'] }}</span> tidak ditemukan.</p>
            @else
                @php($label = ['valid' => ['Berlaku', 'bg-emerald-100 text-emerald-800'], 'redeemed' => ['Sudah dipakai', 'bg-gray-100 text-gray-700'], 'expired' => ['Kedaluwarsa', 'bg-red-100 text-red-700']][$result['status']])
                <div class="flex items-center justify-between gap-3">
                    <p class="font-mono text-lg font-bold text-gray-900">{{ $result['code'] }}</p>
                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $label[1] }}" data-status="{{ $result['status'] }}">{{ $label[0] }}</span>
                </div>
                <dl class="mt-3 grid grid-cols-3 gap-y-1.5 text-sm">
                    <dt class="text-gray-500">Potongan</dt><dd class="col-span-2 font-semibold">{{ $result['percent'] }}%</dd>
                    <dt class="text-gray-500">Program asal</dt><dd class="col-span-2">{{ $result['program'] }}</dd>
                    <dt class="text-gray-500">Berlaku sampai</dt><dd class="col-span-2">{{ $result['expires_at'] }}</dd>
                    <dt class="text-gray-500">Pemilik</dt><dd class="col-span-2">{{ $result['holder'] }} ({{ $result['holder_email'] }})</dd>
                    @if ($result['status'] === 'redeemed')
                        <dt class="text-gray-500">Dipakai</dt><dd class="col-span-2">{{ $result['redeemed_at'] }}, referensi {{ $result['redeemed_ref'] }}@if(! empty($result['redeemed_by'])) <span class="text-gray-400" data-redeemed-by>({{ $result['redeemed_by'] === 'api' ? 'lewat API web utama' : 'oleh '.str_replace('admin:', 'admin #', $result['redeemed_by']) }})</span>@endif</dd>
                    @endif
                </dl>

                @if ($result['status'] === 'valid')
                    <form wire:submit.prevent="redeem" class="mt-4 pt-4 border-t border-gray-100 space-y-2">
                        <label class="block text-sm font-medium text-gray-700" for="alumni-ref">Referensi pesanan web utama</label>
                        <div class="flex gap-2">
                            <input id="alumni-ref" type="text" wire:model="reference" maxlength="120" placeholder="mis. nomor pesanan di web utama"
                                class="flex-1 px-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none">
                            <button type="submit" wire:confirm="Tandai kode {{ $result['code'] }} dipakai? Kode yang sudah dipakai tidak bisa dipakai pesanan lain."
                                class="px-5 py-2.5 text-sm font-semibold text-white bg-emerald-600 rounded-lg hover:bg-emerald-700">Tandai dipakai</button>
                        </div>
                        @error('reference') <p class="text-xs text-red-500">{{ $message }}</p> @enderror
                    </form>
                @endif
            @endif
        </div>
    @endif
</div>
