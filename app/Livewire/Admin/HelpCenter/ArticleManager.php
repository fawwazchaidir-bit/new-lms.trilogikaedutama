<?php

namespace App\Livewire\Admin\HelpCenter;

use Livewire\Component;
use App\Support\RichText;
use Illuminate\Validation\ValidationException;
use App\Models\HelpArticle;
use App\Models\HelpCategory;

class ArticleManager extends Component
{
    use \App\Livewire\Admin\Concerns\RequiresAdmin;
    use \Livewire\WithPagination;
    use \Livewire\WithFileUploads;

    public $search, $filterCategory;
    public $title, $slug, $content, $category_id, $is_published = true, $articleId;
    public $isOpen = false;
    public $articleImage;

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

        // Paket C6: artikel ditampilkan sebagai HTML ke pengunjung Help Center, jadi dibersihkan sebelum disimpan.
        $content = RichText::clean($this->content);

        if (RichText::isBlank($content)) {
            throw ValidationException::withMessages([
                'content' => 'Isi artikel kosong setelah elemen yang tidak diizinkan (skrip, iframe, dll.) dibuang.',
            ]);
        }

        HelpArticle::updateOrCreate(['id' => $this->articleId], [
            'title' => $this->title,
            'slug' => $this->slug,
            'category_id' => $this->category_id,
            'content' => $content,
            'is_published' => $this->is_published,
        ]);

        session()->flash('success', $this->articleId ? 'Article Updated Successfully.' : 'Article Created Successfully.');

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
        HelpArticle::find($id)->delete();
        session()->flash('success', 'Article Deleted Successfully.');
    }

    /**
     * Upload and insert image into article content
     */
    public function uploadArticleImage()
    {
        $this->validate([
            'articleImage' => 'required|image|max:2048',
        ]);

        $image = $this->articleImage;
        $originalPath = $image->getRealPath();

        // Load image based on mime type
        $mime = getimagesize($originalPath)['mime'];
        $sourceImage = null;

        switch ($mime) {
            case 'image/jpeg':
                $sourceImage = imagecreatefromjpeg($originalPath);
                break;
            case 'image/png':
                $sourceImage = imagecreatefrompng($originalPath);
                break;
            case 'image/webp':
                $sourceImage = imagecreatefromwebp($originalPath);
                break;
            case 'image/gif':
                $sourceImage = imagecreatefromgif($originalPath);
                break;
        }

        if (!$sourceImage) {
            $this->addError('articleImage', 'Unsupported image format or corrupt file.');
            return;
        }

        // Processing (Resize & Convert)
        $maxWidth = 1200;
        $width = imagesx($sourceImage);
        $height = imagesy($sourceImage);

        $newImage = $sourceImage;

        // Resize if needed
        if ($width > $maxWidth) {
            $newHeight = floor($height * ($maxWidth / $width));
            $newImage = imagecreatetruecolor($maxWidth, $newHeight);

            // Preserve transparency for PNG/GIF/WebP
            if ($mime == 'image/png' || $mime == 'image/gif' || $mime == 'image/webp') {
                imagealphablending($newImage, false);
                imagesavealpha($newImage, true);
                $transparent = imagecolorallocatealpha($newImage, 255, 255, 255, 127);
                imagefilledrectangle($newImage, 0, 0, $maxWidth, $newHeight, $transparent);
            }

            imagecopyresampled($newImage, $sourceImage, 0, 0, 0, 0, $maxWidth, $newHeight, $width, $height);
        }

        // Generate filename
        $fileName = 'img_' . uniqid() . '.webp';
        $directory = 'public/article-images';
        $fullPath = storage_path('app/' . $directory . '/' . $fileName);

        // Ensure directory exists
        if (!file_exists(storage_path('app/' . $directory))) {
            mkdir(storage_path('app/' . $directory), 0755, true);
        }

        // Save as WebP
        imagewebp($newImage, $fullPath, 80); // Quality 80

        // Clean up memory
        if ($newImage !== $sourceImage)
            imagedestroy($newImage);
        imagedestroy($sourceImage);

        // Get public URL
        $url = \Illuminate\Support\Facades\Storage::url('article-images/' . $fileName);

        // Prepend HTML to content (for Trix Editor)
        $htmlImage = "<div><figure class='attachment attachment--preview attachment--png'>
        <img src='{$url}' width='100%' class='rounded-xl shadow-md mb-6'>
        <figcaption class='attachment__caption'></figcaption>
    </figure><br></div>";

        $this->content = $htmlImage . $this->content;

        // Reset input
        $this->articleImage = null;
        session()->flash('success_upload', 'Image inserted at the top successfully!');
    }

    /**
     * Remove an image from the article content
     */
    public function removeArticleImage($imageUrl)
    {
        if (!$this->content) {
            return;
        }

        // Find and remove the entire figure/div block containing this image
        $escapedUrl = preg_quote($imageUrl, '/');

        // Remove figure blocks with this image
        $this->content = preg_replace(
            '/<div[^>]*>\\s*<figure[^>]*>\\s*<img[^>]*src=["\']' . $escapedUrl . '["\'][^>]*>.*?<\\/figure>\\s*<br>\\s*<\\/div>/s',
            '',
            $this->content
        );

        // Also try simpler img tag removal if above didn't match
        $this->content = preg_replace(
            '/<img[^>]*src=["\']' . $escapedUrl . '["\'][^>]*>/s',
            '',
            $this->content
        );

        // Optionally delete the physical file if it's in our storage
        if (str_contains($imageUrl, '/storage/article-images/')) {
            $filename = basename($imageUrl);
            $filePath = 'article-images/' . $filename;
            if (\Illuminate\Support\Facades\Storage::disk('public')->exists($filePath)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($filePath);
            }
        }

        session()->flash('success_upload', 'Image removed successfully!');
    }
}
