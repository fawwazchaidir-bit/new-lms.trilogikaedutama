<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\Course;
use App\Rules\NoForbiddenClaims;
use App\Rules\YoutubeUrl;
use App\Support\FlyerOptimizer;
use App\Support\ProgramContent;
use App\Support\ProgramFlyer;
use App\Support\ProgramFlyerCopies;
use App\Support\ProgramPage;
use App\Support\ProgramPoster;
use App\Support\ProgramPosterCopies;
use App\Support\ProgramUploads;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Paket E (E5): isi halaman program Desain D yang diisi admin. Hanya admin (RequiresAdmin berjalan di SETIAP request
 * Livewire, bukan hanya saat halaman dimuat). Instruktur tidak melihat dan tidak bisa mengubahnya: ini klaim penjualan.
 *
 * Aturan simpan: formulir diisi dengan nilai yang SEKARANG tampil (admin, bila ada; kalau tidak, config). Saat disimpan,
 * sebuah isian hanya ditulis ke database bila (a) sudah pernah tersimpan, atau (b) berbeda dari nilai config. Isian yang
 * dikosongkan padahal config punya isi disimpan sebagai KOSONG yang disengaja: config tidak dipakai lagi dan bagiannya
 * disembunyikan. Isian yang tidak diubah tetap mengikuti config.
 */
class CourseProgramContent extends Component
{
    use RequiresAdmin;
    use WithFileUploads;

    public const MAX_CARDS = 6;

    #[Locked]
    public int $courseId;

    // Teks halaman
    public string $headline = '';
    public string $subtitle = '';
    public string $learn_intro = '';
    public string $persona_intro = '';
    public string $class_bonus_text = '';
    public string $closing_title = '';
    public string $persona_photo_alt = '';
    public string $class_screenshot_alt = '';

    // Daftar
    /** @var list<string> */
    public array $target_audience = [];
    /** @var list<string> */
    public array $requirements = [];
    /** @var list<string> */
    public array $includes = [];
    /** @var list<string> */
    public array $certification_lines = [];
    /** @var list<array{title: string, text: string, image: string, image_alt: string}> */
    public array $learn_cards = [];

    // Gambar (jalur tersimpan; unggahan baru ada di $uploads)
    public string $persona_photo = '';
    public string $class_screenshot = '';
    public string $preview_poster = '';
    public array $uploads = [];

    // Flyer program (E20): satu gambar di kartu beli. Kosong = memakai thumbnail kursus. `flyer` hanya diubah server (Locked),
    // unggahan baru ada di $uploads['flyer'].
    #[Locked]
    public string $flyer = '';
    public string $flyer_alt = '';

    // Teks alt flyer SEPERTI DIMUAT formulir ini (di mount dan sesudah tiap simpan). `flyer_alt` hanya ditulis bila admin mengubahnya di
    // formulir INI (berbeda dari dasar ini) atau sedang mengunggah flyer baru: formulir yang basi (admin lain sudah mengganti alt
    // sesudah formulir dimuat) tidak boleh mengembalikan alt lama hanya karena admin mengubah kolom lain.
    #[Locked]
    public string $flyerAltBase = '';

    // Hanya true bila admin menekan "Hapus flyer" di formulir INI. Formulir basi (flyer '' karena dimuat sebelum ada flyer) tidak
    // boleh menghapus flyer yang diunggah pihak lain sesudahnya, jadi "kosong" saja tidak cukup sebagai tanda hapus.
    #[Locked]
    public bool $flyerRemoved = false;

    // Harga dan jadwal
    public $price_compare = '';
    public string $price_note = '';
    public string $intro_video_url = '';
    public $next_batch_at = '';
    public $seats_left = '';

    public function mount(Course $course): void
    {
        $this->courseId = $course->id;
        $this->fill($this->currentValues($course));
    }

    private function course(): Course
    {
        return Course::findOrFail($this->courseId);
    }

