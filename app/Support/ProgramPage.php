<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\PromoCode;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Paket E (E6): semua data halaman program Desain D, dihitung di satu tempat supaya view tetap tipis dan klaim
 * (aturan 7.3) tidak tersebar. Angka modul/pelajaran selalu dari data terbit, bukan teks tetap.
 *
 * Dibangun dari kursus yang sudah dimuat dengan modul + pelajaran (hanya kolom ringan: isi pelajaran, termasuk
 * tautan video dan jalur PDF, TIDAK ikut dimuat). Satu-satunya isi pelajaran yang dibaca adalah tautan YouTube
 * milik pelajaran yang ditandai pratinjau.
 */
class ProgramPage
{
    public bool $isFree;

    public int $listPrice;

    public int $finalPrice;

    /** @var array{code: string, discount: int}|null promo dari ?promo= yang valid untuk kursus ini */
    public ?array $promo = null;

    public ?CarbonInterface $appliedPromoEndsAt = null;

    public int $moduleCount;

    public int $lessonCount;

    /** @var Collection<int, \App\Models\CourseModule> */
    public Collection $modules;

    /** @var array{video_id: string, poster: string, title: string, poster_small?: string}|null */
    public ?array $preview = null;

    public bool $hasBonus = false;

    public bool $hasMaterial = false;

    public bool $hasQuiz = false;

    public bool $quizEveryModule = false;

    /** @var list<string> */
    public array $benefits = [];

    /** @var list<array{q: string, a: string}> */
    public array $faq = [];

    /**
     * Untuk halaman selain halaman program (ringkasan checkout, layar berhasil): memuat modul + pelajaran HANYA kolom ringan
     * bila belum dimuat, supaya klaim (aturan 7.3) dihitung dari sumber yang sama dengan halaman program.
     */
    public static function forCourse(Course $course, bool $enrolled = false, ?string $promoCode = null): self
    {
        // Semua relasi yang dibaca halaman dimuat di sini sekaligus (bukan satu per satu saat dipanggil di dalam view).
        $course->loadMissing([
            'modules.lessons' => fn ($lessons) => $lessons->select(
                'id', 'module_id', 'title', 'slug', 'type', 'duration', 'order', 'is_preview', 'is_bonus'
            ),
            'faqs', 'testimonials', 'instructor.instructorProfile',
        ]);

        return new self($course, $enrolled, $promoCode);
    }

    /** Paket E (E17): kapan masa akses peserta ini habis (null bila tidak habis/bukan peserta); diisi CourseController. */
    public ?\Illuminate\Support\Carbon $accessExpiredAt = null;

    /** Paket E (E17): kapan akses peserta ini habis bila tinggal <= jendela perpanjangan (masih berlaku); null selain itu. Diisi CourseController. */
    public ?\Illuminate\Support\Carbon $accessExpiresAt = null;

    /**
     * L-9: batas akses peserta ini bila akses sudah habis atau tinggal <= jendela perpanjangan TETAPI kursus tidak dapat diperpanjang di
     * LMS (Course::renewableInLms()): tanpa tombol beli/perpanjang; teks "hubungi admin" dan tautan WhatsApp. Diisi CourseController.
     */
    public ?\Illuminate\Support\Carbon $accessAdminAt = null;

    /** L-9: peserta yang aksesnya sudah habis pada kursus yang tidak dapat diperpanjang di LMS: tidak ada yang bisa dibeli di halaman ini. */
    public function contactAdmin(): bool
    {
        return $this->accessAdminAt !== null && ! $this->enrolled;
    }

    public function __construct(public readonly Course $course, public readonly bool $enrolled = false, ?string $promoCode = null)
    {
        $this->modules = $course->modules;
        $this->moduleCount = $this->modules->count();
        $this->lessonCount = (int) $this->modules->sum(fn ($module) => $module->lessons->count());

        $this->listPrice = (int) round((float) $course->price);
        $this->isFree = $this->listPrice <= 0;
        $this->finalPrice = $this->listPrice;
        $this->applyPromo($promoCode);

        $this->scanLessons();

        $this->benefits = ProgramClaims::benefits($course, $this->hasBonus);
        $this->faq = $this->buildFaq();
    }

    // ------------------------------------------------------------------ harga

