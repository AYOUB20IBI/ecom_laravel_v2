<?php

namespace App\Livewire\Admin\Discounts;

use App\Enums\DiscountType;
use App\Models\ActivityLog;
use App\Models\Collection;
use App\Models\Discount;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Remise')]
class Form extends Component
{
    #[Locked]
    public ?int $discountId = null;

    public string $method = 'code'; // code | automatic

    public string $code = '';

    public string $title = '';

    public string $type = 'percentage';

    public string $value = '';

    public string $appliesTo = 'all'; // all | collections | products

    /** @var list<string> */
    public array $targetIds = [];

    // Achetez X, obtenez Y
    public string $buyQuantity = '2';

    public string $getQuantity = '1';

    public string $getAppliesTo = 'same'; // same | collections | products

    /** @var list<string> */
    public array $getTargetIds = [];

    public string $getDiscount = 'free'; // free | percentage

    public bool $limitPerOrder = false;

    public string $maxUsesPerOrder = '';

    public string $requirement = 'none'; // none | subtotal | quantity

    public string $minimumSubtotal = '';

    public string $minimumQuantity = '';

    public bool $limitTotal = false;

    public string $usageLimit = '';

    public bool $oncePerCustomer = false;

    public string $startsDate = '';

    public string $startsTime = '00:00';

    public bool $hasEnd = false;

    public string $endsDate = '';

    public string $endsTime = '23:59';

    public bool $isActive = true;

    #[Locked]
    public int $usedCount = 0;

    public function mount(?Discount $discount = null): void
    {
        $this->authorize('discounts');
        $this->startsDate = now()->format('Y-m-d');

        if ($discount?->exists) {
            $this->discountId = $discount->id;
            $this->method = $discount->method;
            $this->code = (string) $discount->code;
            $this->title = (string) $discount->title;
            $this->type = $discount->type->value;
            $this->value = in_array($discount->type, [DiscountType::FreeShipping], true) ? '' : rtrim(rtrim(Money::toDecimal($discount->value), '0'), '.');
            $this->appliesTo = $discount->applies_to;
            $this->targetIds = array_map('strval', $discount->target_ids ?? []);
            $this->buyQuantity = (string) ($discount->buy_quantity ?? 2);
            $this->getQuantity = (string) ($discount->get_quantity ?? 1);
            $this->getAppliesTo = $discount->get_applies_to ?? 'same';
            $this->getTargetIds = array_map('strval', $discount->get_target_ids ?? []);
            $this->getDiscount = $discount->type === DiscountType::BuyXGetY && $discount->value < 10000 ? 'percentage' : 'free';
            $this->limitPerOrder = $discount->max_uses_per_order !== null;
            $this->maxUsesPerOrder = (string) ($discount->max_uses_per_order ?? '');
            $this->requirement = $discount->minimum_subtotal ? 'subtotal' : ($discount->minimum_quantity ? 'quantity' : 'none');
            $this->minimumSubtotal = $discount->minimum_subtotal ? Money::toDecimal($discount->minimum_subtotal) : '';
            $this->minimumQuantity = (string) ($discount->minimum_quantity ?? '');
            $this->limitTotal = $discount->usage_limit !== null;
            $this->usageLimit = (string) ($discount->usage_limit ?? '');
            $this->oncePerCustomer = $discount->once_per_customer;
            $this->startsDate = $discount->starts_at?->format('Y-m-d') ?? '';
            $this->startsTime = $discount->starts_at?->format('H:i') ?? '00:00';
            $this->hasEnd = $discount->ends_at !== null;
            $this->endsDate = $discount->ends_at?->format('Y-m-d') ?? '';
            $this->endsTime = $discount->ends_at?->format('H:i') ?? '23:59';
            $this->isActive = $discount->is_active;
            $this->usedCount = $discount->used_count;

            return;
        }

        // « Créer une remise » menu: ?type=buy_x_get_y&method=automatic
        $type = (string) request()->query('type', 'percentage');
        $this->type = DiscountType::tryFrom($type)?->value ?? 'percentage';
        $this->method = request()->query('method') === 'automatic' ? 'automatic' : 'code';
    }

    /** @return array<string, string> */
    #[Computed]
    public function productOptions(): array
    {
        return Product::query()->orderBy('title')->limit(1000)->pluck('title', 'id')->all();
    }

    /** @return array<string, string> */
    #[Computed]
    public function collectionOptions(): array
    {
        return Collection::query()->orderBy('title')->limit(500)->pluck('title', 'id')->all();
    }

    public function updatedAppliesTo(): void
    {
        $this->targetIds = [];
    }

    public function updatedGetAppliesTo(): void
    {
        $this->getTargetIds = [];
    }

    public function generate(): void
    {
        // Unambiguous characters (no 0/O, 1/I).
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 10; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (Discount::where('code', $code)->exists());

        $this->code = $code;
    }

