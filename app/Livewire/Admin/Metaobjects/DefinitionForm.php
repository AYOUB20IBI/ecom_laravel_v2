<?php

namespace App\Livewire\Admin\Metaobjects;

use App\Models\ActivityLog;
use App\Models\Metaobject;
use App\Models\MetaobjectDefinition;
use App\Support\FieldType;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Définition de métaobjet')]
class DefinitionForm extends Component
{
    #[Locked]
    public ?int $definitionId = null;

    /** Keys already stored: their type and key cannot change any more. */
    #[Locked]
    public array $lockedKeys = [];

    public string $name = '';

    public string $type = '';

    public string $description = '';

    public string $displayField = '';

    /** @var list<array{key:string, name:string, type:string, required:bool, description:?string, validations:array}> */
    public array $fields = [];

    /* Field modal */
    public ?int $editingField = null;

    public string $fName = '';

    public string $fKey = '';

    public string $fType = 'single_line_text';

    public bool $fRequired = false;

    public string $fDescription = '';

    public string $fChoices = '';

    public string $fMin = '';

    public string $fMax = '';

    public string $fMetaobject = '';

    public function mount(?MetaobjectDefinition $definition = null): void
    {
        $this->authorize('settings');

        if ($definition?->exists) {
            $this->definitionId = $definition->id;
            $this->name = $definition->name;
            $this->type = $definition->type;
            $this->description = (string) $definition->description;
            $this->displayField = (string) $definition->displayFieldKey();
            $this->fields = $definition->fieldList();
            $this->lockedKeys = array_column($this->fields, 'key');
        }
    }

    public function updatedName(): void
    {
        if ($this->definitionId === null) {
            $this->type = Str::limit(Str::slug($this->name, '_'), 60, '');
        }
    }

    public function updatedFName(): void
    {
        if ($this->editingField === null) {
            $this->fKey = Str::limit(Str::slug($this->fName, '_'), 60, '');
        }
    }

    /* ------------------------------------------------------------ Fields */

    public function addField(): void
    {
        $this->resetFieldForm();
        $this->dispatch('open-modal', name: 'field');
    }

    public function editField(int $index): void
    {
        $field = $this->fields[$index] ?? null;
        if (! $field) {
            return;
        }

        $this->resetFieldForm();
        $this->editingField = $index;
        $this->fName = $field['name'];
        $this->fKey = $field['key'];
        $this->fType = $field['type'];
        $this->fRequired = (bool) $field['required'];
        $this->fDescription = (string) $field['description'];
        $this->fChoices = implode("\n", $field['validations']['choices'] ?? []);
        $this->fMin = (string) ($field['validations']['min'] ?? '');
        $this->fMax = (string) ($field['validations']['max'] ?? '');
        $this->fMetaobject = (string) ($field['validations']['metaobject_definition_id'] ?? '');
        $this->dispatch('open-modal', name: 'field');
    }

    public function saveField(): void
    {
        $original = $this->editingField !== null ? ($this->fields[$this->editingField] ?? null) : null;
        $locked = $original && in_array($original['key'], $this->lockedKeys, true);
        if ($locked) {
            $this->fKey = $original['key'];
            $this->fType = $original['type'];
        }
        $this->fKey = Str::lower(trim($this->fKey));

        $this->validate([
            'fName' => ['required', 'string', 'max:120'],
            'fKey' => ['required', 'regex:/^[a-z0-9_]{1,60}$/'],
            'fType' => ['required', Rule::in(array_keys(FieldType::TYPES))],
            'fDescription' => ['nullable', 'string', 'max:255'],
            'fChoices' => ['nullable', 'string', 'max:5000'],
            'fMin' => ['nullable', 'numeric', 'between:-999999999,999999999'],
            'fMax' => ['nullable', 'numeric', 'between:-999999999,999999999'],
            'fMetaobject' => $this->fType === 'metaobject' ? ['required', 'integer', 'exists:metaobject_definitions,id'] : ['nullable'],
        ], ['fKey.regex' => 'Lettres minuscules, chiffres et _ uniquement.'], ['fName' => 'nom', 'fKey' => 'clé', 'fMetaobject' => 'métaobjet']);

        $duplicate = collect($this->fields)->contains(fn ($f, $i) => $f['key'] === $this->fKey && $i !== $this->editingField);
        if ($duplicate) {
            throw ValidationException::withMessages(['fKey' => 'Cette clé est déjà utilisée par un autre champ.']);
        }
        if ($this->editingField === null && count($this->fields) >= MetaobjectDefinition::MAX_FIELDS) {
            throw ValidationException::withMessages(['fName' => 'Limite de '.MetaobjectDefinition::MAX_FIELDS.' champs atteinte.']);
        }
        if ($this->fMin !== '' && $this->fMax !== '' && (float) $this->fMin > (float) $this->fMax) {
            throw ValidationException::withMessages(['fMax' => 'Le maximum doit être supérieur au minimum.']);
        }

        $field = [
            'key' => $this->fKey,
            'name' => trim($this->fName),
            'type' => $this->fType,
            'required' => $this->fRequired,
            'description' => trim($this->fDescription) ?: null,
            'validations' => FieldType::validationsFrom($this->fType, $this->fChoices, $this->fMin, $this->fMax, $this->fMetaobject),
        ];

        if ($this->editingField !== null) {
            if ($original && $this->displayField === $original['key']) {
                $this->displayField = $field['key'];
            }
            $this->fields[$this->editingField] = $field;
        } else {
            $this->fields[] = $field;
        }

        if ($this->displayField === '' && $field['type'] === 'single_line_text') {
            $this->displayField = $field['key'];
        }

        $this->dispatch('close-modal', name: 'field');
        $this->resetFieldForm();
    }

