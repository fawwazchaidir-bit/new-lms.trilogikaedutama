<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsReceiptEmailPanel;
use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\TestCase;

/**
 * L-8 email (temuan F6 tinjauan ronde 1): label panel admin untuk email konfirmasi menyesatkan pada kiriman gabungan. Kiriman gabungan (kasus
 * normal: PDF sudah ada saat cron berjalan) mengisi confirmation_sent_at dan receipt_sent_at dengan cap yang SAMA, karena itu SATU email yang
 * membawa PDF; panel dulu menulis "Email konfirmasi tanpa lampiran terkirim" dengan waktu yang sama, seolah dua email sudah keluar dan yang
 * pertama tanpa lampiran. Label kini mengikuti bentuk email yang dapat dipastikan dari baris:
 *
 *  - gabungan (dua cap sama)                       : "Email konfirmasi terkirim (satu email bersama PDF)"
 *  - konfirmasi tanpa lampiran (kwitansi menyusul)  : "Email konfirmasi tanpa lampiran terkirim" (penanda kwitansi kosong DAN nomor belum tercatat)
 *  - dua cap berbeda (konfirmasi lalu susulan)      : "Email konfirmasi terkirim (terpisah dari email kwitansi)"
 *  - selain itu (belum terkirim, atau sesudah kirim ulang admin): "Email konfirmasi terkirim" tanpa klaim lampiran
 */
class FmsReceiptEmailPanelLabelKirimTest extends TestCase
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

    private function panel(FmsOutbox $outbox): Testable
    {
        return Livewire::actingAs($this->makeUser('admin'))->test(FmsReceiptEmailPanel::class, ['outbox' => $outbox->id]);
    }

    /** Teks label (dt) kolom email konfirmasi pada panel. */
    private function label(Testable $panel): string
    {
        $this->assertSame(1, preg_match('/data-receipt-email-label="confirmation-sent">([^<]+)</', $panel->html(), $cocok), 'label kolom konfirmasi ada');

        return trim(html_entity_decode($cocok[1]));
    }

    /** @return array{0: Transaction, 1: FmsReceiptEmail, 2: FmsOutbox} transaksi lunas, baris email, baris outbox target kwitansi */
    private function penjualan(): array
    {
        [$trx, $baris] = $this->lunasDenganBaris();

        return [$trx, $baris, $this->outboxKwitansi($trx)];
    }

    // ---------------------------------------------------------------------------------------------------- gabungan

    public function test_kiriman_gabungan_satu_email_bersama_pdf_dan_tidak_menyebut_tanpa_lampiran(): void
    {
        [, $baris, $outbox] = $this->penjualan();
        $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame('terkirim', $baris->status);
        $this->assertTrue($baris->confirmation_sent_at->equalTo($baris->receipt_sent_at), 'prasyarat: gabungan = dua cap sama');

        $panel = $this->panel($outbox);

        $this->assertSame('Email konfirmasi terkirim (satu email bersama PDF)', $this->label($panel));
        $panel->assertSee('email yang sama dengan konfirmasi')
            ->assertSeeHtml('data-receipt-email-same-mail')
            ->assertDontSee('tanpa lampiran')
            ->assertDontSee('terpisah dari email kwitansi');

        // Kedua waktu tetap tampil (atribut data lama dipertahankan untuk harness dan tes lain).
        $html = $panel->html();
        $this->assertSame(1, preg_match('/data-receipt-email-field="confirmation-sent">([^<]+)</', $html, $k));
        $this->assertSame(1, preg_match('/data-receipt-email-field="receipt-sent">([^<]+)</', $html, $r));
        $this->assertSame(trim($k[1]), trim($r[1]), 'waktu yang sama di dua kolom');
        $this->assertStringContainsString('WIB', $k[1]);
    }

    // ---------------------------------------------------------------------------------------------------- terpisah

    public function test_konfirmasi_tanpa_lampiran_lalu_kwitansi_susulan_dilabeli_sesuai_keadaan_masing_masing(): void
    {
        [$trx, $baris, $outbox] = $this->penjualan();

        // FMS belum menerbitkan PDF sampai tenggat 15 menit: satu email konfirmasi TANPA lampiran.
        $this->fmsPdfOverride[$trx->id] = self::skenario404();
        $this->maju(900);
        $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame('konfirmasi_terkirim', $baris->status);
        $this->assertNull($baris->receipt_sent_at);
        $this->assertNull($baris->receipt_number, 'prasyarat: konfirmasi tanpa lampiran tidak mencatat nomor');

        $panel = $this->panel($outbox);
        $this->assertSame('Email konfirmasi tanpa lampiran terkirim', $this->label($panel));
        $panel->assertDontSee('satu email bersama PDF')->assertDontSeeHtml('data-receipt-email-same-mail');

        // PDF akhirnya terbit: email kwitansi susulan. Dua cap berbeda: dua email terpisah.
        unset($this->fmsPdfOverride[$trx->id]);
        Carbon::setTestNow($this->segar($baris)->next_attempt_at);
        $this->jalankan();
        $baris = $this->segar($baris);

        $this->assertSame('terkirim', $baris->status);
        $this->assertFalse($baris->confirmation_sent_at->equalTo($baris->receipt_sent_at), 'prasyarat: cap berbeda');

        $panel = $this->panel($outbox);
        $this->assertSame('Email konfirmasi terkirim (terpisah dari email kwitansi)', $this->label($panel));
        $panel->assertDontSee('tanpa lampiran')->assertDontSee('satu email bersama PDF')->assertDontSeeHtml('data-receipt-email-same-mail');
    }

    // ---------------------------------------------------------------------------------------------------- tanpa klaim yang tidak pasti

    public function test_sesudah_admin_mengirim_ulang_kiriman_gabungan_label_tidak_mengaku_tanpa_lampiran(): void
    {
        [, $baris, $outbox] = $this->penjualan();
        $this->jalankan();
        $this->assertSame('terkirim', $this->segar($baris)->status);

        // Kirim ulang admin mengosongkan receipt_sent_at dan mengembalikan baris ke konfirmasi_terkirim; email PERTAMA tetap yang bergabung dengan
        // PDF. Baris sendiri tidak lagi dapat membuktikan bentuknya (nomor kwitansi tercatat), jadi label tidak boleh menyebut "tanpa lampiran".
        $this->maju(120);
        $panel = $this->panel($outbox)->set('catatan', 'Pembeli melapor email tidak masuk.')->call('kirimUlangEmail');
        $panel->assertHasNoErrors();

        $baris = $this->segar($baris);
        $this->assertSame('konfirmasi_terkirim', $baris->status);
        $this->assertNull($baris->receipt_sent_at);
        $this->assertNotNull($baris->receipt_number, 'prasyarat: nomor tercatat dari kiriman gabungan');

        $this->assertSame('Email konfirmasi terkirim', $this->label($panel));
        $panel->assertDontSee('tanpa lampiran')->assertDontSee('satu email bersama PDF');
    }

    public function test_baris_menunggu_belum_ada_email_konfirmasi_label_netral_dan_kolom_kosong(): void
    {
        [, , $outbox] = $this->penjualan();

        $panel = $this->panel($outbox);

        $this->assertSame('Email konfirmasi terkirim', $this->label($panel));
        $panel->assertDontSee('tanpa lampiran')->assertDontSee('satu email bersama PDF');
        $this->assertSame(1, preg_match('/data-receipt-email-field="confirmation-sent">\s*-\s*</', $panel->html()), 'belum terkirim: kolom waktu "-"');
    }
}
