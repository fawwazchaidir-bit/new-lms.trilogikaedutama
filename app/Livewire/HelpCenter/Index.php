<?php

namespace App\Livewire\HelpCenter;

use Livewire\Component;
use App\Models\HelpCategory;
use App\Models\HelpArticle;

class Index extends Component
{
    use \Livewire\WithPagination;

    public $search = '';
    public $activeCategoryId = null;
    public $articleSlug = null;
    public $targetArticleId = null;

    protected $queryString = [
        'search' => ['except' => ''],
        'activeCategoryId' => ['except' => null, 'as' => 'category'],
        'articleSlug' => ['except' => null, 'as' => 'article'],
    ];

    public function mount()
    {
        if ($this->articleSlug) {
            $article = HelpArticle::where('slug', $this->articleSlug)
                ->whereHas('category', function ($q) {
                    if (!auth()->check() || !auth()->user()->hasRole('admin')) {
                        $q->where('is_admin_only', false);
                    }
                })
                ->first();
            if ($article) {
                $this->activeCategoryId = $article->category_id;
                $this->targetArticleId = $article->id;
            }
        }

        if (!$this->activeCategoryId) {
            // Default to "Umum" or first category if exists
            $categoryQuery = HelpCategory::orderBy('order');
            if (!auth()->check() || !auth()->user()->hasRole('admin')) {
                $categoryQuery->where('is_admin_only', false);
            }
            $firstCategory = $categoryQuery->first();
            if ($firstCategory) {
                $this->activeCategoryId = $firstCategory->id;
            }
        }
    }

    public function selectCategory($id)
    {
        $this->activeCategoryId = $id;
        $this->search = ''; // Clear search when switching category? Or keep it? keeping it is better usually, but the design suggests category-specific browsing. Let's keep it simple.
        $this->resetPage();
    }

    public function render()
    {
        $categoryQuery = HelpCategory::orderBy('order')->orderBy('name');
        if (!auth()->check() || !auth()->user()->hasRole('admin')) {
            $categoryQuery->where('is_admin_only', false);
        }
        $categories = $categoryQuery->get();

        $articles = HelpArticle::query()
            ->where('is_published', true)
            ->whereHas('category', function ($q) {
                if (!auth()->check() || !auth()->user()->hasRole('admin')) {
                    $q->where('is_admin_only', false);
                }
            })
            ->when($this->search, function ($q) {
                $q->where(function ($sub) {
                    $sub->where('title', 'like', '%' . $this->search . '%')
                        ->orWhere('content', 'like', '%' . $this->search . '%');
                });
            })
            ->when(!$this->search && $this->activeCategoryId, function ($q) {
                // If searching, maybe search across all categories? 
                // Or search within category? User image has search bar at top, above everything. 
                // Usually search is global. If search is empty, show category articles.
                $q->where('category_id', $this->activeCategoryId);
            })
            ->latest()
            ->paginate(10);

        return view('livewire.help-center.index', compact('categories', 'articles'))
            ->layout('layouts.symposium', ['title' => 'Pusat Bantuan']);
    }
}
