<?php

namespace App\Livewire\Admin;

use App\Models\Bundle;
use App\Models\Course;
use App\Livewire\Admin\Concerns\RequiresAdmin;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;

class BundleManager extends Component
{
    use WithPagination, WithFileUploads;
    use RequiresAdmin;

    // Search
    public $search = '';

    // Form
    public $bundleId;
    public $title = '';
    public $description = '';
    public $price = '';
    public $is_active = true;
    public $thumbnail;
    public $existingThumbnail = '';
    public $selectedCourses = [];

    // Modal
    public $isOpen = false;

    protected $rules = [
        'title' => 'required|min:3|max:255',
        'description' => 'nullable|min:10',
        'price' => 'required|numeric|min:0',
        'thumbnail' => 'nullable|image|max:2048',
        'selectedCourses' => 'required|array|min:2',
    ];

    protected $messages = [
        'selectedCourses.required' => 'Pilih minimal 2 kursus untuk bundle.',
        'selectedCourses.min' => 'Pilih minimal 2 kursus untuk bundle.',
    ];

    public function updatedSearch()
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

    private function resetInputFields()
    {
        $this->bundleId = null;
        $this->title = '';
        $this->description = '';
        $this->price = '';
        $this->is_active = true;
        $this->thumbnail = null;
        $this->existingThumbnail = '';
        $this->selectedCourses = [];
    }

    public function store()
    {
        $rules = $this->rules;
        if ($this->bundleId) {
            $rules['title'] = 'required|min:3|max:255|unique:bundles,title,' . $this->bundleId;
        } else {
            $rules['title'] = 'required|min:3|max:255|unique:bundles,title';
        }

        $this->validate($rules);

        $data = [
            'title' => $this->title,
            'slug' => Str::slug($this->title),
            'description' => $this->description,
            'price' => $this->price,
            'is_active' => $this->is_active,
        ];

        if ($this->thumbnail) {
            if ($this->bundleId && $this->existingThumbnail) {
                Storage::disk('public')->delete($this->existingThumbnail);
            }
            $data['thumbnail'] = $this->thumbnail->store('bundle_thumbnails', 'public');
        }

        if ($this->bundleId) {
            $bundle = Bundle::find($this->bundleId);
            $bundle->update($data);
            $bundle->courses()->sync($this->selectedCourses);
            session()->flash('success', 'Bundle berhasil diperbarui.');
        } else {
            $bundle = Bundle::create($data);
            $bundle->courses()->sync($this->selectedCourses);
            session()->flash('success', 'Bundle berhasil dibuat.');
        }

        $this->closeModal();
        $this->resetInputFields();
    }

    public function edit($id)
    {
        $bundle = Bundle::with('courses')->findOrFail($id);
        $this->bundleId = $id;
        $this->title = $bundle->title;
        $this->description = $bundle->description;
        $this->price = $bundle->price;
        $this->is_active = $bundle->is_active;
        $this->existingThumbnail = $bundle->thumbnail;
        $this->selectedCourses = $bundle->courses->pluck('id')->toArray();
        $this->thumbnail = null;

        $this->openModal();
    }

    public function delete($id)
    {
        $bundle = Bundle::find($id);
        if ($bundle) {
            // Menghapus bundle yang masih punya transaksi menunggu bayar membuat pembeli membayar tanpa akses
            // (bundle_id jadi NULL, tidak ada kursus untuk di-enroll).
            if (\App\Models\Transaction::where('bundle_id', $bundle->id)->where('status', 'pending')->exists()) {
                session()->flash('error', 'Bundle ini masih punya transaksi yang menunggu pembayaran. Nonaktifkan bundle, lalu hapus setelah transaksinya selesai atau kedaluwarsa.');

                return;
            }

            if ($bundle->thumbnail) {
                Storage::disk('public')->delete($bundle->thumbnail);
            }
            $bundle->courses()->detach();
            $bundle->delete();
            session()->flash('success', 'Bundle berhasil dihapus.');
        }
    }

    public function toggleStatus($id)
    {
        $bundle = Bundle::find($id);
        if ($bundle) {
            $bundle->is_active = !$bundle->is_active;
            $bundle->save();
            session()->flash('success', 'Status bundle berhasil diperbarui.');
        }
    }

    public function render()
    {
        $query = Bundle::with('courses')->withCount('courses');

        if ($this->search) {
            $query->where('title', 'like', '%' . $this->search . '%');
        }

        $bundles = $query->latest()->paginate(10);
        $courses = Course::where('status', 'published')->orderBy('title')->get();

        return view('livewire.admin.bundle-manager', [
            'bundles' => $bundles,
            'courses' => $courses,
        ])->layout('layouts.admin');
    }
}
