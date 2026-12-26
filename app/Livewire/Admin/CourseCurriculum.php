<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\MengotorisasiKursus;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\PostTestQuestion;
use App\Rules\YoutubeUrl;
use App\Support\PostTestArchiveSchema;
use App\Support\ProgramPage;
use App\Support\RichText;
use App\Support\YouTube;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;

class CourseCurriculum extends Component
{
    use WithFileUploads;
    use MengotorisasiKursus;

    /** L-13a: dikunci; kursus yang dikelola ditetapkan server (mount), bukan payload klien. */
    #[Locked]
    public Course $course;
    
    // Module form state
    public $moduleTitle;
    /** Paket E (E12): judul modul bahasa Inggris untuk halaman 2 sertifikat; kosong = baris keduanya tidak dicetak. */
    public $moduleTitleEn = '';

    // ID dipilih server (openModuleModal/openLessonModal); tidak boleh diubah dari browser.
    #[Locked]
    public $moduleId;
    public $isModuleModalOpen = false;

    // Lesson form state
    #[Locked]
    public $lessonId;

    public $lessonTitle, $lessonType = 'video', $lessonContent, $lessonDuration, $lessonIsPreview = false, $lessonIsBonus = false;
    // New fields for enhanced content
    public $lessonVideoSource = 'url'; // 'url' or 'upload'
    public $lessonFile; // For PDF or Video upload
    public $articleImage; // For Text/Article image insertion
    
    // Quiz settings
    public $quizPassingScore = 70;
    public $quizRetryPolicy = 'unlimited';
    public $quizMaxAttempts = 3;
    public $quizTimeLimit = null;
    public $quizQuestionsPerAttempt = null;
    public $quizCompleteOn = 'pass';
    public $quizShuffleQuestions = true;
    public $quizShowAnswers = 'hide_until_pass';
    
    public $isLessonModalOpen = false;

    #[Locked]
    public $activeModuleId;

    public function mount(Course $course)
    {
        $this->course = $course;

        // L-13a: Gate `kursus.kelola-isi` (admin, atau instruktur pemilik yang masih berperan instruktur). Dicek ulang di
        // SETIAP permintaan lanjutan oleh trait MengotorisasiKursus, bukan hanya saat halaman dimuat.
        $this->otorisasiKursus();
    }

    /** Modul/lesson hanya dari kursus ini: ID mentah dari browser tidak dipercaya (IDOR lintas kursus). */
    private function courseLesson($id): ?Lesson
    {
        return $id ? $this->course->lessons()->whereKey($id)->first() : null;
    }

    // Module Actions
    public function openModuleModal($id = null)
    {
        $this->resetModuleFields();
        if ($id) {
            $module = $this->course->modules()->findOrFail($id);
            $this->moduleId = $module->id;
            $this->moduleTitle = $module->title;
            $this->moduleTitleEn = (string) $module->title_en;
        }
        $this->isModuleModalOpen = true;
    }

    public function closeModuleModal()
    {
        $this->isModuleModalOpen = false;
    }

    public function resetModuleFields()
    {
        $this->moduleId = null;
        $this->moduleTitle = '';
        $this->moduleTitleEn = '';
    }

    public function saveModule()
    {
        $this->validate(['moduleTitle' => 'required|min:3|max:255', 'moduleTitleEn' => 'nullable|string|max:255']);

        $titleEn = trim((string) $this->moduleTitleEn) ?: null;

        if ($this->moduleId) {
            $this->course->modules()->whereKey($this->moduleId)->firstOrFail()->update(['title' => $this->moduleTitle, 'title_en' => $titleEn]);
        } else {
            $maxOrder = $this->course->modules()->max('order') ?? 0;
            $this->course->modules()->create([
                'title' => $this->moduleTitle,
                'title_en' => $titleEn,
                'order' => $maxOrder + 1
            ]);
        }

        $this->closeModuleModal();
        $this->course->refresh();
        session()->flash('success', 'Module saved successfully.');
    }

