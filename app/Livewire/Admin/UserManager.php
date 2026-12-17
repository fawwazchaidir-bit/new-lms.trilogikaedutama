<?php

namespace App\Livewire\Admin;

use App\Models\User;
use App\Livewire\Admin\Concerns\RequiresAdmin;
use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;

class UserManager extends Component
{
    use WithPagination;
    use RequiresAdmin;

    // Filters
    public $search = '';
    public $roleFilter = '';

    // Form Fields
    public $userId;
    public $name = '';
    public $email = '';
    public $password = '';
    public $password_confirmation = '';
    public $role = 'student';

    // Modal State
    public $isOpen = false;

    protected function rules()
    {
        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,' . $this->userId,
            'role' => 'required|in:student,instructor,admin',
        ];

        // Password validation depends on create vs update
        if (!$this->userId) {
            $rules['password'] = ['required', 'confirmed', Rules\Password::defaults()];
        } else {
            $rules['password'] = ['nullable', 'confirmed', Rules\Password::defaults()];
        }

        return $rules;
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedRoleFilter()
    {
        $this->resetPage();
    }

    public function create()
    {
        $this->resetInputFields();
        $this->openModal();
    }

    public function edit($id)
    {
        $user = User::findOrFail($id);
        $this->userId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->roles->first()->name ?? 'student';
        $this->password = '';
        $this->password_confirmation = '';
        
        $this->openModal();
    }

    public function store()
    {
        $this->validate();

        $data = [
            'name' => $this->name,
            'email' => $this->email,
        ];

        if ($this->password) {
            $data['password'] = Hash::make($this->password);
        }

        if ($this->userId) {
            $user = User::find($this->userId);
            $oldEmail = $user->email;
            $user->update($data);

            // Paket E (E1 butir 9): admin boleh membetulkan email yang salah ketik (checkout tamu); perubahannya
            // tercatat (siapa mengubah akun mana). Alamatnya sendiri tidak ditulis ke log.
            if ($oldEmail !== $user->email) {
                \Illuminate\Support\Facades\Log::info('admin.user_email_changed', ['admin_id' => auth()->id(), 'user_id' => $user->id]);
            }
            $user->syncRoles([$this->role]);
            session()->flash('success', 'User updated successfully.');
        } else {
            $user = User::create($data);
            $user->assignRole($this->role);
            session()->flash('success', 'User created successfully.');
        }

        $this->closeModal();
        $this->resetInputFields();
    }

    public function delete($id)
    {
        if ($id === auth()->id()) {
            session()->flash('error', 'You cannot delete yourself.');
            return;
        }

        User::find($id)->delete();
        session()->flash('success', 'User deleted successfully.');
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
        $this->userId = null;
        $this->name = '';
        $this->email = '';
        $this->password = '';
        $this->password_confirmation = '';
        $this->role = 'student';
    }

    public function render()
    {
        $query = User::query();

        if ($this->search) {
            $query->where(function($q) {
                $q->where('name', 'like', '%' . $this->search . '%')
                  ->orWhere('email', 'like', '%' . $this->search . '%');
            });
        }

        if ($this->roleFilter) {
            $query->role($this->roleFilter);
        }

        $users = $query->latest()->paginate(10);

        return view('livewire.admin.user-manager', compact('users'))
            ->layout('layouts.admin');
    }
}
