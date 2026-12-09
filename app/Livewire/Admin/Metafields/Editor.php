<?php

namespace App\Livewire\Admin\Metafields;

use App\Models\ActivityLog;
use App\Models\Media;
use App\Models\Metafield;
use App\Models\MetafieldDefinition;
use App\Models\Metaobject;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Carte « Champs méta » embedded in a resource page:
 *   <livewire:admin.metafields.editor owner-type="product" :owner-id="$productId" />
 */
class Editor extends Component
{
    #[Locked]
    public string $ownerType = '';

    #[Locked]
    public int $ownerId = 0;

    /** definition id => value (strings; '' = empty) */
    public array $values = [];

    public function mount(string $ownerType, int $ownerId): void
    {
        abort_unless(array_key_exists($ownerType, MetafieldDefinition::OWNERS), 404);
        $this->ownerType = $ownerType;
        $this->ownerId = $ownerId;
        $this->authorize(MetafieldDefinition::OWNERS[$ownerType][2]);
        $this->owner(); // 404 when it does not exist

        $this->loadValues();
    }

    private function owner(): Model
    {
        $class = MetafieldDefinition::OWNERS[$this->ownerType][3];
        $query = $class::query();
        if (method_exists($class, 'bootSoftDeletes')) {
            $query->withTrashed();
        }

        return $query->findOrFail($this->ownerId);
    }

    private function definitions()
    {
        return MetafieldDefinition::query()->where('owner_type', $this->ownerType)->orderBy('position')->orderBy('id')->get();
    }

    private function loadValues(): void
    {
        $stored = Metafield::query()->where('owner_type', $this->ownerType)->where('owner_id', $this->ownerId)->pluck('value', 'definition_id');

        $this->values = $this->definitions()
            ->mapWithKeys(fn ($d) => [$d->id => (string) ($stored[$d->id] ?? '')])
            ->all();
    }

    public function save(): void
    {
        $this->authorize(MetafieldDefinition::OWNERS[$this->ownerType][2]);
        $owner = $this->owner();
        $definitions = $this->definitions();

        $rules = [];
        $attributes = [];
        foreach ($definitions as $definition) {
            $rules["values.{$definition->id}"] = $definition->valueRules();
            $attributes["values.{$definition->id}"] = $definition->name;
        }
        $this->values = array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $this->values);
        foreach ($definitions->where('type', 'decimal') as $definition) {
            $this->values[$definition->id] = str_replace(',', '.', (string) ($this->values[$definition->id] ?? ''));
        }
        $this->validate($rules, [], $attributes);

        $changes = [];
        DB::transaction(function () use ($definitions, &$changes) {
            $stored = Metafield::query()->where('owner_type', $this->ownerType)->where('owner_id', $this->ownerId)->get()->keyBy('definition_id');

            foreach ($definitions as $definition) {
                $value = $definition->normalize($this->values[$definition->id] ?? null);
                $current = $stored->get($definition->id);

                if ($value === null) {
                    if ($current) {
                        $current->delete();
                        $changes[$definition->handle()] = null;
                    }

                    continue;
                }

                if ($current?->value === $value) {
                    continue;
                }

                Metafield::updateOrCreate(
                    ['definition_id' => $definition->id, 'owner_id' => $this->ownerId],
                    ['owner_type' => $this->ownerType, 'value' => $value],
                );
                $changes[$definition->handle()] = $value;
            }
        });

        if ($changes) {
            ActivityLog::record('metafields.updated', $owner, $changes);
        }

        $this->loadValues();
        $this->dispatch('toast', message: 'Champs méta enregistrés');
    }

    public function render(): View
    {
        $definitions = $this->definitions();

        return view('livewire.admin.metafields.editor', [
            'definitions' => $definitions,
            'files' => $definitions->contains('type', 'file')
                ? Media::query()->latest('id')->limit(300)->pluck('original_name', 'id')->all()
                : [],
            'metaobjectOptions' => Metaobject::optionsFor($definitions->where('type', 'metaobject')->map(fn ($d) => $d->validations['metaobject_definition_id'] ?? null)->all()),
            'canManage' => auth()->user()->can('settings'),
        ]);
    }
}
