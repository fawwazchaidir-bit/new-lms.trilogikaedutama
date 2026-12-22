<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\NotificationSetting;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\AssignmentReminderNotification;
use App\Notifications\LearningReminderNotification;
use App\Services\QueueHealth;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pengingat harian untuk peserta yang tidak aktif belajar dan yang belum mengumpulkan tugas akhir.
 *
 * Paket D (D1): perintah ini belum pernah berjalan di produksi, jadi pada hari pertama ia akan menyasar SEMUA peserta
 * yang memenuhi syarat. Karena itu:
 *  - `--dry-run`: hanya menghitung (tidak mengirim, tidak menulis data aplikasi: `notifications`, `jobs`,
 *    `failed_jobs`, log), mencetak jumlah penerima per jenis dan contoh ID peserta (ID saja, tanpa nama/email).
 *    Catatan jujur: Laravel sendiri menghapus entri CACHE yang sudah kedaluwarsa saat entri itu dibaca (cache database),
 *    dan bootstrap artisan (routes/console.php) mengisi cache pengaturan jam kirim pada setiap perintah artisan.
 *    Keduanya hanya housekeeping tabel `cache`; dry-run sendiri tidak mengisi cache.
 *  - `--limit=N` (bawaan config `queue.reminder_max_per_run` dari REMINDER_MAX_PER_RUN, awal 50): batas TOTAL pengingat
 *    per eksekusi untuk kedua jenis sekaligus. Sisanya terkirim pada eksekusi berikutnya.
 *  - Jeda (`queue.reminder_spacing_seconds`, awal 150 detik): pengingat ke-i baru boleh diproses i x jeda detik setelah
 *    eksekusi. Antrean database FIFO, jadi tanpa jeda 100 job pengingat membuat email transaksi yang masuk sesudahnya
 *    menunggu ±100 menit (worker produksi 1 job/menit) dan memicu banner "antrean macet" palsu tiap hari.
 *  - Idempoten: penerima yang sudah diingatkan dalam `reminder_frequency_days` (minimal 1 hari) tidak diantrekan lagi.
 *    Penanda "sudah diantrekan" ada di cache (baris `notifications` baru ditulis worker), jadi cache yang dikosongkan
 *    (mis. `optimize:clear` saat deploy) TIDAK boleh membuka pintu bagi pengingat ganda: selama masih ada job pengingat
 *    di antrean database, eksekusi nyata DILEWATI sama sekali. Ini sekaligus backpressure: worker mati tidak membuat
 *    pengingat menumpuk 100 job per hari.
 *  - Galat: kode keluar 1 bila ada pengingat gagal diantrekan, dan berhenti setelah beberapa kegagalan beruntun
 *    (antrean/transport rusak) alih-alih mencoba ratusan kandidat.
 *
 * Kriteria penerima (satu pengingat per pasangan peserta-kursus):
 *  - Belajar: enrollment `active`, belum menamatkan semua lesson, tanpa kemajuan belajar selama `reminder_inactive_days`
 *    (tanpa kemajuan sama sekali: dihitung sejak enrollment dibuat).
 *  - Tugas akhir: enrollment `active` di kursus `submission_enabled`, tenggat belum lewat, belum mengumpulkan
 *    (atau berstatus `revision`).
 *  Perilaku asli ini dipertahankan; catatan keputusan pemilik (kursus draft, kursus tanpa lesson, peserta yang baru
 *  mendaftar) ada di docs/ops/CRON-CPANEL.md bagian 7.
 */
class SendReminderNotifications extends Command
{
    protected $signature = 'notifications:send-reminders
        {--dry-run : Hanya hitung penerima: tidak mengirim dan tidak mengubah data aplikasi}
        {--limit= : Batas TOTAL pengingat per eksekusi (belajar + tugas akhir). Bawaan: REMINDER_MAX_PER_RUN}';

    protected $description = 'Kirim notifikasi pengingat untuk siswa yang tidak aktif dan tugas akhir yang belum dikerjakan';

