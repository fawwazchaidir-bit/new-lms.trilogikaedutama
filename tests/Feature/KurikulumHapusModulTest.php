<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseCurriculum;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\PostTestQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Concerns\BuildsArsipSoalFixtures;
use Tests\TestCase;

/**
 * L-10 (instruksi 2.1 sampai 2.3, 2.5 butir 5, "Selesai bila" butir 1 sampai 3 dan 7): hapus modul dan pelajaran di halaman Kurikulum.
 *
 * Penolakan hapus modul yang dipakai soal AKTIF tidak berubah; yang berubah adalah cara penyampaiannya (lencana sebelum diklik,
 * notifikasi fixed yang terlihat tanpa scroll, tautan ke Post-Test) dan konfirmasi gaya Livewire 3 (wire:confirm).
 * Bukti "terlihat tanpa scroll" dan "batal tidak menghapus" ada di pengujian Chromium (docs/paket-e/L10-HAPUS-MODUL-DAN-ARSIP-SOAL.md).
 */
class KurikulumHapusModulTest extends TestCase
{
    use BuildsArsipSoalFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpArsip();
    }

    protected function tearDown(): void
    {
        $this->tearDownArsip();

        parent::tearDown();
    }

    private function kurikulum(Course $course, $pengguna = null)
    {
        return Livewire::actingAs($pengguna ?? $this->makeUser('admin'))->test(CourseCurriculum::class, ['course' => $course]);
    }

    private function tambahPelajaran(CourseModule $modul, int $jumlah): void
    {
        for ($i = 1; $i <= $jumlah; $i++) {
            Lesson::factory()->create(['module_id' => $modul->id, 'title' => "Pelajaran {$modul->order}.{$i}", 'type' => 'text', 'content' => 'Isi', 'order' => $i]);
        }
    }

    private function modul(Course $course, int $urutan, int $pelajaran = 0): CourseModule
    {
        $modul = CourseModule::factory()->create(['course_id' => $course->id, 'order' => $urutan, 'title' => "UK {$urutan}"]);
        $this->tambahPelajaran($modul, $pelajaran);

        return $modul;
    }

    private function assertToast($komponen, string $tipe, string $kata, ?string $url = null): void
    {
        $komponen->assertDispatched('toast', function (string $event, array $params) use ($tipe, $kata, $url) {
            return ($params['type'] ?? null) === $tipe
                && str_contains($params['message'] ?? '', $kata)
                && ($url === null || ($params['url'] ?? null) === $url);
        });
    }

    public function test_modul_tanpa_soal_terhapus_beserta_pelajarannya_dan_toast_sukses_dikirim(): void
    {
        $course = $this->makeCourse();
        $moduls = collect(range(1, 8))->map(fn ($n) => $this->modul($course, $n, 3));
        $terakhir = $moduls->last(); // urutan paling bawah: pesan flash lama di atas halaman tidak terlihat
        $this->assertSame(3, Lesson::where('module_id', $terakhir->id)->count());

        $c = $this->kurikulum($course)->call('deleteModule', $terakhir->id);

        $this->assertNull(CourseModule::find($terakhir->id));
        $this->assertSame(0, Lesson::where('module_id', $terakhir->id)->count(), 'Pelajarannya ikut terhapus (cascade)');
        $this->assertSame(7, CourseModule::where('course_id', $course->id)->count());
        $this->assertSame(21, Lesson::whereIn('module_id', $moduls->pluck('id'))->count(), 'Modul lain utuh');
        $this->assertToast($c, 'success', 'Modul "UK 8" dan 3 pelajarannya dihapus.');
        $c->assertDontSee('UK 8');
    }

    public function test_modul_dipakai_soal_aktif_ditolak_dengan_toast_alasan_dan_tautan_post_test(): void
    {
        [$course, $test, $uk] = $this->bankArsip([5, 2]);
        $this->tambahPelajaran($uk[0], 2);
        $url = route('admin.courses.post-test', $course);

        $c = $this->kurikulum($course)->call('deleteModule', $uk[0]->id);

        $this->assertNotNull(CourseModule::find($uk[0]->id), 'Modul tidak terhapus');
        $this->assertSame(2, Lesson::where('module_id', $uk[0]->id)->count());
        $this->assertSame(5, $test->allQuestions()->where('course_module_id', $uk[0]->id)->count());
        $this->assertToast($c, 'error', 'Modul "UK 1" dipakai 5 soal Bank Soal Post-Test dan tidak bisa dihapus. Pindahkan, arsipkan, atau hapus soalnya di menu Post-Test dulu.', $url);
        $c->assertDispatched('toast', fn (string $event, array $params) => ($params['urlLabel'] ?? null) === 'Buka Post-Test');
    }

    public function test_lencana_dipakai_n_soal_hanya_menghitung_soal_aktif_dan_menaut_ke_post_test(): void
    {
        [$course, $test, $uk] = $this->bankArsip([3, 2]);
        $this->modul($course, 3); // UK tanpa soal
        $url = route('admin.courses.post-test', $course);

        $c = $this->kurikulum($course)
            ->assertSee('Dipakai 3 soal Post-Test')
            ->assertSee('Dipakai 2 soal Post-Test')
            ->assertSeeHtml('href="' . $url . '"');
        $this->assertSame(2, substr_count($c->html(), 'data-modul-dipakai'), 'Modul tanpa soal tidak berlencana');

        // Satu soal UK 1 diarsipkan: lencana turun ke 2 (arsip tidak dihitung).
        $this->arsipkanLangsung($test->allQuestions()->where('course_module_id', $uk[0]->id)->limit(1)->pluck('id'));
        $this->kurikulum($course)->assertSee('Dipakai 2 soal Post-Test')->assertDontSee('Dipakai 3 soal Post-Test');

        // Semua soal UK 2 diarsipkan: UK 2 tidak berlencana.
        $this->arsipkanLangsung($test->allQuestions()->where('course_module_id', $uk[1]->id)->pluck('id'));
        $c = $this->kurikulum($course);
        $this->assertSame(1, substr_count($c->html(), 'data-modul-dipakai'));
    }

    public function test_lencana_memakai_satu_kueri_agregat_tidak_tumbuh_dengan_jumlah_modul(): void
    {
        [$kecil] = $this->bankArsip([2, 2]);
        [$besar] = $this->bankArsip([2, 2, 2, 2, 2, 2, 2, 2]);
        $admin = $this->makeUser('admin');

        // Panaskan memo penjaga skema dan cache peran supaya yang terukur hanya pekerjaan per render.
        $this->kurikulum($kecil, $admin);

        $ukur = function (Course $course) use ($admin): array {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->kurikulum($course, $admin);
            $log = collect(DB::getQueryLog());
            DB::disableQueryLog();

            return [$log->count(), $log->filter(fn ($q) => str_contains($q['query'], 'post_test_questions'))->count()];
        };

        [$totalKecil, $soalKecil] = $ukur($kecil);
        [$totalBesar, $soalBesar] = $ukur($besar);

        $this->assertSame(1, $soalKecil, 'Satu kueri agregat untuk 2 modul');
        $this->assertSame(1, $soalBesar, 'Tetap satu kueri agregat untuk 8 modul (tanpa kueri per modul)');
        $this->assertSame($totalKecil, $totalBesar, 'Jumlah kueri halaman tidak tumbuh dengan jumlah modul');
    }

    public function test_tombol_hapus_memakai_wire_confirm_dinamis_tanpa_onclick_confirm(): void
    {
        $course = $this->makeCourse();
        $modul = $this->modul($course, 1, 2);
        $pelajaran = Lesson::where('module_id', $modul->id)->orderBy('order')->first();

        $c = $this->kurikulum($course)
            ->assertSeeHtml('wire:click="deleteModule(' . $modul->id . ')"')
            ->assertSeeHtml('wire:confirm="Hapus modul &quot;UK 1&quot; beserta 2 pelajarannya? Tindakan ini tidak dapat dibatalkan."')
            ->assertSeeHtml('wire:click="deleteLesson(' . $pelajaran->id . ')"')
            ->assertSeeHtml('wire:confirm="Hapus pelajaran ini? &quot;Pelajaran 1.1&quot; akan dihapus."');

        // Gaya lama dihapus: tidak ada onclick="confirm(...) || event.stopImmediatePropagation()" di tombol mana pun.
        $c->assertDontSeeHtml('stopImmediatePropagation')
            ->assertDontSeeHtml("confirm('Hapus modul ini dan semua pelajarannya?')")
            ->assertDontSeeHtml("confirm('Delete this lesson?')");
    }

    public function test_tombol_modul_terpakai_mengirim_toast_klien_tanpa_wire_click(): void
    {
        [$course, , $uk] = $this->bankArsip([4]);
        $kosong = $this->modul($course, 2);

        $html = $this->kurikulum($course)->html();

        // Modul terpakai: tombol hanya mengirim toast di klien (alasan + tautan), tanpa permintaan ke server dan tanpa wire:confirm.
        $this->assertStringNotContainsString('wire:click="deleteModule(' . $uk[0]->id . ')"', $html);
        $this->assertStringContainsString('data-hapus-modul-diblokir', $html);
        $this->assertStringContainsString('$dispatch(\'toast\'', $html);
        $this->assertStringContainsString('dipakai 4 soal Bank Soal Post-Test dan tidak bisa dihapus', $html);
        $this->assertStringContainsString('Buka Post-Test', $html);

        // Modul tanpa soal: wire:click + wire:confirm seperti biasa.
        $this->assertStringContainsString('wire:click="deleteModule(' . $kosong->id . ')"', $html);
        $this->assertSame(1, substr_count($html, 'data-hapus-modul-diblokir'));
    }

    public function test_modul_semua_soalnya_arsip_bisa_dihapus_soal_arsip_tetap_dan_nilai_lama_utuh(): void
    {
        [$course, $test, $uk] = $this->bankArsip([3, 3]);
        $this->tambahPelajaran($uk[0], 2);
        $murid = $this->makeUser('student');
        $this->enroll($murid, $course);
        $percobaan = $this->kerjakanPercobaan($test, $murid, salah: 1);
        $sebelum = $this->potretPercobaan($percobaan);
        $arsip = $test->allQuestions()->where('course_module_id', $uk[0]->id)->pluck('id');
        $this->arsipkanLangsung($arsip);

        // Tanpa lencana; konfirmasi menyebut soal arsip yang tetap tersimpan.
        $c = $this->kurikulum($course);
        $this->assertSame(1, substr_count($c->html(), 'data-modul-dipakai'), 'Hanya UK 2 yang berlencana');
        $c->assertSeeHtml('wire:click="deleteModule(' . $uk[0]->id . ')"')
            ->assertSeeHtml('3 soal arsip dari UK ini tetap tersimpan untuk riwayat nilai.');

        $c->call('deleteModule', $uk[0]->id);

        $this->assertNull(CourseModule::find($uk[0]->id), 'Modul yang semua soalnya arsip boleh dihapus');
        $this->assertSame(0, Lesson::where('module_id', $uk[0]->id)->count());
        $this->assertToast($c, 'success', '3 soal arsip dari UK ini tetap tersimpan untuk riwayat nilai.');

        // Soal arsip tetap ada (ber-NULL), tidak diundi, dan nilai lama utuh.
        $this->assertSame(3, PostTestQuestion::whereIn('id', $arsip)->whereNull('course_module_id')->whereNotNull('archived_at')->count());
        $this->assertSame($sebelum, $this->potretPercobaan($percobaan), 'Nilai, snapshot, skor per UK, dan jawaban lama identik');
        $baru = $this->makeUser('student');
        for ($i = 0; $i < 20; $i++) {
            $this->assertSame(0, collect($this->undiId($test->fresh(), $baru))->intersect($arsip)->count());
        }
    }

    public function test_hapus_pelajaran_memakai_wire_confirm_dan_toast_dan_menolak_pelajaran_kursus_lain(): void
    {
        $course = $this->makeCourse();
        $modul = $this->modul($course, 1, 2);
        $lain = $this->makeCourse();
        $modulLain = $this->modul($lain, 1, 1);
        $pelajaranLain = Lesson::where('module_id', $modulLain->id)->first();
        $milik = Lesson::where('module_id', $modul->id)->orderBy('order')->first();

        $c = $this->kurikulum($course)->call('deleteLesson', $milik->id);
        $this->assertNull(Lesson::find($milik->id));
        $this->assertSame(1, Lesson::where('module_id', $modul->id)->count(), 'Pelajaran lain di modul itu utuh');
        $this->assertToast($c, 'success', 'Pelajaran "Pelajaran 1.1" dihapus.');

        // Pelajaran dan modul milik kursus lain ditolak (IDOR) dengan toast "tidak ditemukan"; tidak ada yang terhapus.
        $c->call('deleteLesson', $pelajaranLain->id);
        $this->assertNotNull(Lesson::find($pelajaranLain->id));
        $this->assertToast($c, 'error', 'Pelajaran tidak ditemukan.');
        $c->call('deleteModule', $modulLain->id);
        $this->assertNotNull(CourseModule::find($modulLain->id));
        $this->assertToast($c, 'error', 'Modul tidak ditemukan.');
    }

    public function test_layout_admin_memuat_wadah_toast(): void
    {
        $course = $this->makeCourse();
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get(route('admin.courses.curriculum', $course))
            ->assertOk()
            ->assertSee('data-toast-host', false)
            ->assertSee('@toast.window="add($event.detail)"', false)
            ->assertSee('aria-live="polite"', false);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('data-toast-host', false);
    }
}
