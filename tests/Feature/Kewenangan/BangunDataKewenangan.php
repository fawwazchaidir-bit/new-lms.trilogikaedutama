<?php

namespace Tests\Feature\Kewenangan;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\Feature\Security\TampersWithLivewireState;

/**
 * L-13a: pembantu tes kewenangan. Lima aktor yang dipakai di seluruh matriks (instruksi L-13 bagian 2):
 * tamu, peserta, instruktur pemilik, instruktur lain, dan admin. Kolom Superadmin dilengkapi di L-13b (superadmin selalu juga
 * memegang peran admin, jadi aktor admin mewakilinya untuk baris yang tidak menyangkut akun).
 */
trait BangunDataKewenangan
{
    use BuildsLmsFixtures;
    use TampersWithLivewireState;

    protected User $peserta;

    protected User $pemilik;

    protected User $lain;

    protected User $admin;

    /** Kursus draf milik $pemilik. */
    protected Course $kursus;

    /** Kunci aktor yang dipakai penyedia data. */
    protected const AKTOR = ['tamu', 'peserta', 'instruktur_pemilik', 'instruktur_lain', 'admin'];

    protected function siapkanAktor(): void
    {
        $this->peserta = $this->makeUser('student');
        $this->pemilik = $this->makeUser('instructor');
        $this->lain = $this->makeUser('instructor');
        $this->admin = $this->makeUser('admin');
        $this->kursus = $this->makeCourse($this->pemilik, ['title' => 'Kursus Matriks', 'slug' => 'kursus-matriks', 'status' => 'draft']);
    }

    protected function aktorUntuk(string $kunci): ?User
    {
        return match ($kunci) {
            'tamu' => null,
            'peserta' => $this->peserta,
            'instruktur_pemilik' => $this->pemilik,
            'instruktur_lain' => $this->lain,
            'admin' => $this->admin,
        };
    }

    /** Ganti pengguna yang sedang bertindak (null = tamu), termasuk bagi komponen Livewire uji yang sudah dimuat. */
    protected function bertindakSebagai(?User $pengguna): static
    {
        $this->app['auth']->forgetGuards();

        if ($pengguna !== null) {
            $this->actingAs($pengguna);
        }

        return $this;
    }

    /** Perubahan peran di tengah sesi: cache izin Spatie harus dibuang supaya hasRole membaca peran terbaru. */
    protected function gantiPeran(User $pengguna, string ...$peran): void
    {
        $pengguna->syncRoles($peran);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $pengguna->unsetRelation('roles');
    }

    /**
     * Kursus dengan SEMUA jenis data yang berantai ke courses (peserta, transaksi segala status, sertifikat, nilai, tugas,
     * kode alumni, kabari-saya, promo terbatas, bundel). Dipakai untuk menguji data tidak tersentuh saat aksi ditolak.
     *
     * @return array{kursus: Course, peserta: User, pelajaran: Lesson, modul: CourseModule}
     */
    protected function kursusKaya(?User $instruktur = null): array
    {
        $kursus = $this->makeCourse($instruktur, ['title' => 'Kursus Kaya', 'slug' => 'kursus-kaya', 'status' => 'published']);
        $peserta = $this->makeUser('student');
        $kuis = $this->makeQuizLesson($kursus, 2);
        $this->makeTest($kursus, 'post_test', 2);
        $this->makeTest($kursus, 'pre_test', 2);

        return ['kursus' => $kursus, 'peserta' => $peserta, 'pelajaran' => $kuis, 'modul' => $kuis->module];
    }

    protected function tambahTransaksi(Course $kursus, User $peserta, string $status): Transaction
    {
        return Transaction::create([
            'user_id' => $peserta->id, 'course_id' => $kursus->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 100000, 'amount' => 100000, 'discount_amount' => 0, 'status' => $status,
        ]);
    }

    protected function tambahSertifikat(Course $kursus, User $peserta): Certificate
    {
        return Certificate::create([
            'user_id' => $peserta->id, 'course_id' => $kursus->id, 'certificate_code' => 'LMS-2026-'.random_int(10000, 99999),
            'uuid' => (string) Str::uuid(), 'status' => 'published', 'issued_at' => now(), 'final_score' => 90, 'grade' => 'Kompeten',
        ]);
    }

    protected function tambahProgres(Lesson $pelajaran, User $pengguna): void
    {
        LessonProgress::create(['user_id' => $pengguna->id, 'lesson_id' => $pelajaran->id, 'is_completed' => true, 'completed_at' => now()]);
    }

    /** Tabel yang tidak ikut dihitung: tidak diubah oleh aksi kewenangan dan dapat berubah sendiri antarpermintaan. */
    private const TABEL_DIABAIKAN = ['migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs'];

    /** Jumlah baris setiap tabel (hanya yang berisi): pembanding "nol efek samping". @return array<string, int> */
    protected function hitungBaris(): array
    {
        $hasil = [];

        foreach (DB::select('SHOW TABLES') as $baris) {
            $tabel = array_values((array) $baris)[0];

            if (in_array($tabel, self::TABEL_DIABAIKAN, true)) {
                continue;
            }

            $jumlah = DB::table($tabel)->count();

            if ($jumlah > 0) {
                $hasil[$tabel] = $jumlah;
            }
        }

        ksort($hasil);

        return $hasil;
    }

    /** JSON snapshot komponen bernama $nama dari HTML halaman (atribut wire:snapshot). */
    protected function ambilSnapshot(string $html, string $nama): string
    {
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $cocok);

        foreach ($cocok[1] as $mentah) {
            $json = html_entity_decode($mentah);
            $snapshot = json_decode($json, true);

            if (($snapshot['memo']['name'] ?? '') === $nama) {
                return $json;
            }
        }

        $this->fail("Snapshot komponen {$nama} tidak ditemukan di halaman.");
    }

    /**
     * Permintaan /livewire/update NYATA (HTTP), dikirim sebagai $pengguna dengan snapshot yang dimuat orang lain. Itulah yang bisa
     * dilakukan klien jahat: snapshot tidak kedaluwarsa dan tidak terikat pengguna.
     */
    protected function kirimLivewire(?User $pengguna, string $snapshot, string $metode, array $parameter = []): TestResponse
    {
        $this->bertindakSebagai($pengguna);

        return $this->postJson('/livewire/update', ['_token' => 'x', 'components' => [[
            'snapshot' => $snapshot,
            'updates' => (object) [],
            'calls' => [['path' => '', 'method' => $metode, 'params' => $parameter]],
        ]]], ['X-Livewire' => 'true']);
    }

    /** Muat halaman sebagai $pemuat dan ambil snapshot komponen $nama (untuk dikirim pengguna lain). */
    protected function snapshotDariHalaman(User $pemuat, string $rute, array $parameter, string $nama): string
    {
        $this->bertindakSebagai($pemuat);
        $html = $this->get(route($rute, $parameter))->assertOk()->getContent();

        return $this->ambilSnapshot($html, $nama);
    }
}
