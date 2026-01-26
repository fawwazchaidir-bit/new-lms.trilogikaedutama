<?php

namespace App\Livewire\Certificate;

use App\Models\Certificate;
use Livewire\Component;
use Livewire\Attributes\Layout;

#[Layout('layouts.blank')]
class Show extends Component
{
    public ?Certificate $certificate = null;
    public bool $isValid = false;

    public function mount(string $uuid)
    {
        $this->certificate = Certificate::where('uuid', $uuid)
            ->where('status', 'published')
            ->with(['user', 'course'])
            ->first();

        $this->isValid = $this->certificate !== null;
        
        // Backfill grade if missing (for legacy certificates)
        if ($this->isValid && $this->certificate->grade === null) {
            $this->backfillGrade();
        }
    }
    
    protected function backfillGrade()
    {
        try {
            // Calculate grade
            $gradingService = app(\App\Services\GradingService::class);
            $gradeData = $gradingService->updateCourseGrade(
                $this->certificate->user_id, 
                $this->certificate->course_id
            );
            
            // Update certificate
            $this->certificate->update([
                'final_score' => $gradeData['final_score'] ?? 0,
                'grade' => $gradeData['grade'] ?? 'N/A',
            ]);
            
            // Refresh model
            $this->certificate->refresh();
        } catch (\Exception $e) {
            // Silent fail, just don't show grade
        }
    }

    public function render()
    {
        return view('livewire.certificate.show');
    }
}
