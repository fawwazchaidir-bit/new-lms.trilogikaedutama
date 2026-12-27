<?php
// Data uji L-16d (panel admin dan instruktur di HP). HANYA untuk database LOKAL uji: menolak jalan di luar APP_ENV=local
// dan tanpa SANDI_UJI. Prasyarat pada DB itu: migrate + db:seed + seed-l16.php (data uji L-16 bawaan harness).
//
// pakai (dari akar repo, DB uji lokal yang sudah migrate + db:seed + seed-l16.php):  SANDI_UJI=<acak> php docs/paket-e/harness-l16d/seed-l16d.php   -> cetak JSON ringkasan id/slug/akun
// Idempoten untuk akun/kursus/kode (firstOrCreate/updateOrCreate); baris turunan (transaksi, pengumpulan, nilai, dst.) dibuat sekali:
// bila kode transaksi uji sudah ada, bagian itu dilewati.
//
// PERAN (sesuai App\Support\Kewenangan; seluruhnya lewat App\Services\PengelolaAkun, penulis peran satu-satunya):
//   superadmin  superadmin@trilogika.id   peran admin + superadmin
//   admin       admin@trilogika.id        peran admin
//   instrA      instructor@trilogika.id   instruktur pemilik K1 (id 1) dan K3 (id 3)
//   instrB      sarah@trilogika.id        instruktur pemilik K2 (id 2) dan K4 (id 4)
//   student1    student1@trilogika.id     peserta (terdaftar di K1, K2, K3)
//   nonaktifS   nonaktif@trilogika.id     peserta nonaktif       nonaktifA  nonaktif-admin@trilogika.id  admin yang dinonaktifkan
// Data TIDAK BOLEH bocor antarperan: transaksi/pengguna/enrollment hanya admin; tugas, nilai, tes hanya admin atau instruktur PEMILIK kursusnya.
$app = getenv('D16_APP') ?: dirname(__DIR__, 3);   // akar repo (docs/paket-e/harness-l16d/ -> ../../..)
chdir($app);
require $app.'/vendor/autoload.php';
$a = require $app.'/bootstrap/app.php';
$a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! app()->environment('local') || ! getenv('SANDI_UJI')) { exit("Butuh APP_ENV=local dan SANDI_UJI.\n"); }

use App\Models\{User, Course, CourseModule, Lesson, Enrollment, LessonTaskSubmission, Submission, Transaction, PromoCode, Bundle, PostTest, CourseGrade, PostTestAttempt, Certificate, HelpArticle, HelpCategory, InhouseRequest, FmsOutbox, LessonProgress};
use App\Services\PengelolaAkun;
use Carbon\Carbon;
use Illuminate\Support\Facades\{DB, Hash, Schema, Storage};
use Illuminate\Support\Str;

mt_srand(1604);
$pw = getenv('SANDI_UJI');
$local = Storage::disk('local');
$pengelola = app(PengelolaAkun::class);
$T = Carbon::parse('2026-12-26 09:00:00', 'UTC');           // jangkar waktu tetap supaya tangkapan layar deterministik
$at = fn (int $days, int $h = 0, int $m = 0) => $T->copy()->subDays($days)->subHours($h)->subMinutes($m);
$out = ['accounts' => [], 'ids' => []];

// ---------------------------------------------------------------- 1. Akun staf dan peran
foreach (User::all() as $u) { $u->forceFill(['password' => Hash::make($pw), 'email_verified_at' => Carbon::parse('2026-12-01 08:00:00', 'UTC')])->saveQuietly(); }

$sa = User::where('email', 'superadmin@trilogika.id')->firstOrFail();
$pengelola->jadikanSuperadmin(null, $sa);                           // admin + superadmin (invarian N11)
$sa->refresh();

