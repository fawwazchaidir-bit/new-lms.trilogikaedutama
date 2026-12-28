P = 'peserta/'
I = 'instruktur/'
A = 'admin/'
SA = 'superadmin/'

PESERTA = {
    'title': 'Panduan Peserta',
    'subtitle': 'Cara memilih dan membeli kelas, belajar sampai selesai, dan mendapatkan sertifikat di LMS Trilogika Edutama.',
    'c1': '#7f1d1d', 'c2': '#0f172a',
    'sections': [
        {'title': 'Mengenal LMS Trilogika', 'lead': 'LMS Trilogika adalah tempat belajar e-learning mandiri Trilogika Edutama. Anda belajar lewat video, bacaan, PDF, kuis, dan tugas kapan saja, dari laptop maupun HP.', 'blocks': [
            ('p', 'Alamat LMS: <b>lms.trilogikaedutama.id</b>. Cukup buka lewat browser (Chrome, Safari, Edge, atau Firefox); tidak perlu memasang aplikasi.'),
            ('table', ['Langkah besar', 'Yang Anda lakukan', 'Bab'], [
                ['1. Pilih kelas', 'Lihat katalog, buka halaman program, tonton video pratinjau', '2'],
                ['2. Beli kelas', 'Isi data peserta, bayar lewat QRIS, Virtual Account, e-wallet, atau kartu', '3'],
                ['3. Belajar', 'Kerjakan Pre-Test, ikuti materi berurutan, kerjakan kuis dan tugas', '6'],
                ['4. Lulus', 'Kerjakan Post-Test, capai nilai akhir minimal 60, unduh sertifikat', '7'],
            ]),
            ('note', 'Kelas e-learning di LMS adalah <b>belajar mandiri tanpa sesi live</b>. Program Sertifikasi BNSP adalah program terpisah di website utama trilogikaedutama.id.'),
        ]},
        {'title': 'Memilih Kelas', 'lead': 'Semua kelas yang dibuka untuk umum ada di menu <b>Courses</b> (Katalog Kelas).', 'blocks': [
            ('steps', ['Buka <b>lms.trilogikaedutama.id/courses</b> atau klik <b>Courses</b> di menu atas.', 'Cari dengan kotak <b>Cari course...</b> atau saring lewat <b>Semua Kategori</b>, lalu klik <b>Filter</b>.', 'Klik <b>Lihat Detail</b> pada kelas yang diminati.']),
            ('img', P + '01-katalog.jpg', 'Katalog kelas: kartu berisi kategori, judul, ringkasan, dan harga.'),
            ('p', 'Halaman program menjelaskan isi kelas: video perkenalan, harga, apa yang dipelajari, untuk siapa kelas ini, fasilitator, dan pertanyaan umum.'),
            ('img', P + '02-program.jpg', 'Halaman program. Klik video untuk menonton perkenalan kelas. Kartu kanan berisi harga dan tombol Beli Kelas Sekarang.'),
            ('img', P + '03-silabus.jpg', 'Bagian Silabus Kelas: daftar modul dan pelajaran. Pelajaran berlabel "Pratinjau" bisa dibuka gratis setelah Anda login.'),
            ('tip', 'Ingin melatih satu tim kantor? Klik <b>Untuk tim perusahaan?</b> di halaman program, isi form <b>Minta penawaran in-house</b>, dan tim kami akan menghubungi Anda.'),
        ]},
        {'title': 'Membeli Kelas dan Membayar', 'lead': 'Anda <b>tidak perlu mendaftar akun dulu</b>. Akun dibuat otomatis dari data yang Anda isi saat checkout.', 'blocks': [
            ('h3', ''),
            ('steps', [
                'Di halaman program, klik <b>Beli Kelas Sekarang</b>.',
                'Isi <b>Data peserta</b>: <b>Nama lengkap untuk sertifikat</b> (dicetak persis di sertifikat), <b>Email</b>, dan <b>No. WhatsApp</b>.',
                'Bila dibayar kantor, buka <b>Dibayar oleh perusahaan / butuh invoice resmi?</b> lalu isi nama perusahaan, NPWP, alamat, dan email penagihan.',
                'Centang pernyataan <b>"Saya paham ini e-learning mandiri tanpa sesi live…"</b>, lalu klik <b>Lanjut ke Pembayaran</b>.',
            ]),
            ('img', P + '06-checkout-data.jpg', 'Langkah 1 dari 3: Data diri. Ringkasan pesanan tampil di kanan.'),
            ('steps', [
                'Di halaman <b>Pembayaran</b>, masukkan kode promo bila punya, lalu klik <b>Pakai</b>.',
                'Klik <b>Bayar Rp…</b>. Jendela Midtrans terbuka; pilih QRIS, Virtual Account, e-wallet, atau kartu.',
                'Selesaikan pembayaran sebelum <b>Sisa waktu</b> habis. Nomor transaksi (contoh: TRX-20261228-…) simpan untuk keperluan bantuan.',
            ]),
            ('img', P + '07-pembayaran.jpg', 'Langkah 2 dari 3: Pembayaran. Tampil nomor transaksi, sisa waktu, kolom kode promo, dan tombol Bayar.'),
            ('p', 'Bila memilih <b>Virtual Account</b>, halaman <b>Selesaikan pembayaran Anda</b> menampilkan nomor VA (ada tombol <b>Salin</b>), jumlah yang harus dibayar tepat, batas waktu, dan cara bayar per bank. Setelah transfer, klik <b>Saya Sudah Bayar — Cek Status</b>.'),
            ('img', P + '08-berhasil.jpg', 'Langkah 3 dari 3: Pembayaran berhasil. Klik Mulai Belajar. Bukti pembayaran PDF bisa diunduh di sini.'),
            ('list', [
                'Setelah lunas, Anda <b>otomatis terdaftar</b> di kelas dan menerima email bukti pembayaran.',
                'Pembeli baru menerima email untuk <b>membuat kata sandi</b>. Tidak menerima? Klik <b>Kirim ulang</b> di halaman berhasil.',
                'LMS menerbitkan <b>bukti pembayaran</b>, bukan invoice. Untuk invoice resmi atau faktur pajak, klik <b>Hubungi admin</b>.',
            ]),
            ('warn', 'Bila muncul pesan <b>"Pembayaran Anda sedang ditinjau… jangan membayar ulang"</b>, tunggu konfirmasi tim kami. Jangan membayar dua kali.'),
        ]},
        {'title': 'Daftar Akun dan Masuk', 'lead': 'Anda juga bisa membuat akun lebih dulu sebelum membeli.', 'blocks': [
            ('img2', [(P + '04-daftar.jpg', 'Daftar: isi Nama Lengkap, Email, Password, Konfirmasi Password, lalu klik Daftar.'), (P + '05-masuk.jpg', 'Masuk: isi Email dan Password, lalu klik Masuk.')]),
            ('list', [
                '<b>Lupa kata sandi?</b> Klik <b>Lupa Password?</b>, isi email, klik <b>Kirim Tautan Atur Ulang Kata Sandi</b>, lalu ikuti tautan di email.',
                '<b>Email sudah terdaftar saat checkout?</b> Klik <b>Kirim link masuk ke email</b>, buka email, lalu klik <b>Ya, masuk sekarang</b>.',
                'Pesan <b>"Akun Anda dinonaktifkan"</b> berarti akun dikunci admin. Hubungi admin untuk mengaktifkannya kembali.',
            ]),
        ]},
        {'title': 'Dashboard Peserta', 'lead': 'Setelah masuk, Anda tiba di <b>Dashboard</b>: ringkasan seluruh kelas dan progres belajar Anda.', 'blocks': [
            ('img', P + '09-dashboard.jpg', 'Dashboard: kartu statistik (Program aktif, Program selesai, Jam belajar, Progres rata-rata), daftar Program aktif, dan Langkah berikutnya.'),
            ('table', ['Bagian', 'Fungsinya'], [
                ['Program aktif', 'Tiap kelas: persentase progres, "x/y materi selesai", masa akses, status Post-Test dan kesiapan sertifikat. Klik <b>Lanjutkan belajar</b>.'],
                ['Langkah berikutnya', 'Kelas yang disarankan untuk dilanjutkan. Klik <b>Buka kelas prioritas</b>.'],
                ['Program selesai dan sertifikat', 'Kelas yang sudah lulus. Klik <b>Lihat sertifikat</b>.'],
                ['Perpanjang akses', 'Muncul 30 hari sebelum masa akses berakhir atau sesudahnya.'],
            ]),
            ('img2', [(P + '10-dashboard-hp.jpg', 'Dashboard di HP. Menu dibuka lewat ikon tiga garis.'), (P + '22-notifikasi.jpg', 'Ikon lonceng: notifikasi pembayaran, tugas dinilai, dan pengingat.')]),
        ]},
        {'title': 'Belajar di Kelas', 'lead': 'Klik <b>Lanjutkan belajar</b> untuk masuk ke ruang kelas. Daftar materi ada di kiri, isi materi di kanan.', 'blocks': [
            ('img', P + '11-kelas-video.jpg', 'Ruang kelas: progres "x of y lessons completed", daftar modul dan pelajaran, lalu pemutar video.'),
            ('h3', ''),
            ('p', '<b>1. Kerjakan Pre-Test lebih dulu.</b> Pre-Test mengukur pemahaman awal, hanya 1 kali percobaan, dan <b>tidak memengaruhi nilai akhir</b>. Materi baru terbuka setelah Pre-Test selesai.'),
            ('img2', [(P + '13-pretest.jpg', 'Layar Siap Mengerjakan Pre-Test. Klik Mulai Pre-Test.'), (P + '13b-terkunci.jpg', 'Bila Pre-Test belum dikerjakan, muncul pesan "Selesaikan Pre-Test terlebih dahulu".')]),
            ('p', '<b>2. Ikuti materi berurutan.</b> Materi berikutnya terbuka setelah materi sebelumnya selesai.'),
            ('table', ['Jenis materi', 'Cara menyelesaikan'], [
                ['Video', 'Tonton sampai selesai. Tombol <b>Watch to Complete</b> berubah menjadi <b>Completed</b>.'],
                ['Bacaan (Text/Article)', 'Baca, lalu klik <b>Mark Complete</b>.'],
                ['Dokumen PDF', 'Baca di penampil PDF (Previous/Next, Zoom, Layar penuh), lalu klik <b>Mark Complete</b>.'],
                ['Kuis', 'Klik <b>Mulai Quiz</b>, jawab, klik <b>Submit Quiz</b>. Nilai minimum biasanya 70%.'],
                ['Tugas', 'Unduh soal, kerjakan, unggah jawaban, klik <b>Kirim Tugas</b>.'],
            ]),
            ('img', P + '12-kelas-bacaan.jpg', 'Materi bacaan. Gunakan Previous Lesson dan Next Lesson untuk berpindah materi.'),
            ('img2', [(P + '14-kuis.jpg', 'Layar awal kuis: jumlah soal, batas waktu, dan aturan mengulang.'), (P + '15a-kuis-soal.jpg', 'Saat mengerjakan: sisa waktu tampil di kanan atas.')]),
            ('p', 'Hasil kuis: <b>"Selamat! Anda Lulus!"</b> atau <b>"Belum Lulus"</b>. Bila boleh mengulang, klik <b>Coba Lagi</b>; klik <b>Review Jawaban</b> untuk melihat pembahasan.'),
            ('img', P + '16-tugas.jpg', 'Halaman tugas setelah dinilai: status Sudah Dinilai, nilai, dan Feedback Instruktur.'),
            ('list', [
                'Berkas tugas: PDF, Word, Excel, ZIP, RAR, JPG, atau PNG, <b>maksimal 10 MB</b>. Tambahkan catatan di <b>Catatan Tambahan (Opsional)</b>.',
                'Status <b>Menunggu Penilaian</b> berarti instruktur belum menilai. Ingin memperbaiki? Buka <b>Unggah Ulang / Perbarui Jawaban Tugas?</b>.',
                'Kelas yang punya <b>Tugas Akhir</b> menampilkan batas waktu dan status: Menunggu Penilaian, Sudah Dinilai, Perlu Revisi (klik <b>Upload Revisi Sekarang</b>), atau Terlambat.',
            ]),
            ('p', '<b>3. Kerjakan Post-Test.</b> Post-Test terbuka setelah semua materi selesai. Soal diambil acak dari bank soal tiap percobaan. Di kelas e-learning mandiri Anda boleh mengulang, dan <b>nilai terbaik yang dipakai</b>.'),
            ('img', P + '17-posttest.jpg', 'Layar Siap Mengerjakan Post-Test: jumlah soal, nilai minimum kelulusan, dan durasi.'),
            ('p', 'Hasil Post-Test menampilkan <b>Hasil per Unit Kompetensi</b> dan <b>Perbandingan Hasil Belajar</b> (Pre-Test vs Post-Test).'),
            ('img', P + '10b-kelas-hp.jpg', 'Belajar di HP: daftar materi dibuka lewat tombol Materi di kanan atas.'),
        ]},
        {'title': 'Nilai dan Sertifikat', 'lead': 'Sertifikat terbit otomatis setelah semua materi selesai dan nilai akhir mencapai <b>minimal 60</b>.', 'blocks': [
            ('p', '<b>Rumus nilai akhir:</b> (rata-rata Kuis × bobot Kuis) + (Post-Test terbaik × bobot Post-Test). Bobot bawaan 30% kuis dan 70% Post-Test; admin bisa mengubahnya per kelas.'),
            ('table', ['Nilai akhir', 'Predikat'], [['85–100', 'Very Good'], ['70–84', 'Good'], ['60–69', 'Sufficient'], ['Di bawah 60', 'Belum memenuhi (belum dapat sertifikat)']]),
            ('steps', ['Di ruang kelas, cek kotak <b>Syarat Kelulusan</b> di sidebar.', 'Bila semua terpenuhi, klik <b>Selesai & Dapatkan Sertifikat</b>.', 'Di halaman <b>Selamat!</b>, klik <b>Lihat Sertifikat</b> atau <b>Unduh Sertifikat (PDF)</b>.']),
            ('img', P + '18-sertifikat.jpg', 'Halaman Selamat: nomor sertifikat, nilai akhir, predikat, dan syarat kelulusan yang terpenuhi.'),
            ('p', 'Belum cukup? Halaman <b>Sedikit lagi!</b> menunjukkan <b>Bagian yang perlu diulang</b>. Bila tersedia, Anda juga mendapat <b>Kode potongan alumni</b> untuk program Sertifikasi BNSP; sebutkan kode ini ke admin saat mendaftar.'),
            ('img', P + '19-verifikasi.jpg', 'Verifikasi sertifikat di lms.trilogikaedutama.id/certificate/validate. Nama pemegang disamarkan untuk menjaga privasi.'),
            ('tip', 'Sertifikat memuat kode QR. Perusahaan atau pihak lain dapat memeriksa keasliannya lewat halaman Verifikasi Sertifikat tanpa login.'),
        ]},
        {'title': 'Profil dan Keamanan Akun', 'lead': 'Buka menu <b>Settings</b> (Pengaturan Profil) untuk memperbarui data diri.', 'blocks': [
            ('img', P + '20-profil.jpg', 'Pengaturan profil: Informasi Profil, Alamat, Pekerjaan, dan Ubah Password.'),
            ('table', ['Bagian', 'Isi', 'Tombol'], [
                ['Informasi Profil', 'Nama Lengkap, Email, No. Telepon, Tanggal Lahir, Jenis Kelamin, Bio', 'Simpan Perubahan'],
                ['Alamat', 'Alamat Lengkap, Kota, Provinsi, Kode Pos', 'Simpan Alamat'],
                ['Pekerjaan', 'Pekerjaan, Perusahaan', 'Simpan Pekerjaan'],
                ['Ubah Password', 'Password Lama, Password Baru, Konfirmasi Password', 'Ubah Password'],
            ]),
            ('note', 'Akun tidak dapat dihapus sendiri dari halaman profil. Bila perlu, hubungi admin lewat Pusat Bantuan.'),
            ('warn', 'Jangan bagikan kata sandi. Tim Trilogika tidak pernah meminta kata sandi Anda lewat WhatsApp atau email.'),
        ]},
        {'title': 'Bantuan dan Masalah Umum', 'lead': 'Pusat Bantuan ada di menu <b>Help</b> atau lms.trilogikaedutama.id/help-center.', 'blocks': [
            ('img', P + '21-bantuan.jpg', 'Pusat Bantuan: cari dengan kata kunci atau pilih kategori.'),
            ('table', ['Masalah', 'Solusi'], [
                ['Sudah bayar, kelas belum muncul', 'Tunggu 1–5 menit lalu muat ulang Dashboard. Masih belum muncul? Kirim nomor transaksi ke admin.'],
                ['Waktu pembayaran habis', 'Buka lagi halaman kelas dan klik Beli Kelas Sekarang untuk membuat transaksi baru.'],
                ['Materi terkunci', 'Selesaikan Pre-Test dan materi sebelumnya lebih dulu.'],
                ['Video tidak tampil "Completed"', 'Tonton sampai akhir tanpa melompat, lalu muat ulang halaman.'],
                ['Post-Test belum bisa dibuka', 'Pastikan semua materi berstatus selesai (centang hijau).'],
                ['Masa akses berakhir', 'Klik Perpanjang Akses di Dashboard atau halaman program.'],
                ['Butuh invoice resmi', 'Klik Hubungi admin di halaman pembayaran berhasil.'],
            ]),
        ]},
    ],
}

