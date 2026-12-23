<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseEdit;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Support\ProgramClaims;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-9 (bagian B): penjaga teks masa akses. Peserta web kini bisa berbatas 730 hari, jadi setiap kalimat yang menyatakan atau menyiratkan
 * lama akses harus benar untuk akses tanpa batas MAUPUN berbatas. Tes ini:
 *  - memindai kata "selamanya", "seumur hidup", dan "lifetime" di kode aplikasi dan membandingkannya dengan daftar tempat yang SUDAH
 *    ditinjau (docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md bagian 5), supaya klaim akses baru tidak masuk diam-diam;
 *  - memastikan kalimat "Akses selamanya" sudah hilang dari resources (U-6 selesai) dan setiap tautan ke checkout.show sudah ditinjau;
 *    Ini JARING PENGAMAN tiga kata, bukan bukti bahwa semua klaim durasi benar (frasa lain seperti "tanpa batas" ditinjau manual, bagian 5).
 *    Komentar kode PHP di app, config, dan routes tidak dihitung (bukan teks yang dibaca peserta), supaya komentar tak terkait ("masa pakai
 *    token / token lifetime") tidak memerahkan CI; tampilan (resources, lang) dan string kode tetap dihitung utuh;
 *  - mengunci teks yang diperbaiki (petunjuk admin) dan teks yang sengaja tidak diubah (kalimat halaman program untuk calon pembeli);
 *  - memastikan dokumen keputusan L-9 lengkap.
 */
class TeksMasaAksesPenjagaTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    /**
     * Berkas yang boleh memuat kata klaim masa akses beserta jumlah KEMUNCULANNYA (bukan jumlah baris; komentar kode PHP tidak dihitung),
     * SEMUANYA sudah ditinjau (L-9, bagian 5). Kalimat "Akses selamanya" di new-enrollment.blade.php sudah dihapus (U-6 selesai), jadi
     * email pendaftaran TIDAK ada di daftar ini lagi. Sisanya:
     *  - program_pages.php: daftar frasa TERLARANG ("seumur hidup"); session.php: kunci `'lifetime'` dan `SESSION_LIFETIME` (masa sesi login);
     *  - promo-code-manager, promos/show: masa berlaku KODE PROMO; quiz-player, payment/show: komentar JavaScript tentang tombol.
     */
    private const DITINJAU = [
        'config/program_pages.php' => 1,
        'config/session.php' => 2,
        'resources/views/livewire/admin/promo-code-manager.blade.php' => 1,
        'resources/views/livewire/classroom/quiz-player.blade.php' => 1,
        'resources/views/livewire/payment/show.blade.php' => 1,
        'resources/views/promos/show.blade.php' => 1,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        Notification::fake();
        config(['program_pages.admin_whatsapp' => '', 'tracking.meta.pixel_id' => null]);
    }

    protected function tearDown(): void
    {
        \Illuminate\Pagination\Paginator::defaultView('pagination::tailwind');
        \Illuminate\Pagination\Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    private function kursus(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Teks Akses', 'slug' => 'kelas-teks-akses', 'price' => 299000, 'access_duration_days' => 365], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'video-1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course->fresh();
    }

    private function baca(string $path): string
    {
        $isi = file_get_contents(base_path($path));
        $this->assertIsString($isi, "Berkas {$path} tidak terbaca.");

        return $isi;
    }

    // ---------------------------------------------------------------- penjaga kata klaim

    /**
     * Jumlah kemunculan kata klaim di satu berkas. Berkas PHP biasa di app, config, dan routes dihitung TANPA komentar (T_COMMENT dan
     * T_DOC_COMMENT): komentar bukan teks yang dibaca peserta. View Blade, lang, dan berkas lain dihitung utuh.
     */
    private function hitungKataKlaim(string $path, string $isi): int
    {
        $normal = str_replace('\\', '/', $path);
        $kodePhp = str_ends_with($normal, '.php') && ! str_ends_with($normal, '.blade.php')
            && preg_match('#^(app|config|routes)/#', $normal) === 1;

        if ($kodePhp) {
            $tanpaKomentar = '';
            foreach (token_get_all($isi) as $token) {
                if (is_array($token)) {
                    if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                        continue;
                    }
                    $tanpaKomentar .= $token[1];
                } else {
                    $tanpaKomentar .= $token;
                }
            }
            $isi = $tanpaKomentar;
        }

        return (int) preg_match_all('/selamanya|seumur hidup|lifetime/i', $isi);
    }

    public function test_kata_klaim_masa_akses_hanya_ada_di_berkas_yang_sudah_ditinjau(): void
    {
        $ditemukan = [];

        foreach (['app', 'resources', 'config', 'lang', 'routes'] as $root) {
            if (! File::isDirectory(base_path($root))) {
                continue;
            }

            foreach (File::allFiles(base_path($root)) as $file) {
                if (! preg_match('/\.(php|json|js|css|html|md|txt|vue)$/i', $file->getFilename())) {
                    continue;
                }

                $relatif = str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1));
                $jumlah = $this->hitungKataKlaim($relatif, (string) file_get_contents($file->getPathname()));
                if ($jumlah > 0) {
                    $ditemukan[$relatif] = $jumlah;
                }
            }
        }

        ksort($ditemukan);
        $diharapkan = self::DITINJAU;
        ksort($diharapkan);

        $this->assertSame(
            $diharapkan,
            $ditemukan,
            'Kata "selamanya", "seumur hidup", atau "lifetime" muncul di tempat yang belum ditinjau (atau jumlahnya berubah). Sejak peserta web bisa '
            .'berbatas 730 hari (L-8), setiap kalimat tentang lama akses harus benar untuk akses tanpa batas DAN berbatas. Tinjau kalimat itu '
            .'(docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md bagian 5) sebelum menambahkannya ke daftar DITINJAU.'
        );
    }

    public function test_penjaga_mengabaikan_komentar_kode_php_tetapi_menghitung_string_dan_tampilan(): void
    {
        $kode = "<?php\n// masa pakai token (token lifetime) tidak terkait akses\n/** Selamanya di komentar dokumen. */\n\$a = 'ok'; # seumur hidup\n";
        foreach (['app/Support/Contoh.php', 'config/contoh.php', 'routes/contoh.php'] as $path) {
            $this->assertSame(0, $this->hitungKataKlaim($path, $kode), "Komentar kode di {$path} tidak dihitung.");
        }

        $klaim = "<?php\n// komentar lifetime\n\$teks = 'Akses selamanya ke semua materi';\n\$lain = \"seumur hidup\";\n";
        $this->assertSame(2, $this->hitungKataKlaim('app/Support/Contoh.php', $klaim), 'String literal yang dibaca peserta tetap dihitung.');
        $this->assertSame(1, $this->hitungKataKlaim('config/contoh.php', "<?php\nreturn ['lifetime' => 120];\n"));

        // Tampilan dan terjemahan dihitung utuh, termasuk "komentar" Blade dan JavaScript (bisa saja ikut terkirim ke peserta).
        $blade = "{{-- selamanya --}}\n<p>Akses lifetime</p>\n<script>// seumur hidup\n</script>\n";
        $this->assertSame(3, $this->hitungKataKlaim('resources/views/contoh.blade.php', $blade));
        $this->assertSame(1, $this->hitungKataKlaim('lang/id.json', '{"a": "Berlaku selamanya"}'));
        $this->assertSame(1, $this->hitungKataKlaim('resources/js/contoh.js', '// selamanya'));
    }

    public function test_kalimat_akses_selamanya_tidak_ada_lagi_di_resources_dan_email_pendaftaran_memakai_variabel_tanpa_cadangan(): void
    {
        // Instruksi L-9, "Selesai bila" butir 4: `grep -rn "selamanya" resources/views` hanya menyisakan konteks yang benar.
        $view = $this->baca('resources/views/emails/new-enrollment.blade.php');

        $this->assertStringNotContainsStringIgnoringCase('selamanya', $view);
        $this->assertStringContainsString('{{ $accessLine }}', $view);
        $this->assertStringNotContainsString('$accessLine ??', $view, 'Tanpa kalimat cadangan: pemakai yang lupa variabel gagal keras.');

        $sisa = [];
        foreach (File::allFiles(resource_path()) as $file) {
            $isi = (string) file_get_contents($file->getPathname());
            if (preg_match_all('/selamanya/i', $isi) > 0) {
                $sisa[str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1))] = preg_match_all('/selamanya/i', $isi);
            }
        }
        ksort($sisa);

        // Konteks yang benar: masa berlaku KODE PROMO (promo-code-manager, promos/show) dan komentar JavaScript tentang tombol yang tidak
        // berputar "selamanya" (quiz-player, payment/show); bukan klaim masa akses kursus.
        $this->assertSame([
            'resources/views/livewire/admin/promo-code-manager.blade.php' => 1,
            'resources/views/livewire/classroom/quiz-player.blade.php' => 1,
            'resources/views/livewire/payment/show.blade.php' => 1,
            'resources/views/promos/show.blade.php' => 1,
        ], $sisa, '"selamanya" hanya boleh tersisa pada konteks yang sudah ditinjau.');
        $this->assertSame(0, preg_match('/Akses selamanya/i', implode("\n", array_map(fn ($f) => (string) file_get_contents($f->getPathname()), File::allFiles(resource_path())))));
    }

    /**
     * Setiap tempat yang menautkan ke checkout.show sudah ditinjau: tempat yang MENAWARKAN PERPANJANGAN harus memeriksa
     * Course::renewableInLms() (atau AccessRenewal::offer), supaya tempat baru tidak menawarkan perpanjangan tanpa syarat itu.
     * Jumlah tautan per berkas dikunci; menambah tautan baru memaksa peninjauan ulang di sini.
     *
     * @return array<string, array{0: int, 1: string}>
     */
    public static function tautanCheckoutDitinjau(): array
    {
        return [
            // Menawarkan perpanjangan DAN memeriksa syarat (lihat masing-masing berkas).
            'resources/views/components/program/buy-button.blade.php' => [2, 'Perpanjang Akses dan Beli: kasus tidak dapat diperpanjang masuk cabang contactAdmin (tanpa tautan checkout)'],
            'resources/views/livewire/user/dashboard.blade.php' => [2, 'Perpanjang akses: dijaga AccessRenewal::offer (OFFER_ADMIN tidak menampilkan tombol)'],
            'resources/views/livewire/classroom/show.blade.php' => [2, 'sidebar: dijaga renewableInLms; blok "Beli Full Course" dijaga renewableInLms untuk peserta habis'],
            'app/Notifications/ExpiringAccessReminderNotification.php' => [1, 'email pengingat: renewUrl hanya bila renewableInLms'],
            // Bukan tawaran perpanjangan: tamu, transaksi yang sedang berjalan; CheckoutController::show mengalihkan peserta berbatas yang tidak dapat diperpanjang.
            'app/Http/Controllers/GuestCheckoutController.php' => [6, 'alur tamu (belum punya enrollment)'],
            'app/Notifications/AbandonedCheckoutReminderNotification.php' => [1, 'pengingat transaksi pending'],
            'resources/views/checkout/data.blade.php' => [2, 'layar data diri tamu'],
            'resources/views/livewire/payment/show.blade.php' => [1, 'tautan "Ubah" pada transaksi pending'],
        ];
    }

    public function test_setiap_tautan_ke_checkout_show_sudah_ditinjau_dan_yang_menawarkan_perpanjangan_memeriksa_syarat_kursus(): void
    {
        $ditemukan = [];
        foreach (['app', 'resources'] as $root) {
            foreach (File::allFiles(base_path($root)) as $file) {
                $isi = (string) file_get_contents($file->getPathname());
                $jumlah = (int) preg_match_all('/route\(\s*[\'"]checkout\.show[\'"]/', $isi);
                if ($jumlah > 0) {
                    $ditemukan[str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1))] = $jumlah;
                }
            }
        }
        ksort($ditemukan);

        $diharapkan = array_map(fn (array $baris) => $baris[0], self::tautanCheckoutDitinjau());
        ksort($diharapkan);
        $this->assertSame($diharapkan, $ditemukan, 'Tautan baru ke checkout.show: tinjau apakah itu menawarkan perpanjangan (harus memeriksa Course::renewableInLms()) lalu daftarkan di sini.');

        // Tempat yang menawarkan perpanjangan memang memeriksa syarat itu.
        foreach ([
            'resources/views/components/program/buy-button.blade.php' => 'contactAdmin',
            'resources/views/livewire/user/dashboard.blade.php' => 'AccessRenewal::offer',
            'resources/views/livewire/classroom/show.blade.php' => 'renewableInLms()',
            'app/Notifications/ExpiringAccessReminderNotification.php' => 'renewableInLms()',
            'app/Http/Controllers/CheckoutController.php' => 'AccessRenewal::offer',
            'app/Http/Controllers/CourseController.php' => 'AccessRenewal::offer',
        ] as $path => $penanda) {
            $this->assertStringContainsString($penanda, $this->baca($path), "{$path} harus memeriksa syarat kursus ({$penanda}).");
        }
    }

    // ---------------------------------------------------------------- teks yang diperbaiki dan yang dibiarkan

    public function test_petunjuk_admin_masa_akses_memuat_kalimat_baru_dan_tidak_lagi_menyebut_kosong_sama_dengan_tanpa_batas_begitu_saja(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->kursus();

        $html = Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $course])->html();

        $this->assertStringContainsString('Lama akses (hari)', $html, 'Label tidak diubah.');
        $this->assertStringContainsString('Masa akses peserta dari web utama diatur terpisah (aturan web utama, bukan isian ini), tetapi perpanjangan yang mereka beli di LMS memakai isian ini.', $html);
        $this->assertStringContainsString('Kosong = pembelian baru lewat checkout LMS memberi akses tanpa batas waktu, dan peserta berbatas (termasuk dari web utama) tidak bisa memperpanjang lewat checkout: mereka diarahkan menghubungi admin.', $html);
        $this->assertStringContainsString('Perpanjangan di LMS hanya tersedia untuk kursus terbit, berbayar, dan berlama akses.', $html);
        $this->assertStringContainsString('Jangan mengosongkan isian ini untuk kursus yang sedang dijual', $html);
        $this->assertStringNotContainsString('Kosong = akses tanpa batas waktu.', $html);
        $this->assertStringNotContainsString('satu pembelian juga mengubah peserta berbatas', $html, 'Kalimat tahap 1 itu tidak benar lagi: pembelian tidak lagi mengubah peserta berbatas menjadi tanpa batas.');
        $this->assertStringNotContainsString('peserta yang sudah terdaftar dan peserta dari web utama tidak berubah', $html);
    }

    public function test_calon_pembeli_tetap_melihat_teks_umum_halaman_program_yang_tidak_diubah(): void
    {
        // L9-U5: teks umum halaman program menyangkut aturan PEMBELIAN dan sengaja tidak diubah di L-9.
        $berdurasi = $this->kursus(['slug' => 'program-berdurasi', 'title' => 'Program Berdurasi']);
        $tanpaDurasi = $this->kursus(['slug' => 'program-tanpa-durasi', 'title' => 'Program Tanpa Durasi', 'access_duration_days' => null]);

        $this->assertSame('12 bulan', ProgramClaims::accessDuration($berdurasi));
        $this->assertSame('Akses materi 12 bulan — kapan saja, dari HP', ProgramClaims::accessBenefit($berdurasi));
        $this->assertSame('Akses 12 bulan sejak pembelian', ProgramClaims::accessRule($berdurasi));
        $this->assertSame('tanpa batas waktu', ProgramClaims::accessDuration($tanpaDurasi));
        $this->assertSame('Akses tanpa batas waktu — kapan saja, dari HP', ProgramClaims::accessBenefit($tanpaDurasi));
        $this->assertNull(ProgramClaims::accessRule($tanpaDurasi));

        $halamanBerdurasi = $this->get(route('courses.show', $berdurasi->slug))->assertOk()->getContent();
        $halamanTanpaDurasi = $this->get(route('courses.show', $tanpaDurasi->slug))->assertOk()->getContent();

        $this->assertStringContainsString('Akses materi 12 bulan', $halamanBerdurasi);
        $this->assertStringNotContainsString('Akses tanpa batas waktu', $halamanBerdurasi);
        $this->assertStringContainsString('Akses tanpa batas waktu', $halamanTanpaDurasi);
        $this->assertStringNotContainsString('Akses materi 12 bulan', $halamanTanpaDurasi);
    }

    // ---------------------------------------------------------------- dokumen

    public function test_dokumen_usulan_keputusan_l9_memuat_sembilan_butir_lengkap(): void
    {
        $doc = $this->baca('docs/paket-e/USULAN-KEPUTUSAN-L9.md');

        preg_match_all('/^## L9-U(\d+)\. /m', $doc, $judul);
        $this->assertSame(range(1, 9), array_map('intval', $judul[1]), 'Usulan L9-U1 sampai L9-U9, berurutan.');

        foreach (['Belum diputuskan:', 'Bawaan yang dipakai:', 'Alasan:', 'Dampak bila diubah:'] as $penanda) {
            $this->assertSame(9, substr_count($doc, '**'.$penanda.'**'), "Setiap usulan memuat \"{$penanda}\".");
        }

        $this->assertStringContainsString('docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md', $doc);
        $this->assertFileExists(base_path('docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md'));
    }

    public function test_dokumen_l9_memuat_sql_pemeriksaan_dan_usulan_penyesuaian_kontrak(): void
    {
        $doc = $this->baca('docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md');

        $this->assertStringContainsString('access_duration_days IS NULL OR access_duration_days <= 0', $doc);
        $this->assertStringContainsString("REGEXP 'selamanya|seumur hidup|tanpa batas'", $doc);
        $this->assertStringContainsString('Usulan penyesuaian kontrak, butuh keputusan pemilik', $doc);
        $this->assertStringContainsString('docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md', $doc);
    }

    public function test_cron_cpanel_bagian_11_memuat_baris_cron_pengingat_yang_belum_dipasang_dan_tanpa_alamat_email(): void
    {
        $doc = $this->baca('docs/ops/CRON-CPANEL.md');
        $mulai = strpos($doc, '## 11. Pengingat masa akses 30 hari');
        $selesai = strpos($doc, '## 12. ', $mulai);
        $this->assertNotFalse($mulai);
        $this->assertNotFalse($selesai);
        $bagian = substr($doc, $mulai, $selesai - $mulai);

        $this->assertStringContainsStringIgnoringCase('belum dijadwalkan', $bagian);
        $this->assertStringContainsString('41 3 * * * /usr/local/bin/ea-php82 <APP>/artisan enrollments:remind-expiring', $bagian);
        $this->assertStringContainsString('belum dipasang', $bagian);
        $this->assertStringContainsString('IKUT diingatkan', $bagian, 'Peserta web berbatas ikut diingatkan.');
        $this->assertSame(0, preg_match('/[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}/', $bagian), 'Tanpa alamat email di dokumen cron.');
        $this->assertStringNotContainsString('artisan fms:', $bagian);
    }
}
