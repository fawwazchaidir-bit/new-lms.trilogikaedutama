@props([
    // Nama properti Livewire yang menampung berkas (taskFile pada tugas harian, file pada Tugas Akhir).
    'model',
    // Ekstensi yang boleh dikirim (SAMA dengan aturan mimes di server; server tetap memeriksa isi berkasnya).
    'izin' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'zip', 'rar', 'jpg', 'jpeg', 'png'],
    // Daftar jenis dalam kalimat pesan penolakan.
    'teksJenis' => 'PDF, Word, Excel, ZIP, RAR, atau foto JPG/PNG',
    'maksMb' => 10,
])
@php
    // Pesan penolakan di browser (Bahasa Indonesia). Nama berkas ditambahkan di depan oleh JS.
    $pesan = [
        'heic' => ' berformat HEIC (foto iPhone) dan belum didukung. Ubah ke JPG atau PNG dulu: di iPhone buka Pengaturan > Kamera > Format > Paling Kompatibel, lalu foto ulang.',
        'jenis' => ' tidak bisa dikirim karena jenisnya tidak didukung. Gunakan '.$teksJenis.'.',
        'kosong' => ' kosong (0 byte). Pilih berkas yang lain.',
        'besar1' => ' berukuran ',
        'besar2' => ', melebihi batas '.$maksMb.' MB. Perkecil berkas, atau kirim sebagai PDF/ZIP.',
    ];
@endphp
{{-- L-16b (4.3): perilaku unggah berkas yang sama untuk tugas harian (dua tempat) dan Tugas Akhir. Hanya menambah: pemeriksaan ukuran/jenis DI BROWSER
     sebelum unggah (server tetap memvalidasi), nama + ukuran berkas, pratinjau foto (URL objek lokal: tanpa perjalanan ke server dan tanpa
     URL sementara dari Livewire, dicabut saat diganti), bilah kemajuan dari event livewire-upload-*, dan tombol batal. Slot = zona unggah milik pemanggil
     (tampilannya tidak berubah); tombol kirim memakai `unggahBerlangsung` lewat $dispatch.
     Pemeriksaan berjalan di fase TANGKAP pada pembungkus ini, sebelum pendengar `change` milik Livewire di <input>: berkas yang ditolak
     tidak pernah dikirim (stopPropagation): tidak ada permintaan unggah sama sekali.
     Event unggah Livewire dipasang dengan x-on:, BUKAN sintaks singkat berawalan @: Blade mengira awalan itu direktif livewire dan galat saat render. --}}
