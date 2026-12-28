<?php

namespace Tests\Feature\Kelas;

use App\Livewire\Admin\LessonSubmissionManager;
use App\Livewire\Classroom\Show;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonTaskSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use Mockery;
use ReflectionMethod;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Rapi-rapi K4 (sisa audit PR #74, S29): berkas tugas harian yang DIGANTI saat peserta mengirim ulang ikut dihapus.
 *
 * Sebelumnya `updateOrCreate` mengganti `file_path` tanpa menghapus berkas lama, jadi tiap kirim ulang menyisakan satu berkas yatim di
 * storage/app/private/lesson_submissions (kuota cPanel). Sekarang berkas lama dihapus SESUDAH baris menunjuk berkas baru (pola Tugas Akhir):
 * hanya di bawah lesson_submissions/, hanya bila jalurnya berbeda, hanya bila tidak dirujuk baris lain, hanya di disk tempat berkas itu ada
 * (local; public untuk data lama), dan kegagalan menghapus tidak menggagalkan pengiriman. Tugas yang sudah dinilai tetap tidak bisa diganti.
 *
 * Storage::fake untuk disk local dan public; tidak ada HTTP keluar.
 */
class RapiRapiTugasHarianBerkasLamaTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private User $instruktur;

    private User $siswa;

    private Course $course;

    private Lesson $tugas;

    /** @var array{0: string, 1: string} tampilan paginasi bawaan sebelum tes (dipulihkan di tearDown, seperti UnggahTugasHarianTest). */
    private array $tampilanPaginasi = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->tampilanPaginasi = [Paginator::$defaultView, Paginator::$defaultSimpleView];
        Storage::fake('local');
        Storage::fake('public');

        $this->instruktur = $this->makeUser('instructor');
        $this->course = $this->makeCourse($this->instruktur);
        $modul = CourseModule::factory()->create(['course_id' => $this->course->id, 'order' => 1]);
        $this->tugas = Lesson::factory()->create(['module_id' => $modul->id, 'type' => 'task', 'content' => 'lesson_tasks/soal.pdf', 'order' => 1, 'slug' => 'tugas-berkas-lama']);
        $this->siswa = $this->makeUser('student');
        $this->enroll($this->siswa, $this->course);
    }

    protected function tearDown(): void
    {
        // Pendengar peristiwa model yang dipasang tes galat-simpan dilepas supaya tidak mencemari tes lain dalam proses yang sama.
        Event::forget('eloquent.updating: '.LessonTaskSubmission::class);
        Paginator::defaultView($this->tampilanPaginasi[0]);
        Paginator::defaultSimpleView($this->tampilanPaginasi[1]);
        Mockery::close();
        parent::tearDown();
    }

    private function kelas(?User $pengguna = null)
    {
        return Livewire::actingAs($pengguna ?? $this->siswa)->test(Show::class, ['course' => $this->course, 'lesson' => $this->tugas->slug]);
    }

    private function kirim(string $nama = 'jawaban.pdf', ?User $pengguna = null)
    {
        return $this->kelas($pengguna)
            ->set('taskFile', UploadedFile::fake()->create($nama, 50, 'application/pdf'))
            ->call('submitTask')
            ->assertHasNoErrors();
    }

    /** Semua berkas di bawah lesson_submissions/ pada satu disk. @return list<string> */
    private function berkas(string $disk = 'local'): array
    {
        $daftar = Storage::disk($disk)->allFiles('lesson_submissions');
        sort($daftar);

        return $daftar;
    }

    // ---------------------------------------------------------------- kirim ulang menghapus berkas lama

    public function test_tiga_kali_kirim_ulang_menyisakan_satu_berkas_yaitu_yang_terbaru(): void
    {
        $this->kirim('pertama.pdf');
        $pertama = LessonTaskSubmission::sole()->file_path;
        Storage::disk('local')->assertExists($pertama);

        $this->kirim('kedua.pdf');
        $kedua = LessonTaskSubmission::sole()->file_path;
        $this->kirim('ketiga.pdf');
        $ketiga = LessonTaskSubmission::sole();

        $this->assertNotSame($pertama, $kedua);
        $this->assertNotSame($kedua, $ketiga->file_path);
        Storage::disk('local')->assertMissing($pertama);
        Storage::disk('local')->assertMissing($kedua);
        Storage::disk('local')->assertExists($ketiga->file_path);
        $this->assertSame([$ketiga->file_path], $this->berkas(), 'Tiga kali kirim menyisakan SATU berkas di disk.');
        $this->assertSame('ketiga.pdf', $ketiga->file_name);
        $this->assertSame('pending', $ketiga->status);
        $this->assertSame(1, LessonTaskSubmission::count(), 'Tetap satu baris per peserta dan pelajaran.');
    }

    public function test_pengiriman_pertama_tidak_menghapus_apa_pun_dan_berkas_lain_tidak_tersentuh(): void
    {
        Storage::disk('local')->put('lesson_submissions/milik-orang-lain.pdf', 'x');
        Storage::disk('local')->put('submissions/1/tugas-akhir.pdf', 'x');

        $this->kirim();

        Storage::disk('local')->assertExists('lesson_submissions/milik-orang-lain.pdf');
        Storage::disk('local')->assertExists('submissions/1/tugas-akhir.pdf');
        $this->assertCount(2, $this->berkas(), 'Berkas baru + berkas lain yang tidak terkait.');
    }

    public function test_berkas_peserta_lain_dan_baris_mereka_tidak_terpengaruh_saat_satu_peserta_mengirim_ulang(): void
    {
        $lain = $this->makeUser('student');
        $this->enroll($lain, $this->course);
        $this->kirim('lain.pdf', $lain);
        $milikLain = LessonTaskSubmission::where('user_id', $lain->id)->sole();

        $this->kirim('saya-1.pdf');
        $this->kirim('saya-2.pdf');

        Storage::disk('local')->assertExists($milikLain->file_path);
        $this->assertSame($milikLain->file_path, $milikLain->fresh()->file_path);
        $this->assertCount(2, $this->berkas(), 'Satu berkas milik tiap peserta.');
    }

    public function test_berkas_lama_yang_sudah_tidak_ada_di_disk_tidak_membuat_galat(): void
    {
        $this->kirim('pertama.pdf');
        $lama = LessonTaskSubmission::sole()->file_path;
        Storage::disk('local')->delete($lama);   // hilang dari disk (mis. dibersihkan tangan)

        $this->kirim('kedua.pdf');

        $baru = LessonTaskSubmission::sole();
        $this->assertNotSame($lama, $baru->file_path);
        Storage::disk('local')->assertExists($baru->file_path);
        $this->assertSame([$baru->file_path], $this->berkas());
    }

    // ---------------------------------------------------------------- disk legacy public

    public function test_berkas_lama_di_disk_public_data_lama_ikut_dihapus_dan_disk_local_tidak_disentuh(): void
    {
        Storage::disk('public')->put('lesson_submissions/lama-legacy.pdf', 'lama');
        Storage::disk('local')->put('lesson_submissions/bukan-ini.pdf', 'tetap');
        LessonTaskSubmission::create(['user_id' => $this->siswa->id, 'lesson_id' => $this->tugas->id, 'file_path' => 'lesson_submissions/lama-legacy.pdf', 'file_name' => 'lama.pdf', 'file_type' => 'application/pdf', 'file_size' => 4, 'status' => 'pending']);

        $this->kirim('baru.pdf');

        Storage::disk('public')->assertMissing('lesson_submissions/lama-legacy.pdf');
        Storage::disk('local')->assertExists('lesson_submissions/bukan-ini.pdf');
        $baru = LessonTaskSubmission::sole();
        Storage::disk('local')->assertExists($baru->file_path);
        $this->assertSame([], $this->berkas('public'), 'Tidak ada berkas jawaban yang tersisa di disk publik.');
    }

    public function test_berkas_lama_dihapus_di_setiap_disk_yang_memuatnya_dan_berkas_lain_tidak_tersentuh(): void
    {
        // Berkas bernama sama ada di DUA disk (data lama bisa tersisa di public): keduanya dihapus; berkas lain di kedua disk tidak tersentuh.
        Storage::disk('local')->put('lesson_submissions/lama.pdf', 'a');
        Storage::disk('public')->put('lesson_submissions/lama.pdf', 'b');
        Storage::disk('public')->put('lesson_submissions/lain.pdf', 'c');
        LessonTaskSubmission::create(['user_id' => $this->siswa->id, 'lesson_id' => $this->tugas->id, 'file_path' => 'lesson_submissions/lama.pdf', 'file_name' => 'lama.pdf', 'file_type' => 'application/pdf', 'file_size' => 1, 'status' => 'pending']);

        $this->kirim('baru.pdf');

        Storage::disk('local')->assertMissing('lesson_submissions/lama.pdf');
        Storage::disk('public')->assertMissing('lesson_submissions/lama.pdf');
        Storage::disk('public')->assertExists('lesson_submissions/lain.pdf');
    }

    // ---------------------------------------------------------------- aturan lama: dinilai tidak bisa diganti

    public function test_tugas_yang_sudah_dinilai_tidak_bisa_diganti_dan_berkasnya_utuh(): void
    {
        $this->kirim('dinilai.pdf');
        $kiriman = LessonTaskSubmission::sole();
        $kiriman->update(['status' => 'graded', 'score' => 90, 'feedback' => 'Bagus']);
        $sebelum = $kiriman->fresh()->only(['file_path', 'file_name', 'status', 'score', 'feedback']);

        $this->kelas()->set('taskFile', UploadedFile::fake()->create('ganti.pdf', 50, 'application/pdf'))->call('submitTask');

        $this->assertSame($sebelum, $kiriman->fresh()->only(['file_path', 'file_name', 'status', 'score', 'feedback']));
        Storage::disk('local')->assertExists($kiriman->file_path);
        $this->assertSame([$kiriman->file_path], $this->berkas(), 'Tidak ada berkas baru yang tersimpan dan tidak ada yang dihapus.');
    }

    // ---------------------------------------------------------------- pengaman

    public function test_berkas_yang_masih_dirujuk_baris_lain_tidak_dihapus(): void
    {
        $lain = $this->makeUser('student');
        $this->enroll($lain, $this->course);
        Storage::disk('local')->put('lesson_submissions/dipakai-bersama.pdf', 'x');
        foreach ([$this->siswa, $lain] as $peserta) {
            LessonTaskSubmission::create(['user_id' => $peserta->id, 'lesson_id' => $this->tugas->id, 'file_path' => 'lesson_submissions/dipakai-bersama.pdf', 'file_name' => 'bersama.pdf', 'file_type' => 'application/pdf', 'file_size' => 1, 'status' => 'pending']);
        }

        $this->kirim('baru.pdf');

        Storage::disk('local')->assertExists('lesson_submissions/dipakai-bersama.pdf');
        $this->assertSame('lesson_submissions/dipakai-bersama.pdf', LessonTaskSubmission::where('user_id', $lain->id)->sole()->file_path);
        $this->assertNotSame('lesson_submissions/dipakai-bersama.pdf', LessonTaskSubmission::where('user_id', $this->siswa->id)->sole()->file_path);
    }

    public function test_jalur_di_luar_lesson_submissions_tidak_pernah_dihapus(): void
    {
        // Jalur Tugas Akhir (submissions/...) atau jalur tak lazim hasil impor data tidak boleh disentuh oleh pembersihan tugas harian.
        Storage::disk('local')->put('submissions/9/tugas-akhir.pdf', 'x');
        LessonTaskSubmission::create(['user_id' => $this->siswa->id, 'lesson_id' => $this->tugas->id, 'file_path' => 'submissions/9/tugas-akhir.pdf', 'file_name' => 'x.pdf', 'file_type' => 'application/pdf', 'file_size' => 1, 'status' => 'pending']);

        $this->kirim('baru.pdf');

        Storage::disk('local')->assertExists('submissions/9/tugas-akhir.pdf');
        $this->assertNotSame('submissions/9/tugas-akhir.pdf', LessonTaskSubmission::sole()->file_path, 'Baris tetap menunjuk berkas baru.');
    }

    public function test_jalur_dengan_titik_titik_tidak_pernah_dihapus(): void
    {
        // Flysystem menormalkan "lesson_submissions/../pintu-belakang.pdf" menjadi "pintu-belakang.pdf" (di luar folder tugas harian). Tanpa penjaga
        // ".." berkas itu ikut terhapus; dengan penjaga, baris bermasalah dilewati.
        Storage::disk('local')->put('pintu-belakang.pdf', 'x');
        LessonTaskSubmission::create(['user_id' => $this->siswa->id, 'lesson_id' => $this->tugas->id, 'file_path' => 'lesson_submissions/../pintu-belakang.pdf', 'file_name' => 'x.pdf', 'file_type' => 'application/pdf', 'file_size' => 1, 'status' => 'pending']);

        $this->kirim('baru.pdf');

        Storage::disk('local')->assertExists('pintu-belakang.pdf');
        $this->assertNotSame('lesson_submissions/../pintu-belakang.pdf', LessonTaskSubmission::sole()->file_path);
    }

    public function test_gagal_menyimpan_ke_database_membuang_berkas_baru_dan_membiarkan_berkas_lama_utuh(): void
    {
        $this->kirim('lama.pdf');
        $lama = LessonTaskSubmission::sole();

        // Simpan baris gagal (mis. koneksi putus di tengah): pendengar peristiwa model melempar sebelum UPDATE dijalankan.
        Event::listen('eloquent.updating: '.LessonTaskSubmission::class, function () {
            throw new \RuntimeException('simpan gagal (uji)');
        });

        try {
            $this->kelas()->set('taskFile', UploadedFile::fake()->create('baru.pdf', 50, 'application/pdf'))->call('submitTask');
            $this->fail('Galat simpan harus diteruskan, bukan ditelan.');
        } catch (\RuntimeException $e) {
            $this->assertSame('simpan gagal (uji)', $e->getMessage());
        }

        Storage::disk('local')->assertExists($lama->file_path);
        $this->assertSame([$lama->file_path], $this->berkas(), 'Berkas BARU dibuang; hanya berkas lama yang tersisa.');
        $this->assertSame($lama->file_path, $lama->fresh()->file_path);
        $this->assertSame('lama.pdf', $lama->fresh()->file_name);
    }

    public function test_gagal_menghapus_berkas_lama_tidak_menggagalkan_pengiriman_dan_hanya_dicatat(): void
    {
        $this->kirim('lama.pdf');
        $lama = LessonTaskSubmission::sole()->file_path;

        // Disk local yang menerima tulis dan baca seperti biasa tetapi MELEMPAR saat delete (adaptor dengan throw=true).
        $asli = Storage::disk('local');
        $pembungkus = Mockery::mock($asli);
        $pembungkus->shouldReceive('delete')->andThrow(new \RuntimeException('disk penuh (uji)'));
        Storage::set('local', $pembungkus);
        Log::spy();

        $this->kirim('baru.pdf');

        $baru = LessonTaskSubmission::sole();
        $this->assertNotSame($lama, $baru->file_path, 'Baris sudah menunjuk berkas baru walau penghapusan gagal.');
        $this->assertSame('baru.pdf', $baru->file_name);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $pesan) => str_contains($pesan, 'Gagal menghapus berkas tugas harian lama') && str_contains($pesan, 'disk penuh (uji)'))->once();
        $this->assertTrue($asli->exists($lama), 'Berkas lama dibiarkan (hanya dicatat), tidak ada galat bagi peserta.');
    }

    public function test_metode_penghapus_protected_sehingga_bukan_aksi_yang_bisa_dipanggil_dari_browser(): void
    {
        $this->assertTrue((new ReflectionMethod(Show::class, 'hapusBerkasTugasLama'))->isProtected());

        $this->kirim('milikku.pdf');
        $berkas = LessonTaskSubmission::sole()->file_path;

        try {
            $this->kelas()->call('hapusBerkasTugasLama', 'lesson_submissions/lain.pdf', 'lesson_submissions/x.pdf', 0);
            $this->fail('Metode protected tidak boleh bisa dipanggil dari klien.');
        } catch (MethodNotFoundException $e) {
            $this->assertStringContainsString('hapusBerkasTugasLama', $e->getMessage());
        }
        Storage::disk('local')->assertExists($berkas);
    }

    // ---------------------------------------------------------------- penjaga metode penghapus (dipanggil langsung lewat refleksi)

    /**
     * Memanggil metode protected langsung dengan argumen yang TIDAK bisa dihasilkan alur kirim biasa: nama berkas dari store() selalu acak (jalur
     * lama tidak mungkin sama dengan jalur baru) dan store() yang gagal tidak mudah ditiru. Penjaga tetap wajib bekerja, karena itulah lapisan
     * terakhir yang mencegah berkas yang baru disimpan (atau berkas di luar folder tugas harian) ikut terhapus.
     */
    private function panggilPenghapus(?string $lama, string $baru, int $barisId): void
    {
        (new ReflectionMethod(Show::class, 'hapusBerkasTugasLama'))->invoke($this->kelas()->instance(), $lama, $baru, $barisId);
    }

    public function test_penghapus_menghapus_berkas_lama_hanya_bila_semua_penjaga_lolos_kontrol_positif(): void
    {
        // Kontrol: tanpa ini asersi "berkas tetap ada" di bawah bisa lolos karena metode tidak pernah menghapus apa pun.
        Storage::disk('local')->put('lesson_submissions/kontrol-lama.pdf', 'x');

        $this->panggilPenghapus('lesson_submissions/kontrol-lama.pdf', 'lesson_submissions/kontrol-baru.pdf', 0);

        Storage::disk('local')->assertMissing('lesson_submissions/kontrol-lama.pdf');
    }

    public function test_penghapus_tidak_menghapus_bila_jalur_lama_sama_dengan_jalur_baru(): void
    {
        // Berkas yang BARU saja disimpan dan dirujuk baris itu sendiri tidak boleh dibuang sebagai "berkas lama" (baris sendiri dikecualikan dari
        // penjaga rujukan, jadi hanya penjaga jalur-sama yang melindunginya).
        Storage::disk('local')->put('lesson_submissions/sama.pdf', 'x');
        $baris = LessonTaskSubmission::create(['user_id' => $this->siswa->id, 'lesson_id' => $this->tugas->id, 'file_path' => 'lesson_submissions/sama.pdf', 'file_name' => 'sama.pdf', 'file_type' => 'application/pdf', 'file_size' => 1, 'status' => 'pending']);

        $this->panggilPenghapus('lesson_submissions/sama.pdf', 'lesson_submissions/sama.pdf', $baris->id);

        Storage::disk('local')->assertExists('lesson_submissions/sama.pdf');
    }

    public function test_penghapus_tidak_menghapus_berkas_lama_bila_jalur_baru_kosong_dan_mengabaikan_jalur_lama_kosong(): void
    {
        // store() yang gagal mengembalikan false (jalur baru kosong): baris tidak punya berkas pengganti yang sah, jadi berkas lama dibiarkan.
        Storage::disk('local')->put('lesson_submissions/jaga.pdf', 'x');
        $baris = LessonTaskSubmission::create(['user_id' => $this->siswa->id, 'lesson_id' => $this->tugas->id, 'file_path' => 'lesson_submissions/lain.pdf', 'file_name' => 'x.pdf', 'file_type' => 'application/pdf', 'file_size' => 1, 'status' => 'pending']);

        $this->panggilPenghapus('lesson_submissions/jaga.pdf', '', $baris->id);
        Storage::disk('local')->assertExists('lesson_submissions/jaga.pdf');

        // Pengiriman pertama (belum ada berkas lama): tidak ada yang dihapus dan tidak ada galat.
        $this->panggilPenghapus(null, 'lesson_submissions/baru.pdf', $baris->id);
        $this->panggilPenghapus('', 'lesson_submissions/baru.pdf', $baris->id);
        Storage::disk('local')->assertExists('lesson_submissions/jaga.pdf');
    }

    public function test_penghapus_menuntut_awalan_lesson_submissions_dengan_garis_miring_persis(): void
    {
        // Jalur yang hanya MIRIP (awalan lain, atau awalan sama tanpa garis miring) tidak boleh dianggap berkas tugas harian.
        $mirip = ['lainnya/tugas.pdf', 'lesson_lain/tugas.pdf', 'lesson_submissions_arsip/tugas.pdf', 'lesson_submissions-lama.pdf', 'Lesson_submissions/tugas.pdf'];
        foreach ($mirip as $jalur) {
            Storage::disk('local')->put($jalur, 'x');
        }

        foreach ($mirip as $jalur) {
            $this->panggilPenghapus($jalur, 'lesson_submissions/baru.pdf', 0);
            Storage::disk('local')->assertExists($jalur);
        }
    }

    // ---------------------------------------------------------------- jalur unduh tetap sehat

    public function test_peserta_dan_instruktur_mengunduh_berkas_terbaru_dan_bukan_yang_lama(): void
    {
        $this->kirim('pertama.pdf');
        $this->kirim('terbaru.pdf');
        $kiriman = LessonTaskSubmission::sole();

        $this->kelas()->call('downloadSubmission')->assertFileDownloaded('terbaru.pdf');
        Livewire::actingAs($this->instruktur)->test(LessonSubmissionManager::class, ['course' => $this->course])
            ->call('downloadFile', $kiriman->id)
            ->assertFileDownloaded('terbaru.pdf');
    }

    public function test_aturan_validasi_dan_baris_penyimpanan_di_sumber_tidak_berubah(): void
    {
        $sumber = (string) file_get_contents(app_path('Livewire/Classroom/Show.php'));

        // Dua baris yang dikunci tes L-16b juga tetap utuh: penyimpanan di disk privat dan aturan validasi.
        $this->assertStringContainsString("\$path = \$this->taskFile->store('lesson_submissions', 'local');", $sumber);
        $this->assertStringContainsString("'required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,zip,rar,jpg,jpeg,png', 'max:10240',", $sumber);
        // Penghapusan HANYA setelah updateOrCreate berhasil (di luar blok try) dan memakai penjaga rujukan baris lain.
        $this->assertGreaterThan(strpos($sumber, 'LessonTaskSubmission::updateOrCreate'), strpos($sumber, '$this->hapusBerkasTugasLama('));
        $this->assertStringContainsString("where('file_path', \$lama)->where('id', '!=', \$barisId)->exists()", $sumber);
    }
}
