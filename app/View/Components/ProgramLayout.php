<?php

namespace App\View\Components;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Paket E: kerangka halaman program dan checkout Desain D (navbar ringkas, footer ringkas, tanpa Livewire/Alpine,
 * tanpa tombol WhatsApp mengambang). Memakai <x-program-layout title="..." description="..." canonical="...">.
 */
class ProgramLayout extends Component
{
    public function __construct(
        public ?string $title = null,
        public ?string $description = null,
        public ?string $canonical = null,
        public bool $noindex = false,
        public bool $withFooter = true,
        // Checkout Desain D: angka 1-3 mengganti navbar dengan header langkah ("Data diri - Pembayaran - Mulai belajar").
        public ?int $step = null,
        public ?string $backUrl = null,
    ) {}

    public function render(): View|Closure|string
    {
        return view('layouts.program');
    }
}
