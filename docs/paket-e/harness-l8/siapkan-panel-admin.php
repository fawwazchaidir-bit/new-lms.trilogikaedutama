<?php

// Seed harness L-8 email (panel admin "Email konfirmasi dan kwitansi" + tombol "Kirim ulang email" di halaman rincian outbox FMS).
// Hanya untuk DB uji lokal, BUKAN produksi. Jalankan dari root repo dengan DB_* mengarah ke DB uji yang sudah di-migrate, SANDI_UJI diisi
// (kata sandi uji BARU, acak; tidak ada kata sandi di repo), dan sakelar FMS menyala di lingkungan yang SAMA dengan server uji:
//
//     SANDI_UJI='<sandi-acak-minimal-12-karakter>' FMS_SYNC_ENABLED=true FMS_SYNC_TARGETS=produksi FMS_SYNC_SEND_TARGETS=produksi \
//     FMS_SYNC_START_AT=2020-01-01T00:00:00+07:00 FMS_PRODUKSI_URL=https://fms-produksi.example.test/api/integration/v1/lms-sales \
//     FMS_PRODUKSI_KEY_ID=fmsk_uji_palsu_000000000001 FMS_PRODUKSI_SECRET=fmss_uji_palsu_rahasia_001 FMS_RECEIPT_EMAIL_ENABLED=true \
//     php docs/paket-e/harness-l8/siapkan-panel-admin.php
//
// Semua nilai FMS palsu (host .example.test): tidak ada permintaan keluar, karena yang diperiksa hanya halaman admin dan tombol yang MENJADWALKAN.
// Menolak jalan bila APP_ENV=production atau nama DB tidak memuat "l8_" atau "test". Idempoten: pengguna dicari lewat email, transaksi dibuat
// ulang tiap jalan (kode transaksi acak), jadi peta lama basi. Menulis peta (akun, id baris outbox per skenario) ke $PETA (bawaan:
// <tmp>/harness-l8-panel.json) yang dibaca panel-admin.cjs.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Category;
use App\Models\Course;
use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

$db = (string) config('database.connections.'.config('database.default').'.database');
if (app()->environment('production') || ! preg_match('/l8_|test/i', $db)) {
    fwrite(STDERR, "ditolak: APP_ENV=production atau nama DB '{$db}' tidak memuat 'l8_'/'test'.\n");
    exit(1);
}

$sandi = (string) getenv('SANDI_UJI');
if (strlen($sandi) < 12) {
    fwrite(STDERR, "SANDI_UJI kosong atau kurang dari 12 karakter (kata sandi uji acak, isi lewat lingkungan).\n");
    exit(1);
}

if (! config('services.fms_receipt_email.enabled') || ! config('fms.sync_enabled')) {
    fwrite(STDERR, "FMS_RECEIPT_EMAIL_ENABLED dan FMS_SYNC_ENABLED harus true di lingkungan ini (lihat komentar di atas).\n");
    exit(1);
}

app(PermissionRegistrar::class)->forgetCachedPermissions();
foreach (['admin', 'instructor', 'student'] as $role) {
    Role::findOrCreate($role, 'web');
}

$akun = function (string $email, string $nama, string $peran) use ($sandi): User {
    $user = User::firstOrNew(['email' => $email]);
    $user->forceFill(['name' => $nama, 'password' => Hash::make($sandi), 'email_verified_at' => now()])->save();
    $user->syncRoles([$peran]);

    return $user;
};

$admin = $akun('admin@contoh.test', 'Admin Uji L8', 'admin');
$instruktur = $akun('instruktur@contoh.test', 'Instruktur Uji L8', 'instructor');
$peserta = $akun('peserta@contoh.test', 'Peserta Uji L8', 'student');
$pembeli = $akun('zulkarnain-rahasia@contoh.test', 'Zulkarnain Sangat Rahasia', 'student');

$kategori = Category::firstOrCreate(['slug' => 'harness-l8'], ['name' => 'Harness L-8']);
$kursus = Course::firstOrCreate(['slug' => 'kelas-uji-l8'], [
    'title' => 'Kelas Uji Panel Email L8', 'description' => 'Kelas uji harness L-8.', 'price' => 150000, 'status' => 'published',
    'category_id' => $kategori->id, 'instructor_id' => $instruktur->id, 'access_duration_days' => 365, 'fms_product_code' => 'EL-UJI-L8',
]);

