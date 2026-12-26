<?php

namespace Tests\Feature\Kelas;

use App\Livewire\Classroom\SubmissionForm;
use App\Models\LessonTaskSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Tests\Feature\Kelas\Concerns\MembangunKelasHp;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16b (4.3): struktur Blade form unggah tugas (harian dan Tugas Akhir) di HP.
 *
 * Perilaku di browser (pemeriksaan 10 MB sebelum unggah, pratinjau foto, kemajuan nyata, Batalkan, galat jelas) diukur harness Chromium
 * docs/paket-e/harness-l16b/e2e.cjs; aturan server dijaga UnggahTugasHarianTest. Tes ini mengunci struktur yang membuat perilaku itu terjadi
 * dan jebakan yang ditemukan saat rancangan (atribut @livewire-upload-* dikira direktif Blade @livewire).
 */
class UnggahTugasHpStrukturTest extends TestCase
{
    use BuildsLmsFixtures;
    use MembangunKelasHp;
    use RefreshDatabase;

    private const ACCEPT_HARIAN = '.pdf,.doc,.docx,.xls,.xlsx,.zip,.rar,.jpg,.jpeg,.png,image/jpeg,image/png';

    private const TEKS_JENIS = 'PDF, Word, Excel, ZIP, RAR, atau foto JPG/PNG (maksimal 10 MB)';

    private const TEKS_HALAMAN = 'Lebih dari satu halaman? Gabungkan menjadi PDF atau ZIP.';

    private function sumber(string $jalur): string
    {
        return file_get_contents(resource_path($jalur));
    }

    /** @return array{0: string, 1: array} HTML halaman tugas harian dan fixture. */
    private function halamanTugas(bool $sudahMengirim = false): array
    {
        $k = $this->kursusKelasHp(['tugas']);
        if ($sudahMengirim) {
            LessonTaskSubmission::create([
                'user_id' => $k['siswa']->id,
                'lesson_id' => $k['pelajaran']['tugas']->id,
                'file_path' => 'lesson_submissions/lama.pdf',
                'file_name' => 'lama.pdf',
                'file_type' => 'application/pdf',
                'file_size' => 1234,
                'status' => 'pending',
            ]);
        }
        $html = $this->halamanKelas($k['siswa'], $k['course'], $k['pelajaran']['tugas']->slug)->getContent();

        return [$html, $k];
    }

    // ---------------------------------------------------------------- accept, teks bantu, tanpa capture (sumber)

    public function test_accept_tugas_harian_memuat_foto_jpg_png_tepat_di_dua_tempat_dan_tanpa_capture(): void
    {
        $show = $this->sumber('views/livewire/classroom/show.blade.php');

        $this->assertSame(2, substr_count($show, 'accept="'.self::ACCEPT_HARIAN.'"'), 'Form segar dan form unggah ulang harus memakai accept yang sama (dua tempat).');
        $this->assertSame(2, preg_match_all('/<input type="file" wire:model="taskFile"/', $show), 'Tepat dua input berkas tugas harian.');
        $this->assertSame(0, substr_count($show, 'accept=".pdf,.doc,.docx,.xls,.xlsx,.zip,.rar"'), 'accept lama (tanpa foto) tidak boleh tersisa.');

        // Peserta memilih kamera ATAU galeri: atribut `capture` memaksa kamera dan DILARANG di semua berkas form unggah.
        foreach (['views/livewire/classroom/show.blade.php', 'views/livewire/classroom/submission-form.blade.php', 'views/components/unggah-berkas.blade.php'] as $jalur) {
            $this->assertDoesNotMatchRegularExpression('/\scapture(\s*=|\s|>|\/)/', $this->sumber($jalur), "{$jalur} memasang atribut capture.");
        }
    }

