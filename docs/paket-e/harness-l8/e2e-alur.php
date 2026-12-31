<?php

// Bukti perilaku L-8 email: ALUR PENUH pada DB lokal uji, tanpa jalan pintas. Hanya untuk developer, BUKAN produksi, tidak ikut deploy.
// Dijalankan lewat e2e-alur.sh (yang menyiapkan lingkungan terisolasi dengan `env -i`, DB uji, dan storage sementara); lihat README.
//
// Yang NYATA (kode repo, jaringan lokal): rute webhook Midtrans bertanda tangan sah -> CheckoutService (pelunasan sungguhan) -> pembuat
// outbox -> perintah `fms:send-outbox` dan `fms:send-receipt-email` sebagai PROSES artisan terpisah -> FmsClient (FMS1-HMAC) ke FMS tiruan
// di server `php -S` lokal (e2e-fms-tiruan.php, yang memeriksa tanda tangan dengan implementasi sendiri) -> Mailer SMTP sungguhan ke
// penangkap lokal (e2e-smtp-sink.py). MySQL/MariaDB sungguhan.
// Yang DIPALSUKAN: jawaban API status Midtrans (Http::fake hanya untuk api.sandbox.midtrans.com; jaringan luar tidak ada) dan JAM:
// "menit ke-16" disimulasikan dengan menggeser created_at dan next_attempt_at baris uji ke masa lalu lewat SQL (tidak ada jam palsu di
// proses cron; tenggat dihitung dari created_at, lihat docs/paket-fms/L8-EMAIL-KONFIRMASI-KWITANSI.md bagian 5).
//
// Keluaran: transkrip teks (LULUS atau GAGAL per asersi); kode keluar 1 bila ada yang gagal. Tidak mencetak nama pembeli, alamat email di
// luar @example.test, kata sandi, rahasia FMS, atau isi PDF. Pembeli contoh: @example.test.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Category;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

// ----------------------------------------------------------------------------------------------------------------- pagar

// Galat tak terduga di harness = GAGAL keras (kode keluar 2), bukan keluaran tanpa kode keluar. Hanya kelas, pesan, dan baris yang dicetak.
set_exception_handler(function (Throwable $e) {
    fwrite(STDOUT, "\n  [GAGAL] galat tak terduga di harness: ".get_class($e).': '.$e->getMessage().' ('.basename($e->getFile()).':'.$e->getLine().")\n");
    exit(2);
});

$gagal = 0;
$lulus = 0;

function cek(string $label, bool $ok, string $rincian = ''): void
{
    global $gagal, $lulus;
    $ok ? $lulus++ : $gagal++;
    echo ($ok ? '  [LULUS] ' : '  [GAGAL] ').$label.($rincian !== '' ? "  ({$rincian})" : '')."\n";
}

function judul(string $teks): void
{
    echo "\n== {$teks} ==\n";
}

function info(string $teks): void
{
    echo "  {$teks}\n";
}

function berhenti(string $alasan): never
{
    fwrite(STDERR, "ditolak: {$alasan}\n");
    exit(1);
}

$db = (string) config('database.connections.'.config('database.default').'.database');
$dbHost = (string) config('database.connections.'.config('database.default').'.host');
$fmsUrl = (string) config('fms.connections.produksi.url');
$state = rtrim((string) getenv('E2E_STATE'), '/');
$portFms = (int) (getenv('E2E_FMS_PORT') ?: 8287);
$portSmtp = (int) (getenv('E2E_SMTP_PORT') ?: 8289);

if (app()->environment('production')) {
    berhenti('APP_ENV=production.');
}
if (! preg_match('/l8_|test/i', $db) || ! in_array($dbHost, ['127.0.0.1', 'localhost'], true)) {
    berhenti("nama DB '{$db}' harus memuat 'l8_' atau 'test' dan host harus lokal (DB ini DIKOSONGKAN dengan migrate:fresh).");
}
if ($state === '' || ! is_dir($state) || getenv('E2E_FMS_KEY_ID') === false || getenv('E2E_FMS_SECRET') === false) {
    berhenti('E2E_STATE, E2E_FMS_KEY_ID, E2E_FMS_SECRET harus diisi (gunakan e2e-alur.sh).');
}
if (config('mail.default') !== 'smtp' || ! in_array((string) config('mail.mailers.smtp.host'), ['127.0.0.1', 'localhost'], true) || (int) config('mail.mailers.smtp.port') !== $portSmtp) {
    berhenti("MAIL_MAILER harus smtp ke 127.0.0.1:{$portSmtp} (penangkap lokal); mailer log/array ditolak jalur kwitansi (MAILER_TIDAK_NYATA).");
}
if (parse_url($fmsUrl, PHP_URL_HOST) !== '127.0.0.1' || (int) parse_url($fmsUrl, PHP_URL_PORT) !== $portFms) {
    berhenti("FMS_PRODUKSI_URL harus menunjuk ke FMS tiruan di 127.0.0.1:{$portFms}.");
}
if (! config('services.fms_receipt_email.enabled') || ! config('fms.sync_enabled')) {
    berhenti('FMS_RECEIPT_EMAIL_ENABLED dan FMS_SYNC_ENABLED harus true di lingkungan uji ini.');
}

