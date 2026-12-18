<div class="min-h-screen bg-gradient-to-br from-white to-blue-50 pt-32 pb-32">
    <!-- <div class="bg-gradient-to-br from-white to-blue-50 mx-auto pt-32 pb-12"> -->
    <div class="mx-auto px-7 max-w-4xl pb-12">
        <!-- <div class="max-w-2xl mx-auto"> -->

        {{-- Header Section --}}
        <div class="text-center mb-10">
            {{-- Certificate Icon --}}
            <div
                class="inline-flex items-center justify-center w-20 h-20 bg-secondary rounded-full shadow-lg shadow-blue-500/30 mb-6">
                <svg class="w-12 h-12 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                    </path>
                </svg>
                <!-- <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path
                        d="M12 2C6.48 2 2 6.48 2 12C2 17.52 6.48 22 12 22C17.52 22 22 17.52 22 12C22 6.48 17.52 2 12 2ZM10 17L5 12L6.41 10.59L10 14.17L17.59 6.58L19 8L10 17Z"
                        fill="#000000ff" />
                </svg> -->
            </div>

            <h1 class="text-xl font-bold text-midnight-navy mb-3">Verifikasi Sertifikat</h1>
            <p class="text-slate-600 text-sm max-w-md mx-auto leading-relaxed">
                Masukkan Cert ID atau Nomor Sertifikat untuk verifikasi sertifikat LMS Trilogika Edutama
            </p>
        </div>

        {{-- Search Section --}}
        <div class="bg-white rounded-xl shadow-lg p-6 mb-8">
            <form wire:submit="search" class="space-y-4">
                <div>
                    <input type="text" wire:model="searchQuery" placeholder="Cert ID / Cert Number"
                        class="w-full px-5 py-4 border-2 border-slate-200 rounded-xl text-slate-700 placeholder-slate-400 focus:border-sky-400 focus:ring-4 focus:ring-sky-100 transition-all duration-200 text-center text-xs">
                </div>
                <button type="submit"
                    class="w-full py-4 bg-gradient-to-r from-yellow-400 to-amber-500 py-2 px-4 rounded-xl text-sm text-black font-semibold hover:from-yellow-500 hover:to-amber-600 transition shadow-lg flex items-center justify-center gap-2">

                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                    Periksa Sertifikat
                </button>
            </form>

            @if($searchError)
                <div class="mt-4 p-4 bg-red-50 border border-red-200 rounded-xl text-red-600 text-sm text-center">
                    {{ $searchError }}
                </div>
            @endif
        </div>

        {{-- Certificate Result --}}
        @if(($result['mode'] ?? null) === 'uuid')
            <div class="relative">
                {{-- Certificate Card --}}
                <div class="bg-secondary rounded-3xl shadow-2xl overflow-hidden p-6 pt-8">

                    {{-- Certificate Type & Course --}}
                    <div class="text-center mb-6">
                        <span
                            class="inline-block px-4 py-1.5 bg-white/20 backdrop-blur-sm rounded-full text-white text-sm font-medium mb-2">
                            Certificate of Completion
                        </span>
                        <h2 class="text-xl font-bold text-gray-50">{{ $result['course_title'] }}</h2>
                    </div>

                    {{-- Paket E (E12): format pembelajaran, dasar materi, dan daftar modul yang dibekukan saat sertifikat terbit. --}}
                    <div class="mb-6 rounded-2xl bg-white/10 p-4 text-sm text-gray-50" data-certificate-content>
                        <p><span class="font-semibold">Format:</span> {{ $result['format'] }}</p>
                        @if (!empty($result['note']))
                            <p class="mt-2 rounded-lg bg-white/15 px-3 py-2" data-certificate-note>{{ $result['note'] }}</p>
                        @endif
                        @if (!empty($result['material_basis']))
                            <p class="mt-2"><span class="font-semibold">Dasar Materi (Based on):</span> {{ $result['material_basis'] }}</p>
                        @endif
                        @if (!empty($result['modules']))
                            <p class="mt-3 font-semibold">Course Content</p>
                            <ol class="mt-1 list-decimal space-y-1 pl-5" data-certificate-modules>
                                @foreach ($result['modules'] as $module)
                                    <li>
                                        {{ $module['title'] }}
                                        @if (!empty($module['title_en']))
                                            <span class="block text-xs italic text-gray-200">{{ $module['title_en'] }}</span>
                                        @endif
                                        <span class="text-xs text-emerald-200">— Completed</span>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </div>

                    {{-- Certificate Preview (PDF.js) --}}
                    <div x-data="{
                                                                        pdfUrl: '{{ route('certificate.pdf', $result['uuid']) }}',
                                                                        loading: true,
                                                                        error: null,
                                                                        init() {
                                                                            this.loadPdfLib();
                                                                        },
                                                                        loadPdfLib() {
                                                                            if (window.pdfjsLib) {
                                                                                this.renderPdf();
                                                                            } else {
                                                                                const script = document.createElement('script');
                                                                                script.src = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';
                                                                                script.onload = () => {
                                                                                    window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                                                                                    this.renderPdf();
                                                                                };
                                                                                document.head.appendChild(script);
                                                                            }
                                                                        },
                                                                        renderPdf() {
                                                                            const canvas = this.$refs.canvas;
                                                                            if (!canvas) return;
                                                                            const ctx = canvas.getContext('2d');

                                                                            window.pdfjsLib.getDocument(this.pdfUrl).promise.then(pdf => {
                                                                                return pdf.getPage(1);
                                                                            }).then(page => {
                                                                                // Calculate scale to fit container width
                                                                                const containerWidth = this.$el.clientWidth - 48; // padding consideration
                                                                                const viewport = page.getViewport({ scale: 1 });
                                                                                const scale = Math.min(containerWidth / viewport.width, 2); 
                                                                                const scaledViewport = page.getViewport({ scale: scale });

                                                                                canvas.width = scaledViewport.width;
                                                                                canvas.height = scaledViewport.height;

                                                                                const renderContext = {
                                                                                    canvasContext: ctx,
                                                                                    viewport: scaledViewport
                                                                                };
                                                                                return page.render(renderContext).promise;
                                                                            }).then(() => {
                                                                                this.loading = false;
                                                                            }).catch(err => {
                                                                                console.error('PDF Render Error:', err);
                                                                                this.error = err.message;
                                                                                this.loading = false;
                                                                            });
                                                                        }
                                                                    }"
                        class="bg-white rounded-2xl shadow-xl p-6 mb-6 min-h-[300px] flex flex-col items-center justify-center relative overflow-hidden"
                        @contextmenu.prevent>
                        {{-- Loading State --}}
                        <div x-show="loading"
                            class="absolute inset-0 flex flex-col items-center justify-center bg-white z-10">
                            <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-primary mx-auto mb-4"></div>
                            <p class="text-slate-500 text-sm">Memuat Dokumen Aman...</p>
                        </div>

                        {{-- Error State --}}
                        <div x-show="error" class="text-center text-red-500 p-4" style="display: none;">
                            <svg class="w-10 h-10 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z">
                                </path>
                            </svg>
                            <p x-text="error"></p>
                        </div>

                        {{-- Canvas --}}
                        <canvas x-ref="canvas" class="shadow-lg max-w-full rounded-md" x-show="!loading && !error"></canvas>

                        {{-- Watermark Overlay --}}
                        <!-- <div x-show="!loading && !error" class="pointer-events-none absolute top-1/2 left-1/2 transform -translate-x-1/2 -translate-y-1/2 -rotate-45 text-6xl md:text-8xl text-slate-900/5 font-bold select-none z-0 whitespace-nowrap">
                                                                        TERVERIFIKASI
                                                                    </div> -->
                    </div>

                    {{-- Share Section --}}
                    <div class="text-center">
                        <p class="text-white text-sm font-semibold mb-4">Ayo bagikan pencapaianmu!</p>
                        <div class="flex items-center justify-center gap-3">
                            {{-- Facebook --}}
                            <a href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode(route('certificate.validate', $result['uuid'])) }}"
                                target="_blank"
                                class="w-11 h-11 bg-[#1877F2] hover:bg-[#166fe5] rounded-full flex items-center justify-center transition-transform hover:scale-110 shadow-lg">
                                <svg class="w-5 h-5 text-white" fill="currentColor" viewBox="0 0 24 24">
                                    <path
                                        d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z" />
                                </svg>
                            </a>

                            {{-- Twitter/X --}}
                            <a href="https://twitter.com/intent/tweet?url={{ urlencode(route('certificate.validate', $result['uuid'])) }}&text={{ urlencode('Saya telah menyelesaikan kursus ' . $result['course_title'] . ' di LMS Trilogika Edutama!') }}"
                                target="_blank"
                                class="w-11 h-11 bg-[#1DA1F2] hover:bg-[#1a8cd8] rounded-full flex items-center justify-center transition-transform hover:scale-110 shadow-lg">
                                <svg class="w-5 h-5 text-white" fill="currentColor" viewBox="0 0 24 24">
                                    <path
                                        d="M23.953 4.57a10 10 0 01-2.825.775 4.958 4.958 0 002.163-2.723c-.951.555-2.005.959-3.127 1.184a4.92 4.92 0 00-8.384 4.482C7.69 8.095 4.067 6.13 1.64 3.162a4.822 4.822 0 00-.666 2.475c0 1.71.87 3.213 2.188 4.096a4.904 4.904 0 01-2.228-.616v.06a4.923 4.923 0 003.946 4.827 4.996 4.996 0 01-2.212.085 4.936 4.936 0 004.604 3.417 9.867 9.867 0 01-6.102 2.105c-.39 0-.779-.023-1.17-.067a13.995 13.995 0 007.557 2.209c9.053 0 13.998-7.496 13.998-13.985 0-.21 0-.42-.015-.63A9.935 9.935 0 0024 4.59z" />
                                </svg>
                            </a>

                            {{-- LinkedIn --}}
                            <a href="https://www.linkedin.com/shareArticle?mini=true&url={{ urlencode(route('certificate.validate', $result['uuid'])) }}&title={{ urlencode('Certificate of Completion - ' . $result['course_title']) }}"
                                target="_blank"
                                class="w-11 h-11 bg-[#0A66C2] hover:bg-[#095196] rounded-full flex items-center justify-center transition-transform hover:scale-110 shadow-lg">
                                <svg class="w-5 h-5 text-white" fill="currentColor" viewBox="0 0 24 24">
                                    <path
                                        d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z" />
                                </svg>
                            </a>

                            {{-- WhatsApp --}}
                            <a href="https://api.whatsapp.com/send?text={{ urlencode('Lihat sertifikat saya! ' . route('certificate.validate', $result['uuid'])) }}"
                                target="_blank"
                                class="w-11 h-11 bg-[#25D366] hover:bg-[#20bd5a] rounded-full flex items-center justify-center transition-transform hover:scale-110 shadow-lg">
                                <svg class="w-5 h-5 text-white" fill="currentColor" viewBox="0 0 24 24">
                                    <path
                                        d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z" />
                                </svg>
                            </a>

                            {{-- Email --}}
                            <a href="mailto:?subject={{ urlencode('Sertifikat Kursus - ' . $result['course_title']) }}&body={{ urlencode('Lihat sertifikat saya dari LMS Trilogika Edutama: ' . route('certificate.validate', $result['uuid'])) }}"
                                class="w-11 h-11 bg-slate-500 hover:bg-slate-600 rounded-full flex items-center justify-center transition-transform hover:scale-110 shadow-lg">
                                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z">
                                    </path>
                                </svg>
                            </a>

                            {{-- Copy Link --}}
                            <button onclick="copyToClipboard('{{ route('certificate.validate', $result['uuid']) }}')"
                                class="w-11 h-11 bg-slate-700 hover:bg-slate-800 rounded-full flex items-center justify-center transition-transform hover:scale-110 shadow-lg"
                                title="Salin Link">
                                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1">
                                    </path>
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Security Scripts --}}
                <script>
                    document.addEventListener('contextmenu', event => event.preventDefault());
                    document.addEventListener('keydown', function (e) {
                        if (
                            e.key === 'F12' ||
                            (e.ctrlKey && e.shiftKey && (e.key === 'I' || e.key === 'J')) ||
                            (e.ctrlKey && (e.key === 'u' || e.key === 'U')) ||
                            (e.ctrlKey && (e.key === 's' || e.key === 'S')) ||
                            (e.ctrlKey && (e.key === 'p' || e.key === 'P'))
                        ) {
                            e.preventDefault();
                            return false;
                        }
                    });
                </script>
            </div>

        @elseif(($result['mode'] ?? null) === 'code')
            {{-- Pencarian lewat NOMOR: hanya nama tersamarkan, kursus, tanggal terbit, dan status valid (keputusan pemilik).
                 Tidak ada pratinjau PDF dan tidak ada tautan bagikan: keduanya memuat UUID (dan PDF memuat nama penuh). --}}
            <div class="bg-white rounded-3xl shadow-2xl overflow-hidden" data-testid="hasil-nomor">
                <div class="bg-secondary px-6 py-5 text-center">
                    <span
                        class="inline-flex items-center gap-2 px-4 py-1.5 bg-white/20 rounded-full text-white text-sm font-semibold">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                        </svg>
                        Status: Valid
                    </span>
                </div>
                <dl class="px-6 py-6 space-y-4 text-center sm:text-left">
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Nama pemegang (disamarkan)</dt>
                        <dd class="text-lg font-bold text-midnight-navy tracking-wider break-words">{{ $result['holder'] }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Kursus</dt>
                        <dd class="text-base font-semibold text-slate-800">{{ $result['course_title'] }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Tanggal terbit</dt>
                        <dd class="text-base font-semibold text-slate-800">{{ $result['issued_at'] }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Nomor sertifikat</dt>
                        <dd class="text-base font-mono font-semibold text-slate-800">{{ $result['code'] }}</dd>
                    </div>
                </dl>
                <p class="px-6 pb-6 text-xs text-slate-500 text-center leading-relaxed">
                    Nama disamarkan untuk melindungi data pribadi pemegang sertifikat. Data lengkap hanya dapat dilihat
                    lewat tautan atau QR pada sertifikat milik yang bersangkutan.
                </p>
            </div>

        @elseif($hasSearched && $result === [])
            {{-- No Certificate Found State --}}
            <div class="bg-white rounded-2xl shadow-lg p-8 text-center">
                <div class="w-20 h-20 bg-red-100 rounded-full flex items-center justify-center mx-auto mb-4">
                    <svg class="w-10 h-10 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z">
                        </path>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-slate-800 mb-2">Sertifikat Tidak Ditemukan</h3>
                <p class="text-slate-500 mb-6">Pastikan ID atau nomor sertifikat yang dimasukkan benar.</p>
                <a href="{{ route('courses.index') }}"
                    class="inline-flex items-center gap-2 px-6 py-3 bg-gradient-to-r from-sky-400 to-blue-500 text-black font-semibold rounded-xl shadow-lg transition-all hover:shadow-xl">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10">
                        </path>
                    </svg>
                    Jelajahi Kursus
                </a>
            </div>
        @endif

    </div>

    {{-- Copy Link Script --}}
    <script>
        function copyToClipboard(text) {
            navigator.clipboard.writeText(text).then(function () {
                // Show success notification
                const notification = document.createElement('div');
                notification.className =
                    'fixed bottom-8 left-1/2 transform -translate-x-1/2 bg-slate-800 text-white px-6 py-3 rounded-xl shadow-xl z-50 flex items-center gap-2';
                notification.innerHTML = `
                    <svg class="w-5 h-5 text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                    </svg>
                    Link berhasil disalin!
                `;
                document.body.appendChild(notification);

                setTimeout(() => {
                    notification.remove();
                }, 2500);
            });
        }
    </script>
</div>