<?php

namespace App\Livewire\Concerns;

use App\Models\PageTemplate;
use App\Models\Setting;
use App\Support\LayoutTemplate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * « Modèle de thème » of a product / collection form: a builder template (Fiche produit / Page collection),
 * or '' for the store default (Boutique en ligne › Modèles des fiches).
 */
trait WithLayoutTemplate
{
    public string $templateId = '';

    abstract protected function layoutKind(): string;

    protected function layoutTemplateMount(?Model $model): void
    {
        $this->templateId = (string) ($model?->template_id ?? '');
    }

    protected function layoutTemplateRules(): array
    {
        return ['templateId' => ['nullable', 'integer', Rule::exists('page_templates', 'id')->where('kind', $this->layoutKind())]];
    }

    protected function layoutTemplateAttributes(): array
    {
        return ['template_id' => $this->templateId !== '' ? (int) $this->templateId : null];
    }

    public function layoutTemplateOptions(): array
    {
        $default = Setting::get('storefront.'.LayoutTemplate::DEFAULT_SETTING[$this->layoutKind()]);
        $defaultName = $default ? PageTemplate::query()->whereKey($default)->value('name') : null;

        return ['' => 'Par défaut ('.($defaultName ?? 'thème').')'] + LayoutTemplate::options($this->layoutKind());
    }
}
