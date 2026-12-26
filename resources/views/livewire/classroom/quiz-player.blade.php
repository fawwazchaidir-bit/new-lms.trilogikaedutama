<div 
    class="lg:bg-white dark:lg:bg-gray-800 lg:rounded-2xl lg:shadow-sm lg:border lg:border-gray-200 dark:lg:border-gray-700 p-0 lg:p-12 w-full max-w-4xl mx-auto"
    x-data="{
        quizStarted: @js($quizStarted),
        remainingTime: {{ $remainingTime ?? 'null' }},
        timeLimit: {{ $timeLimit ?? 'null' }},
        timerInterval: null,
        deadline: null,
        expiredDone: false,
        expiredAt: 0,
        
        init() {
            if (this.quizStarted && this.timeLimit && this.remainingTime > 0) {
                this.startTimer();
            }
            
            // Listen for quiz started event
            // Dikirim server saat attempt dimulai (nilai waktu selalu dari server)
            Livewire.on('quiz-started', (e) => {
                const d = Array.isArray(e) ? e[0] : e;
                if (d && d.timeLimit) {
                    this.quizStarted = true;
                    this.timeLimit = d.timeLimit;
                    this.remainingTime = d.remainingTime;
                    this.startTimer();
                }
            });
        },
        
        startTimer() {
            if (this.timerInterval) clearInterval(this.timerInterval);
            // Hitung dari deadline absolut: tab/HP yang tidur tidak membuat timer melenceng dari server
            this.deadline = Date.now() + this.remainingTime * 1000;
            this.expiredDone = false;
            this.expiredAt = 0;
            this.timerInterval = setInterval(() => this.tick(), 1000);
            document.addEventListener('visibilitychange', () => { if (!document.hidden && this.deadline) this.tick(); });
        },

        tick() {
            this.remainingTime = Math.max(0, Math.ceil((this.deadline - Date.now()) / 1000));
            if (this.remainingTime <= 0) this.expire();
        },

        // Waktu habis: minta server menutup attempt. Bila jaringan putus saat itu, request gagal dan promise $wire TIDAK pernah
        // selesai, jadi diulang tiap 5 detik sampai server membalas (tanpa ini peserta macet di 00:00 sampai reload).
        expire() {
            if (this.expiredDone || (this.expiredAt && Date.now() - this.expiredAt < 5000)) return;
            this.expiredAt = Date.now();
            $wire.timeExpired().then(() => {
                this.expiredDone = true;
                clearInterval(this.timerInterval);
                this.deadline = null;
            });
        },
        
        formatTime(seconds) {
            if (!seconds) return '00:00';
            seconds = Math.floor(seconds);
            const mins = Math.floor(seconds / 60);
            const secs = seconds % 60;
            return `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
        }
    }"
    x-init="init()"
>

    @if (session()->has('error'))
        <div class="mb-6 p-4 bg-red-100 text-red-700 rounded-lg">
            {{ session('error') }}
        </div>
    @endif

    {{-- L-16a: pewaktu kuis dipindah ke blok kuis aktif di bawah (satu elemen, dua tampilan): di bawah lg bar satu baris yang menempel di bawah header,
         dari lg ke atas kartu melayang di kanan atas seperti semula. Dulu kartu melayang itu tampil di semua ukuran dan menutupi menu akun di HP. --}}

    @php
        // Sebelum kuis dimulai $questions masih kosong, jadi judul menampilkan "0 pertanyaan" padahal layar awal menyebut jumlah yang benar.
        // Pakai sumber yang sama dengan baris "Siap Mengerjakan Quiz?"; sesudah mulai/selesai, jumlah soal yang terkunci pada percobaan itu.
        $jumlahSoal = count($questions) > 0 ? count($questions) : $lesson->quizQuestionCount($lesson->questions()->count());
    @endphp
    <!-- Quiz Header -->
    <div class="mb-8 text-center">
        <h2 class="text-xl font-bold text-gray-900 dark:text-white mb-2">{{ $lesson->title }}</h2>
        <p class="text-gray-600 dark:text-gray-400">
            {{ $jumlahSoal }} pertanyaan • Nilai minimum: {{ $lesson->passing_score ?? 70 }}%
            @if($lesson->quiz_time_limit)
                • Waktu: {{ $lesson->quiz_time_limit }} menit
            @endif
        </p>
        
        <!-- Remaining Attempts -->
        @if($remainingAttempts !== null && !$submitted)
            <div class="mt-2 inline-block px-3 py-1 rounded-full text-sm 
                        {{ $remainingAttempts <= 1 ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700' }}">
                ⚠️ Sisa kesempatan: {{ $remainingAttempts }}x
            </div>
        @endif
    </div>

    @if($noMoreAttempts && !$passed && !$quizStarted)
        <!-- No More Attempts -->
        <div class="text-center py-12">
            <svg class="w-20 h-20 mx-auto text-red-400 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
            </svg>
            <h3 class="text-lg font-bold text-red-600 mb-2">Kesempatan Mengerjakan Quiz Telah Habis</h3>
            <p class="text-gray-500">Skor terbaik Anda: {{ $lastAttempt?->score ?? 0 }}%</p>
        </div>
    @elseif(!$quizStarted && !$submitted)
        <!-- Start Quiz Screen -->
        <div class="text-center py-12">
            <svg class="w-24 h-24 mx-auto text-indigo-400 mb-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
            </svg>
            <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-2">Siap Mengerjakan Quiz?</h3>
            <div class="text-gray-500 mb-6 space-y-1">
                <p>📋 {{ $jumlahSoal }} pertanyaan</p>
                @if($lesson->quiz_time_limit)
                    <p>⏱️ Batas waktu: {{ $lesson->quiz_time_limit }} menit</p>
                @else
                    <p>⏱️ Tidak ada batas waktu</p>
                @endif
                @if($remainingAttempts !== null)
                    <p>🔄 Sisa kesempatan: {{ $remainingAttempts }}x</p>
                @else
                    <p>🔄 Boleh diulang tanpa batas</p>
                @endif
                @if($lesson->shouldShuffleQuestions())
                    <p>🔀 Urutan soal akan diacak</p>
                @endif
            </div>
            <button wire:click="startQuiz" wire:loading.attr="disabled"
                class="px-8 py-4 bg-indigo-600 text-white rounded-xl font-bold text-lg hover:bg-indigo-700 transition shadow-lg shadow-indigo-500/30">
                <span wire:loading.remove>Mulai Quiz</span>
                <span wire:loading>Mempersiapkan...</span>
            </button>
        </div>
    @elseif($submitted)
        <!-- Results -->
        <div class="text-center py-8">
            <div class="w-32 h-32 mx-auto mb-6 rounded-full flex items-center justify-center text-xl font-bold
                                    {{ $passed ? 'bg-green-100 text-green-600' : 'bg-red-100 text-red-600' }}">
                {{ $score }}%
            </div>

            @if($passed)
                <div class="mb-6">
                    <svg class="w-16 h-16 mx-auto text-green-500 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <h3 class="text-base font-bold text-green-600 mb-2">Selamat! Anda Lulus!</h3>
                    <p class="text-gray-600 dark:text-gray-400">Quiz ini telah ditandai sebagai selesai.</p>
                </div>
            @else
                <div class="mb-6">
                    <svg class="w-16 h-16 mx-auto text-red-500 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <h3 class="text-base font-bold text-red-600 mb-2">Belum Lulus</h3>
                    <p class="text-gray-600 dark:text-gray-400">Skor Anda belum mencapai {{ $lesson->passing_score ?? 70 }}%.</p>
                </div>
                
                @if($canRetry)
                    <button wire:click="retryQuiz" wire:loading.attr="disabled"
                        class="px-6 py-3 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition">
                        <span wire:loading.remove>
                            Coba Lagi
                            @if($remainingAttempts !== null)
                                ({{ $remainingAttempts }}x tersisa)
                            @endif
                        </span>
                        <span wire:loading>Mempersiapkan...</span>
                    </button>
                @else
                    <p class="text-red-500 font-medium">Kesempatan mengerjakan quiz telah habis.</p>
                @endif
            @endif

            <!-- Answer Review -->
            @if($showAnswers || !$passed)
                <div class="mt-8 text-left">
                    <h4 class="font-bold text-gray-900 dark:text-white mb-4">Review Jawaban:</h4>
                    <div class="space-y-4">
                        @foreach($questions as $index => $question)
                            @php
                                $selectedId = $answers[$question->id] ?? null;
                                $correctOption = $question->options->where('is_correct', true)->first();
                                $isCorrect = $selectedId && $selectedId == $correctOption?->id;
                            @endphp
                            <div class="p-4 rounded-lg {{ !$showAnswers ? 'bg-gray-50 border border-gray-200' : ($isCorrect ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200') }}">
                                <p class="font-medium text-gray-900 mb-2">{{ $index + 1 }}. {{ $question->question_text }}</p>
                                <div class="text-sm">
                                    <span class="{{ !$showAnswers ? 'text-gray-600' : ($isCorrect ? 'text-green-600' : 'text-red-600') }}">
                                        Jawaban Anda:
                                        {{ $question->options->where('id', $selectedId)->first()?->option_text ?? 'Tidak dijawab' }}
                                    </span>
                                    @if(!$isCorrect && $showAnswers)
                                        <span class="text-green-600 ml-4">
                                            Jawaban Benar: {{ $correctOption?->option_text }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @else
        <!-- Paginated Quiz with Alpine.js -->
        {{--
            Atribut x-data di bawah SENGAJA konstan (tidak ada nilai server di dalamnya). Bila string x-data berubah antar-render,
            Alpine membuat objek data BARU dan men-destroy yang lama, sementara elemen anak yang sudah terinisialisasi (tombol
            Submit, kartu soal) tetap terikat ke objek LAMA: Submit memakai state/hook yang sudah dilepas dan macet. Nilai dari server
            (jawaban awal, daftar soal, kunci localStorage) dikirim lewat atribut data-* yang hanya dibaca saat inisialisasi.
            wire:key per attempt: ganti attempt (mis. tab usang di-resync ke percobaan baru) membuat ulang seluruh subtree dengan
            bersih, jadi state klien tidak pernah tercampur antar attempt. Render penuh di tengah kuis tidak lagi me-reset state.
        --}}
        <div wire:key="quiz-attempt-{{ $currentAttempt?->id ?? 'new' }}"
             data-total="{{ $questions->count() }}"
             data-question-ids="{{ json_encode($questions->pluck('id')->values()) }}"
             data-answers="{{ json_encode((object) $answers) }}"
             data-storage-key="quiz_answers_{{ $lesson->id }}_{{ $currentAttempt?->id ?? 'new' }}"
             x-data="{ 
                                currentQuestion: 0,
                                totalQuestions: Number($el.dataset.total),
                                answers: JSON.parse($el.dataset.answers),
                                questionIds: JSON.parse($el.dataset.questionIds),
                                storageKey: $el.dataset.storageKey,

                                // Jawaban yang BELUM dikonfirmasi server: { soalId: opsiId }. Hanya ini yang disimpan di localStorage
                                // (bukan seluruh peta jawaban), jadi tab usang tidak bisa menimpa jawaban yang lebih baru.
                                // Risiko sisa yang diterima: dua PERANGKAT berbeda pada attempt yang sama (localStorage tidak dibagi);
                                // jawaban terakhir yang sampai ke server yang menang.
                                pending: {},
                                // Jumlah selectOption yang masih berjalan per soal: { soalId: n } (menangani A lalu B lalu A).
                                inflight: {},
                                waiters: [],
                                unhook: null,
                                submitting: false,
                                submitSeq: 0,
                                missingMessage: '',

                                init() {
                                    // $wire.selectOption() TIDAK menolak/menyelesaikan promise saat jaringan putus (menggantung),
                                    // jadi hasil request dibaca dari hook commit Livewire: succeed = server membalas, fail = jaringan/HTTP gagal.
                                    try { this.unhook = $wire.$hook('commit', (h) => this.onCommit(h)); } catch (e) {}

                                    // Server (tabel quiz_answers) = sumber kebenaran. Jawaban yang belum terkonfirmasi (mis. koneksi putus saat
                                    // memilih, lalu halaman dimuat ulang) dikirim ulang lewat selectOption yang sama; server tetap memvalidasi
                                    // attempt, waktu, soal, dan opsi. Isi lama (peta penuh versi R1) tetap terbaca: yang sama dengan server dibuang.
                                    const saved = this.readStore();
                                    for (const [qId, optId] of Object.entries(saved)) {
                                        const id = Number(qId);
                                        if (optId == null || !this.questionIds.includes(id)) { this.storeDrop(id); continue; }
                                        if (this.answers[id] == optId) { this.storeDrop(id, optId); continue; }
                                        this.answers[id] = optId;
                                        this.pending[id] = optId;
                                        this.kirim(id, optId);
                                    }
                                },

                                destroy() {
                                    if (this.unhook) this.unhook();
                                    this.waiters = [];
                                },

                                // ---- localStorage: semua akses dibungkus try/catch (mode privat / penuh / diblokir) ----
                                readStore() {
                                    try {
                                        const v = JSON.parse(localStorage.getItem(this.storageKey) || '{}');
                                        return v && typeof v === 'object' && !Array.isArray(v) ? v : {};
                                    } catch (e) { return {}; }
                                },

                                writeStore(map) {
                                    try {
                                        if (Object.keys(map).length) localStorage.setItem(this.storageKey, JSON.stringify(map));
                                        else localStorage.removeItem(this.storageKey);
                                    } catch (e) {}
                                },

                                // Baca-ubah-tulis HANYA kunci soal yang disentuh tab ini, supaya tab lain tidak tertimpa.
                                storeSet(qId, optId) {
                                    const map = this.readStore();
                                    map[qId] = optId;
                                    this.writeStore(map);
                                },

                                storeDrop(qId, optId) {
                                    const map = this.readStore();
                                    if (optId === undefined || map[qId] == optId) {
                                        delete map[qId];
                                        this.writeStore(map);
                                    }
                                },

                                // ---- pengiriman jawaban: satu-satunya jalur simpan adalah selectOption (dijaga server) ----
                                kirim(qId, optId) {
                                    this.inflight[qId] = (this.inflight[qId] || 0) + 1;
                                    $wire.selectOption(qId, optId);
                                },

                                onCommit({ commit, succeed, fail }) {
                                    const kirimanJawaban = commit.calls.filter(c => c.method === 'selectOption');
                                    if (commit.calls.some(c => c.method === 'submitQuiz')) {
                                        succeed(() => { this.submitting = false; });
                                        fail(() => {
                                            this.submitting = false;
                                            // Netral: koneksi bisa putus SETELAH server menilai (balasan hilang). Submit ulang menampilkan hasilnya.
                                            this.missingMessage = 'Koneksi terputus, hasil penilaian belum diterima. Periksa koneksi internet Anda, lalu klik Submit lagi untuk melihat hasilnya.';
                                        });
                                    }
                                    if (kirimanJawaban.length) {
                                        succeed(() => this.selesaiKirim(kirimanJawaban, true));
                                        fail(() => this.selesaiKirim(kirimanJawaban, false));
                                    }
                                },

                                // Server MEMBALAS (ok) = terkonfirmasi, termasuk bila server menolak (waktu habis / attempt tertutup):
                                // tidak ada gunanya mengirim ulang tanpa akhir. Gagal (jaringan) = tetap pending.
                                selesaiKirim(calls, ok) {
                                    calls.forEach(c => {
                                        const qId = c.params[0], optId = c.params[1];
                                        this.inflight[qId] = Math.max(0, (this.inflight[qId] || 1) - 1);
                                        // Hapus pending hanya bila ini jawaban terbaru DAN tidak ada kiriman lain untuk soal itu yang masih berjalan.
                                        // Gagal-A yang datang belakangan tidak pernah menambah/menimpa pending, jadi tidak menimpa jawaban terbaru.
                                        if (ok && this.inflight[qId] === 0 && this.pending[qId] == optId) {
                                            delete this.pending[qId];
                                            this.storeDrop(qId, optId);
                                        }
                                    });
                                    const semua = this.waiters.slice();
                                    if (!ok) semua.forEach(w => w(false));
                                    else if (Object.keys(this.pending).length === 0) semua.forEach(w => w(true));
                                },

                                // localStorage dibagi antar tab pada browser yang sama: jawaban pending yang dibuat di TAB LAIN (attempt yang sama,
                                // mis. tab itu offline) ikut dikirim saat Submit di tab ini, bukan tertinggal lalu ditolak server sebagai tab usang.
                                adoptStoredPending() {
                                    const saved = this.readStore();
                                    for (const [qId, optId] of Object.entries(saved)) {
                                        const id = Number(qId);
                                        if (optId == null || !this.questionIds.includes(id)) continue;
                                        if (this.answers[id] == optId || this.pending[id] == optId) continue;
                                        this.answers[id] = optId;
                                        this.pending[id] = optId;
                                    }
                                },

                                // Kirim ulang semua jawaban pending; true bila semuanya terkonfirmasi server.
                                flushPending() {
                                    const ids = Object.keys(this.pending);
                                    if (!ids.length) return Promise.resolve(true);
                                    return new Promise((resolve) => {
                                        let timer = null;
                                        const w = (ok) => {
                                            clearTimeout(timer);
                                            this.waiters = this.waiters.filter(x => x !== w);
                                            resolve(ok && Object.keys(this.pending).length === 0);
                                        };
                                        timer = setTimeout(() => w(false), 15000);
                                        this.waiters.push(w);
                                        ids.forEach(id => this.kirim(Number(id), this.pending[id]));
                                    });
                                },

                                async submit() {
                                    if (this.submitting || this.answeredCount < this.totalQuestions) return;
                                    this.submitting = true;
                                    this.missingMessage = '';
                                    // Pengaman bila hook commit tidak pernah membalas (tombol tidak boleh macet selamanya).
                                    const seq = ++this.submitSeq;
                                    setTimeout(() => { if (this.submitting && this.submitSeq === seq) this.submitting = false; }, 45000);
                                    let siap = false;
                                    try { this.adoptStoredPending(); siap = await this.flushPending(); } catch (e) {}
                                    if (!siap) {
                                        this.submitting = false;
                                        this.missingMessage = 'Jawaban belum tersimpan karena koneksi bermasalah. Periksa koneksi internet Anda, lalu klik Submit lagi. Bila tetap gagal, muat ulang halaman ini lalu periksa kembali jawaban Anda.';
                                        return;
                                    }
                                    // submitQuiz tidak membawa data jawaban; penilaian selalu dari tabel quiz_answers.
                                    // submitting dilepas oleh hook commit saat respons masuk (atau gagal).
                                    $wire.submitQuiz();
                                },

                                markMissing(ids) {
                                    ids.forEach(id => { this.answers[id] = null; delete this.pending[id]; this.storeDrop(id); });
                                    const nums = ids.map(id => this.questionIds.indexOf(id) + 1).filter(n => n > 0).sort((a, b) => a - b);
                                    this.missingMessage = 'Jawaban soal nomor ' + nums.join(', ') + ' belum tersimpan (koneksi sempat terputus). Silakan pilih ulang jawabannya, lalu klik Submit.';
                                    if (nums.length) this.currentQuestion = nums[0] - 1;
                                },

                                selectAnswer(questionId, optionId) {
                                    this.answers[questionId] = optionId;
                                    this.missingMessage = '';
                                    this.pending[questionId] = optionId;
                                    this.storeSet(questionId, optionId);
                                    this.kirim(questionId, optionId);
                                },

                                goToQuestion(index) {
                                    this.currentQuestion = index;
                                },

                                nextQuestion() {
                                    if (this.currentQuestion < this.totalQuestions - 1) {
                                        this.currentQuestion++;
                                    }
                                },

                                prevQuestion() {
                                    if (this.currentQuestion > 0) {
                                        this.currentQuestion--;
                                    }
                                },

                                isAnswered(qId) {
                                    return this.answers[qId] != null;
                                },

                                get answeredCount() {
                                    return Object.values(this.answers).filter(v => v != null).length;
                                },

                                clearSaved() {
                                    this.pending = {};
                                    try { localStorage.removeItem(this.storageKey); } catch (e) {}
                                }
                            }" @quiz-submitted.window="clearSaved()" @quiz-answers-missing.window="markMissing($event.detail.ids)">

            @if($timeLimit)
                {{-- L-16a: SATU elemen pewaktu. Di bawah lg: bar waktu satu baris (~40px) yang menempel tepat di bawah header, memuat sisa waktu dan
                     jumlah terjawab. Dari lg ke atas: kartu melayang di kanan atas seperti semula. Hitung mundur (remainingTime, deadline, tick, expire,
                     visibilitychange) dan sinkronisasi server TIDAK diubah: elemen ini hanya membaca remainingTime/formatTime dari akar. --}}
                <div class="sticky top-[var(--kelas-header)] z-20 -mx-4 mb-4 flex h-10 items-center gap-2 border-b border-yellow-200 bg-yellow-50 px-4 lg:fixed lg:top-4 lg:right-4 lg:z-50 lg:m-0 lg:block lg:h-auto lg:rounded-xl lg:border lg:border-gray-200 lg:bg-white lg:p-4 lg:shadow-lg dark:lg:border-gray-700 dark:lg:bg-gray-800" data-timer-kuis>
                    <div class="flex items-center gap-2 lg:gap-3">
                        <svg class="w-5 h-5 lg:w-6 lg:h-6" :class="remainingTime < 60 ? 'text-red-500' : 'text-amber-500'" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span class="font-bold text-base max-lg:tabular-nums transition-colors lg:text-xl"
                              :class="remainingTime < 60 ? 'text-red-600 animate-pulse' : 'text-gray-900 dark:text-white'"
                              x-text="formatTime(remainingTime)"></span>
                    </div>
                    <template x-if="remainingTime <= 60 && remainingTime > 0">
                        <p class="text-xs text-red-500 lg:mt-1">⚠️ Waktu hampir habis!</p>
                    </template>
                    <span class="ml-auto text-sm font-semibold text-yellow-900 tabular-nums lg:hidden" data-terjawab-kuis><span x-text="answeredCount"></span>/<span x-text="totalQuestions"></span> terjawab</span>
                </div>
            @endif

            <!-- Progress & Navigation Header -->
            <div class="mb-8 bg-gray-50 dark:bg-gray-700/50 rounded-xl p-4 border border-gray-100 dark:border-gray-700">
                <div class="flex items-center justify-between text-sm font-medium text-gray-500 dark:text-gray-400 mb-3">
                    <span class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-indigo-600"></span>
                        Soal <span class="text-gray-900 dark:text-white font-bold text-base"
                            x-text="currentQuestion + 1"></span> <span class="text-xs opacity-75">/
                            {{ $questions->count() }}</span>
                    </span>
                    <span
                        class="bg-white dark:bg-gray-800 px-3 py-1 rounded-full shadow-sm border border-gray-200 dark:border-gray-600 text-xs">
                        <span x-text="answeredCount"></span> selesai
                    </span>
                </div>

                <div class="relative">
                    <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-1.5 mb-6">
                        <div class="bg-indigo-600 h-1.5 rounded-full transition-all duration-300 shadow-[0_0_10px_rgba(79,70,229,0.3)]"
                            :style="'width: ' + ((currentQuestion + 1) / totalQuestions * 100) + '%'"></div>
                    </div>

                    <!-- Scrollable Question Numbers -->
                    <div class="relative -mx-4 px-4" x-data="{ scrollToActive() { 
                                                this.$nextTick(() => { 
                                                    const activeEl = this.$refs.scrollContainer.querySelector('.active-nav-item');
                                                    if (activeEl) {
                                                        activeEl.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
                                                    }
                                                });
                                            }}"
                        x-init="$watch('currentQuestion', () => scrollToActive()); scrollToActive()">

                        <!-- Gradient Masks -->
                        <div
                            class="absolute left-0 top-0 bottom-0 w-8 bg-gradient-to-r from-gray-50 dark:from-gray-800 to-transparent z-10 pointer-events-none">
                        </div>
                        <div
                            class="absolute right-0 top-0 bottom-0 w-8 bg-gradient-to-l from-gray-50 dark:from-gray-800 to-transparent z-10 pointer-events-none">
                        </div>

                        <div x-ref="scrollContainer"
                            class="flex overflow-x-auto gap-2 pb-2 px-4 no-scrollbar scroll-smooth snap-x">
                            @foreach($questions as $index => $question)
                                <button @click="goToQuestion({{ $index }})" :class="{
                                                                                'bg-indigo-600 text-white shadow-lg shadow-indigo-500/30 scale-110 active-nav-item': currentQuestion === {{ $index }},
                                                                                'bg-emerald-500 text-white shadow-emerald-500/20': currentQuestion !== {{ $index }} && isAnswered({{ $question->id }}),
                                                                                'bg-white dark:bg-gray-800 text-gray-500 border border-gray-200 dark:border-gray-600 hover:border-indigo-300': currentQuestion !== {{ $index }} && !isAnswered({{ $question->id }})
                                                                            }"
                                    class="flex-shrink-0 w-10 h-10 rounded-xl font-bold text-sm transition-all duration-200 flex items-center justify-center snap-center hover:-translate-y-0.5 max-lg:scroll-mt-[calc(var(--kelas-header)+3.5rem)]">
                                    {{ $index + 1 }}

                                    <!-- Status Dot -->
                                    <template x-if="currentQuestion === {{ $index }}">
                                        <div class="absolute -bottom-1 w-1 h-1 bg-indigo-600 rounded-full"></div>
                                    </template>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <!-- Question Cards -->
            @foreach($questions as $index => $question)
                <div x-show="currentQuestion === {{ $index }}" x-transition:enter="transition ease-out duration-200"
                    x-transition:enter-start="opacity-0 transform translate-x-4"
                    x-transition:enter-end="opacity-100 transform translate-x-0" class="min-h-[280px]">
                    <div class="text-center mb-6">
                        <span
                            class="inline-block px-3 py-1 bg-indigo-100 text-indigo-700 rounded-full text-sm font-medium mb-4">
                            Pertanyaan {{ $index + 1 }}
                        </span>
                        <p class="text-xl font-semibold text-gray-900 dark:text-white">
                            {{ $question->question_text }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 max-w-2xl mx-auto">
                        @foreach($question->shuffledOptions as $optIndex => $option)
                            <button type="button" @click="selectAnswer({{ $question->id }}, {{ $option->id }})"
                                :class="answers[{{ $question->id }}] == {{ $option->id }} 
                                                                                                ? 'border-indigo-600 bg-indigo-50 dark:bg-indigo-900/20 ring-2 ring-indigo-600' 
                                                                                                : 'border-gray-200 dark:border-gray-600 hover:border-indigo-300 hover:bg-gray-50'"
                                class="flex items-center gap-3 p-4 rounded-xl border-2 text-left transition-all duration-150 max-lg:scroll-mt-[calc(var(--kelas-header)+3.5rem)]">
                                <span
                                    :class="answers[{{ $question->id }}] == {{ $option->id }} 
                                                                                                    ? 'bg-indigo-600 text-white scale-110' 
                                                                                                    : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300'"
                                    class="w-10 h-10 rounded-full flex items-center justify-center text-sm font-bold transition-all duration-150 flex-shrink-0">
                                    {{ chr(65 + $optIndex) }}
                                </span>
                                <span class="text-gray-700 dark:text-gray-200">{{ $option->option_text }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endforeach

            <!-- Navigation Buttons -->
            {{-- L-16a: di 320 px kartu tanpa padding (baris 288 px); Sebelumnya (162) + Selanjutnya (157) = 319 px melebarkan dokumen 16 px. Di bawah sm
                 padding dan jarak ikon-teks dikecilkan (total ~279 px) dan tombol boleh menyusut; di bawah 360 px padding diperkecil lagi supaya
                 "Submit Quiz" tetap satu baris di soal terakhir; dari sm ke atas tidak berubah. --}}
            <div class="flex items-center justify-between max-sm:gap-2 max-[359px]:gap-1 mt-8 pt-6 border-t border-gray-200 dark:border-gray-700">
                <button @click="prevQuestion()" :disabled="currentQuestion === 0"
                    :class="currentQuestion === 0 ? 'opacity-40 cursor-not-allowed' : 'hover:bg-gray-100'"
                    class="flex items-center gap-2 px-5 py-3 max-sm:gap-1 max-sm:px-3 max-[359px]:px-2 min-w-0 rounded-xl text-gray-700 dark:text-gray-300 font-medium transition">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                    Sebelumnya
                </button>

                <template x-if="currentQuestion < totalQuestions - 1">
                    <button @click="nextQuestion()"
                        class="flex items-center gap-2 px-5 py-3 max-sm:gap-1 max-sm:px-3 max-[359px]:px-2 min-w-0 bg-indigo-600 text-white rounded-xl font-medium hover:bg-indigo-700 transition shadow-lg shadow-indigo-500/20">
                        Selanjutnya
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </button>
                </template>

                <template x-if="currentQuestion === totalQuestions - 1">
                    <button type="button" @click="submit()" wire:loading.attr="disabled" wire:target="submitQuiz" :disabled="submitting || answeredCount < totalQuestions"
                        :class="(submitting || answeredCount < totalQuestions) ? 'opacity-50 cursor-not-allowed' : 'hover:bg-emerald-700'"
                        class="flex items-center gap-2 px-6 py-3 max-sm:px-3 max-[359px]:px-2 min-w-0 bg-emerald-600 text-white rounded-xl font-bold transition shadow-lg shadow-emerald-500/20">
                        <span x-show="!submitting" class="flex items-center gap-2">
                            <span wire:loading.remove wire:target="submitQuiz">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7">
                                    </path>
                                </svg>
                            </span>
                            <span wire:loading.remove wire:target="submitQuiz">Submit Quiz</span>
                            <span wire:loading wire:target="submitQuiz">Memproses...</span>
                        </span>
                        <span x-show="submitting" style="display: none">Memproses...</span>
                    </button>
                </template>
            </div>

            <p x-show="missingMessage" x-text="missingMessage" class="text-center text-sm text-red-600 font-medium mt-4"></p>

            <!-- Answered Status Hint -->
            <p x-show="answeredCount < totalQuestions" class="text-center text-sm text-amber-600 mt-4">
                ⚠️ <span x-text="totalQuestions - answeredCount"></span> soal belum dijawab
            </p>
        </div>
    @endif
</div>