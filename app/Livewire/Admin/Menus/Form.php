<?php

namespace App\Livewire\Admin\Menus;

use App\Models\ActivityLog;
use App\Models\Collection;
use App\Models\Media;
use App\Models\Menu;
use App\Models\Page;
use App\Models\Product;
use App\Support\ImageUploader;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Menu editor (b7al Shopify / PrestaShop): 3 levels — item › column › link.
 * A top-level item can open a méga menu (columns or image + links, with up to 4 featured images).
 */
#[Title('Menu')]
class Form extends Component
{
    use WithFileUploads;

    public const PROTECTED_HANDLES = ['main-menu', 'footer'];

    public const MAX_ITEMS = 120;

    public const MAX_DEPTH = 3;

    public const MAX_MEGA_IMAGES = 4;

    #[Locked]
    public ?int $menuId = null;

    public string $title = '';

    public string $handle = '';

    /** @var list<array{id: string, label: string, type: string, ref: int|null, url: string|null, mega?: array, children: list<array<string, mixed>>}> */
    public array $items = [];

    /** Item being edited in the modal. */
    public array $editing = [];

    /** @var TemporaryUploadedFile|null méga menu image upload */
    public $megaUpload = null;

    public function mount(?Menu $menu = null): void
    {
        $this->authorize('content');
        $this->editing = $this->blankEditing();

        if ($menu?->exists) {
            $this->menuId = $menu->id;
            $this->title = $menu->title;
            $this->handle = $menu->handle;
            $this->items = $this->withIds($menu->items ?? []);
        }
    }

    private function blankEditing(): array
    {
        return ['id' => null, 'parent' => null, 'label' => '', 'type' => 'collection', 'ref' => '', 'url' => '', 'mega' => Menu::blankMega()];
    }

    private function withIds(array $items, int $depth = 1): array
    {
        return array_map(fn ($item) => [
            'id' => (string) Str::uuid(),
            'label' => (string) ($item['label'] ?? ''),
            'type' => (string) ($item['type'] ?? 'url'),
            'ref' => isset($item['ref']) ? (int) $item['ref'] : null,
            'url' => $item['url'] ?? null,
            'mega' => $depth === 1 ? Menu::normalizeMega($item['mega'] ?? null) : null,
            'children' => $depth < self::MAX_DEPTH ? $this->withIds($item['children'] ?? [], $depth + 1) : [],
        ], array_values($items));
    }

