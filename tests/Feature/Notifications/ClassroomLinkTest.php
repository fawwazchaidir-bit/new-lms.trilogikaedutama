<?php

namespace Tests\Feature\Notifications;

use App\Models\Bundle;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Transaction;
use App\Notifications\AssignmentReminderNotification;
use App\Notifications\PaymentInvoiceNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Tombol "Mulai Belajar Sekarang" di email pembayaran (dan tautan notifikasi lain) menuju `/classroom/{slug}`, rute yang tidak
 * pernah ada: pembeli mendarat di 404. Rute kelas yang benar adalah `classroom.show` (/courses/{slug}/learn).
 */
class ClassroomLinkTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private function courseWithLesson(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['slug' => 'dasar-k3', 'title' => 'Dasar K3', 'price' => 150000], $attributes));
        $module = CourseModule::factory()->create(['course_id' => $course->id]);
        Lesson::factory()->create(['module_id' => $module->id, 'type' => 'text', 'order' => 1, 'slug' => 'l1-'.$course->id]);

        return $course;
    }

    private function paid($buyer, ?Course $course, array $attributes = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $buyer->id, 'course_id' => $course?->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 150000, 'amount' => 150000, 'discount_amount' => 0, 'status' => 'paid', 'payment_type' => 'qris',
        ], $attributes));
    }

    // ------------------------------------------------------------ Email pembayaran

    public function test_tombol_email_pembayaran_menuju_rute_kelas_yang_benar_dan_tautannya_berfungsi(): void
    {
        $course = $this->courseWithLesson();
        $buyer = $this->makeUser('student');
        $transaction = $this->paid($buyer, $course);

        $html = (string) (new PaymentInvoiceNotification($transaction))->toMail($buyer)->render();

        $expected = route('classroom.show', $course->slug);
        $this->assertSame(url('/courses/dasar-k3/learn'), $expected);
        $this->assertStringContainsString('href="'.$expected.'"', $html);
        $this->assertStringNotContainsString('/classroom/', $html);

        // Pembeli yang mengikuti tautan itu masuk ke kelas, bukan 404.
        $this->enroll($buyer, $course);
        $this->actingAs($buyer)->get(parse_url($expected, PHP_URL_PATH))->assertOk();
    }

    public function test_tautan_notifikasi_database_pembayaran_relatif_dan_benar(): void
    {
        $course = $this->courseWithLesson();
        $buyer = $this->makeUser('student');
        $transaction = $this->paid($buyer, $course);

        $data = (new PaymentInvoiceNotification($transaction))->toArray($buyer);

        $this->assertSame('/courses/dasar-k3/learn', $data['url']);
        $this->assertSame($data['url'], route('classroom.show', $course->slug, false));
    }

    public function test_bundle_memakai_kursus_pertama_dan_bundle_kosong_ke_katalog(): void
    {
        $course = $this->courseWithLesson();
        $buyer = $this->makeUser('student');

        $bundle = Bundle::create(['title' => 'Paket', 'slug' => 'paket', 'price' => 400000, 'is_active' => true]);
        $bundle->courses()->attach($course->id);
        $withCourse = $this->paid($buyer, null, ['bundle_id' => $bundle->id]);

        $empty = Bundle::create(['title' => 'Kosong', 'slug' => 'kosong', 'price' => 1, 'is_active' => true]);
        $withoutCourse = $this->paid($buyer, null, ['bundle_id' => $empty->id]);

        $mail = fn (Transaction $t) => (string) (new PaymentInvoiceNotification($t->fresh()))->toMail($buyer)->render();

        $this->assertStringContainsString('href="'.route('classroom.show', $course->slug).'"', $mail($withCourse));
        $this->assertSame('/courses/dasar-k3/learn', (new PaymentInvoiceNotification($withCourse->fresh()))->toArray($buyer)['url']);

        $this->assertStringContainsString('href="'.url('/courses').'"', $mail($withoutCourse));
        $this->assertSame('/courses', (new PaymentInvoiceNotification($withoutCourse->fresh()))->toArray($buyer)['url']);
        $this->assertStringNotContainsString('/classroom/', $mail($withoutCourse));
    }

    // ------------------------------------------------------------ Pengingat tugas akhir

    public function test_tautan_pengingat_tugas_akhir_menuju_rute_kelas(): void
    {
        $course = $this->courseWithLesson(['submission_enabled' => true]);
        $user = $this->makeUser('student');

        $this->assertSame('/courses/dasar-k3/learn', AssignmentReminderNotification::urlFor($course));
        $this->assertSame('/classroom/dasar-k3', AssignmentReminderNotification::legacyUrlFor($course));

        $data = (new AssignmentReminderNotification($course, null, false))->toArray($user);
        $this->assertSame('/courses/dasar-k3/learn', $data['url']);
    }

    public function test_pengingat_yang_sudah_terkirim_dengan_tautan_lama_tidak_terkirim_ulang_setelah_perbaikan(): void
    {
        config(['queue.default' => 'sync', 'mail.default' => 'array']);
        $course = $this->courseWithLesson(['submission_enabled' => true]);
        $user = $this->makeUser('student');
        $enrollment = $this->enroll($user, $course);
        $enrollment->forceFill(['created_at' => now()->subDays(10), 'enrolled_at' => now()->subDays(10)])->saveQuietly();

        // Baris yang dibuat SEBELUM perbaikan: tautannya /classroom/{slug}, dikirim hari ini.
        DB::table('notifications')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'type' => AssignmentReminderNotification::class,
            'notifiable_type' => \App\Models\User::class, 'notifiable_id' => $user->id,
            'data' => json_encode(['url' => AssignmentReminderNotification::legacyUrlFor($course), 'title' => 'Pengingat']),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Artisan::call('notifications:send-reminders');

        $this->assertSame(1, DB::table('notifications')->where('type', AssignmentReminderNotification::class)->count(),
            'Pengingat tugas akhir yang sudah terkirim (tautan lama) tidak boleh terkirim ulang tepat setelah rilis.');
    }

    public function test_pengingat_tugas_akhir_baru_tetap_terkirim_dengan_tautan_yang_benar(): void
    {
        config(['queue.default' => 'sync', 'mail.default' => 'array']);
        $course = $this->courseWithLesson(['submission_enabled' => true]);
        $user = $this->makeUser('student');
        $enrollment = $this->enroll($user, $course);
        $enrollment->forceFill(['created_at' => now()->subDays(10), 'enrolled_at' => now()->subDays(10)])->saveQuietly();

        Artisan::call('notifications:send-reminders');

        $row = DB::table('notifications')->where('type', AssignmentReminderNotification::class)->first();
        $this->assertNotNull($row);
        $this->assertSame('/courses/dasar-k3/learn', json_decode($row->data, true)['url']);

        // Dijalankan lagi: tetap satu (idempoten dengan tautan baru).
        Artisan::call('notifications:send-reminders');
        $this->assertSame(1, DB::table('notifications')->where('type', AssignmentReminderNotification::class)->count());
    }

    // ------------------------------------------------------------ Email yang sudah terkirim sebelum perbaikan

    public function test_tautan_lama_classroom_dialihkan_ke_rute_kelas_dengan_query_utuh(): void
    {
        $course = $this->courseWithLesson();

        $response = $this->get('/classroom/'.$course->slug.'?utm_source=email&a=1');

        $response->assertRedirect(route('classroom.show', $course->slug).'?utm_source=email&a=1');
        $this->assertSame(302, $response->getStatusCode());
    }

    public function test_pembeli_yang_mengeklik_email_lama_sampai_ke_kelas_dan_tamu_diminta_masuk(): void
    {
        $course = $this->courseWithLesson();
        $buyer = $this->makeUser('student');
        $this->enroll($buyer, $course);

        $this->actingAs($buyer)->followingRedirects()->get('/classroom/'.$course->slug)->assertOk();

        auth()->logout();
        $this->flushSession();
        $this->get('/classroom/'.$course->slug)->assertRedirect(route('classroom.show', $course->slug));
        $this->get(route('classroom.show', $course->slug))->assertRedirect(route('login'));
    }

    public function test_slug_tidak_dikenal_tetap_404_setelah_dialihkan(): void
    {
        $buyer = $this->makeUser('student');

        $this->actingAs($buyer)->followingRedirects()->get('/classroom/tidak-ada')->assertNotFound();
    }

    public function test_tidak_ada_lagi_pola_classroom_di_kode_aplikasi(): void
    {
        $hits = [];
        foreach (['app', 'resources/views'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (! str_ends_with($file->getFilename(), '.php')) {
                    continue;
                }
                foreach (file($file->getPathname()) as $n => $line) {
                    // Hanya pembangun tautan: "/classroom/" + sesuatu. legacyUrlFor() dan komentarnya adalah satu-satunya pengecualian.
                    if (preg_match("#['\"]/classroom/['\"]\\s*\\.#", $line) && ! str_contains($file->getPathname(), 'AssignmentReminderNotification.php')) {
                        $hits[] = $file->getPathname().':'.($n + 1);
                    }
                }
            }
        }

        $this->assertSame([], $hits, "Tautan /classroom/ dibangun di:\n".implode("\n", $hits));
    }
}
