<?php

namespace App\Livewire\Admin\Settings\Metafields;

use App\Models\ActivityLog;
use App\Models\MetafieldDefinition;
use App\Models\MetaobjectDefinition;
use App\Support\FieldType;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Paramètres — Champs méta')]
class Definitions extends Component
{
    #[Locked]
    public string $ownerType = '';

    /** Definition being edited (null = new). */
    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $deletingId = null;

    public string $name = '';

    public string $handle = '';

    public string $type = 'single_line_text';

    public string $description = '';

    /** One choice per line (texte sur une ligne). */
    public string $choices = '';

    public string $min = '';

    public string $max = '';

    /** For the « Métaobjet » type: which métaobjet definition. */
    public string $metaobjectDefinitionId = '';

    public function mount(string $ownerType): void
    {
        $this->authorize('settings');
        abort_unless(array_key_exists($ownerType, MetafieldDefinition::OWNERS), 404);
        $this->ownerType = $ownerType;
    }

    public function create(): void
    {
        $this->authorize('settings');
        $this->resetForm();
        $this->dispatch('open-modal', name: 'definition');
    }

    public function edit(int $id): void
    {
        $this->authorize('settings');
        $definition = $this->query()->findOrFail($id);

        $this->resetForm();
        $this->editingId = $definition->id;
        $this->name = $definition->name;
        $this->handle = $definition->handle();
        $this->type = $definition->type;
        $this->description = (string) $definition->description;
        $this->choices = implode("\n", $definition->choices());
        $this->min = (string) ($definition->validations['min'] ?? '');
        $this->max = (string) ($definition->validations['max'] ?? '');
        $this->metaobjectDefinitionId = (string) ($definition->validations['metaobject_definition_id'] ?? '');
        $this->dispatch('open-modal', name: 'definition');
    }

    /** Auto-fill namespace.key from the name while creating (b7al Shopify). */
    public function updatedName(): void
    {
        if ($this->editingId === null) {
            $this->handle = 'custom.'.Str::limit(Str::slug($this->name, '_'), 60, '');
        }
    }

    public function save(): void
    {
        $this->authorize('settings');
        $this->handle = Str::lower(trim($this->handle));
        $existing = $this->editingId ? $this->query()->findOrFail($this->editingId) : null;
        $isNumber = in_array($existing?->type ?? $this->type, ['integer', 'decimal'], true);

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'handle' => ['required', 'string', 'max:101', 'regex:/^[a-z0-9_]{2,40}\.[a-z0-9_]{1,60}$/'],
            'type' => ['required', Rule::in(array_keys(MetafieldDefinition::TYPES))],
            'description' => ['nullable', 'string', 'max:255'],
            'choices' => ['nullable', 'string', 'max:5000'],
            'min' => $isNumber ? ['nullable', 'numeric', 'between:-999999999,999999999'] : ['nullable'],
            'max' => $isNumber ? ['nullable', 'numeric', 'between:-999999999,999999999'] : ['nullable'],
            'metaobjectDefinitionId' => ($existing?->type ?? $this->type) === 'metaobject' ? ['required', 'integer', 'exists:metaobject_definitions,id'] : ['nullable'],
        ], [
            'handle.regex' => 'Format attendu : espace.cle (lettres minuscules, chiffres et _).',
        ], ['name' => 'nom', 'handle' => 'espace de noms et clé', 'metaobjectDefinitionId' => 'métaobjet']);

        [$namespace, $key] = explode('.', $this->handle, 2);

        $taken = $this->query()->where('namespace', $namespace)->where('key', $key)
            ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['handle' => 'Cet espace de noms et cette clé sont déjà utilisés.']);
        }

        if (! $existing && $this->query()->count() >= MetafieldDefinition::MAX_PER_OWNER) {
            throw ValidationException::withMessages(['name' => 'Limite de '.MetafieldDefinition::MAX_PER_OWNER.' définitions atteinte.']);
        }

        $type = $existing?->type ?? $this->type; // the type is locked once created
        if ($this->min !== '' && $this->max !== '' && (float) $this->min > (float) $this->max) {
            throw ValidationException::withMessages(['max' => 'Le maximum doit être supérieur au minimum.']);
        }

        $validations = FieldType::validationsFrom($type, $this->choices, $this->min, $this->max, $this->metaobjectDefinitionId);

        $definition = $existing ?? new MetafieldDefinition([
            'owner_type' => $this->ownerType,
            'type' => $type,
            'position' => (int) $this->query()->max('position') + 1,
        ]);
        $definition->fill([
            'name' => trim($this->name),
            'namespace' => $namespace,
            'key' => $key,
            'description' => trim($this->description) ?: null,
            'validations' => $validations ?: null,
        ])->save();

        ActivityLog::record($existing ? 'metafield_definition.updated' : 'metafield_definition.created', $definition, ['handle' => $definition->handle()]);

        $this->dispatch('close-modal', name: 'definition');
        $this->dispatch('toast', message: $existing ? 'Définition mise à jour' : 'Définition ajoutée');
        $this->resetForm();
    }

    public function confirmDelete(int $id): void
    {
        $this->authorize('settings');
        $this->deletingId = $this->query()->findOrFail($id)->id;
        $this->dispatch('open-modal', name: 'delete-definition');
    }

    public function delete(): void
    {
        $this->authorize('settings');
        $definition = $this->query()->findOrFail($this->deletingId);

        DB::transaction(function () use ($definition) {
            ActivityLog::record('metafield_definition.deleted', $definition, ['handle' => $definition->handle(), 'values' => $definition->metafields()->count()]);
            $definition->delete(); // values cascade
        });

        $this->deletingId = null;
        $this->dispatch('close-modal', name: 'delete-definition');
        $this->dispatch('toast', message: 'Définition supprimée');
    }

    public function sort(int $id, int $position): void
    {
        $this->authorize('settings');
        $ids = $this->query()->orderBy('position')->orderBy('id')->pluck('id')->reject(fn ($i) => $i === $id)->values();
        $ids->splice(max(0, min($position, $ids->count())), 0, [$id]);

        DB::transaction(fn () => $ids->each(fn ($defId, $i) => MetafieldDefinition::whereKey($defId)->where('owner_type', $this->ownerType)->update(['position' => $i + 1])));
    }

    private function query()
    {
        return MetafieldDefinition::query()->where('owner_type', $this->ownerType);
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'name', 'handle', 'type', 'description', 'choices', 'min', 'max', 'metaobjectDefinitionId');
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.admin.settings.metafields.definitions', [
            'definitions' => $this->query()->withCount('metafields')->orderBy('position')->orderBy('id')->get(),
            'ownerLabel' => MetafieldDefinition::ownerLabel($this->ownerType),
            'deleting' => $this->deletingId ? $this->query()->withCount('metafields')->find($this->deletingId) : null,
            'editing' => $this->editingId ? $this->query()->find($this->editingId) : null,
            'metaobjectTypes' => MetaobjectDefinition::query()->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }
}