// ----------------------------------------------------------------------------------------------------------------- layanan

$anak = [];

/** Mulai proses latar TANPA shell (array perintah); PID dicatat supaya hanya yang kita mulai yang dihentikan. */
function mulai(string $nama, array $perintah, string $log): void
{
    global $anak, $state;
    $proses = proc_open($perintah, [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipa, getcwd(), getenv());
    if (! is_resource($proses)) {
        berhenti("gagal memulai {$nama}.");
    }
    $anak[$nama] = $proses;
}

function tunggu(int $port): void
{
    for ($i = 0; $i < 50; $i++) {
        $s = @fsockopen('127.0.0.1', $port, $e, $m, 0.2);
        if ($s !== false) {
            fclose($s);

            return;
        }
        usleep(100000);
    }
    berhenti("layanan di port {$port} tidak menyala.");
}

register_shutdown_function(function () use (&$anak) {
    foreach ($anak as $proses) {
        if (is_resource($proses)) {
            proc_terminate($proses, 15);
            proc_close($proses);
        }
    }
});

foreach ([$portFms, $portSmtp] as $port) {
    if (@fsockopen('127.0.0.1', $port, $e, $m, 0.2) !== false) {
        berhenti("port {$port} sudah dipakai proses lain (ubah E2E_FMS_PORT atau E2E_SMTP_PORT).");
    }
}

file_put_contents($state.'/mode', 'ok');
$kotak = $state.'/kotak-masuk';
mkdir($kotak, 0777, true);
mulai('penangkap SMTP', ['python3', '-I', getcwd().'/docs/paket-e/harness-l8/e2e-smtp-sink.py', (string) $portSmtp, $kotak], $state.'/smtp.log');
mulai('FMS tiruan', [PHP_BINARY, '-S', "127.0.0.1:{$portFms}", getcwd().'/docs/paket-e/harness-l8/e2e-fms-tiruan.php'], $state.'/fms.log');
tunggu($portSmtp);
tunggu($portFms);

// ----------------------------------------------------------------------------------------------------------------- pembantu

function fmsMode(string $mode): void
{
    global $state;
    file_put_contents($state.'/mode', $mode);
    info("FMS tiruan: mode '{$mode}'");
}

/** Jalankan perintah artisan sebagai PROSES terpisah (seperti cron). @return array{0:int,1:string} */
function artisan(string ...$argumen): array
{
    $proses = proc_open([PHP_BINARY, 'artisan', ...$argumen], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipa, getcwd(), getenv());
    $keluaran = trim(stream_get_contents($pipa[1]).stream_get_contents($pipa[2]));
    $kode = proc_close($proses);

    return [$kode, $keluaran];
}

function cron(string $nama, string ...$argumen): string
{
    [$kode, $keluaran] = artisan($nama, ...$argumen);
    info("\$ php artisan {$nama}".($argumen ? ' '.implode(' ', $argumen) : '')."  -> kode keluar {$kode}".($keluaran !== '' ? ': '.preg_replace('/\s+/', ' ', $keluaran) : ' (tanpa keluaran: tidak ada pekerjaan)'));
    cek("{$nama} selesai tanpa galat", $kode === 0);

    return $keluaran;
}

/** @return list<array<string, mixed>> */
function jsonl(string $berkas): array
{
    if (! is_file($berkas)) {
        return [];
    }

    return array_map(fn ($b) => json_decode($b, true), array_values(array_filter(explode("\n", (string) file_get_contents($berkas)))));
}

/** Email yang sampai ke kotak masuk penangkap untuk satu alamat. @return list<array<string, mixed>> */
function kotakUntuk(string $email): array
{
    global $state;

    return array_values(array_filter(jsonl($state.'/kotak-masuk/index.jsonl'), fn ($m) => in_array($email, $m['kepada'], true)));
}

/** Permintaan ke FMS tiruan, disaring menurut jenis (penjualan atau pdf) dan id transaksi LMS (penjualan: dari badan, tidak tercatat). @return list<array<string, mixed>> */
function ledger(?string $jenis = null, ?int $transaksi = null): array
{
    global $state;

    return array_values(array_filter(jsonl($state.'/ledger.jsonl'), fn ($r) => ($jenis === null || $r['jenis'] === $jenis) && ($transaksi === null || $r['transaksi'] === $transaksi)));
}

function subjekLama(array $email): array
{
    return array_values(array_filter(array_column($email, 'subjek'), fn ($s) => str_starts_with($s, 'Selamat Bergabung') || str_contains($s, 'Bukti Pembayaran')));
}

function barisEmail(Transaction $trx): FmsReceiptEmail
{
    return FmsReceiptEmail::where('transaction_id', $trx->id)->firstOrFail();
}

function rincianBaris(Transaction $trx): string
{
    $b = FmsReceiptEmail::where('transaction_id', $trx->id)->first();
    if ($b === null) {
        return 'tanpa baris email';
    }
    $depan = $b->next_attempt_at === null ? '-' : sprintf('%+d dtk', $b->next_attempt_at->diffInSeconds(now(), false) * -1);

    return sprintf('status=%s attempts=%d last_error=%s next_attempt=%s', $b->status, $b->attempts, $b->last_error ?? '-', $depan);
}

/** Simulasi jam: baris email dianggap dibuat $menit menit lalu dan jadwal berikutnya sudah tiba. */
function geserJam(Transaction $trx, int $menit): void
{
    DB::table('fms_receipt_emails')->where('transaction_id', $trx->id)->update([
        'created_at' => now()->subMinutes($menit),
        'next_attempt_at' => DB::raw('CASE WHEN next_attempt_at IS NULL THEN NULL ELSE '.DB::getPdo()->quote(now()->subSecond()->format('Y-m-d H:i:s')).' END'),
    ]);
    info("jam disimulasikan: baris email digeser ke {$menit} menit sejak lunas (created_at dan next_attempt_at diubah lewat SQL)");
}

// Midtrans palsu (hanya api.sandbox.midtrans.com); permintaan keluar lain yang tersesat dilarang (galat, bukan diam-diam lolos).
$midtrans = [];
$serverKey = (string) config('services.midtrans.server_key');
Http::preventStrayRequests();
Http::fake(['api.sandbox.midtrans.com/*' => function (HttpRequest $request) use (&$midtrans) {
    preg_match('#/v2/(.+)/status$#', $request->url(), $m);
    $id = urldecode($m[1] ?? '');

    return isset($midtrans[$id]) ? Http::response($midtrans[$id], 200) : Http::response(['status_code' => '404'], 404);
}]);

/** Webhook Midtrans bertanda tangan sah lewat kernel HTTP sungguhan (rute, middleware, pengendali). @return array{0:int,1:array} */
function webhook(Transaction $trx, int $nominal): array
{
    global $serverKey;
    $gross = number_format($nominal, 2, '.', '');
    $payload = [
        'order_id' => $trx->code, 'status_code' => '200', 'gross_amount' => $gross, 'transaction_status' => 'settlement', 'payment_type' => 'bank_transfer',
        'signature_key' => hash('sha512', $trx->code.'200'.$gross.$serverKey),
    ];
    $kernel = app(HttpKernel::class);
    $request = Request::create('https://lms.contoh.test/api/midtrans/callback', 'POST', $payload, [], [], ['HTTP_ACCEPT' => 'application/json']);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return [$response->getStatusCode(), json_decode((string) $response->getContent(), true) ?: []];
}

// ----------------------------------------------------------------------------------------------------------------- data

judul('L-8 email: bukti perilaku alur penuh (lokal)');
info('PHP '.PHP_VERSION.', Laravel '.app()->version().', DB '.DB::selectOne('select version() as v')->v.', APP_ENV='.app()->environment());
info("FMS tiruan 127.0.0.1:{$portFms} (tanda tangan FMS1-HMAC diperiksa tiruan itu sendiri), penangkap SMTP 127.0.0.1:{$portSmtp}, Midtrans: jawaban API status dipalsukan");
info('sakelar FMS_RECEIPT_EMAIL_ENABLED=true, target kwitansi=produksi, batas tunggu PDF bawaan 900 dtk (15 menit), mailer smtp');

Artisan::call('migrate:fresh', ['--force' => true]);
info('DB dikosongkan dan dimigrasi ulang (migrate:fresh), tabel fms_receipt_emails ada: '.(Illuminate\Support\Facades\Schema::hasTable('fms_receipt_emails') ? 'ya' : 'TIDAK'));

app(PermissionRegistrar::class)->forgetCachedPermissions();
foreach (['admin', 'instructor', 'student'] as $peran) {
    Role::findOrCreate($peran, 'web');
}
$sandi = (string) (getenv('SANDI_UJI') ?: bin2hex(random_bytes(12)));
$akun = function (string $email, string $nama, string $peran) use ($sandi): User {
    $user = User::firstOrNew(['email' => $email]);
    $user->forceFill(['name' => $nama, 'password' => Hash::make($sandi), 'email_verified_at' => now()])->save();
    $user->syncRoles([$peran]);

    return $user;
};
$instruktur = $akun('instruktur@example.test', 'Instruktur Contoh', 'instructor');
$kategori = Category::firstOrCreate(['slug' => 'e2e-l8'], ['name' => 'E2E L-8']);
$kelas = function (string $slug, string $judul, int $harga, string $kode) use ($kategori, $instruktur): Course {
    return Course::firstOrCreate(['slug' => $slug], [
        'title' => $judul, 'description' => 'Kelas contoh bukti perilaku L-8.', 'price' => $harga, 'status' => 'published',
        'category_id' => $kategori->id, 'instructor_id' => $instruktur->id, 'access_duration_days' => 365, 'fms_product_code' => $kode,
    ]);
};
$kelasPajak = $kelas('dasar-akuntansi-pajak', 'Dasar Akuntansi Pajak', 150000, 'EL-E2E-PAJAK');
$kelasMahal = $kelas('program-intensif-manajer', 'Program Intensif Manajer', 6000000, 'EL-E2E-MAHAL');

/** Pembeli baru + transaksi pending (checkout tanpa Snap: jaringan Midtrans tidak ada) lalu dibayar lewat webhook sungguhan. */
function bayar(User $pembeli, Course $kelas, int $nominal): Transaction
{
    global $midtrans;
    $trx = Transaction::create([
        'user_id' => $pembeli->id, 'course_id' => $kelas->id, 'code' => Transaction::generateCode('TRX'),
        'original_amount' => $nominal, 'amount' => $nominal, 'discount_amount' => 0, 'status' => 'pending', 'snap_token' => 'tok-e2e',
    ]);
    $midtrans[$trx->code] = [
        'status_code' => '200', 'transaction_id' => 'mid-'.substr(md5($trx->code), 0, 8), 'order_id' => $trx->code,
        'gross_amount' => number_format($nominal, 2, '.', ''), 'payment_type' => 'bank_transfer', 'transaction_status' => 'settlement', 'fraud_status' => 'accept',
    ];
    [$status, $isi] = webhook($trx, $nominal);
    cek("webhook Midtrans pertama dijawab 200 dan transaksi lunas ({$trx->code})", $status === 200 && ($isi['result'] ?? null) === 'paid', "HTTP {$status}, result=".($isi['result'] ?? '?'));

    return $trx->fresh();
}

function jumlahNotifikasi(User $u): int
{
    return DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $u->id)->count();
}

