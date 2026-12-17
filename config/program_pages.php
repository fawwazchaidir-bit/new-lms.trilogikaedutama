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

        'default' => [
            'certification_lines' => [
                'Sesi live bersama trainer + uji kompetensi',
                'Sertifikat Kompetensi BNSP bila dinyatakan kompeten',
            ],
        ],

        'professional-trainer' => [
            'certification_lines' => [
                'Sesi live bersama Master Trainer + uji kompetensi',
                'Sertifikat Kompetensi BNSP + gelar CPT bila kompeten',
            ],
        ],

    ],

];
