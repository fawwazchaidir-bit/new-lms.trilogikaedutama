<?php

namespace App\Livewire\Admin;

use App\Models\Category;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Transaction;
use App\Rules\MainSiteUrl;
use App\Support\ProgramFlyerCopies;
use Livewire\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use App\Support\PublicDiskCleanup;
use App\Livewire\Admin\Concerns\MengotorisasiKursus;

class CourseEdit extends Component
{
    use WithFileUploads;
    use MengotorisasiKursus;

    // Tidak #[Locked]: tes lama (AdminThumbnailTamperCourseEditTest) mengunci pesan "Can't set model properties directly" untuk
    // penulisan atribut model dari klien. Livewire sudah menolak penulisan atribut itu (tanpa aturan validasi) dan id model tidak
    // bisa dialihkan dari klien (diukur saat desain L-13a); kewenangan dibaca ulang di setiap permintaan oleh MengotorisasiKursus.
    public Course $course;

    // Form state
    public $title;
    public $category_id;
    public $description;
    public $long_description;
    public $key_takeaways = [];
    public $new_takeaway = '';
    public $price;
    public $status;
    public $thumbnail;
    // Hanya untuk pratinjau di view; diisi server dan tidak boleh diubah browser. Tidak pernah menentukan berkas yang
    // dihapus: itu selalu kolom thumbnail baris $course dari database (lihat update()).
    #[Locked]
    public $existingThumbnail;

    // Submission settings
    public $submission_enabled;
    public $submission_deadline;
    public $submission_instructions;
    public $submission_validity_days;
    public $bnsp_certification_link;

    // Paket E (E11): program BNSP terkait untuk blok perbandingan di halaman program (hanya admin)
    public $related_certification_url = '';
    public $certification_price_label = '';
    public $certification_requirements = '';
    public $alumni_discount_percent = '';

    // Paket E (E17): lama akses sekali beli, dalam hari. Kosong = tanpa batas waktu. Hanya admin.
    public $access_duration_days = '';

    // L-3 (integrasi FMS): kode produk FMS, format EL-[program]-[level]. Kosong = kursus tetap bisa dibeli, transaksinya perlu ditinjau. Hanya admin.
    public $fms_product_code = '';

    // Paket E (E12): hanya admin
    public $is_self_paced = false;
    public $material_basis = '';

    protected $rules = [
        'title' => 'required|min:3|max:255',
        'category_id' => 'required|exists:categories,id',
        'description' => 'required|min:10',
        'long_description' => 'nullable|string',
        'key_takeaways' => 'nullable|array',
        'key_takeaways.*' => 'nullable|string',
        'price' => 'required|numeric|min:0',
        'status' => 'required|in:draft,published',
        'thumbnail' => 'nullable|image|max:2048',
        'submission_enabled' => 'boolean',
        'submission_deadline' => 'nullable|date',
        'submission_instructions' => 'nullable|string|max:5000',
        'submission_validity_days' => 'nullable|integer|min:1',
        'bnsp_certification_link' => 'nullable|url|max:500',
        'certification_price_label' => 'nullable|string|max:120',
        'certification_requirements' => 'nullable|string|max:500',
        'alumni_discount_percent' => 'nullable|integer|min:0|max:50',
        'access_duration_days' => 'nullable|integer|min:1|max:3650',
        'fms_product_code' => ['nullable', 'string', 'max:64', 'regex:'.Course::FMS_PRODUCT_CODE_PATTERN],
        'is_self_paced' => 'boolean',
        'material_basis' => 'nullable|string|max:1000',
    ];

    /** L-13a: mengubah info kursus = Gate `kursus.ubah-info` (admin, atau instruktur pemilik yang masih berperan instruktur). */
    protected function gateKursus(): string
    {
        return 'kursus.ubah-info';
    }

    public function mount(Course $course)
    {
        $this->course = $course;

        // Muat awal juga diperiksa (rute dan controller sudah menjaga, tetapi komponen bisa dimuat tanpa rute).
        $this->otorisasiKursus();

        $this->title = $course->title;
        $this->category_id = $course->category_id;
        $this->description = $course->description;
        $this->long_description = $course->long_description ?? '';
        $this->key_takeaways = is_array($course->key_takeaways) ? $course->key_takeaways : [];
        $this->price = $course->price;
        $this->status = $course->status;
        $this->existingThumbnail = $course->thumbnail;

        // Submission settings
        $this->submission_enabled = $course->submission_enabled ?? false;
        $this->submission_deadline = $course->submission_deadline ? $course->submission_deadline->format('Y-m-d\TH:i') : '';
        $this->submission_instructions = $course->submission_instructions ?? '';
        $this->submission_validity_days = $course->submission_validity_days ?? 30;
        $this->bnsp_certification_link = $course->bnsp_certification_link ?? '';

        // Paket E (E11)
        $this->related_certification_url = $course->related_certification_url ?? '';
        $this->certification_price_label = $course->certification_price_label ?? '';
        $this->certification_requirements = $course->certification_requirements ?? '';
        $this->alumni_discount_percent = $course->alumni_discount_percent ?? '';
        $this->access_duration_days = $course->access_duration_days ?? '';
        $this->fms_product_code = $course->fms_product_code ?? '';
        $this->is_self_paced = (bool) $course->is_self_paced;
        $this->material_basis = (string) $course->material_basis;
    }

