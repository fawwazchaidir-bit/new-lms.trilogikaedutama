<?php

namespace Tests\Feature\Kelas;

use App\Livewire\Classroom\PostTestPlayer;
use App\Livewire\Classroom\PreTestPlayer;
use App\Models\Course;
use App\Models\PostTest;
use App\Models\PostTestAnswer;
use App\Models\PostTestAttempt;
use App\Models\User;
use DOMElement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Kelas\Concerns\MembangunKelasHp;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16a (3.5): Pre-Test dan Post-Test nyaman di HP.
 *
 * Tes ini mengunci STRUKTUR yang membuat tes bisa dikerjakan satu tangan di layar 360x640: bulatan pilihan tidak gepeng, daftar pilihan tidak
 * menjorok, pilihan >= 48 px dan 16 px, status terpilih seketika (state Alpine konstan di akar), bar waktu satu baris yang memuat sisa waktu
 * dan jumlah terjawab, bar kirim menempel di dasar, konfirmasi kirim menyebut jumlah soal kosong, dan gulir ke soal 1 hanya setelah "Mulai".
 * Ukuran dalam piksel diukur harness Chromium (docs/paket-e/harness-l16a/e2e.cjs, suite `tes`); di sini yang dikunci adalah kelas dan atribut
 * yang menghasilkannya, ditambah PERILAKU server yang TIDAK boleh berubah (penilaian, simpan otomatis, penolakan kirim dengan soal kosong).
 *
 * Waktu dibekukan dengan Carbon::setTestNow dan dikembalikan di tearDown; tidak ada HTTP keluar.
 */
