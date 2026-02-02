<?php

namespace App\Livewire\Certificate;

use App\Models\Certificate;
use Livewire\Component;
use Livewire\Attributes\Layout;

#[Layout('layouts.symposium')]
class Validate extends Component
{
    public ?Certificate $certificate = null;
    public bool $isValid = false;
    public string $uuid = '';
    public string $searchQuery = '';
    public bool $hasSearched = false;
    public string $searchError = '';

    public function mount(string $uuid = '')
    {
        $this->uuid = $uuid;

        if (!empty($uuid)) {
            $this->searchCertificate($uuid);
        }
    }

    public function search()
    {
        $this->hasSearched = true;
        $this->searchError = '';

        $query = trim($this->searchQuery);

        if (empty($query)) {
            $this->searchError = 'Silakan masukkan Cert ID atau Nomor Sertifikat';
            $this->certificate = null;
            $this->isValid = false;
            return;
        }

        $this->searchCertificate($query);
    }

    protected function searchCertificate(string $query)
    {
        $this->certificate = Certificate::where(function ($q) use ($query) {
            $q->where('uuid', $query)
                ->orWhere('certificate_code', $query);
        })
            ->where('status', 'published')
            ->with(['user', 'course'])
            ->first();

        $this->isValid = $this->certificate !== null;
        $this->hasSearched = true;

        if (!$this->isValid) {
            $this->searchError = 'Sertifikat tidak ditemukan. Pastikan ID atau nomor sertifikat benar.';
        }
    }

    public function getShareUrl(): string
    {
        if ($this->certificate) {
            return route('certificate.validate', $this->certificate->uuid);
        }
        return '';
    }

    public function render()
    {
        return view('livewire.certificate.validate');
    }
}
