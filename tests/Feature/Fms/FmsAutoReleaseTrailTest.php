<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsOutboxDetail;
use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\User;
use App\Services\Fms\FmsOutboxSchema;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsOutboxTransitions;
use App\Services\Fms\FmsSendReport;
use App\Services\Fms\FmsTargetHold;
use App\Support\FmsConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7bSchema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7c (catatan audit #55): pelepasan OTOMATIS baris 'gagal' ke antrean (penanda basi dikembalikan pengirim, penanda yang diprobe, penanda
 * saudara) menulis jejak aktor SISTEM di fms_tindakan_admin (aksi lepas_otomatis, user_id NULL; tabel dan kolom yang sudah ada) dan MENYIMPAN
 * catatan penolakan sebelumnya alih-alih menimpanya. Tanpa data pribadi; kegagalan menulis jejak tidak menghalangi pengembalian baris.
 */
class FmsAutoReleaseTrailTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7bSchema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const REJECTION = 'FMS menolak permintaan (HTTP 401, AUTH_FAILED). Berhenti sampai diperbaiki: periksa URL, Key ID, dan rahasia target di .env.';

    private int $sequence = 950000;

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

    // ------------------------------------------------------------------------------------------------------------ pembantu

    private function sendOutbox(bool $dry = false): FmsSendReport
    {
        return app(FmsOutboxSender::class)->run(null, [], $dry);
    }

    private function nextMinute(): FmsSendReport
    {
        Carbon::setTestNow(now()->addMinute());

        return $this->sendOutbox();
    }

    private function admin(): User
    {
        return $this->admin ??= $this->adminUser();
    }

    private function pending(string $target = 'staging'): FmsOutbox
    {
        return $this->outboxRow([
            'transaction_id' => ++$this->sequence, 'target' => $target, 'status' => FmsOutbox::STATUS_PENDING,
            'alasan_kode' => null, 'alasan_catatan' => null, 'next_attempt_at' => null,
        ]);
    }

    /** Penanda BASI: gagal dengan sidik dari konfigurasi lama (sidik konfigurasi sekarang berbeda). */
    private function staleMarker(int $status = 401, string $note = self::REJECTION, string $target = 'staging'): FmsOutbox
    {
        return $this->outboxRow([
            'transaction_id' => ++$this->sequence, 'target' => $target, 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null,
            'alasan_catatan' => $note.FmsTargetHold::NOTE_SENTENCE, 'attempts' => 1, 'last_http_status' => $status,
            'last_reason' => $status === 401 ? 'AUTH_FAILED' : null, 'last_attempt_at' => now(), 'sidik_kredensial' => '0123456789abcdef',
        ]);
    }

    /** Penanda AKTIF: sidik cocok dengan konfigurasi target sekarang. */
    private function activeMarker(int $status = 404, string $target = 'staging', string $note = ''): FmsOutbox
    {
        return $this->outboxRow([
            'transaction_id' => ++$this->sequence, 'target' => $target, 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null,
            'alasan_catatan' => ($note === '' ? FmsTargetHold::failureNote(FmsTargetHold::causeFor($status), $status, null, true) : $note.FmsTargetHold::NOTE_SENTENCE),
            'attempts' => 1, 'last_http_status' => $status, 'last_attempt_at' => now()->subHour(), 'sidik_kredensial' => FmsConfig::credentialFingerprint($target),
        ]);
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, FmsTindakanAdmin> */
    private function trail(?FmsOutbox $row = null)
    {
        $query = FmsTindakanAdmin::where('aksi', FmsTindakanAdmin::AKSI_LEPAS_OTOMATIS)->orderBy('id');

        return $row === null ? $query->get() : $query->where('outbox_id', $row->id)->get();
    }

    private function answerCreated(): void
    {
        $this->fmsResponder = fn () => self::created();
    }

    // ----------------------------------------------------------------------------------------------------- penanda basi kembali

    public function test_pengembalian_penanda_basi_menulis_satu_jejak_sistem_dari_gagal_ke_menunggu(): void
    {
        $marker = $this->staleMarker();
        $this->enableFmsSync(['staging']);

        $report = $this->sendOutbox();

        $this->assertSame(1, $report->staleRequeued);
        $trail = $this->trail();
        $this->assertCount(1, $trail);
        $entry = $trail->first();
        $this->assertNull($entry->user_id, 'aktor sistem: user_id NULL');
        $this->assertSame('lepas_otomatis', $entry->aksi);
        $this->assertSame($marker->id, $entry->outbox_id);
        $this->assertSame($marker->transaction_id, $entry->transaction_id);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $entry->dari_status);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $entry->ke_status);
        $this->assertNull($entry->alasan_sebelum, 'penanda tidak punya alasan_kode');
        $this->assertSame($marker->payload_sha256, $entry->payload_sha256_sebelum);
        $this->assertSame($marker->payload_sha256, $entry->payload_sha256_sesudah, 'isi beku tidak berubah');
        $this->assertNull($entry->kunci_idempotensi);
        $this->assertNull($entry->percobaan_manual);
        $this->assertFalse((bool) $entry->persetujuan_periode);
        $this->assertStringStartsWith('Dilepas otomatis oleh sistem:', $entry->catatan);
        $this->assertStringContainsString('HTTP 401, kredensial ditolak', $entry->catatan);
        $this->assertStringContainsString('Catatan penolakan sebelumnya: '.self::REJECTION, $entry->catatan, 'catatan penolakan lama tersimpan di riwayat');
        $this->assertStringNotContainsString('ditahan', $entry->catatan, 'kalimat penahanan tidak ikut disimpan');
    }

    public function test_catatan_penolakan_sebelumnya_disimpan_di_baris_yang_kembali_bukan_ditimpa(): void
    {
        $marker = $this->staleMarker();
        $this->enableFmsSync(['staging']);
        // Tanpa jawaban: baris kembali ke antrean tetapi dijawab gangguan (503), jadi tetap menunggu dengan catatannya.
        $this->fmsResponder = fn () => Http::response('', 503);

        $this->sendOutbox();

        $fresh = $marker->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $fresh->status);
        $this->assertStringStartsWith('Kredensial target berubah sejak baris ini ditolak FMS; dikembalikan ke antrean otomatis (isi dan kunci Idempotency sama).', (string) $fresh->alasan_catatan, 'kalimat L-7b tetap');
        $this->assertStringContainsString('Catatan penolakan sebelumnya: '.self::REJECTION, (string) $fresh->alasan_catatan);
        $this->assertStringNotContainsString('ditahan', (string) $fresh->alasan_catatan);
    }

    public function test_riwayat_menjadi_penyimpan_tahan_lama_sesudah_baris_terkirim_menghapus_catatan_barisnya(): void
    {
        $marker = $this->staleMarker();
        $this->enableFmsSync(['staging']);
        $this->answerCreated();

        $report = $this->sendOutbox();

        $this->assertSame(1, $report->sent);
        $this->assertNull($marker->fresh()->alasan_catatan, 'catatan baris terkirim memang kosong (L-7b)');
        $this->assertStringContainsString(self::REJECTION, (string) $this->trail($marker)->sole()->catatan, 'tetapi penolakan sebelumnya tetap terbaca di riwayat');
        $this->assertSame(0, FmsTindakanAdmin::whereIn('aksi', FmsTindakanAdmin::AKSI)->count(), 'bukan tindakan admin');
    }

    public function test_sebab_url_memakai_kalimat_url_di_catatan_baris_dan_riwayat(): void
    {
        $marker = $this->staleMarker(404, 'URL target tidak ditemukan atau ditolak FMS (HTTP 404). Berhenti sampai diperbaiki: periksa URL target di .env.');
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = fn () => Http::response('', 503);

        $this->sendOutbox();

        $this->assertStringStartsWith('URL, Key ID, atau rahasia target berubah sejak baris ini ditolak FMS (URL target tidak ditemukan atau ditolak); dikembalikan ke antrean otomatis', (string) $marker->fresh()->alasan_catatan);
        $entry = $this->trail($marker)->sole();
        $this->assertStringContainsString('HTTP 404, URL target tidak ditemukan atau ditolak', $entry->catatan);
        $this->assertStringContainsString('Catatan penolakan sebelumnya: URL target tidak ditemukan atau ditolak FMS (HTTP 404)', $entry->catatan);
    }

    public function test_jejak_idempoten_eksekusi_berikutnya_dan_pemenang_balapan_tidak_menulis_lagi(): void
    {
        $marker = $this->staleMarker();
        $this->enableFmsSync(['staging']);
        $this->answerCreated();
        $before = FmsOutbox::sales()->whereKey($marker->id)->first(['id', 'transaction_id', 'alasan_kode', 'alasan_catatan', 'last_http_status', 'payload_sha256']);

        $this->sendOutbox();
        $this->nextMinute();
        $this->nextMinute();

        $this->assertCount(1, $this->trail(), 'eksekusi berikutnya tidak menemukan penanda basi lagi');

        // Pengirim lain yang kalah balapan: baris sudah bukan 'gagal' (sudah dikembalikan pemenang), jadi UPDATE bersyarat tidak mengubah apa pun.
        $method = new \ReflectionMethod(FmsOutboxSender::class, 'requeueStaleMarker');
        $moved = $method->invoke(app(FmsOutboxSender::class), $before, FmsConfig::credentialFingerprint('staging'));

        $this->assertSame(0, $moved);
        $this->assertCount(1, $this->trail(), 'yang kalah tidak menulis jejak');
    }

    public function test_dry_run_dan_saklar_mati_tidak_menulis_jejak_dan_tidak_mengubah_baris(): void
    {
        $marker = $this->staleMarker();
        $this->enableFmsSync(['staging']);
        $snapshot = (array) DB::table('fms_outbox')->find($marker->id);

        $dry = $this->sendOutbox(dry: true);
        $this->assertSame(1, $dry->staleRequeued, 'dry-run hanya menghitung');
        $this->assertCount(0, $this->trail());
        $this->assertSame($snapshot, (array) DB::table('fms_outbox')->find($marker->id));

        config(['fms.sync_enabled' => false]);
        $this->sendOutbox();
        $this->assertCount(0, $this->trail());
        $this->assertSame($snapshot, (array) DB::table('fms_outbox')->find($marker->id));
    }

    public function test_dua_penanda_basi_menghasilkan_dua_jejak_satu_per_baris(): void
    {
        $a = $this->staleMarker();
        $b = $this->staleMarker(403);
        $this->enableFmsSync(['staging']);
        $this->answerCreated();

        $report = $this->sendOutbox();

        $this->assertSame(2, $report->staleRequeued);
        $this->assertSame([$a->id, $b->id], $this->trail()->pluck('outbox_id')->all());
        $this->assertStringContainsString('HTTP 403', (string) $this->trail($b)->sole()->catatan);
    }

    public function test_catatan_penolakan_dibersihkan_dan_dipotong_di_riwayat_dan_di_baris(): void
    {
        $marker = $this->staleMarker(401, 'FMS menolak permintaan (HTTP 401). Hubungi pembeli.uji@example.test atau 081234567890 '.str_repeat('panjang ', 120));
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = fn () => Http::response('', 503);

        $this->sendOutbox();

        $entry = $this->trail($marker)->sole();
        $this->assertStringNotContainsString('pembeli.uji@example.test', $entry->catatan);
        $this->assertStringNotContainsString('081234567890', $entry->catatan);
        $this->assertStringContainsString('[email]', $entry->catatan);
        $this->assertLessThanOrEqual(1000, mb_strlen($entry->catatan));
        $this->assertLessThanOrEqual(1000, mb_strlen((string) $marker->fresh()->alasan_catatan), 'catatan baris juga dibatasi');
    }

    public function test_riwayat_dan_catatan_tanpa_url_host_key_id_rahasia_sidik_atau_data_pembeli(): void
    {
        $marker = $this->staleMarker();
        $this->enableFmsSync(['staging']);
        $this->answerCreated();

        $this->sendOutbox();

        $text = DB::table('fms_tindakan_admin')->get()->map(fn ($row) => json_encode($row, JSON_UNESCAPED_UNICODE))->implode("\n")."\n"
            .json_encode((array) DB::table('fms_outbox')->find($marker->id, ['alasan_catatan', 'last_error', 'last_reason', 'alasan_kode']), JSON_UNESCAPED_UNICODE);

        foreach (array_merge($this->secretNeedles(), ['0123456789abcdef', FmsConfig::credentialFingerprint('staging'), 'Pembeli Uji', 'pembeli.uji@example.test']) as $needle) {
            $this->assertStringNotContainsString((string) $needle, $text);
        }
    }

    // ------------------------------------------------------------------------------------------------------------------ probe

    public function test_probe_diterima_menulis_jejak_untuk_penanda_dan_penanda_saudara_dan_menyimpan_catatan_mereka(): void
    {
        config(['fms.hold_probe_minutes' => 30]);
        $this->enableFmsSync(['staging']);
        $first = $this->activeMarker(404);
        $sibling = $this->activeMarker(404);
        $pending = $this->pending();
        $this->answerCreated();

        $report = $this->sendOutbox();

        $this->assertSame(1, $report->probed);
        $this->assertSame([], $report->suspended);
        $this->assertSame(FmsOutbox::STATUS_SENT, $first->fresh()->status, 'baris penanda yang diprobe terkirim');
        $this->assertSame(FmsOutbox::STATUS_SENT, $sibling->fresh()->status, 'saudara kembali ke antrean dan ikut terkirim pada eksekusi yang sama');
        $this->assertSame(FmsOutbox::STATUS_SENT, $pending->fresh()->status);

        $trail = $this->trail();
        $this->assertCount(2, $trail, 'satu jejak untuk baris yang diprobe dan satu untuk saudaranya');

        $probed = $this->trail($first)->sole();
        $this->assertNull($probed->user_id);
        $this->assertSame(FmsOutbox::STATUS_FAILED, $probed->dari_status);
        $this->assertSame(FmsOutbox::STATUS_SENT, $probed->ke_status, 'status akhir baris yang diprobe');
        $this->assertStringContainsString('probe penahanan', $probed->catatan);
        $this->assertStringContainsString('Catatan penolakan sebelumnya: URL target tidak ditemukan atau ditolak FMS (HTTP 404)', $probed->catatan);

        $released = $this->trail($sibling)->sole();
        $this->assertSame(FmsOutbox::STATUS_FAILED, $released->dari_status);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $released->ke_status);
        $this->assertStringContainsString('diterima FMS pada probe penahanan', $released->catatan);
        $this->assertStringContainsString('Catatan penolakan sebelumnya: URL target tidak ditemukan atau ditolak FMS (HTTP 404)', $released->catatan);
    }

    public function test_probe_diterima_menyimpan_catatan_saudara_di_barisnya_selama_belum_terkirim(): void
    {
        config(['fms.hold_probe_minutes' => 30]);
        $this->enableFmsSync(['staging']);
        $first = $this->activeMarker(404);
        $sibling = $this->activeMarker(404);
        // Probe diterima; saudara kembali ke antrean tetapi eksekusi berikutnya belum jatuh tempo: jawaban pertama sukses, lalu gangguan.
        $this->fmsResponder = fn (Request $request, string $t, int $nth) => $nth === 1 ? self::created() : Http::response('', 503);

        $this->sendOutbox();

        $this->assertSame(FmsOutbox::STATUS_SENT, $first->fresh()->status);
        $row = $sibling->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $row->status);
        $this->assertStringContainsString('Catatan penolakan sebelumnya: URL target tidak ditemukan atau ditolak FMS (HTTP 404)', (string) $row->alasan_catatan);
        $this->assertStringNotContainsString('ditahan', (string) $row->alasan_catatan);
    }

    public function test_probe_yang_ditolak_lagi_tidak_meninggalkan_jejak_dan_tidak_mengubah_riwayat(): void
    {
        config(['fms.hold_probe_minutes' => 30]);
        $this->enableFmsSync(['staging']);
        $marker = $this->activeMarker(404);
        $this->fmsResponder = fn () => Http::response('', 404);

        for ($round = 1; $round <= 4; $round++) {
            Carbon::setTestNow(now()->addMinutes(31));
            $report = $this->sendOutbox();

            $this->assertSame(1, $report->probed, "probe ke-{$round}");
            $this->assertArrayHasKey('staging', $report->suspended);
        }

        $this->assertCount(0, $this->trail(), 'empat probe yang sama-sama ditolak: tanpa jejak (bukan 48 baris per hari)');
        $this->assertSame(FmsOutbox::STATUS_FAILED, $marker->fresh()->status);
        $this->assertSame(5, (int) $marker->fresh()->attempts);
    }

    // ------------------------------------------------------------------------------------------------------------- tahan galat

    public function test_kegagalan_menulis_jejak_tidak_menghalangi_pengembalian_dan_hanya_kelas_galat_dicatat(): void
    {
        $marker = $this->staleMarker();
        $this->enableFmsSync(['staging']);
        $this->answerCreated();
        Event::listen('eloquent.creating: '.FmsTindakanAdmin::class, function () {
            throw new \RuntimeException('galat uji dengan nilai rahasia fmss_BOCOR');
        });

        $report = $this->sendOutbox();

        $this->assertSame(1, $report->staleRequeued, 'baris tetap dikembalikan');
        $this->assertSame(1, $report->sent, 'dan terkirim');
        $this->assertSame(FmsOutbox::STATUS_SENT, $marker->fresh()->status);
        $this->assertSame(0, FmsTindakanAdmin::count());

        $failure = array_values(array_filter($this->loggedLines, fn (string $line) => str_contains($line, 'fms.system_trail_failed')));
        $this->assertCount(1, $failure);
        $this->assertStringContainsString('RuntimeException', $failure[0], 'hanya kelas galat');
        $this->assertStringNotContainsString('fmss_BOCOR', implode("\n", $this->loggedLines), 'pesan galat tidak dicatat');
    }

    public function test_tanpa_tabel_riwayat_pengembalian_tetap_berjalan_tanpa_galat_dan_tanpa_log_kegagalan(): void
    {
        try {
            Schema::drop('fms_tindakan_admin');
            $this->assertFalse(FmsOutboxSchema::hasL7());
            $this->assertTrue(FmsOutboxSchema::hasL7b());

            $marker = $this->staleMarker();
            $this->enableFmsSync(['staging']);
            $this->answerCreated();

            $report = $this->sendOutbox();

            $this->assertSame(1, $report->staleRequeued);
            $this->assertSame(1, $report->sent);
            $this->assertSame(FmsOutbox::STATUS_SENT, $marker->fresh()->status);
            $this->assertStringNotContainsString('fms.system_trail_failed', implode("\n", $this->loggedLines), 'tabel yang belum ada dilewati diam-diam');
        } finally {
            Carbon::setTestNow();
            $this->artisan('migrate:fresh', ['--force' => true]);
        }

        $this->assertTrue(FmsOutboxSchema::hasL7(), 'skema dipulihkan');
    }

    // ----------------------------------------------------------------------------------------------------- aksi sistem bukan tombol

    public function test_aksi_sistem_tidak_masuk_daftar_aksi_admin_dan_tidak_pernah_ditawarkan_sebagai_tombol(): void
    {
        $this->assertSame(['lepas', 'tutup', 'coba_lagi', 'kirim_ulang'], FmsTindakanAdmin::AKSI, 'tetap empat tindakan admin');
        $this->assertNotContains(FmsTindakanAdmin::AKSI_LEPAS_OTOMATIS, FmsTindakanAdmin::AKSI);
        $this->assertArrayNotHasKey(FmsTindakanAdmin::AKSI_LEPAS_OTOMATIS, FmsTindakanAdmin::LABEL);

        foreach (FmsOutbox::ALL_STATUSES as $status) {
            $row = $this->outboxRow(['status' => $status, 'alasan_kode' => $status === FmsOutbox::STATUS_NEEDS_REVIEW ? FmsOutbox::REASON_OVER_LIMIT : null]);

            $this->assertNotContains(FmsTindakanAdmin::AKSI_LEPAS_OTOMATIS, FmsOutboxTransitions::actionsFor($row), $status);
            $this->assertNotNull(FmsOutboxTransitions::refusal(FmsTindakanAdmin::AKSI_LEPAS_OTOMATIS, $row), $status);
        }
    }

    public function test_layanan_tindakan_menolak_aksi_sistem_sebagai_kesalahan_pemrograman(): void
    {
        $row = $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null]);

        $this->expectException(\InvalidArgumentException::class);

        app(\App\Services\Fms\FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_LEPAS_OTOMATIS, $row->id, $this->admin(), 'Catatan uji panjang.');
    }

    // ------------------------------------------------------------------------------------------------------------ tampilan

    public function test_halaman_rincian_menampilkan_pelaku_sistem_dan_label_pelepasan_otomatis(): void
    {
        $marker = $this->staleMarker();
        $this->enableFmsSync(['staging']);
        $this->fmsResponder = fn () => Http::response('', 503);
        $this->sendOutbox();

        $html = Livewire::actingAs($this->admin())->test(FmsOutboxDetail::class, ['outbox' => $marker->id])->html();

        $this->assertStringContainsString('data-history-action="lepas_otomatis"', $html);
        $this->assertStringContainsString('Sistem (otomatis)', $html);
        $this->assertStringContainsString('Dilepas otomatis', $html);
        $this->assertStringContainsString('Catatan penolakan sebelumnya: '.self::REJECTION, html_entity_decode($html, ENT_QUOTES));
        $this->assertStringNotContainsString('(admin dihapus)', $html, 'aksi sistem bukan admin yang dihapus');
    }

    public function test_admin_yang_dihapus_tetap_ditampilkan_sebagai_admin_dihapus(): void
    {
        $row = $this->outboxRow(['status' => FmsOutbox::STATUS_PENDING, 'alasan_kode' => null]);
        FmsTindakanAdmin::create([
            'outbox_id' => $row->id, 'transaction_id' => $row->transaction_id, 'user_id' => 987654, 'aksi' => FmsTindakanAdmin::AKSI_COBA_LAGI,
            'dari_status' => FmsOutbox::STATUS_FAILED, 'ke_status' => FmsOutbox::STATUS_PENDING, 'catatan' => 'Sudah diperbaiki.',
        ]);

        $html = Livewire::actingAs($this->admin())->test(FmsOutboxDetail::class, ['outbox' => $row->id])->html();

        $this->assertStringContainsString('(admin dihapus)', $html);
        $this->assertStringNotContainsString('Sistem (otomatis)', $html);
    }
}
