<?php

namespace App\Services;

use App\Models\Certificate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Paket D2 (H6): cache PDF sertifikat di disk PRIVAT.
 *
 * Sebelumnya setiap permintaan ke rute publik membuat PDF dengan Html2Pdf (berat), sehingga satu pengunjung dapat
 * menyibukkan server. Sekarang PDF dibuat sekali, disimpan, lalu disajikan dari berkas.
 *
 * Kapan cache dianggap basah (dibuat ulang):
 * 1. certificates.updated_at > pdf_generated_at (aturan dokumen Paket D), atau
 * 2. SIDIK JARI isi berubah. updated_at sertifikat saja tidak cukup: nama pengguna ada di tabel users dan judul
 *    kursus di tabel courses, sehingga ubah nama/judul tidak menyentuh baris sertifikat. Sidik jari (sha256) dihitung
 *    dari semua yang dirender ke PDF (kode, UUID, predikat, tanggal terbit, nama, judul kursus, URL QR) ditambah
 *    versi templat dan hash berkas templat/gambar. 16 hex pertamanya dipakai sebagai bagian nama berkas, jadi
 *    tidak perlu kolom tambahan; ETag HTTP juga diturunkan dari sidik jari yang sama.
 *
 * Penyimpanan: disk 'local' (storage/app/private), tidak terjangkau web. Nama berkas
 * `certificate-pdf/<hmac(uuid)>-<sidik>.pdf` tidak memuat UUID/kode, hanya heksadesimal (tidak bisa menjadi
 * path traversal), dan kolom pdf_path hanya dipercaya bila sama persis dengan nama yang dihitung ulang.
 * Saat PDF dibuat ulang, berkas lama dihapus: satu berkas per sertifikat, tidak menumpuk (±266 kB per PDF,
 * terukur di sandbox, karena gambar latar dan logo ikut tertanam).
 */
class CertificatePdfCache
{
    public const DIR = 'certificate-pdf';

    /** Naikkan bila templat PDF berubah dengan cara yang tidak terlihat oleh hash berkas (mis. pustaka Html2Pdf). */
    public const TEMPLATE_VERSION = 1;

    private const LOCK_TTL = 30;
    private const WAIT_POLL_MS = 150;
    /** ±15 detik menunggu pembuat lain sebelum membuat sendiri (jangan pernah gagal 500 karena kunci). */
    private const WAIT_MAX_POLLS = 100;

    /** @var array<string, string>|null */
    private static ?array $assetHashes = null;

    public function __construct(private readonly CertificatePdfGenerator $generator) {}

    // ------------------------------------------------------------------ nama, sidik jari, validator

