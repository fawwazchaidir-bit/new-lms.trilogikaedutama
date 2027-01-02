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
        // Sebelum mulai, $questions berisi seluruh bank (pratinjau): tampilkan jumlah soal PER PERCOBAAN.
        $soalCount = ($currentAttempt || $submitted) ? $questions->count() : $postTest->questionsPerAttempt();
    @endphp
    @if (session()->has('error'))
        <div class="mb-4 p-3 bg-red-100 text-red-700 rounded-lg text-sm">
            {{ session('error') }}
        </div>
    @endif

    <!-- Header -->
    <div class="mb-6">
        <h2 class="text-xl font-bold text-gray-900">{{ $postTest->title }}</h2>
        @if($postTest->description)
            <p class="text-sm text-gray-600 mt-1">{{ $postTest->description }}</p>
        @endif
        <div class="flex items-center gap-4 mt-2 text-sm text-gray-500">
            <span>{{ $soalCount }} Soal</span>
            <span>Nilai min: {{ $postTest->passing_score }}%</span>
            @if($postTest->duration_minutes)
                <span>Durasi: {{ $postTest->duration_minutes }} menit</span>
            @endif
        </div>
    </div>

    @if($submitted)
        <!-- Results -->
        <div class="bg-white border border-gray-200 rounded-xl p-6 text-center">
            <div class="mb-4">
                @if($passed)
                    <div class="w-20 h-20 mx-auto bg-green-100 rounded-full flex items-center justify-center mb-4">
                        <svg class="w-10 h-10 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                        </svg>
                    </div>
                    <h3 class="text-2xl font-bold text-green-600">Selamat, Anda Lulus!</h3>
                @else
                    <div class="w-20 h-20 mx-auto bg-red-100 rounded-full flex items-center justify-center mb-4">
                        <svg class="w-10 h-10 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                            </path>
                        </svg>
                    </div>
                    <h3 class="text-2xl font-bold text-red-600">Belum Lulus</h3>
                @endif
            </div>

            <div class="text-4xl font-bold text-gray-900 mb-2">{{ number_format($score, 1) }}%</div>
            <p class="text-gray-500 mb-6">Nilai minimum: {{ $postTest->passing_score }}%</p>

            @if(count($moduleScores) > 0)
                <div class="max-w-md mx-auto mb-6 text-left">
                    <p class="text-sm font-semibold text-gray-700 mb-1">Hasil per Unit Kompetensi</p>
                    <p class="text-xs text-gray-500 mb-2">Informasi untuk belajar; bukan syarat kelulusan terpisah.</p>
                    <div class="space-y-2">
                        @foreach($moduleScores as $row)
                            <div>
                                <div class="flex justify-between text-xs text-gray-600 mb-1">
                                    <span>{{ $row['title'] }}</span>
                                    <span>{{ $row['earned'] }}/{{ $row['total'] }} poin ({{ number_format($row['percent'], 0) }}%)</span>
                                </div>
                                <div class="w-full bg-gray-200 rounded-full h-2">
                                    <div class="h-2 rounded-full bg-indigo-500" style="width: {{ $row['percent'] }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if(!$passed && $postTest->allow_retry)
                @if($postTest->canUserRetry(auth()->id()))
                    <button wire:click="retryPostTest"
                        class="px-6 py-3 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition">
                        Coba Lagi
                    </button>
                    <p class="text-sm text-gray-500 mt-3">
                        @if($postTest->hasUnlimitedAttempts())
                            Anda boleh mengulang Post-Test sampai lulus (percobaan ke-{{ $postTest->completedAttemptsCount(auth()->id()) + 1 }} berikutnya).
                        @else
                            Sisa kesempatan: {{ $postTest->remainingAttempts(auth()->id()) }} dari {{ $postTest->maxAttempts() }} percobaan.
                        @endif
                        @if($postTest->usesModuleBank() || $postTest->effectiveBankCount())
                            Soal pada percobaan berikutnya diambil ulang dari bank soal.
                        @endif
                    </p>
                @else
                    <p class="text-red-500 font-medium">Kesempatan mengerjakan Post-Test telah habis ({{ $postTest->maxAttempts() }}x percobaan).</p>
                    <p class="text-sm text-gray-500 mt-1">Silakan hubungi instruktur atau admin untuk langkah selanjutnya.</p>
                @endif
            @endif
        </div>

        {{-- Pre-Test vs Post-Test Comparison --}}
        @if($preTestScore !== null)
            @php
                $gain = $score - $preTestScore;
                $normalizedGain = $preTestScore < 100 ? round(($score - $preTestScore) / (100 - $preTestScore) * 100, 1) : 0;
            @endphp
            <div class="bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-200 rounded-xl p-6 mt-4">
                <h4 class="text-sm font-semibold text-blue-800 mb-4 flex items-center gap-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z">
                        </path>
                    </svg>
                    Perbandingan Hasil Belajar
                </h4>
                <div class="grid grid-cols-1 min-[480px]:grid-cols-3 gap-4 text-center">
                    <!-- Pre-Test -->
                    <div class="bg-white rounded-lg p-4 shadow-sm">
                        <p class="text-xs text-gray-500 mb-1">Pre-Test</p>
                        <p class="text-2xl font-bold text-blue-600">{{ number_format($preTestScore, 1) }}%</p>
                        <p class="text-xs text-gray-400">Pemahaman Awal</p>
                    </div>
                    <!-- Post-Test -->
                    <div class="bg-white rounded-lg p-4 shadow-sm">
                        <p class="text-xs text-gray-500 mb-1">Post-Test</p>
                        <p class="text-2xl font-bold text-indigo-600">{{ number_format($score, 1) }}%</p>
                        <p class="text-xs text-gray-400">Hasil Akhir</p>
                    </div>
                    <!-- Learning Gain -->
                    <div class="bg-white rounded-lg p-4 shadow-sm">
                        <p class="text-xs text-gray-500 mb-1">Peningkatan</p>
                        <p
                            class="text-2xl font-bold {{ $gain > 0 ? 'text-green-600' : ($gain < 0 ? 'text-red-600' : 'text-gray-600') }}">
                            {{ $gain > 0 ? '+' : '' }}{{ number_format($gain, 1) }}
                        </p>
                        <p class="text-xs text-gray-400">poin</p>
                    </div>
                </div>
                <!-- Progress Bar -->
                <div class="mt-4">
                    <div class="flex items-center justify-between text-xs text-gray-500 mb-1">
                        <span>Pre-Test: {{ number_format($preTestScore, 1) }}%</span>
                        <span>Post-Test: {{ number_format($score, 1) }}%</span>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-3 relative overflow-hidden">
                        <div class="absolute left-0 top-0 h-full bg-blue-300 rounded-full transition-all"
                            style="width: {{ $preTestScore }}%"></div>
                        <div class="absolute left-0 top-0 h-full bg-indigo-500 rounded-full transition-all"
                            style="width: {{ $score }}%"></div>
                    </div>
                </div>
                <p class="text-xs text-center mt-3 {{ $gain > 0 ? 'text-green-700' : 'text-gray-600' }}">
                    @if($gain > 20)
                        🎉 Peningkatan yang luar biasa! Anda telah banyak belajar.
                    @elseif($gain > 0)
                        📈 Bagus! Pemahaman Anda meningkat setelah mengikuti kursus ini.
                    @elseif($gain == 0)
                        ➡️ Skor Anda tetap sama. Coba review materi yang belum dikuasai.
                    @else
                        💡 Skor Anda menurun. Mungkin perlu mengulang beberapa materi.
                    @endif
                </p>
            </div>
        @endif

        <!-- Review Answers: kunci jawaban baru dibuka setelah lulus (kebijakan ujian BNSP) -->
        @if(!$passed)
            <div class="mt-6 bg-gray-50 border border-gray-200 rounded-lg p-4 text-sm text-gray-600">
                🔒 Rincian jawaban benar/salah per soal dibuka setelah Anda lulus. Gunakan hasil per Unit Kompetensi di atas sebagai
                petunjuk materi yang perlu dipelajari ulang.
            </div>
        @else
        <div class="mt-6 space-y-4">
            <h3 class="text-lg font-semibold text-gray-900">Review Jawaban</h3>
            @foreach($questions as $index => $question)
                @php
                    $selectedOptionId = $answers[$question->id] ?? null;
                    $correctOption = $question->options->firstWhere('is_correct', true);
                    $isCorrect = $selectedOptionId && $correctOption && $selectedOptionId == $correctOption->id;
                @endphp
                <div class="bg-white border {{ $isCorrect ? 'border-green-200' : 'border-red-200' }} rounded-lg p-4">
                    <div class="flex items-start gap-2 mb-3">
                        <span
                            class="w-6 h-6 rounded-full {{ $isCorrect ? 'bg-green-500' : 'bg-red-500' }} text-white flex items-center justify-center text-xs font-medium flex-shrink-0">
                            {{ $index + 1 }}
                        </span>
                        <p class="text-gray-900 font-medium flex-1">{{ $question->question_text }}</p>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2 ml-0 lg:ml-8">
                        @foreach($this->getShuffledOptions($question) as $option)
                            @php
                                $isSelected = $selectedOptionId == $option->id;
                                $isOptionCorrect = $option->is_correct;
                            @endphp
                            <div class="flex items-center gap-2 p-2 rounded-lg text-sm
                                            @if($isSelected && $isOptionCorrect) bg-green-50 text-green-800 border border-green-200
                                            @elseif($isSelected && !$isOptionCorrect) bg-red-50 text-red-800 border border-red-200
                                            @else text-gray-600
                                            @endif">
                                <span class="w-5 h-5 rounded-full border flex items-center justify-center text-xs flex-shrink-0
                                                @if($isSelected && $isOptionCorrect) bg-green-500 border-green-500 text-white
                                                @elseif($isSelected && !$isOptionCorrect) bg-red-500 border-red-500 text-white
                                                @else border-gray-300
                                                @endif">
                                    @if($isSelected)✓@endif
                                </span>
                                {{ $option->option_text }}
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
        @endif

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
                                        $wire.submitPostTest();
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
            $peringatanKirim = 'Jawaban tidak dapat diubah setelah submit.';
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
                <button wire:click="submitPostTest"
                    wire:confirm="{{ $konfirmasiAwal }}" data-konfirmasi="{{ json_encode($templatKonfirmasi, JSON_UNESCAPED_UNICODE) }}" wire:ignore x-effect="$el.setAttribute('wire:confirm', konfirmasi($el, {{ $questions->count() }}))"
                    class="px-6 py-3 max-lg:px-4 max-lg:whitespace-nowrap bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition">
                    Submit Post-Test
                </button>
            </div>
        </div>

    @else
        <!-- Start Screen -->
        <div class="bg-white border border-gray-200 rounded-xl p-8 text-center">
            <div class="w-20 h-20 mx-auto bg-indigo-100 rounded-full flex items-center justify-center mb-4">
                <svg class="w-10 h-10 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
            </div>

            <h3 class="text-xl font-bold text-gray-900 mb-2">Siap Mengerjakan Post-Test?</h3>
            <p class="text-gray-500 mb-6">{{ $soalCount }} soal pilihan ganda</p>

            <div class="bg-gray-50 rounded-lg p-4 text-sm text-gray-600 mb-6 text-left max-w-md mx-auto">
                <ul class="space-y-2">
                    <li class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-indigo-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd"
                                d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                clip-rule="evenodd"></path>
                        </svg>
                        Nilai minimum kelulusan: {{ $postTest->passing_score }}%
                    </li>
                    @if($postTest->duration_minutes)
                        <li class="flex items-center gap-2">
                            <svg class="w-4 h-4 text-indigo-500" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd"
                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z"
                                    clip-rule="evenodd"></path>
                            </svg>
                            Waktu: {{ $postTest->duration_minutes }} menit
                        </li>
                    @endif
                    <li class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-indigo-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd"
                                d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                clip-rule="evenodd"></path>
                        </svg>
                        @if($postTest->allow_retry && $postTest->hasUnlimitedAttempts())
                            Percobaan tanpa batas (percobaan ke-{{ $postTest->completedAttemptsCount(auth()->id()) + 1 }}); nilai terbaik yang dipakai, soal diacak dari bank soal pada tiap percobaan
                        @elseif($postTest->allow_retry)
                            Maksimal {{ $postTest->maxAttempts() }}x percobaan (sisa {{ $postTest->remainingAttempts(auth()->id()) }}x); soal diacak dari bank soal pada tiap percobaan
                        @else
                            Hanya 1x percobaan
                        @endif
                    </li>
                </ul>
            </div>

            @if($postTest->canUserRetry(auth()->id()))
                <button wire:click="startAttempt" @click="mulai = true"
                    class="px-6 py-3 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition">
                    Mulai Post-Test
                </button>
            @else
                <p class="text-red-500">Anda sudah tidak dapat mengerjakan Post-Test ini.</p>
            @endif
        </div>
    @endif
</div>