/** Transaksi lunas (outbox ditulis observer) dengan nominal tertentu. */
$lunas = function (int $nominal) use ($pembeli, $kursus): Transaction {
    $trx = Transaction::create([
        'user_id' => $pembeli->id, 'course_id' => $kursus->id, 'code' => Transaction::generateCode('TRX'),
        'original_amount' => $nominal, 'amount' => $nominal, 'discount_amount' => 0, 'status' => 'pending', 'snap_token' => 'tok-uji',
    ]);
    $trx->update(['status' => 'paid', 'payment_type' => 'bank_transfer']);

    return $trx->fresh();
};

$outbox = fn (Transaction $trx): FmsOutbox => FmsOutbox::where('transaction_id', $trx->id)->where('target', 'produksi')->where('kind', 'sale')->firstOrFail();

$terkirimDiFms = function (Transaction $trx, string $nomor) use ($outbox): FmsOutbox {
    $baris = $outbox($trx);
    DB::table('fms_outbox')->where('id', $baris->id)->update(['status' => 'terkirim', 'receipt_number' => $nomor, 'sent_at' => now()->subMinutes(10), 'attempts' => 1, 'next_attempt_at' => null]);

    return $baris->fresh();
};

$email = fn (Transaction $trx, array $atribut) => tap(FmsReceiptEmail::where('transaction_id', $trx->id)->first() ?? new FmsReceiptEmail(['transaction_id' => $trx->id]), fn ($b) => $b->forceFill($atribut)->save());

// 1. terkirim: email gabungan sudah keluar (tombol "Kirim ulang email" tersedia).
$t1 = $lunas(150000);
$o1 = $terkirimDiFms($t1, 'KW-LMS-2027-000101');
$email($t1, ['status' => 'terkirim', 'attempts' => 1, 'confirmation_sent_at' => now()->subMinutes(8), 'receipt_sent_at' => now()->subMinutes(8), 'receipt_number' => 'KW-LMS-2027-000101', 'next_attempt_at' => null, 'last_error' => null]);

// 2. gagal: izin baca FMS ditolak (kode galat tampil; kirim ulang tersedia; konfirmasi belum pernah terkirim -> menjadi menunggu).
$t2 = $lunas(150000);
$o2 = $terkirimDiFms($t2, 'KW-LMS-2027-000102');
$email($t2, ['status' => 'gagal', 'attempts' => 6, 'next_attempt_at' => null, 'last_error' => 'FMS_403_IZIN']);

// 3. dilewati: di atas Rp 5.000.000 (email lama dipakai; tanpa tombol).
$t3 = $lunas(6000000);
$o3 = $outbox($t3);
$email($t3, ['status' => 'dilewati', 'attempts' => 0, 'next_attempt_at' => null, 'last_error' => 'DILEWATI_OUTBOX_OVER_LIMIT', 'fallback_sent_at' => now()->subMinutes(5)]);

// 4. tanpa baris email (mis. dilunasi saat sakelar mati): kotak tidak tampil.
$t4 = $lunas(150000);
$o4 = $terkirimDiFms($t4, 'KW-LMS-2027-000104');
FmsReceiptEmail::where('transaction_id', $t4->id)->delete();

$peta = [
    'admin' => ['email' => $admin->email], 'instruktur' => ['email' => $instruktur->email], 'peserta' => ['email' => $peserta->email],
    'pembeli' => ['nama' => $pembeli->name, 'email' => $pembeli->email],
    'outbox' => ['terkirim' => $o1->id, 'gagal' => $o2->id, 'dilewati' => $o3->id, 'tanpa_baris' => $o4->id],
    'transaksi' => ['terkirim' => $t1->id, 'gagal' => $t2->id, 'dilewati' => $t3->id, 'tanpa_baris' => $t4->id],
    'kode' => [$t1->code, $t2->code, $t3->code, $t4->code],
];

$jalur = getenv('PETA') ?: sys_get_temp_dir().'/harness-l8-panel.json';
file_put_contents($jalur, json_encode($peta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo "peta ditulis ke {$jalur}\n";
