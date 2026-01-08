<?php

namespace App\Livewire\Admin;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use Livewire\Component;
use Illuminate\Support\Str;

class CourseCurriculum extends Component
{
    public Course $course;
    
    // Module form state
    public $moduleTitle, $moduleId;
    public $isModuleModalOpen = false;

    // Lesson form state
    public $lessonTitle, $lessonId, $lessonType = 'video', $lessonContent, $lessonDuration, $lessonIsPreview = false;
    public $isLessonModalOpen = false;
    public $activeModuleId;

    public function mount(Course $course)
    {
        $this->course = $course;
    }

    // Module Actions
    public function openModuleModal($id = null)
    {
        $this->resetModuleFields();
        if ($id) {
            $module = CourseModule::findOrFail($id);
            $this->moduleId = $id;
            $this->moduleTitle = $module->title;
        }
        $this->isModuleModalOpen = true;
    }

    public function closeModuleModal()
    {
        $this->isModuleModalOpen = false;
    }

    public function resetModuleFields()
    {
        $this->moduleId = null;
        $this->moduleTitle = '';
    }

    public function saveModule()
    {
        $this->validate(['moduleTitle' => 'required|min:3|max:255']);

        if ($this->moduleId) {
            CourseModule::find($this->moduleId)->update(['title' => $this->moduleTitle]);
        } else {
            $maxOrder = $this->course->modules()->max('order') ?? 0;
            $this->course->modules()->create([
                'title' => $this->moduleTitle,
                'order' => $maxOrder + 1
            ]);
        }

        $this->closeModuleModal();
        $this->course->refresh();
        session()->flash('success', 'Module saved successfully.');
    }

    public function deleteModule($id)
    {
        CourseModule::find($id)->delete();
        $this->course->refresh();
        session()->flash('success', 'Module deleted successfully.');
    }

    // Lesson Actions
    public function openLessonModal($moduleId, $id = null)
    {
        $this->resetLessonFields();
        $this->activeModuleId = $moduleId;
        if ($id) {
            $lesson = Lesson::findOrFail($id);
            $this->lessonId = $id;
            $this->lessonTitle = $lesson->title;
            $this->lessonType = $lesson->type;
            $this->lessonContent = $lesson->content;
            $this->lessonDuration = $lesson->duration;
            $this->lessonIsPreview = $lesson->is_preview;
        }
        $this->isLessonModalOpen = true;
    }

    public function closeLessonModal()
    {
        $this->isLessonModalOpen = false;
    }

    public function resetLessonFields()
    {
        $this->lessonId = null;
        $this->lessonTitle = '';
        $this->lessonType = 'video';
        $this->lessonContent = '';
        $this->lessonDuration = null;
        $this->lessonIsPreview = false;
    }

    public function saveLesson()
    {
        $this->validate([
            'lessonTitle' => 'required|min:3|max:255',
            'lessonType' => 'required|in:video,text,quiz',
        ]);

        $data = [
            'title' => $this->lessonTitle,
            'type' => $this->lessonType,
            'content' => $this->lessonContent,
            'duration' => $this->lessonDuration,
            'is_preview' => $this->lessonIsPreview,
        ];

        if ($this->lessonId) {
            Lesson::find($this->lessonId)->update($data);
        } else {
            $module = CourseModule::find($this->activeModuleId);
            $maxOrder = $module->lessons()->max('order') ?? 0;
            $data['slug'] = Str::slug($this->lessonTitle) . '-' . uniqid();
            $data['order'] = $maxOrder + 1;
            $module->lessons()->create($data);
        }

        $this->closeLessonModal();
        $this->course->refresh();
        session()->flash('success', 'Lesson saved successfully.');
    }

    public function deleteLesson($id)
    {
        Lesson::find($id)->delete();
        $this->course->refresh();
        session()->flash('success', 'Lesson deleted successfully.');
    }

    public function render()
    {
        return view('livewire.admin.course-curriculum');
    }
}
