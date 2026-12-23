<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\FmsOutbox as OutboxRow;
use App\Models\FmsTindakanAdmin;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSchema;
use App\Services\Fms\FmsOutboxTransitions;
use App\Services\Fms\FmsOutboxWriteException;
use App\Services\Fms\FmsOutboxWriter;
use App\Services\Fms\FmsReasonToken;
use App\Services\Fms\FmsTargetHold;
use App\Services\Fms\FmsTargetHoldInfo;
use App\Services\Fms\PayloadCompleteness;
use App\Support\FmsConfig;
use App\Support\FmsNoteSanitizer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * L-7 (butir a dan b): rincian satu baris outbox FMS dan tindakan admin atasnya: Lepas ke antrean, Tutup tanpa kwitansi, Coba
 * lagi, dan Kirim ulang manual. Tombol hanya yang sah menurut FmsOutboxTransitions (kenyamanan tampilan); yang MENEGAKKAN adalah
 * FmsOutboxActions (layanan), karena klien Livewire dapat memanggil metode publik apa pun.
 *
 * Keamanan (pelajaran PR #49; middleware role:admin pada rute hanya berjalan saat halaman dimuat, bukan di /livewire/update):
 *  1. RequiresAdmin memeriksa peran admin di SETIAP permintaan Livewire (peran yang dicabut di tengah sesi atau snapshot yang
 *     dipegang pengguna lain ditolak 403), ditambah pemeriksaan ulang di awal tiap tindakan;
 *  2. id baris hanya dari properti #[Locked] outboxId yang diisi saat mount; metode tindakan TANPA parameter, jadi klien tidak
 *     dapat menyebut baris atau tindakan lain lewat argumen. Baris dicari ulang di database oleh layanan;
 *  3. status dibaca ulang dengan lockForUpdate di dalam transaksi DB oleh layanan; transisi tidak sah ditolak dengan pesan jelas
 *     tanpa efek samping (klik ganda, dua admin serentak, status yang berubah sesudah halaman dimuat);
 *  4. pesan hasil dan penanda juga #[Locked] (klien tidak dapat memalsukan hasil tindakan), semua keluaran di-escape;
 *  5. layanan sendiri memeriksa ulang aktor dari database dan mewajibkan catatan sah (5 sampai 500 karakter).
 *
 * Privasi: properti publik tidak memuat baris Eloquent ataupun payload (snapshot Livewire dikirim ke peramban). Baris dimuat di
 * render() dengan kolom eksplisit TANPA payload_json; ringkasan isi (kode produk, judul kursus, periode, nilai bersih per item)
 * dibaca dari payload hanya di render() dan tidak pernah memuat nama, email, nama perusahaan, atau NPWP pembeli.
 *
 * Tidak ada permintaan jaringan di sini: tindakan hanya mengubah status dan jadwal; yang mengirim tetap cron fms:send-outbox.
 *
 * L-7b: baris 'gagal' yang menjadi PENANDA penahanan target (FMS menolak kredensial; FmsTargetHold) menampilkan penjelasan dan, seperti
 * baris 'gagal' lain, tombol Coba lagi dan Tutup (Tutup dari 'gagal' sah sejak L-7b, keputusan pemilik 22 Des 2026). Keduanya melepas
 * penahanan; tidak ada metode publik baru (status penanda dibaca di render()).
 *
 * L-7c: sebab penahanan (kredensial ditolak atau URL target salah) tampil per sebab; Tutup dari 'gagal' yang sudah dicoba lebih dari sekali
 * menampilkan peringatan "periksa Admin FMS dulu"; riwayat memuat baris pelepasan otomatis (aktor "Sistem (otomatis)"). Semuanya variabel
 * render(): tidak ada metode atau properti publik baru.
 */
class FmsOutboxDetail extends Component
{
    use RequiresAdmin;

    /** id baris outbox; diisi sekali saat mount dan tidak dapat diubah klien. */
    #[Locked]
    public int $outboxId = 0;

    /** Catatan wajib tindakan (input admin). Tidak boleh memuat nama, email, atau NPWP pembeli; email dan NPWP disamarkan layanan. */
    public string $catatan = '';

    /** Persetujuan finance atas periode akses cadangan (tanggal bayar + 365 hari). Hanya berlaku bila baris memerlukannya. */
    public bool $setujuiPeriode = false;

    /** Pesan hasil tindakan terakhir (dari layanan), tanpa data pembeli. */
    #[Locked]
    public string $pesan = '';

    #[Locked]
    public bool $pesanOk = false;

    /** Kode hasil tindakan terakhir ('ok' atau kode penolakan layanan); menentukan tampilnya kotak persetujuan periode. */
    #[Locked]
    public string $pesanKode = '';

    /**
     * Sidik jari alasan baris yang DILIHAT admin (FmsReasonToken), diisi saat dimuat dan sesudah tiap tindakan. Dikirim
     * kembali ke layanan: bila alasan berubah sejak itu (mis. tanda D3 baru), Lepas dan Kirim ulang ditolak sampai halaman dibaca ulang.
     * Terkunci: klien tidak dapat menyetelnya.
     */
    #[Locked]
    public string $alasanToken = '';

    /** Kolom baris yang dimuat untuk halaman ini: eksplisit, TANPA payload_json. */
    private const COLUMNS = [
        'id', 'transaction_id', 'target', 'kind', 'dedupe_key', 'status', 'alasan_kode', 'alasan_catatan', 'order_id',
        'gross_amount', 'attempts', 'next_attempt_at', 'last_attempt_at', 'locked_until', 'last_http_status', 'last_reason',
        'last_error', 'receipt_number', 'sent_at', 'created_at',
    ];

    private const L7_COLUMNS = [
        'percobaan_manual', 'dilepas_at', 'alasan_disetujui', 'ditutup_at', 'ditandai_setelah_kirim_at',
        'ditandai_setelah_kirim_catatan', 'catatan_backfill', 'pii_purged_at', 'finance_notified_at',
    ];

    /** Kolom L-7b: sidik jari konfigurasi (hanya dipakai membandingkan dengan konfigurasi sekarang; tidak pernah ditampilkan). */
    private const L7B_COLUMNS = ['sidik_kredensial'];

    /** Riwayat yang ditampilkan: yang terbaru, sebanyak ini. */
    private const HISTORY_LIMIT = 50;

    public function mount(int|string $outbox): void
    {
        $id = ctype_digit((string) $outbox) && strlen((string) $outbox) <= 18 ? (int) $outbox : 0;

        // Tabel belum ada: render() menampilkan petunjuk migrasi, bukan galat. Selain itu id harus ada (404).
        if (FmsOutboxWriter::tableExists()) {
            abort_if($id < 1 || OutboxRow::query()->whereKey($id)->value('id') === null, 404);
        }

        $this->outboxId = $id;
        $this->alasanToken = $this->currentToken();
    }

    /** Sidik jari alasan baris saat ini (kosong bila tabel belum ada atau baris tidak ada). Hanya kolom yang dibutuhkan, tanpa payload. */
    private function currentToken(): string
    {
        if (! FmsOutboxWriter::tableExists() || $this->outboxId < 1) {
            return '';
        }

        $row = OutboxRow::query()
            ->select(['id', 'transaction_id', 'status', 'alasan_kode', 'alasan_catatan', 'gross_amount'])
            ->whereKey($this->outboxId)
            ->first();

        return $row === null ? '' : app(FmsReasonToken::class)->for($row);
    }

    // -------------------------------------------------------------------------------------------------------- tindakan

    /** Lepas ke antrean: perlu_ditinjau -> menunggu (alasan keadaan, bukan jawaban FMS). */
    public function lepas(): void
    {
        $this->jalankan(FmsTindakanAdmin::AKSI_LEPAS);
    }

    /** Tutup tanpa kwitansi: perlu_ditinjau atau gagal (L-7b) -> ditutup (final). */
    public function tutup(): void
    {
        $this->jalankan(FmsTindakanAdmin::AKSI_TUTUP);
    }

    /** Coba lagi: gagal -> menunggu. */
    public function cobaLagi(): void
    {
        $this->jalankan(FmsTindakanAdmin::AKSI_COBA_LAGI);
    }

    /** Kirim ulang manual sesudah penolakan FMS: perlu_ditinjau -> menunggu dengan kunci Idempotency baru. */
    public function kirimUlang(): void
    {
        $this->jalankan(FmsTindakanAdmin::AKSI_KIRIM_ULANG);
    }

    private function jalankan(string $aksi): void
    {
        // Pemeriksaan ulang di awal TIAP tindakan (selain hook boot RequiresAdmin dan pemeriksaan layanan): admin yang perannya
        // dicabut di tengah sesi, atau pengguna lain yang memegang snapshot, ditolak sebelum validasi dan sebelum menyentuh data.
        $actor = auth()->user();
        abort_unless($actor !== null && $actor->hasRole('admin'), 403);

        $this->pesan = '';
        $this->pesanOk = false;
        $this->pesanKode = '';

        $this->validate(
            ['catatan' => 'required|string|min:'.FmsNoteSanitizer::MIN_LENGTH.'|max:'.FmsNoteSanitizer::MAX_LENGTH],
            [
                'catatan.required' => 'Catatan wajib diisi (minimal '.FmsNoteSanitizer::MIN_LENGTH.' karakter).',
                'catatan.min' => 'Catatan wajib diisi (minimal '.FmsNoteSanitizer::MIN_LENGTH.' karakter).',
                'catatan.max' => 'Catatan maksimal '.FmsNoteSanitizer::MAX_LENGTH.' karakter.',
            ],
        );

        try {
            // Id SELALU properti terkunci, bukan argumen: klien tidak dapat menyebut baris lain.
            $result = app(FmsOutboxActions::class)->perform($aksi, $this->outboxId, $actor, $this->catatan, $this->setujuiPeriode, $this->alasanToken === '' ? null : $this->alasanToken);
        } catch (AuthorizationException) {
            abort(403);
        } catch (\Throwable $e) {
            if (! FmsOutboxWriteException::isDatabaseFailure($e)) {
                throw $e;
            }

            // Galat database: transaksi layanan sudah dibatalkan seluruhnya. Hanya id, tindakan, dan kelas galat yang dicatat
            // (tanpa catatan admin, SQL, atau isi payload).
            Log::warning('fms.action_failed', ['outbox_id' => $this->outboxId, 'aksi' => $aksi, 'exception' => $e::class]);
            $this->pesan = 'Gagal menyimpan; coba lagi.';
            $this->pesanKode = 'galat_database';

            return;
        }

        $this->pesan = $result->message;
        $this->pesanOk = $result->ok;
        $this->pesanKode = $result->code;
        // Halaman dirender ulang segera sesudah ini dengan keadaan terbaru: yang dilihat admin sekarang itulah yang disetujui pada klik berikutnya.
        $this->alasanToken = $this->currentToken();

        if ($result->ok) {
            // Berhasil: formulir dikosongkan supaya klik berikutnya tidak membawa catatan lama. Yang ditolak dibiarkan terisi.
            $this->catatan = '';
            $this->setujuiPeriode = false;
        } elseif (in_array($result->code, [FmsNoteSanitizer::EMPTY, FmsNoteSanitizer::TOO_LONG], true)) {
            // Catatan yang sah menurut Livewire tetapi tidak sah sesudah dibersihkan layanan (mis. hanya spasi atau hanya email).
            $this->addError('catatan', $result->message);
        }
    }

    // ---------------------------------------------------------------------------------------------------------- tampilan

    #[Layout('layouts.admin')]
    public function render()
    {
        if (! FmsOutboxWriter::tableExists()) {
            return view('livewire.admin.fms-outbox-detail', ['tableMissing' => true]);
        }

        $hasL7 = FmsOutboxSchema::hasL7();
        $hasL7b = FmsOutboxSchema::hasL7b();

        $row = OutboxRow::query()
            ->select(array_merge(self::COLUMNS, $hasL7 ? self::L7_COLUMNS : [], $hasL7b ? self::L7B_COLUMNS : []))
            ->with('transaction:id,code')
            ->whereKey($this->outboxId)
            ->first();

        // Baris dihapus sesudah halaman dimuat: sama seperti id yang tidak ada.
        abort_if($row === null, 404);

        $holdState = $hasL7b ? FmsTargetHold::markerState($row) : null;

        return view('livewire.admin.fms-outbox-detail', [
            'tableMissing' => false,
            'hasL7' => $hasL7,
            'row' => $row,
            // Tombol hanya untuk kenyamanan; penegakan di layanan. Tanpa migrasi L-7 tidak ada tindakan sama sekali.
            'actions' => $hasL7 ? FmsOutboxTransitions::actionsFor($row) : [],
            'labels' => FmsTindakanAdmin::LABEL,
            'idempotencyKey' => $row->idempotencyKey(),
            'nextManualKey' => 'lms-tx:'.$row->transaction_id.':r'.((int) $row->getAttribute('percobaan_manual') + 1),
            'summary' => $this->summary($row),
            'noActionReason' => $this->noActionReason($row, $hasL7),
            'needsPeriodApproval' => $hasL7 && $this->needsPeriodApproval($row),
            'history' => $hasL7 ? $this->history() : collect(),
            'syncEnabled' => FmsConfig::syncEnabled(),
            // L-7b: 'aktif' (baris ini penanda penahanan target), 'basi' (kredensial sudah berubah), atau null.
            'holdState' => $holdState,
            // L-7b: baris menunggu atau gagal BIASA di target yang sedang ditahan (tidak dikirim sampai penahanan lepas), atau null.
            'targetHold' => $holdState === null ? $this->targetHoldFor($row, $hasL7b) : null,
            // L-7b: jumlah penanda aktif LAIN pada target dan sidik yang sama (Coba lagi mengembalikan semuanya sekaligus).
            'otherMarkers' => $holdState === 'aktif' ? $this->otherMarkers($row) : 0,
            // L-7c: sebab penahanan baris penanda ('kredensial' atau 'url', dari last_http_status); null bila baris ini bukan penanda.
            'holdCause' => $holdState === null ? null : FmsTargetHold::causeOf($row),
            // L-7c: kalimat tetap bila target punya penanda aktif dengan sebab berbeda (kredensial dan URL); kosong selain itu.
            'holdMixedNote' => $holdState === 'aktif' ? ((FmsTargetHold::activeFor([(string) $row->target])[(string) $row->target] ?? null)?->mixedNote() ?? '') : '',
            // L-7c (catatan audit #55): peringatan "periksa Admin FMS dulu" pada Tutup dari 'gagal' bila sudah dicoba lebih dari sekali: salah satu
            // percobaan sebelumnya mungkin timeout atau 5xx padahal FMS sudah membuat kwitansi. Hanya tampilan; layanan tidak menuntut konfirmasi.
            'closeWarning' => $this->closeWarning($row),
            // Umur retensi yang BERLAKU (bukan angka 90 yang dikunci): nilai pengaturan yang sah, atau bawaan.
            'retentionDays' => FmsConfig::retentionDays(),
        ]);
    }

    /**
     * L-7c: perlu peringatan "periksa Admin FMS dulu, kwitansi mungkin sudah terbit" sebelum Tutup? Ya untuk baris penjualan 'gagal' yang
     * attempts-nya lebih dari 1. Status HTTP, kode, dan galat percobaan sebelumnya tertimpa tiap percobaan, jadi satu-satunya jejak yang
     * tersisa adalah jumlah percobaan; peringatan yang kelewat sering tidak berbahaya, yang kurang berbahaya (U-55).
     */
    private function closeWarning(OutboxRow $row): bool
    {
        return $row->isSale() && $row->status === OutboxRow::STATUS_FAILED && (int) $row->attempts > 1;
    }

    /** L-7b (R-02): keadaan penahanan target sebuah baris penjualan yang masih bisa dikirim (menunggu atau gagal) tetapi bukan penanda aktif. */
    private function targetHoldFor(OutboxRow $row, bool $hasL7b): ?FmsTargetHoldInfo
    {
        if (! $hasL7b || ! $row->isSale() || ! in_array($row->status, [OutboxRow::STATUS_PENDING, OutboxRow::STATUS_FAILED], true)) {
            return null;
        }

        return FmsTargetHold::activeFor([(string) $row->target])[(string) $row->target] ?? null;
    }

    /** L-7b (R3): berapa penanda aktif lain pada target dan sidik yang sama dengan baris penanda ini. */
    private function otherMarkers(OutboxRow $row): int
    {
        $fingerprint = (string) $row->getAttribute(FmsOutboxSchema::FINGERPRINT_COLUMN);

        return $fingerprint === '' ? 0 : count(array_diff(FmsTargetHold::activeMarkerIds((string) $row->target, $fingerprint), [(int) $row->getKey()]));
    }

    /** Mengapa tidak ada tombol untuk baris ini (hanya untuk teks bantuan; penegakan sebenarnya di layanan). */
    private function noActionReason(OutboxRow $row, bool $hasL7): string
    {
        if (! $hasL7) {
            return 'Migrasi L-7 belum dijalankan; tindakan dinonaktifkan.';
        }

        if ($row->isPurged()) {
            return 'Baris sudah dibersihkan (K-U2) dan final.';
        }

        if ($row->locked_until !== null && $row->locked_until->greaterThanOrEqualTo(now())) {
            return 'Baris sedang dikirim; muat ulang halaman beberapa menit lagi.';
        }

        return match ($row->status) {
            OutboxRow::STATUS_PENDING => 'Baris sudah dalam antrean; cron pengiriman akan mengirimnya.',
            OutboxRow::STATUS_SENT => 'Baris sudah terkirim ke FMS dan final; tidak ada tindakan.',
            OutboxRow::STATUS_CLOSED => 'Baris sudah ditutup tanpa kwitansi dan final; tidak ada tindakan.',
            default => 'Tidak ada tindakan yang berlaku untuk baris ini.',
        };
    }

    /** Kotak persetujuan periode hanya bila baris membawa ACCESS_PERIOD_MISSING, atau sesudah layanan memintanya. */
    private function needsPeriodApproval(OutboxRow $row): bool
    {
        return $row->carriesFallbackPeriod() || $this->pesanKode === 'perlu_persetujuan_periode';
    }

    /**
     * Ringkasan isi payload TANPA data pembeli: hanya paid_at dan item (kode produk, judul kursus, periode akses, nilai bersih),
     * ditambah penyebab payload belum lengkap. Nama, email, nama perusahaan, NPWP, dan sisa payload tidak pernah dibawa keluar
     * dari metode ini. Hasilnya variabel lokal render(), bukan properti komponen. $main = baris utama yang sudah dimuat render()
     * (status dan pii_purged_at); kueri payload sengaja tetap hanya kolom payload.
     *
     * @return array{paid_at: ?string, items: list<array{product_code: string, title: string, access_start: string, access_end: string, net_amount: ?int}>, problems: list<string>, purged: bool, final: bool}|null
     */
    private function summary(OutboxRow $main): ?array
    {
        $row = OutboxRow::query()
            ->select(['id', 'transaction_id', 'order_id', 'gross_amount', 'payload_json', 'payload_sha256'])
            ->whereKey($this->outboxId)
            ->first();

        if ($row === null) {
            return null;
        }

        // Baris yang sudah dibersihkan K-U2 sengaja tidak lagi cocok dengan payload_sha256 (hash dipertahankan sebagai bukti byte asal):
        // itu bukan kerusakan dan tidak dilaporkan sebagai payload belum lengkap. Pemeriksaan lain (kode produk, periode, jumlah) tetap.
        $purged = $main->isPurged();
        $problems = PayloadCompleteness::problems($row, checkHash: ! $purged);
        $final = $purged || $main->isFinal();
        $payload = json_decode((string) $row->payload_json, true);

        if (! is_array($payload)) {
            return ['paid_at' => null, 'items' => [], 'problems' => $problems, 'purged' => $purged, 'final' => $final];
        }

        $items = [];

        foreach (array_slice(array_values(is_array($payload['items'] ?? null) ? $payload['items'] : []), 0, 50) as $item) {
            $item = is_array($item) ? $item : [];
            $items[] = [
                'product_code' => $this->plain($item['product_code'] ?? null),
                'title' => $this->plain($item['title'] ?? null, 200),
                'access_start' => $this->plain($item['access_start'] ?? null),
                'access_end' => $this->plain($item['access_end'] ?? null),
                'net_amount' => is_int($item['net_amount'] ?? null) ? $item['net_amount'] : null,
            ];
        }

        return ['paid_at' => $this->plain($payload['paid_at'] ?? null) ?: null, 'items' => $items, 'problems' => $problems, 'purged' => $purged, 'final' => $final];
    }

    private function plain(mixed $value, int $limit = 100): string
    {
        return is_scalar($value) ? mb_substr((string) $value, 0, $limit) : '';
    }

    /**
     * Riwayat tindakan (terbaru dulu) dengan nama admin dari users.name lewat join dan kolom eksplisit. Catatan sudah dibersihkan
     * layanan (email dan NPWP disamarkan). Tanpa data pembeli.
     */
    private function history()
    {
        return FmsTindakanAdmin::query()
            ->leftJoin('users', 'users.id', '=', 'fms_tindakan_admin.user_id')
            ->where('fms_tindakan_admin.outbox_id', $this->outboxId)
            ->orderByDesc('fms_tindakan_admin.id')
            ->limit(self::HISTORY_LIMIT)
            ->get([
                'fms_tindakan_admin.id', 'fms_tindakan_admin.aksi', 'fms_tindakan_admin.dari_status', 'fms_tindakan_admin.ke_status',
                'fms_tindakan_admin.alasan_sebelum', 'fms_tindakan_admin.catatan', 'fms_tindakan_admin.kunci_idempotensi',
                'fms_tindakan_admin.percobaan_manual', 'fms_tindakan_admin.persetujuan_periode', 'fms_tindakan_admin.created_at',
                'fms_tindakan_admin.user_id', 'users.name as admin_name',
            ]);
    }
}
