<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\InhouseRequest;
use App\Services\InhouseRequestService;
use App\Services\Tracking\ConversionTracker;
use App\Support\Attribution;
use App\Support\Consent;
use App\Support\EmailThrottle;
use App\Support\FormGuard;
use App\Support\PhoneNumber;
use App\Support\ProgramPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Paket E (E8): form "Minta penawaran in-house" (menggantikan tautan WhatsApp Gelombang 1). Terbuka untuk tamu. Honeypot + penanda
 * waktu (FormGuard), batas 5/menit per IP (pembatas 'inhouse-request') dan 3/jam per email (EmailThrottle, dihitung setelah validasi).
 * Permintaan disimpan, lalu dikirim ke SALES_EMAIL lewat antrean (InhouseRequestService). Memicu event Lead (BUKAN Purchase).
 *
 * Seluruhnya MATI sampai `PROGRAM_INHOUSE_FORM=true`: sebelum itu halaman program tetap memakai tautan WhatsApp Gelombang 1 dan
 * rute ini 404.
 */
class InhouseRequestController extends Controller
{
    /** Pengiriman ulang dengan email + instansi yang sama dalam jangka ini dianggap klik ganda/muat ulang: tidak membuat permintaan baru. */
    private const DUPLICATE_WINDOW_MINUTES = 10;

    public function __construct(private InhouseRequestService $requests) {}

    public static function enabled(): bool
    {
        return (bool) config('program_pages.inhouse_form');
    }

    public function create(Request $request, Course $course)
    {
        $this->guard($course);

        Attribution::capture($request);

        return view('inhouse.create', [
            'course' => $course,
            'page' => ProgramPage::forCourse($course),
            'startedAt' => FormGuard::mark($request),
            'sent' => (bool) session('inhouse.sent'),
            'sentEmail' => (string) session('inhouse.email', ''),
        ]);
    }

    public function store(Request $request, Course $course)
    {
        $this->guard($course);

        Attribution::capture($request);

        // Bot: ditolak diam-diam (kembali ke formulir kosong, tanpa pesan). Penanda waktu yang lebih tua dari 2 jam (audit E8-1) bukan
        // bot, melainkan form yang dibiarkan terbuka: kembali ke form dengan isian utuh dan pesan ramah.
        $guard = FormGuard::check($request);

        if ($guard === FormGuard::BOT) {
            Log::info('inhouse.bot_rejected', ['course_id' => $course->id]);

            return redirect()->route('inhouse.create', $course->slug);
        }

        if ($guard === FormGuard::EXPIRED) {
            return redirect()->route('inhouse.create', $course->slug)
                ->withInput($request->except(['_token', 'website']))
                ->withErrors(['throttle' => FormGuard::EXPIRED_MESSAGE]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:100'],
            'organization' => ['required', 'string', 'min:2', 'max:150'],
            'participants' => ['required', 'integer', 'min:1', 'max:100000'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.required' => 'Nama Anda wajib diisi.',
            'name.min' => 'Nama minimal 3 karakter.',
            'name.max' => 'Nama maksimal 100 karakter.',
            'organization.required' => 'Nama instansi atau perusahaan wajib diisi.',
            'organization.min' => 'Nama instansi minimal 2 karakter.',
            'organization.max' => 'Nama instansi maksimal 150 karakter.',
            'participants.required' => 'Perkiraan jumlah peserta wajib diisi.',
            'participants.integer' => 'Jumlah peserta harus berupa angka.',
            'participants.min' => 'Jumlah peserta minimal 1.',
            'participants.max' => 'Jumlah peserta terlalu besar. Tulis di catatan bila lebih dari 100.000.',
            'phone.required' => 'Nomor WhatsApp wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email belum benar.',
            'notes.max' => 'Catatan maksimal 1.000 karakter.',
        ]);

        $phone = PhoneNumber::normalize($data['phone']);
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'Nomor WhatsApp belum benar. Contoh: 812 3456 7890.']);
        }

        $clean = [
            'name' => self::oneLine($data['name']),
            'organization' => self::oneLine($data['organization']),
            'participants' => (int) $data['participants'],
            'phone' => $phone,
            'email' => mb_strtolower(trim($data['email'])),
            'notes' => self::multiLine($data['notes'] ?? null),
        ];

        // Klik ganda / muat ulang: permintaan yang sama dalam beberapa menit terakhir tidak digandakan (tidak ada email dan Lead kedua).
        $duplicate = InhouseRequest::where('course_id', $course->id)
            ->where('email', $clean['email'])
            ->where('organization', $clean['organization'])
            ->where('created_at', '>=', now()->subMinutes(self::DUPLICATE_WINDOW_MINUTES))
            ->exists();

        if ($duplicate) {
            return $this->sent($course, $clean['email'], null);
        }

        // Batas 3/jam per email, dihitung hanya untuk isian yang lolos validasi (pola E1-4), dengan pesan ramah dan isian utuh.
        if (($wait = EmailThrottle::hit('ih', $clean['email'])) !== null) {
            return redirect()->route('inhouse.create', $course->slug)
                ->withInput($request->except(['_token', 'website']))
                ->withErrors(['throttle' => 'Terlalu banyak permintaan dengan email ini. Coba lagi dalam '.EmailThrottle::waitText($wait).'.']);
        }

        $attribution = Attribution::current($request);
        $inhouse = $this->requests->create($course, $clean, $attribution);

        // Lead sisi server (Meta CAPI), hanya untuk permintaan BARU: event_id sama dengan Pixel di halaman konfirmasi (deduplikasi).
        // Dengan persetujuan cookie membawa data ter-hash + fbp/fbc/IP/UA; tanpa persetujuan hanya external_id buram (kebijakan E2-3).
        // Tidak pernah mengganggu pengunjung: permintaan sudah tersimpan.
        try {
            app(ConversionTracker::class)->inhouseLead($inhouse, Consent::granted($request), route('inhouse.create', $course->slug), Consent::matchingData($request, $attribution));
        } catch (\Throwable $e) {
            Log::warning('inhouse.tracking_failed', ['inhouse_request_id' => $inhouse->getKey(), 'exception' => $e::class]);
        }

        return $this->sent($course, $clean['email'], $inhouse);
    }

    /** Kembali ke halaman form dengan tampilan "terkirim". Event Lead hanya untuk permintaan BARU (flash sekali pakai). */
    private function sent(Course $course, string $email, ?InhouseRequest $created)
    {
        $redirect = redirect()->route('inhouse.create', $course->slug)->with('inhouse.sent', true)->with('inhouse.email', $email);

        if ($created) {
            $redirect->with('track.lead', ['event_id' => 'inhouse-'.$created->getKey(), 'value' => 0]);
        }

        return $redirect;
    }

    private function guard(Course $course): void
    {
        abort_unless(self::enabled() && $course->status === 'published', 404);
    }

    /** Satu baris: spasi berlebih dan karakter kontrol (termasuk baris baru) dibuang. */
    private static function oneLine(string $value): string
    {
        return trim((string) preg_replace('/[\s\p{C}]+/u', ' ', $value));
    }

    /** Catatan: baris baru dipertahankan (maksimal dua berturut-turut); karakter kontrol lain dibuang. */
    private static function multiLine(?string $value): ?string
    {
        $value = str_replace(["\r\n", "\r"], "\n", (string) $value);
        $value = (string) preg_replace('/[^\P{C}\n]+/u', '', $value);
        $value = trim((string) preg_replace("/\n{3,}/", "\n\n", $value));

        return $value === '' ? null : $value;
    }
}
