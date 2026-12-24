<?php

namespace Tests\Feature\Kewenangan;

use App\Livewire\Admin\CourseManager;
use App\Models\Bundle;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\PromoCode;
use App\Support\HapusKursusAman;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-13a (instruksi L-13 butir 3.4 dan 5.2): admin menghapus kursus HANYA bila aman, di dalam transaksi DB, dengan pesan resmi.
 *
 * Instruksi mewajibkan tiga penghalang (transaksi status apa pun, enrollment, sertifikat). Usulan N1 menambah keterkaitan yang
 * terukur berbahaya bila ikut terhapus (kode promo terbatas-kursus menjadi berlaku untuk SEMUA kursus, bundel kehilangan anggota,
 * nilai/tugas/kode alumni peserta yang enrollment-nya sudah dihapus admin). Percobaan dan progres staf (pratinjau) sengaja bukan
 * penghalang.
 */
class HapusKursusAmanTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKewenangan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->siapkanAktor();
    }

    /** Kursus terbit milik pemilik dengan thumbnail yang benar-benar ada di disk. */
    private function kursusBerThumbnail(): Course
    {
        $kursus = $this->makeCourse($this->pemilik, ['title' => 'Kursus Berisi', 'slug' => 'kursus-berisi', 'thumbnail' => 'thumbnails/berisi.jpg']);
        Storage::disk('public')->put('thumbnails/berisi.jpg', 'ISI');

        return $kursus;
    }

    private function hapusSebagaiAdmin(Course $kursus)
    {
        return Livewire::actingAs($this->admin)->test(CourseManager::class)->call('delete', $kursus->id);
    }

    private function tambahKeterkaitan(string $jenis, Course $kursus): void
    {
        $peserta = $this->peserta;
        $sekarang = now();

        match ($jenis) {
            'transaksi pending' => $this->tambahTransaksi($kursus, $peserta, 'pending'),
            'transaksi paid' => $this->tambahTransaksi($kursus, $peserta, 'paid'),
            'transaksi success' => $this->tambahTransaksi($kursus, $peserta, 'success'),
            'transaksi expired' => $this->tambahTransaksi($kursus, $peserta, 'expired'),
            'transaksi failed' => $this->tambahTransaksi($kursus, $peserta, 'failed'),
            'transaksi cancelled' => $this->tambahTransaksi($kursus, $peserta, 'cancelled'),
            'enrollment active' => $this->enroll($peserta, $kursus, 'active'),
            'enrollment completed' => $this->enroll($peserta, $kursus, 'completed'),
            'enrollment cancelled' => $this->enroll($peserta, $kursus, 'cancelled'),
            'sertifikat' => $this->tambahSertifikat($kursus, $peserta),
            'promo terbatas kursus' => $this->tambahPromoTerbatas($kursus),
            'bundel' => $this->tambahBundel($kursus),
            'nilai kursus' => DB::table('course_grades')->insert(['user_id' => $peserta->id, 'course_id' => $kursus->id, 'created_at' => $sekarang, 'updated_at' => $sekarang]),
            'tugas akhir' => DB::table('submissions')->insert([
                'user_id' => $peserta->id, 'course_id' => $kursus->id, 'file_path' => 'submissions/a.pdf', 'file_name' => 'a.pdf',
                'created_at' => $sekarang, 'updated_at' => $sekarang,
            ]),
            'tugas pelajaran' => $this->tambahTugasPelajaran($kursus),
            'kode alumni' => DB::table('alumni_codes')->insert([
                'user_id' => $peserta->id, 'course_id' => $kursus->id, 'code' => 'ALUMNI-'.random_int(1000, 9999), 'percent' => 10,
                'expires_at' => $sekarang->copy()->addDays(30), 'created_at' => $sekarang, 'updated_at' => $sekarang,
            ]),
            'kabari saya' => DB::table('lead_requests')->insert([
                'type' => 'kabari_saya', 'user_id' => $peserta->id, 'course_id' => $kursus->id, 'name' => 'Peserta', 'email' => 'p@example.test',
                'requested_at' => $sekarang, 'created_at' => $sekarang, 'updated_at' => $sekarang,
            ]),
        };
    }

    private function tambahPromoTerbatas(Course $kursus): PromoCode
    {
        $promo = PromoCode::create(['code' => 'HANYAINI', 'slug' => 'hanyaini', 'name' => 'Hanya kursus ini', 'value' => 10, 'is_percentage' => true, 'is_active' => true, 'created_by' => $this->admin->id]);
        $promo->courses()->attach($kursus->id);

        return $promo;
    }

    private function tambahBundel(Course $kursus): void
    {
        $bundel = Bundle::create(['title' => 'Paket', 'slug' => 'paket', 'description' => 'Deskripsi paket yang cukup panjang', 'price' => 1, 'is_active' => true]);
        $bundel->courses()->sync([$kursus->id, $this->makeCourse()->id]);
    }

    private function tambahTugasPelajaran(Course $kursus): void
    {
        $modul = CourseModule::factory()->create(['course_id' => $kursus->id, 'title' => 'Modul Tugas']);
        $tugas = Lesson::factory()->create(['module_id' => $modul->id, 'type' => 'task', 'content' => 'Kerjakan', 'order' => 1]);
        DB::table('lesson_task_submissions')->insert([
            'user_id' => $this->peserta->id, 'lesson_id' => $tugas->id, 'file_path' => 'tugas/a.pdf', 'file_name' => 'a.pdf',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ------------------------------------------------------------------ berhasil

    public function test_admin_menghapus_kursus_kosong_berhasil_dan_berkasnya_ikut_dibersihkan(): void
    {
        $kursus = $this->kursusBerThumbnail();
        Storage::disk('public')->put("program/{$kursus->id}/flyer/a.webp", 'WEBP');
        Storage::disk('public')->put("program/{$kursus->id}/foto.jpg", 'FOTO');
        Storage::disk('public')->put('program/999/flyer/lain.webp', 'KURSUS-LAIN');
        Cache::put('featured_courses', ['basi'], 600);

        $this->hapusSebagaiAdmin($kursus)->assertOk();

        $this->assertFalse(Course::whereKey($kursus->id)->exists());
        Storage::disk('public')->assertMissing('thumbnails/berisi.jpg');
        Storage::disk('public')->assertMissing("program/{$kursus->id}/flyer/a.webp");
        Storage::disk('public')->assertMissing("program/{$kursus->id}/foto.jpg");
        Storage::disk('public')->assertExists('program/999/flyer/lain.webp');
        $this->assertNull(Cache::get('featured_courses'), 'cache kursus unggulan dibuang');
    }

    public function test_kursus_berisi_modul_dan_post_test_tanpa_peserta_tetap_bisa_dihapus(): void
    {
        $kursus = $this->kursusBerThumbnail();
        $this->makeQuizLesson($kursus, 2);
        $this->makeTest($kursus, 'post_test', 2);
        $this->makeTest($kursus, 'pre_test', 2);

        $this->hapusSebagaiAdmin($kursus)->assertOk();

        $this->assertFalse(Course::whereKey($kursus->id)->exists());
        $this->assertSame(0, DB::table('course_modules')->where('course_id', $kursus->id)->count());
        $this->assertSame(0, DB::table('post_tests')->where('course_id', $kursus->id)->count());
    }

    public function test_percobaan_dan_progres_staf_dari_pratinjau_bukan_penghalang(): void
    {
        // Admin dan instruktur membuat baris percobaan/progres atas nama staf saat pratinjau; kursus yang pernah dicoba admin tetap bisa dihapus.
        $kursus = $this->kursusBerThumbnail();
        $kuis = $this->makeQuizLesson($kursus, 1);
        $postTest = $this->makeTest($kursus, 'post_test', 1);
        $this->tambahProgres($kuis, $this->admin);
        DB::table('post_test_attempts')->insert([
            'user_id' => $this->admin->id, 'post_test_id' => $postTest->id, 'started_at' => now(), 'completed_at' => now(), 'score' => 80,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->hapusSebagaiAdmin($kursus)->assertOk();

        $this->assertFalse(Course::whereKey($kursus->id)->exists());
    }

    public function test_hapus_dengan_thumbnail_url_penuh_dari_data_lama_tidak_menyentuh_disk_dan_tidak_galat(): void
    {
        $kursus = $this->makeCourse($this->pemilik, ['thumbnail' => 'https://contoh.test/gambar.jpg']);
        Storage::disk('public')->put('thumbnails/lain.jpg', 'LAIN');

        $this->hapusSebagaiAdmin($kursus)->assertOk();

        $this->assertFalse(Course::whereKey($kursus->id)->exists());
        Storage::disk('public')->assertExists('thumbnails/lain.jpg');
    }

    public function test_id_kursus_yang_tidak_ada_hanya_toast_bagi_admin_dan_hapus_aman_pada_id_hilang_tidak_melakukan_apa_pun(): void
    {
        // Dulu 404 (modal galat Livewire pada klik ganda); kini toast. Non-admin tetap 403 (PerbaikanTinjauanKewenanganTest).
        $komponen = Livewire::actingAs($this->admin)->test(CourseManager::class);

        $this->assertSame(200, $this->statusOf(fn () => $komponen->call('delete', 987654)));
        $komponen->assertDispatched('toast', type: 'error');
        $this->assertNull(HapusKursusAman::hapus(987654));
    }

    // ------------------------------------------------------------------ ditolak, data utuh

    /** @return array<string, array{0: string, 1: string}> jenis keterkaitan, nama konstanta pesan */
    public static function penghalang(): array
    {
        $kasus = [];

        foreach (['pending', 'paid', 'success', 'expired', 'failed', 'cancelled'] as $status) {
            $kasus["transaksi {$status}"] = ["transaksi {$status}", 'PESAN_PESERTA'];
        }
        foreach (['active', 'completed', 'cancelled'] as $status) {
            $kasus["enrollment {$status}"] = ["enrollment {$status}", 'PESAN_PESERTA'];
        }
        $kasus['sertifikat'] = ['sertifikat', 'PESAN_PESERTA'];

        foreach (['promo terbatas kursus', 'bundel', 'nilai kursus', 'tugas akhir', 'tugas pelajaran', 'kode alumni', 'kabari saya'] as $jenis) {
            $kasus[$jenis] = [$jenis, 'PESAN_TERHUBUNG'];
        }

        return $kasus;
    }

    #[DataProvider('penghalang')]
    public function test_kursus_dengan_penghalang_ditolak_dengan_pesan_resmi_dan_data_utuh(string $jenis, string $konstanta): void
    {
        $kursus = $this->kursusBerThumbnail();
        $this->makeQuizLesson($kursus, 1);
        $this->tambahKeterkaitan($jenis, $kursus);
        $sebelum = $this->hitungBaris();
        $pesan = constant(HapusKursusAman::class.'::'.$konstanta);

        $this->hapusSebagaiAdmin($kursus)
            ->assertDispatched('toast', fn (string $event, array $params) => $params['type'] === 'error' && $params['message'] === $pesan)
            ->assertSessionMissing('success');

        $this->assertTrue(Course::whereKey($kursus->id)->exists(), "kursus dengan {$jenis} tidak boleh terhapus");
        $this->assertSame($sebelum, $this->hitungBaris(), 'tidak ada baris di tabel mana pun yang berubah');
        Storage::disk('public')->assertExists('thumbnails/berisi.jpg');
    }

    public function test_promo_terbatas_kursus_tidak_berubah_menjadi_promo_global_saat_hapus_ditolak(): void
    {
        $kursus = $this->kursusBerThumbnail();
        $promo = $this->tambahPromoTerbatas($kursus);

        $this->hapusSebagaiAdmin($kursus)->assertDispatched('toast');

        $this->assertSame(1, $promo->courses()->count(), 'promo tetap terbatas pada kursus ini, tidak menjadi berlaku untuk semua kursus');
    }

    public function test_pesan_resmi_persis_sesuai_instruksi(): void
    {
        $this->assertSame(
            'Kursus ini sudah punya peserta atau transaksi, sehingga tidak dapat dihapus. Ubah status menjadi Draft untuk menyembunyikannya.',
            HapusKursusAman::PESAN_PESERTA
        );
        $this->assertStringEndsWith('sehingga tidak dapat dihapus. Ubah status menjadi Draft untuk menyembunyikannya.', HapusKursusAman::PESAN_TERHUBUNG);
    }

    public function test_pesan_penolakan_tidak_membocorkan_angka_atau_nama(): void
    {
        $kursus = $this->kursusBerThumbnail();
        $this->tambahKeterkaitan('transaksi expired', $kursus);
        $this->tambahKeterkaitan('kode alumni', $kursus);

        foreach ([HapusKursusAman::PESAN_PESERTA, HapusKursusAman::PESAN_TERHUBUNG] as $pesan) {
            $this->assertDoesNotMatchRegularExpression('/\d/', $pesan);
            $this->assertStringNotContainsString($kursus->title, $pesan);
            $this->assertStringNotContainsString($this->peserta->email, $pesan);
        }
    }

    // ------------------------------------------------------------------ transaksi, rollback, kunci

    public function test_galat_sesudah_baris_terhapus_membatalkan_semuanya_baris_dan_thumbnail_utuh(): void
    {
        $kursus = $this->kursusBerThumbnail();
        $this->makeQuizLesson($kursus, 2);
        $this->makeTest($kursus, 'post_test', 2);
        $sebelum = $this->hitungBaris();

        // Pendengar yang melempar SESUDAH DELETE dieksekusi (dan cascade jalan): hanya transaksi DB yang bisa membatalkannya.
        // Kunci cache diisi dulu: pendengar `deleted` bawaan Course mengembalikan hasil Cache::forget(), dan hasil false (kunci tidak
        // ada) menghentikan pendengar sesudahnya, sehingga pendengar uji ini tidak akan dijalankan.
        Cache::put('featured_courses', ['basi'], 600);
        Event::listen('eloquent.deleted: '.Course::class, fn () => throw new \DomainException('galat sesudah hapus'));

        try {
            HapusKursusAman::hapus($kursus->id);
            $this->fail('galat harus sampai ke pemanggil');
        } catch (\DomainException) {
            // yang diharapkan
        }

        $this->assertTrue(Course::whereKey($kursus->id)->exists(), 'baris kursus kembali (rollback)');
        $this->assertSame($sebelum, $this->hitungBaris(), 'cascade ikut dibatalkan: modul, soal, dan Post-Test utuh');
        Storage::disk('public')->assertExists('thumbnails/berisi.jpg');
    }

    public function test_baris_kursus_dikunci_sebelum_penghalang_dihitung(): void
    {
        $kursus = $this->kursusBerThumbnail();
        $sql = [];
        DB::listen(function ($kueri) use (&$sql) {
            $sql[] = strtolower($kueri->sql);
        });

        HapusKursusAman::hapus($kursus->id);

        $kunci = collect($sql)->search(fn ($s) => str_contains($s, 'from `courses`') && str_contains($s, 'for update'));
        $hitungan = collect($sql)->search(fn ($s) => str_contains($s, 'from `transactions`'));
        $this->assertNotFalse($kunci, 'ada SELECT ... FOR UPDATE pada courses');
        $this->assertNotFalse($hitungan);
        $this->assertLessThan($hitungan, $kunci, 'baris dikunci SEBELUM transaksi/enrollment/sertifikat dihitung');
    }

    // ------------------------------------------------------------------ kewenangan

    public function test_instruktur_pemilik_dan_instruktur_lain_tidak_bisa_menghapus_403_tanpa_efek_samping(): void
    {
        $kursus = $this->kursusBerThumbnail();
        $sebelum = $this->hitungBaris();

        foreach ([$this->pemilik, $this->lain, $this->peserta] as $pelaku) {
            $komponen = Livewire::actingAs($this->admin)->test(CourseManager::class);
            $this->bertindakSebagai($pelaku);
            $this->assertSame(403, $this->statusOf(fn () => $komponen->call('delete', $kursus->id)));
        }

        $this->assertTrue(Course::whereKey($kursus->id)->exists());
        $this->assertSame($sebelum, $this->hitungBaris());
        Storage::disk('public')->assertExists('thumbnails/berisi.jpg');
    }

    public function test_instruktur_tidak_bisa_menebak_id_kursus_lewat_beda_403_dan_404(): void
    {
        // Id yang tidak ada dan id yang ada sama-sama 403 bagi non-admin (peran diperiksa sebelum baris dicari). Komponen baru per
        // panggilan: sesudah 403, komponen uji Livewire tidak bisa dirangkai lagi.
        foreach ([987654, $this->kursus->id] as $id) {
            $komponen = Livewire::actingAs($this->admin)->test(CourseManager::class);
            $this->bertindakSebagai($this->pemilik);
            $this->assertSame(403, $this->statusOf(fn () => $komponen->call('delete', $id)));
        }
    }

    // ------------------------------------------------------------------ penjaga: tabel baru wajib diklasifikasi

    public function test_setiap_tabel_dengan_fk_ke_courses_terklasifikasi(): void
    {
        $terklasifikasi = array_merge(
            HapusKursusAman::PENGHALANG_PESERTA,
            HapusKursusAman::PENGHALANG_TERHUBUNG,
            HapusKursusAman::ISI_KURSUS,
            HapusKursusAman::DIABAIKAN,
        );

        $tabelDenganFk = collect(DB::select(
            "select distinct table_name as nama from information_schema.key_column_usage where table_schema = database() and referenced_table_name = 'courses'"
        ))->pluck('nama')->map(fn ($n) => strtolower($n))->sort()->values()->all();

        $this->assertNotEmpty($tabelDenganFk);
        $this->assertSame(
            [],
            array_values(array_diff($tabelDenganFk, $terklasifikasi)),
            'Tabel baru dengan FK ke courses wajib dipilih di HapusKursusAman (penghalang, isi kursus, atau diabaikan): menghapus kursus ikut membuangnya.'
        );
    }

    public function test_setiap_tabel_di_daftar_klasifikasi_ada_dan_punya_kolom_course_id(): void
    {
        foreach ([
            ...HapusKursusAman::PENGHALANG_PESERTA,
            ...HapusKursusAman::PENGHALANG_TERHUBUNG,
            ...HapusKursusAman::ISI_KURSUS,
            ...HapusKursusAman::DIABAIKAN,
        ] as $tabel) {
            $this->assertTrue(Schema::hasTable($tabel), "tabel {$tabel} ada");
            $this->assertTrue(Schema::hasColumn($tabel, 'course_id'), "tabel {$tabel} punya course_id");
        }

        $this->assertSame([], array_values(array_intersect(HapusKursusAman::PENGHALANG_PESERTA, HapusKursusAman::ISI_KURSUS)));
    }

    public function test_instruksi_tiga_penghalang_wajib_tetap_ada(): void
    {
        $this->assertEqualsCanonicalizing(['transactions', 'enrollments', 'certificates'], HapusKursusAman::PENGHALANG_PESERTA);
    }
}