$mk = function (string $email, string $name, string $peran, array $extra = []) use ($pengelola, $sa, $pw) {
    $u = User::where('email', $email)->first();
    if (! $u) { $u = $pengelola->buat($sa, ['name' => $name, 'email' => $email, 'password' => $pw], $peran); }
    $u->forceFill(array_merge(['email_verified_at' => Carbon::parse('2026-12-01 08:00:00', 'UTC')], $extra))->saveQuietly();
    return $u->refresh();
};
$admin = $mk('admin@trilogika.id', 'Admin Operasional', 'admin', ['phone' => '081200000001']);
$instrA = User::where('email', 'instructor@trilogika.id')->firstOrFail();   // instruktur A
$instrB = User::where('email', 'sarah@trilogika.id')->firstOrFail();        // instruktur B
$instrA->forceFill(['phone' => '081311110001'])->saveQuietly();
$instrB->forceFill(['phone' => '081311110002'])->saveQuietly();

// ---------------------------------------------------------------- 2. Kursus: pemilik, K1/K2 lebih lengkap, satu kursus berjudul panjang
Course::whereIn('id', [1, 3])->update(['instructor_id' => $instrA->id]);
Course::whereIn('id', [2, 4])->update(['instructor_id' => $instrB->id]);
$k1 = Course::findOrFail(1); $k2 = Course::findOrFail(2);
$k1->forceFill(['submission_enabled' => 1, 'submission_instructions' => 'Unggah laporan akhir Anda dalam satu berkas (PDF atau ZIP).'])->save();
$k2->forceFill(['submission_enabled' => 1, 'submission_instructions' => 'Unggah notebook dan laporan analisis Anda dalam satu berkas ZIP.'])->save();
$kLong = Course::where('slug', 'pelatihan-penyusunan-program-pelatihan-berbasis-kompetensi')->first() ?? new Course();
$kLong->forceFill([
    'category_id' => 1, 'instructor_id' => 15, 'status' => 'published', 'price' => 1250000,
    'title' => 'Pelatihan dan Sertifikasi Penyusunan Program Pelatihan Berbasis Kompetensi Sesuai SKKNI untuk Fasilitator Lembaga Pelatihan Kerja',
    'slug' => 'pelatihan-penyusunan-program-pelatihan-berbasis-kompetensi',
    'description' => 'Kursus berjudul panjang untuk menguji pembungkusan baris di tabel dan kartu.',
])->save();

// modul K2: pastikan >= 3 modul (bawaan seeder sudah 3) dan tambah pelajaran tugas
$addTask = function (Course $c, int $moduleIdx, string $title, string $body) {
    $m = $c->modules()->orderBy('order')->get()[$moduleIdx] ?? $c->modules()->orderBy('order')->first();
    $n = (int) Lesson::where('module_id', $m->id)->max('order');
    return Lesson::firstOrCreate(['module_id' => $m->id, 'slug' => Str::slug($title)], ['title' => $title, 'type' => 'task', 'content' => $body, 'order' => $n + 1, 'duration' => 0]);
};
$taskK1a = Lesson::where('slug', 'tugas-praktik-uji')->firstOrFail();
$taskK1b = $addTask($k1, 1, 'Tugas Praktik 2: Studi Kasus Aplikasi Web', '<p>Unggah laporan studi kasus Anda.</p>');
$taskK2a = $addTask($k2, 0, 'Tugas Python: Analisis Dataset Penjualan', '<p>Unggah notebook analisis Anda.</p>');
$taskK2b = $addTask($k2, 2, 'Tugas Visualisasi Data', '<p>Unggah hasil visualisasi Anda.</p>');
$out['ids']['task_lessons'] = ['k1a' => $taskK1a->id, 'k1b' => $taskK1b->id, 'k2a' => $taskK2a->id, 'k2b' => $taskK2b->id];
$quizK1 = Lesson::whereHas('module', fn ($q) => $q->where('course_id', 1))->where('type', 'quiz')->orderBy('id')->first();
$out['ids']['quiz_lesson_k1'] = $quizK1?->id;

