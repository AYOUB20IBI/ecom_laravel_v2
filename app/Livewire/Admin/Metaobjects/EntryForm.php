<?php

namespace App\Livewire\Admin\Metaobjects;

use App\Models\ActivityLog;
use App\Models\Media;
use App\Models\Metaobject;
use App\Models\MetaobjectDefinition;
use App\Support\FieldType;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Entrée de métaobjet')]
class EntryForm extends Component
{
    #[Locked]
    public int $definitionId;

    #[Locked]
    public ?int $metaobjectId = null;

    public string $handle = '';

    /** field key => value (string) */
    public array $values = [];

    public function mount(MetaobjectDefinition $definition, ?Metaobject $metaobject = null): void
    {
        $this->authorize('content');
        $this->definitionId = $definition->id;

        if ($metaobject?->exists) {
            abort_unless($metaobject->definition_id === $definition->id, 404);
            $this->metaobjectId = $metaobject->id;
            $this->handle = $metaobject->handle;
        }

        $this->values = collect($definition->fieldList())
            ->mapWithKeys(fn ($f) => [$f['key'] => (string) ($metaobject?->values[$f['key']] ?? '')])
            ->all();
    }

    private function definition(): MetaobjectDefinition
    {
        return MetaobjectDefinition::findOrFail($this->definitionId);
    }

    public function save(): void
    {
        $this->authorize('content');
        $definition = $this->definition();
        $fields = collect($definition->fieldList());

        $this->values = collect($this->values)->map(fn ($v) => is_scalar($v) ? (string) $v : '')->all();
        foreach ($fields->where('type', 'decimal') as $field) {
            $this->values[$field['key']] = str_replace(',', '.', $this->values[$field['key']] ?? '');
        }

        $rules = ['handle' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/']];
        $attributes = ['handle' => 'identifiant'];
        foreach ($fields as $field) {
            $rules["values.{$field['key']}"] = FieldType::rules($field['type'], $field['validations'], (bool) $field['required']);
            $attributes["values.{$field['key']}"] = $field['name'];
        }
        $this->validate($rules, ['handle.regex' => 'Minuscules, chiffres et tirets uniquement.'], $attributes);

        $values = $fields->mapWithKeys(fn ($f) => [$f['key'] => FieldType::normalize($f['type'], $this->values[$f['key']] ?? null)])
            ->reject(fn ($v) => $v === null)->all();

        $displayKey = $definition->displayFieldKey();
        $displayField = $displayKey ? $fields->firstWhere('key', $displayKey) : null;
        $displayName = $displayField && isset($values[$displayKey])
            ? Str::limit(FieldType::display($displayField['type'], $values[$displayKey]), 250, '')
            : null;

        $entry = $this->metaobjectId ? Metaobject::where('definition_id', $definition->id)->findOrFail($this->metaobjectId) : new Metaobject(['definition_id' => $definition->id]);
        $isNew = ! $entry->exists;

        $handle = $this->handle !== '' ? $this->handle : Str::limit(Str::slug($displayName ?: $definition->name), 100, '');
        $handle = $this->uniqueHandle($handle ?: 'entree', $definition->id, $entry->id, explicit: $this->handle !== '');

        $entry->fill(['handle' => $handle, 'display_name' => $displayName, 'values' => $values])->save();
        ActivityLog::record($isNew ? 'metaobject.created' : 'metaobject.updated', $entry, ['definition' => $definition->type, 'handle' => $handle]);

        if ($isNew) {
            session()->flash('toast', 'Entrée créée');
            $this->redirectRoute('admin.metaobjects.entries.edit', [$definition, $entry], navigate: true);

            return;
        }

        $this->handle = $handle;
        $this->dispatch('toast', message: 'Entrée enregistrée');
    }

    private function uniqueHandle(string $base, int $definitionId, ?int $ignoreId, bool $explicit): string
    {
        $taken = fn ($h) => Metaobject::where('definition_id', $definitionId)->where('handle', $h)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists();

        if ($explicit) {
            if ($taken($base)) {
                throw ValidationException::withMessages(['handle' => 'Cet identifiant est déjà utilisé.']);
            }

            return $base;
        }

        $handle = $base;
        for ($i = 2; $taken($handle); $i++) {
            $handle = $base.'-'.$i;
        }

        return $handle;
    }

    public function delete(): void
    {
        $this->authorize('content');
        $definition = $this->definition();
        $entry = Metaobject::where('definition_id', $definition->id)->findOrFail($this->metaobjectId);

        Metaobject::forgetReferences([$entry->id]);
        ActivityLog::record('metaobject.deleted', $entry, ['definition' => $definition->type, 'handle' => $entry->handle]);
        $entry->delete();

        session()->flash('toast', 'Entrée supprimée');
        $this->redirectRoute('admin.metaobjects.entries', $definition, navigate: true);
    }

    public function render(): View
    {
        $definition = $this->definition();
        $fields = collect($definition->fieldList());

        return view('livewire.admin.metaobjects.entry-form', [
            'definition' => $definition,
            'fields' => $fields,
            'files' => $fields->contains('type', 'file') ? Media::query()->latest('id')->limit(300)->pluck('original_name', 'id')->all() : [],
            'metaobjectOptions' => Metaobject::optionsFor($fields->where('type', 'metaobject')->map(fn ($f) => $f['validations']['metaobject_definition_id'] ?? null)->all()),
            'title' => $this->metaobjectId ? (Metaobject::whereKey($this->metaobjectId)->first()?->displayName() ?? $definition->name) : 'Ajouter une entrée',
        ]);
    }
}
