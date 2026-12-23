<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\FmsOutbox as OutboxRow;
use App\Services\Fms\FmsClient;
use App\Services\Fms\FmsOutboxSchema;
use App\Services\Fms\FmsOutboxWriter;
use App\Services\Fms\FmsTargetHold;
use App\Services\Fms\FmsTargetHoldInfo;
use App\Support\FmsConfig;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * L-1: halaman admin outbox penjualan LMS ke FMS (hanya baca). Menampilkan hitungan per status dan per target, keadaan
 * pengiriman (saklar, target, kredensial), serta daftar baris beserta alasan, nominal, order_id, percobaan, jadwal berikut, dan
 * galat terakhir. Entri tinjauan internal (A1-b, pembayaran ganda yang datang sesudah penjualan terkirim) tampil di daftar yang
 * sama dengan penanda "Tidak dikirim".
 *
 * Tanpa data pribadi pembeli: daftar hanya memuat kode transaksi dan kolom outbox TANPA payload_json (payload memuat nama dan email).
 *
 * L-7: daftar TETAP hanya baca (tanpa tombol, form, atau metode publik tindakan; dijaga FmsOutboxAdminPageTest). Tindakan admin
 * (Lepas ke antrean, Tutup tanpa kwitansi, Coba lagi, Kirim ulang manual) ada di halaman rincian per baris (FmsOutboxDetail),
 * yang dicapai lewat tautan "Rincian". Daftar hanya menambah tampilan baca: status 'ditutup', lencana (ditandai D3 sesudah
 * terkirim, dilepas, kirim ulang manual r<n>, dibersihkan K-U2, catatan backfill), dan tautan Rincian. Hanya admin (RequiresAdmin
 * dicek di tiap request Livewire).
 *
 * L-7b (L7-1): target yang DITAHAN karena FMS menolak kredensialnya (FmsTargetHold) tampil sebagai status "Ditahan" per target dan
 * banner merah dengan tautan biasa ke baris penanda (tanpa tombol; tindakan tetap di halaman Rincian). Penahanan tidak dihitung
 * sebagai "cron mati" pada banner keterlambatan. Hanya metode privat yang ditambahkan: daftar metode publik komponen ini dikunci tes.
 *
 * L-7c (U-38): penahanan karena URL target salah (FMS menjawab 404, 405, atau 3xx) tampil dengan sebabnya (data-hold-cause) dan teks tetap
 * buatan LMS, terpisah dari sebab kredensial; tetap tanpa tombol dan tanpa metode publik baru.
 */
class FmsOutbox extends Component
{
    use RequiresAdmin;
    use WithPagination;

    /** Baris menunggu yang lewat jadwal selama ini dianggap tanda cron fms:send-outbox tidak berjalan. */
    public const OVERDUE_MINUTES = 15;

    public string $statusFilter = '';

    public string $targetFilter = '';

    public string $reasonFilter = '';

    public string $search = '';

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedTargetFilter(): void
    {
        $this->resetPage();
    }

    public function updatedReasonFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Keadaan pengiriman tiap target yang barisnya dibuat (hanya nama dan keadaan; tidak pernah URL, Key ID, atau rahasia).
     *
     * @param  array<string, FmsTargetHoldInfo>  $holds  target yang ditahan (L-7b)
     * @return list<array{name: string, state: string, tone: string}>
     */
    private function targetStates(array $holds): array
    {
        $states = [];

        foreach (FmsConfig::targets() as $target) {
            if (! FmsConfig::syncEnabled()) {
                $states[] = ['name' => $target, 'state' => 'Hanya terkumpul: pengiriman mati', 'tone' => 'gray'];
            } elseif (! in_array($target, FmsConfig::sendTargets(), true)) {
                $states[] = ['name' => $target, 'state' => 'Hanya terkumpul: bukan target kirim (mode bayangan)', 'tone' => 'gray'];
            } elseif (($problem = FmsClient::problem($target)) !== null) {
                $states[] = ['name' => $target, 'state' => 'Tidak dikirimi: '.$problem, 'tone' => 'amber'];
            } elseif (isset($holds[$target])) {
                $states[] = ['name' => $target, 'state' => $this->holdText($holds[$target]), 'tone' => 'red'];
            } else {
                $states[] = ['name' => $target, 'state' => 'Dikirimi', 'tone' => 'emerald'];
            }
        }

        return $states;
    }

    /** Teks status "Ditahan" satu target (L-7b): hanya status HTTP, kode FMS yang sudah disaring, waktu, dan jumlah baris. */
    private function holdText(FmsTargetHoldInfo $hold): string
    {
        $since = $hold->since === null ? 'waktu tidak tercatat' : $hold->since->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i').' WIB';

        // L-7c: teks per sebab, buatan LMS sendiri. Kalimat sebab kredensial tidak berubah satu byte dari L-7b.
        $text = $hold->cause === FmsTargetHold::CAUSE_URL
            ? sprintf(
                'Ditahan: URL target tidak ditemukan atau ditolak FMS (%s), penolakan terakhir %s. %s baris menunggu tidak dikirim. Periksa URL target di .env: lepas otomatis saat URL, Key ID, atau rahasia di .env berubah; atau buka baris penanda dan pilih Coba lagi.',
                $hold->describe(), $since, number_format($hold->pending, 0, ',', '.')
            )
            : sprintf(
                'Ditahan: FMS menolak kredensial (%s), penolakan terakhir %s. %s baris menunggu tidak dikirim. Lepas otomatis saat URL, Key ID, atau rahasia di .env berubah; atau buka baris penanda dan pilih Coba lagi.',
                $hold->describe(), $since, number_format($hold->pending, 0, ',', '.')
            );

        return $hold->mixedCauses() ? $text.' '.$hold->mixedNote() : $text;
    }