// ---------------------------------------------------------------- 3. Pre-Test dan Post-Test: K1 dan K2 masing-masing punya keduanya, 12 soal
$mkTest = function (int $courseId, string $type, string $title) {
    $p = PostTest::withoutGlobalScopes()->firstOrCreate(['course_id' => $courseId, 'type' => $type], ['title' => $title, 'duration_minutes' => 30, 'is_active' => 1, 'passing_score' => 60]);
    if (DB::table('post_test_questions')->where('post_test_id', $p->id)->count() === 0) {
        $mods = DB::table('course_modules')->where('course_id', $courseId)->orderBy('order')->pluck('id')->all();
        for ($i = 1; $i <= 12; $i++) {
            $q = DB::table('post_test_questions')->insertGetId(array_intersect_key([
                'post_test_id' => $p->id, 'course_module_id' => $mods[($i - 1) % max(count($mods), 1)] ?? null,
                'question_text' => "Soal $i ($type): Langkah pertama dalam menyusun rencana pelatihan berbasis kompetensi adalah melakukan analisis kebutuhan. Manakah pernyataan yang paling tepat?",
                'order' => $i, 'point' => 1, 'created_at' => now(), 'updated_at' => now(),
            ], array_flip(Schema::getColumnListing('post_test_questions'))));
            foreach (range(0, 3) as $k) {
                DB::table('post_test_options')->insert(array_intersect_key([
                    'question_id' => $q, 'post_test_question_id' => $q, 'option_text' => 'Pilihan '.chr(65 + $k).' dengan uraian jawaban yang cukup panjang untuk dua baris di layar kecil',
                    'is_correct' => $k == 0, 'order' => $k, 'created_at' => now(), 'updated_at' => now(),
                ], array_flip(Schema::getColumnListing('post_test_options'))));
            }
        }
    }
    return $p;
};
$pt1 = $mkTest(1, 'pre_test', 'Pre-Test Full Stack'); $po1 = $mkTest(1, 'post_test', 'Post-Test Uji Kompetensi');
$pt2 = $mkTest(2, 'pre_test', 'Pre-Test Python'); $po2 = $mkTest(2, 'post_test', 'Post-Test Data Science');
$out['ids']['tests'] = ['k1_pre' => $pt1->id, 'k1_post' => $po1->id, 'k2_pre' => $pt2->id, 'k2_post' => $po2->id];

// ---------------------------------------------------------------- 4. Peserta (>= 35) dengan nama/email/telepon berbeda dan beberapa panjang
$nama = [
    'Adi Nugroho', 'Bunga Citra Lestari', 'Citra Dewi Anggraini', 'Dimas Prasetyo', 'Eka Putri Wulandari', 'Fajar Ramadhan', 'Gita Savitri Nasution',
    'Hendra Gunawan', 'Intan Permatasari', 'Joko Susilo', 'Kartika Sari Dewi', 'Lukman Hakim', 'Maya Anggraeni', 'Nanda Aditya Pratama', 'Oktaviani Rahmawati',
    'Putu Gede Wiranata', 'Qonita Azzahra', 'Rizky Maulana', 'Siti Nurhaliza', 'Taufik Hidayat', 'Umi Kalsum', 'Vina Panduwinata', 'Wahyu Setiawan',
    'Xavier Lumban Gaol', 'Yuliana Margaretha Simatupang', 'Zainal Arifin', 'Agus Salim', 'Bambang Pamungkas', 'Cahya Kusuma', 'Dewi Sartika Handayani',
    'Eko Prasetyo Wibowo', 'Fitri Handayani', 'Galih Permana', 'Hesti Purwadinata', 'Indra Lesmana',
    'Raden Ayu Kusumawardhani Pramesthi Wulandari binti Sastrowidjojo', 'Muhammad Abdurrahman Al Fatih bin Haji Salahuddin Yusuf Al Banjari',
];
$students = [];
foreach ($nama as $i => $n) {
    $slug = Str::slug($n);
    $email = $i >= 35 ? Str::limit(str_replace('-', '.', $slug), 52, '').'@trilogika.id' : 'peserta'.sprintf('%02d', $i + 1).'.'.explode('-', $slug)[0].'@trilogika.id';
    $u = User::where('email', $email)->first();
    if (! $u) { $u = $pengelola->buat($sa, ['name' => $n, 'email' => $email, 'password' => $pw], 'student'); }
    $u->forceFill([
        'email_verified_at' => $at(40 - ($i % 30)), 'phone' => '08'.(12 + ($i % 8)).sprintf('%08d', 31000000 + $i * 7919), 'city' => ['Jakarta', 'Bandung', 'Surabaya', 'Medan', 'Makassar', 'Denpasar', 'Yogyakarta'][$i % 7],
        'created_at' => $at(60 - ($i % 45), $i % 9), 'updated_at' => $at(20),
    ])->saveQuietly();
    $students[] = $u->refresh();
}
$s1 = User::where('email', 'student1@trilogika.id')->firstOrFail();
$students[] = $s1;
$nonaktifS = $mk('nonaktif@trilogika.id', 'Peserta Nonaktif', 'student');
$nonaktifA = $mk('nonaktif-admin@trilogika.id', 'Admin Lama Nonaktif', 'admin');
foreach ([$nonaktifS, $nonaktifA] as $x) { if (! $x->deactivated_at) { $pengelola->nonaktifkan($sa, $x); } }
$out['accounts'] = [
    'superadmin' => $sa->email, 'admin' => $admin->email, 'instrA' => $instrA->email, 'instrB' => $instrB->email, 'student1' => $s1->email,
    'nonaktifS' => $nonaktifS->email, 'nonaktifA' => $nonaktifA->email,
];

