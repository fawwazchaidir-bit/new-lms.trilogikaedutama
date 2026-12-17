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
 *    versi templat, hash berkas templat/gambar, dan LOCALE aplikasi (nama bulan pada tanggal terbit mengikutinya,
 *    mis. October/Oktober). 16 hex pertamanya dipakai sebagai bagian nama berkas, jadi tidak perlu kolom
 *    tambahan; ETag HTTP juga diturunkan dari sidik jari yang sama.
 *
 * Penyimpanan: disk 'local' (storage/app/private), tidak terjangkau web. Nama berkas
 * `certificate-pdf/<hmac(uuid)>-<sidik>.pdf` tidak memuat UUID/kode, hanya heksadesimal (tidak bisa menjadi
 * path traversal), dan kolom pdf_path hanya dipercaya bila sama persis dengan nama yang dihitung ulang.
 * Saat PDF dibuat ulang, berkas lama dihapus: satu berkas per sertifikat, tidak menumpuk (±266 kB per PDF,
 * terukur di sandbox, karena gambar latar dan logo ikut tertanam).
 *
 * Gagal-aman: cache hanyalah optimasi. Bila berkas tidak bisa ditulis (kuota cPanel, izin, disk penuh) PDF yang
 * sudah dirender tetap disajikan langsung (CertificatePdfResult::bytes) dan hanya peringatan yang dicatat. Begitu
 * pula bila driver cache tidak punya kunci, kunci rusak (galat), atau kolom pdf_* belum ada.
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

    /** Memo per instance (satu permintaan): berkas gambar tidak di-hash berulang kali dalam satu permintaan. */
    private ?array $assetHashes = null;

    public function __construct(private readonly CertificatePdfGenerator $generator) {}

    // ------------------------------------------------------------------ nama, sidik jari, validator

    public function fingerprint(Certificate $certificate): string
    {
        $certificate->loadMissing(['user:id,name', 'course:id,title']);

        $isi = [
            'versi' => static::TEMPLATE_VERSION,
            'templat' => $this->assetHashes(),
            'locale' => app()->getLocale(),
            'kode' => $certificate->certificate_code,
            'uuid' => $certificate->uuid,
            'predikat' => $certificate->grade,
            'terbit' => $certificate->issued_at?->toDateString(),
            'nama' => $certificate->user?->name,
            'judul' => $certificate->course?->title,
            'url' => CertificatePdfGenerator::validationUrl($certificate),
        ];

        // Paket E (E12): sertifikat berisi snapshot memakai templat 2 halaman. Kunci tambahan HANYA ditambahkan untuk mereka, jadi sidik
        // jari (dan PDF tersimpan) sertifikat lama tidak berubah sedikit pun.
        if ($certificate->hasContentSnapshot()) {
            $isi['elearning'] = [
                'templat' => is_file($berkas = resource_path('views/livewire/certificate/show-elearning.blade.php')) ? (string) md5_file($berkas) : 'hilang',
                'isi' => hash('sha256', json_encode($certificate->content_snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
                'skor' => $certificate->final_score,
            ];
        }

        return hash('sha256', json_encode($isi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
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
     * PDF yang sah untuk sertifikat; dibuat (sekali, dengan kunci) bila belum ada atau basi.
     *
     * @throws Throwable bila PDF gagal dibuat (merender). Gagal MENYIMPAN tidak melempar: byte dikembalikan langsung.
     */
    public function ensure(Certificate $certificate): CertificatePdfResult
    {
        $disk = Storage::disk('local');
        $fingerprint = $this->fingerprint($certificate);

        // Jalur cepat: tanpa kunci dan tanpa kueri tambahan.
        if ($path = $this->validPath($certificate, $fingerprint)) {
            return CertificatePdfResult::file($disk->path($path));
        }

        $lock = $this->makeLock($certificate);
        $held = false;

        try {
            for ($poll = 0; $lock !== null; $poll++) {
                $status = $this->acquire($lock);
                if ($status === true) {
                    $held = true;
                    break;
                }
                // Kunci ERROR (store rusak/tabel kunci hilang) bukan "dipegang orang lain": menunggu tidak akan
                // menolong, jadi langsung layani tanpa kunci (paling buruk PDF dibuat dua kali).
                // Kunci dipegang pembuat lain: tunggu sebentar; setelah batas tunggu, layani sendiri (bukan 500).
                if ($status === null || $poll >= self::WAIT_MAX_POLLS) {
                    break;
                }
                Sleep::for(self::WAIT_POLL_MS)->milliseconds();
                if ($path = $this->validPath($this->reload($certificate), $fingerprint)) {
                    return CertificatePdfResult::file($disk->path($path));
                }
            }

            // Periksa ulang di dalam kunci: pembuat sebelumnya mungkin sudah selesai.
            $fresh = $this->reload($certificate);
            if ($path = $this->validPath($fresh, $fingerprint)) {
                return CertificatePdfResult::file($disk->path($path));
            }

            return $this->generate($fresh, $fingerprint);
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

    private function generate(Certificate $certificate, string $fingerprint): CertificatePdfResult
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

        try {
            $this->store($disk, $path, $bytes);
        } catch (Throwable $e) {
            // Cache hanya optimasi: folder tidak bisa dibuat/ditulis (kuota, izin, disk penuh) tidak boleh membuat
            // sertifikat tidak bisa diunduh (sebelum D2 PDF tidak menyentuh disk sama sekali). Sajikan byte-nya.
            Log::warning('certificate.pdf.store_failed', ['certificate_id' => $certificate->id, 'exception' => $e::class]);

            return CertificatePdfResult::bytes($bytes);
        }

        try {
            $this->remember($certificate, $path, $mulai);
        } catch (QueryException $e) {
            // Kode terpasang tetapi migrasi D2 belum jalan (SOP rilis: kode dulu, migrasi sesudah uji) sehingga kolom
            // pdf_* belum ada. Layani PDF yang baru dibuat; tanpa penunjuk, tiap permintaan membuatnya ulang
            // (perilaku lama) sampai migrasi dijalankan. Unduhan tidak boleh gagal karena ini.
            Log::warning('certificate.pdf.cache_pointer_failed', ['certificate_id' => $certificate->id, 'sqlstate' => $e->getCode()]);

            return CertificatePdfResult::file($disk->path($path));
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

        return CertificatePdfResult::file($disk->path($path));
    }

    /**
     * Tulis ke berkas sementara lalu ganti nama: pembaca lain tidak pernah melihat PDF setengah jadi.
     *
     * @throws Throwable bila folder/berkas tidak bisa ditulis
     */
    private function store(\Illuminate\Contracts\Filesystem\Filesystem $disk, string $path, string $bytes): void
    {
        $sementara = self::DIR . '/.tmp-' . Str::random(16);
        try {
            if ($disk->put($sementara, $bytes) === false || ! $disk->move($sementara, $path)) {
                throw new RuntimeException('Gagal menyimpan PDF.');
            }
        } finally {
            try {
                if ($disk->exists($sementara)) {
                    $disk->delete($sementara);
                }
            } catch (Throwable) {
                // Pembersihan berkas sementara tidak boleh menutupi galat aslinya.
            }
        }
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

    /** true = kunci didapat; false = dipegang pembuat lain; null = kunci ERROR (dicatat satu kali, jangan menunggu). */
    private function acquire(\Illuminate\Contracts\Cache\Lock $lock): ?bool
    {
        try {
            return $lock->get();
        } catch (Throwable $e) {
            Log::warning('certificate.pdf.lock_unavailable', ['error' => $e::class]);

            return null;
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

    /** Berkas yang isinya ikut menentukan tampilan PDF (templat dan gambar). */
    protected function assetFiles(): array
    {
        return [
            resource_path('views/livewire/certificate/show.blade.php'),
            public_path('img/bg-sertif.png'),
            public_path('img/trilogika.png'),
            public_path('img/lalpk-akre.png'),
            public_path('img/qr-3logika.png'),
            public_path('img/ttd.png'),
        ];
    }

    /** Hash isi templat dan gambar yang dirender ke PDF: mengganti gambar latar/tanda tangan membuat cache basi. */
    private function assetHashes(): array
    {
        if ($this->assetHashes === null) {
            $this->assetHashes = [];
            foreach ($this->assetFiles() as $berkas) {
                $this->assetHashes[basename($berkas)] = is_file($berkas) ? (string) md5_file($berkas) : 'hilang';
            }
        }

        return $this->assetHashes;
    }
}