    public function openItem(?string $id = null, ?string $parent = null): void
    {
        $item = $id ? $this->find($id) : null;

        $this->editing = [
            'id' => $id,
            'parent' => $parent,
            'label' => $item['label'] ?? '',
            'type' => $item['type'] ?? 'collection',
            'ref' => isset($item['ref']) ? (string) $item['ref'] : '',
            'url' => $item['url'] ?? '',
            'mega' => Menu::normalizeMega($item['mega'] ?? null),
        ];
        $this->reset('megaUpload');
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'menu-item');
    }

    /** Méga menu settings only exist on top-level items. */
    public function editingIsTopLevel(): bool
    {
        return $this->editing['id'] ? $this->depthOf($this->editing['id']) === 1 : $this->editing['parent'] === null;
    }

    public function updatedMegaUpload(): void
    {
        $this->authorize('content');
        $this->validate(['megaUpload' => ImageUploader::rules()], [], ['megaUpload' => 'image']);

        if (count($this->editing['mega']['images']) >= self::MAX_MEGA_IMAGES) {
            throw ValidationException::withMessages(['megaUpload' => 'Quatre images maximum.']);
        }

        $data = ImageUploader::store($this->megaUpload, 'files');
        Media::create($data + [
            'original_name' => Str::limit($this->megaUpload->getClientOriginalName(), 250, ''),
            'user_id' => auth()->id(),
        ]);
        $this->editing['mega']['images'][] = ['path' => $data['path'], 'title' => '', 'url' => ''];
        $this->reset('megaUpload');
    }

    public function pickMegaImage(int $mediaId): void
    {
        $this->authorize('content');
        $media = Media::query()->where('mime', 'like', 'image/%')->findOrFail($mediaId);

        if (count($this->editing['mega']['images']) < self::MAX_MEGA_IMAGES) {
            $this->editing['mega']['images'][] = ['path' => $media->path, 'title' => '', 'url' => ''];
        }
    }

    public function removeMegaImage(int $index): void
    {
        array_splice($this->editing['mega']['images'], $index, 1);
    }

    public function saveItem(): void
    {
        $this->authorize('content');

        $this->validate([
            'editing.label' => ['required', 'string', 'max:80'],
            'editing.type' => ['required', Rule::in(array_keys(Menu::TYPES))],
            'editing.ref' => [Rule::requiredIf(in_array($this->editing['type'], ['collection', 'product', 'page'], true)), 'nullable', 'integer'],
            'editing.url' => [Rule::requiredIf($this->editing['type'] === 'url'), 'nullable', 'string', 'max:500'],
            'editing.mega.enabled' => ['boolean'],
            'editing.mega.layout' => [Rule::in(array_keys(Menu::MEGA_LAYOUTS))],
            'editing.mega.images' => ['array', 'max:'.self::MAX_MEGA_IMAGES],
            'editing.mega.images.*.path' => ['required', 'string', 'max:255'],
            'editing.mega.images.*.title' => ['nullable', 'string', 'max:80'],
            'editing.mega.images.*.url' => ['nullable', 'string', 'max:500'],
        ], [], ['editing.label' => 'libellé', 'editing.ref' => 'élément', 'editing.url' => 'lien', 'editing.mega.images.*.url' => 'lien', 'editing.mega.images.*.title' => 'titre']);

        $type = $this->editing['type'];
        if ($type === 'url' && Menu::safeUrl($this->editing['url']) === null) {
            throw ValidationException::withMessages(['editing.url' => 'Lien invalide (utilisez /chemin ou https://…).']);
        }

        $exists = match ($type) {
            'collection' => Collection::whereKey((int) $this->editing['ref'])->exists(),
            'product' => Product::whereKey((int) $this->editing['ref'])->exists(),
            'page' => Page::whereKey((int) $this->editing['ref'])->exists(),
            default => true,
        };
        if (! $exists) {
            throw ValidationException::withMessages(['editing.ref' => 'Élément introuvable.']);
        }

        $mega = null;
        if ($this->editingIsTopLevel()) {
            $mega = Menu::normalizeMega($this->editing['mega']);
            // Only pictures of the médiathèque, and only safe links.
            $known = Media::query()->whereIn('path', array_column($mega['images'], 'path'))->pluck('path')->all();
            foreach ($mega['images'] as $i => $image) {
                if (! in_array($image['path'], $known, true)) {
                    throw ValidationException::withMessages(["editing.mega.images.{$i}.path" => 'Image introuvable dans la médiathèque.']);
                }
                if ($image['url'] !== '' && Menu::safeUrl($image['url']) === null) {
                    throw ValidationException::withMessages(["editing.mega.images.{$i}.url" => 'Lien invalide (utilisez /chemin ou https://…).']);
                }
            }
        }

        $data = [
            'label' => trim($this->editing['label']),
            'type' => $type,
            'ref' => in_array($type, ['collection', 'product', 'page'], true) ? (int) $this->editing['ref'] : null,
            'url' => $type === 'url' ? trim($this->editing['url']) : null,
            'mega' => $mega,
        ];

        if ($this->editing['id']) {
            $this->items = $this->mapItems($this->items, fn ($item) => $item['id'] === $this->editing['id'] ? array_merge($item, $data) : $item);
        } elseif ($this->count($this->items) < self::MAX_ITEMS) {
            $new = $data + ['id' => (string) Str::uuid(), 'children' => []];
            $parent = $this->editing['parent'];
            if ($parent && $this->depthOf($parent) < self::MAX_DEPTH) {
                $new['mega'] = null;
                $this->items = $this->mapItems($this->items, function ($item) use ($new, $parent) {
                    if ($item['id'] === $parent) {
                        $item['children'][] = $new;
                    }

                    return $item;
                });
            } elseif (! $parent) {
                $this->items[] = $new;
            }
        }

        $this->dispatch('close-modal', name: 'menu-item');
    }

    public function removeItem(string $id): void
    {
        $this->items = $this->filterItems($this->items, $id);
    }

    public function sortItem(string $id, int $position): void
    {
        $this->items = $this->move($this->items, $id, $position);
    }

    /** Sort inside any parent: key "parentId:childId". */
    public function sortChild(string $key, int $position): void
    {
        [$parentId, $childId] = array_pad(explode(':', $key, 2), 2, '');
        $this->items = $this->mapItems($this->items, function ($item) use ($parentId, $childId, $position) {
            if ($item['id'] === $parentId) {
                $item['children'] = $this->move($item['children'], $childId, $position);
            }

            return $item;
        });
    }

    /** Make an item a child of the item above it (same level), within 3 levels. */
    public function indent(string $id): void
    {
        $this->items = $this->indentIn($this->items, $id, 1);
    }

    private function indentIn(array $list, string $id, int $depth): array
    {
        foreach ($list as $index => $item) {
            if ($item['id'] === $id) {
                if ($index === 0 || $depth + $this->height($item) > self::MAX_DEPTH) {
                    return $list;
                }
                $item['mega'] = null;
                array_splice($list, $index, 1);
                $list[$index - 1]['children'][] = $item;

                return $list;
            }
            $list[$index]['children'] = $this->indentIn($item['children'], $id, $depth + 1);
        }

        return $list;
    }

    /** Move a child one level up, just after its parent. */
    public function outdent(string $parentId, string $childId): void
    {
        $this->items = $this->outdentIn($this->items, $parentId, $childId, 1);
    }

    private function outdentIn(array $list, string $parentId, string $childId, int $depth): array
    {
        foreach ($list as $i => $item) {
            if ($item['id'] === $parentId) {
                $childIndex = collect($item['children'])->search(fn ($c) => $c['id'] === $childId);
                if ($childIndex === false) {
                    return $list;
                }
                $child = $item['children'][$childIndex];
                $child['mega'] = $depth === 1 ? Menu::blankMega() : null;
                array_splice($list[$i]['children'], $childIndex, 1);
                array_splice($list, $i + 1, 0, [$child]);

                return $list;
            }
            $list[$i]['children'] = $this->outdentIn($item['children'], $parentId, $childId, $depth + 1);
        }

        return $list;
    }

    public function save(): void
    {
        $this->authorize('content');

        $this->validate([
            'title' => ['required', 'string', 'max:120'],
            'handle' => ['nullable', 'string', 'max:60', 'alpha_dash:ascii', Rule::unique('menus', 'handle')->ignore($this->menuId)],
            'items' => ['array', 'max:'.self::MAX_ITEMS],
        ]);

        $menu = $this->menuId ? Menu::findOrFail($this->menuId) : new Menu;
        $isNew = ! $menu->exists;

        $handle = in_array($menu->handle, self::PROTECTED_HANDLES, true)
            ? $menu->handle
            : ($this->handle !== '' ? Str::slug($this->handle) : Str::slug($this->title));

        $strip = function (array $items, int $depth) use (&$strip) {
            return array_map(fn ($i) => array_filter([
                'label' => $i['label'], 'type' => $i['type'], 'ref' => $i['ref'], 'url' => $i['url'],
                'mega' => $depth === 1 && ! empty($i['mega']['enabled']) ? Menu::normalizeMega($i['mega']) : null,
                'children' => $depth < self::MAX_DEPTH ? $strip($i['children'] ?? [], $depth + 1) : [],
            ], fn ($v, $k) => $k !== 'mega' || $v !== null, ARRAY_FILTER_USE_BOTH), $items);
        };

        $menu->fill(['title' => trim($this->title), 'handle' => $handle, 'items' => $strip($this->items, 1)])->save();
        ActivityLog::record($isNew ? 'menu.created' : 'menu.updated', $menu);

        if ($isNew) {
            session()->flash('toast', 'Menu créé');
            $this->redirectRoute('admin.menus.edit', $menu, navigate: true);

            return;
        }

        $this->handle = $menu->handle;
        $this->dispatch('toast', message: 'Menu enregistré');
    }

    public function delete(): void
    {
        $this->authorize('content');
        $menu = Menu::findOrFail($this->menuId);
        abort_if(in_array($menu->handle, self::PROTECTED_HANDLES, true), 403);

        ActivityLog::record('menu.deleted', $menu, ['title' => $menu->title]);
        $menu->delete();

        session()->flash('toast', 'Menu supprimé');
        $this->redirectRoute('admin.menus.index', navigate: true);
    }

    /* ---------------------------------------------------------------- helpers */

    private function find(string $id, ?array $list = null): ?array
    {
        foreach ($list ?? $this->items as $item) {
            if ($item['id'] === $id) {
                return $item;
            }
            if ($found = $this->find($id, $item['children'] ?? [])) {
                return $found;
            }
        }

        return null;
    }

    /** 1 = top level, 0 = not found. */
    private function depthOf(string $id, ?array $list = null, int $depth = 1): int
    {
        foreach ($list ?? $this->items as $item) {
            if ($item['id'] === $id) {
                return $depth;
            }
            if ($d = $this->depthOf($id, $item['children'] ?? [], $depth + 1)) {
                return $d;
            }
        }

        return 0;
    }

    /** Levels in an item's subtree (1 for a leaf). */
    private function height(array $item): int
    {
        return 1 + max([0, ...array_map(fn ($c) => $this->height($c), $item['children'] ?? [])]);
    }

    private function count(array $items): int
    {
        return array_sum(array_map(fn ($i) => 1 + $this->count($i['children'] ?? []), $items));
    }

    private function mapItems(array $items, callable $fn): array
    {
        return array_map(function ($item) use ($fn) {
            $item = $fn($item);
            $item['children'] = $this->mapItems($item['children'] ?? [], $fn);

            return $item;
        }, $items);
    }

    private function filterItems(array $items, string $id): array
    {
        return array_values(array_map(function ($item) use ($id) {
            $item['children'] = $this->filterItems($item['children'] ?? [], $id);

            return $item;
        }, array_filter($items, fn ($i) => $i['id'] !== $id)));
    }

    private function move(array $list, string $id, int $position): array
    {
        $index = collect($list)->search(fn ($i) => $i['id'] === $id);
        if ($index === false) {
            return $list;
        }
        $item = $list[$index];
        array_splice($list, $index, 1);
        array_splice($list, max(0, min($position, count($list))), 0, [$item]);

        return $list;
    }

    public function render(): View
    {
        $options = match ($this->editing['type'] ?? null) {
            'collection' => Collection::orderBy('title')->limit(500)->pluck('title', 'id')->all(),
            'product' => Product::orderBy('title')->limit(500)->pluck('title', 'id')->all(),
            'page' => Page::orderBy('title')->limit(500)->pluck('title', 'id')->all(),
            default => [],
        };

        $topLevel = $this->editingIsTopLevel();

        return view('livewire.admin.menus.form', [
            'refOptions' => $options,
            'isProtected' => in_array($this->handle, self::PROTECTED_HANDLES, true),
            'editingTopLevel' => $topLevel,
            'mediaLibrary' => $topLevel && ! empty($this->editing['mega']['enabled'])
                ? Media::query()->where('mime', 'like', 'image/%')->latest('id')->limit(24)->get(['id', 'path', 'original_name'])
                : collect(),
        ]);
    }
}
