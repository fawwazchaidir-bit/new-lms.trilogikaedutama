<?php

namespace Tests\Feature\Akun;

use App\Exceptions\AturanAkunDilanggar;
use App\Livewire\Admin\UserManager;
use App\Services\PengelolaAkun;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-18a: isi otomatis pengelola kata sandi browser di panel admin. Kotak pencarian tidak boleh dianggap kolom nama pengguna, dan modal
 * Ubah Akun tidak boleh membuat akun target tertimpa email atau kata sandi admin yang sedang login.
 */
class IsiOtomatisBrowserTest extends TestCase
{
    use BangunAkun;
    use RefreshDatabase;

    /** Tidak disentuh L-18a (batasan instruksi: FMS); halamannya tidak memuat kolom kata sandi. */
    private const DIKECUALIKAN = ['fms-outbox.blade.php'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAkun();
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    private function isian(DOMXPath $xp, string $name): DOMElement
    {
        $hasil = $xp->query('//input[@name="'.$name.'"]');
        $this->assertSame(1, $hasil->length, "Isian {$name} harus tepat satu");

        return $hasil->item(0);
    }

    /** @return array<string, string> jalur relatif => isi */
    private function viewAdmin(): array
    {
        $hasil = [];
        foreach (['views/livewire/admin', 'views/admin'] as $folder) {
            $akar = resource_path($folder);
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($akar, \FilesystemIterator::SKIP_DOTS)) as $berkas) {
                if (str_ends_with($berkas->getFilename(), '.blade.php')) {
                    $hasil[$folder.substr($berkas->getPathname(), strlen($akar))] = file_get_contents($berkas->getPathname());
                }
            }
        }

