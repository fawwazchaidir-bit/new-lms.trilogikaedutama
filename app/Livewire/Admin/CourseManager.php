<?php

namespace App\Livewire\Admin;

use App\Models\Category;
use App\Models\Course;
use App\Models\User;
use App\Support\AkunNonaktif;
use App\Support\ProgramFlyerCopies;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use App\Support\PublicDiskCleanup;
use App\Support\HapusKursusAman;
use App\Livewire\Admin\Concerns\MewajibkanGate;
use Illuminate\Support\Facades\Gate;

class CourseManager extends Component
{
    use WithPagination, WithFileUploads, MewajibkanGate;

    // Search & Filter
    public $search = '';
    public $statusFilter = '';

    // Form Fields
    // Penentu baris yang disimpan dan berkas pratinjau dipilih server (edit/resetInputFields), bukan browser. Properti publik
    // Livewire bisa ditulis klien lewat payload, jadi keduanya #[Locked] dan store() tidak mempercayainya: kursus dan jalur
    // berkas lama selalu dibaca ulang dari database (lihat courseUnderEdit()).
    #[Locked]
    public $courseId;
    public $title = '';
    public $category_id = '';
    public $instructor_id = '';
    public $description = '';
    public $long_description = '';
    public $key_takeaways = [];
    public $new_takeaway = '';
    public $price = '';
    public $status = 'draft';
    public $submission_validity_days = 30;
    public $thumbnail;
    #[Locked]
    public $existingThumbnail = '';

    // Submission settings
    public $submission_enabled = false;
    public $submission_deadline = '';
    public $submission_instructions = '';
    public $bnsp_certification_link = '';

    // Modal State
    public $isOpen = false;
    public $showStudentsModal = false;
    public $selectedCourseStudents = [];
    public $selectedCourseTitle = '';

    protected $rules = [
        'title' => 'required|min:3|max:255',
        'category_id' => 'required|exists:categories,id',
        'description' => 'required|min:10',
        'long_description' => 'nullable|string',
        'key_takeaways' => 'nullable|array',
        'key_takeaways.*' => 'nullable|string',
        'price' => 'required|numeric|min:0',
        'status' => 'required|in:draft,published',
        'submission_validity_days' => 'nullable|integer|min:1',
        'thumbnail' => 'nullable|image|max:2048',
        'submission_enabled' => 'boolean',
        'submission_deadline' => 'nullable|date',
        'submission_instructions' => 'nullable|string|max:5000',
        'bnsp_certification_link' => 'nullable|url|max:500',
    ];