    public function test_teks_bantu_persis_dua_kali_dan_batas_lama_5mb_hilang(): void
    {
        $show = $this->sumber('views/livewire/classroom/show.blade.php');

        // text-gray-400 (#9ca3af, kontras sekitar 2,5:1) tetap di desktop (tidak berubah); di HP gray-600 supaya terbaca (WCAG AA), dan mode gelap tetap gray-400.
        $kelas = 'text-xs text-gray-400 max-lg:text-gray-600 max-lg:dark:text-gray-400';
        $this->assertSame(2, substr_count($show, '<p class="'.$kelas.'">'.self::TEKS_JENIS.'</p>'));
        $this->assertSame(2, substr_count($show, '<p class="'.$kelas.'">'.self::TEKS_HALAMAN.'</p>'), 'Satu berkas per pengumpulan: petunjuk menggabungkan halaman.');
        $this->assertDoesNotMatchRegularExpression('/Maksimal\s*5\s*MB/i', $show);
        $this->assertStringNotContainsString('5120', $show);
        $this->assertStringNotContainsString('Mengunggah file ke sistem', $show, 'Bilah animate-pulse tanpa angka digantikan bilah kemajuan sungguhan.');
    }

    public function test_halaman_tugas_harian_segar_menampilkan_teks_bantu_accept_dan_komponen_unggah(): void
    {
        [$html, $k] = $this->halamanTugas();
        $xp = $this->domKelas($html);

        $this->assertSame(1, $xp->query('//*[@data-unggah-berkas]')->length);
        $input = $this->satu($xp, '//input[@type="file"]');
        $this->assertSame(self::ACCEPT_HARIAN, $input->getAttribute('accept'));
        $this->assertSame('taskFile', $input->getAttribute('wire:model'));
        $this->assertFalse($input->hasAttribute('capture'));
        $this->assertStringContainsString(self::TEKS_JENIS, $html);
        $this->assertStringContainsString(self::TEKS_HALAMAN, $html);
        $this->assertStringContainsString("model: 'taskFile'", html_entity_decode($html), 'Komponen terikat ke properti taskFile.');
        $this->assertStringNotContainsString('Maksimal 5MB', $html);

        // Tombol kirim mengikuti keadaan unggah (dinonaktifkan selama berkas masih diunggah).
        $form = $this->satu($xp, $this->denganAtribut('form', 'wire:submit.prevent', 'submitTask'));
        $kirim = $this->satu($xp, './/button[@type="submit"]', $form);
        $this->assertSame('unggahBerlangsung', $kirim->getAttribute(':disabled'));
        $this->assertStringContainsString('unggahBerlangsung: false', $form->getAttribute('x-data'));
        // libxml membuang atribut berawalan @: periksa pada teks mentah (form yang sama membawa pendengar event komponen).
        $this->assertMatchesRegularExpression('/<form wire:submit\.prevent="submitTask"[^>]*@unggah-berlangsung="unggahBerlangsung = \$event\.detail"/', $html);
        // Zona unggah lama (p-8) tetap milik form dan memuat input transparan seluas zona.
        $this->assertContains('p-8', $this->tokenKelas($input->parentNode));
        $this->assertContains('opacity-0', $this->tokenKelas($input));
        // Zona harus >= 48 px: tidak ada kelas yang memotong tinggi (p-0, h-*, max-h-*, overflow-hidden; padding p-8 menjamin tinggi).
        $this->assertSame([], array_values(array_filter($this->tokenKelas($input->parentNode), fn ($t) => preg_match('/^(!?p-0|!?h-|max-h-|overflow-hidden)/', $t) === 1)));
        // Nama aksesibel dan fokus papan ketik: input transparan (opacity-0) tanpa label tidak terbaca pembaca layar dan fokusnya tak terlihat (temuan R4).
        $this->assertSame('Pilih berkas tugas', $input->getAttribute('aria-label'));
        $this->assertContains('focus-within:ring-2', $this->tokenKelas($input->parentNode));
    }

    public function test_form_unggah_ulang_pada_tugas_yang_menunggu_penilaian_memakai_komponen_dan_teks_yang_sama(): void
    {
        [$html] = $this->halamanTugas(true);
        $xp = $this->domKelas($html);

        $this->assertSame(1, $xp->query('//*[@data-unggah-berkas]')->length);
        $input = $this->satu($xp, '//input[@type="file"]');
        $this->assertSame(self::ACCEPT_HARIAN, $input->getAttribute('accept'));
        $this->assertStringContainsString(self::TEKS_JENIS, $html);
        $this->assertStringContainsString(self::TEKS_HALAMAN, $html);
        $this->assertContains('p-6', $this->tokenKelas($input->parentNode));
        $this->assertSame([], array_values(array_filter($this->tokenKelas($input->parentNode), fn ($t) => preg_match('/^(!?p-0|!?h-|max-h-|overflow-hidden)/', $t) === 1)));
        $this->assertSame('Pilih berkas tugas', $input->getAttribute('aria-label'));
        $this->assertContains('focus-within:ring-2', $this->tokenKelas($input->parentNode));

        $kirim = $this->satu($xp, './/button[@type="submit"]', $this->satu($xp, $this->denganAtribut('form', 'wire:submit.prevent', 'submitTask')));
        $this->assertSame('unggahBerlangsung', $kirim->getAttribute(':disabled'));
        $this->assertContains('max-lg:min-h-[48px]', $this->tokenKelas($kirim), 'Aksi utama di HP minimal 48 px.');
    }