    public function deleteModule($id)
    {
        // Hanya modul milik kursus ini
        $module = $this->course->modules()->whereKey($id)->first();
        if (!$module) {
            $this->toast('error', 'Modul tidak ditemukan.');
            return;
        }

        $counts = $this->moduleQuestionCounts([$module->id])[$module->id] ?? ['aktif' => 0, 'arsip' => 0];

        // Modul = Unit Kompetensi: jangan hapus bila masih dipakai SOAL AKTIF Bank Soal Post-Test (soal akan diam-diam menjadi
        // "belum dipetakan" dan ikut di setiap percobaan, dan kuota per UK hilang). Soal ARSIP tidak menghalangi: ia tidak pernah
        // diundi dan tetap tersimpan untuk riwayat nilai (course_module_id menjadi NULL lewat nullOnDelete).
        if ($counts['aktif'] > 0) {
            $this->toast('error', self::moduleBlockedMessage($module->title, $counts['aktif']),
                route('admin.courses.post-test', $this->course), 'Buka Post-Test');
            return;
        }

        $lessons = $module->lessons()->count();
        $module->delete();
        $this->course->refresh();
        $this->toast('success', "Modul \"{$module->title}\" dan {$lessons} pelajarannya dihapus."
            .($counts['arsip'] > 0 ? " {$counts['arsip']} soal arsip dari UK ini tetap tersimpan untuk riwayat nilai." : ''));
    }

    /**
     * Alasan modul tidak bisa dihapus (dipakai soal AKTIF). Kata "arsipkan" hanya disebut bila fitur arsip sudah aktif: sebelum
     * migrasi kolom arsip dijalankan (kode terpasang lebih dulu) menyarankannya menyesatkan karena tombol Arsipkan belum ada.
     * Dipakai juga oleh view (tombol hapus yang diblokir di sisi klien), supaya teksnya satu sumber.
     */
    public static function moduleBlockedMessage(string $title, int $aktif): string
    {
        $saran = PostTestArchiveSchema::ready() ? 'Pindahkan, arsipkan, atau hapus' : 'Pindahkan atau hapus';

        return "Modul \"{$title}\" dipakai {$aktif} soal Bank Soal Post-Test dan tidak bisa dihapus. {$saran} soalnya di menu Post-Test dulu.";
    }

    /**
     * Soal Post-Test per modul dalam SATU kueri agregat (tanpa kueri per modul): ['aktif' => n, 'arsip' => m] per id modul.
     * Hanya soal AKTIF yang menghalangi hapus modul dan yang tampil di lencana "Dipakai N soal Post-Test".
     *
     * @param  array<int,int>  $moduleIds
     * @return array<int, array{aktif:int,arsip:int}>
     */
    protected function moduleQuestionCounts(array $moduleIds): array
    {
        if ($moduleIds === []) {
            return [];
        }

        $query = PostTestQuestion::whereIn('course_module_id', $moduleIds)->groupBy('course_module_id');

        // Kode terpasang sebelum migrasi kolom arsip: semua soal dihitung aktif (aturan lama).
        $rows = PostTestArchiveSchema::ready()
            ? $query->selectRaw('course_module_id, COUNT(CASE WHEN archived_at IS NULL THEN 1 END) AS aktif, COUNT(CASE WHEN archived_at IS NOT NULL THEN 1 END) AS arsip')->get()
            : $query->selectRaw('course_module_id, COUNT(*) AS aktif, 0 AS arsip')->get();

        return $rows->mapWithKeys(fn ($r) => [(int) $r->course_module_id => ['aktif' => (int) $r->aktif, 'arsip' => (int) $r->arsip]])->all();
    }

    /** Notifikasi `fixed` di layar (komponen <x-admin.toast> di layout admin): terlihat tanpa scroll, juga untuk modul di urutan bawah. */
    protected function toast(string $type, string $message, ?string $url = null, ?string $urlLabel = null): void
    {
        $this->dispatch('toast', type: $type, message: $message, url: $url, urlLabel: $urlLabel);
    }

    // Lesson Reordering
    public function moveLessonUp($lessonId)
    {
        $lesson = $this->courseLesson($lessonId);
        if (!$lesson) return;

        $previousLesson = Lesson::where('module_id', $lesson->module_id)
            ->where('order', '<', $lesson->order)
            ->orderBy('order', 'desc')
            ->first();

        if ($previousLesson) {
            $tempOrder = $lesson->order;
            $lesson->order = $previousLesson->order;
            $previousLesson->order = $tempOrder;
            $lesson->save();
            $previousLesson->save();
        }

        $this->course->refresh();
    }

