<?php

namespace App\Livewire\Admin;

use App\Models\Category;
use App\Models\Course;
use Livewire\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Cache;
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
    public $long_description;
    public $key_takeaways = [];
    public $new_takeaway = '';
    public $price;
    public $status;
    public $thumbnail;
    public $existingThumbnail;

    // Submission settings
    public $submission_enabled;
    public $submission_deadline;
    public $submission_instructions;
    public $submission_validity_days;
    public $bnsp_certification_link;

    protected $rules = [
        'title' => 'required|min:3|max:255',
        'category_id' => 'required|exists:categories,id',
        'description' => 'required|min:10',
        'long_description' => 'nullable|string',
        'key_takeaways' => 'nullable|array',
        'key_takeaways.*' => 'nullable|string',
        'price' => 'required|numeric|min:0',
        'status' => 'required|in:draft,published',
        'thumbnail' => 'nullable|image|max:2048',
        'submission_enabled' => 'boolean',
        'submission_deadline' => 'nullable|date',
        'submission_instructions' => 'nullable|string|max:5000',
        'submission_validity_days' => 'nullable|integer|min:1',
        'bnsp_certification_link' => 'nullable|url|max:500',
    ];

    public function mount(Course $course)
    {
        $this->course = $course;
        $this->title = $course->title;
        $this->category_id = $course->category_id;
        $this->description = $course->description;
        $this->long_description = $course->long_description ?? '';
        $this->key_takeaways = is_array($course->key_takeaways) ? $course->key_takeaways : [];
        $this->price = $course->price;
        $this->status = $course->status;
        $this->existingThumbnail = $course->thumbnail;

        // Submission settings
        $this->submission_enabled = $course->submission_enabled ?? false;
        $this->submission_deadline = $course->submission_deadline ? $course->submission_deadline->format('Y-m-d\TH:i') : '';
        $this->submission_instructions = $course->submission_instructions ?? '';
        $this->submission_validity_days = $course->submission_validity_days ?? 30;
        $this->bnsp_certification_link = $course->bnsp_certification_link ?? '';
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
            'long_description' => $this->long_description,
            'key_takeaways' => array_values(array_filter((array) $this->key_takeaways)),
            'price' => $this->price,
            'status' => $this->status,
            'submission_enabled' => $this->submission_enabled,
            'submission_deadline' => $this->submission_deadline ?: null,
            'submission_instructions' => $this->submission_instructions,
            'submission_validity_days' => $this->submission_validity_days,
            'bnsp_certification_link' => $this->bnsp_certification_link ?: null,
        ];

        // Aturan sama dengan CourseManager: status tayang hanya diputuskan admin, dan harga kursus yang sudah
        // terbit juga hanya admin (instruktur hanya mengusulkan harga selama kursus masih draf).
        if (!auth()->user()->hasRole('admin')) {
            $data['status'] = $this->course->status;
            if ($this->course->status === 'published') {
                $data['price'] = $this->course->price;
            }
        }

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

    public function addTakeaway()
    {
        if (!empty(trim($this->new_takeaway))) {
            $this->key_takeaways[] = trim($this->new_takeaway);
            $this->new_takeaway = '';
        }
    }

    public function removeTakeaway($index)
    {
        if (isset($this->key_takeaways[$index])) {
            unset($this->key_takeaways[$index]);
            $this->key_takeaways = array_values($this->key_takeaways);
        }
    }

    public function render()
    {
        return view('livewire.admin.course-edit', [
            'categories' => Cache::remember('categories', 3600, fn() => Category::all())
        ]);
    }
}

