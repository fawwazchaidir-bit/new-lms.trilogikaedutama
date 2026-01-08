<?php

namespace App\Livewire\Admin;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use Livewire\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;

class CourseCurriculum extends Component
{
    use WithFileUploads;

    public Course $course;
    
    // Module form state
    public $moduleTitle, $moduleId;
    public $isModuleModalOpen = false;

    // Lesson form state
    public $lessonTitle, $lessonId, $lessonType = 'video', $lessonContent, $lessonDuration, $lessonIsPreview = false;
    // New fields for enhanced content
    public $lessonVideoSource = 'url'; // 'url' or 'upload'
    public $lessonFile; // For PDF or Video upload
    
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
            
            // Determine video source based on content (simple check if it's a file path or URL)
            // Ideally we'd store 'source_type' in DB, but for now we infer:
            // If type is video and content doesn't start with http, assume upload.
            if ($lesson->type === 'video' && !Str::startsWith($lesson->content, 'http')) {
                $this->lessonVideoSource = 'upload';
            } else {
                $this->lessonVideoSource = 'url';
            }
        }
        $this->isLessonModalOpen = true;
    }

    public function closeLessonModal()
    {
        $this->isLessonModalOpen = false;
        // Clean up temporary files if any
        $this->lessonFile = null;
    }

    public function resetLessonFields()
    {
        $this->lessonId = null;
        $this->lessonTitle = '';
        $this->lessonType = 'video';
        $this->lessonContent = '';
        $this->lessonDuration = null;
        $this->lessonIsPreview = false;
        $this->lessonVideoSource = 'url';
        $this->lessonFile = null;
    }

    public function saveLesson()
    {
        $rules = [
            'lessonTitle' => 'required|min:3|max:255',
            'lessonType' => 'required|in:video,text,quiz,document',
        ];

        // Conditional validation
        if ($this->lessonType === 'video') {
            if ($this->lessonVideoSource === 'url') {
                $rules['lessonContent'] = 'required|url';
            } else {
                // If uploading new video or keeping existing (if editing)
                if (!$this->lessonId || $this->lessonFile) {
                    $rules['lessonFile'] = 'required|mimetypes:video/mp4,video/quicktime|max:51200'; // 50MB max
                }
            }
        } elseif ($this->lessonType === 'document') {
             if (!$this->lessonId || $this->lessonFile) {
                $rules['lessonFile'] = 'required|mimetypes:application/pdf|max:10240'; // 10MB max
             }
        } elseif ($this->lessonType === 'text') {
            $rules['lessonContent'] = 'required|min:10';
        }

        $this->validate($rules);

        $content = $this->lessonContent;

        // Handle File Uploads
        if ($this->lessonFile) {
            if ($this->lessonType === 'document') {
                $content = $this->lessonFile->store('lesson_documents', 'public');
            } elseif ($this->lessonType === 'video' && $this->lessonVideoSource === 'upload') {
                $content = $this->lessonFile->store('lesson_videos', 'public');
            }
        }

        $data = [
            'title' => $this->lessonTitle,
            'type' => $this->lessonType,
            'content' => $content,
            'duration' => $this->lessonDuration ?? 0,
            'is_preview' => $this->lessonIsPreview,
        ];

        if ($this->lessonId) {
            // Delete old file if new one uploaded and it was a file path (not URL)
            $oldLesson = Lesson::find($this->lessonId);
            if ($this->lessonFile && !Str::startsWith($oldLesson->content, 'http') && ($oldLesson->type === 'document' || $oldLesson->type === 'video')) {
                 Storage::disk('public')->delete($oldLesson->content);
            }
            
            $oldLesson->update($data);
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
        $lesson = Lesson::find($id);
        
        // Delete file if exists
        if (!Str::startsWith($lesson->content, 'http') && ($lesson->type === 'document' || $lesson->type === 'video')) {
            Storage::disk('public')->delete($lesson->content);
        }

        $lesson->delete();
        $this->course->refresh();
        session()->flash('success', 'Lesson deleted successfully.');
    }

    public function render()
    {
        return view('livewire.admin.course-curriculum');
    }
}
