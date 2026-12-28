<?php

namespace App\Livewire\User;

use App\Livewire\Admin\Concerns\MewajibkanGate;
use App\Models\InstructorProfile;
use App\Support\FotoFasilitator;
use App\Support\ProgramUploads;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * L-18b (keputusan U5 dan U6): instruktur mengatur FOTO fasilitatornya sendiri di Pengaturan Profil; langsung tayang di halaman program.
 * Gelar dan bio tetap milik admin (Admin\CourseInstructorProfile). Pemilik foto selalu akun yang login: tidak ada id di properti,
 * parameter, atau aksi. Gate dievaluasi di setiap permintaan Livewire (MewajibkanGate).
 */
class FotoProfilFasilitator extends Component
{
    use MewajibkanGate;
    use WithFileUploads;

    public $photo = null;

    protected function gateWajib(): string
    {
        return 'profil.ubah-foto-fasilitator';
    }

    protected function rules(): array
    {
        return ['photo' => ['required', ...ProgramUploads::IMAGE_RULES]];
    }

    protected function messages(): array
    {
        return [
            'photo.required' => 'Pilih foto terlebih dahulu.',
            'photo.mimes' => 'Foto harus berformat JPG, PNG, atau WebP.',
            'photo.mimetypes' => 'Foto harus berformat JPG, PNG, atau WebP.',
            'photo.max' => 'Ukuran foto maksimal 1 MB.',
        ];
    }

    public function simpan(): void
    {
        $this->validate();

        FotoFasilitator::simpan((int) auth()->id(), $this->photo);

        $this->reset('photo');
        $this->dispatch('toast', type: 'success', message: 'Foto fasilitator disimpan dan sudah tampil di halaman program Anda.');
    }

    public function hapus(): void
    {
        FotoFasilitator::hapus((int) auth()->id());

        $this->reset('photo');
        $this->resetValidation();
        $this->dispatch('toast', type: 'success', message: 'Foto fasilitator dihapus.');
    }

    public function render()
    {
        return view('livewire.user.foto-profil-fasilitator', [
            'fotoUrl' => InstructorProfile::where('user_id', auth()->id())->first()?->photoUrl(),
        ]);
    }
}
