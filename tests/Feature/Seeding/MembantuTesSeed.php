<?php

namespace Tests\Feature\Seeding;

use Database\Seeders\Support\SeedPasswords;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Pembantu bersama tes seeding. Tes seeding tidak boleh menyimpan kata sandi apa pun sebagai fixture:
 * semua nilai kata sandi di sini dibuat acak saat tes berjalan.
 */
trait MembantuTesSeed
{
    /** Seeder demo yang WAJIB selalu ditemukan otomatis (supaya penemuan yang rusak tidak diam-diam mengecilkan cakupan). */
    protected const SEEDER_DEMO_WAJIB = [
        'DatabaseSeeder', 'UserSeeder', 'CategorySeeder', 'LMSContentSeeder', 'EnrollmentSeeder',
        'SubmissionSeeder', 'LessonProgressSeeder', 'QuizAttemptSeeder', 'CertificateSeeder',
    ];

    /** Pengecualian EKSPLISIT penjaga seeding: migrasi data peran lama, tanpa akun dan tanpa kata sandi. */
    protected const SEEDER_DIKECUALIKAN = ['RoleMigrationSeeder'];

    /** Panggil dari setUp(). */
    protected function bersihkanCatatanKataSandi(): void
    {
        // Kelas pendukung di kode lama belum ada; jangan membuat tes gagal di setUp (biar gagal di tesnya sendiri).
        if (class_exists(SeedPasswords::class)) {
            SeedPasswords::reset();
        }
    }

    /** Panggil dari tearDown(). */
    protected function lupakanCatatanKataSandi(): void
    {
        if (class_exists(SeedPasswords::class)) {
            SeedPasswords::reset();
        }
    }

    /**
     * Jalankan $aksi dan kembalikan RuntimeException yang dilempar (null bila tidak ada).
     * Pengecualian kegagalan PHPUnit ikut turunan RuntimeException, jadi JANGAN memanggil fail() di dalam try/catch
     * RuntimeException: pakai pembantu ini lalu periksa hasilnya.
     */
    protected function tangkapPenolakan(callable $aksi): ?\RuntimeException
    {
        try {
            $aksi();
        } catch (\PHPUnit\Framework\Exception $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return $e;
        }

        return null;
    }

    /**
     * Semua berkas PHP di $akar (bawaan database/seeders), rekursif, dipetakan nama kelas => path.
     * Tidak ada folder yang dilewati: kelas pendukung (trait, kelas final non-Seeder) tersaring oleh seederDemo().
     */
    protected function semuaBerkasSeeder(?string $akar = null): array
    {
        $akar ??= database_path('seeders');
        $hasil = [];
        foreach (File::allFiles($akar) as $berkas) {
            if ($berkas->getExtension() !== 'php') {
                continue;
            }
            $relatif = str_replace('/', '\\', substr($berkas->getRelativePathname(), 0, -4));
            $hasil['Database\\Seeders\\'.$relatif] = $berkas->getPathname();
        }
        ksort($hasil);

        return $hasil;
    }

    /**
     * Seeder yang WAJIB dijaga: SEMUA kelas turunan Seeder di $akar (folder mana pun, termasuk Support/ dan Concerns/),
     * kecuali pengecualian eksplisit. Kelas pendukung yang bukan Seeder tidak ikut karena bukan turunan Seeder.
     *
     * @return list<class-string<Seeder>>
     */
    protected function seederDemo(?string $akar = null): array
    {
        $hasil = [];
        foreach ($this->semuaBerkasSeeder($akar) as $kelas => $path) {
            $relatif = substr($kelas, strlen('Database\\Seeders\\'));
            if (in_array($relatif, self::SEEDER_DIKECUALIKAN, true)) {
                continue;
            }
            if (class_exists($kelas) && is_subclass_of($kelas, Seeder::class)) {
                $hasil[] = $kelas;
            }
        }

        return $hasil;
    }

    /** Apakah baris pertama run() di berkas ini `$this->pastikanSeedAman();` (komentar diabaikan)? */
    protected function menjagaBarisPertama(string $path): bool
    {
        return preg_match(
            '/function\s+run\s*\([^)]*\)\s*(:\s*\w+)?\s*\{\s*\$this->pastikanSeedAman\(\)\s*;/',
            $this->kodeTanpaKomentar($path)
        ) === 1;
    }

    /** Jalankan seeder lewat jalur yang sama dengan db:seed (__invoke dengan container). */
    protected function jalankanSeeder(string|Seeder $seeder): void
    {
        $instans = is_string($seeder) ? $this->app->make($seeder) : $seeder;
        $instans->setContainer($this->app);
        $instans->__invoke();
    }

    /** Jumlah baris semua tabel: dipakai untuk membuktikan "nol baris ditulis". */
    protected function hitungSemuaBaris(): array
    {
        $hasil = [];
        foreach (Schema::getTables() as $tabel) {
            $nama = $tabel['name'];
            $hasil[$nama] = DB::table($nama)->count();
        }
        ksort($hasil);

        return $hasil;
    }

    /**
     * Ambil tabel kata sandi dari keluaran konsol: email => ['peran' => ..., 'sandi' => ...].
     * Baris tabel Symfony berbentuk "| email | peran | kata sandi |".
     */
    protected function bacaTabelKataSandi(string $keluaran): array
    {
        preg_match_all('/^\|\s*(\S+@\S+)\s*\|\s*(\S+)\s*\|\s*(\S+)\s*\|\s*$/m', $keluaran, $cocok, PREG_SET_ORDER);
        $hasil = [];
        foreach ($cocok as $baris) {
            $hasil[$baris[1]] = ['peran' => $baris[2], 'sandi' => $baris[3]];
        }

        return $hasil;
    }

    /** Isi semua berkas di storage/logs digabung (untuk memastikan tidak ada kata sandi/hash yang bocor ke log). */
    protected function isiSemuaLog(): string
    {
        $isi = '';
        foreach (glob(storage_path('logs/*')) ?: [] as $berkas) {
            if (is_file($berkas)) {
                $isi .= (string) file_get_contents($berkas);
            }
        }

        return $isi;
    }

    /** Kode PHP tanpa komentar, supaya pemeriksaan sumber tidak terkecoh penjelasan di komentar. */
    protected function kodeTanpaKomentar(string $path): string
    {
        $kode = '';
        foreach (token_get_all((string) file_get_contents($path)) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $kode .= $token[1];
            } else {
                $kode .= $token;
            }
        }

        return $kode;
    }
}
