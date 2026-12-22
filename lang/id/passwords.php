<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Baris Bahasa Pengaturan Ulang Kata Sandi (Indonesia)
    |--------------------------------------------------------------------------
    |
    | Status yang dikembalikan broker kata sandi pada formulir "Lupa Kata Sandi"
    | dan "Atur Ulang Kata Sandi". Isi email tautannya ada di
    | app/Notifications/QueuedResetPassword.php.
    |
    */

    'reset' => 'Kata sandi Anda telah diatur ulang.',
    'sent' => 'Kami telah mengirim tautan pengaturan ulang kata sandi ke email Anda.',
    'throttled' => 'Mohon tunggu sebentar sebelum mencoba lagi.',
    'token' => 'Token pengaturan ulang kata sandi tidak valid atau sudah kedaluwarsa.',
    'user' => 'Kami tidak menemukan pengguna dengan alamat email tersebut.',

];
