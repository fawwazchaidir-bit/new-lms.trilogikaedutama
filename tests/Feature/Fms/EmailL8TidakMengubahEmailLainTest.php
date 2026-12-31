<?php

namespace Tests\Feature\Fms;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * L-8 email: email yang sudah ada TIDAK berubah. Layout bermerek hanya dipakai dua email L-8 (emails.fms.*). Tes ini menjaga batasnya:
 *  - tidak ada penerbitan resources/views/vendor/mail dan tidak ada kunci markdown di config/mail.php (override global akan mengubah email
 *    pengingat checkout yang memakai tema Markdown bawaan Laravel, dan semua email Markdown yang kelak ditambahkan);
 *  - layout lama (emails.layout.base), komponen lama, dan seluruh view email lama tidak merujuk layout, config, atau gambar merek baru;
 *  - email Markdown yang ada (AbandonedCheckoutReminderNotification) tetap tanpa ->view() dan tampil dengan tema bawaan.
 */
class EmailL8TidakMengubahEmailLainTest extends TestCase
{
    /** @var list<string> */
    private const PENANDA_MEREK_BARU = ['emails.layout.brand', 'email_brand', 'emails.brand.', 'emails.fms.', 'EmailBrand', 'img/email/'];

    public function test_tema_markdown_bawaan_tidak_ditimpa_secara_global(): void
    {
        $this->assertDirectoryDoesNotExist(resource_path('views/vendor'), 'resources/views/vendor tidak boleh diterbitkan: override global mengubah email Markdown lain.');
        $this->assertDirectoryDoesNotExist(resource_path('views/vendor/mail'));
        $this->assertArrayNotHasKey('markdown', require base_path('config/mail.php'), 'config/mail.php tidak punya kunci markdown (tema bawaan vendor yang dipakai).');
        $this->assertSame('default', config('mail.markdown.theme'), 'Tema Markdown tetap bawaan kerangka.');
        $this->assertSame([resource_path('views/vendor/mail')], config('mail.markdown.paths'), 'Jalur komponen Markdown tetap bawaan kerangka dan tidak menunjuk folder L-8.');

        foreach (File::allFiles(app_path()) as $berkas) {
            $this->assertStringNotContainsString('loadComponentsFrom', (string) file_get_contents($berkas->getPathname()), $berkas->getRelativePathname());
            $this->assertStringNotContainsString('Markdown::', (string) file_get_contents($berkas->getPathname()), $berkas->getRelativePathname());
        }
    }

    public function test_layout_dan_komponen_email_lama_masih_layout_lama(): void
    {
        $base = (string) file_get_contents(resource_path('views/emails/layout/base.blade.php'));

        $this->assertStringContainsString('Sistem Manajemen Pembelajaran', $base);
        $this->assertStringContainsString("config('app.name'", $base);
        $this->assertStringContainsString('#4f46e5', $base, 'Gradasi indigo layout lama.');
        $this->assertStringContainsString('support@trilogikaedutama.id', $base);
        $this->assertStringContainsString('dark-bg-card', $base);

        foreach (['badge', 'button', 'card', 'info-row'] as $komponen) {
            $this->assertFileExists(resource_path("views/emails/components/$komponen.blade.php"));
        }
    }

    public function test_view_email_lama_tidak_merujuk_apa_pun_dari_merek_baru(): void
    {
        $lama = array_merge(
            glob(resource_path('views/emails/*.blade.php')) ?: [],
            glob(resource_path('views/emails/components/*.blade.php')) ?: [],
            [resource_path('views/emails/layout/base.blade.php')],
        );
        $this->assertGreaterThanOrEqual(15, count($lama), 'Daftar view email lama terbaca.');

        foreach ($lama as $jalur) {
            $isi = (string) file_get_contents($jalur);
            foreach (self::PENANDA_MEREK_BARU as $penanda) {
                $this->assertStringNotContainsString($penanda, $isi, basename($jalur)." merujuk $penanda");
            }
        }
    }

