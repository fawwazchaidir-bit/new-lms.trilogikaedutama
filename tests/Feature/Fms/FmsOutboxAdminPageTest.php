<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsOutbox as FmsOutboxPage;
use App\Models\FmsOutbox;
use App\Services\Fms\FmsOutboxSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-1 (D9): halaman admin outbox FMS. Hanya admin, hanya baca, hitungan per status dan target, daftar dengan filter, entri tinjauan
 * ditandai "Tidak dikirim", tanpa data pembeli, dan aman dari XSS.
 */
class FmsOutboxAdminPageTest extends TestCase
{
    use FakesFmsServer;
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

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

    /** Baris outbox langsung (tanpa alur pembayaran) untuk menguji tampilan; transaction_id bebas (tanpa foreign key). */
    private function row(array $attributes = []): FmsOutbox
    {
        $this->seq++;

        return FmsOutbox::create(array_merge([
            'transaction_id' => 9000 + $this->seq,
            'target' => 'staging',
            'status' => FmsOutbox::STATUS_PENDING,
            'order_id' => 'ORD-UJI-'.$this->seq,
            'gross_amount' => 150000,
        ], $attributes));
    }

    private function admin(): \App\Models\User
    {
        return $this->makeUser('admin');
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

    // ------------------------------------------------------------------------------------------------------------ akses

    public function test_hanya_admin_yang_dapat_membuka_halaman(): void
    {
        $this->get(route('admin.fms-outbox.index'))->assertRedirect(route('login'));

        foreach (['student', 'instructor'] as $role) {
            $this->actingAs($this->makeUser($role))->get(route('admin.fms-outbox.index'))->assertForbidden();
        }

        $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->assertOk()->assertSee('Outbox FMS');
    }

    public function test_rute_berada_di_grup_hanya_admin(): void
    {
        $middleware = app('router')->getRoutes()->getByName('admin.fms-outbox.index')->gatherMiddleware();

        $this->assertContains('role:admin', $middleware, 'lapis rute (selain pemeriksaan di komponen)');
        $this->assertNotContains('role:admin|instructor', $middleware);
        $this->assertSame('admin/fms-outbox', app('router')->getRoutes()->getByName('admin.fms-outbox.index')->uri());
    }

    public function test_komponen_livewire_menolak_non_admin_di_setiap_request_termasuk_request_lanjutan(): void
    {
        foreach (['student', 'instructor'] as $role) {
            Livewire::actingAs($this->makeUser($role))->test(FmsOutboxPage::class)->assertForbidden();
        }

        // Admin memuat halaman; request lanjutan Livewire (/livewire/update) tidak melewati middleware rute, jadi komponen mengecek sendiri.
        $component = Livewire::actingAs($this->admin())->test(FmsOutboxPage::class)->assertOk();
        $this->actingAs($this->makeUser('student'));
        $component->set('statusFilter', FmsOutbox::STATUS_SENT)->assertForbidden();
    }

    public function test_tautan_navigasi_hanya_untuk_admin(): void
    {
        $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk()->assertSee('data-nav-fms-outbox', false)->assertSee('Outbox FMS');
        $this->actingAs($this->makeUser('instructor'))->get(route('admin.dashboard'))->assertOk()->assertDontSee('data-nav-fms-outbox', false);
    }

    public function test_halaman_hanya_baca_tanpa_tombol_atau_aksi(): void
    {
        $this->row(['status' => FmsOutbox::STATUS_FAILED]);

        // Hanya markup komponen (tata letak admin punya form keluar sendiri).
        $html = Livewire::actingAs($this->admin())->test(FmsOutboxPage::class)->html();

        $this->assertStringContainsString('data-fms-outbox', $html);
        $this->assertStringNotContainsString('wire:click', $html, 'tidak ada tombol lepas, tutup, atau kirim ulang di v1');
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('<button', $html);
        $allowed = ['updatedStatusFilter', 'updatedTargetFilter', 'updatedReasonFilter', 'updatedSearch', 'knownReasons', 'render'];
        $own = array_map(fn (\ReflectionMethod $m) => $m->getName(), array_filter(
            (new \ReflectionClass(FmsOutboxPage::class))->getMethods(\ReflectionMethod::IS_PUBLIC),
            // Metode milik trait (WithPagination, RequiresAdmin) ikut tergabung ke kelas; yang dihitung hanya yang ditulis di berkas komponen.
            fn (\ReflectionMethod $m) => $m->getFileName() === (new \ReflectionClass(FmsOutboxPage::class))->getFileName(),
        ));
        $this->assertEqualsCanonicalizing($allowed, array_values($own), 'komponen tidak punya metode publik yang mengubah data');
    }

    // ------------------------------------------------------------------------------------------------------- hitungan

    public function test_hitungan_per_status_dan_per_target_benar(): void
    {
        foreach (range(1, 2) as $i) {
            $this->row(['target' => 'staging', 'status' => FmsOutbox::STATUS_PENDING]);
        }
        $this->row(['target' => 'produksi', 'status' => FmsOutbox::STATUS_PENDING]);
        $this->row(['target' => 'staging', 'status' => FmsOutbox::STATUS_FAILED]);
        foreach (range(1, 3) as $i) {
            $this->row(['target' => 'staging', 'status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => FmsOutbox::REASON_OVER_LIMIT]);
        }
        $this->row(['target' => 'produksi', 'status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => FmsOutbox::REASON_MANUAL_PAYMENT]);
        foreach (range(1, 2) as $i) {
            $this->row(['target' => FmsOutbox::TARGET_REVIEW, 'kind' => FmsOutbox::KIND_REVIEW, 'dedupe_key' => 'dup:K'.$i, 'status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => FmsOutbox::REASON_DUPLICATE_PAYMENT]);
        }
        foreach (range(1, 4) as $i) {
            $this->row(['target' => 'staging', 'status' => FmsOutbox::STATUS_SENT]);
        }
        foreach (range(1, 2) as $i) {
            $this->row(['target' => 'produksi', 'status' => FmsOutbox::STATUS_SENT]);
        }

        $counts = $this->counts($this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->getContent());

        $this->assertSame('3', $counts[FmsOutbox::STATUS_PENDING]);
        $this->assertSame(['2', '1'], [$counts['menunggu|staging'], $counts['menunggu|produksi']]);
        $this->assertSame('1', $counts[FmsOutbox::STATUS_FAILED]);
        $this->assertSame(['1', '0'], [$counts['gagal|staging'], $counts['gagal|produksi']]);
        $this->assertSame('6', $counts[FmsOutbox::STATUS_NEEDS_REVIEW]);
        $this->assertSame(['3', '1', '2'], [$counts['perlu_ditinjau|staging'], $counts['perlu_ditinjau|produksi'], $counts['perlu_ditinjau|*']]);
        $this->assertSame('6', $counts[FmsOutbox::STATUS_SENT]);
        $this->assertSame(['4', '2'], [$counts['terkirim|staging'], $counts['terkirim|produksi']]);
    }

    public function test_tanpa_data_semua_hitungan_nol_dan_daftar_kosong(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'));

        $response->assertOk()->assertSee('Belum ada baris outbox.');
        $counts = $this->counts($response->getContent());
        foreach ([FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_FAILED, FmsOutbox::STATUS_NEEDS_REVIEW, FmsOutbox::STATUS_SENT] as $status) {
            $this->assertSame('0', $counts[$status]);
        }
    }

    // --------------------------------------------------------------------------------------------------------- daftar

    public function test_kolom_daftar_menampilkan_kode_transaksi_alasan_nominal_order_id_percobaan_jadwal_dan_galat(): void
    {
        $trx = $this->pendingTransaction($this->makeUser('student'), $this->fmsCourse());
        $this->row([
            'transaction_id' => $trx->id,
            'target' => 'staging',
            'status' => FmsOutbox::STATUS_PENDING,
            'order_id' => 'KODE-DIBAYAR-77',
            'gross_amount' => 1234567,
            'attempts' => 3,
            'next_attempt_at' => now()->addMinutes(30),
            'last_http_status' => 503,
            'last_reason' => 'GANGGUAN_FMS',
            'last_error' => 'HTTP 503',
        ]);
        $this->row([
            'transaction_id' => $trx->id,
            'target' => 'produksi',
            'status' => FmsOutbox::STATUS_NEEDS_REVIEW,
            'alasan_kode' => FmsOutbox::REASON_PRODUCT_CODE_MISSING,
            'alasan_catatan' => 'PRODUCT_CODE_MISSING: kursus #12 belum punya kode produk FMS',
        ]);
        $this->row(['transaction_id' => $trx->id, 'target' => 'staging', 'dedupe_key' => 'x', 'status' => FmsOutbox::STATUS_SENT, 'receipt_number' => 'LMS-2027-000042', 'sent_at' => now()]);

        Livewire::actingAs($this->admin())->test(FmsOutboxPage::class)
            ->assertSee($trx->code)
            ->assertSee('staging')
            ->assertSee('produksi')
            ->assertSee('menunggu')
            ->assertSee('perlu ditinjau')
            ->assertSee('PRODUCT_CODE_MISSING')
            ->assertSee('kursus #12 belum punya kode produk FMS')
            ->assertSee('Rp 1.234.567')
            ->assertSee('KODE-DIBAYAR-77')
            ->assertSee('13 Jan 2027, 10:30') // jadwal berikut 03:30 UTC = 10:30 WIB
            ->assertSee('HTTP 503')
            ->assertSee('GANGGUAN_FMS')
            ->assertSee('Kwitansi LMS-2027-000042');
    }

    public function test_entri_tinjauan_a1b_ditandai_tidak_dikirim_dari_alur_nyata(): void
    {
        $buyer = $this->makeUser('student');
        $this->fmsPromo();
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $oldCode = $trx->code;
        $newCode = $this->applyPromoTo($buyer, $oldCode);
        $this->pay($newCode, '135000.00')->assertOk();
        $this->enableFmsSync();
        app(FmsOutboxSender::class)->run(); // penjualan terkirim ke FMS tiruan
        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        $html = $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-not-sent'), 'tepat satu entri tinjauan, ditandai jelas tidak dikirim');
        $this->assertStringContainsString('Tidak dikirim', $html);
        $this->assertStringContainsString('DUPLICATE_PAYMENT', $html);
        $this->assertStringContainsString($oldCode, $html, 'kode yang dibayar (kedua) tampil');
        $this->assertStringContainsString('Rp 150.000', $html);
        $counts = $this->counts($html);
        $this->assertSame('2', $counts[FmsOutbox::STATUS_SENT]);
        $this->assertSame('1', $counts['perlu_ditinjau|*']);
    }

    public function test_filter_status_target_alasan_dan_pencarian(): void
    {
        $trx = $this->pendingTransaction($this->makeUser('student'), $this->fmsCourse());
        $this->row(['order_id' => 'AAA-MENUNGGU', 'status' => FmsOutbox::STATUS_PENDING, 'target' => 'staging']);
        $this->row(['order_id' => 'BBB-GAGAL', 'status' => FmsOutbox::STATUS_FAILED, 'target' => 'produksi']);
        $this->row(['order_id' => 'CCC-OVER', 'status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => FmsOutbox::REASON_OVER_LIMIT, 'target' => 'staging']);
        $this->row(['order_id' => 'DDD-MANUAL', 'status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => FmsOutbox::REASON_MANUAL_PAYMENT, 'target' => 'produksi']);
        $this->row(['order_id' => 'EEE-TERKIRIM', 'status' => FmsOutbox::STATUS_SENT, 'target' => 'staging', 'transaction_id' => $trx->id]);
        $this->row(['order_id' => 'FFF-REVIEW', 'kind' => FmsOutbox::KIND_REVIEW, 'target' => FmsOutbox::TARGET_REVIEW, 'dedupe_key' => 'dup:F', 'status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => FmsOutbox::REASON_DUPLICATE_PAYMENT]);

        $page = Livewire::actingAs($this->admin())->test(FmsOutboxPage::class);
        $page->assertSee('AAA-MENUNGGU')->assertSee('BBB-GAGAL')->assertSee('FFF-REVIEW');

        $page->set('statusFilter', FmsOutbox::STATUS_FAILED)->assertSee('BBB-GAGAL')->assertDontSee('AAA-MENUNGGU')->assertDontSee('CCC-OVER');
        $page->set('statusFilter', FmsOutbox::STATUS_NEEDS_REVIEW)->assertSee('CCC-OVER')->assertSee('DDD-MANUAL')->assertSee('FFF-REVIEW')->assertDontSee('EEE-TERKIRIM');
        $page->set('targetFilter', 'produksi')->assertSee('DDD-MANUAL')->assertDontSee('CCC-OVER')->assertDontSee('FFF-REVIEW');
        $page->set('targetFilter', FmsOutbox::TARGET_REVIEW)->assertSee('FFF-REVIEW')->assertDontSee('DDD-MANUAL');
        $page->set('targetFilter', '')->set('reasonFilter', FmsOutbox::REASON_OVER_LIMIT)->assertSee('CCC-OVER')->assertDontSee('DDD-MANUAL')->assertDontSee('FFF-REVIEW');
        $page->set('statusFilter', '')->set('reasonFilter', '')->set('search', 'EEE-TERK')->assertSee('EEE-TERKIRIM')->assertDontSee('AAA-MENUNGGU');
        $page->set('search', $trx->code)->assertSee('EEE-TERKIRIM')->assertDontSee('AAA-MENUNGGU')->assertSee($trx->code);
        $page->set('search', '%')->assertDontSee('AAA-MENUNGGU')->assertSee('Belum ada baris outbox.');
        $page->set('search', '')->set('statusFilter', 'tidak-ada')->assertSee('AAA-MENUNGGU')->assertSee('BBB-GAGAL');
    }

    public function test_paginasi_dua_puluh_baris_per_halaman(): void
    {
        foreach (range(1, 25) as $i) {
            $this->row();
        }

        $page = Livewire::actingAs($this->admin())->test(FmsOutboxPage::class);
        $this->assertCount(20, $page->viewData('rows')->items());

        $page->call('gotoPage', 2);
        $this->assertCount(5, $page->viewData('rows')->items());

        $page->set('statusFilter', FmsOutbox::STATUS_PENDING);
        $this->assertSame(1, $page->viewData('rows')->currentPage(), 'mengubah filter kembali ke halaman 1');
    }

    // ------------------------------------------------------------------------------------------------ tanpa data pribadi

    public function test_tidak_menampilkan_nama_email_npwp_atau_payload_pembeli(): void
    {
        $buyer = $this->makeUser('student');
        $buyer->forceFill(['name' => 'Budi Pembeli Rahasia', 'email' => 'budi.rahasia@example.org'])->save();
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $trx->forceFill(['invoice_requested' => true, 'company_name' => 'PT Perusahaan Rahasia', 'company_npwp' => '999999999999999'])->save();
        $this->pay($trx->code, '150000.00')->assertOk();

        $row = $this->saleRow($trx);
        $this->assertStringContainsString('Budi Pembeli Rahasia', $row->payload_json, 'prasyarat: payload beku memang memuat data pembeli');

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            if (str_contains($query->sql, 'fms_outbox')) {
                $queries[] = $query->sql;
            }
        });
        $html = $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->assertOk()->getContent();

        $this->assertStringContainsString($trx->code, $html);

        foreach (['Budi Pembeli Rahasia', 'budi.rahasia@example.org', 'PT Perusahaan Rahasia', '999999999999999', 'sale.paid', 'lms_checkout'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }

        $this->assertNotEmpty($queries);
        foreach ($queries as $sql) {
            $this->assertStringNotContainsString('payload_json', $sql, 'payload (berisi data pembeli) tidak pernah dimuat untuk halaman ini');
            $this->assertStringNotContainsString('select *', strtolower($sql));
        }
    }

    public function test_halaman_tidak_menampilkan_rahasia_key_id_atau_url_target(): void
    {
        $this->enableFmsSync(['staging', 'produksi']);
        $this->row();

        $html = $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->assertOk()->getContent();

        foreach ($this->secretNeedles() as $needle) {
            $this->assertStringNotContainsString($needle, $html);
        }
    }

    public function test_teks_dari_luar_di_escape_xss_aman(): void
    {
        $this->row([
            'order_id' => '<img src=x onerror=alert(1)>',
            'status' => FmsOutbox::STATUS_NEEDS_REVIEW,
            'alasan_kode' => FmsOutbox::REASON_NEEDS_REVIEW,
            'alasan_catatan' => '<script>alert("xss")</script> catatan',
            'last_reason' => '"><svg onload=alert(2)>',
            'last_error' => '<b>tebal</b>',
            'receipt_number' => '<i>nomor</i>',
        ]);

        $html = $this->actingAs($this->admin())->get(route('admin.fms-outbox.index', ['x' => '1']))->assertOk()->getContent();

        foreach (['<script>alert("xss")', '<img src=x', '<svg onload', '<b>tebal</b>', '<i>nomor</i>'] as $raw) {
            $this->assertStringNotContainsString($raw, $html, 'teks mentah tidak boleh menjadi markup');
        }
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt; catatan', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    // ----------------------------------------------------------------------------------------------- keadaan pengiriman

    public function test_menyatakan_pengiriman_mati_dan_target_hanya_terkumpul(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'));

        $response->assertOk()
            ->assertSee('Pengiriman ke FMS MATI')
            ->assertSee('Hanya terkumpul: pengiriman mati')
            ->assertSee('belum pernah');
    }

    public function test_melaporkan_target_dikirimi_tanpa_kredensial_dan_mode_bayangan(): void
    {
        $this->enableFmsSync(['staging', 'produksi'], without: ['produksi']);
        $html = $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Pengiriman ke FMS menyala', $html);
        $this->assertMatchesRegularExpression('/data-target-state="staging".*?Dikirimi/s', $html);
        $this->assertMatchesRegularExpression('/data-target-state="produksi".*?Tidak dikirimi: kredensial belum lengkap/s', $html);

        $this->enableFmsSync(['staging']);
        $html = $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->getContent();
        $this->assertMatchesRegularExpression('/data-target-state="produksi".*?bukan target kirim \(mode bayangan\)/s', $html);
    }

    public function test_menampilkan_percobaan_terakhir_dan_peringatan_cron_tidak_berjalan(): void
    {
        $this->enableFmsSync(['staging']);
        $this->row(['next_attempt_at' => now()->subMinutes(5), 'last_attempt_at' => now()->subMinutes(5)]);

        $html = $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->getContent();
        $this->assertStringNotContainsString('data-overdue', $html, '5 menit masih wajar');
        $this->assertStringContainsString('13 Jan 2027, 09:55 WIB', $html);

        $this->row(['next_attempt_at' => now()->subMinutes(20)]);
        $html = $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->getContent();
        $this->assertStringContainsString('data-overdue', $html);
        $this->assertStringContainsString('1 baris menunggu sudah lewat jadwal lebih dari 15 menit', $html);

        config(['fms.sync_enabled' => false]);
        $html = $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->getContent();
        $this->assertStringNotContainsString('data-overdue', $html, 'saklar mati: tidak ada yang diharapkan terkirim');
    }

    public function test_tabel_belum_ada_menampilkan_petunjuk_bukan_galat(): void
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

        $this->actingAs($this->admin())->get(route('admin.fms-outbox.index'))->assertOk()->assertSee('Tabel outbox belum ada.')->assertSee('php artisan migrate');

        $this->assertSame([], $touched);
    }

    public function test_halaman_tidak_mengubah_apa_pun_dan_tidak_memanggil_jaringan(): void
    {
        $this->enableFmsSync();
        $this->row(['next_attempt_at' => now()->subHour(), 'last_attempt_at' => now()->subHour()]);
        $before = FmsOutbox::orderBy('id')->get()->map->getAttributes()->all();
        $outboundBefore = count($this->outbound);

        $page = Livewire::actingAs($this->admin())->test(FmsOutboxPage::class);
        $page->set('statusFilter', FmsOutbox::STATUS_PENDING)->set('search', 'x');

        $this->assertSame($before, FmsOutbox::orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame($outboundBefore, count($this->outbound), 'membuka halaman tidak menghubungi siapa pun');
        $this->assertNoFmsRequests();
    }
}
