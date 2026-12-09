<?php

namespace App\Livewire\Admin\Settings;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Support\AdminNotifier;
use App\Support\EmailTemplates;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Every e-mail the store can send, grouped, with who receives it. Customer e-mails go to the
 * customer; each team alert goes to its own list of e-mails.
 */
#[Title('Paramètres — Notifications')]
class Notifications extends Component
{
    /** @var array<string, bool> key => on / off */
    public array $emails = [];

    /** @var array<string, string> team alert key => e-mails separated by commas */
    public array $recipients = [];

    public int|string $lowStockThreshold = 5;

    public function mount(): void
    {
        $this->authorize('settings');

        foreach (EmailTemplates::DEFINITIONS as $key => $definition) {
            $this->emails[$key] = EmailTemplates::enabled($key);
            if ($definition['to'] === 'staff') {
                $this->recipients[$key] = implode(', ', EmailTemplates::staffRecipients($key));
            }
        }
        $this->lowStockThreshold = AdminNotifier::lowStockThreshold();
    }

    /** @return list<string> */
    private function parse(string $value): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($e) => Str::lower(trim($e)),
            preg_split('/[\s,;]+/', $value) ?: []
        ))));
    }

    public function save(): void
    {
        $this->authorize('settings');

        $this->validate([
            'emails' => ['array'],
            'emails.*' => ['boolean'],
            'recipients' => ['array'],
            'recipients.*' => ['nullable', 'string', 'max:2000'],
            'lowStockThreshold' => ['required', 'integer', 'min:0', 'max:10000'],
        ]);

        $lists = [];
        foreach (EmailTemplates::DEFINITIONS as $key => $definition) {
            if ($definition['to'] !== 'staff') {
                continue;
            }
            $list = $this->parse((string) ($this->recipients[$key] ?? ''));
            if (count($list) > EmailTemplates::MAX_RECIPIENTS) {
                $this->addError('recipients.'.$key, 'Maximum '.EmailTemplates::MAX_RECIPIENTS.' adresses.');
            }
            foreach ($list as $email) {
                if (strlen($email) > 190 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $this->addError('recipients.'.$key, 'Adresse invalide : '.Str::limit($email, 60));
                    break;
                }
            }
            $lists[$key] = $list;
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $value = Setting::group('notifications');
        foreach (EmailTemplates::DEFINITIONS as $key => $definition) {
            if (! ($definition['always'] ?? false)) {
                $value[$key] = (bool) ($this->emails[$key] ?? false);
            }
        }
        $value['recipients'] = $lists;
        $value['low_stock_threshold'] = (int) $this->lowStockThreshold;

        Setting::put('notifications', $value);
        ActivityLog::record('settings.notifications_updated', null, $value);

        foreach ($lists as $key => $list) {
            $this->recipients[$key] = implode(', ', $list);
        }
        $this->dispatch('toast', message: 'Notifications enregistrées');
    }

    public function render(): View
    {
        $groups = [];
        foreach (EmailTemplates::DEFINITIONS as $key => $definition) {
            $groups[$definition['group']][$key] = EmailTemplates::definition($key) + ['recipient' => EmailTemplates::recipientLabel($key)];
        }

        return view('livewire.admin.settings.notifications', [
            'groups' => $groups,
            'max' => EmailTemplates::MAX_RECIPIENTS,
        ]);
    }
}