    private function targetRule(string $appliesTo): array
    {
        return match ($appliesTo) {
            'collections' => ['required', 'array', 'min:1', 'max:200'],
            'products' => ['required', 'array', 'min:1', 'max:500'],
            default => ['array', 'max:0'],
        };
    }

    public function save(): void
    {
        $this->authorize('discounts');
        $this->code = mb_strtoupper(trim($this->code));
        $automatic = $this->method === 'automatic';
        $bxgy = $this->type === DiscountType::BuyXGetY->value;
        if ($this->appliesTo === 'all') {
            $this->targetIds = [];
        }
        if (! $bxgy || $this->getAppliesTo === 'same') {
            $this->getTargetIds = [];
        }
        $needsValue = ! in_array($this->type, ['free_shipping'], true) && ! ($bxgy && $this->getDiscount === 'free');

        $this->validate([
            'method' => ['required', Rule::in(array_keys(Discount::METHODS))],
            'code' => $automatic ? ['nullable'] : ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('discounts', 'code')->ignore($this->discountId)],
            'title' => $automatic ? ['required', 'string', 'max:120'] : ['nullable', 'string', 'max:120'],
            'type' => ['required', Rule::enum(DiscountType::class)],
            'value' => $needsValue ? [...Money::rule(), function ($attr, $value, $fail) {
                if (in_array($this->type, ['percentage', 'buy_x_get_y'], true) && Money::toCents((string) $value) > 10000) {
                    $fail('Le pourcentage ne peut pas dépasser 100 %.');
                }
                if (Money::toCents((string) $value) <= 0) {
                    $fail('La valeur doit être supérieure à 0.');
                }
            }] : ['nullable'],
            'appliesTo' => ['required', Rule::in(array_keys(Discount::APPLIES_TO))],
            'targetIds' => $this->type === 'free_shipping' ? ['array', 'max:0'] : $this->targetRule($this->appliesTo),
            'targetIds.*' => ['integer', $this->appliesTo === 'collections' ? Rule::exists('collections', 'id') : Rule::exists('products', 'id')],
            'buyQuantity' => $bxgy ? ['required', 'integer', 'min:1', 'max:100'] : ['nullable'],
            'getQuantity' => $bxgy ? ['required', 'integer', 'min:1', 'max:100'] : ['nullable'],
            'getAppliesTo' => $bxgy ? ['required', Rule::in(['same', 'collections', 'products'])] : ['nullable'],
            'getTargetIds' => $bxgy ? $this->targetRule($this->getAppliesTo === 'same' ? 'all' : $this->getAppliesTo) : ['nullable'],
            'getTargetIds.*' => ['integer', $this->getAppliesTo === 'collections' ? Rule::exists('collections', 'id') : Rule::exists('products', 'id')],
            'getDiscount' => ['required', Rule::in(['free', 'percentage'])],
            'limitPerOrder' => ['boolean'],
            'maxUsesPerOrder' => $bxgy && $this->limitPerOrder ? ['required', 'integer', 'min:1', 'max:100'] : ['nullable'],
            'requirement' => ['required', Rule::in(['none', 'subtotal', 'quantity'])],
            'minimumSubtotal' => $this->requirement === 'subtotal' ? Money::rule() : ['nullable'],
            'minimumQuantity' => $this->requirement === 'quantity' ? ['required', 'integer', 'min:1', 'max:1000'] : ['nullable'],
            'limitTotal' => ['boolean'],
            'usageLimit' => $this->limitTotal ? ['required', 'integer', 'min:1', 'max:1000000'] : ['nullable'],
            'oncePerCustomer' => ['boolean'],
            'startsDate' => ['nullable', 'date_format:Y-m-d'],
            'startsTime' => ['required', 'date_format:H:i'],
            'hasEnd' => ['boolean'],
            'endsDate' => $this->hasEnd ? ['required', 'date_format:Y-m-d'] : ['nullable'],
            'endsTime' => ['required', 'date_format:H:i'],
            'isActive' => ['boolean'],
        ], [
            'code.regex' => 'Utilisez uniquement des lettres, chiffres, tirets et underscores.',
            'targetIds.required' => 'Choisissez au moins un élément.',
            'getTargetIds.required' => 'Choisissez au moins un élément.',
        ]);

        $startsAt = $this->startsDate ? Carbon::parse($this->startsDate.' '.$this->startsTime) : null;
        $endsAt = $this->hasEnd ? Carbon::parse($this->endsDate.' '.$this->endsTime) : null;
        if ($startsAt && $endsAt && $endsAt->lte($startsAt)) {
            $this->addError('endsDate', 'La date de fin doit être après la date de début.');

            return;
        }

