<?php
// Data contoh FIKTIF untuk tangkapan layar buku panduan (lingkungan lokal saja).
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

$now = now();
$pw = Hash::make('Panduan123!');
$role = fn ($n) => DB::table('roles')->where('name', $n)->value('id');
$setRoles = function ($uid, array $names) use ($role) {
    DB::table('model_has_roles')->where('model_id', $uid)->where('model_type', 'App\\Models\\User')->delete();
    foreach ($names as $n) {
        DB::table('model_has_roles')->insert(['role_id' => $role($n), 'model_type' => 'App\\Models\\User', 'model_id' => $uid]);
    }
};

$users = [
    1 => ['Rina Kusuma', 'rina@contoh.id', ['admin', 'superadmin']],
    2 => ['Dimas Pratama', 'dimas@contoh.id', ['admin']],
    3 => ['Lestari Wulandari', 'lestari@contoh.id', ['instructor']],
    4 => ['Agus Setiawan', 'agus@contoh.id', ['instructor']],
    15 => ['Hendra Wijaya', 'hendra@contoh.id', ['instructor']],
    10 => ['Siti Rahmawati', 'siti@contoh.id', ['student']],
    5 => ['Andi Saputra', 'andi@contoh.id', ['student']],
    6 => ['Bunga Maharani', 'bunga@contoh.id', ['student']],
    7 => ['Citra Dewi', 'citra@contoh.id', ['student']],
    8 => ['Dedi Kurniawan', 'dedi@contoh.id', ['student']],
    9 => ['Eka Putri', 'eka@contoh.id', ['student']],
    11 => ['Fajar Nugroho', 'fajar@contoh.id', ['student']],
    12 => ['Gita Savitri', 'gita@contoh.id', ['student']],
    13 => ['Hadi Purnomo', 'hadi@contoh.id', ['student']],
    14 => ['Indah Lestari', 'indah@contoh.id', ['student']],
];
foreach ($users as $id => [$name, $email, $roles]) {
    DB::table('users')->where('id', $id)->update(['name' => $name, 'email' => $email, 'password' => $pw, 'email_verified_at' => $now]);
    $setRoles($id, $roles);
}
DB::table('users')->where('id', 10)->update(['phone' => '081234567890', 'city' => 'Bandung', 'occupation' => 'Staf Pelatihan', 'company' => 'PT Contoh Sejahtera']);
// akun peserta baru tanpa riwayat (contoh hapus akun)
DB::table('users')->updateOrInsert(['email' => 'joko@contoh.id'], ['name' => 'Joko Susilo', 'password' => $pw, 'created_at' => $now, 'updated_at' => $now]);
$setRoles(DB::table('users')->where('email', 'joko@contoh.id')->value('id'), ['student']);
// akun nonaktif
if (Illuminate\Support\Facades\Schema::hasColumn('users', 'deactivated_at')) {
    DB::table('users')->where('id', 14)->update(['deactivated_at' => $now->copy()->subDays(3), 'deactivated_by' => 1]);
}

