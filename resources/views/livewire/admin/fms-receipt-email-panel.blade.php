<div data-fms-receipt-email-panel>
    {{-- L-8 email: status email konfirmasi dan kwitansi untuk penjualan ini, dan tombol "Kirim ulang email". Komponen anak FmsReceiptEmailPanel. Hanya admin. Tanpa data pembeli: tidak ada nama, email, atau isi payload. Semua keluaran di-escape. --}}
    @if ($row !== null)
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
            // Bentuk email konfirmasi dari data baris (F6). Kiriman gabungan mengisi confirmation_sent_at dan receipt_sent_at dengan cap yang SAMA
            // (satu email yang membawa PDF), jadi label "tanpa lampiran" hanya benar bila konfirmasi memang terpisah dari kwitansi: penanda
            // konfirmasi sudah terisi, kwitansi belum, dan nomor kwitansi belum tercatat (konfirmasi tanpa lampiran tidak mencatat nomor).
            // Sesudah kwitansi susulan (dua cap berbeda) atau sesudah admin mengirim ulang, bentuk email pertama tidak dapat dipastikan dari
            // baris, jadi label tidak menyebut lampiran.
            $konfirmasiCap = $row->confirmation_sent_at?->toDateTimeString();
            $kwitansiCap = $row->receipt_sent_at?->toDateTimeString();
            $satuEmail = $konfirmasiCap !== null && $konfirmasiCap === $kwitansiCap;
            $labelKonfirmasi = match (true) {
                $satuEmail => 'Email konfirmasi terkirim (satu email bersama PDF)',
                $konfirmasiCap !== null && $kwitansiCap !== null => 'Email konfirmasi terkirim (terpisah dari email kwitansi)',
                $konfirmasiCap !== null && blank($row->receipt_number) => 'Email konfirmasi tanpa lampiran terkirim',
                default => 'Email konfirmasi terkirim',
            };
            $tone = match ($row->status) {
                \App\Models\FmsReceiptEmail::STATUS_PENDING => 'bg-yellow-100 text-yellow-700',
                \App\Models\FmsReceiptEmail::STATUS_CONFIRMED => 'bg-blue-100 text-blue-700',
                \App\Models\FmsReceiptEmail::STATUS_SENT => 'bg-emerald-100 text-emerald-700',
                \App\Models\FmsReceiptEmail::STATUS_FAILED => 'bg-red-100 text-red-700',
                default => 'bg-gray-200 text-gray-700',
            };
        @endphp

        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 mb-6" data-section="receipt-email">
            <h2 class="text-sm font-bold text-gray-900 mb-1">Email konfirmasi dan kwitansi</h2>
            <p class="text-xs text-gray-500 mb-3">Status email "Pendaftaran terkonfirmasi" dan kwitansi FMS untuk penjualan ini. Tanpa data pembeli. Yang mengirim adalah cron <code>fms:send-receipt-email</code>; tombol di bawah hanya menjadwalkan.</p>

            <div class="flex flex-wrap items-center gap-2 mb-4">
                <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $tone }}" data-receipt-email-status="{{ $row->status }}">{{ str_replace('_', ' ', $row->status) }}</span>
                @if ($row->status === \App\Models\FmsReceiptEmail::STATUS_SKIPPED)
                    <span class="text-xs text-gray-500">email lama yang dipakai</span>
                @endif
            </div>

            @if ($pesan !== '')
                <div class="mb-4 p-3 rounded-xl border text-sm {{ $pesanOk ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-800' }}" role="status" data-receipt-email-result="{{ $pesanKode }}">{{ $pesan }}</div>
            @endif

            @if ($problem !== null)
                <div class="mb-4 p-3 bg-amber-50 border border-amber-200 text-amber-900 rounded-xl text-xs" data-receipt-email-problem="{{ $problem }}">
                    Jalur email kwitansi belum siap (<span class="font-mono">{{ $problem }}</span>). Selama begitu, baris yang masih berjalan dikuras ke email lama oleh cron dan "Kirim ulang email" tidak tersedia.
                </div>
            @endif

            <dl class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Percobaan pada fase ini</dt>
                    <dd class="text-gray-800" data-receipt-email-field="attempts">{{ number_format((int) $row->attempts) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Jadwal berikut</dt>
                    <dd class="text-gray-800" data-receipt-email-field="next-attempt">{{ $wib($row->next_attempt_at) ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide" data-receipt-email-label="confirmation-sent">{{ $labelKonfirmasi }}</dt>
                    <dd class="text-gray-800" data-receipt-email-field="confirmation-sent">{{ $wib($row->confirmation_sent_at) ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Email yang membawa PDF terkirim</dt>
                    <dd class="text-gray-800" data-receipt-email-field="receipt-sent">{{ $wib($row->receipt_sent_at) ?? '-' }}@if ($satuEmail) <span class="block text-xs text-gray-500" data-receipt-email-same-mail>email yang sama dengan konfirmasi</span>@endif</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Nomor kwitansi pada email</dt>
                    <dd class="font-mono text-xs text-gray-800" data-receipt-email-field="receipt-number">{{ $row->receipt_number ?: '-' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Email lama pengganti dijadwalkan</dt>
                    <dd class="text-gray-800" data-receipt-email-field="fallback">{{ $wib($row->fallback_sent_at) ?? '-' }}</dd>
                </div>
                <div class="md:col-span-2">
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">Kode galat atau keterangan terakhir</dt>
                    <dd data-receipt-email-field="last-error">
                        @if ($row->last_error)
                            <span class="font-mono text-xs text-gray-700 break-words">{{ $row->last_error }}</span>
                        @else
                            <span class="text-xs text-gray-400">-</span>
                        @endif
                    </dd>
                </div>
            </dl>

            <div class="mt-5 pt-4 border-t border-gray-100" data-receipt-email-actions>
                @if ($canResend)
                    <p class="text-xs text-gray-500 mb-3">Mengirim ulang <strong>email kwitansi (PDF)</strong> sekali; email konfirmasi tidak pernah dikirim dua kali. Catatan wajib diisi (5 sampai 500 karakter) dan tercatat bersama nama admin dan waktu. <strong>Jangan menulis nama, email, atau NPWP pembeli.</strong></p>

                    <label for="fms-email-catatan" class="block text-xs font-semibold text-gray-700 mb-1">Catatan kirim ulang email</label>
                    <textarea id="fms-email-catatan" wire:model="catatan" rows="3" maxlength="500" data-receipt-email-catatan
                        class="w-full px-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-lg focus:bg-white focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-none"
                        placeholder="Mis. pembeli melapor email tidak masuk, sudah dicek tidak ada di spam."></textarea>
                    @error('catatan')
                        <p class="mt-1 text-xs text-red-600" data-error="catatan">{{ $message }}</p>
                    @enderror

                    <div class="mt-3">
                        <button type="button" wire:click="kirimUlangEmail" wire:loading.attr="disabled" wire:target="kirimUlangEmail" data-action="kirim_ulang_email"
                            wire:confirm="Jadwalkan pengiriman ulang email kwitansi (PDF) ke pembeli?"
                            class="px-4 py-2 text-sm font-semibold rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50">{{ \App\Models\FmsTindakanAdmin::LABEL_KIRIM_ULANG_EMAIL }}</button>
                    </div>
                @else
                    <p class="text-xs text-gray-600" data-receipt-email-no-resend>{{ $whyNot }}</p>
                @endif
            </div>

            @if ($history->isNotEmpty())
                <div class="mt-5 pt-4 border-t border-gray-100" data-receipt-email-history>
                    <h3 class="text-xs font-bold text-gray-900 mb-2">Riwayat kirim ulang email</h3>
                    <ul class="space-y-2 text-xs text-gray-700">
                        @foreach ($history as $entry)
                            <li data-receipt-email-history-item>
                                <span class="font-semibold">{{ $wib($entry->created_at) ?? '-' }}</span>
                                oleh {{ $entry->admin_name ?? '(admin dihapus)' }}:
                                {{ str_replace('_', ' ', $entry->dari_status) }} &rarr; {{ str_replace('_', ' ', $entry->ke_status) }}
                                @if ($entry->alasan_sebelum)
                                    <span class="font-mono text-[11px] text-gray-500">({{ $entry->alasan_sebelum }})</span>
                                @endif
                                <span class="block text-gray-600 whitespace-pre-line break-words">{{ $entry->catatan }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    @endif
</div>
