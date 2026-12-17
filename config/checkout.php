<?php

/**
 * Paket E (E1): pengaturan checkout tamu Desain D.
 */
return [

    /*
    | Teks kotak centang wajib (item K3 laporan). Berlaku untuk tamu, pengguna login, dan bundle; waktu dicentang
    | disimpan di transactions.elearning_ack_at sebagai bukti bila ada sengketa. Ada di config supaya bisa diubah
    | tanpa menyentuh view.
    */
    'elearning_ack_text' => 'Saya paham ini e-learning mandiri tanpa sesi live, terpisah dari program Sertifikasi BNSP.',

    /*
    | Metode pembayaran di layar 3 dan kode kanal Midtrans-nya (parameter `enabled_payments` Snap).
    |
    | MIDTRANS_CARRY_METHOD (bawaan: MATI). Bila menyala, metode yang dipilih di layar 3 dibawa ke Snap lewat
    | `enabled_payments`, sehingga pembeli tidak memilih dua kali. Bila mati, layar 3 tidak menampilkan pilihan dan
    | Snap menampilkan semua metode yang aktif di akun (fallback yang diizinkan instruksi). JANGAN dinyalakan sebelum
    | (1) hasil spike di sandbox Midtrans dicocokkan (docs/paket-e/E1-SPIKE-ENABLED-PAYMENTS.md) dan (2) daftar kanal
    | yang AKTIF di akun produksi dicocokkan dengan `channels` di bawah (pertanyaan pemilik #8).
    */
    /*
    | Paket E (E7): alamat email tim finance yang menerima permintaan invoice resmi (pembeli yang mencentang "Dibayar oleh
    | perusahaan"). Diisi di .env (FINANCE_EMAIL); kosong = tidak ada email dikirim (permintaan tetap tersimpan di transaksi
    | dan ada di ekspor CSV admin). LMS tidak menerbitkan invoice: sistem finance satu-satunya penerbit invoice resmi.
    */
    'finance_email' => env('FINANCE_EMAIL'),

    'carry_method_to_snap' => (bool) env('MIDTRANS_CARRY_METHOD', false),

    'methods' => [
        'qris' => [
            'label' => 'QRIS',
            'hint' => 'GoPay, OVO, DANA, ShopeePay, m-banking. Kelas aktif dalam hitungan detik.',
            'channels' => ['other_qris', 'gopay', 'shopeepay'],
        ],
        'va' => [
            'label' => 'Virtual Account',
            'hint' => 'BCA, BNI, BRI, Mandiri, Permata, CIMB, BSI, dan bank lain',
            // cimb_va, bsi_va, other_va ditambahkan setelah uji sandbox (docs/paket-e/E1-SPIKE-ENABLED-PAYMENTS.md bagian 5): tanpanya
            // kanal itu tidak terjangkau saat MIDTRANS_CARRY_METHOD menyala. Kanal yang tidak aktif di akun diabaikan Midtrans
            // selama masih ada satu kanal sah, jadi menambah kanal aman.
            'channels' => ['bca_va', 'bni_va', 'bri_va', 'permata_va', 'echannel', 'cimb_va', 'bsi_va', 'other_va'],
        ],
        'card' => [
            'label' => 'Kartu kredit / debit',
            'hint' => 'Visa, Mastercard, JCB',
            'channels' => ['credit_card'],
        ],
        // Pilihan tambahan (keputusan pemilik 17 Des 2026): kanal yang tadinya hanya muncul bila Snap menampilkan semua metode.
        // min_amount/max_amount (Rupiah) = batas kanal di sandbox Midtrans; di luar batas pilihan disembunyikan dan token
        // dibuat tanpa pembatasan kanal (semua metode), supaya tidak pernah ada token yang tidak bisa dibayar. CEK ULANG batas
        // ini di akun produksi sebelum MIDTRANS_CARRY_METHOD dinyalakan.
        'dana' => [
            'label' => 'DANA',
            'hint' => 'Bayar dari saldo DANA.',
            'channels' => ['dana'],
        ],
        'store' => [
            'label' => 'Bayar di gerai',
            'hint' => 'Alfamart atau Indomaret: dapat kode bayar, lalu bayar di kasir. Kelas aktif setelah pembayaran terkonfirmasi.',
            'channels' => ['alfamart', 'indomaret'],
            'min_amount' => 10000,
            'max_amount' => 5000000,
        ],
        'paylater' => [
            'label' => 'Bayar nanti (paylater)',
            'hint' => 'Akulaku atau Kredivo.',
            'channels' => ['akulaku', 'kredivo'],
            'min_amount' => 5000,
        ],
    ],

];