    public function moveLessonDown($lessonId)
    {
        $lesson = $this->courseLesson($lessonId);
        if (!$lesson) return;

        $nextLesson = Lesson::where('module_id', $lesson->module_id)
            ->where('order', '>', $lesson->order)
            ->orderBy('order', 'asc')
            ->first();

        if ($nextLesson) {
            $tempOrder = $lesson->order;
            $lesson->order = $nextLesson->order;
            $nextLesson->order = $tempOrder;
            $lesson->save();
            $nextLesson->save();
        }

        $this->course->refresh();
    }

    public function updateLessonOrder($orderedIds)
    {
        $ownIds = $this->course->lessons()->pluck('lessons.id')->all();

        foreach ((array) $orderedIds as $index => $lessonId) {
            if (in_array((int) $lessonId, $ownIds, true)) {
                Lesson::where('id', $lessonId)->update(['order' => $index + 1]);
            }
        }
        $this->course->refresh();
    }

    // Lesson Actions
    public function openLessonModal($moduleId, $id = null)
    {
        $this->resetLessonFields();
        $this->activeModuleId = $this->course->modules()->findOrFail($moduleId)->id;
        if ($id) {
            $lesson = $this->course->lessons()->whereKey($id)->firstOrFail();
            $this->lessonId = $lesson->id;
            $this->lessonTitle = $lesson->title;
            $this->lessonType = $lesson->type;
            $this->lessonContent = $lesson->content;
            $this->lessonDuration = $lesson->duration;
            $this->lessonIsPreview = $lesson->is_preview;
            $this->lessonIsBonus = (bool) $lesson->is_bonus;
            
            // Determine video source based on content (simple check if it's a file path or URL)
            // Ideally we'd store 'source_type' in DB, but for now we infer:
            // If type is video and content doesn't start with http, assume upload.
            if ($lesson->type === 'video' && !Str::startsWith($lesson->content, 'http')) {
                $this->lessonVideoSource = 'upload';
            } else {
                $this->lessonVideoSource = 'url';
            }
            
            // Load quiz settings if quiz type
            if ($lesson->type === 'quiz') {
                $this->quizPassingScore = $lesson->passing_score ?? 70;
                $this->quizRetryPolicy = $lesson->quiz_retry_policy ?? 'unlimited';
                $this->quizMaxAttempts = $lesson->quiz_max_attempts ?? 3;
                $this->quizTimeLimit = $lesson->quiz_time_limit;
                $this->quizQuestionsPerAttempt = $lesson->quiz_questions_per_attempt;
                $this->quizCompleteOn = $lesson->quiz_complete_on ?? 'pass';
                $this->quizShuffleQuestions = $lesson->quiz_shuffle_questions ?? true;
                $this->quizShowAnswers = $lesson->quiz_show_answers ?? 'hide_until_pass';
            }
        }
        $this->isLessonModalOpen = true;
    }

    public function closeLessonModal()
    {
        $this->isLessonModalOpen = false;
        // Clean up temporary files if any
        $this->lessonFile = null;
        $this->articleImage = null;
    }

    /**
     * Remove an image from the article content
     */
    public function removeArticleImage($imageUrl)
    {
        if (!$this->lessonContent) {
            return;
        }

        // Find and remove the entire figure/div block containing this image
        $escapedUrl = preg_quote($imageUrl, '/');
        
        // Remove figure blocks with this image
        $this->lessonContent = preg_replace(
            '/<div[^>]*>\\s*<figure[^>]*>\\s*<img[^>]*src=["\']' . $escapedUrl . '["\'][^>]*>.*?<\\/figure>\\s*<br>\\s*<\\/div>/s',
            '',
            $this->lessonContent
        );
        
        // Also try simpler img tag removal if above didn't match
        $this->lessonContent = preg_replace(
            '/<img[^>]*src=["\']' . $escapedUrl . '["\'][^>]*>/s',
            '',
            $this->lessonContent
        );

        // Keamanan: berkas fisik TIDAK dihapus dari sini. $imageUrl dikirim browser, dan article-images/ dipakai bersama
        // semua instruktur serta Help Center: menghapus berdasarkan URL kiriman klien membuat instruktur mana pun bisa
        // menghapus gambar lesson instruktur lain atau gambar halaman publik. Memeriksa bahwa URL itu ada di isi lesson
        // sendiri pun tidak cukup (isi lesson adalah HTML bebas). Gambar dibuang dari isi editor saja; berkas yatim lebih
        // murah daripada tautan putus, dan bisa dibersihkan lewat perintah terjadwal yang membandingkan isi lessons.content.
        session()->flash('success_upload', 'Image removed successfully!');
    }

