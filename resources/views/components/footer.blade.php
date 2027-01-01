{{-- Paket E (E6, 7.5.4): nomor WhatsApp dari config (.env ADMIN_WHATSAPP); tanpa nomor, tautan WhatsApp/telepon disembunyikan. --}}
@php
    $waUrl = \App\Support\ProgramContent::whatsappUrl();
    $waNumber = preg_replace('/\D+/', '', (string) config('program_pages.admin_whatsapp'));
@endphp
<footer class="bg-maroon-800 text-cream-50">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16">
        <!-- Footer Content Grid -->
        <div class="grid md:grid-cols-4 gap-12 mb-12">
            <!-- Column 1: About -->
            <div class="space-y-4">
                <h3 class="text-2xl font-bold text-white mb-4">Training Center</h3>
                <p class="text-lg leading-loose">
                    Platform pelatihan profesional yang dirancang khusus untuk memudahkan pembelajaran tanpa memandang usia.
                </p>
            </div>

            <!-- Column 2: Programs -->
            <div class="space-y-4">
                <h4 class="text-2xl font-bold text-white mb-4">Program</h4>
                <ul class="space-y-3">
                    <li>
                        <a href="#" class="text-lg hover:text-white transition-colors focus:outline-none focus:ring-2 focus:ring-orange-50 rounded px-2 py-1">
                            Keterampilan Memasak
                        </a>
                    </li>
                    <li>
                        <a href="#" class="text-lg hover:text-white transition-colors focus:outline-none focus:ring-2 focus:ring-orange-50 rounded px-2 py-1">
                            Pemasaran Digital
                        </a>
                    </li>
                    <li>
                        <a href="#" class="text-lg hover:text-white transition-colors focus:outline-none focus:ring-2 focus:ring-orange-50 rounded px-2 py-1">
                            Desa Wisata
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Column 3: Quick Links -->
            <div class="space-y-4">
                <h4 class="text-2xl font-bold text-white mb-4">Navigasi</h4>
                <ul class="space-y-3">
                    <li>
                        <a href="#" class="text-lg hover:text-white transition-colors focus:outline-none focus:ring-2 focus:ring-orange-50 rounded px-2 py-1">
                            Beranda
                        </a>
                    </li>
                    <li>
                        <a href="#" class="text-lg hover:text-white transition-colors focus:outline-none focus:ring-2 focus:ring-orange-50 rounded px-2 py-1">
                            Program Lengkap
                        </a>
                    </li>
                    <li>
                        <a href="#" class="text-lg hover:text-white transition-colors focus:outline-none focus:ring-2 focus:ring-orange-50 rounded px-2 py-1">
                            Tentang Kami
                        </a>
                    </li>
                    {{-- L-20: tautan kebijakan privasi di setiap footer publik. --}}
                    <li>
                        <a href="{{ route('privacy') }}" class="text-lg hover:text-white transition-colors focus:outline-none focus:ring-2 focus:ring-orange-50 rounded px-2 py-1">
                            Kebijakan Privasi
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Column 4: Contact -->
            <div class="space-y-4">
                <h4 class="text-2xl font-bold text-white mb-4">Butuh Bantuan?</h4>
                <div class="bg-white bg-opacity-10 rounded-xl p-6 space-y-4">
                    @if ($waUrl)
                    <div class="flex items-center gap-3">
                        <svg class="w-8 h-8 text-white flex-shrink-0" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M17 10.5V7c0-.55-.45-1-1-1H4c-.55 0-1 .45-1 1v10c0 .55.45 1 1 1h12c.55 0 1-.45 1-1v-3.5l4 4v-11l-4 4z"/>
                        </svg>
                        <a href="{{ $waUrl }}" class="text-lg font-bold text-white hover:text-orange-50 transition-colors focus:outline-none focus:ring-2 focus:ring-orange-50 rounded px-2 py-1">
                            WhatsApp
                        </a>
                    </div>
                    <div class="flex items-center gap-3">
                        <svg class="w-8 h-8 text-white flex-shrink-0" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M6.62 10.79c1.44 2.83 3.76 5.14 6.59 6.59l2.2-2.2c.27-.27.67-.36 1.02-.24 1.12.37 2.33.57 3.57.57.55 0 1 .45 1 1V20c0 .55-.45 1-1 1-9.39 0-17-7.61-17-17 0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.45.57 3.57.11.35.03.74-.25 1.02l-2.2 2.2z"/>
                        </svg>
                        <a href="tel:+{{ $waNumber }}" class="text-lg font-bold text-white hover:text-orange-50 transition-colors focus:outline-none focus:ring-2 focus:ring-orange-50 rounded px-2 py-1">
                            +{{ $waNumber }}
                        </a>
                    </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Divider -->
        <div class="border-t border-white border-opacity-20 py-8"></div>

        <!-- Bottom Footer -->
        <div class="flex flex-col md:flex-row justify-between items-center gap-8">
            <!-- Copyright -->
            <p class="text-lg text-center md:text-left">
                © 2026 Training Center. Semua hak dilindungi. Didesain untuk pembelajaran tanpa usia.
            </p>

            <!-- Social Links -->
            <div class="flex items-center gap-6">
                <a href="#" class="w-14 h-14 bg-white bg-opacity-10 rounded-full flex items-center justify-center hover:bg-opacity-20 transition-all focus:outline-none focus:ring-2 focus:ring-orange-50" title="Facebook">
                    <svg class="w-6 h-6 text-white" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M9 8h-3v4h3v12h5v-12h3.642l.358-4h-4v-1.667c0-.955.192-1.333 1.115-1.333h2.885v-5c-.563-.074-1.396-.148-2.59-.148-2.624 0-4.41 1.748-4.41 4.919v2.229z"/>
                    </svg>
                </a>
                <a href="#" class="w-14 h-14 bg-white bg-opacity-10 rounded-full flex items-center justify-center hover:bg-opacity-20 transition-all focus:outline-none focus:ring-2 focus:ring-orange-50" title="Instagram">
                    <svg class="w-6 h-6 text-white" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M12 0C5.373 0 0 5.373 0 12s5.373 12 12 12 12-5.373 12-12S18.627 0 12 0zm0 2.25c5.385 0 9.75 4.365 9.75 9.75S17.385 21.75 12 21.75 2.25 17.385 2.25 12 6.615 2.25 12 2.25zm4.5 9.75c0 2.485-2.015 4.5-4.5 4.5S7.5 14.485 7.5 12s2.015-4.5 4.5-4.5 4.5 2.015 4.5 4.5zm3-7.5c-.83 0-1.5.67-1.5 1.5s.67 1.5 1.5 1.5 1.5-.67 1.5-1.5-.67-1.5-1.5-1.5z"/>
                    </svg>
                </a>
                <a href="#" class="w-14 h-14 bg-white bg-opacity-10 rounded-full flex items-center justify-center hover:bg-opacity-20 transition-all focus:outline-none focus:ring-2 focus:ring-orange-50" title="LinkedIn">
                    <svg class="w-6 h-6 text-white" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.225 0z"/>
                    </svg>
                </a>
                @if ($waUrl)
                <a href="{{ $waUrl }}" class="w-14 h-14 bg-white bg-opacity-10 rounded-full flex items-center justify-center hover:bg-opacity-20 transition-all focus:outline-none focus:ring-2 focus:ring-orange-50" title="WhatsApp">
                    <svg class="w-6 h-6 text-white" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.67-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.076 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421-7.403h-.004a9.87 9.87 0 00-4.869 1.171l-.546.327-5.57.608 1.19 3.861c.563 1.310.887 2.806.887 4.412 0 4.761 3.888 8.65 8.65 8.65a8.586 8.586 0 004.811-1.427l.46-.294 4.784-.666-1.202-3.78c-.423-1.112-.556-2.08-.556-3.616 0-1.735.181-3.51.887-4.412 0-4.761-3.888-8.65-8.65-8.65z"/>
                    </svg>
                </a>
                @endif
            </div>
        </div>
    </div>
</footer>
