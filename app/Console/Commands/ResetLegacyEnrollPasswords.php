<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\QueuedResetPassword;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * L-6. Akun peserta yang dibuat lewat POST /api/v1/enroll sebelum perbaikan c281372 (2026-02-27) menerima password
 * acak yang DIKEMBALIKAN dalam respons API (blok `credentials`) ke web utama. Selama pemilik belum mengganti password,
 * password itu masih berlaku dan pernah lewat di respons/log pihak lain. Perintah ini menghitung akun-akun itu
 * dan, hanya dengan --execute, mengganti password-nya dengan nilai acak baru + mengirim tautan atur-password.
 *
 * Bawaan = DRY-RUN: hanya membaca dan menghitung, tidak mengubah apa pun.
 *
 * Tidak ada kolom penanda "dibuat via enroll" dan "password pernah diganti" di skema, jadi pengenalan memakai bukti tak langsung:
 *  - peran hanya student, dibuat sebelum batas waktu (--before);
 *  - tidak pernah bertransaksi di LMS (peserta yang mendaftar sendiri lalu beli kursus punya transaksi);
 *  - pendaftaran pertamanya dibuat dalam ±--window detik dari saat akun dibuat (API membuat user + enrollment dalam
 *    satu request; orang yang mendaftar sendiri tidak bisa mendaftar kelas dalam hitungan detik);
 *  - "belum pernah diubah" = users.updated_at sama dengan created_at: semua alur ganti password/profil (ganti password,
 *    reset, edit profil, edit admin) memakai Eloquent sehingga menyentuh updated_at. Login/logout tidak (token ingat-saya
 *    ditulis tanpa timestamp). Akun yang updated_at-nya sudah bergeser TIDAK bisa dibuktikan masih berpassword lama:
 *    dilaporkan terpisah dan hanya ikut diproses bila --include-touched diberikan.
 *
 * Akun yang sudah diproses dicatat di tabel legacy_password_resets (di transaksi yang sama dengan penggantian password) dan tidak
 * pernah dipilih lagi: updated_at tidak bisa jadi penanda karena perintah ini sendiri dan pemilik akun menggesernya.
 *
 * Password baru tidak pernah ditampilkan, dicatat, atau disimpan selain sebagai hash; pemilik hanya menerima tautan.
 */
class ResetLegacyEnrollPasswords extends Command
{
    protected $signature = 'lms:reset-legacy-enroll-passwords
        {--execute : Benar-benar ganti password dan kirim email (bawaan: dry-run, hanya menghitung)}
        {--yes : Lewati pertanyaan konfirmasi untuk --execute (wajib bila dijalankan non-interaktif, mis. cron)}
        {--before=2026-02-27 : Hanya akun yang dibuat SEBELUM waktu ini (zona waktu aplikasi). Isi dengan waktu deploy perbaikan c281372 di produksi bila tahu}
        {--window=5 : Toleransi detik antara pembuatan akun dan pendaftaran pertama}
        {--include-touched : Sertakan juga akun yang updated_at-nya sudah bergeser (tidak bisa dipastikan belum ganti password). Akun yang sudah diproses perintah ini tidak pernah diproses ulang}
        {--limit=100 : Maksimal akun yang diproses per jalankan (bertahap; jalankan ulang/cron per jam)}
        {--pause-ms=1000 : Jeda antar email, agar tidak melewati batas kirim SMTP}
        {--exclude-ids= : Daftar id akun (pisahkan koma) yang dilewati, mis. alamat email yang terus gagal}
        {--max-failures=5 : Berhenti bila sekian email gagal berturut-turut (biasanya batas kirim SMTP tercapai)}';

    protected $description = 'Hitung (dry-run) atau reset password akun peserta hasil API enroll sebelum perbaikan kebocoran kredensial';

    /** Kelas hasil klasifikasi satu akun. */
    private const SKIP_DONE = 'sudah_diproses';
    private const SKIP_TRANSACTION = 'transaksi';
    private const SKIP_NOT_ENROLL = 'bukan_enroll';
    private const UNTOUCHED = 'belum_diubah';
    private const TOUCHED = 'tersentuh';

    /** @var list<int> */
    private array $excludeIds = [];

