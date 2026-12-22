<?php

namespace Tests\Feature;

use App\Livewire\Admin\ManualEnrollment;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\ExpiringAccessReminderNotification;
use App\Notifications\NewEnrollmentNotification;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\Feature\Security\PostsWebEnroll;
use Tests\TestCase;

/**
 * L-8, MODE AKTIF (WEB_ENROLL_ACCESS_DAYS = 730, keputusan pemilik): enrollment BARU dari web utama berlaku sekarang + 730 hari;
 * enrollment yang sudah ada TIDAK diubah sama sekali (tanpa batas tetap tanpa batas, yang berbatas tidak direset dan tidak
 * diperpanjang, yang sudah lewat tetap lewat); enrollment 'cancelled' diaktifkan kembali dengan sekarang + 730 hari (usulan
 * keputusan U-1). Waktu dibekukan di 21 Des 2026 10.00.
 */
class WebEnrollAccessModeOnTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;
    use PostsWebEnroll;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::WEB_NOW);
        Notification::fake();
        $this->configureWebEnroll('730');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        \Illuminate\Pagination\Paginator::defaultView('pagination::tailwind');
        \Illuminate\Pagination\Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    /** Geser "sekarang" ke N hari setelah WEB_NOW. */
    private function atDay(int $days): void
    {
        Carbon::setTestNow(Carbon::parse(self::WEB_NOW)->addDays($days));
    }

    /** expires_at yang diharapkan (string database, zona waktu aplikasi) untuk pendaftaran pada hari ke-$fromDay. */
    private function expectedExpiry(int $days = 730, int $fromDay = 0): string
    {
        return Carbon::parse(self::WEB_NOW)->addDays($fromDay + $days)->timezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    /** @return \ArrayObject<int, array{sql: string, bindings: array, level: int}> */
    private function captureQueries(): \ArrayObject
    {
        $queries = new \ArrayObject;
        DB::listen(function (QueryExecuted $query) use ($queries) {
            $queries[] = ['sql' => $query->sql, 'bindings' => $query->bindings, 'level' => $query->connection->transactionLevel()];
        });

        return $queries;
    }

    /** @return list<array{sql: string, bindings: array, level: int}> */
    private function writesToEnrollments(\ArrayObject $queries): array
    {
        return array_values(array_filter(
            $queries->getArrayCopy(),
            fn (array $q) => preg_match('/^(insert into|update|delete from) `enrollments`/', $q['sql']) === 1
        ));
    }

    /**
     * Semua catatan log (level, pesan, konteks) lewat event MessageLogged: tidak bergantung pada saluran log yang dipakai.
     *
     * @return \ArrayObject<int, array{0: string, 1: string, 2: array}>
     */
    private function captureLogRecords(): \ArrayObject
    {
        $records = new \ArrayObject;
        Event::listen(MessageLogged::class, function (MessageLogged $log) use ($records) {
            $records[] = [$log->level, (string) $log->message, $log->context];
        });

        return $records;
    }

    /** @return list<array{0: string, 1: string, 2: array}> */
    private function noticesIn(\ArrayObject $records): array
    {
        return array_values(array_filter($records->getArrayCopy(), fn (array $r) => $r[0] === 'notice'));
    }

    // ------------------------------------------------------------ Kasus 1: belum ada

    public function test_kasus_1_pendaftaran_baru_berlaku_tepat_730_hari_dari_sekarang(): void
    {
        $course = $this->makeCourse();

        $response = $this->postWebEnroll(['name' => 'Peserta Baru', 'email' => 'baru@contoh.test'], $course)->assertOk();

        $this->assertTrue($response->json('data.is_new_user'));
        $user = User::where('email', 'baru@contoh.test')->firstOrFail();
        $row = $this->rawEnrollment($user, $course);
        $this->assertSame('active', $row->status);
        $this->assertSame($this->expectedExpiry(730), $row->expires_at);
        $this->assertSame('2028-12-20', Carbon::parse($row->expires_at)->toDateString(), '21 Des 2026 + 730 hari = 20 Des 2028 (melewati 29 Feb 2028).');
        $this->assertSame(Carbon::parse(self::WEB_NOW)->format('Y-m-d H:i:s'), $row->enrolled_at);
        $this->assertEquals(Carbon::parse(self::WEB_NOW)->addDays(730), Enrollment::findOrFail($row->id)->expires_at);
        $this->assertTrue(Enrollment::findOrFail($row->id)->hasAccess());
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
    }

    public function test_kasus_1_pengguna_lama_tanpa_enrollment_juga_mendapat_730_hari(): void
    {
        $course = $this->makeCourse();
        $user = $this->makeUser('student');

        $response = $this->postWebEnroll($user, $course)->assertOk();

        $this->assertFalse($response->json('data.is_new_user'));
        $this->assertSame($this->expectedExpiry(730), $this->rawEnrollment($user, $course)->expires_at);
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
    }

    public function test_baris_baru_lahir_dengan_expires_at_dalam_satu_insert_tanpa_update_susulan(): void
    {
        $course = $this->makeCourse();
        $queries = $this->captureQueries();

        $this->postWebEnroll(['name' => 'Peserta Atomik', 'email' => 'atomik@contoh.test'], $course)->assertOk();

        $writes = $this->writesToEnrollments($queries);
        $this->assertCount(1, $writes, 'Pembuatan = SATU pernyataan tulis ke enrollments (tidak ada jendela "tanpa batas").');
        $this->assertStringStartsWith('insert into `enrollments`', $writes[0]['sql']);
        $this->assertStringContainsString('`expires_at`', $writes[0]['sql']);
        $this->assertContains($this->expectedExpiry(730), $writes[0]['bindings']);
    }

    public function test_expires_at_disimpan_dalam_jam_dinding_zona_waktu_aplikasi_bukan_utc_terpaku(): void
    {
        // Seluruh suite berjalan dengan APP_TIMEZONE=UTC, jadi tanpa tes ini zona yang terpaku 'UTC' di Enrollment::grant tidak
        // terdeteksi. Produksi boleh memakai zona lain (mis. Asia/Jakarta): jam dinding yang tersimpan harus mengikuti config.
        config(['app.timezone' => 'Asia/Jakarta']);
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00:00', 'Asia/Jakarta'));
        $course = $this->makeCourse();

        $this->postWebEnroll(['name' => 'Peserta WIB', 'email' => 'wib@contoh.test'], $course)->assertOk();

        $row = $this->rawEnrollment(User::where('email', 'wib@contoh.test')->firstOrFail(), $course);
        $this->assertSame(
            '2028-12-20 10:00:00',
            $row->expires_at,
            '21 Des 2026 10.00 WIB + 730 hari = 20 Des 2028 10.00 WIB, ditulis dalam jam dinding WIB (bukan UTC 03.00).'
        );
    }

    public function test_nilai_config_dengan_spasi_dan_variasi_hari_dihormati(): void
    {
        $course = $this->makeCourse();

        $this->configureWebEnroll(' 730 ');
        $this->postWebEnroll(['name' => 'A', 'email' => 'a@contoh.test'], $course)->assertOk();
        $this->assertSame($this->expectedExpiry(730), $this->rawEnrollment(User::where('email', 'a@contoh.test')->firstOrFail(), $course)->expires_at);

        $this->configureWebEnroll('365');
        $this->postWebEnroll(['name' => 'B', 'email' => 'b@contoh.test'], $course)->assertOk();
        $this->assertSame($this->expectedExpiry(365), $this->rawEnrollment(User::where('email', 'b@contoh.test')->firstOrFail(), $course)->expires_at);

        $this->configureWebEnroll('3650');
        $this->postWebEnroll(['name' => 'C', 'email' => 'c@contoh.test'], $course)->assertOk();
        $this->assertSame($this->expectedExpiry(3650), $this->rawEnrollment(User::where('email', 'c@contoh.test')->firstOrFail(), $course)->expires_at);

        $this->configureWebEnroll(730);
        $this->postWebEnroll(['name' => 'D', 'email' => 'd@contoh.test'], $course)->assertOk();
        $this->assertSame($this->expectedExpiry(730), $this->rawEnrollment(User::where('email', 'd@contoh.test')->firstOrFail(), $course)->expires_at);
    }

    public function test_payment_ref_tidak_memengaruhi_masa_akses(): void
    {
        $course = $this->makeCourse();

        $this->postWebEnroll(['name' => 'Peserta Ref', 'email' => 'ref@contoh.test', 'payment_ref' => 'INV-123'], $course)->assertOk();

        $this->assertSame($this->expectedExpiry(730), $this->rawEnrollment(User::where('email', 'ref@contoh.test')->firstOrFail(), $course)->expires_at);
    }

    public function test_dua_kursus_berbeda_untuk_pengguna_yang_sama_punya_masa_akses_masing_masing(): void
    {
        $first = $this->makeCourse();
        $second = $this->makeCourse();
        $user = $this->makeUser('student');

        $this->postWebEnroll($user, $first)->assertOk();
        $this->atDay(10);
        $this->postWebEnroll($user, $second)->assertOk();

        $this->assertSame($this->expectedExpiry(730, 0), $this->rawEnrollment($user, $first)->expires_at);
        $this->assertSame($this->expectedExpiry(730, 10), $this->rawEnrollment($user, $second)->expires_at);
        $this->assertSame(1, $this->enrollmentCount($first));
        $this->assertSame(1, $this->enrollmentCount($second));
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 2);
    }

    // ------------------------------------------------------------ Kasus 2-5: baris yang sudah ada tidak disentuh

    public function test_kasus_2_aktif_tanpa_batas_tetap_tanpa_batas_aturan_3(): void
    {
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $enrollment = $this->enrollmentState($user, $course, 'active', null);
        $this->atDay(10);
        $queries = $this->captureQueries();

        $this->postWebEnroll($user, $course)->assertOk();

        $row = $this->rawEnrollment($user, $course);
        $this->assertNull($row->expires_at, 'Enrollment lama dari web yang tanpa batas TIDAK diubah.');
        $this->assertSame('active', $row->status);
        $this->assertSame($enrollment->updated_at->toDateTimeString(), $row->updated_at);
        $this->assertSame([], $this->writesToEnrollments($queries));
        Notification::assertNotSentTo($user, NewEnrollmentNotification::class);
    }

    public function test_kasus_3_aktif_berbatas_hasil_pembelian_lms_tidak_direset_dan_tidak_diperpanjang(): void
    {
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $enrollment = $this->enrollmentState($user, $course, 'active', '2027-06-01 08:30:00');
        $this->atDay(10);
        $queries = $this->captureQueries();

        $this->postWebEnroll($user, $course)->assertOk();

        $row = $this->rawEnrollment($user, $course);
        $this->assertSame('2027-06-01 08:30:00', $row->expires_at, 'Tidak direset ke tanpa batas (aturan 2) dan tidak diperpanjang.');
        $this->assertSame($enrollment->updated_at->toDateTimeString(), $row->updated_at);
        $this->assertSame([], $this->writesToEnrollments($queries));
        Notification::assertNotSentTo($user, NewEnrollmentNotification::class);
    }

    public function test_kasus_4_aktif_yang_sudah_lewat_tetap_lewat_dan_tanpa_email(): void
    {
        $course = $this->makeCourse();
        $expired = $this->makeUser('student');
        $edge = $this->makeUser('student');
        $this->enrollmentState($expired, $course, 'active', '2026-01-01 00:00:00');
        $this->enrollmentState($edge, $course, 'active', self::WEB_NOW);
        $queries = $this->captureQueries();

        $this->postWebEnroll($expired, $course)->assertOk();
        $this->postWebEnroll($edge, $course)->assertOk();

        $this->assertSame('2026-01-01 00:00:00', $this->rawEnrollment($expired, $course)->expires_at);
        $this->assertSame(self::WEB_NOW, $this->rawEnrollment($edge, $course)->expires_at);
        $this->assertFalse(Enrollment::where('user_id', $expired->id)->firstOrFail()->hasAccess(), 'Risiko U-2: pembeli ulang tidak mendapat akses baru dari /enroll.');
        $this->assertFalse(Enrollment::where('user_id', $edge->id)->firstOrFail()->hasAccess());
        $this->assertSame([], $this->writesToEnrollments($queries));
        Notification::assertNotSentTo($expired, NewEnrollmentNotification::class);
        Notification::assertNotSentTo($edge, NewEnrollmentNotification::class);
    }

    public function test_kasus_4_enroll_ulang_untuk_baris_habis_mencatat_satu_notice_berisi_hanya_id_enrollment_dan_kursus(): void
    {
        // Usulan keputusan U-2: responsnya tetap sukses dan akses tidak pulih, jadi operator hanya bisa tahu lewat log.
        $records = $this->captureLogRecords();
        $course = $this->makeCourse();
        $expired = $this->makeUser('student');
        $edge = $this->makeUser('student');
        $done = $this->makeUser('student');
        $a = $this->enrollmentState($expired, $course, 'active', '2026-01-01 00:00:00');
        $b = $this->enrollmentState($edge, $course, 'active', self::WEB_NOW);
        $c = $this->enrollmentState($done, $course, 'completed', '2026-01-01 00:00:00');
        $queries = $this->captureQueries();

        foreach ([$expired, $edge, $done] as $user) {
            $this->postWebEnroll($user, $course)->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('message', 'Pendaftaran berhasil. Pengguna sudah terdaftar di LMS.');
        }

        $notices = $this->noticesIn($records);
        $this->assertCount(3, $notices, 'Satu notice per panggilan untuk baris yang sudah habis.');
        foreach ([$a, $b, $c] as $i => $enrollment) {
            $this->assertSame(['enrollment_id' => $enrollment->id, 'course_id' => $course->id], $notices[$i][2], 'Konteks hanya id enrollment dan id kursus.');
        }
        $semua = json_encode($records->getArrayCopy());
        foreach ([$expired, $edge, $done] as $user) {
            $this->assertStringNotContainsString($user->email, $semua);
            $this->assertStringNotContainsString($user->name, $semua);
        }
        $this->assertStringNotContainsString(self::WEB_KEY, $semua);
        $this->assertSame([], $this->writesToEnrollments($queries), 'Mencatat notice tidak menulis apa pun ke enrollments.');
        $this->assertSame('2026-01-01 00:00:00', $this->rawEnrollment($expired, $course)->expires_at);
        Notification::assertNothingSent();
    }

    public function test_notice_u2_tidak_muncul_untuk_baris_yang_baru_dibuat_masih_berlaku_tanpa_batas_atau_dipulihkan(): void
    {
        $records = $this->captureLogRecords();
        $course = $this->makeCourse();
        $active = $this->makeUser('student');
        $unlimited = $this->makeUser('student');
        $done = $this->makeUser('student');
        $cancelled = $this->makeUser('student');
        $this->enrollmentState($active, $course, 'active', '2027-06-01 00:00:00');
        $this->enrollmentState($unlimited, $course, 'active', null);
        $this->enrollmentState($done, $course, 'completed', '2027-06-01 00:00:00');
        $this->enrollmentState($cancelled, $course, 'cancelled', '2026-01-01 00:00:00');

        $this->postWebEnroll(['name' => 'Peserta Baru', 'email' => 'baru@contoh.test'], $course)->assertOk();
        foreach ([$active, $unlimited, $done, $cancelled] as $user) {
            $this->postWebEnroll($user, $course)->assertOk();
        }

        $this->assertSame([], $this->noticesIn($records), 'Baru dibuat, berlaku, tanpa batas, dan cancelled yang diaktifkan kembali tidak memicu notice.');
    }

    public function test_notice_u2_hanya_muncul_sesudah_hari_ke_730_pada_peserta_yang_didaftarkan_lewat_enroll(): void
    {
        $records = $this->captureLogRecords();
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $this->postWebEnroll($user, $course)->assertOk();

        $this->atDay(10);
        $this->postWebEnroll($user, $course)->assertOk();
        $this->atDay(729);
        $this->postWebEnroll($user, $course)->assertOk();
        $this->assertSame([], $this->noticesIn($records), 'Selama akses berlaku tidak ada notice.');

        $this->atDay(731);
        $this->postWebEnroll($user, $course)->assertOk();
        $this->assertCount(1, $this->noticesIn($records));
        $this->assertSame($this->expectedExpiry(730), $this->rawEnrollment($user, $course)->expires_at, 'Tidak diperpanjang dan tidak dipulihkan.');
    }

    public function test_saluran_log_yang_gagal_menulis_notice_tidak_menggagalkan_enroll_ulang_baris_habis(): void
    {
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $this->enrollmentState($user, $course, 'active', '2026-01-01 00:00:00');
        config([
            'logging.default' => 'l8_rusak',
            'logging.channels.l8_rusak' => ['driver' => 'single', 'path' => '/proc/tidak-ada/l8/laravel.log'],
        ]);
        app('log')->forgetChannel('l8_rusak');

        $this->postWebEnroll($user, $course)->assertOk()->assertJsonPath('success', true);

        $this->assertSame('2026-01-01 00:00:00', $this->rawEnrollment($user, $course)->expires_at);
        $this->assertSame(1, $this->enrollmentCount($course));
    }

    public function test_kasus_5_completed_tidak_berubah_sama_sekali(): void
    {
        $course = $this->makeCourse();
        $unlimited = $this->makeUser('student');
        $limited = $this->makeUser('student');
        $lapsed = $this->makeUser('student');
        $this->enrollmentState($unlimited, $course, 'completed', null);
        $this->enrollmentState($limited, $course, 'completed', '2027-06-01 00:00:00');
        $this->enrollmentState($lapsed, $course, 'completed', '2026-01-01 00:00:00');
        $this->atDay(10);
        $queries = $this->captureQueries();

        foreach ([$unlimited, $limited, $lapsed] as $user) {
            $this->postWebEnroll($user, $course)->assertOk();
            Notification::assertNotSentTo($user, NewEnrollmentNotification::class);
        }

        $this->assertNull($this->rawEnrollment($unlimited, $course)->expires_at);
        $this->assertSame('2027-06-01 00:00:00', $this->rawEnrollment($limited, $course)->expires_at);
        $this->assertSame('2026-01-01 00:00:00', $this->rawEnrollment($lapsed, $course)->expires_at);
        foreach ([$unlimited, $limited, $lapsed] as $user) {
            $this->assertSame('completed', $this->rawEnrollment($user, $course)->status);
        }
        $this->assertSame([], $this->writesToEnrollments($queries));
    }

    // ------------------------------------------------------------ Kasus 6-7: cancelled diaktifkan kembali (usulan U-1)

    /** @return array<string, array{0: ?string}> */
    public static function batasLamaPadaCancelled(): array
    {
        return [
            'tanpa batas' => [null],
            'batas lama yang masih berlaku' => ['2027-06-01 00:00:00'],
            'batas lama yang sudah lewat' => ['2026-01-01 00:00:00'],
        ];
    }

    #[DataProvider('batasLamaPadaCancelled')]
    public function test_kasus_6_dan_7_cancelled_diaktifkan_kembali_dengan_730_hari_dan_satu_email(?string $oldExpiry): void
    {
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $enrollment = $this->enrollmentState($user, $course, 'cancelled', $oldExpiry);
        $enrolledAt = $this->rawEnrollment($user, $course)->enrolled_at;
        $this->atDay(10);

        $this->postWebEnroll($user, $course)->assertOk();

        $row = $this->rawEnrollment($user, $course);
        $this->assertSame('active', $row->status);
        $this->assertSame($this->expectedExpiry(730, 10), $row->expires_at);
        $this->assertSame($enrolledAt, $row->enrolled_at, 'enrolled_at tidak berubah pada reaktivasi.');
        $this->assertTrue(Enrollment::findOrFail($enrollment->id)->hasAccess());
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);

        // Panggilan ulang tidak menggeser apa pun dan tidak mengirim email lagi.
        $this->atDay(20);
        $this->postWebEnroll($user, $course)->assertOk();
        $this->assertSame($this->expectedExpiry(730, 10), $this->rawEnrollment($user, $course)->expires_at);
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
    }

    // ------------------------------------------------------------ Kasus 8: panggilan ulang idempoten

    /** @return array<string, array{0: int}> hari (sejak pendaftaran pertama) saat /enroll dipanggil lagi */
    public static function hariPanggilanUlang(): array
    {
        return [
            'segera (hari ke-0)' => [0],
            'hari ke-10' => [10],
            'hari ke-100' => [100],
            'hari ke-729 (sehari sebelum habis)' => [729],
            'hari ke-730 (tepat habis)' => [730],
            'hari ke-800 (sudah lewat)' => [800],
        ];
    }

    #[DataProvider('hariPanggilanUlang')]
    public function test_kasus_8_panggilan_ulang_tidak_mengubah_expires_at_tidak_menggandakan_baris_dan_tidak_mengirim_email_lagi(int $day): void
    {
        $course = $this->makeCourse();
        $payload = ['name' => 'Peserta Retry', 'email' => 'retry@contoh.test'];
        $this->postWebEnroll($payload, $course)->assertOk()->assertJsonPath('data.is_new_user', true);
        $user = User::where('email', 'retry@contoh.test')->firstOrFail();
        $before = $this->rawEnrollment($user, $course);

        $this->atDay($day);
        $queries = $this->captureQueries();
        $this->postWebEnroll($payload, $course)->assertOk()->assertJsonPath('data.is_new_user', false);

        $after = $this->rawEnrollment($user, $course);
        $this->assertSame($this->expectedExpiry(730, 0), $after->expires_at, 'Panggilan ulang BUKAN perpanjangan (aturan 2).');
        $this->assertEquals($before, $after, 'Baris tidak berubah sama sekali, termasuk updated_at.');
        $this->assertSame(1, $this->enrollmentCount($course));
        $this->assertSame([], $this->writesToEnrollments($queries));
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
    }

    // ------------------------------------------------------------ Respons dan validasi

    public function test_bentuk_respons_json_sama_persis_di_kedua_mode(): void
    {
        $course = $this->makeCourse();
        $existing = $this->makeUser('student');
        $existingToo = $this->makeUser('student');
        $shape = fn (array $json) => [
            array_keys($json),
            array_keys($json['data']),
            array_keys($json['data']['user']),
            $json['success'],
            $json['message'],
            $json['is_new_user'],
            $json['enrolled'],
        ];

        $this->configureWebEnroll(null);
        $newOff = $this->postWebEnroll(['name' => 'Peserta Satu', 'email' => 'satu@contoh.test'], $course)->assertOk()->json();
        $oldOff = $this->postWebEnroll($existing, $course)->assertOk()->json();

        $this->configureWebEnroll('730');
        $newOn = $this->postWebEnroll(['name' => 'Peserta Dua', 'email' => 'dua@contoh.test'], $course)->assertOk()->json();
        $oldOn = $this->postWebEnroll($existingToo, $course)->assertOk()->json();
        $repeatOn = $this->postWebEnroll($existingToo, $course)->assertOk()->json();

        $this->assertSame($shape($newOff), $shape($newOn));
        $this->assertSame($shape($oldOff), $shape($oldOn));
        $this->assertSame($shape($oldOff), $shape($repeatOn));
        $this->assertSame(['success', 'message', 'data', 'is_new_user', 'enrolled', 'user'], array_keys($newOn));
        $this->assertArrayNotHasKey('expires_at', $newOn);
        $this->assertArrayNotHasKey('expires_at', $newOn['data']);
        $this->assertStringNotContainsString('expires', json_encode($newOn));
    }

    public function test_validasi_dan_autentikasi_tidak_berubah_pada_mode_aktif(): void
    {
        $course = $this->makeCourse();

        $this->postJson('/api/v1/enroll', ['name' => 'A', 'email' => 'a@contoh.test', 'course_id' => $course->id])->assertStatus(401);
        $this->postJson('/api/v1/enroll', ['name' => 'A', 'email' => 'a@contoh.test', 'course_id' => $course->id], ['X-API-KEY' => 'salah'])->assertStatus(401);
        $this->postJson('/api/v1/enroll', ['email' => 'a@contoh.test'], ['X-API-KEY' => self::WEB_KEY])->assertStatus(422)->assertJsonPath('message', 'Nama wajib diisi.');
        $this->postJson('/api/v1/enroll', ['name' => 'A', 'email' => 'bukan-email', 'course_id' => $course->id], ['X-API-KEY' => self::WEB_KEY])
            ->assertStatus(422)->assertJsonPath('message', 'Format Email tidak valid.');
        $this->postJson('/api/v1/enroll', ['name' => 'A', 'email' => 'a@contoh.test', 'course_id' => 999999], ['X-API-KEY' => self::WEB_KEY])
            ->assertStatus(422)->assertJsonPath('message', 'Kursus tidak ditemukan di LMS.');

        $this->assertSame(0, $this->enrollmentCount($course));
        $this->assertSame(0, User::where('email', 'a@contoh.test')->count());
    }

    // ------------------------------------------------------------ Kontrak Enrollment::grant yang dipakai L-8

    public function test_kontrak_grant_expires_at_hanya_untuk_baris_baru_dan_tidak_menyentuh_baris_yang_ada(): void
    {
        $course = $this->makeCourse();
        $proposed = Carbon::parse(self::WEB_NOW)->addDays(730);

        $fresh = Enrollment::grant($this->makeUser('student')->id, $course->id, $proposed);
        $this->assertTrue($fresh->wasRecentlyCreated);
        $this->assertEquals($proposed, $fresh->fresh()->expires_at);

        $cases = [
            ['active', null, null],
            ['active', '2027-06-01 00:00:00', '2027-06-01 00:00:00'],
            ['completed', null, null],
            ['completed', '2026-01-01 00:00:00', '2026-01-01 00:00:00'],
        ];
        foreach ($cases as [$status, $before, $expected]) {
            $user = $this->makeUser('student');
            $this->enrollmentState($user, $course, $status, $before);

            $enrollment = Enrollment::grant($user->id, $course->id, $proposed);

            $this->assertFalse($enrollment->wasRecentlyCreated);
            $this->assertFalse($enrollment->wasChanged('status'));
            $this->assertSame($expected, $this->rawEnrollment($user, $course)->expires_at, "{$status} tidak boleh disentuh oleh grant().");
            $this->assertSame($status, $this->rawEnrollment($user, $course)->status);
        }

        // cancelled: status diaktifkan, expires_at TIDAK disentuh (itu sebabnya controller memanggil setExpiry sendiri).
        $user = $this->makeUser('student');
        $this->enrollmentState($user, $course, 'cancelled', '2027-06-01 00:00:00');
        $reactivated = Enrollment::grant($user->id, $course->id, $proposed);
        $this->assertTrue($reactivated->wasChanged('status'));
        $this->assertSame('active', $this->rawEnrollment($user, $course)->status);
        $this->assertSame('2027-06-01 00:00:00', $this->rawEnrollment($user, $course)->expires_at);
    }

    // ------------------------------------------------------------ Atomik dan serentak

    public function test_reaktivasi_menulis_status_dan_expires_at_dalam_transaksi_yang_sama(): void
    {
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $this->enrollmentState($user, $course, 'cancelled', '2027-06-01 00:00:00');
        $baseline = DB::transactionLevel();
        $queries = $this->captureQueries();

        $this->postWebEnroll($user, $course)->assertOk();

        $writes = $this->writesToEnrollments($queries);
        $this->assertCount(2, $writes);
        $this->assertStringContainsString('`status`', $writes[0]['sql']);
        $this->assertStringContainsString('`expires_at`', $writes[1]['sql']);
        $this->assertGreaterThan($baseline, $writes[0]['level'], 'UPDATE status berjalan di dalam transaksi controller.');
        $this->assertSame($writes[0]['level'], $writes[1]['level'], 'setExpiry berjalan di transaksi yang sama dengan UPDATE status.');
    }

    public function test_reaktivasi_dibatalkan_seluruhnya_bila_penulisan_expires_at_gagal(): void
    {
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $this->enrollmentState($user, $course, 'cancelled', '2027-06-01 00:00:00');
        $logs = new \ArrayObject;
        Event::listen(MessageLogged::class, function (MessageLogged $log) use ($logs) {
            $logs[] = json_encode([$log->level, (string) $log->message, $log->context]);
        });
        // Paksa kegagalan SESUDAH UPDATE expires_at berjalan: transaksi controller harus membatalkan juga UPDATE status.
        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with($query->sql, 'update `enrollments` set `expires_at`')) {
                throw new \RuntimeException('gagal buatan uji');
            }
        });

        $this->postWebEnroll($user, $course)->assertStatus(500)->assertJson(['success' => false, 'message' => 'Pendaftaran ke LMS gagal diproses. Silakan coba lagi.']);

        $row = $this->rawEnrollment($user, $course);
        $this->assertSame('cancelled', $row->status, 'Status tidak boleh tertinggal aktif tanpa batas baru.');
        $this->assertSame('2027-06-01 00:00:00', $row->expires_at);
        Notification::assertNotSentTo($user, NewEnrollmentNotification::class);
        $this->assertStringNotContainsString($user->email, implode(' ', $logs->getArrayCopy()), 'Log galat tidak memuat email peserta.');
    }

    public function test_reaktivasi_serentak_yang_kalah_tidak_menulis_expires_at_dan_tidak_mengirim_email(): void
    {
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $enrollment = $this->enrollmentState($user, $course, 'cancelled', null);
        $winnerExpiry = '2028-01-01 00:00:00';

        // Simulasi balapan: tepat setelah request ini membaca baris 'cancelled', request lain sudah mengaktifkannya (dan menetapkan
        // masa aksesnya sendiri).
        $raced = false;
        Enrollment::retrieved(function ($model) use (&$raced, $enrollment, $winnerExpiry) {
            if (! $raced && $model->id === $enrollment->id) {
                $raced = true;
                DB::table('enrollments')->where('id', $enrollment->id)->update(['status' => 'active', 'expires_at' => $winnerExpiry]);
            }
        });
        $queries = $this->captureQueries();

        $this->postWebEnroll($user, $course)->assertOk();

        $this->assertTrue($raced);
        $row = $this->rawEnrollment($user, $course);
        $this->assertSame('active', $row->status);
        $this->assertSame($winnerExpiry, $row->expires_at, 'Yang kalah balapan tidak menimpa masa akses pemenang.');
        // UPDATE bersyarat milik grant() (WHERE status = 'cancelled') tetap dijalankan tetapi memengaruhi 0 baris; setExpiry TIDAK dipanggil.
        $setExpiry = array_filter($queries->getArrayCopy(), fn (array $q) => str_starts_with($q['sql'], 'update `enrollments` set `expires_at`'));
        $this->assertSame([], array_values($setExpiry), 'Yang kalah tidak memanggil setExpiry.');
        Notification::assertNotSentTo($user, NewEnrollmentNotification::class);
    }

    // ------------------------------------------------------------ Dampak lintas fitur (tipis)

    public function test_batas_akses_730_hari_akses_berlaku_sampai_sehari_sebelum_hari_ke_730(): void
    {
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $this->postWebEnroll($user, $course)->assertOk();
        $id = $this->rawEnrollment($user, $course)->id;

        $this->atDay(729);
        $this->assertTrue(Enrollment::findOrFail($id)->hasAccess());
        $this->assertTrue(Enrollment::userHasAccess($user->id, $course->id));

        $this->atDay(730);
        $this->assertFalse(Enrollment::findOrFail($id)->hasAccess(), 'Tepat pada expires_at akses sudah habis.');
        $this->assertFalse(Enrollment::userHasAccess($user->id, $course->id));
        $this->assertTrue(Enrollment::findOrFail($id)->isExpired());
        $this->assertSame(1, Enrollment::enrolled()->where('user_id', $user->id)->count(), 'Kelas habis tetap tampil di daftar "kelas saya".');
        $this->assertSame(1, Enrollment::expired()->where('user_id', $user->id)->count());
    }

    public function test_peserta_web_masuk_jendela_perpanjangan_30_hari_terakhir_dan_boleh_diperpanjang_lewat_pembelian_lms(): void
    {
        $course = $this->makeCourse(null, ['access_duration_days' => 365]);
        $user = $this->makeUser('student');
        $this->postWebEnroll($user, $course)->assertOk();
        $id = $this->rawEnrollment($user, $course)->id;

        $this->atDay(699);
        $this->assertFalse(Enrollment::findOrFail($id)->inRenewalWindow());
        $this->assertFalse(Enrollment::findOrFail($id)->canRenew());

        $this->atDay(701);
        $this->assertTrue(Enrollment::findOrFail($id)->inRenewalWindow());
        $this->assertTrue(Enrollment::findOrFail($id)->canRenew());

        // Jalur LMS yang ada (grantByPurchase) memperpanjang dari tanggal habis tanpa galat.
        $renewed = Enrollment::grantByPurchase($user->id, $course->id);
        $this->assertFalse($renewed->wasRecentlyCreated);
        $this->assertSame($this->expectedExpiry(730 + 365), $this->rawEnrollment($user, $course)->expires_at);
        $this->assertSame(1, $this->enrollmentCount($course));

        // Sesudah diperpanjang, /enroll ulang tetap tidak mengubah apa pun.
        $this->postWebEnroll($user, $course)->assertOk();
        $this->assertSame($this->expectedExpiry(730 + 365), $this->rawEnrollment($user, $course)->expires_at);
    }

    public function test_pengingat_30_hari_memasukkan_peserta_web_berbatas_pada_hari_yang_benar_dan_tidak_yang_tanpa_batas(): void
    {
        $course = $this->makeCourse();
        $limited = $this->makeUser('student');
        $unlimited = $this->makeUser('student');
        $this->postWebEnroll($limited, $course)->assertOk();
        $this->enrollmentState($unlimited, $course, 'active', null);

        $this->atDay(100);
        $this->artisan('enrollments:remind-expiring', ['--dry-run' => true])->expectsOutputToContain('Memenuhi syarat           : 0')->assertSuccessful();
        $this->artisan('enrollments:remind-expiring')->assertSuccessful();
        Notification::assertNotSentTo($limited, ExpiringAccessReminderNotification::class);

        $this->atDay(701); // 29 hari sebelum habis
        $this->artisan('enrollments:remind-expiring', ['--dry-run' => true])->expectsOutputToContain('Memenuhi syarat           : 1')->assertSuccessful();
        $this->artisan('enrollments:remind-expiring')->assertSuccessful();

        Notification::assertSentToTimes($limited, ExpiringAccessReminderNotification::class, 1);
        Notification::assertNotSentTo($unlimited, ExpiringAccessReminderNotification::class);
    }

    public function test_admin_tetap_bisa_memulihkan_peserta_web_yang_sudah_habis_lewat_kolom_akses(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $this->postWebEnroll($user, $course)->assertOk();
        $enrollment = Enrollment::where('user_id', $user->id)->firstOrFail();
        $this->atDay(731);
        $this->assertFalse($enrollment->fresh()->hasAccess());

        // Pendaftaran manual untuk yang sudah terdaftar ditolak, dengan petunjuk ke kolom "Akses s.d.".
        $component = Livewire::actingAs($admin)->test(ManualEnrollment::class)
            ->set('selectedUserId', $user->id)->set('selectedCourseId', $course->id)->set('reason', 'Pembelian ulang di web utama')
            ->call('enroll')
            ->assertSee('sudah terdaftar di kursus')
            ->assertSee('Masa aksesnya sudah habis: ubah batas aksesnya lewat kolom');
        $this->assertSame(1, $this->enrollmentCount($course));

        // Jalur pemulihan: admin mengubah batas akses.
        $component->call('startEditExpiry', $enrollment->id)->set('editingExpiryDate', '2029-12-31')->call('saveExpiry')->assertHasNoErrors();
        $this->assertTrue($enrollment->fresh()->hasAccess());
    }

    // ------------------------------------------------------------ Dimatikan kembali

    public function test_mematikan_kembali_tidak_membatalkan_yang_sudah_berbatas_tetapi_enroll_ulang_menghapus_batasnya(): void
    {
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $this->postWebEnroll($user, $course)->assertOk();
        $this->assertSame($this->expectedExpiry(730), $this->rawEnrollment($user, $course)->expires_at);

        // Config dikosongkan: baris yang sudah berbatas TETAP berbatas (tidak ada yang dihapus massal)...
        $this->configureWebEnroll('');
        $this->assertSame($this->expectedExpiry(730), $this->rawEnrollment($user, $course)->expires_at);

        // ...tetapi /enroll ulang saat mode mati kembali ke perilaku E17: batasnya di-reset menjadi tanpa batas.
        $this->postWebEnroll($user, $course)->assertOk();
        $this->assertNull($this->rawEnrollment($user, $course)->expires_at);
    }
}
