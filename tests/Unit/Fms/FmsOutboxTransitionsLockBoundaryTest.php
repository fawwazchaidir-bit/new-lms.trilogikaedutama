<?php

namespace Tests\Unit\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Services\Fms\FmsOutboxTransitions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * L-7 (tinjauan, mutan N09): batas tepat klaim pengirim pada tabel transisi. Pengirim memperlakukan baris dengan locked_until sama
 * dengan SEKARANG sebagai masih terkunci (FmsOutboxSender::claim memakai >=), jadi tindakan admin harus konsisten: pada detik yang
 * sama baris ditolak 'sedang_dikirim'; hanya sesudah klaim benar-benar lewat tindakan diizinkan. Tanpa database: fungsi murni.
 */
class FmsOutboxTransitionsLockBoundaryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function row(?Carbon $lockedUntil): FmsOutbox
    {
        return (new FmsOutbox)->forceFill([
            'kind' => FmsOutbox::KIND_SALE,
            'status' => FmsOutbox::STATUS_NEEDS_REVIEW,
            'alasan_kode' => FmsOutbox::REASON_OVER_LIMIT,
            'locked_until' => $lockedUntil,
        ]);
    }

    /** @return array<string, array{0: int|null, 1: bool}> selisih detik locked_until terhadap sekarang, apakah ditolak 'sedang_dikirim' */
    public static function boundaries(): array
    {
        return [
            'tepat sekarang masih terkunci' => [0, true],
            'satu detik lagi masih terkunci' => [1, true],
            'satu jam lagi terkunci' => [3600, true],
            'satu detik lalu sudah lepas' => [-1, false],
            'satu jam lalu sudah lepas' => [-3600, false],
            'tanpa klaim' => [null, false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('boundaries')]
    public function test_batas_tepat_locked_until_konsisten_dengan_klaim_pengirim(?int $offsetSeconds, bool $locked): void
    {
        $row = $this->row($offsetSeconds === null ? null : now()->addSeconds($offsetSeconds));

        foreach (FmsTindakanAdmin::AKSI as $action) {
            if ($action === FmsTindakanAdmin::AKSI_COBA_LAGI) {
                continue; // butuh status gagal; syarat umum yang sama diperiksa di bawah
            }

            $refusal = FmsOutboxTransitions::refusal($action, $row);

            if ($locked) {
                $this->assertNotNull($refusal, $action);
                $this->assertSame(FmsOutboxTransitions::SENDING, $refusal[0], $action);
            } else {
                $this->assertTrue($refusal === null || $refusal[0] !== FmsOutboxTransitions::SENDING, $action.': tidak ditolak karena klaim');
            }
        }

        $failed = $this->row($offsetSeconds === null ? null : now()->addSeconds($offsetSeconds))->forceFill(['status' => FmsOutbox::STATUS_FAILED]);
        $refusal = FmsOutboxTransitions::refusal(FmsTindakanAdmin::AKSI_COBA_LAGI, $failed);

        $locked ? $this->assertSame(FmsOutboxTransitions::SENDING, $refusal[0] ?? null) : $this->assertNull($refusal);
    }

    public function test_tombol_tidak_ditawarkan_pada_detik_klaim_berakhir_dan_ditawarkan_sesudahnya(): void
    {
        $this->assertSame([], FmsOutboxTransitions::actionsFor($this->row(now())));
        $this->assertNotSame([], FmsOutboxTransitions::actionsFor($this->row(now()->subSecond())));
    }
}
