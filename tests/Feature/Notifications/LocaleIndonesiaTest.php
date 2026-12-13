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

    public function test_code_defaults_are_indonesian_even_if_env_does_not_define_the_keys(): void
    {
        // Muat config/app.php di proses terpisah TANPA variabel locale: menguji bawaan KODE, bukan .env produksi
        // (yang belum memuat APP_LOCALE).
        $script = 'require getcwd()."/vendor/autoload.php"; $c = require getcwd()."/config/app.php"; echo json_encode([$c["locale"], $c["fallback_locale"], $c["faker_locale"]]);';
        $process = new Process([PHP_BINARY, '-r', $script], base_path(), ['APP_LOCALE' => false, 'APP_FALLBACK_LOCALE' => false, 'APP_FAKER_LOCALE' => false]);
        $process->mustRun();

        $this->assertSame(['id', 'id', 'id_ID'], json_decode($process->getOutput(), true));
    }

    public function test_env_example_documents_the_indonesian_locale_next_to_app_url(): void
    {
        $lines = file(base_path('.env.example'), FILE_IGNORE_NEW_LINES);
        $position = fn (string $line) => array_search($line, $lines, true);

        foreach (['APP_LOCALE=id', 'APP_FALLBACK_LOCALE=id', 'APP_FAKER_LOCALE=id_ID'] as $line) {
            $this->assertNotFalse($position($line), "{$line} belum ada di .env.example.");
        }
        $this->assertLessThan(8, abs($position('APP_LOCALE=id') - $position('APP_URL=http://localhost')), 'APP_LOCALE harus berdekatan dengan APP_URL.');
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

    public function test_framework_messages_are_indonesian(): void
    {
        $this->assertSame('Kata sandi yang Anda masukkan salah.', trans('auth.password'));
        $this->assertStringContainsString('Terlalu banyak percobaan masuk', trans('auth.throttle', ['seconds' => 30]));
        $this->assertStringContainsString('tautan pengaturan ulang kata sandi', trans('passwords.sent'));
        $this->assertStringContainsString('Sebelumnya', trans('pagination.previous'));
        $this->assertStringContainsString('Berikutnya', trans('pagination.next'));
        $this->assertStringNotContainsString('validation.', trans('validation.unique', ['attribute' => 'email']));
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
    }
}
