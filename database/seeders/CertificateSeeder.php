<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederDemo;
use Illuminate\Database\Seeder;
use App\Models\Certificate;
use App\Models\User;
use App\Models\Course;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class CertificateSeeder extends Seeder
{
    use SeederDemo;

    public function run()
    {
        $this->pastikanSeedAman();

        $jsonPath = database_path('seeders/data/certificates.json');
        if (!File::exists($jsonPath)) return;

        $certificatesData = json_decode(File::get($jsonPath), true);

        foreach ($certificatesData as $data) {
            $user = User::where('email', $data['user_email'])->first();
            $course = Course::where('slug', $data['course_slug'])->first();

            if ($user && $course) {
                Certificate::firstOrCreate(
                    [
                        'user_id' => $user->id,
                        'course_id' => $course->id,
                    ],
                    [
                        'certificate_code' => 'CERT-' . strtoupper(Str::random(10)),
                        'uuid' => (string) Str::uuid(),
                        'issued_at' => $data['issued_at'],
                        'status' => 'published',
                    ]
                );
            }
        }
    }
}