// ---------------------------------------------------------------- 5. Enrollment (Pendaftaran Manual): peserta di K1/K2/K3/K4/kursus panjang, status dan masa akses beragam
$courseIds = [1, 2, 3, 4, 5, $kLong->id];
$enrolled = [];
if (Enrollment::count() < 40) {
    foreach ($students as $i => $u) {
        $cids = $i % 3 === 0 ? [1, 2] : ($i % 3 === 1 ? [1, 3] : [2, 4]);
        if ($i % 7 === 0) { $cids[] = $kLong->id; }
        if ($i % 11 === 0) { $cids[] = 5; }
        foreach ($cids as $cid) {
            $st = $i % 13 === 0 ? 'cancelled' : ($i % 5 === 0 ? 'completed' : 'active');
            $exp = match (true) { $i % 4 === 0 => $at(-60 - $i), $i % 4 === 1 => $at(10 + $i), $i % 9 === 0 => $at(-3), default => null };
            $e = Enrollment::where(['user_id' => $u->id, 'course_id' => $cid])->first() ?? new Enrollment();
            $e->forceFill(['user_id' => $u->id, 'course_id' => $cid, 'status' => $st, 'enrolled_at' => $at(55 - ($i % 40), $i % 12), 'expires_at' => $exp])->save();
            $enrolled[$cid][] = $u->id;
        }
    }
}
// Dasbor menampilkan created_at pendaftaran sebagai waktu relatif (diffForHumans): kunci ke tanggal daftar supaya tangkapan layar stabil.
DB::table('enrollments')->where('enrolled_at', '>=', '2026-12-27 00:00:00')->update(['enrolled_at' => DB::raw("DATE_ADD('2026-12-12 08:00:00', INTERVAL id MINUTE)")]);
DB::table('enrollments')->update(['created_at' => DB::raw('enrolled_at'), 'updated_at' => DB::raw('enrolled_at')]);
$out['ids']['n_enrollments'] = Enrollment::count();

