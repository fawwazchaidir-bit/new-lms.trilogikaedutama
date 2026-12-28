<?php

namespace App\Livewire\Admin;

use App\Exceptions\AturanAkunDilanggar;
use App\Livewire\Admin\Concerns\MewajibkanGate;
use App\Models\User;
use App\Services\PengelolaAkun;
use App\Support\AkunNonaktif;
use App\Support\HapusAkunAman;
use App\Support\Kewenangan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Manajemen akun (L-13b, L-18b). Akun yang punya riwayat (transaksi, enrollment, sertifikat, kursus, dst.) hanya dinonaktifkan dan
 * datanya tetap utuh; hapus permanen hanya untuk akun kosong, dengan mengetik email akunnya (App\Support\HapusAkunAman).
 *
 * Kewenangan (satu sumber: App\Support\Kewenangan + App\Policies\UserPolicy):
 *  - Penjaga kelas `pengguna.kelola` (MewajibkanGate) berjalan di SETIAP permintaan Livewire, termasuk /livewire/update.
 *  - Setiap aksi atas akun lain memuat ULANG targetnya dari basis data (id dari klien hanya kunci pencarian; `userId` #[Locked])
 *    dan memanggil Gate::authorize sebelum apa pun: pihak yang tidak berwenang mendapat 403 tanpa efek samping dan tanpa pesan
 *    yang membocorkan data. Admin tidak pernah menyentuh akun admin atau superadmin, siapa pun yang memegang modalnya.
 *  - Daftar peran yang boleh dipilih dihitung dari kewenangan PELAKU (Gate `akun.buat` per peran), bukan dari properti klien:
 *    payload palsu `role=admin`/`superadmin` oleh admin = galat validasi; layanan memeriksa ulang dan melempar 403.
 *  - Aturan bisnis (bukan diri sendiri, bukan superadmin terakhir, sudah nonaktif) diputuskan App\Services\PengelolaAkun SESUDAH
 *    otorisasi dan tampil sebagai toast berbahasa Indonesia tanpa efek samping.
 *  - Akun sendiri tidak dikelola di sini (usulan N13): nama, email, dan kata sandi lewat halaman Profil.
 */
class UserManager extends Component
{
    use WithPagination;
    use MewajibkanGate;

    // Filters
    public $search = '';
    public $roleFilter = '';
    public $statusFilter = '';

    // Form Fields. Penentu akun yang disimpan dipilih server (create/edit), bukan browser: properti publik Livewire bisa ditulis
    // klien lewat payload, jadi userId #[Locked] dan setiap aksi memuat ulang akunnya dari basis data.
    #[Locked]
    public $userId;
    public $name = '';
    public $email = '';
    public $password = '';
    public $password_confirmation = '';
    public $role = 'student';

    // Modal State
    public $isOpen = false;

    // L-18b: akun yang sedang dikonfirmasi untuk dihapus permanen; dipilih server (konfirmasiHapus), bukan browser.
    #[Locked]
    public $hapusId = null;
    #[Locked]
    public $hapusNama = '';
    #[Locked]
    public $hapusEmail = '';
    public $konfirmasiEmail = '';

    /** Satu Gate untuk rute, menu, dan komponen (`pengguna.kelola`); logika per akun ada di UserPolicy. */
    protected function gateWajib(): string
    {
        return 'pengguna.kelola';
    }

    /**
     * Peran yang boleh dipilih PELAKU saat ini (Gate `akun.buat` per peran): admin = student dan instructor; superadmin = ditambah
     * admin. `superadmin` tidak pernah ada di sini (dijadikan lewat tombol terpisah).
     *
     * @return list<string>
     */
    protected function peranBolehDipilih(): array
    {
        return array_values(array_filter(
            PengelolaAkun::PERAN_BIASA,
            fn (string $peran) => Gate::allows('akun.buat', $peran),
        ));
    }

    protected function rules()
    {
        $rules = [
            'name' => 'required|string|max:255',
            // L-18a: pemeriksaan email pelaku mendahului `unique` supaya pesannya menjelaskan isi otomatis browser, bukan sekadar "sudah dipakai".
            'email' => ['bail', 'required', 'string', 'email', 'max:255', $this->tolakEmailPelaku(...), Rule::unique('users', 'email')->ignore($this->userId)],
            'role' => ['required', Rule::in($this->peranBolehDipilih())],
        ];

        // Password validation depends on create vs update
        if (!$this->userId) {
            $rules['password'] = ['required', 'confirmed', Rules\Password::defaults()];
        } else {
            $rules['password'] = ['nullable', 'confirmed', Rules\Password::defaults()];
        }

        return $rules;
    }

    /** L-18a: saat mengubah akun LAIN, email pelaku sendiri hampir pasti hasil isi otomatis browser. Dijaga lagi di PengelolaAkun. */
    private function tolakEmailPelaku(string $atribut, mixed $nilai, \Closure $gagal): void
    {
        $pelaku = auth()->user();

        if ($this->userId && (int) $this->userId !== (int) $pelaku->getKey() && PengelolaAkun::emailSama($nilai, $pelaku->email)) {
            $gagal(PengelolaAkun::PESAN_EMAIL_PELAKU);
        }
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedRoleFilter()
    {
        $this->resetPage();
    }

    public function updatedStatusFilter()
    {
        $this->resetPage();
    }

    public function create()
    {
        Gate::authorize('akun.buat', Kewenangan::PERAN_PESERTA);

        $this->resetInputFields();
        $this->openModal();
    }

    public function edit($id)
    {
        $akun = $this->akunDariId($id);

        if ($akun === null) {
            return;
        }

        Gate::authorize('akun.lihat', $akun);

        $this->userId = $akun->id;
        $this->name = $akun->name;
        $this->email = $akun->email;
        $this->role = Kewenangan::namaPeran($akun);
        $this->password = '';
        $this->password_confirmation = '';

        $this->openModal();
    }

    public function store()
    {
        $pengelola = app(PengelolaAkun::class);
        $pelaku = auth()->user();

        if ($this->userId) {
            // Target dimuat ulang dan diotorisasi SEBELUM validasi dan sebelum apa pun ditulis: pemegang modal yang kewenangannya
            // sudah hilang, atau target yang sudah dipromosikan sejak modal dibuka, mendapat 403.
            $akun = $this->akunDariId($this->userId);

            if ($akun === null) {
                $this->closeModal();
                $this->resetInputFields();

                return;
            }

            Gate::authorize('akun.ubah', $akun);
            $this->validate();

            try {
                $hasil = $pengelola->perbarui($pelaku, $akun, [
                    'name' => $this->name,
                    'email' => $this->email,
                    'password' => $this->password,
                ], $this->role);
            } catch (AturanAkunDilanggar $e) {
                $this->toast('error', $e->getMessage());

                return;
            }

            $pesan = 'Akun berhasil diperbarui.';

            // Instruktur yang diturunkan tetap tercatat sebagai instruktur kursusnya, tetapi tidak lagi bisa mengelolanya (usulan N2 L-13a).
            if ($hasil['peran_berubah'] && $akun->courses()->exists() && $this->role !== Kewenangan::PERAN_INSTRUKTUR) {
                $pesan .= ' Kursus yang dimilikinya tetap ada, tetapi ia tidak lagi bisa mengelolanya; pindahkan instrukturnya di menu Kursus.';
            }

            $this->toast('success', $pesan);
        } else {
            Gate::authorize('akun.buat', Kewenangan::PERAN_PESERTA);
            $this->validate();

            try {
                $pengelola->buat($pelaku, [
                    'name' => $this->name,
                    'email' => $this->email,
                    'password' => $this->password,
                ], $this->role);
            } catch (AturanAkunDilanggar $e) {
                $this->toast('error', $e->getMessage());

                return;
            }

            $this->toast('success', 'Akun berhasil dibuat.');
        }

        $this->closeModal();
        $this->resetInputFields();
    }

    /**
     * Aksi hapus LAMA (sebelum L-13b): menghapus tanpa memeriksa riwayat dan tanpa mengetik email. Sengaja tetap berupa penolak untuk
     * tab lama; tidak ada baris yang disentuh. Penghapusan yang sah: konfirmasiHapus() lalu hapusPermanen().
     */
    public function delete($id = null)
    {
        $this->toast('error', 'Akun tidak dapat dihapus. Gunakan Nonaktifkan: data, transaksi, dan sertifikatnya tetap utuh.');
    }

    /** L-18b: membuka modal konfirmasi. Akun yang punya riwayat langsung mendapat penjelasan dan tidak membuka modal. */
    public function konfirmasiHapus($id)
    {
        $akun = $this->akunDariId($id);

        if ($akun === null) {
            return;
        }

        Gate::authorize('akun.hapus', $akun);

        if (HapusAkunAman::punyaRiwayat($akun)) {
            $this->toast('error', HapusAkunAman::PESAN_RIWAYAT);

            return;
        }

        $this->batalHapus();
        $this->hapusId = $akun->id;
        $this->hapusNama = $akun->name;
        $this->hapusEmail = $akun->email;
    }

    /** Kewenangan, email ketikan, dan riwayat diperiksa ulang di dalam kunci oleh HapusAkunAman. */
    public function hapusPermanen()
    {
        $akun = $this->akunDariId($this->hapusId);

        if ($akun === null) {
            $this->batalHapus();

            return;
        }

        try {
            HapusAkunAman::hapus(auth()->user(), $akun, $this->konfirmasiEmail);
        } catch (AturanAkunDilanggar $e) {
            $this->addError('konfirmasiEmail', $e->getMessage());

            return;
        }

        $this->batalHapus();
        $this->toast('success', 'Akun dihapus permanen.');
    }

    public function batalHapus()
    {
        $this->reset('hapusId', 'hapusNama', 'hapusEmail', 'konfirmasiEmail');
        $this->resetValidation('konfirmasiEmail');
    }

    public function nonaktifkan($id)
    {
        $akun = $this->akunDariId($id);

        if ($akun === null) {
            return;
        }

        Gate::authorize('akun.nonaktifkan', $akun);

        $this->jalankan(function () use ($akun) {
            if (app(PengelolaAkun::class)->nonaktifkan(auth()->user(), $akun)) {
                $this->toast('success', 'Akun dinonaktifkan. Data, transaksi, dan sertifikatnya tetap utuh; akun tidak bisa masuk lagi.');
            } else {
                $this->toast('success', 'Akun ini sudah nonaktif.');
            }
        });
    }

    public function aktifkan($id)
    {
        $akun = $this->akunDariId($id);

        if ($akun === null) {
            return;
        }

        Gate::authorize('akun.aktifkan', $akun);

        $this->jalankan(function () use ($akun) {
            if (app(PengelolaAkun::class)->aktifkan(auth()->user(), $akun)) {
                $this->toast('success', 'Akun diaktifkan kembali dan bisa masuk lagi.');
            } else {
                $this->toast('success', 'Akun ini sudah aktif.');
            }
        });
    }

    public function jadikanSuperadmin($id)
    {
        $akun = $this->akunDariId($id);

        if ($akun === null) {
            return;
        }

        Gate::authorize('akun.jadikan-superadmin', $akun);

        $this->jalankan(function () use ($akun) {
            app(PengelolaAkun::class)->jadikanSuperadmin(auth()->user(), $akun);
            $this->toast('success', 'Akun dijadikan superadmin (tetap berperan admin).');
        });
    }

    public function cabutSuperadmin($id)
    {
        $akun = $this->akunDariId($id);

        if ($akun === null) {
            return;
        }

        Gate::authorize('akun.cabut-superadmin', $akun);

        $this->jalankan(function () use ($akun) {
            app(PengelolaAkun::class)->cabutSuperadmin(auth()->user(), $akun);
            $this->toast('success', 'Peran superadmin dicabut. Akun tetap berperan admin.');
        });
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
        $query = User::query()->with('roles')->withCount('courses');

        if ($this->search) {
            $query->where(function($q) {
                $q->where('name', 'like', '%' . $this->search . '%')
                  ->orWhere('email', 'like', '%' . $this->search . '%');
            });
        }

        // Daftar putih: nilai dari klien tidak pernah diteruskan ke Spatie (role() melempar untuk peran yang tidak ada).
        // "Admin" = admin biasa (superadmin punya lencana dan penyaring sendiri).
        match ($this->roleFilter) {
            'student', 'instructor' => $query->whereHas('roles', fn ($q) => $q->where('name', $this->roleFilter)),
            'admin' => $query->whereHas('roles', fn ($q) => $q->where('name', 'admin'))
                ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'superadmin')),
            'superadmin' => $query->whereHas('roles', fn ($q) => $q->where('name', 'superadmin')),
            default => null,
        };

        $skemaSiap = AkunNonaktif::skemaSiap();

        if ($skemaSiap && $this->statusFilter === 'aktif') {
            $query->whereNull('deactivated_at');
        } elseif ($skemaSiap && $this->statusFilter === 'nonaktif') {
            $query->whereNotNull('deactivated_at');
        }

        $users = $query->latest()->paginate(10);

        return view('livewire.admin.user-manager', [
            'users' => $users,
            'peranBolehDipilih' => $this->peranBolehDipilih(),
            'skemaSiap' => $skemaSiap,
        ])->layout('layouts.admin');
    }

    /**
     * Akun dari id yang dikirim klien, dimuat dari basis data beserta peran segar. Id hanya kunci pencarian: hanya bilangan bulat
     * positif (atau teks angka) yang dicari; larik, teks sampah, dan 0 dianggap tidak ada. Tidak ada = toast dan null (daftar sudah
     * usang), bukan galat 404/500.
     */
    private function akunDariId(mixed $id): ?User
    {
        $kunci = match (true) {
            is_int($id) => $id,
            is_string($id) && ctype_digit($id) => (int) $id,
            default => 0,
        };

        $akun = $kunci > 0 ? User::query()->with('roles')->find($kunci) : null;

        if ($akun === null) {
            $this->toast('error', 'Akun tidak ditemukan. Muat ulang halaman.');
        }

        return $akun;
    }

    /** Menjalankan aksi layanan; pelanggaran aturan bisnis (pengguna berwenang) menjadi toast galat tanpa efek samping. */
    private function jalankan(callable $aksi): void
    {
        try {
            $aksi();
        } catch (AturanAkunDilanggar $e) {
            $this->toast('error', $e->getMessage());
        }
    }

    private function toast(string $tipe, string $pesan): void
    {
        $this->dispatch('toast', type: $tipe, message: $pesan);
    }
}