    /** Nilai yang sekarang tampil, dipakai sebagai isi awal formulir. */
    private function currentValues(Course $course): array
    {
        // Teks alternatif wajib: bawaan judul kursus bila flyer ada dan teksnya belum diisi.
        $flyerAlt = $this->storedFlyer($course) !== '' ? (trim((string) ($course->page_content['flyer_alt'] ?? '')) ?: (string) $course->title) : '';
        $text = fn (string $key) => (string) ProgramContent::get($course, $key, '');
        $list = fn (string $key) => array_values(array_map('strval', (array) ProgramContent::get($course, $key, [])));

        $cards = [];
        foreach ((array) ProgramContent::get($course, 'learn_cards', []) as $card) {
            $cards[] = [
                'title' => (string) ($card['title'] ?? ''),
                'text' => (string) ($card['text'] ?? ''),
                'image' => (string) ($card['image'] ?? ''),
                'image_alt' => (string) ($card['image_alt'] ?? ''),
            ];
        }

        return [
            'headline' => $text('headline'),
            'subtitle' => $text('subtitle'),
            'learn_intro' => $text('learn_intro'),
            'persona_intro' => $text('persona_intro'),
            'class_bonus_text' => $text('class_bonus_text'),
            'closing_title' => $text('closing_title'),
            'persona_photo_alt' => $text('persona_photo_alt'),
            'class_screenshot_alt' => $text('class_screenshot_alt'),
            'target_audience' => $list('persona'),
            'requirements' => array_values(array_map('strval', (array) $course->requirements)),
            'includes' => array_values(array_map('strval', (array) $course->includes)),
            'certification_lines' => $list('certification_lines'),
            'learn_cards' => $cards,
            'persona_photo' => $text('persona_photo'),
            'class_screenshot' => $text('class_screenshot'),
            'preview_poster' => $text('preview_poster'),
            'flyer' => $this->storedFlyer($course),
            'flyer_alt' => $flyerAlt,
            'flyerAltBase' => $flyerAlt,
            'price_compare' => $course->price_compare !== null ? (string) (int) round((float) $course->price_compare) : '',
            'price_note' => (string) $course->price_note,
            'intro_video_url' => (string) $course->intro_video_url,
            'next_batch_at' => $course->next_batch_at ? $course->next_batch_at->format('Y-m-d\TH:i') : '',
            'seats_left' => $course->seats_left !== null ? (string) $course->seats_left : '',
        ];
    }

    /** Jalur flyer unggahan yang tersimpan ('' bila belum ada). */
    private function storedFlyer(Course $course): string
    {
        $path = is_array($course->page_content) ? ($course->page_content['flyer'] ?? '') : '';

        return is_string($path) ? $path : '';
    }

