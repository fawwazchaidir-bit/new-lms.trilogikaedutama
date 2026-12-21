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
use Livewire\Attributes\Locked;
use App\Support\PublicDiskCleanup;

class BundleManager extends Component
{
    use WithPagination, WithFileUploads;
    use RequiresAdmin;

    // Search
    public $search = '';

    // Form
    // Penentu baris yang disimpan dan berkas pratinjau dipilih server (edit/resetInputFields), bukan browser; keduanya
    // #[Locked] dan store() tidak mempercayainya: baris dan jalur berkas lama selalu dibaca ulang dari database.
    #[Locked]
    public $bundleId;
    public $title = '';
    public $description = '';
    public $price = '';
    public $is_active = true;
    public $thumbnail;
    #[Locked]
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
        // Urutan sengaja: baris dari database -> validasi (aturan unique memakai id baris) -> simpan unggahan -> simpan
        // data -> hapus berkas lama. Berkas yang dihapus hanya yang tercatat di baris itu, bukan nilai dari klien.
        $bundle = $this->bundleUnderEdit();

        $rules = $this->rules;
        if ($bundle) {
            $rules['title'] = 'required|min:3|max:255|unique:bundles,title,' . $bundle->id;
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

        $oldThumbnail = $bundle?->thumbnail;
        $newThumbnail = $this->thumbnail ? ($this->thumbnail->store('bundle_thumbnails', 'public') ?: null) : null;
        if ($newThumbnail) {
            $data['thumbnail'] = $newThumbnail;
        }

        try {
            if ($bundle) {
                $bundle->update($data);
                $bundle->courses()->sync($this->selectedCourses);
                session()->flash('success', 'Bundle berhasil diperbarui.');
            } else {
                $bundle = Bundle::create($data);
                $bundle->courses()->sync($this->selectedCourses);
                session()->flash('success', 'Bundle berhasil dibuat.');
            }
        } catch (\Throwable $e) {
            // Gagal menyimpan: unggahan baru dibuang (kecuali sudah ditunjuk sebuah baris), berkas lama dibiarkan.
            PublicDiskCleanup::discardUnreferenced($newThumbnail, fn () => Bundle::where('thumbnail', $newThumbnail)->exists());

            throw $e;
        }

        PublicDiskCleanup::deleteReplaced($oldThumbnail, $newThumbnail);

        $this->closeModal();
        $this->resetInputFields();
    }

    /**
     * Bundle yang sedang diedit dari baris database (404 bila tidak ada atau id bukan bilangan bulat); null untuk bundle
     * baru. Nilai $bundleId hanya kunci pencarian: aturan unique dan berkas yang dihapus memakai baris yang ditemukan.
     * (Siapa yang boleh memanggil komponen ini dijaga RequiresAdmin di setiap permintaan.)
     */
    private function bundleUnderEdit(): ?Bundle
    {
        if (!$this->bundleId) {
            return null;
        }

        $id = filter_var($this->bundleId, FILTER_VALIDATE_INT);
        abort_if($id === false, 404);

        return Bundle::findOrFail($id);
    }

    public function edit($id)
    {
        $bundle = Bundle::with('courses')->findOrFail($id);
        $this->bundleId = $bundle->id;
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