    public function removeField(int $index): void
    {
        $removed = $this->fields[$index] ?? null;
        unset($this->fields[$index]);
        $this->fields = array_values($this->fields);

        if ($removed && $this->displayField === $removed['key']) {
            $this->displayField = '';
        }
    }

    public function sortField(string $key, int $position): void
    {
        $fields = collect($this->fields);
        $moved = $fields->firstWhere('key', $key);
        if (! $moved) {
            return;
        }

        $rest = $fields->reject(fn ($f) => $f['key'] === $key)->values();
        $rest->splice(max(0, min($position, $rest->count())), 0, [$moved]);
        $this->fields = $rest->all();
    }

    private function resetFieldForm(): void
    {
        $this->reset('editingField', 'fName', 'fKey', 'fType', 'fRequired', 'fDescription', 'fChoices', 'fMin', 'fMax', 'fMetaobject');
        $this->resetValidation();
    }

    /* -------------------------------------------------------- Definition */

    public function save(): void
    {
        $this->authorize('settings');
        $this->type = Str::lower(trim($this->type));

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'regex:/^[a-z0-9_]{2,60}$/', 'not_in:definitions', Rule::unique('metaobject_definitions', 'type')->ignore($this->definitionId)],
            'description' => ['nullable', 'string', 'max:255'],
            'fields' => ['required', 'array', 'min:1', 'max:'.MetaobjectDefinition::MAX_FIELDS],
            'displayField' => ['nullable', Rule::in(array_column($this->fields, 'key'))],
        ], [
            'type.regex' => 'Lettres minuscules, chiffres et _ (2 caractères min.).',
            'fields.min' => 'Ajoutez au moins un champ.',
            'fields.required' => 'Ajoutez au moins un champ.',
        ], ['name' => 'nom', 'type' => 'type']);

        $definition = $this->definitionId ? MetaobjectDefinition::findOrFail($this->definitionId) : new MetaobjectDefinition;
        $isNew = ! $definition->exists;

        // Locked fields keep their stored key and type, whatever the client sent.
        $stored = collect($definition->fieldList())->keyBy('key');
        $fields = collect($this->fields)->map(function ($f) use ($stored) {
            if ($stored->has($f['key'])) {
                $f['type'] = $stored[$f['key']]['type'];
            }

            return $f;
        })->values()->all();

        $definition->fill([
            'name' => trim($this->name),
            'type' => $this->type,
            'description' => trim($this->description) ?: null,
            'fields' => $fields,
            'display_field' => $this->displayField ?: null,
        ])->save();

        ActivityLog::record($isNew ? 'metaobject_definition.created' : 'metaobject_definition.updated', $definition, ['type' => $definition->type]);

        session()->flash('toast', $isNew ? 'Définition créée' : 'Définition enregistrée');
        $this->redirectRoute('admin.metaobjects.entries', $definition, navigate: true);
    }

    public function delete(): void
    {
        $this->authorize('settings');
        $definition = MetaobjectDefinition::withCount('entries')->findOrFail($this->definitionId);

        ActivityLog::record('metaobject_definition.deleted', $definition, ['type' => $definition->type, 'entries' => $definition->entries_count]);
        Metaobject::forgetReferences($definition->entries()->pluck('id')->all());
        $definition->delete(); // entries cascade

        session()->flash('toast', 'Définition supprimée');
        $this->redirectRoute('admin.metaobjects.index', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.metaobjects.definition-form', [
            'metaobjectTypes' => MetaobjectDefinition::query()->orderBy('name')->pluck('name', 'id')->all(),
            'entriesCount' => $this->definitionId ? Metaobject::where('definition_id', $this->definitionId)->count() : 0,
            'fieldLocked' => $this->editingField !== null && in_array($this->fields[$this->editingField]['key'] ?? '', $this->lockedKeys, true),
        ]);
    }
}
