<div class="py-6" data-fms-outbox>
    {{-- L-1/L-7: outbox penjualan LMS ke FMS. Daftar ini HANYA BACA (tanpa tombol atau form), hanya admin. Tindakan ada di halaman Rincian tiap baris.
         Tanpa data pembeli: yang tampil hanya kode transaksi dan kolom outbox. --}}
    <div class="mb-6">
        <h1 class="text-base font-bold text-gray-900">Outbox FMS</h1>
        <p class="text-sm text-gray-500 mt-1">Antrean penjualan checkout LMS yang dikirim ke sistem keuangan (FMS). Daftar ini hanya untuk dibaca; baris yang perlu ditinjau ditindak admin dan finance lewat tautan Rincian di tiap baris.</p>
    </div>

    @if ($tableMissing)
        <div class="mb-4 p-4 bg-amber-50 border border-amber-200 text-amber-800 rounded-xl text-sm" data-table-missing>
            <strong>Tabel outbox belum ada.</strong> Jalankan <code>php artisan migrate</code> (lihat docs/paket-fms/L1-L6-OUTBOX-FMS.md, urutan deploy). Sebelum itu pelunasan tetap berjalan, tetapi penjualan tidak tercatat di outbox.
        </div>
    @else
        {{-- Keadaan pengiriman --}}
        <div class="mb-4 p-4 rounded-xl border text-sm {{ $syncEnabled ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-gray-50 border-gray-200 text-gray-700' }}" data-sync-state>
            @if ($syncEnabled)
                <strong>Pengiriman ke FMS menyala</strong> (FMS_SYNC_ENABLED). Perintah <code>fms:send-outbox</code> dijalankan cron tiap menit.
            @else
                <strong>Pengiriman ke FMS MATI</strong> (FMS_SYNC_ENABLED=false). Outbox tetap terisi saat transaksi lunas, tetapi tidak ada yang dikirim.
            @endif
            <ul class="mt-2 space-y-1">
                @forelse ($targetStates as $state)
                    <li data-target-state="{{ $state['name'] }}">
                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold {{ $state['tone'] === 'emerald' ? 'bg-emerald-100 text-emerald-700' : ($state['tone'] === 'amber' ? 'bg-amber-100 text-amber-700' : ($state['tone'] === 'red' ? 'bg-red-100 text-red-700' : 'bg-gray-100 text-gray-700')) }}">{{ $state['name'] }}</span>
                        {{ $state['state'] }}
                    </li>
                @empty
                    <li>Tidak ada target yang dikonfigurasi (FMS_SYNC_TARGETS).</li>
                @endforelse
            </ul>
            <p class="mt-2 text-xs text-gray-500" data-last-attempt>
                Percobaan kirim terakhir:
                {{ $lastAttemptAt ? \Illuminate\Support\Carbon::parse($lastAttemptAt)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') . ' WIB' : 'belum pernah' }}
            </p>
        </div>

        @unless ($hasL7)
            <div class="mb-4 p-4 bg-amber-50 border border-amber-200 text-amber-800 rounded-xl text-sm" data-l7-missing>
                <strong>Migrasi L-7 belum dijalankan; tindakan dinonaktifkan.</strong> Jalankan <code>php artisan migrate</code> (lihat docs/paket-fms/L1-L6-OUTBOX-FMS.md). Daftar tetap tampil dengan kolom yang ada.
            </div>
        @endunless

        {{-- L-7b: target ditahan karena FMS menolak kredensialnya. L-7c: atau karena URL target salah (404, 405, 3xx); sebabnya ditandai data-hold-cause
             dan teksnya tetap buatan LMS. Tautan biasa ke baris penanda (tanpa tombol: daftar ini hanya baca). --}}
        @foreach ($holds as $hold)
            <div class="mb-4 p-4 bg-red-50 border border-red-200 text-red-800 rounded-xl text-sm" data-hold="{{ $hold->target }}" data-hold-cause="{{ $hold->cause }}" @if ($hold->mixedCauses()) data-hold-causes="{{ implode(',', $hold->allCauses()) }}" @endif @if ($hold->markers > 1) data-hold-markers="{{ $hold->markers }}" @endif>
                @if ($hold->cause === \App\Services\Fms\FmsTargetHold::CAUSE_URL)
                    <strong>Target {{ $hold->target }} ditahan.</strong> URL target tidak ditemukan atau ditolak FMS ({{ $hold->describe() }}); {{ number_format($hold->pending, 0, ',', '.') }} baris menunggu tidak dikirim. Periksa URL target di <code>.env</code>: penahanan lepas otomatis begitu URL, Key ID, atau rahasia target berubah, atau baris penanda dicoba lagi.
                @else
                    <strong>Target {{ $hold->target }} ditahan.</strong> FMS menolak kredensial ({{ $hold->describe() }}); {{ number_format($hold->pending, 0, ',', '.') }} baris menunggu tidak dikirim sampai URL, Key ID, atau rahasia target di <code>.env</code> berubah (lepas otomatis), atau baris penanda dicoba lagi.
                @endif
                <a href="{{ route('admin.fms-outbox.show', $hold->outboxId) }}" data-hold-link class="font-semibold underline hover:underline">Buka baris penanda</a>
                @if ($hold->mixedCauses())
                    <span class="block mt-1 text-xs" data-hold-mixed>{{ $hold->mixedNote() }}</span>
                @endif
                @if ($hold->markers > 1)
                    <span class="block mt-1 text-xs">Ada {{ $hold->markers }} baris penanda aktif pada target ini (dua eksekusi yang tumpang tindih sama-sama ditolak FMS); tautan menuju yang tertua. Coba lagi pada salah satunya mengembalikan semuanya sekaligus.</span>
                @endif
            </div>
        @endforeach

        @if ($overdue > 0)
            <div class="mb-4 p-4 bg-amber-50 border border-amber-200 text-amber-800 rounded-xl text-sm" data-overdue>
                <strong>{{ number_format($overdue) }} baris menunggu sudah lewat jadwal lebih dari {{ $overdueMinutes }} menit.</strong> Periksa cron <code>fms:send-outbox</code> dan <code>~/fms-outbox.log</code>.
            </div>
        @endif

        {{-- Hitungan per status dan per target --}}
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4 mb-6">
            @foreach ([
                \App\Models\FmsOutbox::STATUS_PENDING => ['Menunggu', 'border-yellow-100', 'text-yellow-500', 'text-yellow-600'],
                \App\Models\FmsOutbox::STATUS_FAILED => ['Gagal', 'border-red-200', 'text-red-600', 'text-red-700'],
                \App\Models\FmsOutbox::STATUS_NEEDS_REVIEW => ['Perlu ditinjau', 'border-amber-200', 'text-amber-600', 'text-amber-700'],
                \App\Models\FmsOutbox::STATUS_SENT => ['Terkirim', 'border-emerald-100', 'text-emerald-500', 'text-emerald-600'],
                \App\Models\FmsOutbox::STATUS_CLOSED => ['Ditutup', 'border-gray-200', 'text-gray-500', 'text-gray-700'],
            ] as $status => [$label, $border, $labelColor, $numberColor])
                @php $perTarget = $matrix[$status] ?? []; @endphp
                <div class="bg-white rounded-xl border {{ $border }} p-4 shadow-sm" data-stat="{{ $status }}">
                    <p class="text-xs {{ $labelColor }} uppercase tracking-wide">{{ $label }}</p>
                    <p class="text-2xl font-bold {{ $numberColor }} mt-1" data-stat-total>{{ number_format(array_sum($perTarget)) }}</p>
                    <ul class="mt-2 text-xs text-gray-500 space-y-0.5">
                        @foreach ($targets as $target)
                            <li data-stat-target="{{ $target }}">{{ $target }}: {{ number_format($perTarget[$target] ?? 0) }}</li>
                        @endforeach
                        @if ($status === \App\Models\FmsOutbox::STATUS_NEEDS_REVIEW)
                            <li data-stat-target="{{ $reviewTarget }}">tinjauan internal (tidak dikirim): {{ number_format($perTarget[$reviewTarget] ?? 0) }}</li>
                        @endif
                    </ul>
                </div>
            @endforeach
        </div>

        {{-- Filter --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 mb-6">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                <input wire:model.live.debounce.400ms="search" type="text" maxlength="100" placeholder="Cari kode transaksi atau kode yang dibayar"
                    class="w-full px-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none">
                <select wire:model.live="statusFilter" data-status-filter class="px-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}">{{ str_replace('_', ' ', $status) }}</option>
                    @endforeach
                </select>
                <select wire:model.live="targetFilter" data-target-filter class="px-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none">
                    <option value="">Semua target</option>
                    @foreach ($targets as $target)
                        <option value="{{ $target }}">{{ $target }}</option>
                    @endforeach
                    <option value="{{ $reviewTarget }}">tinjauan internal (tidak dikirim)</option>
                </select>
                <select wire:model.live="reasonFilter" data-reason-filter class="px-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none">
                    <option value="">Semua alasan</option>
                    @foreach ($reasons as $reason)
                        <option value="{{ $reason }}">{{ $reason }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        {{-- Daftar --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-100">
                            <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide max-lg:sticky max-lg:left-0 max-lg:z-[1] max-lg:shadow-[2px_0_4px_-2px_rgba(0,0,0,0.15)] max-lg:px-3 max-lg:bg-gray-50">Transaksi</th>
                            <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Target</th>
                            <th class="text-center px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Status</th>
                            <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Alasan</th>
                            <th class="text-right px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Nominal</th>
                            <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Kode dibayar</th>
                            <th class="text-right px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Percobaan</th>
                            <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Jadwal berikut (WIB)</th>
                            <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Galat terakhir</th>
                            <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Rincian</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @forelse ($rows as $row)
                            <tr class="align-top hover:bg-gray-50/50" wire:key="fms-outbox-{{ $row->id }}" data-row data-kind="{{ $row->kind }}" data-status="{{ $row->status }}">
                                <td class="px-4 py-3 max-lg:sticky max-lg:left-0 max-lg:z-[1] max-lg:shadow-[2px_0_4px_-2px_rgba(0,0,0,0.15)] max-lg:px-3 max-lg:bg-white">
                                    <span class="font-mono text-xs font-semibold text-gray-800">{{ $row->transaction?->code ?? ('#' . $row->transaction_id . ' (tidak ada)') }}</span>
                                </td>
                                <td class="px-4 py-3 text-gray-800">
                                    @if ($row->kind === \App\Models\FmsOutbox::KIND_REVIEW)
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-700" data-not-sent>Tidak dikirim</span>
                                        <span class="block text-[11px] text-gray-400 mt-0.5">entri tinjauan internal</span>
                                    @else
                                        {{ $row->target }}
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-center">
                                    @php
                                        $tone = match ($row->status) {
                                            \App\Models\FmsOutbox::STATUS_PENDING => 'bg-yellow-100 text-yellow-700',
                                            \App\Models\FmsOutbox::STATUS_SENT => 'bg-emerald-100 text-emerald-700',
                                            \App\Models\FmsOutbox::STATUS_FAILED => 'bg-red-100 text-red-700',
                                            \App\Models\FmsOutbox::STATUS_CLOSED => 'bg-gray-200 text-gray-700',
                                            default => 'bg-amber-200 text-amber-800',
                                        };
                                        $wib = fn ($moment) => $moment ? \Illuminate\Support\Carbon::parse($moment)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') . ' WIB' : null;
                                    @endphp
                                    <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $tone }}">{{ str_replace('_', ' ', $row->status) }}</span>
                                    @if ($row->receipt_number)
                                        <span class="block text-[11px] text-gray-500 mt-1">Kwitansi {{ $row->receipt_number }}</span>
                                    @endif

                                    {{-- L-7: lencana. Hanya bila migrasi L-7 sudah jalan (kolomnya dipilih di komponen). --}}
                                    @if ($hasL7)
                                        @if ($row->ditandai_setelah_kirim_at)
                                            <span class="block text-[11px] text-amber-700 mt-1 text-left" data-badge="after-send">
                                                Ditandai D3 sesudah terkirim {{ $wib($row->ditandai_setelah_kirim_at) }}
                                                @if ($row->ditandai_setelah_kirim_catatan)
                                                    <span class="block text-gray-500 whitespace-pre-line break-words" data-badge-note>{{ \Illuminate\Support\Str::limit($row->ditandai_setelah_kirim_catatan, 300) }}</span>
                                                @endif
                                            </span>
                                        @endif
                                        @if ($row->ditutup_at)
                                            <span class="block text-[11px] text-gray-500 mt-1 text-left" data-badge="closed">Ditutup {{ $wib($row->ditutup_at) }}</span>
                                        @endif
                                        @if ($row->percobaan_manual > 0)
                                            <span class="block text-[11px] text-indigo-700 mt-1 text-left" data-badge="manual-resend">Dikirim ulang manual r{{ (int) $row->percobaan_manual }}</span>
                                        @endif
                                        @if ($row->dilepas_at)
                                            <span class="block text-[11px] text-indigo-700 mt-1 text-left" data-badge="released">Dilepas {{ $wib($row->dilepas_at) }}</span>
                                        @endif
                                        @if ($row->pii_purged_at)
                                            <span class="block text-[11px] text-gray-500 mt-1 text-left" data-badge="purged">Dibersihkan K-U2 {{ $wib($row->pii_purged_at) }}</span>
                                        @endif
                                        @if ($row->catatan_backfill)
                                            <span class="block text-[11px] text-gray-500 mt-1 text-left whitespace-pre-line break-words" data-badge="backfill">{{ \Illuminate\Support\Str::limit($row->catatan_backfill, 200) }}</span>
                                        @endif
                                    @endif
                                </td>
                                <td class="px-4 py-3 max-w-[320px]">
                                    @if ($row->alasan_kode)
                                        <p class="font-mono text-xs font-semibold text-gray-800">{{ $row->alasan_kode }}</p>
                                    @endif
                                    @if ($row->alasan_catatan)
                                        <p class="mt-1 text-xs text-gray-500 whitespace-pre-line break-words">{{ \Illuminate\Support\Str::limit($row->alasan_catatan, 300) }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right font-semibold text-gray-900 whitespace-nowrap">Rp {{ number_format($row->gross_amount, 0, ',', '.') }}</td>
                                <td class="px-4 py-3"><span class="font-mono text-xs text-gray-700 break-all">{{ $row->order_id }}</span></td>
                                <td class="px-4 py-3 text-right text-gray-700">{{ number_format($row->attempts) }}</td>
                                <td class="px-4 py-3 whitespace-nowrap text-xs text-gray-600">
                                    {{ $row->next_attempt_at ? $row->next_attempt_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') : '-' }}
                                </td>
                                <td class="px-4 py-3 max-w-[320px]">
                                    @if ($row->last_http_status || $row->last_reason || $row->last_error)
                                        <p class="text-xs text-gray-700 break-words">
                                            @if ($row->last_http_status) HTTP {{ $row->last_http_status }} @endif
                                            @if ($row->last_reason) <span class="font-mono">{{ $row->last_reason }}</span> @endif
                                        </p>
                                        @if ($row->last_error)
                                            <p class="text-xs text-gray-500 break-words">{{ $row->last_error }}</p>
                                        @endif
                                    @else
                                        <span class="text-xs text-gray-400">-</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <a href="{{ route('admin.fms-outbox.show', $row->id) }}" data-detail-link class="text-xs font-semibold text-indigo-600 hover:text-indigo-800 hover:underline">Rincian</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="px-4 py-10 text-center text-gray-500" data-empty>Belum ada baris outbox.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($rows->hasPages())
                <div class="px-4 py-3 border-t border-gray-100">{{ $rows->links() }}</div>
            @endif
        </div>
    @endif
</div>
