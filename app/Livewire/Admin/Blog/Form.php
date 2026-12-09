<?php

namespace App\Livewire\Admin\Blog;

use App\Livewire\Concerns\WithSeoImage;
use App\Models\ActivityLog;
use App\Models\BlogPost;
use App\Support\Html;
use App\Support\ImageUploader;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Article de blog')]
class Form extends Component
{
    use WithFileUploads, WithSeoImage;

    #[Locked]
    public ?int $postId = null;

    public string $title = '';

    public string $body = '';

    public string $excerpt = '';

    public string $status = 'draft';

    public string $publishedDate = '';

    public string $publishedTime = '';

    public string $tags = '';

    public string $slug = '';

    public string $seoTitle = '';

    public string $seoDescription = '';

    public $image = null;

    #[Locked]
    public ?string $imagePath = null;

    public function mount(?BlogPost $post = null): void
    {
        $this->authorize('content');

        if ($post?->exists) {
            $this->postId = $post->id;
            $this->title = $post->title;
            $this->body = (string) $post->body;
            $this->excerpt = (string) $post->excerpt;
            $this->status = $post->status;
            $this->publishedDate = $post->published_at?->format('Y-m-d') ?? '';
            $this->publishedTime = $post->published_at?->format('H:i') ?? '';
            $this->tags = implode(', ', $post->tags ?? []);
            $this->slug = $post->slug;
            $this->seoTitle = (string) $post->seo_title;
            $this->seoDescription = (string) $post->seo_description;
            $this->seoImageMount($post);
            $this->imagePath = $post->image_path;
        }
    }

    public function removeImage(): void
    {
        $this->authorize('content');
        $this->image = null;
        $this->imagePath = null;
    }

    public function save(): void
    {
        $this->authorize('content');

        $this->validate([
            'title' => ['required', 'string', 'max:190'],
            'body' => ['nullable', 'string', 'max:200000'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'publishedDate' => ['nullable', 'date_format:Y-m-d'],
            'publishedTime' => ['nullable', 'date_format:H:i'],
            'tags' => ['nullable', 'string', 'max:500'],
            'slug' => ['nullable', 'string', 'max:190', 'alpha_dash:ascii', Rule::unique('blog_posts', 'slug')->ignore($this->postId)],
            'seoTitle' => ['nullable', 'string', 'max:70'],
            'seoDescription' => ['nullable', 'string', 'max:320'],
            ...$this->seoImageRules(),
            'image' => ['nullable', ...ImageUploader::rules(5120)],
        ]);

        $post = $this->postId ? BlogPost::findOrFail($this->postId) : new BlogPost(['author_id' => auth()->id()]);
        $isNew = ! $post->exists;

        if ($post->image_path && $post->image_path !== $this->imagePath) {
            Storage::disk('public')->delete($post->image_path); // removed or replaced
        }
        if ($this->image) {
            if ($post->image_path) {
                Storage::disk('public')->delete($post->image_path);
            }
            $this->imagePath = ImageUploader::store($this->image, 'blog', 1600)['path'];
            $this->image = null;
        }

        $publishedAt = $this->publishedDate !== ''
            ? Carbon::parse($this->publishedDate.' '.($this->publishedTime ?: '00:00'))
            : ($this->status === 'published' ? ($post->published_at ?? now()) : null);

        $tags = collect(explode(',', $this->tags))->map(fn ($t) => Str::limit(trim($t), 40, ''))->filter()->unique()->take(30)->values()->all();

        $post->fill([
            'title' => trim($this->title),
            'slug' => $this->slug !== '' ? Str::slug($this->slug) : BlogPost::uniqueSlug($this->title, $post->id),
            'body' => Html::clean($this->body),
            'excerpt' => trim($this->excerpt) ?: null,
            'status' => $this->status,
            'published_at' => $publishedAt,
            'tags' => $tags ?: null,
            'seo_title' => $this->seoTitle ?: null,
            'seo_description' => $this->seoDescription ?: null,
            ...$this->seoImageAttributes($post->seo_image_path),
            'image_path' => $this->imagePath,
        ])->save();

        ActivityLog::record($isNew ? 'blog_post.created' : 'blog_post.updated', $post);

        if ($isNew) {
            session()->flash('toast', 'Article créé');
            $this->redirectRoute('admin.blog.edit', $post, navigate: true);

            return;
        }

        $this->slug = $post->slug;
        $this->publishedDate = $post->published_at?->format('Y-m-d') ?? '';
        $this->publishedTime = $post->published_at?->format('H:i') ?? '';
        $this->dispatch('toast', message: 'Article enregistré');
    }

    public function delete(): void
    {
        $this->authorize('content');
        $post = BlogPost::findOrFail($this->postId);

        ActivityLog::record('blog_post.deleted', $post, ['title' => $post->title]);
        if ($post->image_path) {
            Storage::disk('public')->delete($post->image_path);
        }
        $post->delete();

        session()->flash('toast', 'Article supprimé');
        $this->redirectRoute('admin.blog.index', navigate: true);
    }

    protected function authorizeSeoImage(): void
    {
        $this->authorize('content');
    }

    public function render(): View
    {
        return view('livewire.admin.blog.form');
    }
}
