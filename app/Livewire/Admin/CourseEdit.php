<?php

namespace App\Livewire\Admin;

use App\Models\Category;
use App\Models\Course;
use Livewire\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CourseEdit extends Component
{
    use WithFileUploads;

    public Course $course;

    // Form state
    public $title;
    public $category_id;
    public $description;
    public $price;
    public $status;
    public $thumbnail;
    public $existingThumbnail;

    protected $rules = [
        'title' => 'required|min:3|max:255',
        'category_id' => 'required|exists:categories,id',
        'description' => 'required|min:10',
        'price' => 'required|numeric|min:0',
        'status' => 'required|in:draft,published',
        'thumbnail' => 'nullable|image|max:2048',
    ];

    public function mount(Course $course)
    {
        $this->course = $course;
        $this->title = $course->title;
        $this->category_id = $course->category_id;
        $this->description = $course->description;
        $this->price = $course->price;
        $this->status = $course->status;
        $this->existingThumbnail = $course->thumbnail;
    }

    public function update()
    {
        // Unique title validation rule (ignoring current course)
        $rules = $this->rules;
        $rules['title'] = 'required|min:3|max:255|unique:courses,title,' . $this->course->id;
        
        $this->validate($rules);

        $data = [
            'title' => $this->title,
            'slug' => Str::slug($this->title),
            'category_id' => $this->category_id,
            'description' => $this->description,
            'price' => $this->price,
            'status' => $this->status,
        ];

        if ($this->thumbnail) {
            // Delete old thumbnail
            if ($this->existingThumbnail) {
                Storage::disk('public')->delete($this->existingThumbnail);
            }
            $data['thumbnail'] = $this->thumbnail->store('thumbnails', 'public');
            $this->existingThumbnail = $data['thumbnail'];
        }

        $this->course->update($data);

        // Reset file input
        $this->thumbnail = null;

        session()->flash('success', 'Course updated successfully.');
    }

    public function render()
    {
        return view('livewire.admin.course-edit', [
            'categories' => Category::all()
        ]);
    }
}