// ---------------------------------------------------------------- 6. Kode promo, bundel, transaksi
$promos = [];
foreach ([
    ['HEMAT20', 'Diskon 20 persen akhir tahun', 20, true, 1, 100, 12], ['POTONG100K', 'Potongan Rp 100.000 peserta baru', 100000, false, 1, 50, 7],
    ['KAMPUSMERDEKA', 'Promo mahasiswa dan pelajar untuk semua kursus teknologi dan bisnis', 35, true, 1, null, 3], ['KADALUARSA10', 'Promo yang sudah berakhir', 10, true, 1, 20, 20],
    ['NONAKTIF50', 'Promo dinonaktifkan', 50, true, 0, 10, 0], ['ALUMNI15', 'Diskon alumni', 15, true, 1, 200, 31],
] as $k => [$code, $name, $val, $pct, $act, $max, $used]) {
    $promos[$code] = PromoCode::updateOrCreate(['code' => $code], [
        'slug' => Str::slug($code), 'name' => $name, 'description' => 'Promo uji L-16d', 'value' => $val, 'is_percentage' => $pct, 'is_active' => $act,
        'start_date' => $at(60), 'end_date' => $code === 'KADALUARSA10' ? $at(5) : $at(-60), 'max_uses' => $max, 'used_count' => $used, 'min_purchase_amount' => $k === 1 ? 300000 : null, 'created_by' => $sa->id,
    ]);
}
$bundle1 = Bundle::updateOrCreate(['slug' => 'paket-pemula-fullstack-python'], ['title' => 'Paket Pemula: Full Stack + Python', 'description' => 'Dua kursus populer', 'price' => 1500000, 'is_active' => 1]);
$bundle1->courses()->syncWithoutDetaching([1, 2]);
$bundle2 = Bundle::updateOrCreate(['slug' => 'paket-bisnis-digital'], ['title' => 'Paket Bisnis Digital dengan Judul yang Cukup Panjang untuk Menguji Pembungkusan', 'description' => 'Pemasaran dan keuangan', 'price' => 800000, 'is_active' => 1]);
$bundle2->courses()->syncWithoutDetaching([3, 9]);

$txCreated = [];
if (! Transaction::where('code', 'like', 'TRX-D16-%')->exists()) {
    $methods = ['bank_transfer', 'gopay', 'qris', 'credit_card', 'echannel', 'shopeepay', null];
    $plan = [  // [status, n]
        'paid' => 14, 'success' => 3, 'pending' => 9, 'expired' => 8, 'failed' => 3, 'cancelled' => 3,
    ];
    $i = 0;
    foreach ($plan as $status => $n) {
        for ($j = 0; $j < $n; $j++, $i++) {
            $u = $students[($i * 5 + 2) % count($students)];
            $cid = $courseIds[$i % count($courseIds)]; $c = Course::find($cid);
            $orig = (float) $c->price; $promo = $i % 5 === 0 ? $promos['HEMAT20'] : ($i % 11 === 0 ? $promos['POTONG100K'] : null);
            $disc = $promo ? ($promo->is_percentage ? round($orig * $promo->value / 100) : (float) $promo->value) : 0;
            $isBundle = $i % 17 === 3; $b = $isBundle ? ($i % 2 ? $bundle1 : $bundle2) : null;
            if ($b) { $orig = (float) $b->price; $disc = 0; $cid = null; }
            $code = sprintf('TRX-D16-%04d', $i + 1);
            $t = new Transaction();
            $t->forceFill([
                'user_id' => $u->id, 'course_id' => $cid, 'bundle_id' => $b?->id, 'promo_code_id' => $promo?->id, 'code' => $code,
                'original_amount' => $orig, 'discount_amount' => $disc, 'amount' => $orig - $disc, 'status' => $status,
                'snap_token' => 'dummy-'.$code, 'payment_type' => $status === 'pending' ? null : $methods[$i % count($methods)], 'selected_method' => $methods[$i % 6],
                'created_at' => $at(1 + intdiv($i * 3, 2), $i % 11, ($i * 7) % 60), 'updated_at' => $at(1 + intdiv($i * 3, 2)),
                'paid_at' => in_array($status, ['paid', 'success'], true) ? $at(1 + intdiv($i * 3, 2), 0, 5) : null,
            ])->save();
            $txCreated[] = $t;
        }
    }
    // 3 transaksi "perlu tinjauan": uang mungkin masuk (D3)
    foreach ([[4, 'expired'], [11, 'pending'], [19, 'failed']] as [$ix, $st]) {
        $t = $txCreated[$ix]; $t->forceFill(['needs_review_at' => $at(2), 'needs_review_note' => "[2026-12-24 10:00] Nominal tidak cocok: bayar Rp 1 lewat kode lama. Perlu keputusan admin.", 'status' => $st])->save();
    }
    // 2 transaksi dengan data perusahaan/faktur
    foreach ([1, 6] as $ix) { $txCreated[$ix]->forceFill(['invoice_requested' => 1, 'company_name' => 'PT Trilogika Mitra Sejahtera Abadi Nusantara', 'company_npwp' => '0123456789012345', 'company_address' => 'Jl. Contoh No. 1, Jakarta', 'billing_email' => 'keuangan@contoh-perusahaan.test'])->save(); }
}
$out['ids']['n_transactions'] = Transaction::count();

