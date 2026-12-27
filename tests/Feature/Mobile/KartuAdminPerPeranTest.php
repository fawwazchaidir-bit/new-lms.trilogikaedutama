<?php

namespace Tests\Feature\Mobile;

use App\Livewire\Admin\LessonSubmissionManager;
use App\Livewire\Admin\ManualEnrollment;
use App\Livewire\Admin\SubmissionManager;
use App\Livewire\Admin\TransactionManager;
use App\Livewire\Admin\UserManager;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonTaskSubmission;
use App\Models\Submission;
use App\Models\Transaction;
use App\Models\User;
use App\Support\AkunNonaktif;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Akun\BangunAkun;
use Tests\TestCase;

/**
 * L-16d (bagian B), berbasis PERAN (catatan keras pemilik, L-13): kartu pengganti tabel di HP TIDAK boleh mengubah siapa melihat apa.
 *
 * Kartu = baris tabel yang SAMA (satu loop, satu DOM; kelas `max-lg:` saja), jadi data yang disembunyikan CSS tetap ada di DOM dan karena
 * itu yang dijaga di sini adalah HTML-nya: untuk tiap halaman berkartu (Transaksi, Pengguna, Pendaftaran Manual, Tugas Harian, Tugas Akhir)
 *  - peran yang berhak melihat SEMUA data inti dan tombol aksi yang sama dengan tabel; tombol dijaga Gate/kondisi yang sama persis
 *    (diperiksa terhadap keputusan Gate sebenarnya, bukan salinan aturan di tes);
 *  - instruktur hanya melihat data kursusnya (nama, email, berkas siswa kursus lain TIDAK ada di HTML);
 *  - peserta, tamu, dan akun nonaktif ditolak (403 atau pengalihan ke login) seperti sebelum perubahan, dan HTML penolakan tidak memuat
 *    nilai nyata (kode, nama, email, jumlah uang, nama berkas): assertDontSee pada nilai sebenarnya, bukan teks generik.
 * Aktor: tamu, peserta, instruktur pemilik, instruktur lain, admin, superadmin, admin nonaktif, superadmin nonaktif (trait BangunAkun).
 */
class KartuAdminPerPeranTest extends TestCase
{
    use BangunAkun;
    use RefreshDatabase;

    private User $budi;

    private User $citra;

    private User $dewi;

    private \App\Models\Course $kursusB;

    private Transaction $trxPending;

    private Transaction $trxPaid;

    private LessonTaskSubmission $harianBudi;

    private LessonTaskSubmission $harianDewi;

    private Submission $akhirCitra;

    private Submission $akhirDewi;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->siapkanAkun();

        // Kursus A = 'Kursus Matriks' (pemilik), kursus B milik instruktur lain.
        $this->kursusB = $this->makeCourse($this->lain, ['title' => 'Kursus Kartu Milik Lain', 'slug' => 'kursus-kartu-lain', 'status' => 'draft']);

        $this->budi = User::factory()->create(['name' => 'Budi Kartu Satu', 'email' => 'budi.kartu1@example.test']);
        $this->citra = User::factory()->create(['name' => 'Citra Kartu Dua', 'email' => 'citra.kartu2@example.test']);
        $this->dewi = User::factory()->create(['name' => 'Dewi Kartu Tiga', 'email' => 'dewi.kartu3@example.test']);
        foreach ([$this->budi, $this->citra, $this->dewi] as $u) {
            $u->assignRole('student');
        }
        $this->enroll($this->budi, $this->kursus);
        $this->enroll($this->citra, $this->kursus);
        $this->enroll($this->dewi, $this->kursusB);

        // Transaksi: satu pending (jumlah unik 1.234.567, ditandai perlu tinjauan), satu lunas (jumlah unik 2.345.678).
        $this->trxPending = Transaction::create([
            'user_id' => $this->budi->id, 'course_id' => $this->kursus->id, 'code' => 'TRX-KARTU-PEND1',
            'original_amount' => 1500000, 'amount' => 1234567, 'discount_amount' => 265433, 'status' => 'pending',
            'needs_review_at' => now(), 'needs_review_note' => 'Catatan tinjauan kartu',
        ]);
        $this->trxPaid = Transaction::create([
            'user_id' => $this->dewi->id, 'course_id' => $this->kursusB->id, 'code' => 'TRX-KARTU-PAID1',
            'original_amount' => 2345678, 'amount' => 2345678, 'discount_amount' => 0, 'status' => 'paid',
        ]);