    public function test_hanya_templat_email_l8_yang_memakai_layout_bermerek(): void
    {
        $pemakai = [];
        foreach (File::allFiles(resource_path('views')) as $berkas) {
            if (str_contains((string) file_get_contents($berkas->getPathname()), "'emails.layout.brand'")) {
                $pemakai[] = str_replace('\\', '/', $berkas->getRelativePathname());
            }
        }
        sort($pemakai);

        $this->assertSame(['emails/fms/kwitansi-susulan.blade.php', 'emails/fms/pendaftaran-terkonfirmasi.blade.php'], $pemakai);
    }

    public function test_email_lama_yang_memakai_layout_base_tetap_merujuknya(): void
    {
        $masihBase = [
            'course-completed', 'assignment-reminder', 'instructor-submission', 'assignment-graded', 'reconcile-alert', 'learning-reminder',
            'fms-review-summary', 'reset-password', 'new-enrollment', 'login-link', 'expiring-access-reminder',
        ];

        foreach ($masihBase as $nama) {
            $this->assertStringContainsString("@extends('emails.layout.base')", (string) file_get_contents(resource_path("views/emails/$nama.blade.php")), $nama);
        }

        $invoice = (string) file_get_contents(resource_path('views/emails/invoice.blade.php'));
        $this->assertStringContainsString('Sistem Manajemen Pembelajaran', $invoice);
        $this->assertStringContainsString('Semua hak dilindungi.', $invoice);
    }

    public function test_email_markdown_pengingat_checkout_tetap_tanpa_view_dan_tampil_dengan_tema_bawaan(): void
    {
        $kode = (string) file_get_contents(app_path('Notifications/AbandonedCheckoutReminderNotification.php'));
        $this->assertStringContainsString('->greeting(', $kode);
        $this->assertStringContainsString('->line(', $kode);
        $this->assertStringContainsString('->action(', $kode);
        $this->assertStringNotContainsString('->view(', $kode);
        $this->assertStringNotContainsString('->markdown(', $kode);

        $html = (string) (new MailMessage)
            ->greeting('Halo Rina,')
            ->line('Pembayaran untuk Kelas belum selesai.')
            ->action('Lanjutkan Checkout', 'https://lms.contoh.test/payment/TRX-1')
            ->salutation('Tim Trilogika Edutama')
            ->render();

        $this->assertStringContainsString('Lanjutkan Checkout', $html);
        $this->assertStringContainsString('class="button button-primary"', $html, 'Tombol tema Markdown bawaan.');
        $this->assertStringContainsString('class="wrapper"', $html);
        foreach (['#8C1C1C', 'img/email', 'logo-trilogika', 'TRILOGIKA EDUTAMA', 'Konfirmasi', 'color-scheme" content="light dark"'] as $merek) {
            $this->assertStringNotContainsString($merek, $html, "Email Markdown lain tidak boleh ikut bermerek L-8 ($merek).");
        }
    }

    public function test_config_email_brand_hanya_dibaca_view_dan_kelas_email_l8(): void
    {
        $pembaca = [];
        foreach ([app_path(), resource_path('views'), base_path('routes')] as $akar) {
            foreach (File::allFiles($akar) as $berkas) {
                if (str_contains((string) file_get_contents($berkas->getPathname()), 'email_brand')) {
                    $pembaca[] = str_replace(base_path().'/', '', str_replace('\\', '/', $berkas->getPathname()));
                }
            }
        }
        sort($pembaca);

        $this->assertSame([
            'app/Support/EmailBrand.php',
            'resources/views/emails/brand/bantuan.blade.php',
            'resources/views/emails/brand/tombol.blade.php',
            'resources/views/emails/fms/kwitansi-susulan-teks.blade.php',
            'resources/views/emails/fms/kwitansi-susulan.blade.php',
            'resources/views/emails/fms/pendaftaran-terkonfirmasi-teks.blade.php',
            'resources/views/emails/fms/pendaftaran-terkonfirmasi.blade.php',
            'resources/views/emails/layout/brand.blade.php',
        ], $pembaca);
    }
}
