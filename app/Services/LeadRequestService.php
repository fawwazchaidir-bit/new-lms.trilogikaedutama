<?php

namespace App\Services;

use App\Models\Course;
use App\Models\LeadRequest;
use App\Models\User;
use App\Notifications\BatchNotifyRequestNotification;
use App\Services\Tracking\ConversionTracker;
use App\Support\Consent;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Paket E (E13): permintaan "Kabari saya" (jadwal batch berikutnya program BNSP). Satu permintaan per jenis per pengguna per kursus
 * (kunci unik di database, idempoten walau diklik berulang atau serentak). Hanya permintaan BARU yang mengirim email ke SALES_EMAIL
 * (lewat antrean) dan memicu event Lead. Email dan event tidak pernah menggagalkan penyimpanan permintaan.
 */
class LeadRequestService
{
    public function __construct(private ConversionTracker $tracker) {}

    /** @return array{lead: LeadRequest, created: bool} */
    public function requestBatchNotify(User $user, Course $course): array
    {
        $keys = ['type' => LeadRequest::TYPE_BATCH_NOTIFY, 'user_id' => $user->id, 'course_id' => $course->id];
        $existing = LeadRequest::where($keys)->first();

        if ($existing) {
            return ['lead' => $existing, 'created' => false];
        }

        try {
            $lead = LeadRequest::create($keys + [
                'name' => mb_substr((string) $user->name, 0, 255),
                'email' => mb_substr((string) $user->email, 0, 255),
                'whatsapp' => $user->phone ? PhoneNumber::normalize($user->phone) : null,
                'requested_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Permintaan lain (klik ganda) sudah menyimpannya: tidak ada email dan event kedua.
            return ['lead' => LeadRequest::where($keys)->firstOrFail(), 'created' => false];
        }

        $this->emailSales($lead);
        $this->trackLead($lead, $course);

        return ['lead' => $lead, 'created' => true];
    }

    public static function salesEmail(): ?string
    {
        $email = trim((string) config('program_pages.sales_email'));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    private function emailSales(LeadRequest $lead): void
    {
        $recipient = self::salesEmail();

        if ($recipient === null) {
            Log::warning('lead_request.sales_email_not_configured', ['lead_request_id' => $lead->id]);

            return;
        }

        try {
            Notification::route('mail', $recipient)->notify(new BatchNotifyRequestNotification($lead));
            $lead->forceFill(['notified_at' => now()])->saveQuietly();
        } catch (\Throwable $e) {
            Log::error('lead_request.email_failed', ['lead_request_id' => $lead->id, 'exception' => $e::class]);
        }
    }

    private function trackLead(LeadRequest $lead, Course $course): void
    {
        try {
            $this->tracker->leadRequest($lead, Consent::granted(), route('courses.show', $course->slug), request()->ip(), request()->userAgent());
        } catch (\Throwable $e) {
            Log::warning('lead_request.tracking_failed', ['lead_request_id' => $lead->id, 'exception' => $e::class]);
        }
    }
}
