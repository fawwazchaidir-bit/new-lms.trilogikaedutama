<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Paket E (E5): unggahan gambar dari admin untuk halaman program (foto fasilitator, testimoni, kartu materi, poster, dst.).
 * Disimpan di disk publik di bawah `program/{id-kursus}/...` dan dirujuk sebagai `storage/program/...` (dipakai
 * ProgramContent::image). Hanya jpg/png/webp, maksimal 1 MB (aturan validasi ada di IMAGE_RULES). SVG ditolak (bisa membawa skrip).
 */
final class ProgramUploads
{
    /** Aturan validasi unggahan gambar program. */
    public const IMAGE_RULES = ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:1024'];

    public static function store(UploadedFile|TemporaryUploadedFile $file, string $directory): string
    {
        return 'storage/'.$file->store($directory, 'public');
    }

    /**
     * Hapus berkas lama HANYA bila itu unggahan admin di bawah $prefix (mis. "storage/program/12/"): aset berkas milik config
     * (public/images/program/...) dan jalur lain tidak pernah disentuh.
     */
    public static function delete(?string $path, string $prefix): void
    {
        if (is_string($path) && $path !== '' && str_starts_with($path, $prefix) && ! str_contains($path, '..')) {
            Storage::disk('public')->delete(substr($path, 8));
        }
    }

    public static function directory(int $courseId, string $sub = ''): string
    {
        return 'program/'.$courseId.($sub !== '' ? '/'.$sub : '');
    }

    public static function prefix(int $courseId, string $sub = ''): string
    {
        return 'storage/'.self::directory($courseId, $sub).'/';
    }
}