function aksesAktif(User $u, Course $k): bool
{
    return Enrollment::where('user_id', $u->id)->where('course_id', $k->id)->where('status', 'active')->exists();
}

/** Lampiran terkirim diperiksa: PDF sah menurut pdfinfo, byte sama dengan yang dilayani FMS tiruan. */
function periksaLampiran(array $email, Transaction $trx, string $nomor, string $label): void
{
    global $state;
    $l = $email['lampiran'] ?? [];
    cek("{$label}: tepat satu lampiran application/pdf bernama Kwitansi-{$nomor}.pdf", count($l) === 1 && $l[0]['tipe'] === 'application/pdf' && $l[0]['nama'] === "Kwitansi-{$nomor}.pdf");
    if (count($l) !== 1) {
        return;
    }
    cek("{$label}: lampiran terdekode diawali %PDF- dan berakhir %%EOF", $l[0]['awalan_pdf'] && $l[0]['akhiran_eof'], $l[0]['ukuran'].' byte');
    $dilayani = array_values(array_filter(array_column(array_filter(ledger('pdf', $trx->id), fn ($r) => $r['status'] === 200), 'pdf_sha256')));
    cek("{$label}: byte lampiran sama persis dengan PDF yang dilayani FMS tiruan (sha256)", $dilayani !== [] && in_array($l[0]['sha256'], $dilayani, true));
    $info = [];
    @exec('pdfinfo '.escapeshellarg($state.'/kotak-masuk/'.$l[0]['berkas']).' 2>&1', $info, $kode);
    if ($kode === 0 || $info !== []) {
        $halaman = '';
        foreach ($info as $b) {
            if (str_starts_with($b, 'Pages:')) {
                $halaman = trim(substr($b, 6));
            }
        }
        cek("{$label}: pdfinfo (poppler) membuka PDF", $kode === 0 && $halaman === '1', "halaman={$halaman}");
    }
}

