<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Paket E (E5): isi halaman program yang diketik admin tidak boleh memuat frasa yang dilarang untuk produk E-Learning Mandiri
 * (config program_pages.forbidden_phrases: sesi live, sertifikat kompetensi BNSP, 16 JPL, dst.). Aturan yang sama dipindai
 * tes terhadap berkas view/config; ini menutup celah untuk teks yang masuk lewat admin. Bentuk penyangkalan ("tanpa sesi
 * live") lolos, sama dengan pemindai.
 */
class NoForbiddenClaims implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        foreach ((array) config('program_pages.forbidden_phrases', []) as $pattern) {
            if (preg_match('/'.str_replace('/', '\/', (string) $pattern).'/iu', $value, $m) === 1) {
                $fail('Teks ini memuat frasa "'.trim($m[0]).'" yang tidak boleh dipakai untuk kelas e-learning mandiri. Ubah kalimatnya (menyangkal, mis. "tanpa sesi live", diperbolehkan).');

                return;
            }
        }
    }
}
