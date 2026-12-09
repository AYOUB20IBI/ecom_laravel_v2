{{--
    Global toast stack (in layouts). Trigger with:
    $this->dispatch('toast', message: 'Produit enregistré');            (Livewire)
    $this->dispatch('toast', message: 'Erreur', tone: 'critical');
    session()->flash('toast', 'Message');                                (redirects)
--}}
<div x-data="{
        toasts: [],
        add(detail) {
            const d = Array.isArray(detail) ? detail[0] : detail;
            const t = { id: Date.now() + Math.random(), message: d?.message ?? d, tone: d?.tone ?? 'default' };
            this.toasts.push(t);
            setTimeout(() => this.remove(t.id), 4000);
        },
        remove(id) { this.toasts = this.toasts.filter(t => t.id !== id) },
     }"
     x-init="@if (session('toast')) add(@js(session('toast'))) @endif @if (session('toast_error')) add(@js(['message' => session('toast_error'), 'tone' => 'critical'])) @endif"
     x-on:toast.window="add($event.detail)"
     class="pointer-events-none fixed inset-x-0 bottom-6 z-[60] flex flex-col items-center gap-2"
     aria-live="polite">
    <template x-for="t in toasts" :key="t.id">
        <div x-transition
             class="pointer-events-auto flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-medium text-white shadow-popover"
             :class="t.tone === 'critical' ? 'bg-critical' : 'bg-[#1a1a1a]'">
            <span x-text="t.message"></span>
            <button type="button" @click="remove(t.id)" class="text-white/70 hover:text-white" aria-label="Fermer">
                <flux:icon.x-mark variant="micro" class="size-4" />
            </button>
        </div>
    </template>
</div>