// ================================================================================================================ S1

judul('S1. Pembelian lunas biasa: satu email L-8 dengan PDF, dua email lama tidak terkirim');
fmsMode('ok');
$p1 = $akun('rina.s1@example.test', 'Rina Contoh S1', 'student');
$t1 = bayar($p1, $kelasPajak, 150000);
cek('akses kelas terbuka saat lunas (enrollment aktif)', aksesAktif($p1, $kelasPajak));
cek('notifikasi dalam aplikasi dibuat saat lunas (Bukti Pembayaran dan Selamat Bergabung)', jumlahNotifikasi($p1) === 2, 'jumlah='.jumlahNotifikasi($p1));
cek('belum ada email apa pun ke pembeli saat lunas', kotakUntuk($p1->email) === []);
cek('satu baris fms_receipt_emails berstatus menunggu', barisEmail($t1)->status === 'menunggu', rincianBaris($t1));

[$status2, $isi2] = webhook($t1, 150000);
cek('webhook Midtrans DUA KALI: jawaban kedua 200 already_paid, tetap satu baris email', $status2 === 200 && ($isi2['result'] ?? null) === 'already_paid' && FmsReceiptEmail::where('transaction_id', $t1->id)->count() === 1, 'result='.($isi2['result'] ?? '?'));
cek('webhook kedua tidak menggandakan notifikasi dalam aplikasi', jumlahNotifikasi($p1) === 2);