        $discount = $this->discountId ? Discount::findOrFail($this->discountId) : new Discount;
        $isNew = ! $discount->exists;
        $discount->fill([
            'method' => $this->method,
            'code' => $automatic ? null : $this->code,
            'title' => trim($this->title) ?: null,
            'type' => $this->type,
            'value' => match (true) {
                $this->type === 'free_shipping' => 0,
                $bxgy && $this->getDiscount === 'free' => 10000,
                default => Money::toCents($this->value),
            },
            'applies_to' => $this->type === 'free_shipping' ? 'all' : $this->appliesTo,
            'target_ids' => $this->targetIds ? array_map('intval', $this->targetIds) : null,
            'buy_quantity' => $bxgy ? (int) $this->buyQuantity : null,
            'get_quantity' => $bxgy ? (int) $this->getQuantity : null,
            'get_applies_to' => $bxgy ? $this->getAppliesTo : null,
            'get_target_ids' => $bxgy && $this->getTargetIds ? array_map('intval', $this->getTargetIds) : null,
            'max_uses_per_order' => $bxgy && $this->limitPerOrder ? (int) $this->maxUsesPerOrder : null,
            'minimum_subtotal' => $this->requirement === 'subtotal' ? Money::toCents($this->minimumSubtotal) : null,
            'minimum_quantity' => $this->requirement === 'quantity' ? (int) $this->minimumQuantity : null,
            'usage_limit' => $this->limitTotal ? (int) $this->usageLimit : null,
            'once_per_customer' => $this->oncePerCustomer,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'is_active' => $this->isActive,
        ])->save();

        ActivityLog::record($isNew ? 'discount.created' : 'discount.updated', $discount, $isNew ? ['name' => $discount->name()] : $discount->getChanges());

        if ($isNew) {
            session()->flash('toast', 'Remise créée');
            $this->redirectRoute('admin.discounts.edit', $discount, navigate: true);

            return;
        }

        $this->dispatch('toast', message: 'Remise enregistrée');
    }

    public function delete(): void
    {
        $this->authorize('discounts');
        $discount = Discount::findOrFail($this->discountId);
        ActivityLog::record('discount.deleted', $discount, ['name' => $discount->name()]);
        $discount->delete();

        session()->flash('toast', 'Remise supprimée');
        $this->redirectRoute('admin.discounts.index', navigate: true);
    }

    private function targetLabel(string $appliesTo, array $ids): string
    {
        return match ($appliesTo) {
            'collections' => count($ids).' collection(s)',
            'products' => count($ids).' produit(s)',
            default => 'tous les produits',
        };
    }

    /** Live summary for the right column (never trusted for saving). */
    private function summary(): array
    {
        $lines = [];
        $valid = fn ($v) => preg_match('/^\d{1,8}([.,]\d{1,2})?$/', $v);
        $value = $valid($this->value) ? $this->value : null;
        $on = $this->targetLabel($this->appliesTo, $this->targetIds);

        $lines[] = $this->method === 'automatic' ? 'Appliquée automatiquement au panier' : 'Le client saisit le code';
        $lines[] = match ($this->type) {
            'percentage' => $value ? str_replace('.', ',', $value).' % de réduction sur '.$on : 'Pourcentage de réduction',
            'fixed' => $value ? Money::format(Money::toCents($value)).' de réduction sur '.$on : 'Montant fixe de réduction',
            'buy_x_get_y' => 'Achetez '.$this->buyQuantity.' ('.$on.'), obtenez '.$this->getQuantity.' '
                .($this->getAppliesTo === 'same' ? 'des mêmes articles' : '('.$this->targetLabel($this->getAppliesTo, $this->getTargetIds).')').' '
                .($this->getDiscount === 'free' ? 'offert(s)' : ($value ? 'à −'.str_replace('.', ',', $value).' %' : 'en réduction')),
            default => 'Livraison gratuite',
        };
        $lines[] = match ($this->requirement) {
            'subtotal' => $valid($this->minimumSubtotal) ? 'Achat minimum de '.Money::format(Money::toCents($this->minimumSubtotal)) : 'Achat minimum',
            'quantity' => ctype_digit($this->minimumQuantity) ? 'Minimum '.$this->minimumQuantity.' article(s)' : 'Quantité minimum',
            default => 'Aucun achat minimum',
        };
        if ($this->type === 'buy_x_get_y' && $this->limitPerOrder && ctype_digit($this->maxUsesPerOrder)) {
            $lines[] = 'Au plus '.$this->maxUsesPerOrder.' fois par commande';
        }
        if ($this->limitTotal && ctype_digit($this->usageLimit)) {
            $lines[] = 'Limitée à '.$this->usageLimit.' utilisation(s) au total';
        }
        if ($this->oncePerCustomer) {
            $lines[] = 'Une seule utilisation par client';
        }
        if ($this->startsDate) {
            $lines[] = 'Active à partir du '.Carbon::parse($this->startsDate)->translatedFormat('j F Y');
        }
        if ($this->hasEnd && $this->endsDate) {
            $lines[] = 'Jusqu\'au '.Carbon::parse($this->endsDate)->translatedFormat('j F Y');
        }

        return $lines;
    }

    public function render(): View
    {
        return view('livewire.admin.discounts.form', ['summaryLines' => $this->safeSummary()]);
    }

    private function safeSummary(): array
    {
        try {
            return $this->summary();
        } catch (\Throwable) {
            return [];
        }
    }
}
