<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\AlumniCode;
use App\Services\AlumniCodeService;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Paket E (E13): halaman admin "Cek kode alumni". Sampai checkout web utama memanggil API kode alumni, admin web utama/sales
 * memeriksa kode yang disebutkan calon peserta di sini dan menandainya dipakai (dengan referensi pesanan). Hanya admin; admin
 * boleh melihat pemilik kode (nama dan email), berbeda dengan API yang tidak pernah memuat data pribadi.
 */
class AlumniCodeChecker extends Component
{
    use RequiresAdmin;

    public string $code = '';
    public string $reference = '';

    /** @var array<string, mixed>|null hasil pemeriksaan terakhir (diisi server) */
    #[Locked]
    public ?array $result = null;

    public function check(): void
    {
        $this->validate(['code' => ['required', 'string', 'max:40']], ['code.required' => 'Masukkan kode alumni.']);

        $row = AlumniCode::with(['course:id,title', 'user:id,name,email'])->where('code', AlumniCodeService::normalize($this->code))->first();

        $this->result = $row ? [
            'found' => true,
            'code' => $row->code,
            'status' => $row->status(),
            'percent' => $row->percent,
            'program' => $row->course?->title,
            'expires_at' => $row->expires_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i').' WIB',
            'holder' => $row->user?->name,
            'holder_email' => $row->user?->email,
            'redeemed_at' => $row->redeemed_at?->copy()->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i').' WIB',
            'redeemed_ref' => $row->redeemed_ref,
        ] : ['found' => false, 'code' => AlumniCodeService::normalize($this->code)];
    }

    public function redeem(): void
    {
        $this->validate([
            'code' => ['required', 'string', 'max:40'],
            'reference' => ['required', 'string', 'min:3', 'max:120'],
        ], ['reference.required' => 'Isi referensi pesanan web utama.', 'reference.min' => 'Referensi minimal 3 karakter.']);

        $outcome = app(AlumniCodeService::class)->redeem($this->code, $this->reference);
        Log::info('Alumni code redeem via admin', ['admin_id' => auth()->id(), 'status' => $outcome['status']]);

        session()->flash($outcome['ok'] ? 'success' : 'error', match ($outcome['status']) {
            'redeemed' => $outcome['repeated'] ? 'Kode ini sudah ditandai dipakai untuk referensi yang sama.' : 'Kode ditandai dipakai.',
            'already_redeemed' => 'Kode sudah dipakai untuk pesanan lain.',
            'expired' => 'Kode sudah kedaluwarsa.',
            default => 'Kode tidak ditemukan.',
        });

        $this->check();
    }

    #[Layout('layouts.admin')]
    public function render()
    {
        return view('livewire.admin.alumni-code-checker');
    }
}
