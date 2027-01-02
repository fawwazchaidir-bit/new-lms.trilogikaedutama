<footer class="bg-secondary text-white pt-8 pb-8 relative">
    <div class="container mx-auto px-7 max-w-[75rem]">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-8 mb-12">
            <!-- 1. Brand & Ikuti Kami -->
            <div class="space-y-8">
                <!-- Brand -->
                <div>
                    <a href="{{ url('/') }}" class="flex items-center gap-2 mb-6">
                        <img src="{{ asset('img/TE.png') }}" alt="LMS Trilogika"
                            class="w-12 h-12 object-contain bg-white rounded-full p-1">
                    </a>
                    <p class="text-white/80 text-sm leading-relaxed">
                        <strong translate="no">Trilogika Edutama</strong>
                        <br>
                        Platform pembelajaran dan pengembangan kompetensi SDM berbasis kebutuhan industri.
                    </p>
                </div>

                <!-- Ikuti Kami -->
                <div>
                    <h4 class="font-bold text-lg mb-4">Ikuti Kami</h4>
                    <div class="flex space-x-3">
                        <!-- Facebook -->
                        <a href="https://www.facebook.com/trilogikaedutama?locale=id_ID" target="_blank" rel="noopener" aria-label="Facebook Trilogika Edutama"
                            class="w-10 h-10 rounded-full flex items-center justify-center hover:bg-primary group transition duration-300">
                            <svg class="w-5 h-5 text-white group-hover:text-secondary transition-colors"
                                fill="currentColor" viewBox="0 0 24 24">
                                <path
                                    d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z" />
                            </svg>
                        </a>
                        <!-- Instagram -->
                        <a href="https://www.instagram.com/trilogikaedutama" target="_blank" rel="noopener" aria-label="Instagram Trilogika Edutama"
                            class="w-10 h-10 rounded-full flex items-center justify-center hover:bg-primary group transition duration-300">
                            <svg class="w-5 h-5 text-white group-hover:text-secondary transition-colors" fill="none"
                                stroke="currentColor" viewBox="0 0 24 24">
                                <rect x="2" y="2" width="20" height="20" rx="5" ry="5" stroke-width="2"></rect>
                                <path d="M16 11.37A4 4 0 1112.63 8 4 4 0 0116 11.37z" stroke-width="2"></path>
                                <line x1="17.5" y1="6.5" x2="17.51" y2="6.5" stroke-width="2"></line>
                            </svg>
                        </a>
                        <!-- TikTok -->
                        <a href="https://www.tiktok.com/@trilogikaedutama" target="_blank" rel="noopener" aria-label="TikTok Trilogika Edutama"
                            class="w-10 h-10 rounded-full flex items-center justify-center hover:bg-primary group transition duration-300">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor"
                                class="bi bi-tiktok" viewBox="0 0 16 16">
                                <path
                                    d="M9 0h1.98c.144.715.54 1.617 1.235 2.512C12.895 3.389 13.797 4 15 4v2c-1.753 0-3.07-.814-4-1.829V11a5 5 0 1 1-5-5v2a3 3 0 1 0 3 3z" />
                            </svg>
                        </a>
                        <!-- WhatsApp -->
                        <a href="https://wa.me/6285701246319" target="_blank" rel="noopener" aria-label="WhatsApp Trilogika Edutama"
                            class="w-10 h-10 rounded-full flex items-center justify-center hover:bg-primary group transition duration-300">
                            <svg class="w-5 h-5 text-white group-hover:text-secondary transition-colors"
                                fill="currentColor" viewBox="0 0 24 24">
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M18.403 5.633A8.919 8.919 0 0 0 12.053 3c-4.948 0-8.976 4.027-8.978 8.977 0 1.582.413 3.126 1.198 4.488L3 21.116l4.759-1.249a8.981 8.981 0 0 0 4.29 1.093h.004c4.947 0 8.975-4.027 8.977-8.977a8.926 8.926 0 0 0-2.627-6.35m-6.35 13.812h-.003a7.446 7.446 0 0 1-3.798-1.041l-.272-.162-2.824.741.753-2.753-.177-.282a7.448 7.448 0 0 1-1.141-3.971c.002-4.114 3.349-7.461 7.465-7.461a7.413 7.413 0 0 1 5.275 2.188 7.42 7.42 0 0 1 2.183 5.279c-.002 4.114-3.349 7.462-7.461 7.462m4.093-5.589c-.225-.113-1.327-.655-1.533-.73-.205-.075-.354-.112-.504.112-.15.224-.579.73-.71.88-.131.149-.262.168-.486.056-.224-.112-.95-.35-1.809-1.116-.673-.6-1.129-1.34-1.261-1.565-.132-.224-.014-.346.098-.458.101-.1.224-.262.336-.393.112-.131.149-.224.224-.374.075-.149.038-.28-.019-.393-.056-.113-.504-1.214-.69-1.663-.181-.435-.366-.376-.504-.383-.131-.006-.28-.006-.429-.006-.15 0-.393.056-.6.28-.205.225-.786.767-.786 1.871 0 1.104.804 2.171.916 2.32.112.15 1.582 2.415 3.832 3.387.536.231.954.369 1.279.473.536.171 1.024.147 1.41.09.429-.063 1.327-.542 1.514-1.066.187-.524.187-.973.131-1.067-.056-.094-.206-.149-.43-.261" />
                            </svg>
                        </a>
                    </div>
                </div>
            </div>

            <!-- 2. Informasi -->
            <div>
                <h4 class="font-bold text-lg mb-6">Informasi</h4>
                <ul class="space-y-4">
                    <li><a href="{{ route('about') }}" class="text-white/70 hover:text-white transition text-sm">Tentang
                            Kami</a></li>
                    <li><a href="{{ url('/certificate/validate') }}"
                            class="text-white/70 hover:text-white transition text-sm">Verifikasi Sertifikat</a></li>
                    <li><a href="{{ route('privacy') }}"
                            class="text-white/70 hover:text-white transition text-sm">Kebijakan Privasi</a></li>
                    <li><a href="{{ url('/help-center') }}"
                            class="text-white/70 hover:text-white transition text-sm">Pusat Bantuan</a></li>
                </ul>
            </div>

            <!-- 3. Pembelajaran -->
            <div>
                <h4 class="font-bold text-lg mb-6">Pembelajaran</h4>
                <ul class="space-y-4">
                    <li><a href="#" class="text-white/70 hover:text-white transition text-sm">Pelatihan</a></li>
                    <li><a href="#" class="text-white/70 hover:text-white transition text-sm">Webinar</a></li>
                </ul>
            </div>

            <!-- 4. Hubungi Kami -->
            <div>
                <h4 class="font-bold text-lg mb-6">Hubungi Kami</h4>
                <ul class="space-y-6">
                    <!-- Address -->
                    <li class="flex items-start gap-3">
                        <svg class="w-5 h-5 text-white flex-shrink-0 mt-0.5" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z">
                            </path>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                        </svg>
                        <span class="text-white/70 text-sm" translate="no">
                            Grha Trilogika, Jl. Ontoseno No. 47, Jambon 01/21, Trihanggo, Gamping, Sleman, Daerah Istimewa Yogyakarta 55291
                        </span>
                    </li>

                    <!-- Email -->
                    <li class="flex items-center gap-3">
                        <svg class="w-5 h-5 text-white flex-shrink-0" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z">
                            </path>
                        </svg>
                        <a href="mailto:info@trilogikaedutama.id" translate="no"
                            class="text-white/70 hover:text-white transition text-sm max-lg:-my-0.5 max-lg:py-0.5">info@trilogikaedutama.id</a>
                    </li>

                    <!-- Phone -->
                    <li class="flex items-center gap-3">
                        <svg class="w-5 h-5 text-white flex-shrink-0" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z">
                            </path>
                        </svg>
                        <a href="tel:+6285701246319" translate="no" class="text-white/70 hover:text-white transition text-sm max-lg:-my-0.5 max-lg:py-0.5">+62 857
                            0124 6319</a>
                    </li>

                    <!-- Hours -->
                    <li class="flex items-start gap-3">
                        <svg class="w-5 h-5 text-white flex-shrink-0 mt-0.5" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <div class="text-white/70 text-sm">
                            <p>Senin - Jumat</p>
                            <p>08.00 - 17.00</p>
                        </div>
                    </li>
                </ul>
            </div>
        </div>

        <div class="border-t border-white/10 pt-8 mt-8 text-center relative">
            <p class="text-white/60 text-sm">&copy; {{ date('Y') }}. TRILOGIKA EDUTAMA. Hak cipta dilindungi.</p>

            <!-- Back to Top Button: Bottom Right inside footer -->
            <button onclick="window.scrollTo({top: 0, behavior: 'smooth'})" aria-label="Kembali ke atas"
                class="absolute right-0 bottom-0 mb-8 mr-0 bg-red-600 hover:bg-red-700 text-white w-10 h-10 rounded-full flex items-center justify-center shadow-lg transition transform hover:-translate-y-1 z-10">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path>
                </svg>
            </button>
        </div>
    </div>
</footer>