<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Kata sandi tunggal untuk akun demo BARU (opsional)
    |--------------------------------------------------------------------------
    |
    | Seeder tidak lagi menyimpan kata sandi di repo. Bila nilai ini kosong (bawaan), setiap akun demo yang baru
    | dibuat mendapat kata sandi acak yang BERBEDA, ditampilkan sekali di konsol dan tidak disimpan di mana pun.
    |
    | Bila SEED_USER_PASSWORD diisi (di .env lokal, jangan di repo), semua akun demo BARU memakai nilai itu dan
    | konsol hanya memberi tahu bahwa nilai tersebut dipakai (tanpa menampilkannya). Panjang minimal 12 karakter;
    | yang lebih pendek ditolak. Akun yang sudah ada tidak pernah diubah kata sandinya.
    |
    | db:seed hanya berjalan di APP_ENV local/testing, jadi nilai ini tidak berguna (dan tidak perlu) di produksi.
    | Seeder membacanya lewat config('seeding.password'), bukan env() langsung.
    |
    */

    'password' => env('SEED_USER_PASSWORD'),

];
