<?php

namespace Tests\Feature\Kelas;

use App\Livewire\Classroom\PostTestPlayer;
use App\Livewire\Classroom\PreTestPlayer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Kelas\Concerns\MembangunKelasHp;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16a: penjaga untuk tiga mutan yang lolos dari tes struktur dan hanya terbunuh harness Chromium pada audit mutasi (M26, M31, M35).
 *
 *  - M26: panggilan gulirKeAktif() dihapus dari bukaMateri(). Tes sebelumnya hanya mencari teks "gulirKeAktif()", yang juga cocok dengan
 *    DEFINISInya, jadi panel terbuka tanpa menggulir ke pelajaran aktif tidak terdeteksi.
 *  - M31: tombol Submit Pre/Post-Test diberi `disabled` bila ada soal kosong. Instruksi 3.5: konfirmasi menyebut jumlah soal kosong dan
 *    peserta tetap boleh menekan Kirim (server yang menolak dan pesannya tampil); tombol mati membuat peserta tidak tahu sebabnya.
 *  - M35: public/build basi (CSS hasil build lama). Hosting cPanel tidak punya Node, jadi yang dipakai produksi adalah public/build yang
 *    di-commit; satu-satunya penjaga sebelumnya hanya job CI build-check yang cuma memperingatkan.
 */
class PenyintasMutasiKelasHpTest extends TestCase
{
    use BuildsLmsFixtures;
    use MembangunKelasHp;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-03-02 09:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---------------------------------------------------------------- M26

    public function test_buka_materi_memanggil_gulir_ke_aktif_sesudah_next_tick_bukan_hanya_mendefinisikannya(): void
    {
        $k = $this->kursusKelasHp(['teks']);
        $html = $this->halamanKelas($k['siswa'], $k['course'], 'materi-teks')->getContent();

        // Tubuh bukaMateri(): membuka panel LALU menggulir daftar ke pelajaran aktif setelah DOM diperbarui.
        $this->assertMatchesRegularExpression(
            '/bukaMateri\(\)\s*\{\s*if \(!this\.isMobile\) return;\s*this\.sidebarOpen = true;\s*this\.\$nextTick\(\(\) => this\.gulirKeAktif\(\)\);\s*\}/s',
            $html,
            'bukaMateri() harus memanggil this.gulirKeAktif() lewat $nextTick; tanpa itu pelajaran aktif tidak terlihat saat panel dibuka.'
        );
        // Definisi tetap satu dan dipanggil tepat satu kali (selain definisi).
        $this->assertSame(1, substr_count($html, 'this.gulirKeAktif()'));
        $this->assertSame(1, substr_count($html, 'gulirKeAktif() {'));
    }

    // ---------------------------------------------------------------- M31

    /** @return array<string, array{0: string, 1: int}> */
    public static function tesDanJawaban(): array
    {
        return [
            'Pre-Test tanpa jawaban' => ['pre', 0],
            'Pre-Test sebagian' => ['pre', 1],
            'Post-Test tanpa jawaban' => ['post', 0],
            'Post-Test sebagian' => ['post', 1],
        ];
    }

    #[DataProvider('tesDanJawaban')]
    public function test_tombol_kirim_tidak_pernah_dimatikan_walau_ada_soal_kosong(string $jenis, int $terjawab): void
    {
        $course = $this->makeCourse();
        $atribut = $jenis === 'post' ? ['allow_retry' => false] : [];
        $tes = $this->makeTest($course, $jenis === 'pre' ? 'pre_test' : 'post_test', 3, $atribut);
        $peserta = $this->makeUser('student');
        $this->enroll($peserta, $course);

        $pemain = $jenis === 'pre'
            ? Livewire::actingAs($peserta)->test(PreTestPlayer::class, ['preTest' => $tes->fresh()])
            : Livewire::actingAs($peserta)->test(PostTestPlayer::class, ['postTest' => $tes->fresh()]);
        $pemain->call('startAttempt');
        foreach (collect($pemain->get('questions'))->values()->take($terjawab) as $soal) {
            $pemain->call('selectOption', $soal->id, $this->correctOptionId($soal));
        }

        $metode = $jenis === 'pre' ? 'submitPreTest' : 'submitPostTest';
        $this->assertSame(1, preg_match('/<button\b[^>]*wire:click="'.$metode.'"[^>]*>/s', $pemain->html(), $m), 'Tombol kirim harus ada tepat satu.');
        // Instruksi L-16a 3.5: konfirmasi menyebut jumlah soal kosong, TETAPI pengiriman tetap diizinkan (server yang menolak/menilai).
        $this->assertDoesNotMatchRegularExpression('/(^|[\s:])disabled\b/', $m[0], 'Tombol kirim tidak boleh disabled walau ada soal kosong.');
        $this->assertStringNotContainsString('wire:loading.attr', $m[0]);
    }

    // ---------------------------------------------------------------- M35

    /**
     * Kelas statis pada view kelas harus ada di CSS terkompilasi yang DI-COMMIT (hosting cPanel tanpa Node). Pola yang sama dengan
     * FmsViewAssetsTest, dipersempit ke utilitas bervarian responsif (yang ditambahkan L-16a).
     */
    public function test_kelas_tailwind_pada_view_kelas_ada_di_css_terkompilasi_yang_di_commit(): void
    {
        $views = [
            'resources/views/layouts/classroom.blade.php',
            'resources/views/livewire/classroom/show.blade.php',
            'resources/views/livewire/classroom/pre-test-player.blade.php',
            'resources/views/livewire/classroom/post-test-player.blade.php',
            'resources/views/livewire/classroom/quiz-player.blade.php',
        ];
        // Hanya utilitas BERVARIAN responsif (lg:, max-lg:, max-sm:, min-[400px]:, ...): itulah yang ditambahkan L-16a dan yang membuat HP
        // berbeda dari desktop. Kelas lama tanpa gaya di build (custom-scrollbar, confetti, dark:bg-gray-850, ...) sengaja di luar cakupan.
        $varian = '/^(max-)?(sm|md|lg|xl):|^min-\\[\\d+px\\]:/';

        $manifest = json_decode((string) file_get_contents(base_path('public/build/manifest.json')), true);
        $berkasCss = base_path('public/build/'.$manifest['resources/css/app.css']['file']);
        $this->assertFileExists($berkasCss, 'manifest.json menunjuk berkas CSS yang tidak ada.');
        $css = (string) file_get_contents($berkasCss);

        $hilang = [];
        foreach ($views as $view) {
            // (?<![:\w@-]) supaya :class="..." dan x-bind:class tidak ikut (isinya ekspresi Alpine, bukan daftar kelas).
            preg_match_all('/(?<![:\w@-])class="([^"]*)"/', (string) file_get_contents(base_path($view)), $atribut);
            foreach ($atribut[1] as $nilai) {
                foreach (preg_split('/\s+/', trim($nilai)) ?: [] as $token) {
                    if ($token === '' || preg_match($varian, $token) !== 1
                        || preg_match('/^[a-z0-9:\/\[\]\.%_-]+$/i', $token) !== 1 || preg_match('/[a-z]/i', $token) !== 1) {
                        continue;
                    }
                    if (! str_contains($css, '.'.preg_replace('/([^a-zA-Z0-9_-])/', '\\\\$1', $token))) {
                        $hilang[$view][$token] = true;
                    }
                }
            }
        }

        $this->assertSame([], array_map('array_keys', $hilang), 'Kelas yang tidak ada di public/build (jalankan npm run build dan commit public/build).');
    }
}
