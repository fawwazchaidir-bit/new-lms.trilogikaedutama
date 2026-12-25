<?php

namespace Tests\Unit\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Services\Fms\FmsOutboxTransitions;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-7: tabel transisi tindakan admin (sumber kebenaran tunggal) diuji murni: tanpa database, hanya atribut baris.
 * Tabelnya dituliskan EKSPLISIT di sini (bukan dihitung ulang dengan logika yang sama), supaya perubahan aturan terlihat.
 */
class FmsOutboxTransitionsTest extends TestCase
{
    private const LEPAS = FmsTindakanAdmin::AKSI_LEPAS;

    private const TUTUP = FmsTindakanAdmin::AKSI_TUTUP;

    private const COBA = FmsTindakanAdmin::AKSI_COBA_LAGI;

    private const ULANG = FmsTindakanAdmin::AKSI_KIRIM_ULANG;

    private function row(array $attributes = []): FmsOutbox
    {
        return (new FmsOutbox)->forceFill(array_merge([
            'transaction_id' => 10, 'target' => 'staging', 'kind' => FmsOutbox::KIND_SALE, 'status' => FmsOutbox::STATUS_NEEDS_REVIEW,
            'alasan_kode' => FmsOutbox::REASON_OVER_LIMIT, 'attempts' => 0, 'locked_until' => null, 'pii_purged_at' => null,
        ], $attributes));
    }

