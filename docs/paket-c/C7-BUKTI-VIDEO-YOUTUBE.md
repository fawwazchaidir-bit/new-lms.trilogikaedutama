# C7 — Bukti: video YouTube (Unlisted) yang divalidasi dan disematkan dengan aman

## Yang berubah

| Area | Perubahan |
|---|---|
| `App\Support\YouTube` | Satu sumber kebenaran: `id($url)` hanya menerima host YouTube yang dikenal (`youtube.com`, `www.`, `m.`, `youtube-nocookie.com`, `youtu.be`), skema http/https, tanpa `user:pass@`, ID 11 karakter `[A-Za-z0-9_-]`. `canonicalUrl()` dan `embedUrl()` membangun URL dari ID, bukan dari input. |
| `App\Rules\YoutubeUrl` | Aturan validasi untuk form instruktur (pesan Indonesia). |
| `CourseCurriculum::saveLesson` | Lesson video bersumber tautan wajib lolos `YoutubeUrl`; yang disimpan adalah bentuk kanonik `https://www.youtube.com/watch?v={id}` (tanpa `?si=`, `&list=`, `&t=`). Kolom `content` tetap berisi URL `http…`, jadi deteksi "tautan vs unggahan" di tempat lain tidak berubah. |
| Form admin | Label "Tautan YouTube", teks bantu (Unlisted + "Izinkan penyematan", jangan Private, Unlisted ≠ perlindungan konten), pratinjau thumbnail `i.ytimg.com` setelah tautan valid (C7.5, tanpa panggilan server). |
| `show.blade.php` | `$videoId = YouTube::id(...)` dipakai blok video **dan** footer. Iframe `youtube-nocookie.com/embed/{id}?enablejsapi=1&rel=0&playsinline=1&origin={host yang dibuka siswa}` dengan `referrerpolicy="strict-origin-when-cross-origin"`, tanpa `autoplay`, tanpa `sandbox`. Konten non-YouTube lama → placeholder "Video belum dapat ditampilkan. Silakan hubungi instruktur." (tidak ada `<iframe`). MP4 unggahan tidak berubah. |
| `resources/js/lesson-video.js` | Modul Vite (2,0 kB, 1,0 kB gzip), dimuat hanya pada lesson YouTube. Pemuat `iframe_api` berbasis Promise: satu skrip, pemanggil mengantre sampai `YT.Player` benar-benar ada (cabang "`window.YT` ada tetapi `YT.Player` belum siap" yang dulu melempar error), callback lama dihormati, cadangan polling, batas waktu 15 dtk, gagal tidak mengunci percobaan berikutnya. `ENDED` → `canComplete`; `onError` → pesan Indonesia di atas pemutar (100 / 101 & 150 / 153 / lainnya) + `console.warn(kode)`; `destroy()` saat komponen dilepas. |

**Perilaku "Watch to Complete" tidak diubah** (keputusan M1 tetap di pemilik).

## Bug yang ditemukan dan diperbaiki selama pengerjaan

- Blade salah mengurai `@php(...)` **inline** bila file yang sama juga punya blok `@php … @endphp` (regex blok menelan semuanya sampai `@endphp` berikutnya). Ini membuat `course-curriculum.blade.php` gagal dikompilasi dan tertangkap tes. Kedua pemakaian diganti (blok `@php … @endphp` / `@if($x = …)`). `checkout/success.blade.php` memakai `@php(...)` inline, tetapi tidak punya blok `@php` sehingga aman; tidak diubah.

## Tes

| Berkas | Jumlah | Isi |
|---|---|---|
| `tests/Unit/YouTubeTest.php` | 48 | URL valid → ID benar; host palsu (`evil.com/?u=youtube.com/...`, `youtube.com.evil.com`, `youtube.com@evil.com`), ID 10/12 karakter, playlist saja, `javascript:`, kosong/null → `null` |
| `tests/Feature/YoutubeLessonTest.php` | 33 | Simpan: 8 bentuk URL valid → kanonik; 10 URL ditolak; kosong; edit tidak bisa menukar URL asing; sumber `upload` tanpa berkas tidak bisa menyelundupkan URL; lesson Vimeo lama wajib diganti saat disimpan (data lama tidak diubah otomatis); unggahan MP4 tetap jalan. Render: embed nocookie tanpa URL mentah/`si=`/`autoplay`/`sandbox`; `origin` mengikuti host yang dibuka (APP_URL sengaja berbeda); 5 jenis konten lama → placeholder tanpa `<iframe` dan tanpa host asing; MP4 tetap `<video>`; siswa tanpa pendaftaran ditolak |
| `docs/paket-c/harness-video-youtube/e2e.cjs` | 34 pemeriksaan | Playwright di aplikasi sungguhan dengan stub IFrame API (lihat README harness): alur normal dengan loader lambat, `YT` ada tapi `YT.Player` belum siap, kode error 100/101/150/153/5, API diblokir, placeholder, MP4, iframe asli bertahan setelah Livewire me-render ulang (`toggleComplete`), tidak ada permintaan ke `www.youtube.com/embed` |

Suite penuh di branch ini: **514 tes, 2366 assertion, lulus** (sebelum C7: 433).

Tangkapan layar: `c7-error-153.png` (overlay error di atas pemutar), `c7-placeholder.png` (data lama non-YouTube).

## Yang TIDAK terbukti di sandbox (wajib dikerjakan pemilik/QA — C7.7)

Stub membuktikan logika aplikasi, bukan perilaku YouTube. Belum diverifikasi:

1. **Matriks 4 video nyata** (Public / Unlisted + embed ON / Unlisted + embed OFF / Private) di desktop dan HP: terputar, `ENDED` mengaktifkan "Mark Complete", pesan error kode 101/150 dan 100 muncul. Pemetaan kode error mengikuti dokumentasi IFrame API; perilaku nyata tiap jenis video belum diuji.
2. **Header `Referrer-Policy: no-referrer`** dari hosting/CDN (`curl -I https://domain/`): bila ada, embed bisa gagal dengan error 153.
3. Tidak ada cookie YouTube sebelum video diputar (nocookie) — perlu cek di browser sungguhan.
4. HP lama (iOS 15/16, Android lama) untuk pemutar dan overlay.
5. **Data lama (read-only, perlu akses produksi):** `SELECT id, content FROM lessons WHERE type='video' AND content LIKE 'http%' AND content NOT REGEXP 'youtu';` Lesson non-YouTube lama tidak diubah otomatis dan akan menampilkan placeholder; instruktur harus menggantinya saat edit (form menolak simpan sampai tautan diganti).
6. oEmbed server-side (C7.5 butir 2) **tidak dibuat**: perilakunya untuk 4 jenis video belum terverifikasi dan instruksi melarang rilis bila tidak konsisten.

## Catatan

- Console Chromium menampilkan peringatan "Allow attribute will take precedence over 'allowfullscreen'": `allow="… fullscreen"` dan `allowfullscreen` sengaja dipakai bersamaan sesuai instruksi (kompatibilitas WebView lama). Tidak berbahaya.
- Bila `iframe_api` gagal dimuat (pemblokir iklan/jaringan), tombol tetap terkunci seperti sebelumnya, dan sebabnya tercatat di console. Siswa bisa memuat ulang halaman. Apakah perlu jalur keluar bagi siswa yang tidak bisa memuat API adalah bagian keputusan M1 (watch-to-complete).
- Label form berubah dari "External URL (YouTube/Vimeo)" menjadi "Tautan YouTube": instruktur yang terbiasa menempel tautan Vimeo akan melihat pesan penolakan.
