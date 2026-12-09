<form action="{{ route('search') }}" method="GET" role="search" class="flex h-11 w-full items-center gap-2 rounded-full border border-black/15 bg-white px-4">
    <flux:icon.magnifying-glass class="size-5 text-black/50" />
    <input type="search" name="q" maxlength="100" placeholder="Rechercher des produits…" class="h-full flex-1 bg-transparent text-sm outline-none" aria-label="Rechercher">
</form>
