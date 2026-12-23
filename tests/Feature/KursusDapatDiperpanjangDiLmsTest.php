<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Support\AccessRenewal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\Feature\Security\PostsWebEnroll;
use Tests\TestCase;

/**
 * L-9 (instruksi resmi 3.1 dan 5 butir 2): SATU syarat "dapat diperpanjang di LMS" untuk semua tempat yang menampilkan atau memproses
 * perpanjangan, dan pembantu teks/tautan admin yang dipakai bersama.
 *
 *  - Course::renewableInLms(): kursus terbit DAN price > 0 DAN access_duration_days > 0 (matriks lengkap di bawah);
 *  - AccessRenewal::offer(): menggandengkan syarat itu dengan Enrollment::canRenew() yang sudah ada (kapan boleh): null (tidak ada tawaran),
 *    'renew' (tombol Perpanjang Akses), atau 'admin' (teks + tautan hubungi admin);
 *  - AccessRenewal::adminMessage(): kalimat resmi "Masa akses Anda berakhir {tanggal}. Hubungi admin untuk perpanjangan." (hari kalender WIB);
 *  - AccessRenewal::adminUrl(): tautan WhatsApp admin lewat ProgramContent::whatsappUrl; tersembunyi (null) bila ADMIN_WHATSAPP kosong;
 *    pesan terisi hanya memuat judul kursus, tidak ada data pribadi peserta;
 *  - AccessRenewal::landingUrl(): halaman program bila terbit, selain itu dasbor (halaman program kursus draf 404).
 *
 * Aman untuk MariaDB dan MySQL 8: tidak ada array asosiatif dari kolom json yang dibandingkan; tanggal dibaca sebagai objek atau teks.
 */