    /** Harga setelah promo hanya untuk tampilan; checkout tetap sumber kebenaran (CheckoutService::applyPromoCode). */
    private function applyPromo(?string $code): void
    {
        $code = strtoupper(trim((string) $code));

        if ($code === '' || strlen($code) > 50 || $this->isFree) {
            return;
        }

        $promo = PromoCode::where('code', $code)->first();

        if (! $promo || ! $promo->isValid($this->listPrice)) {
            return;
        }

        // Sama dengan CheckoutService::assertPromoAppliesTo: promo yang dibatasi ke kursus tertentu hanya berlaku di sana.
        if ($promo->courses()->exists() && ! $promo->courses()->whereKey($this->course->id)->exists()) {
            return;
        }

        $discount = min($this->listPrice, (int) round($promo->calculateDiscount($this->listPrice)));

        if ($discount > 0) {
            $this->promo = ['code' => $promo->code, 'discount' => $discount];
            $this->appliedPromoEndsAt = $promo->end_date;
            $this->finalPrice = max(0, $this->listPrice - $discount);
        }
    }

    // ------------------------------------------------------------------ data pelajaran

    private function scanLessons(): void
    {
        $modulesWithQuiz = 0;

        foreach ($this->modules as $module) {
            $moduleHasQuiz = false;

            foreach ($module->lessons as $lesson) {
                $this->hasBonus = $this->hasBonus || (bool) $lesson->is_bonus;
                $this->hasMaterial = $this->hasMaterial || in_array($lesson->type, ['video', 'document'], true);
                $moduleHasQuiz = $moduleHasQuiz || $lesson->type === 'quiz';
            }

            $modulesWithQuiz += $moduleHasQuiz ? 1 : 0;
        }

        $this->hasQuiz = $modulesWithQuiz > 0;
        $this->quizEveryModule = $this->moduleCount > 0 && $modulesWithQuiz === $this->moduleCount;

        $this->preview = $this->resolvePreview();
    }

    /**
     * Video pratinjau halaman publik. Aturan pemilihannya ada di ProgramPreviewSource (dipakai juga oleh tampilan admin); di sini
     * hanya pembacaan isi pelajaran (satu kueri per pelajaran video bertanda, karena kolom isi tidak dimuat halaman) dan sampulnya.
     * Hanya ID video ini yang pernah sampai ke halaman: tautan video, PDF, dan isi pelajaran lain tidak.
     */
    private function resolvePreview(): ?array
    {
        $pilihan = ProgramPreviewSource::pilih($this->course, $this->modules, fn (Lesson $lesson) => Lesson::whereKey($lesson->id)->value('content'));

        if ($pilihan === null) {
            return null;
        }

        // L-15: sampul unggahan disajikan dari salinan WebP yang dikecilkan bila ada (ProgramPoster); selain itu berkas asli, aset config,
        // atau thumbnail YouTube. `poster_small` (salinan 640 px untuk kartu ponsel, S20) hanya ada bila salinannya ada.
        $poster = ProgramPoster::resolve($this->course);

        return [
            'video_id' => $pilihan['video_id'],
            'poster' => $poster['url'] ?? 'https://i.ytimg.com/vi/'.$pilihan['video_id'].'/hqdefault.jpg',
            'title' => $pilihan['judul'],
        ] + ($poster !== null && $poster['small'] !== null ? ['poster_small' => $poster['small']] : []);
    }

    /**
     * L-15: video yang SEKARANG tayang sebagai pratinjau di halaman program, untuk tampilan admin (Kurikulum, isi program). Aturan
     * yang sama persis dengan halaman publik karena memanggil ProgramPreviewSource::pilih() juga.
     *
     * $modules = modul + pelajaran yang sudah dimuat pemanggil (Kurikulum memuat kolom penuh, termasuk `content`, jadi tanpa kueri
     * tambahan). Tanpa itu dimuat modulKandidat(): dua kueri ringan. Sengaja BUKAN `new ProgramPage`: konstruktornya menjalankan promo,
     * FAQ, dan klaim (puluhan kueri pada kursus besar) yang tidak dibutuhkan admin.
     *
     * @return array{sumber: 'perkenalan'|'pelajaran', video_id: string, judul: string, lesson_id: int|null}|null
     */
    public static function sumberPratinjau(Course $course, ?iterable $modules = null, bool $denganPerkenalan = true): ?array
    {
        return ProgramPreviewSource::pilih(
            $course,
            $modules ?? self::modulKandidat($course),
            // Pengaman: modul gaya halaman publik tidak memuat kolom `content`. Membaca atribut yang tidak ada akan diam-diam
            // dianggap "tidak ada tautan"; jatuh ke kueri supaya hasilnya tetap benar.
            fn (Lesson $lesson) => array_key_exists('content', $lesson->getAttributes())
                ? $lesson->content
                : Lesson::whereKey($lesson->id)->value('content'),
            $denganPerkenalan,
        );
    }

