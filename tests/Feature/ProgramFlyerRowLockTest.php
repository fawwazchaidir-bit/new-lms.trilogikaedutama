<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseProgramContent;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Support\ProgramFlyerCopies;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20-1, temuan AU2-1): inti perbaikan E20-3 adalah baca-ulang TERKUNCI di dalam transaksi, dan itu tidak terlihat oleh tes
 * satu proses: mencabut `lockForUpdate()` tidak mengubah hasil apa pun. Tes ini merekam urutan sebenarnya di koneksi database dan
 * menegaskan, untuk SETIAP pintu tulis `page_content` milik E20, bahwa di dalam satu transaksi ada `SELECT ... FOR UPDATE` pada
 * `courses` SEBELUM `UPDATE courses`, dan baru sesudahnya COMMIT. (Bukti dua proses PHP sungguhan dijalankan sekali di sandbox dan tidak
 * ada di repo; tes ini yang menjaganya di CI.)
 */
class ProgramFlyerRowLockTest extends TestCase
{
    use BuildsLmsFixtures;
    use MakesTestImages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['program_pages.admin_whatsapp' => '', 'tracking.meta.pixel_id' => null]);
    }

    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge([
            'title' => 'Kelas Uji E20', 'slug' => 'kelas-uji-e20', 'price' => 250000, 'description' => 'Deskripsi singkat.',
            'status' => 'published', 'thumbnail' => 'thumbnails/kunci.jpg',
        ], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'v1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        Storage::disk('public')->put('thumbnails/kunci.jpg', $this->jpegBytes(1600, 2000, 92, 800));

        return $course->fresh();
    }

    /**
     * Rekam transaksi dan SQL selama $work berjalan.
     *
     * @return list<string> urutan: 'BEGIN', SQL huruf kecil..., 'COMMIT'
     */
    private function trace(\Closure $work): array
    {
        $trace = [];
        Event::listen(TransactionBeginning::class, function () use (&$trace) {
            $trace[] = 'BEGIN';
        });
        Event::listen(TransactionCommitted::class, function () use (&$trace) {
            $trace[] = 'COMMIT';
        });
        DB::listen(function (QueryExecuted $query) use (&$trace) {
            $trace[] = strtolower($query->sql);
        });

        $work();

        return $trace;
    }

    /** Dalam satu transaksi: SELECT ... FOR UPDATE pada courses, lalu UPDATE courses, lalu COMMIT. */
    private function assertLockedWriteInsideTransaction(array $trace, string $label): void
    {
        $begin = array_search('BEGIN', $trace, true);
        $this->assertNotFalse($begin, $label.': ada transaksi');

        $lock = null;
        $write = null;
        $commit = null;

        foreach ($trace as $i => $line) {
            if ($i <= $begin) {
                continue;
            }

            if ($lock === null && str_contains($line, 'from `courses`') && str_contains($line, 'for update')) {
                $lock = $i;
            } elseif ($lock !== null && $write === null && str_starts_with($line, 'update `courses`')) {
                $write = $i;
            } elseif ($write !== null && $commit === null && $line === 'COMMIT') {
                $commit = $i;
            }
        }

        $this->assertNotNull($lock, $label.': baris kursus harus dibaca dengan SELECT ... FOR UPDATE di dalam transaksi, sebelum ditulis');
        $this->assertNotNull($write, $label.': UPDATE courses harus datang sesudah kunci, di dalam transaksi yang sama');
        $this->assertNotNull($commit, $label.': COMMIT harus datang sesudah UPDATE (kunci dipegang sampai penulisan selesai)');
    }

    private function form(Course $course): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::actingAs($this->makeUser('admin'))->test(CourseProgramContent::class, ['course' => $course]);
    }

    public function test_pencatatan_salinan_mengunci_baris_kursus_sebelum_menulis(): void
    {
        $course = $this->course();

        $trace = $this->trace(fn () => ProgramFlyerCopies::sync($course));

        $this->assertLockedWriteInsideTransaction($trace, 'record (sync)');
        $this->assertArrayHasKey('flyer_thumb', (array) $course->fresh()->page_content, 'catatan benar-benar tertulis');
    }

    public function test_perintah_program_flyers_mengunci_baris_kursus_saat_mencatat(): void
    {
        $course = $this->course();

        $trace = $this->trace(fn () => Artisan::call('program:flyers'));

        $this->assertLockedWriteInsideTransaction($trace, 'perintah program:flyers');
        $this->assertArrayHasKey('flyer_thumb', (array) $course->fresh()->page_content);
    }

    public function test_hook_admin_mengunci_baris_kursus_saat_mencatat_salinan(): void
    {
        $course = $this->course();

        $trace = $this->trace(fn () => ProgramFlyerCopies::refresh($course));

        $this->assertLockedWriteInsideTransaction($trace, 'record (refresh)');
        $this->assertArrayHasKey('flyer_thumb', (array) $course->fresh()->page_content);
    }

    public function test_pembersihan_catatan_mengunci_baris_kursus_sebelum_menulis(): void
    {
        $course = $this->course();
        ProgramFlyerCopies::refresh($course);
        $this->assertArrayHasKey('flyer_thumb', (array) $course->fresh()->page_content);
        DB::table('courses')->where('id', $course->id)->update(['thumbnail' => null]); // thumbnail dikosongkan di luar hook

        $trace = $this->trace(fn () => ProgramFlyerCopies::refresh($course->fresh()));

        $this->assertLockedWriteInsideTransaction($trace, 'clear');
        $this->assertNull($course->fresh()->page_content, 'catatan benar-benar dibersihkan');
    }

    public function test_simpanan_admin_mengunci_baris_kursus_sebelum_menulis(): void
    {
        $course = $this->course();
        $form = $this->form($course);

        $trace = $this->trace(fn () => $form->set('subtitle', 'Subjudul admin')->call('save'));

        $this->assertLockedWriteInsideTransaction($trace, 'simpan isi halaman');
        $this->assertSame('Subjudul admin', $course->fresh()->page_content['subtitle']);
    }

    public function test_kembali_ke_isi_bawaan_mengunci_baris_kursus_sebelum_menulis(): void
    {
        $course = $this->course();
        $form = $this->form($course)->set('subtitle', 'Subjudul admin')->call('save');

        $trace = $this->trace(fn () => $form->call('resetToDefaults'));

        $this->assertLockedWriteInsideTransaction($trace, 'kembali ke isi bawaan');
        $this->assertArrayNotHasKey('subtitle', (array) $course->fresh()->page_content);
    }
}
