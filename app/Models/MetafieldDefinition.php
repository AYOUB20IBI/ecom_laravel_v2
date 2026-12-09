<?php

namespace App\Models;

use App\Models\Concerns\HasMetafields;
use App\Support\FieldType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Définition de champ méta (b7al Shopify): name, namespace.key, type, validations. */
class MetafieldDefinition extends Model
{
    public const MAX_PER_OWNER = 50;

    /** owner_type => [label, icon, permission, model] */
    public const OWNERS = [
        'product' => ['Produits', 'tag', 'products', Product::class],
        'variant' => ['Variantes', 'square-2-stack', 'products', ProductVariant::class],
        'collection' => ['Collections', 'rectangle-stack', 'products', Collection::class],
        'customer' => ['Clients', 'user', 'customers', Customer::class],
        'order' => ['Commandes', 'inbox', 'orders', Order::class],
        'page' => ['Pages', 'document', 'content', Page::class],
        'blog_post' => ['Articles de blog', 'pencil-square', 'content', BlogPost::class],
    ];

    /** type => [label, help] (shared with métaobjets) */
    public const TYPES = FieldType::TYPES;

    protected $fillable = ['owner_type', 'name', 'namespace', 'key', 'type', 'description', 'validations', 'position'];

    protected function casts(): array
    {
        return ['validations' => 'array'];
    }

    public function metafields(): HasMany
    {
        return $this->hasMany(Metafield::class, 'definition_id');
    }

    public function handle(): string
    {
        return $this->namespace.'.'.$this->key;
    }

    public function typeLabel(): string
    {
        return FieldType::label($this->type, $this->validations ?? []);
    }

    /** @return list<string> */
    public function choices(): array
    {
        return $this->type === 'single_line_text' ? array_values($this->validations['choices'] ?? []) : [];
    }

    public static function ownerLabel(string $ownerType): string
    {
        return self::OWNERS[$ownerType][0] ?? $ownerType;
    }

    /** Owner type of a model class using HasMetafields. */
    public static function ownerTypeFor(string $class): ?string
    {
        foreach (self::OWNERS as $type => [, , , $model]) {
            if ($model === $class) {
                return $type;
            }
        }

        return null;
    }

    /** Validation rules for one value of this definition (values are strings, '' = empty). */
    public function valueRules(): array
    {
        return FieldType::rules($this->type, $this->validations ?? []);
    }

    /** Normalise a validated value before storage (null = remove). */
    public function normalize(?string $value): ?string
    {
        return FieldType::normalize($this->type, $value);
    }

    /** Does the class use the trait (sanity check for OWNERS). */
    public static function ownerUsesTrait(string $ownerType): bool
    {
        $class = self::OWNERS[$ownerType][3] ?? null;

        return $class && in_array(HasMetafields::class, class_uses_recursive($class), true);
    }
}
