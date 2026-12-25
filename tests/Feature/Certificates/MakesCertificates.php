<?php

namespace Tests\Feature\Certificates;

use App\Models\Category;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\User;

/**
 * Fixture sertifikat untuk tes Paket D2. Semua data fiktif.
 */
trait MakesCertificates
{
    protected const NAMA = 'Andi Wijaya';
    protected const EMAIL = 'andi.rahasia@contoh.test';
    protected const KODE = 'LMS-2026-00001';
    protected const UUID = '3f1d9a52-7c1e-4b0a-9a6f-1b2c3d4e5f60';
    protected const JUDUL = 'Kursus Uji Sertifikat Paket D2';

    protected function makeCertificate(array $overrides = [], array $user = [], array $course = []): Certificate
    {
        $holder = User::factory()->create(array_merge(['name' => self::NAMA, 'email' => self::EMAIL], $user));
        $instructor = User::factory()->create();
        $kursus = Course::factory()->create(array_merge([
            'category_id' => Category::factory()->create()->id,
            'instructor_id' => $instructor->id,
            'status' => 'published',
            'title' => self::JUDUL,
        ], $course));

        return Certificate::create(array_merge([
            'user_id' => $holder->id,
            'course_id' => $kursus->id,
            'certificate_code' => self::KODE,
            'uuid' => self::UUID,
            'status' => 'published',
            'issued_at' => '2026-12-01 09:30:00',
            'final_score' => 90,
            'grade' => 'Kompeten',
        ], $overrides));
    }
}
