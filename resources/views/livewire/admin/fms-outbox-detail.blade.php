<div class="py-6" data-fms-outbox-detail>
    {{-- L-7: rincian satu baris outbox FMS dan tindakan admin. Hanya admin. Tanpa data pembeli: tidak ada nama, email, nama perusahaan, NPWP, atau kunci/URL target. Semua keluaran di-escape. --}}
    <div class="mb-6">
        <a href="{{ route('admin.fms-outbox.index') }}" class="text-xs font-semibold text-indigo-600 hover:text-indigo-800 hover:underline" data-back-link>&larr; Kembali ke daftar Outbox FMS</a>
        <h1 class="text-base font-bold text-gray-900 mt-2">Rincian baris outbox FMS #{{ $outboxId }}</h1>
        <p class="text-sm text-gray-500 mt-1">Tinjau baris ini, lalu tindak dengan catatan wajib. Tindakan hanya mengubah status dan jadwal; yang mengirim ke FMS tetap cron <code>fms:send-outbox</code>, dan hanya bila pengiriman menyala.</p>
    </div>

    @if ($tableMissing)
        <div class="mb-4 p-4 bg-amber-50 border border-amber-200 text-amber-800 rounded-xl text-sm" data-table-missing>
            <strong>Tabel outbox belum ada.</strong> Jalankan <code>php artisan migrate</code> (lihat docs/paket-fms/L1-L6-OUTBOX-FMS.md, urutan deploy).
        </div>
    @else
        @php
            $wib = function ($moment) {
                if (! $moment) {
                    return null;
                }
                try {
                    return \Illuminate\Support\Carbon::parse($moment)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') . ' WIB';
                } catch (\Throwable) {
                    return (string) $moment;
                }
            };
            $tone = match ($row->status) {
                \App\Models\FmsOutbox::STATUS_PENDING => 'bg-yellow-100 text-yellow-700',
                \App\Models\FmsOutbox::STATUS_SENT => 'bg-emerald-100 text-emerald-700',
                \App\Models\FmsOutbox::STATUS_FAILED => 'bg-red-100 text-red-700',
                \App\Models\FmsOutbox::STATUS_CLOSED => 'bg-gray-200 text-gray-700',
                default => 'bg-amber-200 text-amber-800',
            };
        @endphp

        @unless ($hasL7)
            <div class="mb-4 p-4 bg-amber-50 border border-amber-200 text-amber-800 rounded-xl text-sm" data-l7-missing>
                <strong>Migrasi L-7 belum dijalankan; tindakan dinonaktifkan.</strong> Jalankan <code>php artisan migrate</code> (lihat docs/paket-fms/L1-L6-OUTBOX-FMS.md). Rincian tetap tampil.
            </div>
        @endunless

        @if (! $syncEnabled)
            <div class="mb-4 p-3 bg-gray-50 border border-gray-200 text-gray-700 rounded-xl text-xs" data-sync-off>
                Pengiriman ke FMS sedang MATI (FMS_SYNC_ENABLED=false). Tindakan tetap tercatat, tetapi tidak ada yang dikirim sebelum pengiriman dinyalakan.
            </div>
        @endif

        {{-- Hasil tindakan terakhir (dari layanan; tanpa data pembeli) --}}
        @if ($pesan !== '')
            <div class="mb-4 p-4 rounded-xl border text-sm {{ $pesanOk ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-800' }}" role="status" data-action-message data-action-ok="{{ $pesanOk ? '1' : '0' }}" data-action-code="{{ $pesanKode }}">{{ $pesan }}</div>
        @endif

        {{-- Ringkasan baris --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 mb-6" data-section="row">
            <div class="flex flex-wrap items-center gap-2 mb-4">
                <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $tone }}" data-status="{{ $row->status }}">{{ str_replace('_', ' ', $row->status) }}</span>
                @if ($row->kind === \App\Models\FmsOutbox::KIND_REVIEW)
                    <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-700" data-not-sent>Tidak dikirim</span>
                    <span class="text-xs text-gray-500">entri tinjauan internal</span>
                @else
                    <span class="text-xs text-gray-500">penjualan yang dikirim ke FMS</span>
                @endif
            </div>

            <dl class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Transaksi</dt>
                    <dd class="font-mono text-xs font-semibold text-gray-800" data-field="transaction">{{ $row->transaction?->code ?? ('#' . $row->transaction_id . ' (tidak ada)') }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Target</dt>
                    <dd class="text-gray-800" data-field="target">{{ $row->kind === \App\Models\FmsOutbox::KIND_REVIEW ? 'tidak dikirim ke target mana pun' : $row->target }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Nominal</dt>
                    <dd class="font-semibold text-gray-900" data-field="amount">Rp {{ number_format($row->gross_amount, 0, ',', '.') }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Kode dibayar</dt>
                    <dd class="font-mono text-xs text-gray-700 break-all" data-field="order-id">{{ $row->order_id }}</dd>
                </div>
                <div class="md:col-span-2">
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Alasan</dt>
                    <dd data-field="reason">
                        @if ($row->alasan_kode)
                            <span class="font-mono text-xs font-semibold text-gray-800">{{ $row->alasan_kode }}</span>
                        @else
                            <span class="text-xs text-gray-400">-</span>
                        @endif
                        @if ($row->alasan_catatan)
                            <span class="block mt-1 text-xs text-gray-600 whitespace-pre-line break-words">{{ $row->alasan_catatan }}</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Percobaan otomatis</dt>
                    <dd class="text-gray-800" data-field="attempts">{{ number_format($row->attempts) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Kunci Idempotency saat ini</dt>
                    <dd class="font-mono text-xs text-gray-800" data-field="idempotency-key">{{ $idempotencyKey }}</dd>
                    @if ($hasL7)
                        <dd class="text-[11px] text-gray-500" data-field="manual-attempts">Percobaan manual: {{ (int) $row->percobaan_manual }}</dd>
                    @endif
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Jadwal berikut</dt>
                    <dd class="text-gray-800" data-field="next-attempt">{{ $wib($row->next_attempt_at) ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Percobaan kirim terakhir</dt>
                    <dd class="text-gray-800" data-field="last-attempt">{{ $wib($row->last_attempt_at) ?? 'belum pernah' }}</dd>
                </div>
                <div class="md:col-span-2">
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Galat terakhir</dt>
                    <dd data-field="last-error">
                        @if ($row->last_http_status || $row->last_reason || $row->last_error)
                            <span class="text-xs text-gray-700 break-words">
                                @if ($row->last_http_status) HTTP {{ $row->last_http_status }} @endif
                                @if ($row->last_reason) <span class="font-mono">{{ $row->last_reason }}</span> @endif
                            </span>
                            @if ($row->last_error)
                                <span class="block text-xs text-gray-500 break-words">{{ $row->last_error }}</span>
                            @endif
                        @else
                            <span class="text-xs text-gray-400">-</span>
                        @endif
                    </dd>
                </div>
                @if ($row->receipt_number)
                    <div>
                        <dt class="text-xs text-gray-500 uppercase tracking-wide">Nomor kwitansi</dt>
                        <dd class="font-mono text-xs text-gray-800" data-field="receipt">{{ $row->receipt_number }}</dd>
                        <dd class="text-[11px] text-gray-500">Terkirim {{ $wib($row->sent_at) ?? '-' }}</dd>
                    </div>
                @endif
            </dl>

            {{-- Jejak L-7: tanda D3 sesudah terkirim, dilepas, ditutup, dibersihkan, backfill --}}
            @if ($hasL7)
                <div class="mt-4 pt-4 border-t border-gray-100 space-y-1 text-xs text-gray-600" data-section="trail">
                    @if ($row->ditandai_setelah_kirim_at)
                        <p class="text-amber-700" data-trail="after-send">
                            <strong>Ditandai D3 sesudah terkirim</strong> {{ $wib($row->ditandai_setelah_kirim_at) }}. Status dan kwitansi tidak berubah; finance perlu menindaklanjuti (mis. refund).
                            @if ($row->ditandai_setelah_kirim_catatan)
                                <span class="block text-gray-600 whitespace-pre-line break-words">{{ $row->ditandai_setelah_kirim_catatan }}</span>
                            @endif
                        </p>
                    @endif
                    @if ($row->dilepas_at)
                        <p data-trail="released">Dilepas {{ $wib($row->dilepas_at) }}@if ($row->alasan_disetujui); alasan yang disetujui: <span class="font-mono">{{ $row->alasan_disetujui }}</span>@endif.</p>
                    @endif
                    @if ($row->ditutup_at)
                        <p data-trail="closed">Ditutup tanpa kwitansi {{ $wib($row->ditutup_at) }}.</p>
                    @endif
                    @if ($row->pii_purged_at)
                        <p data-trail="purged">Nama pembeli, email pembeli, nama perusahaan, dan NPWP di payload dibersihkan {{ $wib($row->pii_purged_at) }} (retensi K-U2). Baris ini final.</p>
                    @endif
                    @if ($row->catatan_backfill)
                        <p class="whitespace-pre-line break-words" data-trail="backfill">Catatan backfill: {{ $row->catatan_backfill }}</p>
                    @endif
                    @if ($row->finance_notified_at)
                        <p data-trail="notified">Finance sudah diberi ringkasan {{ $wib($row->finance_notified_at) }}.</p>
                    @endif
                </div>
            @endif
        </div>

        {{-- Ringkasan isi payload (tanpa data pembeli) --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 mb-6" data-section="payload">
            <h2 class="text-sm font-bold text-gray-900 mb-1">{{ ($summary['final'] ?? false) ? 'Isi payload' : 'Isi yang akan dikirim' }}</h2>
            <p class="text-xs text-gray-500 mb-3">Ringkasan tanpa data pembeli. Nama, email, nama perusahaan, dan NPWP tidak ditampilkan di halaman ini.</p>
            @if ($summary['purged'] ?? false)
                <p class="text-xs text-gray-600 bg-gray-50 border border-gray-200 rounded-lg p-3 mb-3" data-payload-purged>Nama pembeli, email pembeli, nama perusahaan, dan NPWP di payload sudah dikosongkan (retensi K-U2). Hash payload dipertahankan sebagai bukti isi yang dulu dikirim, jadi tidak lagi cocok dengan isi tersimpan; itu disengaja dan bukan kerusakan.</p>
            @endif

            @if ($summary === null || $summary['items'] === [])
                <p class="text-xs text-amber-700" data-payload-empty>Payload kosong atau tidak terbaca.</p>
            @else
                @if ($summary['paid_at'])
                    <p class="text-xs text-gray-600 mb-2" data-payload-paid-at>Dibayar {{ $wib($summary['paid_at']) }}</p>
                @endif
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="bg-gray-50 border-b border-gray-100">
                                <th class="text-left px-3 py-2 font-semibold text-gray-500 uppercase tracking-wide">Kode produk</th>
                                <th class="text-left px-3 py-2 font-semibold text-gray-500 uppercase tracking-wide">Kursus</th>
                                <th class="text-left px-3 py-2 font-semibold text-gray-500 uppercase tracking-wide">Akses mulai</th>
                                <th class="text-left px-3 py-2 font-semibold text-gray-500 uppercase tracking-wide">Akses berakhir</th>
                                <th class="text-right px-3 py-2 font-semibold text-gray-500 uppercase tracking-wide">Nilai bersih</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            @foreach ($summary['items'] as $item)
                                <tr data-payload-item>
                                    <td class="px-3 py-2 font-mono">
                                        @if ($item['product_code'] === '')
                                            <span class="text-red-600">(kosong)</span>
                                        @else
                                            {{ $item['product_code'] }}
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-gray-700 break-words">{{ $item['title'] }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        @if ($item['access_start'] === '')
                                            <span class="text-red-600">(kosong)</span>
                                        @else
                                            {{ $wib($item['access_start']) }}
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        @if ($item['access_end'] === '')
                                            <span class="text-red-600">(kosong)</span>
                                        @else
                                            {{ $wib($item['access_end']) }}
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap">{{ $item['net_amount'] === null ? '-' : 'Rp ' . number_format($item['net_amount'], 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($summary !== null && $summary['problems'] !== [])
                <div class="mt-3 text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg p-3" data-payload-problems>
                    <strong>Payload belum lengkap:</strong>
                    <ul class="list-disc ml-4 mt-1">
                        @foreach ($summary['problems'] as $problem)
                            <li>{{ $problem }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        {{-- L-8 email: status email konfirmasi dan kwitansi + "Kirim ulang email" (komponen anak; kosong bila transaksi tidak punya baris email) --}}
        @if ($row->kind === \App\Models\FmsOutbox::KIND_SALE)
            <livewire:admin.fms-receipt-email-panel :outbox="$outboxId" :key="'l8-'.$outboxId" />
        @endif

        {{-- Tindakan --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 mb-6" data-section="actions">
            <h2 class="text-sm font-bold text-gray-900 mb-1">Tindakan</h2>

            {{-- L-7b: baris ini penanda penahanan target (FMS menolak kredensial). Tanpa URL, Key ID, rahasia, atau sidik jari. --}}
            @if ($holdState === 'aktif')
                <div class="mb-3 p-3 bg-red-50 border border-red-200 text-red-800 rounded-xl text-xs" data-hold-notice="aktif" data-hold-cause="{{ $holdCause }}">
                    @if ($holdCause === \App\Services\Fms\FmsTargetHold::CAUSE_URL)
                        <strong>Baris ini penanda penahanan target {{ $row->target }}.</strong> URL target tidak ditemukan atau ditolak FMS (HTTP {{ $row->last_http_status }}); selama URL, Key ID, dan rahasia target di <code>.env</code> tidak berubah, baris lain target ini tetap menunggu dan tidak dikirim. Perbaiki URL target di <code>.env</code>: penahanan lepas otomatis. Bila URL sudah benar dan perbaikan ada di sisi FMS, pilih Coba lagi: baris ini dikirim sebagai percobaan (diterima = penahanan lepas dan antrean mengalir; ditolak lagi = target tetap ditahan). Tutup tanpa kwitansi juga melepas penahanan, tetapi hanya bila penjualan ini memang tidak akan dikirim.
                    @else
                        <strong>Baris ini penanda penahanan target {{ $row->target }}.</strong> FMS menolak kredensial target ini; selama URL, Key ID, dan rahasia target di <code>.env</code> tidak berubah, baris lain target ini tetap menunggu dan tidak dikirim. Perbaikan di <code>.env</code> melepas penahanan otomatis. Bila perbaikan ada di sisi FMS, pilih Coba lagi: baris ini dikirim sebagai percobaan (diterima = penahanan lepas dan antrean mengalir; ditolak lagi = target tetap ditahan). Tutup tanpa kwitansi juga melepas penahanan, tetapi hanya bila penjualan ini memang tidak akan dikirim.
                    @endif
                    @if ($holdMixedNote !== '')
                        <span class="block mt-1" data-hold-mixed>{{ $holdMixedNote }}</span>
                    @endif
                    @if ($otherMarkers > 0)
                        <span class="block mt-1" data-hold-others="{{ $otherMarkers }}">Ada {{ $otherMarkers }} baris penanda lain pada target ini (dua eksekusi yang tumpang tindih sama-sama ditolak FMS). Coba lagi mengembalikan semuanya sekaligus; Tutup hanya menutup baris ini, jadi target tetap ditahan oleh penanda yang lain.</span>
                    @endif
                </div>
            @elseif ($holdState === 'basi')
                <div class="mb-3 p-3 bg-gray-50 border border-gray-200 text-gray-700 rounded-xl text-xs" data-hold-notice="basi" data-hold-cause="{{ $holdCause }}">
                    @if ($holdCause === \App\Services\Fms\FmsTargetHold::CAUSE_URL)
                        URL, Key ID, atau rahasia target {{ $row->target }} sudah berubah sejak baris ini gagal (URL target tidak ditemukan atau ditolak FMS), jadi baris ini tidak lagi menahan target. Aman dicoba lagi; bila pengiriman menyala, pengirim mengembalikannya ke antrean otomatis pada eksekusi berikutnya (isi dan kunci Idempotency sama).
                    @else
                        Kredensial target {{ $row->target }} sudah berubah sejak baris ini gagal, jadi baris ini tidak lagi menahan target. Aman dicoba lagi; bila pengiriman menyala, pengirim mengembalikannya ke antrean otomatis pada eksekusi berikutnya (isi dan kunci Idempotency sama).
                    @endif
                </div>
            @elseif ($targetHold !== null)
                <div class="mb-3 p-3 bg-red-50 border border-red-200 text-red-800 rounded-xl text-xs" data-hold-notice="target" data-hold-cause="{{ $targetHold->cause }}">
                    @if ($targetHold->cause === \App\Services\Fms\FmsTargetHold::CAUSE_URL)
                        <strong>Target {{ $row->target }} sedang ditahan.</strong> URL target tidak ditemukan atau ditolak FMS ({{ $targetHold->describe() }}); baris ini tidak dikirim sampai penahanan lepas, juga bila dikembalikan ke antrean. Lepaskan lewat baris penanda
                    @else
                        <strong>Target {{ $row->target }} sedang ditahan.</strong> FMS menolak kredensial target ini ({{ $targetHold->describe() }}); baris ini tidak dikirim sampai penahanan lepas, juga bila dikembalikan ke antrean. Lepaskan lewat baris penanda
                    @endif
                    <a href="{{ route('admin.fms-outbox.show', $targetHold->outboxId) }}" data-hold-link class="font-semibold underline">#{{ $targetHold->outboxId }}</a>
                    (Coba lagi atau Tutup), atau perbaiki URL, Key ID, atau rahasia target di <code>.env</code>.
                    @if ($targetHold->mixedCauses())
                        <span class="block mt-1" data-hold-mixed>{{ $targetHold->mixedNote() }}</span>
                    @endif
                </div>
            @endif

            @if ($actions === [])
                <p class="text-xs text-gray-600" data-no-actions>{{ $noActionReason }}</p>
            @else
                <p class="text-xs text-gray-500 mb-3">Catatan wajib diisi (5 sampai 500 karakter) dan tercatat bersama nama admin dan waktu. <strong>Jangan menulis nama, email, atau NPWP pembeli</strong>; email dan NPWP yang terdeteksi akan disamarkan, tetapi nama tidak dapat dikenali.</p>

                <label for="fms-catatan" class="block text-xs font-semibold text-gray-700 mb-1">Catatan tindakan</label>
                <textarea id="fms-catatan" wire:model="catatan" rows="3" maxlength="500" data-catatan
                    class="w-full px-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none"
                    placeholder="Mis. sudah dicek finance di Admin FMS, nominal sesuai."></textarea>
                @error('catatan')
                    <p class="mt-1 text-xs text-red-600" data-error="catatan">{{ $message }}</p>
                @enderror

                @if ($needsPeriodApproval)
                    <label class="mt-3 flex items-start gap-2 text-xs text-gray-700" data-period-approval>
                        <input type="checkbox" wire:model="setujuiPeriode" class="mt-0.5 rounded border-gray-300">
                        <span>Finance menyetujui periode akses cadangan untuk baris ini (akses mulai = tanggal bayar, berakhir = tanggal bayar + 365 hari). Tanpa centang ini baris tidak dilepas atau dikirim ulang.</span>
                    </label>
                @endif

                {{-- L-7c (catatan audit #55): Tutup dari 'gagal' yang sudah dicoba lebih dari sekali. Tanpa data pembeli: hanya jumlah percobaan dan kunci/ID transaksi. --}}
                @if ($closeWarning && in_array('tutup', $actions, true))
                    <div class="mt-3 p-3 bg-amber-50 border border-amber-200 text-amber-900 rounded-xl text-xs" data-close-warning>
                        <strong>Periksa Admin FMS dulu sebelum menutup.</strong> Baris ini sudah dicoba {{ number_format($row->attempts) }} kali. Bila salah satu percobaan sebelumnya timeout atau dijawab 5xx, FMS mungkin sudah membuat kwitansi walau LMS tidak menerima jawabannya. Cari kunci Idempotency <span class="font-mono">{{ $idempotencyKey }}</span> (atau ID transaksi LMS {{ $row->transaction_id }}) di Admin FMS. Bila kwitansinya ada, jangan Tutup: pakai Coba lagi (kunci sama; FMS memutar ulang jawaban dan nomor kwitansi tercatat).
                    </div>
                @endif

                <div class="mt-4 flex flex-wrap gap-2">
                    @if (in_array('lepas', $actions, true))
                        <button type="button" wire:click="lepas" wire:loading.attr="disabled" wire:target="lepas,tutup,cobaLagi,kirimUlang" data-action="lepas"
                            wire:confirm="Lepas baris ini ke antrean pengiriman?"
                            class="px-4 py-2 text-sm font-semibold rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50">{{ $labels['lepas'] }}</button>
                    @endif
                    @if (in_array('kirim_ulang', $actions, true))
                        <button type="button" wire:click="kirimUlang" wire:loading.attr="disabled" wire:target="lepas,tutup,cobaLagi,kirimUlang" data-action="kirim_ulang"
                            wire:confirm="Kirim ulang baris ini dengan kunci Idempotency baru dan payload dibangun ulang?"
                            class="px-4 py-2 text-sm font-semibold rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50">{{ $labels['kirim_ulang'] }}</button>
                    @endif
                    @if (in_array('coba_lagi', $actions, true))
                        <button type="button" wire:click="cobaLagi" wire:loading.attr="disabled" wire:target="lepas,tutup,cobaLagi,kirimUlang" data-action="coba_lagi"
                            wire:confirm="Kembalikan baris ini ke antrean pengiriman?"
                            class="px-4 py-2 text-sm font-semibold rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50">{{ $labels['coba_lagi'] }}</button>
                    @endif
                    @if (in_array('tutup', $actions, true))
                        <button type="button" wire:click="tutup" wire:loading.attr="disabled" wire:target="lepas,tutup,cobaLagi,kirimUlang" data-action="tutup"
                            wire:confirm="{{ $closeWarning ? 'Periksa Admin FMS dulu: baris ini sudah dicoba '.(int) $row->attempts.' kali dan kwitansi mungkin sudah terbit. Tutup baris ini tanpa kwitansi? Tindakan ini final dan tidak dapat dibuka lagi.' : 'Tutup baris ini tanpa kwitansi? Tindakan ini final dan tidak dapat dibuka lagi.' }}"
                            class="px-4 py-2 text-sm font-semibold rounded-lg bg-white text-gray-700 border border-gray-300 hover:bg-gray-50 disabled:opacity-50">{{ $labels['tutup'] }}</button>
                    @endif
                </div>

                <ul class="mt-4 space-y-1 text-[11px] text-gray-500" data-action-help>
                    @if (in_array('lepas', $actions, true))
                        <li><strong>{{ $labels['lepas'] }}</strong>: baris masuk antrean dan dikirim cron dengan isi beku dan kunci yang sama. Pastikan alasan di atas sudah ditinjau finance.</li>
                    @endif
                    @if (in_array('kirim_ulang', $actions, true))
                        <li><strong>{{ $labels['kirim_ulang'] }}</strong>: payload dibangun ulang dan memakai kunci Idempotency baru <span class="font-mono">{{ $nextManualKey }}</span> (FMS menolak mengulang kunci lama sesudah penolakan).</li>
                    @endif
                    @if (in_array('coba_lagi', $actions, true))
                        <li><strong>{{ $labels['coba_lagi'] }}</strong>: gunakan sesudah konfigurasi FMS diperbaiki; isi dan kunci tidak berubah.</li>
                    @endif
                    @if (in_array('tutup', $actions, true))
                        <li><strong>{{ $labels['tutup'] }}</strong>: selesai ditinjau tanpa kwitansi (mis. uang dikembalikan lewat refund Midtrans oleh finance). Final.</li>
                        @if ($row->status === \App\Models\FmsOutbox::STATUS_FAILED)
                            <li data-help="tutup-gagal"><strong>{{ $labels['tutup'] }}</strong> pada baris gagal berarti penjualan ini TIDAK akan dikirim ke FMS dan tidak punya kwitansi. Pakai hanya bila finance sudah memutuskannya (mis. dicatat manual di FMS, atau uang dikembalikan). Datanya dibersihkan {{ $retentionDays }} hari sesudah ditutup (K-U2). Gunakan Coba lagi bila penjualan ini masih harus dikirim.</li>
                        @endif
                    @endif
                    @if ($row->alasan_kode === \App\Models\FmsOutbox::REASON_FMS_NO_RECEIPT)
                        <li>FMS menjawab tanpa nomor kwitansi: cocokkan dulu di Admin FMS, lalu Tutup. Baris ini tidak dapat dilepas atau dikirim ulang.</li>
                    @endif
                    @if ($row->alasan_kode === \App\Models\FmsOutbox::REASON_FMS_CONFLICT)
                        <li>FMS sudah punya kwitansi untuk transaksi ini dengan isi berbeda (409): cocokkan dulu di Admin FMS, lalu Tutup. Baris ini tidak dapat dilepas atau dikirim ulang.</li>
                    @endif
                    @if ($row->kind === \App\Models\FmsOutbox::KIND_REVIEW)
                        <li>Entri tinjauan internal tidak pernah dikirim ke FMS; hanya dapat ditutup sesudah finance menanganinya.</li>
                    @endif
                </ul>
            @endif

            <p class="mt-4 text-[11px] text-gray-400" data-d3-note>Catatan: tombol "Selesai ditinjau" di halaman Transaksi (D3) tidak melepas atau menutup baris outbox. Admin perlu menindak keduanya.</p>
        </div>

        {{-- Riwayat tindakan --}}
        @if ($hasL7)
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5" data-section="history">
                <h2 class="text-sm font-bold text-gray-900 mb-3">Riwayat tindakan</h2>
                @if ($history->isEmpty())
                    <p class="text-xs text-gray-500" data-history-empty>Belum ada tindakan admin pada baris ini.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs">
                            <thead>
                                <tr class="bg-gray-50 border-b border-gray-100">
                                    <th class="text-left px-3 py-2 font-semibold text-gray-500 uppercase tracking-wide">Waktu (WIB)</th>
                                    <th class="text-left px-3 py-2 font-semibold text-gray-500 uppercase tracking-wide">Admin</th>
                                    <th class="text-left px-3 py-2 font-semibold text-gray-500 uppercase tracking-wide">Tindakan</th>
                                    <th class="text-left px-3 py-2 font-semibold text-gray-500 uppercase tracking-wide">Status</th>
                                    <th class="text-left px-3 py-2 font-semibold text-gray-500 uppercase tracking-wide">Catatan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                @foreach ($history as $entry)
                                    <tr class="align-top" data-history-item data-history-action="{{ $entry->aksi }}">
                                        <td class="px-3 py-2 whitespace-nowrap">{{ $wib($entry->created_at) ?? '-' }}</td>
                                        <td class="px-3 py-2">{{ $entry->admin_name ?? ($entry->aksi === \App\Models\FmsTindakanAdmin::AKSI_LEPAS_OTOMATIS ? \App\Models\FmsTindakanAdmin::LABEL_SISTEM : '(admin dihapus)') }}</td>
                                        <td class="px-3 py-2">
                                            {{ $labels[$entry->aksi] ?? ($entry->aksi === \App\Models\FmsTindakanAdmin::AKSI_LEPAS_OTOMATIS ? \App\Models\FmsTindakanAdmin::LABEL_LEPAS_OTOMATIS : ($entry->aksi === \App\Models\FmsTindakanAdmin::AKSI_KIRIM_ULANG_EMAIL ? \App\Models\FmsTindakanAdmin::LABEL_KIRIM_ULANG_EMAIL : $entry->aksi)) }}
                                            @if ($entry->kunci_idempotensi)
                                                <span class="block font-mono text-[11px] text-gray-500">{{ $entry->kunci_idempotensi }}</span>
                                            @endif
                                            @if ($entry->persetujuan_periode)
                                                <span class="block text-[11px] text-gray-500">dengan persetujuan periode</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap">
                                            @if ($entry->aksi === \App\Models\FmsTindakanAdmin::AKSI_KIRIM_ULANG_EMAIL)
                                                <span class="block text-[11px] text-gray-500">status email kwitansi</span>
                                            @endif
                                            {{ str_replace('_', ' ', $entry->dari_status) }} &rarr; {{ str_replace('_', ' ', $entry->ke_status) }}
                                            @if ($entry->alasan_sebelum)
                                                <span class="block font-mono text-[11px] text-gray-500">{{ $entry->alasan_sebelum }}</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2 text-gray-700 whitespace-pre-line break-words">{{ $entry->catatan }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    @endif
</div>
