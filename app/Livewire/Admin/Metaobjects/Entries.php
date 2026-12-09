<?php

namespace App\Livewire\Admin\Metaobjects;

use App\Models\Media;
use App\Models\Metaobject;
use App\Models\MetaobjectDefinition;
use App\Support\FieldType;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Métaobjets')]
class Entries extends Component
{
    use WithPagination;

    #[Locked]
    public int $definitionId;

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(MetaobjectDefinition $definition): void
    {
        $this->authorize('content');
        $this->definitionId = $definition->id;
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $definition = MetaobjectDefinition::findOrFail($this->definitionId);
        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], Str::limit(trim($this->search), 100, '')).'%';

        // Up to 3 extra columns: the first fields after the display field
        $columns = collect($definition->fieldList())->reject(fn ($f) => $f['key'] === $definition->displayFieldKey())->take(3)->values();

        $entries = $definition->entries()
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($q) => $q->where('display_name', 'like', $term)->orWhere('handle', 'like', $term)))
            ->latest('updated_at')->latest('id')
            ->paginate(50);

        // One query per referenced table (no N+1)
        $idsOf = fn (string $type) => $columns->where('type', $type)
            ->flatMap(fn ($c) => $entries->getCollection()->map(fn ($e) => (int) $e->value($c['key'])))->filter()->unique()->values();
        $lookups = [
            'file' => ($ids = $idsOf('file'))->isNotEmpty() ? Media::whereIn('id', $ids)->pluck('original_name', 'id')->all() : [],
            'metaobject' => ($ids = $idsOf('metaobject'))->isNotEmpty() ? Metaobject::whereIn('id', $ids)->get(['id', 'handle', 'display_name'])->mapWithKeys(fn ($m) => [$m->id => $m->displayName()])->all() : [],
        ];

        return view('livewire.admin.metaobjects.entries', [
            'definition' => $definition,
            'columns' => $columns,
            'entries' => $entries,
            'lookups' => $lookups,
            'canManage' => auth()->user()->can('settings'),
        ]);
    }

    public static function cell(array $field, ?string $value, array $lookups): string
    {
        if (in_array($field['type'], ['file', 'metaobject'], true)) {
            return $value ? ($lookups[$field['type']][(int) $value] ?? '—') : '—';
        }

        return FieldType::display($field['type'], $value);
    }
}
