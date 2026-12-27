<?php

namespace Tests\Feature\Mobile;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-16d (bagian B): bentuk berkas kartu pengganti tabel (butir 3) dan kontrol Post/Pre-Test (T15). Tanpa basis data.
 *
 * Kartu = SATU loop, SATU DOM: tabel yang sama ditampilkan sebagai kartu di bawah lg lewat utilitas `max-lg:` saja. Karena itu tidak ada daftar
 * kedua yang harus disinkronkan, tidak ada aksi/id/wire:key ganda, dan data yang tidak dirender tabel untuk suatu peran juga tidak ada di kartu
 * (catatan keras L-13). Tes ini menjaga bentuk itu: lima halaman memakai satu loop, semua sel di baris data ditempatkan dan tanpa padding tabel,
 * setiap tombol/tautan di baris berukuran >= 44 px di HP dan punya nama aksesibel, aksi Livewire dan @can persis yang sudah ada (tiap satu kali),
 * tidak ada pemeriksaan peran baru, dan semua kelas bervarian ada di CSS hasil build yang di-commit (hosting cPanel tanpa Node).
 * Perilaku per peran: KartuAdminPerPeranTest; kueri: KartuAdminKueriTest; ukuran piksel di Chromium: harness docs/paket-e/harness-l16d.
 */
class KartuAdminStrukturTest extends TestCase
{
    private const DIR = 'resources/views/livewire/admin/';

    /**
     * Halaman berkartu: berkas => [pola awal loop data, jumlah kolom tabel, aksi Livewire di baris (nama => jumlah kemunculan), Gate @can di baris].
     * Aksi dan Gate adalah yang SUDAH ada pada 498df0c; kartu tidak menambah satu pun.
     */
    private const HALAMAN = [
        'transaction-manager' => [
            'loop' => '@forelse($transactions as $txn)',
            'kolom' => 7,
            'aksi' => ['viewDetail' => 1, 'syncMidtrans' => 1, 'openStatusModal' => 1, 'deleteTransaction' => 1],
            'can' => [],
        ],
        'user-manager' => [
            'loop' => '@forelse($users as $user)',
            'kolom' => 6,
            'aksi' => ['edit' => 1, 'nonaktifkan' => 1, 'aktifkan' => 1, 'jadikanSuperadmin' => 1, 'cabutSuperadmin' => 1],
            'can' => ['akun.lihat', 'akun.nonaktifkan', 'akun.aktifkan', 'akun.jadikan-superadmin', 'akun.cabut-superadmin'],
        ],
        'manual-enrollment' => [
            'loop' => '@forelse($enrollments as $enrollment)',
            'kolom' => 6,
            'aksi' => ['saveExpiry' => 1, 'cancelEditExpiry' => 1, 'startEditExpiry' => 1, 'removeEnrollment' => 1],
            'can' => [],
        ],
        'lesson-submission-manager' => [
            'loop' => '@foreach($submissions as $submission)',
            'kolom' => 7,
            'aksi' => ['downloadFile' => 1, 'openGradingModal' => 1],
            'can' => [],
        ],
        'submission-manager' => [
            'loop' => '@foreach($submissions as $submission)',
            'kolom' => 6,
            'aksi' => ['openGradingModal' => 1],
            'can' => [],
        ],
    ];

    private function baca(string $jalur): string
    {
        $isi = file_get_contents(base_path($jalur));
        $this->assertIsString($isi, "$jalur tidak terbaca");

        return $isi;
    }

    private function halaman(string $nama): string
    {
        return $this->baca(self::DIR.$nama.'.blade.php');
    }

    /** Teks baris data (dari `<tr ... max-lg:grid ...>` sampai `</tr>` pertama sesudahnya; baris data tidak memuat `<tr>` bersarang). */
    private function barisData(string $isi): string
    {
        $this->assertSame(1, preg_match_all('/<tr\b[^>]*max-lg:grid max-lg:grid-cols-\[1fr_auto\][^>]*>/', $isi), 'tepat satu templat baris data kartu');
        preg_match('/<tr\b[^>]*max-lg:grid max-lg:grid-cols-\[1fr_auto\][^>]*>/', $isi, $m, PREG_OFFSET_CAPTURE);
        $awal = $m[0][1];
        $akhir = strpos($isi, '</tr>', $awal);
        $this->assertNotFalse($akhir);

        return substr($isi, $awal, $akhir + 5 - $awal);
    }