    /** L-15: pelajaran yang akan tayang bila Video perkenalan dikosongkan (null = belum ada pelajaran video YouTube bertanda pratinjau). */
    public static function pelajaranPratinjau(Course $course, ?iterable $modules = null): ?array
    {
        return self::sumberPratinjau($course, $modules, false);
    }

    /**
     * L-15: modul kursus dengan HANYA pelajaran video bertanda pratinjau (kandidat pratinjau), lengkap dengan isinya. Tidak mengubah
     * relasi pada $course.
     *
     * @return Collection<int, \App\Models\CourseModule>
     */
    public static function modulKandidat(Course $course): Collection
    {
        return $course->modules()
            ->with(['lessons' => fn ($lessons) => $lessons->where('is_preview', true)->where('type', 'video')])
            ->get();
    }

    // ------------------------------------------------------------------ konten

    /**
     * Baris di bagian "Lihat Isi Kelas". Format selalu benar ("video & PDF per modul"); kuis hanya disebut sesuai data
     * ("di setiap modul" hanya bila setiap modul punya kuis); bonus hanya bila pelajaran bonus ada.
     *
     * @return list<string>
     */
    public function classLines(): array
    {
        $lines = [];

        if ($this->hasMaterial) {
            $lines[] = 'Video pembelajaran & materi PDF per modul';
        }

        if ($this->quizEveryModule) {
            $lines[] = 'Kuis di setiap modul untuk mengukur pemahaman';
        } elseif ($this->hasQuiz) {
            $lines[] = 'Kuis untuk mengukur pemahaman';
        }

        if ($this->hasBonus) {
            $lines[] = (string) ProgramContent::get($this->course, 'class_bonus_text', 'Bonus paket template dokumen');
        }

        return $lines;
    }

    /**
     * Kalimat pengantar "Isi Kelas", dibentuk dari data (aturan 7.3): "kuis di setiap modul" hanya bila setiap modul
     * punya kuis, dan kalimat bonus hanya bila ada pelajaran bonus. Null bila tidak ada yang bisa dikatakan dengan benar.
     */
    public function classIntro(): ?string
    {
        if ($this->moduleCount === 0) {
            return null;
        }

        $intro = 'Materi disusun per modul'.($this->quizEveryModule ? ', dengan kuis di setiap modul.' : '.');

        if ($this->hasBonus) {
            $intro .= ' Bonus template siap pakai untuk dokumen pelatihan Anda.';
        }

        return $intro;
    }

    /** @return list<array{title: string, text: string, image: ?string, image_alt: string}> kartu "Apa yang akan dipelajari" yang punya isi */
    public function learnCards(): array
    {
        $cards = [];

        foreach ((array) ProgramContent::get($this->course, 'learn_cards', []) as $card) {
            $title = trim((string) ($card['title'] ?? ''));
            $text = trim((string) ($card['text'] ?? ''));

            if ($title === '' || $text === '') {
                continue;
            }

            $cards[] = [
                'title' => $title,
                'text' => $text,
                'image' => ProgramContent::image($card['image'] ?? null),
                'image_alt' => (string) ($card['image_alt'] ?? $title),
            ];
        }

        return $cards;
    }

    /** @return list<string> */
    public function persona(): array
    {
        return array_values(array_filter(array_map('trim', array_map('strval', (array) ProgramContent::get($this->course, 'persona', [])))));
    }

