<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseProgramContent;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Support\ProgramPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\MembuatKursusPratinjau;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-15 (instruksi 2.3, 2.4, 4 butir 4): di bawah kolom "Video perkenalan (tautan YouTube)" pada halaman isi program, admin melihat apakah
 * kolom itu sedang tayang di halaman program atau kosong (dan pelajaran pratinjau mana yang dipakai), menurut data TERSIMPAN. Teks bantu
 * kolom itu juga disesuaikan dengan L-14 (video pratinjau di halaman program, bukan "di kartu beli"). Halaman ini khusus admin.
 */
class CourseProgramContentPratinjauTest extends TestCase
{
    use BuildsLmsFixtures;
    use MembuatKursusPratinjau;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['program_pages.admin_whatsapp' => '', 'tracking.meta.pixel_id' => null]);
    }

    private function isiProgram(Course $course, $pengguna = null)
    {
        return Livewire::actingAs($pengguna ?? $this->makeUser('admin'))->test(CourseProgramContent::class, ['course' => $course]);
    }

    private const STATUS = '//*[@data-status-video-perkenalan]';

    /**
     * Status yang diharapkan per kombinasi instruksi (nama kasus sama dengan kombinasiInstruksi()): [perkenalan, pelajaran, status, kalimat lengkap].
     *
     * @return array<string, array{0: string|null, 1: list<array<string, mixed>>, 2: string, 3: string}>
     */
    public static function statusPerKombinasi(): array
    {
        $kombinasi = self::kombinasiInstruksi();
        $harapan = [
            'perkenalan kosong dan satu pelajaran' => ['kosong', 'Kosong. Halaman program memakai pratinjau pelajaran: Pengantar Kelas.'],
            'perkenalan terisi dan pelajaran bertanda' => ['terisi', 'Sedang tayang di halaman program. Pratinjau pelajaran di Kurikulum tidak ditampilkan selama kolom ini terisi. Kosongkan untuk memakai pratinjau pelajaran: Pengantar Kelas.'],
            'dua pelajaran bertanda, yang paling awal tampil' => ['kosong', 'Kosong. Halaman program memakai pratinjau pelajaran: Pratinjau Pertama.'],
            'pelajaran bertanda bertipe PDF tidak dihitung' => ['kosong', 'Kosong. Halaman program memakai pratinjau pelajaran: belum ada.'],
            'URL perkenalan tidak sah, pelajaran yang tampil' => ['tidak-sah', 'Terisi tetapi bukan tautan YouTube yang sah, jadi diabaikan. Halaman program memakai pratinjau pelajaran: Pengantar Kelas.'],
        ];

        $hasil = [];
        foreach ($harapan as $nama => [$status, $kalimat]) {
            $hasil[$nama] = [$kombinasi[$nama][0], $kombinasi[$nama][1], $status, $kalimat];
        }

        return $hasil;
    }

    #[DataProvider('statusPerKombinasi')]
    public function test_status_di_bawah_kolom_video_perkenalan_benar_pada_lima_kombinasi_instruksi(?string $perkenalan, array $pelajaran, string $status, string $kalimat): void
    {
        $course = $this->kursusPratinjau($perkenalan, $pelajaran);
        $xp = $this->dom($this->isiProgram($course));

        $this->assertSame($kalimat, $this->teks($xp, self::STATUS.'/span[@data-status="'.$status.'"]'));
        $this->assertSame(1, $this->jumlah($xp, self::STATUS.'/span[@data-status]'), 'tepat satu status');
        $this->assertSame('status', $xp->query(self::STATUS)->item(0)->getAttribute('role'));
        $this->assertSame(0, $this->jumlah($xp, '//*[@data-status-belum-disimpan]'), 'tanpa perubahan yang belum disimpan');
    }

    public function test_status_terisi_tanpa_pelajaran_pratinjau_menyebut_belum_ada(): void
    {
        $course = $this->kursusPratinjau(self::urlYoutube(self::ID_PERKENALAN), [['judul' => 'Video biasa', 'preview' => false]]);

        $this->assertSame(
            'Sedang tayang di halaman program. Pratinjau pelajaran di Kurikulum tidak ditampilkan selama kolom ini terisi. Kosongkan untuk memakai pratinjau pelajaran: belum ada.',
            $this->teks($this->dom($this->isiProgram($course)), self::STATUS.'/span[@data-status="terisi"]'),
        );
    }

    public function test_status_terisi_menyebut_pelajaran_yang_akan_tayang_dan_bukan_pelajaran_pdf_yang_lebih_awal(): void
    {
        $course = $this->kursusPratinjau(self::urlYoutube(self::ID_PERKENALAN), [
            ['judul' => 'PDF Awal', 'type' => 'document', 'content' => 'x.pdf', 'preview' => true],
            ['judul' => 'Video Cadangan', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)],
        ]);

        $this->assertStringEndsWith('pratinjau pelajaran: Video Cadangan.', $this->teks($this->dom($this->isiProgram($course)), self::STATUS.'/span[@data-status="terisi"]'));
    }

    public function test_status_sama_dengan_yang_ditayangkan_halaman_publik(): void
    {
        foreach (self::kombinasiInstruksi() as $i => [$perkenalan, $pelajaran, $sumber, $judul]) {
            $course = $this->kursusPratinjau($perkenalan, $pelajaran, ['slug' => 'ks-publik-'.md5((string) $i)]);
            $publik = ProgramPage::forCourse(Course::findOrFail($course->id))->preview;
            $status = $this->teks($this->dom($this->isiProgram($course)), self::STATUS.'/span');

            if ($sumber === 'perkenalan') {
                $this->assertStringStartsWith('Sedang tayang', $status);
                $this->assertSame('Video perkenalan', $publik['title']);
            } else {
                $this->assertStringContainsString($judul === null ? 'belum ada' : $judul, $status);
                $this->assertSame($judul, $publik['title'] ?? null);
            }
        }
    }

    // ------------------------------------------------------------ segar sesudah simpan (instruksi 2.4)

    public function test_status_diperbarui_sesudah_simpan_tanpa_muat_ulang_dan_menggambarkan_data_tersimpan(): void
    {
        $course = $this->kursusPratinjau(null, [['judul' => 'Pengantar Kelas', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)]]);
        $c = $this->isiProgram($course);
        $this->assertSame('Kosong. Halaman program memakai pratinjau pelajaran: Pengantar Kelas.', $this->teks($this->dom($c), self::STATUS.'/span'));

        // Diketik tetapi belum disimpan: status tetap menggambarkan data tersimpan, dan ada penandanya.
        $c->set('intro_video_url', self::urlYoutube(self::ID_PERKENALAN));
        $xp = $this->dom($c);
        $this->assertSame(1, $this->jumlah($xp, self::STATUS.'/span[@data-status="kosong"]'));
        $this->assertSame(
            'Perubahan pada kolom ini belum disimpan; status di atas menggambarkan keadaan tersimpan.',
            $this->teks($xp, self::STATUS.'/span[@data-status-belum-disimpan]'),
        );

        // Disimpan di komponen yang sama: langsung "Sedang tayang", penanda hilang.
        $c->call('save')->assertHasNoErrors();
        $xp = $this->dom($c);
        $this->assertSame(1, $this->jumlah($xp, self::STATUS.'/span[@data-status="terisi"]'));
        $this->assertSame(0, $this->jumlah($xp, '//*[@data-status-belum-disimpan]'));
        $this->assertSame(self::urlYoutube(self::ID_PERKENALAN), Course::findOrFail($course->id)->intro_video_url);

        // Dikosongkan dan disimpan: kembali ke pratinjau pelajaran.
        $c->set('intro_video_url', '')->call('save')->assertHasNoErrors();
        $this->assertSame('Kosong. Halaman program memakai pratinjau pelajaran: Pengantar Kelas.', $this->teks($this->dom($c), self::STATUS.'/span'));
        $this->assertNull(Course::findOrFail($course->id)->intro_video_url);
    }

    public function test_perubahan_pelajaran_di_kurikulum_terbaca_pada_render_berikutnya_tanpa_status_basi(): void
    {
        $course = $this->kursusPratinjau(null, [['judul' => 'Pengantar Kelas', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)]]);
        $c = $this->isiProgram($course);

        Lesson::whereKey($this->idPelajaran($course, 'Pengantar Kelas'))->update(['is_preview' => false]);
        $c->call('$refresh');

        $this->assertSame('Kosong. Halaman program memakai pratinjau pelajaran: belum ada.', $this->teks($this->dom($c), self::STATUS.'/span'));
    }

    // ------------------------------------------------------------ teks bantu, kewenangan, permukaan baru

    public function test_teks_bantu_kolom_video_perkenalan_sesuai_pemutar_di_halaman_program(): void
    {
        $course = $this->kursusPratinjau(null, []);
        $html = $this->isiProgram($course)->html();

        $this->assertStringContainsString('Bila diisi, menjadi video pratinjau di halaman program (menggantikan pelajaran bertanda Pratinjau di Kurikulum). Video dimuat hanya saat diklik.', $html);
        $this->assertStringNotContainsString('menjadi video di kartu beli', $html);
        $this->assertStringContainsString('id="pc-video"', $html, 'jangkar tautan "Ubah Video perkenalan" di Kurikulum');
    }

    /**
     * Temuan tinjauan R4: tautan "Ubah Video perkenalan" mendarat di #pc-video; area gulirnya <main> di bawah header, jadi tanpa margin
     * gulir label di atas kolom ikut tergulir keluar dan admin melihat kolom tanpa judulnya.
     */
    public function test_jangkar_video_perkenalan_punya_margin_gulir_supaya_labelnya_ikut_terlihat(): void
    {
        $kolom = $this->dom($this->isiProgram($this->kursusPratinjau(null, [])))->query('//input[@id="pc-video"]');

        $this->assertSame(1, $kolom->length);
        $this->assertContains('scroll-mt-16', preg_split('/\s+/', trim($kolom->item(0)->getAttribute('class'))));
    }

    /**
     * Instruksi 2.5 butir 5: teks bantu di bawah kolom unggah sampul. Dikunci di PHPUnit (sebelumnya hanya dijaga harness Chromium
     * manual, jadi menghapus kalimatnya tidak menggagalkan CI; mutasi M26 dari audit). Tepat satu, di slot Poster video pratinjau saja.
     */
    public function test_teks_bantu_sampul_ada_tepat_satu_di_bawah_kolom_unggah_poster_pratinjau(): void
    {
        $xp = $this->dom($this->isiProgram($this->kursusPratinjau(null, [])));
        $bantuan = $xp->query('//*[@data-sampul-bantuan]');

        $this->assertSame(1, $bantuan->length, 'satu teks bantu sampul');
        $this->assertSame('Disarankan 1280x720 (16:9). Gambar dikecilkan otomatis.', trim(preg_replace('/\s+/', ' ', $bantuan->item(0)->textContent)));

        // Di dalam kotak slot "Poster video pratinjau" dan SESUDAH kolom unggah berkasnya; tidak ada di slot unggah lain.
        $slot = $bantuan->item(0)->parentNode;
        $this->assertSame('img-preview_poster', $slot->getAttribute('wire:key'));
        $this->assertStringContainsString('Poster video pratinjau', $slot->textContent);
        $this->assertSame('uploads.preview_poster', $xp->query('.//input[@type="file"]', $slot)->item(0)->getAttribute('wire:model'));
        $this->assertSame(1, $xp->query('.//input[@type="file"]/following::*[@data-sampul-bantuan][1]', $slot)->length, 'teks bantu di bawah kolom unggah');
        foreach (['img-persona_photo', 'img-class_screenshot'] as $lain) {
            $this->assertSame(0, $this->jumlah($xp, '//*[@*[name()="wire:key"]="'.$lain.'"]//*[@data-sampul-bantuan]'), "tidak ada di slot {$lain}");
        }
    }

    public function test_halaman_isi_program_tetap_khusus_admin(): void
    {
        $pemilik = $this->makeUser('instructor');
        $course = $this->kursusPratinjau(null, [], ['instructor_id' => $pemilik->id]);

        foreach ([$pemilik, $this->makeUser('instructor'), $this->makeUser('student')] as $pengguna) {
            $this->isiProgram($course, $pengguna)->assertForbidden();
        }
    }

    public function test_tidak_ada_properti_atau_metode_publik_baru_yang_bisa_dipanggil_atau_diubah_dari_browser(): void
    {
        $c = $this->isiProgram($this->kursusPratinjau(self::urlYoutube(self::ID_PERKENALAN), [['judul' => 'Pengantar', 'preview' => true, 'content' => self::urlYoutube(self::ID_A)]]));

        $data = json_encode($c->snapshot['data']);
        foreach (['pratinjau', 'belumDisimpan', 'introTidakSah', 'tayang'] as $kata) {
            $this->assertStringNotContainsStringIgnoringCase($kata, $data, "snapshot memuat {$kata}");
        }

        $this->assertTrue((new \ReflectionMethod(CourseProgramContent::class, 'statusPratinjau'))->isProtected());
        $this->expectException(MethodNotFoundException::class);
        $c->call('statusPratinjau');
    }

    public function test_status_hanya_memuat_pelajaran_kandidat_dalam_dua_kueri_dan_tidak_membaca_isi_satu_per_satu(): void
    {
        $course = $this->makeCourse(null, ['slug' => 'ks-kueri-isi-program', 'status' => 'published']);
        foreach (range(1, 6) as $m) {
            $modul = CourseModule::create(['course_id' => $course->id, 'title' => 'M'.$m, 'order' => $m]);
            foreach (range(1, 12) as $l) {
                Lesson::create(['module_id' => $modul->id, 'title' => "L{$m}-{$l}", 'slug' => "kq-{$m}-{$l}", 'type' => 'video', 'content' => self::urlYoutube('Isi'.sprintf('%02d%02d', $m, $l).'XYZ'),
                    'duration' => 60, 'order' => $l, 'is_preview' => $l === 5]);
            }
        }
        $c = $this->isiProgram($course);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $c->call('$refresh');
        $log = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $this->assertSame(0, $log->filter(fn ($q) => str_contains($q, 'select `content` from `lessons`'))->count(), 'tanpa kueri isi per pelajaran');
        $kandidat = $log->filter(fn ($q) => str_contains($q, 'from `lessons`') && str_contains($q, '`is_preview` = ?') && str_contains($q, '`type` = ?'));
        $this->assertSame(1, $kandidat->count(), 'satu kueri pelajaran kandidat (video bertanda pratinjau) untuk seluruh kursus, bukan 72 pelajaran');
    }
}
