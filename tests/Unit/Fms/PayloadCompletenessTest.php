<?php

namespace Tests\Unit\Fms;

use App\Models\FmsOutbox;
use App\Services\Fms\PayloadCompleteness;
use Tests\TestCase;

/**
 * L-7: kelengkapan payload beku sebuah baris 'sale' (fungsi murni). Menentukan apakah Lepas ke antrean mengirim payload apa
 * adanya atau harus membangunnya ulang, dan tidak pernah membuka data pembeli pada penyebab yang dikembalikan.
 */
class PayloadCompletenessTest extends TestCase
{
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'event' => 'sale.paid', 'source' => 'lms_checkout', 'lms_transaction_id' => 4567, 'order_id' => 'TRX-A',
            'midtrans_transaction_id' => null, 'paid_at' => '2027-01-12T14:03:22+07:00', 'payment_method' => 'qris', 'gross_amount' => 300000,
            'voucher_code' => null, 'buyer' => ['name' => 'Pembeli Rahasia', 'email' => 'rahasia@example.test'], 'company' => null,
            'items' => [
                ['product_code' => 'EL-A', 'lms_course_id' => 1, 'title' => 'A', 'list_price' => 150000, 'discount' => 0, 'net_amount' => 150000,
                    'access_start' => '2027-01-12T14:03:22+07:00', 'access_end' => '2028-01-12T14:03:22+07:00'],
                ['product_code' => 'EL-B', 'lms_course_id' => 2, 'title' => 'B', 'list_price' => 150000, 'discount' => 0, 'net_amount' => 150000,
                    'access_start' => '2027-01-12T14:03:22+07:00', 'access_end' => '2028-01-12T14:03:22+07:00'],
            ],
        ], $overrides);
    }

    private function row(?array $payload, array $attributes = []): FmsOutbox
    {
        $json = $payload === null ? null : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return (new FmsOutbox)->forceFill(array_merge([
            'transaction_id' => 4567, 'order_id' => 'TRX-A', 'gross_amount' => 300000,
            'payload_json' => $json, 'payload_sha256' => $json === null ? null : hash('sha256', $json),
        ], $attributes));
    }

    public function test_payload_lengkap_tidak_punya_masalah(): void
    {
        $this->assertSame([], PayloadCompleteness::problems($this->row($this->payload())));
    }

    public function test_payload_kosong_dan_tidak_terbaca(): void
    {
        $this->assertSame(['payload kosong (tidak dapat disusun saat baris dibuat)'], PayloadCompleteness::problems($this->row(null)));
        $this->assertSame(['payload kosong (tidak dapat disusun saat baris dibuat)'], PayloadCompleteness::problems($this->row(null, ['payload_json' => ''])));

        $broken = (new FmsOutbox)->forceFill(['transaction_id' => 1, 'order_id' => 'X', 'gross_amount' => 1, 'payload_json' => '{rusak', 'payload_sha256' => hash('sha256', '{rusak')]);
        $this->assertSame(['payload tidak terbaca sebagai JSON'], PayloadCompleteness::problems($broken));
    }

    public function test_kode_produk_kosong_disebut_per_item(): void
    {
        $payload = $this->payload();
        $payload['items'][1]['product_code'] = null;

        $this->assertSame(['kode produk belum diisi (item 2)'], PayloadCompleteness::problems($this->row($payload)));

        $payload['items'][0]['product_code'] = '  ';
        $this->assertSame(['kode produk belum diisi (item 1, 2)'], PayloadCompleteness::problems($this->row($payload)));
    }

    public function test_periode_akses_yang_belum_lengkap(): void
    {
        $payload = $this->payload();
        $payload['items'][0]['access_start'] = null;
        $this->assertSame(['periode akses belum lengkap (item 1)'], PayloadCompleteness::problems($this->row($payload)));

        $payload = $this->payload();
        $payload['items'][1]['access_end'] = '';
        $this->assertSame(['periode akses belum lengkap (item 2)'], PayloadCompleteness::problems($this->row($payload)));
    }

    public function test_net_amount_negatif_atau_bukan_bilangan_bulat(): void
    {
        $payload = $this->payload();
        $payload['items'][0]['net_amount'] = -1;
        $this->assertSame(['net_amount kosong atau negatif (item 1)'], PayloadCompleteness::problems($this->row($payload)));

        $payload = $this->payload();
        $payload['items'][0]['net_amount'] = '150000';
        $this->assertSame(['net_amount kosong atau negatif (item 1)'], PayloadCompleteness::problems($this->row($payload)));
    }

    public function test_jumlah_net_amount_harus_sama_dengan_gross_payload_dan_gross_baris(): void
    {
        $this->assertSame(['jumlah net_amount berbeda dari gross_amount'], PayloadCompleteness::problems($this->row($this->payload(['gross_amount' => 310000]))));
        $this->assertSame(['jumlah net_amount berbeda dari gross_amount'], PayloadCompleteness::problems($this->row($this->payload(), ['gross_amount' => 299999])));
    }

    public function test_identitas_payload_harus_sama_dengan_baris(): void
    {
        $this->assertSame(['lms_transaction_id pada payload berbeda dari baris'], PayloadCompleteness::problems($this->row($this->payload(['lms_transaction_id' => 1]))));
        $this->assertSame(['order_id pada payload berbeda dari baris'], PayloadCompleteness::problems($this->row($this->payload(['order_id' => 'TRX-LAIN']))));
    }

    public function test_sha256_yang_tidak_cocok_terdeteksi(): void
    {
        $this->assertSame(['payload_sha256 tidak cocok dengan isi payload'], PayloadCompleteness::problems($this->row($this->payload(), ['payload_sha256' => str_repeat('0', 64)])));
        $this->assertSame(['payload_sha256 tidak cocok dengan isi payload'], PayloadCompleteness::problems($this->row($this->payload(), ['payload_sha256' => null])));
    }

    public function test_daftar_item_kosong(): void
    {
        $this->assertSame(['daftar item kosong'], PayloadCompleteness::problems($this->row($this->payload(['items' => []]))));
    }

    public function test_penyebab_tidak_pernah_memuat_data_pembeli(): void
    {
        $payload = $this->payload(['lms_transaction_id' => 1]);
        $payload['items'][0]['product_code'] = null;
        $payload['items'][1]['access_start'] = null;

        $text = implode(' | ', PayloadCompleteness::problems($this->row($payload)));

        $this->assertStringNotContainsString('Rahasia', $text);
        $this->assertStringNotContainsString('rahasia@example.test', $text);
    }
}
