<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kuota manual jumlah soal dari satu UK (modul) pada tiap percobaan Post-Test. */
class PostTestModuleQuota extends Model
{
    protected $fillable = ['post_test_id', 'course_module_id', 'questions_count'];

    protected $casts = ['questions_count' => 'integer'];

    public function postTest()
    {
        return $this->belongsTo(PostTest::class);
    }

    public function module()
    {
        return $this->belongsTo(CourseModule::class, 'course_module_id');
    }
}