INSTRUKTUR = {
    'title': 'Panduan Instruktur',
    'subtitle': 'Cara mengelola isi kelas yang Anda ampu, menilai tugas peserta, dan memperbarui profil fasilitator.',
    'c1': '#1e3a8a', 'c2': '#0f172a',
    'sections': [
        {'title': 'Peran Instruktur', 'lead': 'Instruktur mengelola <b>isi pembelajaran</b> kelas yang ditugaskan kepadanya. Pengaturan bisnis (harga final, terbit, masa akses) tetap di tangan admin.', 'blocks': [
            ('table', ['Boleh dilakukan', 'Tidak bisa dilakukan'], [
                ['Mengubah judul, deskripsi, thumbnail, key takeaways, tugas akhir', 'Membuat kursus baru atau menghapus kursus'],
                ['Mengusulkan harga selama kursus masih Draf', 'Menetapkan harga final, masa akses, status terbit'],
                ['Mengelola kurikulum: modul, pelajaran, kuis, Pre-Test, Post-Test', 'Mengubah batas percobaan Post-Test (kebijakan ujian BNSP)'],
                ['Menilai Tugas Akhir dan Tugas Harian', 'Mengubah isi halaman program: FAQ, testimoni, flyer, video perkenalan'],
                ['Melihat Nilai Peserta dan daftar peserta', 'Mengubah gelar dan bio fasilitator'],
                ['Mengunggah <b>foto profil fasilitator</b> sendiri', 'Membuka menu admin lain (pembayaran, pengguna, promo)'],
            ]),
            ('note', 'Anda hanya melihat kursus yang <b>ditugaskan kepada Anda</b>. Bila daftar kosong, muncul pesan "Belum ada kursus yang ditugaskan kepada Anda. Hubungi admin."'),
        ]},
        {'title': 'Masuk dan Dashboard', 'lead': 'Masuk di lms.trilogikaedutama.id/login dengan email dan kata sandi dari admin. Menu instruktur: <b>Dashboard</b>, <b>Kursus Saya</b>, dan <b>Pengaturan Profil</b>.', 'blocks': [
            ('img', I + '01-dashboard.jpg', 'Dashboard instruktur: jumlah kursus, peserta, dan pendaftaran di kursus Anda, plus Kursus Terbaru dan Status Kursus.'),
        ]},
        {'title': 'Kursus Saya', 'lead': 'Menu <b>Kursus Saya</b> berisi kursus yang Anda ampu, lengkap dengan jumlah peserta, harga, dan status.', 'blocks': [
            ('img', I + '02-kursus-saya.jpg', 'Daftar Kursus Saya. Ikon di ujung baris membuka daftar peserta, kurikulum, dan pengaturan kursus.'),
            ('steps', ['Klik ikon pengaturan pada kursus untuk membuka halaman detail.', 'Tab <b>Course Info</b>: ubah judul, kategori, deskripsi, thumbnail (rasio 1:1), dan key takeaways.', 'Selama kursus berstatus <b>Draf (Menunggu Persetujuan Admin)</b>, isi <b>Usulan Harga (Rp)</b>. Harga final ditentukan admin.', 'Klik simpan di bagian bawah formulir.']),
            ('img', I + '03-ubah-info.jpg', 'Tab Course Info. Tab lain: Curriculum, Tugas Akhir, dan Tugas Harian.'),
        ]},
        {'title': 'Mengelola Kurikulum', 'lead': 'Kurikulum tersusun dari <b>modul</b>, dan tiap modul berisi <b>pelajaran</b>.', 'blocks': [
            ('img', I + '04-kurikulum.jpg', 'Halaman Kurikulum Kursus. Tombol atas: Pre-Test, Post-Test, Nilai, Tugas Harian, Tugas Akhir, Tambah Modul.'),
            ('steps', ['Klik <b>Tambah Modul</b>, isi judul modul, lalu simpan.', 'Di dalam modul, tambahkan pelajaran dan pilih jenisnya: <b>Video</b>, <b>Document</b> (PDF maks. 10 MB), <b>Tugas</b>, <b>Text/Article</b>, atau <b>Quiz</b>.', 'Isi detail sesuai jenis (tautan YouTube atau unggah video, berkas PDF, isi bacaan, atau soal kuis), lalu klik <b>Simpan Lesson</b>.', 'Atur urutan dengan menyeret ikon titik-titik atau tombol naik/turun.']),
            ('img', I + '05-ubah-pelajaran.jpg', 'Form Edit Lesson: pilih jenis konten, isi judul dan isi pelajaran.'),
            ('img', A + '09b-tambah-pelajaran-2.jpg', 'Bagian bawah form pelajaran: sumber video, durasi, Izinkan Pratinjau Gratis, dan Pelajaran Bonus.'),
            ('list', [
                '<b>Izinkan Pratinjau Gratis</b>: pelajaran bisa dibuka calon peserta yang belum membeli (setelah login). Pakai 1–2 pelajaran pembuka yang paling menarik.',
                'Video YouTube sebaiknya berstatus <b>Tidak publik (Unlisted)</b> dengan penyematan diizinkan. Video <b>Pribadi (Private)</b> tidak bisa diputar.',
                'Pengaturan kuis: Nilai Minimum, Jumlah soal yang tampil per percobaan, Batas Waktu, Kebijakan Pengulangan, Tampilkan Jawaban Benar, dan Acak.',
            ]),
            ('warn', 'Modul yang soalnya masih dipakai Post-Test tidak bisa dihapus. Pindahkan atau arsipkan soalnya dulu.'),
        ]},
        {'title': 'Pre-Test dan Post-Test', 'lead': 'Pre-Test mengukur kemampuan awal (tidak dinilai). Post-Test menentukan kelulusan dan memakai <b>bank soal</b>.', 'blocks': [
            ('img', A + '10-pretest.jpg', 'Pengaturan Pre-Test: judul, durasi, passing score (hanya referensi), dan Jumlah soal per peserta.'),
            ('list', [
                'Isi bank soal per modul (Unit Kompetensi). Gunakan <b>+ Tambah Soal</b> atau <b>Import Massal</b> (tandai jawaban benar dengan <code>*</code> atau <code>[benar]</code>).',
                'Post-Test: isi <b>Bank Soal — Jumlah soal per percobaan (total)</b>. Sistem membagi rata per Unit Kompetensi atau memakai kuota per UK.',
                'Soal yang sudah tidak dipakai bisa <b>diarsipkan</b>, bukan dihapus, sehingga riwayat nilai peserta tetap utuh.',
            ]),
            ('note', 'Batas percobaan Post-Test ditetapkan kebijakan ujian dan hanya dapat diubah admin.'),
        ]},
        {'title': 'Menilai Tugas Peserta', 'lead': 'Ada dua jenis tugas: <b>Tugas Akhir</b> (satu per kursus) dan <b>Tugas Harian</b> (pelajaran berjenis Tugas).', 'blocks': [
            ('h3', ''),
            ('p', '<b>Tugas Akhir</b>'),
            ('img', I + '06-tugas-akhir.jpg', 'Daftar Tugas Akhir: ringkasan Total, Pending, Sudah Dinilai, Perlu Revisi, dan tombol Beri Nilai.'),
            ('steps', ['Buka kurikulum, klik <b>Tugas Akhir</b>.', 'Klik <b>Beri Nilai</b> pada peserta. Unduh berkasnya lewat <b>Download File</b>.', 'Isi <b>Nilai (0–100)</b>, pilih <b>Status</b>, dan tulis <b>Feedback untuk Siswa</b>.', 'Klik <b>Simpan Nilai</b>. Peserta menerima notifikasi.']),
            ('img', I + '07-beri-nilai.jpg', 'Form Beri Nilai Submission.'),
            ('p', '<b>Tugas Harian</b>'),
            ('img', I + '08-tugas-harian.jpg', 'Tab Tugas Harian: saring per materi tugas, status penilaian, atau nama peserta.'),
            ('img', I + '08b-nilai-tugas-harian.jpg', 'Form Beri Nilai Tugas Harian: catatan peserta, Nilai Tugas (0–100), dan Feedback.'),
            ('tip', 'Tulis feedback yang spesifik dan bisa langsung dipraktikkan, misalnya "Tambahkan alokasi waktu per kegiatan". Feedback seperti ini meningkatkan penyelesaian kelas.'),
        ]},
        {'title': 'Nilai Peserta', 'lead': 'Halaman <b>Nilai Peserta</b> merangkum Pre-Test, rata-rata kuis, Post-Test, gain, nilai akhir, dan status lulus.', 'blocks': [
            ('img', I + '09-nilai-peserta.jpg', 'Nilai Peserta. Klik Hitung Ulang Semua setelah bobot nilai atau soal diubah.'),
        ]},
        {'title': 'Foto Profil Fasilitator', 'lead': 'Foto Anda tampil di bagian <b>Fasilitator</b> pada halaman program semua kursus yang Anda ampu.', 'blocks': [
            ('steps', ['Buka <b>Pengaturan Profil</b>.', 'Di kotak <b>Foto profil fasilitator</b>, klik <b>Pilih foto</b> atau <b>Ganti foto</b>.', 'Pilih foto wajah yang jelas, rasio persegi, minimal 400×400 px, format JPG, PNG, atau WebP, <b>maksimal 1 MB</b>.', 'Klik <b>Simpan foto</b>. Muncul pesan "Foto fasilitator disimpan dan sudah tampil di halaman program Anda."']),
            ('img', I + '10-foto-fasilitator.jpg', 'Kotak Foto profil fasilitator di halaman Pengaturan Profil.'),
            ('p', 'Untuk menghapus, klik <b>Hapus foto</b>. Gelar/jabatan dan ringkasan pengalaman diatur admin; kirim perubahan yang Anda inginkan ke admin.'),
            ('note', 'Foto langsung tayang tanpa persetujuan admin. Admin tetap bisa mengganti atau menghapusnya bila perlu.'),
        ]},
    ],
}

