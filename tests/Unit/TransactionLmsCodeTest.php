<?php

namespace Tests\Unit;

use App\Models\Transaction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * L-17: Transaction::isLmsCode() adalah satu-satunya penentu "notifikasi ini milik LMS atau bukan" di webhook Midtrans.
 *
 * Salah ke arah mengabaikan kode LMS yang nyata = notifikasi uang dibuang (settlement terlambat, refund). Karena itu
 * tabel di bawah mengunci DUA arah: setiap bentuk kode yang pernah dihasilkan atau tersimpan HARUS cocok, dan
 * pesanan website utama, "Test notification URL" Midtrans, serta masukan aneh TIDAK boleh cocok.
 */
class TransactionLmsCodeTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function kodeLms(): array
    {
        return [
            'ULID TRX (Paket B2)' => ['TRX-01M9QFJ5ASCG3R8N36B96AF6DP'],
            'ULID BDL (bundel)' => ['BDL-01M9QFGGZPA7WPHPE9F8Q91D4R'],
            'ULID semua angka' => ['TRX-01234567890123456789012345'],
            'format lama TRX (time + rand 100..999)' => ['TRX-1793278988-474'],
            'format lama BDL' => ['BDL-1793278988-101'],
            'format lama dengan ekor 4 digit' => ['TRX-1793278988-4741'],
            'format lama + satu promo (-P<time>)' => ['TRX-1793278988-474-P1793279000'],
            'format lama + dua promo berantai (42 karakter)' => ['TRX-1793278988-474-P1793279000-P1793279042'],
            'bundel lama + promo' => ['BDL-1793278988-101-P1793279000'],
            'kode sintetis tes lama' => ['TRX-TANPA-BUKU-1'],
            'kode sintetis tes lama (tidak ada)' => ['TRX-TIDAK-ADA'],
            'kode dokumen' => ['TRX-UJI-0001'],
            'tepat 50 karakter (batas order_id Midtrans)' => ['TRX-' . 'A1234567890-1234567890-1234567890-123456789012'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function bukanKodeLms(): array
    {
        return [
            'pesanan uji "Test notification URL" Midtrans' => ['payment_notif_test_G123456789_abcdef01-2345-6789-abcd-ef0123456789'],
            'order website utama (ORD-)' => ['ORD-20261226-00123'],
            'order website utama (ORD- tahun)' => ['ORD-2026-0001'],
            'UUID' => ['6f1a0c1e-8b7d-4c1e-9a3b-0d6f5e4c3b2a'],
            'huruf kecil' => ['trx-01m9qfj5ascg3r8n36b96af6dp'],
            'campur huruf kecil' => ['TRX-01M9QFJ5ASCG3R8N36B96AF6Dp'],
            'spasi di ujung' => ['TRX-01M9QFJ5ASCG3R8N36B96AF6DP '],
            'spasi di awal' => [' TRX-01M9QFJ5ASCG3R8N36B96AF6DP'],
            'newline di ujung ($ akan menerimanya)' => ["TRX-01M9QFJ5ASCG3R8N36B96AF6DP\n"],
            'NUL di ujung' => ["TRX-01M9QFJ5ASCG3R8N36B96AF6DP\0"],
            'tab di tengah' => ["TRX-01M9QFJ5ASCG3R8N\t36B96AF6DP"],
            'awalan mirip (TRXX-)' => ['TRXX-01M9QFJ5ASCG3R8N36B96AF6DP'],
            'awalan mirip (XTRX-)' => ['XTRX-01M9QFJ5ASCG3R8N36B96AF6DP'],
            'awalan tanpa tanda hubung' => ['TRX01M9QFJ5ASCG3R8N36B96AF6DP'],
            'awalan saja' => ['TRX-'],
            'awalan lalu tanda hubung' => ['TRX--ABC'],
            'kosong' => [''],
            '5000 huruf tanpa awalan' => [str_repeat('Z', 5000)],
            'awalan benar tetapi melebihi 50 karakter' => ['TRX-' . str_repeat('A', 47)],
            'awalan benar dan sangat panjang' => ['TRX-' . str_repeat('A', 5000)],
            'tiga promo berantai (54 karakter, tidak mungkin ke Midtrans)' => ['TRX-1793278988-474-P1793279000-P1793279001-P1793279002'],
            'karakter mirip huruf T (Cyrillic)' => ["\u{0422}RX-01M9QFJ5ASCG3R8N36B96AF6DP"],
            'garis bawah' => ['TRX-01M9QFJ5ASCG3R8N36B96AF6D_'],
            'titik' => ['TRX-01M9QFJ5ASCG3R8N36B96AF6D.'],
            'JSON mentah' => ['{"order_id":"TRX-01M9QFJ5ASCG3R8N36B96AF6DP"}'],
            'dua kode digabung' => ['TRX-01M9QFJ5ASCG3R8N36B96AF6DP TRX-01M9QFJ5ASCG3R8N36B96AF6DQ'],
        ];
    }

    #[DataProvider('kodeLms')]
    public function test_bentuk_kode_lms_yang_pernah_ada_dikenali(string $code): void
    {
        $this->assertTrue(Transaction::isLmsCode($code), "Kode LMS nyata tidak boleh dianggap bukan LMS: {$code}");
    }

    #[DataProvider('bukanKodeLms')]
    public function test_yang_bukan_kode_lms_tidak_dikenali(string $code): void
    {
        $this->assertFalse(Transaction::isLmsCode($code));
    }

    public function test_kode_yang_dihasilkan_generateCode_selalu_dikenali_dan_muat_di_batas_midtrans(): void
    {
        for ($i = 0; $i < 300; $i++) {
            foreach (['TRX', 'BDL'] as $prefix) {
                $code = Transaction::generateCode($prefix);

                $this->assertTrue(Transaction::isLmsCode($code), $code);
                $this->assertLessThanOrEqual(50, strlen($code), 'order_id Midtrans maks. 50 karakter');
                $this->assertMatchesRegularExpression('/^' . $prefix . '-[0-9A-Z]{26}\z/', $code);
            }
        }
    }

    public function test_semua_bentuk_historis_yang_dibangkitkan_kode_lama_dikenali(): void
    {
        // Pembangkit CheckoutService sebelum Paket B2 (komit 72604ce): 'TRX-' . time() . '-' . rand(100, 999),
        // 'BDL-' . ..., dan pada pasang promo $transaction->code . '-P' . time() (dapat berantai).
        for ($i = 0; $i < 300; $i++) {
            $time = 1_770_000_000 + $i * 86_400;
            foreach (['TRX', 'BDL'] as $prefix) {
                $dasar = $prefix . '-' . $time . '-' . rand(100, 999);
                $satuPromo = $dasar . '-P' . ($time + 60);
                $duaPromo = $satuPromo . '-P' . ($time + 120);

                foreach ([$dasar, $satuPromo, $duaPromo] as $code) {
                    $this->assertLessThanOrEqual(50, strlen($code));
                    $this->assertTrue(Transaction::isLmsCode($code), $code);
                }
            }
        }
    }

    public function test_pola_ada_di_satu_tempat_dan_memakai_akhir_string_ketat(): void
    {
        $this->assertSame('/^(?:TRX|BDL)-[A-Z0-9][A-Z0-9-]{0,45}\z/', Transaction::LMS_CODE_PATTERN);
        $this->assertStringEndsWith('\z/', Transaction::LMS_CODE_PATTERN, 'pakai \z, bukan $ (yang menerima newline di ujung)');
    }
}