<div {{ $attributes->class(['unggah-berkas']) }} data-unggah-berkas
    x-data="{
        model: @js($model),
        izin: @js($izin),
        pesan: @js($pesan),
        maks: {{ (int) $maksMb * 1048576 }},
        nama: '', ukuran: '', pratinjau: null, galat: '', sedang: false, persen: 0, selesai: false, gagal: false,
        format(b) { return b >= 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; },
        // Ukuran dalam pesan penolakan: bila pembulatan 1 desimal sama dengan batasnya (mis. 10 MB + 1 byte akan tampil sebagai 10,0 MB padahal melebihi batas 10 MB), tampilkan KB.
        formatBesar(b) { return (b / 1048576).toFixed(1) === (this.maks / 1048576).toFixed(1) ? Math.ceil(b / 1024).toLocaleString('id-ID') + ' KB' : this.format(b); },
        lepasPratinjau() { if (this.pratinjau) URL.revokeObjectURL(this.pratinjau); this.pratinjau = null; },
        kosongkan() { this.lepasPratinjau(); this.nama = ''; this.ukuran = ''; this.galat = ''; this.sedang = false; this.persen = 0; this.selesai = false; this.gagal = false; },
        tolak(e, input, teks) { e.stopPropagation(); input.value = ''; this.galat = teks; },
        // Ekstensi efektif: dari nama berkas; bila namanya tanpa ekstensi yang dikenal (mis. berkas dari penyimpanan awan di Android) tetapi tipe
        // MIME-nya foto JPG/PNG atau PDF, pakai ekstensi dari tipe itu. Hanya kenyamanan: server memeriksa ISI berkas.
        ekstensiBerkas(f) {
            const e = (f.name.split('.').pop() || '').toLowerCase();
            if (this.izin.includes(e)) return e;
            const dariTipe = { 'image/jpeg': 'jpg', 'image/png': 'png', 'application/pdf': 'pdf' }[f.type];
            return dariTipe && this.izin.includes(dariTipe) ? dariTipe : e;
        },
        periksa(e) {
            const input = e.target;
            if (!input || input.type !== 'file' || !input.files || !input.files.length) return;
            const f = input.files[0];
            const nm = 'Berkas ' + String.fromCharCode(34) + f.name + String.fromCharCode(34);
            if (/\.hei[cf]$/i.test(f.name) || /hei[cf]/i.test(f.type)) return this.tolak(e, input, nm + this.pesan.heic);
            if (!this.izin.includes(this.ekstensiBerkas(f))) return this.tolak(e, input, nm + this.pesan.jenis);
            if (f.size === 0) return this.tolak(e, input, nm + this.pesan.kosong);
            if (f.size > this.maks) return this.tolak(e, input, nm + this.pesan.besar1 + this.formatBesar(f.size) + this.pesan.besar2);
            this.kosongkan();
            this.nama = f.name;
            this.ukuran = this.format(f.size);
            if (/^image\/(jpeg|png)$/.test(f.type)) this.pratinjau = URL.createObjectURL(f);
        },
        sinkron() { this.$dispatch('unggah-berlangsung', this.sedang); },
        destroy() { this.lepasPratinjau(); },
    }"
    x-init="$wire.$watch(model, (v) => { if (v === null || v === '') kosongkan(); })"
    @change.capture="periksa($event)"
    x-on:livewire-upload-start="galat = ''; gagal = false; selesai = false; persen = 0; sedang = true; sinkron()"
    x-on:livewire-upload-progress="persen = $event.detail.progress"
    x-on:livewire-upload-finish="sedang = false; selesai = true; persen = 100; sinkron()"
    x-on:livewire-upload-error="sedang = false; selesai = false; gagal = true; sinkron()"
    x-on:livewire-upload-cancel="kosongkan(); sinkron()"
    >

    {{ $slot }}

    {{-- Keadaan unggah: nama + ukuran + pratinjau + kemajuan; galat jelas. Kemajuan sungguhan (event progress), bukan animasi tanpa angka. --}}
    <div class="mt-3 space-y-2" x-show="nama || galat || gagal" style="display: none;" aria-live="polite">
        <div x-show="nama" style="display: none;" class="flex items-center gap-3 rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-800">
            <img x-show="pratinjau" :src="pratinjau" alt="Pratinjau foto yang dipilih" style="display: none;" class="h-16 w-16 flex-shrink-0 rounded-lg border border-gray-100 object-cover">
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold text-gray-900 dark:text-white" x-text="nama"></p>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    <span x-text="ukuran"></span>
                    <span x-show="selesai" style="display: none;" class="font-medium text-emerald-600"> &bull; siap dikirim</span>
                    <span x-show="sedang && persen === 0" style="display: none;" class="text-indigo-600"> &bull; menyiapkan unggahan...</span>
                    <span x-show="sedang && persen > 0" style="display: none;" class="font-medium text-indigo-600"> &bull; mengunggah <span x-text="persen"></span>%</span>
                </p>
                <div x-show="sedang" style="display: none;" class="mt-2 h-2 w-full overflow-hidden rounded-full bg-gray-100" role="progressbar" aria-label="Kemajuan unggah" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="persen">
                    <div class="h-full rounded-full bg-indigo-600 transition-[width] duration-150" :style="'width:' + persen + '%'"></div>
                </div>
            </div>
            <button type="button" x-show="sedang" style="display: none;" @click="$wire.$cancelUpload(model)"
                class="inline-flex min-h-[44px] flex-shrink-0 items-center rounded-lg border border-gray-200 px-3 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batalkan</button>
        </div>
        <p x-show="galat" style="display: none;" role="alert" class="text-xs font-medium text-red-600" x-text="galat"></p>
        <p x-show="gagal" style="display: none;" role="alert" class="text-xs font-medium text-red-600">Berkas gagal diunggah. Periksa koneksi internet lalu coba lagi. Bila berkas besar, perkecil dulu (maksimal {{ $maksMb }} MB).</p>
    </div>
</div>
