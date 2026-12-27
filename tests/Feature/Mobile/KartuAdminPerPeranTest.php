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

        // Telepon dan kota BUKAN kolom tabel mana pun di halaman berkartu; keduanya diisi supaya kartu yang diam-diam menambah data pribadi
        // (mutan M04) terlihat oleh tes data-pribadi di bawah.
        $this->budi = User::factory()->create(['name' => 'Budi Kartu Satu', 'email' => 'budi.kartu1@example.test', 'phone' => '081299990001', 'city' => 'Kota Rahasia Satu']);
        $this->citra = User::factory()->create(['name' => 'Citra Kartu Dua', 'email' => 'citra.kartu2@example.test', 'phone' => '081299990002', 'city' => 'Kota Rahasia Dua']);
        $this->dewi = User::factory()->create(['name' => 'Dewi Kartu Tiga', 'email' => 'dewi.kartu3@example.test', 'phone' => '081299990003', 'city' => 'Kota Rahasia Tiga']);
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

    // ------------------------------------------------------------------ tindak lanjut tinjauan (R1, R2, F3, F7; mutan M04, M05, M13, M14)

    /** Beri nama berawalan sama pada semua akun uji supaya muat di satu halaman Pengguna (paginasi 10 baris), lewat pencarian komponen. */
    private function siapkanTargetPengguna(): void
    {
        $this->admin->update(['name' => 'Admin Aktor Uji Kartu']);
        $this->superadmin->update(['name' => 'Superadmin Aktor Uji Kartu']);
        $this->adminLain->update(['name' => 'Admin Target Uji Kartu']);
        $this->superadminLain->update(['name' => 'Superadmin Target Uji Kartu']);
        $this->peserta->update(['name' => 'Peserta Target Uji Kartu']);
        $this->pemilik->update(['name' => 'Instruktur Target Uji Kartu']);
        $this->nonaktifkanLangsung($this->tanpaPeran->forceFill(['name' => 'Nonaktif Target Uji Kartu']));
    }

    /** HTML Pengguna untuk pelaku (halaman pertama hasil pencarian 'Uji Kartu'). */
    private function htmlPengguna(User $pelaku): string
    {
        return (string) Livewire::actingAs($this->segarkan($pelaku))->test(UserManager::class)->set('search', 'Uji Kartu')->html();
    }

    /** @return list<array{0: string, 1: string}> [peran pelaku, nama halaman] yang berhak melihat kartu itu. */
    public static function halamanBerkartuPerPeran(): array
    {
        return [
            ['admin', 'transaksi'], ['superadmin', 'transaksi'],
            ['admin', 'pengguna'], ['superadmin', 'pengguna'],
            ['admin', 'pendaftaran'], ['superadmin', 'pendaftaran'],
            ['pemilik', 'tugas-harian'], ['admin', 'tugas-harian'], ['superadmin', 'tugas-harian'],
            ['pemilik', 'tugas-akhir'], ['admin', 'tugas-akhir'], ['superadmin', 'tugas-akhir'],
        ];
    }

    /** HTML halaman berkartu untuk pelaku; kursus A (milik 'pemilik') untuk halaman tugas. */
    private function htmlHalaman(string $kunci, string $halaman): string
    {
        if ($halaman === 'pengguna') {
            $this->siapkanTargetPengguna();

            return $this->htmlPengguna($this->pelaku($kunci));
        }

        $url = match ($halaman) {
            'transaksi' => route('admin.transactions.index'),
            'pendaftaran' => route('admin.enrollments.index'),
            'tugas-harian' => route('admin.courses.edit', ['course' => $this->kursus, 'tab' => 'lesson-submissions']),
            'tugas-akhir' => route('admin.courses.submissions', $this->kursus),
        };
        $respons = $this->buka($kunci, $url);
        $respons->assertOk();

        return (string) $respons->getContent();
    }

    /**
     * Mutan M04: kartu hanya menampilkan kolom tabel. Telepon dan kota peserta TIDAK ada di kolom tabel mana pun, jadi tidak boleh ada di HTML
     * peran mana pun (kartu = baris tabel yang sama; data yang disembunyikan CSS tetap ada di DOM, catatan keras L-13).
     */
    #[DataProvider('halamanBerkartuPerPeran')]
    public function test_kartu_tidak_memuat_telepon_atau_kota_peserta_untuk_peran_mana_pun(string $kunci, string $halaman): void
    {
        $html = $this->htmlHalaman($kunci, $halaman);

        foreach (['081299990001', '081299990002', '081299990003', 'Kota Rahasia Satu', 'Kota Rahasia Dua', 'Kota Rahasia Tiga'] as $nilai) {
            $this->assertStringNotContainsString($nilai, $html, "$halaman/$kunci: data pribadi di luar kolom tabel bocor ke HTML: $nilai");
        }
    }

    /**
     * Mutan M05: aksi Livewire memakai kueri yang sama dengan tabel (ter-scope ke kursus): id kiriman kursus LAIN dikirim langsung oleh klien
     * (bukan lewat tombol) tidak membuka modal nilai dan tidak mengunduh berkas. Kontrol positif: kiriman kursus sendiri berfungsi.
     */
    public function test_aksi_pada_id_kiriman_kursus_lain_ditolak_dan_pada_kursus_sendiri_berfungsi(): void
    {
        Storage::disk('local')->put('lesson_task_submissions/budi-harian-unik.pdf', 'isi budi');
        Storage::disk('local')->put('lesson_task_submissions/dewi-harian-rahasia.pdf', 'isi dewi rahasia');

        // Instruktur pemilik kursus A mengirim id kiriman kursus B.
        $harian = Livewire::actingAs($this->pemilik)->test(LessonSubmissionManager::class, ['course' => $this->kursus]);
        $harian->call('openGradingModal', $this->harianDewi->id)->assertSet('showGradingModal', false)->assertSet('gradingSubmissionId', null);
        $harian->call('downloadFile', $this->harianDewi->id)->assertNoFileDownloaded();

        $akhir = Livewire::actingAs($this->pemilik)->test(SubmissionManager::class, ['course' => $this->kursus]);
        $akhir->call('openGradingModal', $this->akhirDewi->id)->assertSet('showGradingModal', false)->assertSet('gradingSubmissionId', null);

        // Admin pun terikat pada kursus komponennya (kueri yang sama dengan tabel): id kursus lain tetap ditolak.
        $adminHarian = Livewire::actingAs($this->admin)->test(LessonSubmissionManager::class, ['course' => $this->kursus]);
        $adminHarian->call('openGradingModal', $this->harianDewi->id)->assertSet('showGradingModal', false);
        $adminHarian->call('downloadFile', $this->harianDewi->id)->assertNoFileDownloaded();

        // Kontrol positif: kiriman kursus sendiri.
        $harian->call('openGradingModal', $this->harianBudi->id)->assertSet('showGradingModal', true)->assertSet('gradingSubmissionId', $this->harianBudi->id);
        $harian->call('downloadFile', $this->harianBudi->id)->assertFileDownloaded('budi-harian-unik.pdf');
        $akhir->call('openGradingModal', $this->akhirCitra->id)->assertSet('showGradingModal', true)->assertSet('gradingSubmissionId', $this->akhirCitra->id);
    }

    /** Mutan M13: data inti kartu Transaksi: kursus (Item) dan tanggal ikut ada, bukan hanya kode, nama, jumlah, dan status. */
    public function test_transaksi_kartu_memuat_item_dan_tanggal_di_samping_data_inti_lain(): void
    {
        $this->trxPending->forceFill(['created_at' => '2026-03-05 03:00:00'])->saveQuietly(); // 10:00 WIB
        $this->trxPaid->forceFill(['created_at' => '2026-04-17 16:30:00'])->saveQuietly(); // 23:30 WIB

        foreach (['admin', 'superadmin'] as $kunci) {
            $html = $this->htmlHalaman($kunci, 'transaksi');
            foreach (['Kursus Matriks', 'Kursus Kartu Milik Lain', '05 Mar 2026', '10:00', '17 Apr 2026', '23:30'] as $nilai) {
                $this->assertStringContainsString($nilai, $html, "$kunci: kolom Item/Tanggal hilang dari kartu transaksi: $nilai");
            }
        }
    }

    /** Mutan M14: data inti kartu Pengguna (nama, email, peran, tanggal bergabung) untuk setiap akun di halaman; tombolnya diuji terpisah. */
    #[DataProvider('pelakuPengguna')]
    public function test_pengguna_kartu_memuat_nama_email_peran_dan_tanggal_bergabung_setiap_akun(string $kunci): void
    {
        $this->siapkanTargetPengguna();
        $this->peserta->forceFill(['created_at' => '2025-11-09 08:00:00'])->saveQuietly();
        $html = $this->htmlPengguna($this->pelaku($kunci));

        $peran = [
            $this->admin->id => 'Admin', $this->superadmin->id => 'Superadmin', $this->adminLain->id => 'Admin', $this->superadminLain->id => 'Superadmin',
            $this->peserta->id => 'Peserta', $this->pemilik->id => 'Instruktur', $this->tanpaPeran->id => 'Peserta',
        ];
        foreach (User::query()->where('name', 'like', '%Uji Kartu%')->get() as $akun) {
            $this->assertStringContainsString('data-akun-baris="'.$akun->id.'"', $html);
            $this->assertStringContainsString($akun->name, $html, "nama {$akun->name}");
            $this->assertStringContainsString($akun->email, $html, "email {$akun->name}");
            $this->assertStringContainsString($akun->created_at->format('d M Y'), $html, "tanggal bergabung {$akun->name}");
            $this->assertMatchesRegularExpression('/data-peran="[a-z]+">(?:(?!<\/span>).)*\s'.$peran[$akun->id].'\s*<\/span>/s', $html, "peran {$akun->name}");
        }
        $this->assertStringContainsString('09 Nov 2025', $html);
        $this->assertStringContainsString('data-status-akun="nonaktif"', $html);
    }

    /** Teks yang dilihat pengguna: seperti textContent, tanpa indikator `wire:loading` (tersembunyi sampai ada permintaan; mis. "Loading..."). */
    private function teksTampak(\DOMNode $simpul): string
    {
        $hasil = '';
        foreach ($simpul->childNodes as $anak) {
            if ($anak instanceof \DOMElement) {
                $indikator = false;
                foreach ($anak->attributes as $atribut) {
                    if (str_starts_with($atribut->name, 'wire:loading') && ! preg_match('/^wire:loading\.(remove|attr|class|disabled)/', $atribut->name)) {
                        $indikator = true;
                    }
                }
                if ($indikator) {
                    continue;
                }
            }
            $hasil .= $anak instanceof \DOMText ? $anak->textContent : $this->teksTampak($anak);
        }

        return $hasil;
    }

    /**
     * Tinjauan R1/F1/F2 (label dalam nama, WCAG 2.5.3): pada HTML sungguhan setiap tombol/tautan ber-aria-label yang punya teks (tampak di HP)
     * memuat teks itu di dalam nama aksesibelnya.
     */
    #[DataProvider('halamanBerkartuPerPeran')]
    public function test_nama_aksesibel_tombol_kartu_memuat_teks_yang_tampak(string $kunci, string $halaman): void
    {
        // Kursus B juga diperiksa untuk halaman tugas (admin melihat keduanya): nama berkas yang berbeda.
        $htmlSemua = [$this->htmlHalaman($kunci, $halaman)];
        if (in_array($halaman, ['tugas-harian', 'tugas-akhir'], true) && $kunci !== 'pemilik') {
            $url = $halaman === 'tugas-harian'
                ? route('admin.courses.edit', ['course' => $this->kursusB, 'tab' => 'lesson-submissions'])
                : route('admin.courses.submissions', $this->kursusB);
            $htmlSemua[] = (string) $this->buka($kunci, $url)->getContent();
        }

        $diperiksa = 0;
        foreach ($htmlSemua as $html) {
            $dom = new \DOMDocument;
            @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
            foreach ((new \DOMXPath($dom))->query('//tr//button[@aria-label]|//tr//a[@aria-label]') as $el) {
                $teks = trim((string) preg_replace('/\s+/u', ' ', $this->teksTampak($el)));
                if ($teks === '') {
                    continue; // tombol ikon tanpa teks: namanya hanya aria-label
                }
                $diperiksa++;
                $this->assertStringContainsStringIgnoringCase($teks, $el->getAttribute('aria-label'), "$halaman/$kunci: nama aksesibel tidak memuat teks tampak \"$teks\"");
            }
        }
        $this->assertGreaterThan(0, $diperiksa, "$halaman/$kunci: tidak ada tombol bernama teks yang diperiksa");
    }

    public function test_nama_aksesibel_aksi_superadmin_dan_sinkron_memuat_label_yang_tampak(): void
    {
        $this->siapkanTargetPengguna();
        $html = $this->htmlPengguna($this->superadmin);
        $this->assertStringContainsString('aria-label="Jadikan superadmin: Admin Target Uji Kartu"', $html);
        $this->assertStringNotContainsString('aria-label="Jadikan Admin Target Uji Kartu superadmin"', $html);

        $trx = $this->htmlHalaman('admin', 'transaksi');
        $this->assertStringContainsString('aria-label="Sinkron Midtrans TRX-KARTU-PEND1"', $trx);
        $this->assertStringContainsString('>Sinkron</span>', $trx);

        // Nama berkas yang tampak (dipotong 20 huruf) adalah awal nama aksesibel tombol unduh, nama siswa menyusul.
        $this->harianBudi->forceFill(['file_name' => 'laporan-praktikum-minggu-ketiga.pdf'])->save();
        $harian = $this->htmlHalaman('pemilik', 'tugas-harian');
        $this->assertSame('laporan-praktikum-mi...', \Illuminate\Support\Str::limit('laporan-praktikum-minggu-ketiga.pdf', 20));
        $this->assertStringContainsString('aria-label="laporan-praktikum-mi..., unduh berkas tugas Budi Kartu Satu"', $harian);
        $this->assertMatchesRegularExpression('/\n\s+laporan-praktikum-mi\.\.\.\s*\n\s*<\/button>/', $harian);
    }

    /** F3 (tinjauan kualitas HP): kartu akun nonaktif di HP tidak dipudarkan (tombol Aktifkan kembali tetap berkontras penuh); desktop tetap opacity-60. */
    #[DataProvider('pelakuPengguna')]
    public function test_kartu_akun_nonaktif_abu_dan_tidak_dipudarkan_di_hp_sedangkan_akun_aktif_putih(string $kunci): void
    {
        $this->siapkanTargetPengguna();
        $html = $this->htmlPengguna($this->pelaku($kunci));

        preg_match('/<tr\b[^>]*data-akun-baris="'.$this->tanpaPeran->id.'"[^>]*>/', $html, $nonaktif);
        preg_match('/<tr\b[^>]*data-akun-baris="'.$this->peserta->id.'"[^>]*>/', $html, $aktif);
        $this->assertNotEmpty($nonaktif);
        $this->assertNotEmpty($aktif);

        $this->assertStringContainsString('opacity-60', $nonaktif[0], 'desktop: baris nonaktif tetap dipudarkan');
        $this->assertStringContainsString('max-lg:opacity-100', $nonaktif[0], 'HP: tidak dipudarkan');
        $this->assertStringContainsString('max-lg:bg-gray-50', $nonaktif[0]);
        $this->assertStringNotContainsString('max-lg:bg-white', $nonaktif[0]);

        $this->assertStringNotContainsString('opacity-60', $aktif[0]);
        $this->assertStringContainsString('max-lg:bg-white', $aktif[0]);
        $this->assertStringNotContainsString('max-lg:bg-gray-50', $aktif[0]);
        // Peran yang berhak menonaktifkan/mengaktifkan kembali tetap menerima tombolnya (tidak berubah oleh perubahan gaya).
        $this->assertSame(1, $this->aksi($html, 'aktifkan', $this->tanpaPeran->id));
    }

    /**
     * F7 (tinjauan): tautan Kurikulum di kolom pertama daftar Kursus (kolom Aksi 3,9 lebar layar jauhnya di HP). Tautan yang sama dengan kolom Aksi,
     * jadi siapa yang melihat kursus itu (instruktur: kursus miliknya; admin: semua) melihatnya, dan tidak ada tautan untuk kursus orang lain.
     */
    public function test_daftar_kursus_tautan_kurikulum_kolom_pertama_mengikuti_kursus_yang_boleh_dilihat(): void
    {
        $linkA = route('admin.courses.curriculum', $this->kursus->id);
        $linkB = route('admin.courses.curriculum', $this->kursusB->id);

        $pemilik = $this->buka('pemilik', route('admin.courses.index'))->assertOk();
        $html = (string) $pemilik->getContent();
        $this->assertSame(2, substr_count($html, 'href="'.$linkA.'"'), 'kolom Aksi + kolom pertama');
        $this->assertSame(1, substr_count($html, 'aria-label="Kurikulum: Kursus Matriks"'));
        $this->assertStringContainsString('hidden max-lg:inline-flex max-lg:items-center max-lg:min-h-11', $html);
        $pemilik->assertDontSee('Kursus Kartu Milik Lain');
        $this->assertStringNotContainsString($linkB, $html, 'tidak ada tautan kurikulum untuk kursus instruktur lain');

        foreach (['admin', 'superadmin'] as $kunci) {
            $html = (string) $this->buka($kunci, route('admin.courses.index'))->assertOk()->getContent();
            foreach ([$linkA, $linkB] as $link) {
                $this->assertSame(2, substr_count($html, 'href="'.$link.'"'), "$kunci: $link");
            }
        }
    }
}
