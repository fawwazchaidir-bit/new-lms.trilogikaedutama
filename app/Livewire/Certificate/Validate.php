<?php

namespace App\Livewire\Certificate;

use App\Models\Certificate;
use App\Support\MaskName;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Verifikasi sertifikat (publik).
 *
 * Paket D2 (H6), keputusan pemilik 12 Des 2026:
 * - pencarian lewat UUID/QR (kolom `uuid` cocok): data lengkap seperti sebelumnya;
 * - pencarian lewat NOMOR (kolom `certificate_code` cocok): hanya nama TERSAMARKAN, nama kursus, tanggal terbit,
 *   dan status valid. Nomor berurutan mudah ditebak, jadi daftar nama peserta tidak boleh bisa dipanen.
 *
 * Mode ditentukan oleh KOLOM yang benar-benar cocok, bukan oleh bentuk string. Query yang sama persis dengan sebuah
 * uuid selalu diperlakukan sebagai UUID; selain itu hanya dicocokkan ke nomor.
 *
 * Komponen TIDAK menyimpan model Certificate/User di properti publik. Properti publik diserialisasi ke browser
 * (HTML, wire:snapshot, respons /livewire/update), jadi yang disimpan hanya `$result`: data tampilan yang sudah
 * disaring per mode (pada mode nomor tidak ada UUID, email, atau nama penuh) dan dikunci (#[Locked]) agar tidak
 * bisa diubah dari browser.
 */
#[Layout('layouts.symposium')]
class Validate extends Component
{
    /** Pencarian lewat formulir per IP per menit (rute GET dibatasi throttle:20,1 di routes/web.php). */
    private const SEARCH_LIMIT = 10;

    /** UUID 36 karakter, nomor 14; lebih panjang dari ini pasti bukan keduanya (tanpa kueri database). */
    private const MAX_QUERY_LENGTH = 64;

    public string $uuid = '';
    public string $searchQuery = '';
    public bool $hasSearched = false;
    public string $searchError = '';

    /**
     * Data tampilan hasil pencarian; [] bila tidak ada hasil.
     * mode 'uuid': ['mode', 'uuid', 'course_title']
     * mode 'code': ['mode', 'holder' (tersamarkan), 'course_title', 'issued_at', 'code']
     */
    #[Locked]
    public array $result = [];

    public function mount(string $uuid = '')
    {
        $this->uuid = $uuid;

        // Jalur URL /certificate/validate/{segmen}: segmen bisa UUID atau NOMOR; dibatasi throttle:20,1 pada rute.
        if (!empty($uuid)) {
            $this->lookup($uuid);
        }
    }

    public function search()
    {
        $this->result = [];
        $this->searchError = '';

        // /livewire/update tidak melewati middleware rute, jadi pencarian formulir dibatasi di sini.
        $kunci = self::throttleKey((string) request()->ip());
        if (RateLimiter::tooManyAttempts($kunci, self::SEARCH_LIMIT)) {
            // Hasil sebelumnya sudah dikosongkan di atas; jangan tampilkan kartu "tidak ditemukan" yang menyesatkan.
            $this->hasSearched = false;
            $this->searchError = 'Terlalu banyak percobaan. Coba lagi sebentar.';

            return;
        }
        RateLimiter::hit($kunci, 60);

        $this->hasSearched = true;

        $query = trim($this->searchQuery);

        if (empty($query)) {
            $this->searchError = 'Silakan masukkan Cert ID atau Nomor Sertifikat';

            return;
        }

        $this->lookup($query);
    }

    /** Kunci pembatas: hash IP (panjang tetap), tidak pernah memuat input pengguna mentah. */
    public static function throttleKey(string $ip): string
    {
        return 'certificate-search:' . sha1($ip);
    }

    protected function lookup(string $query): void
    {
        $this->result = [];
        $this->hasSearched = true;
        $this->searchError = '';

        $sertifikat = null;
        $mode = null;

        if (mb_strlen($query) <= self::MAX_QUERY_LENGTH) {
            if ($sertifikat = $this->findPublished('uuid', $query)) {
                $mode = 'uuid';
            } elseif ($sertifikat = $this->findPublished('certificate_code', $query)) {
                $mode = 'code';
            }
        }

        if (!$sertifikat) {
            $this->searchError = 'Sertifikat tidak ditemukan. Pastikan ID atau nomor sertifikat benar.';

            return;
        }

        $judul = $sertifikat->course?->title ?? '-';

        $this->result = $mode === 'uuid'
            ? ['mode' => 'uuid', 'uuid' => $sertifikat->uuid, 'course_title' => $judul]
            : [
                'mode' => 'code',
                'holder' => MaskName::make($sertifikat->user?->name),
                'course_title' => $judul,
                'issued_at' => $sertifikat->issued_at?->locale('id')->translatedFormat('j F Y') ?? '-',
                'code' => $sertifikat->certificate_code,
            ];
    }

    /**
     * Sertifikat terbit yang `$kolom`-nya sama dengan $query. Hanya kolom yang dibutuhkan yang dimuat (tanpa email).
     * Collation database tidak membedakan huruf besar/kecil dan menyamakan karakter mirip (mis. angka lebar-penuh);
     * hanya kecocokan persis (tanpa beda huruf besar/kecil) yang dihitung, supaya mode tidak ditentukan tebakan collation.
     */
    private function findPublished(string $kolom, string $query): ?Certificate
    {
        $sertifikat = Certificate::query()
            ->where($kolom, $query)
            ->where('status', 'published')
            ->with(['user:id,name', 'course:id,title'])
            ->first();

        return $sertifikat && strcasecmp((string) $sertifikat->{$kolom}, $query) === 0 ? $sertifikat : null;
    }

    public function render()
    {
        return view('livewire.certificate.validate');
    }
}