    /**
     * Middleware rute hanya berjalan saat halaman dimuat, bukan di /livewire/update, dan snapshot Livewire tidak
     * kedaluwarsa serta tidak terikat pengguna. L-13a: Gate `kursus.lihat-daftar` (admin atau instruktur) diperiksa di
     * SETIAP permintaan, termasuk muat awal tanpa rute, supaya mantan instruktur, peserta, atau pemegang snapshot tidak
     * bisa menyimpan, membuat, atau menghapus kursus. Kewenangan per aksi (buat, ubah, hapus, status) diperiksa di tiap aksi.
     */
    protected function gateWajib(): string
    {
        return 'kursus.lihat-daftar';
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedStatusFilter()
    {
        $this->resetPage();
    }

    // Students Modal
    public function viewStudents($courseId)
    {
        // Authorization: daftar peserta = melihat nilai dan peserta kursus (admin, atau instruktur pemilik). Kursus dicari dan
        // diotorisasi SEBELUM data peserta dimuat; id tak ada = 403 bagi instruktur, toast bagi admin (lihat kursusDariId()).
        $course = $this->kursusDariId($courseId, 'kursus.nilai-peserta');

        if ($course === null) {
            return;
        }

        $course->load(['enrollments.user', 'modules.lessons']);

        $this->selectedCourseTitle = $course->title;
        $totalLessons = $course->lessons()->count();

        $this->selectedCourseStudents = $course->enrollments->map(function ($enrollment) use ($totalLessons) {
            $completedLessons = \App\Models\LessonProgress::where('user_id', $enrollment->user_id)
                ->whereIn('lesson_id', function($q) use ($enrollment) {
                    $q->select('id')->from('lessons')->whereIn('module_id', function($sq) use ($enrollment) {
                        $sq->select('id')->from('course_modules')->where('course_id', $enrollment->course_id);
                    });
                })
                ->where('is_completed', true)
                ->count();

            $progress = $totalLessons > 0 ? round(($completedLessons / $totalLessons) * 100) : 0;

            return [
                'name' => $enrollment->user->name,
                'email' => $enrollment->user->email,
                'joined_at' => $enrollment->enrolled_at->format('d M Y'),
                'progress' => $progress,
                'status' => $enrollment->status, // active, completed, etc.
                'avatar' => $enrollment->user->avatar ?? null
            ];
        });

        $this->showStudentsModal = true;
    }

    public function closeStudentsModal()
    {
        $this->showStudentsModal = false;
        $this->selectedCourseStudents = [];
        $this->selectedCourseTitle = '';
    }

    public function create()
    {
        // L-13a (U2): hanya admin yang membuat kursus; admin menetapkan instrukturnya. Ditolak sebelum modal atau data apa pun disiapkan.
        Gate::authorize('kursus.buat');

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
        $this->courseId = null;
        $this->title = '';
        $this->category_id = '';
        $this->instructor_id = '';
        $this->description = '';
        $this->long_description = '';
        $this->key_takeaways = [];
        $this->new_takeaway = '';
        $this->price = '';
        $this->status = 'draft';
        $this->submission_validity_days = 30;
        $this->thumbnail = null;
        $this->existingThumbnail = '';
        $this->submission_enabled = false;
        $this->submission_deadline = '';
        $this->submission_instructions = '';
        $this->bnsp_certification_link = '';
    }

    public function store()
    {
        // Urutan sengaja: otorisasi -> validasi -> simpan unggahan -> simpan data -> hapus berkas lama. Kursus yang diedit
        // dan jalur berkas lamanya dibaca dari database (bukan dari properti yang bisa diubah klien), dan tidak ada efek
        // samping (tulis berkas, hapus berkas, ubah data) sebelum otorisasi lolos.
        $course = $this->courseUnderEdit();

        // L-13a (U2): tanpa kursus yang sedang diedit ini adalah PEMBUATAN kursus baru, hanya untuk admin. Ditolak sebelum
        // validasi dan sebelum berkas apa pun ditulis.
        if ($course === null) {
            Gate::authorize('kursus.buat');
        }

        // Custom validation for unique title
        $rules = $this->rules;
        if ($course) {
            $rules['title'] = 'required|min:3|max:255|unique:courses,title,' . $course->id;
        } else {
            $rules['title'] = 'required|min:3|max:255|unique:courses,title';
        }

        if (Gate::allows('kursus.atur-harga', $course)) {
            $rules['instructor_id'] = ['required', 'exists:users,id', $this->aturanInstrukturAktif($course)];
        }

        $this->validate($rules);

        $oldThumbnail = $course?->thumbnail;
        $newThumbnail = $this->thumbnail ? ($this->thumbnail->store('thumbnails', 'public') ?: null) : null;

        try {
            $this->persist($course, $newThumbnail);
        } catch (\Throwable $e) {
            // Gagal menyimpan (mis. slug kembar): unggahan baru dibuang, berkas lama dibiarkan.
            PublicDiskCleanup::discardUnreferenced($newThumbnail, fn () => Course::where('thumbnail', $newThumbnail)->exists());

            throw $e;
        }

        // Baris sudah menunjuk berkas baru: berkas lama (dari baris database sebelum diperbarui) aman dihapus.
        PublicDiskCleanup::deleteReplaced($oldThumbnail, $newThumbnail);
    }

    /**
     * L-13b (instruksi 3.7, usulan N21): instruktur kursus tidak boleh akun nonaktif, KECUALI tidak berubah. Kursus milik instruktur
     * yang dinonaktifkan tetap tayang dan tetap bisa disunting admin (judul, harga, dan seterusnya) tanpa memaksa memindahkannya;
     * memindahkannya cukup memilih instruktur aktif lain. Yang ditolak: memilih akun nonaktif sebagai instruktur BARU.
     */
    private function aturanInstrukturAktif(?Course $course): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($course) {
            if (! is_scalar($value)) {
                return;
            }

            if ($course !== null && (int) $value === (int) $course->instructor_id) {
                return;
            }

            if (AkunNonaktif::nonaktif(User::find($value))) {
                $fail('Instruktur ini tidak aktif. Pilih instruktur lain.');
            }
        };
    }