    /** @return array<string, array{0: string, 1: array, 2: ?string}> aksi, atribut, kode penolakan (null = sah) */
    public static function matrix(): array
    {
        $p = FmsOutbox::STATUS_NEEDS_REVIEW;
        $reasons = ['OVER_LIMIT', 'MANUAL_PAYMENT', 'DUPLICATE_PAYMENT', 'NEEDS_REVIEW', 'PRODUCT_CODE_MISSING', 'ACCESS_PERIOD_MISSING', 'BUNDLE_SPLIT_INVALID', 'GROSS_AMOUNT_INVALID'];
        $fms = ['PERIOD_CLOSED', 'PRODUCT_CODE_UNKNOWN', 'AMOUNT_MISMATCH', 'AMOUNT_OVER_LIMIT', 'ACCESS_PERIOD_INVALID', 'BEFORE_START_DATE', 'FMS_REJECTED'];
        $cases = [];

        foreach ($reasons as $reason) {
            $cases["lepas sah: {$reason}"] = [self::LEPAS, ['alasan_kode' => $reason], null];
            $cases["kirim ulang: {$reason} belum pernah ditolak FMS"] = [self::ULANG, ['alasan_kode' => $reason], 'gunakan_lepas'];
            $cases["tutup sah: {$reason}"] = [self::TUTUP, ['alasan_kode' => $reason], null];
        }

        foreach ($fms as $reason) {
            $cases["lepas ditolak: {$reason} jawaban FMS"] = [self::LEPAS, ['alasan_kode' => $reason], 'gunakan_kirim_ulang'];
            $cases["kirim ulang sah: {$reason}"] = [self::ULANG, ['alasan_kode' => $reason], null];
            $cases["tutup sah: {$reason}"] = [self::TUTUP, ['alasan_kode' => $reason], null];
        }

        $cases['lepas: tanpa kwitansi hanya Tutup'] = [self::LEPAS, ['alasan_kode' => 'FMS_NO_RECEIPT'], 'hanya_tutup'];
        $cases['kirim ulang: tanpa kwitansi hanya Tutup'] = [self::ULANG, ['alasan_kode' => 'FMS_NO_RECEIPT'], 'hanya_tutup'];
        $cases['tutup: tanpa kwitansi sah'] = [self::TUTUP, ['alasan_kode' => 'FMS_NO_RECEIPT'], null];
        $cases['lepas: alasan kosong dianggap bukan jawaban FMS'] = [self::LEPAS, ['alasan_kode' => null], null];

        foreach ([self::LEPAS, self::TUTUP, self::ULANG] as $action) {
            foreach ([FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_SENT, FmsOutbox::STATUS_FAILED, FmsOutbox::STATUS_CLOSED] as $status) {
                // L-7b (keputusan pemilik 22 Des 2026, U-4): Tutup dari gagal sah; semua kombinasi lain tetap tidak sah.
                $cases["{$action} dari {$status}"] = [$action, ['status' => $status], ($action === self::TUTUP && $status === FmsOutbox::STATUS_FAILED) ? null : 'status_tidak_sah'];
            }
        }

        foreach ([FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_SENT, FmsOutbox::STATUS_NEEDS_REVIEW, FmsOutbox::STATUS_CLOSED] as $status) {
            $cases["coba_lagi dari {$status}"] = [self::COBA, ['status' => $status], 'status_tidak_sah'];
        }
        $cases['coba_lagi dari gagal sah'] = [self::COBA, ['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null], null];
        $cases['coba_lagi gagal dengan alasan apa pun sah'] = [self::COBA, ['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => 'FMS_REJECTED'], null];

        // Entri tinjauan internal (review): hanya Tutup.
        foreach ([self::LEPAS, self::COBA, self::ULANG] as $action) {
            $cases["{$action}: entri review"] = [$action, ['kind' => FmsOutbox::KIND_REVIEW, 'target' => '*', 'alasan_kode' => 'DUPLICATE_PAYMENT'], 'jenis_tidak_sah'];
        }
        $cases['tutup: entri review sah'] = [self::TUTUP, ['kind' => FmsOutbox::KIND_REVIEW, 'target' => '*', 'alasan_kode' => 'DUPLICATE_PAYMENT'], null];
        $cases['tutup: entri review yang sudah ditutup'] = [self::TUTUP, ['kind' => FmsOutbox::KIND_REVIEW, 'status' => FmsOutbox::STATUS_CLOSED], 'status_tidak_sah'];

        // Syarat umum: dibersihkan K-U2 dan sedang dikirim berlaku untuk SEMUA tindakan.
        foreach ([self::LEPAS, self::TUTUP, self::COBA, self::ULANG] as $action) {
            $cases["{$action}: baris sudah dibersihkan"] = [$action, ['status' => $p, 'pii_purged_at' => '2027-04-01 00:00:00'], 'sudah_dibersihkan'];
            $cases["{$action}: baris sedang dikirim"] = [$action, ['status' => $p, 'locked_until' => '2099-01-01 00:00:00'], 'sedang_dikirim'];
        }
        $cases['dibersihkan mendahului sedang dikirim'] = [self::TUTUP, ['pii_purged_at' => '2027-04-01 00:00:00', 'locked_until' => '2099-01-01 00:00:00'], 'sudah_dibersihkan'];
        $cases['klaim yang sudah lewat tidak menghalangi'] = [self::TUTUP, ['locked_until' => '2000-01-01 00:00:00'], null];
        $cases['baris terkirim yang dibersihkan: final'] = [self::LEPAS, ['status' => FmsOutbox::STATUS_SENT, 'pii_purged_at' => '2027-04-01 00:00:00'], 'sudah_dibersihkan'];

        return $cases;
    }

    #[DataProvider('matrix')]
    public function test_matriks_aksi_jenis_status_alasan(string $action, array $attributes, ?string $expectedCode): void
    {
        $refusal = FmsOutboxTransitions::refusal($action, $this->row($attributes), Carbon::parse('2027-01-13 03:00:00', 'UTC'));

        $this->assertSame($expectedCode, $refusal[0] ?? null);

        if ($refusal !== null) {
            $this->assertNotSame('', $refusal[1], 'pesan bahasa Indonesia wajib ada');
        }
    }

    #[DataProvider('matrix')]
    public function test_actions_for_selalu_konsisten_dengan_refusal(string $action, array $attributes, ?string $expectedCode): void
    {
        $row = $this->row($attributes);
        $now = Carbon::parse('2027-01-13 03:00:00', 'UTC');

        $offered = FmsOutboxTransitions::actionsFor($row, $now);

        $this->assertSame($expectedCode === null, in_array($action, $offered, true));

        foreach (FmsTindakanAdmin::AKSI as $other) {
            $this->assertSame(FmsOutboxTransitions::refusal($other, $row, $now) === null, in_array($other, $offered, true), $other);
        }
    }

    public function test_tindakan_yang_ditawarkan_per_keadaan(): void
    {
        $now = Carbon::parse('2027-01-13 03:00:00', 'UTC');

        $this->assertSame([self::LEPAS, self::TUTUP], FmsOutboxTransitions::actionsFor($this->row(['alasan_kode' => 'OVER_LIMIT']), $now));
        $this->assertSame([self::TUTUP, self::ULANG], FmsOutboxTransitions::actionsFor($this->row(['alasan_kode' => 'PERIOD_CLOSED']), $now));
        $this->assertSame([self::TUTUP], FmsOutboxTransitions::actionsFor($this->row(['alasan_kode' => 'FMS_NO_RECEIPT']), $now));
        $this->assertSame([self::TUTUP, self::COBA], FmsOutboxTransitions::actionsFor($this->row(['status' => FmsOutbox::STATUS_FAILED]), $now), 'L-7b: gagal boleh Coba lagi atau Tutup');
        $this->assertSame([self::TUTUP], FmsOutboxTransitions::actionsFor($this->row(['kind' => FmsOutbox::KIND_REVIEW, 'target' => '*']), $now));

        foreach ([FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_SENT, FmsOutbox::STATUS_CLOSED] as $status) {
            $this->assertSame([], FmsOutboxTransitions::actionsFor($this->row(['status' => $status]), $now), "tidak ada tindakan untuk {$status}");
        }

        $this->assertSame([], FmsOutboxTransitions::actionsFor($this->row(['pii_purged_at' => '2027-04-01 00:00:00']), $now));
        $this->assertSame([], FmsOutboxTransitions::actionsFor($this->row(['locked_until' => '2099-01-01 00:00:00']), $now));
    }

    public function test_tindakan_tidak_dikenal_ditolak(): void
    {
        $refusal = FmsOutboxTransitions::refusal('hapus', $this->row());

        $this->assertSame('status_tidak_sah', $refusal[0]);
    }

    public function test_pesan_menyebut_nama_tindakan_dan_status_tanpa_data_pembeli(): void
    {
        $refusal = FmsOutboxTransitions::refusal(self::LEPAS, $this->row(['status' => FmsOutbox::STATUS_SENT]));

        $this->assertSame('Tindakan Lepas ke antrean tidak berlaku untuk baris berstatus terkirim.', $refusal[1]);
        $this->assertStringContainsString('PERIOD_CLOSED', FmsOutboxTransitions::refusal(self::LEPAS, $this->row(['alasan_kode' => 'PERIOD_CLOSED']))[1]);
    }

    public function test_tidak_ada_tindakan_yang_membuka_baris_final(): void
    {
        foreach ([FmsOutbox::STATUS_SENT, FmsOutbox::STATUS_CLOSED] as $status) {
            foreach (FmsTindakanAdmin::AKSI as $action) {
                $this->assertNotNull(FmsOutboxTransitions::refusal($action, $this->row(['status' => $status])), "{$action} pada {$status}");
            }
        }
    }
}