    /** Tag pembuka lengkap (`<button ...>`) yang tahan terhadap `->` di dalam {{ ... }} Blade. @return list<string> */
    private function tagBuka(string $isi, string $nama): array
    {
        preg_match_all('/<'.$nama.'\b(?:\{\{.*?\}\}|[^>])*>/s', $isi, $m);

        return $m[0];
    }

    /** @return array<string, array{0: string}> */
    public static function namaHalaman(): array
    {
        return array_combine(array_keys(self::HALAMAN), array_map(fn ($k) => [$k], array_keys(self::HALAMAN)));
    }

    // ------------------------------------------------------------------ satu loop, satu DOM

    #[DataProvider('namaHalaman')]
    public function test_tabel_menjadi_kartu_di_bawah_lg_dengan_satu_loop_tanpa_daftar_kedua(string $nama): void
    {
        $isi = $this->halaman($nama);
        $d = self::HALAMAN[$nama];

        $this->assertSame(1, substr_count($isi, '<table'), 'satu tabel');
        $this->assertMatchesRegularExpression('/<table\b[^>]*class="[^"]*\bmax-lg:block\b/', $isi, 'table jadi blok');
        $this->assertMatchesRegularExpression('/<thead\b[^>]*class="[^"]*\bmax-lg:hidden\b/', $isi, 'thead disembunyikan (label ada di kartu)');
        $this->assertMatchesRegularExpression('/<tbody\b[^>]*class="[^"]*\bmax-lg:block\b[^"]*\bmax-lg:space-y-3\b/', $isi, 'tbody jadi daftar kartu');
        $this->assertSame(1, substr_count($isi, $d['loop']), 'data diiterasi tepat sekali (tidak ada tampilan kedua yang menggandakan baris)');

        // Tidak ada penyembunyian "tampilan ganda": tabel di desktop dan daftar lain di HP.
        $this->assertStringNotContainsString('lg:hidden', preg_replace('/max-lg:hidden/', '', $isi), 'tidak ada elemen khusus HP yang menggandakan data');
        $this->assertStringNotContainsString('hidden lg:block', $isi);
        $this->assertStringNotContainsString('hidden md:block', $isi);

        // Wadah: bingkai tabel dilepas di HP (kartu berdiri sendiri), gulir mendatar tidak lagi dipakai.
        $this->assertMatchesRegularExpression('/<div class="[^"]*overflow-x-auto[^"]*max-lg:overflow-visible/', $isi);
    }

    #[DataProvider('namaHalaman')]
    public function test_semua_kolom_tabel_ada_di_kartu_dan_tiap_sel_ditempatkan(string $nama): void
    {
        $isi = $this->halaman($nama);
        $d = self::HALAMAN[$nama];
        $baris = $this->barisData($isi);

        preg_match_all('/<td\b[^>]*>/', $baris, $td);
        $this->assertCount($d['kolom'], $td[0], 'jumlah sel di baris data = jumlah kolom tabel (tidak ada kolom yang dibuang)');
        preg_match_all('/<th\b/', $isi, $th);
        $this->assertCount($d['kolom'], $th[0], 'jumlah kolom tabel');

        foreach ($td[0] as $i => $tag) {
            $this->assertStringContainsString('max-lg:p-0', $tag, 'sel '.($i + 1).': padding tabel dilepas di kartu');
            $this->assertMatchesRegularExpression('/max-lg:row-start-\d/', $tag, 'sel '.($i + 1).': ditempatkan pada baris kartu');
            $this->assertMatchesRegularExpression('/max-lg:col-(start-\d|span-2)/', $tag, 'sel '.($i + 1).': ditempatkan pada kolom kartu');
            $this->assertDoesNotMatchRegularExpression('/(?<![\w:-])hidden(?![\w-])|max-lg:hidden/', $tag, 'sel '.($i + 1).': tidak ada kolom yang disembunyikan di HP');

            // Label di HP lewat konten bangkit hanya bila data-label ada (dan sebaliknya).
            $this->assertSame(
                str_contains($tag, 'max-lg:before:content-[attr(data-label)]'),
                str_contains($tag, 'data-label='),
                'sel '.($i + 1).': data-label dan kelas label harus berpasangan'
            );
        }
    }

