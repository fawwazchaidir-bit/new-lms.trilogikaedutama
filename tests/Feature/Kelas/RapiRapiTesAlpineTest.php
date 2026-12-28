<?php

namespace Tests\Feature\Kelas;

use App\Livewire\Classroom\PostTestPlayer;
use App\Livewire\Classroom\PreTestPlayer;
use App\Models\PostTest;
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
 * Rapi-rapi K1, K2, K3 (sisa audit PR #71): Pre-Test dan Post-Test di jaringan lambat.
 *
 * K1: jumlah "n/N terjawab" (bar waktu) dan "x/y soal dijawab" (bar kirim) ikut SEKETIKA di klien (Alpine), bukan menunggu server.
 * K2: teks dialog kirim saat waktu klien sudah 0 tidak lagi menyebut "Selama waktu masih ada", dan peringatan lama kembali di kedua cabang.
 * K3: aria-pressed pada pilihan ikut keadaan lokal.
 *
 * Kecepatan (milidetik) tidak dapat diuji di PHPUnit: diukur terpisah di Chromium sentuh dengan /livewire/update ditunda 3 detik (sebelum: ±3130 ms;
 * sesudah: <= 70 ms). Di sini yang dikunci adalah markup yang membuatnya terjadi, dan bahwa ATURAN SERVER tidak berubah: selectOption/penilaian/simpan otomatis, penolakan kirim dengan soal
 * kosong selama waktu ada, dan penilaian otomatis sesudah tenggat.
 *
 * Waktu dibekukan dengan Carbon::setTestNow dan dikembalikan di tearDown; tidak ada HTTP keluar.
 */
class RapiRapiTesAlpineTest extends TestCase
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

    /** @return array<string, array{0: string, 1: ?int}> jenis tes x batas waktu (menit) */
    public static function jenisDanBatas(): array
    {
        return [
            'Pre-Test berbatas waktu' => ['pre', 30],
            'Pre-Test tanpa batas waktu' => ['pre', null],
            'Post-Test berbatas waktu' => ['post', 30],
            'Post-Test tanpa batas waktu' => ['post', null],
        ];
    }

    /** @return array<string, array{0: string}> */
    public static function jenisTes(): array
    {
        return ['Pre-Test' => ['pre'], 'Post-Test' => ['post']];
    }

    /** @return array{0: PostTest, 1: User} */
    private function tesDenganPeserta(string $jenis, ?int $menit, int $soal = 3): array
    {
        $course = $this->makeCourse();
        // Post-Test yang boleh diulang memakai undian ~70% bank pada kursus tanpa modul; allow_retry=false menjamin ke-3 soal diterima.
        $atribut = array_merge($jenis === 'post' ? ['allow_retry' => false] : [], $menit === null ? [] : ['duration_minutes' => $menit]);
        $tes = $this->makeTest($course, $jenis === 'pre' ? 'pre_test' : 'post_test', $soal, $atribut);
        $peserta = $this->makeUser('student');
        $this->enroll($peserta, $course);

        return [$tes, $peserta];
    }

    private function pemain(string $jenis, User $peserta, PostTest $tes): Testable
    {
        return $jenis === 'pre'
            ? Livewire::actingAs($peserta)->test(PreTestPlayer::class, ['preTest' => $tes->fresh()])
            : Livewire::actingAs($peserta)->test(PostTestPlayer::class, ['postTest' => $tes->fresh()]);
    }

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

    private function sumberPemain(string $jenis): string
    {
        return (string) file_get_contents(resource_path('views/livewire/classroom/'.($jenis === 'pre' ? 'pre' : 'post').'-test-player.blade.php'));
    }

    private function peringatan(string $jenis): string
    {
        return $jenis === 'pre' ? 'Pre-Test hanya bisa dikerjakan 1 kali.' : 'Jawaban tidak dapat diubah setelah submit.';
    }

    private function atribut(DOMElement $e, string $nama): string
    {
        return $e->hasAttribute($nama) ? $e->getAttribute($nama) : '';
    }

    private function akarXData(string $html): string
    {
        $xp = $this->domKelas($html);

        return $this->atribut($this->satu($xp, "//*[@*[name()='wire:id']]"), 'x-data');
    }

    private function tombolKirim(string $jenis, string $html): DOMElement
    {
        return $this->satu($this->domKelas($html), $this->denganAtribut('button', 'wire:click', $this->kirimMetode($jenis)));
    }

    // ---------------------------------------------------------------- K1: akar x-data

    #[DataProvider('jenisTes')]
    public function test_akar_x_data_memuat_penghitung_aria_dan_konfirmasi_tetap_konstan(string $jenis): void
    {
        [$tes, $peserta] = $this->tesDenganPeserta($jenis, 30);
        $awal = $this->pemain($jenis, $peserta, $tes);
        $xAwal = $this->akarXData($awal->html());
        $awal->call('startAttempt');
        $xAktif = $this->akarXData($awal->html());
        $this->jawabSebagian($awal, 2);
        $xJawab = $this->akarXData($awal->html());

        foreach (['habis: false,', 'terjawab() {', 'dipilih(el) {', 'konfirmasi(el, total) {', '$wire.answers', 'JSON.parse(el.dataset.konfirmasi)'] as $potongan) {
            $this->assertStringContainsString($potongan, $xAwal, "x-data akar kehilangan `{$potongan}`.");
        }
        // State lama L-16a utuh.
        foreach (['p: {},', 'kelas(el) {', "this.off = \$wire.\$hook('commit'"] as $potongan) {
            $this->assertStringContainsString($potongan, $xAwal);
        }
        // x-data HARUS konstan: nilai server di dalamnya membuat Alpine membuat objek data baru pada tiap render (mengosongkan pilihan lokal).
        foreach (['{{', '{!!', '@js', '@json'] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $xAwal);
        }
        $this->assertSame($xAwal, $xAktif, 'x-data berubah saat tes dimulai.');
        $this->assertSame($xAktif, $xJawab, 'x-data berubah saat jawaban dipilih.');
    }

    public function test_akar_x_data_pre_test_dan_post_test_sama_persis(): void
    {
        [$pre, $pesertaPre] = $this->tesDenganPeserta('pre', 30);
        [$post, $pesertaPost] = $this->tesDenganPeserta('post', 30);

        $this->assertSame(
            $this->akarXData($this->pemainAktif('pre', $pesertaPre, $pre)->html()),
            $this->akarXData($this->pemainAktif('post', $pesertaPost, $post)->html()),
            'Pre-Test dan Post-Test harus memakai state klien yang sama (salinan yang menyimpang).'
        );
    }

    #[DataProvider('jenisTes')]
    public function test_penghitung_bar_waktu_diikat_x_text_dan_isi_awal_dari_server_tetap_ada(string $jenis): void
    {
        [$tes, $peserta] = $this->tesDenganPeserta($jenis, 30);
        $pemain = $this->pemainAktif($jenis, $peserta, $tes);

        $span = $this->satu($this->domKelas($pemain->html()), '//*[@data-terjawab]');
        $this->assertSame("terjawab() + '/3 terjawab'", $this->atribut($span, 'x-text'));
        $this->assertSame('0/3 terjawab', trim($span->textContent), 'Isi awal dari server (render pertama dan tanpa JS).');
        $this->assertContains('lg:hidden', $this->tokenKelas($span), 'Di desktop jumlah terjawab tidak muncul di bar waktu (tampilan lama).');

        $this->jawabSebagian($pemain, 2);
        $span2 = $this->satu($this->domKelas($pemain->html()), '//*[@data-terjawab]');
        $this->assertSame('2/3 terjawab', trim($span2->textContent), 'Setelah server menjawab, isi dari server tetap benar.');
    }

    #[DataProvider('jenisDanBatas')]
    public function test_penghitung_bar_kirim_diikat_x_text_dan_isi_awal_dari_server_tetap_ada(string $jenis, ?int $menit): void
    {
        [$tes, $peserta] = $this->tesDenganPeserta($jenis, $menit);
        $pemain = $this->pemainAktif($jenis, $peserta, $tes);

        $html = $pemain->html();
        $this->assertStringContainsString("x-text=\"terjawab() + '/3 soal dijawab'\"", $html);
        $this->assertStringContainsString('0/3 soal dijawab', $html);
        $this->jawabSebagian($pemain, 2);
        $this->assertStringContainsString('2/3 soal dijawab', $pemain->html());
    }

    // ---------------------------------------------------------------- K3: aria-pressed

    #[DataProvider('jenisTes')]
    public function test_aria_pressed_dari_server_tetap_pertama_lalu_diikat_ke_keadaan_lokal(string $jenis): void
    {
        [$tes, $peserta] = $this->tesDenganPeserta($jenis, 30);
        $pemain = $this->pemainAktif($jenis, $peserta, $tes);
        $soal = collect($pemain->get('questions'))->values()->first();
        $dipilih = $this->correctOptionId($soal);
        $pemain->call('selectOption', $soal->id, $dipilih);

        $html = $pemain->html();
        // Atribut statis dari server TETAP pertama (regex tes L-16a mengandalkannya: tanpa JS pembaca layar tetap membaca keadaan server);
        // pengikatan Alpine menyusul sebagai atribut berikutnya pada tombol yang sama.
        $pola = '/<button wire:click="selectOption\((\d+), (\d+)\)" type="button"\s+data-q="(\d+)" data-o="(\d+)" @click="p\[\$el\.dataset\.q\] = Number\(\$el\.dataset\.o\)" :class="kelas\(\$el\)"\s+aria-pressed="(true|false)" :aria-pressed="dipilih\(\$el\)"/';
        $this->assertSame(9, preg_match_all($pola, $html, $cocok, PREG_SET_ORDER), 'Sembilan pilihan membawa aria-pressed statis lalu :aria-pressed.');
        $benar = 0;
        foreach ($cocok as $m) {
            $terpilih = (int) $m[1] === $soal->id && (int) $m[2] === $dipilih;
            $this->assertSame($terpilih ? 'true' : 'false', $m[5], 'aria-pressed statis mengikuti jawaban di server.');
            $benar += $terpilih ? 1 : 0;
        }
        $this->assertSame(1, $benar);
        $this->assertSame(9, substr_count($html, ':aria-pressed="dipilih($el)"'));
        // wire:click tetap satu-satunya jalur ke server.
        $this->assertSame($dipilih, $pemain->get('answers')[$soal->id]);
    }

    // ---------------------------------------------------------------- K2: dialog kirim

    #[DataProvider('jenisDanBatas')]
    public function test_tombol_kirim_membawa_tiga_templat_dialog_dan_dilindungi_dari_morph_server(string $jenis, ?int $menit): void
    {
        [$tes, $peserta] = $this->tesDenganPeserta($jenis, $menit);
        $tombol = $this->tombolKirim($jenis, $this->pemainAktif($jenis, $peserta, $tes)->html());

        // wire:ignore: morph server menimpa wire:confirm dengan teks yang basi (terukur di Chromium), jadi tombol dikecualikan dari morph.
        $this->assertTrue($tombol->hasAttribute('wire:ignore'));
        $this->assertSame(
            "\$el.setAttribute('wire:confirm', konfirmasi(\$el, 3))",
            $this->atribut($tombol, 'x-effect'),
            'Klien menulis ulang wire:confirm seketika dari keadaan lokal; Livewire menginisialisasi ulang direktifnya saat atribut berubah.'
        );

        $templat = json_decode($this->atribut($tombol, 'data-konfirmasi'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['semua', 'kosong', 'habis'], array_keys($templat));
        $peringatan = $this->peringatan($jenis);
        $syarat = $menit === null ? 'Tes baru bisa dikirim' : 'Selama waktu masih ada, tes baru bisa dikirim';
        $this->assertSame("Yakin ingin submit? {$peringatan}", $templat['semua']);
        $this->assertSame(":n soal belum dijawab. {$syarat} setelah semua soal terjawab. {$peringatan}", $templat['kosong']);
        $this->assertSame(":n soal belum dijawab. Waktu sudah habis: soal kosong tidak mendapat poin. Yakin ingin submit? {$peringatan}", $templat['habis']);
    }

    #[DataProvider('jenisDanBatas')]
    public function test_templat_waktu_habis_tidak_menyebut_selama_waktu_masih_ada_dan_peringatan_ada_di_semua_cabang(string $jenis, ?int $menit): void
    {
        [$tes, $peserta] = $this->tesDenganPeserta($jenis, $menit);
        $tombol = $this->tombolKirim($jenis, $this->pemainAktif($jenis, $peserta, $tes)->html());
        $templat = json_decode($this->atribut($tombol, 'data-konfirmasi'), true, 512, JSON_THROW_ON_ERROR);
        $peringatan = $this->peringatan($jenis);

        // Saat waktu klien 0 server MENERIMA kirim (S2 pemilik: otomatis terkirim), jadi dialog tidak boleh mengatakan "selama waktu masih ada".
        $this->assertStringNotContainsString('Selama waktu masih ada', $templat['habis']);
        $this->assertStringContainsString('Yakin ingin submit?', $templat['habis'], 'Pengiriman saat tenggat lewat diterima server, jadi ajakan konfirmasi kembali jujur.');
        foreach ($templat as $cabang => $teks) {
            $this->assertStringEndsWith($peringatan, $teks, "Cabang `{$cabang}` kehilangan peringatan lama.");
        }
        if ($menit === null) {
            $this->assertStringNotContainsString('Selama waktu masih ada', $templat['kosong'], 'Tes tanpa batas waktu tidak punya waktu yang bisa habis.');
        } else {
            $this->assertStringContainsString('Selama waktu masih ada', $templat['kosong']);
        }
    }

    #[DataProvider('jenisDanBatas')]
    public function test_wire_confirm_awal_dari_server_memilih_templat_menurut_jumlah_soal_kosong(string $jenis, ?int $menit): void
    {
        [$tes, $peserta] = $this->tesDenganPeserta($jenis, $menit);
        $pemain = $this->pemainAktif($jenis, $peserta, $tes);
        $peringatan = $this->peringatan($jenis);
        $syarat = $menit === null ? 'Tes baru bisa dikirim' : 'Selama waktu masih ada, tes baru bisa dikirim';

        foreach ([0, 2, 3] as $terjawab) {
            // jawabSebagian menjawab N soal pertama (yang sudah dijawab tetap): berturut-turut 0, 2, lalu 3 soal terjawab.
            $this->jawabSebagian($pemain, $terjawab);
            $konfirmasi = $this->atribut($this->tombolKirim($jenis, $pemain->html()), 'wire:confirm');
            $kosong = 3 - $terjawab;
            $diharapkan = $kosong === 0
                ? "Yakin ingin submit? {$peringatan}"
                : "{$kosong} soal belum dijawab. {$syarat} setelah semua soal terjawab. {$peringatan}";
            $this->assertSame($diharapkan, $konfirmasi, "Dialog awal dengan {$terjawab} soal terjawab.");
        }
    }

    #[DataProvider('jenisDanBatas')]
    public function test_pewaktu_menandai_waktu_klien_habis_tanpa_mengubah_hitung_mundur(string $jenis, ?int $menit): void
    {
        [$tes, $peserta] = $this->tesDenganPeserta($jenis, $menit);
        $html = $this->pemainAktif($jenis, $peserta, $tes)->html();
        $metode = $this->kirimMetode($jenis);

        if ($menit === null) {
            $this->assertStringNotContainsString('habis = seconds <= 0', $html, 'Tanpa batas waktu tidak ada pewaktu.');

            return;
        }
        // Hanya SATU atribut baru pada pewaktu; hitung mundur L-16a utuh.
        $this->assertSame(1, substr_count($html, 'x-effect="habis = seconds <= 0"'));
        $this->assertStringContainsString('seconds: 1800,', $html);
        $this->assertStringContainsString('deadline: Date.now() + 1800 * 1000,', $html);
        $this->assertStringContainsString('const tick = () => { seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000)); };', $html);
        $this->assertStringContainsString('setInterval(tick, 1000);', $html);
        $this->assertStringContainsString("\$wire.{$metode}();", $html);
        $this->assertStringContainsString('x-text="formatTime(seconds)"', $html);
        $sumber = $this->sumberPemain($jenis);
        $this->assertSame(1, substr_count($sumber, 'wire:poll.30s="refreshRemainingTime"'));
        $this->assertSame(1, substr_count($sumber, 'wire:poll.5s="saveAnswers"'));
    }

    // ---------------------------------------------------------------- aturan server TIDAK berubah

    #[DataProvider('jenisTes')]
    public function test_server_tetap_menolak_kirim_dengan_soal_kosong_selama_waktu_ada(string $jenis): void
    {
        [$tes, $peserta] = $this->tesDenganPeserta($jenis, 30);
        $pemain = $this->jawabSebagian($this->pemainAktif($jenis, $peserta, $tes), 1);

        $pemain->call($this->kirimMetode($jenis))->assertSet('submitted', false)->assertSee('Masih ada 2 soal yang belum dijawab.');

        $percobaan = PostTestAttempt::where('user_id', $peserta->id)->where('post_test_id', $tes->id)->sole();
        $this->assertNull($percobaan->completed_at, 'Penilaian tidak terjadi: percobaan tetap terbuka.');
    }

    #[DataProvider('jenisTes')]
    public function test_server_tetap_menilai_otomatis_sesudah_tenggat_walau_ada_soal_kosong(string $jenis): void
    {
        [$tes, $peserta] = $this->tesDenganPeserta($jenis, 30);
        $pemain = $this->jawabSebagian($this->pemainAktif($jenis, $peserta, $tes), 1);
        $pemain->call('saveAnswers');

        // Lewat tenggat sekaligus toleransi latensi: kirim diterima tanpa menuntut semua soal terjawab.
        $percobaan = PostTestAttempt::where('user_id', $peserta->id)->where('post_test_id', $tes->id)->sole();
        $percobaan->update(['started_at' => now()->subMinutes(30)->subSeconds(60)]);
        $pemain->call($this->kirimMetode($jenis))->assertSet('submitted', true);

        $percobaan->refresh();
        $this->assertNotNull($percobaan->completed_at);
        $this->assertEquals(33.33, round((float) $percobaan->score, 2), 'Hanya jawaban yang tersimpan sebelum tenggat yang dinilai (1 dari 3 benar).');
    }

    // ---------------------------------------------------------------- quiz-player: tidak berubah

    public function test_quiz_player_tidak_diubah_karena_sudah_menghitung_terjawab_secara_lokal(): void
    {
        $sumber = (string) file_get_contents(resource_path('views/livewire/classroom/quiz-player.blade.php'));

        $this->assertStringContainsString('get answeredCount()', $sumber);
        $this->assertStringContainsString('data-terjawab-kuis><span x-text="answeredCount"></span>/<span x-text="totalQuestions"></span> terjawab', $sumber);
        $this->assertStringNotContainsString('wire:confirm', $sumber, 'Kuis dikirim lewat tombol Alpine; tidak ada dialog server.');
        $this->assertStringNotContainsString('aria-pressed', $sumber);
        $this->assertStringNotContainsString('konfirmasi(', $sumber);
    }
}
