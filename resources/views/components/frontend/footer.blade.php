<footer class="bg-secondary text-white py-16">
    <div class="container mx-auto px-7 max-w-[75rem]">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-8">
            <!-- Brand -->
            <div class="col-span-1 md:col-span-2">
                <div class="flex items-center space-x-2 mb-4">
                    <img src="{{ asset('img/TE.png') }}" alt="Logo" class="w-10 h-10">
                    <span class="text-md font-bold">LMS Trilogika Edutama</span>
                </div>
                <p class="text-white/70 mb-4">Platform pembelajaran online terbaik untuk meningkatkan skill dan karir
                    Anda.</p>
            </div>

            <!-- Quick Links -->
            <div>
                <h4 class="font-bold mb-4">Quick Links</h4>
                <ul class="space-y-2">
                    <li><a href="{{ url('/courses') }}" class="text-white/70 hover:text-white transition">All
                            Courses</a></li>
                    <li><a href="#" class="text-white/70 hover:text-white transition">Categories</a></li>
                    <li><a href="#" class="text-white/70 hover:text-white transition">About Us</a></li>
                </ul>
            </div>

            <!-- Support -->
            <div>
                <h4 class="font-bold mb-4">Support</h4>
                <ul class="space-y-2">
                    <li><a href="#" class="text-white/70 hover:text-white transition">Contact</a></li>
                    <li><a href="#" class="text-white/70 hover:text-white transition">FAQ</a></li>
                    <li><a href="#" class="text-white/70 hover:text-white transition">Terms of Service</a></li>
                </ul>
            </div>
        </div>

        <div class="border-t border-white/border-white/20 mt-12 pt-8 text-center text-white/50">
            <p>&copy; {{ date('Y') }} LMS Trilogika Edutama. All rights reserved.</p>
        </div>
    </div>
</footer>