    /** Satu pengingat = dua job antrean (kanal mail dan database). */
    private const JOBS_PER_REMINDER = 2;

    /** Jeda bawaan antar pengingat (detik): lebih lambat daripada worker produksi (1 job per 60 detik = 2 job per 120 detik). */
    private const DEFAULT_SPACING_SECONDS = 150;

    /** Berhenti setelah sekian kegagalan mengantrekan BERUNTUN: antrean/transport rusak, bukan masalah satu peserta. */
    private const MAX_CONSECUTIVE_FAILURES = 5;

    /** Nama pendek kelas pengingat di App\Notifications (untuk memeriksa antrean yang belum habis). */
    private const REMINDER_CLASSES = ['LearningReminderNotification', 'AssignmentReminderNotification'];

    public function handle(QueueHealth $health): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $limit = $this->resolveLimit($dryRun);
        if ($limit === null) {
            return self::FAILURE;
        }
        // Dry-run tidak mengisi cache pengaturan (tabel cache bila CACHE_STORE=database): hanya membaca.
        $remember = !$dryRun;

        $this->info($dryRun
            ? '[DRY-RUN] Hanya menghitung: tidak ada yang dikirim dan tidak ada data aplikasi yang diubah (notifications, jobs, failed_jobs, log).'
            : 'Memulai pengiriman notifikasi pengingat...');

        // Cek master toggle dari settings
        if (!NotificationSetting::isEnabled('reminder_enabled', $remember)) {
            $this->info('Reminder dinonaktifkan dari panel admin. Dilewati.');

            return self::SUCCESS;
        }

        $spacing = $this->resolveSpacing($dryRun);

        // Backpressure dan idempotensi yang tidak bergantung cache: gelombang pengingat sebelumnya belum habis diproses.
        $pending = $this->pendingReminderJobs($health);
        if ($pending === null) {
            $this->error('Tidak dapat memeriksa antrean (tabel jobs tidak terbaca). '.($dryRun ? 'Eksekusi nyata akan dibatalkan.' : 'Tidak ada yang dikirim.'));
            if (!$dryRun) {
                Log::error('Pengingat dibatalkan: antrean tidak dapat diperiksa');

                return self::FAILURE;
            }
        } elseif ($pending > 0 && !$dryRun) {
            $this->warn("Pengingat dilewati: masih ada {$pending} job pengingat menunggu di antrean (gelombang sebelumnya belum habis diproses worker). Tidak ada yang diantrekan.");
            $this->line('Periksa `queue:summary` dan ~/queue-cron.log: bila job tidak berkurang, worker mati. Pengingat dilanjutkan otomatis setelah antrean habis.');
            Log::warning('Pengingat dilewati: gelombang sebelumnya belum habis di antrean', ['job_pengingat_menunggu' => $pending]);

            return self::SUCCESS;
        }

        // Jendela frekuensi minimal 1 hari: tanpa ini frekuensi 0 mengirim ulang di tiap eksekusi.
        $frequencyDays = max(1, (int) NotificationSetting::getValue('reminder_frequency_days', 7, $remember));

        $learning = [];
        if (NotificationSetting::isEnabled('notif_learning_reminder', $remember)) {
            $learning = $this->learningCandidates($frequencyDays, $remember);
        } else {
            $this->info('Reminder belajar dinonaktifkan.');
        }

        $assignment = [];
        if (NotificationSetting::isEnabled('notif_assignment_reminder', $remember)) {
            $assignment = $this->assignmentCandidates($frequencyDays);
        } else {
            $this->info('Reminder tugas akhir dinonaktifkan.');
        }

        // Selang-seling belajar/tugas supaya salah satu jenis tidak menghabiskan seluruh batas dan membuat jenis lain
        // kelaparan berhari-hari. Urutan tiap jenis deterministik (lihat sortCandidates).
        $ordered = $this->interleave($learning, $assignment);