$courses = [
    1 => ['Training of Trainers (ToT) Berbasis SKKNI', 'training-of-trainers-skkni', 'tot', 1250000, 'Kuasai cara merancang, menyampaikan, dan mengevaluasi pelatihan yang berdampak.'],
    3 => ['Digital Marketing untuk UMKM', 'digital-marketing-umkm', 'dm', 500000, 'Strategi pemasaran digital praktis untuk usaha kecil dan menengah.'],
    5 => ['Pelayanan Prima (Service Excellence)', 'pelayanan-prima', 'pp', 450000, 'Standar layanan pelanggan yang konsisten dan berkesan.'],
    4 => ['Food Production: Teknik Dasar Tata Boga', 'food-production-dasar', 'fp', 700000, 'Teknik dasar produksi makanan sesuai standar dapur profesional.'],
    2 => ['AI untuk Trainer dan Pendidik', 'ai-untuk-trainer', 'ai', 850000, 'Memanfaatkan AI untuk menyusun materi, soal, dan evaluasi pelatihan.'],
    6 => ['Manajemen SDM Dasar', 'manajemen-sdm-dasar', 'msdm', 650000, 'Dasar pengelolaan sumber daya manusia di organisasi.'],
    7 => ['Pengelolaan Desa Wisata', 'pengelolaan-desa-wisata', 'dw', 550000, 'Merancang dan mengelola desa wisata berkelanjutan.'],
    8 => ['Master Trainer Lanjutan', 'master-trainer-lanjutan', 'mt', 1500000, 'Pendalaman kompetensi trainer untuk menjadi master trainer.'],
    9 => ['Pendampingan Bisnis UMKM', 'pendampingan-bisnis-umkm', 'umkm', 400000, 'Teknik mendampingi pelaku UMKM naik kelas.'],
    10 => ['Public Speaking untuk Trainer', 'public-speaking-trainer', 'ps', 600000, 'Tampil percaya diri dan memikat di depan kelas.'],
];
foreach ($courses as $id => [$title, $slug, $img, $price, $desc]) {
    DB::table('courses')->where('id', $id)->update(['title' => $title, 'slug' => $slug, 'thumbnail' => "demo/$img.jpg", 'price' => $price, 'description' => $desc, 'headline' => $desc]);
}
DB::table('courses')->where('id', 1)->update([
    'is_self_paced' => 1, 'access_duration_days' => 365, 'fms_product_code' => 'EL-TOT-01', 'price_compare' => 1750000,
    'intro_video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'submission_enabled' => 1,
    'submission_instructions' => 'Unggah rencana sesi pelatihan (RPP) lengkap untuk satu sesi 90 menit.',
    'target_audience' => json_encode(['Trainer internal perusahaan', 'Guru dan instruktur LPK', 'HR dan Learning & Development']), 'requirements' => json_encode(['Laptop atau HP dengan koneksi internet', 'Pengalaman mengajar tidak wajib']), 'includes' => json_encode(['12 materi video dan bacaan', 'Template rencana sesi', 'Sertifikat penyelesaian']),
    'key_takeaways' => json_encode(['Merancang tujuan pelatihan yang terukur', 'Menyusun rencana sesi 90 menit', 'Memfasilitasi kelas dengan metode aktif', 'Mengevaluasi pelatihan model Kirkpatrick']),
    'material_basis' => 'SKKNI Pelatihan Kerja', 'bnsp_certification_link' => 'https://trilogikaedutama.id/', 'certification_price_label' => 'Rp3.500.000',
]);
DB::table('courses')->where('id', 3)->update(['access_duration_days' => 180, 'is_self_paced' => 1]);
DB::table('courses')->where('id', 5)->update(['is_self_paced' => 1]);
DB::table('courses')->where('id', 8)->update(['status' => 'draft']);

// kurikulum kursus 1 (ToT)
$mods = [1 => 'Dasar-Dasar Pelatihan', 2 => 'Merancang Program Pelatihan', 3 => 'Melaksanakan dan Mengevaluasi Pelatihan'];
foreach ($mods as $id => $t) DB::table('course_modules')->where('id', $id)->update(['title' => $t]);
$les = [
    1 => ['Peran dan Kompetensi Trainer', 'video', 1], 2 => ['Menyusun Tujuan Pelatihan', 'text', 0], 3 => ['Analisis Kebutuhan Pelatihan', 'video', 0], 4 => ['Kuis Modul 1', 'quiz', 0],
    5 => ['Menyusun Rencana Sesi', 'video', 1], 6 => ['Metode dan Media Pembelajaran', 'video', 0], 7 => ['Template Rencana Sesi (PDF)', 'document', 0], 8 => ['Kuis Modul 2', 'quiz', 0],
    9 => ['Teknik Fasilitasi Kelas', 'video', 0], 10 => ['Evaluasi Pelatihan Model Kirkpatrick', 'video', 0], 11 => ['Tugas: Rencana Sesi Anda', 'task', 0], 12 => ['Kuis Modul 3', 'quiz', 0],
];
foreach ($les as $id => [$t, $type, $prev]) {
    $u = ['title' => $t, 'type' => $type, 'is_preview' => $prev, 'slug' => Str::slug($t).'-'.$id];
    if ($type === 'document') $u['content'] = 'lesson_documents/rencana-sesi.pdf';
    if ($type === 'task') $u['content'] = 'Susun rencana sesi 90 menit memakai template di materi sebelumnya, lalu unggah dalam PDF atau Word.';
    if ($type === 'text') $u['content'] = '<p>Tujuan pelatihan yang baik memakai rumus <b>ABCD</b>: <i>Audience, Behavior, Condition, Degree</i>.</p><p>Contoh: "Setelah sesi ini, peserta (A) mampu menyusun rencana sesi (B) memakai template yang disediakan (C) dengan lima komponen lengkap (D)."</p>';
    DB::table('lessons')->where('id', $id)->update($u);
}
DB::table('lessons')->where('id', 4)->update(['passing_score' => 70, 'quiz_time_limit' => 10]);
$qs = DB::table('questions')->where('lesson_id', 4)->orderBy('order')->pluck('id');
$qt = [['Apa peran utama trainer dalam pelatihan?', ['Memfasilitasi peserta mencapai tujuan belajar', 'Membacakan seluruh materi', 'Menilai kinerja atasan peserta', 'Mengatur jadwal kantor']],
       ['Komponen "B" pada rumus tujuan ABCD adalah…', ['Behavior (perilaku yang diharapkan)', 'Budget', 'Benchmark', 'Background']],
       ['Analisis kebutuhan pelatihan dilakukan…', ['Sebelum program dirancang', 'Setelah sertifikat terbit', 'Hanya bila diminta peserta', 'Saat evaluasi akhir']]];
