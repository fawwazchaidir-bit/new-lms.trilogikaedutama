<?php

namespace App\Livewire\Admin;

use App\Models\PromoCode;
use App\Models\Course;
use App\Livewire\Admin\Concerns\RequiresAdmin;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PromoCodeManager extends Component
{
    use WithPagination, WithFileUploads;
    use RequiresAdmin;

    // Search & Filter
    public $search = '';
    public $statusFilter = '';

    public $promoId;
    public $code = '';
    public $name = '';
    public $description = '';
    public $terms_conditions = '';
    public $image;
    public $existingImage = '';
    public $value = '';
    public $is_percentage = true;
    public $is_active = true;
    public $start_date = '';
    public $end_date = '';
    public $max_uses = '';
    public $min_purchase_amount = '';
    public $selected_courses = [];

    // Modal
    public $isOpen = false;

    protected $rules = [
        'code' => 'required|min:3|max:50',
        'name' => 'required|min:3|max:255',
        'description' => 'nullable|string',
        'terms_conditions' => 'nullable|string',
        'image' => 'nullable|image|max:2048',
        'value' => 'required|numeric|min:0.01',
        'is_percentage' => 'boolean',
        'is_active' => 'boolean',
        'start_date' => 'nullable|date',
        'end_date' => 'nullable|date|after_or_equal:start_date',
        'max_uses' => 'nullable|integer|min:1',
        'min_purchase_amount' => 'nullable|numeric|min:0',
        'selected_courses' => 'nullable|array',
        'selected_courses.*' => 'exists:courses,id',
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
        $this->description = '';
        $this->terms_conditions = '';
        $this->image = null;
        $this->existingImage = '';
        $this->value = '';
        $this->is_percentage = true;
        $this->is_active = true;
        $this->start_date = '';
        $this->end_date = '';
        $this->max_uses = '';
        $this->min_purchase_amount = '';
        $this->selected_courses = [];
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
            'slug' => Str::slug($this->name . '-' . Str::random(4)),
            'name' => $this->name,
            'description' => $this->description,
            'terms_conditions' => $this->terms_conditions,
            'value' => $this->value,
            'is_percentage' => $this->is_percentage,
            'is_active' => $this->is_active,
            'start_date' => $this->start_date ?: null,
            'end_date' => $this->end_date ?: null,
            'max_uses' => $this->max_uses ?: null,
            'min_purchase_amount' => $this->min_purchase_amount ?: null,
        ];

        // Handle image upload
        if ($this->image) {
            if ($this->promoId && $this->existingImage) {
                Storage::disk('public')->delete($this->existingImage);
            }
            $data['image'] = $this->image->store('promos', 'public');
        }

        if ($this->promoId) {
            $promo = PromoCode::find($this->promoId);
            $data['slug'] = $promo->slug; // keep old slug or regenerate if you prefer
            $promo->update($data);
            $promo->courses()->sync((array)$this->selected_courses);
            session()->flash('success', 'Kode promo berhasil diperbarui.');
        } else {
            $data['created_by'] = Auth::id();
            $promo = PromoCode::create($data);
            $promo->courses()->sync((array)$this->selected_courses);
            session()->flash('success', 'Kode promo berhasil dibuat.');
        }

        $this->closeModal();
        $this->resetInputFields();
    }

    public function edit($id)
    {
        $promo = PromoCode::with('courses')->findOrFail($id);
        $this->promoId = $id;
        $this->code = $promo->code;
        $this->name = $promo->name;
        $this->description = $promo->description;
        $this->terms_conditions = $promo->terms_conditions;
        $this->existingImage = $promo->image;
        $this->image = null;
        $this->value = $promo->value;
        $this->is_percentage = $promo->is_percentage;
        $this->is_active = $promo->is_active;
        $this->start_date = $promo->start_date ? $promo->start_date->format('Y-m-d\TH:i') : '';
        $this->end_date = $promo->end_date ? $promo->end_date->format('Y-m-d\TH:i') : '';
        $this->max_uses = $promo->max_uses;
        $this->min_purchase_amount = $promo->min_purchase_amount;
        $this->selected_courses = $promo->courses->pluck('id')->toArray();

        $this->openModal();
    }

    public function delete($id)
    {
        $promo = PromoCode::find($id);
        if ($promo) {
            if ($promo->image) {
                Storage::disk('public')->delete($promo->image);
            }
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
        $courses = Course::where('status', 'published')->get(['id', 'title']);

        return view('livewire.admin.promo-code-manager', [
            'promoCodes' => $promoCodes,
            'courses' => $courses,
        ])->layout('layouts.admin');
    }
}