    /**
     * Kolom daftar L-7 (lencana). Hanya dipilih bila migrasi L-7 sudah dijalankan: kode bisa terpasang sebelum `php artisan migrate`.
     *
     * @var list<string>
     */
    private const L7_COLUMNS = [
        'percobaan_manual', 'dilepas_at', 'ditutup_at', 'ditandai_setelah_kirim_at', 'ditandai_setelah_kirim_catatan',
        'catatan_backfill', 'pii_purged_at',
    ];

    /** Daftar baris tanpa payload_json (data pembeli) dengan filter yang sudah divalidasi. */
    private function rows(bool $hasL7)
    {
        $columns = [
            'id', 'transaction_id', 'target', 'kind', 'dedupe_key', 'status', 'alasan_kode', 'alasan_catatan', 'order_id',
            'gross_amount', 'attempts', 'next_attempt_at', 'last_attempt_at', 'last_http_status', 'last_reason', 'last_error',
            'receipt_number', 'sent_at', 'created_at',
        ];

        $query = OutboxRow::query()
            ->select($hasL7 ? array_merge($columns, self::L7_COLUMNS) : $columns)
            ->with('transaction:id,code')
            ->orderByDesc('id');

        // Semua status termasuk 'ditutup' (L-7); nilai yang tidak dikenal tetap diabaikan.
        if (in_array($this->statusFilter, OutboxRow::ALL_STATUSES, true)) {
            $query->where('status', $this->statusFilter);
        }

        if ($this->targetFilter !== '' && strlen($this->targetFilter) <= 20) {
            $query->where('target', $this->targetFilter);
        }

        if (in_array($this->reasonFilter, OutboxRow::knownReasons(), true)) {
            $query->where('alasan_kode', $this->reasonFilter);
        }

        $search = trim($this->search);

        if ($search !== '') {
            $like = '%'.addcslashes(mb_substr($search, 0, 100), '\\%_').'%';
            $query->where(fn ($q) => $q
                ->where('order_id', 'like', $like)
                ->orWhereIn('transaction_id', \App\Models\Transaction::query()->where('code', 'like', $like)->select('id')));
        }

        return $query->paginate(20);
    }

    #[Layout('layouts.admin')]
    public function render()
    {
        if (! FmsOutboxWriter::tableExists()) {
            return view('livewire.admin.fms-outbox', ['tableMissing' => true]);
        }

        // [status][target] => jumlah
        $matrix = [];
        foreach (OutboxRow::query()->selectRaw('status, target, count(*) as total')->groupBy('status', 'target')->get() as $row) {
            $matrix[$row->status][$row->target] = (int) $row->total;
        }

        $targets = collect(FmsConfig::targets())
            ->merge(OutboxRow::query()->where('target', '!=', OutboxRow::TARGET_REVIEW)->distinct()->pluck('target'))
            ->unique()->values()->all();

        // L-7: kolom dan tabel riwayat tersedia? Bila belum (kode terpasang sebelum migrate), daftar tetap tampil dengan kolom lama.
        $hasL7 = FmsOutboxSchema::hasL7();

        $sendable = array_values(array_filter(FmsConfig::sendTargets(), fn (string $target) => FmsClient::problem($target) === null));

        // L-7b: target yang ditahan karena kredensialnya ditolak FMS. Tanpa migrasi L-7b (kolom sidik belum ada) tidak ada penahanan.
        $holds = FmsOutboxSchema::hasL7b() ? FmsTargetHold::activeFor($sendable) : [];

        // Baris target yang ditahan sengaja tidak dikirim: itu bukan tanda cron mati, jadi tidak ikut menyalakan banner keterlambatan.
        $due = array_values(array_diff($sendable, array_keys($holds)));
        $overdue = FmsConfig::syncEnabled() && $due !== []
            ? OutboxRow::sales()->withStatus(OutboxRow::STATUS_PENDING)->whereIn('target', $due)
                ->where('next_attempt_at', '<', now()->subMinutes(self::OVERDUE_MINUTES))->count()
            : 0;

        return view('livewire.admin.fms-outbox', [
            'tableMissing' => false,
            'hasL7' => $hasL7,
            'rows' => $this->rows($hasL7),
            'matrix' => $matrix,
            'targets' => $targets,
            'statuses' => OutboxRow::ALL_STATUSES,
            'reasons' => OutboxRow::knownReasons(),
            'syncEnabled' => FmsConfig::syncEnabled(),
            'targetStates' => $this->targetStates($holds),
            'holds' => $holds,
            'overdue' => $overdue,
            'overdueMinutes' => self::OVERDUE_MINUTES,
            'lastAttemptAt' => OutboxRow::query()->max('last_attempt_at'),
            'reviewTarget' => OutboxRow::TARGET_REVIEW,
        ]);
    }
}
