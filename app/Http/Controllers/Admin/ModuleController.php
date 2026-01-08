<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseModule;
use Illuminate\Http\Request;

class ModuleController extends Controller
{
    /**
     * Store a newly created module.
     */
    public function store(Request $request, Course $course)
    {
        $request->validate([
            'title' => 'required|string|max:255',
        ]);

        $maxOrder = $course->modules()->max('order') ?? 0;

        $course->modules()->create([
            'title' => $request->title,
            'order' => $maxOrder + 1,
        ]);

        return redirect()->route('admin.courses.edit', ['course' => $course, 'tab' => 'curriculum'])
            ->with('success', 'Module added successfully.');
    }

    /**
     * Update the specified module.
     */
    public function update(Request $request, Course $course, CourseModule $module)
    {
        $request->validate([
            'title' => 'required|string|max:255',
        ]);

        $module->update([
            'title' => $request->title,
        ]);

        return redirect()->route('admin.courses.edit', ['course' => $course, 'tab' => 'curriculum'])
            ->with('success', 'Module updated successfully.');
    }

    /**
     * Remove the specified module.
     */
    public function destroy(Course $course, CourseModule $module)
    {
        $module->lessons()->delete();
        $module->delete();

        return redirect()->route('admin.courses.edit', ['course' => $course, 'tab' => 'curriculum'])
            ->with('success', 'Module deleted successfully.');
    }
}
