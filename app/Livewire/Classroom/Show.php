<?php

namespace App\Livewire\Classroom;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\QuizAttempt;
use App\Models\PostTest;
use App\Models\LessonTaskSubmission;
use App\Support\AksesKelas;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Computed;

class Show extends Component
{
    use WithFileUploads;

    #[Locked] public Course $course;
    #[Locked] public ?Lesson $activeLesson = null;
    #[Locked] public $progress = [];
    #[Locked] public bool $isEnrolled = false;
    #[Locked] public bool $isPreviewMode = false;
    #[Locked] public bool $quizPassed = false;
    #[Locked] public bool $showSubmission = false; // Flag to show submission page
    #[Locked] public bool $showPostTest = false; // Flag to show post-test page
    #[Locked] public ?PostTest $postTest = null;
    #[Locked] public bool $showPreTest = false; // Flag to show pre-test page
    #[Locked] public ?PostTest $preTest = null;
    public bool $showCompletionModal = false;
    #[Locked] public ?array $certificateData = null;
    #[Locked] public bool $hasCompletedPreTest = false;

    // Task Lesson Properties
    public $taskFile;
    public $taskNotes;
    #[Locked] public ?LessonTaskSubmission $studentSubmission = null;
    public string $successMessage = '';

    /** Paket E (E17): tanggal habisnya masa akses peserta ini (Y-m-d H:i:s UTC) bila enrollment-nya sudah kedaluwarsa. */
    #[Locked] public ?string $accessExpiredAt = null;

    /** E17: batas akses peserta ini (Y-m-d H:i:s UTC) bila berbatas; dan apakah sudah di dalam jendela perpanjangan. */
    #[Locked] public ?string $accessUntil = null;
    #[Locked] public bool $canRenew = false;

    /**
     * Setiap permintaan Livewire berikutnya (klik "selesai", kirim tugas, dst.) memeriksa ulang akses dari database: tab yang
     * masih terbuka setelah masa akses habis (atau enrollment dibatalkan) tidak boleh terus menyimpan progres atau tugas.
     */
    public function hydrate(): void
    {
        // N5: pratinjau staf juga diperiksa ulang di SETIAP permintaan. Snapshot milik staf yang dipakai ulang (replay), kursus yang
        // kembali menjadi draf di tengah sesi, kepemilikan yang berpindah, atau peran yang dicabut tidak boleh terus membuka kelas.
        // Model kursus dimuat ulang dari basis data oleh Livewire, jadi status dan instructor_id yang dibaca adalah yang terbaru.
        if ($this->isPreviewMode) {
            abort_unless(Gate::allows('kursus.lihat-kelas', $this->course), 403);
        }

        if ($this->isEnrolled && ! $this->isPreviewMode) {
            abort_unless(
                \App\Models\Enrollment::userHasAccess(auth()->id(), $this->course->id),
                403,
                $this->course->renewableInLms()
                    ? 'Masa akses kelas ini sudah berakhir. Muat ulang halaman untuk memperpanjang akses.'
                    : 'Masa akses kelas ini sudah berakhir. Hubungi admin untuk perpanjangan.'
            );
        }
    }

    /** Tolak akses ke bagian kelas: pesan khusus bila masa akses habis, selain itu pesan umum. Arahkan ke halaman program (tombol beli/perpanjang). */
    private function denyAccess(string $generic)
    {
        $renewable = $this->course->renewableInLms();

        session()->flash('error', $this->accessExpiredAt
            ? ($renewable
                ? 'Masa akses kelas berakhir pada '.\Illuminate\Support\Carbon::parse($this->accessExpiredAt, 'UTC')->timezone('Asia/Jakarta')->translatedFormat('d F Y').'. Perpanjang akses untuk melanjutkan belajar.'
                : \App\Support\AccessRenewal::adminMessage(\Illuminate\Support\Carbon::parse($this->accessExpiredAt, 'UTC')))
            : $generic);

        // L-9: halaman program kursus yang tidak terbit 404; peserta yang aksesnya habis di kursus seperti itu diantar ke dasbor.
        return redirect()->to($this->accessExpiredAt ? \App\Support\AccessRenewal::landingUrl($this->course) : route('courses.show', $this->course->slug));
    }