    /**
     * Subjudul hero: config per slug; bila kosong, deskripsi singkat kursus dari admin (teks biasa, dipotong). Dengan begitu
     * kursus tanpa isi config tidak kehilangan deskripsinya (audit E6-1).
     */
    public function subtitle(): ?string
    {
        $subtitle = trim((string) ProgramContent::get($this->course, 'subtitle', ''));

        if ($subtitle === '') {
            $plain = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $this->course->description)));
            $subtitle = \Illuminate\Support\Str::limit($plain, 297);
        }

        return $subtitle !== '' ? $subtitle : null;
    }

    /**
     * Daftar manfaat dari admin (`courses.key_takeaways`) untuk kursus TANPA kartu materi di config: dipakai sebagai daftar
     * "Apa yang Akan Anda Pelajari?". Teks biasa; view meng-escape-nya.
     *
     * @return list<string>
     */
    public function learnItems(): array
    {
        if ($this->learnCards() !== []) {
            return [];
        }

        return array_slice(array_values(array_filter(array_map(
            fn ($item) => trim((string) $item),
            is_array($this->course->key_takeaways) ? $this->course->key_takeaways : []
        ))), 0, 12);
    }

    /**
     * Bagian "Tentang kelas" dari `long_description` (teks biasa, di-escape view), HANYA untuk kursus tanpa config sendiri.
     * Untuk kursus yang sudah punya isi sendiri (config per slug atau isian admin E5) tidak ditampilkan: isinya masih bisa memuat klaim BNSP (pekerjaan konten E0).
     */
    public function aboutText(): ?string
    {
        if (ProgramContent::hasOwnContent($this->course)) {
            return null;
        }

        $text = trim((string) $this->course->long_description);

        return $text !== '' ? $text : null;
    }

    /**
     * Promo aktif yang terhubung ke kursus ini (pivot course_promo_code), maksimal 2, yang masih bisa dipakai untuk harga
     * sekarang. Promo yang sedang diterapkan lewat ?promo= tidak diulang. Sama dengan aturan CheckoutService.
     *
     * @return list<PromoCode>
     */
    public function promos(): array
    {
        if ($this->isFree) {
            return [];
        }

        $applied = $this->promo['code'] ?? null;

        return $this->course->promos()->where('is_active', true)->orderBy('id')->get()
            ->filter(fn (PromoCode $promo) => $promo->code !== $applied && $promo->isValid($this->listPrice))
            ->take(2)->values()->all();
    }

    /** Judul hasil (H1). Bila tidak ada, H1 = judul kursus dan tidak ada baris kicker. */
    public function headline(): ?string
    {
        $headline = trim((string) ProgramContent::get($this->course, 'headline', ''));

        return $headline !== '' ? $headline : null;
    }

    public function certificationUrl(): ?string
    {
        return ProgramClaims::certificationUrl($this->course);
    }

    public function whatsappInhouseUrl(): ?string
    {
        return ProgramContent::whatsappUrl('Saya ingin penawaran in-house untuk '.$this->course->title);
    }

    /** Paket E (E8): form permintaan penawaran In-House menggantikan tautan WhatsApp (PROGRAM_INHOUSE_FORM=true). */
    public function inhouseIsForm(): bool
    {
        return (bool) config('program_pages.inhouse_form');
    }

    /** Tujuan "Minta penawaran in-house": form E8 bila dinyalakan, selain itu tautan WhatsApp Gelombang 1 (null bila nomor kosong). */
    public function inhouseUrl(): ?string
    {
        return $this->inhouseIsForm() ? route('inhouse.create', $this->course->slug) : $this->whatsappInhouseUrl();
    }

    public function whatsappAdminUrl(): ?string
    {
        return ProgramContent::whatsappUrl('Halo Admin, saya ingin bertanya tentang '.$this->course->title);
    }

    /** @return list<array{q: string, a: string}> */
    private function buildFaq(): array
    {
        $faq = [];
        $hasCertification = filled($this->course->related_certification_url);

        // FAQ dari admin (E5): bila kursus punya baris sama sekali, daftar itulah yang dipakai (hanya yang aktif; semuanya
        // nonaktif = tidak ada FAQ). Tanpa baris: FAQ dari config.
        $rows = $this->course->faqs;

        if ($rows->isNotEmpty()) {
            foreach ($rows->where('is_active', true) as $row) {
                // Baris yang menjelaskan program BNSP terpisah hanya tampil di kursus yang punya program itu (sama dengan FAQ bawaan).
                if ($row->only_with_certification && ! $hasCertification) {
                    continue;
                }

                $question = trim((string) $row->question);
                $answer = trim((string) $row->answer);

                if ($question !== '' && $answer !== '') {
                    $faq[] = ['q' => $question, 'a' => str_replace('{akses}', $this->accessSentence(), $answer)];
                }
            }

            return $faq;
        }

        foreach ((array) ProgramContent::get($this->course, 'faq', []) as $item) {
            $question = trim((string) ($item['q'] ?? ''));
            $answer = trim((string) ($item['a'] ?? ''));

            if ($question === '' || $answer === '') {
                continue;
            }

            if (! empty($item['only_with_certification']) && ! $hasCertification) {
                continue;
            }

            $faq[] = [
                'q' => $question,
                'a' => str_replace('{akses}', $this->accessSentence(), $answer),
            ];
        }

        return $faq;
    }

    private function accessSentence(): string
    {
        $duration = ProgramClaims::accessDuration($this->course);

        return $duration === 'tanpa batas waktu'
            ? 'Akses kelas tanpa batas waktu setelah pembelian: belajar kapan saja dari HP atau komputer.'
            : "Masa akses kelas {$duration} sejak pembelian: belajar kapan saja dari HP atau komputer.";
    }

    // ------------------------------------------------------------------ konten admin (E5)

    /** @return list<array{name: string, role_org: ?string, quote: string, photo: ?string}> testimoni aktif, berurutan */
    public function testimonials(): array
    {
        return $this->course->testimonials->where('is_active', true)->map(fn ($row) => [
            'name' => trim((string) $row->name),
            'role_org' => filled($row->role_org) ? trim((string) $row->role_org) : null,
            'quote' => trim((string) $row->quote),
            'photo' => $row->photoUrl(),
        ])->filter(fn (array $item) => $item['name'] !== '' && $item['quote'] !== '')->values()->all();
    }

    /** @return array{name: string, title: ?string, bio: ?string, photo: ?string}|null fasilitator, hanya bila profilnya punya isi */
    public function facilitator(): ?array
    {
        $instructor = $this->course->instructor;
        $profile = $instructor?->instructorProfile;

        if (! $instructor || ! $profile || ! $profile->hasContent()) {
            return null;
        }

        return [
            'name' => (string) $instructor->name,
            'title' => filled($profile->title) ? trim((string) $profile->title) : null,
            'bio' => filled($profile->bio) ? trim((string) $profile->bio) : null,
            'photo' => $profile->photoUrl(),
        ];
    }

    /** @return list<string> daftar "Yang Anda dapatkan" dari admin */
    public function includes(): array
    {
        return $this->cleanList($this->course->includes);
    }

    /** @return list<string> daftar "Yang perlu disiapkan" dari admin */
    public function requirements(): array
    {
        return $this->cleanList($this->course->requirements);
    }

    /** Harga coret dari admin: hanya bila lebih besar dari harga kelas (bukan klaim diskon palsu) dan kelas berbayar. */
    public function priceCompare(): ?int
    {
        $compare = (int) round((float) $this->course->price_compare);

        return ! $this->isFree && $compare > $this->listPrice ? $compare : null;
    }

    public function priceNote(): ?string
    {
        $note = trim((string) $this->course->price_note);

        return $note !== '' ? $note : null;
    }

    /** @return list<string> */
    private function cleanList(mixed $items): array
    {
        return array_slice(array_values(array_filter(array_map(
            fn ($item) => trim((string) (is_scalar($item) ? $item : '')),
            is_array($items) ? $items : []
        ), fn (string $item) => $item !== '')), 0, 20);
    }

    // ------------------------------------------------------------------ flyer (E20)

    private ?array $flyer = null;

    private bool $flyerResolved = false;

    /**
     * Flyer kartu beli (E20): isian admin "Flyer program" > `courses.thumbnail` > null (tidak ada elemen, tanpa gambar pengganti).
     * Berkas yang tidak ada di disk atau bukan gambar yang terbaca = null. Halaman memakai salinan WebP bila ada (`url`), klik
     * membuka berkas asli (`full_url`). Dihitung sekali per halaman. Lihat ProgramFlyer untuk penyimpanan dan aturannya.
     *
     * @return array{url: string, full_url: string, width: int, height: int, alt: string, source: 'upload'|'thumbnail', optimized: bool}|null
     */
    public function flyer(): ?array
    {
        if (! $this->flyerResolved) {
            $this->flyer = ProgramFlyer::resolve($this->course);
            $this->flyerResolved = true;
        }

        return $this->flyer;
    }

    /**
     * Perkiraan tinggi (px) isi kartu beli DESKTOP selain gambar flyer, supaya view bisa membatasi tinggi flyer agar kartu sticky
     * muat di layar (butir "selesai bila" E20). Dikalibrasi dengan pengukuran Chromium pada lebar kartu desktop (konstan di >= lg):
     * kartu standar (harga, 2 manfaat, tombol beli, catatan) 370, tautan in-house +87, tiap manfaat ke-3 dst +43, kotak batch dan
     * kuota +69 (salah satu saja +49), harga coret atau harga asli promo +22, catatan harga +21 (+20 bila membungkus), promo terpasang
     * +32 (+49 bila ada batas waktunya), tiap kartu promo +232. Perkiraan, bukan jaminan: teks yang membungkus berbeda dari contoh
     * bisa meleset belasan piksel.
     *
     * L-15: pemutar pratinjau TIDAK menambah apa pun. Di desktop pemutar ada di hero (kolom kiri), bukan di kartu beli; salinan di
     * kartu hanya tampil di ponsel (lg:hidden), tempat batas tinggi flyer ini tidak berlaku. Tambahan +58 untuk tombol pratinjau
     * dibuang karena tombolnya sudah dihapus dari kartu desktop sejak L-14 (usulan S1 audit L-14).
     *
     * @param  int  $promoCards  jumlah kartu promo yang akan dirender di kartu (ProgramPage::promos() sesudah disaring)
     */
    public function flyerReserve(int $promoCards = 0): int
    {
        $reserve = 370;

        if ($this->inhouseUrl() !== null) {
            $reserve += 87;
        }

        $reserve += 43 * max(0, count($this->benefits) - 2);

        if (! $this->isFree) {
            if ($this->promo !== null) {
                $reserve += 22 + 32;
            } elseif ($this->priceCompare() !== null) {
                $reserve += 22;
            }

            if (($note = $this->priceNote()) !== null) {
                $reserve += 21 + (mb_strlen($note) > 45 ? 20 : 0);
            }
        }

        if (! $this->enrolled) {
            $batch = (bool) $this->course->next_batch_at?->isFuture();
            $seats = (int) $this->course->seats_left > 0;

            if ($batch || $seats) {
                $reserve += $batch && $seats ? 69 : 49;
            }

            if ($this->appliedPromoEndsAt?->isFuture()) {
                $reserve += 49;
            }

            $reserve += 232 * max(0, $promoCards);
        }

        return $reserve;
    }

    // ------------------------------------------------------------------ SEO

    /** JSON-LD schema.org `Course` (+ `Offer` IDR) dan `FAQPage` (hanya bila ada FAQ), aman disisipkan di <script>. */
    public function jsonLd(): string
    {
        $url = route('courses.show', $this->course->slug);

        $graph = [[
            '@context' => 'https://schema.org',
            '@type' => 'Course',
            'name' => (string) $this->course->title,
            'description' => $this->subtitle() ?? (string) $this->course->description,
            'url' => $url,
            'inLanguage' => 'id',
            'provider' => ['@type' => 'Organization', 'name' => 'Trilogika Edutama', 'url' => 'https://trilogikaedutama.id'],
            'courseMode' => 'online',
            'offers' => [
                '@type' => 'Offer',
                'category' => 'E-Learning Mandiri',
                'price' => (string) $this->listPrice,
                'priceCurrency' => 'IDR',
                'availability' => 'https://schema.org/InStock',
                'url' => $url,
            ],
        ]];

        if ($this->faq !== []) {
            $graph[] = [
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => array_map(fn (array $item) => [
                    '@type' => 'Question',
                    'name' => $item['q'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['a']],
                ], $this->faq),
            ];
        }

        // HEX_TAG/AMP: isi apa pun (judul dari admin) tidak bisa menutup <script> atau menyisipkan markup.
        return (string) json_encode(
            count($graph) === 1 ? $graph[0] : $graph,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
    }
}
