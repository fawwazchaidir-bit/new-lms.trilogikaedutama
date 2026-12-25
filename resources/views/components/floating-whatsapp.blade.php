{{-- Paket E (E6, 7.5.4): nomor dari config (.env ADMIN_WHATSAPP). Kosong = tombol tidak dirender (tanpa nomor tiruan). --}}
@php($waUrl = \App\Support\ProgramContent::whatsappUrl('Halo Admin, saya butuh bantuan untuk mendaftar atau belajar di Training Center'))
@if ($waUrl)
<!-- Floating WhatsApp Button -->
<a 
    href="{{ $waUrl }}" 
    target="_blank" 
    rel="noopener noreferrer"
    class="fixed bottom-6 right-6 z-40 flex items-center justify-center gap-3 group"
    title="Hubungi kami di WhatsApp"
>
    <!-- Label (Hidden on Mobile, Visible on Hover Desktop) -->
    <div class="bg-maroon-800 text-white px-6 py-3 rounded-full font-bold text-lg hidden sm:block shadow-lg group-hover:block transition-all whitespace-nowrap">
        <span>Butuh Bantuan?</span>
    </div>

    <!-- WhatsApp Button Circle -->
    <div class="bg-green-500 hover:bg-green-600 active:bg-green-700 w-16 h-16 rounded-full flex items-center justify-center shadow-xl transform group-hover:scale-110 transition-all focus:outline-none focus:ring-4 focus:ring-green-300">
        <!-- WhatsApp Icon -->
        <svg class="w-8 h-8 text-white" fill="currentColor" viewBox="0 0 24 24">
            <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.67-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.076 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421-7.403h-.004a9.87 9.87 0 00-4.869 1.171l-.546.327-5.57.608 1.19 3.861c.563 1.310.887 2.806.887 4.412 0 4.761 3.888 8.65 8.65 8.65a8.586 8.586 0 004.811-1.427l.46-.294 4.784-.666-1.202-3.78c-.423-1.112-.556-2.08-.556-3.616 0-1.735.181-3.51.887-4.412 0-4.761-3.888-8.65-8.65-8.65z"/>
        </svg>
    </div>

    <!-- Mobile Label (Always Visible) -->
    <div class="sm:hidden absolute bottom-20 right-0 bg-maroon-800 text-white px-4 py-2 rounded-lg font-bold text-sm whitespace-nowrap shadow-lg">
        Butuh Bantuan?
    </div>
</a>
@endif
