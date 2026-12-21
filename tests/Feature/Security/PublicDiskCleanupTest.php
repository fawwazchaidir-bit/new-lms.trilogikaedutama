<?php

namespace Tests\Feature\Security;

use App\Support\PublicDiskCleanup;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Keamanan: PublicDiskCleanup hanya menjaga bentuk jalur dan urutan pembersihan; sumber jalur (kolom baris database
 * yang sudah lolos otorisasi) dijaga oleh komponen pemanggil dan diuji di AdminThumbnail*Test.
 */
class PublicDiskCleanupTest extends TestCase
{
    public static function jalurLokalRelatif(): array
    {
        return [
            'thumbnail biasa' => ['thumbnails/abc123.jpg'],
            'tanpa folder' => ['abc123.jpg'],
            'folder bertingkat dan spasi' => ['program/12/flyer/poster akhir.webp'],
            'titik dua di nama berkas' => ['thumbnails/jam-10:30.jpg'],
            'titik tunggal di nama' => ['thumbnails/v1.2.final.jpg'],
        ];
    }

    public static function jalurTidakAman(): array
    {
        return [
            'null' => [null],
            'kosong' => [''],
            'spasi saja' => ['   '],
            'bukan string' => [123],
            'array' => [['thumbnails/a.jpg']],
            'url http' => ['http://contoh.test/a.jpg'],
            'url https huruf besar' => ['HTTPS://contoh.test/a.jpg'],
            'url protokol relatif' => ['//cdn.contoh.test/a.jpg'],
            'skema file' => ['file:///etc/passwd'],
            'skema data' => ['data:image/png;base64,AAAA'],
            'huruf drive' => ['C:\\Windows\\a.jpg'],
            'naik folder di depan' => ['../a.jpg'],
            'naik folder di tengah' => ['thumbnails/../../.env'],
            'naik folder yang kembali ke dalam' => ['x/../x/keep.jpg'],
            'karakter NUL' => ["thumbnails/a.jpg\0.png"],
            // Flysystem melempar CorruptedPathDetected untuk karakter kontrol/Unicode kategori C; galat itu tidak ditelan Laravel.
            'newline di ujung' => ["thumbnails/a.jpg\n"],
            'carriage return di ujung' => ["thumbnails/a.jpg\r"],
            'tab di tengah' => ["thumbnails/a\t.jpg"],
            'karakter DEL' => ["thumbnails/a\x7F.jpg"],
            'karakter lebar nol' => ["thumbnails/a\u{200B}.jpg"],
            'UTF-8 rusak' => ["thumbnails/a\xC3\x28.jpg"],
            // Skema boleh memuat titik, plus, dan minus (RFC 3986): wrapper seperti compress.zlib:// juga bukan berkas lokal.
            'skema bertitik' => ['compress.zlib://x/a.jpg'],
            'skema bertitik dan angka' => ['ssh2.sftp://u@h/a.jpg'],
            'skema dengan plus' => ['git+ssh://h/a.jpg'],
            // Keputusan konservatif: nama TELANJANG (tanpa folder) berformat "kata:sisa" tidak bisa dibedakan dari skema, jadi
            // dibiarkan yatim. Unggahan lewat aplikasi selalu berada di dalam folder dan bernama hash, jadi ini hanya
            // menyangkut data manual.
            'nama telanjang berformat skema' => ['jam-10:30.jpg'],
        ];
    }

    #[DataProvider('jalurLokalRelatif')]
    public function test_jalur_lokal_relatif_dikenali(string $path): void
    {
        $this->assertTrue(PublicDiskCleanup::isLocalRelative($path));
    }

    #[DataProvider('jalurTidakAman')]
    public function test_jalur_url_kosong_atau_keluar_folder_tidak_dikenali(mixed $path): void
    {
        $this->assertFalse(PublicDiskCleanup::isLocalRelative($path));
    }

    public function test_delete_replaced_menghapus_berkas_lama_yang_digantikan(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('thumbnails/lama.jpg', 'L');
        Storage::disk('public')->put('thumbnails/baru.jpg', 'B');

        PublicDiskCleanup::deleteReplaced('thumbnails/lama.jpg', 'thumbnails/baru.jpg');

        Storage::disk('public')->assertMissing('thumbnails/lama.jpg');
        Storage::disk('public')->assertExists('thumbnails/baru.jpg');
    }

