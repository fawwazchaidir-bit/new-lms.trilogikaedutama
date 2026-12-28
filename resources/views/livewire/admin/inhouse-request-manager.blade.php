<div class="py-6" data-inhouse-admin>
    {{-- Paket E (E8): daftar permintaan penawaran In-House. Berisi data pribadi: hanya admin. --}}
    @foreach (['success' => 'emerald', 'error' => 'red', 'info' => 'blue'] as $type => $tone)
        @if (session()->has($type))
            <div class="mb-4 p-4 bg-{{ $tone }}-50 border border-{{ $tone }}-200 text-{{ $tone }}-700 rounded-xl text-sm">{{ session($type) }}</div>
        @endif
    @endforeach

    <div class="mb-6">
        <h1 class="text-base font-bold text-gray-900">Permintaan In-House</h1>
        <p class="text-sm text-gray-500 mt-1">Permintaan penawaran dari form "Minta penawaran in-house" di halaman program.</p>
    </div>

    @unless ($salesEmailConfigured)
        <div class="mb-4 p-4 bg-amber-50 border border-amber-200 text-amber-800 rounded-xl text-sm" data-sales-email-missing>
            <strong>SALES_EMAIL belum diisi.</strong> Permintaan tetap tersimpan di sini, tetapi tidak ada email ke tim sales. Setelah alamatnya diisi di <code>.env</code>,
            gunakan tombol "Kirim ulang" pada permintaan yang belum terkirim.
        </div>
    @endunless

    <div class="grid grid-cols-3 gap-4 mb-6">
        <div class="bg-white rounded-xl border border-gray-100 p-4 shadow-sm">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Total</p>
            <p class="text-2xl font-bold text-gray-900 mt-1" data-stat-total>{{ number_format($stats['total']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-indigo-100 p-4 shadow-sm">
            <p class="text-xs text-indigo-500 uppercase tracking-wide">Belum dihubungi</p>
            <p class="text-2xl font-bold text-indigo-600 mt-1" data-stat-new>{{ number_format($stats['new']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-amber-200 p-4 shadow-sm">
            <p class="text-xs text-amber-600 uppercase tracking-wide">Email belum terkirim</p>
            <p class="text-2xl font-bold text-amber-700 mt-1" data-stat-unsent>{{ number_format($stats['unsent']) }}</p>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 mb-6">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input wire:model.live.debounce.400ms="search" type="search" name="cari-permintaan-inhouse" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="100" placeholder="Cari nama, instansi, email, WhatsApp, program"
                class="md:col-span-2 w-full px-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none">
            <select wire:model.live="statusFilter" data-status-filter class="px-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none">
                <option value="all">Semua status</option>
                <option value="new">Belum dihubungi</option>
                <option value="contacted">Sudah dihubungi</option>
            </select>
            <div></div>
        </div>
        <div class="mt-3 flex flex-wrap items-center gap-3 text-sm">
            <label class="flex items-center gap-2 text-gray-600">Dari
                <input wire:model.live="dateFrom" type="date" data-date-from class="px-3 py-2 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none">
            </label>
            <label class="flex items-center gap-2 text-gray-600">Sampai
                <input wire:model.live="dateTo" type="date" data-date-to class="px-3 py-2 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none">
            </label>
            <a href="{{ route('admin.inhouse-requests.export', array_filter(['from' => $dateFrom, 'to' => $dateTo, 'status' => $statusFilter !== 'all' ? $statusFilter : null, 'q' => mb_substr(trim($search), 0, \App\Models\InhouseRequest::SEARCH_MAX_LENGTH)])) }}" data-export-csv
                class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-gray-200 bg-white text-gray-700 font-semibold hover:bg-gray-50">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                Ekspor CSV
            </a>
            <span class="text-xs text-gray-500">Mengikuti filter di atas (tanggal menurut WIB). Berisi data pribadi: simpan dan bagikan dengan hati-hati.</span>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-100">
                        <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide max-lg:sticky max-lg:left-0 max-lg:z-[1] max-lg:shadow-[2px_0_4px_-2px_rgba(0,0,0,0.15)] max-lg:px-3 max-lg:bg-gray-50">Tanggal (WIB)</th>
                        <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Kontak</th>
                        <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Instansi</th>
                        <th class="text-right px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Peserta</th>
                        <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Program dan catatan</th>
                        <th class="text-center px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Email sales</th>
                        <th class="text-center px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse ($requests as $row)
                        <tr class="align-top hover:bg-gray-50/50" wire:key="inhouse-{{ $row->id }}" data-inhouse-row>
                            <td class="px-4 py-3 whitespace-nowrap text-gray-700 max-lg:sticky max-lg:left-0 max-lg:z-[1] max-lg:shadow-[2px_0_4px_-2px_rgba(0,0,0,0.15)] max-lg:px-3 max-lg:bg-white">{{ $row->created_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }}</td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-gray-900">{{ $row->name }}</p>
                                <a href="mailto:{{ $row->email }}" class="text-xs text-indigo-600 hover:underline break-all">{{ $row->email }}</a><br>
                                <a href="https://wa.me/{{ $row->phone }}" target="_blank" rel="noopener" class="text-xs text-emerald-700 hover:underline">+{{ $row->phone }}</a>
                            </td>
                            <td class="px-4 py-3 text-gray-800">{{ $row->organization }}</td>
                            <td class="px-4 py-3 text-right font-semibold text-gray-900">{{ number_format($row->participants, 0, ',', '.') }}</td>
                            <td class="px-4 py-3 max-w-[320px]">
                                <p class="text-gray-800">{{ $row->course_title }}</p>
                                @if ($row->notes)
                                    <p class="mt-1 text-xs text-gray-500 whitespace-pre-line break-words">{{ \Illuminate\Support\Str::limit($row->notes, 220) }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if ($row->sales_notified_at)
                                    <span class="inline-flex px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 text-xs font-semibold">Diantrekan</span>
                                @else
                                    <span class="inline-flex px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 text-xs font-semibold">Belum terkirim</span>
                                    <button type="button" wire:click="resend({{ $row->id }})" wire:loading.attr="disabled" data-resend
                                        class="block mx-auto mt-1 text-xs text-indigo-600 hover:underline">Kirim ulang</button>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if ($row->contacted_at)
                                    <span class="inline-flex px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 text-xs font-semibold">Sudah dihubungi</span>
                                    <span class="block text-[11px] text-gray-400 mt-0.5">{{ $row->contacted_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y') }}</span>
                                    <button type="button" wire:click="unmarkContacted({{ $row->id }})" data-unmark class="block mx-auto mt-1 text-xs text-gray-500 hover:underline">Batalkan</button>
                                @else
                                    <button type="button" wire:click="markContacted({{ $row->id }})" data-mark-contacted
                                        class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold">Tandai sudah dihubungi</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-gray-500" data-empty>Belum ada permintaan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($requests->hasPages())
            <div class="px-4 py-3 border-t border-gray-100">{{ $requests->links() }}</div>
        @endif
    </div>
</div>
