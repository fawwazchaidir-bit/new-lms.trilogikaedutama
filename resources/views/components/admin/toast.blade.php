{{--
    L-10: notifikasi `fixed` untuk komponen Livewire admin. Dipicu dari server dengan
        $this->dispatch('toast', type: 'success'|'error', message: '...', url: '...', urlLabel: '...')
    atau dari klien dengan $dispatch('toast', { type, message, url, urlLabel }).

    Posisinya tetap di layar (kanan atas), jadi terlihat TANPA scroll walaupun modul/soal yang diklik ada di urutan bawah daftar
    (pesan flash di atas halaman tidak terlihat bila halaman sudah di-scroll). wire:ignore: keadaan Alpine tidak ikut disentuh
    morph Livewire. Pesan dicetak sebagai teks (x-text), bukan HTML; tautan hanya berasal dari server (rute internal).
--}}
<div wire:ignore
    x-data="{
        items: [],
        add(detail) {
            const item = {
                id: Date.now() + Math.random(),
                type: detail.type || 'success',
                message: detail.message || '',
                url: detail.url || null,
                urlLabel: detail.urlLabel || null,
            };
            this.items.push(item);
            // Galat dibiarkan lebih lama supaya sempat dibaca (ada tautan di dalamnya).
            setTimeout(() => this.remove(item.id), item.type === 'error' ? 15000 : 6000);
        },
        remove(id) { this.items = this.items.filter(i => i.id !== id); }
    }"
    @toast.window="add($event.detail)"
    class="fixed top-4 right-4 z-50 w-full max-w-sm space-y-2 pointer-events-none" data-toast-host aria-live="polite">
    <template x-for="item in items" :key="item.id">
        <div data-toast :data-toast-type="item.type" :role="item.type === 'error' ? 'alert' : 'status'"
            :class="item.type === 'error' ? 'bg-red-50 border-red-200 text-red-800' : 'bg-emerald-50 border-emerald-200 text-emerald-800'"
            class="pointer-events-auto border px-4 py-3 rounded-xl shadow-lg text-sm font-medium flex items-start gap-3">
            <div class="flex-1">
                <span x-text="item.message"></span>
                <a x-show="item.url" :href="item.url" x-text="item.urlLabel || 'Buka'" class="underline font-semibold whitespace-nowrap ml-1"></a>
            </div>
            <button type="button" @click="remove(item.id)" class="font-bold" aria-label="Tutup">&times;</button>
        </div>
    </template>
</div>
