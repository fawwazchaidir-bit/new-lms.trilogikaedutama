<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseCurriculum;
use App\Livewire\Admin\PostTestManager;
use App\Livewire\Classroom\PostTestPlayer;
use App\Models\PostTestQuestion;
use App\Support\PostTestArchiveSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Feature\Concerns\BuildsArsipSoalFixtures;
use Tests\TestCase;

/**
 * L-10 ("Selesai bila" butir 9): migrasi kolom arsip bersifat ADITIF dan aman. Diuji di MariaDB dan MySQL 8.
 *
 * Tes yang menjalankan DDL meng-commit transaksi tes (MySQL), jadi di akhir skema dipulihkan dari nol dengan migrate:fresh dan memo
 * penjaga skema dilupakan (pola FmsL7PartialSchemaTest). Tidak ada kolom JSON sehingga ComparesJsonColumns tidak diperlukan.
 */
class ArsipSoalMigrasiTest extends TestCase
{
    use BuildsArsipSoalFixtures;
    use RefreshDatabase;

    private const TABEL = 'post_test_questions';

    private const BERKAS = 'database/migrations/2026_12_28_100000_add_archive_columns_to_post_test_questions.php';

    /** Kolom tabel sebelum L-10, berurutan. */
    private const KOLOM_LAMA = ['id', 'post_test_id', 'course_module_id', 'question_text', 'order', 'point', 'created_at', 'updated_at'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpArsip();
    }

    protected function tearDown(): void
    {
        PostTestArchiveSchema::forget();
        $this->tearDownArsip();

        parent::tearDown();
    }

    private function migrasi(): object
    {
        return require base_path(self::BERKAS);
    }

    private function pulihkanSkema(): void
    {
        PostTestArchiveSchema::forget();
        $this->artisan('migrate:fresh', ['--force' => true]);
    }

    /** @return list<string> */
    private function namaKolom(): array
    {
        return array_column(Schema::getColumns(self::TABEL), 'name');
    }

    /** @return array<string,mixed>|null */
    private function fkPengarsip(): ?array
    {
        return collect(Schema::getForeignKeys(self::TABEL))->first(fn ($fk) => $fk['columns'] === ['archived_by']);
    }

    /** Sidik semua kolom LAMA seluruh baris: bukti bahwa data lama tidak berubah. */
    private function sidikDataLama(): string
    {
        $kolom = implode(',', array_map(fn ($k) => "`{$k}`", self::KOLOM_LAMA));

        return md5(json_encode(DB::select("SELECT {$kolom} FROM `" . self::TABEL . '` ORDER BY id')));
    }

    public function test_kolom_arsip_nullable_tanpa_default_dan_indeks_serta_fk_lama_utuh(): void
    {
        $kolom = collect(Schema::getColumns(self::TABEL))->keyBy('name');

        foreach (['archived_at', 'archived_by'] as $nama) {
            $this->assertTrue($kolom->has($nama), "kolom {$nama} ada");
            $this->assertTrue($kolom[$nama]['nullable'], "kolom {$nama} nullable (NULL = aktif)");
            // MariaDB melaporkan default kolom nullable tanpa default sebagai teks 'NULL'; MySQL 8 sebagai null.
            $this->assertContains(strtolower((string) $kolom[$nama]['default']), ['', 'null'], "kolom {$nama} tanpa default");
        }
        $this->assertStringContainsString('timestamp', strtolower($kolom['archived_at']['type_name']));
        $this->assertStringContainsString('bigint', strtolower($kolom['archived_by']['type_name']));

        // Kolom dan struktur lama tidak disentuh.
        $this->assertSame(self::KOLOM_LAMA, array_values(array_intersect($this->namaKolom(), self::KOLOM_LAMA)));
        $indeks = collect(Schema::getIndexes(self::TABEL))->pluck('name');
        $this->assertTrue($indeks->contains('ptq_test_module_idx'), 'indeks (post_test_id, course_module_id) tetap ada');
        $this->assertSame(
            'set null',
            strtolower(collect(Schema::getForeignKeys(self::TABEL))->first(fn ($fk) => $fk['columns'] === ['course_module_id'])['on_delete']),
            'FK course_module_id tetap nullOnDelete'
        );

        // Tanpa indeks baru pada archived_at (keputusan K4): satu-satunya indeks ber-archived_by adalah indeks FK otomatis.
        $this->assertSame([], collect(Schema::getIndexes(self::TABEL))->filter(fn ($i) => in_array('archived_at', $i['columns'], true))->all());
    }

