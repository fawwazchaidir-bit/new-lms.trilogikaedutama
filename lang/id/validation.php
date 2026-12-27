<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Baris Bahasa Validasi (Indonesia)
    |--------------------------------------------------------------------------
    |
    | Pesan galat bawaan validator. Kunci mengikuti bawaan Laravel
    | (vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php);
    | tes LocaleIndonesiaTest memastikan tidak ada kunci yang tertinggal, sebab kunci
    | yang hilang tampil mentah ("validation.required") di hadapan pengguna.
    | ":Attribute" (huruf awal besar) dipakai di awal kalimat.
    |
    */

    'accepted' => ':Attribute harus disetujui.',
    'accepted_if' => ':Attribute harus disetujui jika :other adalah :value.',
    'active_url' => ':Attribute harus berupa URL yang valid.',
    'after' => ':Attribute harus berupa tanggal setelah :date.',
    'after_or_equal' => ':Attribute harus berupa tanggal setelah atau sama dengan :date.',
    'alpha' => ':Attribute hanya boleh berisi huruf.',
    'alpha_dash' => ':Attribute hanya boleh berisi huruf, angka, tanda hubung, dan garis bawah.',
    'alpha_num' => ':Attribute hanya boleh berisi huruf dan angka.',
    'array' => ':Attribute harus berupa array.',
    'ascii' => ':Attribute hanya boleh berisi karakter alfanumerik dan simbol satu byte.',
    'before' => ':Attribute harus berupa tanggal sebelum :date.',
    'before_or_equal' => ':Attribute harus berupa tanggal sebelum atau sama dengan :date.',
    'between' => [
        'array' => ':Attribute harus memiliki antara :min dan :max item.',
        'file' => ':Attribute harus berukuran antara :min dan :max kilobita.',
        'numeric' => ':Attribute harus bernilai antara :min dan :max.',
        'string' => ':Attribute harus terdiri dari :min sampai :max karakter.',
    ],
    'boolean' => ':Attribute harus bernilai benar atau salah.',
    'can' => ':Attribute berisi nilai yang tidak diizinkan.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'contains' => ':Attribute tidak memuat nilai yang diperlukan.',
    'current_password' => 'Kata sandi salah.',
    'date' => ':Attribute harus berupa tanggal yang valid.',
    'date_equals' => ':Attribute harus berupa tanggal yang sama dengan :date.',
    'date_format' => ':Attribute harus sesuai dengan format :format.',
    'decimal' => ':Attribute harus memiliki :decimal angka desimal.',
    'declined' => ':Attribute harus ditolak.',
    'declined_if' => ':Attribute harus ditolak jika :other adalah :value.',
    'different' => ':Attribute dan :other harus berbeda.',
    'digits' => ':Attribute harus terdiri dari :digits digit.',
    'digits_between' => ':Attribute harus terdiri dari :min sampai :max digit.',
    'dimensions' => ':Attribute memiliki dimensi gambar yang tidak valid.',
    'distinct' => ':Attribute memiliki nilai yang duplikat.',
    'doesnt_end_with' => ':Attribute tidak boleh diakhiri dengan salah satu dari berikut: :values.',
    'doesnt_start_with' => ':Attribute tidak boleh diawali dengan salah satu dari berikut: :values.',
    'email' => ':Attribute harus berupa alamat email yang valid.',
    'ends_with' => ':Attribute harus diakhiri dengan salah satu dari berikut: :values.',
    'enum' => ':Attribute yang dipilih tidak valid.',
    'exists' => ':Attribute yang dipilih tidak valid.',
    'extensions' => ':Attribute harus memiliki salah satu ekstensi berikut: :values.',
    'file' => ':Attribute harus berupa berkas.',
    'filled' => ':Attribute harus memiliki nilai.',
    'gt' => [
        'array' => ':Attribute harus memiliki lebih dari :value item.',
        'file' => ':Attribute harus berukuran lebih dari :value kilobita.',
        'numeric' => ':Attribute harus bernilai lebih dari :value.',
        'string' => ':Attribute harus terdiri dari lebih dari :value karakter.',
    ],
    'gte' => [
        'array' => ':Attribute harus memiliki :value item atau lebih.',
        'file' => ':Attribute harus berukuran minimal :value kilobita.',
        'numeric' => ':Attribute harus bernilai minimal :value.',
        'string' => ':Attribute harus terdiri dari minimal :value karakter.',
    ],
    'hex_color' => ':Attribute harus berupa warna heksadesimal yang valid.',
    'image' => ':Attribute harus berupa gambar.',
    'in' => ':Attribute yang dipilih tidak valid.',
    'in_array' => ':Attribute harus ada di dalam :other.',
    'integer' => ':Attribute harus berupa bilangan bulat.',
    'ip' => ':Attribute harus berupa alamat IP yang valid.',
    'ipv4' => ':Attribute harus berupa alamat IPv4 yang valid.',
    'ipv6' => ':Attribute harus berupa alamat IPv6 yang valid.',
    'json' => ':Attribute harus berupa string JSON yang valid.',
    'list' => ':Attribute harus berupa daftar.',
    'lowercase' => ':Attribute harus berupa huruf kecil.',
    'lt' => [
        'array' => ':Attribute harus memiliki kurang dari :value item.',
        'file' => ':Attribute harus berukuran kurang dari :value kilobita.',
        'numeric' => ':Attribute harus bernilai kurang dari :value.',
        'string' => ':Attribute harus terdiri dari kurang dari :value karakter.',
    ],
    'lte' => [
        'array' => ':Attribute tidak boleh memiliki lebih dari :value item.',
        'file' => ':Attribute harus berukuran maksimal :value kilobita.',
        'numeric' => ':Attribute harus bernilai maksimal :value.',
        'string' => ':Attribute harus terdiri dari maksimal :value karakter.',
    ],
    'mac_address' => ':Attribute harus berupa alamat MAC yang valid.',
    'max' => [
        'array' => ':Attribute tidak boleh memiliki lebih dari :max item.',
        'file' => ':Attribute tidak boleh berukuran lebih dari :max kilobita.',
        'numeric' => ':Attribute tidak boleh lebih dari :max.',
        'string' => ':Attribute tidak boleh lebih dari :max karakter.',
    ],
    'max_digits' => ':Attribute tidak boleh lebih dari :max digit.',
    'mimes' => ':Attribute harus berupa berkas dengan tipe: :values.',
    'mimetypes' => ':Attribute harus berupa berkas dengan tipe: :values.',
    'min' => [
        'array' => ':Attribute harus memiliki minimal :min item.',
        'file' => ':Attribute harus berukuran minimal :min kilobita.',
        'numeric' => ':Attribute harus bernilai minimal :min.',
        'string' => ':Attribute harus terdiri dari minimal :min karakter.',
    ],
    'min_digits' => ':Attribute harus terdiri dari minimal :min digit.',
    'missing' => ':Attribute harus tidak ada.',
    'missing_if' => ':Attribute harus tidak ada jika :other adalah :value.',
    'missing_unless' => ':Attribute harus tidak ada kecuali :other adalah :value.',
    'missing_with' => ':Attribute harus tidak ada jika :values ada.',
    'missing_with_all' => ':Attribute harus tidak ada jika :values ada.',
    'multiple_of' => ':Attribute harus kelipatan dari :value.',
    'not_in' => ':Attribute yang dipilih tidak valid.',
    'not_regex' => 'Format :attribute tidak valid.',
    'numeric' => ':Attribute harus berupa angka.',
    'password' => [
        'letters' => ':Attribute harus mengandung minimal satu huruf.',
        'mixed' => ':Attribute harus mengandung minimal satu huruf besar dan satu huruf kecil.',
        'numbers' => ':Attribute harus mengandung minimal satu angka.',
        'symbols' => ':Attribute harus mengandung minimal satu simbol.',
        'uncompromised' => ':Attribute yang diberikan pernah muncul dalam kebocoran data. Silakan pilih :attribute yang berbeda.',
    ],
    'present' => ':Attribute harus ada.',
    'present_if' => ':Attribute harus ada jika :other adalah :value.',
    'present_unless' => ':Attribute harus ada kecuali :other adalah :value.',
    'present_with' => ':Attribute harus ada jika :values ada.',
    'present_with_all' => ':Attribute harus ada jika :values ada.',
    'prohibited' => ':Attribute tidak diperbolehkan.',
    'prohibited_if' => ':Attribute tidak diperbolehkan jika :other adalah :value.',
    'prohibited_if_accepted' => ':Attribute tidak diperbolehkan jika :other disetujui.',
    'prohibited_if_declined' => ':Attribute tidak diperbolehkan jika :other ditolak.',
    'prohibited_unless' => ':Attribute tidak diperbolehkan kecuali :other termasuk dalam :values.',
    'prohibits' => ':Attribute melarang :other untuk ada.',
    'regex' => 'Format :attribute tidak valid.',
    'required' => ':Attribute wajib diisi.',
    'required_array_keys' => ':Attribute harus memuat entri untuk: :values.',
    'required_if' => ':Attribute wajib diisi jika :other adalah :value.',
    'required_if_accepted' => ':Attribute wajib diisi jika :other disetujui.',
    'required_if_declined' => ':Attribute wajib diisi jika :other ditolak.',
    'required_unless' => ':Attribute wajib diisi kecuali :other termasuk dalam :values.',
    'required_with' => ':Attribute wajib diisi jika :values ada.',
    'required_with_all' => ':Attribute wajib diisi jika :values ada.',
    'required_without' => ':Attribute wajib diisi jika :values tidak ada.',
    'required_without_all' => ':Attribute wajib diisi jika tidak ada satu pun dari :values.',
    'same' => ':Attribute harus sama dengan :other.',
    'size' => [
        'array' => ':Attribute harus memuat :size item.',
        'file' => ':Attribute harus berukuran :size kilobita.',
        'numeric' => ':Attribute harus bernilai :size.',
        'string' => ':Attribute harus terdiri dari :size karakter.',
    ],
    'starts_with' => ':Attribute harus diawali dengan salah satu dari berikut: :values.',
    'string' => ':Attribute harus berupa teks.',
    'timezone' => ':Attribute harus berupa zona waktu yang valid.',
    'unique' => ':Attribute sudah digunakan.',
    'uploaded' => ':Attribute gagal diunggah.',
    'uppercase' => ':Attribute harus berupa huruf besar.',
    'url' => ':Attribute harus berupa URL yang valid.',
    'ulid' => ':Attribute harus berupa ULID yang valid.',
    'uuid' => ':Attribute harus berupa UUID yang valid.',

    /*
    |--------------------------------------------------------------------------
    | Pesan Validasi Khusus
    |--------------------------------------------------------------------------
    |
    | Pesan khusus per kolom memakai konvensi "kolom.aturan". Pesan yang dipasang
    | langsung di komponen (Livewire/controller) tetap menang atas berkas ini.
    |
    */

    'custom' => [],

    /*
    |--------------------------------------------------------------------------
    | Nama Atribut
    |--------------------------------------------------------------------------
    |
    | Nama kolom yang tampil di pesan, supaya "password" menjadi "kata sandi" dan
    | "category_id" menjadi "kategori", bukan nama kolom mentah ("Category id wajib
    | diisi."). Berlaku untuk formulir publik (masuk, daftar, atur ulang kata sandi)
    | dan formulir admin/instruktur (Livewire). Nama atribut yang dipasang langsung
    | di komponen tetap menang. Kolom baru yang divalidasi: tambahkan di sini.
    |
    */

    'attributes' => [
        // Formulir publik
        'name' => 'nama',
        'email' => 'email',
        'password' => 'kata sandi',
        'password_confirmation' => 'konfirmasi kata sandi',
        'current_password' => 'kata sandi saat ini',
        'token' => 'token',
        'phone' => 'nomor telepon',

        // Kursus dan materi
        'title' => 'judul',
        'slug' => 'alamat URL (slug)',
        'description' => 'deskripsi',
        'long_description' => 'deskripsi lengkap',
        'category_id' => 'kategori',
        'course_id' => 'kursus',
        'thumbnail' => 'gambar sampul',
        'image' => 'gambar',
        'icon' => 'ikon',
        'articleImage' => 'gambar artikel',
        'price' => 'harga',
        'status' => 'status',
        'is_active' => 'status aktif',
        'order' => 'urutan',
        'notes' => 'catatan',
        'content' => 'isi',
        'file' => 'berkas',
        'key_takeaways' => 'poin penting',
        'key_takeaways.*' => 'poin penting',
        'terms_conditions' => 'syarat dan ketentuan',
        'bnsp_certification_link' => 'tautan sertifikasi BNSP',
        'lessonTitle' => 'judul materi',
        'lessonType' => 'jenis materi',
        'duration_minutes' => 'durasi (menit)',

        // Tugas akhir dan penilaian
        'submission_enabled' => 'pengumpulan tugas',
        'submission_deadline' => 'batas waktu pengumpulan tugas',
        'submission_validity_days' => 'masa berlaku pengumpulan tugas (hari)',
        'submission_instructions' => 'petunjuk tugas',
        'taskNotes' => 'catatan tugas',
        'taskFile' => 'berkas tugas',
        // L-16b: Livewire memeriksa unggahan sementara dengan nama atribut files.0; tanpa terjemahan pesan galat tahap itu tampil "taskFile gagal diunggah.".
        'files.0' => 'berkas',
        'gradingScore' => 'nilai',
        'gradingFeedback' => 'masukan',
        'gradingStatus' => 'status penilaian',
        'passing_grade' => 'nilai kelulusan',

        // Kuis, pre-test, dan post-test
        'passing_score' => 'nilai kelulusan',
        'quiz_weight' => 'bobot kuis',
        'post_test_weight' => 'bobot post-test',
        'shuffle_questions' => 'acak soal',
        'shuffle_options' => 'acak pilihan jawaban',
        'allow_retry' => 'izin mengulang',
        'max_attempts' => 'batas percobaan',
        'random_questions_count' => 'jumlah soal acak',
        'questionText' => 'teks soal',
        'questionPoint' => 'poin soal',
        'options' => 'pilihan jawaban',
        'options.*.text' => 'teks pilihan jawaban',
        'correctOptionIndex' => 'jawaban benar',

        // Promo, transaksi, dan peserta
        'code' => 'kode',
        'value' => 'nilai',
        'is_percentage' => 'jenis diskon (persen)',
        'min_purchase_amount' => 'minimum pembelian',
        'max_uses' => 'batas pemakaian',
        'start_date' => 'tanggal mulai',
        'end_date' => 'tanggal berakhir',
        'transaction_code' => 'kode transaksi',
        'payment_ref' => 'referensi pembayaran',
        'reason' => 'alasan',
        'newStatus' => 'status baru',
        'role' => 'peran',
        'is_admin_only' => 'khusus admin',
        'selectedUserId' => 'peserta',
        'selectedCourseId' => 'kursus',
        'selectedCourses' => 'kursus yang dipilih',
        'selected_courses' => 'kursus yang dipilih',
        'selected_courses.*' => 'kursus yang dipilih',

        // Pengaturan pengingat
        'settings.reminder_send_time' => 'jam pengiriman pengingat',
        'settings.reminder_inactive_days' => 'batas hari tidak aktif',
        'settings.reminder_frequency_days' => 'frekuensi pengingat (hari)',
    ],

];
