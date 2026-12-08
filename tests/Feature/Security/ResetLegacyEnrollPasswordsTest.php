<?php

namespace Tests\Feature\Security;

use App\Models\Course;
use App\Models\User;
use App\Notifications\QueuedResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Sleep;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

/**
 * L-6: perintah lms:reset-legacy-enroll-passwords. Dry-run (bawaan) hanya menghitung; --execute mengganti password
 * akun hasil API enroll lama yang pasti belum diubah dan mengirim tautan atur-password, bertahap dan tanpa pernah
 * menampilkan password.
 */
class ResetLegacyEnrollPasswordsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const COMMAND = 'lms:reset-legacy-enroll-passwords';

    private ?Course $course = null;

    /**
     * Buat akun dengan jejak "dibuat via API enroll": student, pendaftaran pertama 1 detik setelah akun dibuat.
     * Opsi: created, updated, enrollOffset (detik, null = tanpa enrollment), transaction, role.
     */
    private function legacyUser(array $o = []): User
    {
        $this->course ??= $this->makeCourse();
        $created = Carbon::parse($o['created'] ?? '2026-01-20 09:00:00');
        $user = $this->makeUser($o['role'] ?? 'student');

        DB::table('users')->where('id', $user->id)->update([
            'created_at' => $created,
            'updated_at' => $o['updated'] ?? $created,
            'remember_token' => null,
        ]);

        $offset = array_key_exists('enrollOffset', $o) ? $o['enrollOffset'] : 1;
        if ($offset !== null) {
            $enrollment = $this->enroll($user, $this->course);
            DB::table('enrollments')->where('id', $enrollment->id)->update(['created_at' => $created->copy()->addSeconds($offset), 'updated_at' => $created->copy()->addSeconds($offset)]);
        }

        if (! empty($o['transaction'])) {
            DB::table('transactions')->insert([
                'user_id' => $user->id, 'course_id' => $this->course->id, 'code' => 'TRX-'.$user->id,
                'amount' => 100000, 'status' => 'paid', 'created_at' => $created, 'updated_at' => $created,
            ]);
        }

        return $user->fresh();
    }

    /** Kumpulan: 2 target pasti, 1 tersentuh, dan 4 yang harus dikecualikan. */
    private function seedScenario(): array
    {
        return [
            'target1' => $this->legacyUser(),
            'target2' => $this->legacyUser(['created' => '2026-02-10 14:30:00']),
            'touched' => $this->legacyUser(['updated' => '2026-02-01 10:00:00']),                       // updated_at bergeser
            'bought' => $this->legacyUser(['transaction' => true]),                                     // beli kursus sendiri
            'selfEnrolledLater' => $this->legacyUser(['enrollOffset' => 3600]),                         // daftar kelas sejam kemudian
            'noEnrollment' => $this->legacyUser(['enrollOffset' => null]),                              // tidak punya enrollment
            'instructor' => $this->legacyUser(['role' => 'instructor']),                                // bukan student
            'afterCutoff' => $this->legacyUser(['created' => '2026-03-05 08:00:00']),                   // sesudah perbaikan
        ];
    }

    private function snapshot(): array
    {
        return DB::table('users')->orderBy('id')->get(['id', 'password', 'remember_token', 'updated_at'])->map(fn ($u) => (array) $u)->all();
    }

    private function runCommand(array $options = []): int
    {
        return Artisan::call(self::COMMAND, $options);
    }

    // ---------------------------------------------------------------- dry-run

    public function test_dry_run_counts_the_targets_and_changes_nothing(): void
    {
        Notification::fake();
        $this->seedScenario();
        $before = $this->snapshot();
        $tokensBefore = DB::table('password_reset_tokens')->count();

        $exit = $this->runCommand();
        $output = Artisan::output();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('DRY-RUN', $output);
        $this->assertMatchesRegularExpression('/<= TARGET\s*\|\s*2\s*\|/', $output, 'Target pasti: 2 akun.');
        $this->assertMatchesRegularExpression('/tidak bisa dipastikan[^|]*\|\s*1\s*\|/', $output);
        $this->assertMatchesRegularExpression('/pernah bertransaksi[^|]*\|\s*1\s*\|/', $output);
        $this->assertMatchesRegularExpression('/bukan saat akun dibuat[^|]*\|\s*2\s*\|/', $output, 'Daftar kelas sejam kemudian + tanpa enrollment.');
        $this->assertStringContainsString('Akan diproses bila --execute: 2 akun', $output);

        $this->assertSame($before, $this->snapshot(), 'Dry-run tidak boleh mengubah satu pun akun.');
        $this->assertSame($tokensBefore, DB::table('password_reset_tokens')->count());
        Notification::assertNothingSent();
    }

    public function test_dry_run_is_the_default_even_with_other_options(): void
    {
        Notification::fake();
        $this->seedScenario();
        $before = $this->snapshot();

        $this->runCommand(['--limit' => 1, '--include-touched' => true, '--yes' => true]);

        $this->assertSame($before, $this->snapshot());
        Notification::assertNothingSent();
    }

    public function test_output_never_shows_passwords_hashes_or_emails(): void
    {
        Notification::fake();
        $users = $this->seedScenario();

        $this->runCommand();
        $dry = Artisan::output();
        $this->runCommand(['--execute' => true, '--yes' => true, '--include-touched' => true, '--pause-ms' => 0]);
        $exec = Artisan::output();

        foreach ([$dry, $exec] as $output) {
            $this->assertStringNotContainsString('$2y$', $output);
            $this->assertStringNotContainsStringIgnoringCase('password:', $output);
            foreach ($users as $user) {
                $this->assertStringNotContainsString($user->email, $output);
            }
        }
    }

    public function test_cutoff_is_configurable_and_invalid_values_are_rejected(): void
    {
        $this->legacyUser(['created' => '2026-02-27 10:00:00']);

        $this->runCommand();
        $this->assertMatchesRegularExpression('/<= TARGET\s*\|\s*0\s*\|/', Artisan::output(), 'Tepat di hari perbaikan: tidak ikut kecuali batas digeser.');

        $this->runCommand(['--before' => '2026-02-27 13:00:00']);
        $this->assertMatchesRegularExpression('/<= TARGET\s*\|\s*1\s*\|/', Artisan::output());

        $this->assertSame(1, $this->runCommand(['--before' => 'bukan-tanggal']));
        $this->assertStringContainsString('--before tidak valid', Artisan::output());
    }

    // ---------------------------------------------------------------- --execute

    public function test_execute_needs_explicit_yes_when_not_interactive(): void
    {
        Notification::fake();
        $this->seedScenario();
        $before = $this->snapshot();

        $this->artisan(self::COMMAND, ['--execute' => true, '--no-interaction' => true])
            ->expectsOutputToContain('--yes')
            ->assertFailed();

        $this->assertSame($before, $this->snapshot());
        Notification::assertNothingSent();
    }

    public function test_execute_rotates_only_the_certain_targets_and_mails_each_a_working_link(): void
    {
        Notification::fake();
        $users = $this->seedScenario();
        $old = collect($users)->map(fn ($u) => $u->password);
        DB::table('sessions')->insert(['id' => 'sesi-target1', 'user_id' => $users['target1']->id, 'payload' => '', 'last_activity' => time()]);
        $users['target1']->createToken('lama');

        $exit = $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 0]);

        $this->assertSame(0, $exit);
        foreach (['target1', 'target2'] as $key) {
            $fresh = $users[$key]->fresh();
            $this->assertNotSame($old[$key], $fresh->password, "{$key}: password harus berganti.");
            $this->assertStringStartsWith('$2y$', $fresh->password);
            $this->assertNotNull($fresh->remember_token);
            Notification::assertSentToTimes($fresh, QueuedResetPassword::class, 1);
            Notification::assertSentTo($fresh, QueuedResetPassword::class, fn ($n) => Password::tokenExists($fresh, $n->token));
        }
        $this->assertSame(0, DB::table('sessions')->where('user_id', $users['target1']->id)->count(), 'Sesi lama dicabut.');
        $this->assertSame(0, $users['target1']->tokens()->count(), 'Token API lama dicabut.');

        foreach (['touched', 'bought', 'selfEnrolledLater', 'noEnrollment', 'instructor', 'afterCutoff'] as $key) {
            $this->assertSame($old[$key], $users[$key]->fresh()->password, "{$key}: tidak boleh disentuh.");
            Notification::assertNotSentTo($users[$key], QueuedResetPassword::class);
        }
    }

    public function test_the_new_password_is_unguessable_and_different_per_account(): void
    {
        Notification::fake();
        $a = $this->legacyUser();
        $b = $this->legacyUser();
        $oldA = $a->password;

        $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 0]);

        $this->assertNotSame($a->fresh()->password, $b->fresh()->password);
        $this->assertFalse(\Hash::check('password', $a->fresh()->password));
        $this->assertFalse(\Hash::check($oldA, $a->fresh()->password));
    }

    public function test_a_second_run_does_not_mail_or_rotate_again(): void
    {
        Notification::fake();
        $users = $this->seedScenario();

        $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 0]);
        $afterFirst = $this->snapshot();
        $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 0]);

        $this->assertSame($afterFirst, $this->snapshot());
        Notification::assertSentToTimes($users['target1']->fresh(), QueuedResetPassword::class, 1);
        $this->assertStringContainsString('Tidak ada akun yang perlu diproses', Artisan::output());
    }

    public function test_include_touched_also_processes_accounts_with_a_moved_updated_at(): void
    {
        Notification::fake();
        $users = $this->seedScenario();

        $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 0, '--include-touched' => true]);

        Notification::assertSentTo($users['touched']->fresh(), QueuedResetPassword::class);
        Notification::assertNotSentTo($users['bought'], QueuedResetPassword::class);
        Notification::assertNotSentTo($users['instructor'], QueuedResetPassword::class);
    }

    public function test_limit_makes_it_gradual_across_runs(): void
    {
        Notification::fake();
        $users = [$this->legacyUser(), $this->legacyUser(), $this->legacyUser()];

        $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 0, '--limit' => 2]);
        Notification::assertSentTimes(QueuedResetPassword::class, 2);

        $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 0, '--limit' => 2]);
        Notification::assertSentTimes(QueuedResetPassword::class, 3);
        foreach ($users as $user) {
            Notification::assertSentToTimes($user->fresh(), QueuedResetPassword::class, 1);
        }
    }

    public function test_it_pauses_between_emails_but_not_before_the_first(): void
    {
        Notification::fake();
        Sleep::fake();
        $this->legacyUser();
        $this->legacyUser();
        $this->legacyUser();

        $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 750]);

        Sleep::assertSleptTimes(2);
        Sleep::assertSequence([Sleep::for(750)->milliseconds(), Sleep::for(750)->milliseconds()]);
    }

    public function test_include_touched_is_idempotent_across_runs_and_never_overwrites_an_owners_own_password(): void
    {
        Notification::fake();
        $users = [$this->legacyUser(), $this->legacyUser(), $this->legacyUser(), $this->legacyUser()];
        $options = ['--execute' => true, '--yes' => true, '--pause-ms' => 0, '--include-touched' => true, '--limit' => 2];

        $this->runCommand($options);                                   // memproses akun 1 dan 2
        $ownersHash = \Hash::make('pilihan-pemilik-sendiri');
        DB::table('users')->where('id', $users[0]->id)->update(['password' => $ownersHash, 'updated_at' => '2026-12-09 08:00:00']); // pemilik memakai tautan

        $this->runCommand($options);                                   // harus memproses akun 3 dan 4, bukan 1 dan 2 lagi

        $this->assertSame($ownersHash, $users[0]->fresh()->password, 'Password pilihan pemilik tidak boleh ditimpa di jalankan berikutnya.');
        foreach ($users as $user) {
            Notification::assertSentToTimes($user->fresh(), QueuedResetPassword::class, 1);
        }

        $afterSecond = $this->snapshot();
        $this->runCommand($options);                                   // jalankan ketiga: tidak ada yang tersisa
        $this->assertSame($afterSecond, $this->snapshot());
        $this->assertStringContainsString('Tidak ada akun yang perlu diproses', Artisan::output());
        $this->assertSame(4, DB::table('legacy_password_resets')->count());
    }

    public function test_dry_run_reports_processed_accounts_separately_and_the_target_reaches_zero(): void
    {
        Notification::fake();
        $this->legacyUser();
        $this->legacyUser(['updated' => '2026-02-01 10:00:00']);
        $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 0, '--include-touched' => true]);

        $this->runCommand(['--include-touched' => true]);
        $output = Artisan::output();

        $this->assertMatchesRegularExpression('/sudah diproses perintah ini sebelumnya\s*\|\s*2\s*\|/', $output);
        $this->assertMatchesRegularExpression('/<= TARGET\s*\|\s*0\s*\|/', $output);
        $this->assertStringContainsString('Akan diproses bila --execute: 0 akun', $output);
    }

    public function test_a_failed_email_leaves_no_ledger_row_so_the_account_is_retried(): void
    {
        Sleep::fake();
        $user = $this->legacyUser();
        $this->useMailer(fn () => throw new \RuntimeException('SMTP gagal'));

        $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 0]);

        $this->assertSame(0, DB::table('legacy_password_resets')->count());
        $this->useMailer(function () {});
        $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 0]);
        $this->assertTrue(DB::table('legacy_password_resets')->where('user_id', $user->id)->exists());
    }

    public function test_exclude_ids_skips_those_accounts_in_dry_run_and_execute(): void
    {
        Notification::fake();
        $skip = $this->legacyUser();
        $go = $this->legacyUser();

        $this->runCommand(['--exclude-ids' => (string) $skip->id]);
        $this->assertMatchesRegularExpression('/<= TARGET\s*\|\s*1\s*\|/', Artisan::output());

        $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 0, '--exclude-ids' => ' '.$skip->id.' ,abc,0']);

        Notification::assertSentTo($go->fresh(), QueuedResetPassword::class);
        Notification::assertNotSentTo($skip, QueuedResetPassword::class);
        $this->assertSame($skip->password, $skip->fresh()->password);
    }

    public function test_execute_refuses_to_run_without_the_ledger_table_but_dry_run_still_works(): void
    {
        Notification::fake();
        $user = $this->legacyUser();
        \Illuminate\Support\Facades\Schema::drop('legacy_password_resets');

        $this->assertSame(0, $this->runCommand());
        $this->assertSame(1, $this->runCommand(['--execute' => true, '--yes' => true]));
        $this->assertStringContainsString('migrate', Artisan::output());
        $this->assertSame($user->password, $user->fresh()->password);
        Notification::assertNothingSent();
    }

    // ---------------------------------------------------------------- kegagalan email dan balapan

    private function useMailer(callable $onSend): void
    {
        Mail::extend('uji', fn () => new class($onSend) extends AbstractTransport {
            public function __construct(private $onSend)
            {
                parent::__construct();
            }

            protected function doSend(SentMessage $message): void
            {
                ($this->onSend)($message);
            }

            public function __toString(): string
            {
                return 'uji://';
            }
        });
        config(['mail.default' => 'uji', 'mail.mailers.uji' => ['transport' => 'uji']]);
        Mail::purge('uji');
    }

    public function test_a_failed_email_leaves_the_old_password_so_the_account_is_retried_next_run(): void
    {
        Sleep::fake();
        $users = [$this->legacyUser(), $this->legacyUser(), $this->legacyUser()];
        $old = array_map(fn ($u) => $u->password, $users);
        $this->useMailer(fn () => throw new \RuntimeException('SMTP: batas kirim tercapai'));

        $exit = $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 500, '--max-failures' => 2]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('2 email gagal berturut-turut', Artisan::output());
        foreach ($users as $i => $user) {
            $this->assertSame($old[$i], $user->fresh()->password, 'Email gagal: password lama belum boleh diganti (pengguna tidak terkunci tanpa tautan).');
        }

        // SMTP pulih: jalankan berikutnya memproses semuanya.
        $sent = 0;
        $this->useMailer(function () use (&$sent) { $sent++; });
        $this->assertSame(0, $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 0]));
        $this->assertSame(3, $sent);
        foreach ($users as $i => $user) {
            $this->assertNotSame($old[$i], $user->fresh()->password);
        }
    }

    public function test_an_owner_who_changes_their_password_while_the_link_is_sent_is_not_overwritten(): void
    {
        $user = $this->legacyUser();
        $ownersHash = \Hash::make('pilihan-pemilik-sendiri');
        $this->useMailer(function () use ($user, $ownersHash) {
            // Pemilik mengganti password lewat alur biasa tepat saat email dikirim (updated_at ikut bergeser).
            DB::table('users')->where('id', $user->id)->update(['password' => $ownersHash, 'updated_at' => '2026-12-01 10:00:00']);
        });

        $this->assertSame(0, $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 0, '--include-touched' => true]));

        $this->assertSame($ownersHash, $user->fresh()->password, 'Password pilihan pemilik tidak boleh ditimpa.');
        $this->assertStringContainsString('1 dilewati', Artisan::output());
    }

    public function test_the_mailed_link_really_sets_a_new_password_end_to_end(): void
    {
        $user = $this->legacyUser();
        $bodies = [];
        $this->useMailer(function (SentMessage $m) use (&$bodies) { $bodies[] = quoted_printable_decode($m->toString()); });

        $this->runCommand(['--execute' => true, '--yes' => true, '--pause-ms' => 0]);

        $this->assertCount(1, $bodies);
        $this->assertSame(1, preg_match('#/reset-password/([A-Za-z0-9]+)\?email=#', $bodies[0], $m), 'Tautan atur password harus ada di email.');

        $this->post('/reset-password', [
            'token' => $m[1], 'email' => $user->email, 'password' => 'Pilihan-Baru-123!', 'password_confirmation' => 'Pilihan-Baru-123!',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(\Hash::check('Pilihan-Baru-123!', $user->fresh()->password));
    }
}