    public function test_tombol_unduh_berkas_menjadi_target_sentuh_44px_di_hp_tanpa_mengubah_aksinya(): void
    {
        [$html] = $this->halamanTugas(true);
        $xp = $this->domKelas($html);

        $unduh = $this->satu($xp, $this->denganAtribut('button', 'wire:click', 'downloadSubmission'));
        $token = $this->tokenKelas($unduh);
        foreach (['max-lg:min-h-[44px]', 'max-lg:inline-flex', 'max-lg:items-center', 'text-xs', 'font-semibold'] as $t) {
            $this->assertContains($t, $token, "Unduh Berkas kehilangan `{$t}`.");
        }
        $this->assertSame('Unduh Berkas', trim($unduh->textContent));
    }

    // ---------------------------------------------------------------- komponen

    public function test_komponen_memeriksa_di_fase_tangkap_dan_tidak_mengirim_berkas_yang_ditolak(): void
    {
        $komponen = $this->sumber('views/components/unggah-berkas.blade.php');

        $this->assertStringContainsString('@change.capture="periksa($event)"', $komponen, 'Pemeriksaan harus di fase tangkap, sebelum pendengar change Livewire pada <input>.');
        $this->assertStringContainsString('e.stopPropagation()', $komponen, 'Berkas yang ditolak tidak boleh sampai ke Livewire.');
        $this->assertStringContainsString("input.value = ''", $komponen);
        $this->assertStringContainsString('f.size > this.maks', $komponen);
        $this->assertStringContainsString('f.size === 0', $komponen);
        // Di dekat batas pembulatan 1 desimal membuat "10,0 MB, melebihi batas 10 MB": ukuran tampil dalam KB.
        $this->assertStringContainsString('this.formatBesar(f.size)', $komponen);
        $this->assertMatchesRegularExpression('/hei\[cf\]/', $komponen, 'HEIC/HEIF dari iPhone ditolak dengan pesan khusus.');
        // Dikenali dari NAMA maupun dari TIPE MIME: berkas HEIC yang namanya sudah .jpg tetapi bertipe image/heic tetap mendapat pesan HEIC yang jelas.
        $this->assertStringContainsString('/\.hei[cf]$/i.test(f.name) || /hei[cf]/i.test(f.type)', $komponen);
        $this->assertStringContainsString('Paling Kompatibel', $komponen);
        // Pemeriksaan di browser tidak memanggil unggahan sendiri.
        $this->assertStringNotContainsString('$wire.$upload', $komponen);
        $this->assertStringNotContainsString('$wire.upload', $komponen);
    }

    public function test_komponen_memakai_event_unggah_livewire_dengan_x_on_bukan_direktif_livewire(): void
    {
        $komponen = $this->sumber('views/components/unggah-berkas.blade.php');

        foreach (['start', 'progress', 'finish', 'error', 'cancel'] as $acara) {
            $this->assertStringContainsString("x-on:livewire-upload-{$acara}=", $komponen, "Event livewire-upload-{$acara} tidak didengar.");
        }
        $this->assertStringContainsString('persen = $event.detail.progress', $komponen, 'Bilah kemajuan memakai event livewire-upload-progress.');
        // Jebakan: Blade mengira "@livewire-upload-*" direktif @livewire dan galat "Too few arguments to closure" saat render.
        foreach (['views/components/unggah-berkas.blade.php', 'views/livewire/classroom/show.blade.php', 'views/livewire/classroom/submission-form.blade.php'] as $jalur) {
            $this->assertStringNotContainsString('@livewire-upload', $this->sumber($jalur), "{$jalur}: pakai x-on:livewire-upload-*, bukan @livewire-upload-*.");
        }
    }

