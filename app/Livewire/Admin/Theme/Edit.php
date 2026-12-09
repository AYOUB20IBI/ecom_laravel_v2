<?php

namespace App\Livewire\Admin\Theme;

use App\Models\ActivityLog;
use App\Models\Collection;
use App\Models\Menu;
use App\Models\Setting;
use App\Support\ImageUploader;
use App\Support\Theme;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Personnaliser le thème')]
class Edit extends Component
{
    use WithFileUploads;

    public string $primaryColor = '#1a1a1a';

    public string $accentColor = '#008060';

    public string $backgroundColor = '#ffffff';

    public string $font = 'Inter';

    public string $headingFont = 'Inter';

    public string $announcement = '';

    /** @var list<array{id: string, type: string, enabled: bool, settings: array<string, mixed>}> */
    public array $sections = [];

    public ?string $openSection = null;

    /** Uploads keyed by section id. */
    public array $sectionImages = [];

    public $logo = null;

    public ?string $logoPath = null;

    public function mount(): void
    {
        $this->authorize('content');

        $theme = Setting::group('theme');
        $this->primaryColor = Theme::safeColor($theme['primary_color'] ?? null, '#1a1a1a');
        $this->accentColor = Theme::safeColor($theme['accent_color'] ?? null, '#008060');
        $this->backgroundColor = Theme::safeColor($theme['background_color'] ?? null, '#ffffff');
        $this->font = $theme['font'] ?? 'Inter';
        $this->headingFont = $theme['heading_font'] ?? $this->font;
        $this->announcement = (string) ($theme['announcement'] ?? '');
        $this->sections = array_values(array_filter($theme['home_sections'] ?? [], fn ($s) => isset(Theme::SECTIONS[$s['type'] ?? ''])));
        $this->logoPath = Setting::get('store.logo');
    }

    public function addSection(string $type): void
    {
        $this->authorize('content');

        if (isset(Theme::SECTIONS[$type]) && count($this->sections) < Theme::MAX_SECTIONS) {
            $section = Theme::newSection($type);
            $this->sections[] = $section;
            $this->openSection = $section['id'];
        }
    }

    public function removeSection(string $id): void
    {
        $this->sections = array_values(array_filter($this->sections, fn ($s) => $s['id'] !== $id));
    }

    public function toggleSection(string $id): void
    {
        foreach ($this->sections as $i => $section) {
            if ($section['id'] === $id) {
                $this->sections[$i]['enabled'] = ! $section['enabled'];
            }
        }
    }

    public function sortSection(string $id, int $position): void
    {
        $index = collect($this->sections)->search(fn ($s) => $s['id'] === $id);
        if ($index === false) {
            return;
        }
        $item = $this->sections[$index];
        array_splice($this->sections, $index, 1);
        array_splice($this->sections, max(0, min($position, count($this->sections))), 0, [$item]);
    }

    public function updatedSectionImages(mixed $value, string $id): void
    {
        $this->authorize('content');
        $this->validate(["sectionImages.{$id}" => ImageUploader::rules(10240)]);

        foreach ($this->sections as $i => $section) {
            if ($section['id'] === $id && array_key_exists('image_path', $section['settings'])) {
                $this->sections[$i]['settings']['image_path'] = ImageUploader::store($this->sectionImages[$id], 'theme', 2400)['path'];
            }
        }
        unset($this->sectionImages[$id]);
    }

    public function removeSectionImage(string $id): void
    {
        foreach ($this->sections as $i => $section) {
            if ($section['id'] === $id) {
                $this->sections[$i]['settings']['image_path'] = null;
            }
        }
    }

    public function save(): void
    {
        $this->authorize('content');

        $this->validate([
            'primaryColor' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'accentColor' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'backgroundColor' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'font' => ['required', Rule::in(array_keys(Theme::FONTS))],
            'headingFont' => ['required', Rule::in(array_keys(Theme::FONTS))],
            'announcement' => ['nullable', 'string', 'max:160'],
            'logo' => ['nullable', ...ImageUploader::rules(2048)],
            'sections' => ['array', 'max:'.Theme::MAX_SECTIONS],
            'sections.*.type' => ['required', Rule::in(array_keys(Theme::SECTIONS))],
            'sections.*.enabled' => ['boolean'],
            'sections.*.settings.heading' => ['nullable', 'string', 'max:160'],
            'sections.*.settings.text' => ['nullable', 'string', 'max:2000'],
            'sections.*.settings.button_label' => ['nullable', 'string', 'max:60'],
            'sections.*.settings.button_url' => ['nullable', 'string', 'max:500'],
            'sections.*.settings.collection_id' => ['nullable', 'integer', 'exists:collections,id'],
            'sections.*.settings.collection_ids' => ['nullable', 'array', 'max:12'],
            'sections.*.settings.collection_ids.*' => ['integer', 'exists:collections,id'],
            'sections.*.settings.limit' => ['nullable', 'integer', Rule::in([4, 8, 12])],
            'sections.*.settings.image_position' => ['nullable', Rule::in(['left', 'right'])],
        ]);

        foreach ($this->sections as $i => $section) {
            $url = $section['settings']['button_url'] ?? null;
            if ($url !== null && $url !== '' && Menu::safeUrl($url) === null) {
                throw ValidationException::withMessages(["sections.{$i}.settings.button_url" => 'Lien invalide (utilisez /chemin ou https://…).']);
            }
        }

        if ($this->logo) {
            if ($this->logoPath) {
                Storage::disk('public')->delete($this->logoPath);
            }
            $this->logoPath = ImageUploader::store($this->logo, 'logos', 600)['path'];
            $this->logo = null;
            Setting::put('store', array_replace(Setting::group('store'), ['logo' => $this->logoPath]));
        }

        $sections = collect($this->sections)->map(function ($s) {
            $settings = collect($s['settings'])->map(fn ($v) => is_string($v) ? Str::limit(trim($v), 2000, '') : $v)->all();
            if (isset($settings['collection_id'])) {
                $settings['collection_id'] = $settings['collection_id'] === '' ? null : (int) $settings['collection_id'];
            }
            if (isset($settings['collection_ids'])) {
                $settings['collection_ids'] = array_values(array_map('intval', $settings['collection_ids']));
            }
            if (isset($settings['limit'])) {
                $settings['limit'] = (int) $settings['limit'];
            }

            return ['id' => $s['id'], 'type' => $s['type'], 'enabled' => (bool) $s['enabled'], 'settings' => $settings];
        })->values()->all();

        $value = [
            'primary_color' => $this->primaryColor,
            'accent_color' => $this->accentColor,
            'background_color' => $this->backgroundColor,
            'font' => $this->font,
            'heading_font' => $this->headingFont,
            'announcement' => trim($this->announcement),
            'home_sections' => $sections,
        ];

        Setting::put('theme', $value);
        ActivityLog::record('theme.updated');

        $this->dispatch('toast', message: 'Boutique en ligne enregistrée');
    }

    public function render(): View
    {
        return view('livewire.admin.theme.edit', [
            'collections' => Collection::orderBy('title')->pluck('title', 'id')->all(),
        ]);
    }
}
