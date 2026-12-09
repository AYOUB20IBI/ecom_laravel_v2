<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Category extends Model
{
    protected $fillable = ['parent_id', 'name', 'slug', 'position'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position')->orderBy('name');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)->withTimestamps();
    }

    /**
     * Every category in tree order, one query.
     *
     * @return list<array{id:int, name:string, depth:int, parent_id:?int}>
     */
    public static function tree(): array
    {
        $byParent = self::query()->orderBy('position')->orderBy('name')
            ->get(['id', 'parent_id', 'name'])->groupBy(fn ($c) => (int) $c->parent_id);

        $out = [];
        $seen = [];
        $walk = function (int $parentId, int $depth) use (&$walk, &$out, &$seen, $byParent) {
            foreach ($byParent->get($parentId, []) as $category) {
                if (isset($seen[$category->id]) || $depth > 10) {
                    continue;
                }
                $seen[$category->id] = true;
                $out[] = ['id' => $category->id, 'name' => $category->name, 'depth' => $depth, 'parent_id' => $category->parent_id];
                $walk($category->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return $out;
    }

    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'categorie';
        $slug = $base;
        $i = 2;
        while (self::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