cron('fms:send-outbox');
$sale1 = FmsOutbox::where('transaction_id', $t1->id)->where('kind', 'sale')->firstOrFail();
cek('outbox penjualan terkirim ke FMS tiruan dan bernomor kwitansi', $sale1->status === 'terkirim' && $sale1->receipt_number !== null, 'status='.$sale1->status);
$nomor1 = (string) $sale1->receipt_number;
cron('fms:send-receipt-email');

$m1 = kotakUntuk($p1->email);
cek('pembeli menerima TEPAT SATU email', count($m1) === 1, 'jumlah='.count($m1));
cek('subjek: Pendaftaran terkonfirmasi – Dasar Akuntansi Pajak', ($m1[0]['subjek'] ?? '') === 'Pendaftaran terkonfirmasi – Dasar Akuntansi Pajak', $m1[0]['subjek'] ?? '-');
cek('dua email lama (Selamat Bergabung, Bukti Pembayaran) TIDAK terkirim', subjekLama($m1) === []);
cek('email memuat bagian teks dan HTML', ($m1[0]['ada_teks'] ?? false) && ($m1[0]['ada_html'] ?? false));
cek('teks memuat kalimat lampiran persis dan nomor kwitansi FMS', str_contains($m1[0]['teks'] ?? '', 'Kwitansi resmi terlampir dalam format PDF. Mohon simpan sebagai bukti pembayaran.') && str_contains($m1[0]['teks'] ?? '', $nomor1), "nomor={$nomor1}");
periksaLampiran($m1[0] ?? [], $t1, $nomor1, 'S1');
cek('baris email: terkirim, bernomor kwitansi, tanpa kode galat', barisEmail($t1)->status === 'terkirim' && barisEmail($t1)->receipt_number === $nomor1 && barisEmail($t1)->last_error === null, rincianBaris($t1));
cek('FMS tiruan: tepat satu POST penjualan dan satu GET PDF, semua bertanda tangan FMS1-HMAC sah', count(ledger('penjualan')) === 1 && count(ledger('pdf', $t1->id)) === 1 && ! in_array(false, array_column(array_merge(ledger('penjualan'), ledger('pdf', $t1->id)), 'tanda_tangan_sah'), true));
$perFms1 = array_merge(ledger('penjualan'), ledger('pdf', $t1->id));
cek('POST memakai Idempotency-Key lms-tx:<id>; GET PDF tanpa Idempotency-Key (GET tidak menulis)', count($perFms1) === 2 && $perFms1[0]['idempotency_key'] === 'lms-tx:'.$t1->id && $perFms1[1]['idempotency_key'] === null, (string) ($perFms1[0]['idempotency_key'] ?? '-'));

cron('fms:send-receipt-email');
cron('fms:send-outbox');
webhook($t1, 150000);
cron('fms:send-receipt-email');
cek('diulang (cron berkali-kali, webhook ketiga): tetap SATU email dan satu GET PDF', count(kotakUntuk($p1->email)) === 1 && count(ledger('pdf', $t1->id)) === 1);

// ================================================================================================================ S2

judul('S2. FMS menjawab 404 untuk PDF lebih dari 15 menit: konfirmasi tanpa lampiran, lalu kwitansi susulan');
fmsMode('pdf404');
$p2 = $akun('bagas.s2@example.test', 'Bagas Contoh S2', 'student');
$t2 = bayar($p2, $kelasPajak, 150000);
cron('fms:send-outbox');
$sale2 = FmsOutbox::where('transaction_id', $t2->id)->where('kind', 'sale')->firstOrFail();
$nomor2 = (string) $sale2->receipt_number;
cek('outbox terkirim dan bernomor (POST sehat, hanya PDF yang 404)', $sale2->status === 'terkirim' && $nomor2 !== '', "nomor={$nomor2}");

cron('fms:send-receipt-email');
$b = barisEmail($t2);
cek('PDF 404: baris tetap menunggu dengan backoff, kode galat FMS_404_BELUM_ADA, tanpa email', $b->status === 'menunggu' && $b->last_error === 'FMS_404_BELUM_ADA' && $b->attempts === 1 && kotakUntuk($p2->email) === [], rincianBaris($t2));

geserJam($t2, 14);
cron('fms:send-receipt-email');
cek('menit ke-14 (sebelum tenggat): masih 404, masih tanpa email', barisEmail($t2)->status === 'menunggu' && kotakUntuk($p2->email) === [], rincianBaris($t2));

geserJam($t2, 16);
cron('fms:send-receipt-email');
$m2 = kotakUntuk($p2->email);
cek('menit ke-16: terkirim SATU email konfirmasi TANPA lampiran', count($m2) === 1 && ($m2[0]['lampiran'] ?? null) === [], 'jumlah='.count($m2));
cek('subjek konfirmasi sama dan teks: "Kwitansi resmi akan kami kirim dalam email terpisah."', ($m2[0]['subjek'] ?? '') === 'Pendaftaran terkonfirmasi – Dasar Akuntansi Pajak' && str_contains($m2[0]['teks'] ?? '', 'Kwitansi resmi akan kami kirim dalam email terpisah.'));
cek('nomor kwitansi pada email tanpa lampiran = "Menyusul, tertera pada kwitansi resmi"', str_contains($m2[0]['teks'] ?? '', 'Menyusul, tertera pada kwitansi resmi'));
cek('baris: konfirmasi_terkirim, penanda konfirmasi terisi, penanda kwitansi kosong', barisEmail($t2)->status === 'konfirmasi_terkirim' && barisEmail($t2)->confirmation_sent_at !== null && barisEmail($t2)->receipt_sent_at === null, rincianBaris($t2));

