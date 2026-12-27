<?php

namespace Tests\Feature\Kelas;

use App\Livewire\Admin\LessonSubmissionManager;
use App\Livewire\Classroom\Show;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonTaskSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16b (4.3, U1 disetujui pemilik 25 Des 2026): tugas harian menerima foto JPG/PNG, batas 10 MB untuk SEMUA jenis berkas.
 *
 * Aturan server: `required|file|mimes:pdf,doc,docx,xls,xlsx,zip,rar,jpg,jpeg,png|max:10240` plus penolakan berkas 0 byte, dengan pesan Indonesia.
 * `mimes` memeriksa JENIS ISI berkas bila dikenali (finfo), jadi berkas PHP/HTML/SVG/HEIC yang diganti nama .jpg tetap ditolak; isi yang TIDAK dikenali
 * (teks biasa, kosong, biner acak) kembali ke EKSTENSI nama berkas, jadi `mimes` BUKAN pemindai konten (lihat test_isi_yang_tidak_dikenali_...). PPT/PPTX
 * TIDAK ditambahkan. Penyimpanan (disk privat `local`, folder `lesson_submissions`), aturan "sudah dinilai tidak dapat diganti", dan jalur unduh serta
 * izinnya TIDAK berubah.
 */
class UnggahTugasHarianTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private const PESAN_MIMES = 'Jenis berkas tidak didukung. Gunakan PDF, Word, Excel, ZIP, RAR, atau foto JPG/PNG (foto HEIC dari iPhone: ubah ke JPG dulu).';

    private const PESAN_KOSONG = 'Berkas kosong (0 byte). Pilih berkas yang lain.';

    private const PESAN_MAX = 'Ukuran berkas maksimal 10 MB. Perkecil berkas, atau kirim sebagai PDF atau ZIP.';

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    private User $instruktur;

    private User $siswa;

    private Course $course;

    private Lesson $tugas;

    /** @var array{0: string, 1: string} tampilan paginasi bawaan sebelum tes (dipulihkan di tearDown). */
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
        $this->tugas = Lesson::factory()->create(['module_id' => $modul->id, 'type' => 'task', 'content' => 'lesson_tasks/soal.pdf', 'order' => 1, 'slug' => 'tugas-foto']);
        $this->siswa = $this->makeUser('student');
        $this->enroll($this->siswa, $this->course);
    }

    protected function tearDown(): void
    {
        // Livewire memasang tampilan paginasinya (status STATIS) saat komponen berpaginasi dirender dan memulihkannya sesudah render. Aksi yang
        // mengembalikan unduhan (LessonSubmissionManager::downloadFile) berhenti sebelum render, jadi tampilan itu tersisa dan mencemari tes lain
        // dalam proses yang sama (mis. LocaleIndonesiaTest memeriksa "Navigasi Halaman"). Pulihkan seperti semula.
        Paginator::defaultView($this->tampilanPaginasi[0]);
        Paginator::defaultSimpleView($this->tampilanPaginasi[1]);
        parent::tearDown();
    }

    private function kelas(?User $pengguna = null)
    {
        return Livewire::actingAs($pengguna ?? $this->siswa)->test(Show::class, ['course' => $this->course, 'lesson' => $this->tugas->slug]);
    }

    /** Taruh berkas langsung di disk unggahan sementara tanpa penanda MIME, supaya MIME dideteksi dari ISI seperti di produksi (pola SubmissionUploadSecurityTest). */
    private function unggahMentah(string $namaKlien, string $isi): string
    {
        $ext = pathinfo($namaKlien, PATHINFO_EXTENSION);
        $berkas = Str::random(30).'-meta'.str_replace('/', '_', base64_encode($namaKlien)).'-.'.$ext;
        FileUploadConfiguration::storage()->put(FileUploadConfiguration::path($berkas), $isi);

        return $berkas;
    }

    /** Kirim berkas dan kembalikan pesan galat taskFile (null bila diterima). */
    private function kirim(UploadedFile $berkas): ?string
    {
        $c = $this->kelas()->set('taskFile', $berkas)->call('submitTask');

        return $c->errors()->has('taskFile') ? $c->errors()->first('taskFile') : null;
    }

    // ---------------------------------------------------------------- diterima dan tersimpan di disk privat

    #[DataProvider('berkasDiterima')]
    public function test_jenis_yang_diizinkan_diterima_dan_tersimpan_di_disk_privat_lesson_submissions(string $nama, string $mime): void
    {
        $berkas = in_array(pathinfo($nama, PATHINFO_EXTENSION), ['jpg', 'jpeg', 'png'], true)
            ? UploadedFile::fake()->image($nama, 400, 300)
            : UploadedFile::fake()->create($nama, 120, $mime);

        $this->kelas()->set('taskFile', $berkas)->set('taskNotes', 'Catatan uji')->call('submitTask')->assertHasNoErrors();

        $kiriman = LessonTaskSubmission::sole();
        $this->assertSame($this->siswa->id, $kiriman->user_id);
        $this->assertSame($this->tugas->id, $kiriman->lesson_id);
        $this->assertSame('pending', $kiriman->status);
        $this->assertSame($nama, $kiriman->file_name, 'Nama asli dari klien dipertahankan untuk unduhan.');
        $this->assertStringStartsWith('lesson_submissions/', $kiriman->file_path);
        // Nama berkas di disk = hash + ekstensi dari ISI/MIME (jpeg disimpan sebagai .jpg), bukan nama dari klien.
        $ekstensi = strtolower(pathinfo($nama, PATHINFO_EXTENSION));
        $this->assertStringEndsWith('.'.($ekstensi === 'jpeg' ? 'jpg' : $ekstensi), $kiriman->file_path);
        Storage::disk('local')->assertExists($kiriman->file_path);
        Storage::disk('public')->assertMissing($kiriman->file_path);
        $this->assertSame([], Storage::disk('public')->allFiles(), 'Berkas jawaban tidak boleh pernah ada di disk publik.');
        $this->assertGreaterThan(0, $kiriman->file_size);
    }

    public static function berkasDiterima(): array
    {
        return [
            'JPG' => ['foto.jpg', 'image/jpeg'],
            'JPEG' => ['foto.jpeg', 'image/jpeg'],
            'PNG' => ['foto.png', 'image/png'],
            'JPG huruf besar dari kamera' => ['IMG_2041.JPG', 'image/jpeg'],
            'PDF' => ['jawaban.pdf', 'application/pdf'],
            'DOC' => ['jawaban.doc', 'application/msword'],
            'DOCX' => ['jawaban.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'XLS' => ['jawaban.xls', 'application/vnd.ms-excel'],
            'XLSX' => ['jawaban.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'ZIP' => ['jawaban.zip', 'application/zip'],
        ];
    }

    public function test_jpg_dan_png_tersimpan_dengan_tipe_mime_yang_benar(): void
    {
        $this->kelas()->set('taskFile', UploadedFile::fake()->image('Foto Tugas (1).JPG', 600, 400))->call('submitTask')->assertHasNoErrors();
        $jpg = LessonTaskSubmission::sole();
        $this->assertSame('image/jpeg', $jpg->file_type);
        $this->assertSame('Foto Tugas (1).JPG', $jpg->file_name);

        // Unggah ulang sebelum dinilai: foto PNG menggantikan baris yang sama (tetap SATU berkas per pengumpulan).
        $berkasLama = $jpg->file_path;
        $this->kelas()->set('taskFile', UploadedFile::fake()->image('ulang.png', 100, 100))->call('submitTask')->assertHasNoErrors();
        $png = LessonTaskSubmission::sole();
        $this->assertSame($jpg->id, $png->id);
        $this->assertSame('image/png', $png->file_type);
        $this->assertSame('ulang.png', $png->file_name);
        $this->assertNotSame($berkasLama, $png->file_path);
        $this->assertSame('pending', $png->status);
    }

    // ---------------------------------------------------------------- batas 10 MB untuk semua jenis

    public function test_batas_10_mb_pdf_10240_kb_lolos_dan_10241_kb_ditolak_dengan_pesan_indonesia(): void
    {
        $this->assertNull($this->kirim(UploadedFile::fake()->create('pas.pdf', 10240, 'application/pdf')), '10 MB persis harus lolos.');
        $this->assertSame(1, LessonTaskSubmission::count());
        LessonTaskSubmission::query()->delete();
        Storage::disk('local')->deleteDirectory('lesson_submissions');

        $this->assertSame(self::PESAN_MAX, $this->kirim(UploadedFile::fake()->create('lebih.pdf', 10241, 'application/pdf')));
        $this->assertSame(0, LessonTaskSubmission::count());
        $this->assertSame([], Storage::disk('local')->allFiles('lesson_submissions'));
    }

    public function test_batas_10_mb_berlaku_untuk_foto_dan_dokumen_bukan_lagi_5_mb(): void
    {
        // Di bawah aturan lama (5 MB) semua kasus ini ditolak; sekarang 6 MB lolos untuk semua jenis.
        foreach (['besar.docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'besar.zip' => 'application/zip', 'besar.pdf' => 'application/pdf'] as $nama => $mime) {
            $this->assertNull($this->kirim(UploadedFile::fake()->create($nama, 6000, $mime)), "{$nama} 6 MB harus lolos (batas baru 10 MB).");
            LessonTaskSubmission::query()->delete();
        }
        $this->assertNull($this->kirim(UploadedFile::fake()->image('foto-besar.jpg', 800, 600)->size(10240)), 'Foto 10 MB persis harus lolos.');
        LessonTaskSubmission::query()->delete();

        $this->assertSame(self::PESAN_MAX, $this->kirim(UploadedFile::fake()->image('foto-terlalu-besar.jpg', 800, 600)->size(10241)));
        $this->assertSame(self::PESAN_MAX, $this->kirim(UploadedFile::fake()->create('zip-terlalu-besar.zip', 10241, 'application/zip')));
        $this->assertSame(0, LessonTaskSubmission::count());
    }

    // ---------------------------------------------------------------- ditolak

    #[DataProvider('berkasDitolak')]
    public function test_jenis_di_luar_daftar_ditolak_dengan_pesan_indonesia_dan_tidak_tersimpan(UploadedFile $berkas): void
    {
        $this->assertSame(self::PESAN_MIMES, $this->kirim($berkas));

        $this->assertSame(0, LessonTaskSubmission::count());
        $this->assertSame([], Storage::disk('local')->allFiles('lesson_submissions'));
    }

    public static function berkasDitolak(): array
    {
        return [
            'PPTX (sengaja tidak ditambahkan)' => [UploadedFile::fake()->create('slide.pptx', 100, 'application/vnd.openxmlformats-officedocument.presentationml.presentation')],
            'PPT (sengaja tidak ditambahkan)' => [UploadedFile::fake()->create('slide.ppt', 100, 'application/vnd.ms-powerpoint')],
            'SVG' => [UploadedFile::fake()->createWithContent('gambar.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
            'GIF' => [UploadedFile::fake()->createWithContent('anim.gif', "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;")],
            'HTML' => [UploadedFile::fake()->createWithContent('halaman.html', '<html><script>alert(1)</script></html>')],
            'PHP' => [UploadedFile::fake()->createWithContent('shell.php', '<?php system($_GET["c"]); ?>')],
            'HEIC (foto iPhone)' => [UploadedFile::fake()->create('IMG_0001.HEIC', 100, 'image/heic')],
            'EXE' => [UploadedFile::fake()->create('program.exe', 100, 'application/x-msdownload')],
        ];
    }

    #[DataProvider('berkasMenyamar')]
    public function test_isi_berkas_yang_menyamar_dengan_ekstensi_aman_ditolak_dari_isinya(string $nama, string $isi): void
    {
        $ditolak = false;
        try {
            $c = $this->kelas()
                ->call('_finishUpload', 'taskFile', [$this->unggahMentah($nama, $isi)], false)
                ->call('submitTask');
            $ditolak = $c->errors()->has('taskFile');
            $ditolak && $this->assertSame(self::PESAN_MIMES, $c->errors()->first('taskFile'));
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $ditolak = true;
        }

        $this->assertTrue($ditolak, "{$nama} berisi konten yang bukan jenis yang diizinkan tetapi diterima.");
        $this->assertSame(0, LessonTaskSubmission::count());
        $this->assertSame([], Storage::disk('local')->allFiles('lesson_submissions'));
    }

    public static function berkasMenyamar(): array
    {
        return [
            'PHP bernama .jpg' => ['foto.jpg', '<?php system($_GET["c"]); ?>'],
            'PHP bernama .pdf' => ['jawaban.pdf', '<?php system($_GET["c"]); ?>'],
            'HTML bernama .png' => ['foto.png', '<html><script>alert(1)</script></html>'],
            'SVG bernama .jpg' => ['foto.jpg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            'HEIC bernama .jpg' => ['IMG_0001.jpg', "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic".str_repeat("\x01", 2000)],
            'GIF bernama .png' => ['foto.png', "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;"],
        ];
    }

    public function test_berkas_kosong_0_byte_ditolak_di_server_dengan_pesan_indonesia(): void
    {
        // `required` dan `file` meloloskan berkas 0 byte, dan Livewire memakai ekstensi sebagai MIME untuk isi kosong, jadi tanpa aturan khusus berkas 0 byte
        // tersimpan sebagai .jpg ukuran 0 (temuan peninjau RI-5). Browser sudah menolaknya; server tetap harus menolak permintaan yang dibuat tangan.
        foreach (['kosong.jpg', 'kosong.png', 'kosong.pdf', 'kosong.zip'] as $nama) {
            $c = $this->kelas()->call('_finishUpload', 'taskFile', [$this->unggahMentah($nama, '')], false)->call('submitTask');

            $this->assertSame(self::PESAN_KOSONG, $c->errors()->first('taskFile'), "{$nama} 0 byte harus ditolak.");
        }
        $this->assertSame(0, LessonTaskSubmission::count());
        $this->assertSame([], Storage::disk('local')->allFiles('lesson_submissions'));

        // Berkas 1 byte (bukan kosong) tidak terkena aturan ini, jadi ZIP kecil yang sah tidak ikut terhalang.
        $this->kelas()->call('_finishUpload', 'taskFile', [$this->unggahMentah('kecil.zip', 'x')], false)->call('submitTask')->assertHasNoErrors();
        $this->assertSame(1, LessonTaskSubmission::count());
    }

    public function test_isi_yang_tidak_dikenali_mengikuti_ekstensi_nama_berkas_dan_tetap_aman_di_disk_privat(): void
    {
        // PERILAKU NYATA yang dicatat (temuan peninjau RI-4, S26): `mimes` hanya menolak isi yang DIKENALI sebagai jenis lain. Isi teks biasa atau biner acak
        // (finfo: text/plain, application/octet-stream) jatuh ke pemeriksaan EKSTENSI, jadi teks bernama .jpg atau .pdf diterima (di server nyata, kode PHP
        // yang didahului teks atau diberi lapisan lain juga lolos). Dampaknya dibatasi: disimpan di disk privat dengan nama acak, hanya disajikan sebagai
        // unduhan (attachment), tidak pernah dieksekusi atau dilayani sebagai gambar. Tes ini mengunci perilaku itu supaya dokumen tidak lagi mengklaim
        // "server menolak dari ISI" dan supaya penguatan di masa depan (exif_imagetype/getimagesize) mengubah tes ini dengan sengaja.
        foreach (['catatan.jpg' => "catatan saya\nbaris kedua\n", 'teks.pdf' => str_repeat('A', 500)] as $nama => $isi) {
            Storage::disk('local')->deleteDirectory('lesson_submissions');
            $this->kelas()->call('_finishUpload', 'taskFile', [$this->unggahMentah($nama, $isi)], false)->call('submitTask')->assertHasNoErrors();

            $kiriman = LessonTaskSubmission::sole();
            $ekstensi = pathinfo($nama, PATHINFO_EXTENSION);
            $this->assertMatchesRegularExpression('#^lesson_submissions/[A-Za-z0-9]{40}\.'.$ekstensi.'$#', $kiriman->file_path, 'Nama di disk acak, bukan nama dari klien.');
            Storage::disk('local')->assertExists($kiriman->file_path);
            Storage::disk('public')->assertMissing($kiriman->file_path);
            $this->assertContains($this->get('/storage/'.$kiriman->file_path)->getStatusCode(), [403, 404], 'Tidak pernah dapat diambil lewat URL publik.');
        }

        // Isi yang DIKENALI tetap ditolak walau berekstensi aman: inilah yang dijaga test_isi_berkas_yang_menyamar_....
        $c = $this->kelas()->call('_finishUpload', 'taskFile', [$this->unggahMentah('murni.jpg', '<?php system($_GET["c"]); ?>')], false)->call('submitTask');
        $this->assertSame(self::PESAN_MIMES, $c->errors()->first('taskFile'));
    }

    public function test_pdf_asli_dari_isi_tetap_diterima_lewat_unggahan_mentah(): void
    {
        $this->kelas()
            ->call('_finishUpload', 'taskFile', [$this->unggahMentah('asli.pdf', self::PDF)], false)
            ->call('submitTask')
            ->assertHasNoErrors();

        $kiriman = LessonTaskSubmission::sole();
        $this->assertSame('application/pdf', $kiriman->file_type);
        $this->assertSame('asli.pdf', $kiriman->file_name);
        $this->assertStringEndsWith('.pdf', $kiriman->file_path);
    }

    public function test_dua_berkas_sekaligus_ditolak_karena_satu_berkas_per_pengumpulan(): void
    {
        $dua = [
            $this->unggahMentah('a.pdf', self::PDF),
            $this->unggahMentah('b.pdf', self::PDF),
        ];

        $c = $this->kelas()->call('_finishUpload', 'taskFile', $dua, true)->call('submitTask');

        // Ditolak oleh aturan `file` (larik bukan satu berkas), dengan pesan Indonesia; bukan oleh pengecualian lain.
        $ditolak = $c->errors()->has('taskFile');
        $this->assertContains('Berkas tidak valid. Pilih ulang berkas Anda.', $c->errors()->get('taskFile'));
        $this->assertTrue($ditolak, 'Dua berkas dalam satu pengumpulan harus ditolak.');
        $this->assertSame(0, LessonTaskSubmission::count());
    }

    public function test_pesan_galat_wajib_dan_catatan_berbahasa_indonesia(): void
    {
        $c = $this->kelas()->call('submitTask');
        $this->assertSame('Pilih berkas jawaban terlebih dahulu.', $c->errors()->first('taskFile'));

        $c = $this->kelas()
            ->set('taskFile', UploadedFile::fake()->create('ok.pdf', 10, 'application/pdf'))
            ->set('taskNotes', str_repeat('a', 1001))
            ->call('submitTask');
        $this->assertSame('Catatan maksimal 1000 karakter.', $c->errors()->first('taskNotes'));
        $this->assertSame(0, LessonTaskSubmission::count());
    }

    // ---------------------------------------------------------------- aturan lama yang tidak boleh berubah

    public function test_tugas_yang_sudah_dinilai_tetap_tidak_bisa_diganti_walau_dengan_foto(): void
    {
        $this->kelas()->set('taskFile', UploadedFile::fake()->image('Foto Tugas (1).JPG', 600, 400))->call('submitTask')->assertHasNoErrors();
        $kiriman = LessonTaskSubmission::sole();
        $kiriman->update(['status' => 'graded', 'score' => 80, 'feedback' => 'Bagus']);
        $sebelum = $kiriman->fresh()->only(['file_path', 'file_name', 'file_type', 'file_size', 'status', 'score', 'feedback']);

        $this->kelas()
            ->set('taskFile', UploadedFile::fake()->image('baru.png', 100, 100))
            ->call('submitTask');

        $this->assertSame(1, LessonTaskSubmission::count());
        $this->assertSame($sebelum, $kiriman->fresh()->only(['file_path', 'file_name', 'file_type', 'file_size', 'status', 'score', 'feedback']));
        // Flash lama ("Tugas Anda sudah dinilai ...") tetap dipasang: sesi tes Livewire hanya menyimpan penandanya, bukan nilainya.
        $this->assertContains('error', session('_flash.new', []));
        $this->assertStringContainsString("'Tugas Anda sudah dinilai dan tidak dapat diunggah ulang.'", file_get_contents(app_path('Livewire/Classroom/Show.php')));
    }

    public function test_staf_pratinjau_yang_terdaftar_tidak_bisa_mengunggah_foto(): void
    {
        // Instruktur kursus ini membuka kursus sendiri sebagai pratinjau staf; terdaftar pun penjaga isPreviewMode menolak unggahan.
        $this->enroll($this->instruktur, $this->course);

        $this->kelas($this->instruktur)
            ->assertSet('isPreviewMode', true)
            ->set('taskFile', UploadedFile::fake()->image('foto.jpg', 100, 100))
            ->call('submitTask');

        $this->assertSame(0, LessonTaskSubmission::count());
    }

    public function test_aturan_validasi_di_sumber_dan_konfigurasi_unggahan_sementara_tidak_berubah(): void
    {
        $sumber = file_get_contents(app_path('Livewire/Classroom/Show.php'));
        $this->assertStringContainsString("'required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,zip,rar,jpg,jpeg,png', 'max:10240',", $sumber);
        $this->assertStringNotContainsString('max:5120', $sumber);
        $this->assertStringNotContainsString('ppt', substr($sumber, (int) strpos($sumber, "'taskFile' => ["), 200), 'PPT/PPTX tidak ikut ditambahkan ke tugas harian.');
        // Penyimpanan: disk privat local, folder lesson_submissions (tidak berubah).
        $this->assertStringContainsString("\$this->taskFile->store('lesson_submissions', 'local')", $sumber);

        // config/livewire.php tidak diubah: aturan bawaan Livewire (file|max:12288 = 12 MB) cukup untuk 10 MB, throttle dan disk tetap.
        $this->assertNull(config('livewire.temporary_file_upload.rules'));
        $this->assertSame('throttle:20,1', config('livewire.temporary_file_upload.middleware'));
        $this->assertSame('local', config('livewire.temporary_file_upload.disk'));
        $this->assertSame(['required', 'file', 'max:12288'], FileUploadConfiguration::rules());
    }

    public function test_galat_tahap_unggahan_sementara_menyebut_berkas_bukan_nama_properti(): void
    {
        // Livewire memeriksa unggahan sementara dengan atribut files.0 (lihat FileUploadController::validateAndStore). Bila PHP menolak berkas lebih dulu
        // (upload_max_filesize terlampaui), aturan `uploaded` gagal dan pesannya memakai nama atribut itu. Tanpa terjemahan 'files.0', peserta melihat
        // nama properti mentah ("taskFile gagal diunggah."): S22.
        $rusak = new UploadedFile(tempnam(sys_get_temp_dir(), 'ul'), 'besar.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);
        $validator = Validator::make(['files' => [$rusak]], ['files.*' => FileUploadConfiguration::rules()]);

        $this->assertTrue($validator->fails());
        $this->assertSame('Berkas gagal diunggah.', $validator->errors()->first('files.0'));
        $this->assertSame('berkas', trans('validation.attributes')['files.0']);
    }

    // ---------------------------------------------------------------- unduh dan izin (tidak berubah)

    public function test_instruktur_pemilik_kursus_mengunduh_foto_dengan_nama_aslinya_dan_instruktur_lain_ditolak(): void
    {
        $this->kelas()->set('taskFile', UploadedFile::fake()->image('Foto Tugas (1).JPG', 600, 400))->call('submitTask')->assertHasNoErrors();
        $kiriman = LessonTaskSubmission::sole();

        Livewire::actingAs($this->instruktur)->test(LessonSubmissionManager::class, ['course' => $this->course])
            ->call('downloadFile', $kiriman->id)
            ->assertFileDownloaded('Foto Tugas (1).JPG');

        $lain = $this->makeUser('instructor');
        Livewire::actingAs($lain)->test(LessonSubmissionManager::class, ['course' => $this->course])->assertForbidden();

        $admin = $this->makeUser('admin');
        Livewire::actingAs($admin)->test(LessonSubmissionManager::class, ['course' => $this->course])
            ->call('downloadFile', $kiriman->id)
            ->assertFileDownloaded('Foto Tugas (1).JPG');
    }

    public function test_peserta_dengan_akses_habis_tidak_dapat_mengunduh_kirimannya_lewat_pelajaran_tugas_pratinjau(): void
    {
        // downloadSubmission() memeriksa isEnrolled (aturan lama, jalur unduh TIDAK diubah). Peserta yang akses kelasnya sudah habis tetapi masih dapat
        // membuka pelajaran tugas yang is_preview dan punya kiriman tidak boleh mengunduh: tanpa pemeriksaan itu unduhan berhasil (uji mutasi X2).
        $this->tugas->update(['is_preview' => true]);
        $habis = $this->makeUser('student');
        Enrollment::create(['user_id' => $habis->id, 'course_id' => $this->course->id, 'enrolled_at' => now()->subMonths(3), 'expires_at' => now()->subDay(), 'status' => 'active']);
        Storage::disk('local')->put('lesson_submissions/lama.jpg', 'x');
        LessonTaskSubmission::create(['user_id' => $habis->id, 'lesson_id' => $this->tugas->id, 'file_path' => 'lesson_submissions/lama.jpg', 'file_name' => 'lama.jpg', 'file_type' => 'image/jpeg', 'file_size' => 1, 'status' => 'pending']);

        $this->kelas($habis)
            ->assertSet('isEnrolled', false)
            ->call('downloadSubmission')
            ->assertForbidden();
    }

    public function test_peserta_mengunduh_foto_miliknya_dan_peserta_lain_tidak_bisa(): void
    {
        $this->kelas()->set('taskFile', UploadedFile::fake()->image('milikku.jpg', 300, 200))->call('submitTask')->assertHasNoErrors();

        $this->kelas()->call('downloadSubmission')->assertFileDownloaded('milikku.jpg');

        // Peserta lain yang terdaftar tidak punya pengumpulan sendiri: downloadSubmission tidak pernah menunjuk milik orang lain.
        $lain = $this->makeUser('student');
        $this->enroll($lain, $this->course);
        $this->kelas($lain)->call('downloadSubmission')->assertForbidden();
    }

    public function test_kiriman_foto_tidak_dapat_diambil_lewat_url_publik(): void
    {
        $this->kelas()->set('taskFile', UploadedFile::fake()->image('privat.jpg', 100, 100))->call('submitTask')->assertHasNoErrors();
        $kiriman = LessonTaskSubmission::sole();

        $this->assertFalse(Storage::disk('public')->exists($kiriman->file_path));
        $this->assertFileDoesNotExist(public_path('storage/'.$kiriman->file_path));
        // Rute /storage bawaan hanya melayani disk publik; berkas privat tidak pernah dapat diambil lewat URL (403 atau 404, tidak pernah 200).
        $this->assertContains($this->get('/storage/'.$kiriman->file_path)->getStatusCode(), [403, 404]);
    }
}
