<?php

/*
 * Hanya override yang diperlukan; opsi lain memakai default Livewire.
 *
 * Audit C1-R1: file sementara upload Livewire disimpan dengan ekstensi asli dari browser
 * (mis. .php) SEBELUM divalidasi. Jika disk default = 'public', file itu bisa diakses
 * dari /storage/livewire-tmp/. Paksa ke disk privat.
 */
return [
    'temporary_file_upload' => [
        'disk' => 'local',            // selalu privat (storage/app/private), apa pun FILESYSTEM_DISK
        'rules' => null,              // default Livewire: file|max:12288
        'directory' => 'livewire-tmp',
        'middleware' => 'throttle:20,1',
        'preview_mimes' => [
            'png', 'gif', 'bmp', 'svg', 'wav', 'mp4',
            'mov', 'avi', 'wmv', 'mp3', 'm4a',
            'jpg', 'jpeg', 'mpga', 'webp', 'wma',
        ],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],
];
