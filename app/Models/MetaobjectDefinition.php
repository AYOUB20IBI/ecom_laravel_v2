<?php

namespace App\Models;

use App\Support\FieldType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Définition de métaobjet: a content type ("Guide des tailles") and its fields. */
class MetaobjectDefinition extends Model
{
    public const MAX_FIELDS = 40;

    protected $fillable = ['name', 'type', 'description', 'fields', 'display_field'];

    protected function casts(): array
    {
        return ['fields' => 'array'];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Metaobject::class, 'definition_id');
    }

    /** Alias used by scoped route bindings (/metaobjets/{definition:type}/{metaobject}). */
    public function metaobjects(): HasMany
    {
        return $this->entries();
    }

    /** @return list<array{key:string, name:string, type:string, required:bool, description:?string, validations:array}> */
    public function fieldList(): array
    {
        return array_values(array_map(fn ($f) => $f + ['required' => false, 'description' => null, 'validations' => []], $this->fields ?? []));
    }

    public function field(string $key): ?array
    {
        return collect($this->fieldList())->firstWhere('key', $key);
    }

    /** Field used as the entry title: display_field, else first text field, else first field. */
    public function displayFieldKey(): ?string
    {
        $fields = collect($this->fieldList());

        return ($this->display_field && $fields->contains('key', $this->display_field) ? $this->display_field : null)
            ?? $fields->firstWhere('type', 'single_line_text')['key'] ?? $fields->first()['key'] ?? null;
    }

    public static function typeLabel(array $field): string
    {
        return FieldType::label($field['type'], $field['validations'] ?? []);
    }
}