        return $hasil;
    }

    public function test_semua_kotak_pencarian_admin_bertipe_search_tanpa_isi_otomatis_dan_bernama_unik(): void
    {
        $nama = [];

        foreach ($this->viewAdmin() as $jalur => $isi) {
            if (in_array(basename($jalur), self::DIKECUALIKAN, true)) {
                continue;
            }

            preg_match_all('/<input\b[^>]*wire:model\.live[^=]*="search\w*"[^>]*>/s', $isi, $cocok);

            foreach ($cocok[0] as $tag) {
                $this->assertStringContainsString('type="search"', $tag, $jalur);
                $this->assertStringContainsString('autocomplete="off"', $tag, $jalur);
                $this->assertSame(1, preg_match('/\sname="(cari-[a-z-]+)"/', $tag, $m), "{$jalur}: kotak pencarian butuh name cari-*");
                $nama[] = $m[1];
            }
        }

        $this->assertCount(15, $nama);
        $this->assertSame($nama, array_values(array_unique($nama)), 'name kotak pencarian unik');
    }

    public function test_kolom_email_dan_password_di_semua_view_admin_menolak_isi_otomatis(): void
    {
        $jumlah = 0;

        foreach ($this->viewAdmin() as $jalur => $isi) {
            preg_match_all('/<input\b[^>]*type="(email|password)"[^>]*>/s', $isi, $cocok, PREG_SET_ORDER);

            foreach ($cocok as [$tag, $tipe]) {
                $jumlah++;
                $this->assertStringContainsString('autocomplete="'.($tipe === 'email' ? 'off' : 'new-password').'"', $tag, $jalur);
                $this->assertDoesNotMatchRegularExpression('/\sname="(email|username|password)"/', $tag, $jalur);
            }
        }

        $this->assertSame(3, $jumlah, 'Hanya modal akun yang punya kolom email/password akun lain; formulir baru wajib memakai pola yang sama.');
    }

    public function test_modal_ubah_dan_tambah_akun_yang_dirender_memakai_atribut_yang_benar_dan_password_kosong(): void
    {
        $komponen = Livewire::actingAs($this->admin)->test(UserManager::class);

        foreach ([fn () => $komponen->call('edit', $this->peserta->id), fn () => $komponen->call('create')] as $buka) {
            $komponen->set('password', 'sisa-lama')->set('password_confirmation', 'sisa-lama');
            $buka();
            $komponen->assertSet('password', '')->assertSet('password_confirmation', '');

            $xp = $this->xpath($komponen->html());
            $email = $this->isian($xp, 'email-akun-target');
            $this->assertSame('email', $email->getAttribute('type'));
            $this->assertSame('off', $email->getAttribute('autocomplete'));

            foreach (['password-baru-akun', 'konfirmasi-password-baru-akun'] as $name) {
                $isian = $this->isian($xp, $name);
                $this->assertSame('password', $isian->getAttribute('type'));
                $this->assertSame('new-password', $isian->getAttribute('autocomplete'));
                $this->assertFalse($isian->hasAttribute('value'));
            }
        }
    }

    public static function pelakuDanVarianEmail(): array
    {
        return [
            'admin, persis' => ['admin', fn (string $e) => $e],
            'admin, huruf besar' => ['admin', fn (string $e) => strtoupper($e)],
            'superadmin, persis' => ['superadmin', fn (string $e) => $e],
        ];
    }

    #[DataProvider('pelakuDanVarianEmail')]
    public function test_mengubah_akun_lain_dengan_email_pelaku_ditolak_dan_data_target_tidak_berubah(string $kunci, \Closure $varian): void
    {
        $pelaku = $this->aktorAkun($kunci);
        $sebelum = (array) DB::table('users')->find($this->peserta->id);

        Livewire::actingAs($pelaku)->test(UserManager::class)
            ->call('edit', $this->peserta->id)
            ->set('name', 'Nama Tertimpa')
            ->set('email', $varian($pelaku->email))
            ->set('password', 'SandiAdmin123!')->set('password_confirmation', 'SandiAdmin123!')
            ->call('store')
            ->assertHasErrors('email')
            ->assertSee(PengelolaAkun::PESAN_EMAIL_PELAKU)
            ->assertSet('isOpen', true);

        $this->assertSame($sebelum, (array) DB::table('users')->find($this->peserta->id));
    }

    public function test_layanan_menolak_email_pelaku_walau_validasi_komponen_dilewati(): void
    {
        $sebelum = (array) DB::table('users')->find($this->peserta->id);

        try {
            app(PengelolaAkun::class)->perbarui($this->admin, $this->peserta, ['name' => 'X', 'email' => ' '.$this->admin->email, 'password' => 'SandiAdmin123!']);
            $this->fail('harus ditolak');
        } catch (AturanAkunDilanggar $e) {
            $this->assertSame(PengelolaAkun::PESAN_EMAIL_PELAKU, $e->getMessage());
        }

        $this->assertSame($sebelum, (array) DB::table('users')->find($this->peserta->id));
    }

    public function test_perubahan_wajar_tetap_berjalan_dan_email_akun_ketiga_tetap_ditolak_unik(): void
    {
        $komponen = Livewire::actingAs($this->admin)->test(UserManager::class)->call('edit', $this->peserta->id)
            ->set('email', $this->lain->email)->call('store')->assertHasErrors(['email' => 'unique']);

        $komponen->set('email', 'baru@example.test')->set('password', 'SandiBaru123!')->set('password_confirmation', 'SandiBaru123!')
            ->call('store')->assertHasNoErrors();

        $segar = $this->peserta->fresh();
        $this->assertSame('baru@example.test', $segar->email);
        $this->assertTrue(Hash::check('SandiBaru123!', $segar->password));
    }

    public function test_akun_sendiri_tetap_disimpan_lewat_profil_dengan_email_sendiri_dan_panel_mengarahkan_ke_profil(): void
    {
        $this->actingAs($this->admin)->patch(route('profile.update'), ['name' => 'Nama Admin Baru', 'email' => $this->admin->email])->assertSessionHasNoErrors();
        $this->assertSame('Nama Admin Baru', $this->admin->fresh()->name);

        // Panel (N13): akun staf sendiri tidak dikelola lewat panel (403), apa pun emailnya; bukan pesan isi otomatis.
        $this->expectException(AuthorizationException::class);
        app(PengelolaAkun::class)->perbarui($this->admin, $this->admin, ['email' => $this->admin->email]);
    }
}
