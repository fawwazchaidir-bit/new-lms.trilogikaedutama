<?php

namespace Tests\Feature\Kelas;

use App\Models\Course;
use App\Models\CourseModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Kelas\Concerns\MembangunKelasHp;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Permintaan pemilik (2 Januari 2027, "kerjakan keduanya"): teks pemutar pelajaran yang masih Inggris diindonesiakan (keputusan U4 L-16
 * yang ditunda). Panjang teks di bar sempit HP diukur di Chromium (harness L-16a dan L-16b); yang dikunci di sini: teks baru ada, teks
 * Inggris lama tidak ada, dan bar pelajaran membedakan "Materi Sebelumnya/Berikutnya" dari tombol halaman PDF "Sebelumnya/Berikutnya".
 * Istilah serapan yang lazim di kalimat Indonesia (Quiz, Submit, Upload, Feedback, Review, Pre-Test, Post-Test, Mode Preview) sengaja dibiarkan.
 */
class PemutarPelajaranBahasaIndonesiaTest extends TestCase
{
    use BuildsLmsFixtures;
    use MembangunKelasHp;
    use RefreshDatabase;

    private function teks(string $html): string
    {
        return (string) preg_replace('/\s+/u', ' ', strip_tags($html));
    }

    public function test_bar_pelajaran_dan_panel_materi_berbahasa_indonesia(): void
    {
        $k = $this->kursusKelasHp(['teks']);
        $html = $this->halamanKelas($k['siswa'], $k['course'], $k['pelajaran']['teks']->slug)->getContent();
        $xp = $this->domKelas($html);
        $bar = $this->teks($xp->query('//*[@data-bar-pelajaran]')->item(0)->ownerDocument->saveHTML($xp->query('//*[@data-bar-pelajaran]')->item(0)));

        foreach (['Materi Sebelumnya', 'Tandai Selesai', 'Materi Berikutnya'] as $label) {
            $this->assertStringContainsString($label, $bar, "Bar pelajaran memuat \"$label\".");
        }
        foreach (['Previous Lesson', 'Next Lesson', 'Mark Complete', 'Watch to Complete', 'Completed'] as $inggris) {
            $this->assertStringNotContainsString($inggris, $bar, "Bar pelajaran tidak lagi memuat \"$inggris\".");
        }

        $teks = $this->teks($html);
        $this->assertMatchesRegularExpression('/\d+ dari \d+ materi selesai \(\d+%\)/', $teks, 'Progres panel materi.');
        $this->assertStringContainsString('Modul: Modul Uji Satu', $teks);
        $this->assertStringContainsString('Tugas Akhir', $teks);
        foreach (['lessons completed', 'Final Assignment', 'Module:'] as $inggris) {
            $this->assertStringNotContainsString($inggris, $teks, "Halaman kelas tidak lagi memuat \"$inggris\".");
        }
    }

    public function test_label_selesai_dan_tunggu_video_berbahasa_indonesia(): void
    {
        $yt = $this->kursusKelasHp(['yt']);
        $htmlYt = $this->halamanKelas($yt['siswa'], $yt['course'], $yt['pelajaran']['yt']->slug)->getContent();
        $this->assertStringContainsString('Tonton sampai Selesai', $htmlYt);
        $this->assertStringNotContainsString('Watch to Complete', $htmlYt);

        $selesai = $this->kursusKelasHp([]);
        $htmlSelesai = $this->halamanKelas($selesai['siswa'], $selesai['course'], $selesai['pelajaran']['teks']->slug)->getContent();
        $this->assertMatchesRegularExpression('/<\/svg>\s*Selesai\s*<!--/', $htmlSelesai);
    }