    #[DataProvider('namaHalaman')]
    public function test_aksi_livewire_dan_gate_di_baris_persis_yang_sudah_ada_tiap_satu_kali(string $nama): void
    {
        $isi = $this->halaman($nama);
        $d = self::HALAMAN[$nama];
        $baris = $this->barisData($isi);

        preg_match_all('/wire:click="([A-Za-z]+)[(\"]/', $baris, $aksi);
        $ditemukan = array_count_values($aksi[1]);
        ksort($ditemukan);
        $harapan = $d['aksi'];
        ksort($harapan);
        $this->assertSame($harapan, $ditemukan, 'aksi Livewire di baris kartu = aksi tabel, masing-masing satu kali (tidak ada salinan kedua)');

        preg_match_all("/@can\('([a-z.-]+)'/", $baris, $can);
        $this->assertSame($d['can'], $can[1], '@can di baris: Gate yang sama dengan tabel, tanpa tambahan');

        // Kartu tidak boleh memakai pemeriksaan peran baru: kewenangan hanya lewat Gate/Policy yang sudah ada.
        foreach (['@role', '@hasrole', '@hasanyrole', 'hasRole(', 'hasAnyRole(', "role('"] as $terlarang) {
            $this->assertStringNotContainsStringIgnoringCase($terlarang, $isi, "$nama: pemeriksaan peran langsung ($terlarang) dilarang");
        }

        // wire:key baris (bila ada) tepat satu templat dan memuat id catatan.
        preg_match_all('/wire:key="([^"]*)"/', $baris, $kunci);
        $this->assertLessThanOrEqual(1, count($kunci[1]));
    }

    #[DataProvider('namaHalaman')]
    public function test_tombol_dan_tautan_di_baris_berukuran_44_px_di_hp_dan_punya_nama_aksesibel(string $nama): void
    {
        $baris = $this->barisData($this->halaman($nama));

        // Setiap <button ...> dan <a ...> di baris data (tag pembuka lengkap).
        $tag = [...$this->tagBuka($baris, 'button'), ...$this->tagBuka($baris, 'a')];
        $this->assertNotEmpty($tag);

        foreach ($tag as $buka) {
            $this->assertMatchesRegularExpression('/max-lg:min-h-11/', $buka, "target sentuh 44 px: $buka");
        }

        // Tombol berikon tanpa teks (Detail, Ubah, Hapus ...) wajib bernama: aria-label, dan label teks tampil di HP.
        preg_match_all('/<button\b.*?<\/button>/s', $baris, $tombol);
        foreach ($tombol[0] as $tmb) {
            if (! str_contains($tmb, '<svg')) {
                continue;
            }
            $this->assertStringContainsString('aria-label="', $tmb, "tombol berikon tanpa aria-label: ".substr($tmb, 0, 120));
        }
    }

    public function test_label_teks_tombol_ikon_di_hp_hanya_di_dalam_tombol_yang_dijaga_kondisi_yang_sama(): void
    {
        // Label `hidden max-lg:inline` = DOM dalam tombol; karena tombolnya ada di dalam @can/@if yang sama, peran tanpa hak tidak menerima labelnya.
        $label = '<span class="hidden max-lg:inline text-sm font-medium">';
        $transaksi = $this->halaman('transaction-manager');
        $this->assertSame(4, substr_count($transaksi, $label));
        $this->assertMatchesRegularExpression('/@if\(\$txn->status === \'pending\'\)\s*<button wire:click="syncMidtrans[\s\S]*?Sinkron<\/span>\s*<\/button>\s*@endif/', $transaksi);
        $this->assertMatchesRegularExpression('/@if\(!\$txn->isPaid\(\)\)\s*<button wire:click="deleteTransaction[\s\S]*?Hapus<\/span>\s*<\/button>\s*@endif/', $transaksi);

        $pengguna = $this->halaman('user-manager');
        $this->assertSame(5, substr_count($pengguna, $label));
        foreach (['akun.lihat' => 'Ubah', 'akun.nonaktifkan' => 'Nonaktifkan', 'akun.aktifkan' => 'Aktifkan kembali', 'akun.jadikan-superadmin' => 'Jadikan superadmin', 'akun.cabut-superadmin' => 'Cabut superadmin'] as $gate => $teks) {
            $this->assertMatchesRegularExpression("/@can\\('".preg_quote($gate, '/')."', \\\$user\\)[\\s\\S]*?".preg_quote($label.$teks.'</span>', '/')."[\\s\\S]*?@endcan/", $pengguna, "label $teks harus di dalam @can('$gate')");
        }
        // Teks "Hapus" tidak muncul di halaman Pengguna (akun tidak pernah dihapus permanen; HapusPermanenDihilangkanTest).
        $this->assertStringNotContainsString('>Hapus<', $pengguna);
    }