    protected function rules(): array
    {
        $claims = [new NoForbiddenClaims($this->courseId)];
        // Teks alt gambar tidak memuat frasa BNSP, tetapi tetap tidak boleh menjanjikan hal yang belum ada (klaim bersyarat).
        $altClaims = [new NoForbiddenClaims($this->courseId, conditionalOnly: true)];

        return [
            'headline' => ['nullable', 'string', 'max:160', ...$claims],
            'subtitle' => ['nullable', 'string', 'max:300', ...$claims],
            'learn_intro' => ['nullable', 'string', 'max:200', ...$claims],
            'persona_intro' => ['nullable', 'string', 'max:300', ...$claims],
            // Teks rincian bonus ini hanya tampil bila kursus punya pelajaran bonus (ProgramPage::classLines), jadi syarat "bonus" sudah dijaga di tampilan.
            'class_bonus_text' => ['nullable', 'string', 'max:200', new NoForbiddenClaims($this->courseId, except: ['bonus'])],
            'closing_title' => ['nullable', 'string', 'max:120', ...$claims],
            'persona_photo_alt' => ['nullable', 'string', 'max:160', ...$altClaims],
            'class_screenshot_alt' => ['nullable', 'string', 'max:160', ...$altClaims],
            'flyer_alt' => ['nullable', 'string', 'max:160', ...$altClaims],
            'target_audience' => ['array', 'max:12'],
            'target_audience.*' => ['nullable', 'string', 'max:80', ...$claims],
            'requirements' => ['array', 'max:10'],
            'requirements.*' => ['nullable', 'string', 'max:160', ...$claims],
            'includes' => ['array', 'max:12'],
            'includes.*' => ['nullable', 'string', 'max:160', ...$claims],
            // Baris klaim blok perbandingan BNSP: memang membicarakan program BNSP (sesi live, sertifikat kompetensi), jadi
            // tidak dipindai frasa terlarang; admin bertanggung jawab atas kebenarannya.
            'certification_lines' => ['array', 'max:4'],
            'certification_lines.*' => ['nullable', 'string', 'max:140'],
            'learn_cards' => ['array', 'max:'.self::MAX_CARDS],
            'learn_cards.*.title' => ['nullable', 'string', 'max:80', ...$claims],
            'learn_cards.*.text' => ['nullable', 'string', 'max:220', ...$claims],
            'learn_cards.*.image_alt' => ['nullable', 'string', 'max:160', ...$altClaims],
            'uploads.*' => ProgramUploads::IMAGE_RULES,
            'price_compare' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'price_note' => ['nullable', 'string', 'max:160', ...$claims],
            'intro_video_url' => ['nullable', 'string', 'max:255', new YoutubeUrl],
            'next_batch_at' => ['nullable', 'date'],
            'seats_left' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }

    // ------------------------------------------------------------------ daftar dinamis

    public function addItem(string $list): void
    {
        if (in_array($list, ['target_audience', 'requirements', 'includes', 'certification_lines'], true)) {
            $this->{$list}[] = '';
        }
    }

    public function removeItem(string $list, int $index): void
    {
        if (in_array($list, ['target_audience', 'requirements', 'includes', 'certification_lines'], true) && isset($this->{$list}[$index])) {
            unset($this->{$list}[$index]);
            $this->{$list} = array_values($this->{$list});
        }
    }

    public function addCard(): void
    {
        if (count($this->learn_cards) < self::MAX_CARDS) {
            $this->learn_cards[] = ['title' => '', 'text' => '', 'image' => '', 'image_alt' => ''];
        }
    }

    public function removeCard(int $index): void
    {
        if (isset($this->learn_cards[$index])) {
            // Berkas gambarnya baru dihapus saat Simpan (purgeUnreferenced): bila admin batal, gambar tetap utuh.
            unset($this->learn_cards[$index], $this->uploads['card_'.$index]);
            $this->learn_cards = array_values($this->learn_cards);
            $this->uploads = [];
        }
    }

    /** Kosongkan satu gambar (disimpan sebagai kosong yang disengaja saat Simpan). */
    public function removeImage(string $slot): void
    {
        if (in_array($slot, ['persona_photo', 'class_screenshot', 'preview_poster'], true)) {
            $this->{$slot} = '';
            unset($this->uploads[$slot]);
        } elseif ($slot === 'flyer') {
            // Berkas lama baru dihapus saat Simpan; setelah itu halaman kembali memakai thumbnail kursus.
            $this->flyer = '';
            $this->flyerRemoved = true;
            unset($this->uploads['flyer']);
        } elseif (preg_match('/^card_(\d+)$/', $slot, $m) === 1 && isset($this->learn_cards[(int) $m[1]])) {
            $this->learn_cards[(int) $m[1]]['image'] = '';
            unset($this->uploads[$slot]);
        }
    }

    /** Hapus semua isian admin: halaman kembali memakai config (cadangan) sepenuhnya. */
    public function resetToDefaults(): void
    {
        $course = $this->course();
        $hadFlyer = $this->storedFlyer($course) !== '';
        $this->deleteStoredUploads($course);

        // Catatan salinan WebP thumbnail (E20) dibuat sistem, bukan isian admin: tetap ada supaya halaman tidak kembali ke berkas besar.
        // persist() membawa catatan TERBARU dari baris segar (bukan dari bacaan di atas).
        $this->persist($course, [
            'headline' => null, 'target_audience' => null, 'requirements' => null, 'includes' => null,
            'price_compare' => null, 'price_note' => null, 'intro_video_url' => null, 'next_batch_at' => null,
            'seats_left' => null, 'page_content' => null,
        ]);

        // Flyer unggahan hilang: halaman kembali ke thumbnail. Salinan thumbnail yang tertunda selama flyer ada (thumbnail diganti saat itu)
        // dibuat sekarang, supaya halaman tidak jatuh ke berkas asli. Sesudah data tersimpan; tidak pernah melempar.
        if ($hadFlyer) {
            ProgramFlyerCopies::refresh($course);
        }

        $this->uploads = [];
        $this->flyerRemoved = false;
        $this->fill($this->currentValues($course->fresh()));
        session()->flash('program_content_status', 'Isian admin dihapus. Halaman memakai isi bawaan.');
    }

    // ------------------------------------------------------------------ simpan

    public function save(): void
    {
        $this->validate();

        // Flyer (E20): berkas harus benar-benar gambar yang terbaca (ukurannya dipakai untuk width/height); diperiksa SEBELUM apa pun disimpan.
        if (isset($this->uploads['flyer']) && ! $this->readableFlyerUpload()) {
            $this->addError('uploads.flyer', 'Berkas flyer bukan gambar yang sah atau rusak. Unggah ulang jpg, png, atau webp.');

            return;
        }

        $course = $this->course();
        $prefix = ProgramUploads::prefix($course->id);
        $hadFlyer = $this->storedFlyer($course) !== '';

        // Jalur gambar dari formulir tidak dipercaya: hanya yang sama dengan gambar yang SEKARANG tampil (admin atau config)
        // atau unggahan kursus ini yang boleh bertahan; selain itu dianggap kosong.
        $this->sanitizeImagePaths($course);

        // Flyer (E20) diproses sesudah isian lain; unggahannya diambil sebelum $this->uploads dikosongkan di bawah.
        $flyerUpload = $this->uploads['flyer'] ?? null;

        // Unggahan baru: simpan, ganti jalur, hapus berkas unggahan lama (aset config tidak pernah dihapus).
        $posterUploaded = isset($this->uploads['preview_poster']);
        $posterCopy = null;
        foreach (['persona_photo', 'class_screenshot', 'preview_poster'] as $slot) {
            if (isset($this->uploads[$slot])) {
                ProgramUploads::delete($this->{$slot}, $prefix);
                $this->{$slot} = ProgramUploads::store($this->uploads[$slot], ProgramUploads::directory($course->id));
            }
        }
        // L-15: salinan WebP (lebar maks 1280 px) untuk sampul yang baru diunggah; halaman menyajikan salinan ini, berkas asli tetap
        // disimpan. Tidak pernah melempar: gagal atau salinan tidak lebih ringan = tanpa catatan, halaman memakai berkas asli.
        if ($posterUploaded) {
            $made = ProgramPosterCopies::make($course->id, $this->preview_poster);
            $posterCopy = $made['status'] === ProgramPosterCopies::CREATED ? $made['record'] : null;
        }
        foreach ($this->learn_cards as $i => $card) {
            if (isset($this->uploads['card_'.$i])) {
                ProgramUploads::delete($card['image'] ?? null, $prefix);
                $this->learn_cards[$i]['image'] = ProgramUploads::store($this->uploads['card_'.$i], ProgramUploads::directory($course->id));
            }
        }
        $this->uploads = [];

        // Berkas unggahan yang tidak lagi dirujuk (gambar dikosongkan/diganti) dibersihkan dari disk.
        $this->purgeUnreferenced($course);

        $content = is_array($course->page_content) ? $course->page_content : [];
        $columns = [];

        $values = [
            'headline' => trim($this->headline),
            'subtitle' => trim($this->subtitle),
            'learn_intro' => trim($this->learn_intro),
            'persona_intro' => trim($this->persona_intro),
            'class_bonus_text' => trim($this->class_bonus_text),
            'closing_title' => trim($this->closing_title),
            'persona_photo_alt' => trim($this->persona_photo_alt),
            'class_screenshot_alt' => trim($this->class_screenshot_alt),
            'persona' => $this->cleanList($this->target_audience),
            'certification_lines' => $this->cleanList($this->certification_lines),
            'learn_cards' => $this->cleanCards(),
            'persona_photo' => trim($this->persona_photo),
            'class_screenshot' => trim($this->class_screenshot),
            'preview_poster' => trim($this->preview_poster),
        ];

        foreach ($values as $key => $value) {
            if (! $this->shouldStore($course, $key, $value)) {
                // Tidak berbeda dari config dan belum pernah disimpan: tetap mengikuti config.
                continue;
            }

            if (isset(ProgramContent::COLUMN_KEYS[$key])) {
                $columns[ProgramContent::COLUMN_KEYS[$key]] = $value === '' ? '' : $value;
            } else {
                $content[$key] = $value;
            }
        }

        // Daftar yang hanya ada di admin (tanpa padanan config): NULL bila tidak pernah diisi, daftar kosong bila dikosongkan.
        foreach (['requirements' => $this->requirements, 'includes' => $this->includes] as $column => $list) {
            $clean = $this->cleanList($list);
            $columns[$column] = $clean === [] && $course->getAttribute($column) === null ? null : $clean;
        }

        $content = $this->applyFlyer($course, $content, $flyerUpload);
        [$content, $staleCopy] = $this->applyPosterCopy($course, $content, $posterUploaded, $posterCopy);

        $columns['page_content'] = $content === [] ? null : $content;
        $columns['price_compare'] = $this->price_compare === '' || $this->price_compare === null ? null : round((float) $this->price_compare, 2);
        $columns['price_note'] = trim($this->price_note) !== '' ? trim($this->price_note) : null;
        $columns['intro_video_url'] = trim($this->intro_video_url) !== '' ? trim($this->intro_video_url) : null;
        $columns['next_batch_at'] = $this->next_batch_at ? $this->next_batch_at : null;
        $columns['seats_left'] = $this->seats_left === '' || $this->seats_left === null ? null : (int) $this->seats_left;

        $this->persist($course, $columns);

        // Salinan sampul yang tidak lagi dipakai (sampul diganti atau dihapus) dibuang SESUDAH catatan baru tersimpan.
        ProgramPoster::forgetFiles($staleCopy, $course->id);

        // "Hapus flyer" mengembalikan halaman ke thumbnail. Selama flyer unggahan ada, thumbnail yang diganti tidak dibuatkan salinan (tidak
        // ada yang memakainya), jadi salinannya dibuat sekarang supaya halaman tidak jatuh ke berkas asli. Hanya saat flyer baru saja hilang;
        // sesudah data tersimpan dan di luar transaksi; tidak pernah melempar, dan murah bila catatan masih berlaku.
        if ($hadFlyer && ! (is_string($content['flyer'] ?? null) && $content['flyer'] !== '')) {
            ProgramFlyerCopies::refresh($course);
        }

        $this->flyerRemoved = false;
        $this->fill($this->currentValues($course->fresh()));
        session()->flash('program_content_status', 'Isi halaman program disimpan.');
    }

    /**
     * Tulis akhir ke baris kursus. `page_content` di $columns disusun dari bacaan di AWAL simpanan, sedangkan unggah + konversi WebP
     * memakan waktu: perintah `program:flyers` atau penyimpanan lain bisa mencatat `flyer_thumb` di jendela itu, dan menulis seluruh
     * `page_content` dari bacaan lama akan menghapusnya. Karena itu penulisan memakai transaksi + baca-ulang terkunci, dan HANYA kunci
     * `flyer_thumb` (milik sistem, bukan isian admin) dibawa dari baris segar: ada di baris segar = dipakai, tidak ada = dibuang.
     * Isian lain tetap perilaku lama (formulir menang). Kursus yang dihapus di jendela itu menghasilkan 404, bukan penulisan diam-diam.
     *
     * @param  array<string, mixed>  $columns
     */
    private function persist(Course $course, array $columns): void
    {
        DB::transaction(function () use ($course, $columns) {
            $fresh = Course::whereKey($course->id)->lockForUpdate()->firstOrFail();
            $record = is_array($fresh->page_content) ? ($fresh->page_content['flyer_thumb'] ?? null) : null;

            $content = is_array($columns['page_content'] ?? null) ? $columns['page_content'] : [];

            // L-15: catatan salinan sampul yang dicatat perintah `program:posters` di jendela konversi, untuk sampul yang SAMA, dibawa dari
            // baris segar (formulir yang tidak memilikinya tidak boleh menghapusnya). Catatan untuk sampul lain tidak dibawa.
            $freshPoster = is_array($fresh->page_content) ? ($fresh->page_content[ProgramPoster::KEY] ?? null) : null;

            if (! array_key_exists(ProgramPoster::KEY, $content) && is_array($freshPoster) && is_string($content['preview_poster'] ?? null)
                && ($freshPoster['source'] ?? null) === substr($content['preview_poster'], 8)) {
                $content[ProgramPoster::KEY] = $freshPoster;
            }

            if ($record === null) {
                unset($content['flyer_thumb']);
            } else {
                $content['flyer_thumb'] = $record;
            }

            $columns['page_content'] = $content === [] ? null : $content;

            $course->forceFill($columns)->save();
        });
    }

    /**
     * L-15: jaga catatan salinan sampul (`preview_poster_web`) sejalan dengan `preview_poster`. Unggahan baru = catatan baru (atau tanpa
     * catatan bila konversi gagal atau salinan tidak lebih ringan); sampul dikosongkan atau diganti tanpa unggahan = catatan dibuang;
     * selain itu catatan dibiarkan. Mengembalikan [content, catatan lama yang berkasnya harus dihapus SESUDAH penyimpanan].
     *
     * @param  array<string, mixed>  $content
     * @param  array<string, mixed>|null  $newRecord
     * @return array{0: array<string, mixed>, 1: array<string, mixed>|null}
     */
    private function applyPosterCopy(Course $course, array $content, bool $uploaded, ?array $newRecord): array
    {
        $old = is_array($course->page_content) ? ($course->page_content[ProgramPoster::KEY] ?? null) : null;
        $poster = is_string($content['preview_poster'] ?? null) ? $content['preview_poster'] : '';
        $stale = null;

        if ($uploaded) {
            $stale = $old;
            unset($content[ProgramPoster::KEY]);

            if ($newRecord !== null) {
                $content[ProgramPoster::KEY] = $newRecord;
                // Nama berkas deterministik: salinan baru bisa memakai jalur yang sama dengan yang lama; jangan hapus yang baru dipakai.
                $stale = $this->withoutPaths($old, $newRecord);
            }
        } elseif ($old !== null && ($poster === '' || ($old['source'] ?? null) !== substr($poster, 8))) {
            $stale = $old;
            unset($content[ProgramPoster::KEY]);
        }

        return [$content, $stale];
    }

    /** Catatan salinan lama tanpa varian yang jalurnya sama dengan catatan baru (berkas itu dipakai catatan baru). */
    private function withoutPaths(mixed $old, array $new): ?array
    {
        if (! is_array($old)) {
            return null;
        }

        foreach (ProgramPoster::VARIANTS as $variant) {
            if (($old[$variant]['path'] ?? null) === ($new[$variant]['path'] ?? false)) {
                $old[$variant] = null;
            }
        }

        return $old;
    }

    private function readableFlyerUpload(): bool
    {
        $info = @getimagesizefromstring((string) $this->uploads['flyer']->get());

        return is_array($info) && ($info[0] ?? 0) > 0 && ($info[1] ?? 0) > 0;
    }

    /**
     * Flyer program (E20): unggah/ganti (berkas lama, asli dan salinan WebP, dihapus), hapus (kembali ke thumbnail), atau biarkan.
     * Ukuran asli dicatat untuk width/height; salinan WebP lebar maks 800 dibuat saat disimpan. Konversi yang gagal tidak
     * menggagalkan simpan: halaman memakai berkas asli dan peringatan dicatat di log.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    private function applyFlyer(Course $course, array $content, mixed $uploaded): array
    {
        $hasStored = is_string($content['flyer'] ?? null) && $content['flyer'] !== '';

        if ($uploaded === null) {
            if ($this->flyerRemoved) {
                // Admin menekan "Hapus flyer": berkas lama hilang, halaman kembali ke thumbnail.
                return $hasStored ? ProgramFlyer::forgetUpload($content, $course->id) : $content;
            }

            if ($this->flyer === '' || ! $hasStored) {
                // Formulir basi: dimuat sebelum ada flyer (flyer yang diunggah pihak lain sesudahnya tidak disentuh), atau flyer
                // sudah dihapus pihak lain (tidak ada yang diperbarui teks alternatifnya).
                return $content;
            }
        }

        if ($uploaded !== null) {
            // Simpan yang baru lebih dulu, baru hapus yang lama: gagal menyimpan tidak membuat flyer lama hilang.
            $path = ProgramUploads::store($uploaded, ProgramFlyer::directory($course->id));
            $diskPath = substr($path, 8);

            $copy = app(FlyerOptimizer::class)->make($diskPath, ProgramFlyer::directory($course->id), pathinfo($diskPath, PATHINFO_FILENAME).'-web');
            $size = isset($copy['source_width']) ? [$copy['source_width'], $copy['source_height']] : ProgramFlyer::dimensions($diskPath);

            $content = ProgramFlyer::forgetUpload($content, $course->id);
            $content['flyer'] = $path;
            $content['flyer_width'] = (int) ($size[0] ?? 0);
            $content['flyer_height'] = (int) ($size[1] ?? 0);

            if ($copy['status'] === 'copy') {
                $content['flyer_web'] = ['path' => 'storage/'.$copy['path'], 'width' => $copy['width'], 'height' => $copy['height']];
            }
        }

        // Teks alternatif wajib: bawaan judul kursus. (Sudah dipindai aturan klaim di validate().) Ditulis hanya untuk flyer yang baru
        // diunggah atau bila admin mengubahnya di formulir INI; kalau tidak, alt yang sekarang tersimpan dibiarkan (mungkin sudah
        // diganti admin lain sesudah formulir ini dimuat), kecuali belum ada sama sekali.
        $typed = trim($this->flyer_alt);

        if ($uploaded !== null || $typed !== $this->flyerAltBase) {
            $content['flyer_alt'] = $typed !== '' ? $typed : (string) $course->title;
        } elseif (trim((string) ($content['flyer_alt'] ?? '')) === '') {
            $content['flyer_alt'] = (string) $course->title;
        }

        return $content;
    }

    private function sanitizeImagePaths(Course $course): void
    {
        $prefix = ProgramUploads::prefix($course->id);
        $current = array_filter(array_map('strval', [
            ProgramContent::get($course, 'persona_photo'), ProgramContent::get($course, 'class_screenshot'), ProgramContent::get($course, 'preview_poster'),
            ...array_map(fn ($card) => $card['image'] ?? '', (array) ProgramContent::get($course, 'learn_cards', [])),
        ]));
        $allowed = fn (string $path) => $path === '' || in_array($path, $current, true) || str_starts_with($path, $prefix) && ! str_contains($path, '..');

        foreach (['persona_photo', 'class_screenshot', 'preview_poster'] as $slot) {
            $this->{$slot} = $allowed(trim($this->{$slot})) ? trim($this->{$slot}) : '';
        }
        foreach ($this->learn_cards as $i => $card) {
            $path = trim((string) ($card['image'] ?? ''));
            $this->learn_cards[$i]['image'] = $allowed($path) ? $path : '';
        }
    }

    /** Tulis ke database hanya bila sudah pernah tersimpan atau berbeda dari config. */
    private function shouldStore(Course $course, string $key, mixed $value): bool
    {
        if (ProgramContent::stored($course, $key)[0]) {
            return true;
        }

        return $this->normalize($value) !== $this->normalize(ProgramContent::configValue($course, $key));
    }

    private function normalize(mixed $value): mixed
    {
        if (is_array($value)) {
            // Daftar dibandingkan menurut urutan; peta (mis. kartu materi) menurut kunci, tidak peduli urutan kuncinya.
            if (! array_is_list($value)) {
                ksort($value);

                return array_map(fn ($item) => $this->normalize($item), $value);
            }

            return array_map(fn ($item) => $this->normalize($item), $value);
        }

        return trim((string) $value);
    }

    /** @return list<string> */
    private function cleanList(array $items): array
    {
        return array_values(array_filter(array_map(fn ($item) => trim((string) $item), $items), fn (string $item) => $item !== ''));
    }

    /** @return list<array{title: string, text: string, image: string, image_alt: string}> kartu yang punya judul dan teks */
    private function cleanCards(): array
    {
        $cards = [];

        foreach ($this->learn_cards as $card) {
            $title = trim((string) ($card['title'] ?? ''));
            $text = trim((string) ($card['text'] ?? ''));

            if ($title === '' && $text === '') {
                continue;
            }

            $cards[] = [
                'title' => $title,
                'text' => $text,
                'image' => trim((string) ($card['image'] ?? '')),
                'image_alt' => trim((string) ($card['image_alt'] ?? '')) ?: $title,
            ];
        }

        return $cards;
    }

    /** Hapus unggahan lama di disk yang tidak lagi dirujuk formulir (diganti atau dikosongkan). */
    private function purgeUnreferenced(Course $course): void
    {
        $prefix = ProgramUploads::prefix($course->id);
        $content = is_array($course->page_content) ? $course->page_content : [];
        $old = array_filter([
            $content['persona_photo'] ?? null, $content['class_screenshot'] ?? null, $content['preview_poster'] ?? null,
            ...array_map(fn ($card) => $card['image'] ?? null, (array) ($content['learn_cards'] ?? [])),
        ]);
        $now = array_filter([$this->persona_photo, $this->class_screenshot, $this->preview_poster, ...array_column($this->learn_cards, 'image')]);

        foreach (array_diff($old, $now) as $path) {
            ProgramUploads::delete($path, $prefix);
        }
    }

    private function deleteStoredUploads(Course $course): void
    {
        $prefix = ProgramUploads::prefix($course->id);
        $content = is_array($course->page_content) ? $course->page_content : [];

        foreach (['persona_photo', 'class_screenshot', 'preview_poster'] as $slot) {
            ProgramUploads::delete($content[$slot] ?? null, $prefix);
        }
        foreach ((array) ($content['learn_cards'] ?? []) as $card) {
            ProgramUploads::delete($card['image'] ?? null, $prefix);
        }

        ProgramFlyer::forgetUpload($content, $course->id);
        ProgramPoster::forgetFiles($content[ProgramPoster::KEY] ?? null, $course->id);
    }

    public function render()
    {
        $course = $this->course();

        return view('livewire.admin.course-program-content', [
            'imageUrls' => [
                'persona_photo' => ProgramContent::image($this->persona_photo),
                'class_screenshot' => ProgramContent::image($this->class_screenshot),
                'preview_poster' => ProgramContent::image($this->preview_poster),
                'flyer' => ProgramContent::image($this->flyer),
            ],
            // Flyer bawaan (thumbnail kursus) yang dipakai halaman selama belum ada unggahan.
            'flyerFallback' => $this->flyer === '' && ProgramFlyer::thumbnailPath($course) !== null
                ? ProgramContent::image('storage/'.ProgramFlyer::thumbnailPath($course)) : null,
            'cardUrls' => array_map(fn ($card) => ProgramContent::image($card['image'] ?? null), $this->learn_cards),
            'slug' => $course->slug,
            'pratinjau' => $this->statusPratinjau($course),
        ]);
    }

    /**
     * L-15: status kolom Video perkenalan menurut data TERSIMPAN (bukan yang sedang diketik): apa yang tayang sekarang di halaman
     * program dan pelajaran mana yang akan tayang bila kolom dikosongkan. Dihitung di render() dan dikirim sebagai variabel view
     * (bukan properti publik: tidak bisa basi dan tidak bisa diubah dari browser), jadi segar sesudah simpan tanpa muat ulang.
     * Dua kueri ringan (modul + pelajaran video bertanda pratinjau saja).
     *
     * @return array{sumber: array|null, pelajaran: array|null, introTidakSah: bool, belumDisimpan: bool}
     */
    protected function statusPratinjau(Course $course): array
    {
        $modules = ProgramPage::modulKandidat($course);
        $sumber = ProgramPage::sumberPratinjau($course, $modules);
        $tersimpan = trim((string) $course->intro_video_url);

        return [
            'sumber' => $sumber,
            'pelajaran' => ProgramPage::pelajaranPratinjau($course, $modules),
            'introTidakSah' => $tersimpan !== '' && ($sumber['sumber'] ?? null) !== 'perkenalan',
            'belumDisimpan' => trim($this->intro_video_url) !== $tersimpan,
        ];
    }
}