    // Kepemilikan dicek ulang di setiap permintaan lanjutan oleh trait MengotorisasiKursus (hydrateMengotorisasiKursus):
    // rute hanya dijaga saat halaman dimuat, dan snapshot Livewire tidak kedaluwarsa serta tidak terikat pengguna. Tanpa itu
    // pemilik lama (kursus sudah dipindah) atau pemegang snapshot masih bisa menyimpan unggahan baru dan menghapus thumbnail
    // lama kursus itu. $this->course dimuat ulang dari database di tiap permintaan.

    public function update()
    {
        // Kolom keputusan admin (harga final, status tayang, lama akses, kode FMS, blok sertifikasi, e-learning mandiri)
        // = Gate `kursus.atur-harga`. Instruktur tidak melihatnya dan permintaan yang dipalsukan diabaikan.
        $aturKomersial = Gate::allows('kursus.atur-harga', $this->course);

        // Unique title validation rule (ignoring current course)
        $rules = $this->rules;
        $rules['title'] = 'required|min:3|max:255|unique:courses,title,' . $this->course->id;

        // Paket E (E11): tautan hasil tempel sering membawa spasi di ujung; buang dulu supaya tidak ditolak percuma.
        $this->related_certification_url = trim((string) $this->related_certification_url);

        // L-3: kode produk diketik admin dengan huruf apa saja dan spasi di ujung; disimpan huruf besar (format EL-...).
        $this->fms_product_code = strtoupper(trim((string) $this->fms_product_code));

        // Tautan program BNSP wajib https dan di domain web utama.
        $rules['related_certification_url'] = ['nullable', 'string', 'max:500', new MainSiteUrl];

        // Isian ini hanya milik admin: instruktur tidak melihatnya, jadi nilainya tidak ikut divalidasi.
        if (! $aturKomersial) {
            unset($rules['related_certification_url'], $rules['certification_price_label'], $rules['certification_requirements'], $rules['alumni_discount_percent'], $rules['access_duration_days'], $rules['fms_product_code'], $rules['is_self_paced'], $rules['material_basis']);
        }

        $this->validate($rules);

        // L-9: mengosongkan "Lama akses" saat ada transaksi perpanjangan yang masih hidup menjadikan peserta berbatas tanpa batas begitu transaksi
        // itu dilunasi (CheckoutService menghitung durasi saat pelunasan). Ditolak sebelum apa pun disimpan.
        if ($aturKomersial && $this->clearsAccessDurationWithLiveRenewals()) {
            $this->addError('access_duration_days', 'Lama akses tidak bisa dikosongkan sekarang: masih ada transaksi menunggu pembayaran dari peserta yang aksesnya berbatas pada kursus ini (langsung atau lewat bundel). Bila dilunasi sesudah dikosongkan, peserta itu menjadi tanpa batas waktu. Simpan lagi setelah transaksi itu lunas atau kedaluwarsa (24 jam sejak dibuat), atau isi angka hari.');

            return;
        }

        $data = [
            'title' => $this->title,
            'slug' => Str::slug($this->title),
            'category_id' => $this->category_id,
            'description' => $this->description,
            'long_description' => $this->long_description,
            'key_takeaways' => array_values(array_filter((array) $this->key_takeaways)),
            'price' => $this->price,
            'status' => $this->status,
            'submission_enabled' => $this->submission_enabled,
            'submission_deadline' => $this->submission_deadline ?: null,
            'submission_instructions' => $this->submission_instructions,
            'submission_validity_days' => $this->submission_validity_days,
            'bnsp_certification_link' => $this->bnsp_certification_link ?: null,
        ];

        // Aturan sama dengan CourseManager: status tayang hanya diputuskan admin, dan harga kursus yang sudah
        // terbit juga hanya admin (instruktur hanya mengusulkan harga selama kursus masih draf).
        if (! $aturKomersial) {
            $data['status'] = $this->course->status;
            if (! Gate::allows('kursus.usul-harga', $this->course)) {
                $data['price'] = $this->course->price;
            }
        }

        // Paket E (E11): isi blok perbandingan program BNSP hanya diubah admin (instruktur tidak melihat isiannya dan
        // permintaan yang dipalsukan diabaikan): ini klaim penjualan dan harga, bukan materi kelas.
        if ($aturKomersial) {
            $data['related_certification_url'] = trim((string) $this->related_certification_url) ?: null;
            $data['certification_price_label'] = trim((string) $this->certification_price_label) ?: null;
            $data['certification_requirements'] = trim((string) $this->certification_requirements) ?: null;
            $data['alumni_discount_percent'] = $this->alumni_discount_percent === '' || $this->alumni_discount_percent === null
                ? null
                : (int) $this->alumni_discount_percent;

            // E17: berlaku untuk pembelian berikutnya; enrollment yang sudah ada tidak berubah.
            $data['access_duration_days'] = $this->access_duration_days === '' || $this->access_duration_days === null
                ? null
                : (int) $this->access_duration_days;
            // L-3: kode produk FMS (kosong = null). Berlaku untuk transaksi yang BARU lunas; yang sudah masuk outbox tidak berubah.
            // Hanya ditulis bila kolomnya ada (atribut termuat dari database): kode terpasang sebelum migrasi tidak boleh membuat
            // admin gagal menyimpan kursus apa pun.
            if (array_key_exists('fms_product_code', $this->course->getAttributes())) {
                $data['fms_product_code'] = $this->fms_product_code === '' ? null : $this->fms_product_code;
            }
            // E12: penanda e-learning mandiri (Post-Test tanpa batas percobaan) dan "Dasar Materi" untuk halaman 2 sertifikat.
            // Berlaku untuk sertifikat BARU; sertifikat yang sudah terbit tidak berubah.
            $data['is_self_paced'] = (bool) $this->is_self_paced;
            $data['material_basis'] = trim((string) $this->material_basis) ?: null;
        }

        // Berkas lama = kolom thumbnail baris database ($this->course dimuat ulang dari database di tiap permintaan), bukan
        // nilai dari klien, dan baru dihapus sesudah baris menunjuk berkas baru.
        $oldThumbnail = $this->course->thumbnail;
        $newThumbnail = $this->thumbnail ? ($this->thumbnail->store('thumbnails', 'public') ?: null) : null;
        if ($newThumbnail) {
            $data['thumbnail'] = $newThumbnail;
        }

        try {
            $this->course->update($data);
        } catch (\Throwable $e) {
            // Gagal menyimpan (mis. slug kembar): unggahan baru dibuang, berkas lama dibiarkan.
            PublicDiskCleanup::discardUnreferenced($newThumbnail, fn () => Course::where('thumbnail', $newThumbnail)->exists());

            throw $e;
        }

        PublicDiskCleanup::deleteReplaced($oldThumbnail, $newThumbnail);
        $this->existingThumbnail = $this->course->thumbnail;

        // Paket E (E20): salinan WebP thumbnail untuk halaman program, dibuat SESUDAH data tersimpan. Tidak pernah melempar.
        ProgramFlyerCopies::refresh($this->course);

        // Reset file input
        $this->thumbnail = null;

        session()->flash('success', 'Course updated successfully.');
    }