    public function handle(): int
    {
        $execute = (bool) $this->option('execute');

        try {
            $before = Carbon::parse((string) $this->option('before'), config('app.timezone'));
        } catch (\Throwable) {
            $this->error('Nilai --before tidak valid. Contoh: --before=2026-02-27 atau --before="2026-02-27 13:30:00".');

            return self::FAILURE;
        }

        $this->excludeIds = array_values(array_unique(array_filter(array_map('intval', array_filter(array_map('trim', explode(',', (string) $this->option('exclude-ids'))))))));

        if ($execute && ! Schema::hasTable('legacy_password_resets')) {
            $this->error('Tabel legacy_password_resets belum ada: jalankan `php artisan migrate --force` dulu (catatan akun yang sudah diproses).');

            return self::FAILURE;
        }

        $window = max(0, (int) $this->option('window'));
        $limit = max(1, (int) $this->option('limit'));
        $includeTouched = (bool) $this->option('include-touched');

        $this->line($execute ? 'Mode: EXECUTE (password akan diganti dan email dikirim).' : 'Mode: DRY-RUN (tidak ada yang diubah; --execute untuk menjalankan).');
        $this->line('Akun dibuat sebelum '.$before->toDateTimeString().' ('.config('app.timezone').'); jendela pendaftaran pertama ±'.$window.' detik.');

        $report = $this->tally($before, $window);
        $this->renderReport($report);

        $targets = $report[self::UNTOUCHED] + ($includeTouched ? $report[self::TOUCHED] : 0);

        if (! $execute) {
            $this->line("Akan diproses bila --execute: {$targets} akun".($includeTouched ? ' (termasuk yang tersentuh)' : ' (hanya yang pasti belum diubah)').'.');

            return self::SUCCESS;
        }

        if ($targets === 0) {
            $this->info('Tidak ada akun yang perlu diproses.');

            return self::SUCCESS;
        }

        if (! $this->option('yes')) {
            if (! $this->input->isInteractive()) {
                $this->error('Mode non-interaktif butuh --yes untuk --execute.');

                return self::FAILURE;
            }
            if (! $this->confirm("Ganti password dan kirim email ke maksimal {$limit} dari {$targets} akun sekarang?")) {
                $this->warn('Dibatalkan. Tidak ada yang diubah.');

                return self::SUCCESS;
            }
        }

        return $this->runExecute($before, $window, $includeTouched, $limit, max(0, (int) $this->option('pause-ms')), max(1, (int) $this->option('max-failures')));
    }