    public function fingerprint(Certificate $certificate): string
    {
        $certificate->loadMissing(['user:id,name', 'course:id,title']);

        return hash('sha256', json_encode([
            'versi' => self::TEMPLATE_VERSION,
            'templat' => self::assetHashes(),
            'kode' => $certificate->certificate_code,
            'uuid' => $certificate->uuid,
            'predikat' => $certificate->grade,
            'terbit' => $certificate->issued_at?->toDateString(),
            'nama' => $certificate->user?->name,
            'judul' => $certificate->course?->title,
            'url' => CertificatePdfGenerator::validationUrl($certificate),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** ETag lemah: isi yang sama secara semantik (byte PDF bisa berbeda karena tanggal pembuatan di metadata). */
    public function etag(Certificate $certificate): string
    {
        return 'W/"' . substr($this->fingerprint($certificate), 0, 32) . '"';
    }

    /** Path relatif di disk privat untuk isi sertifikat saat ini. */
    public function pathFor(Certificate $certificate): string
    {
        return $this->pathFromFingerprint($certificate, $this->fingerprint($certificate));
    }

    private function pathFromFingerprint(Certificate $certificate, string $fingerprint): string
    {
        $nama = substr(hash_hmac('sha256', (string) $certificate->uuid, (string) config('app.key')), 0, 32);

        return self::DIR . '/' . $nama . '-' . substr($fingerprint, 0, 16) . '.pdf';
    }

    // ------------------------------------------------------------------ pemakaian

    /**
     * Path absolut PDF yang sah untuk sertifikat; membuatnya (sekali, dengan kunci) bila belum ada atau basi.
     *
     * @throws Throwable bila PDF gagal dibuat
     */
    public function ensure(Certificate $certificate): string
    {
        $disk = Storage::disk('local');
        $fingerprint = $this->fingerprint($certificate);

        // Jalur cepat: tanpa kunci dan tanpa kueri tambahan.
        if ($path = $this->validPath($certificate, $fingerprint)) {
            return $disk->path($path);
        }

        $lock = $this->makeLock($certificate);
        $held = false;

        try {
            if ($lock !== null) {
                for ($poll = 0; ! ($held = $this->acquire($lock)); $poll++) {
                    // Permintaan lain sedang membuat PDF yang sama: tunggu sebentar lalu sajikan hasilnya.
                    if ($poll >= self::WAIT_MAX_POLLS) {
                        break; // pemegang kunci macet/lambat: layani sendiri daripada gagal
                    }
                    Sleep::for(self::WAIT_POLL_MS)->milliseconds();
                    if ($path = $this->validPath($this->reload($certificate), $fingerprint)) {
                        return $disk->path($path);
                    }
                }
            }

            // Periksa ulang di dalam kunci: pembuat sebelumnya mungkin sudah selesai.
            $fresh = $this->reload($certificate);
            if ($path = $this->validPath($fresh, $fingerprint)) {
                return $disk->path($path);
            }

            return $disk->path($this->generate($fresh, $fingerprint));
        } finally {
            if ($held) {
                $this->releaseQuietly($lock);
            }
        }
    }

    // ------------------------------------------------------------------ internal

    /** Path cache yang boleh disajikan, atau null (kosong, rusak, basi, atau berkas hilang). */
    private function validPath(Certificate $certificate, string $fingerprint): ?string
    {
        $path = $certificate->pdf_path;

        // Hanya nama yang dihitung sendiri yang dipercaya: kolom yang diubah paksa tidak bisa membaca berkas lain.
        if (! is_string($path) || $path !== $this->pathFromFingerprint($certificate, $fingerprint)) {
            return null;
        }
        if ($certificate->pdf_generated_at === null
            || ($certificate->updated_at !== null && $certificate->updated_at->gt($certificate->pdf_generated_at))) {
            return null;
        }
        if (! Storage::disk('local')->exists($path)) {
            return null;
        }

        return $path;
    }

    private function generate(Certificate $certificate, string $fingerprint): string
    {
        $disk = Storage::disk('local');
        // Dicatat SEBELUM membaca/merender: perubahan sertifikat selama proses membuat updated_at > pdf_generated_at.
        $mulai = now();
        $t0 = microtime(true);

        $bytes = $this->generator->render($certificate);
        if (! str_starts_with($bytes, '%PDF')) {
            throw new RuntimeException('Keluaran pembuat PDF bukan PDF.');
        }

        $path = $this->pathFromFingerprint($certificate, $fingerprint);
        $lama = $certificate->pdf_path;

        // Tulis ke berkas sementara lalu ganti nama: pembaca lain tidak pernah melihat PDF setengah jadi.
        $sementara = self::DIR . '/.tmp-' . Str::random(16);
        try {
            $disk->put($sementara, $bytes);
            if (! $disk->move($sementara, $path)) {
                throw new RuntimeException('Gagal menyimpan PDF.');
            }
        } finally {
            if ($disk->exists($sementara)) {
                $disk->delete($sementara);
            }
        }

        try {
            $this->remember($certificate, $path, $mulai);
        } catch (QueryException $e) {
            // Kode terpasang tetapi migrasi D2 belum jalan (SOP rilis: kode dulu, migrasi sesudah uji) sehingga kolom
            // pdf_* belum ada. Layani PDF yang baru dibuat; tanpa penunjuk, tiap permintaan membuatnya ulang
            // (perilaku lama) sampai migrasi dijalankan. Unduhan tidak boleh gagal karena ini.
            Log::warning('certificate.pdf.cache_pointer_failed', ['certificate_id' => $certificate->id, 'sqlstate' => $e->getCode()]);

            return $path;
        }

        // Ganti, bukan menumpuk: hapus berkas versi sebelumnya (hanya bila namanya berbentuk milik kita).
        if (is_string($lama) && $lama !== $path && preg_match('~^' . preg_quote(self::DIR, '~') . '/[0-9a-f]{32}-[0-9a-f]{16}\.pdf$~', $lama)) {
            $disk->delete($lama);
        }

        Log::info('certificate.pdf.generated', [
            'certificate_id' => $certificate->id,
            'bytes' => strlen($bytes),
            'ms' => (int) round((microtime(true) - $t0) * 1000),
        ]);

        return $path;
    }

    /** Query builder, bukan Eloquent: menyimpan penunjuk cache tidak boleh mengubah updated_at sertifikat. */
    protected function remember(Certificate $certificate, string $path, \DateTimeInterface $mulai): void
    {
        DB::table('certificates')->where('id', $certificate->id)->update([
            'pdf_path' => $path,
            'pdf_generated_at' => $mulai,
        ]);
    }

    /** Baca ulang kolom cache dari database (permintaan lain mungkin baru selesai). */
    private function reload(Certificate $certificate): Certificate
    {
        $fresh = Certificate::query()->find($certificate->id) ?? $certificate;
        $fresh->setRelation('user', $certificate->user);
        $fresh->setRelation('course', $certificate->course);

        return $fresh;
    }

    private function makeLock(Certificate $certificate): ?\Illuminate\Contracts\Cache\Lock
    {
        try {
            return Cache::lock('certpdf:' . $certificate->uuid, self::LOCK_TTL);
        } catch (Throwable $e) {
            // Driver cache tanpa dukungan kunci: tetap layani. Penulisan berkas atomik, jadi paling buruk PDF dibuat dua kali.
            Log::warning('certificate.pdf.lock_unavailable', ['error' => $e::class]);

            return null;
        }
    }

    private function acquire(\Illuminate\Contracts\Cache\Lock $lock): bool
    {
        try {
            return $lock->get();
        } catch (Throwable $e) {
            Log::warning('certificate.pdf.lock_unavailable', ['error' => $e::class]);

            return false;
        }
    }

    private function releaseQuietly(\Illuminate\Contracts\Cache\Lock $lock): void
    {
        try {
            $lock->release();
        } catch (Throwable) {
            // Kunci kedaluwarsa sendiri setelah LOCK_TTL detik.
        }
    }

    /** Hash isi templat dan gambar yang dirender ke PDF: mengganti gambar latar/tanda tangan membuat cache basi. */
    private static function assetHashes(): array
    {
        if (self::$assetHashes === null) {
            $berkas = [
                resource_path('views/livewire/certificate/show.blade.php'),
                public_path('img/bg-sertif.png'),
                public_path('img/trilogika.png'),
                public_path('img/lalpk-akre.png'),
                public_path('img/qr-3logika.png'),
                public_path('img/ttd.png'),
            ];
            self::$assetHashes = [];
            foreach ($berkas as $b) {
                self::$assetHashes[basename($b)] = is_file($b) ? (string) md5_file($b) : 'hilang';
            }
        }

        return self::$assetHashes;
    }
}
