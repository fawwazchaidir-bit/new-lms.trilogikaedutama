<div class="min-h-screen bg-gray-100 py-8 px-4 flex items-center justify-center print:bg-white print:p-0">
    @if($isValid && $certificate)
        {{-- Valid Certificate with Formal Design --}}
        <div class="bg-white max-w-[900px] w-full shadow-2xl overflow-hidden relative print:shadow-none print:w-full"
            style="aspect-ratio: 1.414/1;">

            {{-- Decorative Border Container --}}
            <div class="absolute inset-0 p-3 pointer-events-none">
                <div class="w-full h-full border-[3px] border-double border-slate-800 rounded-sm"></div>
            </div>

            {{-- Inner Decoration --}}
            <div class="absolute inset-0 p-8 pointer-events-none">
                <div class="w-full h-full border border-slate-800/20 rounded-sm"></div>
            </div>

            {{-- Main Content --}}
            <div class="relative z-10 h-full flex flex-col items-center p-16 text-center">

                {{-- Logo & Header --}}
                <div class="mb-6">
                    <img src="{{ asset('img/TE.png') }}" alt="Logo" class="h-16 mx-auto mb-6 object-contain"
                        onerror="this.style.display='none'">

                    <h1 class="text-xl md:text-xl font-serif font-bold text-slate-800 uppercase tracking-widest mb-2">
                        CERTIFICATE OF COMPLETION
                    </h1>
                    <!-- <div class="w-24 h-1 bg-gradient-to-r from-amber-400 to-yellow-500 mx-auto rounded-full"></div> -->
                </div>

                {{-- Recipient Section --}}
                <div class="flex-1 flex flex-col justify-center w-full space-y-2">
                    <p class="text-slate-500 font-serif italic text-base">This certificate is awarded to</p>

                    <div class="py-2">
                        <h2
                            class="text-2xl md:text-2xl font-serif font-bold text-slate-900 border-b-2 border-slate-100 pb-4 inline-block px-12 min-w-[300px]">
                            {{ $certificate->user->name }}
                        </h2>
                    </div>

                    <p class="text-slate-500 font-serif italic text-base pt-2">For Successfully Completing a Course with the
                        Title of</p>
                    <h3 class="text-2xl md:text-2xl font-serif text-slate-800 font-bold max-w-3xl mx-auto leading-relaxed">
                        {{ $certificate->course->title }}
                    </h3>

                    @if($certificate->grade)
                        <div class="mt-6">
                            <p class="text-slate-500 font-serif italic text-base">With Results,</p>
                            <p class="text-base font-serif font-bold text-slate-800 mt-1">
                                "{{ $certificate->grade }}"
                            </p>
                        </div>
                    @endif
                </div>

                {{-- Footer: Certificate Info, Signature & Verification --}}
                <div class="w-full mt-12 grid grid-cols-1 md:grid-cols-3 print:grid-cols-3 gap-8 items-end px-8">

                    {{-- Left: Certificate Details --}}
                    <div class="text-center md:text-left print:text-left order-2 md:order-1 print:order-1">
                        <div class="mb-4">
                            <p class="text-[10px] text-slate-400 uppercase tracking-widest font-bold mb-1">Nomor Sertifikat
                            </p>
                            <p
                                class="font-mono font-bold text-slate-700 text-base border-b border-slate-200 inline-block pb-1">
                                {{ $certificate->certificate_code }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[10px] text-slate-400 uppercase tracking-widest font-bold mb-1">Tanggal Terbit
                            </p>
                            <p class="font-serif text-slate-700 text-base italic">
                                {{ $certificate->issued_at->translatedFormat('d F Y') }}
                            </p>
                        </div>
                    </div>

                    {{-- Center: Signature --}}
                    <div class="text-center order-1 md:order-2 print:order-2 pb-2">
                        <div class="border-b border-slate-300 w-40 mx-auto mb-2 relative">
                            {{-- Signature Image Placeholder --}}
                            {{-- <img src="/path/to/signature.png"
                                class="absolute bottom-1 left-1/2 -translate-x-1/2 h-16 opacity-80" alt="Signature"> --}}
                        </div>
                        <p class="font-serif font-bold text-slate-800 text-sm">Direktur Utama</p>
                        <p class="text-[10px] text-slate-500 uppercase tracking-wider">LMS Trilogika Edutama</p>
                    </div>

                    {{-- Right: QR Code Verification --}}
                    <div
                        class="text-center md:text-right print:text-right order-3 flex flex-col items-center md:items-end print:items-end">
                        <div class="bg-white p-1.5 border border-slate-200 inline-block shadow-sm">
                            {!! QrCode::size(70)->color(30, 41, 59)->generate(route('certificate.validate', $certificate->uuid)) !!}
                        </div>
                        <p class="text-[9px] text-slate-400 mt-2 font-medium uppercase tracking-wide">
                            Scan untuk validasi
                        </p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Action Buttons (Screen Only) --}}
        <div class="fixed bottom-8 right-8 flex gap-3 print:hidden z-50">
            <button onclick="window.print()"
                class="bg-slate-800 hover:bg-slate-700 text-white px-6 py-3 rounded-full shadow-xl font-semibold flex items-center gap-2 transition transform hover:-translate-y-1">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z">
                    </path>
                </svg>
                Cetak PDF
            </button>
            <a href="{{ route('dashboard') }}"
                class="bg-white text-slate-700 px-6 py-3 rounded-full shadow-xl font-semibold hover:bg-slate-50 transition transform hover:-translate-y-1">
                Ke Dashboard
            </a>
        </div>

        <style>
            @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,700;1,400&display=swap');

            .font-serif {
                font-family: 'Playfair Display', serif;
            }

            @media print {
                @page {
                    size: landscape;
                    margin: 0;
                }

                body {
                    padding: 0;
                    background: white;
                }

                .print\:hidden {
                    display: none !important;
                }

                .shadow-2xl {
                    box-shadow: none !important;
                }
            }
        </style>

    @else
        {{-- Invalid State --}}
        <div class="bg-white rounded-xl shadow-lg p-12 text-center max-w-md w-full">
            <div class="w-16 h-16 bg-red-50 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-8 h-8 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </div>
            <h2 class="text-xl font-bold text-gray-900 mb-2">Sertifikat Tidak Valid</h2>
            <p class="text-gray-500 mb-6">Data sertifikat tidak ditemukan atau URL salah.</p>
            <a href="{{ route('dashboard') }}"
                class="inline-block bg-slate-900 text-white px-6 py-2 rounded-lg font-medium hover:bg-slate-800 transition">
                Kembali ke Dashboard
            </a>
        </div>
    @endif
</div>