ADMIN = {
    'title': 'Panduan Admin',
    'subtitle': 'Mengelola kursus, pembayaran, peserta, promo, dan akun pengguna di panel admin LMS Trilogika Edutama.',
    'c1': '#9b1c1c', 'c2': '#1e293b',
    'sections': [
        {'title': 'Peran Admin dan Menu Panel', 'lead': 'Admin mengelola operasional LMS sehari-hari. Akun admin dibuat oleh superadmin.', 'blocks': [
            ('table', ['Menu', 'Untuk apa'], [
                ['Dashboard', 'Ringkasan kursus, peserta, pendaftaran, dan pemasukan'],
                ['Courses', 'Membuat dan mengatur kursus, kurikulum, Pre/Post-Test, halaman program'],
                ['Categories', 'Kategori kursus di katalog'],
                ['Promo Codes', 'Kode diskon'],
                ['Pembayaran', 'Memantau transaksi Midtrans, sinkron status, ekspor CSV'],
                ['Permintaan In-House', 'Prospek pelatihan in-house dari halaman program'],
                ['Outbox FMS', 'Antrean penjualan ke sistem keuangan (hanya baca)'],
                ['Enrollment', 'Mendaftarkan peserta secara manual'],
                ['Kode Alumni', 'Memeriksa kode potongan alumni untuk program BNSP'],
                ['Users', 'Mengelola akun peserta dan instruktur'],
                ['Settings → Help Center', 'Kategori dan artikel Pusat Bantuan'],
            ]),
            ('note', 'Admin hanya bisa mengelola akun <b>peserta</b> dan <b>instruktur</b>. Akun admin dan superadmin dikelola superadmin.'),
        ]},
        {'title': 'Dashboard', 'lead': 'Dashboard menampilkan Total Kursus, Total Peserta, Total Pendaftaran, Total Pemasukan, Kursus Terbaru, dan Aksi Cepat.', 'blocks': [
            ('img', A + '01-dashboard.jpg', 'Dashboard admin.'),
            ('warn', 'Bila muncul banner merah <b>"Konfigurasi pembayaran Midtrans bermasalah"</b> atau <b>"Antrean email macet"</b>, segera teruskan ke tim teknis. Selama banner Midtrans aktif, peserta tidak bisa membuat transaksi baru.'),
        ]},
        {'title': 'Mengelola Kursus', 'lead': 'Menu <b>Courses</b> berisi semua kursus dengan saringan Semua Status, Dipublikasikan, Draf, dan Instruktur nonaktif.', 'blocks': [
            ('img', A + '02-kursus.jpg', 'Manajemen Kursus. Ikon per baris: peserta, kurikulum, pengaturan lengkap, edit, hapus.'),
            ('steps', ['Klik <b>Tambah Kursus</b>.', 'Isi Judul, Kategori, Harga Final, Instruktur, Status (Terbit/Draf), Thumbnail rasio 1:1, Deskripsi, dan Key Takeaways.', 'Simpan. Lanjutkan ke pengaturan lengkap dan kurikulum.']),
            ('img', A + '03-tambah-kursus.jpg', 'Form Buat Kursus Baru.'),
            ('h3', ''),
            ('p', '<b>Pengaturan lengkap (tab Course Info)</b> memuat masa akses, kode produk FMS, e-learning mandiri, program BNSP terkait, dan isi halaman program.'),
            ('img', A + '05-masa-akses.jpg', 'Masa Akses: isi Lama akses (hari), misalnya 365 untuk 12 bulan. Kosong berarti tanpa batas.'),
            ('img', A + '06-isi-halaman.jpg', 'Isi halaman program: judul dan subjudul, kartu materi, flyer, harga coret, dan video perkenalan (tautan YouTube).'),
            ('img', A + '07-fasilitator.jpg', 'Fasilitator di halaman program: Gelar/jabatan, Ringkasan pengalaman, dan foto. Profil berlaku di semua kursus instruktur tersebut.'),
            ('list', [
                'Flyer program: WebP/JPG, disarankan ≤ 300 KB. Klik <b>Simpan isi halaman</b> setelah mengubah.',
                'Kode Produk FMS (format <code>EL-…</code>) wajib benar agar penjualan tercatat di sistem keuangan.',
                'Kursus hanya bisa <b>dihapus</b> bila belum punya peserta dan transaksi. Kursus yang sudah terjual cukup diubah ke Draf.',
            ]),
        ]},
        {'title': 'Kurikulum, Pre-Test, dan Post-Test', 'lead': 'Buka ikon kurikulum pada kursus untuk mengatur modul dan pelajaran.', 'blocks': [
            ('img', A + '08-kurikulum.jpg', 'Kurikulum Kursus. Kotak hijau di atas menunjukkan sumber video pratinjau di halaman program.'),
            ('img2', [(A + '09-tambah-pelajaran.jpg', 'Tambah pelajaran: pilih Video, Document, Tugas, Text/Article, atau Quiz.'), (A + '09b-tambah-pelajaran-2.jpg', 'Izinkan Pratinjau Gratis dan Pelajaran Bonus.')]),
            ('img', A + '11-posttest.jpg', 'Pengaturan Post-Test: passing score, boleh mengulang dan batas percobaan, acak soal, jumlah soal per percobaan, kuota per Unit Kompetensi, dan bobot nilai.'),
            ('list', [
                '<b>Pengaturan Bobot Nilai</b>: Bobot Quiz %, Bobot Post-Test %, dan Nilai Minimum Lulus. Setelah mengubah, minta instruktur atau buka Nilai Peserta lalu klik <b>Hitung Ulang Semua</b>.',
                'Kelas e-learning mandiri: Post-Test boleh diulang tanpa batas dan nilai terbaik dipakai.',
                'Jumlah soal per percobaan harus ≤ jumlah soal di bank soal.',
            ]),
        ]},
        {'title': 'Kategori dan Kode Promo', 'lead': 'Kategori mengelompokkan kursus di katalog. Kode promo memberi potongan saat pembayaran.', 'blocks': [
            ('img', A + '12-kategori.jpg', 'Categories: tambah, ubah, atau hapus kategori.'),
            ('img', A + '14-buat-promo.jpg', 'Buat Kode Promo Baru: Kode (bisa dibuat otomatis), Nama, Nilai Diskon, Tipe (Persentase/Nominal), tanggal berlaku, Maks. Pemakaian, Min. Pembelian, dan kursus yang berlaku.'),
            ('tip', 'Pakai kode yang mudah diingat dan punya tanggal berakhir, misalnya AKHIRTAHUN25 selama 2 minggu. Batasi Maks. Pemakaian untuk menciptakan urgensi.'),
        ]},
        {'title': 'Pembayaran', 'lead': 'Menu <b>Pembayaran</b> memantau semua transaksi Midtrans.', 'blocks': [
            ('img', A + '15-pembayaran.jpg', 'Manajemen Pembayaran: kartu ringkasan per status, saringan, Ekspor CSV, dan aksi per transaksi.'),
            ('table', ['Status', 'Arti', 'Tindakan admin'], [
                ['Pending', 'Peserta belum menyelesaikan pembayaran', 'Tunggu; klik <b>Sync Midtrans</b> bila peserta mengaku sudah bayar'],
                ['Paid', 'Lunas, peserta otomatis terdaftar', 'Tidak perlu tindakan'],
                ['Expired', 'Batas waktu habis', 'Peserta membuat transaksi baru'],
                ['Gagal / Dibatalkan', 'Pembayaran ditolak atau dibatalkan', 'Bantu peserta mencoba metode lain'],
                ['Perlu tinjauan', 'Ada kejanggalan, misalnya pembayaran ganda', 'Buka Detail, periksa, lalu <b>Tandai selesai ditinjau</b>'],
            ]),
            ('img', A + '16-detail-transaksi.jpg', 'Detail Transaksi: pembeli, item, total, metode, dan riwayat kode (order_id Midtrans).'),
            ('warn', 'Ubah status manual ke <b>Lunas</b> hanya bila pembayaran sudah dipastikan di dashboard Midtrans. Status Lunas otomatis mendaftarkan peserta. Transaksi lunas tidak bisa dihapus.'),
        ]},
        {'title': 'Permintaan In-House dan Outbox FMS', 'lead': 'Dua menu ini menghubungkan LMS dengan tim sales dan tim keuangan.', 'blocks': [
            ('img', A + '17-inhouse.jpg', 'Permintaan In-House: kontak, instansi, jumlah peserta, program, dan status.'),
            ('steps', ['Hubungi calon klien secepatnya (target: kurang dari 24 jam).', 'Klik <b>Tandai sudah dihubungi</b>.', 'Gunakan <b>Ekspor CSV</b> untuk laporan sales mingguan.']),
            ('img', A + '18-outbox-fms.jpg', 'Outbox FMS: antrean penjualan yang dikirim ke sistem keuangan. Baris bermasalah ditindaklanjuti tim finance lewat halaman Rincian.'),
        ]},
        {'title': 'Enrollment Manual dan Kode Alumni', 'lead': 'Gunakan enrollment manual hanya untuk kasus khusus, misalnya klien in-house atau koreksi sistem.', 'blocks': [
            ('img', A + '19-enrollment.jpg', 'Manual Enrollment: cari user, cari kursus, isi alasan, dan atur masa akses bila perlu.'),
            ('steps', ['Ketik nama atau email di <b>Cari User</b> (minimal 2 karakter), lalu pilih.', 'Pilih kursus di <b>Cari Kursus</b>.', 'Isi <b>Alasan Enrollment</b>, misalnya "Klien in-house PT X, PO 123".', 'Isi <b>Akses berlaku sampai</b> bila perlu, lalu klik <b>Enroll Sekarang</b>.']),
            ('img', A + '20-kode-alumni.jpg', 'Cek Kode Alumni: status Berlaku, potongan, program asal, dan pemilik.'),
            ('p', 'Setelah kode dipakai di web utama, isi <b>Referensi pesanan web utama</b> lalu klik <b>Tandai dipakai</b>, agar kode tidak bisa dipakai dua kali.'),
        ]},
        {'title': 'Mengelola Pengguna', 'lead': 'Menu <b>Users</b> untuk menambah, mengubah, menonaktifkan, dan menghapus akun peserta serta instruktur.', 'blocks': [
            ('img', A + '21-users.jpg', 'Manajemen User: saringan peran dan status. Ikon aksi: Ubah (pensil), Nonaktifkan, dan Hapus.'),
            ('img', A + '22-tambah-user.jpg', 'Tambah User: Nama, Email, Peran (Peserta/Instruktur), dan Password.'),
            ('table', ['Aksi', 'Kapan dipakai', 'Akibat'], [
                ['Ubah', 'Memperbaiki nama, email, peran, atau kata sandi', 'Data akun diperbarui'],
                ['Nonaktifkan', 'Akun yang punya riwayat tapi tidak boleh masuk lagi', 'Akun tidak bisa login; data, transaksi, dan sertifikat tetap utuh'],
                ['Aktifkan kembali', 'Membuka lagi akun nonaktif', 'Akun bisa login lagi'],
                ['Hapus', 'Akun kosong (tanpa transaksi, kelas, nilai, atau sertifikat), misalnya akun salah daftar', 'Akun hilang permanen'],
            ]),
            ('img', A + '24-hapus-akun.jpg', 'Hapus akun permanen: ketik email akun target untuk melanjutkan, lalu klik Hapus permanen.'),
            ('p', 'Akun yang punya riwayat akan ditolak dengan pesan <b>"Akun ini punya riwayat (transaksi, kelas, nilai, atau sertifikat), sehingga tidak dapat dihapus. Gunakan Nonaktifkan."</b>'),
            ('warn', 'Saat mengubah akun orang lain, pastikan kolom <b>Email</b> berisi email akun tersebut dan kolom <b>Password</b> kosong (kecuali memang ingin mengganti). Bila browser mengisi otomatis dengan data Anda, hapus isiannya sebelum menekan Simpan.'),
        ]},
        {'title': 'Pusat Bantuan dan Rutinitas Admin', 'lead': 'Artikel di Pusat Bantuan mengurangi pertanyaan berulang dari peserta.', 'blocks': [
            ('img', A + '26-artikel-bantuan.jpg', 'Artikel Bantuan: judul, kategori, status Published/Draft, dan jumlah dilihat.'),
            ('table', ['Frekuensi', 'Cek rutin'], [
                ['Harian', 'Pembayaran Pending dan Perlu tinjauan; Permintaan In-House baru; banner peringatan di Dashboard'],
                ['Mingguan', 'Ekspor CSV pembayaran dan in-house; tugas yang belum dinilai instruktur; kode promo yang akan berakhir'],
                ['Bulanan', 'Kursus Draf yang menunggu persetujuan; akun instruktur nonaktif; artikel bantuan yang perlu diperbarui'],
            ]),
        ]},
    ],
}