    /**
     * Kursus dari id yang dikirim klien untuk aksi di daftar kursus (edit, hapus, ganti status, lihat peserta), sudah diotorisasi
     * dengan $gate. Id hanya kunci pencarian (larik, teks yang bukan id, atau angka di luar tabel dianggap tidak ada).
     *
     * Id yang tidak ada: pengguna yang tidak berwenang atas SEMUA kursus (instruktur, kursus.lihat-semua) mendapat 403, SAMA
     * dengan kursus milik orang lain, supaya id kursus (termasuk draf) tidak bisa ditebak lewat beda 403 dan 404. Admin
     * diberi toast dan null (daftar sudah usang: klik ganda atau admin lain sudah menghapusnya), bukan galat 404 Livewire.
     */
    private function kursusDariId(mixed $id, string $gate): ?Course
    {
        // Larik (find() akan mengembalikan koleksi) dianggap tidak ada; nilai skalar dicari seperti semula, lalu semua keputusan
        // memakai baris yang ditemukan, bukan nilai mentah klien.
        $course = is_scalar($id) ? Course::find($id) : null;

        if ($course === null) {
            Gate::authorize('kursus.lihat-semua');

            $this->dispatch('toast', type: 'error', message: 'Kursus tidak ditemukan. Mungkin sudah dihapus; muat ulang halaman.');

            return null;
        }

        Gate::authorize($gate, $course);

        return $course;
    }

    /**
     * Kursus yang sedang diedit, dari baris database dan sudah diotorisasi (kursus.ubah-info: admin atau pemilik); null untuk kursus baru.
     * Nilai $courseId hanya dipakai sebagai kunci pencarian dan harus bilangan bulat: setelah ini semua keputusan
     * (otorisasi, aturan unique, berkas yang dihapus) memakai baris yang ditemukan, bukan nilai mentahnya.
     */
    private function courseUnderEdit(): ?Course
    {
        if (!$this->courseId) {
            return null;
        }

        $id = filter_var($this->courseId, FILTER_VALIDATE_INT);
        abort_if($id === false, 404);

        $course = Course::findOrFail($id);

        Gate::authorize('kursus.ubah-info', $course);

        return $course;
    }

    private function persist(?Course $course, ?string $newThumbnail): void
    {
        $data = [
            'title' => $this->title,
            'slug' => Str::slug($this->title),
            'category_id' => $this->category_id,
            'description' => $this->description,
            'long_description' => $this->long_description,
            'key_takeaways' => array_values(array_filter((array) $this->key_takeaways)),
            'price' => $this->price,
            'status' => $this->status,
            'submission_validity_days' => $this->submission_validity_days,
            'submission_enabled' => $this->submission_enabled,
            'submission_deadline' => $this->submission_deadline ?: null,
            'submission_instructions' => $this->submission_instructions,
            'bnsp_certification_link' => $this->bnsp_certification_link ?: null,
        ];

        if (Gate::allows('kursus.atur-harga', $course)) {
            // Admin (kursus.atur-harga): status tayang, instruktur kursus, dan harga final diputuskan admin.
            $data['instructor_id'] = $this->instructor_id;
        } else {
            // Pemilik (bukan admin) hanya sampai di sini bagi kursus yang SUDAH ada: pembuatan kursus ditolak di store().
            abort_if($course === null, 403);

            // Status dan instruktur kursus tidak disentuh; harga kursus yang sudah terbit hanya boleh diubah admin,
            // selama draf instruktur hanya mengusulkan (kursus.usul-harga).
            $data['status'] = $course->status;
            if (! Gate::allows('kursus.usul-harga', $course)) {
                $data['price'] = $course->price;
            }
        }

        // Thumbnail: unggahan sudah disimpan di store(); berkas lama dihapus di sana, sesudah baris diperbarui.
        if ($newThumbnail) {
            $data['thumbnail'] = $newThumbnail;
        }

        if ($course) {
            $course->update($data);
            // Paket E (E20): salinan WebP thumbnail untuk halaman program, dibuat SESUDAH data tersimpan. Tidak pernah melempar.
            ProgramFlyerCopies::refresh($course);
            session()->flash('success', 'Course Updated Successfully.');
        } else {
            $created = Course::create($data);
            ProgramFlyerCopies::refresh($created);
            session()->flash('success', 'Course Created Successfully.');
        }

        $this->closeModal();
        $this->resetInputFields();
    }

    public function edit($id)
    {
        $course = $this->kursusDariId($id, 'kursus.ubah-info');

        if ($course === null) {
            return;
        }

        $this->courseId = $course->id;
        $this->title = $course->title;
        $this->category_id = $course->category_id;
        $this->instructor_id = $course->instructor_id;
        $this->description = $course->description;
        $this->long_description = $course->long_description;
        $this->key_takeaways = is_array($course->key_takeaways) ? $course->key_takeaways : [];
        $this->price = $course->price;
        $this->status = $course->status;
        $this->submission_validity_days = $course->submission_validity_days;
        $this->existingThumbnail = $course->thumbnail;
        $this->thumbnail = null;
        $this->submission_enabled = $course->submission_enabled ?? false;
        $this->submission_deadline = $course->submission_deadline ? $course->submission_deadline->format('Y-m-d\TH:i') : '';
        $this->submission_instructions = $course->submission_instructions ?? '';
        $this->bnsp_certification_link = $course->bnsp_certification_link ?? '';

        $this->openModal();
    }

