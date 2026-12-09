@props(['title', 'back' => null])

<x-ui.page :title="$title" :back="$back" full>
    <div class="grid gap-4 lg:grid-cols-[240px_minmax(0,1fr)]">
        <div><x-admin.settings-nav /></div>
        <div class="mx-auto w-full max-w-3xl space-y-4">
            {{ $slot }}
        </div>
    </div>
</x-ui.page>