    public function mount(Course $course, $lesson = null)
    {
        $this->course = $course;
        $userId = auth()->id();
        $user = auth()->user();

        // N5: staf membuka kelas lewat Gate `kursus.lihat-kelas` (admin: semua kursus; instruktur: kursus miliknya atau yang sudah tayang).
        // Staf yang ditolak dan tidak punya enrollment mendapat 403 (tanpa membaca apa pun dari kursus); yang punya enrollment
        // belajar sebagai peserta (progres dicatat). Peserta memakai aturan enrollment yang sudah ada.
        $akses = AksesKelas::untuk($user, $course);
        abort_if($akses === AksesKelas::DITOLAK, 403, 'Anda tidak berwenang membuka kelas ini.');

        if ($akses === AksesKelas::STAF) {
            $this->isPreviewMode = true;
            $this->isEnrolled = true; // Treat as enrolled for UI purposes
        } else {
            // Check if already enrolled
            $enrollment = \App\Models\Enrollment::where('user_id', $userId)
                ->where('course_id', $this->course->id)
                ->grantsAccess()
                ->first();
            $this->isEnrolled = $enrollment !== null;

            // E17: "Akses berlaku s.d. {tanggal}" di halaman kelas, dan tombol Perpanjang Akses bila tinggal <= jendela perpanjangan.
            if ($enrollment?->expires_at) {
                $this->accessUntil = $enrollment->expires_at->copy()->timezone('UTC')->format('Y-m-d H:i:s');
                $this->canRenew = $enrollment->inRenewalWindow();
            }

            // E17: terdaftar tetapi masa aksesnya habis -> materi terkunci (pratinjau tetap), pesan memuat tanggal habisnya.
            if (! $this->isEnrolled && $userId) {
                $this->accessExpiredAt = \App\Models\Enrollment::where('user_id', $userId)
                    ->where('course_id', $this->course->id)
                    ->expired()
                    ->value('expires_at')?->copy()->timezone('UTC')->format('Y-m-d H:i:s');
            }
        }

        // Check pre-test completion status early (needed for lesson accessibility)
        $coursePreTest = $this->course->preTest;
        if ($coursePreTest && $coursePreTest->is_active && $userId) {
            $this->hasCompletedPreTest = \App\Models\PostTestAttempt::where('user_id', $userId)
                ->where('post_test_id', $coursePreTest->id)
                ->whereNotNull('completed_at')
                ->exists();
        } else {
            // No pre-test or not active means no restriction
            $this->hasCompletedPreTest = true;
        }

        // Check if viewing final assignment page
        if ($lesson === 'final-assignment') {
            if (!$this->isEnrolled) {
                return $this->denyAccess('Anda harus bergabung ke course ini untuk mengakses tugas akhir.');
            }

            if (!$this->course->submission_enabled) {
                session()->flash('error', 'Tugas akhir belum diaktifkan untuk course ini.');
                return redirect()->route('classroom.show', $this->course->slug);
            }

            $this->showSubmission = true;
            $this->activeLesson = null;

            // Still load progress for sidebar
            if ($userId) {
                $this->progress = LessonProgress::where('user_id', $userId)
                    ->whereIn('lesson_id', $this->orderedLessons->pluck('id'))
                    ->pluck('is_completed', 'lesson_id')
                    ->toArray();
            }
            return;
        }

        // Check if viewing Post-Test page
        if ($lesson === 'post-test') {
            if (!$this->isEnrolled) {
                return $this->denyAccess('Anda harus bergabung ke course ini untuk mengakses Post-Test.');
            }

            $this->postTest = $this->course->postTest;
            if (!$this->postTest || !$this->postTest->is_active) {
                session()->flash('error', 'Post-Test belum tersedia untuk course ini.');
                return redirect()->route('classroom.show', $this->course->slug);
            }

            // Check if all lessons are completed (kecuali staf dalam mode pratinjau)
            if ($userId && ! $this->isPreviewMode) {
                $totalLessons = $this->orderedLessons->count();
                $this->progress = LessonProgress::where('user_id', $userId)
                    ->whereIn('lesson_id', $this->orderedLessons->pluck('id'))
                    ->pluck('is_completed', 'lesson_id')
                    ->toArray();
                $completedLessons = count(array_filter($this->progress));

                if ($completedLessons < $totalLessons) {
                    session()->flash('error', 'Selesaikan semua materi terlebih dahulu untuk mengakses Post-Test.');
                    return redirect()->route('classroom.show', $this->course->slug);
                }
            }

            $this->showPostTest = true;
            $this->activeLesson = null;

            // Still load progress for sidebar
            if ($userId) {
                $this->progress = LessonProgress::where('user_id', $userId)
                    ->whereIn('lesson_id', $this->orderedLessons->pluck('id'))
                    ->pluck('is_completed', 'lesson_id')
                    ->toArray();
            }
            return;
        }

        // Check if viewing Pre-Test page
        if ($lesson === 'pre-test') {
            if (!$this->isEnrolled) {
                return $this->denyAccess('Anda harus bergabung ke course ini untuk mengakses Pre-Test.');
            }

            $this->preTest = $this->course->preTest;
            if (!$this->preTest || !$this->preTest->is_active) {
                session()->flash('error', 'Pre-Test belum tersedia untuk course ini.');
                return redirect()->route('classroom.show', $this->course->slug);
            }

            $this->showPreTest = true;
            $this->activeLesson = null;

            // Still load progress for sidebar
            if ($userId) {
                $this->progress = LessonProgress::where('user_id', $userId)
                    ->whereIn('lesson_id', $this->orderedLessons->pluck('id'))
                    ->pluck('is_completed', 'lesson_id')
                    ->toArray();
            }
            return;
        }

        // Determine active lesson
        if ($lesson) {
            $this->activeLesson = $this->course->lessons()->where('slug', $lesson)->firstOrFail();

            // Check if lesson is accessible (sequential learning)
            if ($userId && $this->isEnrolled) {
                // Load progress first
                $this->progress = LessonProgress::where('user_id', $userId)
                    ->whereIn('lesson_id', $this->orderedLessons->pluck('id'))
                    ->pluck('is_completed', 'lesson_id')
                    ->toArray();

                $allLessons = $this->orderedLessons;

                if (!$this->isLessonAccessible($this->activeLesson, $allLessons, $this->progress)) {
                    // Check if the block is due to pre-test not completed
                    if (!$this->hasCompletedPreTest) {
                        session()->flash('error', 'Selesaikan Pre-Test terlebih dahulu untuk membuka materi.');
                        return redirect()->route('classroom.show', [$this->course->slug, 'pre-test']);
                    }

                    session()->flash('error', 'Selesaikan materi sebelumnya terlebih dahulu untuk membuka materi ini.');

                    // Redirect to first accessible lesson
                    $firstAccessibleLesson = null;
                    foreach ($allLessons as $l) {
                        if ($this->isLessonAccessible($l, $allLessons, $this->progress)) {
                            $firstAccessibleLesson = $l;
                        } else {
                            break;
                        }
                    }

                    if ($firstAccessibleLesson) {
                        return redirect()->route('classroom.show', [$this->course->slug, $firstAccessibleLesson->slug]);
                    } else {
                        return redirect()->route('classroom.show', $this->course->slug);
                    }
                }
            }
        } else {
            // If pre-test exists and not completed, redirect to pre-test
            if (!$this->hasCompletedPreTest && $this->isEnrolled && !$this->isPreviewMode) {
                $coursePreTest = $this->course->preTest;
                if ($coursePreTest && $coursePreTest->is_active) {
                    $this->showPreTest = true;
                    $this->preTest = $coursePreTest;
                    $this->activeLesson = null;

                    // Load progress for sidebar
                    if ($userId) {
                        $this->progress = LessonProgress::where('user_id', $userId)
                            ->whereIn('lesson_id', $this->orderedLessons->pluck('id'))
                            ->pluck('is_completed', 'lesson_id')
                            ->toArray();
                    }
                    return;
                }
            }

            // Default to first lesson of first module
            $firstModule = $this->course->modules()->orderBy('order')->first();
            if ($firstModule) {
                $this->activeLesson = $firstModule->lessons()->orderBy('order')->first();
            }
        }

        // Access Control Logic
        if (!$this->isEnrolled) {
            // If strictly not enrolled, check if active lesson allows preview
            if ($this->activeLesson && !$this->activeLesson->is_preview) {
                return $this->denyAccess('Anda harus bergabung ke course ini untuk mengakses materi ini.');
            }
            // If it is a preview, allow access but maybe show a banner?
        }

        // Load progress for this user and course (only if enrolled or maybe guest progress?)
        // For now, only load progress if logged in.
        if ($userId) {
            $this->progress = LessonProgress::where('user_id', $userId)
                ->whereIn('lesson_id', $this->orderedLessons->pluck('id'))
                ->pluck('is_completed', 'lesson_id')
                ->toArray();
        }

        // Check if current lesson is a quiz and if user has passed it
        $this->loadQuizStatus();

        // Load student task submission if lesson type is task
        $this->loadStudentSubmission();
    }