    public function updatedArticleImage()
    {
        $this->validate([
            'articleImage' => 'image|max:2048', // 2MB Max
        ]);
    }

    public function uploadArticleImage()
    {
        $this->validate([
            'articleImage' => 'required|image|max:2048',
        ]);

        $image = $this->articleImage;
        $originalPath = $image->getRealPath();
        
        // Load image based on mime type
        $mime = getimagesize($originalPath)['mime'];
        $sourceImage = null;
        
        switch ($mime) {
            case 'image/jpeg':
                $sourceImage = imagecreatefromjpeg($originalPath);
                break;
            case 'image/png':
                $sourceImage = imagecreatefrompng($originalPath);
                break;
            case 'image/webp':
                // PHP < 8.1 might have issues with some webp, but acceptable here
                $sourceImage = imagecreatefromwebp($originalPath);
                break;
            case 'image/gif':
                $sourceImage = imagecreatefromgif($originalPath);
                break;
        }

        if (!$sourceImage) {
            $this->addError('articleImage', 'Unsupported image format or corrupt file.');
            return;
        }

        // Processing (Resize & Convert)
        $maxWidth = 1200;
        $width = imagesx($sourceImage);
        $height = imagesy($sourceImage);
        
        $newImage = $sourceImage;

        // Resize if needed
        if ($width > $maxWidth) {
            $newHeight = floor($height * ($maxWidth / $width));
            $newImage = imagecreatetruecolor($maxWidth, $newHeight);
            
            // Preserve transparency for PNG/GIF/WebP
            if ($mime == 'image/png' || $mime == 'image/gif' || $mime == 'image/webp') {
                imagealphablending($newImage, false);
                imagesavealpha($newImage, true);
                $transparent = imagecolorallocatealpha($newImage, 255, 255, 255, 127);
                imagefilledrectangle($newImage, 0, 0, $maxWidth, $newHeight, $transparent);
            }
            
            imagecopyresampled($newImage, $sourceImage, 0, 0, 0, 0, $maxWidth, $newHeight, $width, $height);
        }

        // Generate filename
        $fileName = 'img_' . uniqid() . '.webp';
        $directory = 'public/article-images';
        $fullPath = storage_path('app/' . $directory . '/' . $fileName);
        
        // Ensure directory exists
        if (!file_exists(storage_path('app/' . $directory))) {
            mkdir(storage_path('app/' . $directory), 0755, true);
        }

        // Save as WebP
        imagewebp($newImage, $fullPath, 80); // Quality 80
        
        // Clean up memory
        if ($newImage !== $sourceImage) imagedestroy($newImage);
        imagedestroy($sourceImage);

        // Get public URL
        $url = Storage::url('article-images/' . $fileName);
        
        // Prepend HTML to content (for Trix Editor)
        // Using figure/img tag which Trix handles well
        $htmlImage = "<div><figure class='attachment attachment--preview attachment--png'>
            <img src='{$url}' width='100%' class='rounded-xl shadow-md mb-6'>
            <figcaption class='attachment__caption'></figcaption>
        </figure><br></div>";
        
        $this->lessonContent = $htmlImage . $this->lessonContent;
        
        // Reset input
        $this->articleImage = null;
        session()->flash('success_upload', 'Image inserted at the top successfully!');
    }

    public function resetLessonFields()
    {
        $this->lessonId = null;
        $this->lessonTitle = '';
        $this->lessonType = 'video';
        $this->lessonContent = '';
        $this->lessonDuration = null;
        $this->lessonIsPreview = false;
        $this->lessonIsBonus = false;
        $this->lessonVideoSource = 'url';
        $this->lessonFile = null;
        $this->articleImage = null;
        
        // Reset quiz settings
        $this->quizPassingScore = 70;
        $this->quizRetryPolicy = 'unlimited';
        $this->quizMaxAttempts = 3;
        $this->quizTimeLimit = null;
        $this->quizQuestionsPerAttempt = null;
        $this->quizCompleteOn = 'pass';
        $this->quizShuffleQuestions = true;
        $this->quizShowAnswers = 'hide_until_pass';
    }

