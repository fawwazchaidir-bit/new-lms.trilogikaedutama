<?php

/**
 * Paket E: pengaturan halaman program (E11, dilengkapi E6).
 *
 * E6 menambahkan isi per kursus (subjudul, manfaat, persona, FAQ, ...) di berkas ini; E5 kemudian memindahkannya ke
 * database dengan berkas ini tetap sebagai cadangan.
 */
return [

    /*
    | Domain web utama. URL program BNSP (courses.related_certification_url) wajib https dan berada di domain ini
    | (atau subdomainnya), supaya admin tidak bisa mengarahkan pembeli ke situs lain.
    */
    'main_site_domain' => 'trilogikaedutama.id',

    /*
    | Aturan klaim 7.3: baris "Lulus e-learning? Dapatkan kode potongan {x}% ..." hanya tampil bila kode alumni
    | benar-benar bisa ditukar. Nyalakan SETELAH E13 (kode alumni) dan validasi di checkout web utama siap.
    | .env: PROGRAM_ALUMNI_CODES_REDEEMABLE=true
    */
    'alumni_codes_redeemable' => (bool) env('PROGRAM_ALUMNI_CODES_REDEEMABLE', false),

    /*
    | Paket E (E13): masa berlaku kode alumni (hari) sejak sertifikat terbit. Kode dibuat sekali per pengguna per kursus
    | SAAT sertifikat terbit (bukan saat halaman dibuka), jadi hitungan masa berlakunya dimulai saat itu.
    */
    'alumni_code_valid_days' => (int) env('ALUMNI_CODE_VALID_DAYS', 90),

    /*
    | Paket E (E8): form "Minta penawaran in-house" menggantikan tautan WhatsApp Gelombang 1 di kartu beli. BAWAAN MATI: sebelum
    | dinyalakan, tautan WhatsApp tetap dipakai dan rute form 404. Nyalakan di akhir bersama keputusan rilis lain.
    | .env: PROGRAM_INHOUSE_FORM=true
    */
    'inhouse_form' => (bool) env('PROGRAM_INHOUSE_FORM', false),

    /*
    | Paket E (E8/E13): email tim sales penerima permintaan penawaran in-house (dan "Kabari saya" E13). Kosong = permintaan tetap
    | tersimpan dan terlihat di admin tetapi tidak ada email yang dikirim (dicatat di log); dikirim lewat antrean.
    */
    'sales_email' => env('SALES_EMAIL'),

    /*
    | Nomor WhatsApp admin (format 62..., tanpa + dan spasi), dari .env ADMIN_WHATSAPP. Dipakai tautan "Minta
    | penawaran in-house" dan "Hubungi Admin". Kosong = tautan WhatsApp disembunyikan (tidak ada nomor tiruan).
    */
    'admin_whatsapp' => env('ADMIN_WHATSAPP', ''),

    /*
    | Aturan klaim 7.3: "(2 halaman)" pada sertifikat penyelesaian hanya benar setelah E12 live. Nyalakan di .env
    | (PROGRAM_CERTIFICATE_TWO_PAGES=true) bersamaan dengan rilis E12.
    */
    'certificate_two_pages' => (bool) env('PROGRAM_CERTIFICATE_TWO_PAGES', false),

    /*
    | Aturan klaim 7.3: teks masa akses SEBELUM E17 (benar karena akses saat ini tanpa batas, jadi >= 12 bulan).
    | Setelah E17 live, dan kolom courses.access_duration_days ada, nilai dari kursus itu yang dipakai.
    */
    'access_text_default' => '12 bulan',

    /*
    | Aturan klaim 7.3: kalimat jejaring alumni. Pemilik bertanggung jawab atas kebenarannya (harus bisa dibuktikan).
    | Avatar hanya tampil bila foto berizin ada: daftar jalur relatif terhadap public/ (WebP), maksimal 4.
    | Kosong = hanya teks.
    */
    'alumni_network_text' => 'Jejaring 1.000+ alumni Trilogika Edutama',
    'alumni_avatars' => [],

    /*
    | Frasa yang tidak boleh muncul di view/email/notifikasi LMS: LMS menjual E-Learning Mandiri, bukan sertifikasi
    | BNSP (item K laporan, E11 butir 4). Dipindai oleh tests/Feature/ElearningClaimsScanTest. Tiap isi adalah pola
    | PCRE tanpa pembatas, tidak peduli huruf besar/kecil. Bentuk penyangkalan ("tanpa sesi live") sengaja lolos.
    | Pengecualian: blok perbandingan (components/program/compare.blade.php), yang memang menjelaskan program BNSP.
    */
    'forbidden_phrases' => [
        '(?<!tanpa )(?<!tidak ada )(?<!bukan )sesi live',
        'sertifikat kompetensi (bnsp|nasional)',
        'sertifikat pelatihan resmi',
        'gelar (non-akademik )?cpt',
        'master trainer bnsp',
        'pin trainer',
        '\b16 ?jpl\b',
        'seumur hidup',
        'dibimbing langsung',
    ],

    /*
    | Isi per kursus, dikunci per slug (bagian 7.2). `default` dipakai bila slug kursus tidak punya nilai sendiri.
    | E6 melengkapi daftar ini; E5 memindahkannya ke admin.
    |
    | certification_lines: dua baris keunggulan program BNSP di blok perbandingan (E11). Bawaan sengaja umum;
    | sebutan khusus (mis. gelar CPT) hanya untuk kursus yang memang memberinya.
    */
    'courses' => [

        /*
        | default: berlaku untuk kursus yang slug-nya tidak punya nilai sendiri. Hanya isi yang benar untuk SEMUA
        | kursus LMS (produk = E-Learning Mandiri). Bagian yang tidak punya isi disembunyikan di halaman.
        | Isi akhir FAQ dari pemilik (instruksi 7.2); `only_with_certification` = tampil hanya bila kursus punya
        | tautan program BNSP (courses.related_certification_url).
        */
        'default' => [
            'certification_lines' => [
                'Sesi live bersama trainer + uji kompetensi',
                'Sertifikat Kompetensi BNSP bila dinyatakan kompeten',
            ],
            // Kotak upsell di layar berhasil (E1), hanya tampil bila kursus punya tautan program BNSP.
            'upsell_title' => 'Ingin lanjut ke sertifikasi BNSP?',
            'upsell_text' => 'Program Pelatihan & Sertifikasi BNSP dijual di web utama.',
            'faq' => [
                [
                    'q' => 'Apakah saya langsung mendapat sertifikat BNSP?',
                    'a' => 'Tidak. Kelas ini memberi sertifikat penyelesaian e-learning. Sertifikat Kompetensi BNSP diperoleh lewat program Pelatihan & Sertifikasi di web utama, termasuk uji kompetensi.',
                    'only_with_certification' => true,
                ],
                [
                    'q' => 'Apakah ada sesi live dengan trainer?',
                    'a' => 'Tidak. Ini kelas e-learning mandiri: Anda belajar lewat video, materi PDF, dan kuis kapan saja, tanpa jadwal live.',
                ],
                [
                    'q' => 'Berapa lama masa akses kelas?',
                    'a' => '{akses}',
                ],
                [
                    'q' => 'Bisa dibayar oleh kantor dengan invoice?',
                    'a' => 'Bisa. Saat checkout, buka bagian "Dibayar oleh perusahaan / butuh invoice resmi?" lalu isi nama perusahaan, NPWP, dan alamat. Setelah pembayaran lunas, tim finance mengirim invoice resmi maksimal 1×24 jam kerja. Butuh bantuan? Hubungi admin kami.',
                ],
            ],
            'closing_title' => 'Siap Mulai Belajar?',
        ],

        /*
        | professional-trainer: isi awal DIAMBIL DARI KANVAS DESAIN D (artboard "Desain D gabungan"). Pemilik
        | mengonfirmasi/merevisi sebelum iklan (instruksi bagian 10 butir 7). Gambar (poster, kartu materi, foto
        | kelas, tangkapan layar) diletakkan di public/images/program/professional-trainer/ dalam WebP; selama
        | berkasnya belum ada, bagiannya tampil tanpa gambar atau disembunyikan, bukan diisi placeholder.
        */
        'professional-trainer' => [
            'upsell_title' => 'Ingin sertifikat BNSP + gelar CPT?',
            'headline' => 'Jadi Instruktur Profesional',
            'subtitle' => 'Kuasai cara menyusun program, memandu kelas, dan mengevaluasi pelatihan sesuai SKKNI — belajar mandiri, tanpa jadwal live.',
            'certification_lines' => [
                'Sesi live bersama Master Trainer + uji kompetensi',
                'Sertifikat Kompetensi BNSP + gelar CPT bila kompeten',
            ],
            'learn_intro' => 'Ikuti proses pelatihan sejak menyusun program hingga menilai hasil belajar.',
            'learn_cards' => [
                ['title' => 'Menyusun Program Pelatihan', 'text' => 'Mulai dari kebutuhan peserta, lalu susun tujuan dan urutan sesi.', 'image' => 'images/program/professional-trainer/video.webp', 'image_alt' => 'Tangkapan layar video pembelajaran di LMS'],
                ['title' => 'Menyajikan Materi', 'text' => 'Cara membuka kelas, menjelaskan materi, dan mengajak peserta berlatih.', 'image' => 'images/program/professional-trainer/pdf.webp', 'image_alt' => 'Tangkapan layar materi PDF di LMS'],
                ['title' => 'Mengevaluasi Hasil Belajar', 'text' => 'Gunakan lembar penilaian untuk umpan balik yang spesifik.', 'image' => 'images/program/professional-trainer/kuis.webp', 'image_alt' => 'Tangkapan layar kuis modul di LMS'],
            ],
            'persona_intro' => 'Untuk siapa pun yang ingin mengajar lebih terstruktur. Tidak ada syarat khusus untuk membeli kelas ini.',
            'persona' => ['Guru & dosen', 'Trainer & coach', 'HR / L&D internal', 'Praktisi & mentor'],
            'persona_photo' => 'images/program/professional-trainer/kelas.webp',
            'persona_photo_alt' => 'Dokumentasi kelas Trilogika Edutama',
            // Kalimat pengantar "Isi Kelas" dibentuk dari data (ProgramPage::classIntro): klaim kuis/bonus hanya bila benar.
            // Rincian isi paket bonus di bawah ini dari desain; pemilik memastikan sesuai isi pelajaran bonus yang diterbitkan.
            'class_bonus_text' => 'Bonus template: program pelatihan, rencana penyajian, lembar evaluasi',
            'class_screenshot' => 'images/program/professional-trainer/halaman-kelas.webp',
            'class_screenshot_alt' => 'Tangkapan layar halaman kelas di LMS',
            'preview_poster' => 'images/program/professional-trainer/poster.webp',
            'closing_title' => 'Siap Memimpin Pelatihan?',
        ],

    ],

];
