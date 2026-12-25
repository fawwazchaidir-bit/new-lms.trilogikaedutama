<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsOutbox as FmsOutboxPage;
use App\Models\FmsOutbox;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7 (halaman admin): tambahan BACA pada daftar outbox FMS: kartu dan filter 'ditutup', lencana (ditandai D3 sesudah terkirim,
 * ditutup, dikirim ulang manual, dilepas, dibersihkan K-U2, catatan backfill), tautan Rincian, dan banner bila migrasi L-7 belum
 * dijalankan. Daftar TETAP hanya baca: tombol, form, dan tindakan ada di halaman rincian (FmsOutboxActionsPageTest). Tes lama
 * FmsOutboxAdminPageTest dan FmsAdminPageGapsTest tidak diubah dan tetap menjaga kontrak dasarnya.
 */
class FmsOutboxListPageL7Test extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;

    private ?User $admin = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeFms();
        config(['fms.targets' => ['staging', 'produksi']]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        // WithPagination mengganti tampilan paginasi bawaan secara statis; kembalikan supaya tes lain tidak bergantung urutan.
        Paginator::defaultView('pagination::tailwind');
        Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    private function admin(): User
    {
        return $this->admin ??= $this->adminUser();
    }

    private function list()
    {
        return Livewire::actingAs($this->admin())->test(FmsOutboxPage::class);
    }

    /** @return array<string, string> teks tiap kartu hitungan: "status|target" => angka, "status" => total */
    private function counts(string $html): array
    {
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);
        $out = [];

        foreach ($xpath->query('//*[@data-stat]') as $card) {
            $status = $card->getAttribute('data-stat');
            $out[$status] = trim($xpath->query('.//*[@data-stat-total]', $card)->item(0)->textContent);

            foreach ($xpath->query('.//*[@data-stat-target]', $card) as $li) {
                $out[$status.'|'.$li->getAttribute('data-stat-target')] = trim(substr($li->textContent, strrpos($li->textContent, ':') + 1));
            }
        }

        return $out;
    }

    // --------------------------------------------------------------------------------------- kartu dan filter ditutup

    public function test_kartu_ditutup_menghitung_per_target_dan_kartu_lain_tidak_berubah(): void
    {
        foreach (['staging', 'staging', 'produksi'] as $target) {
            $this->outboxRow(['target' => $target, 'status' => FmsOutbox::STATUS_CLOSED, 'alasan_kode' => null, 'ditutup_at' => now()]);
        }
        $this->outboxRow(['target' => 'staging', 'status' => FmsOutbox::STATUS_PENDING, 'alasan_kode' => null]);
        $this->outboxRow(['target' => 'produksi', 'status' => FmsOutbox::STATUS_NEEDS_REVIEW]);
        $this->outboxRow(['target' => 'staging', 'status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null]);
        $this->outboxRow(['target' => 'staging', 'status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null]);

        $response = $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->assertOk();
        $counts = $this->counts($response->getContent());

        $this->assertSame('3', $counts[FmsOutbox::STATUS_CLOSED]);
        $this->assertSame(['2', '1'], [$counts['ditutup|staging'], $counts['ditutup|produksi']]);
        $this->assertSame('1', $counts[FmsOutbox::STATUS_PENDING]);
        $this->assertSame('1', $counts[FmsOutbox::STATUS_FAILED]);
        $this->assertSame('1', $counts[FmsOutbox::STATUS_NEEDS_REVIEW]);
        $this->assertSame('1', $counts[FmsOutbox::STATUS_SENT]);
        $response->assertSee('Ditutup');
        $this->assertSame(5, substr_count($response->getContent(), 'data-stat-total'), 'lima kartu: menunggu, gagal, perlu ditinjau, terkirim, ditutup');
    }

    public function test_tanpa_data_kartu_ditutup_nol(): void
    {
        $counts = $this->counts($this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->getContent());

        $this->assertSame('0', $counts[FmsOutbox::STATUS_CLOSED]);
    }

    public function test_filter_status_ditutup_dan_pilihannya_ada(): void
    {
        $this->outboxRow(['order_id' => 'AAA-DITUTUP', 'status' => FmsOutbox::STATUS_CLOSED, 'alasan_kode' => null, 'ditutup_at' => now()]);
        $this->outboxRow(['order_id' => 'BBB-MENUNGGU', 'status' => FmsOutbox::STATUS_PENDING, 'alasan_kode' => null]);
        $this->outboxRow(['order_id' => 'CCC-TINJAU', 'status' => FmsOutbox::STATUS_NEEDS_REVIEW]);

        $page = $this->list();
        $page->assertSeeHtml('<option value="ditutup">')->assertSee('AAA-DITUTUP')->assertSee('BBB-MENUNGGU');

        $page->set('statusFilter', FmsOutbox::STATUS_CLOSED)->assertSee('AAA-DITUTUP')->assertDontSee('BBB-MENUNGGU')->assertDontSee('CCC-TINJAU');
        $page->set('statusFilter', FmsOutbox::STATUS_NEEDS_REVIEW)->assertSee('CCC-TINJAU')->assertDontSee('AAA-DITUTUP');
        $page->set('statusFilter', 'tidak-ada')->assertSee('AAA-DITUTUP')->assertSee('CCC-TINJAU');
    }

    public function test_status_ditutup_tampil_dengan_lencana_abu_abu_di_baris(): void
    {
        $this->outboxRow(['status' => FmsOutbox::STATUS_CLOSED, 'alasan_kode' => null, 'ditutup_at' => now()]);

        $html = $this->list()->html();

        $this->assertStringContainsString('data-status="ditutup"', $html);
        $this->assertStringContainsString('bg-gray-200 text-gray-700', $html);
        $this->assertStringContainsString('data-badge="closed"', $html);
        $this->assertStringContainsString('Ditutup 13 Jan 2027, 10:00 WIB', $html);
    }

    // ----------------------------------------------------------------------------------------------------- lencana

    public function test_lencana_ditandai_d3_sesudah_terkirim_menampilkan_waktu_wib_dan_catatan(): void
    {
        $this->outboxRow([
            'status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null, 'alasan_catatan' => null, 'receipt_number' => 'LMS-2027-000007', 'sent_at' => now()->subDay(),
            'ditandai_setelah_kirim_at' => now(),
            'ditandai_setelah_kirim_catatan' => 'DUPLICATE_PAYMENT: kode TRX-UJI-KEDUA Rp 150.000',
        ]);
        $this->outboxRow(['status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null, 'alasan_catatan' => null, 'receipt_number' => 'LMS-2027-000008']);

        $html = $this->list()->html();

        $this->assertSame(1, substr_count($html, 'data-badge="after-send"'), 'hanya baris yang ditandai');
        $this->assertStringContainsString('Ditandai D3 sesudah terkirim 13 Jan 2027, 10:00 WIB', $html);
        $this->assertStringContainsString('DUPLICATE_PAYMENT: kode TRX-UJI-KEDUA Rp 150.000', $html);
        $this->assertStringContainsString('Kwitansi LMS-2027-000007', $html, 'status dan kwitansi tetap tampil: baris tidak berubah');
        $this->assertStringContainsString('data-status="terkirim"', $html);
    }

    public function test_lencana_kirim_ulang_dilepas_dibersihkan_dan_catatan_backfill(): void
    {
        $this->outboxRow([
            'status' => FmsOutbox::STATUS_PENDING, 'alasan_kode' => null, 'percobaan_manual' => 2, 'dilepas_at' => now()->subHour(),
            'catatan_backfill' => 'Backfill: periode cadangan, perlu persetujuan finance.',
        ]);
        $this->outboxRow(['status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null, 'pii_purged_at' => now()->subDays(2), 'receipt_number' => 'LMS-2027-000009']);
        $this->outboxRow(['status' => FmsOutbox::STATUS_PENDING, 'alasan_kode' => null]);

        $html = $this->list()->html();

        $this->assertSame(1, substr_count($html, 'data-badge="manual-resend"'));
        $this->assertStringContainsString('Dikirim ulang manual r2', $html);
        $this->assertSame(1, substr_count($html, 'data-badge="released"'));
        $this->assertStringContainsString('Dilepas 13 Jan 2027, 09:00 WIB', $html);
        $this->assertSame(1, substr_count($html, 'data-badge="purged"'));
        $this->assertStringContainsString('Dibersihkan K-U2 11 Jan 2027, 10:00 WIB', $html);
        $this->assertSame(1, substr_count($html, 'data-badge="backfill"'));
        $this->assertStringContainsString('Backfill: periode cadangan, perlu persetujuan finance.', $html);
        $this->assertSame(3, substr_count($html, 'data-row '), 'lencana tidak menambah atribut berawalan data-row pada markup lain');
    }

    public function test_baris_tanpa_jejak_l7_tidak_memunculkan_lencana(): void
    {
        $this->outboxRow();

        $html = $this->list()->html();

        $this->assertStringNotContainsString('data-badge=', $html);
    }

    // ----------------------------------------------------------------------------------------------- tautan rincian

    public function test_setiap_baris_punya_tautan_rincian_ke_rute_rincian(): void
    {
        $rows = [$this->outboxRow(), $this->outboxRow(['status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null]), $this->outboxRow(['status' => FmsOutbox::STATUS_CLOSED, 'alasan_kode' => null])];

        $html = $this->list()->html();

        $this->assertSame(3, substr_count($html, 'data-detail-link'));
        foreach ($rows as $row) {
            $this->assertStringContainsString('<a href="'.route('admin.fms-outbox.show', $row->id).'" data-detail-link', $html);
            $this->actingAs($this->admin())->get(route('admin.fms-outbox.show', $row->id))->assertOk();
        }
    }

    // ------------------------------------------------------------------------------------------ daftar tetap baca saja

    public function test_daftar_tetap_tanpa_tombol_form_atau_tindakan_walau_baris_punya_tindakan_tersedia(): void
    {
        $this->outboxRow(['alasan_kode' => FmsOutbox::REASON_OVER_LIMIT]);
        $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null]);
        $this->outboxRow(['alasan_kode' => 'PERIOD_CLOSED', 'attempts' => 1]);
        $this->outboxRow(['status' => FmsOutbox::STATUS_CLOSED, 'alasan_kode' => null, 'ditutup_at' => now()]);

        $html = $this->list()->html();

        $this->assertStringContainsString('data-fms-outbox', $html);
        $this->assertStringNotContainsString('wire:click', $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('<button', $html);
        $this->assertStringNotContainsString('data-action=', $html);
        $this->assertStringNotContainsString('data-catatan', $html);
    }

    public function test_komponen_daftar_tidak_bertambah_metode_atau_properti_publik(): void
    {
        $class = new \ReflectionClass(FmsOutboxPage::class);

        $methods = array_map(fn (\ReflectionMethod $m) => $m->getName(), array_filter(
            $class->getMethods(\ReflectionMethod::IS_PUBLIC),
            // Metode milik trait (WithPagination, RequiresAdmin) ikut tergabung ke kelas; yang dihitung hanya yang ditulis di berkas komponen.
            fn (\ReflectionMethod $m) => $m->getFileName() === $class->getFileName(),
        ));
        $this->assertEqualsCanonicalizing(['updatedStatusFilter', 'updatedTargetFilter', 'updatedReasonFilter', 'updatedSearch', 'render'], array_values($methods));

        $properties = array_map(fn (\ReflectionProperty $p) => $p->getName(), $class->getProperties(\ReflectionProperty::IS_PUBLIC));
        $this->assertEqualsCanonicalizing(['statusFilter', 'targetFilter', 'reasonFilter', 'search', 'paginators'], $properties, 'paginators milik WithPagination');
    }

    public function test_daftar_hanya_membaca_tidak_menulis_dan_tidak_memanggil_jaringan(): void
    {
        $this->enableFmsSync();
        $this->outboxRow(['status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null, 'ditandai_setelah_kirim_at' => now(), 'ditandai_setelah_kirim_catatan' => 'NEEDS_REVIEW: uji']);
        $this->outboxRow(['percobaan_manual' => 1, 'dilepas_at' => now()]);
        $this->admin(); // pengguna admin dibuat sebelum pemantauan dimulai
        $before = FmsOutbox::orderBy('id')->get()->map->getAttributes()->all();
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete|replace|alter|create|drop|truncate)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        $outboundBefore = count($this->outbound);

        $page = $this->list();
        $page->set('statusFilter', FmsOutbox::STATUS_SENT)->set('search', 'x');

        $this->assertSame([], $writes);
        $this->assertSame($before, FmsOutbox::orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame($outboundBefore, count($this->outbound));
        $this->assertNoFmsRequests();
    }

    public function test_hanya_admin_yang_melihat_daftar_dan_tautan_rincian(): void
    {
        $this->outboxRow();

        foreach (['student', 'instructor'] as $role) {
            Livewire::actingAs($this->makeUser($role))->test(FmsOutboxPage::class)->assertForbidden();
        }

        $this->list()->assertOk()->assertSeeHtml('data-detail-link');
    }

    // ---------------------------------------------------------------------------------------------------- privasi

    public function test_kolom_baru_tanpa_data_pembeli_dan_kueri_tanpa_payload_atau_select_bintang(): void
    {
        $buyer = $this->makeUser('student');
        $buyer->forceFill(['name' => 'Budi Pembeli Rahasia', 'email' => 'budi.rahasia@example.org'])->save();
        $course = $this->fmsCourse(['price' => 6000000]);
        $trx = $this->checkoutCourse($buyer, $course);
        $trx->forceFill(['invoice_requested' => true, 'company_name' => 'PT Perusahaan Rahasia', 'company_npwp' => '999999999999999'])->save();
        $this->pay($trx->code, '6000000.00')->assertOk();
        $row = $this->saleRow($trx, 'staging');
        $row->forceFill([
            'dilepas_at' => now(), 'percobaan_manual' => 1, 'ditandai_setelah_kirim_at' => now(),
            'ditandai_setelah_kirim_catatan' => 'NEEDS_REVIEW: nominal tidak cocok', 'catatan_backfill' => 'Backfill: periode diturunkan dari enrollment.',
        ])->save();
        $this->assertStringContainsString('Budi Pembeli Rahasia', $row->payload_json, 'prasyarat: payload beku memang memuat data pembeli');

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            if (str_contains($query->sql, 'fms_outbox')) {
                $queries[] = $query->sql;
            }
        });
        $html = $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-badge="after-send"', $html, 'prasyarat: kolom baru tampil');
        foreach (['Budi Pembeli Rahasia', 'budi.rahasia@example.org', 'PT Perusahaan Rahasia', '999999999999999', 'sale.paid', 'lms_checkout'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }

        $this->assertNotEmpty($queries);
        foreach ($queries as $sql) {
            $this->assertStringNotContainsString('payload_json', $sql, 'payload tidak pernah dimuat untuk daftar');
            $this->assertStringNotContainsString('select *', strtolower($sql));
        }
        $this->assertTrue(
            (bool) array_filter($queries, fn (string $sql) => str_contains($sql, 'ditandai_setelah_kirim_at') && str_contains($sql, '`pii_purged_at`')),
            'kolom lencana L-7 dipilih secara eksplisit',
        );
    }

    public function test_kolom_baru_di_escape_xss_aman(): void
    {
        $this->outboxRow([
            'status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null, 'receipt_number' => 'LMS-2027-000011',
            'ditandai_setelah_kirim_at' => now(), 'ditandai_setelah_kirim_catatan' => '<script id="x1">alert(1)</script>',
            'catatan_backfill' => '<img id="x2" src=x onerror=alert(2)>',
        ]);

        $html = $this->list()->html();

        foreach (['id="x1"', 'id="x2"', '<script>alert(1)', '<img id='] as $raw) {
            $this->assertStringNotContainsString($raw, $html, 'teks mentah tidak boleh menjadi markup: '.$raw);
        }
        $this->assertStringContainsString('&lt;script id=&quot;x1&quot;&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('&lt;img id=&quot;x2&quot; src=x onerror=alert(2)&gt;', $html);
    }

    // ----------------------------------------------------------------------------------- migrasi L-7 belum dijalankan

    public function test_migrasi_l7_belum_dijalankan_banner_tanpa_galat_dan_tanpa_kolom_baru(): void
    {
        $this->outboxRow(['status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null, 'ditandai_setelah_kirim_at' => now(), 'ditandai_setelah_kirim_catatan' => 'NEEDS_REVIEW: uji']);
        $this->outboxRow(['status' => FmsOutbox::STATUS_CLOSED, 'alasan_kode' => null, 'ditutup_at' => now()]);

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
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            if (str_contains($query->sql, 'fms_outbox')) {
                $queries[] = $query->sql;
            }
        });

        $response = $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->assertOk();

        $response->assertSee('Migrasi L-7 belum dijalankan; tindakan dinonaktifkan.')->assertSee('php artisan migrate');
        $html = $response->getContent();
        $this->assertStringContainsString('data-l7-missing', $html);
        $this->assertStringNotContainsString('data-badge=', $html, 'tanpa kolom L-7 tidak ada lencana');
        $this->assertSame(2, substr_count($html, 'data-detail-link'), 'daftar tetap tampil dengan tautan Rincian');
        foreach ($queries as $sql) {
            $this->assertStringNotContainsString('ditandai_setelah_kirim_at', $sql, 'kolom L-7 tidak dipilih sebelum migrasi');
        }
    }

    public function test_banner_migrasi_tidak_tampil_bila_l7_sudah_ada(): void
    {
        $this->outboxRow();

        $this->list()->assertDontSeeHtml('data-l7-missing');
    }
}
