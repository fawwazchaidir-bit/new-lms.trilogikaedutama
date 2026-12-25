<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Course;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * N6 (L-13b, permintaan pemilik atas audit #66): menghapus kategori HANYA bila tidak ada kursus, berstatus APA PUN, yang memakainya.
 *
 * Mengapa: courses.category_id adalah FK `ON DELETE SET NULL`. Tanpa penjagaan ini, menghapus kategori yang masih dipakai membuat
 * semua kursus di dalamnya diam-diam kehilangan kategorinya (tampil "-", hilang dari penyaring katalog) tanpa ada yang diberi tahu.
 *
 * Aturan (urutan penting, pola yang sama dengan HapusKursusAman):
 *  1. Transaksi DB, lalu baris kategori dikunci (`FOR UPDATE`). Kursus yang sedang dibuat atau dipindahkan ke kategori ini memegang
 *     kunci bersama pada baris kategori lewat pemeriksaan FK, sehingga hitungan di bawah dibaca SESUDAH ia selesai; kursus yang
 *     datang sesudah kunci ini gagal di FK (galat), bukan kehilangan kategorinya diam-diam. Terukur dengan dua proses di MariaDB
 *     10.11 dan MySQL 8.0: pola "hitung lalu hapus" tanpa kunci menghasilkan kursus tanpa kategori; pola terkunci tidak pernah.
 *  2. Jumlah kursus dihitung di server tepat sebelum hapus (bukan dari tampilan yang bisa usang), dan hanya dari baris `courses`
 *     (draf maupun tayang). Satu-satunya rujukan ke `categories` adalah courses.category_id dan Course tidak memakai SoftDeletes;
 *     tes HapusKategoriDipakaiTest memindai skema sehingga tabel baru yang merujuk kategori memutus tes sampai ditinjau.
 *  3. Cache `categories` dilupakan SESUDAH commit. Event model `deleted` melupakannya sebelum commit, dan pembaca di antara keduanya
 *     bisa mengisi ulang cache dengan daftar lama selama satu jam.
 */
final class HapusKategoriAman
{
    /** Pesan resmi penolakan (instruksi L-13 butir 9). {n} = jumlah kursus, bilangan polos tanpa pemisah ribuan. */
    public static function pesanDipakai(int $jumlah): string
    {
        return "Kategori ini masih dipakai {$jumlah} kursus. Pindahkan kursusnya ke kategori lain dulu.";
    }

    /**
     * @return string|null null = kategori terhapus; selain itu pesan penolakan resmi, dan data tidak tersentuh sama sekali.
     *
     * @throws ModelNotFoundException bila kategori tidak ada atau id bukan bilangan bulat positif (menjadi 404, seperti sebelumnya)
     */
    public static function hapus(mixed $id): ?string
    {
        // Id datang dari klien: hanya bilangan bulat positif (int, atau teks yang seluruhnya angka) yang dianggap id. Larik (whereKey
        // akan menjadi whereIn dan menghapus baris pertama yang cocok), bool, desimal, dan teks lain dianggap tidak ada (404). `\z`, bukan
        // `$`: di PCRE `$` juga cocok sebelum newline terakhir, sehingga "<id>\n" lolos dan (MariaDB dan MySQL 8 mengoersi teks itu ke
        // angka) menghapus kategori; temuan tinjauan F1.
        if (! (is_int($id) && $id > 0) && ! (is_string($id) && preg_match('/^[1-9][0-9]*\z/', $id) === 1)) {
            throw (new ModelNotFoundException)->setModel(Category::class);
        }

        $pesan = DB::transaction(function () use ($id) {
            $kategori = Category::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            $jumlah = Course::query()->where('category_id', $kategori->getKey())->count();

            if ($jumlah > 0) {
                return self::pesanDipakai($jumlah);
            }

            $kategori->delete();

            return null;
        });

        if ($pesan === null) {
            Cache::forget('categories');
        }

        return $pesan;
    }
}