    public function test_delete_replaced_tidak_menghapus_bila_tidak_ada_pengganti_atau_sama(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('thumbnails/lama.jpg', 'L');

        PublicDiskCleanup::deleteReplaced('thumbnails/lama.jpg', null);
        PublicDiskCleanup::deleteReplaced('thumbnails/lama.jpg', '');
        PublicDiskCleanup::deleteReplaced('thumbnails/lama.jpg', 'thumbnails/lama.jpg');
        PublicDiskCleanup::deleteReplaced(null, 'thumbnails/baru.jpg');

        Storage::disk('public')->assertExists('thumbnails/lama.jpg');
    }

    public function test_delete_replaced_menolak_jalur_yang_bukan_berkas_lokal_relatif(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('x/keep.jpg', 'K');
        Storage::disk('public')->put('thumbnails/baru.jpg', 'B');

        // Tanpa penjagaan, Flysystem merapikan "x/../x/keep.jpg" menjadi "x/keep.jpg" lalu menghapusnya.
        PublicDiskCleanup::deleteReplaced('x/../x/keep.jpg', 'thumbnails/baru.jpg');
        PublicDiskCleanup::deleteReplaced('https://contoh.test/x/keep.jpg', 'thumbnails/baru.jpg');
        PublicDiskCleanup::deleteReplaced('', 'thumbnails/baru.jpg');

        Storage::disk('public')->assertExists('x/keep.jpg');
    }

    public function test_delete_replaced_tidak_melempar_bila_penghapusan_gagal(): void
    {
        // Pembersihan berjalan SESUDAH baris dikomit: galat di sini tidak boleh membatalkan penyimpanan yang sudah sukses.
        $disk = \Mockery::mock();
        $disk->shouldReceive('delete')->once()->with('thumbnails/lama.jpg')->andThrow(new \RuntimeException('disk penuh'));
        Storage::shouldReceive('disk')->with('public')->andReturn($disk);
        Log::spy();

        PublicDiskCleanup::deleteReplaced('thumbnails/lama.jpg', 'thumbnails/baru.jpg');

        Log::shouldHaveReceived('warning')->once();
    }

    public function test_discard_unreferenced_tidak_melempar_bila_penghapusan_gagal(): void
    {
        // Dipanggil dari blok catch: galat pembersihan tidak boleh menutupi galat asli yang akan dilempar ulang.
        $disk = \Mockery::mock();
        $disk->shouldReceive('delete')->once()->with('thumbnails/baru.jpg')->andThrow(new \RuntimeException('disk penuh'));
        Storage::shouldReceive('disk')->with('public')->andReturn($disk);
        Log::spy();

        PublicDiskCleanup::discardUnreferenced('thumbnails/baru.jpg', fn () => false);

        Log::shouldHaveReceived('warning')->once();
    }

    public function test_discard_unreferenced_membuang_unggahan_yang_tidak_ditunjuk_baris(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('thumbnails/baru.jpg', 'B');

        PublicDiskCleanup::discardUnreferenced('thumbnails/baru.jpg', fn () => false);

        Storage::disk('public')->assertMissing('thumbnails/baru.jpg');
    }

    public function test_discard_unreferenced_membiarkan_berkas_yang_ditunjuk_baris_atau_bila_pengecekan_gagal(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('thumbnails/baru.jpg', 'B');

        PublicDiskCleanup::discardUnreferenced('thumbnails/baru.jpg', fn () => true);
        Storage::disk('public')->assertExists('thumbnails/baru.jpg');

        PublicDiskCleanup::discardUnreferenced('thumbnails/baru.jpg', fn () => throw new \RuntimeException('database mati'));
        Storage::disk('public')->assertExists('thumbnails/baru.jpg');

        PublicDiskCleanup::discardUnreferenced(null, fn () => false);
        PublicDiskCleanup::discardUnreferenced('../baru.jpg', fn () => false);
        Storage::disk('public')->assertExists('thumbnails/baru.jpg');
    }
}