foreach ($qs as $i => $qid) {
    if (! isset($qt[$i])) break;
    DB::table('questions')->where('id', $qid)->update(['question_text' => $qt[$i][0]]);
    $opts = DB::table('question_options')->where('question_id', $qid)->orderBy('order')->get();
    foreach ($opts as $j => $o) {
        if (isset($qt[$i][1][$j])) DB::table('question_options')->where('id', $o->id)->update(['option_text' => $qt[$i][1][$j], 'is_correct' => $j === 0]);
    }
}

// profil fasilitator
DB::table('instructor_profiles')->updateOrInsert(['user_id' => 15], ['title' => 'Master Trainer & Asesor Kompetensi', 'bio' => 'Berpengalaman 12 tahun melatih trainer korporasi dan LPK di berbagai sektor.', 'photo_path' => 'storage/program/instructors/hendra.jpg', 'created_at' => $now, 'updated_at' => $now]);

// pre-test & post-test kursus 1
DB::table('post_tests')->where('course_id', 1)->delete();
$bank = [
    1 => ['Tujuan utama analisis kebutuhan pelatihan adalah…', 'Kompetensi trainer mencakup…', 'Peran trainer di kelas adalah…', 'Sumber data kebutuhan pelatihan bisa berasal dari…'],
    2 => ['Rencana sesi minimal memuat…', 'Metode diskusi kelompok cocok untuk…', 'Media pembelajaran dipilih berdasarkan…', 'Durasi ideal satu sesi aktif adalah…'],
    3 => ['Level 1 Kirkpatrick mengukur…', 'Teknik bertanya terbuka berguna untuk…', 'Laporan pelatihan berisi…', 'Evaluasi level 3 mengukur…'],
];
foreach (['pre_test' => 6, 'post_test' => 9] as $type => $n) {
    $pt = DB::table('post_tests')->insertGetId(['course_id' => 1, 'type' => $type, 'title' => $type === 'pre_test' ? 'Pre-Test ToT' : 'Post-Test ToT', 'description' => null, 'duration_minutes' => 20, 'allow_retry' => $type === 'post_test', 'max_attempts' => $type === 'pre_test' ? 1 : 3, 'passing_score' => 70, 'shuffle_questions' => 1, 'shuffle_options' => 1, 'random_questions_count' => $n, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
    foreach ($bank as $mid => $list) {
        foreach ($list as $k => $text) {
            $q = DB::table('post_test_questions')->insertGetId(['post_test_id' => $pt, 'course_module_id' => $mid, 'question_text' => $text, 'order' => $k, 'point' => 1, 'created_at' => $now, 'updated_at' => $now]);
            foreach (['Jawaban A (benar)', 'Jawaban B', 'Jawaban C', 'Jawaban D'] as $o => $ot) {
                DB::table('post_test_options')->insert(['post_test_question_id' => $q, 'option_text' => $ot, 'is_correct' => $o === 0, 'order' => $o, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }
}

// enrollment, progres, transaksi
DB::table('lesson_progress')->delete(); DB::table('enrollments')->delete(); DB::table('transaction_codes')->delete(); DB::table('transactions')->delete();
DB::table('certificates')->delete(); DB::table('course_grades')->delete(); DB::table('lesson_task_submissions')->delete(); DB::table('submissions')->delete();
$enroll = function ($uid, $cid, $daysAgo, $expDays) use ($now) {
    DB::table('enrollments')->insert(['user_id' => $uid, 'course_id' => $cid, 'enrolled_at' => $now->copy()->subDays($daysAgo), 'status' => 'active', 'expires_at' => $expDays === null ? null : $now->copy()->addDays($expDays), 'created_at' => $now->copy()->subDays($daysAgo), 'updated_at' => $now]);
};
$tx = function ($uid, $cid, $status, $daysAgo, $type = 'qris') use ($now) {
    $amount = DB::table('courses')->where('id', $cid)->value('price');
    $code = 'TRX-'.$now->copy()->subDays($daysAgo)->format('Ymd').'-'.strtoupper(Str::random(6));
    $id = DB::table('transactions')->insertGetId(['user_id' => $uid, 'course_id' => $cid, 'code' => $code, 'amount' => $amount, 'original_amount' => $amount, 'discount_amount' => 0, 'status' => $status, 'payment_type' => $status === 'paid' ? $type : null, 'paid_at' => $status === 'paid' ? $now->copy()->subDays($daysAgo) : null, 'created_at' => $now->copy()->subDays($daysAgo), 'updated_at' => $now->copy()->subDays($daysAgo)]);
    DB::table('transaction_codes')->insert(['transaction_id' => $id, 'code' => $code, 'amount' => $amount, 'discount_amount' => 0, 'created_at' => $now->copy()->subDays($daysAgo)]);
};
$progress = function ($uid, array $lessonIds) use ($now) {
    foreach ($lessonIds as $l) DB::table('lesson_progress')->insert(['user_id' => $uid, 'lesson_id' => $l, 'is_completed' => 1, 'completed_at' => $now->copy()->subDays(2), 'created_at' => $now, 'updated_at' => $now]);
};
// Siti
$enroll(10, 1, 20, 345); $tx(10, 1, 'paid', 20); $progress(10, [1, 2, 3, 4, 5]);
$enroll(10, 5, 60, 305); $tx(10, 5, 'paid', 60, 'bank_transfer');
$p5 = DB::table('lessons')->join('course_modules', 'course_modules.id', '=', 'lessons.module_id')->where('course_modules.course_id', 5)->pluck('lessons.id')->all();
$progress(10, $p5);
$enroll(10, 3, 160, 20); $tx(10, 3, 'paid', 160, 'gopay');
$progress(10, array_slice(DB::table('lessons')->join('course_modules', 'course_modules.id', '=', 'lessons.module_id')->where('course_modules.course_id', 3)->pluck('lessons.id')->all(), 0, 6));
$tx(10, 4, 'pending', 0);
DB::table('course_grades')->insert(['user_id' => 10, 'course_id' => 5, 'quiz_avg_score' => 88, 'post_test_score' => 86, 'final_score' => 86.6, 'grade' => 'Very Good', 'passed' => 1, 'calculated_at' => $now->copy()->subDays(5), 'created_at' => $now, 'updated_at' => $now]);
DB::table('certificates')->insert(['user_id' => 10, 'course_id' => 5, 'certificate_code' => 'TE/PP/2026/0012', 'uuid' => (string) Str::uuid(), 'status' => 'published', 'final_score' => 86.6, 'grade' => 'Very Good', 'issued_at' => $now->copy()->subDays(5), 'created_at' => $now, 'updated_at' => $now]);
// peserta lain
foreach ([5 => [1, 30], 6 => [1, 25], 7 => [1, 18], 8 => [1, 12], 9 => [3, 40], 11 => [1, 9], 12 => [5, 15], 13 => [4, 7]] as $uid => [$cid, $d]) {
    $enroll($uid, $cid, $d, 365 - $d); $tx($uid, $cid, 'paid', $d, ['qris', 'bank_transfer', 'gopay'][$uid % 3]);
}
$progress(5, range(1, 12)); $progress(6, range(1, 11)); $progress(7, range(1, 8)); $progress(8, [1, 2, 3]);
$tx(11, 2, 'expired', 4); $tx(12, 6, 'pending', 0); $tx(13, 1, 'failed', 2); $tx(9, 10, 'expired', 6);
foreach ([5 => 'Rencana-Sesi-Andi.pdf', 6 => 'RPP-Bunga.docx', 7 => 'rencana_sesi_citra.pdf'] as $uid => $f) {
    DB::table('lesson_task_submissions')->insert(['user_id' => $uid, 'lesson_id' => 11, 'file_path' => 'lesson_tasks/'.$f, 'file_name' => $f, 'file_type' => str_ends_with($f, 'pdf') ? 'application/pdf' : 'application/msword', 'file_size' => 245000, 'notes' => $uid === 5 ? 'Mohon masukan untuk bagian evaluasi.' : null, 'status' => $uid === 5 ? 'graded' : 'pending', 'score' => $uid === 5 ? 85 : null, 'feedback' => $uid === 5 ? 'Tujuan sudah terukur. Tambahkan alokasi waktu per kegiatan.' : null, 'graded_at' => $uid === 5 ? $now : null, 'graded_by' => $uid === 5 ? 15 : null, 'created_at' => $now->copy()->subDays(1), 'updated_at' => $now]);
}
DB::table('submissions')->insert(['user_id' => 5, 'course_id' => 1, 'file_path' => 'submissions/tugas-akhir-andi.pdf', 'file_name' => 'Tugas-Akhir-Andi.pdf', 'file_type' => 'application/pdf', 'file_size' => 512000, 'notes' => null, 'status' => 'pending', 'is_late' => 0, 'created_at' => $now->copy()->subDay(), 'updated_at' => $now]);

// promo, in-house, alumni, bantuan
DB::table('promo_codes')->updateOrInsert(['code' => 'AKHIRTAHUN25'], ['slug' => 'akhir-tahun-25', 'name' => 'Promo Akhir Tahun', 'description' => 'Diskon 25% untuk semua kelas e-learning.', 'value' => 25, 'is_percentage' => 1, 'is_active' => 1, 'start_date' => $now->copy()->subDays(5), 'end_date' => $now->copy()->addDays(10), 'max_uses' => 100, 'used_count' => 12, 'created_by' => 1, 'created_at' => $now, 'updated_at' => $now]);
DB::table('inhouse_requests')->delete();
DB::table('inhouse_requests')->insert([
    ['course_id' => 1, 'course_title' => 'Training of Trainers (ToT) Berbasis SKKNI', 'name' => 'Bambang Hartono', 'organization' => 'PT Contoh Manufaktur', 'participants' => 25, 'phone' => '081200001111', 'email' => 'hrd@contoh-manufaktur.id', 'notes' => 'Untuk trainer internal, rencana Februari.', 'created_at' => $now->copy()->subDays(1), 'updated_at' => $now, 'contacted_at' => null],
    ['course_id' => 5, 'course_title' => 'Pelayanan Prima (Service Excellence)', 'name' => 'Maya Anggraini', 'organization' => 'RS Contoh Medika', 'participants' => 40, 'phone' => '081200002222', 'email' => 'diklat@contoh-medika.id', 'notes' => null, 'created_at' => $now->copy()->subDays(6), 'updated_at' => $now, 'contacted_at' => $now->copy()->subDays(4)],
]);
DB::table('alumni_codes')->delete();
DB::table('alumni_codes')->insert(['user_id' => 10, 'course_id' => 5, 'code' => 'ALM-PP-7K2Q', 'percent' => 10, 'expires_at' => $now->copy()->addMonths(6), 'created_at' => $now, 'updated_at' => $now]);
DB::table('help_articles')->delete(); DB::table('help_categories')->delete();
$c1 = DB::table('help_categories')->insertGetId(['name' => 'Pembayaran', 'slug' => 'pembayaran', 'icon' => null, 'order' => 1, 'is_admin_only' => 0, 'created_at' => $now, 'updated_at' => $now]);
$c2 = DB::table('help_categories')->insertGetId(['name' => 'Belajar di Kelas', 'slug' => 'belajar', 'icon' => null, 'order' => 2, 'is_admin_only' => 0, 'created_at' => $now, 'updated_at' => $now]);
foreach ([[$c1, 'Cara membayar dengan QRIS atau Virtual Account'], [$c1, 'Pembayaran berhasil tetapi kelas belum muncul'], [$c2, 'Cara mendapatkan sertifikat'], [$c2, 'Mengerjakan Pre-Test dan Post-Test']] as [$cat, $t]) {
    DB::table('help_articles')->insert(['category_id' => $cat, 'title' => $t, 'slug' => Str::slug($t), 'content' => '<p>Panduan singkat: '.$t.'.</p>', 'is_published' => 1, 'view_count' => rand(5, 90), 'created_at' => $now, 'updated_at' => $now]);
}
DB::table('notifications')->delete();
echo "demo data ok\n";