    public function test_komponen_menampilkan_bilah_kemajuan_nama_ukuran_pratinjau_lokal_dan_tombol_batal(): void
    {
        $komponen = $this->sumber('views/components/unggah-berkas.blade.php');

        $this->assertStringContainsString('role="progressbar"', $komponen);
        $this->assertStringContainsString(':aria-valuenow="persen"', $komponen);
        $this->assertStringContainsString("'width:' + persen + '%'", $komponen);
        $this->assertStringContainsString('x-text="nama"', $komponen);
        $this->assertStringContainsString('x-text="ukuran"', $komponen);
        // Pratinjau foto dari URL objek lokal (tanpa perjalanan ke server dan tanpa temporaryUrl), dicabut saat diganti.
        $this->assertStringContainsString('URL.createObjectURL', $komponen);
        $this->assertStringContainsString('URL.revokeObjectURL', $komponen);
        $this->assertStringContainsString('Pratinjau foto yang dipilih', $komponen);
        foreach (['views/components/unggah-berkas.blade.php', 'views/livewire/classroom/show.blade.php', 'views/livewire/classroom/submission-form.blade.php'] as $jalur) {
            $this->assertStringNotContainsString('temporaryUrl', $this->sumber($jalur));
        }
        // Batalkan: >= 44 px dan memakai API Livewire 3.
        $this->assertStringContainsString('$wire.$cancelUpload(model)', $komponen);
        $this->assertMatchesRegularExpression('/<button type="button"[^>]*\$wire\.\$cancelUpload[^>]*class="[^"]*min-h-\[44px\]/s', $komponen);
        // Reset sesudah kirim (server mengosongkan properti) dan galat unggah yang ramah.
        $this->assertStringContainsString('$wire.$watch(model', $komponen);
        $this->assertStringContainsString('Berkas gagal diunggah. Periksa koneksi internet', $komponen);
    }

    public function test_komponen_menolak_berkas_lain_selama_unggahan_berjalan(): void
    {
        // Livewire mengantre unggahan per properti dan menandai berkas BARU "selesai" begitu unggahan LAMA selesai: kartu menyatakan berkas B siap
        // dikirim, tombol Kirim aktif, tetapi yang tersimpan berkas A (temuan peninjau RI-1, terukur di Chromium dengan jaringan dibatasi).
        $komponen = $this->sumber('views/components/unggah-berkas.blade.php');

        $penjaga = "if (this.sedang) { e.stopPropagation(); input.value = ''; this.sibuk = true; return; }";
        $this->assertStringContainsString($penjaga, $komponen);
        // Penjaga berjalan SEBELUM pemeriksaan jenis/ukuran/kosongkan(): pilihan baru tidak boleh menghapus kartu berkas yang sedang diunggah.
        $this->assertLessThan(strpos($komponen, 'kosongkan();', (int) strpos($komponen, 'periksa(e) {')), strpos($komponen, $penjaga));
        $this->assertLessThan(strpos($komponen, 'if (/\.hei[cf]$/i.test(f.name)'), strpos($komponen, $penjaga));
        // Pesan jelas (alert) yang menyuruh menunggu atau menekan Batalkan; tampil lewat state `sibuk`, dan padam begitu unggahan berakhir.
        $this->assertStringContainsString('Unggahan berkas sebelumnya masih berjalan. Tunggu sampai selesai atau tekan Batalkan, lalu pilih berkas lagi.', $komponen);
        $this->assertMatchesRegularExpression('/<p x-show="sibuk"[^>]*role="alert"[^>]*x-text="pesan\.sibuk"/', $komponen);
        $this->assertStringContainsString('bersihMacet() { clearTimeout(this.timerMacet); this.macet = false; this.sibuk = false; }', $komponen);
        $this->assertStringContainsString('x-on:livewire-upload-finish="sedang = false; selesai = true; persen = 100; bersihMacet(); sinkron()"', $komponen);
        $this->assertStringContainsString('x-on:livewire-upload-error="sedang = false; selesai = false; gagal = true; bersihMacet(); sinkron()"', $komponen);
        $this->assertStringContainsString('x-on:livewire-upload-start="galat = \'\'; gagal = false; selesai = false; galatServer = false; persen = 0; sedang = true; macet = false; jagaMacet(); sinkron()"', $komponen);
    }

