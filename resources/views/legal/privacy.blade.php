{{--
    Paket E (E2) dan L-20: halaman kebijakan privasi. Isi dipilih App\Support\PrivacyPolicy ($policy): berkas Markdown di repo
    (resources/content/kebijakan-privasi.md, sumber utama), cadangan PRIVACY_POLICY_TEXT (teks polos), atau "sedang disiapkan".
    Satu H1 di semua kasus: untuk sumber berkas teksnya berasal dari H1 di Markdown (badan tidak memuat H1 lagi).

    Cetak mentah hanya untuk $policy->html: hasil Str::markdown dengan html_input=strip dan allow_unsafe_links=false. Judul, daftar isi,
    dan teks cadangan selalu lewat cetak ber-escape. Warna prose memakai variabel typography (bukan kelas Tailwind baru) supaya
    public/build tidak berubah.
--}}
@php
    $gayaProse = '--tw-prose-body:#263347;--tw-prose-headings:#070D1B;--tw-prose-links:#8C1C1C;--tw-prose-bold:#070D1B;--tw-prose-counters:#596474;--tw-prose-bullets:#596474;';
@endphp
<x-program-layout title="Kebijakan Privasi — LMS Trilogika" :description="$policy->deskripsi" :canonical="route('privacy')">
    <div class="max-w-[760px] mx-auto px-4 lg:px-6 py-8 lg:py-12">
        <h1 class="text-[30px] lg:text-[40px] leading-tight font-extrabold text-ink mb-4 break-words">{{ $policy->judul }}</h1>

        @if ($policy->sumber === \App\Support\PrivacyPolicy::SUMBER_BERKAS)
            @if (count($policy->daftarIsi) > 1)
                {{-- Daftar isi bertaut ke id tiap H2. <details> tertutup: tanpa JavaScript dan tidak memanjangkan halaman di HP. --}}
                <nav aria-label="Daftar isi" data-daftar-isi class="mb-6 rounded-xl border border-line bg-soft-gray">
                    <details>
                        <summary class="list-none [&::-webkit-details-marker]:hidden flex items-center justify-between gap-3 min-h-[48px] px-4 cursor-pointer text-[15px] font-bold text-ink">
                            Daftar isi
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                        </summary>
                        <ul class="px-4 pb-3">
                            @foreach ($policy->daftarIsi as $bagian)
                                <li><a href="#{{ $bagian['id'] }}" class="flex items-center min-h-[44px] text-[15px] text-primary underline">{{ $bagian['judul'] }}</a></li>
                            @endforeach
                        </ul>
                    </details>
                </nav>
            @endif

            <article data-kebijakan-privasi class="prose max-w-none text-body break-words" style="{{ $gayaProse }}">{!! $policy->html !!}</article>
        @elseif ($policy->sumber === \App\Support\PrivacyPolicy::SUMBER_ENV)
            <div class="prose max-w-none text-body whitespace-pre-line break-words">{{ $policy->teks }}</div>
        @else
            <p class="text-[16px] text-body">Teks kebijakan privasi LMS Trilogika Edutama sedang disiapkan. Untuk pertanyaan tentang data pribadi Anda, hubungi admin kami.</p>
        @endif

        <p class="mt-6"><button type="button" data-consent-open class="min-h-[44px] text-primary font-bold underline">Atur preferensi cookie</button></p>
    </div>
</x-program-layout>
