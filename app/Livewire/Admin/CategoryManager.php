<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\MewajibkanGate;
use App\Models\Category;
use App\Support\HapusKategoriAman;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Support\Str;

class CategoryManager extends Component
{
    use WithPagination;
    use MewajibkanGate;

    public $search = '';
    public $name, $description;

    /** L-13a: dikunci. Baris yang diubah ditentukan server (edit()), bukan payload klien; store() membaca barisnya dari DB. */
    #[Locked]
    public $categoryId;

    public $isOpen = false;

    protected $rules = [
        'name' => 'required|min:3|max:255',
        'description' => 'nullable|max:500',
    ];

    /**
     * L-13a (instruksi 3.5, matriks baris "Kategori"): semua aksi khusus admin, termasuk instruktur dan pemegang snapshot.
     * Hook boot trait berjalan di SETIAP permintaan Livewire (muat awal maupun /livewire/update); sebelumnya komponen ini
     * tidak punya pemeriksaan sama sekali dan hanya bergantung pada middleware rute, yang tidak berlaku di /livewire/update.
     * Hasilnya setara `use RequiresAdmin` tetapi memakai nama Gate yang sama dengan rute dan sidebar (satu sumber).
     */
    protected function gateWajib(): string
    {
        return 'kategori.kelola';
    }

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
        $this->name = '';
        $this->description = '';
        $this->categoryId = null;
    }

    public function store()
    {
        $this->validate();

        // Baris yang diubah dibaca dari DB (id tak ada = 404), bukan updateOrCreate dengan id pilihan klien.
        $category = $this->categoryId ? Category::findOrFail($this->categoryId) : new Category();
        $category->fill([
            'name' => $this->name,
            'slug' => Str::slug($this->name),
            'description' => $this->description,
        ])->save();

        session()->flash('success',
            $this->categoryId ? 'Category Updated Successfully.' : 'Category Created Successfully.');

        $this->closeModal();
        $this->resetInputFields();
    }

    public function edit($id)
    {
        $category = Category::findOrFail($id);
        $this->categoryId = $category->id;
        $this->name = $category->name;
        $this->description = $category->description;

        $this->openModal();
    }

    public function delete($id)
    {
        // Id tak ada = 404 (sebelumnya find()->delete() pada null = 500). N6 (L-13b): kategori yang masih dipakai kursus, berstatus apa
        // pun, TIDAK dihapus; jumlahnya dihitung di server di dalam transaksi (App\Support\HapusKategoriAman). Penolakan tanpa efek
        // samping: kategori dan kursus utuh, hanya toast. Kategori kosong terhapus seperti biasa.
        $pesan = HapusKategoriAman::hapus($id);

        if ($pesan !== null) {
            $this->dispatch('toast', type: 'error', message: $pesan);

            return;
        }

        session()->flash('success', 'Category Deleted Successfully.');
    }

    public function render()
    {
        $categories = Category::where('name', 'like', '%'.$this->search.'%')
            ->latest()
            ->paginate(10);

        return view('livewire.admin.category-manager', [
            'categories' => $categories
        ])->layout('layouts.admin');
    }
}
