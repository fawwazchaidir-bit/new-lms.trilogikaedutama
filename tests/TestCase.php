<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Konfigurasi Midtrans uji yang VALID (sandbox) sebagai titik awal semua tes, apa pun isi .env mesin
        // pengembang atau CI (.env.example menaruh kunci kosong). CheckoutService menolak transaksi baru bila
        // konfigurasi tidak valid (MidtransConfigCheck), jadi tes pembayaran tidak boleh bergantung pada .env.
        // Tes yang butuh nilai lain cukup menimpanya dengan config([...]) setelah parent::setUp().
        config([
            'services.midtrans.server_key' => 'SB-Mid-server-uji-bawaan',
            'services.midtrans.client_key' => 'SB-Mid-client-uji-bawaan',
            'services.midtrans.is_production' => false,
        ]);
    }
}
