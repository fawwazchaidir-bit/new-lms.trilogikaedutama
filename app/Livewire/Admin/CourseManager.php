<?php

namespace App\Livewire\Admin;

use App\Models\Category;
use App\Models\Course;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;

class CourseManager extends Component
{
    use WithPagination, WithFileUploads;

    // Search & Filter
    public $search = '';
    public $statusFilter = '';

    // Form Fields
    public $courseId;
    public $title = '';
    public $category_id = '';
    public $description = '';
    public $price = '';
    public $status = 'draft';
    public $thumbnail;
    public $existingThumbnail = '';

    // Modal State
    public $isOpen = false;

    protected $rules = [
        'title' => 'required|min:3|max:255',
        'category_id' => 'required|exists:categories,id',
        'description' => 'required|min:10',
        'price' => 'required|numeric|min:0',
        'status' => 'required|in:draft,published',
        'thumbnail' => 'nullable|image|max:2048',
    ];

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedStatusFilter()
    {
        $this->resetPage();
    }

    public function create()
    {
        $this->resetInputFields();
        $this->openModal();
    }

    public function openModal()
    {
        $this->isOpen = true;
        $this->resetValidation();
    }

    public function closeModal()
    {
        $this->isOpen = false;
    }

    private function resetInputFields()
    {
        $this->courseId = null;
        $this->title = '';
        $this->category_id = '';
        $this->description = '';
        $this->price = '';
        $this->status = 'draft';
        $this->thumbnail = null;
        $this->existingThumbnail = '';
    }

    public function store()
    {
        // Custom validation for unique title
        $rules = $this->rules;
        if ($this->courseId) {
            $rules['title'] = 'required|min:3|max:255|unique:courses,title,' . $this->courseId;
        } else {
            $rules['title'] = 'required|min:3|max:255|unique:courses,title';
        }
        
        $this->validate($rules);

        $data = [
            'title' => $this->title,
            'slug' => Str::slug($this->title),
            'category_id' => $this->category_id,
            'description' => $this->description,
            'price' => $this->price,
            'status' => $this->status,
        ];

        // Handle thumbnail upload
        if ($this->thumbnail) {
            // Delete old thumbnail if updating
            if ($this->courseId && $this->existingThumbnail) {
                Storage::disk('public')->delete($this->existingThumbnail);
            }
            $data['thumbnail'] = $this->thumbnail->store('thumbnails', 'public');
        }

        if ($this->courseId) {
            Course::find($this->courseId)->update($data);
            session()->flash('success', 'Course Updated Successfully.');
        } else {
            $data['instructor_id'] = Auth::id();
            Course::create($data);
            session()->flash('success', 'Course Created Successfully.');
        }

        $this->closeModal();
        $this->resetInputFields();
    }

    public function edit($id)
    {
        $course = Course::findOrFail($id);
        $this->courseId = $id;
        $this->title = $course->title;
        $this->category_id = $course->category_id;
        $this->description = $course->description;
        $this->price = $course->price;
        $this->status = $course->status;
        $this->existingThumbnail = $course->thumbnail;
        $this->thumbnail = null;

        $this->openModal();
    }

    public function delete($id)
    {
        $course = Course::find($id);
        if ($course) {
            if ($course->thumbnail) {
                Storage::disk('public')->delete($course->thumbnail);
            }
            $course->delete();
            session()->flash('success', 'Course Deleted Successfully.');
        }
    }

    public function toggleStatus($id)
    {
        $course = Course::find($id);
        if ($course) {
            $course->status = $course->status === 'published' ? 'draft' : 'published';
            $course->save();
            session()->flash('success', 'Course status updated to ' . ucfirst($course->status) . '.');
        }
    }

    public function render()
    {
        $query = Course::with('category', 'instructor');

        // Search filter
        if ($this->search) {
            $query->where('title', 'like', '%' . $this->search . '%');
        }

        // Status filter
        if ($this->statusFilter) {
            $query->where('status', $this->statusFilter);
        }

        $courses = $query->latest()->paginate(10);
        $categories = Category::all();

        return view('livewire.admin.course-manager', [
            'courses' => $courses,
            'categories' => $categories,
        ])->layout('layouts.cleopatra');
    }
}