    public function test_toolbar_viewer_pdf_berbahasa_indonesia_dan_dibedakan_dari_bar_pelajaran(): void
    {
        $k = $this->kursusKelasHp(['dokumen']);
        $html = $this->halamanKelas($k['siswa'], $k['course'], $k['pelajaran']['dokumen']->slug)->getContent();
        $xp = $this->domKelas($html);

        foreach (['Sebelumnya', 'Berikutnya'] as $label) {
            $this->assertSame(1, $xp->query('//*[contains(concat(" ", normalize-space(@class), " "), " pdf-bar ")]//button[.//span[normalize-space(.)="'.$label.'"]]')->length, "Tombol halaman \"$label\" di toolbar PDF.");
        }
        foreach (['Perkecil', 'Perbesar', 'Alat Geser'] as $judul) {
            $this->assertSame(1, $xp->query('//button[@title="'.$judul.'"]')->length, "Tombol berjudul \"$judul\".");
        }
        $teks = $this->teks($html);
        $this->assertStringContainsString('Halaman', $teks);
        $this->assertStringContainsString('Memuat PDF...', $teks);
        $tanpaKomentar = (string) preg_replace('/<!--.*?-->/s', '', $html); // komentar developer tidak terlihat peserta
        foreach (['Zoom In', 'Zoom Out', 'Hand Tool', 'Loading PDF'] as $inggris) {
            $this->assertStringNotContainsString($inggris, $tanpaKomentar, "Viewer PDF tidak lagi memuat \"$inggris\".");
        }

        // Bar pelajaran memakai "Materi ...", jadi tidak bertabrakan dengan tombol halaman PDF di atas.
        $this->assertSame(1, $xp->query('//*[@data-bar-pelajaran]//a[contains(normalize-space(.), "Materi Sebelumnya")]')->length);
    }

    public function test_tombol_kembali_header_kelas_dan_video_cadangan_berbahasa_indonesia(): void
    {
        $k = $this->kursusKelasHp(['mp4']);
        $html = $this->halamanKelas($k['siswa'], $k['course'], $k['pelajaran']['mp4']->slug)->getContent();

        $this->assertStringContainsString('aria-label="Kembali ke dasbor"', $html);
        $this->assertStringNotContainsString('Kembali ke dashboard', $html);
        $this->assertStringContainsString('Peramban Anda tidak mendukung pemutar video.', $html);
        $this->assertStringNotContainsString('Your browser does not support', $html);
    }

    public function test_keadaan_kosong_dan_pesan_akses_memakai_kata_kursus(): void
    {
        $course = $this->makeCourse(null, ['title' => 'Kursus Kosong Uji', 'slug' => 'kursus-kosong-uji']);
        CourseModule::factory()->create(['course_id' => $course->id, 'title' => 'Modul Kosong', 'order' => 1]);
        $siswa = $this->makeUser('student');
        $this->enroll($siswa, $course);

        $teks = $this->teks($this->actingAs($siswa)->get(route('classroom.show', $course->slug))->assertOk()->getContent());
        $this->assertStringContainsString('Pilih materi untuk mulai belajar', $teks);
        $this->assertStringNotContainsString('Select a lesson', $teks);

        // Pesan PHP yang dikirim ke peserta: "course" memakai padanan "kursus" seperti di Completion.
        $kode = (string) file_get_contents(app_path('Livewire/Classroom/Show.php'));
        $this->assertSame(0, preg_match_all('/bergabung ke course ini|untuk course ini|progress tidak dicatat/', $kode));
        $this->assertStringContainsString('Anda harus bergabung ke kursus ini untuk mengakses tugas akhir.', $kode);
        $this->assertStringContainsString('Post-Test belum tersedia untuk kursus ini.', $kode);
        $this->assertStringContainsString("'Dokumen tidak ditemukan.'", (string) file_get_contents(app_path('Http/Controllers/LessonDocumentController.php')));
    }

    public function test_kalimat_pre_post_test_dan_header_post_test_berbahasa_indonesia(): void
    {
        $post = (string) file_get_contents(resource_path('views/livewire/classroom/post-test-player.blade.php'));
        $pre = (string) file_get_contents(resource_path('views/livewire/classroom/pre-test-player.blade.php'));

        $this->assertStringContainsString('<span>Nilai min: {{ $postTest->passing_score }}%</span>', $post, 'Label pendek supaya header tetap satu baris di 320 px.');
        $this->assertStringNotContainsString('Passing:', $post);
        $this->assertStringContainsString('setelah mengikuti kursus ini.', $post);
        $this->assertStringContainsString('sebelum memulai kursus.', $pre);
        $this->assertDoesNotMatchRegularExpression('/mengikuti course ini|memulai course\./', $post.$pre);
    }

