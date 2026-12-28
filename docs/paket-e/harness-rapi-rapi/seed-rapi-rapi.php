<?php
/*
 * Data uji tambahan harness "Rapi-rapi: sisa audit L-16" (butir A4 dan K4). HANYA untuk database LOKAL khusus uji.
 *
 * Prasyarat pada DB uji (urutan): migrate:fresh, db:seed (SEED_USER_PASSWORD = SANDI_UJI), harness-l16a/seed-l16a.php. JANGAN menjalankan seed-l16d.php
 * pada DB yang sama: ia menambah akun yang bukan akun demo, dan SeedGuard lalu menolak `seed-l16a.php --reset` yang dipakai e2e.cjs untuk mengatur ulang peserta.
 * Skrip ini hanya MENAMBAH (atau memulihkan isi baris rr-* miliknya sendiri pada pemanggilan ulang):
 *   - satu pelajaran Teks di kursus 1 (slug rr-materi-bergambar) yang isinya memuat TIGA gambar (A4: tombol hapus gambar di modal Kurikulum);
 *   - satu artikel Pusat Bantuan (slug rr-artikel-bergambar) yang isinya memuat TIGA gambar (A4 + A3 di modal Artikel Bantuan);
 *   - tiga berkas PNG kecil di disk publik (article-images/rr-uji-N.png), DIBUAT lewat GD saat seed (tidak ada berkas biner di repo);
 *   - kepemilikan kursus (seperti seed-l16d.php): instructor@trilogika.id memiliki kursus 1 dan 3, sarah@trilogika.id kursus 2 dan 4 (bawaan seeder: semua milik akun instruktur konten bawaan SeedGuard),
 *     supaya peran "instruktur pemilik" dan "instruktur lain" dapat diuji;
 *   - peran ADMIN BIASA: akun demo mike@trilogika.id (instruktur tanpa kursus) dijadikan admin lewat PengelolaAkun::tetapkanPeran (satu-satunya penulis peran).
 *     Akun admin baru (mis. admin@trilogika.id) tidak dipakai karena akan dihitung SeedGuard sebagai bukan akun demo (lihat peringatan di atas).
 *
 * pakai (dari akar repo):  SANDI_UJI=<acak> php docs/paket-e/harness-rapi-rapi/seed-rapi-rapi.php        # idempoten
 * Penolakan: APP_ENV bukan local, DB bukan 127.0.0.1/localhost, atau SANDI_UJI kosong.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$akar = getenv('RR_APP') ?: dirname(__DIR__, 3);   // docs/paket-e/harness-rapi-rapi/ -> akar repo
chdir($akar);
require $akar.'/vendor/autoload.php';
$app = require $akar.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! app()->environment('local') || ! getenv('SANDI_UJI')) {
    fwrite(STDERR, "Butuh APP_ENV=local dan SANDI_UJI.\n");
    exit(1);
}
if (! in_array(config('database.connections.'.config('database.default').'.host'), ['127.0.0.1', 'localhost'], true)) {
    fwrite(STDERR, "DB bukan 127.0.0.1/localhost: ditolak.\n");
    exit(1);
}

use App\Models\Course;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\Lesson;
use App\Models\User;
use App\Services\PengelolaAkun;
use Illuminate\Support\Facades\Storage;

if (! function_exists('imagecreatetruecolor')) {
    fwrite(STDERR, "Ekstensi GD tidak ada: gambar uji tidak bisa dibuat.\n");
    exit(1);
}

// ---- tiga gambar PNG 160x160 (warna beda) di disk publik; disajikan di /storage/article-images/...
$warna = [[220, 80, 60], [60, 140, 220], [70, 180, 100]];
$urls = [];
foreach ($warna as $i => [$r, $g, $b]) {
    $im = imagecreatetruecolor(160, 160);
    imagefill($im, 0, 0, imagecolorallocate($im, $r, $g, $b));
    imagefilledrectangle($im, 20, 20, 140, 140, imagecolorallocate($im, 255, 255, 255));
    imagefilledellipse($im, 80, 80, 70, 70, imagecolorallocate($im, $r, $g, $b));
    ob_start();
    imagepng($im);
    $png = ob_get_clean();
    imagedestroy($im);
    $berkas = 'article-images/rr-uji-'.($i + 1).'.png';
    Storage::disk('public')->put($berkas, $png);
    $urls[] = Storage::url($berkas);
}
$gambarHtml = implode('', array_map(fn ($u) => '<div><figure><img src="'.$u.'"></figure><br></div>', $urls));

// ---- pelajaran Teks bergambar di kursus 1 (modul pertama)
$kursus = Course::findOrFail(1);
$modul = $kursus->modules()->orderBy('order')->firstOrFail();
$pelajaran = Lesson::updateOrCreate(
    ['module_id' => $modul->id, 'slug' => 'rr-materi-bergambar'],
    [
        'title' => 'RR: Materi Teks dengan Tiga Gambar',
        'type' => 'text',
        'content' => '<p>Materi uji rapi-rapi dengan tiga gambar artikel.</p>'.$gambarHtml,
        'duration' => 0,
    ]
);
if ($pelajaran->wasRecentlyCreated) {
    $pelajaran->forceFill(['order' => (int) Lesson::where('module_id', $modul->id)->max('order') + 1])->save();
}

// ---- artikel Pusat Bantuan bergambar
$kategori = HelpCategory::firstOrCreate(['slug' => 'rr-kategori-uji'], ['name' => 'RR: Kategori Uji', 'icon' => 'question-mark-circle', 'order' => 99]);
$artikel = HelpArticle::updateOrCreate(
    ['slug' => 'rr-artikel-bergambar'],
    [
        'category_id' => $kategori->id,
        'title' => 'RR: Artikel dengan Tiga Gambar',
        'content' => '<p>Artikel uji rapi-rapi dengan tiga gambar.</p>'.$gambarHtml,
        'is_published' => 1,
    ]
);

// ---- kepemilikan kursus: instruktur A (kursus 1, 3) dan instruktur B (kursus 2, 4)
$instrA = User::where('email', 'instructor@trilogika.id')->firstOrFail();
$instrB = User::where('email', 'sarah@trilogika.id')->firstOrFail();
Course::whereIn('id', [1, 3])->update(['instructor_id' => $instrA->id]);
Course::whereIn('id', [2, 4])->update(['instructor_id' => $instrB->id]);

// ---- admin biasa (bukan superadmin): akun demo mike@ (instruktur tanpa kursus) -> peran admin, lewat penulis peran satu-satunya
$superadmin = User::where('email', 'superadmin@trilogika.id')->firstOrFail();
$admin = User::where('email', 'mike@trilogika.id')->firstOrFail();
if (! $superadmin->hasRole('superadmin')) {
    app(PengelolaAkun::class)->jadikanSuperadmin(null, $superadmin);   // superadmin sungguhan = peran admin + superadmin (invarian N11)
    $superadmin->refresh();
}
if (! $admin->hasRole('admin')) {
    app(PengelolaAkun::class)->tetapkanPeran($superadmin, $admin, 'admin');
}

echo json_encode([
    'admin_biasa' => $admin->fresh()->email,
    'pelajaran_id' => $pelajaran->id,
    'artikel_id' => $artikel->id,
    'gambar' => $urls,
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
