<?php

namespace Tests\Feature\Kelas;

use App\Livewire\Classroom\QuizPlayer;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Kelas\Concerns\MembangunKelasHp;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16a (3.5): kuis nyaman di HP.
 *
 * Tiga hal yang dikunci: (1) layar awal tidak lagi menulis "0 pertanyaan" di judul (sumber jumlah sama dengan baris "Siap Mengerjakan Quiz?"),
 * (2) pewaktu kuis adalah SATU elemen dengan dua tampilan (bar satu baris yang menempel di bawah header di HP; kartu melayang seperti semula
 * dari lg ke atas) dan tidak lagi `fixed top-4 right-4` di HP yang menutupi menu akun, (3) kartu kuis tanpa bingkai ganda di HP.
 * Hitung mundur, sinkronisasi server, dan antrean jawaban luring TIDAK diubah; yang berubah hanya letak dan kelas elemen pewaktu.
 *
 * Waktu dibekukan dengan Carbon::setTestNow dan dikembalikan di tearDown.
 */
class KuisHpStrukturTest extends TestCase
{
    use BuildsLmsFixtures;
    use MembangunKelasHp;
    use RefreshDatabase;

    private Course $course;

    private User $peserta;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-03-02 09:00:00', 'UTC'));
        $this->course = $this->makeCourse();
        $this->peserta = $this->makeUser('student');
        $this->enroll($this->peserta, $this->course);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pemain(Lesson $lesson): Testable
    {
        return Livewire::actingAs($this->peserta)->test(QuizPlayer::class, ['lesson' => $lesson->fresh()]);
    }

    private function sumber(): string
    {
        return (string) file_get_contents(resource_path('views/livewire/classroom/quiz-player.blade.php'));
    }

    /** Jumlah kemunculan "N pertanyaan" (angka persis, bukan bagian dari angka lain) di teks halaman. */
    private function jumlahTeks(string $html, int $n): int
    {
        return preg_match_all('/(?<![0-9])'.$n.' pertanyaan/', strip_tags($html));
    }

    // ---------------------------------------------------------------- "0 pertanyaan"

    public function test_layar_awal_kuis_tidak_menampilkan_0_pertanyaan_dan_jumlah_sama_di_judul_dan_isi(): void
    {
        // Bank 5 soal, batas 3 per percobaan: peserta akan menerima 3 soal (Lesson::quizQuestionCount).
        $lesson = $this->makeQuizLesson($this->course, 5, ['quiz_questions_per_attempt' => 3]);
        $html = $this->pemain($lesson)->html();

        $this->assertStringContainsString('Siap Mengerjakan Quiz?', $html, 'layar awal');
        $this->assertSame(0, $this->jumlahTeks($html, 0), 'Judul menulis "0 pertanyaan" karena $questions belum dimuat sebelum kuis dimulai.');
        $this->assertSame(2, $this->jumlahTeks($html, 3), 'Jumlah soal yang sama di judul dan di isi layar awal.');
        $this->assertSame(0, $this->jumlahTeks($html, 5), 'Bukan ukuran bank (5).');
    }

    public function test_layar_awal_kuis_tanpa_batas_memakai_seluruh_bank(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 4);
        $html = $this->pemain($lesson)->html();

