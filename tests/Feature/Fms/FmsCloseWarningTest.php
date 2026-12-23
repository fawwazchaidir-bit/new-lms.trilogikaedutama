<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsOutboxDetail;
use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\User;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7bSchema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7c (catatan audit #55): "Tutup tanpa kwitansi" dari status 'gagal' menampilkan peringatan "periksa Admin FMS dulu, kwitansi mungkin
 * sudah terbit" bila baris sudah dicoba lebih dari sekali (attempts > 1): salah satu percobaan sebelumnya bisa timeout atau 5xx padahal FMS
 * sudah membuat kwitansi. Status HTTP, kode, dan galat percobaan sebelumnya tertimpa tiap percobaan, jadi satu-satunya jejak yang tersisa
 * adalah jumlah percobaan (U-55): peringatan yang kelewat sering tidak berbahaya, yang kurang berbahaya.
 *
 * Hanya tampilan (blok data-close-warning dan konfirmasi peramban pada tombol Tutup): layanan tidak menuntut konfirmasi eksplisit, jadi
 * pemanggil layanan lama tetap sah. Tanpa metode atau properti publik baru; tanpa data pembeli di teks peringatan.
 */
class FmsCloseWarningTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7bSchema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NOTE = 'Sudah dicek finance di Admin FMS: tidak ada kwitansi.';

    private const CONFIRM_PLAIN = 'Tutup baris ini tanpa kwitansi? Tindakan ini final dan tidak dapat dibuka lagi.';

    private ?User $admin = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7bSchema();
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeFms();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function admin(): User
    {
        return $this->admin ??= $this->adminUser();
    }

    private function failed(int $attempts, array $attributes = []): FmsOutbox
    {
        return $this->outboxRow(array_merge([
            'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'alasan_catatan' => 'FMS menolak permintaan (HTTP 413).',
            'attempts' => $attempts, 'last_http_status' => 413, 'last_reason' => 'PAYLOAD_TOO_LARGE', 'next_attempt_at' => null,
        ], $attributes));
    }

    private function detail(FmsOutbox $row)
    {
        return Livewire::actingAs($this->admin())->test(FmsOutboxDetail::class, ['outbox' => $row->id]);
    }

    // ------------------------------------------------------------------------------------------------------- kapan tampil

    /** @return array<string, array{0: int}> */
    public static function repeatedAttempts(): array
    {
        return ['2 percobaan' => [2], '3 percobaan' => [3], '5 percobaan' => [5], '40 percobaan' => [40]];
    }

    #[DataProvider('repeatedAttempts')]
    public function test_peringatan_tampil_pada_baris_gagal_yang_sudah_dicoba_lebih_dari_sekali(int $attempts): void
    {
        $row = $this->failed($attempts);

        $html = $this->detail($row)->html();

        $this->assertStringContainsString('data-close-warning', $html);
        $this->assertStringContainsString('Periksa Admin FMS dulu sebelum menutup.', $html);
        $this->assertStringContainsString('Baris ini sudah dicoba '.$attempts.' kali.', $html);
        $this->assertStringContainsString('timeout atau dijawab 5xx, FMS mungkin sudah membuat kwitansi', $html);
        $this->assertStringContainsString('lms-tx:'.$row->transaction_id, $html, 'kunci Idempotency yang harus dicari di Admin FMS');
        $this->assertStringContainsString('jangan Tutup: pakai Coba lagi', $html);
        $this->assertStringContainsString('Periksa Admin FMS dulu: baris ini sudah dicoba '.$attempts.' kali dan kwitansi mungkin sudah terbit.', html_entity_decode($html, ENT_QUOTES), 'konfirmasi peramban pada tombol Tutup');
    }

    /** @return array<string, array{0: int}> */
    public static function singleAttempts(): array
    {
        return ['belum pernah dicoba' => [0], 'satu percobaan' => [1]];
    }

    #[DataProvider('singleAttempts')]
    public function test_peringatan_tidak_tampil_pada_baris_gagal_dengan_satu_percobaan_atau_kurang(int $attempts): void
    {
        $html = $this->detail($this->failed($attempts))->html();

        $this->assertStringNotContainsString('data-close-warning', $html);
        $this->assertStringNotContainsString('Periksa Admin FMS dulu', $html);
        $this->assertStringContainsString('wire:confirm="'.self::CONFIRM_PLAIN.'"', $html, 'konfirmasi lama utuh');
        $this->assertStringContainsString('data-action="tutup"', $html, 'tombol Tutup tetap ada');
    }

    public function test_peringatan_tidak_tampil_pada_status_selain_gagal_walau_percobaannya_banyak(): void
    {
        $review = $this->failed(4, ['status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => FmsOutbox::REASON_OVER_LIMIT]);
        $pending = $this->failed(4, ['status' => FmsOutbox::STATUS_PENDING]);
        $sent = $this->failed(4, ['status' => FmsOutbox::STATUS_SENT, 'receipt_number' => 'LMS-2027-000001', 'sent_at' => now()]);
        $closed = $this->failed(4, ['status' => FmsOutbox::STATUS_CLOSED, 'ditutup_at' => now()]);

        foreach ([$review, $pending, $sent, $closed] as $row) {
            $this->assertStringNotContainsString('data-close-warning', $this->detail($row)->html(), $row->status);
        }

        // Tutup dari perlu_ditinjau tetap memakai konfirmasi lama.
        $this->assertStringContainsString('wire:confirm="'.self::CONFIRM_PLAIN.'"', $this->detail($review)->html());
    }

    public function test_peringatan_tidak_tampil_pada_entri_tinjauan_internal(): void
    {
        $review = $this->outboxRow([
            'kind' => FmsOutbox::KIND_REVIEW, 'target' => FmsOutbox::TARGET_REVIEW, 'dedupe_key' => 'dup:K-PERINGATAN', 'status' => FmsOutbox::STATUS_NEEDS_REVIEW,
            'alasan_kode' => FmsOutbox::REASON_DUPLICATE_PAYMENT, 'attempts' => 3,
        ]);

        $this->assertStringNotContainsString('data-close-warning', $this->detail($review)->html());
    }

    public function test_peringatan_tidak_tampil_bila_tombol_tutup_tidak_ada(): void
    {
        // Baris gagal yang sedang dikirim (dikunci): tidak ada tombol, jadi tidak ada peringatan tanpa tombol.
        $locked = $this->failed(3, ['locked_until' => now()->addMinutes(3)]);

        $html = $this->detail($locked)->html();

        $this->assertStringNotContainsString('data-action="tutup"', $html);
        $this->assertStringNotContainsString('data-close-warning', $html);
    }

    // ------------------------------------------------------------------------------------------------------------- isi

    public function test_teks_peringatan_hanya_memuat_jumlah_percobaan_dan_kunci_tanpa_data_pembeli_atau_rahasia(): void
    {
        $row = $this->failed(3);

        $html = html_entity_decode($this->detail($row)->html(), ENT_QUOTES);

        preg_match('/data-close-warning>(.*?)<\/div>/s', $html, $matches);
        $warning = trim((string) ($matches[1] ?? ''));
        $this->assertNotSame('', $warning);

        foreach (array_merge($this->secretNeedles(), ['Pembeli Uji', 'pembeli.uji@example.test', (string) $row->order_id, (string) $row->payload_sha256]) as $needle) {
            $this->assertStringNotContainsString((string) $needle, $warning);
        }
    }

    // ----------------------------------------------------------------------------------------------------------- alur nyata

    public function test_alur_nyata_timeout_lalu_kredensial_ditolak_menghasilkan_penanda_dengan_peringatan(): void
    {
        $row = $this->outboxRow([
            'status' => FmsOutbox::STATUS_PENDING, 'alasan_kode' => null, 'alasan_catatan' => null, 'next_attempt_at' => null,
        ]);
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = fn (Request $request, string $t, int $nth) => $nth === 1 ? throw self::timeoutError($request) : Http::response(['error' => ['code' => 'AUTH_FAILED']], 401);

        app(FmsOutboxSender::class)->run();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $row->fresh()->status, 'timeout: dijadwalkan ulang');
        $this->assertStringNotContainsString('data-close-warning', $this->detail($row->fresh())->html(), 'pending: bukan baris gagal');

        Carbon::setTestNow(now()->addHour());
        app(FmsOutboxSender::class)->run();

        $failed = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_FAILED, $failed->status);
        $this->assertSame(2, (int) $failed->attempts);
        $this->assertNotNull($failed->sidik_kredensial, 'penanda penahanan');

        $html = $this->detail($failed)->html();
        $this->assertStringContainsString('data-close-warning', $html, 'timeout lalu 401: kwitansi mungkin sudah terbit pada percobaan pertama');
        $this->assertStringContainsString('Baris ini sudah dicoba 2 kali.', $html);
    }

    public function test_alur_nyata_penanda_pertama_dengan_satu_percobaan_tidak_diberi_peringatan(): void
    {
        $row = $this->outboxRow([
            'status' => FmsOutbox::STATUS_PENDING, 'alasan_kode' => null, 'alasan_catatan' => null, 'next_attempt_at' => null,
        ]);
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = fn () => Http::response('', 404);

        app(FmsOutboxSender::class)->run();

        $failed = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_FAILED, $failed->status);
        $this->assertSame(1, (int) $failed->attempts);
        $this->assertStringNotContainsString('data-close-warning', $this->detail($failed)->html(), 'ditolak di percobaan pertama: FMS tidak pernah memproses baris ini');
    }

    // --------------------------------------------------------------------------------------------- layanan tidak berubah

    public function test_layanan_tetap_menutup_tanpa_parameter_konfirmasi_dan_menulis_satu_riwayat(): void
    {
        $row = $this->failed(5);

        $result = app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_TUTUP, $row->id, $this->admin(), self::NOTE);

        $this->assertTrue($result->ok, 'pemanggil layanan lama (skrip, tes lama) tidak dibatasi');
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $row->fresh()->status);
        $this->assertSame(1, FmsTindakanAdmin::where('outbox_id', $row->id)->count());
        $this->assertSame(FmsTindakanAdmin::AKSI_TUTUP, FmsTindakanAdmin::where('outbox_id', $row->id)->sole()->aksi);
    }

    public function test_tutup_lewat_halaman_tetap_berhasil_pada_baris_dengan_peringatan(): void
    {
        $row = $this->failed(3);

        $html = $this->detail($row)->set('catatan', self::NOTE)->call('tutup')->html();

        $this->assertMatchesRegularExpression('/data-action-message data-action-ok="1".*?Baris ditutup tanpa kwitansi\./s', $html);
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $row->fresh()->status);
        $this->assertStringNotContainsString('data-close-warning', $html, 'sesudah ditutup tidak ada tindakan, jadi tidak ada peringatan');
    }

    public function test_komponen_tidak_memiliki_metode_atau_properti_publik_baru(): void
    {
        $class = new \ReflectionClass(FmsOutboxDetail::class);
        $methods = array_values(array_map(fn (\ReflectionMethod $m) => $m->getName(), array_filter(
            $class->getMethods(\ReflectionMethod::IS_PUBLIC),
            fn (\ReflectionMethod $m) => $m->getFileName() === $class->getFileName(),
        )));
        $properties = array_values(array_map(fn (\ReflectionProperty $p) => $p->getName(), array_filter(
            $class->getProperties(\ReflectionProperty::IS_PUBLIC),
            fn (\ReflectionProperty $p) => $p->getDeclaringClass()->getName() === FmsOutboxDetail::class,
        )));

        $this->assertEqualsCanonicalizing(['mount', 'lepas', 'tutup', 'cobaLagi', 'kirimUlang', 'render'], $methods, 'daftar metode publik tidak bertambah');
        $this->assertEqualsCanonicalizing(['outboxId', 'catatan', 'setujuiPeriode', 'pesan', 'pesanOk', 'pesanKode', 'alasanToken'], $properties, 'daftar properti publik tidak bertambah');
    }
}
