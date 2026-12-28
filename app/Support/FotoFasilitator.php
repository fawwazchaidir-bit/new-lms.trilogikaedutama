<?php

namespace App\Support;

use App\Models\InstructorProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * L-18b: satu-satunya penulis `instructor_profiles.photo_path`, dipakai admin (Edit Kursus) dan instruktur (Pengaturan Profil).
 * Baris profil dikunci saat ditulis, jadi dua simpanan bersamaan berakhir dengan "simpanan terakhir menang" tanpa berkas yatim:
 * masing-masing menghapus berkas yang benar-benar digantikannya, sesudah barisnya dikomit.
 */
final class FotoFasilitator
{
    public const FOLDER = 'program/instructors';

    public const AWALAN = 'storage/'.self::FOLDER.'/';

    /** Menyimpan foto baru untuk akun ini (profil dibuat bila belum ada). Berkas harus sudah lolos ProgramUploads::IMAGE_RULES. */
    public static function simpan(int $userId, UploadedFile $berkas): string
    {
        $baru = ProgramUploads::store($berkas, self::FOLDER);

        if (! str_starts_with($baru, self::AWALAN)) {
            throw new \RuntimeException('Foto fasilitator gagal disimpan ke disk publik.');
        }

        try {
            InstructorProfile::firstOrCreate(['user_id' => $userId]);
            $lama = self::tulis($userId, $baru);
        } catch (\Throwable $e) {
            self::hapusBerkas($baru);

            throw $e;
        }

        self::hapusBerkas($lama);

        return $baru;
    }

    /** Mengosongkan foto akun ini dan menghapus berkasnya; gelar dan bio tidak berubah. */
    public static function hapus(int $userId): void
    {
        self::hapusBerkas(self::tulis($userId, null));
    }

    /** Menghapus berkas unggahan fasilitator (aset lain tidak pernah disentuh). Usaha terbaik, dipanggil sesudah commit. */
    public static function hapusBerkas(?string $jalur): void
    {
        try {
            ProgramUploads::delete($jalur, self::AWALAN);
        } catch (\Throwable $e) {
            Log::warning('Pembersihan foto fasilitator gagal, berkas dibiarkan.', ['path' => $jalur, 'galat' => $e->getMessage()]);
        }
    }

    /** @return string|null jalur foto yang digantikan */
    private static function tulis(int $userId, ?string $jalur): ?string
    {
        return DB::transaction(function () use ($userId, $jalur) {
            $profil = InstructorProfile::where('user_id', $userId)->lockForUpdate()->first();
            $lama = $profil?->photo_path;
            $profil?->update(['photo_path' => $jalur]);

            return $lama;
        });
    }
}
