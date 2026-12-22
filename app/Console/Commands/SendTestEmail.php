<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Submission;
use App\Models\Certificate;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\AssignmentGradedNotification;
use App\Notifications\CourseCompletedNotification;
use App\Notifications\LearningReminderNotification;
use App\Notifications\AssignmentReminderNotification;
use App\Notifications\InstructorNewSubmissionNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class SendTestEmail extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'email:test 
                            {type : Type of email (enrollment|graded|completed|reminder|assignment|submission|all)}
                            {email : Email address to send test to}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send test email notifications for manual testing in different email clients';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $type = $this->argument('type');
        $email = $this->argument('email');

        // Create or get test user
        $testUser = User::where('email', $email)->first();
        
        if (!$testUser) {
            $this->error("User with email {$email} not found!");
            $this->info("Creating a temporary test user...");
            
            $testUser = new User([
                'name' => 'Test User',
                'email' => $email,
            ]);
        }

        // Get sample data
        $course = Course::with('instructor')->first();
        if (!$course) {
            $this->error("No courses found in database. Please create a course first.");
            return 1;
        }

        $types = $type === 'all' 
            ? ['enrollment', 'graded', 'completed', 'reminder', 'assignment', 'submission']
            : [$type];

        foreach ($types as $emailType) {
            try {
                $this->info("Sending {$emailType} email to {$email}...");
                
                switch ($emailType) {
                    case 'enrollment':
                        $this->sendEnrollmentEmail($testUser, $course);
                        break;
                    
                    case 'graded':
                        $this->sendGradedEmail($testUser, $course);
                        break;
                    
                    case 'completed':
                        $this->sendCompletedEmail($testUser, $course);
                        break;
                    
                    case 'reminder':
                        $this->sendReminderEmail($testUser, $course);
                        break;
                    
                    case 'assignment':
                        $this->sendAssignmentEmail($testUser, $course);
                        break;
                    
                    case 'submission':
                        $this->sendSubmissionEmail($testUser, $course);
                        break;
                    
                    default:
                        $this->error("Unknown email type: {$emailType}");
                        continue 2;
                }
                
                $this->info("✅ {$emailType} email sent successfully!");
                
            } catch (\Exception $e) {
                $this->error("❌ Failed to send {$emailType} email: " . $e->getMessage());
            }
        }

        $this->info("\n🎉 All test emails sent! Check your inbox at: {$email}");
        $this->info("📱 Test in: Gmail, Outlook, Apple Mail for best compatibility check.");
        
        return 0;
    }

    private function sendEnrollmentEmail($user, $course)
    {
        $enrollment = new Enrollment([
            'user_id' => $user->id,
            'course_id' => $course->id,
        ]);
        $enrollment->course = $course;

        $user->notify(new NewEnrollmentNotification($enrollment));
    }

    private function sendGradedEmail($user, $course)
    {
        // Bentuk data sama dengan Submission asli: tugas akhir per kursus (course_id, kolom score), tanpa lesson/grade.
        $submission = new Submission([
            'user_id' => $user->id,
            'course_id' => $course->id,
            'status' => 'graded',
            'score' => 85,
            'feedback' => 'Pekerjaan yang sangat baik! Kode Anda clean dan terstruktur dengan baik. Perhatikan edge cases untuk input validation.',
            'graded_at' => now(),
        ]);
        $submission->created_at = now()->subDays(2);
        $submission->updated_at = now();
        $submission->setRelation('course', $course);

        // notifyNow: model contoh belum disimpan, sedangkan antrean memulihkan model dari database lewat id-nya.
        $user->notifyNow(new AssignmentGradedNotification($submission));
    }

    private function sendCompletedEmail($user, $course)
    {
        $certificate = new Certificate([
            'uuid' => \Illuminate\Support\Str::uuid(),
            'certificate_number' => 'CERT-' . strtoupper(\Illuminate\Support\Str::random(8)),
            'user_id' => $user->id,
            'course_id' => $course->id,
            'issued_at' => now(),
        ]);

        $user->notify(new CourseCompletedNotification($course, $certificate));
    }

    private function sendReminderEmail($user, $course)
    {
        $enrollment = new Enrollment([
            'user_id' => $user->id,
            'course_id' => $course->id,
            'updated_at' => now()->subDays(7),
        ]);
        $enrollment->course = $course;

        $totalLessons = $course->lessons()->count() ?: 10;
        $completedLessons = (int) ($totalLessons * 0.4); // 40% completed

        $user->notify(new LearningReminderNotification($enrollment, $completedLessons, $totalLessons));
    }

    private function sendAssignmentEmail($user, $course)
    {
        $deadline = now()->addDays(3);
        
        $user->notify(new AssignmentReminderNotification($course, $deadline, false));
    }

    private function sendSubmissionEmail($user, $course)
    {
        $instructor = $course->instructor ?? User::where('role', 'instructor')->first() ?? $user;

        // Bentuk data sama dengan Submission asli (lihat sendGradedEmail): catatan siswa ada di kolom notes.
        $submission = new Submission([
            'user_id' => $user->id,
            'course_id' => $course->id,
            'notes' => 'Saya telah menyelesaikan aplikasi web sesuai dengan spesifikasi yang diminta. Aplikasi menggunakan Laravel 10 dengan Vue.js untuk frontend. Fitur-fitur yang diimplementasikan: authentication, CRUD operations, file upload, dan API integration.',
            'file_path' => '/storage/submissions/sample-project.zip',
            'file_name' => 'sample-project.zip',
            'status' => 'pending',
        ]);
        $submission->created_at = now();
        $submission->updated_at = now();
        $submission->setRelation('user', $user);
        $submission->setRelation('course', $course);

        $instructor->notifyNow(new InstructorNewSubmissionNotification($submission));
    }
}