// ---------------------------------------------------------------- 7. Outbox FMS untuk transaksi lunas (sampel berbagai status)
if (FmsOutbox::count() === 0) {
    $paidTx = Transaction::whereIn('status', ['paid', 'success'])->orderBy('id')->limit(9)->get();
    $sts = ['terkirim', 'terkirim', 'menunggu', 'gagal', 'perlu_ditinjau', 'ditutup', 'terkirim', 'menunggu', 'gagal'];
    foreach ($paidTx as $k => $t) {
        $s = $sts[$k];
        DB::table('fms_outbox')->insert([
            'transaction_id' => $t->id, 'target' => $k % 2 ? 'trilogika' : 'te', 'kind' => 'sale', 'dedupe_key' => 'sale', 'status' => $s,
            'alasan_kode' => $s === 'perlu_ditinjau' ? 'NEEDS_REVIEW' : ($s === 'gagal' ? 'FMS_REJECTED' : null), 'order_id' => $t->code, 'gross_amount' => (int) $t->amount,
            'payload_json' => json_encode(['order_id' => $t->code, 'amount' => (int) $t->amount]), 'payload_sha256' => hash('sha256', $t->code), 'attempts' => $s === 'gagal' ? 3 : 1,
            'last_http_status' => $s === 'gagal' ? 401 : ($s === 'terkirim' ? 200 : null), 'receipt_number' => $s === 'terkirim' ? 'KW-2026-'.sprintf('%05d', $k + 1) : null,
            'sent_at' => $s === 'terkirim' ? $at(2 + $k) : null, 'created_at' => $at(3 + $k), 'updated_at' => $at(2 + $k),
        ]);
    }
}
$out['ids']['n_outbox'] = FmsOutbox::count();