SUPERADMIN = {
    'title': 'Panduan Superadmin',
    'subtitle': 'Kewenangan tambahan superadmin: mengelola akun admin, menetapkan superadmin, dan menjaga keamanan akses LMS.',
    'c1': '#312e81', 'c2': '#0f172a',
    'intro_box': '<div class="box tip"><b>Baca juga Panduan Admin.</b> Superadmin memiliki semua kewenangan admin. Buku ini hanya membahas kewenangan tambahan dan tanggung jawab keamanan.</div>',
    'sections': [
        {'title': 'Perbedaan Superadmin dan Admin', 'lead': 'Superadmin adalah pemegang kunci tertinggi LMS. Jumlahnya sebaiknya sedikit, misalnya pemilik dan satu orang kepercayaan.', 'blocks': [
            ('table', ['Kewenangan', 'Admin', 'Superadmin'], [
                ['Semua menu operasional (kursus, pembayaran, promo, enrollment)', 'Ya', 'Ya'],
                ['Mengelola akun peserta dan instruktur', 'Ya', 'Ya'],
                ['Membuat akun admin', 'Tidak', 'Ya'],
                ['Mengubah, menonaktifkan, mengaktifkan akun admin', 'Tidak', 'Ya'],
                ['Menghapus akun admin yang kosong', 'Tidak', 'Ya'],
                ['Menjadikan atau mencabut superadmin', 'Tidak', 'Ya'],
                ['Menghapus akun superadmin mana pun', 'Tidak', 'Tidak'],
            ]),
            ('img', SA + '00-dashboard.jpg', 'Panel superadmin sama dengan panel admin. Perbedaannya ada di menu Users.'),
        ]},
        {'title': 'Mengelola Akun Admin', 'lead': 'Semua pengelolaan akun admin ada di menu <b>Users</b>.', 'blocks': [
            ('img', SA + '01-daftar-admin.jpg', 'Saring peran Admin untuk melihat semua akun admin.'),
            ('h3', ''),
            ('p', '<b>Membuat akun admin baru</b>'),
            ('steps', ['Klik <b>Tambah User</b>.', 'Isi Nama dan Email kerja admin.', 'Pada <b>Peran</b>, pilih <b>Admin</b> (opsi ini hanya muncul untuk superadmin).', 'Buat kata sandi sementara yang kuat, lalu klik <b>Simpan Perubahan</b>.', 'Kirim kata sandi lewat jalur aman dan minta admin menggantinya di Pengaturan Profil.']),
            ('img', SA + '02-tambah-admin.jpg', 'Form Tambah User. Superadmin dapat memilih peran Admin.'),
            ('p', '<b>Mengubah peran</b>: klik ikon pensil (Ubah) pada akun, ubah <b>Peran</b>, lalu simpan. Menurunkan admin menjadi instruktur atau peserta langsung mencabut akses panel admin.'),
            ('img', SA + '03-ubah-admin.jpg', 'Ubah Akun admin: nama, email, peran, dan kata sandi.'),
        ]},
        {'title': 'Menjadikan dan Mencabut Superadmin', 'lead': 'Hak superadmin hanya bisa diberikan kepada <b>akun admin yang aktif</b>.', 'blocks': [
            ('steps', ['Di menu Users, saring peran <b>Admin</b>.', 'Pada akun yang dipilih, klik aksi <b>Jadikan superadmin</b>, lalu konfirmasi.', 'Untuk mencabut, klik aksi <b>Cabut superadmin</b> pada akun superadmin.']),
            ('table', ['Batasan', 'Pesan / perilaku'], [
                ['Superadmin terakhir tidak bisa dicabut', '"Superadmin terakhir tidak dapat dicabut…"'],
                ['Tidak bisa mengubah data atau peran akun sendiri', '"Ubah data akun Anda sendiri lewat halaman Profil."'],
                ['Tidak bisa menonaktifkan diri sendiri', 'Tombol tidak tersedia untuk akun sendiri'],
                ['Superadmin tidak pernah bisa dihapus', 'Tombol Hapus tidak tersedia untuk akun superadmin'],
            ]),
            ('warn', 'Jaga <b>minimal dua superadmin</b> agar LMS tetap bisa dikelola bila salah satu tidak bisa diakses. Bila semua superadmin terkunci, tim teknis dapat menjalankan perintah server <code>php artisan pengguna:jadikan-superadmin {email}</code>.'),
        ]},
        {'title': 'Menonaktifkan dan Menghapus Akun Admin', 'lead': 'Saat admin keluar dari tim, cabut aksesnya <b>di hari yang sama</b>.', 'blocks': [
            ('table', ['Situasi', 'Tindakan'], [
                ['Admin resign atau pindah tugas', '<b>Nonaktifkan</b>. Riwayat tindakannya tetap tercatat.'],
                ['Akun admin salah dibuat dan belum dipakai', '<b>Hapus</b> (hanya untuk akun kosong), ketik emailnya untuk konfirmasi.'],
                ['Admin kembali bertugas', '<b>Aktifkan kembali</b>.'],
            ]),
            ('img', A + '24-hapus-akun.jpg', 'Konfirmasi hapus permanen: ketik email akun target. Akun yang punya riwayat akan ditolak.'),
        ]},
        {'title': 'Keamanan dan Tugas Teknis', 'lead': 'Superadmin bertanggung jawab memastikan hanya orang yang tepat memegang akses admin.', 'blocks': [
            ('table', ['Frekuensi', 'Checklist keamanan'], [
                ['Saat ada perubahan tim', 'Nonaktifkan admin yang keluar; turunkan peran yang tidak lagi perlu'],
                ['Bulanan', 'Tinjau daftar Admin dan Superadmin; pastikan semua masih aktif bertugas'],
                ['Bulanan', 'Pastikan banner Midtrans dan antrean email di Dashboard bersih'],
                ['Tiap rilis aplikasi', 'Uji login, checkout sampai Midtrans, dan halaman Users'],
            ]),
            ('p', 'Perintah server berikut dijalankan tim teknis lewat Terminal cPanel, bukan lewat panel admin:'),
            ('table', ['Perintah', 'Fungsi'], [
                ['<code>php artisan pengguna:jadikan-superadmin {email}</code>', 'Memulihkan akses superadmin'],
                ['<code>php artisan transactions:reconcile</code>', 'Mencocokkan status transaksi dengan Midtrans (bawaan hanya laporan; <code>--execute --yes</code> untuk menerapkan)'],
                ['<code>php artisan midtrans:check</code>', 'Memeriksa konfigurasi Midtrans'],
                ['<code>php artisan certificates:reissue {kode}</code>', 'Menerbitkan ulang sertifikat'],
            ]),
            ('warn', 'Jangan pernah membagikan akun superadmin. Satu orang, satu akun, agar setiap tindakan bisa ditelusuri.'),
        ]},
    ],
}

BOOKS = {'1-panduan-peserta': PESERTA, '2-panduan-instruktur': INSTRUKTUR, '3-panduan-admin': ADMIN, '4-panduan-superadmin': SUPERADMIN}
