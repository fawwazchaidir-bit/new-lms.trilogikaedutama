<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\CourseCurriculum;
use App\Livewire\Admin\HelpCenter\ArticleManager;
use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Keamanan: removeArticleImage($imageUrl) di CourseCurriculum (dan ArticleManager Help Center) menghapus berkas
 * article-images/<basename> di disk publik berdasarkan URL kiriman browser. Folder itu dipakai bersama semua instruktur
 * dan Help Center, jadi instruktur pemilik SATU kursus bisa menghapus gambar lesson instruktur lain dan gambar halaman
 * Help Center publik. Memeriksa "URL ini tercatat di isi lesson sendiri" tidak cukup: isi lesson teks adalah HTML bebas
 * dari instruktur, jadi ia tinggal menyimpan lesson sendiri yang memuat <img> ke berkas orang lain.
 *
 * Perbaikan: removeArticleImage hanya membuang tag gambar dari isi editor; berkas fisik tidak pernah dihapus atas
 * perintah klien. Berkas yatim lebih murah daripada tautan putus (kebijakan yang sama dengan PublicDiskCleanup).
 */
class ArticleImageRemovalTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const GAMBAR_HELP_CENTER = 'article-images/img_help-center.webp';

    private const GAMBAR_MILIK_B = 'article-images/img_milik-b.webp';

    private const GAMBAR_MILIK_A = 'article-images/img_milik-a.webp';

    private const THUMBNAIL_B = 'thumbnails/milik-b.jpg';

    /** @return array{0: \App\Models\User, 1: \App\Models\Course, 2: \App\Models\Lesson} instruktur A, kursus A, lesson teks milik instruktur B */
    private function adegan(): array
    {
        Storage::fake('public');
        $instrukturA = $this->makeUser('instructor');
        $instrukturB = $this->makeUser('instructor');
        $kursusA = $this->makeCourse($instrukturA);
        $kursusB = $this->makeCourse($instrukturB);

        foreach ([self::GAMBAR_HELP_CENTER, self::GAMBAR_MILIK_B, self::GAMBAR_MILIK_A, self::THUMBNAIL_B] as $berkas) {
            Storage::disk('public')->put($berkas, 'ISI-'.$berkas);
        }

        $modulB = CourseModule::create(['course_id' => $kursusB->id, 'title' => 'Modul B', 'order' => 1]);
        $lessonB = Lesson::create([
            'module_id' => $modulB->id, 'title' => 'Artikel B', 'slug' => 'artikel-b', 'type' => 'text', 'order' => 1, 'duration' => 1,
            'content' => '<div><figure><img src="/storage/'.self::GAMBAR_MILIK_B.'" width="100%"></figure><br></div><p>teks artikel B</p>',
        ]);

        return [$instrukturA, $kursusA, $lessonB];
    }

    private function semuaBerkasMasihAda(): void
    {
        foreach ([self::GAMBAR_HELP_CENTER, self::GAMBAR_MILIK_B, self::GAMBAR_MILIK_A, self::THUMBNAIL_B] as $berkas) {
            Storage::disk('public')->assertExists($berkas);
        }
    }

    /** @return array<string, array{0: string}> */
    public static function urlGambarOrangLain(): array
    {
        return [
            'gambar Help Center, jalur relatif' => ['/storage/'.self::GAMBAR_HELP_CENTER],
            'gambar lesson instruktur lain, jalur relatif' => ['/storage/'.self::GAMBAR_MILIK_B],
            'gambar lesson instruktur lain, URL penuh' => ['http://localhost/storage/'.self::GAMBAR_MILIK_B],
            'keluar dari article-images lewat ../' => ['/storage/article-images/../'.self::THUMBNAIL_B],
        ];
    }

    #[DataProvider('urlGambarOrangLain')]
    public function test_instruktur_tidak_bisa_menghapus_berkas_gambar_orang_lain(string $url): void
    {
        [$instrukturA, $kursusA] = $this->adegan();

        Livewire::actingAs($instrukturA)->test(CourseCurriculum::class, ['course' => $kursusA])
            ->set('lessonContent', '<p>apa saja</p>')
            ->call('removeArticleImage', $url)
            ->assertHasNoErrors();

        $this->semuaBerkasMasihAda();
    }

    public function test_menyisipkan_gambar_orang_lain_ke_lesson_sendiri_tidak_membuka_penghapusan(): void
    {
        [$instrukturA, $kursusA] = $this->adegan();
        $url = '/storage/'.self::GAMBAR_MILIK_B;
        // Varian "hanya hapus bila URL tercatat di isi lesson sendiri" bisa dilewati: isi lesson adalah HTML bebas.
        $modulA = CourseModule::create(['course_id' => $kursusA->id, 'title' => 'Modul A', 'order' => 1]);
        Lesson::create([
            'module_id' => $modulA->id, 'title' => 'Artikel A', 'slug' => 'artikel-a', 'type' => 'text', 'order' => 1, 'duration' => 1,
            'content' => '<p>punya A</p><img src="'.$url.'">',
        ]);

        Livewire::actingAs($instrukturA)->test(CourseCurriculum::class, ['course' => $kursusA])
            ->set('lessonContent', '<p>punya A</p><img src="'.$url.'">')
            ->call('removeArticleImage', $url);

        $this->semuaBerkasMasihAda();
    }

    public function test_gambar_milik_instruktur_sendiri_hanya_dibuang_dari_isi_editor(): void
    {
        [$instrukturA, $kursusA] = $this->adegan();
        $url = '/storage/'.self::GAMBAR_MILIK_A;
        $isi = "<div><figure class='attachment'><img src='{$url}' width='100%'><figcaption></figcaption></figure><br></div><p>teks A</p>";

        Livewire::actingAs($instrukturA)->test(CourseCurriculum::class, ['course' => $kursusA])
            ->set('lessonContent', $isi)
            ->call('removeArticleImage', $url)
            ->assertSet('lessonContent', '<p>teks A</p>');

        // Berkas fisik dibiarkan: lesson di database bisa saja masih merujuknya sampai lesson disimpan (atau tidak pernah disimpan).
        $this->semuaBerkasMasihAda();
    }

    public function test_tag_img_lepas_dibuang_dari_isi_editor_tanpa_menyentuh_teks(): void
    {
        [$instrukturA, $kursusA] = $this->adegan();
        $url = '/storage/'.self::GAMBAR_MILIK_A;

        Livewire::actingAs($instrukturA)->test(CourseCurriculum::class, ['course' => $kursusA])
            ->set('lessonContent', "<p>sebelum</p><img src=\"{$url}\"><p>sesudah</p>")
            ->call('removeArticleImage', $url)
            ->assertSet('lessonContent', '<p>sebelum</p><p>sesudah</p>');
    }

    public function test_isi_editor_kosong_tidak_menghapus_apa_pun(): void
    {
        [$instrukturA, $kursusA] = $this->adegan();

        Livewire::actingAs($instrukturA)->test(CourseCurriculum::class, ['course' => $kursusA])
            ->set('lessonContent', '')
            ->call('removeArticleImage', '/storage/'.self::GAMBAR_MILIK_B);

        $this->semuaBerkasMasihAda();
    }

    // ------------------------------------------------------------------ ArticleManager (Help Center, admin saja)

    #[DataProvider('urlGambarOrangLain')]
    public function test_help_center_tidak_menghapus_berkas_atas_perintah_klien(string $url): void
    {
        $this->adegan();
        $admin = $this->makeUser('admin');

        Livewire::actingAs($admin)->test(ArticleManager::class)
            ->set('content', '<p>isi artikel</p>')
            ->call('removeArticleImage', $url)
            ->assertHasNoErrors();

        $this->semuaBerkasMasihAda();
    }

    public function test_help_center_membuang_tag_gambar_dari_isi_editor(): void
    {
        $this->adegan();
        $admin = $this->makeUser('admin');
        $url = '/storage/'.self::GAMBAR_HELP_CENTER;

        Livewire::actingAs($admin)->test(ArticleManager::class)
            ->set('content', "<div><figure class='attachment'><img src='{$url}' width='100%'><figcaption></figcaption></figure><br></div><p>isi</p>")
            ->call('removeArticleImage', $url)
            ->assertSet('content', '<p>isi</p>');

        $this->semuaBerkasMasihAda();
    }
}
