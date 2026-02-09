<?php

namespace App\Livewire\Admin\HelpCenter;

use Livewire\Component;
use App\Models\HelpArticle;
use App\Models\HelpCategory;

class ArticleManager extends Component
{
    use \Livewire\WithPagination;

    public $search, $filterCategory;
    public $title, $slug, $content, $category_id, $is_published = true, $articleId;
    public $isOpen = false;
    public $confirmingDeletion = false;

    public function render()
    {
        $params = $this->search;
        $filterCat = $this->filterCategory;

        $articles = HelpArticle::with('category')
            ->when($params, function ($q) use ($params) {
                $q->where('title', 'like', '%' . $params . '%');
            })
            ->when($filterCat, function ($q) use ($filterCat) {
                $q->where('category_id', $filterCat);
            })
            ->latest()
            ->paginate(10);

        $categories = HelpCategory::orderBy('name')->get();

        return view('livewire.admin.help-center.article-manager', compact('articles', 'categories'))
            ->layout('layouts.admin');
    }

    public function create()
    {
        $this->resetInputFields();
        $this->openModal();
    }

    public function openModal()
    {
        $this->isOpen = true;
    }

    public function closeModal()
    {
        $this->isOpen = false;
        $this->resetInputFields();
    }

    private function resetInputFields()
    {
        $this->title = '';
        $this->slug = '';
        $this->content = '';
        $this->category_id = null;
        $this->is_published = true;
        $this->articleId = null;
    }

    public function updatedTitle()
    {
        $this->slug = \Illuminate\Support\Str::slug($this->title);
    }

    public function store()
    {
        $this->validate([
            'title' => 'required',
            'slug' => 'required|unique:help_articles,slug,' . $this->articleId,
            'category_id' => 'required',
            'content' => 'required',
        ]);

        HelpArticle::updateOrCreate(['id' => $this->articleId], [
            'title' => $this->title,
            'slug' => $this->slug,
            'category_id' => $this->category_id,
            'content' => $this->content,
            'is_published' => $this->is_published,
        ]);

        session()->flash('message', $this->articleId ? 'Article Updated Successfully.' : 'Article Created Successfully.');

        $this->closeModal();
    }

    public function edit($id)
    {
        $article = HelpArticle::findOrFail($id);
        $this->articleId = $id;
        $this->title = $article->title;
        $this->slug = $article->slug;
        $this->category_id = $article->category_id;
        $this->content = $article->content;
        $this->is_published = $article->is_published;

        $this->openModal();
    }

    public function delete($id)
    {
        $this->articleId = $id;
        $this->confirmingDeletion = true;
    }

    public function destroy()
    {
        if ($this->articleId) {
            HelpArticle::find($this->articleId)->delete();
            session()->flash('message', 'Article Deleted Successfully.');
            $this->confirmingDeletion = false;
            $this->articleId = null;
        }
    }
}