cron('fms:send-receipt-email');
cek('cron berikutnya (jadwal susulan belum tiba): tidak ada email ganda', count(kotakUntuk($p2->email)) === 1);

fmsMode('ok');
geserJam($t2, 20);
cron('fms:send-receipt-email');
$m2 = kotakUntuk($p2->email);
cek('FMS pulih: email KEDUA = kwitansi susulan', count($m2) === 2 && ($m2[1]['subjek'] ?? '') === "Kwitansi {$nomor2} – Dasar Akuntansi Pajak", $m2[1]['subjek'] ?? '-');
periksaLampiran($m2[1] ?? [], $t2, $nomor2, 'S2');
cek('baris: terkirim, bernomor kwitansi, kode galat dibersihkan', barisEmail($t2)->status === 'terkirim' && barisEmail($t2)->receipt_number === $nomor2 && barisEmail($t2)->last_error === null, rincianBaris($t2));
cron('fms:send-receipt-email');
geserJam($t2, 30);
cron('fms:send-receipt-email');
cek('diulang: tetap dua email (satu konfirmasi, satu kwitansi), tanpa email lama', count(kotakUntuk($p2->email)) === 2 && subjekLama(kotakUntuk($p2->email)) === []);
$get2 = ledger('pdf', $t2->id);
cek('FMS tiruan menjawab GET PDF transaksi ini: tiga kali 404 (menit 0, 14, 16) lalu satu kali 200', array_column($get2, 'status') === [404, 404, 404, 200], implode(',', array_column($get2, 'status')));

// ================================================================================================================ S3

judul('S3. FMS mati penuh 20 menit (POST dan GET 503): konfirmasi tanpa lampiran di menit ke-16, kwitansi menyusul setelah FMS hidup');
fmsMode('mati');
$p3 = $akun('siti.s3@example.test', 'Siti Contoh S3', 'student');
$t3 = bayar($p3, $kelasPajak, 150000);
cron('fms:send-outbox');
$sale3 = FmsOutbox::where('transaction_id', $t3->id)->where('kind', 'sale')->firstOrFail();
cek('outbox belum terkirim (FMS mati: POST dijawab 503), dijadwalkan ulang oleh pengirim outbox', $sale3->status === 'menunggu' && $sale3->receipt_number === null && (int) $sale3->attempts === 1 && $sale3->next_attempt_at !== null && $sale3->next_attempt_at->isFuture() && array_column(ledger('penjualan'), 'status')[count(ledger('penjualan')) - 1] === 503, sprintf('status=%s attempts=%d', $sale3->status, $sale3->attempts));
cron('fms:send-receipt-email');
cek('sebelum tenggat: tidak ada email dan tidak ada permintaan GET PDF (belum ada nomor kwitansi)', kotakUntuk($p3->email) === [] && ledger('pdf', $t3->id) === [], rincianBaris($t3));
geserJam($t3, 16);
cron('fms:send-receipt-email');
$m3 = kotakUntuk($p3->email);
cek('menit ke-16: satu email konfirmasi tanpa lampiran, walau FMS masih mati', count($m3) === 1 && ($m3[0]['lampiran'] ?? null) === [] && str_contains($m3[0]['teks'] ?? '', 'Kwitansi resmi akan kami kirim dalam email terpisah.'), rincianBaris($t3));
cek('akses kelas tidak pernah tertunda: enrollment aktif sejak lunas', aksesAktif($p3, $kelasPajak));

fmsMode('ok');
DB::table('fms_outbox')->where('id', $sale3->id)->update(['next_attempt_at' => now()->subSecond()]);
info('jam disimulasikan: jadwal coba ulang pengirim outbox digeser ke masa lalu (backoff 1/5/30 menit pengirim outbox)');
cron('fms:send-outbox');
$sale3 = $sale3->fresh();
cek('FMS pulih: outbox terkirim dan bernomor kwitansi', $sale3->status === 'terkirim' && $sale3->receipt_number !== null, 'status='.$sale3->status);
$nomor3 = (string) $sale3->receipt_number;
geserJam($t3, 20);
cron('fms:send-receipt-email');
$m3 = kotakUntuk($p3->email);
cek('email KEDUA = kwitansi susulan dengan PDF', count($m3) === 2 && ($m3[1]['subjek'] ?? '') === "Kwitansi {$nomor3} – Dasar Akuntansi Pajak", $m3[1]['subjek'] ?? '-');
periksaLampiran($m3[1] ?? [], $t3, $nomor3, 'S3');
cek('baris terkirim; total dua email, tanpa email lama', barisEmail($t3)->status === 'terkirim' && count($m3) === 2 && subjekLama($m3) === [], rincianBaris($t3));

