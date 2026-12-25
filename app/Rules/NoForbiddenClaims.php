<?php

namespace App\Rules;

use App\Support\ProgramClaims;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Paket E (E5): isi halaman program yang diketik admin tidak boleh memuat klaim yang tidak benar untuk produk
 * E-Learning Mandiri. Dua golongan, keduanya dipindai tanpa peka huruf besar/kecil:
 *
 *  1. Frasa terlarang tetap (config program_pages.forbidden_phrases: sesi live, sertifikat kompetensi BNSP, 16 JPL, dst.).
 *     Aturan yang sama dipindai tes terhadap berkas view/config; ini menutup celah untuk teks yang masuk lewat admin.
 *  2. Klaim bersyarat (ProgramClaims::blockedClaims; keputusan pemilik 17 Des 2026): "sertifikat 2 halaman", "bonus",
 *     "kode potongan/diskon/alumni" diblokir selama kondisinya belum terpenuhi, dengan pesan yang menyebut alasannya.
 *
 * Bentuk penyangkalan ("tanpa sesi live", "tidak ada bonus") lolos, sama dengan pemindai.
 */
class NoForbiddenClaims implements ValidationRule
{
    /** @var array<string, array{pattern: string, reason: string}>|null klaim bersyarat yang sedang diblokir (dihitung sekali per aturan) */
    private ?array $conditional = null;

    /**
     * @param  int|list<int>|null  $courseIds  kursus tempat teks tampil (syarat "bonus"); profil fasilitator memberi semua kursus instrukturnya
     * @param  bool  $conditionalOnly  hanya klaim bersyarat; dipakai untuk teks yang boleh membicarakan program BNSP
     *                                 (mis. pertanyaan FAQ yang menanyakan hal yang dijawab "tidak") dan untuk testimoni
     * @param  list<string>  $except  nama klaim bersyarat yang tidak diperiksa pada kolom ini (two_pages, bonus, alumni_code);
     *                                hanya untuk kolom yang SUDAH tampil bersyarat di halaman, mis. teks "Isi Kelas" untuk bonus
     */
    public function __construct(private readonly int|array|null $courseIds = null, private readonly bool $conditionalOnly = false, private readonly array $except = []) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        if (! $this->conditionalOnly) {
            foreach ((array) config('program_pages.forbidden_phrases', []) as $pattern) {
                if (preg_match('/'.str_replace('/', '\/', (string) $pattern).'/iu', $value, $m) === 1) {
                    $fail('Teks ini memuat frasa "'.trim($m[0]).'" yang tidak boleh dipakai untuk kelas e-learning mandiri. Ubah kalimatnya (menyangkal, mis. "tanpa sesi live", diperbolehkan).');

                    return;
                }
            }
        }

        $this->conditional ??= array_diff_key(ProgramClaims::blockedClaims($this->courseIds), array_flip($this->except));

        foreach ($this->conditional as $claim) {
            if (preg_match('/'.str_replace('/', '\/', $claim['pattern']).'/iu', $value) === 1) {
                $fail($claim['reason']);

                return;
            }
        }
    }
}