    public function test_fk_pengarsip_menjadi_null_saat_pengguna_dihapus_dan_soal_tetap_arsip(): void
    {
        [, $test] = $this->bankArsip([2]);
        $staf = $this->makeUser('admin');
        $soal = $test->allQuestions()->first();
        $this->arsipkanLangsung([$soal], $staf->id);

        $this->assertSame($staf->id, (int) PostTestQuestion::whereKey($soal->id)->value('archived_by'));
        $this->assertSame('set null', strtolower($this->fkPengarsip()['on_delete']));

        DB::table('model_has_roles')->where('model_id', $staf->id)->delete();
        DB::table('users')->where('id', $staf->id)->delete();

        $baris = PostTestQuestion::findOrFail($soal->id);
        $this->assertNull($baris->archived_by, 'Identitas pengarsip hilang bersama akunnya');
        $this->assertNotNull($baris->archived_at, 'Soal tetap arsip');
        $this->assertSame(0, $test->fresh()->questions()->whereKey($soal->id)->count(), 'Soal tetap tidak diundi');
    }

    public function test_down_hanya_membuang_struktur_baru_dan_aman_diulang(): void
    {
        [$course, $test, $uk] = $this->bankArsip([3, 2]);
        $murid = $this->makeUser('student');
        $this->enroll($murid, $course);
        $this->kerjakanPercobaan($test, $murid);
        $this->arsipkanLangsung($test->allQuestions()->limit(1)->pluck('id'));

        $sidik = $this->sidikDataLama();
        $jumlah = fn () => [
            DB::table('post_test_options')->count(), DB::table('post_test_attempts')->count(),
            DB::table('post_test_attempt_questions')->count(), DB::table('post_test_answers')->count(),
        ];
        $lain = $jumlah();

        try {
            $this->migrasi()->down();
            $this->assertNull($this->fkPengarsip(), 'FK dilepas');
            $this->assertSame(self::KOLOM_LAMA, $this->namaKolom(), 'Hanya kolom arsip yang dibuang; kolom lama utuh');
            $this->assertSame($sidik, $this->sidikDataLama(), 'Data lama tidak berubah');
            $this->assertSame($lain, $jumlah(), 'Tabel lain tidak tersentuh');
            $this->assertSame(
                'set null',
                strtolower(collect(Schema::getForeignKeys(self::TABEL))->first(fn ($fk) => $fk['columns'] === ['course_module_id'])['on_delete']),
                'FK course_module_id tidak ikut terlepas'
            );

            $this->migrasi()->down(); // diulang: tidak ada galat, tidak ada perubahan
            $this->assertSame(self::KOLOM_LAMA, $this->namaKolom());
            $this->assertSame($sidik, $this->sidikDataLama());

            // Naik lagi: kolom kembali, semua baris lama otomatis aktif (NULL), data lama utuh.
            $this->migrasi()->up();
            $this->assertContains('archived_at', $this->namaKolom());
            $this->assertContains('archived_by', $this->namaKolom());
            $this->assertNotNull($this->fkPengarsip());
            $this->assertSame($sidik, $this->sidikDataLama());
            $this->assertSame(0, DB::table(self::TABEL)->whereNotNull('archived_at')->count(), 'Semua soal aktif sesudah migrasi');
            $this->assertSame(0, DB::table(self::TABEL)->whereNotNull('archived_by')->count());
        } finally {
            $this->pulihkanSkema();
        }
    }

