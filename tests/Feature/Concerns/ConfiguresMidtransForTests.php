<?php

namespace Tests\Feature\Concerns;

use App\Models\Transaction;
use App\Services\CheckoutService;

/**
 * Pembantu tes D11: konfigurasi Midtrans uji dengan kunci ACAK dan unik per tes (supaya tes bisa memastikan nilainya
 * tidak pernah bocor ke keluaran perintah, banner, log, atau pesan ke pembeli).
 */
trait ConfiguresMidtransForTests
{
    protected string $serverKey;

    protected string $clientKey;

    /** Parameter yang dikirim ke Snap (kosong = gateway tidak pernah dipanggil). */
    protected array $snapCalls = [];

    /** Panggil dari setUp() setelah parent::setUp(). */
    protected function setUpMidtransKeys(): void
    {
        // Huruf besar heksa + prefiks jenis: tidak mungkin kebetulan sama dengan teks keluaran perintah.
        $this->serverKey = 'SB-Mid-server-'.strtoupper(bin2hex(random_bytes(14)));
        $this->clientKey = 'SB-Mid-client-'.strtoupper(bin2hex(random_bytes(14)));
        $this->midtrans(['server' => $this->serverKey, 'client' => $this->clientKey, 'production' => false]);
    }

    /**
     * Atur konfigurasi Midtrans dan APP_URL/APP_ENV sekaligus; yang tidak disebut diberi nilai benar (sandbox, https).
     *
     * @param  array{server?: mixed, client?: mixed, production?: mixed, url?: string, env?: string}  $values
     */
    protected function midtrans(array $values): void
    {
        $values += ['server' => $this->serverKey, 'client' => $this->clientKey, 'production' => false, 'url' => 'https://lms.contoh.test', 'env' => 'testing'];

        config([
            'services.midtrans.server_key' => $values['server'],
            'services.midtrans.client_key' => $values['client'],
            'services.midtrans.is_production' => $values['production'],
            'app.url' => $values['url'],
            'app.env' => $values['env'],
        ]);
    }

    /** Konfigurasi production yang sepenuhnya benar, dengan kunci acak. */
    protected function validProduction(): void
    {
        $this->midtrans([
            'server' => 'Mid-server-'.strtoupper(bin2hex(random_bytes(14))),
            'client' => 'Mid-client-'.strtoupper(bin2hex(random_bytes(14))),
            'production' => true,
        ]);
    }

    /** Jadikan konfigurasi tidak valid: server key sandbox tetapi mode production (kunci server tetap terisi). */
    protected function breakConfig(): void
    {
        $this->midtrans(['production' => true]);
    }

    protected function fakeSnap(): void
    {
        $this->snapCalls = [];
        $this->partialMock(CheckoutService::class, function ($mock) {
            $mock->shouldReceive('requestSnapToken')->andReturnUsing(function (array $params) {
                $this->snapCalls[] = $params;

                return 'snap-'.count($this->snapCalls);
            });
        });
    }

    protected function pending($buyer, $course, array $attributes = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $buyer->id,
            'course_id' => $course?->id,
            'code' => Transaction::generateCode('TRX'),
            'original_amount' => 150000,
            'amount' => 150000,
            'discount_amount' => 0,
            'status' => 'pending',
            'snap_token' => 'tok-lama',
        ], $attributes));
    }

    /**
     * Tidak sedikit pun dari kunci boleh muncul: nilai utuh, 4 karakter awal, 4 karakter akhir, dan setiap potongan
     * 4 karakter yang memuat bagian acak kunci. Potongan yang seluruhnya berada di prefiks tetap ("SB-Mid-server-")
     * dilewati karena kata "server"/"client" memang ada di teks biasa.
     *
     * HANYA untuk haystack kecil dan berteks biasa (keluaran perintah, konteks log, teks banner): 4 karakter heksa acak
     * bisa kebetulan sama dengan data heksa di HTML satu halaman penuh (path SVG, id), sehingga tes menjadi gagal acak.
     * Untuk HTML satu halaman pakai assertNoLongKeyFragment().
     */
    protected function assertNoKeyFragment(string $haystack, string $key, string $where): void
    {
        $this->assertStringNotContainsString($key, $haystack, "nilai kunci utuh bocor di {$where}");
        $this->assertStringNotContainsString(substr($key, 0, 4), $haystack, "4 karakter awal kunci bocor di {$where}");
        $this->assertStringNotContainsString(substr($key, -4), $haystack, "4 karakter akhir kunci bocor di {$where}");

        $prefixLength = strrpos($key, '-') + 1;
        for ($i = 0; $i + 4 <= strlen($key); $i++) {
            if ($i + 4 <= $prefixLength) {
                continue;
            }
            $this->assertStringNotContainsString(substr($key, $i, 4), $haystack, "potongan kunci (posisi {$i}) bocor di {$where}");
        }
    }

    /**
     * Untuk HTML satu halaman penuh: kunci utuh, bagian acaknya, dan setiap potongan $length karakter bagian acak
     * (bukan 4: dengan ±40 potongan heksa 4 karakter di sebuah halaman admin, kebetulan sama itu ±0,1% per jalan).
     * Peluang kebetulan untuk potongan 12 karakter dari 28 karakter acak praktis nol, sedangkan kebocoran sungguhan
     * (nilai utuh, atau potongan panjang apa pun) tetap tertangkap.
     */
    protected function assertNoLongKeyFragment(string $haystack, string $key, string $where, int $length = 12): void
    {
        $random = substr($key, strrpos($key, '-') + 1);

        $this->assertStringNotContainsString($key, $haystack, "nilai kunci utuh bocor di {$where}");
        $this->assertStringNotContainsString($random, $haystack, "bagian acak kunci bocor di {$where}");
        for ($i = 0; $i + $length <= strlen($random); $i++) {
            $this->assertStringNotContainsString(substr($random, $i, $length), $haystack, "potongan {$length} karakter kunci (posisi {$i}) bocor di {$where}");
        }
    }
}
