<?php

namespace App\Exceptions;

use DomainException;

/**
 * L-13b: aturan bisnis pengelolaan akun yang dilanggar oleh pengguna YANG BERWENANG (mis. menonaktifkan diri sendiri, mencabut
 * superadmin terakhir, menonaktifkan akun yang sudah nonaktif sebelum migrasi). Pesannya Bahasa Indonesia dan aman ditampilkan
 * apa adanya (tidak memuat data pribadi). Dilempar App\Services\PengelolaAkun SESUDAH otorisasi lolos dan SEBELUM menulis apa pun,
 * sehingga tidak ada efek samping. Komponen menjadikannya toast galat; perintah artisan menjadikannya keluaran galat.
 *
 * Bukan otorisasi: pihak yang tidak berwenang mendapat AuthorizationException (403), bukan pesan aturan ini.
 */
class AturanAkunDilanggar extends DomainException
{
}
