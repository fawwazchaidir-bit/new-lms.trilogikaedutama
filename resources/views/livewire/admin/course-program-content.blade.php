{{--
    Paket E (E5): isi halaman program (hanya admin). Formulir diisi dengan nilai yang SEKARANG tampil di halaman; mengubah dan
    menyimpan menjadikannya milik admin, yang tidak diubah tetap mengikuti isi bawaan. Mengosongkan sebuah isian menyembunyikan
    bagiannya di halaman.
--}}
@php
    $input = 'w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none';
    $label = 'block text-sm font-semibold text-gray-700 mb-1.5';
    $btnSm = 'px-3 py-1.5 text-xs font-semibold rounded-lg border border-gray-200 text-gray-700 hover:bg-gray-100';
    $listFields = [
        'target_audience' => ['Persona "Untuk siapa kelas ini?"', 'Satu persona per baris, mis. "Guru & dosen". Kosongkan semua untuk menyembunyikan bagiannya.', 'Tambah persona'],
        'requirements' => ['Yang perlu disiapkan (opsional)', 'Bukan syarat membeli: hal praktis yang perlu disiapkan peserta, mis. "Laptop atau HP".', 'Tambah baris'],
        'includes' => ['Yang Anda dapatkan (opsional)', 'Daftar ringkas isi paket. Tulis hanya yang benar-benar didapat peserta.', 'Tambah baris'],
        'certification_lines' => ['Dua baris keunggulan program BNSP (blok perbandingan)', 'Hanya tampil bila kursus punya tautan program BNSP. Memang membicarakan program BNSP, jadi tidak dipindai frasa terlarang.', 'Tambah baris'],
    ];
@endphp