    public function saveLesson()
    {
        // lessonId/activeModuleId datang dari browser: hanya lesson dan modul milik kursus ini.
        $oldLesson = null;
        if ($this->lessonId) {
            $oldLesson = $this->course->lessons()->whereKey($this->lessonId)->first();
            if (!$oldLesson) {
                session()->flash('error', 'Lesson tidak ditemukan.');
                return;
            }
        } elseif (!$this->course->modules()->whereKey($this->activeModuleId)->exists()) {
            session()->flash('error', 'Module tidak ditemukan.');
            return;
        }

        $rules = [
            'lessonTitle' => 'required|min:3|max:255',
            'lessonType' => 'required|in:video,text,quiz,document,task',
        ];

        if ($this->lessonType === 'quiz') {
            $rules['quizQuestionsPerAttempt'] = 'nullable|integer|min:1|max:4294967295';
        }

        // Lesson tipe berkas menyimpan path di `content`. Path itu tidak boleh berasal dari properti
        // publik (bisa diubah dari browser): tanpa unggahan baru, pakai nilai lama dari database.
        $isFileType = in_array($this->lessonType, ['document', 'task'], true)
            || ($this->lessonType === 'video' && $this->lessonVideoSource === 'upload');

        // Berkas baru wajib bila lesson baru, ada unggahan, atau jenis lesson berubah saat edit
        // (mis. text -> document, atau video tautan -> video unggahan). Isi lama bukan path berkas.
        $needsNewFile = !$oldLesson
            || $this->lessonFile
            || $oldLesson->type !== $this->lessonType
            || ($this->lessonType === 'video' && Str::startsWith((string) $oldLesson->content, 'http'));

        // Pesan validasi berkas dalam bahasa Indonesia (bawaan Laravel berbahasa Inggris dan memakai KB).
        $messages = [
            'lessonFile.required' => 'Pilih berkas yang akan diunggah.',
            'quizQuestionsPerAttempt.integer' => 'Jumlah soal harus berupa bilangan bulat.',
            'quizQuestionsPerAttempt.min' => 'Jumlah soal minimal 1.',
            'quizQuestionsPerAttempt.max' => 'Jumlah soal melebihi batas penyimpanan.',
        ];

        // Conditional validation
        if ($this->lessonType === 'video') {
            if ($this->lessonVideoSource === 'url') {
                // Paket C7: hanya tautan video YouTube; host lain tidak bisa disematkan ke halaman kelas.
                $rules['lessonContent'] = ['required', new YoutubeUrl()];
            } else {
                if ($needsNewFile) {
                    $rules['lessonFile'] = 'required|mimetypes:video/mp4,video/quicktime|max:51200'; // 50MB max
                    $messages['lessonFile.mimetypes'] = 'Video harus berformat MP4 atau MOV.';
                    $messages['lessonFile.max'] = 'Ukuran video maksimal 50 MB.';
                }
            }
        } elseif ($this->lessonType === 'document') {
             if ($needsNewFile) {
                $rules['lessonFile'] = 'required|mimetypes:application/pdf|max:10240'; // 10MB max
                $messages['lessonFile.mimetypes'] = 'Berkas harus berformat PDF.';
                $messages['lessonFile.max'] = 'Ukuran PDF maksimal 10 MB. Kompres dulu sesuai SOP Kompres PDF Materi, atau pecah per bab.';
             }
        } elseif ($this->lessonType === 'task') {
             if ($needsNewFile) {
                $rules['lessonFile'] = 'required|mimes:pdf,doc,docx,xls,xlsx,zip,rar|max:10240'; // 10MB max
                $messages['lessonFile.mimes'] = 'Format berkas tidak didukung. Gunakan PDF, Word, Excel, ZIP, atau RAR.';
                $messages['lessonFile.max'] = 'Ukuran berkas maksimal 10 MB.';
             }
        } elseif ($this->lessonType === 'text') {
            $rules['lessonContent'] = 'required|min:10';
        }

        $this->validate($rules, $messages);

        // Auto-upload article image if selected but not manually uploaded
        if ($this->lessonType === 'text' && $this->articleImage) {
            $this->uploadArticleImage();
        }

        $content = $this->lessonContent;
        if ($isFileType && !$this->lessonFile) {
            $content = $oldLesson?->content;
        }

        // Paket C7: simpan bentuk kanonik (tanpa ?si=, &list=, &t=, dll.). Kolom `content` tetap berisi URL,
        // jadi deteksi "tautan atau unggahan" (startsWith 'http') di tempat lain tidak berubah.
        if ($this->lessonType === 'video' && $this->lessonVideoSource === 'url') {
            $content = YouTube::canonicalUrl(YouTube::id($this->lessonContent));
        }

        // Paket C6: isi teks adalah HTML dari Trix yang nanti ditampilkan apa adanya ke siswa dan admin,
        // jadi dibersihkan dulu sebelum disimpan (render juga membersihkan, untuk data lama).
        if ($this->lessonType === 'text') {
            $content = RichText::clean($content);

            if (RichText::isBlank($content)) {
                throw ValidationException::withMessages([
                    'lessonContent' => 'Isi lesson kosong setelah elemen yang tidak diizinkan (skrip, iframe, dll.) dibuang.',
                ]);
            }
        }

        // Handle File Uploads
        if ($this->lessonFile) {
            if ($this->lessonType === 'document') {
                $content = $this->lessonFile->store('lesson_documents', 'local');
            } elseif ($this->lessonType === 'task') {
                $content = $this->lessonFile->store('lesson_tasks', 'local');
            } elseif ($this->lessonType === 'video' && $this->lessonVideoSource === 'upload') {
                $content = $this->lessonFile->store('lesson_videos', 'public');
            }
        }

        $data = [
            'title' => $this->lessonTitle,
            'type' => $this->lessonType,
            'content' => $content,
            'duration' => $this->lessonDuration ?? 0,
            'is_preview' => $this->lessonIsPreview,
            // Paket E (E6): penanda bonus untuk klaim "Bonus paket template dokumen" di halaman program.
            'is_bonus' => (bool) $this->lessonIsBonus,
        ];
        
        $data['quiz_questions_per_attempt'] = $this->lessonType === 'quiz' && filled($this->quizQuestionsPerAttempt)
            ? (int) $this->quizQuestionsPerAttempt
            : null;

        // Add quiz-specific settings
        if ($this->lessonType === 'quiz') {
            $data['passing_score'] = $this->quizPassingScore;
            $data['quiz_retry_policy'] = $this->quizRetryPolicy;
            $data['quiz_max_attempts'] = $this->quizRetryPolicy === 'limited' ? $this->quizMaxAttempts : null;
            $data['quiz_time_limit'] = $this->quizTimeLimit ?: null;
            $data['quiz_complete_on'] = $this->quizCompleteOn;
            $data['quiz_shuffle_questions'] = $this->quizShuffleQuestions;
            $data['quiz_show_answers'] = $this->quizShowAnswers;
        }

        if ($oldLesson) {
            // Delete old file if new one uploaded and it was a file path (not URL)
            if ($this->lessonFile && !Str::startsWith($oldLesson->content, 'http') && ($oldLesson->type === 'document' || $oldLesson->type === 'video' || $oldLesson->type === 'task')) {
                 $deleteDisk = $oldLesson->type === 'document' ? 'local' : 'public';
                 Storage::disk($deleteDisk)->delete($oldLesson->content);
            }
            
            $oldLesson->update($data);
        } else {
            $module = $this->course->modules()->whereKey($this->activeModuleId)->firstOrFail();
            $maxOrder = $module->lessons()->max('order') ?? 0;
            $data['slug'] = Str::slug($this->lessonTitle) . '-' . uniqid();
            $data['order'] = $maxOrder + 1;
            $module->lessons()->create($data);
        }

        $this->closeLessonModal();
        $this->course->refresh();
        session()->flash('success', 'Lesson saved successfully.');
    }

