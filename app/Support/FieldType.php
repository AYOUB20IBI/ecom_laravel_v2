<?php

namespace App\Support;

use App\Models\Media;
use App\Models\Metaobject;
use App\Models\MetaobjectDefinition;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Field types shared by champs méta and métaobjets: labels, validation, normalisation. */
class FieldType
{
    /** type => [label, help] */
    public const TYPES = [
        'single_line_text' => ['Texte sur une ligne', 'Texte court, ou une liste de choix.'],
        'multi_line_text' => ['Texte multiligne', 'Paragraphe sans mise en forme.'],
        'integer' => ['Nombre entier', 'Ex. : 12'],
        'decimal' => ['Nombre décimal', 'Ex. : 4,5'],
        'boolean' => ['Vrai ou faux', 'Oui / non.'],
        'date' => ['Date', 'Jour, mois et année.'],
        'url' => ['URL', 'Lien http(s).'],
        'color' => ['Couleur', 'Code hexadécimal, ex. : #C0392B'],
        'file' => ['Fichier', 'Une image ou un PDF de « Fichiers ».'],
        'metaobject' => ['Métaobjet', 'Une entrée d’un métaobjet (ex. : un guide des tailles).'],
    ];

    public static function label(string $type, array $validations = []): string
    {
        $label = self::TYPES[$type][0] ?? $type;

        if ($type === 'single_line_text' && ! empty($validations['choices'])) {
            return $label.' (liste de choix)';
        }
        if ($type === 'metaobject' && ! empty($validations['metaobject_definition_id'])) {
            $name = MetaobjectDefinition::whereKey($validations['metaobject_definition_id'])->value('name');

            return $name ? $label.' : '.$name : $label;
        }

        return $label;
    }

    /** Rules for one value (strings, '' = empty). */
    public static function rules(string $type, array $v = [], bool $required = false): array
    {
        $presence = $required ? 'required' : 'nullable';
        $has = fn ($k) => isset($v[$k]) && $v[$k] !== null && $v[$k] !== '';
        $range = fn (array $rules) => [...$rules, ...($has('min') ? ['min:'.$v['min']] : []), ...($has('max') ? ['max:'.$v['max']] : [])];

        return match ($type) {
            'single_line_text' => [$presence, 'string', 'max:255', ...(! empty($v['choices']) ? [Rule::in($v['choices'])] : [])],
            'multi_line_text' => [$presence, 'string', 'max:5000'],
            'integer' => $range([$presence, 'integer', 'between:-999999999,999999999']),
            'decimal' => $range([$presence, 'numeric', 'decimal:0,4', 'between:-999999999,999999999']),
            'boolean' => [$presence, 'in:true,false'],
            'date' => [$presence, 'date_format:Y-m-d'],
            'url' => [$presence, 'string', 'max:2048', 'url:http,https'],
            'color' => [$presence, 'regex:/^#[0-9a-fA-F]{6}$/'],
            'file' => [$presence, 'integer', 'exists:media,id'],
            'metaobject' => [$presence, 'integer', Rule::exists('metaobjects', 'id')->where('definition_id', (int) ($v['metaobject_definition_id'] ?? 0))],
            default => ['prohibited'],
        };
    }

    /** Normalise a validated value before storage (null = empty). */
    public static function normalize(string $type, mixed $value): ?string
    {
        $value = trim(is_scalar($value) ? (string) $value : '');

        if ($value === '') {
            return null;
        }

        return match ($type) {
            'integer', 'file', 'metaobject' => (string) (int) $value,
            'decimal' => rtrim(rtrim(number_format((float) str_replace(',', '.', $value), 4, '.', ''), '0'), '.'),
            'color' => strtoupper($value),
            'multi_line_text' => str_replace("\r\n", "\n", $value),
            default => $value,
        };
    }

    /** Short human-readable value for lists. */
    public static function display(string $type, ?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($type) {
            'boolean' => $value === 'true' ? 'Vrai' : 'Faux',
            'date' => Carbon::parse($value)->translatedFormat('j M Y'),
            'metaobject' => Metaobject::find((int) $value)?->displayName() ?? '—',
            'file' => Media::whereKey((int) $value)->value('original_name') ?? '—',
            default => Str::limit($value, 80),
        };
    }

    /**
     * Validate + parse the extra settings of a field / definition.
     * Returns the validations array to store.
     */
    public static function validationsFrom(string $type, string $choices, string $min, string $max, string $metaobjectDefinitionId): array
    {
        $out = [];
        if ($type === 'single_line_text') {
            $list = collect(preg_split('/\R/', $choices))->map(fn ($c) => Str::limit(trim($c), 255, ''))->filter()->unique()->values()->take(100)->all();
            if ($list) {
                $out['choices'] = $list;
            }
        }
        if (in_array($type, ['integer', 'decimal'], true)) {
            if ($min !== '') {
                $out['min'] = $min + 0;
            }
            if ($max !== '') {
                $out['max'] = $max + 0;
            }
        }
        if ($type === 'metaobject') {
            $out['metaobject_definition_id'] = (int) $metaobjectDefinitionId;
        }

        return $out;
    }
}