        $this->assertSame(2, $this->jumlahTeks($html, 4));
        $this->assertSame(0, $this->jumlahTeks($html, 0));
    }

    public function test_jumlah_soal_di_judul_sesudah_mulai_dan_sesudah_dikirim_memakai_soal_yang_terkunci(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 5, ['quiz_questions_per_attempt' => 3]);
        $pemain = $this->pemain($lesson)->call('startQuiz');

        // Sedang mengerjakan: judul memakai jumlah soal percobaan (3), tanpa kueri hitung tambahan pada tiap pilihan.
        $this->assertSame(1, $this->jumlahTeks($pemain->html(), 3));
        $this->assertSame(0, $this->jumlahTeks($pemain->html(), 0));

        foreach ($pemain->get('questions') as $soal) {
            $pemain->call('selectOption', $soal->id, $this->quizCorrectOptionId($soal));
        }
        $pemain->call('submitQuiz')->assertSet('submitted', true);
        $this->assertSame(1, $this->jumlahTeks($pemain->html(), 3), 'Layar hasil tetap menyebut jumlah soal percobaan.');
    }

    // ---------------------------------------------------------------- pewaktu

    public function test_timer_kuis_tidak_fixed_tanpa_awalan_lg_dan_menjadi_bar_sticky_di_bawah_header(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 3, ['quiz_time_limit' => 10]);
        $pemain = $this->pemain($lesson)->call('startQuiz');
        $xp = $this->domKelas($pemain->html());

        $timer = $this->satu($xp, '//*[@data-timer-kuis]');
        $token = $this->tokenKelas($timer);
        foreach (['sticky', 'top-[var(--kelas-header)]', 'z-20', '-mx-4', 'h-10', 'items-center', 'px-4'] as $t) {
            $this->assertContains($t, $token, "Bar waktu kuis kehilangan `{$t}`.");
        }
        // Kartu melayang lama hanya dari lg ke atas.
        foreach (['lg:fixed', 'lg:top-4', 'lg:right-4', 'lg:z-50', 'lg:rounded-xl', 'lg:shadow-lg'] as $t) {
            $this->assertContains($t, $token, "Desktop kehilangan `{$t}` (kartu melayang di kanan atas).");
        }
        foreach (['fixed', 'top-4', 'right-4', 'z-50', 'rounded-xl', 'shadow-lg', 'p-4'] as $terlarang) {
            $this->assertNotContains($terlarang, $token, "`{$terlarang}` tanpa awalan lg: membuat timer menutupi menu akun di HP.");
        }

        // Satu elemen, dua tampilan: tidak ada salinan kedua.
        $this->assertSame(1, $xp->query('//*[@data-timer-kuis]')->length);
        $this->assertSame(1, substr_count($pemain->html(), 'x-text="formatTime(remainingTime)"'), 'Hanya satu penampil sisa waktu.');

        // Memuat jumlah terjawab (hanya HP), dibaca dari state kuis aktif.
        $jumlah = $this->satu($xp, '//*[@data-terjawab-kuis]');
        $this->assertContains('lg:hidden', $this->tokenKelas($jumlah));
        $this->assertStringContainsString('terjawab', $jumlah->textContent);
        $this->assertStringContainsString('x-text="answeredCount"', $pemain->html());
        $this->assertStringContainsString('x-text="totalQuestions"', $pemain->html());

        // Elemen berada di dalam blok kuis aktif (wire:key per percobaan) supaya dapat membaca answeredCount dan totalQuestions.
        $dalamBlokAktif = false;
        foreach ($this->leluhur($timer) as $e) {
            if (str_starts_with($e->getAttribute('wire:key'), 'quiz-attempt-')) {
                $dalamBlokAktif = true;
            }
        }
        $this->assertTrue($dalamBlokAktif, 'Elemen pewaktu harus berada di dalam blok kuis aktif.');
    }

    public function test_timer_kuis_hanya_ada_pada_kuis_berbatas_waktu(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 3);
        $pemain = $this->pemain($lesson)->call('startQuiz');

        $this->assertStringNotContainsString('data-timer-kuis', $pemain->html());
        $this->assertStringNotContainsString('formatTime(remainingTime)', $pemain->html());
        // Tampilan lama "x selesai" di kepala kemajuan tetap ada.
        $this->assertStringContainsString('selesai', $pemain->html());
    }

    public function test_timer_kuis_tidak_ada_di_layar_awal_dan_layar_hasil(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2, ['quiz_time_limit' => 10]);
        $pemain = $this->pemain($lesson);
        $this->assertStringNotContainsString('data-timer-kuis', $pemain->html(), 'layar awal');

        $pemain->call('startQuiz');
        foreach ($pemain->get('questions') as $soal) {
            $pemain->call('selectOption', $soal->id, $this->quizCorrectOptionId($soal));
        }
        $pemain->call('submitQuiz')->assertSet('submitted', true);
        $this->assertStringNotContainsString('data-timer-kuis', $pemain->html(), 'layar hasil');
    }

    public function test_hitung_mundur_kuis_tidak_berubah(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 3, ['quiz_time_limit' => 10]);
        $html = $this->pemain($lesson)->call('startQuiz')->html();
        $sumber = $this->sumber();

        // Nilai awal dari server dan tenggat absolut (HP yang tidur tidak membuat timer melenceng dari server).
        $this->assertStringContainsString('remainingTime: 600,', $html);
        $this->assertStringContainsString('timeLimit: 600,', $html);
        foreach ([
            'this.deadline = Date.now() + this.remainingTime * 1000;',
            'this.timerInterval = setInterval(() => this.tick(), 1000);',
            "document.addEventListener('visibilitychange', () => { if (!document.hidden && this.deadline) this.tick(); });",
            'this.remainingTime = Math.max(0, Math.ceil((this.deadline - Date.now()) / 1000));',
            'if (this.remainingTime <= 0) this.expire();',
            '$wire.timeExpired().then(() => {',
            "Livewire.on('quiz-started', (e) => {",
        ] as $potongan) {
            $this->assertSame(1, substr_count($sumber, $potongan), "Hitung mundur berubah: `{$potongan}`.");
        }
        // Kartu melayang lama dihapus dari luar blok aktif: tidak ada `fixed top-4 right-4` polos di sumber.
        $this->assertDoesNotMatchRegularExpression('/(?<![:\w-])fixed top-4 right-4/', $sumber);
    }

    // ---------------------------------------------------------------- kartu tanpa bingkai ganda

    public function test_kartu_kuis_tanpa_bingkai_sudut_dan_padding_ganda_di_hp(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 2);
        $xp = $this->domKelas($this->pemain($lesson)->html());

        $akar = $this->satu($xp, "//*[@*[name()='wire:id']]");
        $token = $this->tokenKelas($akar);
        foreach (['p-0', 'lg:p-12', 'lg:rounded-2xl', 'lg:shadow-sm', 'lg:border', 'lg:bg-white', 'w-full', 'max-w-4xl', 'mx-auto'] as $t) {
            $this->assertContains($t, $token, "Kartu kuis kehilangan `{$t}`.");
        }
        foreach (['rounded-2xl', 'shadow-sm', 'border', 'p-8', 'bg-white'] as $terlarang) {
            $this->assertNotContains($terlarang, $token, "`{$terlarang}` tanpa awalan lg: membuat bingkai dan padding ganda di HP (padding 16 px sudah dari kotak isi pelajaran).");
        }
    }

    // ---------------------------------------------------------------- baris navigasi di layar 320 px

    public function test_baris_navigasi_kuis_muat_di_layar_320_px_tanpa_melebarkan_dokumen(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 3, ['quiz_time_limit' => 10]);
        $xp = $this->domKelas($this->pemain($lesson)->call('startQuiz')->html());

        // Kartu kuis kini tanpa padding di HP (lebar baris 288 px di 320 px). Sebelumnya (162 px) + Selanjutnya (157 px) = 319 px sehingga
        // dokumen melebar 16 px (scrollWidth 336 > 320) dan halaman bisa digeser ke samping. Di bawah sm tombol diringkas: padding dan jarak
        // ikon-teks dikecilkan, dan kedua tombol boleh menyusut (min-w-0) bila jenis huruf perangkat lebih lebar dari perkiraan.
        $baris = $this->satu($xp, '//div[.//button[contains(normalize-space(.), "Sebelumnya")]][contains(concat(" ", normalize-space(@class), " "), " border-t ")]');
        $tokenBaris = $this->tokenKelas($baris);
        foreach (['flex', 'items-center', 'justify-between', 'max-sm:gap-2', 'max-[359px]:gap-1'] as $t) {
            $this->assertContains($t, $tokenBaris, "Baris navigasi kuis kehilangan `{$t}`.");
        }

        $tombol = [
            'Sebelumnya' => $this->satu($xp, '//button[contains(normalize-space(.), "Sebelumnya")]'),
            'Selanjutnya' => $this->satu($xp, '//button[contains(normalize-space(.), "Selanjutnya")]'),
        ];
        foreach ($tombol as $nama => $e) {
            $token = $this->tokenKelas($e);
            foreach (['max-sm:px-3', 'max-sm:gap-1', 'max-[359px]:px-2', 'min-w-0', 'px-5', 'gap-2'] as $t) {
                $this->assertContains($t, $token, "Tombol {$nama} kehilangan `{$t}` (px-5 dan gap-2 tetap untuk sm ke atas).");
            }
        }

        // Soal terakhir: Sebelumnya + Submit Quiz. Tanpa ini Submit Quiz menyusut dan teksnya membungkus (tombol setinggi 72 px di 320 px);
        // di bawah 360 px padding diperkecil lagi (Inter 16 px: 142 + 152 + 8 = 302 px > 288 px dengan px-3, 282 px dengan px-2).
        $kirim = $this->tokenKelas($this->satu($xp, '//button[contains(normalize-space(.), "Submit Quiz")]'));
        foreach (['px-6', 'max-sm:px-3', 'max-[359px]:px-2', 'min-w-0'] as $t) {
            $this->assertContains($t, $kirim, "Tombol Submit Quiz kehilangan `{$t}`.");
        }
    }

    public function test_kotak_nomor_dan_pilihan_kuis_tidak_berhenti_di_balik_header_dan_bar_waktu(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 3, ['quiz_time_limit' => 10]);
        $xp = $this->domKelas($this->pemain($lesson)->call('startQuiz')->html());

        // scrollIntoView({block: 'nearest'}) pada kotak nomor aktif dan fokus papan ketik pada pilihan menggulir ke tepi layar; header (52 px)
        // dan bar waktu (40 px) menempel di atas, jadi kotak nomor dan "Soal x / N" tertutup bila tidak ada scroll-margin.
        $nomor = $xp->query('//button[contains(@class, "snap-center")]');   // kotak nomor (atribut @click tidak selamat dari parser libxml)
        $this->assertSame(3, $nomor->length);
        foreach ($nomor as $e) {
            $this->assertContains('max-lg:scroll-mt-[calc(var(--kelas-header)+3.5rem)]', $this->tokenKelas($e));
        }
        $pilihan = $xp->query('//button[contains(@class, "border-2") and contains(@class, "rounded-xl")]');   // pilihan jawaban
        $this->assertSame(9, $pilihan->length);
        foreach ($pilihan as $e) {
            $this->assertContains('max-lg:scroll-mt-[calc(var(--kelas-header)+3.5rem)]', $this->tokenKelas($e));
        }
    }

    public function test_perilaku_kuis_tidak_berubah_jawaban_hanya_lewat_selectOption_dan_dinilai_server(): void
    {
        $lesson = $this->makeQuizLesson($this->course, 3, ['quiz_time_limit' => 10]);
        $pemain = $this->pemain($lesson)->call('startQuiz');

        // Tombol jawaban kuis tetap memakai state Alpine yang sudah ada (selectAnswer), bukan state optimistis Pre/Post-Test.
        $html = $pemain->html();
        $this->assertSame(9, substr_count($html, '@click="selectAnswer('));
        $this->assertStringNotContainsString('opsi-dipilih', $html);

        foreach ($pemain->get('questions') as $i => $soal) {
            $pemain->call('selectOption', $soal->id, $i < 2 ? $this->quizCorrectOptionId($soal) : $this->quizWrongOptionId($soal));
        }
        $pemain->call('submitQuiz')->assertSet('submitted', true);
        $this->assertEqualsWithDelta(66.7, (float) $pemain->get('score'), 0.5, '2 dari 3 benar (skor dibulatkan server).');
    }
}