// ================================================================================================================ S4

judul('S4. Transaksi di atas Rp 5.000.000: email lama terkirim, baris L-8 dilewati');
fmsMode('ok');
$p4 = $akun('dewi.s4@example.test', 'Dewi Contoh S4', 'student');
$t4 = bayar($p4, $kelasMahal, 6000000);
$m4 = kotakUntuk($p4->email);
cek('dua email lama terkirim saat lunas (Selamat Bergabung dan Bukti Pembayaran)', count($m4) === 2 && count(subjekLama($m4)) === 2, implode(' | ', array_column($m4, 'subjek')));
cek('tidak ada email L-8 (Pendaftaran terkonfirmasi) untuk pembeli ini', ! in_array(true, array_map(fn ($m) => str_starts_with($m['subjek'], 'Pendaftaran terkonfirmasi'), $m4), true));
cek('baris L-8: dilewati dengan kode DILEWATI_OUTBOX_OVER_LIMIT', barisEmail($t4)->status === 'dilewati' && barisEmail($t4)->last_error === 'DILEWATI_OUTBOX_OVER_LIMIT', rincianBaris($t4));
cron('fms:send-receipt-email');
cek('cron kwitansi tidak menambah email untuk transaksi ini', count(kotakUntuk($p4->email)) === 2);

// ================================================================================================================ S5

judul('S5. Dua proses cron berjalan serentak pada baris yang sama: tetap satu email');
$p5 = $akun('agus.s5@example.test', 'Agus Contoh S5', 'student');
$t5 = bayar($p5, $kelasPajak, 150000);
cron('fms:send-outbox');
$arg = [PHP_BINARY, 'artisan', 'fms:send-receipt-email'];
$desk = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$a = proc_open($arg, $desk, $pa, getcwd(), getenv());
$bb = proc_open($arg, $desk, $pb, getcwd(), getenv());
$keluaranA = trim(stream_get_contents($pa[1]).stream_get_contents($pa[2]));
$keluaranB = trim(stream_get_contents($pb[1]).stream_get_contents($pb[2]));
proc_close($a);
proc_close($bb);
info('proses A: '.preg_replace('/\s+/', ' ', $keluaranA ?: '(tanpa keluaran)'));
info('proses B: '.preg_replace('/\s+/', ' ', $keluaranB ?: '(tanpa keluaran)'));
cek('dua proses serentak: pembeli menerima TEPAT SATU email dengan satu lampiran PDF', count(kotakUntuk($p5->email)) === 1 && count(kotakUntuk($p5->email)[0]['lampiran']) === 1, 'jumlah='.count(kotakUntuk($p5->email)));
cek('baris terkirim dan hanya satu GET PDF ke FMS tiruan', barisEmail($t5)->status === 'terkirim' && count(ledger('pdf', $t5->id)) === 1, rincianBaris($t5));

// ================================================================================================================ S6

judul('S6. Sakelar FMS_RECEIPT_EMAIL_ENABLED mati: perilaku persis seperti sebelum paket (dua email lama, tanpa baris, tanpa permintaan FMS)');
$baris0 = FmsReceiptEmail::count();
$fms0 = count(ledger());
$pdf0 = count(ledger('pdf'));
config(['services.fms_receipt_email.enabled' => false]);
info('sakelar dimatikan pada proses webhook ini (config); proses cron di bawah tetap memakai lingkungan yang menyala, jadi sekaligus membuktikan cron tidak menyentuh transaksi tanpa baris');
$p6 = $akun('hadi.s6@example.test', 'Hadi Contoh S6', 'student');
$t6 = bayar($p6, $kelasPajak, 150000);
config(['services.fms_receipt_email.enabled' => true]);
$m6 = kotakUntuk($p6->email);
cek('dua email lama terkirim saat lunas', count($m6) === 2 && count(subjekLama($m6)) === 2, implode(' | ', array_column($m6, 'subjek')));
cek('tidak ada baris fms_receipt_emails untuk transaksi ini (nol penulisan tambahan)', FmsReceiptEmail::where('transaction_id', $t6->id)->count() === 0 && FmsReceiptEmail::count() === $baris0);
cron('fms:send-outbox');
cron('fms:send-receipt-email');
cek('cron tidak menambah email maupun permintaan GET PDF untuk transaksi ini', count(kotakUntuk($p6->email)) === 2 && ledger('pdf', $t6->id) === [] && count(ledger('pdf')) === $pdf0, 'permintaan FMS sebelum S6='.$fms0.', sesudah='.count(ledger()).' (selisih hanya POST outbox milik pengirim penjualan; GET PDF tidak bertambah)');

// ================================================================================================================ privasi