    /**
     * L-9: apakah penyimpanan ini mengosongkan "Lama akses" (nilai tersimpan > 0 menjadi kosong) sementara ada transaksi pending yang masih
     * hidup milik peserta berbatas pada kursus ini, langsung atau lewat bundel yang memuatnya? "Masih hidup" memakai aturan
     * CheckoutService::discardIfStale (dibuat <= 24 jam lalu, atau bertanda perlu tinjauan: tidak dibuang otomatis). Hanya peserta
     * berbatas yang terancam kehilangan batasnya; pembeli baru dan peserta tanpa batas tidak, jadi transaksi mereka tidak menahan.
     * Kursus yang memang sudah tanpa lama akses tidak diperiksa (bukan pengosongan), supaya menyimpan kolom lain tidak ikut gagal.
     */
    private function clearsAccessDurationWithLiveRenewals(): bool
    {
        $stored = array_key_exists('access_duration_days', $this->course->getAttributes()) ? (int) $this->course->access_duration_days : 0;

        if ($stored <= 0 || ! ($this->access_duration_days === '' || $this->access_duration_days === null)) {
            return false;
        }

        $courseId = $this->course->id;
        $limitedBuyers = Enrollment::where('course_id', $courseId)->enrolled()->whereNotNull('expires_at')->select('user_id');

        return Transaction::query()
            ->where('status', 'pending')
            ->whereIn('user_id', $limitedBuyers)
            ->where(fn ($q) => $q->where('course_id', $courseId)
                ->orWhereIn('bundle_id', DB::table('bundle_course')->where('course_id', $courseId)->select('bundle_id')))
            ->where(fn ($q) => $q->where('created_at', '>', now()->subHours(24))->orWhereNotNull('needs_review_at'))
            ->exists();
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

    public function render()
    {
        return view('livewire.admin.course-edit', [
            'categories' => Cache::remember('categories', 3600, fn() => Category::all())
        ]);
    }
}