    public function test_up_aman_diulang_dan_melengkapi_fk_yang_hilang(): void
    {
        try {
            $sebelum = $this->namaKolom();
            $this->migrasi()->up(); // sudah dimigrasi: tidak ada yang berubah, tidak ada galat
            $this->assertSame($sebelum, $this->namaKolom());
            $this->assertNotNull($this->fkPengarsip());

            // Migrasi terhenti sesudah kolom ditambah tetapi sebelum FK (DDL MySQL tidak transaksional): up() melengkapi.
            Schema::table(self::TABEL, fn ($t) => $t->dropForeign($this->fkPengarsip()['name']));
            $this->assertNull($this->fkPengarsip());
            $this->migrasi()->up();
            $fk = $this->fkPengarsip();
            $this->assertNotNull($fk, 'FK dilengkapi');
            $this->assertSame('set null', strtolower($fk['on_delete']));
            $this->assertSame('users', $fk['foreign_table']);

            // Terhenti sesudah kolom pertama saja: up() melengkapi kolom kedua dan FK.
            $this->migrasi()->down();
            Schema::table(self::TABEL, fn ($t) => $t->timestamp('archived_at')->nullable()->after('point'));
            $this->assertContains('archived_at', $this->namaKolom());
            $this->assertNotContains('archived_by', $this->namaKolom());
            $this->migrasi()->up();
            $this->assertContains('archived_by', $this->namaKolom());
            $this->assertNotNull($this->fkPengarsip());
        } finally {
            $this->pulihkanSkema();
        }
    }

    public function test_penjaga_skema_mengingat_hasil_positif_dan_tidak_mengingat_negatif(): void
    {
        $hitung = function (callable $aksi): int {
            $jumlah = 0;
            DB::listen(function () use (&$jumlah) {
                $jumlah++;
            });
            $aksi();

            return $jumlah;
        };

        try {
            PostTestArchiveSchema::forget();
            $this->assertSame(1, $hitung(fn () => $this->assertTrue(PostTestArchiveSchema::ready())), 'Pemanggilan pertama: satu kueri skema');
            $this->assertSame(0, $hitung(fn () => $this->assertTrue(PostTestArchiveSchema::ready())), 'Hasil positif diingat: tanpa kueri');
            $this->assertSame(0, $hitung(fn () => $this->assertTrue(PostTestArchiveSchema::ready())));

            // Kolom dibuang sungguhan (kode terpasang sebelum migrate): hasil negatif TIDAK diingat.
            $this->migrasi()->down();
            PostTestArchiveSchema::forget();
            $this->assertSame(1, $hitung(fn () => $this->assertFalse(PostTestArchiveSchema::ready())));
            $this->assertSame(1, $hitung(fn () => $this->assertFalse(PostTestArchiveSchema::ready())), 'Hasil negatif tidak diingat: tiap panggilan memeriksa skema');

            // Kolom hanya sebagian: belum siap.
            Schema::table(self::TABEL, fn ($t) => $t->timestamp('archived_at')->nullable()->after('point'));
            $this->assertFalse(PostTestArchiveSchema::ready(), 'Satu kolom saja belum cukup');

            // migrate dijalankan: proses yang sama langsung melihat skema baru (tidak ada status basi).
            $this->migrasi()->up();
            $this->assertTrue(PostTestArchiveSchema::ready());
        } finally {
            $this->pulihkanSkema();
        }
    }