    public function loadQuizStatus()
    {
        $this->quizPassed = false;

        if ($this->activeLesson && $this->activeLesson->type === 'quiz') {
            $passingAttempt = QuizAttempt::where('user_id', auth()->id())
                ->where('lesson_id', $this->activeLesson->id)
                ->where('passed', true)
                ->exists();

            $this->quizPassed = $passingAttempt;
        }
    }

    public function loadStudentSubmission()
    {
        $this->studentSubmission = null;
        if ($this->activeLesson && $this->activeLesson->type === 'task') {
            $this->studentSubmission = LessonTaskSubmission::where('user_id', auth()->id())
                ->where('lesson_id', $this->activeLesson->id)
                ->first();
        }
    }

    public function submitTask()
    {
        if (!$this->isEnrolled || $this->isPreviewMode) {
            session()->flash('error', 'Anda tidak dapat mengunggah tugas dalam mode preview atau jika belum bergabung.');
            return;
        }

        if (!$this->activeLesson || $this->activeLesson->type !== 'task') {
            return;
        }

        // Check if already graded (cannot submit if already graded)
        $existing = LessonTaskSubmission::where('user_id', auth()->id())
            ->where('lesson_id', $this->activeLesson->id)
            ->first();
        if ($existing && $existing->status === 'graded') {
            session()->flash('error', 'Tugas Anda sudah dinilai dan tidak dapat diunggah ulang.');
            return;
        }

        // L-16b (U1, disetujui pemilik 25 Des 2026): tugas harian menerima foto JPG/PNG dan batas 10 MB berlaku untuk SEMUA jenis berkas
        // (satu aturan, sama dengan Tugas Akhir). PPT/PPTX tidak ikut. `mimes` memeriksa JENIS ISI berkas bila dikenali (PHP/HTML/SVG/GIF/HEIC
        // bernama .jpg ditolak), tetapi isi yang tidak dikenali (teks biasa, kosong, biner acak) kembali ke EKSTENSI nama berkas: `mimes` BUKAN
        // pemindai konten. Aman karena berkas disimpan di disk privat dengan nama acak dan hanya disajikan sebagai unduhan, tidak pernah dieksekusi.
        // Penyimpanan (disk privat local, lesson_submissions) dan jalur unduh di bawah tidak berubah.
        $this->validate([
            'taskFile' => [
                'required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,zip,rar,jpg,jpeg,png', 'max:10240',
                // `required` dan `file` meloloskan berkas 0 byte (hanya browser yang menolaknya): tolak juga di server.
                function (string $atribut, mixed $nilai, \Closure $gagal) {
                    if ($nilai instanceof \Illuminate\Http\UploadedFile && $nilai->getSize() === 0) {
                        $gagal('Berkas kosong (0 byte). Pilih berkas yang lain.');
                    }
                },
            ],
            'taskNotes' => 'nullable|string|max:1000',
        ], [
            'taskFile.required' => 'Pilih berkas jawaban terlebih dahulu.',
            'taskFile.file' => 'Berkas tidak valid. Pilih ulang berkas Anda.',
            'taskFile.mimes' => 'Jenis berkas tidak didukung. Gunakan PDF, Word, Excel, ZIP, RAR, atau foto JPG/PNG (foto HEIC dari iPhone: ubah ke JPG dulu).',
            'taskFile.max' => 'Ukuran berkas maksimal 10 MB. Perkecil berkas, atau kirim sebagai PDF atau ZIP.',
            'taskNotes.max' => 'Catatan maksimal 1000 karakter.',
        ]);

        // Rapi-rapi K4: berkas LAMA diingat dari baris yang sudah ada (dibaca di atas); dihapus hanya SESUDAH baris menunjuk berkas baru.
        $berkasLama = $existing?->file_path;

        // Store file in secure local storage
        $path = $this->taskFile->store('lesson_submissions', 'local');

        // Save to database
        try {
            $pengumpulan = LessonTaskSubmission::updateOrCreate(
                [
                    'user_id' => auth()->id(),
                    'lesson_id' => $this->activeLesson->id,
                ],
                [
                    'file_path' => $path,
                    'file_name' => $this->taskFile->getClientOriginalName(),
                    'file_type' => $this->taskFile->getMimeType(),
                    'file_size' => $this->taskFile->getSize(),
                    'notes' => $this->taskNotes,
                    'status' => 'pending',
                    'score' => null,
                    'feedback' => null,
                    'graded_at' => null,
                    'graded_by' => null,
                ]
            );
        } catch (\Throwable $e) {
            // Database gagal: buang berkas BARU, berkas lama dibiarkan utuh (pola yang sama dengan Tugas Akhir).
            try {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($path);
            } catch (\Throwable $abaikan) {
            }
            throw $e;
        }

        $this->hapusBerkasTugasLama($berkasLama, $path, $pengumpulan->id);

        // Reset fields
        $this->taskFile = null;
        $this->taskNotes = null;

        // Reload submission
        $this->loadStudentSubmission();

        // Set success message BEFORE potentially-failing calls
        $this->successMessage = 'Tugas berhasil diunggah!';

        // Mark lesson as complete (wrapped in try-catch so errors here
        // don't prevent the success message from displaying)
        try {
            $this->markLessonComplete();
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to mark lesson complete after task submit: ' . $e->getMessage());
        }

        // Dispatch browser event as backup notification
        $this->dispatch('task-submitted');
    }

