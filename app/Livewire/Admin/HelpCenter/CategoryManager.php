<?php

namespace App\Livewire\Admin\HelpCenter;

use Livewire\Component;
use App\Models\HelpCategory;

class CategoryManager extends Component
{
    use \Livewire\WithPagination;

    public $name, $slug, $icon, $order = 0, $categoryId;
    public $isOpen = false;
    public $confirmingDeletion = false;

    protected $rules = [
        'name' => 'required|string|max:255',
        'slug' => 'required|string|unique:help_categories,slug',
        'order' => 'integer',
        'icon' => 'nullable|string'
    ];

    public function render()
    {
        $categories = HelpCategory::orderBy('order')->orderBy('name')->paginate(10);
        return view('livewire.admin.help-center.category-manager', compact('categories'))
            ->layout('layouts.admin');
    }

    public function create()
    {
        $this->resetInputFields();
        $this->openModal();
    }

    public function openModal()
    {
        $this->isOpen = true;
    }

    public function closeModal()
    {
        $this->isOpen = false;
        $this->resetInputFields();
    }

    private function resetInputFields()
    {
        $this->name = '';
        $this->slug = '';
        $this->icon = '';
        $this->order = 0;
        $this->categoryId = null;
        $this->resetErrorBag();
    }

    public function updatedName()
    {
        $this->slug = \Illuminate\Support\Str::slug($this->name);
    }

    public function store()
    {
        $this->validate();

        HelpCategory::updateOrCreate(['id' => $this->categoryId], [
            'name' => $this->name,
            'slug' => $this->slug,
            'icon' => $this->icon,
            'order' => $this->order,
        ]);

        session()->flash('message', $this->categoryId ? 'Category Updated Successfully.' : 'Category Created Successfully.');

        $this->closeModal();
    }

    public function edit($id)
    {
        $category = HelpCategory::findOrFail($id);
        $this->categoryId = $id;
        $this->name = $category->name;
        $this->slug = $category->slug;
        $this->icon = $category->icon;
        $this->order = $category->order;

        $this->openModal();
    }

    public function delete($id)
    {
        $this->categoryId = $id;
        $this->confirmingDeletion = true;
    }

    public function destroy()
    {
        if ($this->categoryId) {
            HelpCategory::find($this->categoryId)->delete();
            session()->flash('message', 'Category Deleted Successfully.');
            $this->confirmingDeletion = false;
            $this->categoryId = null;
        }
    }
}
