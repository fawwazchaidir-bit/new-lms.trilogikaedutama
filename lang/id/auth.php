<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Baris Bahasa Autentikasi (Indonesia)
    |--------------------------------------------------------------------------
    |
    | Pesan yang tampil di formulir masuk (login) dan konfirmasi kata sandi.
    | Kunci mengikuti bawaan Laravel (vendor/.../Translation/lang/en/auth.php).
    |
    */

    'failed' => 'Email atau kata sandi tidak sesuai.',
    // L-13b: dipakai hanya bila kata sandi benar tetapi akun dinonaktifkan (tidak membocorkan status akun kepada yang tak punya kata sandi).
    'nonaktif' => 'Akun Anda dinonaktifkan. Hubungi admin untuk mengaktifkannya kembali.',
    'password' => 'Kata sandi yang Anda masukkan salah.',
    'throttle' => 'Terlalu banyak percobaan masuk. Silakan coba lagi dalam :seconds detik.',

];
