<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsOutboxDetail;
use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\User;
use App\Services\Fms\ActionResult;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsOutboxWriteException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\Feature\Security\TampersWithLivewireState;
use Tests\TestCase;

/**
 * L-7 (butir a, halaman admin): rincian satu baris outbox FMS dan tindakannya (Lepas ke antrean, Tutup tanpa kwitansi, Coba lagi,
 * Kirim ulang manual) lewat komponen Livewire FmsOutboxDetail.
 *
 * Fokus tes ini: otorisasi di SETIAP permintaan lanjutan (pelajaran PR #49), id dan tindakan yang dimanipulasi klien, catatan wajib,
 * tombol hanya pada status yang sah, tindakan lewat antarmuka benar-benar memanggil layanan dan menghasilkan efek database yang
 * benar, klik ganda, transisi tidak sah ditolak tanpa efek samping, riwayat tampil, dan halaman tidak memuat data pembeli. Aturan
 * transisi itu sendiri diuji di FmsOutboxTransitionsTest dan FmsOutboxActionsTest (A1); di sini hanya yang menyangkut halaman.
 * FMS adalah Http::fake; tidak ada jaringan sungguhan.
 */
class FmsOutboxActionsPageTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;
    use TampersWithLivewireState;

    private const NOTE = 'Sudah dicek finance, boleh dilanjutkan.';

    private ?User $admin = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeStatefulFms();
        config(['fms.targets' => ['staging', 'produksi']]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();

        parent::tearDown();
    }

    // ------------------------------------------------------------------------------------------------------- pembantu

    private function admin(): User
    {
        return $this->admin ??= $this->adminUser();
    }

    private function page(FmsOutbox|int $row, ?User $as = null): Testable
    {
        return Livewire::actingAs($as ?? $this->admin())->test(FmsOutboxDetail::class, ['outbox' => $row instanceof FmsOutbox ? $row->id : $row]);
    }

    /** Seluruh atribut baris dari database (bukan dari model yang mungkin basi). */
    private function stored(FmsOutbox|int $row): array
    {
        return (array) DB::table('fms_outbox')->find($row instanceof FmsOutbox ? $row->id : $row);
    }

    private function history(FmsOutbox|int $row): \Illuminate\Support\Collection
    {
        return FmsTindakanAdmin::where('outbox_id', $row instanceof FmsOutbox ? $row->id : $row)->orderBy('id')->get();
    }

    private function revokeAdmin(User $user): void
    {
        $user->removeRole('admin');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertFalse($user->hasRole('admin'), 'peran seharusnya sudah dicabut');
    }

    private function sendOutbox(): void
    {
        $this->enableFmsSync();
        app(FmsOutboxSender::class)->run();
    }

    /** @return list<string> nilai atribut data-action pada tombol yang tampil */
    private function buttons(Testable $page): array
    {
        preg_match_all('/<button[^>]*data-action="([a-z_]+)"/', $page->html(), $matches);

        return $matches[1];
    }

    // ----------------------------------------------------------------------------------------------------------- akses

    public function test_tamu_diarahkan_ke_login_dan_hanya_admin_yang_membuka_rincian(): void
    {
        $row = $this->outboxRow();
        $url = route('admin.fms-outbox.show', $row->id);

        $this->get($url)->assertRedirect(route('login'));

        foreach (['student', 'instructor'] as $role) {
            $this->actingAs($this->makeUser($role))->get($url)->assertForbidden();
        }

        $this->actingAs($this->admin())->get($url)->assertOk()->assertSee('Rincian baris outbox FMS #'.$row->id);
    }

    public function test_rute_rincian_di_grup_hanya_admin_menerima_angka_dan_id_tidak_ada_404(): void
    {
        $route = app('router')->getRoutes()->getByName('admin.fms-outbox.show');

        $this->assertSame('admin/fms-outbox/{outbox}', $route->uri());
        $this->assertContains('role:admin', $route->gatherMiddleware());
        $this->assertNotContains('role:admin|instructor', $route->gatherMiddleware());

        $this->actingAs($this->admin());
        $this->get('/admin/fms-outbox/abc')->assertNotFound();
        $this->get('/admin/fms-outbox/999999')->assertNotFound();
        $this->get('/admin/fms-outbox/0')->assertNotFound();
        $this->get('/admin/fms-outbox/99999999999999999999999')->assertNotFound();
    }

    public function test_komponen_menolak_non_admin_di_setiap_permintaan_termasuk_permintaan_lanjutan(): void
    {
        $row = $this->outboxRow();

        foreach (['student', 'instructor'] as $role) {
            Livewire::actingAs($this->makeUser($role))->test(FmsOutboxDetail::class, ['outbox' => $row->id])->assertForbidden();
        }

        // Admin memuat halaman; permintaan lanjutan Livewire (/livewire/update) tidak melewati middleware rute.
        $component = $this->page($row);
        $this->actingAs($this->makeUser('student'));
        $this->assertSame(403, $this->statusOf(fn () => $component->set('catatan', self::NOTE)));
    }

    public function test_peran_admin_dicabut_di_antara_dua_permintaan_semua_tindakan_ditolak_403_dan_baris_tidak_berubah(): void
    {
        $rows = [
            'lepas' => $this->outboxRow(['alasan_kode' => FmsOutbox::REASON_OVER_LIMIT]),
            'tutup' => $this->outboxRow(['alasan_kode' => FmsOutbox::REASON_MANUAL_PAYMENT]),
            'cobaLagi' => $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'alasan_catatan' => null]),
            'kirimUlang' => $this->outboxRow(['alasan_kode' => 'PERIOD_CLOSED', 'attempts' => 1]),
        ];
        $before = array_map(fn (FmsOutbox $row) => $this->stored($row), $rows);

        $actor = $this->makeUser('admin');
        $pages = [];
        foreach ($rows as $method => $row) {
            $pages[$method] = $this->page($row, $actor)->set('catatan', self::NOTE);
        }

        // Peran dicabut SESUDAH halaman dimuat dan catatan diisi: snapshot lama masih di tangan pengguna itu.
        $this->revokeAdmin($actor);

        foreach ($pages as $method => $page) {
            $this->assertSame(403, $this->statusOf(fn () => $page->call($method)), 'tindakan '.$method.' harus ditolak');
        }

        foreach ($rows as $method => $row) {
            $this->assertSame($before[$method], $this->stored($row), 'baris tidak boleh berubah: '.$method);
        }
        $this->assertSame(0, FmsTindakanAdmin::count(), 'tidak ada riwayat dari tindakan yang ditolak');
        $this->assertNoFmsRequests();
    }

    public function test_snapshot_milik_admin_yang_dipegang_pengguna_lain_ditolak_tanpa_efek_samping(): void
    {
        $row = $this->outboxRow();
        $before = $this->stored($row);

        foreach (['student', 'instructor'] as $role) {
            foreach (['tutup', 'lepas', 'cobaLagi', 'kirimUlang'] as $method) {
                // Komponen baru per percobaan: sesudah respons 403 komponen uji tidak dapat dipakai lagi.
                $page = $this->page($row)->set('catatan', self::NOTE);
                $this->actingAs($this->makeUser($role));

                $this->assertSame(403, $this->statusOf(fn () => $page->call($method)), $role.' / '.$method);
            }
        }

        $this->assertSame($before, $this->stored($row));
        $this->assertCount(0, $this->history($row));
    }

    // ------------------------------------------------------------------------- id dan tindakan yang dimanipulasi klien

    public function test_id_baris_dan_pesan_terkunci_klien_tidak_dapat_mengubahnya(): void
    {
        $own = $this->outboxRow();
        $other = $this->outboxRow();
        $page = $this->page($own);

        $this->assertFalse($this->tamper($page, 'outboxId', $other->id), 'outboxId harus #[Locked]');
        $this->assertFalse($this->tamper($page, 'pesan', 'Berhasil.'), 'hasil tindakan tidak boleh dipalsukan klien');
        $this->assertFalse($this->tamper($page, 'pesanOk', true));
        $this->assertFalse($this->tamper($page, 'pesanKode', 'ok'));
        $this->assertSame($own->id, $page->get('outboxId'));
    }

    public function test_tindakan_tanpa_parameter_id_dari_argumen_klien_diabaikan(): void
    {
        $own = $this->outboxRow();
        $other = $this->outboxRow();
        $otherBefore = $this->stored($other);

        // Klien mengirim id baris lain sebagai argumen: metode tidak menerima parameter, jadi yang dipakai tetap id terkunci.
        $this->page($own)->set('catatan', self::NOTE)->call('tutup', $other->id);

        $this->assertSame(FmsOutbox::STATUS_CLOSED, $own->fresh()->status);
        $this->assertSame($otherBefore, $this->stored($other), 'baris lain tidak tersentuh');
        $this->assertCount(1, $this->history($own));
        $this->assertCount(0, $this->history($other));

        foreach (['lepas', 'tutup', 'cobaLagi', 'kirimUlang'] as $method) {
            $this->assertSame(0, (new \ReflectionMethod(FmsOutboxDetail::class, $method))->getNumberOfParameters(), $method.' tanpa parameter');
        }
    }

    public function test_metode_privat_dan_tindakan_tidak_dikenal_tidak_dapat_dipanggil_klien(): void
    {
        $row = $this->outboxRow();
        $before = $this->stored($row);
        $page = $this->page($row)->set('catatan', self::NOTE);

        foreach (['jalankan', 'perform', 'hapus', 'tandaiTerkirim'] as $method) {
            $this->assertSame(500, $this->statusOf(fn () => $page->call($method, 'lepas')), $method.' bukan tindakan publik');
        }

        $this->assertSame($before, $this->stored($row));
        $this->assertCount(0, $this->history($row));

        // Satu-satunya metode publik tindakan (selain mount dan render) yang ditulis di berkas komponen.
        $file = (new \ReflectionClass(FmsOutboxDetail::class))->getFileName();
        $own = array_map(fn (\ReflectionMethod $m) => $m->getName(), array_filter(
            (new \ReflectionClass(FmsOutboxDetail::class))->getMethods(\ReflectionMethod::IS_PUBLIC),
            fn (\ReflectionMethod $m) => $m->getFileName() === $file,
        ));
        $this->assertEqualsCanonicalizing(['mount', 'lepas', 'tutup', 'cobaLagi', 'kirimUlang', 'render'], array_values($own));
    }

    public function test_id_yang_tidak_ada_atau_dihapus_sesudah_dimuat_404(): void
    {
        Livewire::actingAs($this->admin())->test(FmsOutboxDetail::class, ['outbox' => 999999])->assertNotFound();

        $row = $this->outboxRow();
        $page = $this->page($row)->set('catatan', self::NOTE);
        DB::table('fms_outbox')->where('id', $row->id)->delete();

        $this->assertSame(404, $this->statusOf(fn () => $page->call('tutup')), 'baris hilang sesudah halaman dimuat');
        $this->assertCount(0, FmsTindakanAdmin::all());
    }

    // ------------------------------------------------------------------------------------------------------- catatan

    public function test_catatan_kosong_atau_tidak_sah_ditolak_dengan_galat_dan_tanpa_mengubah_baris(): void
    {
        $row = $this->outboxRow();
        $before = $this->stored($row);

        foreach ([
            'kosong' => '',
            'spasi' => '        ',
            'empat karakter' => 'abcd',
            'lima ratus satu' => str_repeat('a', 501),
            'hanya spasi di dalam (sesudah dibersihkan terlalu pendek)' => '   x   y   ',
        ] as $label => $note) {
            foreach (['lepas', 'tutup'] as $method) {
                $page = $this->page($row)->set('catatan', $note)->call($method);
                $page->assertHasErrors(['catatan']);
                $this->assertSame($before, $this->stored($row), $label.' / '.$method.': baris tidak berubah');
            }
        }

        $this->assertCount(0, $this->history($row), 'penolakan tidak menulis riwayat');
        $this->assertNoFmsRequests();
    }

    public function test_pesan_galat_catatan_jelas_dan_form_menjaga_isian_yang_ditolak(): void
    {
        $row = $this->outboxRow(['status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null, 'alasan_catatan' => null]);

        // Tombol memang tidak ada untuk baris terkirim, tetapi klien dapat memanggil metodenya: ditolak layanan dengan pesan jelas.
        $page = $this->page($row)->set('catatan', self::NOTE)->call('lepas');

        $page->assertSee('Tindakan Lepas ke antrean tidak berlaku untuk baris berstatus terkirim.');
        $this->assertSame(self::NOTE, $page->get('catatan'), 'catatan yang ditolak tidak dikosongkan');

        $empty = $this->page($this->outboxRow())->call('tutup');
        $empty->assertHasErrors(['catatan']);
        $empty->assertSee('Catatan wajib diisi (minimal 5 karakter).');
    }

    public function test_email_dan_npwp_di_catatan_disamarkan_di_riwayat_dan_halaman(): void
    {
        $row = $this->outboxRow();

        $page = $this->page($row)->set('catatan', 'Cek dengan budi.rahasia@contoh.org dan NPWP 01.234.567.8-901.000 sudah sesuai.')->call('tutup');

        $entry = $this->history($row)->first();
        $this->assertSame('Cek dengan [email] dan NPWP [npwp] sudah sesuai.', $entry->catatan);
        $html = $page->html();
        $this->assertStringNotContainsString('budi.rahasia@contoh.org', $html);
        $this->assertStringNotContainsString('01.234.567.8-901.000', $html);
        $this->assertStringContainsString('Cek dengan [email] dan NPWP [npwp] sudah sesuai.', $html);
    }

    // ----------------------------------------------------------------------------------------------------------- tombol

    public function test_tombol_hanya_muncul_pada_status_dan_jenis_yang_sah(): void
    {
        $cases = [
            'perlu ditinjau OVER_LIMIT' => [['alasan_kode' => FmsOutbox::REASON_OVER_LIMIT], ['lepas', 'tutup']],
            'perlu ditinjau MANUAL_PAYMENT' => [['alasan_kode' => FmsOutbox::REASON_MANUAL_PAYMENT], ['lepas', 'tutup']],
            'perlu ditinjau DUPLICATE_PAYMENT' => [['alasan_kode' => FmsOutbox::REASON_DUPLICATE_PAYMENT], ['lepas', 'tutup']],
            'ditolak FMS (422 PERIOD_CLOSED)' => [['alasan_kode' => 'PERIOD_CLOSED', 'attempts' => 1], ['kirim_ulang', 'tutup']],
            'ditolak FMS (FMS_REJECTED)' => [['alasan_kode' => FmsOutbox::REASON_FMS_REJECTED, 'attempts' => 1], ['kirim_ulang', 'tutup']],
            'FMS tanpa nomor kwitansi' => [['alasan_kode' => FmsOutbox::REASON_FMS_NO_RECEIPT, 'attempts' => 1], ['tutup']],
            'gagal' => [['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'alasan_catatan' => null, 'attempts' => 1], ['coba_lagi']],
            'entri tinjauan internal' => [['kind' => FmsOutbox::KIND_REVIEW, 'target' => FmsOutbox::TARGET_REVIEW, 'dedupe_key' => 'dup:K1', 'alasan_kode' => FmsOutbox::REASON_DUPLICATE_PAYMENT], ['tutup']],
            'menunggu' => [['status' => FmsOutbox::STATUS_PENDING, 'alasan_kode' => null, 'alasan_catatan' => null], []],
            'terkirim' => [['status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null, 'alasan_catatan' => null, 'receipt_number' => 'LMS-2027-000001'], []],
            'ditutup' => [['status' => FmsOutbox::STATUS_CLOSED, 'alasan_kode' => null, 'ditutup_at' => now()], []],
            'sedang dikirim (diklaim pengirim)' => [['locked_until' => now()->addMinutes(2)], []],
            'sudah dibersihkan K-U2' => [['status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null, 'alasan_catatan' => null, 'pii_purged_at' => now()->subDay()], []],
        ];

        foreach ($cases as $label => [$attributes, $expected]) {
            $page = $this->page($this->outboxRow($attributes));

            $this->assertEqualsCanonicalizing($expected, $this->buttons($page), $label);

            if ($expected === []) {
                $page->assertSeeHtml('data-no-actions')->assertDontSeeHtml('data-catatan');
            } else {
                $page->assertSeeHtml('data-catatan');
            }
        }
    }

    public function test_alasan_tanpa_tombol_dijelaskan_di_halaman(): void
    {
        $this->page($this->outboxRow(['status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null, 'receipt_number' => 'LMS-2027-000001']))
            ->assertSee('Baris sudah terkirim ke FMS dan final; tidak ada tindakan.');
        $this->page($this->outboxRow(['status' => FmsOutbox::STATUS_CLOSED, 'alasan_kode' => null, 'ditutup_at' => now()]))
            ->assertSee('Baris sudah ditutup tanpa kwitansi dan final; tidak ada tindakan.');
        $this->page($this->outboxRow(['status' => FmsOutbox::STATUS_PENDING, 'alasan_kode' => null]))
            ->assertSee('Baris sudah dalam antrean; cron pengiriman akan mengirimnya.');
        $this->page($this->outboxRow(['locked_until' => now()->addMinutes(2)]))->assertSee('Baris sedang dikirim');
        $this->page($this->outboxRow(['status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null, 'pii_purged_at' => now()]))
            ->assertSee('Baris sudah dibersihkan (K-U2) dan final.');
        $this->page($this->outboxRow(['alasan_kode' => FmsOutbox::REASON_FMS_NO_RECEIPT]))->assertSee('cocokkan dulu di Admin FMS, lalu Tutup');
    }

    public function test_tombol_dan_tindakan_nonaktif_bila_migrasi_l7_belum_dijalankan(): void
    {
        $row = $this->outboxRow();
        $this->swapSchemaWithoutL7Marker();

        $page = $this->page($row);

        $this->assertSame([], $this->buttons($page));
        $page->assertSeeHtml('data-l7-missing')->assertSee('Migrasi L-7 belum dijalankan; tindakan dinonaktifkan.')->assertDontSeeHtml('data-section="history"');

        // Klien tetap tidak dapat melewatinya: layanan menolak dengan pesan jelas dan baris tidak berubah.
        $before = $this->stored($row);
        $page->set('catatan', self::NOTE)->call('tutup')->assertSee('Migrasi L-7 belum dijalankan (php artisan migrate).');
        $this->assertSame($before, $this->stored($row));
    }

    public function test_tabel_riwayat_belum_ada_halaman_tetap_tampil_tanpa_riwayat_dan_tanpa_tombol(): void
    {
        $row = $this->outboxRow();
        $real = Schema::getFacadeRoot();
        Schema::swap(new class($real)
        {
            public function __construct(private object $real) {}

            public function hasTable($table)
            {
                return $table === 'fms_tindakan_admin' ? false : $this->real->hasTable($table);
            }

            public function __call($method, $arguments)
            {
                return $this->real->$method(...$arguments);
            }
        });
        $touched = [];
        DB::listen(function ($query) use (&$touched) {
            if (str_contains($query->sql, 'fms_tindakan_admin')) {
                $touched[] = $query->sql;
            }
        });

        $page = $this->page($row);

        $page->assertOk()->assertSeeHtml('data-l7-missing')->assertDontSeeHtml('data-section="history"');
        $this->assertSame([], $this->buttons($page));
        $this->assertSame([], $touched, 'tabel riwayat tidak disentuh sebelum dimigrasi');
    }

    public function test_tabel_outbox_belum_ada_menampilkan_petunjuk_bukan_galat(): void
    {
        $real = Schema::getFacadeRoot();
        Schema::swap(new class($real)
        {
            public function __construct(private object $real) {}

            public function hasTable($table)
            {
                return $table === 'fms_outbox' ? false : $this->real->hasTable($table);
            }

            public function __call($method, $arguments)
            {
                return $this->real->$method(...$arguments);
            }
        });
        $touched = [];
        DB::listen(function ($query) use (&$touched) {
            if (str_contains($query->sql, 'fms_outbox')) {
                $touched[] = $query->sql;
            }
        });

        $this->actingAs($this->admin())->get(route('admin.fms-outbox.show', 5))->assertOk()->assertSee('Tabel outbox belum ada.');
        $this->assertSame([], $touched);
    }

    // ------------------------------------------------------------------ tindakan lewat antarmuka memanggil layanan

    public function test_tindakan_memanggil_layanan_dengan_id_terkunci_aktor_catatan_dan_persetujuan(): void
    {
        $row = $this->outboxRow();
        $admin = $this->admin();

        $service = Mockery::mock(FmsOutboxActions::class);
        $service->shouldReceive('perform')->once()
            ->with('tutup', $row->id, Mockery::on(fn ($actor) => $actor instanceof User && $actor->is($admin)), self::NOTE, false, Mockery::type('string'))
            ->andReturn(ActionResult::success('Baris ditutup tanpa kwitansi.', 1));
        $service->shouldReceive('perform')->once()
            ->with('lepas', $row->id, Mockery::on(fn ($actor) => $actor->is($admin)), 'Periode sudah disetujui finance.', true, Mockery::type('string'))
            ->andReturn(ActionResult::refused('status_tidak_sah', 'Tindakan Lepas ke antrean tidak berlaku untuk baris berstatus menunggu.'));
        $this->app->instance(FmsOutboxActions::class, $service);

        $page = $this->page($row)->set('catatan', self::NOTE)->call('tutup');
        $page->assertSee('Baris ditutup tanpa kwitansi.')->assertSeeHtml('data-action-ok="1"');
        $this->assertSame('', $page->get('catatan'), 'formulir dikosongkan sesudah berhasil');

        $page->set('catatan', 'Periode sudah disetujui finance.')->set('setujuiPeriode', true)->call('lepas');
        $page->assertSee('tidak berlaku untuk baris berstatus menunggu')->assertSeeHtml('data-action-ok="0"');
        $this->assertSame('Periode sudah disetujui finance.', $page->get('catatan'), 'penolakan menjaga isian');
    }

    public function test_lepas_lewat_antarmuka_efek_database_riwayat_dan_pengiriman_oleh_cron(): void
    {
        $trx = $this->queueSale('6000000.00', ['price' => 6000000]);
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
        $shaBefore = $row->payload_sha256;

        $page = $this->page($row)->set('catatan', self::NOTE)->call('lepas');

        $page->assertSee('Baris dilepas ke antrean');
        $released = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $released->status);
        $this->assertNotNull($released->dilepas_at);
        $this->assertSame($shaBefore, $released->payload_sha256);
        $entry = $this->history($row)->sole();
        $this->assertSame([$this->admin()->id, FmsTindakanAdmin::AKSI_LEPAS, FmsOutbox::STATUS_NEEDS_REVIEW, FmsOutbox::STATUS_PENDING, self::NOTE],
            [$entry->user_id, $entry->aksi, $entry->dari_status, $entry->ke_status, $entry->catatan]);
        $this->assertSame(FmsOutbox::REASON_OVER_LIMIT, $entry->alasan_sebelum);
        $this->assertNoFmsRequests('Lepas dari halaman tidak mengirim apa pun');
        $this->assertSame([], $this->buttons($page), 'baris menunggu tidak punya tombol');

        $this->sendOutbox();

        $this->assertSame(FmsOutbox::STATUS_SENT, $row->fresh()->status);
        $this->assertSame(['lms-tx:'.$trx->id], $this->fmsKeysSentTo('staging'), 'kunci biasa untuk Lepas');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $this->saleRow($trx, 'produksi')->status, 'baris lain tidak ikut');
    }

    public function test_tutup_lewat_antarmuka_status_final_dan_tidak_lagi_diambil_pengirim(): void
    {
        $trx = $this->queueSale('6000000.00', ['price' => 6000000]);
        $row = $this->saleRow($trx, 'staging');

        $page = $this->page($row)->set('catatan', 'Uang dikembalikan lewat refund Midtrans.')->call('tutup');

        $page->assertSee('Baris ditutup tanpa kwitansi.')->assertSee('Ditutup tanpa kwitansi 13 Jan 2027, 10:00 WIB');
        $closed = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $closed->status);
        $this->assertNotNull($closed->ditutup_at);
        $this->assertNull($closed->next_attempt_at);
        $this->assertSame([], $this->buttons($page));
        $this->assertSame('Uang dikembalikan lewat refund Midtrans.', $this->history($row)->sole()->catatan);

        $this->sendOutbox();
        $this->assertNoFmsRequests('baris ditutup tidak pernah dikirim');
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $row->fresh()->status);
    }

    public function test_coba_lagi_lewat_antarmuka_gagal_kembali_menunggu(): void
    {
        $row = $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'alasan_catatan' => null, 'attempts' => 2, 'last_http_status' => 403]);
        $shaBefore = $row->payload_sha256;

        $page = $this->page($row)->set('catatan', 'Kredensial FMS sudah diperbaiki.')->call('cobaLagi');

        $page->assertSee('Baris dikembalikan ke antrean');
        $retried = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $retried->status);
        $this->assertSame(2, (int) $retried->attempts, 'jejak percobaan dipertahankan');
        $this->assertSame($shaBefore, $retried->payload_sha256);
        $this->assertSame(0, (int) $retried->percobaan_manual);
        $this->assertSame(FmsTindakanAdmin::AKSI_COBA_LAGI, $this->history($row)->sole()->aksi);
    }

    public function test_kirim_ulang_lewat_antarmuka_kunci_r1_ditampilkan_dikirim_cron_dan_tercatat(): void
    {
        [$trx, $row] = $this->rejectedSale();

        $page = $this->page($row);
        $page->assertSee('lms-tx:'.$trx->id.':r1')->assertSeeHtml('data-action-help');
        $this->assertEqualsCanonicalizing(['kirim_ulang', 'tutup'], $this->buttons($page));

        $page->set('catatan', 'Periode FMS sudah dibuka kembali oleh finance.')->call('kirimUlang');

        $page->assertSee('lms-tx:'.$trx->id.':r1');
        $resent = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $resent->status);
        $this->assertSame(1, (int) $resent->percobaan_manual);
        $entry = $this->history($row)->sole();
        $this->assertSame([FmsTindakanAdmin::AKSI_KIRIM_ULANG, 'lms-tx:'.$trx->id.':r1', 1], [$entry->aksi, $entry->kunci_idempotensi, $entry->percobaan_manual]);
        $this->assertNoFmsRequests('Kirim ulang dari halaman hanya menjadwalkan');
        $page->assertSee('Percobaan manual: 1');

        $this->fmsRejectReason = null;
        $this->sendOutbox();

        $this->assertSame(FmsOutbox::STATUS_SENT, $row->fresh()->status);
        $this->assertSame(['lms-tx:'.$trx->id.':r1'], $this->fmsKeysSentTo('staging'), 'cron memakai kunci r1 sesudah Kirim ulang');
        $this->assertSame(1, $this->fmsReceiptCount('staging'), 'tepat satu kwitansi');
    }

    // ----------------------------------------------------------------------------- klik ganda dan transisi tidak sah

    public function test_klik_ganda_satu_perubahan_satu_riwayat_dan_pesan_kedua_jelas(): void
    {
        [, $row] = $this->rejectedSale();

        $page = $this->page($row)->set('catatan', self::NOTE)->call('kirimUlang');
        $page->assertSeeHtml('data-action-ok="1"');
        $afterFirst = $this->stored($row);

        // Klik kedua dengan catatan yang sama (permintaan ganda): status sudah menunggu, ditolak tanpa efek samping.
        $page->set('catatan', self::NOTE)->call('kirimUlang');

        $page->assertSeeHtml('data-action-ok="0"')->assertSee('Tindakan Kirim ulang manual tidak berlaku untuk baris berstatus menunggu.');
        $this->assertSame($afterFirst, $this->stored($row), 'klik kedua tidak mengubah apa pun');
        $this->assertSame(1, (int) $this->stored($row)['percobaan_manual'], 'percobaan_manual naik tepat sekali');
        $this->assertCount(1, $this->history($row));

        // Tanpa catatan (formulir sudah dikosongkan sesudah berhasil): validasi menahan sebelum menyentuh layanan.
        $page->set('catatan', '')->call('kirimUlang')->assertHasErrors(['catatan']);
        $this->assertCount(1, $this->history($row));
    }

    public function test_dua_tab_admin_serentak_yang_kedua_ditolak_karena_status_sudah_berubah(): void
    {
        $row = $this->outboxRow();
        $tabA = $this->page($row)->set('catatan', self::NOTE);
        $tabB = $this->page($row, $this->makeUser('admin'))->set('catatan', 'Tab kedua mencoba menutup.');
        $this->assertEqualsCanonicalizing(['lepas', 'tutup'], $this->buttons($tabB), 'tab kedua masih melihat tombol lama');

        $tabA->call('lepas')->assertSeeHtml('data-action-ok="1"');
        $afterA = $this->stored($row);

        $tabB->call('tutup')->assertSeeHtml('data-action-ok="0"')->assertSee('Tindakan Tutup tanpa kwitansi tidak berlaku untuk baris berstatus menunggu.');

        $this->assertSame($afterA, $this->stored($row));
        $this->assertSame(FmsOutbox::STATUS_PENDING, $row->fresh()->status);
        $this->assertCount(1, $this->history($row));
    }

    public function test_status_berubah_di_luar_halaman_sesudah_dimuat_ditolak_tanpa_efek_samping(): void
    {
        $row = $this->outboxRow();
        $page = $this->page($row)->set('catatan', self::NOTE);

        // Pengirim (atau admin lain) sudah menyelesaikan baris ini sesudah halaman dimuat.
        DB::table('fms_outbox')->where('id', $row->id)->update(['status' => FmsOutbox::STATUS_SENT, 'receipt_number' => 'LMS-2027-000009', 'sent_at' => now()]);
        $before = $this->stored($row);

        foreach (['lepas', 'tutup', 'cobaLagi', 'kirimUlang'] as $method) {
            $page->call($method)->assertSeeHtml('data-action-ok="0"');
            $this->assertSame($before, $this->stored($row), $method.': baris terkirim tidak berubah');
        }

        $this->assertCount(0, $this->history($row));
        $this->assertNoFmsRequests();
    }

    public function test_tindakan_yang_tidak_cocok_dengan_jenis_atau_alasan_baris_ditolak_dengan_pesan_jelas(): void
    {
        $overLimit = $this->outboxRow(['alasan_kode' => FmsOutbox::REASON_OVER_LIMIT]);
        $rejected = $this->outboxRow(['alasan_kode' => 'PERIOD_CLOSED', 'attempts' => 1]);
        $noReceipt = $this->outboxRow(['alasan_kode' => FmsOutbox::REASON_FMS_NO_RECEIPT, 'attempts' => 1]);
        $failed = $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null]);
        $review = $this->outboxRow(['kind' => FmsOutbox::KIND_REVIEW, 'target' => FmsOutbox::TARGET_REVIEW, 'dedupe_key' => 'dup:K9', 'alasan_kode' => FmsOutbox::REASON_DUPLICATE_PAYMENT]);

        $expected = [
            [$overLimit, 'kirimUlang', 'Baris ini belum pernah ditolak FMS. Pakai Lepas ke antrean.'],
            [$overLimit, 'cobaLagi', 'Tindakan Coba lagi tidak berlaku untuk baris berstatus perlu_ditinjau.'],
            [$rejected, 'lepas', 'Pakai Kirim ulang manual (kunci baru), bukan Lepas.'],
            [$noReceipt, 'lepas', 'FMS menjawab tanpa nomor kwitansi.'],
            [$noReceipt, 'kirimUlang', 'FMS menjawab tanpa nomor kwitansi.'],
            [$failed, 'lepas', 'Tindakan Lepas ke antrean tidak berlaku untuk baris berstatus gagal.'],
            [$failed, 'tutup', 'Tindakan Tutup tanpa kwitansi tidak berlaku untuk baris berstatus gagal.'],
            [$review, 'lepas', 'Entri tinjauan internal tidak pernah dikirim; hanya bisa ditutup.'],
            [$review, 'kirimUlang', 'Entri tinjauan internal tidak pernah dikirim; hanya bisa ditutup.'],
            [$review, 'cobaLagi', 'Entri tinjauan internal tidak pernah dikirim; hanya bisa ditutup.'],
        ];

        foreach ($expected as [$row, $method, $message]) {
            $before = $this->stored($row);
            $this->page($row)->set('catatan', self::NOTE)->call($method)->assertSee($message)->assertSeeHtml('data-action-ok="0"');
            $this->assertSame($before, $this->stored($row), $row->id.' / '.$method.': tanpa efek samping');
        }

        $this->assertSame(0, FmsTindakanAdmin::count(), 'penolakan tidak menulis riwayat');
        $this->assertNoFmsRequests();
    }

    // -------------------------------------------------------------------------------------------- persetujuan periode

    public function test_kotak_persetujuan_periode_hanya_pada_baris_access_period_missing_dan_dipakai_layanan(): void
    {
        $plain = $this->outboxRow(['alasan_kode' => FmsOutbox::REASON_OVER_LIMIT]);
        $this->page($plain)->assertDontSeeHtml('data-period-approval');

        $row = $this->outboxRow([
            'alasan_kode' => FmsOutbox::REASON_ACCESS_PERIOD_MISSING,
            'alasan_catatan' => 'ACCESS_PERIOD_MISSING: periode diturunkan dari tanggal bayar + 365 hari',
            'catatan_backfill' => 'Periode cadangan, perlu persetujuan finance.',
        ]);
        $page = $this->page($row)->assertSeeHtml('data-period-approval');
        $before = $this->stored($row);

        // Tanpa persetujuan: ditolak dengan pesan jelas dan baris tidak berubah.
        $page->set('catatan', self::NOTE)->call('lepas')
            ->assertSee('Periode akses hanya dapat memakai aturan cadangan')->assertSeeHtml('data-action-code="perlu_persetujuan_periode"');
        $this->assertSame($before, $this->stored($row));
        $this->assertCount(0, $this->history($row));

        // Dengan persetujuan: dilepas, riwayat menandai persetujuan, dan catatan backfill mencatat siapa yang menyetujui.
        $page->set('setujuiPeriode', true)->call('lepas')->assertSeeHtml('data-action-ok="1"');

        $released = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $released->status);
        $this->assertStringContainsString('Periode cadangan disetujui admin #'.$this->admin()->id, (string) $released->catatan_backfill);
        $this->assertTrue((bool) $this->history($row)->sole()->persetujuan_periode);
        $this->assertFalse($page->get('setujuiPeriode'), 'persetujuan tidak terbawa ke tindakan berikutnya');
    }

    // ----------------------------------------------------------------------------------------------------- galat basis data

    public function test_galat_database_menampilkan_pesan_tanpa_500_dan_log_tanpa_catatan_atau_data(): void
    {
        $row = $this->outboxRow();
        $service = Mockery::mock(FmsOutboxActions::class);
        $service->shouldReceive('perform')->andThrow(FmsOutboxWriteException::from(new \PDOException('SQLSTATE[40001] contoh galat database')));
        $this->app->instance(FmsOutboxActions::class, $service);
        $note = 'Catatan rahasia admin uji galat.';

        $page = $this->page($row)->set('catatan', $note)->call('tutup');

        $page->assertSee('Gagal menyimpan; coba lagi.')->assertSeeHtml('data-action-ok="0"');
        $this->assertSame($note, $page->get('catatan'), 'catatan dijaga supaya admin dapat mencoba lagi');

        $joined = implode("\n", $this->loggedLines);
        $this->assertStringContainsString('fms.action_failed', $joined);
        $this->assertStringContainsString('"outbox_id":'.$row->id, $joined);
        $this->assertStringContainsString('"aksi":"tutup"', $joined);
        $this->assertStringNotContainsString($note, $joined);
        $this->assertStringNotContainsString('pembeli.uji@example.test', $joined);
        $this->assertStringNotContainsString('Pembeli Uji', $joined);
    }

    // ------------------------------------------------------------------------------------------------------- riwayat

    public function test_riwayat_menampilkan_admin_waktu_wib_tindakan_status_catatan_dan_kunci(): void
    {
        [$trx, $row] = $this->rejectedSale();
        $admin = $this->admin();
        $admin->forceFill(['name' => 'Admin Penindak Uji'])->save();

        $this->page($row)->set('catatan', 'Periode dibuka kembali oleh finance.')->call('kirimUlang');
        Carbon::setTestNow(Carbon::parse('2027-01-14 05:30:00', 'UTC'));
        DB::table('fms_outbox')->where('id', $row->id)->update(['status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => 'PERIOD_CLOSED']);
        $page = $this->page($row)->set('catatan', 'Masih ditolak, ditutup dan direfund.')->call('tutup');

        $html = $page->html();
        $this->assertSame(2, substr_count($html, 'data-history-item'));
        $page->assertSee('Riwayat tindakan')->assertSee('Admin Penindak Uji')
            ->assertSee('13 Jan 2027, 10:00 WIB')->assertSee('14 Jan 2027, 12:30 WIB')
            ->assertSee('Periode dibuka kembali oleh finance.')->assertSee('Masih ditolak, ditutup dan direfund.')
            ->assertSee('Kirim ulang manual')->assertSee('lms-tx:'.$trx->id.':r1')
            ->assertSee('perlu ditinjau &rarr; menunggu', false)->assertSee('PERIOD_CLOSED');
        // Terbaru di atas.
        $this->assertLessThan(strpos($html, 'Periode dibuka kembali oleh finance.'), strpos($html, 'Masih ditolak, ditutup dan direfund.'));
    }

    public function test_riwayat_menyebut_admin_dihapus_dan_halaman_tetap_tampil_bila_riwayat_kosong(): void
    {
        $row = $this->outboxRow();
        $page = $this->page($row);
        $page->assertOk()->assertSeeHtml('data-history-empty')->assertSee('Belum ada tindakan admin pada baris ini.');

        $actor = $this->makeUser('admin');
        $this->page($row, $actor)->set('catatan', self::NOTE)->call('tutup');
        DB::table('users')->where('id', $actor->id)->delete();

        $this->page($row)->assertOk()->assertSee('(admin dihapus)')->assertSee(self::NOTE);
    }

    public function test_halaman_tetap_tampil_untuk_baris_tanpa_payload_atau_payload_rusak(): void
    {
        $empty = $this->outboxRow(['payload_json' => null, 'payload_sha256' => null, 'alasan_kode' => FmsOutbox::REASON_PRODUCT_CODE_MISSING]);
        $broken = $this->outboxRow(['payload_json' => '{bukan json', 'payload_sha256' => hash('sha256', '{bukan json')]);

        $this->page($empty)->assertOk()->assertSeeHtml('data-payload-empty')->assertSeeHtml('data-payload-problems')->assertSee('payload kosong');
        $this->page($broken)->assertOk()->assertSeeHtml('data-payload-empty')->assertSee('payload tidak terbaca sebagai JSON');
    }

    // ----------------------------------------------------------------------------------------------------------- privasi

    public function test_halaman_dan_snapshot_tidak_memuat_nama_email_npwp_atau_payload_pembeli(): void
    {
        $buyer = $this->makeUser('student');
        $buyer->forceFill(['name' => 'Budi Pembeli Rahasia', 'email' => 'budi.rahasia@example.org'])->save();
        $course = $this->fmsCourse(['price' => 6000000, 'title' => 'Kursus Ringkasan Uji']);
        $trx = $this->checkoutCourse($buyer, $course);
        $trx->forceFill(['invoice_requested' => true, 'company_name' => 'PT Perusahaan Rahasia', 'company_npwp' => '999999999999999'])->save();
        $this->pay($trx->code, '6000000.00')->assertOk();
        $row = $this->saleRow($trx, 'staging');
        $this->assertStringContainsString('Budi Pembeli Rahasia', $row->payload_json, 'prasyarat: payload beku memang memuat data pembeli');
        $secrets = ['Budi Pembeli Rahasia', 'budi.rahasia@example.org', 'PT Perusahaan Rahasia', '999999999999999', 'sale.paid', 'lms_checkout', 'payload_json'];

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            if (str_contains($query->sql, 'fms_outbox')) {
                $queries[] = strtolower($query->sql);
            }
        });

        $http = $this->actingAs($this->admin())->get(route('admin.fms-outbox.show', $row->id))->assertOk()->assertSee('Kursus Ringkasan Uji')->assertSee($trx->code);
        $html = $http->getContent();
        $page = $this->page($row);
        $snapshot = json_encode($page->snapshot);
        $component = $page->html();

        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $html, 'HTML penuh: '.$secret);
            $this->assertStringNotContainsString($secret, $component, 'HTML komponen: '.$secret);
            $this->assertStringNotContainsString($secret, $snapshot, 'snapshot Livewire: '.$secret);
        }
        foreach ($this->secretNeedles() as $needle) {
            $this->assertStringNotContainsString($needle, $html);
        }

        $this->assertNotEmpty($queries);
        foreach ($queries as $sql) {
            $this->assertStringNotContainsString('select *', $sql, 'kueri outbox memilih kolom eksplisit');
        }
        // Payload dibaca HANYA oleh kueri ringkasan (kolom eksplisit, satu baris); kueri baris utama tidak memuatnya.
        $withPayload = array_filter($queries, fn (string $sql) => str_contains($sql, 'payload_json'));
        $this->assertNotEmpty($withPayload);
        foreach ($withPayload as $sql) {
            $this->assertStringStartsWith('select `id`, `transaction_id`, `order_id`, `gross_amount`, `payload_json`, `payload_sha256` from `fms_outbox`', $sql);
        }

        // Tindakan dan hasilnya pun tanpa data pembeli (pesan layanan, riwayat, catatan).
        $acted = $this->page($row)->set('catatan', self::NOTE)->call('tutup')->html();
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $acted, 'sesudah tindakan: '.$secret);
        }
        $this->assertLogsAreClean(['Budi Pembeli Rahasia', 'budi.rahasia@example.org', 'PT Perusahaan Rahasia', '999999999999999']);
    }

    public function test_teks_dari_luar_di_escape_xss_aman(): void
    {
        $row = $this->outboxRow([
            'order_id' => '<img src=x onerror=alert(1)>',
            'alasan_kode' => 'PERIOD_CLOSED',
            'alasan_catatan' => '<script>alert("xss")</script> catatan',
            'last_reason' => '"><svg onload=alert(2)>',
            'last_error' => '<b>tebal</b>',
            'receipt_number' => '<i>nomor</i>',
            'catatan_backfill' => '<u id="bf">backfill</u>',
            'ditandai_setelah_kirim_at' => now(),
            'ditandai_setelah_kirim_catatan' => '<em id="d3">d3</em>',
        ]);
        $payload = $this->fixturePayload($row->transaction_id, $row->order_id);
        $payload['items'][0]['product_code'] = '<s id="kode">kode</s>';
        $payload['items'][0]['title'] = '<h1 id="judul">judul</h1>';
        $this->freeze($row, $payload);
        $admin = $this->makeUser('admin');
        $admin->forceFill(['name' => '<b id="adm">admin</b>'])->save();
        FmsTindakanAdmin::create([
            'outbox_id' => $row->id, 'transaction_id' => $row->transaction_id, 'user_id' => $admin->id, 'aksi' => 'tutup',
            'dari_status' => 'perlu_ditinjau', 'ke_status' => 'ditutup', 'alasan_sebelum' => '<i id="als">x</i>',
            'catatan' => '<script id="cat">alert(3)</script>', 'kunci_idempotensi' => '<a id="kunci">k</a>', 'persetujuan_periode' => false,
        ]);

        $html = $this->page($row)->html();

        foreach (['<script>alert("xss")', '<img src=x', '<svg onload', '<b>tebal</b>', '<i>nomor</i>', 'id="bf"', 'id="d3"', 'id="kode"', 'id="judul"', 'id="adm"', 'id="als"', 'id="cat"', 'id="kunci"'] as $raw) {
            $this->assertStringNotContainsString($raw, $html, 'teks mentah tidak boleh menjadi markup: '.$raw);
        }
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt; catatan', $html);
        $this->assertStringContainsString('&lt;u id=&quot;bf&quot;&gt;backfill&lt;/u&gt;', $html);
        $this->assertStringContainsString('&lt;b id=&quot;adm&quot;&gt;admin&lt;/b&gt;', $html);
        $this->assertStringContainsString('&lt;h1 id=&quot;judul&quot;&gt;judul&lt;/h1&gt;', $html);
    }

    // ------------------------------------------------------------------------------------------- tanpa jaringan

    public function test_tindakan_tidak_pernah_membuat_permintaan_keluar_walau_pengiriman_menyala(): void
    {
        [, $rejected] = $this->rejectedSale();
        $this->enableFmsSync();
        $rows = [
            'lepas' => $this->outboxRow(),
            'tutup' => $this->outboxRow(['alasan_kode' => FmsOutbox::REASON_MANUAL_PAYMENT]),
            'cobaLagi' => $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null]),
            'kirimUlang' => $rejected,
        ];
        $this->fmsRequests = [];
        $outboundBefore = count($this->outbound);

        foreach ($rows as $method => $row) {
            $this->page($row)->set('catatan', self::NOTE)->call($method)->assertSeeHtml('data-action-ok="1"');
        }

        $this->assertNoFmsRequests('tidak ada permintaan ke FMS dari tindakan halaman');
        $this->assertSame($outboundBefore, count($this->outbound), 'tidak ada permintaan keluar apa pun');
        $this->assertSame(4, FmsTindakanAdmin::count());
    }

    // ----------------------------------------------------------------------------------------------- pembantu privat

    /**
     * Penjualan nyata yang ditolak FMS (422 PERIOD_CLOSED) lewat pengirim: baris staging perlu_ditinjau dengan alasan jawaban FMS,
     * siap untuk Kirim ulang manual (butuh transaksi nyata karena payload dibangun ulang dari transaksi). Permintaan yang tercatat
     * sampai titik ini dikosongkan supaya tes dapat menegaskan "tanpa permintaan" sesudahnya.
     *
     * @return array{0: \App\Models\Transaction, 1: FmsOutbox}
     */
    private function rejectedSale(): array
    {
        $trx = $this->queueSale();
        $this->fmsRejectReason = 'PERIOD_CLOSED';
        $this->sendOutbox();
        $this->fmsRequests = [];
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame('PERIOD_CLOSED', $row->alasan_kode, 'prasyarat: baris ditolak FMS');

        return [$trx, $row];
    }

    /** Skema seolah-olah migrasi L-7 belum dijalankan: kolom penanda tidak ada. */
    private function swapSchemaWithoutL7Marker(): void
    {
        $real = Schema::getFacadeRoot();
        Schema::swap(new class($real)
        {
            public function __construct(private object $real) {}

            public function hasColumn($table, $column)
            {
                return $table === 'fms_outbox' && $column === 'ditandai_setelah_kirim_at' ? false : $this->real->hasColumn($table, $column);
            }

            public function __call($method, $arguments)
            {
                return $this->real->$method(...$arguments);
            }
        });
    }
}
