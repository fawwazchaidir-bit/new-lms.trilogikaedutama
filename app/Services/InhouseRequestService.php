<?php

namespace App\Services;

use App\Models\Course;
use App\Models\InhouseRequest;
use App\Notifications\InhouseRequestNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Paket E (E8): permintaan penawaran In-House. Menyimpan permintaan, lalu meneruskannya ke tim sales (`SALES_EMAIL`) lewat antrean.
 *
 * Permintaan SELALU disimpan lebih dulu; email hanyalah pemberitahuan. Tanpa SALES_EMAIL yang sah permintaan tetap ada di admin
 * (dan bisa dikirim ulang setelah alamat diisi). Penanda `sales_notified_at` dipasang secara atomik SEBELUM pengiriman (UPDATE
 * bersyarat): dua proses serentak hanya satu yang mengantrekan email. Bila pengantrean/pengiriman gagal, penanda dilepas
 * (`release`) supaya tombol "Kirim ulang" di admin tetap bisa mengirimnya. Galat apa pun hanya dicatat; tidak pernah melempar ke pengunjung.
 */
class InhouseRequestService
{
    public function recipient(): ?string
    {
        $email = trim((string) config('program_pages.sales_email'));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /**
     * @param  array{name: string, organization: string, participants: int, phone: string, email: string, notes: ?string}  $data  sudah divalidasi dan dinormalkan
     * @param  array<string, string>|null  $attribution  UTM/fbclid/gclid dari sesi
     */
    public function create(Course $course, array $data, ?array $attribution = null): InhouseRequest
    {
        $request = InhouseRequest::create([
            'course_id' => $course->id,
            'course_title' => mb_substr((string) $course->title, 0, 255),
            'name' => $data['name'],
            'organization' => $data['organization'],
            'participants' => $data['participants'],
            'phone' => $data['phone'],
            'email' => $data['email'],
            'notes' => $data['notes'] ?? null,
            'attribution' => $attribution ?: null,
        ]);

        $this->notifySales($request);

        return $request->fresh() ?? $request;
    }

    /** Antrekan email ke sales bila belum. true = diantrekan oleh panggilan ini. */
    public function notifySales(InhouseRequest $request): bool
    {
        $claimedId = null;

        try {
            $recipient = $this->recipient();

            if ($recipient === null) {
                Log::warning('inhouse.sales_email_not_configured', ['inhouse_request_id' => $request->getKey()]);

                return false;
            }

            $claimed = InhouseRequest::whereKey($request->getKey())->whereNull('sales_notified_at')->update(['sales_notified_at' => now()]);

            if ($claimed !== 1) {
                return false;
            }

            $claimedId = $request->getKey();

            Notification::route('mail', $recipient)->notify(new InhouseRequestNotification($request));

            return true;
        } catch (\Throwable $e) {
            Log::error('inhouse.email_failed', ['inhouse_request_id' => $request->getKey(), 'exception' => $e::class]);

            if ($claimedId !== null) {
                self::release($claimedId);
            }

            return false;
        }
    }

    /** Lepas penanda "sudah diantrekan" (pengiriman gagal): permintaan kembali layak dikirim ulang dari admin. */
    public static function release(int|string $id): void
    {
        try {
            InhouseRequest::whereKey($id)->update(['sales_notified_at' => null]);
        } catch (\Throwable $e) {
            Log::error('inhouse.email_release_failed', ['inhouse_request_id' => $id, 'exception' => $e::class]);
        }
    }
}
