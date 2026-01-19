<?php

namespace App\Livewire\Certificate;

use App\Models\Certificate;
use Livewire\Component;
use Livewire\Attributes\Layout;

#[Layout('layouts.blank')]
class Show extends Component
{
    public ?Certificate $certificate = null;
    public bool $isValid = false;

    public function mount(string $uuid)
    {
        $this->certificate = Certificate::where('uuid', $uuid)
            ->where('status', 'published')
            ->with(['user', 'course'])
            ->first();

        $this->isValid = $this->certificate !== null;
    }

    public function render()
    {
        return view('livewire.certificate.show');
    }
}
