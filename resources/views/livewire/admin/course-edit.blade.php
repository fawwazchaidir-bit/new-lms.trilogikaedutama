<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <!-- Header -->
    <div class="px-6 py-5 border-b border-gray-100 bg-gradient-to-r from-slate-50 to-gray-50">
        <h3 class="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
            <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                </path>
            </svg>
            Edit Course Information
        </h3>
    </div>



    <!-- Success Alert -->
    @if(session()->has('success'))
        <div
            class="mx-6 mt-6 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl flex items-center gap-3 animate-fade-in-down">
            <div class="w-8 h-8 bg-emerald-100 rounded-full flex items-center justify-center flex-shrink-0">
                <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                </svg>
            </div>
            <p class="font-medium">{{ session('success') }}</p>
        </div>
    @endif

    <form wire:submit.prevent="update">
        <div class="p-6 space-y-6 max-w-4xl">
            <!-- Title -->
            <div>
                <label for="title" class="block text-sm font-semibold text-gray-700 mb-2">
                    Course Title <span class="text-red-500">*</span>
                </label>
                <input type="text" wire:model="title" id="title"
                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none">
                @error('title') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
            </div>

            <!-- Category & Status -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label for="category_id" class="block text-sm font-semibold text-gray-700 mb-2">
                        Category <span class="text-red-500">*</span>
                    </label>
                    <select wire:model="category_id" id="category_id"
                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer">
                        <option value="">Select Category</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>
                    @error('category_id') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="status" class="block text-sm font-semibold text-gray-700 mb-2">Status</label>
                    @can('kursus.atur-harga', $course)
                        <select wire:model="status" id="status"
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer">
                            <option value="draft">📝 Draft</option>
                            <option value="published">✅ Published</option>
                        </select>
                    @else
                        <p class="px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm text-gray-600">
                            {{ $course->status === 'published' ? '✅ Published' : '📝 Draf (Menunggu Persetujuan Admin)' }}
                        </p>
                    @endcan
                    @error('status') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                </div>
            </div>

            <!-- Price -->
            <div class="max-w-xs">
                <label for="price" class="block text-sm font-semibold text-gray-700 mb-2">
                    {{ Gate::allows('kursus.atur-harga', $course) ? 'Price (Rp)' : 'Usulan Harga (Rp)' }} <span class="text-red-500">*</span>
                </label>
                <input type="number" wire:model="price" id="price"
                    @disabled(Gate::denies('kursus.usul-harga', $course))
                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none">
                @error('price') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
            </div>

            <!-- Thumbnail -->
            <div>
                <label for="thumbnail" class="block text-sm font-semibold text-gray-700 mb-2">Thumbnail</label>
                <div class="flex items-start gap-4 max-lg:flex-wrap">
                    @if($thumbnail)
                        <!-- Preview New Upload -->
                        <img src="{{ $thumbnail->temporaryUrl() }}"
                            class="w-32 h-20 object-cover rounded-xl ring-1 ring-gray-200">
                    @elseif($existingThumbnail)
                        <!-- Existing Thumbnail -->
                        <img src="{{ Storage::url($existingThumbnail) }}"
                            class="w-32 h-20 object-cover rounded-xl ring-1 ring-gray-200">
                    @else
                        <!-- Placeholder -->
                        <div class="w-32 h-20 bg-gray-100 rounded-xl flex items-center justify-center">
                            <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z">
                                </path>
                            </svg>
                        </div>
                    @endif

                    <div class="flex-1 max-lg:min-w-0 max-lg:basis-48">
                        <label class="cursor-pointer inline-block">
                            <div
                                class="px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-100 transition text-center flex items-center gap-2">
                                <svg class="w-5 h-5 text-gray-500" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path>
                                </svg>
                                Choose new thumbnail
                            </div>
                            <input type="file" wire:model="thumbnail" class="hidden" accept="image/*">
                        </label>
                        <div wire:loading wire:target="thumbnail" class="text-xs text-indigo-600 mt-2 font-medium">
                            Uploading...</div>
                        <p class="text-xs text-gray-500 mt-2">PNG, JPG, or GIF. Max 2MB.</p>
                        <p class="text-xs text-gray-500 mt-1.5">Gunakan gambar persegi 1:1, misalnya 1080×1080 px. Gambar ini tampil di katalog, beranda, dan dashboard peserta.</p>
                        @error('thumbnail') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            <!-- Description -->
            <div>
                <label for="description" class="block text-sm font-semibold text-gray-700 mb-2">
                    Description (Singkat) <span class="text-red-500">*</span>
                </label>
                <textarea wire:model="description" id="description" rows="3"
                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none resize-none"
                    placeholder="Describe briefly what students will learn..."></textarea>
                @error('description') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
            </div>

            <!-- Long Description -->
            <div>
                <label for="long_description" class="block text-sm font-semibold text-gray-700 mb-2">
                    Long Description (Detail Kursus)
                </label>
                <textarea wire:model="long_description" id="long_description" rows="5"
                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none resize-none"
                    placeholder="Tuliskan deskripsi lengkap mengenai kursus ini..."></textarea>
                @error('long_description') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
            </div>

            <!-- Key Takeaways -->
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-2">
                    Apa yang didapat dari kursus ini? (Key Takeaways)
                </label>
                <div class="space-y-2 mb-3">
                    @foreach($key_takeaways as $index => $takeaway)
                        <div class="flex items-center gap-2">
                            <div class="flex-1 px-4 py-2 bg-indigo-50 border border-indigo-100 rounded-lg text-sm text-indigo-900 flex items-start gap-2">
                                <svg class="w-4 h-4 text-indigo-500 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <span>{{ $takeaway }}</span>
                            </div>
                            <button type="button" wire:click="removeTakeaway({{ $index }})" class="p-2 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-lg transition">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                </svg>
                            </button>
                        </div>
                    @endforeach
                </div>
                <div class="flex gap-2">
                    <input type="text" wire:model.defer="new_takeaway" wire:keydown.enter.prevent="addTakeaway"
                        class="min-w-0 flex-1 px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                        placeholder="Ketik poin lalu tekan Enter atau klik Tambah">
                    <button type="button" wire:click="addTakeaway"
                        class="px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-medium transition-colors whitespace-nowrap">
                        + Tambah
                    </button>
                </div>
                <p class="text-xs text-gray-400 mt-1.5">Contoh: "Mampu membuat website responsive", "Memahami dasar-dasar Laravel", dll.</p>
                @error('key_takeaways') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
            </div>

            @can('kursus.atur-harga', $course)
                <!-- Paket E (E17): masa akses sekali beli -->
                <div class="border-t border-gray-200 pt-6 mt-6" id="masa-akses">
                    <h3 class="text-lg font-bold text-gray-900 mb-1">Masa Akses</h3>
                    <p class="text-xs text-gray-500 mb-4">Berlaku untuk pembelian berikutnya (kursus dan bundle) dan pendaftaran baru ke kursus gratis. Pembelian ulang kursus berbayar memperpanjang dari tanggal habisnya; peserta yang sudah terdaftar tidak berubah. Kursus gratis tidak dijual ulang: peserta berbatas di kursus gratis diperpanjang admin lewat Manual Enrollment (kolom "Akses s.d."). Masa akses peserta dari web utama diatur terpisah (aturan web utama, bukan isian ini), tetapi perpanjangan yang mereka beli di LMS memakai isian ini.</p>
                    <div class="bg-gray-50 rounded-xl p-4">
                        <label for="access_duration_days" class="block text-sm font-semibold text-gray-700 mb-2">Lama akses (hari)</label>
                        <input type="number" wire:model="access_duration_days" id="access_duration_days" min="1" max="3650"
                            class="w-full max-w-xs px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                            placeholder="365">
                        @error('access_duration_days') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                        <p class="text-xs text-gray-500 mt-1">Isi 365 untuk kelas e-learning 12 bulan. Kosong = pembelian baru lewat checkout LMS memberi akses tanpa batas waktu, dan peserta berbatas (termasuk dari web utama) tidak bisa memperpanjang lewat checkout: mereka diarahkan menghubungi admin. Halaman program menyebut masa akses dari isian ini.</p>
                        <p class="text-xs text-gray-500 mt-1">Perpanjangan di LMS hanya tersedia untuk kursus terbit, berbayar, dan punya lama akses. Jangan mengosongkan isian ini untuk kursus yang sedang dijual: penyimpanan ditolak selama masih ada transaksi menunggu pembayaran dari peserta berbatas pada kursus ini (dibuat paling lama 24 jam lalu), karena begitu dilunasi peserta itu menjadi tanpa batas waktu.</p>
                    </div>
                </div>

                <!-- L-3 (integrasi FMS): kode produk di FMS -->
                <div class="border-t border-gray-200 pt-6 mt-6" id="kode-produk-fms">
                    <h3 class="text-lg font-bold text-gray-900 mb-1">Kode Produk FMS</h3>
                    <p class="text-xs text-gray-500 mb-4">Dipakai untuk mencatat penjualan kursus ini ke FMS. Kursus tanpa kode tetap bisa dibeli, tetapi penjualannya ditandai "perlu ditinjau" dan tidak dikirim otomatis sampai kodenya diisi (berlaku untuk transaksi yang lunas sesudahnya).</p>
                    <div class="bg-gray-50 rounded-xl p-4">
                        <label for="fms_product_code" class="block text-sm font-semibold text-gray-700 mb-2">Kode produk</label>
                        <input type="text" wire:model="fms_product_code" id="fms_product_code" maxlength="64"
                            class="w-full max-w-xs px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                            placeholder="EL-PTOT-L4">
                        @error('fms_product_code') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                        <p class="text-xs text-gray-500 mt-1">Format <span class="font-mono">EL-PROGRAM-LEVEL</span>: diawali EL-, huruf besar dan angka, dipisah tanda hubung (mis. EL-PTOT-L4). Kosong = belum ada kode.</p>
                    </div>
                </div>

                <!-- Paket E (E12): e-learning mandiri dan dasar materi sertifikat -->
                <div class="border-t border-gray-200 pt-6 mt-6" id="sertifikat-elearning">
                    <h3 class="text-lg font-bold text-gray-900 mb-1">E-Learning Mandiri dan Sertifikat</h3>
                    <p class="text-xs text-gray-500 mb-4">Tidak mengubah sertifikat yang sudah terbit.</p>
                    <div class="bg-gray-50 rounded-xl p-4 space-y-4">
                        <label class="flex items-start gap-3">
                            <input type="checkbox" wire:model="is_self_paced" id="is_self_paced" class="mt-1 w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                            <span>
                                <span class="block text-sm font-semibold text-gray-700">E-learning mandiri (post-test tanpa batas percobaan)</span>
                                <span class="block text-xs text-gray-500 mt-1">Post-Test yang boleh diulang tidak dibatasi jumlah percobaannya dan nilai terbaik yang dipakai. Pre-Test tetap 1 kali. Kursus yang tidak dicentang tetap memakai batas percobaan di pengaturan Post-Test (standar asesmen BNSP).</span>
                            </span>
                        </label>
                        <div>
                            <label for="material_basis" class="block text-sm font-semibold text-gray-700 mb-2">Dasar Materi (Based on)</label>
                            <input type="text" wire:model="material_basis" id="material_basis" maxlength="1000"
                                class="w-full px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                placeholder="mis. SKKNI No. 88 Tahun 2022 tentang ...">
                            @error('material_basis') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            <p class="text-xs text-gray-500 mt-1">Dicetak di halaman 2 sertifikat. Kosong = barisnya tidak dicetak.</p>
                        </div>
                    </div>
                </div>

                <!-- Paket E (E11): program Sertifikasi BNSP terkait (blok perbandingan di halaman program) -->
                <div class="border-t border-gray-200 pt-6 mt-6" id="program-bnsp-terkait">
                    <h3 class="text-lg font-bold text-gray-900 mb-1">Program Sertifikasi BNSP Terkait</h3>
                    <p class="text-xs text-gray-500 mb-4">Tampil sebagai blok "E-Learning atau Sertifikasi BNSP?" di halaman program. Blok hanya muncul bila tautan di bawah diisi. LMS menjual e-learning mandiri; program BNSP dijual di web utama.</p>

                    <div class="bg-gray-50 rounded-xl p-4 space-y-4">
                        <div>
                            <label for="related_certification_url" class="block text-sm font-semibold text-gray-700 mb-2">Tautan program BNSP di web utama</label>
                            <input type="url" wire:model="related_certification_url" id="related_certification_url"
                                class="w-full px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                placeholder="https://trilogikaedutama.id/...">
                            @error('related_certification_url') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            <p class="text-xs text-gray-500 mt-1">Wajib https:// dan berada di domain web utama. Parameter UTM ditambahkan otomatis.</p>
                        </div>

                        <div>
                            <label for="certification_price_label" class="block text-sm font-semibold text-gray-700 mb-2">Harga program BNSP (teks)</label>
                            <input type="text" wire:model="certification_price_label" id="certification_price_label" maxlength="120"
                                class="w-full px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                placeholder="mulai Rp2.025.000">
                            @error('certification_price_label') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            <p class="text-xs text-gray-500 mt-1">Teks bebas. Angka rupiah pertama dipakai untuk menghitung harga setelah potongan alumni.</p>
                        </div>

                        <div>
                            <label for="certification_requirements" class="block text-sm font-semibold text-gray-700 mb-2">Syarat program BNSP (singkat)</label>
                            <textarea wire:model="certification_requirements" id="certification_requirements" rows="5" maxlength="500"
                                class="w-full px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                placeholder="Warga Negara Indonesia (WNI)&#10;Berusia minimal 21 tahun&#10;Pendidikan minimal D3, atau SMA dengan pengalaman kerja 3 tahun"></textarea>
                            @error('certification_requirements') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            <p class="text-xs text-gray-500 mt-1">Tulis satu syarat per baris; di halaman kursus tampil sebagai poin-poin. Teks yang ditulis menerus tetap dipecah per kalimat.</p>
                        </div>

                        <div>
                            <label for="alumni_discount_percent" class="block text-sm font-semibold text-gray-700 mb-2">Potongan untuk alumni e-learning (%)</label>
                            <input type="number" wire:model="alumni_discount_percent" id="alumni_discount_percent" min="0" max="50"
                                class="w-full max-w-xs px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                placeholder="10">
                            @error('alumni_discount_percent') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            <p class="text-xs text-gray-500 mt-1">0-50. Kalimat potongan alumni baru tampil di halaman program setelah kode alumni bisa ditukar (pengaturan PROGRAM_ALUMNI_CODES_REDEEMABLE).</p>
                        </div>
                    </div>
                </div>
            @endcan

            <!-- Final Assignment Settings -->
            <div class="border-t border-gray-200 pt-6 mt-6">
                <h3 class="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
                    <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                        </path>
                    </svg>
                    Tugas Akhir (Final Assignment)
                </h3>

                <!-- Enable Toggle -->
                <div class="flex items-center gap-3 mb-4">
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" wire:model.live="submission_enabled" class="sr-only peer">
                        <div
                            class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-indigo-100 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600">
                        </div>
                    </label>
                    <span class="text-sm font-medium text-gray-700">Aktifkan Tugas Akhir</span>
                </div>

                @if($submission_enabled)
                    <div class="bg-indigo-50 rounded-xl p-4 space-y-4">
                        <!-- Submission Validity Days -->
                        <div>
                            <label for="submission_validity_days" class="block text-sm font-semibold text-gray-700 mb-2">
                                Masa Berlaku Tugas (Hari)
                            </label>
                            <input type="number" wire:model="submission_validity_days" id="submission_validity_days" min="1"
                                class="w-full max-w-xs px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                placeholder="30">
                            <p class="text-xs text-gray-500 mt-1">Batas waktu pengumpulan tugas dihitung dari tanggal mulai kursus.</p>
                            @error('submission_validity_days') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                        </div>

                        <!-- Deadline -->
                        <div>
                            <label for="submission_deadline" class="block text-sm font-semibold text-gray-700 mb-2">
                                Deadline Pengumpulan
                            </label>
                            <input type="datetime-local" wire:model="submission_deadline" id="submission_deadline"
                                class="w-full max-w-xs px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none">
                            @error('submission_deadline') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p>
                            @enderror
                            <p class="text-xs text-gray-500 mt-1">Kosongkan jika tidak ada deadline.</p>
                        </div>

                        <!-- Instructions -->
                        <div>
                            <label for="submission_instructions" class="block text-sm font-semibold text-gray-700 mb-2">
                                Instruksi untuk Siswa
                            </label>
                            <textarea wire:model="submission_instructions" id="submission_instructions" rows="4"
                                class="w-full px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none resize-none"
                                placeholder="Jelaskan tugas akhir yang harus dikumpulkan, format file, dll..."></textarea>
                            @error('submission_instructions') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- BNSP Certification Link -->
                        <div>
                            <label for="bnsp_certification_link" class="block text-sm font-semibold text-gray-700 mb-2">
                                Link Sertifikasi BNSP
                            </label>
                            <input type="url" wire:model="bnsp_certification_link" id="bnsp_certification_link"
                                class="w-full px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                placeholder="https://lsp.trilogika.id/register/...">
                            @error('bnsp_certification_link') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p>
                            @enderror
                            <p class="text-xs text-gray-500 mt-1">Opsional, cara lama. Dipakai hanya bila kolom "Tautan program BNSP di web utama" kosong. Tombol tampil setelah peserta lulus (dan tugas akhirnya disetujui, bila tugas akhir aktif).</p>
                        </div>

                        <div class="flex items-center gap-2 text-sm text-indigo-700 bg-indigo-100 px-3 py-2 rounded-lg">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            Siswa yang sudah enroll akan melihat form pengumpulan tugas di halaman materi.
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <!-- Footer -->
        <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex items-center justify-end gap-3">
            <a href="{{ route('admin.courses.index') }}"
                class="px-5 py-2.5 text-gray-700 font-medium hover:bg-gray-200 rounded-xl transition-all">
                Cancel
            </a>
            <button type="submit"
                class="px-6 py-2.5 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white font-semibold rounded-xl shadow-lg shadow-indigo-500/25 hover:shadow-indigo-500/40 transition-all flex items-center">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4">
                    </path>
                </svg>
                Update Course
            </button>
        </div>
    </form>

    {{-- Paket E (E5): konten halaman program. Hanya admin (instruktur tidak melihatnya; komponen juga menolak 403 sendiri, usulan N3). --}}
    @can('kursus.ubah-halaman-program', $course)
        <div class="px-6 pb-6">
            @livewire('admin.course-program-content', ['course' => $course], key('program-content-'.$course->id))
            @livewire('admin.course-faq-manager', ['course' => $course], key('program-faq-'.$course->id))
            @livewire('admin.course-testimonial-manager', ['course' => $course], key('program-testimonials-'.$course->id))
            @livewire('admin.course-instructor-profile', ['course' => $course], key('program-instructor-'.$course->id))
        </div>
    @endcan
</div>