    /** Akun yang memenuhi syarat dasar: hanya peran student dan dibuat sebelum batas. */
    private function baseQuery(Carbon $before)
    {
        return User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'student'))
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', '!=', 'student'))
            ->where('users.created_at', '<', $before)
            ->when($this->excludeIds, fn ($q) => $q->whereNotIn('users.id', $this->excludeIds));
    }

    /** Kolom bantu untuk klasifikasi: waktu pendaftaran pertama dan ada-tidaknya transaksi. */
    private function withSignals($query)
    {
        $query->withMin('enrollments as first_enrollment_at', 'created_at');

        if (Schema::hasTable('transactions')) {
            $query->addSelect(['has_transaction' => DB::table('transactions')
                ->selectRaw('1')
                ->whereColumn('transactions.user_id', 'users.id')
                ->limit(1)]);
        }

        if (Schema::hasTable('legacy_password_resets')) {
            $query->addSelect(['has_processed' => DB::table('legacy_password_resets')
                ->selectRaw('1')
                ->whereColumn('legacy_password_resets.user_id', 'users.id')
                ->limit(1)]);
        }

        return $query;
    }

    private function classify(User $user, int $window): string
    {
        // Sudah diproses perintah ini: tidak pernah diproses lagi, apa pun yang terjadi pada updated_at sesudahnya.
        if ($user->getAttribute('has_processed')) {
            return self::SKIP_DONE;
        }

        if ($user->getAttribute('has_transaction')) {
            return self::SKIP_TRANSACTION;
        }

        $first = $user->getAttribute('first_enrollment_at');
        if (! $first || abs(Carbon::parse($first)->diffInSeconds($user->created_at, false)) > $window) {
            return self::SKIP_NOT_ENROLL;
        }

        return $user->updated_at && $user->updated_at->equalTo($user->created_at) ? self::UNTOUCHED : self::TOUCHED;
    }

    /** @return array<string,int> */
    private function tally(Carbon $before, int $window): array
    {
        $report = [
            'semua' => User::count(),
            'student' => User::query()->whereHas('roles', fn ($q) => $q->where('name', 'student'))->whereDoesntHave('roles', fn ($q) => $q->where('name', '!=', 'student'))->count(),
            'sebelum' => 0,
            self::SKIP_DONE => 0,
            self::SKIP_TRANSACTION => 0,
            self::SKIP_NOT_ENROLL => 0,
            self::UNTOUCHED => 0,
            self::TOUCHED => 0,
        ];

        $this->withSignals($this->baseQuery($before))->chunkById(500, function ($users) use (&$report, $window) {
            foreach ($users as $user) {
                $report['sebelum']++;
                $report[$this->classify($user, $window)]++;
            }
        }, 'users.id', 'id');

        return $report;
    }

    private function renderReport(array $r): void
    {
        $this->table(['Kategori', 'Jumlah'], [
            ['Semua akun', $r['semua']],
            ['Peran hanya student', $r['student']],
            ['  … dibuat sebelum batas waktu', $r['sebelum']],
            ['    dikecualikan: sudah diproses perintah ini sebelumnya', $r[self::SKIP_DONE]],
            ['    dikecualikan: pernah bertransaksi di LMS (mendaftar sendiri)', $r[self::SKIP_TRANSACTION]],
            ['    dikecualikan: pendaftaran pertama bukan saat akun dibuat', $r[self::SKIP_NOT_ENROLL]],
            ['    cocok pola "dibuat via API enroll": password pasti belum diubah  <= TARGET', $r[self::UNTOUCHED]],
            ['    cocok pola "dibuat via API enroll": tidak bisa dipastikan (profil/password pernah disentuh)', $r[self::TOUCHED]],
        ]);
    }

    private function runExecute(Carbon $before, int $window, bool $includeTouched, int $limit, int $pauseMs, int $maxFailures): int
    {
        $wanted = $includeTouched ? [self::UNTOUCHED, self::TOUCHED] : [self::UNTOUCHED];
        $done = 0;
        $failed = 0;
        $consecutiveFailures = 0;
        $skipped = 0;
        $aborted = false;
        $failedIds = [];

        $this->withSignals($this->baseQuery($before))->orderBy('users.id')->chunkById(200, function ($users) use (&$done, &$failed, &$consecutiveFailures, &$skipped, &$aborted, &$failedIds, $wanted, $window, $limit, $pauseMs, $maxFailures) {
            foreach ($users as $user) {
                if ($done + $failed >= $limit || $aborted) {
                    return false;
                }
                if (! in_array($this->classify($user, $window), $wanted, true)) {
                    continue;
                }

                if ($done + $failed > 0 && $pauseMs > 0) {
                    Sleep::for($pauseMs)->milliseconds();
                }

                // 1) Kirim tautan lebih dulu: bila email gagal, password lama tidak diubah dan akun tetap masuk
                //    daftar di jalankan berikutnya (tidak ada pengguna terkunci tanpa tautan).
                try {
                    $token = Password::broker()->createToken($user);
                    $user->notifyNow(new QueuedResetPassword($token));
                } catch (\Throwable $e) {
                    $failed++;
                    $consecutiveFailures++;
                    $failedIds[] = $user->id;
                    Log::error('reset password akun lama: email gagal dikirim', ['user_id' => $user->id, 'error' => $e::class]);
                    if ($consecutiveFailures >= $maxFailures) {
                        $aborted = true;
                    }

                    continue;
                }
                $consecutiveFailures = 0;

                // 2) Ganti password dengan nilai acak yang tak diketahui siapa pun. Dikunci dan dicek ulang: bila pemilik
                //    sudah mengganti passwordnya sendiri lewat tautan tadi, tidak ditimpa.
                if ($this->rotate($user->id, $user->updated_at, $wanted, $window)) {
                    $done++;
                } else {
                    $skipped++;
                }
            }
        }, 'users.id', 'id');

        $this->info("Selesai: {$done} akun di-reset dan diberi tautan atur-password; {$skipped} dilewati (sudah berubah sendiri); {$failed} email gagal.");
        if ($failedIds) {
            $this->warn('ID akun yang emailnya gagal (password lamanya BELUM diganti, akan dicoba lagi di jalankan berikutnya): '.implode(',', $failedIds));
        }
        if ($aborted) {
            $this->error("Berhenti: {$maxFailures} email gagal berturut-turut. Biasanya batas kirim SMTP tercapai; jalankan lagi nanti.");

            return self::FAILURE;
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** Ganti password satu akun dengan acak (tidak ditampilkan/dicatat) bila syaratnya masih berlaku. */
    private function rotate(int $userId, ?Carbon $seenUpdatedAt, array $wanted, int $window): bool
    {
        return DB::transaction(function () use ($userId, $seenUpdatedAt, $wanted, $window) {
            $fresh = $this->withSignals(User::query()->where('users.id', $userId)->lockForUpdate())->first();

            // updated_at harus persis sama dengan saat dinilai: kalau bergeser, pemilik baru saja mengubah akunnya sendiri.
            if (! $fresh || ! in_array($this->classify($fresh, $window), $wanted, true) || ! $seenUpdatedAt || ! $fresh->updated_at->equalTo($seenUpdatedAt)) {
                return false;
            }

            // Catat dulu (kunci primer): satu akun hanya bisa diproses sekali, di transaksi yang sama dengan penggantian password.
            DB::table('legacy_password_resets')->insert(['user_id' => $fresh->id, 'processed_at' => now()]);

            $fresh->forceFill([
                'password' => Hash::make(Str::random(64)),
                'remember_token' => Str::random(60),
            ])->save();

            // Sesi dan token API lama dicabut: siapa pun yang masuk dengan password lama harus login ulang.
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $fresh->id)->delete();
            }
            $fresh->tokens()->delete();

            return true;
        });
    }
}
