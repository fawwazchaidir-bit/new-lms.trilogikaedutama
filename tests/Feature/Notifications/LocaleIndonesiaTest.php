<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Paket D (D5): locale aplikasi Indonesia. Repo tidak punya folder lang/ sebelumnya, jadi setelah locale diganti
 * ke "id" setiap kunci terjemahan (auth.failed, validation.required, passwords.sent, pagination.previous) harus
 * ada di lang/id; kalau tidak, pengguna melihat kunci mentah ("validation.required") alih-alih kalimat.
 */
class LocaleIndonesiaTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_runs_in_indonesian_locale(): void
    {
        $this->assertSame('id', app()->getLocale());
        $this->assertSame('id', config('app.fallback_locale'));
    }

    /**
     * Boot aplikasi di proses terpisah dengan variabel lingkungan tertentu, seperti worker `queue:work` (CLI):
     * keluarannya locale, kalimat terjemahan, nama bulan, dan selisih waktu.
     *
     * @param  array<string, string|false>  $env
     * @return array<string, string>
     */
    private function bootInSeparateProcess(array $env): array
    {
        $script = <<<'PHP'
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo json_encode([
    'locale' => app()->getLocale(),
    'fallback' => config('app.fallback_locale'),
    'gagal_login' => trans('auth.failed'),
    'wajib' => trans('validation.required', ['attribute' => 'nama']),
    'bulan' => Illuminate\Support\Carbon::parse('2026-12-12 09:05:00')->translatedFormat('d M Y'),
    'lalu' => Illuminate\Support\Carbon::parse('2026-12-05 09:05:00')->diffForHumans(Illuminate\Support\Carbon::parse('2026-12-12 09:05:00')),
]);
PHP;
        $process = new Process([PHP_BINARY, '-r', $script], base_path(), $env);
        $process->mustRun();

        return json_decode($process->getOutput(), true);
    }

    /** @return array<string, array{0: array<string, string|false>}> */
    public static function envLocaleBerbeda(): array
    {
        return [
            'kunci tidak ada' => [['APP_LOCALE' => false, 'APP_FALLBACK_LOCALE' => false]],
            // .env yang disalin dari .env.example lama (Laravel bawaan) memuat en: tidak boleh memengaruhi.
            'APP_LOCALE=en' => [['APP_LOCALE' => 'en', 'APP_FALLBACK_LOCALE' => 'en']],
            // Kunci ada tetapi kosong: terjemahan tampil sebagai kunci mentah ("auth.failed") bila dipakai apa adanya.
            'APP_LOCALE kosong' => [['APP_LOCALE' => '', 'APP_FALLBACK_LOCALE' => '']],
        ];
    }

    /**
     * Locale dikunci di KODE (aplikasi satu bahasa), bukan dibaca dari .env: .env produksi tidak diketahui dan
     * tidak diubah oleh deploy (zip kode tanpa .env), jadi isinya tidak boleh menentukan bahasa email/validasi.
     *
     * @param  array<string, string|false>  $env
     */
    #[DataProvider('envLocaleBerbeda')]
    public function test_locale_is_locked_to_indonesian_whatever_the_env_says(array $env): void
    {
        $hasil = $this->bootInSeparateProcess($env);

        $this->assertSame('id', $hasil['locale']);
        $this->assertSame('id', $hasil['fallback']);
        $this->assertSame('Email atau kata sandi tidak sesuai.', $hasil['gagal_login']);
        $this->assertSame('Nama wajib diisi.', $hasil['wajib']);
        $this->assertSame('12 Des 2026', $hasil['bulan']);
        $this->assertSame('1 minggu sebelumnya', $hasil['lalu']);
    }

    public function test_env_example_does_not_suggest_that_env_controls_the_locale(): void
    {
        $env = file_get_contents(base_path('.env.example'));

        // Kunci APP_LOCALE/APP_FALLBACK_LOCALE tidak lagi dibaca config: jangan menyisakan baris yang menyesatkan.
        $this->assertDoesNotMatchRegularExpression('/^APP_LOCALE=/m', $env);
        $this->assertDoesNotMatchRegularExpression('/^APP_FALLBACK_LOCALE=/m', $env);
        $this->assertStringContainsString('dikunci "id" di config/app.php', $env);
        $this->assertStringContainsString('APP_FAKER_LOCALE=id_ID', $env);
    }

    // ------------------------------------------------------------------ kelengkapan berkas lang/id

    /** @return array<string, array{0: string}> */
    public static function langFiles(): array
    {
        return ['auth' => ['auth'], 'passwords' => ['passwords'], 'validation' => ['validation'], 'pagination' => ['pagination']];
    }

    #[DataProvider('langFiles')]
    public function test_indonesian_lang_file_has_every_key_of_the_framework_english_file(string $file): void
    {
        $english = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php");
        $indonesian = require base_path("lang/id/{$file}.php");

        $missing = array_diff_key($english, $indonesian);
        $this->assertSame([], array_keys($missing), "lang/id/{$file}.php kekurangan kunci.");

        foreach ($english as $key => $value) {
            // 'custom' hanya contoh ("attribute-name") di berkas bawaan; 'attributes' diisi per proyek.
            if (is_array($value) && ! in_array($key, ['custom', 'attributes'], true)) {
                $this->assertSame([], array_keys(array_diff_key($value, $indonesian[$key] ?? [])), "lang/id/{$file}.php: sub-kunci {$key} kurang.");
            }
        }
    }

    public function test_indonesian_validation_messages_are_real_sentences(): void
    {
        $messages = Validator::make(
            ['name' => '', 'email' => 'bukan-email', 'password' => 'abc', 'password_confirmation' => 'xyz'],
            ['name' => 'required', 'email' => 'email', 'password' => 'confirmed|min:8'],
        )->errors();

        $this->assertSame('Nama wajib diisi.', $messages->first('name'));
        $this->assertSame('Email harus berupa alamat email yang valid.', $messages->first('email'));
        $this->assertStringContainsString('Konfirmasi kata sandi tidak cocok', $messages->first('password'));
        $this->assertStringNotContainsString('validation.', $messages->toJson());
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function kolomFormAdmin(): array
    {
        return [
            'title' => ['title', 'Judul wajib diisi.'],
            'category_id' => ['category_id', 'Kategori wajib diisi.'],
            'price' => ['price', 'Harga wajib diisi.'],
            'slug' => ['slug', 'Alamat URL (slug) wajib diisi.'],
            'thumbnail' => ['thumbnail', 'Gambar sampul wajib diisi.'],
            'promo code' => ['code', 'Kode wajib diisi.'],
            'description' => ['description', 'Deskripsi wajib diisi.'],
            'nilai penilaian' => ['gradingScore', 'Nilai wajib diisi.'],
            'teks soal' => ['questionText', 'Teks soal wajib diisi.'],
            'batas waktu tugas' => ['submission_deadline', 'Batas waktu pengumpulan tugas wajib diisi.'],
            'tanggal mulai' => ['start_date', 'Tanggal mulai wajib diisi.'],
            'jam pengingat' => ['settings.reminder_send_time', 'Jam pengiriman pengingat wajib diisi.'],
        ];
    }

    #[DataProvider('kolomFormAdmin')]
    public function test_admin_form_validation_messages_use_indonesian_field_names(string $field, string $expected): void
    {
        // Dulu: "Category id wajib diisi." (nama kolom mentah di tengah kalimat Indonesia).
        $errors = Validator::make([], [$field => 'required'])->errors();

        $this->assertSame($expected, $errors->first($field));
    }

    public function test_admin_form_wildcard_field_names_are_indonesian(): void
    {
        $errors = Validator::make(['options' => [['text' => '']]], ['options.*.text' => 'required'])->errors();

        $this->assertSame('Teks pilihan jawaban wajib diisi.', $errors->first('options.0.text'));
    }

    public function test_framework_messages_are_indonesian(): void
    {
        $this->assertSame('Kata sandi yang Anda masukkan salah.', trans('auth.password'));
        $this->assertStringContainsString('Terlalu banyak percobaan masuk', trans('auth.throttle', ['seconds' => 30]));
        $this->assertStringContainsString('tautan pengaturan ulang kata sandi', trans('passwords.sent'));
        $this->assertStringContainsString('Sebelumnya', trans('pagination.previous'));
        $this->assertStringContainsString('Berikutnya', trans('pagination.next'));
        $this->assertStringNotContainsString('validation.', trans('validation.unique', ['attribute' => 'email']));
    }

    // ------------------------------------------------------------------ terjemahan benar-benar Indonesia

    /** @return array<string, mixed> */
    private function flatten(array $lines, string $prefix = ''): array
    {
        $out = [];
        foreach ($lines as $key => $value) {
            is_array($value) ? $out += $this->flatten($value, $prefix.$key.'.') : $out[$prefix.$key] = $value;
        }

        return $out;
    }

    public function test_no_indonesian_lang_line_is_left_as_the_english_framework_text(): void
    {
        // Tes kelengkapan di atas hanya memeriksa KUNCI ada; kalimat yang masih Inggris (mis. passwords.token) lolos.
        $sama = [];
        foreach (['auth', 'passwords', 'pagination', 'validation'] as $file) {
            $english = $this->flatten(require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php"));
            $indonesian = $this->flatten(require base_path("lang/id/{$file}.php"));
            foreach ($english as $key => $value) {
                if (isset($indonesian[$key]) && $indonesian[$key] === $value) {
                    $sama[] = "{$file}.{$key}";
                }
            }
        }
        $this->assertSame([], $sama, 'Baris lang/id yang masih sama dengan teks Inggris framework.');

        // id.json: kunci adalah teks Inggris; nilai harus berbeda, kecuali kata yang memang sama.
        $sama = [];
        foreach (json_decode(file_get_contents(base_path('lang/id.json')), true) as $kunci => $nilai) {
            if ($kunci === $nilai && ! in_array($kunci, ['Email'], true)) {
                $sama[] = $kunci;
            }
        }
        $this->assertSame([], $sama, 'Entri lang/id.json yang belum diterjemahkan.');
    }

    public function test_password_broker_statuses_and_secure_area_texts_are_indonesian(): void
    {
        $this->assertSame('Token pengaturan ulang kata sandi tidak valid atau sudah kedaluwarsa.', trans('passwords.token'));
        $this->assertSame('Kata sandi Anda telah diatur ulang.', trans('passwords.reset'));
        $this->assertSame('Mohon tunggu sebentar sebelum mencoba lagi.', trans('passwords.throttled'));
        $this->assertSame('Kata Sandi', __('Password'));
        $this->assertSame('Konfirmasi', __('Confirm'));
        $this->assertSame('Konfirmasi Kata Sandi', __('Confirm Password'));
        $this->assertStringStartsWith('Ini adalah area aman aplikasi.', __('This is a secure area of the application. Please confirm your password before continuing.'));
    }

    // ------------------------------------------------------------------ formulir publik

    /** HTML tanpa komentar (komentar developer berbahasa Inggris tidak terlihat pengguna). */
    private function visibleHtml(string $html): string
    {
        return preg_replace('/<!--.*?-->/s', '', $html);
    }

    public function test_forgot_password_page_is_indonesian(): void
    {
        $html = $this->visibleHtml($this->get('/forgot-password')->assertOk()->getContent());

        $this->assertStringContainsString('Lupa kata sandi?', $html);
        $this->assertStringContainsString('Kirim Tautan Atur Ulang Kata Sandi', $html);
        $this->assertStringNotContainsString('Forgot your password', $html);
        $this->assertStringNotContainsString('Email Password Reset Link', $html);
    }

    public function test_reset_password_page_is_indonesian(): void
    {
        $html = $this->visibleHtml($this->get('/reset-password/token-uji?email=a@contoh.test')->assertOk()->getContent());

        $this->assertStringContainsString('Konfirmasi Kata Sandi', $html);
        $this->assertStringContainsString('Atur Ulang Kata Sandi', $html);
        $this->assertStringNotContainsString('Confirm Password', $html);
        $this->assertStringNotContainsString('Reset Password', $html);
    }

    public function test_login_page_has_no_english_remember_me_label(): void
    {
        $html = $this->visibleHtml($this->get('/login')->assertOk()->getContent());

        $this->assertStringContainsString('Ingat saya', $html);
        $this->assertStringNotContainsString('Remember me', $html);
    }

    public function test_forgot_password_for_unknown_email_returns_the_indonesian_message(): void
    {
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'tidak-ada@contoh.test'])
            ->assertSessionHasErrors(['email' => 'Kami tidak menemukan pengguna dengan alamat email tersebut.']);
    }

    public function test_forgot_password_validation_message_is_indonesian(): void
    {
        $this->from('/forgot-password')->post('/forgot-password', ['email' => ''])
            ->assertSessionHasErrors(['email' => 'Email wajib diisi.']);
    }

    public function test_login_failure_message_is_indonesian(): void
    {
        User::factory()->create(['email' => 'peserta@contoh.test']);

        $this->from('/login')->post('/login', ['email' => 'peserta@contoh.test', 'password' => 'salah'])
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);
        $this->assertSame('Email atau kata sandi tidak sesuai.', trans('auth.failed'));
    }

    public function test_register_validation_messages_are_indonesian(): void
    {
        $this->from('/register')->post('/register', ['name' => '', 'email' => 'bukan-email', 'password' => 'abc', 'password_confirmation' => 'xyz'])
            ->assertSessionHasErrors(['name' => 'Nama wajib diisi.']);

        $errors = session('errors')->getBag('default');
        foreach (['name', 'email', 'password'] as $field) {
            $this->assertStringNotContainsString('validation.', $errors->first($field));
            $this->assertDoesNotMatchRegularExpression('/\b(field|must|required|The )\b/', $errors->first($field), "Pesan {$field} masih berbahasa Inggris.");
        }
    }

    public function test_pagination_navigation_is_indonesian(): void
    {
        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(range(1, 5), 40, 5, 2, ['path' => '/uji']);

        $html = (string) $paginator->links();

        $this->assertStringContainsString('Sebelumnya', $html);
        $this->assertStringContainsString('Berikutnya', $html);
        $this->assertStringContainsString('hasil', $html);
        $this->assertStringNotContainsString('pagination.previous', $html);
        $this->assertStringNotContainsString('Showing', $html);

        // Kalimat penuh: "to"/"of" yang lolos terjemahan membuatnya setengah Inggris ("Menampilkan 6 to 10 of 40 hasil").
        $teks = preg_replace('/\s+/', ' ', trim(strip_tags($html)));
        $this->assertStringContainsString('Menampilkan 6 sampai 10 dari 40 hasil', $teks);
        $this->assertStringContainsString('aria-label="Navigasi Halaman"', $html);
        $this->assertStringContainsString('aria-label="Ke halaman 3"', $html);
    }
}
