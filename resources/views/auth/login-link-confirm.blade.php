{{--
    Paket E (E1, audit E1-5): halaman konfirmasi tautan masuk. Membuka halaman ini (GET) TIDAK memakai tautan; hanya
    tombol di bawah (POST) yang memasukkan pengguna. Pemindai tautan email tidak menekan tombol.
--}}
<x-program-layout :title="'Masuk — '.config('app.name', 'LMS Trilogika')" :noindex="true" :with-footer="false">
    <div class="max-w-[460px] mx-auto px-4 py-12 text-center" data-login-link-confirm>
        <h1 class="text-[26px] leading-tight font-extrabold text-ink mb-2">Masuk ke akun Anda</h1>
        <p class="text-[15px] text-body mb-6">Masuk sebagai <strong class="break-all text-ink">{{ $email }}</strong>?</p>

        <form method="POST" action="{{ route('login.link.confirm', $token) }}">
            @csrf
            <button type="submit" class="w-full min-h-[56px] rounded-[14px] bg-cta hover:bg-cta-dark text-white font-extrabold text-[18px]" data-login-link-confirm-button>Ya, masuk sekarang</button>
        </form>

        <p class="text-[13px] text-muted mt-5">Bukan Anda yang meminta? Tutup halaman ini; tidak ada yang berubah sebelum Anda menekan tombol.</p>
    </div>
</x-program-layout>
