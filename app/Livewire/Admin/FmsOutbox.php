<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\FmsOutbox as OutboxRow;
use App\Services\Fms\FmsClient;
use App\Services\Fms\FmsOutboxWriter;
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
 * Tidak ada tombol lepas, tutup, atau kirim ulang: itu di luar lingkup v1. Hanya admin (RequiresAdmin dicek di tiap request Livewire).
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

    /** Nilai alasan yang dikenal LMS (filter dan tampilan): alasan internal, alasan dari FMS, dan FMS_REJECTED. */
    public static function knownReasons(): array
    {
        return array_values(array_unique(array_merge(OutboxRow::REASON_PRIORITY, OutboxRow::FMS_REASONS, [OutboxRow::REASON_FMS_REJECTED])));
    }

    /**
     * Keadaan pengiriman tiap target yang barisnya dibuat (hanya nama dan keadaan; tidak pernah URL, Key ID, atau rahasia).
     *
     * @return list<array{name: string, state: string, tone: string}>
     */
    private function targetStates(): array
    {
        $states = [];

        foreach (FmsConfig::targets() as $target) {
            if (! FmsConfig::syncEnabled()) {
                $states[] = ['name' => $target, 'state' => 'Hanya terkumpul: pengiriman mati', 'tone' => 'gray'];
            } elseif (! in_array($target, FmsConfig::sendTargets(), true)) {
                $states[] = ['name' => $target, 'state' => 'Hanya terkumpul: bukan target kirim (mode bayangan)', 'tone' => 'gray'];
            } elseif (($problem = FmsClient::problem($target)) !== null) {
                $states[] = ['name' => $target, 'state' => 'Tidak dikirimi: '.$problem, 'tone' => 'amber'];
            } else {
                $states[] = ['name' => $target, 'state' => 'Dikirimi', 'tone' => 'emerald'];
            }
        }

        return $states;
    }

    /** Daftar baris tanpa payload_json (data pembeli) dengan filter yang sudah divalidasi. */
    private function rows()
    {
        $query = OutboxRow::query()
            ->select([
                'id', 'transaction_id', 'target', 'kind', 'dedupe_key', 'status', 'alasan_kode', 'alasan_catatan', 'order_id',
                'gross_amount', 'attempts', 'next_attempt_at', 'last_attempt_at', 'last_http_status', 'last_reason', 'last_error',
                'receipt_number', 'sent_at', 'created_at',
            ])
            ->with('transaction:id,code')
            ->orderByDesc('id');

        if (in_array($this->statusFilter, OutboxRow::STATUSES, true)) {
            $query->where('status', $this->statusFilter);
        }

        if ($this->targetFilter !== '' && strlen($this->targetFilter) <= 20) {
            $query->where('target', $this->targetFilter);
        }

        if (in_array($this->reasonFilter, self::knownReasons(), true)) {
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

        $sendable = array_values(array_filter(FmsConfig::sendTargets(), fn (string $target) => FmsClient::problem($target) === null));
        $overdue = FmsConfig::syncEnabled() && $sendable !== []
            ? OutboxRow::sales()->withStatus(OutboxRow::STATUS_PENDING)->whereIn('target', $sendable)
                ->where('next_attempt_at', '<', now()->subMinutes(self::OVERDUE_MINUTES))->count()
            : 0;

        return view('livewire.admin.fms-outbox', [
            'tableMissing' => false,
            'rows' => $this->rows(),
            'matrix' => $matrix,
            'targets' => $targets,
            'statuses' => OutboxRow::STATUSES,
            'reasons' => self::knownReasons(),
            'syncEnabled' => FmsConfig::syncEnabled(),
            'targetStates' => $this->targetStates(),
            'overdue' => $overdue,
            'overdueMinutes' => self::OVERDUE_MINUTES,
            'lastAttemptAt' => OutboxRow::query()->max('last_attempt_at'),
            'reviewTarget' => OutboxRow::TARGET_REVIEW,
        ]);
    }
}