    public function deleteLesson($id)
    {
        $lesson = $this->courseLesson($id);
        if (!$lesson) {
            $this->toast('error', 'Pelajaran tidak ditemukan.');
            return;
        }

        // Delete file if exists
        if (!Str::startsWith($lesson->content, 'http') && ($lesson->type === 'document' || $lesson->type === 'video' || $lesson->type === 'task')) {
            $deleteDisk = $lesson->type === 'document' ? 'local' : 'public';
            Storage::disk($deleteDisk)->delete($lesson->content);
        }

        $lesson->delete();
        $this->course->refresh();
        $this->toast('success', "Pelajaran \"{$lesson->title}\" dihapus.");
    }

    public function render()
    {
        $this->course->load(['modules.lessons' => fn ($lessons) => $lessons->withCount('questions')->orderBy('order')]);
        $editingLesson = $this->lessonId
            ? $this->course->modules->flatMap->lessons->firstWhere('id', $this->lessonId)
            : null;

        return view('livewire.admin.course-curriculum', [
            'quizBankSize' => $editingLesson?->questions_count ?? 0,
            'moduleQuestionCounts' => $this->moduleQuestionCounts($this->course->modules->pluck('id')->all()),
            'pratinjau' => $this->pratinjauProgram(),
        ])->layout('layouts.admin');
    }

