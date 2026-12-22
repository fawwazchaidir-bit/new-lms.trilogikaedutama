<?php

namespace Tests\Feature\Concerns;

/**
 * Pembantu tes: membandingkan isi kolom json tanpa bergantung pada URUTAN KUNCI objek.
 *
 * Alasan: MySQL 8 menormalkan objek JSON saat menyimpan (kunci diurut: yang lebih pendek lebih dulu, lalu menurut byte),
 * sedangkan MariaDB menyimpan teks aslinya apa adanya. Isinya sama, tetapi `assertSame` pada array asosiatif juga memeriksa
 * urutan kunci, sehingga tes yang lulus di MariaDB gagal di MySQL 8 (dan sebaliknya) tanpa ada bug aplikasi. Urutan kunci
 * objek JSON memang tidak bermakna; yang bermakna adalah nilai, tipe, jumlah kunci, dan urutan elemen DAFTAR.
 *
 * Karena itu kedua sisi dinormalkan lebih dulu: kunci array asosiatif diurutkan di semua kedalaman, sedangkan daftar
 * (`array_is_list`) dibiarkan urutannya (urutan elemen daftar tetap diperiksa). Sesudah itu dipakai `assertSame`, jadi tipe
 * dan nilai tetap ketat (angka 1 tidak sama dengan '1', null tidak sama dengan '', kunci kurang/lebih tetap gagal).
 *
 * Batas yang diketahui: objek berkunci bilangan bulat 0..n-1 yang tidak berurutan (mis. [1 => 'b', 0 => 'a']) diperlakukan
 * sama dengan daftar ['a', 'b'] karena pengurutan kunci mengubahnya menjadi daftar. Kolom json di aplikasi ini hanya berisi
 * objek berkunci teks atau daftar murni, jadi kasus itu tidak terjangkau; jangan andalkan pembanding ini untuk membedakannya.
 */
trait ComparesJsonColumns
{
    /**
     * `assertSame` untuk isi kolom json: urutan kunci objek diabaikan di semua kedalaman, selebihnya tetap ketat.
     */
    protected function assertSameJsonColumn(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertSame(
            $this->withSortedJsonKeys($expected),
            $this->withSortedJsonKeys($actual),
            $message,
        );
    }

    /**
     * Salinan nilai dengan kunci setiap array asosiatif diurutkan secara rekursif. Daftar (kunci 0..n-1 berurutan) tidak
     * diurutkan ulang, hanya isinya yang dinormalkan; nilai bukan array dikembalikan apa adanya.
     */
    protected function withSortedJsonKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $value = array_map(fn (mixed $item) => $this->withSortedJsonKeys($item), $value);

        if (! array_is_list($value)) {
            // SORT_STRING: urutan pasti dan tidak bergantung pada aturan perbandingan angka/teks campuran.
            ksort($value, SORT_STRING);
        }

        return $value;
    }
}
