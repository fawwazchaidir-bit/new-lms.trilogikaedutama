<?php

namespace App\Services\Fms;

use App\Models\FmsOutbox;

/**
 * L-7 (tinjauan F-1): sidik jari ALASAN sebuah baris outbox, yaitu apa yang dilihat admin sebelum menekan Lepas atau Kirim ulang.
 * Dua tindakan itu MENYETUJUI alasan keadaan yang berlaku saat tombol ditekan (alasan_disetujui); tanpa sidik jari, tanda D3 yang
 * muncul sesudah halaman dimuat ikut disetujui diam-diam. Halaman menyimpan sidik jari saat dimuat (properti terkunci) dan
 * mengirimnya kembali; FmsOutboxActions membandingkannya dengan keadaan baris yang DIKUNCI dan menolak ('alasan_berubah') bila beda.
 *
 * Isi: status, alasan_kode, alasan_catatan, dan alasan keadaan yang SEKARANG dapat disetujui (FmsOutboxWriter::approvableReasons:
 * tanda D3, pembayaran ganda, manual, di atas batas, beserta catatannya). Hanya hash (sha1): tanpa data pembeli. Hanya membaca.
 */
final class FmsReasonToken
{
    public function __construct(private FmsOutboxWriter $writer) {}

    public function for(FmsOutbox $row): string
    {
        return sha1(implode('|', [
            (string) $row->status,
            (string) $row->alasan_kode,
            (string) $row->alasan_catatan,
            json_encode($this->writer->approvableReasons($row), JSON_UNESCAPED_UNICODE) ?: '',
        ]));
    }
}