    // ------------------------------------------------------------------ kelas ada di CSS build yang di-commit

    public function test_kelas_bervarian_pada_halaman_kartu_dan_test_ada_di_css_terkompilasi_yang_di_commit(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('build/manifest.json')), true);
        $css = (string) file_get_contents(public_path('build/'.$manifest['resources/css/app.css']['file']));
        $berkas = [
            ...array_map(fn ($n) => self::DIR.$n.'.blade.php', array_keys(self::HALAMAN)),
            self::DIR.'post-test-manager.blade.php',
            self::DIR.'pre-test-manager.blade.php',
            'resources/views/admin/courses/edit.blade.php',
        ];
        $hilang = [];

        foreach ($berkas as $jalur) {
            preg_match_all('/(?<![:\w-])class="([^"]*)"/', $this->baca($jalur), $m);

            foreach ($m[1] as $kelas) {
                foreach (preg_split('/\s+/', trim($kelas)) ?: [] as $token) {
                    if ($token === '' || ! preg_match('/^[a-z0-9:\/\[\]\.%_!(),-]+$/i', $token) || ! preg_match('/^[a-z0-9-]+:[a-z!\[-]|^\[@media/i', $token)) {
                        continue;
                    }
                    if (! str_contains($css, '.'.preg_replace('/([^a-zA-Z0-9_-])/', '\\\\$1', $token))) {
                        $hilang[$jalur][] = $token;
                    }
                }
            }
        }

        $this->assertSame([], $hilang, 'kelas yang tidak ada di public/build (bangun ulang: kosongkan storage/framework/views lalu npm run build)');
    }

    // ------------------------------------------------------------------ T15: kontrol Post-Test dan Pre-Test

    /** @return array<string, array{0: string}> */
    public static function ujiTes(): array
    {
        return ['post-test-manager' => ['post-test-manager'], 'pre-test-manager' => ['pre-test-manager']];
    }

    #[DataProvider('ujiTes')]
    public function test_setiap_tombol_post_dan_pre_test_44_px_di_hp(string $nama): void
    {
        $isi = $this->halaman($nama);
        $tag = $this->tagBuka($isi, 'button');
        $this->assertGreaterThan(10, count($tag));
        $tanpa = [];

        foreach ($tag as $buka) {
            // Tinggi minimum 44 px di HP lewat min-h-11 atau h-11 (+ w-11 untuk tombol bulat/ikon).
            if (! preg_match('/max-lg:(min-h-11|h-11)\b/', $buka)) {
                $tanpa[] = substr(preg_replace('/\s+/', ' ', $buka), 0, 110);
            }
        }

        $this->assertSame([], $tanpa, 'tombol tanpa tinggi 44 px di bawah lg');
    }

    #[DataProvider('ujiTes')]
    public function test_setiap_kotak_centang_post_dan_pre_test_berada_di_dalam_label_bertinggi_minimum_dan_berukuran_24_px(string $nama): void
    {
        $isi = $this->halaman($nama);
        preg_match_all('/<label\b[^>]*>(?:(?!<\/label>).)*?<input type="checkbox"[^>]*>/s', $isi, $m);
        $kotak = substr_count($isi, 'type="checkbox"');
        $this->assertSame($kotak, count($m[0]), 'setiap kotak centang langsung di dalam <label>');

        foreach ($m[0] as $potong) {
            $this->assertMatchesRegularExpression('/<label\b[^>]*max-lg:min-h-11/', $potong, 'label kotak centang minimal 44 px di HP');
            $this->assertMatchesRegularExpression('/<input type="checkbox"[^>]*max-lg:w-6 max-lg:h-6/', $potong, 'kotak 24 px di HP');
        }
        $this->assertSame($nama === 'post-test-manager' ? 5 : 3, $kotak);
    }

    public function test_post_test_kotak_pilih_soal_di_pojok_kartu_di_hp_dan_label_contents_di_desktop(): void
    {
        $isi = $this->halaman('post-test-manager');

        $this->assertStringContainsString('<label class="max-lg:absolute max-lg:top-1 max-lg:right-1 max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:min-h-11 max-lg:min-w-11 lg:contents">', $isi);
        $this->assertStringContainsString('rounded-lg p-4 max-lg:relative" wire:key="q-{{ $question->id }}"', $isi, 'kartu soal acuan posisi absolut');
        $this->assertStringContainsString('class="mt-1 rounded border-gray-300 max-lg:mt-0 max-lg:w-6 max-lg:h-6"', $isi);
    }

    #[DataProvider('ujiTes')]
    public function test_tombol_per_soal_membungkus_dan_baris_soal_menumpuk_di_hp(string $nama): void
    {
        $isi = $this->halaman($nama);

        $this->assertStringContainsString('flex items-start justify-between max-lg:flex-col max-lg:items-stretch max-lg:gap-3', $isi);
        $this->assertStringContainsString('flex gap-2 ml-4 max-lg:ml-0 max-lg:flex-wrap', $isi);
        // Tombol teks per soal: kelas yang sama pada Edit dan Hapus (dan Arsipkan/Pulihkan di Post-Test).
        $aksi = 'max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:min-h-11 max-lg:min-w-11 max-lg:px-3 max-lg:rounded-lg max-lg:bg-white max-lg:border max-lg:border-gray-200';
        $this->assertSame($nama === 'post-test-manager' ? 5 : 2, substr_count($isi, $aksi), 'Edit/Hapus (+ Arsipkan, Pulihkan, Hapus arsip) per soal');
        $this->assertStringContainsString('grid grid-cols-2 max-sm:grid-cols-1 gap-2 text-sm', $isi, 'opsi jawaban satu kolom di bawah sm');
    }

    #[DataProvider('ujiTes')]
    public function test_modal_soal_bulatan_huruf_tidak_gepeng_dan_baris_opsi_tidak_melebihi_layar(string $nama): void
    {
        $isi = $this->halaman($nama);

        // Bulatan huruf `w-8 h-8` tanpa flex-shrink-0 menjadi gepeng di 360 px (T2 di pemutar tes, bug yang sama di sini).
        $this->assertSame(2, substr_count($isi, 'class="w-8 h-8 flex-shrink-0'), 'bulatan huruf (tombol pilih kunci dan penanda terkunci)');
        $this->assertStringContainsString('class="flex-1 min-w-0 border border-gray-300', $isi, 'isian opsi boleh menyusut');
        $this->assertStringContainsString('aria-label="Hapus opsi {{ chr(65 + $index) }}"', $isi);
        $this->assertStringContainsString('flex-shrink-0 max-lg:inline-flex max-lg:items-center max-lg:justify-center max-lg:w-11 max-lg:h-11', $isi);
        // Bulatan opsi di daftar soal: hanya di bawah lg (di desktop bulatan itu gepeng pada opsi panjang; usul S18, desktop tidak berubah).
        $this->assertStringContainsString('<span class="w-5 h-5 max-lg:flex-shrink-0 rounded-full border', $isi);
    }

    #[DataProvider('ujiTes')]
    public function test_kendala_tes_lama_aturan_isian_hp_tetap_terpenuhi(string $nama): void
    {
        $isi = $this->halaman($nama);

        if ($nama === 'post-test-manager') {
            // AturanIsianHpTest mengunci awal atribut class pada select UK tujuan ini; T15 tidak boleh menyentuhnya.
            $this->assertStringContainsString('<select wire:model="moveTargetModuleId" class="min-w-0 max-w-full ', $isi);
        }

        // Tidak ada ukuran huruf isian yang diubah (isian >= 16 px di HP diatur satu aturan global): tidak ada text-base/lg/xl pada isian.
        preg_match_all('/<(input|select|textarea)\b[^>]*>/s', $isi, $isian);
        foreach ($isian[0] as $tag) {
            $this->assertDoesNotMatchRegularExpression('/(?<![\w-])!?(max-lg:)?text-(base|lg|xl|2xl|3xl)\b/', $tag, 'ukuran huruf isian tidak disentuh');
        }
    }
}
