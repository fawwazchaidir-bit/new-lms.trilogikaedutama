<div class="space-y-6">
    <!-- Success Alert -->
    @if(session()->has('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl flex items-center gap-3">
            <div class="w-8 h-8 bg-emerald-100 rounded-full flex items-center justify-center flex-shrink-0">
                <i class="fad fa-check text-emerald-600"></i>
            </div>
            <p class="font-medium">{{ session('success') }}</p>
        </div>
    @endif

    <!-- Header -->
    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-lg font-bold text-gray-900">Course Curriculum</h2>
            <p class="text-sm text-gray-500 mt-0.5">Organize your course into modules and lessons</p>
        </div>
        <button wire:click="openModuleModal()" 
            class="inline-flex items-center px-4 py-2.5 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white font-semibold rounded-lg shadow-lg shadow-indigo-500/25 hover:shadow-indigo-500/40 transition-all text-sm">
            <i class="fad fa-layer-plus mr-2"></i> Add Module
        </button>
    </div>

    <!-- Modules List -->
    @forelse($course->modules()->orderBy('order')->get() as $module)
    <div wire:key="module-{{ $module->id }}" class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <!-- Module Header -->
        <div class="bg-gradient-to-r from-slate-50 to-gray-50 px-5 py-4 border-b border-gray-100">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <div class="w-12 h-12 bg-gradient-to-br from-indigo-500 to-purple-600 rounded-xl flex items-center justify-center shadow-lg shadow-indigo-500/20">
                        <span class="text-white font-bold">{{ $loop->iteration }}</span>
                    </div>
                    <div>
                        <h3 class="font-bold text-gray-900 text-lg">{{ $module->title }}</h3>
                        <p class="text-sm text-gray-500 mt-0.5">
                            <i class="fad fa-book-open mr-1"></i> {{ $module->lessons->count() }} lessons
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-1">
                    <button wire:click="openModuleModal({{ $module->id }})" 
                        class="w-10 h-10 flex items-center justify-center rounded-xl text-gray-500 hover:text-indigo-600 hover:bg-indigo-50 transition-all" 
                        title="Edit Module">
                        <i class="fad fa-pen"></i>
                    </button>
                    <button onclick="confirm('Delete this module and all its lessons?') || event.stopImmediatePropagation()" 
                        wire:click="deleteModule({{ $module->id }})" 
                        class="w-10 h-10 flex items-center justify-center rounded-xl text-gray-500 hover:text-red-600 hover:bg-red-50 transition-all" 
                        title="Delete Module">
                        <i class="fad fa-trash"></i>
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Lessons List -->
        <div class="p-4 space-y-3">
            @foreach($module->lessons()->orderBy('order')->get() as $lesson)
            <div wire:key="lesson-{{ $lesson->id }}" 
                class="flex items-center justify-between p-4 bg-gray-50 hover:bg-gray-100/80 border border-gray-100 rounded-xl transition-all group">
                <div class="flex items-center gap-4">
                    <!-- Lesson Type Icon -->
                    @if($lesson->type === 'video')
                        <div class="w-12 h-12 bg-gradient-to-br from-red-500 to-rose-600 rounded-xl flex items-center justify-center shadow-lg shadow-red-500/20 flex-shrink-0">
                            <i class="fad fa-play text-white"></i>
                        </div>
                    @elseif($lesson->type === 'text')
                        <div class="w-12 h-12 bg-gradient-to-br from-blue-500 to-cyan-600 rounded-xl flex items-center justify-center shadow-lg shadow-blue-500/20 flex-shrink-0">
                            <i class="fad fa-file-alt text-white"></i>
                        </div>
                    @else
                        <div class="w-12 h-12 bg-gradient-to-br from-amber-500 to-orange-600 rounded-xl flex items-center justify-center shadow-lg shadow-amber-500/20 flex-shrink-0">
                            <i class="fad fa-question text-white"></i>
                        </div>
                    @endif
                    
                    <div>
                        <h4 class="font-semibold text-gray-900">{{ $lesson->title }}</h4>
                        <div class="flex items-center gap-3 mt-1">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-medium 
                                {{ $lesson->type === 'video' ? 'bg-red-100 text-red-700' : ($lesson->type === 'text' ? 'bg-blue-100 text-blue-700' : 'bg-amber-100 text-amber-700') }}">
                                <i class="fad {{ $lesson->type === 'video' ? 'fa-video' : ($lesson->type === 'text' ? 'fa-file-alt' : 'fa-question-circle') }} mr-1 text-[10px]"></i>
                                {{ ucfirst($lesson->type) }}
                            </span>
                            @if($lesson->duration)
                                <span class="text-xs text-gray-500">
                                    <i class="fad fa-clock mr-1"></i>
                                    {{ floor($lesson->duration / 60) }}:{{ str_pad($lesson->duration % 60, 2, '0', STR_PAD_LEFT) }}
                                </span>
                            @endif
                            @if($lesson->is_preview)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-bold bg-emerald-100 text-emerald-700">
                                    <i class="fad fa-eye mr-1"></i> Preview
                                </span>
                            @endif
                        </div>
                    </div>
                </div>
                
                <!-- Lesson Actions -->
                <div class="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                    <button wire:click="openLessonModal({{ $module->id }}, {{ $lesson->id }})" 
                        class="w-9 h-9 flex items-center justify-center rounded-lg text-gray-500 hover:text-indigo-600 hover:bg-indigo-100 transition-all" 
                        title="Edit Lesson">
                        <i class="fad fa-pen text-sm"></i>
                    </button>
                    <button onclick="confirm('Delete this lesson?') || event.stopImmediatePropagation()" 
                        wire:click="deleteLesson({{ $lesson->id }})" 
                        class="w-9 h-9 flex items-center justify-center rounded-lg text-gray-500 hover:text-red-600 hover:bg-red-100 transition-all" 
                        title="Delete Lesson">
                        <i class="fad fa-trash text-sm"></i>
                    </button>
                </div>
            </div>
            @endforeach
            
            <!-- Add Lesson Button -->
            <button wire:click="openLessonModal({{ $module->id }})" 
                class="w-full flex items-center justify-center gap-2 p-4 border-2 border-dashed border-gray-200 rounded-xl text-gray-400 hover:border-indigo-300 hover:text-indigo-600 hover:bg-indigo-50/50 transition-all group">
                <i class="fad fa-plus-circle text-lg group-hover:scale-110 transition-transform"></i>
                <span class="font-medium">Add Lesson to "{{ $module->title }}"</span>
            </button>
        </div>
    </div>
    @empty
    <!-- Empty State -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 px-6 py-16 text-center">
        <div class="flex flex-col items-center">
            <div class="w-20 h-20 bg-gradient-to-br from-indigo-100 to-purple-100 rounded-2xl flex items-center justify-center mb-6">
                <i class="fad fa-layer-group text-indigo-500 text-3xl"></i>
            </div>
            <h3 class="text-lg font-bold text-gray-900 mb-2">No content yet</h3>
            <p class="text-gray-500 mb-6 max-w-sm">Start building your curriculum by adding modules. Each module can contain multiple lessons.</p>
            <button wire:click="openModuleModal()" 
                class="inline-flex items-center px-5 py-2.5 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white font-semibold rounded-xl shadow-lg shadow-indigo-500/25 hover:shadow-indigo-500/40 transition-all">
                <i class="fad fa-plus mr-2"></i> Add First Module
            </button>
        </div>
    </div>
    @endforelse

    <!-- Module Modal -->
    @if($isModuleModalOpen)
    <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 9999; display: flex; align-items: center; justify-content: center;">
        <div wire:click="closeModuleModal()" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); z-index: 9998;"></div>
        <div style="position: relative; z-index: 9999; width: 100%; max-width: 480px; margin: 20px;">
            <div class="bg-white rounded-2xl shadow-2xl">
                <div class="px-6 py-5 border-b border-gray-100">
                    <h3 class="text-xl font-bold text-gray-900">
                        {{ $moduleId ? 'Edit Module' : 'Add New Module' }}
                    </h3>
                </div>
                <form wire:submit.prevent="saveModule()">
                    <div class="p-6">
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            Module Title <span class="text-red-500">*</span>
                        </label>
                        <input type="text" wire:model="moduleTitle" 
                            class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none" 
                            placeholder="e.g. Getting Started">
                        @error('moduleTitle') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                    </div>
                    <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 rounded-b-2xl flex items-center justify-end gap-3">
                        <button type="button" wire:click="closeModuleModal()" class="px-5 py-2.5 text-gray-700 font-medium hover:bg-gray-200 rounded-xl transition-all">Cancel</button>
                        <button type="submit" class="px-6 py-2.5 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white font-semibold rounded-xl shadow-lg shadow-indigo-500/25 transition-all">
                            <i class="fad fa-save mr-2"></i> Save Module
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    <!-- Lesson Modal -->
    @if($isLessonModalOpen)
    <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; overflow-y: auto;">
        <div wire:click="closeLessonModal()" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); z-index: 9998;"></div>
        <div style="position: relative; z-index: 9999; width: 100%; max-width: 640px; margin: 20px; max-height: 90vh; overflow-y: auto;">
            <div class="relative w-full max-w-2xl bg-white rounded-2xl shadow-2xl">
                <div class="px-6 py-5 border-b border-gray-100">
                    <h3 class="text-xl font-bold text-gray-900">
                        {{ $lessonId ? 'Edit Lesson' : 'Add New Lesson' }}
                    </h3>
                    <p class="text-sm text-gray-500 mt-1">Fill in the lesson details below</p>
                </div>
                <form wire:submit.prevent="saveLesson()">
                    <div class="p-6 space-y-5">
                        <!-- Title -->
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                Lesson Title <span class="text-red-500">*</span>
                            </label>
                            <input type="text" wire:model="lessonTitle" 
                                class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none" 
                                placeholder="e.g. Introduction to Variables">
                            @error('lessonTitle') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                        </div>

                        <!-- Type & Duration -->
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Lesson Type <span class="text-red-500">*</span>
                                </label>
                                <select wire:model="lessonType" 
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none appearance-none cursor-pointer">
                                    <option value="video">🎬 Video</option>
                                    <option value="text">📄 Text Content</option>
                                    <option value="quiz">❓ Quiz</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Duration <span class="text-gray-400 font-normal">(seconds)</span>
                                </label>
                                <input type="number" wire:model="lessonDuration" 
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none" 
                                    placeholder="e.g. 300">
                            </div>
                        </div>

                        <!-- Content -->
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                Content <span class="text-gray-400 font-normal">(URL or text)</span>
                            </label>
                            <textarea wire:model="lessonContent" rows="4" 
                                class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm font-mono focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none resize-none" 
                                placeholder="Paste video URL or enter text content..."></textarea>
                        </div>

                        <!-- Preview Toggle -->
                        <div class="flex items-center gap-3 p-4 bg-gray-50 rounded-xl">
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" wire:model="lessonIsPreview" class="sr-only peer">
                                <div class="w-11 h-6 bg-gray-300 peer-focus:ring-4 peer-focus:ring-indigo-100 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
                            </label>
                            <div>
                                <span class="font-medium text-gray-900">Allow Free Preview</span>
                                <p class="text-xs text-gray-500">Non-enrolled users can view this lesson</p>
                            </div>
                        </div>
                    </div>
                    <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 rounded-b-2xl flex items-center justify-end gap-3">
                        <button type="button" wire:click="closeLessonModal()" class="px-5 py-2.5 text-gray-700 font-medium hover:bg-gray-200 rounded-xl transition-all">Cancel</button>
                        <button type="submit" class="px-6 py-2.5 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white font-semibold rounded-xl shadow-lg shadow-indigo-500/25 transition-all">
                            <i class="fad fa-save mr-2"></i> Save Lesson
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
</div>