// ---------------------------------------------------------------- 8. Tugas harian dan Tugas Akhir (nama berkas panjang, sebagian dinilai)
$ext = ['pdf', 'docx', 'zip', 'jpg', 'xlsx'];
$longNames = [
    'Laporan-Praktik-Penyusunan-Rencana-Pelatihan-Berbasis-Kompetensi-Kelompok-3-Revisi-Final-Terbaru-v2.pdf',
    'Studi Kasus Implementasi Aplikasi Web Menggunakan React dan Node.js Beserta Dokumentasi Pengujian Lengkap.docx',
    'jawaban.zip', 'foto-hasil-praktik-lapangan-di-lokasi-pelatihan-2026-12-20.jpg', 'Tugas_1.pdf', 'analisis_dataset_penjualan_kuartal_iv_2026_final_final_BENAR.xlsx',
];
$mkFile = function (string $dir, string $name) use ($local) {
    $path = $dir.'/'.Str::random(24).'.'.pathinfo($name, PATHINFO_EXTENSION);
    $local->put($path, "%PDF-1.4\n% berkas uji L-16d: $name\n");
    return $path;
};
$mkSub = function (array $lessons, array $enrollUsers, int $nEach, bool $final, int $courseId, User $grader) use ($at, $mkFile, $longNames) {
    $made = 0;
    foreach ($lessons as $li => $lesson) {
        foreach (array_slice($enrollUsers, $li * 3, $nEach) as $k => $uid) {
            $name = $longNames[($k + $li) % count($longNames)];
            $graded = $k % 3 === 0 ? true : false;
            $row = [
                'user_id' => $uid, 'file_path' => $mkFile($final ? 'submissions/'.$courseId : 'lesson_submissions', $name), 'file_name' => $name,
                'file_type' => pathinfo($name, PATHINFO_EXTENSION) === 'pdf' ? 'application/pdf' : 'application/octet-stream', 'file_size' => 120000 + $k * 31337,
                'notes' => $k % 4 === 0 ? 'Mohon maaf terlambat, laptop saya rusak sehingga pengerjaan tertunda beberapa hari. Terima kasih atas pengertiannya, Bu.' : null,
                'status' => $graded ? 'graded' : ($final && $k % 5 === 2 ? 'revision' : 'pending'),
                'score' => $graded ? 60 + ($k * 7) % 40 : null, 'feedback' => $graded ? 'Sudah baik. Perbaiki sistematika dan tambahkan referensi pada bagian pendahuluan.' : null,
                'graded_at' => $graded ? $at(2 + $k) : null, 'graded_by' => $graded ? $grader->id : null,
                'created_at' => $at(4 + $k + $li, $k), 'updated_at' => $at(3 + $k),
            ];
            if ($final) { $row += ['course_id' => $courseId, 'is_late' => $k % 6 === 1 ? 1 : 0]; $s = new Submission(); }
            else { $row += ['lesson_id' => $lesson->id]; $s = new LessonTaskSubmission(); }
            $s->forceFill($row)->save();
            $made++;
        }
    }
    return $made;
};
if (LessonTaskSubmission::count() === 0) {
    $e1 = array_values(array_unique($enrolled[1] ?? [])); $e2 = array_values(array_unique($enrolled[2] ?? []));
    $mkSub([$taskK1a, $taskK1b], $e1, 12, false, 1, $instrA);
    $mkSub([$taskK2a, $taskK2b], $e2, 7, false, 2, $instrB);
    $mkSub([null], array_slice($e1, 0, 14), 14, true, 1, $instrA);
    $mkSub([null], array_slice($e2, 0, 8), 8, true, 2, $instrB);
}
$out['ids']['n_lesson_submissions'] = LessonTaskSubmission::count();
$out['ids']['n_submissions'] = Submission::count();

// ---------------------------------------------------------------- 9. Nilai peserta (Nilai Peserta) + percobaan Pre-Test
if (CourseGrade::count() === 0) {
    foreach ([1 => $po1, 2 => $po2] as $cid => $po) {
        $c = Course::find($cid);
        foreach (array_slice(array_values(array_unique($enrolled[$cid] ?? [])), 0, $cid === 1 ? 24 : 14) as $k => $uid) {
            $quiz = 55 + ($k * 13) % 45; $post = 40 + ($k * 17) % 60;
            $final = round($quiz * $c->quiz_weight / 100 + $post * $c->post_test_weight / 100, 2);
            $grade = $final >= 85 ? 'Very Good' : ($final >= 75 ? 'Good' : ($final >= 60 ? 'Sufficient' : 'Belum memenuhi'));
            (new CourseGrade())->forceFill(['user_id' => $uid, 'course_id' => $cid, 'quiz_avg_score' => $quiz, 'post_test_score' => $post, 'final_score' => $final, 'grade' => $grade, 'passed' => $final >= 60, 'calculated_at' => $at(2), 'created_at' => $at(2), 'updated_at' => $at(2)])->save();
            DB::table('post_test_attempts')->insert(['user_id' => $uid, 'post_test_id' => $po->id, 'score' => $post, 'passed' => $post >= 60, 'started_at' => $at(3, 1), 'completed_at' => $at(3), 'created_at' => $at(3), 'updated_at' => $at(3)]);
            $pre = $cid === 1 ? $pt1 : $pt2;
            DB::table('post_test_attempts')->insert(['user_id' => $uid, 'post_test_id' => $pre->id, 'score' => 20 + ($k * 11) % 45, 'passed' => 0, 'started_at' => $at(9, 1), 'completed_at' => $at(9), 'created_at' => $at(9), 'updated_at' => $at(9)]);
        }
    }
}
$out['ids']['n_grades'] = CourseGrade::count();