judul('Privasi dan penyimpanan: PDF dan data pembeli tidak tertulis di mana pun selain kotak masuk uji');
$storage = rtrim(storage_path(), '/');
$cemar = [];
$pembeliTeks = ['rina.s1@example.test', 'bagas.s2@example.test', 'siti.s3@example.test', 'dewi.s4@example.test', 'agus.s5@example.test', 'hadi.s6@example.test', 'Rina Contoh', 'Bagas Contoh', 'Siti Contoh', 'Dewi Contoh', 'Agus Contoh', 'Hadi Contoh'];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($storage, FilesystemIterator::SKIP_DOTS)) as $berkas) {
    if (! $berkas->isFile() || str_contains($berkas->getPathname(), '/framework/views/')) {
        continue;
    }
    $isi = (string) file_get_contents($berkas->getPathname());
    foreach (['%PDF-', 'JVBERi0', 'KWITANSI TIRUAN'] as $penanda) {
        if (str_contains($isi, $penanda)) {
            $cemar[] = basename($berkas->getPathname()).' memuat PDF';
        }
    }
}
cek('storage aplikasi (log, cache, berkas): tidak ada isi PDF (%PDF-, base64 JVBERi0, teks kwitansi)', $cemar === [], $cemar === [] ? 'dipindai '.iterator_count(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($storage, FilesystemIterator::SKIP_DOTS))).' berkas' : implode('; ', $cemar));
$log = '';
foreach (glob($storage.'/logs/*.log') ?: [] as $berkasLog) {
    $log .= (string) file_get_contents($berkasLog);
}
$bocor = array_values(array_filter(array_merge($pembeliTeks, [(string) getenv('E2E_FMS_SECRET'), (string) getenv('E2E_FMS_KEY_ID'), $sandi]), fn ($s) => $s !== '' && str_contains($log, $s)));
cek('log aplikasi: tanpa nama pembeli, email pembeli, rahasia atau Key ID FMS, kata sandi', $bocor === [], 'bagian yang bocor='.count($bocor));
$barisLog = preg_match_all('/fms\.receipt_email_(sent|failed|skipped)/', $log);
info("log aplikasi memuat {$barisLog} baris kunci tetap fms.receipt_email_* (id dan kode saja); semuanya:");
foreach (explode("\n", $log) as $baris) {
    if (preg_match('/^\[[^\]]+\] \w+\.(\w+): (fms\.receipt_email_\w+ \{.*\})/', $baris, $m) === 1) {
        info('  '.$m[1].' '.$m[2]);
    }
}
cek('tabel jobs dan failed_jobs kosong (PDF tidak pernah masuk antrean)', DB::table('jobs')->count() === 0 && DB::table('failed_jobs')->count() === 0);
$kolom = array_column(DB::select('show columns from fms_receipt_emails'), 'Field');
cek('tabel fms_receipt_emails tidak punya kolom nama, email, atau isi PDF', array_intersect($kolom, ['name', 'nama', 'email', 'pdf', 'user_id']) === [], implode(',', $kolom));
$kode = DB::table('fms_receipt_emails')->whereNotNull('last_error')->pluck('last_error')->all();
cek('last_error hanya berisi kode dari daftar tertutup (huruf besar, angka, garis bawah)', array_filter($kode, fn ($k) => preg_match('/^[A-Z0-9_]+$/', $k) !== 1) === [], $kode === [] ? 'semua kosong' : implode(',', $kode));
cek('satu transaksi paling banyak satu baris email dan satu email L-8 per jenis', DB::table('fms_receipt_emails')->count() === 5 && DB::table('fms_receipt_emails')->select('transaction_id')->groupBy('transaction_id')->havingRaw('count(*) > 1')->count() === 0);

judul('Rekap kotak masuk penangkap (subjek dan lampiran; tanpa isi)');
foreach (jsonl($state.'/kotak-masuk/index.jsonl') as $m) {
    $l = array_map(fn ($x) => $x['nama'].' '.$x['ukuran'].' byte', $m['lampiran']);
    info(sprintf('#%d kepada %s | %s | lampiran: %s', $m['no'], $m['kepada'][0] ?? '-', $m['subjek'], $l ? implode(', ', $l) : '-'));
}
$perFms = ledger();
info(sprintf('permintaan ke FMS tiruan: %d (POST %d, GET %d); tanda tangan sah: %d; ditolak karena tanda tangan: %d', count($perFms), count(array_filter($perFms, fn ($r) => $r['metode'] === 'POST')), count(array_filter($perFms, fn ($r) => $r['metode'] === 'GET')), count(array_filter($perFms, fn ($r) => $r['tanda_tangan_sah'])), count(array_filter($perFms, fn ($r) => ! $r['tanda_tangan_sah']))));
cek('tidak ada permintaan ke FMS tiruan dengan tanda tangan tidak sah', count(array_filter($perFms, fn ($r) => ! $r['tanda_tangan_sah'])) === 0);

judul('Hasil');
echo "  lulus: {$lulus}, gagal: {$gagal}\n";
echo $gagal === 0 ? "  SEMUA ASERSI LULUS\n" : "  ADA ASERSI GAGAL\n";
exit($gagal === 0 ? 0 : 1);