    public function test_tugas_akhir_tidak_punya_subjudul_inggris_dan_kategori_kosong_berbahasa_indonesia(): void
    {
        $this->assertStringNotContainsString('Final Assignment', (string) file_get_contents(resource_path('views/livewire/classroom/submission-form.blade.php')));

        $course = $this->makeCourse(null, ['title' => 'Kursus Tanpa Kategori', 'slug' => 'kursus-tanpa-kategori']);
        Course::whereKey($course->id)->update(['category_id' => null, 'status' => 'published']);

        foreach (['/courses', '/'] as $url) {
            $teks = $this->teks($this->get($url)->assertOk()->getContent());
            $this->assertStringNotContainsString('Uncategorized', $teks, "$url: kategori kosong tidak berbahasa Inggris.");
        }
        $this->assertStringContainsString('Tanpa Kategori', $this->teks($this->get('/courses')->getContent()));
    }

    public function test_tidak_ada_teks_inggris_yang_dikenal_di_berkas_pemutar(): void
    {
        $berkas = [
            'resources/views/livewire/classroom/show.blade.php',
            'resources/views/livewire/classroom/quiz-player.blade.php',
            'resources/views/livewire/classroom/pre-test-player.blade.php',
            'resources/views/livewire/classroom/post-test-player.blade.php',
            'resources/views/livewire/classroom/submission-form.blade.php',
            'resources/views/livewire/course/completion.blade.php',
            'resources/views/livewire/course/completion-not-passed.blade.php',
        ];
        $terlarang = ['Previous Lesson', 'Next Lesson', 'Mark Complete', 'Watch to Complete', 'Loading PDF', 'Select a lesson', 'Hand Tool', 'Beli Full Course', 'lessons completed', 'Final Assignment</p>', 'Module: ', 'Uncategorized', 'Passing:', 'Your browser does not support', 'Submission Terakhir'];

        foreach ($berkas as $jalur) {
            $isi = (string) preg_replace('/\{\{--.*?--\}\}|<!--.*?-->/s', '', (string) file_get_contents(base_path($jalur)));
            foreach ($terlarang as $inggris) {
                $this->assertStringNotContainsString($inggris, $isi, "$jalur memuat \"$inggris\".");
            }
        }
    }

    public function test_tanggal_di_pemutar_memakai_nama_bulan_bahasa_aplikasi(): void
    {
        // format() selalu menulis bulan Inggris (May, Aug, Oct, Dec); translatedFormat() mengikuti locale id (Mei, Agu/Agt, Okt, Des).
        foreach (['livewire/classroom/submission-form.blade.php', 'livewire/classroom/show.blade.php', 'livewire/course/completion.blade.php'] as $berkas) {
            $isi = (string) preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents(resource_path("views/$berkas")));
            $this->assertDoesNotMatchRegularExpression("/->format\\('d M/", $isi, "$berkas: tanggal tampak memakai format() berbahasa Inggris.");
        }
        $this->assertSame('05 Mei 2027, 10:00', \Illuminate\Support\Carbon::parse('2027-05-05 10:00')->translatedFormat('d M Y, H:i'));
    }

    public function test_istilah_serapan_dan_judul_terkunci_sengaja_tidak_diubah(): void
    {
        $show = (string) file_get_contents(resource_path('views/livewire/classroom/show.blade.php'));
        $kuis = (string) file_get_contents(resource_path('views/livewire/classroom/quiz-player.blade.php'));

        $this->assertStringContainsString('Mode Preview', $show, 'Judul banner pratinjau dikunci tes L-16a dan L-13.');
        $this->assertStringContainsString('Submit Quiz', $kuis, 'Tombol kirim kuis dikunci tes tata letak HP (satu baris di 320 px).');
        $this->assertStringContainsString('Mulai Quiz', $kuis);
    }
}
