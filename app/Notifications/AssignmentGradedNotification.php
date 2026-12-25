<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AssignmentGradedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public $submission;

    /**
     * Create a new notification instance.
     */
    public function __construct($submission)
    {
        $this->submission = $submission;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /**
     * Nilai dalam teks Indonesia ("87,5", "90"), atau null bila instruktur belum mengisi nilai (mis. hanya meminta revisi).
     */
    private function scoreLabel(): ?string
    {
        $score = $this->submission->score;

        if ($score === null || $score === '') {
            return null;
        }

        return rtrim(rtrim(number_format((float) $score, 2, ',', ''), '0'), ',');
    }

    private function needsRevision(): bool
    {
        return $this->submission->status === 'revision';
    }

    /**
     * Get the mail representation of the notification.
     *
     * Tugas di LMS ini adalah tugas akhir per kursus: Submission hanya punya course_id dan kolom score (tidak ada
     * lesson atau grade). Versi sebelumnya membaca $submission->lesson dan ->grade sehingga gagal dirender di worker.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $courseTitle = $this->submission->course->title;

        return (new MailMessage)
            ->subject(($this->needsRevision() ? 'Tugas Perlu Direvisi: ' : 'Nilai Tugas: ') . $courseTitle)
            ->view('emails.assignment-graded', [
                'student' => $notifiable,
                'submission' => $this->submission,
                'course' => $this->submission->course,
                'score' => $this->submission->score !== null ? (float) $this->submission->score : null,
                'scoreLabel' => $this->scoreLabel(),
                'needsRevision' => $this->needsRevision(),
            ]);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $course = $this->submission->course;
        $scoreLabel = $this->scoreLabel();

        $message = $this->needsRevision()
            ? 'Tugas akhir ' . $course->title . ' perlu direvisi'
            : 'Tugas akhir ' . $course->title . ' telah dinilai' . ($scoreLabel !== null ? ': ' . $scoreLabel : '');

        return [
            'title' => 'Tugas Dinilai',
            'message' => $message,
            'url' => route('classroom.show', $course->slug),
            'type' => 'grade'
        ];
    }
}
