<?php

namespace App\Services;

use App\Exceptions\CheckoutException;
use App\Models\Bundle;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\PromoCode;
use App\Models\PromoCodeUsage;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Snap;

class CheckoutService
{
    /**
     * L-8 email: keputusan jalur email per transaksi (id => true bila email pembeli diurus jalur kwitansi FMS), diisi metode notifikasi
     * yang berjalan lebih dulu dan dibuang oleh notifyEnrollment. Hanya hidup selama SATU pelunasan (transactions:reconcile melunasi
     * banyak transaksi dalam satu proses).
     *
     * @var array<int|string, bool>
     */
    private array $jalurKwitansi = [];

    public function __construct()
    {
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = config('services.midtrans.is_production');
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    /**
     * Handle free course enrollment.
     *
     * @return Enrollment
     */
    public function handleFreeEnrollment(User $user, Course $course): Enrollment
    {
        // E17: masa akses menurut kursus (sekarang + durasi; pembelian ulang memperpanjang, tidak pernah memperpendek).
        $enrollment = Enrollment::grantByPurchase($user->id, $course->id);

        // Notifikasi hanya bila akses benar-benar baru (dibuat atau diaktifkan kembali).
        if (!$enrollment->wasRecentlyCreated && !$enrollment->wasChanged('status')) {
            return $enrollment;
        }

        try {
            $user->notify(new \App\Notifications\NewEnrollmentNotification($enrollment));
        } catch (\Exception $e) {
            Log::error('Failed to send enrollment notification: ' . $e->getMessage());
        }

        try {
            if ($course->instructor) {
                $course->instructor->notify(new \App\Notifications\InstructorNewEnrollmentNotification($user, $course));
            }
        } catch (\Exception $e) {
            Log::error('Failed to send instructor notification: ' . $e->getMessage());
        }

        return $enrollment;
    }

    /**
     * Transaksi pending yang sudah lewat 24 jam tidak dipakai ulang: token Snap-nya kedaluwarsa dan tombol
     * Bayar akan gagal tanpa jalan keluar. Ditandai 'expired' (webhook susulan tetap bisa melunasinya).
     *
     * Pengecualian (D3): transaksi bertanda "perlu tinjauan" TIDAK dibuang: uangnya mungkin sudah masuk dan admin
     * yang memutuskan. Ia tetap dikembalikan sebagai transaksi pending milik pembeli, sehingga pembeli juga tidak
     * bisa membuat transaksi baru ganda untuk kursus/bundle yang sama.
     */
    private function discardIfStale(?Transaction $existing): ?Transaction
    {
        if ($existing && $existing->needs_review_at) {
            return $existing;
        }

        if ($existing && $existing->created_at && $existing->created_at->copy()->addHours(24)->isPast()) {
            $existing->update(['status' => 'expired']);

            return null;
        }

        return $existing;
    }

    /**
     * Find existing pending transaction or create a new one for a course.
     *
     * Paket E (E1): $extra = kolom tambahan transaksi baru (elearning_ack_at, attribution) dan $deferToken = jangan minta
     * token Snap sekarang (layar 3 memintanya saat tombol Bayar, dengan `enabled_payments` sesuai metode pilihan).
     * Pemanggil lama (2 argumen) tidak berubah perilakunya.
     *
     * @return array{transaction: Transaction, is_existing: bool}
     * @throws CheckoutException
     */
    public function findOrCreateCourseTransaction(User $user, Course $course, array $extra = [], bool $deferToken = false): array
    {
        $existing = $this->discardIfStale(
            Transaction::where('user_id', $user->id)
                ->where('course_id', $course->id)
                ->whereNull('bundle_id')
                ->where('status', 'pending')
                ->latest()
                ->first()
        );

        if ($existing) {
            // Paket E (E1): pembeli baru saja mencentang persetujuan e-learning: catat pada transaksi lama yang belum punya.
            $this->fillMissingCheckoutMeta($existing, $extra);

            // Sedang ditinjau admin: tampilkan apa adanya (jangan minta token baru, jangan hapus).
            if ($existing->needs_review_at) {
                return ['transaction' => $existing, 'is_existing' => true];
            }

            // Token ditunda (E1): transaksi tanpa token milik alur layar 3 dibiarkan; token diminta saat tombol Bayar.
            if ($deferToken && empty($existing->snap_token) && (int) $existing->amount > 0) {
                return ['transaction' => $existing, 'is_existing' => true];
            }

            // Promo 100% menyisakan transaksi tanpa token (Snap tidak menerima gross_amount 0). Itu keadaan sah:
            // pembeli tinggal menekan "Selesaikan Transaksi", jangan dihapus.
            if (empty($existing->snap_token) && (int) $existing->amount > 0) {
                // Token baru = panggilan gateway. Bila konfigurasi Midtrans salah, tolak SEBELUM mencoba (galat SDK di
                // bawah menghapus baris ini); baris pending yang ada dibiarkan utuh.
                app(MidtransConfigCheck::class)->assertUsable('checkout.kursus.lanjut');

                $itemDetails = [
                    ['id' => $course->id, 'price' => (int) $existing->amount, 'quantity' => 1, 'name' => $this->itemName($course->title, 'Course')]
                ];
                try {
                    $snapToken = $this->generateSnapToken($existing, $itemDetails);
                    $existing->update(['snap_token' => $snapToken]);
                } catch (\Throwable $e) {
                    Log::error('Snap token regeneration failed (existing course transaction): ' . $e->getMessage());
                    $existing->delete();
                    throw new CheckoutException('Gagal memuat ulang pembayaran. Silakan coba lagi.');
                }
            }
            return ['transaction' => $existing, 'is_existing' => true];
        }

        // Konfigurasi Midtrans salah: jangan membuat baris transaksi baru sama sekali (pembeli diberi pesan jelas,
        // alasan teknis masuk log dengan kata kunci midtrans.config_invalid). Transaksi pending yang sudah punya
        // token tidak lewat sini, jadi pembeli tetap bisa melanjutkan pembayarannya.
        app(MidtransConfigCheck::class)->assertUsable('checkout.kursus.baru');

        $transactionCode = Transaction::generateCode('TRX');
        // Baris transaksi dan catatan kode awalnya (Transaction::saved) commit bersama atau batal bersama.
        $transaction = DB::transaction(fn () => Transaction::create([
            'user_id' => $user->id,
            'course_id' => $course->id,
            'code' => $transactionCode,
            'original_amount' => $course->price,
            'amount' => $course->price,
            'discount_amount' => 0,
            'status' => 'pending',
        ] + $this->checkoutMeta($extra)));

        if ($deferToken) {
            return ['transaction' => $transaction, 'is_existing' => false];
        }

        $itemDetails = [
            ['id' => $course->id, 'price' => (int) $course->price, 'quantity' => 1, 'name' => $this->itemName($course->title, 'Course')]
        ];

        try {
            $snapToken = $this->generateSnapToken($transaction, $itemDetails);
            $transaction->update(['snap_token' => $snapToken]);
        } catch (\Throwable $e) {
            Log::error('Snap token creation failed (course transaction): ' . $e->getMessage());
            $transaction->delete();
            throw new CheckoutException('Gagal memuat pembayaran. Silakan coba lagi.');
        }

        return ['transaction' => $transaction, 'is_existing' => false];
    }

    /**
     * Find existing pending transaction or create a new one for a bundle.
     *
     * @return array{transaction: Transaction, is_existing: bool}
     * @throws CheckoutException
     */
    public function findOrCreateBundleTransaction(User $user, Bundle $bundle, array $extra = []): array
    {
        if ($bundle->courses->isEmpty()) {
            throw new CheckoutException('Bundle ini belum memiliki kursus.');
        }

        $existing = $this->discardIfStale(
            Transaction::where('user_id', $user->id)
                ->where('bundle_id', $bundle->id)
                ->where('status', 'pending')
                ->latest()
                ->first()
        );

        if ($existing) {
            // Paket E (E1): persetujuan e-learning yang baru dicentang dicatat pada transaksi lama yang belum punya.
            $this->fillMissingCheckoutMeta($existing, $extra);

            // Sedang ditinjau admin: tampilkan apa adanya (jangan hapus/buat ulang).
            if ($existing->needs_review_at) {
                return ['transaction' => $existing, 'is_existing' => true];
            }

            // Transaksi gratis hasil promo 100% memang tanpa token; jangan dihapus (lihat catatan di atas).
            if (empty($existing->snap_token) && (int) $existing->amount > 0) {
                // Dibuat ulang berarti memanggil gateway: bila konfigurasi salah, tolak sebelum baris ini dihapus.
                app(MidtransConfigCheck::class)->assertUsable('checkout.bundle.lanjut');

                $existing->delete();
                // Return a signal to redirect back so it recreates
                throw new CheckoutException('REDIRECT_RECREATE');
            }
            return ['transaction' => $existing, 'is_existing' => true];
        }

        // Lihat catatan di findOrCreateCourseTransaction: tidak ada baris transaksi baru bila konfigurasi salah.
        app(MidtransConfigCheck::class)->assertUsable('checkout.bundle.baru');

        $bundleCourseIds = $bundle->courses->pluck('id')->toArray();
        $transactionCode = Transaction::generateCode('BDL');
        $transaction = DB::transaction(fn () => Transaction::create([
            'user_id' => $user->id,
            'bundle_id' => $bundle->id,
            'code' => $transactionCode,
            'original_amount' => $bundle->price,
            'amount' => $bundle->price,
            'discount_amount' => 0,
            'status' => 'pending',
        ] + $this->checkoutMeta($extra)));

        // L-6: pembagian harga per kursus lewat fungsi bersama (App\Support\BundleSplitter), yang juga dipakai payload FMS:
        // rata per kursus, sisa pembulatan ke item pertama, tidak pernah negatif, jumlah item = (int) harga bundle.
        $itemPrices = \App\Support\BundleSplitter::split($bundle->price, count($bundleCourseIds));
        $itemDetails = [];
        foreach ($bundle->courses->values() as $index => $course) {
            $itemDetails[] = [
                'id' => 'course-' . $course->id,
                'price' => $itemPrices[$index],
                'quantity' => 1,
                'name' => $this->itemName($course->title, 'Course'),
            ];
        }

        try {
            $snapToken = $this->generateSnapToken($transaction, $itemDetails);
            $transaction->update(['snap_token' => $snapToken]);
        } catch (\Throwable $e) {
            Log::error('Snap token creation failed (bundle transaction): ' . $e->getMessage());
            $transaction->delete();
            throw new CheckoutException('Gagal memuat pembayaran. Silakan coba lagi.');
        }

        return ['transaction' => $transaction, 'is_existing' => false];
    }

    /**
     * Satu-satunya titik panggil SDK Snap (bisa diganti pada tes). Galat SDK memuat isi respons gateway,
     * jadi pemanggil wajib membungkusnya dengan pesan yang aman ditampilkan.
     */
    public function requestSnapToken(array $params): string
    {
        return Snap::getSnapToken($params);
    }

    /**
     * Nama item untuk Snap: maksimal 50 KARAKTER, bukan byte. substr() bisa memotong di tengah karakter
     * multibyte (tanda pisah, kutip lengkung, huruf beraksen) sehingga json_encode SDK gagal dan Snap menolak.
     */
    private function itemName(?string $title, string $fallback): string
    {
        return mb_substr(trim((string) ($title ?: $fallback)), 0, 50);
    }

    /**
     * Paket E (E1): hanya kolom tambahan yang diizinkan untuk transaksi baru (persetujuan e-learning dan atribusi iklan).
     *
     * @return array<string, mixed>
     */
    private function checkoutMeta(array $extra): array
    {
        return array_intersect_key($extra, array_flip(['elearning_ack_at', 'elearning_ack_required', 'attribution', 'marketing_consent']));
    }

    /** Isi kolom tambahan yang masih kosong pada transaksi pending yang sudah ada (tidak pernah menimpa yang terisi). */
    private function fillMissingCheckoutMeta(Transaction $transaction, array $extra): void
    {
        $fill = [];
        foreach ($this->checkoutMeta($extra) as $column => $value) {
            if ($value !== null && $transaction->{$column} === null) {
                $fill[$column] = $value;
            }
        }

        if ($fill !== []) {
            $transaction->update($fill);
        }
    }

    /**
     * Paket E (E1): kode kanal Midtrans (`enabled_payments`) untuk metode pilihan layar 3, atau null bila fitur mati
     * (config checkout.carry_method_to_snap) atau metodenya tidak dikenal: Snap lalu menampilkan semua metode.
     *
     * @return list<string>|null
     */
    public function enabledPaymentsFor(?string $method, ?int $amount = null): ?array
    {
        if (! config('checkout.carry_method_to_snap') || $method === null) {
            return null;
        }

        // Di luar batas nominal kanal: jangan membatasi (Snap menampilkan semua metode), bukan token yang tidak bisa dibayar.
        if ($amount !== null && ! $this->methodAvailableFor($method, $amount)) {
            return null;
        }

        $channels = config("checkout.methods.{$method}.channels");

        return is_array($channels) && $channels !== [] ? array_values($channels) : null;
    }

    /** Apakah nominal ini berada dalam batas (min_amount/max_amount, bila ada) metode di layar 3. */
    public function methodAvailableFor(string $method, int $amount): bool
    {
        $config = config("checkout.methods.{$method}");

        if (! is_array($config)) {
            return false;
        }

        return $amount >= (int) ($config['min_amount'] ?? 0)
            && (! isset($config['max_amount']) || $amount <= (int) $config['max_amount']);
    }

    /**
     * Metode layar 3 yang bisa dipakai untuk nominal ini (urutan sesuai config).
     *
     * @return array<string, array<string, mixed>>
     */
    public function availableMethods(int $amount): array
    {
        return array_filter((array) config('checkout.methods'), fn ($config, $key) => $this->methodAvailableFor((string) $key, $amount), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Generate Midtrans Snap Token for a transaction.
     *
     * $enabledPayments (E1): batasi Snap ke kanal ini. Null = semua metode (perilaku lama).
     */
    public function generateSnapToken(Transaction $transaction, array $itemDetails, ?array $enabledPayments = null): string
    {
        $user = $transaction->user ?? auth()->user();

        $params = [
            'transaction_details' => [
                'order_id' => $transaction->code,
                'gross_amount' => (int) $transaction->amount,
            ],
            'customer_details' => [
                'first_name' => $user->name,
                'email' => $user->email,
            ],
            'item_details' => $itemDetails,
        ];

        if ($enabledPayments !== null) {
            $params['enabled_payments'] = $enabledPayments;
        }

        return $this->requestSnapToken($params);
    }

    /**
     * Kode promo yang dibatasi ke kursus tertentu (pivot course_promo_code) hanya boleh dipasang pada transaksi
     * kursus tersebut. Promo tanpa pembatasan berlaku untuk semua kursus dan bundle.
     *
     * @throws CheckoutException
     */
    private function assertPromoAppliesTo(PromoCode $promoCode, Transaction $transaction): void
    {
        if (!$promoCode->courses()->exists()) {
            return;
        }

        if ($transaction->bundle_id) {
            throw new CheckoutException('Kode promo ini hanya berlaku untuk kursus tertentu, bukan untuk bundle.');
        }

        if (!$promoCode->courses()->whereKey($transaction->course_id)->exists()) {
            throw new CheckoutException('Kode promo ini tidak berlaku untuk kursus ini.');
        }
    }

    /**
     * Minta token Snap untuk nominal baru di bawah kode transaksi baru. Dipanggil SEBELUM menulis ke DB:
     * bila gateway gagal, transaksi tetap utuh (nominal, kode, dan token lama saling cocok).
     *
     * @return array{code: string, snap_token: string}
     * @throws CheckoutException
     */
    private function regenerateSnap(Transaction $transaction, int $amount): array
    {
        // Pasang/lepas promo nominal > 0 meminta token baru: bila konfigurasi Midtrans pasti gagal, tolak dengan pesan yang
        // sama seperti checkout baru (bukan "Gagal memperbarui pembayaran" setelah gateway ditembak). Berjalan SEBELUM
        // menulis apa pun, jadi transaksi tetap utuh. Promo 100% tidak lewat sini (tanpa gateway).
        app(MidtransConfigCheck::class)->assertUsable('checkout.promo');

        $newCode = Transaction::generateCode($transaction->bundle_id ? 'BDL' : 'TRX');
        $itemName = $transaction->bundle_id
            ? $this->itemName($transaction->bundle?->title, 'Bundle')
            : $this->itemName($transaction->course?->title, 'Course');
        $user = $transaction->user ?? auth()->user();

        try {
            $snapToken = $this->requestSnapToken([
                'transaction_details' => [
                    'order_id' => $newCode,
                    'gross_amount' => $amount,
                ],
                'customer_details' => [
                    'first_name' => $user->name,
                    'email' => $user->email,
                ],
                'item_details' => [
                    [
                        'id' => $transaction->bundle_id ?? $transaction->course_id,
                        'price' => $amount,
                        'quantity' => 1,
                        'name' => $itemName,
                    ]
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Snap token regeneration failed for transaction ' . $transaction->id . ': ' . $e->getMessage());
            throw new CheckoutException('Gagal memperbarui pembayaran. Silakan coba lagi.');
        }

        return ['code' => $newCode, 'snap_token' => $snapToken];
    }

    /**
     * Kunci baris transaksi (SELECT ... FOR UPDATE) dan pastikan masih boleh diubah promonya. Dipanggil di awal
     * transaksi DB: urutan kunci SAMA dengan applyGatewayStatus (transaksi dulu, baru promo), sehingga webhook yang
     * datang bersamaan tidak bisa saling mengunci (deadlock) dan tidak bisa melunasi transaksi di tengah pergantian kode.
     *
     * @throws CheckoutException
     */
    private function lockForPromoChange(Transaction $transaction): Transaction
    {
        $tx = Transaction::whereKey($transaction->getKey())->lockForUpdate()->first();

        if (! $tx || $tx->status !== 'pending') {
            throw new CheckoutException('Transaksi ini tidak lagi menunggu pembayaran.');
        }

        if ($tx->needs_review_at) {
            throw new CheckoutException('Pembayaran untuk transaksi ini sedang ditinjau tim kami, jadi kode promo tidak dapat diubah. Silakan hubungi admin.');
        }

        return $tx;
    }

    /**
     * Apply promo code to a transaction with row locking to prevent race conditions.
     *
     * Kode transaksi berganti, jadi kode LAMA dicatat di transaction_codes (otomatis oleh Transaction::saved, di
     * transaksi DB yang sama) dan order Midtrans lama dibatalkan SETELAH commit sebagai usaha terbaik.
     *
     * @return array Result data for JSON response
     * @throws CheckoutException if validation fails or the gateway cannot issue a new token
     */
    public function applyPromoCode(Transaction $transaction, string $promoCodeStr): array
    {
        [$result, $supersededCode] = DB::transaction(function () use ($transaction, $promoCodeStr) {
            $tx = $this->lockForPromoChange($transaction);

            // Lock the promo code row to prevent concurrent usage beyond limit
            $promoCode = PromoCode::where('code', strtoupper($promoCodeStr))
                ->lockForUpdate()
                ->first();

            if (!$promoCode) {
                throw new CheckoutException('Kode promo tidak ditemukan.');
            }

            // Rupiah tidak punya sen dan Snap hanya menerima bilangan bulat: bulatkan di sini supaya nominal yang
            // disimpan, ditampilkan, dan ditagih Midtrans sama.
            $originalAmount = (int) round($tx->original_amount ?? $tx->amount);

            // Re-validate after locking (another user might have used it concurrently)
            $validationError = $promoCode->getValidationError($originalAmount, $tx->id);
            if ($validationError) {
                throw new CheckoutException($validationError);
            }

            $this->assertPromoAppliesTo($promoCode, $tx);

            $discountAmount = (int) round($promoCode->calculateDiscount($originalAmount));
            $finalAmount = max(0, $originalAmount - $discountAmount);

            if ($finalAmount > 0) {
                $snap = $this->regenerateSnap($tx, $finalAmount);
            } else {
                // Snap tidak bisa membuat token bernilai 0: transaksi gratis diselesaikan tanpa gateway.
                $snap = ['code' => Transaction::generateCode($tx->bundle_id ? 'BDL' : 'TRX'), 'snap_token' => null];
            }

            $supersededCode = $tx->code;

            // Satu penulisan setelah gateway sukses, jadi tidak ada keadaan setengah jadi.
            $tx->update([
                'promo_code_id' => $promoCode->id,
                'original_amount' => $originalAmount,
                'discount_amount' => $discountAmount,
                'amount' => $finalAmount,
                'code' => $snap['code'],
                'snap_token' => $snap['snap_token'],
            ]);
            $transaction->refresh();

            return [[
                'discount_label' => $promoCode->discount_label,
                'discount_amount' => $discountAmount,
                'final_amount' => $finalAmount,
                'formatted_discount' => 'Rp ' . number_format($discountAmount, 0, ',', '.'),
                'formatted_final' => 'Rp ' . number_format($finalAmount, 0, ',', '.'),
                'new_transaction_code' => $tx->code,
            ], $supersededCode];
        });

        $this->cancelSupersededOrder($supersededCode, $result['new_transaction_code']);

        return $result;
    }

    /**
     * Remove promo code from a transaction.
     *
     * @return array Result data for JSON response
     * @throws CheckoutException if the gateway cannot issue a new token (transaction is left untouched)
     */
    public function removePromoCode(Transaction $transaction): array
    {
        [$result, $supersededCode] = DB::transaction(function () use ($transaction) {
            $tx = $this->lockForPromoChange($transaction);

            $originalAmount = (int) round($tx->original_amount ?? $tx->amount);

            $snap = $this->regenerateSnap($tx, $originalAmount);
            $supersededCode = $tx->code;

            $tx->update([
                'promo_code_id' => null,
                'discount_amount' => 0,
                'amount' => $originalAmount,
                'code' => $snap['code'],
                'snap_token' => $snap['snap_token'],
            ]);
            $transaction->refresh();

            return [[
                'original_amount' => $originalAmount,
                'formatted_amount' => 'Rp ' . number_format($originalAmount, 0, ',', '.'),
                'new_transaction_code' => $tx->code,
            ], $supersededCode];
        });

        $this->cancelSupersededOrder($supersededCode, $result['new_transaction_code']);

        return $result;
    }

    /**
     * Batalkan order Midtrans untuk kode yang baru saja diganti (usaha terbaik; SETELAH commit dan di luar transaksi DB).
     *
     * Aturan keselamatan (jangan sampai pembayaran yang sedang berlangsung hilang tanpa terdeteksi):
     *  - hanya dibatalkan bila Midtrans melaporkan status persis 'pending' (mis. VA/QRIS sudah dibuat, belum dibayar).
     *    Order yang tidak dikenal Midtrans (token belum dipakai), 'capture', 'authorize', 'settlement' atau status
     *    lain TIDAK disentuh: capture/authorize kartu masih bisa dibatalkan Midtrans (void) dan itu akan menghapus
     *    pembayaran yang sebenarnya sudah dilakukan pembeli;
     *  - bila Midtrans menolak karena sudah settlement, tidak ada yang hilang: webhook settlement untuk kode lama
     *    ditangani applyGatewayStatus (transaction_codes);
     *  - kegagalan apa pun (timeout, penolakan, galat) hanya dicatat, TIDAK menggagalkan pemasangan promo.
     * Dapat dimatikan dengan MIDTRANS_CANCEL_SUPERSEDED=false.
     */
    private function cancelSupersededOrder(string $oldCode, string $newCode): void
    {
        // Tanpa kunci server tidak ada yang bisa ditanyakan ke Midtrans (mis. lingkungan lokal/tes tanpa konfigurasi).
        if ($oldCode === $newCode
            || ! config('services.midtrans.cancel_superseded', true)
            || trim((string) config('services.midtrans.server_key')) === '') {
            return;
        }

        try {
            $response = $this->requestMidtransStatus($oldCode, 10);
            $status = $response->successful() ? (string) $response->json('transaction_status') : '';

            if ($status !== 'pending') {
                Log::info('Midtrans: order lama tidak dibatalkan (bukan pending di Midtrans)', [
                    'code' => $newCode,
                    'old_code' => $oldCode,
                    'gateway_status' => $status !== '' ? $status : 'tidak ada',
                ]);

                return;
            }

            $this->cancelGatewayOrder($oldCode);
        } catch (\Throwable $e) {
            Log::warning('Midtrans: gagal membatalkan order lama (diabaikan)', [
                'code' => $newCode,
                'old_code' => $oldCode,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** Satu-satunya titik panggil API pembatalan SDK (bisa diganti pada tes; tidak pernah dipanggil dari tes). */
    public function cancelGatewayOrder(string $orderCode): void
    {
        \Midtrans\Transaction::cancel($orderCode);
    }

    /**
     * Handle payment success callback (pembeli kembali dari Midtrans): cek status ke Midtrans lalu
     * terapkan lewat jalur yang sama dengan webhook dan aksi admin (applyGatewayStatus).
     *
     * $paidCode diisi bila pembeli kembali dari token LAMA (kode yang sudah diganti): yang diperiksa ke Midtrans
     * adalah kode itu, lalu diterapkan lewat applyGatewayStatus (yang mengenali kode lama dan mencocokkan nominalnya).
     *
     * @return bool True if the transaction is paid
     */
    public function handlePaymentSuccess(Transaction $transaction, ?string $paidCode = null): bool
    {
        if ($transaction->isPaid()) {
            return true;
        }

        // D3: bertanda perlu tinjauan = admin yang memutuskan; halaman sukses tidak boleh melunasinya sendiri.
        if ($transaction->fresh()?->needs_review_at) {
            return false;
        }

        try {
            if ($paidCode === null && (float) $transaction->amount <= 0) {
                $outcome = $this->applyGatewayStatus($transaction, [
                    'transaction_status' => 'settlement',
                    'gross_amount' => 0,
                    'payment_type' => 'free',
                    'status_message' => 'Free transaction via promo',
                ]);
            } else {
                $gateway = $this->fetchMidtransStatus($paidCode ?? $transaction->code);
                if ($gateway === null) {
                    return false;
                }

                if ($paidCode !== null) {
                    $gateway['order_id'] = $paidCode;
                }

                $outcome = $this->applyGatewayStatus($transaction, $gateway);
            }

            return in_array($outcome, ['paid', 'already_paid'], true);
        } catch (\Exception $e) {
            Log::error('Midtrans verification failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Panggilan mentah ke API status Midtrans (GET /v2/{order_id}/status). Dipisah dari fetchMidtransStatus supaya
     * pemanggil yang perlu membedakan 404 (order tidak ada), 401 (kunci salah), 429 dan 5xx (rekonsiliasi, admin)
     * dapat membaca kode HTTP-nya.
     */
    public function requestMidtransStatus(string $orderId, ?int $timeout = null): Response
    {
        $apiUrl = config('services.midtrans.is_production')
            ? 'https://api.midtrans.com/v2/' . $orderId . '/status'
            : 'https://api.sandbox.midtrans.com/v2/' . $orderId . '/status';

        $http = Http::withBasicAuth((string) config('services.midtrans.server_key'), '');

        if ($timeout !== null) {
            $http = $http->timeout($timeout);
        }

        return $http->get($apiUrl);
    }

    /** Batas waktu (detik) panggilan status Midtrans untuk layar menunggu bayar. Hanya pembungkus bertembolok ini; jalur pelunasan D3 tetap memakai bawaan. */
    public const WAITING_STATUS_TIMEOUT = 8;

    /**
     * Paket E (E16): status Midtrans dengan cache pendek per order_id, untuk layar menunggu bayar yang diperiksa berkala oleh
     * banyak pembeli. Hanya jawaban SUKSES yang memuat `transaction_status` yang disimpan ($ttl detik). Jawaban tanpa status
     * (404, atau HTTP 200 berisi status_code 404) disimpan singkat sebagai "belum ada" (15 detik); gangguan (galat koneksi,
     * timeout, 5xx, 429) disimpan 30 detik sebagai "gagal" supaya banyak tab tidak menumpuk panggilan yang menahan worker PHP.
     * Timeout pendek (WAITING_STATUS_TIMEOUT) dan penangkapan galat hanya di sini: handlePaymentSuccess() tetap bertanya langsung
     * lewat fetchMidtransStatus() dengan perilaku lama, dan galatnya tetap ditangani pemanggilnya.
     *
     * @return array|null null bila belum ada tagihan atau Midtrans tidak menjawab (tampilan ramah, bukan error 500)
     */
    public function fetchMidtransStatusCached(string $orderId, int $ttl = 60): ?array
    {
        $key = 'midtrans-status:'.$orderId;
        $hit = Cache::get($key);

        if (is_array($hit)) {
            return $hit;
        }

        if (Cache::has($key.':miss') || Cache::has($key.':down')) {
            return null;
        }

        try {
            $response = $this->requestMidtransStatus($orderId, self::WAITING_STATUS_TIMEOUT);
        } catch (\Throwable $e) {
            // Hanya kelas galat yang dicatat: pesan koneksi bisa memuat alamat/URL.
            Log::warning('midtrans.status_unreachable', ['order_id' => $orderId, 'exception' => $e::class]);
            Cache::put($key.':down', 1, 30);

            return null;
        }

        $data = $response->successful() ? $response->json() : null;

        if (is_array($data) && is_string($data['transaction_status'] ?? null) && $data['transaction_status'] !== '') {
            Cache::put($key, $data, $ttl);

            return $data;
        }

        if ($response->serverError() || $response->status() === 429) {
            Log::warning('midtrans.status_unavailable', ['order_id' => $orderId, 'http_status' => $response->status()]);
            Cache::put($key.':down', 1, 30);
        } else {
            Cache::put($key.':miss', 1, 15);
        }

        return null;
    }

    /**
     * Ambil status transaksi dari API Midtrans (sumber otoritatif; body webhook tidak dipercaya).
     *
     * @return array|null null bila respons tidak sukses
     */
    public function fetchMidtransStatus(string $orderId): ?array
    {
        $response = $this->requestMidtransStatus($orderId);

        if (!$response->successful()) {
            return null;
        }

        $data = $response->json();

        return is_array($data) ? $data : null;
    }

    /**
     * Satu-satunya tempat status transaksi berubah akibat gateway atau aksi admin. Idempoten:
     * webhook, redirect pembeli, dan sinkronisasi admin boleh datang bersamaan atau berulang.
     *
     * Semuanya berjalan di bawah kunci baris transaksi (SELECT ... FOR UPDATE) di dalam satu transaksi DB; webhook
     * kode lama dan kode baru yang datang bersamaan saling menunggu di kunci itu, jadi akses, kuota promo, dan
     * notifikasi hanya terjadi sekali.
     *
     * Pembayaran lewat KODE LAMA (D3): bila $gateway['order_id'] bukan kode aktif transaksi, yang dibayar adalah token
     * Snap lama (kode yang sudah diganti oleh pasang/lepas promo). Lihat applyOldCodePayment.
     *
     * @return string paid | already_paid | underpaid | ignored | pending | failed | cancelled | expired
     *                | needs_review | duplicate_payment | old_code_ignored
     */
    public function applyGatewayStatus(Transaction $transaction, array $gateway): string
    {
        [$outcome, $newEnrollments] = DB::transaction(function () use ($transaction, $gateway) {
            $tx = Transaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            $gatewayStatus = (string) ($gateway['transaction_status'] ?? '');
            $new = Transaction::statusFromGateway($gatewayStatus, (string) ($gateway['fraud_status'] ?? 'accept'));

            // Diputuskan DI DALAM kunci: kode aktif bisa saja berganti antara pencarian webhook dan titik ini.
            $orderId = (string) ($gateway['order_id'] ?? '');
            if ($orderId !== '' && $orderId !== $tx->code) {
                return $this->applyOldCodePayment($tx, $orderId, $gateway, $new);
            }

            // Sudah lunas: tidak turun, tidak ada efek ulang.
            if ($tx->isPaid()) {
                if ($new === null) {
                    Log::warning('Midtrans: status pasca-lunas perlu ditinjau manual', [
                        'code' => $tx->code,
                        'gateway_status' => $gatewayStatus,
                    ]);
                }

                // Kode aktif lunas padahal transaksi sudah dilunasi lewat kode LAIN (mis. pembeli membayar token lama
                // lalu membayar lagi token aktif): uang masuk dua kali. Tidak ada efek ke akses/promo; hanya ditandai.
                if ($new === 'paid' && $orderId !== '' && $this->isDuplicateOfOtherCode($tx, $orderId, $gateway)) {
                    return ['duplicate_payment', null];
                }

                return ['already_paid', null];
            }

            if ($new === null) {
                return ['ignored', null];
            }

            $paymentType = $gateway['payment_type'] ?? $tx->payment_type;

            if ($new !== 'paid') {
                // D3: transaksi bertanda perlu tinjauan tetap 'pending' (admin yang memutuskan); kabar kedaluwarsa/batal
                // dari kode aktif tidak boleh melepaskannya dari penjagaan (mis. membuka jalan transaksi baru ganda).
                if ($tx->needs_review_at) {
                    Log::info('Midtrans: status non-lunas diabaikan karena transaksi bertanda perlu tinjauan', [
                        'code' => $tx->code,
                        'gateway_status' => $gatewayStatus,
                    ]);

                    return ['ignored', null];
                }

                $tx->update(['status' => $new, 'payment_type' => $paymentType, 'raw_response' => $gateway]);

                return [$new, null];
            }

            $paidAmount = (int) round((float) ($gateway['gross_amount'] ?? 0));
            if ($paidAmount < (int) $tx->amount) {
                Log::critical('Midtrans: nominal kurang dari tagihan, akses TIDAK dibuka', [
                    'code' => $tx->code,
                    'paid_amount' => $paidAmount,
                    'expected_amount' => (int) $tx->amount,
                ]);
                $tx->update(['raw_response' => $gateway]);

                return ['underpaid', null];
            }

            $tx->update(['status' => 'paid', 'payment_type' => $paymentType, 'raw_response' => $gateway]);
            if ($orderId !== '') {
                // Catat kode mana yang melunasi (pembeda webhook ulang vs pembayaran ganda lewat kode lain).
                TransactionCode::where('transaction_id', $tx->id)->where('code', $orderId)->whereNull('settled_at')
                    ->update(['settled_at' => now(), 'settled_outcome' => TransactionCode::OUTCOME_APPLIED]);
            }
            $this->recordPromoUsage($tx);

            return ['paid', $this->enrollFromTransaction($tx)];
        });

        // Notifikasi di LUAR transaksi DB: masuk antrean, worker bisa membacanya sebelum commit selesai.
        if ($outcome === 'paid') {
            $transaction->refresh();
            $this->sendPaymentNotifications($transaction);
            $this->notifyEnrollment($transaction, $newEnrollments ?? []);
            $this->trackPurchase($transaction);
            // Paket E (E7): permintaan invoice resmi ke tim finance (antrean, sekali per transaksi; galat tidak memengaruhi apa pun).
            app(FinanceInvoiceMailer::class)->send($transaction);
        }

        return $outcome;
    }

    /**
     * Pembayaran untuk order_id yang BUKAN kode aktif transaksi (token Snap lama, D3). Dipanggil di dalam kunci
     * baris transaksi.
     *
     * Aturan:
     *  - kode harus tercatat di transaction_codes milik transaksi ini; yang tidak dikenal diabaikan (tanpa efek);
     *  - status selain settlement/capture-accept (expire, cancel, deny, pending, ...) TIDAK mengubah transaksi induk:
     *    induknya mungkin sudah dibayar lewat kode lain atau masih menunggu kode barunya, jadi kedaluwarsa/batalnya
     *    token lama tidak boleh menghanguskan token aktif;
     *  - nominal Midtrans dibandingkan (dalam sen, bukan string) dengan nominal SAAT kode itu terbit. Tidak sama:
     *    tanda "perlu tinjauan", TANPA akses, dicatat ke log dengan kode transaksi (tanpa data pribadi);
     *  - cocok dan transaksi belum lunas: transaksi dilunasi dengan nominal/potongan/promo milik kode itu (yang
     *    sungguh dibayar pembeli), lalu efek biasa (promo, akses) lewat jalur yang sama dengan kode aktif;
     *  - cocok tetapi transaksi sudah lunas lewat kode lain (atau gratis/manual): pembayaran GANDA. Tidak ada akses,
     *    promo, atau email ganda; ditandai perlu tinjauan karena uang masuk dua kali;
     *  - pemrosesan pertama dicatat (settled_at/settled_outcome) sehingga webhook ulang tidak mengulang efek maupun log.
     *
     * @return array{0: string, 1: array|null}
     */
    private function applyOldCodePayment(Transaction $tx, string $orderId, array $gateway, ?string $new): array
    {
        $row = TransactionCode::where('transaction_id', $tx->id)->where('code', $orderId)->lockForUpdate()->first();

        if (! $row) {
            Log::warning('Midtrans: order_id bukan kode milik transaksi ini, diabaikan', [
                'code' => $tx->code,
                'order_id' => $orderId,
            ]);

            return ['ignored', null];
        }

        if ($new !== 'paid') {
            Log::info('Midtrans: status kode lama tidak mengubah transaksi', [
                'code' => $tx->code,
                'old_code' => $orderId,
                'gateway_status' => (string) ($gateway['transaction_status'] ?? ''),
            ]);

            return ['old_code_ignored', null];
        }

        if ($row->settled_at !== null) {
            return [match ($row->settled_outcome) {
                TransactionCode::OUTCOME_DUPLICATE => 'duplicate_payment',
                TransactionCode::OUTCOME_MISMATCH => 'needs_review',
                default => 'already_paid',
            }, null];
        }

        // Yang dibandingkan adalah yang DITAGIH Snap untuk kode itu (rupiah bulat; kode awal dari harga pecahan 99999.50
        // ditagih 99999), dalam sen, bukan teks: "150000", "150000.0", dan "150000.00" sama.
        $paid = Transaction::cents($gateway['gross_amount'] ?? 0);
        $expected = Transaction::snapCents($row->amount);

        // Kode gratis (nominal 0) tidak pernah punya order bayar di Midtrans (Snap menolak gross_amount 0): pembayaran
        // "lunas" untuknya janggal, jadi diperlakukan sebagai tidak cocok (tanpa akses, ditinjau).
        if ($paid !== $expected || $expected <= 0) {
            $row->update(['settled_at' => now(), 'settled_outcome' => TransactionCode::OUTCOME_MISMATCH]);
            $tx->markNeedsReview(sprintf(
                'Kode lama %s lunas di Midtrans Rp %s, tetapi nominal saat kode itu terbit Rp %s. Akses TIDAK diberikan; periksa dasbor Midtrans lalu putuskan.',
                $orderId, $this->rupiah($paid), $this->rupiah($expected)
            ));
            Log::critical('Midtrans: kode lama lunas dengan nominal berbeda, akses TIDAK dibuka (perlu tinjauan)', [
                'code' => $tx->code,
                'old_code' => $orderId,
                'paid_amount' => $paid / 100,
                'expected_amount' => $expected / 100,
            ]);

            return ['needs_review', null];
        }

        if ($tx->isPaid()) {
            $this->flagDuplicatePayment($tx, $row, $gateway);

            return ['duplicate_payment', null];
        }

        // Urutan kunci SAMA dengan applyPromoCode (transaksi sudah terkunci, lalu baris promo) dan kunci promo diambil
        // SEBELUM transactions.promo_code_id ditulis: penulisan itu membuat InnoDB mengambil kunci S pada baris promo
        // (cek FK), lalu recordPromoUsage meminta kunci X pada baris yang sama. Beberapa webhook kode lama berpromo
        // sama yang serentak saling menahan S sambil menunggu X (deadlock; webhook dijawab 500).
        $promoCode = $row->promo_code_id ? PromoCode::lockForUpdate()->find($row->promo_code_id) : null;

        $tx->update([
            'status' => 'paid',
            'payment_type' => $gateway['payment_type'] ?? $tx->payment_type,
            'raw_response' => $gateway,
            // Yang dibayar pembeli adalah nominal kode ini; promo hanya berlaku bila kode ini membawanya.
            'amount' => $row->amount,
            'discount_amount' => $row->discount_amount,
            'promo_code_id' => $row->promo_code_id,
        ]);
        $row->update(['settled_at' => now(), 'settled_outcome' => TransactionCode::OUTCOME_APPLIED]);

        if ($this->recordPromoUsage($tx) && $promoCode) {
            $this->flagPromoQuotaExceeded($tx, $promoCode->refresh(), $orderId);
        }

        Log::notice('Midtrans: transaksi dilunasi lewat kode lama', ['code' => $tx->code, 'old_code' => $orderId]);

        return ['paid', $this->enrollFromTransaction($tx)];
    }

    /**
     * Pembayaran lewat kode lama membawa promonya kembali setelah slot kuotanya dipakai pembeli lain (pembeli melepas
     * promo: slot dibebaskan, padahal token berdiskon masih hidup). Uangnya sudah masuk, jadi akses TETAP diberikan dan
     * pemakaian tercatat apa adanya; yang ditambahkan adalah tanda supaya pemilik tahu kuota terlampaui.
     */
    private function flagPromoQuotaExceeded(Transaction $tx, PromoCode $promoCode, string $oldCode): void
    {
        if (! $promoCode->max_uses || $promoCode->used_count <= $promoCode->max_uses) {
            return;
        }

        $tx->markNeedsReview(sprintf(
            'Kuota promo %s terlampaui: kode lama %s lunas dengan promo itu setelah slot terakhirnya dipakai transaksi lain (terpakai %d dari batas %d). Akses TETAP diberikan karena uang sudah masuk; periksa kuota promo.',
            $promoCode->code, $oldCode, $promoCode->used_count, $promoCode->max_uses
        ));
        Log::warning('Midtrans: kuota promo terlampaui oleh pembayaran lewat kode lama (akses tetap diberikan)', [
            'code' => $tx->code,
            'old_code' => $oldCode,
            'promo' => $promoCode->code,
            'used_count' => $promoCode->used_count,
            'max_uses' => $promoCode->max_uses,
        ]);
    }

    /**
     * Kode aktif lunas di Midtrans sementara transaksi sudah dilunasi lewat kode lama (outcome 'applied'): tandai.
     * Idempoten: baris kode ditandai sehingga webhook ulang tidak mencatat/log lagi.
     */
    private function isDuplicateOfOtherCode(Transaction $tx, string $orderId, array $gateway): bool
    {
        $row = TransactionCode::where('transaction_id', $tx->id)->where('code', $orderId)->lockForUpdate()->first();

        if (! $row) {
            return false;
        }

        if ($row->settled_at !== null) {
            return $row->settled_outcome === TransactionCode::OUTCOME_DUPLICATE;
        }

        $paidVia = TransactionCode::where('transaction_id', $tx->id)
            ->where('code', '!=', $orderId)
            ->where('settled_outcome', TransactionCode::OUTCOME_APPLIED)
            ->value('code');

        if ($paidVia === null) {
            return false; // dilunasi manual/gratis/kode ini sendiri: perilaku lama (tidak ada tanda)
        }

        $this->flagDuplicatePayment($tx, $row, $gateway, $paidVia);

        return true;
    }

    private function flagDuplicatePayment(Transaction $tx, TransactionCode $row, array $gateway, ?string $paidVia = null): void
    {
        $row->update(['settled_at' => now(), 'settled_outcome' => TransactionCode::OUTCOME_DUPLICATE]);

        $paidVia ??= TransactionCode::where('transaction_id', $tx->id)
            ->where('code', '!=', $row->code)
            ->where('settled_outcome', TransactionCode::OUTCOME_APPLIED)
            ->value('code');

        $paid = Transaction::cents($gateway['gross_amount'] ?? 0);
        $tx->markNeedsReview(sprintf(
            'Pembayaran ganda: transaksi sudah lunas%s, tetapi kode %s juga lunas di Midtrans Rp %s. Uang masuk dua kali; tidak ada akses/promo/email ganda. Putuskan pengembalian dana lewat dasbor Midtrans.',
            $paidVia ? ' lewat kode '.$paidVia : ' ('.($tx->payment_type ?? 'tanpa jenis').')',
            $row->code,
            $this->rupiah($paid)
        ));
        Log::critical('Midtrans: pembayaran ganda untuk satu transaksi, perlu tinjauan', [
            'code' => $tx->code,
            'duplicate_code' => $row->code,
            'paid_via_code' => $paidVia,
            'amount' => $paid / 100,
        ]);
    }

    /** Sen -> "150.000" (rupiah tanpa sen; "99.999,50" hanya bila ada sen, supaya selisih kecil tidak tersamar pembulatan). */
    private function rupiah(int $cents): string
    {
        return number_format($cents / 100, $cents % 100 === 0 ? 0 : 2, ',', '.');
    }

    /**
     * Catat pemakaian promo tepat satu kali per transaksi (kunci unik transaction_id sebagai jaring pengaman).
     *
     * @return bool true bila pemakaian BARU dicatat (used_count naik)
     */
    private function recordPromoUsage(Transaction $transaction): bool
    {
        if (!$transaction->promo_code_id) {
            return false;
        }

        $promoCode = PromoCode::lockForUpdate()->find($transaction->promo_code_id);
        if (!$promoCode) {
            return false;
        }

        $usage = PromoCodeUsage::firstOrCreate(
            ['transaction_id' => $transaction->id],
            [
                'user_id' => $transaction->user_id,
                'promo_code_id' => $transaction->promo_code_id,
                'discount_amount' => $transaction->discount_amount,
                'used_at' => now(),
            ]
        );

        if ($usage->wasRecentlyCreated) {
            $promoCode->incrementUsage();

            return true;
        }

        return false;
    }

    /**
     * Beri akses (hanya DB, aman dipanggil di dalam transaksi) untuk kursus tunggal maupun bundle.
     *
     * @return Enrollment[] enrollment yang baru dibuat atau diaktifkan kembali (untuk notifikasi)
     */
    private function enrollFromTransaction(Transaction $transaction): array
    {
        $courseIds = [];
        if ($transaction->bundle_id) {
            $courseIds = $transaction->bundle?->courses()->pluck('courses.id')->all() ?? [];
        } elseif ($transaction->course_id) {
            $courseIds = [$transaction->course_id];
        }

        if ($courseIds === []) {
            // Bundle dihapus/kosong setelah pembeli membayar: uang masuk tetapi tidak ada akses yang bisa diberikan.
            Log::critical('Transaksi lunas tetapi tidak ada kursus untuk di-enroll; butuh tindak lanjut manual.', [
                'transaction_id' => $transaction->id,
                'code' => $transaction->code,
                'user_id' => $transaction->user_id,
                'bundle_id' => $transaction->bundle_id,
            ]);
        }

        $changed = [];
        foreach ($courseIds as $courseId) {
            // E17: tepat sekali per transaksi (hanya dipanggil saat transaksi berpindah ke lunas, di bawah kunci baris transaksi).
            $enrollment = Enrollment::grantByPurchase($transaction->user_id, $courseId);
            if ($enrollment->wasRecentlyCreated || $enrollment->wasChanged('status')) {
                $changed[] = $enrollment;
            }
        }

        return $changed;
    }

    /**
     * Notifikasi pendaftaran (dipanggil setelah commit). Instruktur hanya diberi tahu untuk kursus tunggal.
     *
     * @param Enrollment[] $enrollments
     */
    private function notifyEnrollment(Transaction $transaction, array $enrollments): void
    {
        // L-8 email: bila email pembeli diurus jalur kwitansi FMS, hanya notifikasi dalam aplikasi yang dibuat di sini.
        $via = false;
        try {
            $via = $this->jalurKwitansi[$transaction->getKey()] ??= app(\App\Services\Fms\FmsReceiptEmailPlanner::class)->plan($transaction);
        } catch (\Throwable $e) {
            Log::warning('fms.receipt_email_plan_failed', ['transaction_id' => (int) $transaction->getKey(), 'exception' => get_class($e)]);
        }

        foreach ($enrollments as $enrollment) {
            try {
                $notification = new \App\Notifications\NewEnrollmentNotification($enrollment);
                $transaction->user->notify($via ? $notification->hanyaKanal(['database']) : $notification);
            } catch (\Exception $e) {
                Log::error('Failed to send enrollment notification', ['transaction_code' => $transaction->code, 'exception' => get_class($e)]);
            }
        }

        if ($via) {
            app(\App\Services\Fms\FmsReceiptEmailPlanner::class)->recordNewEnrollments($transaction, $enrollments);
        }

        unset($this->jalurKwitansi[$transaction->getKey()]);

        if (!$transaction->bundle_id && $enrollments) {
            try {
                $course = $transaction->course;
                if ($course?->instructor) {
                    $course->instructor->notify(new \App\Notifications\InstructorNewEnrollmentNotification($transaction->user, $course));
                }
            } catch (\Exception $e) {
                Log::error('Failed to send instructor enrollment notification', ['transaction_code' => $transaction->code, 'exception' => get_class($e)]);
            }
        }
    }

    /**
     * Paket E (E2/E3): kabar konversi ke Meta/Google. Setelah commit, di luar transaksi DB, tepat sekali per transaksi
     * (hanya dari blok outcome === 'paid'). Galat apa pun tidak boleh mengubah hasil pembayaran.
     */
    private function trackPurchase(Transaction $transaction): void
    {
        try {
            app(\App\Services\Tracking\ConversionTracker::class)->purchase($transaction);
        } catch (\Throwable $e) {
            Log::warning('tracking.purchase_failed', ['transaction_code' => $transaction->code, 'exception' => get_class($e)]);
        }
    }

    /**
     * Send payment-related notifications (invoice + admin alerts).
     */
    private function sendPaymentNotifications(Transaction $transaction): void
    {
        // L-8 email: keputusan jalur email diambil di SINI (panggilan pertama pada blok lunas). Bila email pembeli diurus jalur kwitansi FMS,
        // kanal email Bukti Pembayaran dilewati dan notifikasi dalam aplikasi tetap dibuat. Galat apa pun -> jalur lama.
        $via = false;
        try {
            $via = $this->jalurKwitansi[$transaction->getKey()] = app(\App\Services\Fms\FmsReceiptEmailPlanner::class)->plan($transaction);
        } catch (\Throwable $e) {
            Log::warning('fms.receipt_email_plan_failed', ['transaction_id' => (int) $transaction->getKey(), 'exception' => get_class($e)]);
        }

        try {
            $notification = new \App\Notifications\PaymentInvoiceNotification($transaction);
            $transaction->user->notify($via ? $notification->hanyaKanal(['database']) : $notification);
        } catch (\Exception $e) {
            // Hanya kode transaksi dan kelas galat: pesan galat bisa memuat data penerima. Status transaksi tidak disentuh.
            Log::error('Failed to send invoice notification', ['transaction_code' => $transaction->code, 'exception' => get_class($e)]);
        }

        try {
            $admins = User::role('admin')->get();
            foreach ($admins as $admin) {
                $admin->notify(new \App\Notifications\AdminPaymentReceivedNotification($transaction));
            }
        } catch (\Exception $e) {
            Log::error('Failed to send admin payment notification', ['transaction_code' => $transaction->code, 'exception' => get_class($e)]);
        }
    }
}
