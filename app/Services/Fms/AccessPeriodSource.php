<?php

namespace App\Services\Fms;

use App\Models\Course;
use App\Models\Transaction;

/**
 * L-7: sumber periode akses (access_start / access_end) yang dibeli sebuah transaksi untuk satu kursus.
 *
 *  - AccessPeriodCalculator   : keadaan enrollment SEBELUM pemberian akses (observer, saat transaksi baru lunas);
 *  - PostPurchasePeriodResolver : keadaan SESUDAH pemberian akses (backfill dan pembangunan ulang payload).
 *
 * Pembangun payload (SalePayloadBuilder::buildUsing) memakai sumber yang diberikan, jadi isi payload, urutan kunci, dan
 * pembagian bundle satu-satunya sumber untuk ketiga jalur.
 */
interface AccessPeriodSource
{
    public function periodFor(Transaction $transaction, Course $course): AccessPeriod;
}