        // Tugas harian dan tugas akhir: dua kursus, dua pemilik.
        $this->harianBudi = $this->buatTugasHarian($this->kursus, $this->budi, 'budi-harian-unik.pdf', 'Tugas Harian Kartu A');
        $this->harianDewi = $this->buatTugasHarian($this->kursusB, $this->dewi, 'dewi-harian-rahasia.pdf', 'Tugas Harian Kartu B');
        $this->akhirCitra = Submission::create([
            'user_id' => $this->citra->id, 'course_id' => $this->kursus->id, 'file_path' => 'submissions/a/citra.pdf',
            'file_name' => 'akhir-citra-unik.pdf', 'file_type' => 'application/pdf', 'file_size' => 2048, 'status' => 'graded', 'score' => 87,
        ]);
        $this->akhirDewi = Submission::create([
            'user_id' => $this->dewi->id, 'course_id' => $this->kursusB->id, 'file_path' => 'submissions/b/dewi.pdf',
            'file_name' => 'akhir-dewi-rahasia.pdf', 'file_type' => 'application/pdf', 'file_size' => 2048, 'status' => 'pending',
        ]);
    }

    protected function tearDown(): void
    {
        // Livewire memasang Paginator::$defaultView = 'livewire::tailwind' saat memuat komponen berpaginasi dan TIDAK mengembalikannya bila komponen
        // ditolak (403) sebelum selesai dirender. Statik itu bocor ke tes sesudahnya di proses yang sama (LocaleIndonesiaTest memeriksa tampilan
        // paginasi bawaan Laravel dan gagal pada label "Pagination Navigation" milik Livewire). Dikembalikan di sini.
        \Illuminate\Pagination\Paginator::defaultView('pagination::tailwind');
        \Illuminate\Pagination\Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    private function buatTugasHarian(\App\Models\Course $kursus, User $siswa, string $berkas, string $judul): LessonTaskSubmission
    {
        $modul = CourseModule::factory()->create(['course_id' => $kursus->id]);
        $pelajaran = Lesson::factory()->create(['module_id' => $modul->id, 'type' => 'task', 'title' => $judul, 'content' => 'lesson_tasks/soal.pdf', 'order' => 1]);

        return LessonTaskSubmission::create([
            'user_id' => $siswa->id, 'lesson_id' => $pelajaran->id, 'file_path' => 'lesson_task_submissions/'.$berkas,
            'file_name' => $berkas, 'file_type' => 'application/pdf', 'file_size' => 1024, 'status' => 'pending',
        ]);
    }

    private function pelaku(string $kunci): ?User
    {
        return match ($kunci) {
            'pemilik' => $this->pemilik,
            'lain' => $this->lain,
            default => $this->aktorAkun($kunci),
        };
    }

    private function buka(string $kunci, string $url): \Illuminate\Testing\TestResponse
    {
        return $this->bertindakSebagai($this->pelaku($kunci))->get($url);
    }

    private function periksaKode(\Illuminate\Testing\TestResponse $respons, int $kode): void
    {
        if ($kode === 302) {
            $respons->assertRedirect();
        } else {
            $respons->assertStatus($kode);
        }
    }

    /** Baris data kartu (tr dengan max-lg:grid) pada HTML. */
    private function barisKartu(string $html): int
    {
        return preg_match_all('/<tr\b[^>]*max-lg:grid max-lg:grid-cols-\[1fr_auto\]/', $html);
    }

    /** Satu DOM: tidak boleh ada id atau wire:key ganda (dua tampilan di DOM akan menggandakan keduanya). */
    private function tanpaIdGanda(string $html, string $halaman): void
    {
        foreach (['id' => '/\sid="([^"]+)"/', 'wire:key' => '/\swire:key="([^"]+)"/'] as $nama => $pola) {
            preg_match_all($pola, $html, $m);
            $ganda = array_keys(array_filter(array_count_values($m[1]), fn ($n) => $n > 1));
            $this->assertSame([], $ganda, "$halaman: $nama ganda");
        }
    }

    /** Hitung `wire:click="aksi(<id>)"` untuk id tertentu. */
    private function aksi(string $html, string $nama, int $id): int
    {
        return substr_count($html, 'wire:click="'.$nama.'('.$id.')"');
    }

    // ------------------------------------------------------------------ kode respons rute: sama seperti sebelum perubahan

    /** @return array<string, array{0: string, 1: int}> halaman admin-saja: aktor => kode */
    public static function kodeHalamanAdminSaja(): array
    {
        return [
            'tamu' => ['tamu', 302],
            'peserta' => ['peserta', 403],
            'instruktur pemilik' => ['pemilik', 403],
            'instruktur lain' => ['lain', 403],
            'admin' => ['admin', 200],
            'superadmin' => ['superadmin', 200],
            'admin nonaktif' => ['admin_nonaktif', 302],
            'superadmin nonaktif' => ['superadmin_nonaktif', 302],
        ];
    }

    /** @return array<string, array{0: string, 1: int}> halaman kursus A: aktor => kode */
    public static function kodeHalamanKursus(): array
    {
        return [
            'tamu' => ['tamu', 302],
            'peserta' => ['peserta', 403],
            'instruktur pemilik' => ['pemilik', 200],
            'instruktur lain' => ['lain', 403],
            'admin' => ['admin', 200],
            'superadmin' => ['superadmin', 200],
            'admin nonaktif' => ['admin_nonaktif', 302],
            'superadmin nonaktif' => ['superadmin_nonaktif', 302],
        ];
    }

    // ------------------------------------------------------------------ Transaksi (admin dan superadmin saja)

    #[DataProvider('kodeHalamanAdminSaja')]
    public function test_transaksi_kartu_hanya_untuk_admin_dan_superadmin_dan_nilai_nyata_tidak_bocor_ke_peran_lain(string $kunci, int $kode): void
    {
        $respons = $this->buka($kunci, route('admin.transactions.index'));
        $this->periksaKode($respons, $kode);
        $nilaiNyata = ['TRX-KARTU-PEND1', 'TRX-KARTU-PAID1', 'Budi Kartu Satu', 'budi.kartu1@example.test', 'Dewi Kartu Tiga', 'dewi.kartu3@example.test', '1.234.567', '2.345.678', 'Catatan tinjauan kartu'];

        if ($kode !== 200) {
            foreach ($nilaiNyata as $nilai) {
                $respons->assertDontSee($nilai);
            }
            $respons->assertDontSee('max-lg:grid', false);

            return;
        }

        $html = $respons->getContent();
        $this->tanpaIdGanda($html, 'transaksi');
        foreach (['TRX-KARTU-PEND1', 'TRX-KARTU-PAID1', 'Budi Kartu Satu', 'budi.kartu1@example.test', 'Dewi Kartu Tiga', 'Rp 1.234.567', 'Rp 2.345.678', 'Pending', 'Paid', 'Perlu tinjauan'] as $nilai) {
            $this->assertStringContainsString($nilai, $html, "hilang: $nilai");
        }
        // Satu loop: dua transaksi = dua kartu = dua baris tabel; tidak ada daftar kedua.
        $this->assertSame(2, $this->barisKartu($html));
        $this->assertSame(2, substr_count($html, 'wire:key="txn-'));
        $this->assertSame(2, substr_count($html, 'data-label="Jumlah"'));
        // Aksi sama dengan tabel: Detail dan Ubah status untuk keduanya; Sinkron HANYA pending; Hapus HANYA belum lunas.
        foreach ([$this->trxPending, $this->trxPaid] as $t) {
            $this->assertSame(1, $this->aksi($html, 'viewDetail', $t->id));
            $this->assertSame(1, $this->aksi($html, 'openStatusModal', $t->id));
        }
        $this->assertSame(1, $this->aksi($html, 'syncMidtrans', $this->trxPending->id));
        $this->assertSame(0, $this->aksi($html, 'syncMidtrans', $this->trxPaid->id));
        $this->assertSame(1, $this->aksi($html, 'deleteTransaction', $this->trxPending->id));
        $this->assertSame(0, $this->aksi($html, 'deleteTransaction', $this->trxPaid->id));
        // Label teks tombol ada hanya di dalam tombol yang dirender.
        $this->assertSame(2, substr_count($html, '<span class="hidden max-lg:inline text-sm font-medium">Detail</span>'));
        $this->assertSame(1, substr_count($html, '<span class="hidden max-lg:inline text-sm font-medium">Sinkron</span>'));
        $this->assertSame(1, substr_count($html, '<span class="hidden max-lg:inline text-sm font-medium">Hapus</span>'));
    }

    public function test_transaksi_komponen_ditolak_bagi_instruktur_peserta_dan_akun_nonaktif_tanpa_html_data(): void
    {
        foreach (['pemilik', 'lain', 'peserta', 'admin_nonaktif', 'superadmin_nonaktif'] as $kunci) {
            $komponen = Livewire::actingAs($this->pelaku($kunci))->test(TransactionManager::class);
            $komponen->assertForbidden();
            $this->assertStringNotContainsString('TRX-KARTU-PEND1', (string) $komponen->html());
        }
        // Admin dan superadmin memakai kueri/komponen yang sama dan melihat kedua transaksi.
        foreach ([$this->admin, $this->superadmin] as $u) {
            Livewire::actingAs($u)->test(TransactionManager::class)->assertOk()->assertSee('TRX-KARTU-PEND1')->assertSee('TRX-KARTU-PAID1');
        }
    }

    // ------------------------------------------------------------------ Pengguna (admin: tanpa tombol superadmin; superadmin: lengkap)

    #[DataProvider('kodeHalamanAdminSaja')]
    public function test_pengguna_kartu_hanya_untuk_admin_dan_superadmin_dan_email_tidak_bocor_ke_peran_lain(string $kunci, int $kode): void
    {
        $respons = $this->buka($kunci, route('admin.users.index'));
        $this->periksaKode($respons, $kode);

        if ($kode !== 200) {
            foreach (['budi.kartu1@example.test', 'citra.kartu2@example.test', 'Budi Kartu Satu', $this->adminLain->email, $this->superadminLain->email] as $nilai) {
                $respons->assertDontSee($nilai);
            }

            return;
        }

        $html = $respons->getContent();
        $this->tanpaIdGanda($html, 'pengguna');
        $this->assertStringContainsString('data-akun-baris=', $html);
        $this->assertGreaterThanOrEqual(1, $this->barisKartu($html));
        $this->assertSame(substr_count($html, 'data-akun-baris='), $this->barisKartu($html), 'setiap baris data adalah kartu (satu loop)');
        $this->assertSame(substr_count($html, 'data-akun-baris='), substr_count($html, 'data-label="Bergabung"'));
    }

    /** @return array<string, array{0: string}> */
    public static function pelakuPengguna(): array
    {
        return ['admin' => ['admin'], 'superadmin' => ['superadmin']];
    }

    /**
     * Tombol kartu Pengguna = keputusan Gate sebenarnya untuk pelaku itu atas tiap akun (satu DOM dengan tabel, @can yang sama).
     * Dihitung dari Gate::forUser(...)->allows(...) terhadap HTML, bukan dari salinan aturan di tes.
     */
    #[DataProvider('pelakuPengguna')]
    public function test_pengguna_tombol_kartu_mengikuti_gate_untuk_setiap_akun(string $kunci): void
    {
        $pelaku = $this->pelaku($kunci);
        // Semua akun tampil dalam satu halaman: beri nama berawalan sama dan cari lewat filter komponen (paginasi 10 baris).
        $this->admin->update(['name' => 'Admin Aktor Uji Kartu']);
        $this->superadmin->update(['name' => 'Superadmin Aktor Uji Kartu']);
        $this->adminLain->update(['name' => 'Admin Target Uji Kartu']);
        $this->superadminLain->update(['name' => 'Superadmin Target Uji Kartu']);
        $this->peserta->update(['name' => 'Peserta Target Uji Kartu']);
        $this->pemilik->update(['name' => 'Instruktur Target Uji Kartu']);
        $this->nonaktifkanLangsung($this->tanpaPeran->forceFill(['name' => 'Nonaktif Target Uji Kartu']));
        $pelaku = $this->segarkan($pelaku);

        $komponen = Livewire::actingAs($pelaku)->test(UserManager::class)->set('search', 'Uji Kartu');
        $html = $komponen->html();
        $targets = User::query()->where('name', 'like', '%Uji Kartu%')->get();
        $this->assertGreaterThanOrEqual(6, $targets->count());
        $this->assertLessThanOrEqual(10, $targets->count(), 'semua akun uji muat dalam satu halaman');

        foreach ($targets as $t) {
            $this->assertStringContainsString('data-akun-baris="'.$t->id.'"', $html, "baris {$t->name}");
            $nonaktif = AkunNonaktif::nonaktif($t);
            $gate = fn (string $nama) => Gate::forUser($pelaku)->allows($nama, $t);

            if ($t->id === $pelaku->id) {
                foreach (['edit', 'nonaktifkan', 'aktifkan', 'jadikanSuperadmin', 'cabutSuperadmin'] as $aksi) {
                    $this->assertSame(0, $this->aksi($html, $aksi, $t->id), "diri sendiri tidak punya $aksi");
                }
                $this->assertStringContainsString('data-akun-anda', $html);

                continue;
            }

            $this->assertSame($gate('akun.lihat') ? 1 : 0, $this->aksi($html, 'edit', $t->id), "edit {$t->name}");
            $this->assertSame(! $nonaktif && $gate('akun.nonaktifkan') ? 1 : 0, $this->aksi($html, 'nonaktifkan', $t->id), "nonaktifkan {$t->name}");
            $this->assertSame($nonaktif && $gate('akun.aktifkan') ? 1 : 0, $this->aksi($html, 'aktifkan', $t->id), "aktifkan {$t->name}");
            $this->assertSame(! $nonaktif && $gate('akun.jadikan-superadmin') ? 1 : 0, $this->aksi($html, 'jadikanSuperadmin', $t->id), "jadikanSuperadmin {$t->name}");
            $this->assertSame($gate('akun.cabut-superadmin') ? 1 : 0, $this->aksi($html, 'cabutSuperadmin', $t->id), "cabutSuperadmin {$t->name}");
        }

        if ($kunci === 'admin') {
            // Invarian L-13b yang harus tetap berlaku di kartu: admin biasa tidak menyentuh akun admin/superadmin dan tidak punya tombol superadmin.
            $this->assertStringNotContainsString('jadikanSuperadmin(', $html);
            $this->assertStringNotContainsString('cabutSuperadmin(', $html);
            $this->assertSame(0, $this->aksi($html, 'edit', $this->adminLain->id));
            $this->assertSame(0, $this->aksi($html, 'edit', $this->superadminLain->id));
            $this->assertSame(0, $this->aksi($html, 'nonaktifkan', $this->superadminLain->id));
            $this->assertSame(1, $this->aksi($html, 'edit', $this->peserta->id));
            $this->assertSame(1, $this->aksi($html, 'nonaktifkan', $this->peserta->id));
            $this->assertStringNotContainsString('Jadikan superadmin</span>', $html);
            $this->assertStringNotContainsString('Cabut superadmin</span>', $html);
        } else {
            $this->assertSame(1, $this->aksi($html, 'jadikanSuperadmin', $this->adminLain->id));
            $this->assertSame(1, $this->aksi($html, 'cabutSuperadmin', $this->superadminLain->id));
            $this->assertSame(1, $this->aksi($html, 'edit', $this->adminLain->id));
            $this->assertStringContainsString('Jadikan superadmin</span>', $html);
            $this->assertStringContainsString('Cabut superadmin</span>', $html);
        }
    }

    public function test_pengguna_komponen_ditolak_bagi_instruktur_peserta_dan_akun_nonaktif(): void
    {
        foreach (['pemilik', 'lain', 'peserta', 'admin_nonaktif', 'superadmin_nonaktif'] as $kunci) {
            $komponen = Livewire::actingAs($this->pelaku($kunci))->test(UserManager::class);
            $komponen->assertForbidden();
            $this->assertStringNotContainsString($this->budi->email, (string) $komponen->html());
        }
    }

    // ------------------------------------------------------------------ Pendaftaran Manual (admin dan superadmin saja)

    #[DataProvider('kodeHalamanAdminSaja')]
    public function test_pendaftaran_manual_kartu_hanya_untuk_admin_dan_superadmin_dan_editor_akses_sekali(string $kunci, int $kode): void
    {
        $respons = $this->buka($kunci, route('admin.enrollments.index'));
        $this->periksaKode($respons, $kode);
        $nilaiNyata = ['Budi Kartu Satu', 'budi.kartu1@example.test', 'Dewi Kartu Tiga', 'dewi.kartu3@example.test', 'Kursus Kartu Milik Lain'];

        if ($kode !== 200) {
            foreach ($nilaiNyata as $nilai) {
                $respons->assertDontSee($nilai);
            }

            return;
        }

        $html = $respons->getContent();
        $this->tanpaIdGanda($html, 'pendaftaran');
        foreach ([...$nilaiNyata, 'Kursus Matriks', 'Citra Kartu Dua', 'Tanpa batas'] as $nilai) {
            $this->assertStringContainsString($nilai, $html, "hilang: $nilai");
        }
        $this->assertSame(3, $this->barisKartu($html), 'tiga pendaftaran = tiga kartu = tiga baris tabel');
        $this->assertSame(3, substr_count($html, 'wire:key="enroll-'));
        $this->assertSame(3, substr_count($html, 'data-enrollment-expiry'));
        $this->assertSame(3, substr_count($html, 'wire:click="startEditExpiry('));
        $this->assertSame(3, substr_count($html, 'wire:click="removeEnrollment('));
        $this->assertSame(3, substr_count($html, '<span class="hidden max-lg:inline text-sm font-medium">Hapus</span>'));
    }

    public function test_pendaftaran_manual_editor_akses_sebaris_tetap_satu_dan_aksi_livewire_sama(): void
    {
        $enrollment = \App\Models\Enrollment::query()->where('user_id', $this->budi->id)->firstOrFail();

        foreach ([$this->admin, $this->superadmin] as $u) {
            $komponen = Livewire::actingAs($u)->test(ManualEnrollment::class)->call('startEditExpiry', $enrollment->id);
            $html = (string) $komponen->html();
            // Tidak ada salinan kedua editor untuk tampilan HP: satu isian, satu Simpan, satu Batal.
            $this->assertSame(1, substr_count($html, 'wire:model="editingExpiryDate"'));
            $this->assertSame(1, substr_count($html, 'wire:click="saveExpiry"'));
            $this->assertSame(1, substr_count($html, 'wire:click="cancelEditExpiry"'));
            $this->assertSame(2, substr_count($html, 'wire:click="startEditExpiry('), 'baris yang sedang diubah tidak lagi menampilkan Ubah');

            $komponen->set('editingExpiryDate', now()->addDays(30)->toDateString())->call('saveExpiry')->assertHasNoErrors();
            $this->assertNotNull($enrollment->fresh()->expires_at, 'aksi Livewire yang sama tetap menyimpan batas akses');
            $enrollment->forceFill(['expires_at' => null])->save();
        }

        foreach (['pemilik', 'lain', 'peserta', 'admin_nonaktif', 'superadmin_nonaktif'] as $kunci) {
            Livewire::actingAs($this->pelaku($kunci))->test(ManualEnrollment::class)->assertForbidden();
        }
    }

    // ------------------------------------------------------------------ Tugas Harian dan Tugas Akhir (per kursus)

    #[DataProvider('kodeHalamanKursus')]
    public function test_tugas_harian_kartu_hanya_data_kursus_yang_boleh_dilihat(string $kunci, int $kode): void
    {
        $respons = $this->buka($kunci, route('admin.courses.edit', ['course' => $this->kursus, 'tab' => 'lesson-submissions']));
        $this->periksaKode($respons, $kode);

        if ($kode !== 200) {
            foreach (['Budi Kartu Satu', 'budi.kartu1@example.test', 'budi-harian-unik.pdf', 'Tugas Harian Kartu A'] as $nilai) {
                $respons->assertDontSee($nilai);
            }

            return;
        }

        $html = $respons->getContent();
        $this->tanpaIdGanda($html, 'tugas harian');
        foreach (['Budi Kartu Satu', 'budi.kartu1@example.test', 'budi-harian-unik', 'Tugas Harian Kartu A', 'Pending'] as $nilai) {
            $this->assertStringContainsString($nilai, $html, "hilang: $nilai");
        }
        // Data kursus B (instruktur lain) TIDAK ada di HTML, bukan sekadar disembunyikan CSS.
        foreach (['Dewi Kartu Tiga', 'dewi.kartu3@example.test', 'dewi-harian-rahasia', 'Tugas Harian Kartu B'] as $nilai) {
            $this->assertStringNotContainsString($nilai, $html, "bocor: $nilai");
        }
        $this->assertSame(1, $this->barisKartu($html));
        $this->assertSame(1, substr_count($html, 'wire:click="downloadFile('.$this->harianBudi->id.')"'));
        $this->assertSame(1, substr_count($html, 'wire:click="openGradingModal('.$this->harianBudi->id.')"'));
        $this->assertSame(0, substr_count($html, 'wire:click="downloadFile('.$this->harianDewi->id.')"') + substr_count($html, 'wire:click="openGradingModal('.$this->harianDewi->id.')"'), 'tidak ada aksi untuk kiriman kursus lain');
    }

    #[DataProvider('kodeHalamanKursus')]
    public function test_tugas_akhir_kartu_hanya_data_kursus_yang_boleh_dilihat(string $kunci, int $kode): void
    {
        foreach ([route('admin.courses.submissions', $this->kursus), route('admin.courses.edit', ['course' => $this->kursus, 'tab' => 'submissions'])] as $url) {
            $respons = $this->buka($kunci, $url);
            $this->periksaKode($respons, $kode);

            if ($kode !== 200) {
                foreach (['Citra Kartu Dua', 'citra.kartu2@example.test', 'akhir-citra-unik'] as $nilai) {
                    $respons->assertDontSee($nilai);
                }

                continue;
            }

            $html = $respons->getContent();
            $this->tanpaIdGanda($html, 'tugas akhir');
            foreach (['Citra Kartu Dua', 'citra.kartu2@example.test', 'akhir-citra-unik', 'Dinilai', '87'] as $nilai) {
                $this->assertStringContainsString($nilai, $html, "hilang: $nilai");
            }
            foreach (['Dewi Kartu Tiga', 'dewi.kartu3@example.test', 'akhir-dewi-rahasia'] as $nilai) {
                $this->assertStringNotContainsString($nilai, $html, "bocor: $nilai");
            }
            $this->assertSame(1, $this->barisKartu($html));
            $this->assertSame(1, substr_count($html, 'wire:click="openGradingModal('.$this->akhirCitra->id.')"'));
            $this->assertSame(0, substr_count($html, 'openGradingModal('.$this->akhirDewi->id.')'));
        }
    }

    public function test_instruktur_pemilik_kursus_lain_melihat_hanya_kiriman_kursusnya_sendiri_dan_admin_melihat_semua(): void
    {
        // Instruktur B (pemilik kursus B): kartu Dewi saja.
        $b = Livewire::actingAs($this->lain)->test(LessonSubmissionManager::class, ['course' => $this->kursusB])->assertOk()
            ->assertSee('Dewi Kartu Tiga')->assertDontSee('Budi Kartu Satu')->assertDontSee('budi-harian-unik');
        $this->assertSame(1, $this->barisKartu((string) $b->html()));

        Livewire::actingAs($this->lain)->test(SubmissionManager::class, ['course' => $this->kursusB])->assertOk()
            ->assertSee('akhir-dewi-rahasia')->assertDontSee('Citra Kartu Dua')->assertDontSee('akhir-citra-unik');

        // Pemilik A ditolak di komponen kursus B (dan sebaliknya), tanpa isi.
        Livewire::actingAs($this->pemilik)->test(LessonSubmissionManager::class, ['course' => $this->kursusB])->assertForbidden();
        Livewire::actingAs($this->pemilik)->test(SubmissionManager::class, ['course' => $this->kursusB])->assertForbidden();
        Livewire::actingAs($this->lain)->test(LessonSubmissionManager::class, ['course' => $this->kursus])->assertForbidden();
        Livewire::actingAs($this->lain)->test(SubmissionManager::class, ['course' => $this->kursus])->assertForbidden();

        // Admin dan superadmin memakai komponen yang sama pada kedua kursus.
        foreach ([$this->admin, $this->superadmin] as $u) {
            Livewire::actingAs($u)->test(LessonSubmissionManager::class, ['course' => $this->kursus])->assertSee('Budi Kartu Satu')->assertDontSee('Dewi Kartu Tiga');
            Livewire::actingAs($u)->test(LessonSubmissionManager::class, ['course' => $this->kursusB])->assertSee('Dewi Kartu Tiga')->assertDontSee('Budi Kartu Satu');
            Livewire::actingAs($u)->test(SubmissionManager::class, ['course' => $this->kursusB])->assertSee('akhir-dewi-rahasia');
        }
    }

    public function test_peserta_dan_akun_nonaktif_ditolak_di_komponen_tugas(): void
    {
        foreach (['peserta', 'admin_nonaktif', 'superadmin_nonaktif'] as $kunci) {
            Livewire::actingAs($this->pelaku($kunci))->test(LessonSubmissionManager::class, ['course' => $this->kursus])->assertForbidden();
            Livewire::actingAs($this->pelaku($kunci))->test(SubmissionManager::class, ['course' => $this->kursus])->assertForbidden();
        }
    }
}
