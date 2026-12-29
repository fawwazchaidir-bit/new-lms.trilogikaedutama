<div x-data="{
        mulai: false,
        // L-16a: pilihan yang belum dikonfirmasi server ({ soalId: opsiId }), HANYA untuk tampilan: sentuhan langsung tampak terpilih, juga
        // saat permintaan lain (poll simpan 5 detik) sedang berjalan dan jaringan lambat. $answers di server tetap sumber kebenaran:
        // entri dibuang begitu permintaan selectOption-nya DIBALAS server (berhasil atau gagal), lalu kelas dari server yang berlaku.
        // Atribut ini sengaja konstan (tanpa nilai server): bila berubah antar-render, Alpine membuat objek data baru.
        p: {},
        habis: false,
        off: null,
        init() {
            try {
                this.off = $wire.$hook('commit', ({ commit, succeed, fail }) => {
                    const kirim = commit.calls.filter((c) => c.method === 'selectOption');
                    if (!kirim.length) return;
                    const bersih = () => kirim.forEach((c) => { if (this.p[c.params[0]] === Number(c.params[1])) delete this.p[c.params[0]]; });
                    succeed(bersih);
                    fail(bersih);
                });
            } catch (e) {}
        },
        destroy() { if (this.off) this.off(); },
        kelas(el) {
            const s = this.p[el.dataset.q];
            return s === undefined ? '' : (s === Number(el.dataset.o) ? 'opsi-dipilih' : 'opsi-lain');
        },
        // Rapi-rapi K1: jumlah soal terjawab = jawaban yang SUDAH dikonfirmasi server ($wire.answers, reaktif) digabung dengan pilihan lokal yang belum dibalas (p).
        terjawab() {
            const s = new Set();
            const a = $wire.answers || {};
            for (const q in a) { if (a[q] !== null && a[q] !== undefined) s.add(q); }
            for (const q in this.p) s.add(q);
            return s.size;
        },
        // Rapi-rapi K3: aria-pressed: pilihan lokal (belum dibalas) lebih dulu, selain itu jawaban server.
        dipilih(el) {
            const s = this.p[el.dataset.q];
            return s === undefined ? ($wire.answers || {})[el.dataset.q] == el.dataset.o : s === Number(el.dataset.o);
        },
        // Rapi-rapi K2: teks dialog kirim: tiga templat ditulis server (data-konfirmasi); ':n' diganti jumlah soal kosong SEKARANG; habis = waktu klien 0.
        konfirmasi(el, total) {
            const t = JSON.parse(el.dataset.konfirmasi);
            const kosong = total - this.terjawab();
            if (kosong <= 0) return t.semua;
            return (this.habis ? t.habis : t.kosong).replace(':n', kosong);
        }
    }">
    @php
        // L-11: sebelum percobaan dibuat, $questions kosong (bank tidak dimuat): tampilkan jumlah soal PER PESERTA, bukan jumlah bank.
        // Sesudah percobaan dibuat, jumlah snapshot yang dipakai (juga di penghitung "x/y soal dijawab").
        $soalCount = ($currentAttempt || $submitted) ? $questions->count() : $preTest->questionsPerAttempt();
    @endphp
    @if (session()->has('error'))
        <div class="mb-4 p-3 bg-red-100 text-red-700 rounded-lg text-sm">
            {{ session('error') }}
        </div>
    @endif

    <!-- Header -->
    <div class="mb-6">
        <h2 class="text-xl font-bold text-gray-900">{{ $preTest->title }}</h2>
        @if($preTest->description)
            <p class="text-sm text-gray-600 mt-1">{{ $preTest->description }}</p>
        @endif
        <div class="flex items-center gap-4 mt-2 text-sm text-gray-500">
            <span>{{ $soalCount }} Soal</span>
            @if($preTest->duration_minutes)
                <span>Durasi: {{ $preTest->duration_minutes }} menit</span>
            @endif
            <span class="text-amber-600 font-medium">Diagnostik — tidak mempengaruhi nilai akhir</span>
        </div>
    </div>

    @if($submitted)
        <!-- Results -->
        <div class="bg-white border border-gray-200 rounded-xl p-6 text-center">
            <div class="mb-4">
                <div class="w-20 h-20 mx-auto bg-blue-100 rounded-full flex items-center justify-center mb-4">
                    <svg class="w-10 h-10 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01">
                        </path>
                    </svg>
                </div>
                <h3 class="text-2xl font-bold text-gray-900">Pre-Test Selesai</h3>
            </div>

            <div class="text-4xl font-bold text-gray-900 mb-2">{{ number_format($score, 1) }}%</div>
            <p class="text-gray-500 mb-2">Skor pemahaman awal Anda</p>
            <p class="text-sm text-amber-600">
                <svg class="w-4 h-4 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                Skor ini hanya sebagai referensi. Bandingkan nanti dengan hasil Post-Test Anda.
            </p>
            <p class="text-sm text-gray-500 mt-2">
                Pembahasan soal akan tersedia setelah Anda menyelesaikan Post-Test.
            </p>

            {{-- Button to navigate to first module --}}
            @php
                $course = $preTest->course;
                $firstModule = $course->modules()->orderBy('order')->first();
                $firstLesson = $firstModule ? $firstModule->lessons()->orderBy('order')->first() : null;
            @endphp
            @if($firstLesson)
                <a href="{{ route('classroom.show', [$course->slug, $firstLesson->slug]) }}"
                    class="inline-flex items-center gap-2 mt-5 px-6 py-3 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition shadow-sm">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z">
                        </path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    Mulai Belajar
                </a>
            @endif
        </div>

    @elseif($currentAttempt)
        <!-- Active Attempt -->
        @php
            // Dihitung sekali: dipakai bar waktu, bar kirim, dan teks konfirmasi kirim.
            $answered = collect($answers)->filter(fn($v) => !is_null($v))->count();
            $kosong = $questions->count() - $answered;
        @endphp
        {{-- L-16a: di bawah lg bar waktu = SATU baris (~40px) yang menempel TEPAT di bawah header: sisa waktu + jumlah terjawab. Dari lg ke
             atas sama seperti semula. wire:poll, nilai server di x-data timer, dan hitung mundur dari deadline TIDAK diubah. --}}
        @if($remainingSeconds !== null)
            <div class="sticky top-0 z-10 bg-yellow-50 border border-yellow-200 rounded-lg p-3 mb-4 flex items-center justify-between max-lg:top-[var(--kelas-header)] max-lg:z-20 max-lg:-mx-4 max-lg:h-10 max-lg:justify-start max-lg:gap-2 max-lg:rounded-none max-lg:border-x-0 max-lg:border-t-0 max-lg:px-4 max-lg:py-0"
                wire:poll.30s="refreshRemainingTime" wire:poll.5s="saveAnswers">
                <span class="text-sm font-medium text-yellow-800 max-lg:text-xs">Waktu Tersisa:</span>
                <span class="text-lg font-bold text-yellow-800 max-lg:text-base max-lg:tabular-nums" x-data="{ 
                                seconds: {{ (int) $remainingSeconds }},
                                deadline: Date.now() + {{ (int) $remainingSeconds }} * 1000,
                                formatTime(secs) {
                                    const mins = Math.floor(secs / 60);
                                    const remainingSecs = secs % 60;
                                    return mins + ':' + String(remainingSecs).padStart(2, '0');
                                }
                            }" x-effect="habis = seconds <= 0" x-init="
                                $watch('seconds', value => {
                                    if (value <= 0) {
                                        $wire.submitPreTest();
                                    }
                                });
                                // Hitung dari deadline absolut: tab/HP yang tidur tidak membuat timer melenceng
                                const tick = () => { seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000)); };
                                setInterval(tick, 1000);
                                document.addEventListener('visibilitychange', () => { if (!document.hidden) tick(); });
                            " x-text="formatTime(seconds)">
                </span>
                <span class="ml-auto text-sm font-semibold text-yellow-900 tabular-nums lg:hidden" data-terjawab x-text="terjawab() + '/{{ $questions->count() }} terjawab'">{{ $answered }}/{{ $questions->count() }} terjawab</span>
            </div>
        @endif

        {{-- wire:key: daftar soal selalu elemen BARU saat peserta menekan Mulai (bukan hasil morph dari layar awal), jadi x-init berjalan hanya pada
             transisi itu: gulir ke soal 1 (di bawah lg) setelah Mulai, dan TIDAK memaksa gulir saat halaman dimuat ulang di tengah tes (mulai = false). --}}
        <div class="space-y-4" wire:key="soal-aktif" x-init="$nextTick(() => { if (mulai) { mulai = false; if (window.innerWidth < 1024) $el.firstElementChild?.scrollIntoView({ block: 'start' }); } })">
            @foreach($questions as $index => $question)
                <div class="bg-white border border-gray-200 rounded-lg p-4 max-lg:p-3 {{ $remainingSeconds !== null ? 'scroll-mt-[calc(var(--kelas-header)+3.5rem)]' : 'scroll-mt-[calc(var(--kelas-header)+1rem)]' }}">
                    <div class="flex items-start gap-2 mb-3">
                        <span
                            class="w-6 h-6 rounded-full bg-indigo-500 text-white flex items-center justify-center text-xs font-medium flex-shrink-0">
                            {{ $index + 1 }}
                        </span>
                        <div class="flex-1">
                            <p class="text-gray-900 font-medium">{{ $question->question_text }}</p>
                            <span class="text-xs text-gray-400">{{ $question->point }} poin</span>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2 ml-0 lg:ml-8">
                        @foreach($this->getShuffledOptions($question) as $option)
                            <button wire:click="selectOption({{ $question->id }}, {{ $option->id }})" type="button"
                                data-q="{{ $question->id }}" data-o="{{ $option->id }}" @click="p[$el.dataset.q] = Number($el.dataset.o)" :class="kelas($el)"
                                aria-pressed="{{ ($answers[$question->id] ?? null) == $option->id ? 'true' : 'false' }}" :aria-pressed="dipilih($el)"
                                class="flex items-center gap-2 p-3 rounded-lg text-sm text-left transition max-lg:min-h-[48px] max-lg:text-[16px] {{ $remainingSeconds !== null ? 'max-lg:scroll-mt-[calc(var(--kelas-header)+3.5rem)]' : 'max-lg:scroll-mt-[calc(var(--kelas-header)+1rem)]' }} max-lg:scroll-mb-36
                                                {{ ($answers[$question->id] ?? null) == $option->id
                            ? 'bg-indigo-100 border-2 border-indigo-500 text-indigo-800'
                            : 'bg-gray-50 border border-gray-200 hover:border-indigo-300 text-gray-700' }}">
                                <span
                                    class="opsi-bulat w-5 h-5 rounded-full border-2 flex items-center justify-center text-xs flex-shrink-0
                                                {{ ($answers[$question->id] ?? null) == $option->id
                            ? 'bg-indigo-500 border-indigo-500 text-white'
                            : 'border-gray-300' }}">
                                    @if(($answers[$question->id] ?? null) == $option->id)✓@endif
                                </span>
                                {{ $option->option_text }}
                            </button>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        <!-- Submit Button -->
        @php
            // Rapi-rapi K2: tiga templat dialog kirim ditulis SEKALI di sini (satu sumber). Server hanya menentukan templat awal ($konfirmasiAwal, untuk
            // render pertama dan tanpa JS); sesudahnya klien memilih templat menurut jumlah soal kosong SEKARANG dan waktu klien (lihat konfirmasi() di
            // x-data akar). Tombol kirim diberi wire:ignore karena morph server menimpa wire:confirm dengan teks yang basi.
            $peringatanKirim = 'Pre-Test hanya bisa dikerjakan 1 kali.';
            $berbatasWaktu = $remainingSeconds !== null;
            $templatKonfirmasi = [
                'semua' => 'Yakin ingin submit? '.$peringatanKirim,
                'kosong' => ':n soal belum dijawab. '.($berbatasWaktu ? 'Selama waktu masih ada, tes' : 'Tes').' baru bisa dikirim setelah semua soal terjawab. '.$peringatanKirim,
                'habis' => ':n soal belum dijawab. Waktu sudah habis: soal kosong tidak mendapat poin. Yakin ingin submit? '.$peringatanKirim,
            ];
            $konfirmasiAwal = $kosong > 0 ? str_replace(':n', $kosong, $templatKonfirmasi['kosong']) : $templatKonfirmasi['semua'];
        @endphp
        {{-- L-16a: menempel di dasar layar TANPA celah (di HP juga di atas area aman iPhone); konfirmasi menyebut jumlah soal yang masih kosong. --}}
        <div class="kelas-bar-bawah sticky bottom-0 z-20 bg-white border-t border-gray-200 p-4 mt-6 -mx-4 -mb-4 max-lg:pb-[max(1rem,env(safe-area-inset-bottom))]">
            {{-- Pesan galat server (mis. masih ada soal kosong dan waktu belum habis) tampil di bagian ATAS komponen, jauh dari bar ini saat daftar
                 soal digulir; di HP salinannya ditaruh di sini supaya peserta yang menekan Kirim tidak mengira tombolnya mati. Server tidak diubah. --}}
            @if (session()->has('error'))
                <p role="alert" class="mb-2 text-sm font-medium text-red-600 lg:hidden" data-galat-kirim>{{ session('error') }}</p>
            @endif
            <div class="flex items-center justify-between max-lg:gap-3">
                <div class="text-sm text-gray-500 max-sm:text-xs" x-text="terjawab() + '/{{ $questions->count() }} soal dijawab'">
                    {{ $answered }}/{{ $questions->count() }} soal dijawab
                </div>
                <button wire:click="submitPreTest" wire:confirm="{{ $konfirmasiAwal }}" data-konfirmasi="{{ json_encode($templatKonfirmasi, JSON_UNESCAPED_UNICODE) }}" wire:ignore x-effect="$el.setAttribute('wire:confirm', konfirmasi($el, {{ $questions->count() }}))"
                    class="px-6 py-3 max-lg:px-4 max-lg:whitespace-nowrap bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition">
                    Submit Pre-Test
                </button>
            </div>
        </div>

    @else
        <!-- Start Screen -->
        <div class="bg-white border border-gray-200 rounded-xl p-8 text-center">
            <div class="w-20 h-20 mx-auto bg-blue-100 rounded-full flex items-center justify-center mb-4">
                <svg class="w-10 h-10 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01">
                    </path>
                </svg>
            </div>

            <h3 class="text-xl font-bold text-gray-900 mb-2">Siap Mengerjakan Pre-Test?</h3>
            <p class="text-gray-500 mb-1">{{ $soalCount }} soal pilihan ganda</p>
            <p class="text-sm text-amber-600 mb-6">Pre-Test ini untuk mengukur pemahaman awal Anda sebelum memulai course.
            </p>

            <div class="bg-gray-50 rounded-lg p-4 text-sm text-gray-600 mb-6 text-left max-w-md mx-auto">
                <ul class="space-y-2">
                    @if($preTest->duration_minutes)
                        <li class="flex items-center gap-2">
                            <svg class="w-4 h-4 text-blue-500" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd"
                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z"
                                    clip-rule="evenodd"></path>
                            </svg>
                            Waktu: {{ $preTest->duration_minutes }} menit
                        </li>
                    @endif
                    <li class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-blue-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd"
                                d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                clip-rule="evenodd"></path>
                        </svg>
                        Hanya 1x percobaan
                    </li>
                    <li class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-amber-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd"
                                d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z"
                                clip-rule="evenodd"></path>
                        </svg>
                        Tidak mempengaruhi nilai akhir
                    </li>
                </ul>
            </div>

            @if($preTest->canUserRetry(auth()->id()))
                <button wire:click="startAttempt" @click="mulai = true"
                    class="px-6 py-3 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition">
                    Mulai Pre-Test
                </button>
            @else
                <p class="text-gray-500">Anda sudah pernah mengerjakan Pre-Test ini.</p>
            @endif
        </div>
    @endif
</div>