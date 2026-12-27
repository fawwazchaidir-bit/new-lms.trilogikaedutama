<?php

namespace Tests\Feature\Mobile;

use App\Livewire\Admin\LessonSubmissionManager;
use App\Livewire\Admin\ManualEnrollment;
use App\Livewire\Admin\PostTestManager;
use App\Livewire\Admin\PreTestManager;
use App\Livewire\Admin\SubmissionManager;
use App\Livewire\Admin\TransactionManager;
use App\Livewire\Admin\UserManager;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonTaskSubmission;
use App\Models\Submission;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16d (bagian B): kartu pengganti tabel di HP TIDAK menambah kueri. Kartu adalah baris tabel yang sama (satu loop, satu DOM; kelas `max-lg:`
 * saja), jadi komponen Livewire tidak berubah: jumlah kueri satu render penuh (mount + render, termasuk kueri kewenangan) tidak boleh
 * melebihi angka DASAR yang diukur pada 498df0c (sebelum perubahan) dengan data yang sama persis, dan tidak boleh bergantung pada jumlah baris
 * (tidak ada N+1 baru). Dua kali ukur: 2 baris dan 9 baris (semua komponen berpaginasi >= 10).
 *
 * Angka DASAR di bawah ini DIUKUR pada pohon 498df0c (komit sebelum L-16d) dengan tes yang sama persis (salinan tes ini dijalankan di arsip
 * git 498df0c); hasil pada pohon L-16d identik, karena tidak ada PHP produksi, kueri, atau Gate yang berubah.
 */
class KartuAdminKueriTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    /**
     * Jumlah kueri satu render penuh (mount + render) pada 498df0c, diukur dengan tes ini pada pohon itu: [dengan 2 baris, dengan 9 baris].
     * Selisih 2 -> 9 pada Tugas Harian (+7 = satu kueri per baris) dan Post-Test (+1) SUDAH ada pada 498df0c (N+1 lama, diukur apa adanya,
     * tidak diperbaiki di PR ini karena PHP produksi tidak disentuh); yang dijaga adalah bahwa perubahan ini tidak menambahnya.
     */
    private const DASAR = [
        'transaksi' => [11, 11],
        'pengguna' => [3, 3],
        'pendaftaran' => [5, 5],
        'tugas-harian' => [10, 17],
        'tugas-akhir' => [6, 6],
        'post-test' => [10, 11],
        'pre-test' => [3, 3],
    ];

    private User $admin;

    private User $pemilik;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = $this->makeUser('admin');
        $this->pemilik = $this->makeUser('instructor');
    }

    /**
     * Jumlah kueri selama $beban (satu render komponen). $beban dijalankan sekali dulu untuk memanaskan cache izin dan skema
     * (kueri sekali-per-proses bukan milik halaman), baru diukur.
     */
    private function hitung(callable $beban): int
    {
        $beban();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $beban();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }

    /** Tambahkan $n baris data untuk halaman itu; mengembalikan fungsi yang me-render komponennya. */
    private function siapkan(string $halaman, int $n): callable
    {
        $kursus = $this->makeCourse($this->pemilik, ['title' => 'Kursus Kueri '.$halaman.$n]);

        return match ($halaman) {
            'transaksi' => function () use ($kursus, $n) {
                for ($i = 0; $i < $n; $i++) {
                    $pembeli = User::factory()->create(['name' => "Pembeli Kueri $i", 'email' => "pembeli.kueri$i.$n@example.test"]);
                    Transaction::create([
                        'user_id' => $pembeli->id, 'course_id' => $kursus->id, 'code' => "TRX-KUERI-$n-$i", 'original_amount' => 100000,
                        'amount' => 100000, 'discount_amount' => 0, 'status' => $i % 2 ? 'paid' : 'pending',
                    ]);
                }

                return fn () => Livewire::actingAs($this->admin)->test(TransactionManager::class)->assertOk();
            },
            'pengguna' => function () use ($n) {
                for ($i = 0; $i < $n; $i++) {
                    User::factory()->create(['name' => "Akun Kueri $i", 'email' => "akun.kueri$i.$n@example.test"])->assignRole('student');
                }

                return fn () => Livewire::actingAs($this->admin)->test(UserManager::class)->assertOk();
            },
            'pendaftaran' => function () use ($kursus, $n) {
                for ($i = 0; $i < $n; $i++) {
                    $s = User::factory()->create(['name' => "Siswa Kueri $i", 'email' => "siswa.kueri$i.$n@example.test"]);
                    $this->enroll($s, $kursus);
                }

                return fn () => Livewire::actingAs($this->admin)->test(ManualEnrollment::class)->assertOk();
            },
            'tugas-harian' => function () use ($kursus, $n) {
                $modul = CourseModule::factory()->create(['course_id' => $kursus->id]);
                for ($i = 0; $i < $n; $i++) {
                    $pelajaran = Lesson::factory()->create(['module_id' => $modul->id, 'type' => 'task', 'title' => "Tugas Kueri $i", 'content' => 'lesson_tasks/s.pdf', 'order' => $i + 1]);
                    $s = User::factory()->create(['name' => "Pengirim Kueri $i", 'email' => "pengirim.kueri$i.$n@example.test"]);
                    LessonTaskSubmission::create([
                        'user_id' => $s->id, 'lesson_id' => $pelajaran->id, 'file_path' => "lesson_task_submissions/k$i.pdf", 'file_name' => "k$i.pdf",
                        'file_type' => 'application/pdf', 'file_size' => 100, 'status' => 'pending',
                    ]);
                }

                return fn () => Livewire::actingAs($this->pemilik)->test(LessonSubmissionManager::class, ['course' => $kursus])->assertOk();
            },
            'tugas-akhir' => function () use ($kursus, $n) {
                for ($i = 0; $i < $n; $i++) {
                    $s = User::factory()->create(['name' => "Penyerah Kueri $i", 'email' => "penyerah.kueri$i.$n@example.test"]);
                    Submission::create([
                        'user_id' => $s->id, 'course_id' => $kursus->id, 'file_path' => "submissions/k$i.pdf", 'file_name' => "k$i.pdf",
                        'file_type' => 'application/pdf', 'file_size' => 100, 'status' => 'pending',
                    ]);
                }

                return fn () => Livewire::actingAs($this->pemilik)->test(SubmissionManager::class, ['course' => $kursus])->assertOk();
            },
            'post-test' => function () use ($kursus, $n) {
                $this->makeTest($kursus, 'post_test', $n);

                return fn () => Livewire::actingAs($this->pemilik)->test(PostTestManager::class, ['course' => $kursus])->assertOk();
            },
            'pre-test' => function () use ($kursus, $n) {
                $this->makeTest($kursus, 'pre_test', $n);

                return fn () => Livewire::actingAs($this->pemilik)->test(PreTestManager::class, ['course' => $kursus])->assertOk();
            },
        };
    }

    /** @return array<string, array{0: string}> */
    public static function halaman(): array
    {
        return array_combine(array_keys(self::DASAR), array_map(fn ($k) => [$k], array_keys(self::DASAR)));
    }

    #[DataProvider('halaman')]
    public function test_jumlah_kueri_tidak_melebihi_angka_dasar_dan_tidak_bergantung_pada_jumlah_baris(string $halaman): void
    {
        $sedikit = $this->hitung($this->siapkan($halaman, 2)()); // siapkan() membuat data lalu mengembalikan beban render
        $banyak = $this->hitung($this->siapkan($halaman, 9)());

        [$dasarSedikit, $dasarBanyak] = self::DASAR[$halaman];
        $this->assertLessThanOrEqual($dasarSedikit, $sedikit, "$halaman: kueri bertambah dibanding 498df0c (2 baris)");
        $this->assertLessThanOrEqual($dasarBanyak, $banyak, "$halaman: kueri bertambah dibanding 498df0c (9 baris): N+1 baru?");
        // Pertumbuhan menurut jumlah baris tidak boleh lebih besar daripada yang sudah ada sebelum perubahan.
        $this->assertLessThanOrEqual($dasarBanyak - $dasarSedikit, $banyak - $sedikit, "$halaman: kueri tumbuh menurut jumlah baris lebih cepat daripada dasar");
    }
}