class TesHpStrukturTest extends TestCase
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

    // ---------------------------------------------------------------- pembantu

    /** @return array<string, array{0: string}> */
    public static function jenisTes(): array
    {
        return ['Pre-Test' => ['pre'], 'Post-Test' => ['post']];
    }

    /**
     * Kursus dengan satu tes dan peserta terdaftar.
     *
     * @return array{0: Course, 1: PostTest, 2: User}
     */
    private function tesDenganPeserta(string $jenis, array $atribut = [], int $soal = 3): array
    {
        $course = $this->makeCourse();
        // Post-Test yang boleh diulang pada kursus tanpa modul memakai undian otomatis ~70% bank (PostTest::effectiveBankCount), jadi 3 soal menjadi 2.
        // allow_retry=false memastikan peserta menerima ke-3 soal (tes struktur butuh jumlah yang pasti); undian tidak relevan di sini.
        $atribut = array_merge($jenis === 'post' ? ['allow_retry' => false] : [], $atribut);
        $tes = $this->makeTest($course, $jenis === 'pre' ? 'pre_test' : 'post_test', $soal, $atribut);
        $peserta = $this->makeUser('student');
        $this->enroll($peserta, $course);

        return [$course, $tes, $peserta];
    }

    private function pemain(string $jenis, User $peserta, PostTest $tes): Testable
    {
        return $jenis === 'pre'
            ? Livewire::actingAs($peserta)->test(PreTestPlayer::class, ['preTest' => $tes->fresh()])
            : Livewire::actingAs($peserta)->test(PostTestPlayer::class, ['postTest' => $tes->fresh()]);
    }

    /** Pemain dengan percobaan yang sudah dimulai (soal terkunci, tampilan "sedang mengerjakan"). */
    private function pemainAktif(string $jenis, User $peserta, PostTest $tes): Testable
    {
        return $this->pemain($jenis, $peserta, $tes)->call('startAttempt');
    }

    private function jawabSebagian(Testable $pemain, int $jumlah): Testable
    {
        foreach (collect($pemain->get('questions'))->values()->take($jumlah) as $soal) {
            $pemain->call('selectOption', $soal->id, $this->correctOptionId($soal));
        }

        return $pemain;
    }

    private function kirimMetode(string $jenis): string
    {
        return $jenis === 'pre' ? 'submitPreTest' : 'submitPostTest';
    }

    private function berkasPemain(string $jenis): string
    {
        return $jenis === 'pre' ? 'pre-test-player' : 'post-test-player';
    }

    private function sumberPemain(string $jenis): string
    {
        return (string) file_get_contents(resource_path('views/livewire/classroom/'.$this->berkasPemain($jenis).'.blade.php'));
    }

    /** Elemen akar komponen (anak langsung <body> hasil render Livewire::test()->html(), satu-satunya yang membawa wire:id). */
    private function akar(string $html): DOMElement
    {
        $xp = $this->domKelas($html);

        return $this->satu($xp, "//*[@*[name()='wire:id']]");
    }

    private function atribut(DOMElement $e, string $nama): string
    {
        return $e->hasAttribute($nama) ? $e->getAttribute($nama) : '';
    }

    // ---------------------------------------------------------------- T2: bulatan tidak gepeng

    #[DataProvider('jenisTes')]
    public function test_nomor_soal_dan_bulatan_pilihan_flex_shrink_0_di_pre_dan_post_test(string $jenis): void
    {
        [, $tes, $peserta] = $this->tesDenganPeserta($jenis);
        $html = $this->pemainAktif($jenis, $peserta, $tes)->html();
        $xp = $this->domKelas($html);

        $nomor = $xp->query($this->berkelas('bg-indigo-500', 'span'));
        $this->assertSame(3, $nomor->length, 'satu nomor soal per soal');
        foreach ($nomor as $e) {
            $token = $this->tokenKelas($e);
            foreach (['w-6', 'h-6', 'rounded-full', 'flex-shrink-0'] as $t) {
                $this->assertContains($t, $token, "Nomor soal kehilangan `{$t}` (gepeng saat teks pilihan panjang).");
            }
        }

        $bulat = $xp->query($this->berkelas('opsi-bulat', 'span'));
        $this->assertSame(9, $bulat->length, 'satu bulatan per pilihan (3 soal x 3 pilihan)');
        foreach ($bulat as $e) {
            $token = $this->tokenKelas($e);
            foreach (['w-5', 'h-5', 'rounded-full', 'flex-shrink-0'] as $t) {
                $this->assertContains($t, $token, "Bulatan pilihan kehilangan `{$t}`.");
            }
        }
    }

    public function test_tinjauan_jawaban_post_test_nomor_dan_bulatan_flex_shrink_0_dan_daftar_tidak_menjorok_di_hp(): void
    {
        [$course, $tes, $peserta] = $this->tesDenganPeserta('post');
        // Skor Pre-Test selesai: layar hasil memuat juga bagian Perbandingan Hasil (diuji terpisah).
        $pre = $this->makeTest($course, 'pre_test', 1);
        PostTestAttempt::create(['user_id' => $peserta->id, 'post_test_id' => $pre->id, 'score' => 40, 'passed' => false, 'started_at' => now(), 'completed_at' => now()]);

        $pemain = $this->pemainAktif('post', $peserta, $tes);
        $this->jawabSebagian($pemain, 3)->call('submitPostTest')->assertSet('passed', true)->assertSet('submitted', true);
        $xp = $this->domKelas($pemain->html());

        $this->assertStringContainsString('Review Jawaban', $pemain->html());
        // Tinjauan: tiap soal punya nomor (w-6) dan tiap pilihan bulatan (w-5), semuanya tidak boleh mengecil.
        $bulatan = $xp->query($this->berkelas('rounded-full', 'span'));
        $periksa = 0;
        foreach ($bulatan as $e) {
            $token = $this->tokenKelas($e);
            if (! in_array('w-6', $token, true) && ! in_array('w-5', $token, true)) {
                continue;
            }
            $periksa++;
            $this->assertContains('flex-shrink-0', $token, 'Nomor/bulatan di tinjauan jawaban kehilangan flex-shrink-0.');
        }
        $this->assertSame(3 + 9, $periksa, '3 nomor soal + 9 bulatan pilihan di tinjauan');

        // Daftar pilihan tinjauan: tanpa ml-8 polos (menjorok 32 px di HP), baru dari lg.
        $daftar = $xp->query($this->berkelas('md:grid-cols-2', 'div'));
        $this->assertSame(3, $daftar->length);
        foreach ($daftar as $e) {
            $token = $this->tokenKelas($e);
            $this->assertContains('ml-0', $token);
            $this->assertContains('lg:ml-8', $token);
            $this->assertNotContains('ml-8', $token, 'Daftar pilihan tinjauan menjorok 32 px di HP.');
        }
    }

    // ---------------------------------------------------------------- T3: pilihan tidak menjorok, 48 px, 16 px

    #[DataProvider('jenisTes')]
    public function test_daftar_pilihan_ml_0_lg_ml_8_dan_pilihan_48px_16px_di_hp(string $jenis): void
    {
        [, $tes, $peserta] = $this->tesDenganPeserta($jenis);
        $xp = $this->domKelas($this->pemainAktif($jenis, $peserta, $tes)->html());

        $daftar = $xp->query($this->berkelas('md:grid-cols-2', 'div'));
        $this->assertSame(3, $daftar->length, 'satu daftar pilihan per soal');
        foreach ($daftar as $e) {
            $token = $this->tokenKelas($e);
            $this->assertContains('ml-0', $token);
            $this->assertContains('lg:ml-8', $token);
            $this->assertNotContains('ml-8', $token, 'ml-8 polos membuat pilihan hanya selebar 228 px di 360 px.');
        }

        $opsi = $xp->query($this->denganAtribut('button', 'wire:click', 'selectOption'));
        $this->assertSame(9, $opsi->length);
        foreach ($opsi as $e) {
            $token = $this->tokenKelas($e);
            $this->assertContains('max-lg:min-h-[48px]', $token, 'Pilihan harus >= 48 px di HP.');
            // text-base di repo ini 18 px (tailwind.config menimpa skala font): 16 px ditulis eksplisit.
            $this->assertContains('max-lg:text-[16px]', $token, 'Teks pilihan harus 16 px di HP (di bawah itu iPhone memperbesar halaman).');
            $this->assertContains('text-sm', $token, 'Desktop tetap text-sm.');
            $this->assertSame('button', $this->atribut($e, 'type'), 'Pilihan adalah tombol sungguhan.');
        }

        // Kartu soal sedikit lebih rapat di HP supaya pilihan mencapai 302 px; desktop tetap p-4.
        $kartu = $xp->query($this->berkelas('rounded-lg', 'div'));
        $kartuSoal = [];
        foreach ($kartu as $e) {
            $token = $this->tokenKelas($e);
            if (in_array('p-4', $token, true) && in_array('border-gray-200', $token, true) && in_array('bg-white', $token, true) && in_array('max-lg:p-3', $token, true)) {
                $kartuSoal[] = $e;
            }
        }
        $this->assertCount(3, $kartuSoal);
    }

    #[DataProvider('jenisTes')]
    public function test_pilihan_tidak_berhenti_di_balik_header_bar_waktu_atau_bar_kirim_saat_difokus_papan_ketik(string $jenis): void
    {
        // Fokus (Tab, pembaca layar) menggulir elemen ke tepi layar; tanpa scroll-margin 8 dari 30 pilihan berhenti TEPAT di bawah bar kirim
        // (81 px) atau di bawah header + bar waktu (92 px). Jarak atas mengikuti kartu soal: 3,5 rem bila ada bar waktu, 1 rem bila tidak.
        foreach ([[30, '3.5rem'], [null, '1rem']] as [$menit, $jarakAtas]) {
            [, $tes, $peserta] = $this->tesDenganPeserta($jenis, $menit === null ? [] : ['duration_minutes' => $menit]);
            $xp = $this->domKelas($this->pemainAktif($jenis, $peserta, $tes)->html());

            $opsi = $xp->query($this->denganAtribut('button', 'wire:click', 'selectOption'));
            $this->assertSame(9, $opsi->length);
            foreach ($opsi as $e) {
                $token = $this->tokenKelas($e);
                $this->assertContains("max-lg:scroll-mt-[calc(var(--kelas-header)+{$jarakAtas})]", $token, 'Pilihan berhenti di balik header (dan bar waktu) yang menempel.');
                $this->assertContains('max-lg:scroll-mb-36', $token, 'Pilihan berhenti di balik bar kirim yang menempel di dasar (81 px; 109 px bila pesan galat penolakan tampil di bar).');
            }
        }
    }

    // ---------------------------------------------------------------- bar waktu

    #[DataProvider('jenisTes')]
    public function test_bar_waktu_memuat_sisa_waktu_dan_jumlah_terjawab_dan_tetap_membawa_wire_poll(string $jenis): void
    {
        [, $tes, $peserta] = $this->tesDenganPeserta($jenis, ['duration_minutes' => 30]);
        $pemain = $this->pemainAktif($jenis, $peserta, $tes);
        $html = $pemain->html();
        $xp = $this->domKelas($html);

        $bar = $this->satu($xp, "//*[@*[name()='wire:poll.30s' and .='refreshRemainingTime']]");
        $this->assertSame('saveAnswers', $this->atribut($bar, 'wire:poll.5s'), 'simpan otomatis 5 detik tetap di elemen yang sama');
        $token = $this->tokenKelas($bar);
        foreach (['sticky', 'top-0', 'z-10', 'max-lg:top-[var(--kelas-header)]', 'max-lg:z-20', 'max-lg:-mx-4', 'max-lg:h-10', 'max-lg:rounded-none', 'max-lg:px-4'] as $t) {
            $this->assertContains($t, $token, "Bar waktu kehilangan `{$t}`.");
        }

        $teks = preg_replace('/\s+/', ' ', trim($bar->textContent));
        $this->assertStringContainsString('Waktu Tersisa:', $teks);
        $this->assertMatchesRegularExpression('/0\/3 terjawab/', $teks, 'jumlah terjawab di bar waktu');

        // Sesudah dua jawaban, hitungan di bar mengikuti state server (bukan state klien kedua).
        $this->jawabSebagian($pemain, 2);
        $xp2 = $this->domKelas($pemain->html());
        $bar2 = $this->satu($xp2, "//*[@*[name()='wire:poll.30s']]");
        $this->assertMatchesRegularExpression('/2\/3 terjawab/', preg_replace('/\s+/', ' ', $bar2->textContent));
        // Teks lama di bar kirim dijaga tes lain (PreTestBankSoalTest) dan tetap ada.
        $this->assertStringContainsString('2/3 soal dijawab', $pemain->html());

        // Di desktop jumlah terjawab tidak muncul di bar waktu (tampilan lama): span-nya lg:hidden.
        $jumlah = $this->satu($xp2, '//*[@data-terjawab]');
        $this->assertContains('lg:hidden', $this->tokenKelas($jumlah));
    }

    #[DataProvider('jenisTes')]
    public function test_hitung_mundur_dan_sinkronisasi_server_tidak_berubah(string $jenis): void
    {
        [, $tes, $peserta] = $this->tesDenganPeserta($jenis, ['duration_minutes' => 30]);
        $html = $this->pemainAktif($jenis, $peserta, $tes)->html();
        $metode = $this->kirimMetode($jenis);

        // Nilai sisa waktu SELALU dari server: 30 menit penuh karena waktu dibekukan.
        $this->assertStringContainsString('seconds: 1800,', $html);
        $this->assertStringContainsString('deadline: Date.now() + 1800 * 1000,', $html);
        // Tenggat absolut + visibilitychange: HP yang terkunci tidak membuat timer melenceng.
        $this->assertStringContainsString('const tick = () => { seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000)); };', $html);
        $this->assertStringContainsString('setInterval(tick, 1000);', $html);
        $this->assertStringContainsString("document.addEventListener('visibilitychange', () => { if (!document.hidden) tick(); });", $html);
        // Waktu habis: kirim otomatis lewat metode server yang sama.
        $this->assertStringContainsString("\$wire.{$metode}();", $html);
        $this->assertStringContainsString("x-text=\"formatTime(seconds)\"", $html);

        // Penjaga sumber: elemen pewaktu tidak berubah jadi pemantau jam lain.
        $sumber = $this->sumberPemain($jenis);
        $this->assertSame(1, substr_count($sumber, 'wire:poll.30s="refreshRemainingTime"'));
        $this->assertSame(1, substr_count($sumber, 'wire:poll.5s="saveAnswers"'));
    }

    #[DataProvider('jenisTes')]
    public function test_tes_tanpa_batas_waktu_tidak_punya_bar_waktu_dan_poll(string $jenis): void
    {
        [, $tes, $peserta] = $this->tesDenganPeserta($jenis, ['duration_minutes' => null]);
        $html = $this->pemainAktif($jenis, $peserta, $tes)->html();

        $this->assertStringNotContainsString('Waktu Tersisa', $html);
        $this->assertStringNotContainsString('wire:poll.5s', $html);
        $this->assertStringNotContainsString('wire:poll.30s', $html);
        $this->assertStringNotContainsString('data-terjawab', $html);
        // Hitungan tetap di bar kirim.
        $this->assertStringContainsString('0/3 soal dijawab', $html);
        // Jarak gulir ke soal 1 tidak memperhitungkan bar waktu yang tidak ada.
        $this->assertStringContainsString('scroll-mt-[calc(var(--kelas-header)+1rem)]', $html);
        $this->assertStringNotContainsString('scroll-mt-[calc(var(--kelas-header)+3.5rem)]', $html);
    }

    #[DataProvider('jenisTes')]
    public function test_tes_berbatas_waktu_memberi_jarak_gulir_di_bawah_bar_waktu(string $jenis): void
    {
        [, $tes, $peserta] = $this->tesDenganPeserta($jenis, ['duration_minutes' => 30]);
        $html = $this->pemainAktif($jenis, $peserta, $tes)->html();

        $this->assertStringContainsString('scroll-mt-[calc(var(--kelas-header)+3.5rem)]', $html);
        $this->assertStringNotContainsString('scroll-mt-[calc(var(--kelas-header)+1rem)]', $html);
    }

    // ---------------------------------------------------------------- bar kirim

    #[DataProvider('jenisTes')]
    public function test_bar_kirim_menempel_di_dasar_tanpa_celah_dengan_area_aman(string $jenis): void
    {
        [, $tes, $peserta] = $this->tesDenganPeserta($jenis);
        $xp = $this->domKelas($this->pemainAktif($jenis, $peserta, $tes)->html());

        $tombol = $this->satu($xp, $this->denganAtribut('button', 'wire:click', $this->kirimMetode($jenis)));
        $bar = null;
        foreach ($this->leluhur($tombol) as $e) {
            if (in_array('kelas-bar-bawah', $this->tokenKelas($e), true)) {
                $bar = $e;
                break;
            }
        }
        $this->assertNotNull($bar, 'Tombol kirim harus berada di dalam .kelas-bar-bawah.');

        $token = $this->tokenKelas($bar);
        foreach (['sticky', 'bottom-0', 'z-20', 'bg-white', 'border-t', 'p-4', '-mx-4', '-mb-4', 'max-lg:pb-[max(1rem,env(safe-area-inset-bottom))]'] as $t) {
            $this->assertContains($t, $token, "Bar kirim kehilangan `{$t}` (celah di bawah bar atau tertutup area aman iPhone).");
        }
        // Tombol utama tidak boleh patah baris di 320 px.
        $this->assertContains('max-lg:whitespace-nowrap', $this->tokenKelas($tombol));
        $this->assertMatchesRegularExpression('/\d+\/3 soal dijawab/', $bar->textContent);
    }

    // ---------------------------------------------------------------- konfirmasi dan penolakan server

    public static function jumlahKosong(): array
    {
        return [
            'tiga kosong' => ['pre', 0],
            'satu kosong' => ['pre', 2],
            'semua terjawab' => ['pre', 3],
            'tiga kosong (post)' => ['post', 0],
            'satu kosong (post)' => ['post', 2],
            'semua terjawab (post)' => ['post', 3],
        ];
    }

    #[DataProvider('jumlahKosong')]
    public function test_konfirmasi_kirim_menyebut_jumlah_soal_kosong_dan_jujur_bahwa_server_menolak(string $jenis, int $terjawab): void
    {
        foreach ([null, 30] as $menit) {
            [, $tes, $peserta] = $this->tesDenganPeserta($jenis, $menit === null ? [] : ['duration_minutes' => $menit]);
            $pemain = $this->pemainAktif($jenis, $peserta, $tes);
            $this->jawabSebagian($pemain, $terjawab);
            $xp = $this->domKelas($pemain->html());

            $konfirmasi = $this->atribut($this->satu($xp, $this->denganAtribut('button', 'wire:click', $this->kirimMetode($jenis))), 'wire:confirm');
            $kosong = 3 - $terjawab;
            $peringatan = $jenis === 'pre' ? 'Pre-Test hanya bisa dikerjakan 1 kali.' : 'Jawaban tidak dapat diubah setelah submit.';
            if ($kosong === 0) {
                // Semua terjawab: konfirmasi lama utuh (kalimat peringatan tidak berubah).
                $this->assertSame("Yakin ingin submit? {$peringatan}", $konfirmasi);

                continue;
            }

            // Ada soal kosong: server MENOLAK kirim selama waktu masih ada (PostTestPlayer/PreTestPlayer::submit*), jadi dialog tidak boleh
            // mengajak "Yakin ingin submit?" untuk pengiriman yang pasti ditolak. Ia menyebut jumlahnya dan syarat sebenarnya; tes tanpa batas
            // waktu tidak punya "waktu" yang bisa habis, jadi kalimat syaratnya lebih pendek.
            $syarat = $menit === null ? 'Tes baru bisa dikirim setelah semua soal terjawab.' : 'Selama waktu masih ada, tes baru bisa dikirim setelah semua soal terjawab.';
            // Rapi-rapi K2: peringatan lama (Pre-Test "hanya bisa dikerjakan 1 kali", Post-Test "tidak dapat diubah") kembali di cabang ini juga.
            $this->assertSame("{$kosong} soal belum dijawab. {$syarat} {$peringatan}", $konfirmasi);
            $this->assertStringNotContainsString('Yakin ingin submit', $konfirmasi);
        }
    }

    #[DataProvider('jenisTes')]
    public function test_server_tetap_menolak_kirim_dengan_soal_kosong_dan_pesannya_juga_di_bar_kirim(string $jenis): void
    {
        [, $tes, $peserta] = $this->tesDenganPeserta($jenis);
        $pemain = $this->pemainAktif($jenis, $peserta, $tes);
        $this->jawabSebagian($pemain, 1);
        // Tanpa galat, salinan di bar kirim tidak ada (flash di sesi tes ini belum terisi).
        $this->assertStringNotContainsString('data-galat-kirim', $pemain->html());

        $pemain->call($this->kirimMetode($jenis))->assertSet('submitted', false)->assertSee('Masih ada 2 soal yang belum dijawab.');

        // Penilaian TIDAK terjadi: percobaan tetap terbuka, tidak ada skor.
        $percobaan = PostTestAttempt::where('user_id', $peserta->id)->where('post_test_id', $tes->id)->sole();
        $this->assertNull($percobaan->completed_at);

        // Salinan pesan di bar kirim (HP saja): terlihat dari bar bawah yang menempel, role=alert, tersembunyi di desktop.
        $xp = $this->domKelas($pemain->html());
        $salinan = $this->satu($xp, '//*[@data-galat-kirim]');
        $this->assertSame('Masih ada 2 soal yang belum dijawab.', trim($salinan->textContent));
        $this->assertSame('alert', $this->atribut($salinan, 'role'));
        $this->assertContains('lg:hidden', $this->tokenKelas($salinan));
        $leluhur = array_map(fn ($e) => $this->tokenKelas($e), $this->leluhur($salinan));
        $this->assertTrue(
            (bool) array_filter($leluhur, fn ($t) => in_array('kelas-bar-bawah', $t, true)),
            'Salinan pesan galat harus ada di dalam bar kirim yang menempel.'
        );
    }

    #[DataProvider('jenisTes')]
    public function test_penilaian_dan_simpan_otomatis_tidak_berubah(string $jenis): void
    {
        [, $tes, $peserta] = $this->tesDenganPeserta($jenis, ['duration_minutes' => 30]);
        $pemain = $this->pemainAktif($jenis, $peserta, $tes);
        $percobaan = PostTestAttempt::where('user_id', $peserta->id)->where('post_test_id', $tes->id)->sole();

        // selectOption hanya mengubah state; tabel jawaban baru terisi saat saveAnswers (poll 5 detik) atau kirim.
        $this->jawabSebagian($pemain, 2);
        $this->assertSame(0, PostTestAnswer::where('attempt_id', $percobaan->id)->count());
        $pemain->call('saveAnswers');
        $this->assertSame(2, PostTestAnswer::where('attempt_id', $percobaan->id)->count());

        // Semua dijawab benar lalu kirim: dinilai dari jawaban server.
        $this->jawabSebagian($pemain, 3)->call($this->kirimMetode($jenis))->assertSet('submitted', true);
        $this->assertEquals(100.0, (float) $percobaan->fresh()->score);
        $this->assertNotNull($percobaan->fresh()->completed_at);
    }

    // ---------------------------------------------------------------- perbandingan hasil

    public function test_grid_perbandingan_hasil_satu_kolom_di_bawah_480px(): void
    {
        [$course, $tes, $peserta] = $this->tesDenganPeserta('post');
        $pre = $this->makeTest($course, 'pre_test', 1);
        PostTestAttempt::create(['user_id' => $peserta->id, 'post_test_id' => $pre->id, 'score' => 40, 'passed' => false, 'started_at' => now(), 'completed_at' => now()]);

        $pemain = $this->pemainAktif('post', $peserta, $tes);
        $this->jawabSebagian($pemain, 3)->call('submitPostTest')->assertSet('submitted', true);
        $html = $pemain->html();
        $this->assertStringContainsString('Perbandingan Hasil Belajar', $html);

        $xp = $this->domKelas($html);
        $grid = $this->satu($xp, $this->berkelas('gap-4', 'div').'[.//*[contains(., "Peningkatan")]]');
        $token = $this->tokenKelas($grid);
        $this->assertContains('grid-cols-1', $token);
        // Ambang 480 px (bukan 400): di 412 px (lebar HP yang paling umum) tiap kotak hanya 99 px dan angka 87 px meluber dari kotaknya.
        $this->assertContains('min-[480px]:grid-cols-3', $token);
        $this->assertNotContains('min-[400px]:grid-cols-3', $token);
        $this->assertNotContains('grid-cols-3', $token, 'Tiga kolom polos membuat angka sempit di layar sempit.');
        $this->assertCount(3, $xp->query('./div', $grid), 'Pre-Test, Post-Test, dan Peningkatan tetap ada.');
    }

    // ---------------------------------------------------------------- state optimistis, Mulai, gulir ke soal 1

    #[DataProvider('jenisTes')]
    public function test_akar_pemutar_membawa_state_optimistis_konstan_dan_flag_mulai(string $jenis): void
    {
        [, $tes, $peserta] = $this->tesDenganPeserta($jenis);
        $akar = $this->akar($this->pemain($jenis, $peserta, $tes)->html());
        $xdata = $this->atribut($akar, 'x-data');

        foreach (['mulai: false', 'p: {}', "\$wire.\$hook('commit'", "c.method === 'selectOption'", 'succeed(bersih)', 'fail(bersih)', 'destroy()', 'kelas(el)', "'opsi-dipilih'", "'opsi-lain'"] as $potongan) {
            $this->assertStringContainsString($potongan, $xdata, "x-data akar kehilangan `{$potongan}`.");
        }
        // Konstan: tidak ada nilai dari server. Bila string ini berubah antar-render, Alpine membuat objek data baru dan state optimistis hilang.
        $sumber = $this->sumberPemain($jenis);
        $this->assertStringStartsWith('<div x-data="{', $sumber, 'Akar komponen harus membawa x-data.');
        $akhir = strpos($sumber, "\n    }\">");
        $this->assertNotFalse($akhir, 'Penutup atribut x-data akar tidak ditemukan.');
        $xdataSumber = substr($sumber, 0, $akhir);
        $this->assertStringNotContainsString('{{', $xdataSumber, 'x-data akar tidak boleh memuat nilai server.');
        $this->assertStringNotContainsString('@js', $xdataSumber);
        $this->assertStringNotContainsString('{!!', $xdataSumber);
    }

    public function test_x_data_akar_sama_antar_render_dan_sama_antara_pre_dan_post_test(): void
    {
        [, $post, $peserta] = $this->tesDenganPeserta('post', ['duration_minutes' => 30]);
        [, $pre, $peserta2] = $this->tesDenganPeserta('pre', ['duration_minutes' => 30]);

        $awal = $this->pemain('post', $peserta, $post);
        $xAwal = $this->atribut($this->akar($awal->html()), 'x-data');
        $awal->call('startAttempt');
        $xAktif = $this->atribut($this->akar($awal->html()), 'x-data');
        $this->jawabSebagian($awal, 2);
        $xJawab = $this->atribut($this->akar($awal->html()), 'x-data');

        $this->assertStringContainsString('mulai: false', $xAwal, 'Akar harus membawa x-data (kalau kosong, perbandingan di bawah tidak berarti).');
        $this->assertSame($xAwal, $xAktif, 'x-data berubah saat tes dimulai.');
        $this->assertSame($xAktif, $xJawab, 'x-data berubah saat jawaban dipilih.');

        $xPre = $this->atribut($this->akar($this->pemain('pre', $peserta2, $pre)->html()), 'x-data');
        $this->assertSame($xAwal, $xPre, 'Pre-Test dan Post-Test harus memakai state optimistis yang sama (salinan yang menyimpang).');
    }

    #[DataProvider('jenisTes')]
    public function test_pilihan_membawa_data_q_o_dan_aria_pressed_dari_server_dan_wire_click_tetap(string $jenis): void
    {
        [, $tes, $peserta] = $this->tesDenganPeserta($jenis);
        $pemain = $this->pemainAktif($jenis, $peserta, $tes);
        $soal = collect($pemain->get('questions'))->values()->first();
        $dipilih = $this->correctOptionId($soal);
        $pemain->call('selectOption', $soal->id, $dipilih);

        // libxml tidak membaca nama atribut Alpine berawalan @ dan : (dibuang parser HTML), jadi atribut diperiksa dengan pola pada HTML mentah.
        $html = $pemain->html();
        $pola = '/<button wire:click="selectOption\((\d+), (\d+)\)" type="button"\s+data-q="(\d+)" data-o="(\d+)" @click="p\[\$el\.dataset\.q\] = Number\(\$el\.dataset\.o\)" :class="kelas\(\$el\)"\s+aria-pressed="(true|false)"/';
        $this->assertSame(9, preg_match_all($pola, $html, $cocok, PREG_SET_ORDER), 'Setiap pilihan membawa data-q, data-o, @click, :class, dan aria-pressed.');
        $benar = 0;
        foreach ($cocok as $m) {
            $this->assertSame($m[1], $m[3], 'data-q harus sama dengan id soal di wire:click.');
            $this->assertSame($m[2], $m[4], 'data-o harus sama dengan id opsi di wire:click.');
            $terpilih = (int) $m[1] === $soal->id && (int) $m[2] === $dipilih;
            $this->assertSame($terpilih ? 'true' : 'false', $m[5], 'aria-pressed mengikuti jawaban di server.');
            $benar += $terpilih ? 1 : 0;
        }
        $this->assertSame(1, $benar);
        // wire:click tetap atribut yang memicu server: pilihan dijawab lewat selectOption yang sama (tidak ada jalur kedua).
        $this->assertSame($dipilih, $pemain->get('answers')[$soal->id]);
    }

    #[DataProvider('jenisTes')]
    public function test_tombol_mulai_menyetel_flag_dan_daftar_soal_aktif_punya_wire_key_dan_x_init_gulir(string $jenis): void
    {
        [, $tes, $peserta] = $this->tesDenganPeserta($jenis);
        $pemain = $this->pemain($jenis, $peserta, $tes);

        // Layar awal: tombol Mulai menyetel flag di samping wire:click; belum ada daftar soal.
        $awal = $pemain->html();
        $xp = $this->domKelas($awal);
        $this->satu($xp, $this->denganAtribut('button', 'wire:click', 'startAttempt'));
        $this->assertSame(1, preg_match_all('/<button wire:click="startAttempt" @click="mulai = true"/', $awal), 'Mulai menyetel flag di samping wire:click.');
        $this->assertSame(0, $xp->query("//*[@*[name()='wire:key' and .='soal-aktif']]")->length);

        // Sesudah Mulai: daftar soal berkunci wire:key (selalu elemen BARU saat muncul) dengan x-init yang menggulir HANYA bila mulai = true,
        // dan hanya di bawah lg. Saat halaman dimuat ulang di tengah tes mulai = false, jadi tidak ada gulir paksa.
        $pemain->call('startAttempt');
        $xp2 = $this->domKelas($pemain->html());
        $daftar = $this->satu($xp2, "//*[@*[name()='wire:key' and .='soal-aktif']]");
        $xinit = $this->atribut($daftar, 'x-init');
        $this->assertStringContainsString('if (mulai) { mulai = false;', $xinit);
        $this->assertStringContainsString('window.innerWidth < 1024', $xinit);
        $this->assertStringContainsString("scrollIntoView({ block: 'start' })", $xinit);
        $this->assertStringContainsString('$nextTick', $xinit);
        // Tanpa dispatch dari PHP: tidak ada penggulir di sisi server (komponen tidak diubah).
        $this->assertStringNotContainsString('dispatch(', $this->sumberPemain($jenis));
        $this->assertSame(0, $xp2->query($this->denganAtribut('button', 'wire:click', 'startAttempt'))->length, 'tombol Mulai hilang setelah tes berjalan');
    }

    #[DataProvider('jenisTes')]
    public function test_muat_ulang_di_tengah_tes_merender_akar_dengan_flag_mulai_false(string $jenis): void
    {
        [, $tes, $peserta] = $this->tesDenganPeserta($jenis);
        $this->pemainAktif($jenis, $peserta, $tes);

        // "Muat ulang": komponen baru untuk peserta yang sudah punya percobaan terbuka.
        $baru = $this->pemain($jenis, $peserta, $tes);
        $akar = $this->akar($baru->html());
        $this->assertStringContainsString('mulai: false', $this->atribut($akar, 'x-data'));
        // Daftar soal langsung ada, dan flag awalnya false: x-init tidak menggulir.
        $this->assertStringContainsString('wire:key="soal-aktif"', $baru->html());
    }

    // ---------------------------------------------------------------- CSS

    public function test_aturan_css_pilihan_terpilih_seketika_ada_dan_mengalahkan_kelas_server(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));

        foreach (['.opsi-dipilih', '.opsi-dipilih .opsi-bulat', '.opsi-lain', '.opsi-lain .opsi-bulat'] as $penyeleksi) {
            $this->assertStringContainsString($penyeleksi.' {', $css, "app.css kehilangan aturan {$penyeleksi}.");
        }
        $awal = strpos($css, '.opsi-dipilih {');
        $this->assertNotFalse($awal);
        $this->assertSame(4, substr_count(substr($css, $awal), '!important;'), 'Keempat aturan memakai !important (kelas server bersaing pada spesifisitas yang sama).');
        // Aturan ini harus datang SESUDAH utilitas Tailwind: tidak boleh di dalam @layer atau @media (kedalaman kurung kurawal 0).
        $sebelum = substr($css, 0, $awal);
        $this->assertSame(0, substr_count($sebelum, '{') - substr_count($sebelum, '}'), '.opsi-* tidak boleh bersarang di dalam @layer atau @media.');
    }
}
