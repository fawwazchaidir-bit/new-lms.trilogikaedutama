<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LessonController extends Controller
{
    /**
     * Show the form for creating a new lesson.
     */
    public function create(Course $course, CourseModule $module)
    {
        return view('admin.lessons.create', compact('course', 'module'));
    }

    /**
     * Store a newly created lesson.
     */
    public function store(Request $request, Course $course, CourseModule $module)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'type' => 'required|in:video,text,quiz',
            'content' => 'nullable|string',
            'duration' => 'nullable|integer',
            'is_preview' => 'nullable|boolean',
        ]);

        $maxOrder = $module->lessons()->max('order') ?? 0;

        $module->lessons()->create([
            'title' => $request->title,
            'slug' => Str::slug($request->title) . '-' . uniqid(),
            'type' => $request->type,
            'content' => $request->content,
            'duration' => $request->duration,
            'order' => $maxOrder + 1,
            'is_preview' => $request->has('is_preview'),
        ]);

        return redirect()->route('admin.courses.edit', ['course' => $course, 'tab' => 'curriculum'])
            ->with('success', 'Lesson added successfully.');
    }

    /**
     * Show the form for editing the specified lesson.
     */
    public function edit(Course $course, CourseModule $module, Lesson $lesson)
    {
        return view('admin.lessons.edit', compact('course', 'module', 'lesson'));
    }

    /**
     * Update the specified lesson.
     */
    public function update(Request $request, Course $course, CourseModule $module, Lesson $lesson)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'type' => 'required|in:video,text,quiz',
            'content' => 'nullable|string',
            'duration' => 'nullable|integer',
            'is_preview' => 'nullable|boolean',
        ]);

        $lesson->update([
            'title' => $request->title,
            'type' => $request->type,
            'content' => $request->content,
            'duration' => $request->duration,
            'is_preview' => $request->has('is_preview'),
        ]);

        return redirect()->route('admin.courses.edit', ['course' => $course, 'tab' => 'curriculum'])
            ->with('success', 'Lesson updated successfully.');
    }

    /**
     * Remove the specified lesson.
     */
    public function destroy(Course $course, CourseModule $module, Lesson $lesson)
    {
        $lesson->delete();

        return redirect()->route('admin.courses.edit', ['course' => $course, 'tab' => 'curriculum'])
            ->with('success', 'Lesson deleted successfully.');
    }
}
