<?php

namespace App\Livewire\Admin;

use App\Models\PromoCode;
use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class PromoCodeManager extends Component
{
    use WithPagination;

    // Search & Filter
    public $search = '';
    public $statusFilter = '';

    // Form
    public $promoId;
    public $code = '';
    public $name = '';
    public $value = '';
    public $is_percentage = true;
    public $is_active = true;
    public $start_date = '';
    public $end_date = '';
    public $max_uses = '';
    public $min_purchase_amount = '';

    // Modal
    public $isOpen = false;

    protected $rules = [
        'code' => 'required|min:3|max:50',
        'name' => 'required|min:3|max:255',
        'value' => 'required|numeric|min:0.01',
        'is_percentage' => 'boolean',
        'is_active' => 'boolean',
        'start_date' => 'nullable|date',
        'end_date' => 'nullable|date|after_or_equal:start_date',
        'max_uses' => 'nullable|integer|min:1',
        'min_purchase_amount' => 'nullable|numeric|min:0',
    ];

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedStatusFilter()
    {
        $this->resetPage();
    }

    public function create()
    {
        $this->resetInputFields();
        $this->openModal();
    }

    public function openModal()
    {
        $this->isOpen = true;
        $this->resetValidation();
    }

    public function closeModal()
    {
        $this->isOpen = false;
    }

    public function generateCode()
    {
        $this->code = strtoupper(Str::random(8));
    }

    private function resetInputFields()
    {
        $this->promoId = null;
        $this->code = '';
        $this->name = '';
        $this->value = '';
        $this->is_percentage = true;
        $this->is_active = true;
        $this->start_date = '';
        $this->end_date = '';
        $this->max_uses = '';
        $this->min_purchase_amount = '';
    }

    public function store()
    {
        $rules = $this->rules;
        if ($this->promoId) {
            $rules['code'] = 'required|min:3|max:50|unique:promo_codes,code,' . $this->promoId;
        } else {
            $rules['code'] = 'required|min:3|max:50|unique:promo_codes,code';
        }

        // Validate percentage max 100
        if ($this->is_percentage && $this->value > 100) {
            $this->addError('value', 'Persentase tidak boleh lebih dari 100%.');
            return;
        }

        $this->validate($rules);

        $data = [
            'code' => strtoupper($this->code),
            'name' => $this->name,
            'value' => $this->value,
            'is_percentage' => $this->is_percentage,
            'is_active' => $this->is_active,
            'start_date' => $this->start_date ?: null,
            'end_date' => $this->end_date ?: null,
            'max_uses' => $this->max_uses ?: null,
            'min_purchase_amount' => $this->min_purchase_amount ?: null,
        ];

        if ($this->promoId) {
            PromoCode::find($this->promoId)->update($data);
            session()->flash('success', 'Kode promo berhasil diperbarui.');
        } else {
            $data['created_by'] = Auth::id();
            PromoCode::create($data);
            session()->flash('success', 'Kode promo berhasil dibuat.');
        }

        $this->closeModal();
        $this->resetInputFields();
    }

    public function edit($id)
    {
        $promo = PromoCode::findOrFail($id);
        $this->promoId = $id;
        $this->code = $promo->code;
        $this->name = $promo->name;
        $this->value = $promo->value;
        $this->is_percentage = $promo->is_percentage;
        $this->is_active = $promo->is_active;
        $this->start_date = $promo->start_date ? $promo->start_date->format('Y-m-d\TH:i') : '';
        $this->end_date = $promo->end_date ? $promo->end_date->format('Y-m-d\TH:i') : '';
        $this->max_uses = $promo->max_uses;
        $this->min_purchase_amount = $promo->min_purchase_amount;

        $this->openModal();
    }

    public function delete($id)
    {
        $promo = PromoCode::find($id);
        if ($promo) {
            $promo->delete();
            session()->flash('success', 'Kode promo berhasil dihapus.');
        }
    }

    public function toggleStatus($id)
    {
        $promo = PromoCode::find($id);
        if ($promo) {
            $promo->is_active = !$promo->is_active;
            $promo->save();
            session()->flash('success', 'Status kode promo berhasil diperbarui.');
        }
    }

    public function render()
    {
        $query = PromoCode::query();

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('code', 'like', '%' . $this->search . '%')
                  ->orWhere('name', 'like', '%' . $this->search . '%');
            });
        }

        if ($this->statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($this->statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        $promoCodes = $query->latest()->paginate(10);

        return view('livewire.admin.promo-code-manager', [
            'promoCodes' => $promoCodes,
        ])->layout('layouts.admin');
    }
}
