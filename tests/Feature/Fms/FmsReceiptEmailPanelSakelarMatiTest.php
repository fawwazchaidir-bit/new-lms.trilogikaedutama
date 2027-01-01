<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsOutboxDetail;
use App\Livewire\Admin\FmsReceiptEmailPanel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\TestCase;

/**
 * L-8 email (tinjauan TSU-10): sakelar FMS_RECEIPT_EMAIL_ENABLED mati = perilaku persis seperti sebelum paket. Panel "Email konfirmasi dan
 * kwitansi" di halaman rincian outbox sebelumnya tetap memeriksa skema dan membaca fms_outbox dan fms_receipt_emails pada SETIAP render
 * walau fitur belum pernah dinyalakan. Kini panel kosong tanpa satu kueri ke tabel-tabel itu; begitu sakelar menyala panel tampil lagi
 * (baris lama tidak dihapus).
 */
class FmsReceiptEmailPanelSakelarMatiTest extends TestCase
{
    use MembuatBarisEmailKwitansi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKwitansi();
    }

    protected function tearDown(): void
    {
        $this->bersihkanKwitansi();
        parent::tearDown();
    }

    /** Berapa kueri yang menyentuh tabel L-8 atau memeriksa skema selama $aksi. */
    private function kueriL8(callable $aksi): int
    {
        $jumlah = 0;
        DB::listen(function ($kueri) use (&$jumlah) {
            if (preg_match('/fms_receipt_emails|fms_outbox|fms_tindakan_admin|information_schema|sqlite_master/i', $kueri->sql) === 1) {
                $jumlah++;
            }
        });
        $aksi();

        return $jumlah;
    }

    public function test_sakelar_mati_panel_kosong_dan_tanpa_kueri_ke_tabel_l8_walau_barisnya_ada(): void
    {
        $admin = $this->makeUser('admin');
        [, $baris] = $this->lunasDenganBaris();
        $outbox = $this->outboxKwitansi(\App\Models\Transaction::findOrFail($baris->transaction_id));
        $this->assertSame('menunggu', $this->segar($baris)->status, 'baris email ada');

        config(['services.fms_receipt_email.enabled' => false]);
        $komponen = null;
        $kueri = $this->kueriL8(function () use ($admin, $outbox, &$komponen) {
            $komponen = Livewire::actingAs($admin)->test(FmsReceiptEmailPanel::class, ['outbox' => $outbox->id]);
        });

        $komponen->assertOk()->assertDontSee('Email konfirmasi dan kwitansi')->assertDontSeeHtml('data-action="kirim_ulang_email"');
        $this->assertSame(0, $kueri, 'panel tidak menyentuh tabel L-8 atau skema saat sakelar mati');
    }

    public function test_sakelar_menyala_panel_tampil_lagi_dengan_baris_yang_sama_dan_membaca_tabel(): void
    {
        $admin = $this->makeUser('admin');
        [$trx, $baris] = $this->lunasDenganBaris();
        $outbox = $this->outboxKwitansi($trx);

        config(['services.fms_receipt_email.enabled' => false]);
        Livewire::actingAs($admin)->test(FmsReceiptEmailPanel::class, ['outbox' => $outbox->id])->assertDontSee('Email konfirmasi dan kwitansi');

        config(['services.fms_receipt_email.enabled' => true]);
        $komponen = null;
        $kueri = $this->kueriL8(function () use ($admin, $outbox, &$komponen) {
            $komponen = Livewire::actingAs($admin)->test(FmsReceiptEmailPanel::class, ['outbox' => $outbox->id]);
        });

        $komponen->assertSee('Email konfirmasi dan kwitansi')->assertSee('menunggu');
        $this->assertGreaterThan(0, $kueri, 'pembanding: dengan sakelar menyala panel membaca tabel L-8');
        $this->assertSame('menunggu', $this->segar($baris)->status, 'baris tidak berubah oleh sakelar');
    }

    public function test_halaman_rincian_induk_dengan_sakelar_mati_tidak_menampilkan_panel(): void
    {
        $admin = $this->makeUser('admin');
        [$trx] = $this->lunasDenganBaris();
        $outbox = $this->outboxKwitansi($trx);

        config(['services.fms_receipt_email.enabled' => false]);

        Livewire::actingAs($admin)->test(FmsOutboxDetail::class, ['outbox' => $outbox->id])->assertOk()->assertDontSee('Email konfirmasi dan kwitansi');
    }
}
