<div class="py-6">
    {{-- Flash Messages --}}
    @if (session()->has('success'))
        <div class="mb-4 p-4 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl text-sm flex items-center gap-2">
            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            {{ session('success') }}
        </div>
    @endif
    @if (session()->has('error'))
        <div class="mb-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl text-sm flex items-center gap-2">
            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            {{ session('error') }}
        </div>
    @endif
    @if (session()->has('info'))
        <div class="mb-4 p-4 bg-blue-50 border border-blue-200 text-blue-700 rounded-xl text-sm flex items-center gap-2">
            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            {{ session('info') }}
        </div>
    @endif
    @if (session()->has('warning'))
        <div class="mb-4 p-4 bg-amber-50 border border-amber-200 text-amber-700 rounded-xl text-sm flex items-center gap-2">
            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/></svg>
            {{ session('warning') }}
        </div>
    @endif

    {{-- Header --}}
    <div class="mb-6">
        <h1 class="text-base font-bold text-gray-900">Manajemen Pembayaran</h1>
        <p class="text-sm text-gray-500 mt-1">Pantau dan kelola semua transaksi pembayaran</p>
        {{-- L-17: kapan notifikasi Midtrans untuk transaksi LMS terakhir sampai (teks utuh dibangun di MidtransWebhookHealth) --}}
        @if ($webhookHealth !== null)
            <p class="text-xs text-gray-500 mt-1" data-webhook-terakhir>{{ $webhookHealth['teks'] }}</p>
        @endif
    </div>

    {{-- L-17: belum pernah ada notifikasi (atau lebih dari 7 hari padahal ada yang lunas sesudahnya) = webhook kemungkinan mati --}}
    @if ($webhookHealth !== null && $webhookHealth['warn'])
        <div class="mb-4 p-4 bg-yellow-50 border border-yellow-200 text-yellow-800 rounded-xl text-sm flex items-start gap-2" data-webhook-peringatan>
            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/></svg>
            {{-- min-w-0 break-words: URL callback panjang tanpa spasi tidak boleh melebarkan <span> melewati kotak (terpotong di ponsel 390 dan 360 px) --}}
            <span class="min-w-0 break-words">{{ \App\Support\MidtransWebhookHealth::TEKS_PERINGATAN }}</span>
        </div>
    @endif

    {{-- Peringatan transaksi perlu tinjauan (D3): uang mungkin sudah masuk, admin harus memutuskan --}}
    @if($stats['needs_review'] > 0)
        <button type="button" wire:click="$set('statusFilter', 'needs_review')"
            class="mb-4 w-full text-left p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl text-sm flex items-center gap-2">
            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/></svg>
            <span><strong>{{ number_format($stats['needs_review']) }} transaksi perlu tinjauan</strong>: uang mungkin sudah masuk tetapi akses belum diberikan otomatis. Klik untuk melihat daftarnya.</span>
        </button>
    @endif

    {{-- Stats Cards --}}
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4 mb-6">
        <div class="bg-white rounded-xl border border-gray-100 p-4 shadow-sm">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Total</p>
            <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($stats['total']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-yellow-100 p-4 shadow-sm">
            <p class="text-xs text-yellow-500 uppercase tracking-wide">Pending</p>
            <p class="text-2xl font-bold text-yellow-600 mt-1">{{ number_format($stats['pending']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-emerald-100 p-4 shadow-sm">
            <p class="text-xs text-emerald-500 uppercase tracking-wide">Sukses</p>
            <p class="text-2xl font-bold text-emerald-600 mt-1">{{ number_format($stats['success']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-amber-200 p-4 shadow-sm">
            <p class="text-xs text-amber-600 uppercase tracking-wide">Expired</p>
            <p class="text-2xl font-bold text-amber-700 mt-1">{{ number_format($stats['expired']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 p-4 shadow-sm">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Gagal</p>
            <p class="text-2xl font-bold text-gray-600 mt-1">{{ number_format($stats['failed']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-indigo-100 p-4 shadow-sm">
            <p class="text-xs text-indigo-500 uppercase tracking-wide">Pendapatan</p>
            <p class="text-lg font-bold text-indigo-600 mt-1">Rp {{ number_format($stats['revenue'], 0, ',', '.') }}</p>
        </div>
    </div>

    {{-- Filters --}}
    <div class="bg-white rounded-xl border border-gray-100 p-4 shadow-sm mb-6">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            {{-- Search --}}
            <div class="md:col-span-2">
                <div class="relative">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input wire:model.live.debounce.300ms="search" type="search" name="cari-transaksi" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="Cari kode transaksi (juga kode lama), nama user, email, atau kursus..."
                        class="w-full pl-10 pr-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none transition-all">
                </div>
            </div>

            {{-- Status Filter --}}
            <div>
                <select wire:model.live="statusFilter"
                    class="w-full px-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none transition-all">
                    <option value="">Semua Status</option>
                    <option value="pending">⏳ Pending</option>
                    <option value="paid">✅ Paid</option>
                    <option value="expired">⏰ Expired</option>
                    <option value="failed">❌ Gagal</option>
                    <option value="cancelled">🚫 Dibatalkan</option>
                    <option value="needs_review">⚠️ Perlu tinjauan</option>
                </select>
            </div>

            {{-- Date From --}}
            <div>
                <input wire:model.live="dateFrom" type="date"
                    class="w-full px-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none transition-all"
                    placeholder="Dari tanggal">
            </div>
        </div>

        {{-- Paket E (E7): ekspor CSV untuk finance. Mengikuti filter status dan rentang tanggal di atas (tanggal menurut WIB). --}}
        <div class="mt-3 flex flex-wrap items-center gap-3 text-sm">
            <label class="flex items-center gap-2 text-gray-600">Sampai tanggal
                <input wire:model.live="dateTo" type="date" data-date-to class="px-3 py-2 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none">
            </label>
            <a href="{{ route('admin.transactions.export', array_filter(['from' => $dateFrom, 'to' => $dateTo, 'status' => $statusFilter])) }}" data-export-csv
                class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-gray-200 bg-white text-gray-700 font-semibold hover:bg-gray-50 max-lg:min-h-11">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                Ekspor CSV
            </a>
            <span class="text-xs text-gray-500">Mengikuti filter status dan tanggal (tanggal menurut WIB). Berisi data pribadi dan NPWP: simpan dan bagikan dengan hati-hati.</span>
        </div>
    </div>

    {{-- Transaction Table --}}
    {{-- L-16d (3): di bawah lg tabel yang SAMA (satu loop, satu DOM) ditampilkan sebagai kartu lewat utilitas max-lg: saja. Kartu = baris tabel,
         jadi kolom dan tombol yang tidak dirender untuk suatu peran tidak ada di kartu; kueri, @if/@can, dan aksi Livewire tidak berubah. --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden max-lg:bg-transparent max-lg:border-0 max-lg:shadow-none max-lg:rounded-none max-lg:overflow-visible">
        <div class="overflow-x-auto max-lg:overflow-visible">
            <table class="w-full text-sm max-lg:block">
                <thead class="max-lg:hidden">
                    <tr class="bg-gray-50 border-b border-gray-100">
                        <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Kode</th>
                        <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">User</th>
                        <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Item</th>
                        <th class="text-right px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Jumlah</th>
                        <th class="text-center px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Status</th>
                        <th class="text-center px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Tanggal</th>
                        <th class="text-center px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50 max-lg:block max-lg:divide-y-0 max-lg:space-y-3">
                    @forelse($transactions as $txn)
                        <tr class="hover:bg-gray-50/50 transition-colors max-lg:grid max-lg:grid-cols-[1fr_auto] max-lg:gap-x-3 max-lg:gap-y-2 max-lg:p-4 max-lg:bg-white max-lg:rounded-xl max-lg:border max-lg:border-gray-100 max-lg:shadow-sm" wire:key="txn-{{ $txn->id }}">
                            {{-- Code --}}
                            <td class="px-4 py-3 max-lg:p-0 max-lg:col-start-1 max-lg:row-start-1 max-lg:self-center max-lg:min-w-0">
                                <span class="font-mono text-xs font-semibold text-gray-800 max-lg:break-all">{{ $txn->code }}</span>
                            </td>

                            {{-- User --}}
                            <td class="px-4 py-3 max-lg:p-0 max-lg:col-span-2 max-lg:row-start-2 max-lg:min-w-0">
                                <div>
                                    <p class="font-medium text-gray-900 text-sm">{{ $txn->user->name ?? '-' }}</p>
                                    <p class="text-xs text-gray-400 max-lg:break-all">{{ $txn->user->email ?? '' }}</p>
                                </div>
                            </td>

                            {{-- Item --}}
                            <td class="px-4 py-3 max-lg:p-0 max-lg:col-span-2 max-lg:row-start-3 max-lg:min-w-0">
                                @if($txn->bundle_id)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-purple-50 text-purple-700 text-xs rounded font-medium">
                                        📦 {{ Str::limit($txn->bundle->title ?? 'Bundle', 30) }}
                                    </span>
                                @else
                                    <span class="text-gray-700 text-sm">{{ Str::limit($txn->course->title ?? '-', 35) }}</span>
                                @endif
                                @if($txn->promo_code_id)
                                    <span class="inline-flex items-center ml-1 px-1.5 py-0.5 bg-emerald-50 text-emerald-600 text-[10px] rounded font-bold">
                                        🎟️ {{ $txn->promoCode->code ?? '' }}
                                    </span>
                                @endif
                            </td>

                            {{-- Amount --}}
                            <td data-label="Jumlah" class="px-4 py-3 text-right max-lg:p-0 max-lg:text-left max-lg:col-start-1 max-lg:row-start-4 max-lg:before:content-[attr(data-label)] max-lg:before:block max-lg:before:text-[11px] max-lg:before:font-semibold max-lg:before:uppercase max-lg:before:tracking-wide max-lg:before:text-gray-500">
                                @if($txn->discount_amount > 0)
                                    <p class="text-xs text-gray-400 line-through">Rp {{ number_format($txn->original_amount, 0, ',', '.') }}</p>
                                @endif
                                <p class="font-semibold text-gray-900">Rp {{ number_format($txn->amount, 0, ',', '.') }}</p>
                            </td>

                            {{-- Status --}}
                            <td class="px-4 py-3 text-center max-lg:p-0 max-lg:col-start-2 max-lg:row-start-1 max-lg:flex max-lg:flex-col max-lg:items-end">
                                @php
                                    $statusConfig = match($txn->status) {
                                        'pending' => ['bg' => 'bg-yellow-100', 'text' => 'text-yellow-700', 'label' => 'Pending'],
                                        'success', 'paid' => ['bg' => 'bg-emerald-100', 'text' => 'text-emerald-700', 'label' => 'Paid'],
                                        'expired' => ['bg' => 'bg-amber-200', 'text' => 'text-amber-800', 'label' => 'Expired'],
                                        'failed' => ['bg' => 'bg-gray-100', 'text' => 'text-gray-700', 'label' => 'Gagal'],
                                        'cancelled' => ['bg' => 'bg-gray-100', 'text' => 'text-gray-700', 'label' => 'Dibatalkan'],
                                        default => ['bg' => 'bg-gray-100', 'text' => 'text-gray-700', 'label' => ucfirst($txn->status)],
                                    };
                                @endphp
                                <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $statusConfig['bg'] }} {{ $statusConfig['text'] }}">
                                    {{ $statusConfig['label'] }}
                                </span>
                                @if($txn->needs_review_at)
                                    <span class="mt-1 inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-100 text-red-700" title="Uang mungkin sudah masuk; buka Detail untuk catatannya">
                                        ⚠️ Perlu tinjauan
                                    </span>
                                @endif
                            </td>

                            {{-- Date --}}
                            <td data-label="Tanggal" class="px-4 py-3 text-center max-lg:p-0 max-lg:text-right max-lg:col-start-2 max-lg:row-start-4 max-lg:before:content-[attr(data-label)] max-lg:before:block max-lg:before:text-[11px] max-lg:before:font-semibold max-lg:before:uppercase max-lg:before:tracking-wide max-lg:before:text-gray-500">
                                <p class="text-xs text-gray-500">{{ $txn->created_at->timezone('Asia/Jakarta')->format('d M Y') }}</p>
                                <p class="text-[10px] text-gray-400">{{ $txn->created_at->timezone('Asia/Jakarta')->format('H:i') }}</p>
                            </td>

                            {{-- Actions --}}
                            <td class="px-4 py-3 max-lg:p-0 max-lg:pt-3 max-lg:border-t max-lg:border-gray-100 max-lg:col-span-2 max-lg:row-start-5">
                                <div class="flex items-center justify-center gap-1 max-lg:justify-start max-lg:gap-2 max-lg:flex-wrap">
                                    {{-- View Detail --}}
                                    <button wire:click="viewDetail({{ $txn->id }})" title="Detail" aria-label="Detail {{ $txn->code }}"
                                        class="p-1.5 text-gray-400 hover:text-indigo-600 hover:bg-indigo-50 rounded-lg transition-colors max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:gap-1.5 max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:bg-gray-50 max-lg:text-gray-600">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                        </svg>
                                        <span class="hidden max-lg:inline text-sm font-medium">Detail</span>
                                    </button>

                                    {{-- Sync Midtrans --}}
                                    @if($txn->status === 'pending')
                                        <button wire:click="syncMidtrans({{ $txn->id }})" wire:loading.attr="disabled" title="Sync Midtrans" aria-label="Sinkron Midtrans {{ $txn->code }}"
                                            class="p-1.5 text-gray-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:gap-1.5 max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:bg-gray-50 max-lg:text-gray-600">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                            </svg>
                                            <span class="hidden max-lg:inline text-sm font-medium">Sinkron</span>
                                        </button>
                                    @endif

                                    {{-- Manual Status --}}
                                    <button wire:click="openStatusModal({{ $txn->id }})" title="Ubah Status" aria-label="Ubah status {{ $txn->code }}"
                                        class="p-1.5 text-gray-400 hover:text-amber-600 hover:bg-amber-50 rounded-lg transition-colors max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:gap-1.5 max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:bg-gray-50 max-lg:text-gray-600">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                        <span class="hidden max-lg:inline text-sm font-medium">Ubah status</span>
                                    </button>

                                    {{-- Delete (not success) --}}
                                    @if(!$txn->isPaid())
                                        <button wire:click="deleteTransaction({{ $txn->id }})"
                                            wire:confirm="Yakin ingin menghapus transaksi {{ $txn->code }}?"
                                            title="Hapus" aria-label="Hapus transaksi {{ $txn->code }}"
                                            class="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:gap-1.5 max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:bg-gray-50 max-lg:text-gray-600">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                            </svg>
                                            <span class="hidden max-lg:inline text-sm font-medium">Hapus</span>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr class="max-lg:block">
                            <td colspan="7" class="px-4 py-12 text-center max-lg:block max-lg:bg-white max-lg:rounded-xl max-lg:border max-lg:border-gray-100">
                                <svg class="w-12 h-12 text-gray-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                                </svg>
                                <p class="text-gray-400 text-sm">Tidak ada transaksi ditemukan</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if($transactions->hasPages())
            <div class="px-4 py-3 border-t border-gray-100">
                {{ $transactions->links() }}
            </div>
        @endif
    </div>

    {{-- ==================== DETAIL MODAL ==================== --}}
    @if($showDetail && $selectedTransaction)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50" wire:click.self="closeDetail">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg mx-4 max-h-[85vh] overflow-y-auto modal-hp max-lg:rounded-none">
                {{-- Header --}}
                <div class="flex items-center justify-between p-6 border-b border-gray-100">
                    <h3 class="text-lg font-bold text-gray-900">Detail Transaksi</h3>
                    <button wire:click="closeDetail" class="p-1 hover:bg-gray-100 rounded-lg transition-colors">
                        <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                {{-- Body --}}
                <div class="p-6 space-y-4">
                    {{-- Transaction Code & Status --}}
                    <div class="flex items-center justify-between">
                        <span class="font-mono text-sm font-bold text-gray-800">{{ $selectedTransaction->code }}</span>
                        @php
                            $sc = match($selectedTransaction->status) {
                                'pending' => ['bg' => 'bg-yellow-100', 'text' => 'text-yellow-700', 'label' => 'Pending'],
                                'success', 'paid' => ['bg' => 'bg-emerald-100', 'text' => 'text-emerald-700', 'label' => 'Paid'],
                                'expired' => ['bg' => 'bg-amber-200', 'text' => 'text-amber-800', 'label' => 'Expired'],
                                'failed' => ['bg' => 'bg-gray-100', 'text' => 'text-gray-700', 'label' => 'Gagal'],
                                'cancelled' => ['bg' => 'bg-gray-100', 'text' => 'text-gray-700', 'label' => 'Dibatalkan'],
                                default => ['bg' => 'bg-gray-100', 'text' => 'text-gray-700', 'label' => ucfirst($selectedTransaction->status)],
                            };
                        @endphp
                        <span class="px-3 py-1 rounded-full text-xs font-bold {{ $sc['bg'] }} {{ $sc['text'] }}">{{ $sc['label'] }}</span>
                    </div>

                    {{-- User --}}
                    <div class="bg-gray-50 rounded-xl p-4">
                        <p class="text-xs text-gray-400 uppercase tracking-wide mb-1">Pembeli</p>
                        <p class="font-semibold text-gray-900">{{ $selectedTransaction->user->name ?? '-' }}</p>
                        <p class="text-xs text-gray-500">{{ $selectedTransaction->user->email ?? '' }}</p>
                    </div>

                    {{-- Item --}}
                    <div class="bg-gray-50 rounded-xl p-4">
                        <p class="text-xs text-gray-400 uppercase tracking-wide mb-1">Item</p>
                        @if($selectedTransaction->bundle_id && $selectedTransaction->bundle)
                            <p class="font-semibold text-gray-900">📦 {{ $selectedTransaction->bundle->title }}</p>
                            <div class="mt-2 space-y-1">
                                @foreach($selectedTransaction->bundle->courses as $course)
                                    <p class="text-xs text-gray-500 flex items-center gap-1">
                                        <span class="text-emerald-500">✓</span> {{ $course->title }}
                                    </p>
                                @endforeach
                            </div>
                        @else
                            <p class="font-semibold text-gray-900">{{ $selectedTransaction->course->title ?? '-' }}</p>
                        @endif
                    </div>

                    {{-- Payment Details --}}
                    <div class="bg-gray-50 rounded-xl p-4 space-y-3">
                        <p class="text-xs text-gray-400 uppercase tracking-wide mb-1">Pembayaran</p>

                        @if($selectedTransaction->discount_amount > 0)
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-500">Harga Asli</span>
                                <span class="text-gray-400 line-through">Rp {{ number_format($selectedTransaction->original_amount, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-emerald-600">
                                    Diskon
                                    @if($selectedTransaction->promoCode)
                                        ({{ $selectedTransaction->promoCode->code }})
                                    @endif
                                </span>
                                <span class="text-emerald-600 font-medium">- Rp {{ number_format($selectedTransaction->discount_amount, 0, ',', '.') }}</span>
                            </div>
                        @endif

                        <div class="flex justify-between text-sm border-t border-gray-200 pt-2">
                            <span class="font-bold text-gray-900">Total Dibayar</span>
                            <span class="font-bold text-indigo-600 text-lg">Rp {{ number_format($selectedTransaction->amount, 0, ',', '.') }}</span>
                        </div>

                        <div class="flex justify-between text-sm">
                            <span class="text-gray-500">Metode</span>
                            <span class="text-gray-700 font-medium">{{ ucfirst(str_replace('_', ' ', $selectedTransaction->payment_type ?? 'Belum dipilih')) }}</span>
                        </div>
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-500">Tanggal</span>
                            <span class="text-gray-700">{{ $selectedTransaction->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }}</span>
                        </div>
                        @if($selectedTransaction->updated_at != $selectedTransaction->created_at)
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-500">Terakhir Diperbarui</span>
                                <span class="text-gray-700">{{ $selectedTransaction->updated_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }}</span>
                            </div>
                        @endif
                    </div>

                    {{-- Perlu tinjauan (D3) --}}
                    @if($selectedTransaction->needs_review_at)
                        <div class="bg-red-50 border border-red-200 rounded-xl p-4 space-y-2">
                            <p class="text-xs text-red-600 uppercase tracking-wide font-bold">⚠️ Perlu tinjauan sejak {{ $selectedTransaction->needs_review_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }}</p>
                            <p class="text-sm text-red-800" style="white-space: pre-line">{{ $selectedTransaction->needs_review_note }}</p>
                            <p class="text-xs text-red-700">Akses tidak diberikan otomatis. Periksa dasbor Midtrans, putuskan (beri akses lewat Ubah Status, atau kembalikan dana di Midtrans), lalu tandai selesai.</p>
                            <button wire:click="resolveReview({{ $selectedTransaction->id }})"
                                wire:confirm="Tandai transaksi {{ $selectedTransaction->code }} sudah selesai ditinjau?"
                                class="px-3 py-1.5 bg-red-600 text-white rounded-lg text-xs font-semibold hover:bg-red-700 transition-colors">
                                Tandai selesai ditinjau
                            </button>
                        </div>
                    @elseif($selectedTransaction->needs_review_note)
                        <div class="bg-gray-50 rounded-xl p-4">
                            <p class="text-xs text-gray-400 uppercase tracking-wide mb-1">Catatan tinjauan (selesai)</p>
                            <p class="text-xs text-gray-600" style="white-space: pre-line">{{ $selectedTransaction->needs_review_note }}</p>
                        </div>
                    @endif

                    {{-- Riwayat kode (D3): setiap kode/order_id Midtrans yang pernah dipakai transaksi ini --}}
                    @if($selectedTransaction->codes->isNotEmpty())
                        <div class="bg-gray-50 rounded-xl p-4 space-y-2">
                            <p class="text-xs text-gray-400 uppercase tracking-wide mb-1">Riwayat kode (order_id Midtrans)</p>
                            @foreach($selectedTransaction->codes->sortBy('id') as $codeRow)
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <span class="font-mono text-gray-700 break-all">{{ $codeRow->code }}</span>
                                    <span class="flex items-center gap-1 flex-shrink-0">
                                        <span class="text-gray-500">Rp {{ number_format($codeRow->amount, 0, ',', '.') }}</span>
                                        @if($codeRow->code === $selectedTransaction->code)
                                            <span class="px-1.5 py-0.5 bg-indigo-50 text-indigo-600 rounded font-semibold">aktif</span>
                                        @endif
                                        @if($codeRow->settled_outcome === 'applied')
                                            <span class="px-1.5 py-0.5 bg-emerald-50 text-emerald-700 rounded font-semibold">melunasi</span>
                                        @elseif($codeRow->settled_outcome === 'duplicate')
                                            <span class="px-1.5 py-0.5 bg-red-50 text-red-700 rounded font-semibold">lunas ganda</span>
                                        @elseif($codeRow->settled_outcome === 'mismatch')
                                            <span class="px-1.5 py-0.5 bg-red-50 text-red-700 rounded font-semibold">nominal beda</span>
                                        @endif
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- Footer --}}
                <div class="flex justify-end gap-2 p-6 border-t border-gray-100 modal-hp-foot">
                    <button wire:click="closeDetail" class="px-4 py-2 bg-gray-100 text-gray-700 rounded-lg text-sm hover:bg-gray-200 transition-colors font-medium">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ==================== STATUS MODAL ==================== --}}
    @if($showStatusModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50" wire:click.self="closeStatusModal">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md mx-4 modal-hp max-lg:rounded-none">
                {{-- Header --}}
                <div class="flex items-center justify-between p-6 border-b border-gray-100">
                    <h3 class="text-lg font-bold text-gray-900">Ubah Status Transaksi</h3>
                    <button wire:click="closeStatusModal" class="p-1 hover:bg-gray-100 rounded-lg transition-colors">
                        <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                {{-- Body --}}
                <div class="p-6 space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Status Baru</label>
                        <select wire:model="newStatus"
                            class="w-full px-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none">
                            <option value="pending">⏳ Pending</option>
                            <option value="paid">✅ Lunas (akan otomatis enroll user)</option>
                            <option value="expired">⏰ Expired</option>
                            <option value="failed">❌ Gagal</option>
                            <option value="cancelled">🚫 Dibatalkan</option>
                        </select>
                        @error('newStatus') <span class="text-xs text-red-500 mt-1">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Catatan (opsional)</label>
                        <textarea wire:model="statusNote" rows="2"
                            class="w-full px-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none resize-none"
                            placeholder="Alasan perubahan status..."></textarea>
                    </div>

                    @if($statusTransactionNeedsReview)
                        <div class="p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">
                            Transaksi ini bertanda <strong>perlu tinjauan</strong>. Mengubah status tidak melepas tandanya; setelah memutuskan, buka Detail lalu klik "Tandai selesai ditinjau".
                        </div>
                    @endif

                    @if(in_array($newStatus, ['paid', 'success'], true))
                        <div class="p-3 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-700 flex items-start gap-2">
                            <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/>
                            </svg>
                            <span><strong>Perhatian:</strong> Mengubah status ke Sukses akan otomatis mendaftarkan user ke kursus/bundle.</span>
                        </div>
                    @endif
                </div>

                {{-- Footer --}}
                <div class="flex justify-end gap-2 p-6 border-t border-gray-100 modal-hp-foot">
                    <button wire:click="closeStatusModal" class="px-4 py-2 bg-gray-100 text-gray-700 rounded-lg text-sm hover:bg-gray-200 transition-colors font-medium">
                        Batal
                    </button>
                    <button wire:click="updateStatus" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm hover:bg-indigo-700 transition-colors font-medium">
                        Simpan Perubahan
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
