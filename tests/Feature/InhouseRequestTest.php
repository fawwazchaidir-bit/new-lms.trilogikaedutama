<?php

namespace Tests\Feature;

use App\Livewire\Admin\InhouseRequestManager;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\InhouseRequest;
use App\Models\Lesson;
use App\Notifications\InhouseRequestNotification;
use App\Services\InhouseRequestService;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification as NotificationBase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\ComparesJsonColumns;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E8): form permintaan penawaran In-House. Menggantikan tautan WhatsApp Gelombang 1 di kartu beli, BAWAAN MATI sampai
 * PROGRAM_INHOUSE_FORM=true (sebelum itu tautan WhatsApp dan perilaku Gelombang 1 tetap, rute form 404). Menyimpan permintaan, mengirim ke
 * SALES_EMAIL lewat antrean, memicu event Lead (bukan Purchase), honeypot + rate limit, dan admin (daftar, tandai, kirim ulang, CSV).
 */
class InhouseRequestTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;
    use ComparesJsonColumns;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'program_pages.inhouse_form' => true,
            'program_pages.sales_email' => 'sales@trilogika.test',
            'program_pages.admin_whatsapp' => '',
            'tracking.meta.pixel_id' => null,
            'tracking.google.ga4_measurement_id' => null,
            'tracking.google.ads_id' => null,
        ]);
        Notification::fake();
    }

    protected function tearDown(): void
    {
        // Komponen Livewire dengan WithPagination (InhouseRequestManager) mengganti tampilan paginasi bawaan secara statis; kembalikan
        // supaya LocaleIndonesiaTest tidak bergantung pada urutan tes.
        \Illuminate\Pagination\Paginator::defaultView('pagination::tailwind');
        \Illuminate\Pagination\Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course;
    }

    /** Isian sah (penanda waktu sudah lewat 2 detik). */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Budi Santoso',
            'organization' => 'PT Maju Bersama',
            'participants' => '25',
            'phone' => '812 3456 7890',
            'email' => 'Budi@Maju.Test',
            'notes' => 'Target Maret 2027',
            'website' => '',
            '_started' => Crypt::encryptString((string) now()->subSeconds(30)->timestamp),
        ], $overrides);
    }

    private function submit(Course $course, array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('inhouse.store', $course->slug), $this->form($overrides));
    }

    // ------------------------------------------------------------ Bawaan mati

    public function test_bawaan_mati_rute_404_dan_tautan_whatsapp_gelombang_1_tetap(): void
    {
        config(['program_pages.inhouse_form' => false, 'program_pages.admin_whatsapp' => '6281234567890']);
        $course = $this->course();

        $this->get(route('inhouse.create', $course->slug))->assertNotFound();
        $this->submit($course)->assertNotFound();
        $this->assertSame(0, InhouseRequest::count());

        $html = $this->get('/courses/'.$course->slug)->getContent();
        $this->assertStringNotContainsString('data-inhouse-link', $html);
        $this->assertStringContainsString('https://wa.me/6281234567890?text='.rawurlencode('Saya ingin penawaran in-house untuk Professional Trainer'), $html);
        $this->assertSame(2, substr_count($html, 'data-track="contact"'));
    }

    public function test_konfigurasi_bawaan_repo_mematikan_form(): void
    {
        $this->assertFalse((bool) (require config_path('program_pages.php'))['inhouse_form']);
        $this->assertStringContainsString('PROGRAM_INHOUSE_FORM=false', file_get_contents(base_path('.env.example')));
    }

    public function test_kursus_yang_tidak_terbit_404(): void
    {
        $course = $this->course(['status' => 'draft']);

        $this->get(route('inhouse.create', $course->slug))->assertNotFound();
        $this->submit($course)->assertNotFound();
        $this->assertSame(0, InhouseRequest::count());
    }

    // ------------------------------------------------------------ Tautan di kartu beli

    public function test_tautan_di_kartu_beli_membuka_form_tanpa_whatsapp_dan_tanpa_event_contact(): void
    {
        $course = $this->course();

        $html = $this->get('/courses/'.$course->slug)->assertOk()->getContent();

        $this->assertStringContainsString('data-inhouse-link', $html);
        $this->assertStringContainsString('href="'.route('inhouse.create', $course->slug).'"', $html);
        $this->assertStringContainsString('Minta penawaran in-house', $html);
        $this->assertStringNotContainsString('wa.me', $html);                                // nomor admin kosong: tidak ada WhatsApp, form tetap ada
        $this->assertStringNotContainsString('data-track-source="inhouse"', $html);          // Lead dipicu saat form terkirim, bukan saat klik
    }

    // ------------------------------------------------------------ Halaman form

    public function test_halaman_form_memuat_semua_isian_honeypot_penanda_waktu_dan_noindex(): void
    {
        $course = $this->course();

        $html = $this->get(route('inhouse.create', $course->slug))->assertOk()->getContent();

        foreach (['name="name"', 'name="organization"', 'name="participants"', 'name="phone"', 'name="email"', 'name="notes"', 'name="website"', 'name="_started"'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $this->assertStringContainsString('action="'.route('inhouse.store', $course->slug).'"', $html);
        $this->assertStringContainsString('noindex', $html);
        $this->assertStringContainsString('Professional Trainer', $html);
        $this->assertStringNotContainsString('data-inhouse-sent', $html);
    }

    // ------------------------------------------------------------ Kirim sukses

    public function test_permintaan_tersimpan_ternormalisasi_dengan_atribusi_dan_judul_program(): void
    {
        $course = $this->course();
        $this->get(route('inhouse.create', ['course' => $course->slug, 'utm_source' => 'meta', 'utm_campaign' => 'inhouse-q1', 'fbclid' => 'abc123', 'bukan_utm' => 'x']));

        $response = $this->submit($course, ['name' => '  Budi   Santoso ', 'notes' => "Baris satu\r\n\r\n\r\n\r\nBaris dua"]);

        $response->assertRedirect(route('inhouse.create', $course->slug))->assertSessionHas('inhouse.sent', true)->assertSessionHas('inhouse.email', 'budi@maju.test');
        $row = InhouseRequest::firstOrFail();
        $this->assertSame($course->id, $row->course_id);
        $this->assertSame('Professional Trainer', $row->course_title);
        $this->assertSame('Budi Santoso', $row->name);
        $this->assertSame('PT Maju Bersama', $row->organization);
        $this->assertSame(25, $row->participants);
        $this->assertSame('6281234567890', $row->phone);
        $this->assertSame('budi@maju.test', $row->email);
        $this->assertSame("Baris satu\n\nBaris dua", $row->notes);
        // Kolom json: MySQL 8 mengurutkan kunci objek, MariaDB tidak. Urutan kunci tidak bermakna; nilai dan tipe tetap ketat.
        $this->assertSameJsonColumn(['utm_source' => 'meta', 'utm_campaign' => 'inhouse-q1', 'fbclid' => 'abc123'], $row->attribution);
    }

    public function test_catatan_kosong_menjadi_null_dan_baris_baru_di_nama_dibuang(): void
    {
        $course = $this->course();

        $this->submit($course, ['name' => "Budi\r\nBcc: korban@contoh.test", 'organization' => "PT\nBaris", 'notes' => "   \n  "])->assertSessionHasNoErrors();

        $row = InhouseRequest::firstOrFail();
        $this->assertSame('Budi Bcc: korban@contoh.test', $row->name);
        $this->assertSame('PT Baris', $row->organization);
        $this->assertNull($row->notes);
    }

    public function test_halaman_terkirim_tampil_sekali_dan_memicu_lead_bukan_purchase(): void
    {
        config(['tracking.meta.pixel_id' => '123456789', 'tracking.google.ga4_measurement_id' => 'G-TEST123']);
        $course = $this->course();

        $html = $this->followingRedirects()->post(route('inhouse.store', $course->slug), $this->form())->assertOk()->getContent();
        $row = InhouseRequest::firstOrFail();

        $this->assertStringContainsString('data-inhouse-sent', $html);
        $this->assertStringContainsString('budi@maju.test', $html);
        $this->assertStringNotContainsString('name="organization"', $html);                    // form diganti konfirmasi
        $this->assertStringContainsString('"lead":{"event_id":"inhouse-'.$row->id.'","value":0}', $html);
        $this->assertStringNotContainsString('Purchase', $html);

        // Muat ulang: kembali ke form, tidak ada Lead kedua.
        $again = $this->get(route('inhouse.create', $course->slug))->getContent();
        $this->assertStringNotContainsString('data-inhouse-sent', $again);
        $this->assertStringContainsString('"lead":null', $again);
    }

    public function test_konfirmasi_menawarkan_chat_admin_bila_nomor_ada(): void
    {
        config(['program_pages.admin_whatsapp' => '6281234567890']);
        $course = $this->course();

        $html = $this->followingRedirects()->post(route('inhouse.store', $course->slug), $this->form())->getContent();

        $this->assertStringContainsString('data-track="contact"', $html);
        $this->assertStringContainsString('https://wa.me/6281234567890?text=', $html);

        config(['program_pages.admin_whatsapp' => '']);
        $this->flushSession();
        $html = $this->followingRedirects()->post(route('inhouse.store', $course->slug), $this->form(['email' => 'lain@maju.test', 'organization' => 'PT Lain']))->getContent();
        $this->assertStringNotContainsString('wa.me', $html);
    }

    // ------------------------------------------------------------ Email ke sales

    public function test_email_diantrekan_ke_sales_email_dengan_reply_to_dan_isi_lengkap(): void
    {
        $course = $this->course();

        $this->submit($course)->assertSessionHasNoErrors();

        $row = InhouseRequest::firstOrFail();
        $this->assertNotNull($row->sales_notified_at);
        Notification::assertSentOnDemand(InhouseRequestNotification::class, function ($notification, $channels, $notifiable) use ($row) {
            $mail = $notification->toMail($notifiable);
            $html = (string) $mail->render();

            $this->assertSame(['mail'], $channels);
            $this->assertSame('sales@trilogika.test', $notifiable->routes['mail']);
            $this->assertSame([['budi@maju.test', 'Budi Santoso']], $mail->replyTo);
            $this->assertStringContainsString('PT Maju Bersama', $mail->subject);
            $this->assertStringContainsString('25 peserta', $mail->subject);
            foreach (['Professional Trainer', 'Budi Santoso', 'PT Maju Bersama', '25', '+6281234567890', 'budi@maju.test', 'Target Maret 2027', 'https://wa.me/6281234567890'] as $needle) {
                $this->assertStringContainsString($needle, $html, $needle);
            }

            return $notification instanceof InhouseRequestNotification;
        });
    }

    public function test_email_lewat_antrean_bukan_sinkron(): void
    {
        Queue::fake();
        Notification::swap(new \Illuminate\Notifications\ChannelManager(app()));   // pengiriman nyata (setUp memasang fake)
        $course = $this->course();

        $this->submit($course)->assertSessionHasNoErrors();

        Queue::assertPushed(SendQueuedNotifications::class, 1);
        $this->assertInstanceOf(\Illuminate\Contracts\Queue\ShouldQueue::class, new InhouseRequestNotification(InhouseRequest::firstOrFail()));
    }

    public function test_tanpa_sales_email_permintaan_tetap_tersimpan_tanpa_email_dan_admin_bisa_kirim_ulang(): void
    {
        config(['program_pages.sales_email' => '']);
        Log::spy();
        $course = $this->course();

        $this->submit($course)->assertSessionHas('inhouse.sent');

        $row = InhouseRequest::firstOrFail();
        $this->assertNull($row->sales_notified_at);
        Notification::assertNothingSent();
        Log::shouldHaveReceived('warning')->with('inhouse.sales_email_not_configured', \Mockery::type('array'))->once();

        // SALES_EMAIL diisi kemudian: admin mengirim ulang; tombol kedua kali tidak mengirim ganda.
        config(['program_pages.sales_email' => 'sales@trilogika.test']);
        $admin = $this->makeUser('admin');
        Livewire::actingAs($admin)->test(InhouseRequestManager::class)->call('resend', $row->id)->assertSee('Email diantrekan ke tim sales');
        $this->assertNotNull($row->fresh()->sales_notified_at);
        Livewire::actingAs($admin)->test(InhouseRequestManager::class)->call('resend', $row->id)->assertSee('sudah dikirim');

        Notification::assertSentOnDemandTimes(InhouseRequestNotification::class, 1);
    }

    public function test_resend_tanpa_sales_email_memberi_tahu_admin_dan_tidak_mengubah_apa_pun(): void
    {
        config(['program_pages.sales_email' => '']);
        $this->submit($this->course());
        $row = InhouseRequest::firstOrFail();
        $admin = $this->makeUser('admin');

        Livewire::actingAs($admin)->test(InhouseRequestManager::class)->call('resend', $row->id)->assertSee('SALES_EMAIL belum diisi');

        $this->assertNull($row->fresh()->sales_notified_at);
    }

    public function test_pengantrean_gagal_melepas_penanda_dan_tidak_membuat_pengunjung_melihat_galat(): void
    {
        $this->mock(Dispatcher::class, fn ($mock) => $mock->shouldReceive('send')->andThrow(new \RuntimeException('smtp down')));
        Log::spy();
        $course = $this->course();

        $this->submit($course)->assertRedirect(route('inhouse.create', $course->slug))->assertSessionHas('inhouse.sent')->assertSessionHasNoErrors();

        $row = InhouseRequest::firstOrFail();                                       // permintaan tidak hilang
        $this->assertNull($row->sales_notified_at);                                 // penanda dilepas: bisa dikirim ulang
        Log::shouldHaveReceived('error')->with('inhouse.email_failed', \Mockery::type('array'))->once();
    }

    public function test_job_antrean_gagal_permanen_melepas_penanda(): void
    {
        $row = InhouseRequest::create(['course_id' => null, 'course_title' => 'X', 'name' => 'Budi', 'organization' => 'PT A', 'participants' => 3, 'phone' => '6281234567890', 'email' => 'a@b.test']);
        InhouseRequest::whereKey($row->id)->update(['sales_notified_at' => now()]);

        (new InhouseRequestNotification($row->fresh()))->failed(new \RuntimeException('smtp'));

        $this->assertNull($row->fresh()->sales_notified_at);
    }

    public function test_dua_proses_serentak_hanya_satu_yang_mengantrekan(): void
    {
        $this->submit($this->course());
        $row = InhouseRequest::firstOrFail();

        $this->assertFalse(app(InhouseRequestService::class)->notifySales($row->fresh()));   // sudah ditandai oleh pengiriman pertama

        Notification::assertSentOnDemandTimes(InhouseRequestNotification::class, 1);
    }

    // ------------------------------------------------------------ Validasi

    public static function isianTidakSah(): array
    {
        return [
            'nama kosong' => [['name' => ''], 'name'],
            'nama pendek' => [['name' => 'Bu'], 'name'],
            'instansi kosong' => [['organization' => ''], 'organization'],
            'peserta kosong' => [['participants' => ''], 'participants'],
            'peserta nol' => [['participants' => '0'], 'participants'],
            'peserta negatif' => [['participants' => '-3'], 'participants'],
            'peserta bukan angka' => [['participants' => 'banyak'], 'participants'],
            'peserta pecahan' => [['participants' => '2.5'], 'participants'],
            'peserta terlalu besar' => [['participants' => '100001'], 'participants'],
            'whatsapp kosong' => [['phone' => ''], 'phone'],
            'whatsapp bukan nomor' => [['phone' => 'abc'], 'phone'],
            'whatsapp terlalu pendek' => [['phone' => '0812'], 'phone'],
            'email kosong' => [['email' => ''], 'email'],
            'email salah' => [['email' => 'bukan-email'], 'email'],
            'catatan terlalu panjang' => [['notes' => str_repeat('a', 1001)], 'notes'],
        ];
    }

    #[DataProvider('isianTidakSah')]
    public function test_isian_tidak_sah_ditolak_dengan_isian_tetap_terisi(array $override, string $field): void
    {
        $course = $this->course();

        $response = $this->from(route('inhouse.create', $course->slug))->post(route('inhouse.store', $course->slug), $this->form($override));

        $response->assertSessionHasErrors($field);
        $this->assertSame(0, InhouseRequest::count());
        Notification::assertNothingSent();
    }

    public function test_pesan_galat_tampil_di_halaman_dan_isian_lain_tetap_terisi(): void
    {
        $course = $this->course();

        $html = $this->followingRedirects()->from(route('inhouse.create', $course->slug))
            ->post(route('inhouse.store', $course->slug), $this->form(['participants' => '0']))->getContent();

        $this->assertStringContainsString('Jumlah peserta minimal 1.', $html);
        $this->assertStringContainsString('value="PT Maju Bersama"', $html);
        $this->assertStringContainsString('value="Budi Santoso"', $html);
    }

    // ------------------------------------------------------------ Anti-bot dan rate limit

    public function test_honeypot_terisi_ditolak_diam_diam(): void
    {
        $course = $this->course();

        $this->submit($course, ['website' => 'http://spam.test'])->assertRedirect(route('inhouse.create', $course->slug))->assertSessionMissing('inhouse.sent')->assertSessionHasNoErrors();

        $this->assertSame(0, InhouseRequest::count());
        Notification::assertNothingSent();
    }

    public function test_penanda_waktu_hilang_rusak_atau_terlalu_baru_ditolak_diam_diam(): void
    {
        $course = $this->course();
        $bad = ['hilang' => null, 'rusak' => 'bukan-terenkripsi', 'terlalu baru' => Crypt::encryptString((string) now()->timestamp)];

        foreach ($bad as $label => $started) {
            $payload = $this->form();
            $started === null ? $payload = array_diff_key($payload, ['_started' => 1]) : $payload['_started'] = $started;

            $this->post(route('inhouse.store', $course->slug), $payload)->assertRedirect(route('inhouse.create', $course->slug))->assertSessionMissing('inhouse.sent');
        }

        $this->assertSame(0, InhouseRequest::count());
    }

    public function test_batas_5_per_menit_per_ip_tampil_sebagai_pesan_ramah_dengan_isian_utuh(): void
    {
        $course = $this->course();
        RateLimiter::clear('ih-ip:127.0.0.1');

        for ($i = 1; $i <= 5; $i++) {
            $this->submit($course, ['email' => "u{$i}@maju.test", 'organization' => "PT {$i}"])->assertSessionMissing('errors');
        }

        $this->submit($course, ['email' => 'u6@maju.test', 'organization' => 'PT 6', 'notes' => 'jangan hilang'])
            ->assertRedirect(route('inhouse.create', $course->slug))->assertSessionHasErrors('throttle')->assertSessionHasInput('notes', 'jangan hilang');

        $this->assertSame(5, InhouseRequest::count());
    }

    public function test_batas_3_per_jam_per_email_dengan_pesan_ramah_dan_tidak_menyimpan(): void
    {
        $course = $this->course();

        foreach (['PT Satu', 'PT Dua', 'PT Tiga'] as $org) {
            $this->submit($course, ['organization' => $org])->assertSessionHas('inhouse.sent');
        }

        $this->submit($course, ['organization' => 'PT Empat'])->assertRedirect(route('inhouse.create', $course->slug))->assertSessionHasErrors('throttle');
        $this->assertSame(3, InhouseRequest::count());
        $this->assertStringContainsString('Terlalu banyak permintaan', session('errors')->first('throttle'));
    }

    public function test_klik_ganda_tidak_menggandakan_permintaan_email_atau_lead(): void
    {
        $course = $this->course();

        $this->submit($course)->assertSessionHas('track.lead');
        $this->submit($course)->assertSessionHas('inhouse.sent')->assertSessionMissing('track.lead');   // konfirmasi tetap tampil, tanpa Lead kedua

        $this->assertSame(1, InhouseRequest::count());
        Notification::assertSentOnDemandTimes(InhouseRequestNotification::class, 1);

        // Sesudah jendela duplikat lewat, permintaan baru dari orang yang sama sah (mis. kebutuhan berbeda).
        Carbon::setTestNow(now()->addMinutes(11));
        $this->submit($course, ['_started' => Crypt::encryptString((string) now()->subSeconds(30)->timestamp)]);
        Carbon::setTestNow();
        $this->assertSame(2, InhouseRequest::count());
    }

    // ------------------------------------------------------------ Struktur data

    public function test_tabel_aditif_dan_permintaan_bertahan_saat_kursus_dihapus(): void
    {
        foreach (['course_id', 'course_title', 'name', 'organization', 'participants', 'phone', 'email', 'notes', 'attribution', 'sales_notified_at', 'contacted_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('inhouse_requests', $column), $column);
        }

        $course = $this->course();
        $this->submit($course);
        $course->delete();

        $row = InhouseRequest::firstOrFail();
        $this->assertNull($row->course_id);
        $this->assertSame('Professional Trainer', $row->course_title);
    }

    // ------------------------------------------------------------ Admin

    private function seedRows(): array
    {
        $a = InhouseRequest::create(['course_id' => null, 'course_title' => 'Professional Trainer', 'name' => 'Andi', 'organization' => 'PT Alfa', 'participants' => 10, 'phone' => '6281111111111', 'email' => 'andi@alfa.test', 'notes' => 'Catatan A', 'attribution' => ['utm_source' => 'meta', 'utm_medium' => 'cpc', 'utm_campaign' => 'q1']]);
        $b = InhouseRequest::create(['course_id' => null, 'course_title' => 'Pelayanan Prima', 'name' => 'Beni', 'organization' => 'CV Beta', 'participants' => 40, 'phone' => '6282222222222', 'email' => 'beni@beta.test', 'notes' => '=HYPERLINK("http://x")']);
        InhouseRequest::whereKey($b->id)->update(['contacted_at' => now(), 'sales_notified_at' => now(), 'created_at' => now()->subDays(10)]);

        return [$a->fresh(), $b->fresh()];
    }

    public function test_hanya_admin_yang_melihat_daftar_dan_ekspor(): void
    {
        $this->seedRows();

        $this->get(route('admin.inhouse-requests.index'))->assertRedirect();
        $this->get(route('admin.inhouse-requests.export'))->assertRedirect();

        foreach (['student', 'instructor'] as $role) {
            $user = $this->makeUser($role);
            $this->actingAs($user)->get(route('admin.inhouse-requests.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.inhouse-requests.export'))->assertForbidden();
        }

        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->get(route('admin.inhouse-requests.index'))->assertOk()->assertSee('Permintaan In-House');
        $this->actingAs($admin)->get(route('admin.inhouse-requests.export'))->assertOk();
    }

    public function test_komponen_admin_menolak_aksi_lanjutan_dari_non_admin(): void
    {
        [$row] = $this->seedRows();
        $instructor = $this->makeUser('instructor');

        Livewire::actingAs($instructor)->test(InhouseRequestManager::class)->assertForbidden();
        $this->assertNull($row->fresh()->contacted_at);
    }

    public function test_daftar_admin_menampilkan_data_status_dan_menu_samping(): void
    {
        $this->seedRows();
        $admin = $this->makeUser('admin');

        $html = Livewire::actingAs($admin)->test(InhouseRequestManager::class)->html();

        foreach (['Andi', 'PT Alfa', 'andi@alfa.test', '+6281111111111', 'Professional Trainer', 'Catatan A', 'CV Beta', 'Pelayanan Prima'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $this->assertStringContainsString('Sudah dihubungi', $html);
        $this->assertStringContainsString('Tandai sudah dihubungi', $html);
        $this->assertStringContainsString('data-export-csv', $html);

        $page = $this->actingAs($admin)->get(route('admin.dashboard'))->getContent();
        $this->assertStringContainsString('data-nav-inhouse', $page);
    }

    public function test_peringatan_sales_email_belum_diisi_tampil_di_admin(): void
    {
        $admin = $this->makeUser('admin');
        config(['program_pages.sales_email' => '']);

        Livewire::actingAs($admin)->test(InhouseRequestManager::class)->assertSeeHtml('data-sales-email-missing')->assertSee('SALES_EMAIL belum diisi');

        config(['program_pages.sales_email' => 'sales@trilogika.test']);
        Livewire::actingAs($admin)->test(InhouseRequestManager::class)->assertDontSeeHtml('data-sales-email-missing');
    }

    public function test_filter_admin_status_pencarian_dan_tanggal_wib(): void
    {
        $this->seedRows();
        $admin = $this->makeUser('admin');

        $new = Livewire::actingAs($admin)->test(InhouseRequestManager::class)->set('statusFilter', 'new');
        $new->assertSee('PT Alfa')->assertDontSee('CV Beta');

        $done = Livewire::actingAs($admin)->test(InhouseRequestManager::class)->set('statusFilter', 'contacted');
        $done->assertSee('CV Beta')->assertDontSee('PT Alfa');

        Livewire::actingAs($admin)->test(InhouseRequestManager::class)->set('search', 'beta.test')->assertSee('CV Beta')->assertDontSee('PT Alfa');
        Livewire::actingAs($admin)->test(InhouseRequestManager::class)->set('search', 'Pelayanan')->assertSee('CV Beta')->assertDontSee('PT Alfa');

        $recent = Livewire::actingAs($admin)->test(InhouseRequestManager::class)->set('dateFrom', now()->subDays(2)->format('Y-m-d'));
        $recent->assertSee('PT Alfa')->assertDontSee('CV Beta');

        $old = Livewire::actingAs($admin)->test(InhouseRequestManager::class)->set('dateTo', now()->subDays(5)->format('Y-m-d'));
        $old->assertSee('CV Beta')->assertDontSee('PT Alfa');

        // Tanggal tidak sah (diubah manual) tidak menjatuhkan halaman.
        Livewire::actingAs($admin)->test(InhouseRequestManager::class)->set('dateFrom', 'bukan-tanggal')->assertOk();
    }

    public function test_admin_menandai_dan_membatalkan_tanda_sudah_dihubungi(): void
    {
        [$a] = $this->seedRows();
        $admin = $this->makeUser('admin');

        Livewire::actingAs($admin)->test(InhouseRequestManager::class)->call('markContacted', $a->id);
        $this->assertNotNull($a->fresh()->contacted_at);

        $first = $a->fresh()->contacted_at;
        Carbon::setTestNow(now()->addHour());
        Livewire::actingAs($admin)->test(InhouseRequestManager::class)->call('markContacted', $a->id);       // tidak menimpa waktu pertama
        Carbon::setTestNow();
        $this->assertEquals($first, $a->fresh()->contacted_at);

        Livewire::actingAs($admin)->test(InhouseRequestManager::class)->call('unmarkContacted', $a->id);
        $this->assertNull($a->fresh()->contacted_at);
    }

    public function test_ekspor_csv_isi_filter_bom_dan_injeksi_rumus(): void
    {
        $this->seedRows();
        $admin = $this->makeUser('admin');

        $response = $this->actingAs($admin)->get(route('admin.inhouse-requests.export'))->assertOk();
        $body = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        foreach (['Tanggal (WIB)', 'Instansi', 'Jumlah peserta', 'WhatsApp (62...)', 'PT Alfa', 'CV Beta', '62 811 1111 1111', 'andi@alfa.test', 'meta', 'cpc', 'q1', 'Belum', 'Ya, '] as $needle) {
            $this->assertStringContainsString($needle, $body, $needle);
        }
        $this->assertStringContainsString("'=HYPERLINK", $body);                                  // sel berawalan = diberi apostrof
        $this->assertStringNotContainsString(',=HYPERLINK', $body);

        $new = $this->actingAs($admin)->get(route('admin.inhouse-requests.export', ['status' => 'new']))->streamedContent();
        $this->assertStringContainsString('PT Alfa', $new);
        $this->assertStringNotContainsString('CV Beta', $new);

        $dated = $this->actingAs($admin)->get(route('admin.inhouse-requests.export', ['to' => now()->subDays(5)->format('Y-m-d')]))->streamedContent();
        $this->assertStringContainsString('CV Beta', $dated);
        $this->assertStringNotContainsString('PT Alfa', $dated);

        $searched = $this->actingAs($admin)->get(route('admin.inhouse-requests.export', ['q' => 'alfa']))->streamedContent();
        $this->assertStringContainsString('PT Alfa', $searched);
        $this->assertStringNotContainsString('CV Beta', $searched);

        $this->actingAs($admin)->get(route('admin.inhouse-requests.export', ['from' => 'kemarin']))->assertSessionHasErrors('from');
    }

    public function test_tidak_ada_data_pribadi_di_halaman_publik_form(): void
    {
        $this->seedRows();
        $course = $this->course();

        $html = $this->get(route('inhouse.create', $course->slug))->getContent();

        foreach (['PT Alfa', 'andi@alfa.test', '6281111111111', 'CV Beta'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
    }

    public function test_notifikasi_dan_layanan_tidak_menyentuh_kode_uang(): void
    {
        // E8 tidak boleh menyentuh kode uang D3: layanan dan notifikasi tidak menyebut transaksi, pembayaran, atau buku kode.
        foreach (['app/Services/InhouseRequestService.php', 'app/Notifications/InhouseRequestNotification.php', 'app/Http/Controllers/InhouseRequestController.php'] as $file) {
            $source = file_get_contents(base_path($file));
            foreach (['applyGatewayStatus', 'transaction_codes', 'needs_review_at', 'Transaction::', 'Midtrans'] as $needle) {
                $this->assertStringNotContainsString($needle, $source, $file.' '.$needle);
            }
        }
    }
}
