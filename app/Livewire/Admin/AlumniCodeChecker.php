<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\AlumniCode;
use App\Services\AlumniCodeService;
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
            'redeemed_by' => $row->redeemed_by,
        ] : ['found' => false, 'code' => AlumniCodeService::normalize($this->code)];
    }

    /**
     * Tandai dipakai. Yang ditukar adalah kode HASIL PEMERIKSAAN yang terkunci (`$result['code']`, diisi server oleh check()), BUKAN isian
     * `$code` yang masih bisa diedit (audit E13-2: admin yang mengetik kode lain setelah memeriksa bisa menukar kode yang berbeda dari yang
     * tampil). Hanya bila hasil pemeriksaan berstatus `valid`; status lain (dipakai, kedaluwarsa, tidak ditemukan) tidak pernah menukar.
     */
    public function redeem(): void
    {
        $this->validate([
            'reference' => ['required', 'string', 'min:3', 'max:120'],
        ], ['reference.required' => 'Isi referensi pesanan web utama.', 'reference.min' => 'Referensi minimal 3 karakter.']);

        $checked = $this->result;

        if (! is_array($checked) || ! ($checked['found'] ?? false) || ($checked['status'] ?? null) !== AlumniCode::STATUS_VALID) {
            session()->flash('error', 'Periksa dulu kode yang masih berlaku sebelum menandainya dipakai.');

            return;
        }

        $code = (string) $checked['code'];
        $outcome = app(AlumniCodeService::class)->redeem($code, $this->reference, 'admin:'.auth()->id());

        session()->flash($outcome['ok'] ? 'success' : 'error', match ($outcome['status']) {
            'redeemed' => $outcome['repeated'] ? "Kode {$code} sudah ditandai dipakai untuk referensi yang sama." : "Kode ditandai dipakai: {$code}.",
            'already_redeemed' => "Kode {$code} sudah dipakai untuk pesanan lain.",
            'expired' => "Kode {$code} sudah kedaluwarsa.",
            default => "Kode {$code} tidak ditemukan.",
        });

        // Tampilkan keadaan terbaru KODE YANG SAMA (bukan isian yang mungkin sudah diubah).
        $this->code = $code;
        $this->check();
    }

    #[Layout('layouts.admin')]
    public function render()
    {
        return view('livewire.admin.alumni-code-checker');
    }
}