    /**
     * L-15: video yang tayang sebagai pratinjau di halaman program, dari mana sumbernya, dan catatan untuk modal pelajaran.
     *
     * Dihitung ulang di SETIAP render() dan dikirim sebagai variabel view, BUKAN disimpan di properti publik: properti publik terlihat
     * dan bisa diubah dari browser, dan bisa basi. Karena render() selalu jalan sesudah saveLesson/deleteLesson/updateLessonOrder/
     * moveLesson*, kotak keterangan dan lencana ikut segar tanpa muat ulang halaman. Memakai modul + pelajaran yang sudah dimuat
     * render() (kolom isi ikut), jadi tanpa kueri tambahan. Aturan pemilihan sama persis dengan halaman publik (ProgramPreviewSource).
     *
     * @return array{sumber: array|null, introTerisi: bool, introTidakSah: bool, tayangLessonId: int|null, modal: array{perkenalan: bool, bukanYoutube: bool, lebihAwal: string|null}}
     */
    protected function pratinjauProgram(): array
    {
        $modules = $this->course->modules;
        $sumber = ProgramPage::sumberPratinjau($this->course, $modules);
        $dariPelajaran = ($sumber['sumber'] ?? null) === 'pelajaran';
        $dariPerkenalan = ($sumber['sumber'] ?? null) === 'perkenalan';
        $introTerisi = trim((string) $this->course->intro_video_url) !== '';

        return [
            'sumber' => $sumber,
            'introTerisi' => $introTerisi,
            'introTidakSah' => $introTerisi && ! $dariPerkenalan,
            'tayangLessonId' => $dariPelajaran ? $sumber['lesson_id'] : null,
            'modal' => [
                'perkenalan' => $dariPerkenalan,
                'bukanYoutube' => $this->pelajaranBukanYoutube(),
                'lebihAwal' => $dariPelajaran ? $this->pratinjauLebihAwal($modules, $sumber) : null,
            ],
        ];
    }

    /**
     * Mengikuti isian formulir SAAT INI: jenis dan sumber video langsung (wire:model.live), tautan menyusul saat blur. Pelajaran baru
     * bertipe video + tautan yang masih kosong tidak diberi catatan (YoutubeUrl memaksa tautan YouTube yang sah saat disimpan).
     */
    private function pelajaranBukanYoutube(): bool
    {
        return $this->lessonType !== 'video'
            || $this->lessonVideoSource !== 'url'
            || (trim((string) $this->lessonContent) !== '' && YouTube::id((string) $this->lessonContent) === null);
    }

    /**
     * Judul pelajaran yang tayang bila ia LEBIH AWAL di silabus daripada pelajaran yang sedang dibuka di modal (pelajaran baru dianggap
     * di ujung modul yang dipilih), selain itu null. Pelajaran yang sedang dibuka sendiri yang tayang = null.
     *
     * @param  \Illuminate\Support\Collection<int, CourseModule>  $modules
     * @param  array{lesson_id: int|null, judul: string}  $tayang
     */
    private function pratinjauLebihAwal($modules, array $tayang): ?string
    {
        if ($tayang['lesson_id'] === null || $tayang['lesson_id'] === (int) $this->lessonId) {
            return null;
        }

        // Posisi = [indeks modul, indeks pelajaran] menurut urutan silabus yang sama dengan pemilihan.
        $posisiTayang = $posisiSaya = null;

        foreach ($modules->values() as $m => $module) {
            if ($this->lessonId === null && (int) $this->activeModuleId === (int) $module->id) {
                $posisiSaya = [$m, PHP_INT_MAX];
            }

            foreach ($module->lessons->values() as $l => $lesson) {
                if ((int) $lesson->id === $tayang['lesson_id']) {
                    $posisiTayang = [$m, $l];
                }
                if ($this->lessonId !== null && (int) $lesson->id === (int) $this->lessonId) {
                    $posisiSaya = [$m, $l];
                }
            }
        }

        if ($posisiTayang === null || $posisiSaya === null) {
            return null;
        }

        return ($posisiTayang[0] <=> $posisiSaya[0] ?: $posisiTayang[1] <=> $posisiSaya[1]) < 0 ? $tayang['judul'] : null;
    }
}