    public function test_kode_baru_sebelum_migrate_tetap_berjalan(): void
    {
        // SOP cPanel memasang KODE dulu, menguji manual, baru menjalankan migrate. Selama jendela itu pemutar, halaman kelas, dan
        // halaman admin tidak boleh 500 karena kolom arsip belum ada: perilaku persis seperti sebelum L-10.
        [$course, $test, $uk] = $this->bankArsip([4]);
        $this->makeTest($course, 'pre_test', 2);
        $murid = $this->makeUser('student');
        $this->enroll($murid, $course);
        $admin = $this->makeUser('admin');
        $pemilik = $course->instructor;

        try {
            $this->migrasi()->down();
            PostTestArchiveSchema::forget();
            $this->assertNotContains('archived_at', $this->namaKolom(), 'Prasyarat: kolom arsip belum ada');

            // Relasi: tanpa filter arsip (sama seperti sebelum L-10).
            $this->assertSame(4, $test->fresh()->questions()->count());
            $this->assertSame(4, $test->fresh()->allQuestions()->count());
            $this->assertFalse($test->fresh()->hasOnlyArchivedQuestions());
            $this->assertSame(3, $test->fresh()->questionsPerAttempt(), 'Pool 4: ceil(4 x 0,7) = 3');

            // Pemutar: mulai, jawab, kirim, ulasan.
            $pemutar = Livewire::actingAs($murid)->test(PostTestPlayer::class, ['postTest' => $test->fresh()])->call('startAttempt');
            $this->assertCount(3, $pemutar->get('questions'));
            foreach (collect($pemutar->get('questions')) as $q) {
                $pemutar->call('selectOption', $q->id, $this->correctOptionId($q));
            }
            $pemutar->call('submitPostTest')->assertSet('submitted', true)->assertSet('passed', true)->assertSee('Review Jawaban');

            // Halaman kelas (sidebar memuat Pre-Test dan Post-Test): tidak galat.
            $lesson = \App\Models\Lesson::factory()->create([
                'module_id' => \App\Models\CourseModule::where('course_id', $course->id)->value('id'),
                'type' => 'text', 'slug' => 'materi-satu', 'content' => 'Isi', 'order' => 1,
            ]);
            Livewire::actingAs($pemilik)->test(\App\Livewire\Classroom\Show::class, ['course' => $course, 'lesson' => $lesson->slug])
                ->assertOk()->assertSee('3 soal • Min:')->assertSee('2 soal • 1x percobaan');

            // Kurikulum: lencana menghitung semua soal (aturan lama) dan hapus modul yang dipakai soal tetap ditolak.
            Livewire::actingAs($admin)->test(CourseCurriculum::class, ['course' => $course])
                ->assertOk()
                ->assertSee('Dipakai 4 soal Post-Test')
                ->call('deleteModule', $uk[0]->id)
                ->assertDispatched('toast', fn (string $event, array $params) => $params['type'] === 'error'
                    && str_contains($params['message'], 'Pindahkan atau hapus soalnya')
                    && !str_contains($params['message'], 'arsipkan'));   // tombol Arsipkan belum ada: pesan tidak menyarankannya (UI-9)
            $this->assertNotNull(\App\Models\CourseModule::find($uk[0]->id));
            $this->assertStringNotContainsString('arsipkan', CourseCurriculum::moduleBlockedMessage('UK 1', 4), 'Teks yang sama dipakai tombol di sisi klien');

            // Post-Test yang belum punya soal sama sekali: percobaan tetap bisa dimulai (hasOnlyArchivedQuestions tidak boleh menyentuh
            // kolom arsip yang belum ada; hubungan pendek pada Post-Test berisi soal tidak menguji ini).
            $kosong = $this->makeTest($this->makeCourse(), 'post_test', 0);
            $this->enroll($murid, $kosong->course);
            $this->assertFalse($kosong->fresh()->hasOnlyArchivedQuestions());
            Livewire::actingAs($murid)->test(PostTestPlayer::class, ['postTest' => $kosong->fresh()])->call('startAttempt');
            $this->assertSame(1, \App\Models\PostTestAttempt::where('post_test_id', $kosong->id)->count(), 'Percobaan tercipta tanpa galat kolom');

            // Halaman admin: daftar soal tampil, tombol arsip dan filter disembunyikan.
            Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course])
                ->assertOk()
                ->assertSee('4 soal aktif')
                ->assertDontSee('Arsipkan')
                ->assertDontSeeHtml('data-filter-arsip')
                ->assertSeeHtml('wire:model="selectedQuestionIds"');
        } finally {
            $this->pulihkanSkema();
        }
    }

    public function test_aksi_arsip_sebelum_migrate_ditolak_dengan_pesan_jelas_dan_tanpa_efek(): void
    {
        [$course, $test] = $this->bankArsip([3]);
        $admin = $this->makeUser('admin');
        $soal = $test->allQuestions()->first();

        try {
            $this->migrasi()->down();
            PostTestArchiveSchema::forget();

            $c = Livewire::actingAs($admin)->test(PostTestManager::class, ['course' => $course])
                ->call('archiveQuestion', $soal->id)
                ->assertDispatched('toast', fn (string $event, array $params) => $params['type'] === 'error' && str_contains($params['message'], 'migrasi database belum dijalankan'));

            $c->set('selectedQuestionIds', [$soal->id])->call('archiveSelected')
                ->assertDispatched('toast', fn (string $event, array $params) => str_contains($params['message'], 'migrasi database belum dijalankan'));
            $c->call('restoreQuestion', $soal->id);
            $c->call('setStatusFilter', 'arsip')->assertSet('statusFilter', 'aktif');
            $c->set('statusFilter', 'arsip')->assertSet('statusFilter', 'aktif');

            $this->assertSame(3, $test->fresh()->allQuestions()->count(), 'Tidak ada soal yang berubah atau terhapus');
            $this->assertNotContains('archived_at', $this->namaKolom());
        } finally {
            $this->pulihkanSkema();
        }
    }
}
