{{-- Shopify « Gérer le compte » shell: left nav + content. --}}
@props(['title'])
@php
    $user = auth()->user();
    $links = [['Profil', 'profile.edit', 'user-circle'], ['Sécurité', 'security.edit', 'shield-check']];
@endphp
<x-ui.page :title="$title" full>
    <div class="grid gap-4 lg:grid-cols-[240px_minmax(0,1fr)]">
        <div class="space-y-3">
            <div class="flex items-center gap-3 rounded-xl bg-surface p-3 shadow-card">
                <x-admin.avatar :user="$user" size="size-10" />
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold">{{ $user->name }}</p>
                    <p class="truncate text-xs text-ink-subdued">{{ $user->email }}</p>
                </div>
            </div>
            <nav class="rounded-xl bg-surface p-1.5 shadow-card" aria-label="Compte">
                @foreach ($links as [$label, $route, $icon])
                    @php $on = request()->routeIs($route); @endphp
                    <a href="{{ route($route) }}" wire:navigate
                       @class(['flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-medium', 'bg-surface-selected text-ink' => $on, 'text-ink-subdued hover:bg-surface-hover hover:text-ink' => ! $on])>
                        <flux:icon :name="$icon" variant="micro" class="size-4" /> {{ $label }}
                    </a>
                @endforeach
            </nav>
        </div>
        <div class="mx-auto w-full max-w-3xl space-y-4">
            {{ $slot }}
        </div>
    </div>
</x-ui.page>
