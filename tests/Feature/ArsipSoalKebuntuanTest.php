<?php

namespace Tests\Feature;

use App\Livewire\Admin\PostTestManager;
use App\Models\PostTestQuestion;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Feature\Concerns\BuildsArsipSoalFixtures;
use Tests\TestCase;

/**
 * L-10 (temuan B-1): Arsipkan dan Pulihkan massal berjalan dalam satu transaksi (UPDATE banyak baris soal) yang bisa berpapasan dengan
 * peserta yang sedang memulai percobaan (snapshot soal mengunci baris soal yang sama). Basis data membatalkan salah satunya dengan
 * kebuntuan (deadlock, SQLSTATE 40001/1213); transaksi dibatalkan utuh, jadi mengulangnya aman. Aksi admin harus diulang otomatis
 * (DB::transaction dengan percobaan ulang), bukan menjadi galat 500.
 *
 * Mengapa kelas ini tidak berjalan di dalam transaksi pembungkus RefreshDatabase: Laravel sengaja TIDAK mengulang transaksi
 * bertingkat yang kena kebuntuan (hanya transaksi paling luar yang bisa diulang), sehingga percobaan ulang baru teramati pada
 * tingkat transaksi 0. Tes melepas transaksi pembungkus (rollBack tanpa data apa pun di dalamnya) lalu MEMBERSIHKAN sendiri semua
 * data yang tercommit di tearDown: tabel yang kosong pada awal tes dikosongkan lagi (tabel berisi bawaan migrasi, mis.
 * notification_settings, tidak disentuh). Kebuntuan disimulasikan dengan melempar QueryException ber-SQLSTATE 40001 dari pendengar
 * kueri tepat setelah UPDATE soal dijalankan, sama seperti yang dilihat aplikasi saat basis data memilihnya sebagai korban.
 */
class ArsipSoalKebuntuanTest extends TestCase
{
    use BuildsArsipSoalFixtures;
    use RefreshDatabase;

    /** @var list<string> tabel yang SUDAH berisi saat tes mulai (bawaan migrasi): tidak boleh dikosongkan di tearDown */
    private array $tabelBerisiAwal = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpArsip();

        $this->tabelBerisiAwal = collect(Schema::getTables())->pluck('name')
            ->filter(fn ($tabel) => DB::table($tabel)->exists())->values()->all();

        // Lepas transaksi pembungkus RefreshDatabase (belum ada data di dalamnya): tes berjalan pada tingkat transaksi 0.
        DB::rollBack();
        $this->assertSame(0, DB::transactionLevel(), 'Prasyarat: tingkat transaksi 0');
    }

    protected function tearDown(): void
    {
        // Data tes tercommit (tidak ada transaksi pembungkus): kembalikan semua tabel ke keadaan awal.
        Schema::disableForeignKeyConstraints();
        foreach (Schema::getTables() as $tabel) {
            if (!in_array($tabel['name'], $this->tabelBerisiAwal, true)) {
                DB::table($tabel['name'])->delete();
            }
        }
        Schema::enableForeignKeyConstraints();

        $this->tearDownArsip();

        parent::tearDown();
    }

    /** Lempar kebuntuan sebanyak $kali pada UPDATE berikutnya ke post_test_questions; kembalikan penghitung kejadian. */
    private function sisipkanKebuntuan(int $kali): \stdClass
    {
        $catat = (object) ['sisa' => $kali, 'terjadi' => 0];

        DB::listen(function (QueryExecuted $q) use ($catat) {
            if ($catat->sisa > 0 && str_starts_with(strtolower($q->sql), 'update `post_test_questions`')) {
                $catat->sisa--;
                $catat->terjadi++;

                throw new QueryException(
                    $q->connectionName, $q->sql, $q->bindings,
                    new \Exception('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction')
                );
            }
        });

        return $catat;
    }

    private function manager($pengguna, $course)
    {
        return Livewire::actingAs($pengguna)->test(PostTestManager::class, ['course' => $course]);
    }

    public function test_arsipkan_diulang_otomatis_saat_kena_kebuntuan(): void
    {
        [$course, $test] = $this->bankArsip([4]);
        $admin = $this->makeUser('admin');
        $ids = $test->allQuestions()->pluck('id')->all();
        $c = $this->manager($admin, $course);

        $kebuntuan = $this->sisipkanKebuntuan(2);   // dua percobaan pertama dibatalkan, yang ketiga berhasil
        $c->set('selectedQuestionIds', $ids)->call('archiveSelected');

        $this->assertSame(2, $kebuntuan->terjadi, 'Prasyarat: kebuntuan benar-benar terjadi dua kali');
        $this->assertSame(4, $test->allQuestions()->whereNotNull('archived_at')->count(), 'Arsip tetap berhasil sesudah diulang');
        $c->assertDispatched('toast', fn (string $e, array $p) => $p['type'] === 'success' && str_contains($p['message'], '4 soal diarsipkan'));
    }

    public function test_pulihkan_diulang_otomatis_saat_kena_kebuntuan(): void
    {
        [$course, $test] = $this->bankArsip([4]);
        $admin = $this->makeUser('admin');
        $this->arsipkanLangsung($test->allQuestions()->pluck('id'));
        $c = $this->manager($admin, $course)->call('setStatusFilter', 'arsip');

        $kebuntuan = $this->sisipkanKebuntuan(2);
        $c->set('selectedQuestionIds', $test->allQuestions()->pluck('id')->all())->call('restoreSelected');

        $this->assertSame(2, $kebuntuan->terjadi);
        $this->assertSame(0, $test->allQuestions()->whereNotNull('archived_at')->count(), 'Pulihkan tetap berhasil sesudah diulang');
        $this->assertSame(4, $test->questions()->count());
        $this->assertSame(4, $test->allQuestions()->pluck('order')->unique()->count(), 'Setengah jalan yang dibatalkan tidak meninggalkan nomor urut ganda');
    }

    public function test_kebuntuan_terus_menerus_dilempar_setelah_tiga_percobaan_dan_tidak_ada_soal_setengah_diarsipkan(): void
    {
        [$course, $test] = $this->bankArsip([4]);
        $admin = $this->makeUser('admin');
        $c = $this->manager($admin, $course);

        $kebuntuan = $this->sisipkanKebuntuan(99);
        try {
            $c->set('selectedQuestionIds', $test->allQuestions()->pluck('id')->all())->call('archiveSelected');
            $this->fail('Galat kebuntuan harus dilempar setelah percobaan habis.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Deadlock found', $e->getMessage());
        }

        $this->assertSame(3, $kebuntuan->terjadi, 'Tepat tiga percobaan, tidak tak terbatas');
        $this->assertSame(0, $test->allQuestions()->whereNotNull('archived_at')->count(), 'Transaksi dibatalkan utuh: tidak ada soal yang terarsip separuh');
        $this->assertSame(4, PostTestQuestion::where('post_test_id', $test->id)->count());
    }
}