    /**
     * Hapus berkas tugas harian yang BARU DIGANTI (setelah baris menunjuk berkas baru). Hanya dipanggil internal: protected, supaya tidak
     * menjadi aksi yang bisa dipanggil dari browser. Aman: hanya di bawah lesson_submissions/, hanya bila jalurnya berbeda, hanya bila tidak
     * dirujuk baris lain, dan hanya di disk tempat berkas itu benar-benar ada (local; public untuk data lama). Gagal menghapus tidak
     * menggagalkan pengiriman: cukup dicatat.
     */
    protected function hapusBerkasTugasLama(?string $lama, string $baru, int $barisId): void
    {
        if (!$lama || !$baru || $lama === $baru || !str_starts_with($lama, 'lesson_submissions/') || str_contains($lama, '..')) {
            return;
        }

        if (LessonTaskSubmission::where('file_path', $lama)->where('id', '!=', $barisId)->exists()) {
            return;
        }

        try {
            foreach (['local', 'public'] as $disk) {
                $penyimpanan = \Illuminate\Support\Facades\Storage::disk($disk);
                if ($penyimpanan->exists($lama)) {
                    $penyimpanan->delete($lama);
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal menghapus berkas tugas harian lama: ' . $e->getMessage());
        }
    }

    public function downloadSubmission()
    {
        if (!$this->isEnrolled || !$this->studentSubmission) {
            abort(403, 'Akses ditolak.');
        }

        $path = $this->studentSubmission->file_path;

        if (\Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
            return \Illuminate\Support\Facades\Storage::disk('local')->download($path, $this->studentSubmission->file_name);
        }

        if (\Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
            return \Illuminate\Support\Facades\Storage::disk('public')->download($path, $this->studentSubmission->file_name);
        }

        session()->flash('error_task', 'Berkas tidak ditemukan di server.');
        return;
    }

    /** Hanya dipanggil internal (submitTask). Tidak boleh bisa dipanggil dari browser. */
    protected function markLessonComplete()
    {
        $userId = auth()->id();
        $lessonId = $this->activeLesson->id;

        LessonProgress::updateOrCreate(
            ['user_id' => $userId, 'lesson_id' => $lessonId],
            ['is_completed' => true, 'completed_at' => now()]
        );
        $this->progress[$lessonId] = true;

        // Award points for lesson completion
        try {
            app(\App\Services\PointService::class)->awardLessonComplete($userId, $lessonId);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to award points: ' . $e->getMessage());
        }

        // Check for course completion
        $this->checkCourseCompletion();
    }

    #[On('quiz-submitted')]
    public function onQuizSubmitted()
    {
        // Refresh quiz passed status
        $this->loadQuizStatus();

        // Refresh progress (quiz may have marked lesson as complete)
        $userId = auth()->id();
        if ($userId) {
            $this->progress = LessonProgress::where('user_id', $userId)
                ->whereIn('lesson_id', $this->orderedLessons->pluck('id'))
                ->pluck('is_completed', 'lesson_id')
                ->toArray();
        }
    }

    /**
     * Tandai selesai / batalkan lesson aktif.
     *
     * @param  bool|null  $complete  keadaan tujuan yang dilihat siswa saat menekan tombol (true = "Mark Complete",
     *                               false = "Completed"). Livewire menggabungkan klik-klik dalam 5 ms menjadi SATU permintaan
     *                               berisi beberapa panggilan, jadi klik ganda cepat pada toggle murni menyelesaikan lalu
     *                               langsung membatalkan. Dengan keadaan tujuan, panggilan kedua menjadi no-op (idempoten).
     *                               null = toggle murni (perilaku lama untuk pemanggil lain).
     */
    public function toggleComplete(?bool $complete = null)
    {
        if (!$this->activeLesson)
            return;

        // Admin/Instructor preview mode — don't track progress
        if ($this->isPreviewMode) {
            session()->flash('info', 'Mode preview: progress tidak dicatat.');
            return;
        }

        $userId = auth()->id();
        $lessonId = $this->activeLesson->id;

        // Verify enrollment before tracking
        $isEnrolled = \App\Models\Enrollment::where('user_id', $userId)
            ->where('course_id', $this->course->id)
            ->grantsAccess()
            ->exists();

        if (!$isEnrolled) {
            // Do not track progress for previews if not enrolled
            return;
        }

        // For quiz lessons, check if user has passed
        if ($this->activeLesson->type === 'quiz') {
            $hasPassed = QuizAttempt::where('user_id', $userId)
                ->where('lesson_id', $lessonId)
                ->where('passed', true)
                ->exists();

            if (!$hasPassed) {
                session()->flash('error', 'Anda harus lulus quiz ini terlebih dahulu sebelum bisa menyelesaikan materi.');
                return;
            }
        }

        $isCompleted = isset($this->progress[$lessonId]) && $this->progress[$lessonId];

        // Sudah di keadaan yang dituju tombol (mis. klik kedua dari klik ganda): tidak ada yang perlu diubah.
        // Dibandingkan dengan keadaan yang dilihat siswa (Blade memakai isset pada $progress), sama dengan label tombol.
        if ($complete !== null && $complete === isset($this->progress[$lessonId])) {
            return;
        }

        if ($isCompleted) {
            // Mark incomplete
            LessonProgress::where('user_id', $userId)->where('lesson_id', $lessonId)->delete();
            unset($this->progress[$lessonId]);
        } else {
            // Mark complete
            LessonProgress::updateOrCreate(
                ['user_id' => $userId, 'lesson_id' => $lessonId],
                ['is_completed' => true, 'completed_at' => now()]
            );
            $this->progress[$lessonId] = true;

            // Award points for lesson completion
            app(\App\Services\PointService::class)->awardLessonComplete($userId, $lessonId);

            // Check for course completion
            $this->checkCourseCompletion();

            // Optional: Auto redirect to next lesson?
        }
    }

    public function checkCourseCompletion()
    {
        // E17: hanya peserta yang aksesnya berlaku (atau admin/instruktur di mode pratinjau, yang tidak punya sertifikat sendiri) yang
        // boleh memicu penerbitan. Peserta yang aksesnya habis dan membuka pelajaran pratinjau tidak boleh menerbitkan sertifikat baru.
        if (! $this->isEnrolled || $this->isPreviewMode) {
            return;
        }

        $certService = app(\App\Services\CertificateService::class);
        $userId = auth()->id();

        // E12-1: hitung ulang nilai akhir peserta yang belum bersertifikat sebelum memeriksa kelayakan (kuis yang diperbaiki terhitung).
        $certService->refreshGradeBeforeIssue($userId, $this->course->id);

        if ($certService->hasCompletedCourse($userId, $this->course->id)) {
            // Generate or retrieve certificate
            $certificate = $certService->issueCertificateIfCompleted($userId, $this->course->id);

            if ($certificate) {
                $this->certificateData = [
                    'code' => $certificate->certificate_code,
                    'uuid' => $certificate->uuid,
                    'issued_at' => $certificate->issued_at->format('d F Y'),
                    'download_url' => route('certificate.show', $certificate->uuid),
                ];
                $this->showCompletionModal = true;
            }
        }
    }

    public function closeCompletionModal()
    {
        $this->showCompletionModal = false;
        // Opsional: redirect ke halaman course completed?
        // return redirect()->route('course.completed', $this->course->slug);
    }

    public function getPreviousLessonProperty()
    {
        if (!$this->activeLesson)
            return null;

        $allLessons = $this->orderedLessons;

        $currentIndex = $allLessons->search(function ($lesson) {
            return $lesson->id === $this->activeLesson->id;
        });

        if ($currentIndex === false || $currentIndex === 0) {
            return null;
        }

        return $allLessons[$currentIndex - 1];
    }

    public function getNextLessonProperty()
    {
        if (!$this->activeLesson)
            return null;

        $allLessons = $this->orderedLessons;

        $currentIndex = $allLessons->search(function ($lesson) {
            return $lesson->id === $this->activeLesson->id;
        });

        if ($currentIndex === false || $currentIndex === $allLessons->count() - 1) {
            return null;
        }

        return $allLessons[$currentIndex + 1];
    }

    /**
     * Daftar lesson kursus dalam urutan belajar, TANPA kolom `content`.
     * Satu query per request (di-cache oleh #[Computed]). Sebelumnya daftar ini
     * diambil ulang 6-7x per halaman lengkap dengan isi materi (bisa puluhan MB).
     */
    #[Computed]
    public function orderedLessons()
    {
        return Lesson::query()
            ->select([
                'lessons.id', 'lessons.module_id', 'lessons.title', 'lessons.slug',
                'lessons.type', 'lessons.duration', 'lessons.is_preview', 'lessons.order',
            ])
            ->join('course_modules', 'course_modules.id', '=', 'lessons.module_id')
            ->where('course_modules.course_id', $this->course->id)
            ->orderBy('course_modules.order')
            ->orderBy('lessons.order')
            ->orderBy('lessons.id')
            ->get();
    }

    /**
     * Modul + lesson untuk sidebar: 2 query total (bukan 1 query per modul).
     */
    #[Computed]
    public function modulesWithLessons()
    {
        $lessonsByModule = $this->orderedLessons->groupBy('module_id');

        return $this->course->modules()
            ->orderBy('order')
            ->get(['id', 'course_id', 'title', 'order'])
            ->each(fn ($module) => $module->setRelation('lessons', $lessonsByModule->get($module->id, collect())));
    }

    /**
     * Rekomendasi kursus di modal kelulusan: sekategori yang belum diikuti, dilengkapi kursus terpopuler
     * sampai 3. Logika sama dengan Course\Completion::loadRecommendedCourses(), tetapi mengembalikan model
     * Eloquent (bukan array) karena view memakai $recCourse->slug / ->category. Hanya dipanggil dari render()
     * saat modal tampil, jadi tidak menambah query pada render biasa.
     */
    #[Computed]
    public function recommendedCourses()
    {
        $excludeIds = \App\Models\Enrollment::where('user_id', auth()->id())
            ->pluck('course_id')
            ->push($this->course->id)
            ->all();

        $recommended = Course::with('category')
            ->where('category_id', $this->course->category_id)
            ->whereNotIn('id', $excludeIds)
            ->where('status', 'published')
            ->take(3)
            ->get();

        if ($recommended->count() < 3) {
            $popular = Course::with('category')
                ->whereNotIn('id', array_merge($excludeIds, $recommended->pluck('id')->all()))
                ->where('status', 'published')
                ->withCount('enrollments')
                ->orderBy('enrollments_count', 'desc')
                ->take(3 - $recommended->count())
                ->get();

            $recommended = $recommended->concat($popular);
        }

        return $recommended;
    }

    /**
     * Check if a lesson is accessible (sequential learning)
     */
    public function isLessonAccessible($lesson, $allLessons, $progress)
    {
        // Admin/Instructor can access all lessons
        if ($this->isPreviewMode) {
            return true;
        }

        // Not enrolled users can only access preview lessons
        if (!$this->isEnrolled) {
            return $lesson->is_preview ?? false;
        }

        // Pre-test must be completed before accessing any lesson
        if (!$this->hasCompletedPreTest) {
            return false;
        }

        // Find lesson index in sequential order
        $currentIndex = $allLessons->search(function ($l) use ($lesson) {
            return $l->id === $lesson->id;
        });

        if ($currentIndex === false || $currentIndex === 0) {
            // First lesson is always accessible
            return true;
        }

        // Check if previous lesson is completed
        $previousLesson = $allLessons[$currentIndex - 1];
        return isset($progress[$previousLesson->id]) && $progress[$previousLesson->id];
    }

    #[Layout('layouts.classroom')]
    public function render()
    {
        // Get all lessons in order for accessibility checking
        $allLessons = $this->orderedLessons;

        return view('livewire.classroom.show', [
            'previousLesson' => $this->previousLesson,
            'nextLesson' => $this->nextLesson,
            'allLessons' => $allLessons,
            'recommendedCourses' => $this->showCompletionModal ? $this->recommendedCourses : collect(),
        ]);
    }
}
