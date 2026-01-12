<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Str;

class LMSContentSeeder extends Seeder
{
    public function run()
    {
        $instructor = User::where('email', 'instructor@lms.com')->first();
        if (!$instructor) {
            $instructor = User::factory()->create([
                'name' => 'Budi Santoso (Instruktur)',
                'email' => 'instructor@lms.com',
                'role' => 'instructor'
            ]);
        }

        // 1. Laravel Mastery (Pemrograman)
        $progCategory = Category::firstOrCreate(['slug' => 'programming'], ['name' => 'Pemrograman', 'description' => 'Belajar coding mulai dari nol']);
        
        $laravelCourse = Course::create([
            'title' => 'Jago Laravel 11: Dari Pemula Jadi Pro',
            'slug' => 'jago-laravel-11',
            'description' => 'Kuasai framework PHP terpopuler tahun ini. Bangun aplikasi nyata, pelajari fitur canggih, dan jadilah backend developer profesional.',
            'category_id' => $progCategory->id,
            'instructor_id' => $instructor->id,
            'price' => 750000,
            'status' => 'published',
            'thumbnail' => 'https://images.unsplash.com/photo-1498050108023-c5249f4df085?auto=format&fit=crop&w=800&q=80', 
        ]);

        $this->createModules($laravelCourse, [
            'Pengenalan Laravel' => [
                ['title' => 'Apa itu Laravel?', 'type' => 'video', 'duration' => 10, 'content' => 'https://www.youtube.com/watch?v=dpJDV25tptw'],
                ['title' => 'Instalasi XAMPP dan Composer', 'type' => 'video', 'duration' => 15, 'content' => 'https://www.youtube.com/watch?v=q6gO9u2qc9k'], 
                ['title' => 'Struktur Folder Laravel 11', 'type' => 'video', 'duration' => 12, 'content' => 'https://www.youtube.com/watch?v=18aGL1Q8tO8'],
                ['title' => 'Membuat Aplikasi Pertama: Hello World', 'type' => 'text', 'duration' => 5, 'content' => 'Langkah pertama membuat aplikasi adalah...'],
            ],
            'Routing dan Controller' => [
                ['title' => 'Konsep Dasar Routing', 'type' => 'video', 'duration' => 12, 'content' => 'https://www.youtube.com/watch?v=MYyJ4PuL4pY'],
                ['title' => 'Membuat Controller Pertama', 'type' => 'video', 'duration' => 18, 'content' => 'https://www.youtube.com/watch?v=8-YmQi5WhjE'],
                ['title' => 'Mengirim Data ke View', 'type' => 'video', 'duration' => 10, 'content' => 'https://www.youtube.com/watch?v=PyYhGfV5Afs'],
                ['title' => 'Studi Kasus: Halaman Profil Sederhana', 'type' => 'video', 'duration' => 25, 'content' => 'https://www.youtube.com/watch?v=18aGL1Q8tO8'],
            ],
            'Database dan Eloquent ORM' => [
                ['title' => 'Konfigurasi Database .env', 'type' => 'video', 'duration' => 8, 'content' => 'https://www.youtube.com/watch?v=Nye3olWTAyA'],
                ['title' => 'Memahami Migration', 'type' => 'video', 'duration' => 20, 'content' => 'https://www.youtube.com/watch?v=Nye3olWTAyA'],
                ['title' => 'Apa itu Eloquent Model?', 'type' => 'video', 'duration' => 15, 'content' => 'https://www.youtube.com/watch?v=zJg10s7V0aE'],
                ['title' => 'CRUD Dasar (Create, Read, Update, Delete)', 'type' => 'video', 'duration' => 45, 'content' => 'https://www.youtube.com/watch?v=zJg10s7V0aE'],
            ]
        ]);

        // 2. UI/UX Design (Desain)
        $designCategory = Category::firstOrCreate(['slug' => 'design'], ['name' => 'Desain', 'description' => 'Kuasai seni desain digital']);

        $designCourse = Course::create([
            'title' => 'Masterclass UI/UX Design: Bikin Aplikasi Cantik',
            'slug' => 'masterclass-ui-ux-design',
            'description' => 'Belajar mendesain tampilan aplikasi yang tidak hanya cantik tapi juga mudah digunakan. Kuasai Figma dari nol sampai mahir.',
            'category_id' => $designCategory->id,
            'instructor_id' => $instructor->id,
            'price' => 550000,
            'status' => 'published',
            'thumbnail' => 'https://images.unsplash.com/photo-1572044162444-ad6021105507?auto=format&fit=crop&w=800&q=80',
        ]);

        $this->createModules($designCourse, [
            'Fundamental Desain' => [
                ['title' => 'Bedanya UI dan UX?', 'type' => 'video', 'duration' => 8, 'content' => 'https://www.youtube.com/watch?v=c9Wg6Cb_YlU'],
                ['title' => 'Prinsip Hierarki Visual', 'type' => 'video', 'duration' => 15, 'content' => 'https://www.youtube.com/watch?v=L2G1pG5j7p4'],
                ['title' => 'Psikologi Warna dalam Aplikasi', 'type' => 'text', 'duration' => 10, 'content' => 'Warna memiliki arti...'],
            ],
            'Tutorial Figma Dasar' => [
                ['title' => 'Pengenalan Interface Figma', 'type' => 'video', 'duration' => 20, 'content' => 'https://www.youtube.com/watch?v=FTl5tIZJzN4'],
                ['title' => 'Bekerja dengan Frame dan Auto Layout', 'type' => 'video', 'duration' => 35, 'content' => 'https://www.youtube.com/watch?v=kbZtjEt5sSc'],
                ['title' => 'Membuat Komponen yang Reusable', 'type' => 'video', 'duration' => 25, 'content' => 'https://www.youtube.com/watch?v=k74IrqbfJe8'],
            ],
            'Prototyping & Animasi' => [
                ['title' => 'Menghubungkan Halaman (Wireframing)', 'type' => 'video', 'duration' => 15, 'content' => 'https://www.youtube.com/watch?v=B7IeBS2tCKE'],
                ['title' => 'Micro Interaction dengan Smart Animate', 'type' => 'video', 'duration' => 18, 'content' => 'https://www.youtube.com/watch?v=B7IeBS2tCKE'],
            ]
        ]);
        
        // 3. Digital Marketing (Bisnis)
        $businessCategory = Category::firstOrCreate(['slug' => 'business'], ['name' => 'Bisnis', 'description' => 'Strategi mengembangkan bisnis']);

        $marketingCourse = Course::create([
            'title' => 'Strategi Digital Marketing 2026',
            'slug' => 'strategi-digital-marketing',
            'description' => 'Panduan lengkap pemasaran digital. Pelajari SEO, Facebook Ads, TikTok Marketing, dan Copywriting penjualan.',
            'category_id' => $businessCategory->id,
            'instructor_id' => $instructor->id,
            'price' => 450000,
            'status' => 'published',
            'thumbnail' => 'https://images.unsplash.com/photo-1542744173-8e7e53415bb0?auto=format&fit=crop&w=800&q=80',
        ]);

        $this->createModules($marketingCourse, [
            'Mindset Marketing' => [
                ['title' => 'Apa itu Funnel Marketing?', 'type' => 'video', 'duration' => 12, 'content' => 'https://www.youtube.com/watch?v=KpyGhpMyBpA'],
                ['title' => 'Menentukan Target Audience (Buyer Persona)', 'type' => 'text', 'duration' => 10, 'content' => 'Target audience adalah...'],
            ],
            'Social Media Mastery' => [
                ['title' => 'Strategi Konten Instagram Reels', 'type' => 'video', 'duration' => 25, 'content' => 'https://www.youtube.com/watch?v=KpyGhpMyBpA'],
                ['title' => 'Cara FYP di TikTok untuk Bisnis', 'type' => 'video', 'duration' => 20, 'content' => 'https://www.youtube.com/watch?v=KpyGhpMyBpA'],
                ['title' => 'Belajar Copywriting yang Menjual', 'type' => 'video', 'duration' => 30, 'content' => 'https://www.youtube.com/watch?v=KpyGhpMyBpA'],
            ]
        ]);
    }

    private function createModules($course, $modulesData)
    {
        $order = 1;
        foreach ($modulesData as $moduleTitle => $lessons) {
            $module = CourseModule::create([
                'course_id' => $course->id,
                'title' => $moduleTitle,
                'order' => $order++,
            ]);

            $lessonOrder = 1;
            foreach ($lessons as $lesson) {
                Lesson::create([
                    'module_id' => $module->id,
                    'title' => $lesson['title'],
                    'slug' => Str::slug($lesson['title'] . '-' . $module->id),
                    'type' => $lesson['type'],
                    'content' => $lesson['content'] ?? 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore et dolore magna aliqua.',
                    'duration' => $lesson['duration'],
                    'order' => $lessonOrder++,
                    'is_preview' => $lessonOrder <= 2, // First 2 lessons are preview
                ]);
            }
        }
    }
}