    public function test_komponen_mengawasi_unggahan_yang_macet_karena_koneksi_putus(): void
    {
        // XHR unggah Livewire 3.7 hanya mendengar progress dan load: putus koneksi di tengah jalan tidak memicu livewire-upload-error dan kartu macet pada
        // "mengunggah N%" selamanya (temuan peninjau RI-2). Pengawas menampilkan petunjuk bila tidak ada event kemajuan selama 25 detik.
        $komponen = $this->sumber('views/components/unggah-berkas.blade.php');

        $this->assertStringContainsString('macetMs: 25000', $komponen);
        $this->assertStringContainsString('jagaMacet() { clearTimeout(this.timerMacet); this.timerMacet = setTimeout(() => { if (this.sedang) this.macet = true; }, this.macetMs); }', $komponen);
        $this->assertStringContainsString('x-on:livewire-upload-progress="persen = $event.detail.progress; macet = false; jagaMacet()"', $komponen, 'Setiap kemajuan menyetel ulang pengawas.');
        $this->assertStringContainsString('Unggahan tampak macet. Periksa koneksi internet, tekan Batalkan, lalu pilih berkas lagi.', $komponen);
        $this->assertMatchesRegularExpression('/<p x-show="macet"[^>]*role="alert"[^>]*x-text="pesan\.macet"/', $komponen);
        // Kartu tetap terlihat (dan tombol Batalkan tetap ada) saat hanya pesan macet/sibuk yang aktif; pengawas dibersihkan saat komponen dibongkar.
        $this->assertStringContainsString('x-show="nama || galat || gagal || sibuk || macet"', $komponen);
        $this->assertStringContainsString('destroy() { this.lepasPratinjau(); clearTimeout(this.timerMacet); }', $komponen);
        // Pesan galat HTTP/jaringan tidak lagi menyesatkan: menyebut kemungkinan batas unggah server, bukan hanya "perkecil".
        $this->assertStringContainsString('hubungi admin (batas unggah server mungkin lebih kecil)', $komponen);
        $this->assertStringNotContainsString('Bila berkas besar, perkecil dulu', $komponen);
    }

    public function test_komponen_tidak_menampilkan_siap_dikirim_untuk_berkas_yang_ditolak_server(): void
    {
        // Berkas bernama .jpg tetapi isinya bukan gambar lolos pemeriksaan browser dan unggahan sementara, lalu ditolak server saat Kirim. Kartu tidak boleh
        // tetap hijau "siap dikirim" dengan ikon gambar rusak di samping galat merah (temuan peninjau RI-6 dan R3).
        $komponen = $this->sumber('views/components/unggah-berkas.blade.php');

        $this->assertStringContainsString('x-on:error="lepasPratinjau()"', $komponen, 'Pratinjau yang tidak dapat didekode dibuang (tanpa ikon gambar rusak).');
        $this->assertStringContainsString('$wire.$hook(\'commit\', ({ commit, succeed }) => pantauPutusan(commit, succeed))', $komponen);
        // Putusan server dibaca dari galat validasi di memo snapshot SESUDAH permintaan kirim (bukan unggahan sementara `_...` atau `$refresh`).
        $this->assertStringContainsString("if (!commit.calls.some((c) => !/^[_$]/.test(c.method))) return;", $komponen);
        $this->assertStringContainsString('JSON.parse(res.snapshot).memo.errors', $komponen);
        $this->assertStringContainsString('x-show="selesai && !galatServer"', $komponen);
        $this->assertStringContainsString('x-show="selesai && galatServer"', $komponen);
        $this->assertStringContainsString('ditolak, pilih berkas lain', $komponen);
        // Memilih berkas baru menurunkan penanda itu; status hijau memakai emerald-700 (kontras >= 4,5:1; emerald-600 hanya sekitar 3,8:1).
        $this->assertStringContainsString('selesai = false; galatServer = false;', $komponen);
        $this->assertStringContainsString('text-emerald-700', $komponen);
        $this->assertStringNotContainsString('text-emerald-600', $komponen);
    }

