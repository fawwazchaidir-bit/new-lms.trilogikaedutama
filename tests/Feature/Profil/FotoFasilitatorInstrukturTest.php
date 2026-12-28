<?php

namespace Tests\Feature\Profil;

use App\Livewire\Admin\CourseInstructorProfile;
use App\Livewire\User\FotoProfilFasilitator;
use App\Models\InstructorProfile;
use App\Models\User;
use App\Support\FotoFasilitator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Akun\BangunAkun;
use Tests\TestCase;

/** L-18b bagian C (keputusan U5 dan U6): instruktur mengatur foto fasilitatornya sendiri. */
class FotoFasilitatorInstrukturTest extends TestCase
{
    use BangunAkun;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->siapkanAkun();
    }

    private function gambar(string $nama = 'foto.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($nama, 400, 400);
    }

    private function unggah(User $pelaku): string
    {
        Livewire::actingAs($pelaku)->test(FotoProfilFasilitator::class)->set('photo', $this->gambar())->call('simpan')->assertHasNoErrors();

        return InstructorProfile::where('user_id', $pelaku->id)->value('photo_path');
    }

    /** @return list<string> */
    private function berkas(): array
    {
        return array_map(fn ($b) => 'storage/'.$b, Storage::disk('public')->allFiles(FotoFasilitator::FOLDER));
    }

    public function test_instruktur_mengunggah_foto_miliknya_dan_tampil_di_halaman_program(): void
    {
        $jalur = $this->unggah($this->pemilik);

        $this->assertStringStartsWith('storage/program/instructors/', $jalur);
        $this->assertSame([$jalur], $this->berkas());
        $this->assertSame(1, InstructorProfile::count(), 'hanya profil akun yang login');

        $this->kursus->update(['status' => 'published']);
        $this->bertindakSebagai(null)->get(route('courses.show', $this->kursus->slug))->assertOk()->assertSee($jalur);
    }

    public function test_foto_instruktur_lain_tidak_tersentuh_walau_payload_dipalsukan(): void
    {
        $milikLain = $this->unggah($this->lain);

        $komponen = Livewire::actingAs($this->pemilik)->test(FotoProfilFasilitator::class);
        $komponen->call('hapus', $this->lain->id);
        $komponen->set('photo', $this->gambar())->call('simpan', $this->lain->id)->assertHasNoErrors();

        $this->assertSame($milikLain, InstructorProfile::where('user_id', $this->lain->id)->value('photo_path'));
        $this->assertContains($milikLain, $this->berkas());

        // Satu-satunya properti yang bisa ditulis klien adalah berkasnya.
        $publik = array_filter((new \ReflectionClass(FotoProfilFasilitator::class))->getProperties(\ReflectionProperty::IS_PUBLIC), fn ($p) => $p->class === FotoProfilFasilitator::class);
        $this->assertSame(['photo'], array_values(array_map(fn ($p) => $p->getName(), $publik)));
    }

    public function test_bagian_foto_hanya_untuk_instruktur_dan_aksi_paksa_403(): void
    {
        $this->bertindakSebagai($this->pemilik)->get(route('profile.edit'))->assertOk()->assertSee('Foto profil fasilitator');

        foreach ([$this->peserta, $this->tanpaPeran, $this->admin, $this->superadmin] as $akun) {
            $this->bertindakSebagai($akun)->get(route('profile.edit'))->assertOk()->assertDontSee('Foto profil fasilitator');
            Livewire::actingAs($akun)->test(FotoProfilFasilitator::class)->assertForbidden();
        }

        // Snapshot milik instruktur yang dipakai akun lain, dan instruktur yang perannya dicabut di tengah sesi.
        $snapshot = $this->snapshotDariHalaman($this->pemilik, 'profile.edit', [], 'user.foto-profil-fasilitator');
        $jalur = $this->unggah($this->pemilik);
        $this->kirimLivewire($this->peserta, $snapshot, 'hapus')->assertForbidden();
        $this->gantiPeran($this->pemilik, 'student');
        $this->kirimLivewire($this->pemilik->fresh(), $snapshot, 'hapus')->assertForbidden();
        $this->assertSame([$jalur], $this->berkas());
    }

    public function test_svg_berkas_besar_dan_php_berekstensi_jpg_ditolak(): void
    {
        $lama = $this->unggah($this->pemilik);

        $buruk = [
            UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>'),
            $this->gambar()->size(1025),
            UploadedFile::fake()->createWithContent('shell.jpg', '<?php echo 1;')->mimeType('text/x-php'),
            null,
        ];

        foreach ($buruk as $berkas) {
            Livewire::actingAs($this->pemilik)->test(FotoProfilFasilitator::class)->set('photo', $berkas)->call('simpan')->assertHasErrors('photo');
        }

        $this->assertSame([$lama], $this->berkas());
    }

    public function test_mengganti_menghapus_berkas_lama_dan_menghapus_mengosongkan_foto_saja(): void
    {
        InstructorProfile::create(['user_id' => $this->pemilik->id, 'title' => 'Master Trainer', 'bio' => 'Bio admin']);
        $pertama = $this->unggah($this->pemilik);
        $kedua = $this->unggah($this->pemilik);
        $this->assertNotSame($pertama, $kedua);
        $this->assertSame([$kedua], $this->berkas());

        Livewire::actingAs($this->pemilik)->test(FotoProfilFasilitator::class)->assertSee('Hapus foto')->call('hapus')->assertDontSee('Hapus foto fasilitator?');

        $profil = InstructorProfile::where('user_id', $this->pemilik->id)->sole();
        $this->assertNull($profil->photo_path);
        $this->assertSame(['Master Trainer', 'Bio admin'], [$profil->title, $profil->bio], 'gelar dan bio tetap milik admin');
        $this->assertSame([], $this->berkas());
    }

    public function test_admin_tetap_bisa_mengganti_dan_menghapus_foto_dan_formulir_usang_tidak_membuang_foto_instruktur(): void
    {
        $admin = Livewire::actingAs($this->admin)->test(CourseInstructorProfile::class, ['course' => $this->kursus]);
        $instruktur = $this->unggah($this->pemilik);

        // Formulir admin dibuka SEBELUM instruktur mengunggah; menyimpan gelar saja tidak menghapus foto baru.
        Livewire::actingAs($this->admin);
        $admin->set('title', 'Master Trainer')->call('save')->assertHasNoErrors()->assertSet('photo_path', $instruktur);
        $this->assertSame([$instruktur], $this->berkas());

        $admin->set('photo', $this->gambar('admin.png'))->call('save')->assertHasNoErrors();
        $baru = InstructorProfile::where('user_id', $this->pemilik->id)->value('photo_path');
        $this->assertNotSame($instruktur, $baru);
        $this->assertSame([$baru], $this->berkas());

        $admin->call('removePhoto')->call('save');
        $this->assertSame([], $this->berkas());
        $this->assertSame('Master Trainer', InstructorProfile::where('user_id', $this->pemilik->id)->sole()->title);
    }

    public function test_penyimpanan_baris_gagal_tidak_meninggalkan_berkas_yatim(): void
    {
        $lama = $this->unggah($this->pemilik);
        InstructorProfile::updating(fn () => throw new \RuntimeException('basis data gagal'));

        try {
            FotoFasilitator::simpan($this->pemilik->id, $this->gambar());
            $this->fail('harus melempar');
        } catch (\RuntimeException $e) {
            $this->assertSame('basis data gagal', $e->getMessage());
        }

        $this->assertSame([$lama], $this->berkas());
    }
}
