<?php

namespace App\Console\Commands;

use App\Services\MidtransConfigCheck;
use Illuminate\Console\Command;

class MidtransCheck extends Command
{
    protected $signature = 'midtrans:check';

    protected $description = 'Periksa konfigurasi Midtrans (kunci, mode, APP_URL) tanpa menghubungi gateway dan tanpa menampilkan nilai kunci';

    public function handle(MidtransConfigCheck $check): int
    {
        $report = $check->run();

        $this->line('Pemeriksaan konfigurasi Midtrans');
        $this->line('Dibaca lewat config() (setelah config:cache pun benar). Tidak menghubungi gateway. Nilai kunci tidak pernah ditampilkan.');
        $this->newLine();

        $this->row('Server key', $this->describeKey($report->serverKeyFilled, $report->serverKeyKind));
        $this->row('Client key', $this->describeKey($report->clientKeyFilled, $report->clientKeyKind));
        $this->row('MIDTRANS_IS_PRODUCTION', match ($report->mode) {
            'production' => 'mode production (uang nyata)',
            'sandbox' => 'mode sandbox (uji coba)',
            default => 'TIDAK VALID (bukan boolean)',
        });
        $this->row('APP_URL', $report->appUrlHttps ? 'https' : 'bukan https');
        $this->row('APP_ENV', $report->appEnv !== '' ? $report->appEnv : '(kosong)');
        $this->newLine();

        $this->printIssues('GALAT', $report->errors());
        $this->printIssues('PERINGATAN', $report->warnings());

        $this->line('URL notifikasi pembayaran yang harus terpasang di dasbor Midtrans (Payment Notification URL):');
        $this->line('  '.route('midtrans.callback'));
        $this->line('  Perintah ini tidak bisa memeriksa dasbor Midtrans: cocokkan URL di atas secara manual.');
        $this->newLine();

        if ($report->hasErrors()) {
            $this->error('HASIL: konfigurasi TIDAK VALID ('.count($report->errors()).' galat, '.count($report->warnings()).' peringatan).'
                .($report->blocksCheckout() ? ' Checkout untuk transaksi baru DITOLAK sampai diperbaiki.' : ''));

            return self::FAILURE;
        }

        $this->info('HASIL: konfigurasi valid ('.count($report->warnings()).' peringatan).');

        return self::SUCCESS;
    }

    private function row(string $label, string $value): void
    {
        $this->line('  '.str_pad($label, 24).': '.$value);
    }

    private function describeKey(bool $filled, ?string $kind): string
    {
        if (!$filled) {
            return 'KOSONG';
        }

        return 'terisi (jenis '.($kind ?? 'tidak dikenali').')';
    }

    /** @param  list<array{code: string, level: string, message: string, blocks_checkout: bool}>  $issues */
    private function printIssues(string $title, array $issues): void
    {
        if ($issues === []) {
            return;
        }

        $this->line($title.' ('.count($issues).'):');
        foreach ($issues as $issue) {
            $this->line('  - ['.$issue['code'].'] '.$issue['message']);
        }
        $this->newLine();
    }
}
