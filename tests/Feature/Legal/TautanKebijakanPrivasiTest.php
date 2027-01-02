<?php

namespace Tests\Feature\Legal;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-20: tautan ke /kebijakan-privasi (route `privacy`) di footer publik dan baris persetujuan di checkout data serta Daftar.
 * Baris persetujuan BUKAN isian: tanpa input/centang baru, validasi dan alur tidak berubah (tes validasi lama keduanya tidak disentuh).
 */
class TautanKebijakanPrivasiTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course;
    }

    /** Potongan <p data-privacy-consent ...>...</p> dari halaman (tepat satu). */
    private function barisPersetujuan(string $html): string
    {
        $this->assertSame(1, substr_count($html, 'data-privacy-consent'), 'Tepat satu baris persetujuan.');
        $this->assertSame(1, preg_match('#<p [^>]*data-privacy-consent[^>]*>.*?</p>#s', $html, $m));

        return $m[0];
    }

    private function assertBarisPersetujuanBenar(string $html): void
    {
        $baris = $this->barisPersetujuan($html);

        $this->assertSame('Dengan melanjutkan, Anda menyetujui Kebijakan Privasi.', trim((string) preg_replace('/\s+/', ' ', strip_tags($baris))));
        $this->assertMatchesRegularExpression('#<a href="'.preg_quote(route('privacy'), '#').'" target="_blank" rel="noopener noreferrer"#', $baris);
        $this->assertMatchesRegularExpression('#>Kebijakan Privasi</a>\.#', $baris);
        // Bukan isian: tidak ada input, centang, select, atau textarea di dalam baris.
        $this->assertDoesNotMatchRegularExpression('#<(?:input|select|textarea|button)#i', $baris);
    }

    /** Tidak ada isian (input bernama privacy, kebijakan, consent, atau setuju) di halaman: persetujuan hanya pemberitahuan. */
    private function assertTanpaIsianPersetujuan(string $html): void
    {
        $this->assertDoesNotMatchRegularExpression('#name="[^"]*(?:privac|kebijakan|consent|setuju)[^"]*"#i', $html);
    }

    // ------------------------------------------------------------ Footer

    public function test_footer_frontend_menautkan_route_privacy_dan_bukan_lagi_artikel_pusat_bantuan(): void
    {
        $footer = Blade::render('<x-frontend.footer />');

        $this->assertMatchesRegularExpression('#<a href="'.preg_quote(route('privacy'), '#').'"[^>]*>\s*Kebijakan Privasi\s*</a>#', $footer);
        $this->assertStringNotContainsString('article=kebijakan-privasi-trilogika-edutama', $footer);
        $this->assertStringNotContainsString('kebijakan-privasi-trilogika-edutama', $footer);
    }

    public function test_footer_frontend_tetap_memuat_tautan_pusat_bantuan_dan_verifikasi_sertifikat(): void
    {
        $footer = Blade::render('<x-frontend.footer />');

        // Hanya tautan kebijakan yang dipindah; tautan footer lain tidak ikut berubah. Teks alamat sengaja tidak dikunci di sini
        // (alamat footer dikoreksi pemilik terpisah dari L-20).
        $this->assertStringContainsString('Pusat Bantuan', $footer);
        $this->assertStringContainsString('Verifikasi Sertifikat', $footer);
    }

    public function test_halaman_dengan_layout_symposium_memuat_tautan_kebijakan_privasi_di_footer(): void
    {
        foreach (['/about', '/courses', '/help-center'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('#<footer.*?href="'.preg_quote(route('privacy'), '#').'".*?</footer>#s', $html, $url.': tautan ada di dalam <footer>, bukan hanya di navbar.');
            $this->assertStringNotContainsString('article=kebijakan-privasi-trilogika-edutama', $html, $url);
        }
    }

    public function test_footer_program_dan_footer_komponen_lama_memuat_tautan_kebijakan_privasi(): void
    {
        $course = $this->course();

        $program = $this->get('/courses/'.$course->slug)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<footer data-program-footer.*?href="'.preg_quote(route('privacy'), '#').'".*?</footer>#s', $program);

        $lama = Blade::render('<x-footer />');
        $this->assertMatchesRegularExpression('#<a href="'.preg_quote(route('privacy'), '#').'"[^>]*>\s*Kebijakan Privasi\s*</a>#', $lama);
    }

    public function test_setiap_berkas_blade_dengan_footer_memuat_tautan_route_privacy(): void
    {
        $dengan = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $berkas) {
            if (! str_ends_with($berkas->getFilename(), '.blade.php')) {
                continue;
            }
            $isi = (string) file_get_contents($berkas->getPathname());
            if (str_contains($isi, '<footer')) {
                $dengan[str_replace(resource_path('views').'/', '', $berkas->getPathname())] = str_contains($isi, "route('privacy')");
            }
        }

        ksort($dengan);
        // Footer yang dikenal (program, frontend/symposium, komponen lama layout landing). Footer baru wajib ikut memuat tautannya.
        $this->assertSame(['components/footer.blade.php', 'components/frontend/footer.blade.php', 'layouts/program.blade.php'], array_keys($dengan));
        $this->assertSame([true, true, true], array_values($dengan));
    }

    // ------------------------------------------------------------ Baris persetujuan

    public function test_checkout_data_berbayar_memuat_baris_persetujuan_sebelum_tombol_tanpa_isian_baru(): void
    {
        $course = $this->course();

        $html = $this->get('/checkout/'.$course->slug)->assertOk()->getContent();

        $this->assertBarisPersetujuanBenar($html);
        $this->assertLessThan(strpos($html, 'data-checkout-submit'), strpos($html, 'data-privacy-consent'), 'Baris persetujuan tepat di atas tombol kirim.');
        // Tidak ada centang atau isian persetujuan kebijakan yang baru (centang lain di formulir tidak dikunci: itu urusan checkout).
        $this->assertTanpaIsianPersetujuan($html);
    }

    public function test_checkout_data_gratis_memuat_baris_persetujuan_tanpa_isian_persetujuan(): void
    {
        $course = $this->course(['price' => 0, 'slug' => 'kelas-gratis']);

        $html = $this->get('/checkout/'.$course->slug)->assertOk()->getContent();

        $this->assertBarisPersetujuanBenar($html);
        $this->assertTanpaIsianPersetujuan($html);
    }

    public function test_layar_2_email_terdaftar_tanpa_tombol_kirim_checkout_tidak_menampilkan_baris_persetujuan(): void
    {
        $course = $this->course();
        User::factory()->create(['email' => 'rina@example.test', 'name' => 'Akun Lama']);

        $this->post('/checkout/'.$course->slug.'/tamu', [
            'name' => 'Rina Kusuma',
            'email' => 'rina@example.test',
            'phone' => '812 3456 7890',
            'elearning_ack' => '1',
            'website' => '',
            '_started' => Crypt::encryptString((string) now()->subSeconds(30)->timestamp),
        ])->assertRedirect(route('checkout.show', $course->slug));

        $html = $this->get(route('checkout.show', $course->slug))->assertOk()->getContent();

        $this->assertStringContainsString('Email ini sudah punya akun.', $html);
        $this->assertStringNotContainsString('data-checkout-submit', $html);
        $this->assertStringNotContainsString('data-privacy-consent', $html, 'Layar 2 tidak punya tombol lanjut checkout; akun sudah ada.');
    }

    public function test_halaman_daftar_memuat_baris_persetujuan_di_bawah_tombol_tanpa_isian_persetujuan(): void
    {
        $html = $this->get('/register')->assertOk()->getContent();

        $this->assertBarisPersetujuanBenar($html);
        // Posisi tombol dicari lewat regex (isi tombol diapit spasi dan baris baru); kata "Daftar" polos kini juga ada di <title>.
        $this->assertSame(1, preg_match('/<button\b[^>]*>\s*Daftar\s*<\/button>/s', $html, $tombol, PREG_OFFSET_CAPTURE), 'Tombol Daftar tidak ditemukan.');
        $this->assertGreaterThan($tombol[0][1], strpos($html, 'data-privacy-consent'));
        // Tanpa centang atau isian persetujuan kebijakan yang baru (himpunan isian Daftar lainnya tidak dikunci).
        $this->assertTanpaIsianPersetujuan($html);
    }

    public function test_pendaftaran_tetap_tanpa_persetujuan_wajib_di_server(): void
    {
        // Baris persetujuan hanya pemberitahuan: pendaftaran tanpa isian tambahan apa pun tetap sah (tidak ada aturan validasi baru).
        $sandi = \Illuminate\Support\Str::password(16); // dibangkitkan saat tes berjalan; tidak ada kata sandi literal di repo
        $this->post('/register', [
            'name' => 'Uji Daftar',
            'email' => 'uji-daftar@example.test',
            'password' => $sandi,
            'password_confirmation' => $sandi,
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'uji-daftar@example.test']);
    }

    public function test_checkout_tamu_akun_baru_tetap_diterima_tanpa_isian_persetujuan_di_server(): void
    {
        // Jalur checkout tamu (akun baru) dengan isian yang sama seperti sebelum L-20: tidak ada aturan validasi baru, jadi tetap
        // diterima dan diteruskan ke pembayaran. Permintaan token Snap diganti (tidak ada permintaan ke Midtrans).
        $this->partialMock(CheckoutService::class, function ($mock) {
            $mock->shouldReceive('requestSnapToken')->andReturn('snap-token-uji');
        });
        Notification::fake();
        Mail::fake();
        $course = $this->course();

        $this->post('/checkout/'.$course->slug.'/tamu', [
            'name' => 'Sari Uji',
            'email' => 'sari-uji@example.test',
            'phone' => '812 3456 7891',
            'elearning_ack' => '1',
            'website' => '',
            '_started' => Crypt::encryptString((string) now()->subSeconds(30)->timestamp),
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'sari-uji@example.test')->firstOrFail();
        $transaksi = Transaction::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('snap-token-uji', $transaksi->snap_token);
    }

    public function test_kelas_css_baris_persetujuan_dan_halaman_kebijakan_ada_di_css_yang_di_commit(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('public/build/manifest.json')), true);
        $css = (string) file_get_contents(base_path('public/build/'.$manifest['resources/css/app.css']['file']));
        $ada = fn (string $token): bool => str_contains($css, '.'.preg_replace('/([^a-zA-Z0-9_-])/', '\\\\$1', $token));

        $hilang = [];
        foreach (['legal/privacy', 'checkout/data', 'auth/register', 'components/footer'] as $view) {
            $isi = (string) file_get_contents(resource_path('views/'.$view.'.blade.php'));
            // Hanya elemen yang ditambahkan L-20: H1 dan kerangka halaman kebijakan; baris persetujuan; tautan footer lama.
            $potongan = $view === 'legal/privacy' ? $isi : (preg_match('#<p [^>]*data-privacy-consent[^>]*>.*?</p>#s', $isi, $m) ? $m[0] : (str_contains($isi, "route('privacy')") ? substr($isi, strpos($isi, "route('privacy')") - 60, 400) : ''));
            preg_match_all('/(?<![:\w@-])class="([^"]*)"/', $potongan, $atribut);
            foreach ($atribut[1] as $nilai) {
                foreach (preg_split('/\s+/', trim($nilai)) ?: [] as $token) {
                    if ($token !== '' && preg_match('/^[a-z0-9:\/\[\]\.%_&\-()]+$/i', $token) === 1 && ! $ada($token)) {
                        $hilang[$view][] = $token;
                    }
                }
            }
        }

        $this->assertSame([], $hilang, 'Kelas Tailwind baru tidak ada di public/build (build harus dibangun ulang).');
    }
}