    public function delete($id)
    {
        // L-13a (instruksi 3.4): hanya admin (kursus.hapus), dan hanya bila aman. Id dari klien hanya kunci pencarian: id tak
        // ada = toast bagi admin (klik ganda atau admin lain sudah menghapus), instruktur (termasuk pemilik) = 403 tanpa efek
        // samping. Syarat data diperiksa di server, di dalam transaksi DB, tepat sebelum hapus (HapusKursusAman); berkas baru
        // dihapus sesudah baris benar-benar terhapus. Peran diperiksa dulu, sebelum mencari baris, supaya non-admin tidak bisa
        // menebak id kursus lewat beda respons (kursusDariId() juga menjawab 403 bagi non-admin untuk id tak ada).
        Gate::authorize('kursus.hapus');

        $course = $this->kursusDariId($id, 'kursus.hapus');

        if ($course === null) {
            return;
        }

        $pesan = HapusKursusAman::hapus($course->id);

        if ($pesan !== null) {
            $this->dispatch('toast', type: 'error', message: $pesan);

            return;
        }

        session()->flash('success', 'Kursus berhasil dihapus.');
    }

    public function toggleStatus($id)
    {
        // Status tayang adalah keputusan admin (kursus.atur-harga). Peran diperiksa dulu, sebelum mencari baris.
        Gate::authorize('kursus.atur-harga');

        $course = $this->kursusDariId($id, 'kursus.atur-harga');

        if ($course === null) {
            return;
        }

        $course->status = $course->status === 'published' ? 'draft' : 'published';
        $course->save();

        // Paket E (E20): kursus yang baru terbit mendapat salinan WebP thumbnail (kursus draf tidak diproses). Tidak pernah melempar.
        if ($course->status === 'published') {
            ProgramFlyerCopies::refresh($course);
        }

        session()->flash('success', 'Course status updated to ' . ucfirst($course->status) . '.');
    }

    public function addTakeaway()
    {
        if (!empty(trim($this->new_takeaway))) {
            $this->key_takeaways[] = trim($this->new_takeaway);
            $this->new_takeaway = '';
        }
    }

    public function removeTakeaway($index)
    {
        if (isset($this->key_takeaways[$index])) {
            unset($this->key_takeaways[$index]);
            $this->key_takeaways = array_values($this->key_takeaways);
        }
    }

    /**
     * Pilihan instruktur di modal kursus: akun admin/instruktur yang AKTIF (akun nonaktif tidak muncul di pilihan; instruksi 3.3),
     * ditambah instruktur kursus yang sedang diedit bila ia nonaktif, supaya pilihan form tidak kosong atau rusak (dilabeli di tampilan).
     */
    private function pilihanInstruktur()
    {
        $pilihan = User::role(['admin', 'instructor'])->aktif()->get();

        if ($this->courseId) {
            $idSaatIni = Course::whereKey($this->courseId)->value('instructor_id');
            $saatIni = $idSaatIni !== null && ! $pilihan->contains('id', $idSaatIni) ? User::find($idSaatIni) : null;

            if ($saatIni !== null) {
                $pilihan->push($saatIni);
            }
        }

        return $pilihan;
    }

    public function render()
    {
        $query = Course::with('category', 'instructor')->withCount('enrollments');

        // Cakupan daftar: admin melihat semua kursus, instruktur hanya miliknya
        $lihatSemua = Gate::allows('kursus.lihat-semua');

        if (! $lihatSemua) {
            $query->where('instructor_id', Auth::id());
        }

        // Search filter
        if ($this->search) {
            $query->where('title', 'like', '%' . $this->search . '%');
        }

        // Status filter
        if ($this->statusFilter) {
            $query->where('status', $this->statusFilter);
        }

        $courses = $query->latest()->paginate(10);
        $categories = Cache::remember('categories', 3600, fn() => Category::all());
        $instructors = $lihatSemua ? $this->pilihanInstruktur() : collect();

        return view('livewire.admin.course-manager', [
            'courses' => $courses,
            'categories' => $categories,
            'instructors' => $instructors,
        ])->layout('layouts.admin');
    }
}