class KursusDapatDiperpanjangDiLmsTest extends TestCase
{
    use BuildsLmsFixtures;
    use PostsWebEnroll;
    use RefreshDatabase;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::WEB_NOW);
        config(['program_pages.admin_whatsapp' => '6281200000000', 'checkout.renewal_window_days' => 30]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        \Illuminate\Pagination\Paginator::defaultView('pagination::tailwind');
        \Illuminate\Pagination\Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    private function kursus(array $attributes = []): Course
    {
        $n = ++$this->urut;

        return $this->makeCourse(null, array_merge(['title' => 'Kelas Syarat '.$n, 'slug' => 'kelas-syarat-'.$n, 'price' => 299000, 'access_duration_days' => 365], $attributes))->fresh();
    }

    /** Kursus tanpa basis data: hanya tiga atribut yang dibaca syarat. */
    private function tanpaDb(mixed $status, mixed $price, mixed $durasi): Course
    {
        return (new Course)->forceFill(['status' => $status, 'price' => $price, 'access_duration_days' => $durasi]);
    }

    // ---------------------------------------------------------------- Course::renewableInLms()

    /**
     * Semua kombinasi status x harga x durasi. Harga bisa teks desimal dari basis data ('0.00'), bilangan bulat, atau kosong; daftar
     * dibuat sebagai pasangan (bukan kunci array) karena '0', 0, dan 0.0 akan berbenturan sebagai kunci.
     *
     * @return array<string, array{0: string, 1: mixed, 2: mixed, 3: bool}> status, harga, durasi, hasil
     */
    public static function matriksSyaratKursus(): array
    {
        $harga = [['299000.00', true], ['1.00', true], [1, true], [299000, true], ['0', false], ['0.00', false], [0, false], [null, false], ['-5000.00', false]];
        $durasi = [[365, true], [1, true], [3650, true], [0, false], [null, false], [-30, false]];
        $kasus = [];

        foreach (['published', 'draft'] as $status) {
            foreach ($harga as [$h, $hargaBaik]) {
                foreach ($durasi as [$d, $durasiBaik]) {
                    $label = sprintf('%s, harga %s, durasi %s', $status, var_export($h, true), var_export($d, true));
                    $kasus[$label] = [$status, $h, $d, $status === 'published' && $hargaBaik && $durasiBaik];
                }
            }
        }

        return $kasus;
    }

    #[DataProvider('matriksSyaratKursus')]
    public function test_syarat_dapat_diperpanjang_di_lms_hanya_bila_terbit_berbayar_dan_berdurasi(string $status, mixed $price, mixed $durasi, bool $diharapkan): void
    {
        $this->assertSame($diharapkan, $this->tanpaDb($status, $price, $durasi)->renewableInLms());
    }

    public function test_syarat_membaca_atribut_dari_basis_data_termasuk_harga_desimal_teks_dan_durasi_kosong(): void
    {
        $this->assertTrue($this->kursus()->renewableInLms());
        $this->assertFalse($this->kursus(['status' => 'draft'])->renewableInLms(), 'Draf tidak bisa dibeli.');
        $this->assertFalse($this->kursus(['price' => 0])->renewableInLms(), 'Kursus gratis tidak menjual perpanjangan.');
        $this->assertFalse($this->kursus(['price' => '0.00'])->renewableInLms());
        $this->assertFalse($this->kursus(['access_duration_days' => null])->renewableInLms(), 'Tanpa durasi: pembelian akan menjadikan akses tanpa batas.');
        $this->assertFalse($this->kursus(['access_duration_days' => 0])->renewableInLms());

        // Mengubah kursus mengubah hasilnya pada pemuatan berikutnya (tidak ada penyimpanan sementara di model).
        $kursus = $this->kursus();
        $kursus->update(['access_duration_days' => null]);
        $this->assertFalse($kursus->fresh()->renewableInLms());
        $kursus->update(['access_duration_days' => 365, 'status' => 'draft']);
        $this->assertFalse($kursus->fresh()->renewableInLms());
        $kursus->update(['status' => 'published']);
        $this->assertTrue($kursus->fresh()->renewableInLms());
    }

    // ---------------------------------------------------------------- AccessRenewal::offer()

    /** @return array<string, array{0: ?string, 1: ?string, 2: string, 3: ?string}> status, expires_at (teks UTC), kata kunci kasus, hasil */
    public static function keadaanPeserta(): array
    {
        // WEB_NOW = 2026-12-21 10:00:00. Jendela 30 hari: sampai 2027-01-20 10:00:00 (inklusif).
        return [
            'tanpa batas (expires_at kosong)' => ['active', null, 'tanpa batas', null],
            'berlaku, jauh di luar jendela' => ['active', '2027-12-21 10:00:00', 'luar jendela', null],
            'berlaku, tepat satu detik di luar jendela' => ['active', '2027-01-20 10:00:01', 'luar jendela', null],
            'di jendela, tepat batas 30 hari' => ['active', '2027-01-20 10:00:00', 'jendela', 'aksi'],
            'di jendela, tinggal 1 detik' => ['active', '2026-12-21 10:00:01', 'jendela', 'aksi'],
            'tepat saat habis' => ['active', '2026-12-21 10:00:00', 'habis', 'aksi'],
            'sudah habis kemarin' => ['active', '2026-12-20 10:00:00', 'habis', 'aksi'],
            'sudah habis tahun lalu' => ['active', '2025-12-21 10:00:00', 'habis', 'aksi'],
            'selesai (completed), di jendela' => ['completed', '2027-01-10 10:00:00', 'jendela', 'aksi'],
            'selesai (completed), habis' => ['completed', '2026-12-01 10:00:00', 'habis', 'aksi'],
            'selesai (completed), tanpa batas' => ['completed', null, 'tanpa batas', null],
            'dibatalkan, di jendela' => ['cancelled', '2027-01-10 10:00:00', 'jendela', null],
            'dibatalkan, habis' => ['cancelled', '2026-12-01 10:00:00', 'habis', null],
            'dibatalkan, tanpa batas' => ['cancelled', null, 'tanpa batas', null],
        ];
    }

    #[DataProvider('keadaanPeserta')]
    public function test_tawaran_perpanjangan_menggandengkan_kapan_boleh_dengan_apa_yang_dijual(string $status, ?string $expiresAt, string $kasus, ?string $aksi): void
    {
        $dapat = $this->kursus();
        $tidakDapat = $this->kursus(['price' => 0]);

        $enrollmentDapat = $this->enrollmentState($this->makeUser('student'), $dapat, $status, $expiresAt);
        $enrollmentTidak = $this->enrollmentState($this->makeUser('student'), $tidakDapat, $status, $expiresAt);

        $this->assertSame($aksi === null ? null : AccessRenewal::OFFER_RENEW, AccessRenewal::offer($enrollmentDapat, $dapat), "{$kasus}: kursus dapat diperpanjang");
        $this->assertSame($aksi === null ? null : AccessRenewal::OFFER_ADMIN, AccessRenewal::offer($enrollmentTidak, $tidakDapat), "{$kasus}: kursus tidak dapat diperpanjang");
    }

    public function test_tanpa_enrollment_tidak_ada_tawaran_apa_pun_bagi_kursus_dapat_maupun_tidak_dapat_diperpanjang(): void
    {
        $this->assertNull(AccessRenewal::offer(null, $this->kursus()));
        $this->assertNull(AccessRenewal::offer(null, $this->kursus(['price' => 0])));
        $this->assertNull(AccessRenewal::offer(null, $this->kursus(['status' => 'draft'])));
    }

    public function test_setiap_alasan_kursus_tidak_dapat_diperpanjang_menghasilkan_tawaran_admin_bagi_peserta_di_jendela(): void
    {
        foreach ([['status' => 'draft'], ['price' => 0], ['price' => '0.00'], ['access_duration_days' => null], ['access_duration_days' => 0]] as $atribut) {
            $kursus = $this->kursus($atribut);
            $enrollment = $this->enrollmentState($this->makeUser('student'), $kursus, 'active', '2027-01-10 10:00:00');

            $this->assertSame(AccessRenewal::OFFER_ADMIN, AccessRenewal::offer($enrollment, $kursus), json_encode($atribut));
        }
    }

    public function test_tawaran_tidak_mengubah_apa_pun_di_basis_data(): void
    {
        $kursus = $this->kursus(['price' => 0]);
        $enrollment = $this->enrollmentState($this->makeUser('student'), $kursus, 'active', '2026-12-01 10:00:00');
        $sebelum = $this->rawEnrollment($enrollment->user_id, $kursus);

        AccessRenewal::offer($enrollment, $kursus);
        AccessRenewal::adminMessage($enrollment->expires_at);
        AccessRenewal::adminUrl($kursus);

        $this->assertEquals($sebelum, $this->rawEnrollment($enrollment->user_id, $kursus));
        $this->assertSame(1, $this->enrollmentCount($kursus));
    }

    // ---------------------------------------------------------------- AccessRenewal::adminMessage()

    /** @return array<string, array{0: string, 1: string}> expires_at (UTC), tanggal yang tampil (WIB) */
    public static function tanggalWib(): array
    {
        return [
            'satu detik sebelum tengah malam WIB' => ['2028-12-20 16:59:59', '20 Desember 2028'],
            'tepat tengah malam WIB' => ['2028-12-20 17:00:00', '21 Desember 2028'],
            'tanggal satu digit memakai nol di depan' => ['2029-04-30 17:00:00', '01 Mei 2029'],
            'pagi UTC' => ['2029-05-01 03:00:00', '01 Mei 2029'],
            'akhir tahun melewati batas WIB' => ['2027-12-31 20:00:00', '01 Januari 2028'],
            'tahun kabisat' => ['2028-02-28 18:00:00', '29 Februari 2028'],
        ];
    }

    #[DataProvider('tanggalWib')]
    public function test_pesan_admin_memakai_kalimat_resmi_dan_hari_kalender_wib(string $expiresAtUtc, string $tanggal): void
    {
        $this->assertSame(
            "Masa akses Anda berakhir {$tanggal}. Hubungi admin untuk perpanjangan.",
            AccessRenewal::adminMessage(Carbon::parse($expiresAtUtc, 'UTC'))
        );
    }

    public function test_pesan_admin_tidak_mengubah_zona_waktu_objek_tanggal_argumennya(): void
    {
        $tanggal = Carbon::parse('2028-12-20 17:30:00', 'UTC');

        $this->assertSame('Masa akses Anda berakhir 21 Desember 2028. Hubungi admin untuk perpanjangan.', AccessRenewal::adminMessage($tanggal));
        $this->assertSame('UTC', $tanggal->getTimezone()->getName());
        $this->assertSame('2028-12-20 17:30:00', $tanggal->format('Y-m-d H:i:s'));
    }

    public function test_pesan_admin_dari_enrollment_membaca_batas_dan_bukan_hari_ini(): void
    {
        $kursus = $this->kursus(['price' => 0]);
        $enrollment = $this->enrollmentState($this->makeUser('student'), $kursus, 'active', '2027-01-10 17:30:00');

        $this->assertSame('Masa akses Anda berakhir 11 Januari 2027. Hubungi admin untuk perpanjangan.', AccessRenewal::adminMessage($enrollment->expires_at));
    }

    // ---------------------------------------------------------------- AccessRenewal::adminUrl()

    public function test_tautan_admin_memakai_whatsapp_dengan_pesan_yang_hanya_memuat_judul_kursus(): void
    {
        $kursus = $this->kursus(['title' => 'Kelas Manajemen Proyek']);
        $peserta = $this->makeUser('student');
        $peserta->update(['name' => 'Nama Rahasia Contoh', 'email' => 'rahasia@contoh.test']);

        $url = AccessRenewal::adminUrl($kursus);

        $this->assertSame('https://wa.me/6281200000000?text='.rawurlencode('Halo Admin, saya ingin memperpanjang akses kelas Kelas Manajemen Proyek'), $url);
        $this->assertStringNotContainsString('Rahasia', rawurldecode($url));
        $this->assertStringNotContainsString('rahasia@contoh.test', rawurldecode($url));
        $this->assertStringNotContainsString('contoh.test', rawurldecode($url));
    }

    public function test_tautan_admin_tersembunyi_bila_nomor_whatsapp_kosong_atau_tidak_berisi_angka(): void
    {
        $kursus = $this->kursus();

        foreach (['', '   ', '+', '(tidak ada)'] as $kosong) {
            config(['program_pages.admin_whatsapp' => $kosong]);
            $this->assertNull(AccessRenewal::adminUrl($kursus), "Nomor \"{$kosong}\": tautan disembunyikan, bukan diganti nomor tiruan.");
        }

        config(['program_pages.admin_whatsapp' => '+62 812-0000-0000']);
        $this->assertStringStartsWith('https://wa.me/6281200000000?text=', (string) AccessRenewal::adminUrl($kursus), 'Nomor dinormalisasi ke angka saja.');
    }

    public function test_pesan_admin_dengan_judul_berisi_tanda_baca_dikodekan_dengan_aman(): void
    {
        $kursus = $this->kursus(['title' => 'Kelas "Akuntansi" & Pajak <A+>']);

        $url = (string) AccessRenewal::adminUrl($kursus);

        $this->assertSame(1, substr_count($url, '?'), 'Satu pemisah kueri: judul tidak memecah URL.');
        $this->assertStringNotContainsString(' ', $url);
        $this->assertStringNotContainsString('"', $url);
        $this->assertStringNotContainsString('<', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $kueri);
        $this->assertSame('Halo Admin, saya ingin memperpanjang akses kelas Kelas "Akuntansi" & Pajak <A+>', $kueri['text']);
    }

    // ---------------------------------------------------------------- AccessRenewal::landingUrl()

    public function test_tujuan_pendaratan_halaman_program_bila_terbit_dan_dasbor_bila_draf(): void
    {
        $terbit = $this->kursus(['slug' => 'kelas-terbit']);
        $draf = $this->kursus(['slug' => 'kelas-draf', 'status' => 'draft']);

        $this->assertSame(route('courses.show', 'kelas-terbit'), AccessRenewal::landingUrl($terbit));
        $this->assertSame(route('dashboard'), AccessRenewal::landingUrl($draf), 'Halaman program kursus draf 404, jadi peserta diantar ke dasbor.');
    }

    public function test_tujuan_pendaratan_kursus_terbit_gratis_atau_tanpa_durasi_tetap_halaman_program(): void
    {
        // Halaman program kursus terbit publik walau tidak dapat diperpanjang: di sana teks + tautan admin tampil.
        $this->assertSame(route('courses.show', 'gratis-terbit'), AccessRenewal::landingUrl($this->kursus(['slug' => 'gratis-terbit', 'price' => 0])));
        $this->assertSame(route('courses.show', 'tanpa-durasi'), AccessRenewal::landingUrl($this->kursus(['slug' => 'tanpa-durasi', 'access_duration_days' => null])));
    }

    // ---------------------------------------------------------------- Enrollment tidak disentuh

    public function test_syarat_kapan_boleh_tetap_milik_enrollment_dan_tidak_digandakan(): void
    {
        $kursus = $this->kursus(['price' => 0]);
        $enrollment = $this->enrollmentState($this->makeUser('student'), $kursus, 'active', '2027-01-10 10:00:00');

        // canRenew() (kapan) tidak peduli kursusnya; renewableInLms() (apa) tidak peduli enrollment-nya.
        $this->assertInstanceOf(Enrollment::class, $enrollment);
        $this->assertTrue($enrollment->canRenew());
        $this->assertFalse($kursus->renewableInLms());
        $this->assertSame(AccessRenewal::OFFER_ADMIN, AccessRenewal::offer($enrollment, $kursus));
    }
}