// ---------------------------------------------------------------- 10. Pusat Bantuan (kategori + artikel), permintaan In-House
$cats = [];
foreach ([['Akun dan Masuk', 'akun-dan-masuk', 0], ['Pembayaran', 'pembayaran', 0], ['Kelas dan Tes', 'kelas-dan-tes', 0], ['Catatan Internal Admin', 'catatan-internal', 1]] as $k => [$n, $s, $ad]) {
    $cats[] = HelpCategory::updateOrCreate(['slug' => $s], ['name' => $n, 'order' => $k, 'is_admin_only' => $ad]);
}
if (HelpArticle::count() === 0) {
    $titles = ['Cara masuk dengan tautan email', 'Lupa kata sandi dan cara mengaturnya ulang', 'Mengubah alamat email akun', 'Metode pembayaran yang tersedia', 'Pembayaran lewat virtual account belum terverifikasi',
        'Cara menggunakan kode promo saat membeli kursus', 'Bukti pembayaran dan faktur perusahaan', 'Cara mengikuti Pre-Test dan Post-Test', 'Mengapa tombol Selesai belum bisa ditekan', 'Mengunggah tugas harian dan Tugas Akhir',
        'Perpanjang masa akses kursus yang akan berakhir dan bagaimana ketentuan biaya perpanjangannya', 'Mengunduh sertifikat dan memvalidasinya lewat kode QR', 'Prosedur penutupan akun (khusus admin)', 'Draf: panduan bonus pelajaran'];
    foreach ($titles as $k => $t) {
        HelpArticle::forceCreate(['category_id' => $cats[$k % 4]->id, 'title' => $t, 'slug' => Str::slug($t), 'content' => '<p>Isi artikel uji: '.$t.'.</p>', 'is_published' => $k === 13 ? 0 : 1, 'view_count' => 20 + $k * 17, 'created_at' => $at(30 - $k), 'updated_at' => $at(10 - ($k % 7))]);
    }
}
if (InhouseRequest::count() === 0) {
    foreach (range(1, 9) as $k) {
        $r = new InhouseRequest();
        $r->forceFill(['course_id' => [1, 2, 3][$k % 3], 'course_title' => Course::find([1, 2, 3][$k % 3])->title, 'name' => ['Rina Marlina', 'Budi Hartono', 'Sinta Dewi Lestari Kusumawardani'][$k % 3], 'organization' => ['PT Maju Bersama Sentosa', 'Dinas Pendidikan Kabupaten Contoh', 'Politeknik Negeri Contoh Nusantara Raya'][$k % 3],
            'participants' => 8 + $k * 3, 'phone' => '0821'.sprintf('%08d', 55500000 + $k), 'email' => "hrd$k@contoh-perusahaan.test", 'notes' => $k % 2 ? 'Mohon penawaran untuk pelaksanaan Januari 2027 di lokasi kami.' : null,
            'contacted_at' => $k % 3 === 0 ? $at(2) : null, 'created_at' => $at($k * 2), 'updated_at' => $at($k)])->save();
    }
}
// Kode alumni (untuk halaman Kode Alumni)
$out['ids'] += ['kLong' => $kLong->id, 'bundles' => [$bundle1->id, $bundle2->id]];
$out['ids']['students'] = collect($students)->take(5)->pluck('id')->all();
$out['ids']['help_cat'] = $cats[0]->id;
$out['ids']['n_users'] = User::count();
$out['ids']['first_outbox'] = (int) DB::table('fms_outbox')->orderBy('id')->value('id');
$out['ids']['first_tx'] = (int) Transaction::where('code', 'TRX-D16-0001')->value('id');
$out['courses'] = Course::orderBy('id')->get(['id', 'slug', 'instructor_id', 'title'])->map(fn ($c) => $c->only(['id', 'slug', 'instructor_id']))->all();
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