    public function test_komponen_menolak_nama_berkas_yang_membuat_unggahan_sementara_gagal_diam_diam(): void
    {
        // Livewire menyisipkan base64 nama asli ke nama berkas sementara; sekitar 160 byte ke atas melebihi 255 byte, penyimpanan gagal, unggahan
        // mengembalikan {"paths":[""]} berstatus 200, kartu tampil "siap dikirim", lalu Kirim menghasilkan HTTP 500 (temuan peninjau RI-8, terukur).
        $komponen = $this->sumber('views/components/unggah-berkas.blade.php');

        $this->assertStringContainsString('namaMaks: 150', $komponen);
        $this->assertStringContainsString('if (new Blob([f.name]).size > this.namaMaks) return this.tolak(e, input, this.pesan.panjang);', $komponen, 'Dihitung dalam BYTE (huruf non-ASCII lebih panjang di base64).');
        $this->assertStringContainsString('Nama berkas terlalu panjang (maksimal 150 karakter). Ganti nama berkas menjadi lebih pendek, lalu pilih lagi.', $komponen);
        // Nama yang terlalu panjang tidak disisipkan ke pesan (pesan akan ikut panjang).
        $this->assertStringNotContainsString('nm + this.pesan.panjang', $komponen);
    }

    public function test_komponen_dirender_dengan_model_izin_dan_batas_yang_diberikan_pemanggil(): void
    {
        $html = Blade::render('<x-unggah-berkas model="berkasKu" :izin="[\'pdf\', \'png\']" teks-jenis="PDF atau PNG" :maks-mb="3"><input type="file" wire:model="berkasKu"></x-unggah-berkas>');

        $this->assertStringContainsString('data-unggah-berkas', $html);
        $this->assertStringContainsString('class="unggah-berkas"', $html);
        $this->assertStringContainsString("model: 'berkasKu'", $html);
        $this->assertStringContainsString('maks: 3145728', $html, '3 MB = 3 x 1048576 byte.');
        // @js() menulis larik sebagai JSON.parse('[\u0022pdf\u0022,...]'): daftar izin sampai ke Alpine persis seperti yang diberikan pemanggil.
        $this->assertStringContainsString("izin: JSON.parse('[\\u0022pdf\\u0022,\\u0022png\\u0022]')", $html);
        $this->assertStringContainsString('melebihi batas 3 MB', $html);
        $this->assertStringContainsString('Gunakan PDF atau PNG.', $html);
        $this->assertStringContainsString('<input type="file" wire:model="berkasKu">', $html, 'Slot (zona unggah milik pemanggil) dirender apa adanya.');

        // Bawaan: tugas harian, 10 MB, tanpa PPT/PPTX.
        $bawaan = Blade::render('<x-unggah-berkas model="taskFile"><input type="file"></x-unggah-berkas>');
        // Dengan koma penutup: `maks: 10485760` juga awalan dari `maks: 104857600` (100 MB) dan akan lolos salah.
        $this->assertStringContainsString('maks: 10485760,', $bawaan);
        $this->assertStringContainsString('melebihi batas 10 MB', $bawaan);
        $this->assertStringContainsString('\\u0022jpg\\u0022,\\u0022jpeg\\u0022,\\u0022png\\u0022]', $bawaan);
        $this->assertStringNotContainsString('ppt', $bawaan, 'PPT/PPTX tidak ikut pada tugas harian.');
    }

    public function test_atribut_x_data_komponen_tidak_terputus_oleh_tanda_kutip_ganda(): void
    {
        // Seluruh logika Alpine ada di dalam SATU atribut x-data="...": satu tanda kutip ganda mentah (mis. di komentar JS) memutus atribut dan
        // Alpine mengevaluasi ekspresi yang terpotong. PHPUnit tidak menjalankan JS, jadi yang dijaga adalah bentuk atributnya.
        $komponen = $this->sumber('views/components/unggah-berkas.blade.php');
        $this->assertSame(1, preg_match('/x-data="\{(?<isi>.*?)\n    \}"/s', $komponen, $m), 'Atribut x-data komponen tidak ditemukan.');
        $this->assertStringNotContainsString('"', $m['isi'], 'Tanda kutip ganda mentah di dalam x-data memutus atribut.');

        $html = Blade::render('<x-unggah-berkas model="taskFile"><input type="file"></x-unggah-berkas>');
        $xp = $this->domKelas($html);
        $xdata = $this->satu($xp, '//*[@data-unggah-berkas]')->getAttribute('x-data');
        $this->assertStringStartsWith('{', trim($xdata));
        $this->assertStringEndsWith('}', trim($xdata), 'x-data hasil render terpotong.');
        foreach (['format(b)', 'formatBesar(b)', 'periksa(e)', 'kosongkan()', 'sinkron()', 'destroy()', 'jagaMacet()', 'bersihMacet()', 'pantauPutusan(commit, succeed)'] as $metode) {
            $this->assertStringContainsString($metode, $xdata, "Metode {$metode} hilang dari x-data hasil render.");
        }
    }

