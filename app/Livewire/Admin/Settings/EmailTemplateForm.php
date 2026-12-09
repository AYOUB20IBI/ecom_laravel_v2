<?php

namespace App\Livewire\Admin\Settings;

use App\Models\ActivityLog;
use App\Models\EmailTemplate;
use App\Notifications\EmailTemplateTest;
use App\Support\EmailTemplates;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Paramètres › Notifications › modifier un e-mail client (objet, texte, bouton) avec aperçu. */
class EmailTemplateForm extends Component
{
    #[Locked]
    public string $key;

    public string $subject = '';

    public string $body = '';

    public string $buttonLabel = '';

    public function mount(string $key): void
    {
        $this->authorize('settings');
        abort_unless(EmailTemplates::exists($key), 404);

        $this->key = $key;
        $this->fillFrom(EmailTemplates::get($key));
    }

    private function fillFrom(array $template): void
    {
        $this->subject = $template['subject'];
        $this->body = $template['body'];
        $this->buttonLabel = (string) $template['button_label'];
    }

    protected function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:190'],
            'body' => ['required', 'string', 'max:5000', 'not_regex:/<[a-z!\/]/i'],
            'buttonLabel' => ['nullable', 'string', 'max:60'],
        ];
    }

    protected function messages(): array
    {
        return ['body.not_regex' => 'Le HTML n\'est pas accepté : écrivez du texte simple.'];
    }

    public function save(): void
    {
        $this->authorize('settings');
        $this->validate();

        $template = EmailTemplate::query()->updateOrCreate(['key' => $this->key], [
            'subject' => trim($this->subject),
            'body' => trim($this->body),
            'button_label' => trim($this->buttonLabel) ?: null,
            'user_id' => auth()->id(),
        ]);
        ActivityLog::record('email_template.updated', $template, ['key' => $this->key, 'subject' => $template->subject]);

        $this->dispatch('toast', message: 'Modèle enregistré');
    }

    public function resetToDefault(): void
    {
        $this->authorize('settings');
        $deleted = EmailTemplate::query()->where('key', $this->key)->first();
        if ($deleted) {
            $deleted->delete();
            ActivityLog::record('email_template.deleted', null, ['key' => $this->key]);
        }
        $this->resetValidation();
        $this->fillFrom(EmailTemplates::get($this->key));

        $this->dispatch('toast', message: 'Modèle par défaut rétabli');
    }

    public function sendTest(): void
    {
        $this->authorize('settings');
        $this->validate();

        $user = auth()->user();
        if (RateLimiter::tooManyAttempts('email-test:'.$user->id, 5)) {
            $this->addError('test', 'Trop d\'envois. Réessayez dans une minute.');

            return;
        }
        RateLimiter::hit('email-test:'.$user->id, 60);

        $user->notify(new EmailTemplateTest($this->key, $this->current()));
        $this->dispatch('toast', message: 'E-mail de test envoyé à '.$user->email);
    }

    /** @return array{subject: string, body: string, button_label: ?string} */
    private function current(): array
    {
        return ['subject' => $this->subject, 'body' => $this->body, 'button_label' => trim($this->buttonLabel) ?: null];
    }

    public function render(): View
    {
        $definition = EmailTemplates::definition($this->key);
        $label = $definition['label'];
        $description = $definition['description'];
        $variables = $definition['variables'];
        $valid = ! validator($this->only(['subject', 'body', 'buttonLabel']), $this->rules())->fails();
        $preview = $valid ? EmailTemplates::mail($this->key, EmailTemplates::sample(), url('/'), $this->current()) : null;

        return view('livewire.admin.settings.email-template-form', [
            'label' => $label,
            'description' => $description,
            'variables' => array_intersect_key(EmailTemplates::VARIABLES, array_flip($variables)),
            'hasButton' => $definition['button'] !== null,
            'recipient' => EmailTemplates::recipientLabel($this->key),
            'previewSubject' => $preview?->subject,
            'previewHtml' => $preview ? (string) $preview->render() : null,
            'customized' => EmailTemplate::query()->where('key', $this->key)->exists(),
        ])->title('Modifier l\'e-mail « '.$label.' »');
    }
}