<div class="mt-8 bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden" data-admin-program-content>
    <div class="px-6 py-5 border-b border-gray-100 bg-gradient-to-r from-slate-50 to-gray-50">
        <h3 class="text-lg font-bold text-gray-900">Isi halaman program (E-Learning Mandiri)</h3>
        <p class="text-sm text-gray-600 mt-1">Teks, gambar, dan harga yang tampil di halaman publik kursus ini
            (<a href="{{ route('courses.show', $slug) }}" target="_blank" rel="noopener" class="text-indigo-600 underline">lihat halaman</a>).
            Mengosongkan isian menyembunyikan bagiannya. Teks biasa saja; frasa yang tidak boleh dipakai untuk e-learning mandiri (daftarnya di config/program_pages.php) ditolak saat disimpan.</p>
    </div>

    @if (session()->has('program_content_status'))
        <div class="mx-6 mt-5 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-sm" role="status">{{ session('program_content_status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mx-6 mt-5 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm" role="alert">Ada isian yang perlu diperbaiki (ditandai merah di bawah).</div>
    @endif

    <form wire:submit.prevent="save" class="p-6 space-y-8 max-w-4xl">

        {{-- Teks utama --}}
        <fieldset class="space-y-4">
            <legend class="text-base font-bold text-gray-900 mb-1">Judul dan teks utama</legend>
            <div>
                <label class="{{ $label }}" for="pc-headline">Judul berbasis hasil</label>
                <input id="pc-headline" type="text" wire:model="headline" maxlength="160" class="{{ $input }}" placeholder="Jadi Instruktur Profesional">
                <p class="text-xs text-gray-500 mt-1">Bila diisi, jadi judul besar (H1) dan nama kursus tampil sebagai label kecil di atasnya.</p>
                @error('headline') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="{{ $label }}" for="pc-subtitle">Subjudul</label>
                <textarea id="pc-subtitle" wire:model="subtitle" rows="2" maxlength="300" class="{{ $input }}"></textarea>
                <p class="text-xs text-gray-500 mt-1">Kosong = memakai deskripsi singkat kursus.</p>
                @error('subtitle') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="{{ $label }}" for="pc-learn-intro">Pengantar "Apa yang akan dipelajari"</label>
                    <input id="pc-learn-intro" type="text" wire:model="learn_intro" maxlength="200" class="{{ $input }}">
                    @error('learn_intro') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="{{ $label }}" for="pc-persona-intro">Pengantar "Untuk siapa kelas ini"</label>
                    <input id="pc-persona-intro" type="text" wire:model="persona_intro" maxlength="300" class="{{ $input }}">
                    @error('persona_intro') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="{{ $label }}" for="pc-bonus">Teks bonus di "Isi Kelas"</label>
                    <input id="pc-bonus" type="text" wire:model="class_bonus_text" maxlength="200" class="{{ $input }}">
                    <p class="text-xs text-gray-500 mt-1">Hanya tampil bila kursus punya pelajaran bonus yang sudah terbit.</p>
                    @error('class_bonus_text') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="{{ $label }}" for="pc-closing">Judul penutup</label>
                    <input id="pc-closing" type="text" wire:model="closing_title" maxlength="120" class="{{ $input }}" placeholder="Siap Mulai Belajar?">
                    <p class="text-xs text-gray-500 mt-1">Kosong = "Siap Mulai Belajar?".</p>
                    @error('closing_title') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
        </fieldset>

        {{-- Daftar --}}
        @foreach ($listFields as $field => [$title, $hint, $addLabel])
            <fieldset class="space-y-2" data-list="{{ $field }}">
                <legend class="text-base font-bold text-gray-900">{{ $title }}</legend>
                <p class="text-xs text-gray-500">{{ $hint }}</p>
                @foreach ($this->{$field} as $i => $item)
                    <div class="flex gap-2 items-start" wire:key="{{ $field }}-{{ $i }}">
                        <input type="text" wire:model="{{ $field }}.{{ $i }}" class="{{ $input }}" aria-label="{{ $title }} {{ $i + 1 }}">
                        <button type="button" wire:click="removeItem('{{ $field }}', {{ $i }})" class="{{ $btnSm }} shrink-0" aria-label="Hapus baris {{ $i + 1 }}">Hapus</button>
                    </div>
                    @error($field.'.'.$i) <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                @endforeach
                @error($field) <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                <button type="button" wire:click="addItem('{{ $field }}')" class="{{ $btnSm }}">+ {{ $addLabel }}</button>
            </fieldset>
        @endforeach

        {{-- Kartu materi --}}
        <fieldset class="space-y-3" data-list="learn_cards">
            <legend class="text-base font-bold text-gray-900">Kartu "Apa yang akan dipelajari"</legend>
            <p class="text-xs text-gray-500">Maksimal {{ \App\Livewire\Admin\CourseProgramContent::MAX_CARDS }} kartu: judul, teks, dan tangkapan layar (jpg/png/webp, maks 1 MB). Kartu tanpa judul dan teks dibuang saat disimpan.</p>
            @foreach ($learn_cards as $i => $card)
                <div class="border border-gray-200 rounded-xl p-4 space-y-3 bg-gray-50/50" wire:key="card-{{ $i }}">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="{{ $label }}">Judul kartu {{ $i + 1 }}</label>
                            <input type="text" wire:model="learn_cards.{{ $i }}.title" maxlength="80" class="{{ $input }}">
                            @error('learn_cards.'.$i.'.title') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="{{ $label }}">Teks gambar (alt)</label>
                            <input type="text" wire:model="learn_cards.{{ $i }}.image_alt" maxlength="160" class="{{ $input }}">
                        </div>
                    </div>
                    <div>
                        <label class="{{ $label }}">Teks kartu</label>
                        <textarea wire:model="learn_cards.{{ $i }}.text" rows="2" maxlength="220" class="{{ $input }}"></textarea>
                        @error('learn_cards.'.$i.'.text') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        @if ($cardUrls[$i] ?? null)
                            <img src="{{ $cardUrls[$i] }}" alt="" class="h-16 w-28 object-cover rounded-lg border border-gray-200">
                            <button type="button" wire:click="removeImage('card_{{ $i }}')" class="{{ $btnSm }}">Hapus gambar</button>
                        @elseif (! empty($card['image']))
                            <span class="text-xs text-amber-700">Berkas gambar belum ada di server (bagian ini tampil tanpa gambar).</span>
                        @endif
                        <input type="file" wire:model="uploads.card_{{ $i }}" accept="image/jpeg,image/png,image/webp" class="text-xs max-lg:w-full max-lg:min-w-0">
                        @error('uploads.card_'.$i) <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                        <button type="button" wire:click="removeCard({{ $i }})" class="{{ $btnSm }} ml-auto text-red-600">Hapus kartu</button>
                    </div>
                </div>
            @endforeach
            @if (count($learn_cards) < \App\Livewire\Admin\CourseProgramContent::MAX_CARDS)
                <button type="button" wire:click="addCard" class="{{ $btnSm }}">+ Tambah kartu</button>
            @endif
        </fieldset>

        {{-- Gambar lain --}}
        <fieldset class="space-y-4">
            <legend class="text-base font-bold text-gray-900">Gambar halaman</legend>

            {{-- Flyer program (E20): satu gambar di kartu beli. Kosong = memakai thumbnail kursus. --}}
            <div class="border border-gray-200 rounded-xl p-4 space-y-2" wire:key="img-flyer" data-flyer-field>
                <div class="text-sm font-semibold text-gray-700">Flyer program</div>
                <p class="text-xs text-gray-500">Tampil di kartu beli halaman program. Dibuka ukuran penuh saat diklik. Kosong = memakai thumbnail kursus.
                    Rekomendasi: WebP atau JPG, maksimal 300 KB, lebar 800-1080 px (flyer feed Instagram 1080x1080 atau 1080x1350 cocok). Salinan WebP lebar maks 800 px dibuat otomatis saat disimpan.</p>
                <div class="flex flex-wrap items-center gap-3">
                    @if ($imageUrls['flyer'])
                        <img src="{{ $imageUrls['flyer'] }}" alt="" class="h-16 w-16 object-cover rounded-lg border border-gray-200">
                        <button type="button" wire:click="removeImage('flyer')" class="{{ $btnSm }}">Hapus flyer</button>
                    @elseif ($flyer !== '')
                        <span class="text-xs text-amber-700">Berkas flyer belum ada di server (halaman memakai thumbnail kursus bila ada).</span>
                    @elseif ($flyerFallback)
                        <img src="{{ $flyerFallback }}" alt="" class="h-16 w-16 object-cover rounded-lg border border-gray-200">
                        <span class="text-xs text-gray-600" data-flyer-fallback>Memakai thumbnail kursus (bawaan).</span>
                    @else
                        <span class="text-xs text-gray-500">Belum ada flyer dan kursus tanpa thumbnail: kartu beli tampil tanpa gambar.</span>
                    @endif
                    <input type="file" wire:model="uploads.flyer" accept="image/jpeg,image/png,image/webp" class="text-xs max-lg:w-full max-lg:min-w-0" aria-label="Unggah flyer program">
                </div>
                @error('uploads.flyer') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                {{-- Teks alt hanya dipakai untuk flyer UNGGAHAN. Flyer bawaan (thumbnail) memakai judul kursus, jadi kolom ini dikunci
                     sampai ada flyer unggahan atau berkas yang baru dipilih (kalau tidak, teks yang diketik dibuang tanpa kabar). --}}
                @php($altLocked = $flyer === '' && ! isset($uploads['flyer']))
                <label class="{{ $label }}" for="pc-flyer-alt">Teks pengganti flyer (alt, wajib)</label>
                <input id="pc-flyer-alt" type="text" wire:model="flyer_alt" maxlength="160" class="{{ $input }} disabled:opacity-50 disabled:cursor-not-allowed" placeholder="Kosong = judul kursus" @disabled($altLocked)>
                <p class="text-xs text-gray-500" data-flyer-alt-hint>
                    @if ($altLocked)
                        Aktif setelah ada flyer unggahan. Selama memakai thumbnail kursus, teks pengganti gambarnya adalah judul kursus.
                    @else
                        Jelaskan isi flyer untuk pembaca layar. Kosong = judul kursus.
                    @endif
                </p>
                @error('flyer_alt') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            @foreach (['persona_photo' => ['Foto "Untuk siapa kelas ini"', 'persona_photo_alt'], 'class_screenshot' => ['Tangkapan layar "Isi Kelas"', 'class_screenshot_alt'], 'preview_poster' => ['Poster video pratinjau', null]] as $slot => [$title, $altField])
                <div class="border border-gray-200 rounded-xl p-4 space-y-2" wire:key="img-{{ $slot }}">
                    <div class="text-sm font-semibold text-gray-700">{{ $title }}</div>
                    <div class="flex flex-wrap items-center gap-3">
                        @if ($imageUrls[$slot])
                            <img src="{{ $imageUrls[$slot] }}" alt="" class="h-16 w-28 object-cover rounded-lg border border-gray-200">
                            <button type="button" wire:click="removeImage('{{ $slot }}')" class="{{ $btnSm }}">Hapus gambar</button>
                        @elseif ($this->{$slot} !== '')
                            <span class="text-xs text-amber-700">Berkas gambar belum ada di server (bagian ini tampil tanpa gambar).</span>
                        @else
                            <span class="text-xs text-gray-500">Belum ada gambar.</span>
                        @endif
                        <input type="file" wire:model="uploads.{{ $slot }}" accept="image/jpeg,image/png,image/webp" class="text-xs max-lg:w-full max-lg:min-w-0">
                    </div>
                    @error('uploads.'.$slot) <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                    @if ($slot === 'preview_poster')
                        {{-- L-15: aturan konten untuk admin. Unggahan dikecilkan otomatis jadi salinan WebP saat disimpan (berkas asli tetap). --}}
                        <p class="text-xs text-gray-500" data-sampul-bantuan>Disarankan 1280x720 (16:9). Gambar dikecilkan otomatis.</p>
                    @endif
                    @if ($altField)
                        <input type="text" wire:model="{{ $altField }}" maxlength="160" class="{{ $input }}" placeholder="Teks pengganti gambar (alt)" aria-label="Teks pengganti {{ $title }}">
                    @endif
                </div>
            @endforeach
            <p class="text-xs text-gray-500">jpg, png, atau webp, maksimal 1 MB per gambar. SVG tidak diterima.</p>
        </fieldset>

        {{-- Harga dan jadwal --}}
        <fieldset class="space-y-4">
            <legend class="text-base font-bold text-gray-900">Harga, video, dan jadwal</legend>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="{{ $label }}" for="pc-compare">Harga coret (Rp)</label>
                    <input id="pc-compare" type="number" min="0" step="1" wire:model="price_compare" class="{{ $input }}">
                    <p class="text-xs text-gray-500 mt-1">Hanya tampil bila lebih besar dari harga kelas dan tidak ada promo yang sedang diterapkan. Isi hanya harga normal yang benar-benar pernah berlaku.</p>
                    @error('price_compare') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="{{ $label }}" for="pc-note">Catatan harga</label>
                    <input id="pc-note" type="text" wire:model="price_note" maxlength="160" class="{{ $input }}" placeholder="Belum termasuk biaya uji kompetensi BNSP">
                    @error('price_note') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="md:col-span-2">
                    <label class="{{ $label }}" for="pc-video">Video perkenalan (tautan YouTube)</label>
                    {{-- scroll-mt-16: tautan "Ubah Video perkenalan" di Kurikulum mendarat di #pc-video; area gulirnya <main> (di bawah header), jadi tanpa margin ini label di atas kolom ikut tergulir keluar dari area itu. --}}
                    <input id="pc-video" type="url" wire:model="intro_video_url" maxlength="255" class="{{ $input }} scroll-mt-16" placeholder="https://www.youtube.com/watch?v=...">
                    <p class="text-xs text-gray-500 mt-1">Bila diisi, menjadi video pratinjau di halaman program (menggantikan pelajaran bertanda Pratinjau di Kurikulum). Video dimuat hanya saat diklik.</p>
                    {{-- L-15: status menurut data TERSIMPAN; dihitung di render() jadi segar sesudah simpan tanpa muat ulang. --}}
                    <div data-status-video-perkenalan role="status"
                        class="mt-2 rounded-lg border px-3 py-2 text-xs {{ ($pratinjau['sumber']['sumber'] ?? null) === 'perkenalan' ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-gray-50 border-gray-200 text-gray-700' }}">
                        @if (($pratinjau['sumber']['sumber'] ?? null) === 'perkenalan')
                            <span data-status="terisi"><strong>Sedang tayang</strong> di halaman program. Pratinjau pelajaran di Kurikulum tidak ditampilkan selama kolom ini terisi. Kosongkan untuk memakai pratinjau pelajaran: <strong>{{ $pratinjau['pelajaran']['judul'] ?? 'belum ada' }}</strong>.</span>
                        @elseif ($pratinjau['introTidakSah'])
                            <span data-status="tidak-sah">Terisi tetapi bukan tautan YouTube yang sah, jadi diabaikan. Halaman program memakai pratinjau pelajaran: <strong>{{ $pratinjau['sumber']['judul'] ?? 'belum ada' }}</strong>.</span>
                        @else
                            <span data-status="kosong">Kosong. Halaman program memakai pratinjau pelajaran: <strong>{{ $pratinjau['sumber']['judul'] ?? 'belum ada' }}</strong>.</span>
                        @endif
                        @if ($pratinjau['belumDisimpan'])
                            <span class="block text-amber-700" data-status-belum-disimpan>Perubahan pada kolom ini belum disimpan; status di atas menggambarkan keadaan tersimpan.</span>
                        @endif
                    </div>
                    @error('intro_video_url') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="{{ $label }}" for="pc-batch">Batch berikutnya</label>
                    <input id="pc-batch" type="datetime-local" wire:model="next_batch_at" class="{{ $input }}">
                    @error('next_batch_at') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="{{ $label }}" for="pc-seats">Sisa kursi</label>
                    <input id="pc-seats" type="number" min="0" step="1" wire:model="seats_left" class="{{ $input }}">
                    @error('seats_left') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
            <p class="text-xs text-gray-500">Batch dan sisa kursi disimpan untuk fitur hitung mundur berikutnya (E9); belum tampil di halaman.</p>
        </fieldset>

        <div class="flex flex-wrap items-center gap-3 pt-2 border-t border-gray-100">
            <button type="submit" class="px-6 py-2.5 bg-indigo-600 text-white font-semibold rounded-xl hover:bg-indigo-700" wire:loading.attr="disabled">Simpan isi halaman</button>
            <button type="button" wire:click="resetToDefaults" wire:confirm="Hapus semua isian admin dan kembali ke isi bawaan?" class="px-4 py-2.5 text-sm text-red-600 hover:bg-red-50 rounded-xl">Kembali ke isi bawaan</button>
            <span class="text-sm text-gray-500" wire:loading wire:target="save,uploads">Memproses…</span>
        </div>
    </form>
</div>