    public function test_komponen_tidak_memakai_entri_vite_atau_alpine_data_terdaftar(): void
    {
        $komponen = $this->sumber('views/components/unggah-berkas.blade.php');

        $this->assertStringNotContainsString('@vite', $komponen);
        $this->assertStringNotContainsString('Alpine.data', $komponen);
        $this->assertStringContainsString('x-data="{', $komponen, 'Alpine inline: tanpa entri Vite baru (vite.config.js tidak berubah).');
    }

    // ---------------------------------------------------------------- Tugas Akhir

    public function test_tugas_akhir_memakai_komponen_yang_sama_dan_aturan_serta_teksnya_tidak_berubah(): void
    {
        $form = $this->sumber('views/livewire/classroom/submission-form.blade.php');

        $this->assertSame(1, substr_count($form, '<x-unggah-berkas model="file"'));
        $this->assertSame(1, substr_count($form, '</x-unggah-berkas>'));
        $this->assertStringContainsString("'ppt', 'pptx'", $form, 'Tugas Akhir tetap menerima PowerPoint (izin sama dengan aturan servernya).');
        // Tampilan idle, accept, dan teks bantu Tugas Akhir tidak berubah.
        $this->assertStringContainsString('accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.zip,.rar,.jpg,.jpeg,.png"', $form);
        $this->assertStringContainsString('Maksimal 10MB. Format: PDF, Word, Excel, PowerPoint, ZIP/RAR, JPG/PNG.', $form);
        $this->assertStringContainsString('Klik untuk upload', $form);
        $this->assertDoesNotMatchRegularExpression('/\scapture(\s*=|\s|>|\/)/', $form);
        // Kotak hijau nama berkas dari server dan spinner lama digantikan kartu berkas komponen.
        $this->assertStringNotContainsString('bg-green-50', $form);
        $this->assertStringNotContainsString('Mengupload file...', $form);
        $this->assertStringContainsString('<button type="submit"', $form);
        $this->assertSame(1, substr_count($form, ':disabled="unggahBerlangsung"'));
        $this->assertStringContainsString('max-lg:min-h-[44px]', $form, 'Tautan berkas terakhir menjadi target sentuh 44 px di HP.');

        // Aturan dan penyimpanan di komponen Livewire Tugas Akhir TIDAK diubah.
        $php = file_get_contents(app_path('Livewire/Classroom/SubmissionForm.php'));
        $this->assertStringContainsString("'file' => 'required|file|max:10240|mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,zip,rar,jpg,jpeg,png'", $php);
        $this->assertStringContainsString("storeAs('submissions/' . \$this->course->id", $php);
    }

    public function test_form_tugas_akhir_dirender_dengan_komponen_unggah_dan_tombol_kumpulkan_mengikuti_unggahan(): void
    {
        $k = $this->kursusKelasHp();

        $komponen = Livewire::actingAs($k['siswa'])->test(SubmissionForm::class, ['course' => $k['course']])->call('toggleForm');
        $html = $komponen->html();
        $xp = $this->domKelas($html);

        $this->assertSame(1, $xp->query('//*[@data-unggah-berkas]')->length);
        $this->assertStringContainsString("model: 'file'", html_entity_decode($html));
        $input = $this->satu($xp, '//input[@type="file"]');
        $this->assertSame('file', $input->getAttribute('wire:model'));
        $this->assertContains('hidden', $this->tokenKelas($input));
        $this->assertSame('unggahBerlangsung', $this->satu($xp, '//form//button[@type="submit"]')->getAttribute(':disabled'));
        // Seret-lepas milik form tetap ada (dispatch change tanpa bubble tetap tertangkap fase tangkap pembungkus).
        $this->assertStringContainsString('x-on:drop.prevent', $html);
    }
}