        if ($dryRun) {
            $this->reportDryRun($learning, $assignment, $ordered, $limit, $spacing, $pending);

            return self::SUCCESS;
        }

        return $this->send($ordered, $limit, $frequencyDays, $spacing, count($learning), count($assignment));
    }

    // ------------------------------------------------------------------ Batas, jeda, antrean

    /** @param bool $quiet true (dry-run) = hanya mencetak, tidak menulis log */
    private function resolveLimit(bool $quiet): ?int
    {
        $fromOption = $this->option('limit') !== null && $this->option('limit') !== '';
        $raw = $fromOption ? $this->option('limit') : config('queue.reminder_max_per_run');

        // 0 dan nilai negatif SENGAJA ditolak: "0" tidak boleh ditafsirkan sebagai "tanpa batas".
        if (is_int($raw) || is_string($raw)) {
            if (preg_match('/^[1-9]\d*$/', trim((string) $raw))) {
                return (int) $raw;
            }
        }

        // Nilai asli ikut dicetak DAN dicatat di log: crontab membuang keluaran (>> /dev/null), jadi tanpa log
        // pengingat berhenti total tanpa jejak. Nilai batas bukan data pribadi.
        $shown = !is_scalar($raw) ? '?' : ((string) $raw === '' ? 'kosong' : Str::limit((string) $raw, 40));
        $source = $fromOption ? '--limit' : 'REMINDER_MAX_PER_RUN';
        $this->error("Batas tidak valid ({$shown}) dari {$source}: harus bilangan bulat >= 1. Tidak ada yang dikirim.");
        if (!$quiet) {
            Log::error('Pengingat dibatalkan: batas per eksekusi tidak valid', ['sumber' => $source, 'nilai' => $shown]);
        }

        return null;
    }

    /** Jeda antar pengingat (detik). Nilai salah memakai bawaan (bukan 0): jeda yang hilang diam-diam membawa masalah antrean FIFO kembali. */
    private function resolveSpacing(bool $quiet): int
    {
        $raw = config('queue.reminder_spacing_seconds');
        if ((is_int($raw) || is_string($raw)) && preg_match('/^\d+$/', trim((string) $raw))) {
            return (int) $raw;
        }

        $shown = !is_scalar($raw) ? '?' : ((string) $raw === '' ? 'kosong' : Str::limit((string) $raw, 40));
        $this->warn("Nilai jeda antar pengingat tidak valid ({$shown}): memakai bawaan ".self::DEFAULT_SPACING_SECONDS.' detik.');
        if (!$quiet) {
            Log::warning('Jeda antar pengingat tidak valid, memakai bawaan', ['nilai' => $shown, 'bawaan' => self::DEFAULT_SPACING_SECONDS]);
        }

        return self::DEFAULT_SPACING_SECONDS;
    }

    /**
     * Jumlah job pengingat yang masih menunggu (atau sedang dikerjakan) di antrean database; 0 bila antrean bawaan
     * bukan database; null bila tabel antrean tidak terbaca.
     */
    private function pendingReminderJobs(QueueHealth $health): ?int
    {
        $default = (string) config('queue.default');
        if (config("queue.connections.{$default}.driver") !== 'database') {
            return 0;
        }

        try {
            return $health->countPendingOf(self::REMINDER_CLASSES);
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ------------------------------------------------------------------ Pengiriman

    private function send(array $ordered, int $limit, int $frequencyDays, int $spacing, int $eligibleLearning, int $eligibleAssignment): int
    {
        $sent = ['learning' => 0, 'assignment' => 0];
        $failed = 0;
        $consecutiveFailures = 0;
        $aborted = false;
        $total = 0;

        foreach ($ordered as $candidate) {
            if ($total >= $limit) {
                break;
            }

            // Penanda "sudah diantrekan": baris `notifications` baru ditulis OLEH WORKER (kanal database ikut antre,
            // worker produksi 1 job/menit), jadi eksekusi kedua sebelum worker selesai tidak melihatnya. Cache::add
            // atomik: dua eksekusi bersamaan pun tidak mengantrekan peserta yang sama dua kali. (Bila cache dikosongkan
            // saat job masih menunggu, handle() sudah melewati seluruh eksekusi.)
            if (!Cache::add($candidate['marker'], 1, now()->addDays($frequencyDays))) {
                continue;
            }

            try {
                $notification = $candidate['notification']();
                if ($spacing > 0 && $total > 0) {
                    // Kedua kanal (mail + database) satu pengingat memakai slot waktu yang sama.
                    $notification->delay($total * $spacing);
                }
                $candidate['user']->notify($notification);
                $sent[$candidate['kind']]++;
                $total++;
                $consecutiveFailures = 0;
            } catch (\Throwable $e) {
                Cache::forget($candidate['marker']); // gagal mengantrekan: boleh dicoba lagi pada eksekusi berikutnya
                $failed++;
                $consecutiveFailures++;
                // Hanya ID dan kelas galat: pesan galat dan nama/email peserta tidak dicatat.
                Log::error('Gagal mengantrekan pengingat', [
                    'jenis' => $candidate['kind'],
                    'user_id' => $candidate['user']->id,
                    'course_id' => $candidate['course']->id,
                    'exception' => get_class($e),
                ]);

                if ($consecutiveFailures >= self::MAX_CONSECUTIVE_FAILURES) {
                    $aborted = true;
                    break;
                }
            }
        }

        $this->line('Pengingat belajar     : memenuhi syarat '.$eligibleLearning.', diantrekan '.$sent['learning']);
        $this->line('Pengingat tugas akhir : memenuhi syarat '.$eligibleAssignment.', diantrekan '.$sent['assignment']);
        if ($failed > 0) {
            $this->error("Gagal mengantrekan {$failed} pengingat (lihat log, hanya berisi ID).");
        }
        if ($aborted) {
            $this->error('Dihentikan setelah '.self::MAX_CONSECUTIVE_FAILURES.' kegagalan beruntun: antrean atau pengiriman email bermasalah, bukan satu peserta. Periksa `queue:summary` dan konfigurasi email.');
        }
        // Yang gagal dan yang belum dicoba sama-sama BELUM terkirim: dihitung sebagai sisa.
        $remaining = max(0, count($ordered) - $total);
        $this->info("Total diantrekan {$total} dari batas {$limit}; sisa {$remaining} (diantrekan pada eksekusi berikutnya).");

        Log::info('Pengingat diantrekan', ['belajar' => $sent['learning'], 'tugas_akhir' => $sent['assignment'], 'gagal' => $failed, 'dihentikan' => $aborted, 'sisa' => $remaining, 'batas' => $limit, 'jeda_detik' => $spacing]);

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    // ------------------------------------------------------------------ Dry-run

    private function reportDryRun(array $learning, array $assignment, array $ordered, int $limit, int $spacing, ?int $pending): void
    {
        $plan = array_slice($ordered, 0, $limit);
        $planned = ['learning' => 0, 'assignment' => 0];
        foreach ($plan as $candidate) {
            $planned[$candidate['kind']]++;
        }

        $this->line("Batas per eksekusi (--limit): {$limit}");
        foreach ([['Pengingat belajar    ', 'learning', $learning], ['Pengingat tugas akhir', 'assignment', $assignment]] as [$label, $kind, $list]) {
            // Satu peserta di dua kursus = dua pengingat: contoh ID dan jumlah peserta dihitung unik.
            $userIds = array_values(array_unique(array_map(fn ($c) => $c['user']->id, $list)));
            $this->line("{$label} : memenuhi syarat ".count($list).' ('.count($userIds).' peserta unik), dikirim pada eksekusi ini '.$planned[$kind]);
            $this->line('  contoh ID peserta  : '.($userIds === [] ? '-' : implode(', ', array_slice($userIds, 0, 5))));
        }

        $eligible = count($ordered);
        $this->info("Total memenuhi syarat {$eligible}, dikirim pada eksekusi ini ".count($plan).', sisa '.max(0, $eligible - count($plan)).' (hari-hari berikutnya).');
        $this->line('Perkiraan job antrean         : '.(count($plan) * self::JOBS_PER_REMINDER).' (2 per pengingat: kanal mail + database)');
        if ($spacing > 0 && count($plan) > 1) {
            $minutes = (int) round((count($plan) - 1) * $spacing / 60);
            $this->line("Jeda antar pengingat         : {$spacing} detik; ".count($plan)." pengingat dibagi selama ±{$minutes} menit (email transaksi tidak antre di belakangnya)");
        } else {
            $this->line('Jeda antar pengingat         : '.($spacing > 0 ? $spacing.' detik' : 'tanpa jeda'));
        }

        if ($pending !== null && $pending > 0) {
            $this->warn("PERHATIAN: masih ada {$pending} job pengingat di antrean. Eksekusi nyata akan DILEWATI sampai antrean itu habis (angka di atas baru terkirim sesudahnya).");
        }
    }

    // ------------------------------------------------------------------ Pengumpulan penerima

    /**
     * Pengingat belajar untuk siswa yang tidak aktif. Dioptimasi: pre-load semua data untuk menghindari N+1 query.
     *
     * @return list<array<string, mixed>> kandidat (sudah tersaring dan terurut)
     */
    private function learningCandidates(int $frequencyDays, bool $remember): array
    {
        $inactiveDays = (int) NotificationSetting::getValue('reminder_inactive_days', 3, $remember);

        // Ambil semua enrollment aktif + eager load relasi. Hanya `user` dan `course`: view email tidak memakai
        // `course.lessons`, dan relasi yang termuat ikut diserialisasi ke job (worker memuat ulang seluruh isi lesson).
        // E17: peserta yang masa aksesnya sudah habis tidak diingatkan belajar (materi sudah terkunci).
        $enrollments = Enrollment::where('status', 'active')
            ->grantsAccess()
            ->with(['user', 'course'])
            ->orderBy('id')
            ->get();

        if ($enrollments->isEmpty()) {
            return [];
        }

        // ── Pre-load: Lesson IDs per course (via course_modules) ──
        $courseIds = $enrollments->pluck('course_id')->unique();
        $lessonIdsByCourse = DB::table('lessons')
            ->join('course_modules', 'lessons.module_id', '=', 'course_modules.id')
            ->whereIn('course_modules.course_id', $courseIds)
            ->select('course_modules.course_id', 'lessons.id')
            ->get()
            ->groupBy('course_id')
            ->map(fn ($lessons) => $lessons->pluck('id')->toArray());

        // ── Pre-load: Total lessons per course ──
        $totalLessonsByCourse = $lessonIdsByCourse->map(fn ($ids) => count($ids));

        // ── Pre-load: Completed lesson count per user+course ──
        $allLessonIds = $lessonIdsByCourse->flatten()->toArray();
        $completedCounts = [];
        $lastActivities = [];
        if (!empty($allLessonIds)) {
            $completedCounts = DB::table('lesson_progress')
                ->join('lessons', 'lesson_progress.lesson_id', '=', 'lessons.id')
                ->join('course_modules', 'lessons.module_id', '=', 'course_modules.id')
                ->where('lesson_progress.is_completed', true)
                ->whereIn('lesson_progress.lesson_id', $allLessonIds)
                ->select('lesson_progress.user_id', 'course_modules.course_id', DB::raw('COUNT(*) as completed'))
                ->groupBy('lesson_progress.user_id', 'course_modules.course_id')
                ->get()
                ->keyBy(fn ($row) => $row->user_id.'-'.$row->course_id)
                ->map(fn ($row) => $row->completed)
                ->toArray();

            // ── Pre-load: Last activity per user+course (via course_modules) ──
            $lastActivities = DB::table('lesson_progress')
                ->join('lessons', 'lesson_progress.lesson_id', '=', 'lessons.id')
                ->join('course_modules', 'lessons.module_id', '=', 'course_modules.id')
                ->whereIn('lesson_progress.lesson_id', $allLessonIds)
                ->select('lesson_progress.user_id', 'course_modules.course_id', DB::raw('MAX(lesson_progress.updated_at) as last_at'))
                ->groupBy('lesson_progress.user_id', 'course_modules.course_id')
                ->get()
                ->keyBy(fn ($row) => $row->user_id.'-'.$row->course_id)
                ->map(fn ($row) => $row->last_at ? Carbon::parse($row->last_at) : null)
                ->toArray();
        }

        $lastReminded = $this->lastReminders(LearningReminderNotification::class, $enrollments->pluck('user_id')->unique());
        $cutoff = now()->subDays($frequencyDays)->getTimestamp();

        $candidates = [];
        foreach ($enrollments as $enrollment) {
            $user = $enrollment->user;
            $course = $enrollment->course;

            if (!$user || !$course) {
                continue;
            }

            $key = $user->id.'-'.$course->id;
            $totalLessons = $totalLessonsByCourse[$course->id] ?? 0;
            $completedLessons = $completedCounts[$key] ?? 0;

            // Skip jika sudah selesai semua
            if ($totalLessons > 0 && $completedLessons >= $totalLessons) {
                continue;
            }

            // Cek aktivitas terakhir
            $lastAt = $lastActivities[$key] ?? null;
            $idleDays = $lastAt ? $lastAt->diffInDays(now()) : $enrollment->created_at->diffInDays(now());
            if ($idleDays < $inactiveDays) {
                continue;
            }

            // Sudah diingatkan dalam jendela frekuensi? Cocokkan lewat url yang SAMA dengan yang ditulis notifikasi.
            $reminderKey = $user->id.':'.LearningReminderNotification::urlFor($course);
            $last = $lastReminded[$reminderKey] ?? null;
            if ($last !== null && $last >= $cutoff) {
                continue;
            }
            $marker = "reminders.sent.learning.{$user->id}.{$course->id}";
            if (Cache::has($marker)) {
                continue;
            }

            $candidates[] = [
                'kind' => 'learning',
                'user' => $user,
                'course' => $course,
                'enrollment_id' => $enrollment->id,
                'last_reminded' => $last ?? 0,
                'marker' => $marker,
                'notification' => fn () => new LearningReminderNotification($enrollment, $completedLessons, $totalLessons),
            ];
        }

        return $this->sortCandidates($candidates);
    }

    /**
     * Pengingat tugas akhir untuk siswa yang belum submit atau perlu revisi. Dioptimasi: pre-load submissions
     * dan riwayat pengingat.
     *
     * @return list<array<string, mixed>> kandidat (sudah tersaring dan terurut)
     */
    private function assignmentCandidates(int $frequencyDays): array
    {
        // Ambil kursus yang memiliki submission_enabled
        $courses = Course::where('submission_enabled', true)->get();
        if ($courses->isEmpty()) {
            return [];
        }

        $courseIds = $courses->pluck('id');

        // Ambil semua enrollment aktif di kursus-kursus ini sekaligus
        $enrollments = Enrollment::whereIn('course_id', $courseIds)
            ->where('status', 'active')
            ->grantsAccess() // E17: akses habis = tugas tidak bisa dikumpulkan lagi, jadi tidak diingatkan
            ->with('user')
            ->orderBy('id')
            ->get();

        if ($enrollments->isEmpty()) {
            return [];
        }

        // ── Pre-load: Semua submissions untuk kursus+user yang relevan ──
        $userIds = $enrollments->pluck('user_id')->unique();
        $submissions = Submission::whereIn('course_id', $courseIds)
            ->whereIn('user_id', $userIds)
            ->get()
            ->keyBy(fn ($s) => $s->user_id.'-'.$s->course_id);

        $lastReminded = $this->lastReminders(AssignmentReminderNotification::class, $userIds);
        $cutoff = now()->subDays($frequencyDays)->getTimestamp();
        $coursesById = $courses->keyBy('id');

        $candidates = [];
        foreach ($enrollments as $enrollment) {
            $user = $enrollment->user;
            if (!$user) {
                continue;
            }

            $course = $coursesById[$enrollment->course_id] ?? null;
            if (!$course) {
                continue;
            }

            // Cek deadline (ini tetap per user karena tergantung enrollment date)
            $deadline = $course->getUserSubmissionDeadline($user->id);

            // Skip jika deadline sudah lewat
            if ($deadline && now()->isAfter($deadline)) {
                continue;
            }

            // Cek apakah sudah punya submission (dari pre-loaded data)
            $submission = $submissions[$user->id.'-'.$course->id] ?? null;

            $hasSubmission = false;
            if (!$submission) {
                // belum mengumpulkan: diingatkan
            } elseif ($submission->status === 'revision') {
                $hasSubmission = true;
            } else {
                continue;
            }

            $reminderKey = $user->id.':'.AssignmentReminderNotification::urlFor($course);
            $last = $lastReminded[$reminderKey] ?? null;
            // Baris lama (sebelum tautan diperbaiki) tersimpan dengan /classroom/{slug}: tetap dihitung.
            $legacy = $lastReminded[$user->id.':'.AssignmentReminderNotification::legacyUrlFor($course)] ?? null;
            if ($legacy !== null) {
                $last = max($last ?? 0, $legacy);
            }
            if ($last !== null && $last >= $cutoff) {
                continue;
            }
            $marker = "reminders.sent.assignment.{$user->id}.{$course->id}";
            if (Cache::has($marker)) {
                continue;
            }

            $candidates[] = [
                'kind' => 'assignment',
                'user' => $user,
                'course' => $course,
                'enrollment_id' => $enrollment->id,
                'last_reminded' => $last ?? 0,
                'marker' => $marker,
                'notification' => fn () => new AssignmentReminderNotification($course, $deadline, $hasSubmission),
            ];
        }

        return $this->sortCandidates($candidates);
    }

    /**
     * Waktu pengingat terakhir per "userId:url" (timestamp), dari seluruh riwayat tabel notifications.
     *
     * @return array<string, int>
     */
    private function lastReminders(string $type, $userIds): array
    {
        $last = [];
        foreach ($userIds->chunk(1000) as $chunk) {
            $rows = DB::table('notifications')
                ->where('type', $type)
                ->where('notifiable_type', User::class)
                ->whereIn('notifiable_id', $chunk->all())
                ->select('notifiable_id', 'data', 'created_at')
                ->get();

            foreach ($rows as $row) {
                $url = (json_decode($row->data, true)['url'] ?? '');
                $key = $row->notifiable_id.':'.$url;
                $at = $row->created_at ? Carbon::parse($row->created_at)->getTimestamp() : 0;
                $last[$key] = max($last[$key] ?? 0, $at);
            }
        }

        return $last;
    }

    /**
     * Urutan deterministik: yang belum pernah diingatkan lebih dulu, lalu yang pengingat terakhirnya paling lama,
     * lalu id enrollment. Dengan batas harian, urutan murni berdasarkan id akan terus mengingatkan peserta yang sama
     * tiap siklus frekuensi dan membuat peserta di belakang antrean tidak pernah kebagian.
     */
    private function sortCandidates(array $candidates): array
    {
        usort($candidates, fn ($a, $b) => [$a['last_reminded'], $a['enrollment_id']] <=> [$b['last_reminded'], $b['enrollment_id']]);

        return $candidates;
    }

    /** @return list<array<string, mixed>> */
    private function interleave(array $a, array $b): array
    {
        $out = [];
        for ($i = 0, $n = max(count($a), count($b)); $i < $n; $i++) {
            if (isset($a[$i])) {
                $out[] = $a[$i];
            }
            if (isset($b[$i])) {
                $out[] = $b[$i];
            }
        }

        return $out;
    }
}
