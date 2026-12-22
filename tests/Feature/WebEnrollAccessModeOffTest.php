<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\NewEnrollmentNotification;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\Feature\Security\PostsWebEnroll;
use Tests\TestCase;

/**
 * L-8, MODE MATI (bawaan): WEB_ENROLL_ACCESS_DAYS kosong/tidak ada/0/tidak valid harus berperilaku PERSIS seperti E17 sebelum L-8:
 * peserta dari web utama tanpa batas waktu, dan enrollment berbatas (mis. hasil pembelian LMS) di-reset menjadi tanpa batas.
 *
 * Tes lama (EnrollmentAccessExpiryTest::test_pendaftaran_dari_api_web_utama_tanpa_batas_...) tetap lulus tanpa diubah; berkas ini
 * menambah matriks yang sama untuk SEMUA bentuk konfigurasi mati dan membandingkannya dengan blok E17 lama yang disalin apa adanya.
 */
class WebEnrollAccessModeOffTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;
    use PostsWebEnroll;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::WEB_NOW);
        Notification::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array<string, array{0: mixed}> semua bentuk konfigurasi yang harus berarti MODE MATI */
    public static function konfigurasiMati(): array
    {
        return [
            'env tidak ada (null)' => [null],
            'env kosong' => [''],
            'hanya spasi' => ['   '],
            'nol' => ['0'],
            'negatif' => ['-5'],
            'teks' => ['abc'],
            'pecahan' => ['7.5'],
            'pecahan 730.5' => ['730.5'],
            'di atas batas wajar' => ['3651'],
            'angka besar 99999' => ['99999'],
            'boolean true' => [true],
            'boolean false' => [false],
        ];
    }

    /**
     * Blok E17 SEBELUM L-8, disalin apa adanya dari EnrollmentApiController (dua pernyataan). Dipakai sebagai acuan diferensial.
     */
    private function legacyE17Block(User $user, Course $course): Enrollment
    {
        $enrollment = Enrollment::grant($user->id, $course->id);

        if ($enrollment->expires_at !== null) {
            $enrollment->setExpiry(null);
        }

        return $enrollment;
    }

    /** @return array<string, array{0: string, 1: ?string}> keadaan awal baris enrollment: [status, expires_at] */
    public static function keadaanAwal(): array
    {
        return [
            'active tanpa batas' => ['active', null],
            'active berbatas masih berlaku (pembelian LMS)' => ['active', '2027-06-01 00:00:00'],
            'active sudah lewat' => ['active', '2026-01-01 00:00:00'],
            'active tepat habis sekarang' => ['active', self::WEB_NOW],
            'completed tanpa batas' => ['completed', null],
            'completed berbatas berlaku' => ['completed', '2027-06-01 00:00:00'],
            'completed sudah lewat' => ['completed', '2026-01-01 00:00:00'],
            'cancelled tanpa batas' => ['cancelled', null],
            'cancelled berbatas lama' => ['cancelled', '2027-06-01 00:00:00'],
            'cancelled berbatas lewat' => ['cancelled', '2026-01-01 00:00:00'],
        ];
    }

    // ------------------------------------------------------------ Matriks kasus (nilai emas E17)

    #[DataProvider('konfigurasiMati')]
    public function test_kasus_1_baris_baru_mode_mati_ditulis_dengan_satu_insert_tanpa_tanggal_dan_tanpa_update_susulan(mixed $config): void
    {
        // Mode mati harus persis E17 juga di tingkat kueri: baris baru lahir tanpa batas. Bila ia lahir membawa sekarang + 730 lalu
        // di-reset oleh UPDATE susulan, keadaan akhirnya sama tetapi ada jendela berbatas dan satu tulisan ekstra.
        $this->configureWebEnroll($config);
        $course = $this->makeCourse();
        $writes = [];
        DB::listen(function (QueryExecuted $query) use (&$writes) {
            if (preg_match('/^(insert into|update|delete from) `enrollments`/', $query->sql) === 1) {
                $writes[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
            }
        });

        $this->postWebEnroll(['name' => 'Peserta Baru', 'email' => 'baru@contoh.test'], $course)->assertOk();

        $this->assertCount(1, $writes, 'Satu tulisan ke enrollments (INSERT), tanpa UPDATE susulan.');
        $this->assertStringStartsWith('insert into `enrollments`', $writes[0]['sql']);
        foreach ($writes[0]['bindings'] as $binding) {
            $this->assertFalse(is_string($binding) && str_starts_with($binding, '2028-'), 'INSERT tidak membawa tanggal sekarang + 730 hari.');
        }
        $this->assertNull($this->rawEnrollment(User::where('email', 'baru@contoh.test')->firstOrFail(), $course)->expires_at);
    }

    public function test_mode_mati_tidak_mencatat_notice_u2_pada_baris_habis_karena_akses_dipulihkan(): void
    {
        $this->configureWebEnroll(null);
        $records = new \ArrayObject;
        Event::listen(MessageLogged::class, function (MessageLogged $log) use ($records) {
            $records[] = $log->level;
        });
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $this->enrollmentState($user, $course, 'active', '2026-01-01 00:00:00');

        $this->postWebEnroll($user, $course)->assertOk();

        $this->assertNull($this->rawEnrollment($user, $course)->expires_at, 'Mode mati: akses yang habis dipulihkan menjadi tanpa batas (E17).');
        $this->assertSame([], $records->getArrayCopy(), 'Mode mati tidak menambah catatan log apa pun.');
    }

    #[DataProvider('konfigurasiMati')]
    public function test_kasus_1_belum_ada_dibuat_aktif_tanpa_batas_dan_satu_email(mixed $config): void
    {
        $this->configureWebEnroll($config);
        $course = $this->makeCourse();

        $this->postWebEnroll(['name' => 'Peserta Baru', 'email' => 'baru@contoh.test'], $course)->assertOk()->assertJsonPath('data.is_new_user', true);

        $user = User::where('email', 'baru@contoh.test')->firstOrFail();
        $row = $this->rawEnrollment($user, $course);
        $this->assertSame('active', $row->status);
        $this->assertNull($row->expires_at);
        $this->assertTrue(Enrollment::findOrFail($row->id)->hasAccess());
        $this->assertSame(1, $this->enrollmentCount($course));
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
    }

    #[DataProvider('konfigurasiMati')]
    public function test_kasus_2_aktif_tanpa_batas_tidak_berubah_dan_tanpa_email(mixed $config): void
    {
        $this->configureWebEnroll($config);
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $enrollment = $this->enrollmentState($user, $course, 'active', null);
        Carbon::setTestNow(Carbon::parse(self::WEB_NOW)->addDay()); // bila ada tulis, updated_at akan bergeser

        $this->postWebEnroll($user, $course)->assertOk();

        $row = $this->rawEnrollment($user, $course);
        $this->assertSame('active', $row->status);
        $this->assertNull($row->expires_at);
        $this->assertSame($enrollment->updated_at->toDateTimeString(), $row->updated_at, 'Tanpa tulis ke baris yang sudah tanpa batas.');
        Notification::assertNotSentTo($user, NewEnrollmentNotification::class);
    }

    #[DataProvider('konfigurasiMati')]
    public function test_kasus_3_aktif_berbatas_hasil_pembelian_lms_direset_menjadi_tanpa_batas(mixed $config): void
    {
        $this->configureWebEnroll($config);
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $this->enrollmentState($user, $course, 'active', '2027-06-01 00:00:00');

        $this->postWebEnroll($user, $course)->assertOk();

        $row = $this->rawEnrollment($user, $course);
        $this->assertSame('active', $row->status);
        $this->assertNull($row->expires_at, 'Perilaku E17 yang dikunci: enrollment berbatas direset menjadi tanpa batas.');
        Notification::assertNotSentTo($user, NewEnrollmentNotification::class);
    }

    #[DataProvider('konfigurasiMati')]
    public function test_kasus_4_aktif_yang_sudah_lewat_dipulihkan_menjadi_tanpa_batas(mixed $config): void
    {
        $this->configureWebEnroll($config);
        $course = $this->makeCourse();
        $user = $this->makeUser('student');
        $enrollment = $this->enrollmentState($user, $course, 'active', '2026-01-01 00:00:00');
        $this->assertFalse($enrollment->hasAccess());

        $this->postWebEnroll($user, $course)->assertOk();

        $this->assertNull($this->rawEnrollment($user, $course)->expires_at);
        $this->assertTrue(Enrollment::findOrFail($enrollment->id)->hasAccess());
        Notification::assertNotSentTo($user, NewEnrollmentNotification::class);
    }

    #[DataProvider('konfigurasiMati')]
    public function test_kasus_5_completed_berbatas_menjadi_tanpa_batas_dan_status_tetap_completed(mixed $config): void
    {
        $this->configureWebEnroll($config);
        $course = $this->makeCourse();
        $limited = $this->makeUser('student');
        $unlimited = $this->makeUser('student');
        $this->enrollmentState($limited, $course, 'completed', '2027-06-01 00:00:00');
        $this->enrollmentState($unlimited, $course, 'completed', null);

        $this->postWebEnroll($limited, $course)->assertOk();
        $this->postWebEnroll($unlimited, $course)->assertOk();

        foreach ([$limited, $unlimited] as $user) {
            $row = $this->rawEnrollment($user, $course);
            $this->assertSame('completed', $row->status, 'completed tidak pernah diturunkan.');
            $this->assertNull($row->expires_at);
            Notification::assertNotSentTo($user, NewEnrollmentNotification::class);
        }
    }

    #[DataProvider('konfigurasiMati')]
    public function test_kasus_6_dan_7_cancelled_diaktifkan_kembali_tanpa_batas_dengan_satu_email(mixed $config): void
    {
        $this->configureWebEnroll($config);
        $course = $this->makeCourse();
        $withoutLimit = $this->makeUser('student');
        $withOldLimit = $this->makeUser('student');
        $this->enrollmentState($withoutLimit, $course, 'cancelled', null);
        $this->enrollmentState($withOldLimit, $course, 'cancelled', '2027-06-01 00:00:00');

        $this->postWebEnroll($withoutLimit, $course)->assertOk();
        $this->postWebEnroll($withOldLimit, $course)->assertOk();

        foreach ([$withoutLimit, $withOldLimit] as $user) {
            $row = $this->rawEnrollment($user, $course);
            $this->assertSame('active', $row->status);
            $this->assertNull($row->expires_at);
            Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
        }
    }

    #[DataProvider('konfigurasiMati')]
    public function test_kasus_8_panggilan_ulang_tidak_menggandakan_baris_atau_email(mixed $config): void
    {
        $this->configureWebEnroll($config);
        $course = $this->makeCourse();

        $payload = ['name' => 'Peserta Retry', 'email' => 'retry@contoh.test'];
        $this->postWebEnroll($payload, $course)->assertOk()->assertJsonPath('data.is_new_user', true);
        $this->postWebEnroll($payload, $course)->assertOk()->assertJsonPath('data.is_new_user', false);
        Carbon::setTestNow(Carbon::parse(self::WEB_NOW)->addDays(10));
        $this->postWebEnroll($payload, $course)->assertOk()->assertJsonPath('data.is_new_user', false);

        $user = User::where('email', 'retry@contoh.test')->firstOrFail();
        $this->assertSame(1, $this->enrollmentCount($course));
        $this->assertNull($this->rawEnrollment($user, $course)->expires_at);
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
    }

    // ------------------------------------------------------------ Pembanding diferensial dengan blok E17 lama

    #[DataProvider('keadaanAwal')]
    public function test_hasil_http_identik_dengan_blok_e17_lama_pada_baris_kembar(string $status, ?string $expiresAt): void
    {
        foreach ([null, '', '0', 'abc', '3651'] as $config) {
            $this->configureWebEnroll($config);
            $course = $this->makeCourse();
            $viaHttp = $this->makeUser('student');
            $viaLegacy = $this->makeUser('student');
            $this->enrollmentState($viaHttp, $course, $status, $expiresAt);
            $this->enrollmentState($viaLegacy, $course, $status, $expiresAt);

            $this->postWebEnroll($viaHttp, $course)->assertOk();
            $legacy = $this->legacyE17Block($viaLegacy, $course);
            $legacyChangedAccess = $legacy->wasRecentlyCreated || $legacy->wasChanged('status');

            $http = $this->rawEnrollment($viaHttp, $course);
            $reference = $this->rawEnrollment($viaLegacy, $course);

            $this->assertSame($reference->status, $http->status, "status berbeda (konfigurasi ".var_export($config, true).')');
            $this->assertSame($reference->expires_at, $http->expires_at, 'expires_at berbeda');
            $this->assertSame($reference->enrolled_at, $http->enrolled_at, 'enrolled_at berbeda');
            // Email hanya bila akses benar-benar berubah: sama dengan keputusan blok lama.
            $legacyChangedAccess
                ? Notification::assertSentToTimes($viaHttp, NewEnrollmentNotification::class, 1)
                : Notification::assertNotSentTo($viaHttp, NewEnrollmentNotification::class);
        }
    }

    public function test_enrollment_baru_pada_mode_mati_sama_dengan_blok_e17_lama(): void
    {
        $this->configureWebEnroll(null);
        $course = $this->makeCourse();
        $viaLegacy = $this->makeUser('student');

        $this->postWebEnroll(['name' => 'Baru Lewat Http', 'email' => 'http@contoh.test'], $course)->assertOk();
        $this->legacyE17Block($viaLegacy, $course);

        $http = $this->rawEnrollment(User::where('email', 'http@contoh.test')->firstOrFail(), $course);
        $reference = $this->rawEnrollment($viaLegacy, $course);
        $this->assertSame([$reference->status, $reference->expires_at, $reference->enrolled_at], [$http->status, $http->expires_at, $http->enrolled_at]);
    }

    // ------------------------------------------------------------ Respons

    public function test_bentuk_respons_json_mode_mati_tetap_sama_dengan_kontrak(): void
    {
        $this->configureWebEnroll(null);
        $course = $this->makeCourse();
        $existing = $this->makeUser('student');

        $new = $this->postWebEnroll(['name' => 'Peserta Respons', 'email' => 'respons@contoh.test'], $course)->assertOk()->json();
        $old = $this->postWebEnroll($existing, $course)->assertOk()->json();

        foreach ([$new, $old] as $json) {
            $this->assertSame(['success', 'message', 'data', 'is_new_user', 'enrolled', 'user'], array_keys($json));
            $this->assertSame(['is_new_user', 'enrolled', 'user'], array_keys($json['data']));
            $this->assertSame(['id', 'name', 'email'], array_keys($json['data']['user']));
            $this->assertSame($json['data'], ['is_new_user' => $json['is_new_user'], 'enrolled' => $json['enrolled'], 'user' => $json['user']]);
            $this->assertArrayNotHasKey('expires_at', $json);
            $this->assertArrayNotHasKey('expires_at', $json['data']);
        }
        $this->assertSame('Pendaftaran berhasil. Pengguna baru dibuat; tautan atur password akan dikirim lewat email.', $new['message']);
        $this->assertSame('Pendaftaran berhasil. Pengguna sudah terdaftar di LMS.', $old['message']);
    }

    public function test_validasi_dan_autentikasi_tidak_berubah_pada_mode_mati(): void
    {
        $this->configureWebEnroll(null);
        $course = $this->makeCourse();

        $this->postJson('/api/v1/enroll', ['name' => 'A', 'email' => 'a@contoh.test', 'course_id' => $course->id])->assertStatus(401);
        $this->postJson('/api/v1/enroll', ['name' => 'A', 'email' => 'a@contoh.test', 'course_id' => $course->id], ['X-API-KEY' => 'salah'])->assertStatus(401);
        $this->postJson('/api/v1/enroll', ['email' => 'a@contoh.test'], ['X-API-KEY' => self::WEB_KEY])->assertStatus(422)->assertJsonPath('message', 'Nama wajib diisi.');
        $this->postJson('/api/v1/enroll', ['name' => 'A', 'email' => 'a@contoh.test', 'course_id' => 999999], ['X-API-KEY' => self::WEB_KEY])
            ->assertStatus(422)->assertJsonPath('message', 'Kursus tidak ditemukan di LMS.');

        $this->assertSame(0, $this->enrollmentCount($course));
        $this->assertSame(0, User::where('email', 'a@contoh.test')->count());
    }
}
