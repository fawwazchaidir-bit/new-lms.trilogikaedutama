{{--
    Pilihan bahasa seperti oss.go.id: tombol "ID" dengan dropdown "Bahasa Indonesia / English". Hanya tampil bila
    config('terjemahan.aktif') menyala. $hp = versi panel menu HP (dua tombol sejajar); tanpa $hp = dropdown navbar desktop (lg ke atas).
    Pola "disclosure" sederhana (tombol aria-expanded + panel berisi tombol), BUKAN role="menu": tidak menjanjikan navigasi panah.
    translate="no": label pilihan tetap "Bahasa Indonesia" dan "English" setelah halaman diterjemahkan. Bila skrip Google gagal dimuat
    (pemblokir iklan, jaringan), skrip mengembalikan ke Indonesia dan mengirim peristiwa lms-bahasa-gagal: keadaan tombol ikut kembali dan catatan tampil.
--}}
@props(['hp' => false])
@if(config('terjemahan.aktif'))
    @if(! $hp)
        <div class="relative hidden lg:block" translate="no" data-pilihan-bahasa
            x-data="{ buka: false, gagal: false, bahasa: window.lmsBahasa ? window.lmsBahasa.sekarang() : 'id' }"
            @lms-bahasa-gagal.window="bahasa = 'id'; gagal = true; buka = true"
            @keydown.escape.window="if (buka) { buka = false; $refs.tombol.focus() }"
            @focusout="if (buka && ! $el.contains($event.relatedTarget)) { buka = false }">
            <button type="button" x-ref="tombol" @click="buka = !buka" aria-controls="panel-bahasa" :aria-expanded="buka"
                :aria-label="(bahasa === 'en' ? 'EN' : 'ID') + ': Pilih bahasa / Select language'"
                class="flex items-center gap-2 text-midnight-navy dark:text-white text-sm hover:text-primary transition">
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M12.87 15.07l-2.54-2.51.03-.03c1.74-1.94 2.98-4.17 3.71-6.53H17V4h-7V2H8v2H1v1.99h11.17C11.5 7.92 10.44 9.75 9 11.35 8.07 10.32 7.3 9.19 6.69 8h-2c.73 1.63 1.73 3.17 2.98 4.56l-5.09 5.02L4 19l5-5 3.11 3.11.76-2.04zM18.5 10h-2L12 22h2l1.12-3h4.75L21 22h2l-4.5-12zm-2.62 7l1.62-4.33L19.12 17h-3.24z"></path>
                </svg>
                <span class="font-medium" x-text="bahasa === 'en' ? 'EN' : 'ID'">ID</span>
                <svg class="w-4 h-4" :class="{'rotate-180': buka}" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                </svg>
            </button>
            <div id="panel-bahasa" x-show="buka" x-transition:enter="transition ease-out duration-100"
                x-transition:enter-start="transform opacity-0 scale-95"
                x-transition:enter-end="transform opacity-100 scale-100"
                x-transition:leave="transition ease-in duration-75"
                x-transition:leave-start="transform opacity-100 scale-100"
                x-transition:leave-end="transform opacity-0 scale-95"
                class="absolute right-0 mt-2 w-48 bg-white dark:bg-secondary rounded-lg shadow-lg py-2 z-50"
                style="display: none;">
                <button type="button" lang="id" :aria-current="bahasa === 'id' ? 'true' : null" @click="window.lmsBahasa.pilih('id')"
                    class="flex w-full items-center justify-between px-4 py-2 text-sm text-left text-midnight-navy dark:text-white hover:bg-gray-100 dark:hover:bg-gray-700">
                    <span>Bahasa Indonesia</span>
                    <svg x-show="bahasa === 'id'" class="w-4 h-4 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                    </svg>
                </button>
                <button type="button" lang="en" :aria-current="bahasa === 'en' ? 'true' : null" @click="window.lmsBahasa.pilih('en')"
                    class="flex w-full items-center justify-between px-4 py-2 text-sm text-left text-midnight-navy dark:text-white hover:bg-gray-100 dark:hover:bg-gray-700">
                    <span>English</span>
                    <svg x-show="bahasa === 'en'" class="w-4 h-4 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                    </svg>
                </button>
                <p class="px-4 pt-2 mt-1 text-xs text-gray-500 border-t border-gray-100 dark:border-gray-700">English: terjemahan otomatis oleh Google (machine translation)</p>
                <p x-show="gagal" class="px-4 pt-1 text-xs text-primary" role="status" style="display: none;">Terjemahan tidak dapat dimuat. / Translation could not be loaded.</p>
            </div>
        </div>
    @else
        <div class="mt-4 pt-4 border-t border-gray-200 dark:border-gray-700" translate="no" data-pilihan-bahasa-hp
            x-data="{ gagal: false, bahasa: window.lmsBahasa ? window.lmsBahasa.sekarang() : 'id' }"
            @lms-bahasa-gagal.window="bahasa = 'id'; gagal = true">
            <p class="text-xs uppercase tracking-wider text-gray-500 mb-2">Bahasa / Language</p>
            <div class="flex gap-2" role="group" aria-label="Pilih bahasa / Select language">
                <button type="button" lang="id" :aria-pressed="bahasa === 'id'" @click="window.lmsBahasa.pilih('id')"
                    :class="bahasa === 'id' ? 'bg-primary text-white border-primary' : 'text-midnight-navy dark:text-white border-gray-300'"
                    class="flex-1 min-h-[44px] rounded-lg border text-sm font-medium transition">Indonesia</button>
                <button type="button" lang="en" :aria-pressed="bahasa === 'en'" @click="window.lmsBahasa.pilih('en')"
                    :class="bahasa === 'en' ? 'bg-primary text-white border-primary' : 'text-midnight-navy dark:text-white border-gray-300'"
                    class="flex-1 min-h-[44px] rounded-lg border text-sm font-medium transition">English</button>
            </div>
            <p class="mt-2 text-xs text-gray-500">English: terjemahan otomatis oleh Google (machine translation)</p>
            <p x-show="gagal" class="mt-1 text-xs text-primary" role="status" style="display: none;">Terjemahan tidak dapat dimuat. / Translation could not be loaded.</p>
        </div>
    @endif
@endif
