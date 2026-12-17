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

    /*
    | Paket E (E17): jendela perpanjangan masa akses, dalam hari. Peserta yang aksesnya tinggal <= jumlah ini (atau sudah habis) boleh
    | membeli lagi: perpanjangan dihitung dari tanggal habis, jadi tidak ada hari yang hilang. Sama dengan jendela email pengingat
    | `enrollments:remind-expiring`. Akses tanpa batas tidak pernah bisa diperpanjang.
    */
    'renewal_window_days' => (int) env('RENEWAL_WINDOW_DAYS', 30),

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

    /*
    | Paket E (E16): layar 4 "Menunggu pembayaran" untuk Virtual Account. Instruksi per bank adalah TEKS STATIS (bukan dari
    | Midtrans): menu aplikasi bank bisa berubah, jadi pemilik/CS perlu menyegarkannya berkala. Kunci = kode bank Midtrans
    | (`va_numbers[].bank`, atau `permata`, atau `mandiri` untuk echannel); `default` untuk bank yang belum terdaftar.
    | Placeholder: {va} nomor VA, {amount} jumlah, {biller} kode perusahaan, {key} kode pembayaran (Mandiri).
    */
    'va_banks' => [
        'bca' => ['label' => 'BCA', 'steps' => [
            'ATM BCA: Transaksi Lainnya > Transfer > ke Rekening BCA Virtual Account, masukkan nomor {va}.',
            'm-BCA: m-Transfer > BCA Virtual Account, masukkan nomor {va}.',
            'Pastikan jumlah yang tampil sama dengan {amount}, lalu konfirmasi.',
        ]],
        'bni' => ['label' => 'BNI', 'steps' => [
            'ATM BNI: Menu Lain > Transfer > Rekening Tabungan > Virtual Account Billing, masukkan nomor {va}.',
            'BNI Mobile Banking: Transfer > Virtual Account Billing, masukkan nomor {va}.',
            'Pastikan jumlah yang tampil sama dengan {amount}, lalu konfirmasi.',
        ]],
        'bri' => ['label' => 'BRI', 'steps' => [
            'ATM BRI: Transaksi Lain > Pembayaran > Lainnya > BRIVA, masukkan nomor {va}.',
            'BRImo: Pembayaran > BRIVA, masukkan nomor {va}.',
            'Pastikan jumlah yang tampil sama dengan {amount}, lalu konfirmasi.',
        ]],
        'permata' => ['label' => 'Permata', 'steps' => [
            'ATM Permata: Transaksi Lainnya > Pembayaran > Pembayaran Lainnya > Virtual Account, masukkan nomor {va}.',
            'PermataMobile X: Bayar > Virtual Account, masukkan nomor {va}.',
            'Pastikan jumlah yang tampil sama dengan {amount}, lalu konfirmasi.',
        ]],
        'cimb' => ['label' => 'CIMB Niaga', 'steps' => [
            'ATM CIMB Niaga: Transfer > Rekening CIMB Niaga Lain, atau menu Virtual Account, masukkan nomor {va}.',
            'OCTO Mobile: Transfer > Virtual Account, masukkan nomor {va}.',
            'Pastikan jumlah yang tampil sama dengan {amount}, lalu konfirmasi.',
        ]],
        'bsi' => ['label' => 'BSI', 'steps' => [
            'ATM BSI: Pembayaran/Pembelian > Virtual Account, masukkan nomor {va}.',
            'BSI Mobile: Pembayaran > Virtual Account, masukkan nomor {va}.',
            'Pastikan jumlah yang tampil sama dengan {amount}, lalu konfirmasi.',
        ]],
        'mandiri' => ['label' => 'Mandiri', 'steps' => [
            'ATM Mandiri: Bayar/Beli > Multipayment, masukkan kode perusahaan {biller}, lalu kode pembayaran {key}.',
            'Livin\' by Mandiri: Bayar > cari penyedia jasa dengan kode {biller}, lalu masukkan kode pembayaran {key}.',
            'Pastikan jumlah yang tampil sama dengan {amount}, lalu konfirmasi.',
        ]],
        'default' => ['label' => 'Virtual Account', 'steps' => [
            'Buka ATM atau aplikasi mobile banking bank yang Anda pilih, lalu pilih menu pembayaran Virtual Account.',
            'Masukkan nomor Virtual Account {va}.',
            'Pastikan jumlah yang tampil sama dengan {amount}, lalu konfirmasi.',
        ]],
    ],

    /*
    | Paket E (E16): kalimat "Instruksi ini juga dikirim ke email Anda" di layar 4. BAWAAN MATI karena email instruksi baru
    | ada di E10 (Gelombang 3); menyalakannya sebelum email itu ada membuat klaim yang tidak benar. Nyalakan bersamaan dengan rilis E10:
    | .env CHECKOUT_VA_EMAIL_INSTRUCTION=true.
    */
    'va_email_instruction' => (bool) env('CHECKOUT_VA_EMAIL_INSTRUCTION', false),

];

