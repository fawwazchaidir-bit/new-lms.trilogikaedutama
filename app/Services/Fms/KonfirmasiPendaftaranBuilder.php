<?php

namespace App\Services\Fms;

use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\PaymentInvoiceNotification;
use Illuminate\Support\Collection;

/**
 * L-8 email: menyusun data siap pakai email (KonfirmasiPendaftaran, milik sisi email) dari transaksi, baris outbox, dan enrollment
 * pembeli PADA SAAT KIRIM. Hanya MEMBACA; tidak pernah menulis apa pun dan tidak menyentuh akses kelas.
 *
 * Aturan (judul dan URL mengikuti PaymentInvoiceNotification: judul paket untuk transaksi paket, judul kursus selain itu):
 *  - kelas = kursus transaksi (paket: kursus paket menurut urutan relasi). Tiap kelas memakai enrollment milik pembeli yang masih memberi
 *    akses (active/completed); kursus tanpa enrollment dilewati dan, bila tidak ada satu pun, KELAS_HILANG (tidak ada email palsu "Anda
 *    resmi terdaftar" untuk pembeli yang tidak punya akses);
 *  - masa akses per kelas = NewEnrollmentNotification::accessLine() apa adanya (tiga kalimatnya dikunci tes lama);
 *  - nominal = fms_outbox.gross_amount: rupiah bulat yang ditagih Midtrans, sama dengan PDF (BUKAN transactions.amount yang bisa
 *    berpecahan);
 *  - tanggal bayar = Transaction::paidMoment() (UTC; dirender WIB oleh email);
 *  - akunBaru = akun dibuat checkout tamu DAN ini pembelian lunas pertamanya (pembeli yang dulu masuk lewat checkout tamu lalu membeli
 *    lagi tidak membaca "akun dibuat otomatis").
 */
final class KonfirmasiPendaftaranBuilder
{
    /**
     * @param  string|null  $nomorKwitansi  persis nomor di fms_outbox.receipt_number; null = email konfirmasi tanpa lampiran
     *
     * @throws FmsReceiptEmailDataException PENGGUNA_HILANG, EMAIL_TIDAK_SAH, atau KELAS_HILANG
     */
    public function dariTransaksi(Transaction $transaction, FmsOutbox $sale, ?string $nomorKwitansi): KonfirmasiPendaftaran
    {
        $user = $transaction->user;

        if ($user === null) {
            throw new FmsReceiptEmailDataException(FmsReceiptEmailCodes::USER_MISSING);
        }

        if (filter_var(trim((string) $user->email), FILTER_VALIDATE_EMAIL) === false) {
            throw new FmsReceiptEmailDataException(FmsReceiptEmailCodes::EMAIL_INVALID);
        }

        $bundle = $transaction->bundle_id && $transaction->bundle ? $transaction->bundle : null;
        $courses = $this->courses($transaction, $bundle?->courses);

        $enrollments = $courses->isEmpty() ? collect() : Enrollment::query()
            ->where('user_id', $user->getKey())
            ->whereIn('course_id', $courses->pluck('id')->all())
            ->whereIn('status', Enrollment::ACCESS_STATUSES)
            ->get()
            ->keyBy('course_id');

        $kelas = [];

        foreach ($courses as $course) {
            $enrollment = $enrollments->get($course->getKey());

            if ($enrollment === null) {
                continue;
            }

            $kelas[] = [
                'judul' => (string) $course->title,
                'url' => route('classroom.show', $course->slug),
                'masaAkses' => NewEnrollmentNotification::accessLine($enrollment->expires_at, $course->renewableInLms()),
            ];
        }

        if ($kelas === []) {
            throw new FmsReceiptEmailDataException(FmsReceiptEmailCodes::COURSE_MISSING);
        }

        return new KonfirmasiPendaftaran(
            nama: (string) $user->name,
            email: trim((string) $user->email),
            judul: $bundle !== null ? (string) $bundle->title : (string) ($transaction->course->title ?? 'Kursus'),
            bundel: $bundle !== null,
            kelas: $kelas,
            mulaiUrl: $kelas[0]['url'],
            nomorKwitansi: $nomorKwitansi,
            metode: PaymentInvoiceNotification::labelFor($transaction->payment_type),
            nominal: (int) $sale->gross_amount,
            dibayarPada: $transaction->paidMoment(),
            akunBaru: $this->newAccount($transaction, (string) $user->created_via),
        );
    }

    /** @return Collection<int, \App\Models\Course> */
    private function courses(Transaction $transaction, ?Collection $bundleCourses): Collection
    {
        if ($bundleCourses !== null) {
            return $bundleCourses->values();
        }

        return $transaction->course !== null ? collect([$transaction->course]) : collect();
    }

    private function newAccount(Transaction $transaction, string $createdVia): bool
    {
        if ($createdVia !== 'guest_checkout') {
            return false;
        }

        return ! Transaction::query()
            ->where('user_id', $transaction->user_id)
            ->whereIn('status', Transaction::PAID_STATUSES)
            ->where('id', '<', $transaction->getKey())
            ->exists();
    }
}
