<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\InhouseRequest;
use App\Services\InhouseRequestService;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Paket E (E8): daftar permintaan penawaran In-House untuk admin. Filter (status hubungi, rentang tanggal WIB, pencarian), tandai
 * sudah dihubungi, kirim ulang email ke sales bila belum terkirim, dan ekspor CSV. Hanya admin (berisi data pribadi).
 */
class InhouseRequestManager extends Component
{
    use RequiresAdmin;
    use WithPagination;

    public string $search = '';

    /** all | new (belum dihubungi) | contacted */
    public string $statusFilter = 'all';

    public string $dateFrom = '';

    public string $dateTo = '';

    public function updatedSearch(): void { $this->resetPage(); }

    public function updatedStatusFilter(): void { $this->resetPage(); }

    public function updatedDateFrom(): void { $this->resetPage(); }

    public function updatedDateTo(): void { $this->resetPage(); }

    public function markContacted(int $id): void
    {
        InhouseRequest::whereKey($id)->whereNull('contacted_at')->update(['contacted_at' => now()]);
    }

    public function unmarkContacted(int $id): void
    {
        InhouseRequest::whereKey($id)->update(['contacted_at' => null]);
    }

    /** Kirim ulang email ke sales untuk permintaan yang belum terkirim (SALES_EMAIL baru diisi, atau pengiriman sebelumnya gagal). */
    public function resend(int $id): void
    {
        $request = InhouseRequest::findOrFail($id);

        if ($request->sales_notified_at !== null) {
            session()->flash('info', 'Email permintaan ini sudah dikirim ke tim sales.');

            return;
        }

        if (app(InhouseRequestService::class)->recipient() === null) {
            session()->flash('error', 'SALES_EMAIL belum diisi di .env, jadi email belum bisa dikirim.');

            return;
        }

        app(InhouseRequestService::class)->notifySales($request)
            ? session()->flash('success', 'Email diantrekan ke tim sales.')
            : session()->flash('error', 'Email belum bisa diantrekan. Coba lagi nanti atau periksa log.');
    }

    private function filtered()
    {
        $query = InhouseRequest::query()->search($this->search)->createdBetweenDays($this->dateFrom ?: null, $this->dateTo ?: null);

        return match ($this->statusFilter) {
            'new' => $query->notContacted(),
            'contacted' => $query->contacted(),
            default => $query,
        };
    }

    #[Layout('layouts.admin')]
    public function render()
    {
        return view('livewire.admin.inhouse-request-manager', [
            'requests' => $this->filtered()->latest('id')->paginate(20),
            'stats' => [
                'total' => InhouseRequest::count(),
                'new' => InhouseRequest::notContacted()->count(),
                'unsent' => InhouseRequest::whereNull('sales_notified_at')->count(),
            ],
            'salesEmailConfigured' => app(InhouseRequestService::class)->recipient() !== null,
        ]);
    }
}
