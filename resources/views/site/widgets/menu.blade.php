@if ($vertical)
    <ul class="space-y-2 text-sm">
        @foreach ($links as $link)
            <li><a href="{{ $link['url'] }}" class="text-black/70 hover:text-black hover:underline">{{ $link['label'] }}</a></li>
        @endforeach
    </ul>
@else
    <div x-data="{ open: false }" @keydown.escape="open = false">
        <button type="button" class="-ml-2 p-2 md:hidden" @click="open = true" aria-label="Ouvrir le menu"><flux:icon.bars-3 class="size-6" /></button>
        <nav class="hidden flex-wrap items-center gap-x-7 gap-y-2 text-[15px] md:flex" aria-label="Menu">
            @foreach ($links as $link)
                @if (empty($link['children']))
                    <a href="{{ $link['url'] }}" class="py-2 hover:underline hover:underline-offset-8">{{ $link['label'] }}</a>
                @else
                    <div class="relative" x-data="{ sub: false }" @mouseenter="sub = true" @mouseleave="sub = false">
                        <a href="{{ $link['url'] }}" class="flex items-center gap-1 py-2">{{ $link['label'] }} <flux:icon.chevron-down variant="micro" class="size-4" /></a>
                        <div x-show="sub" x-cloak x-transition.opacity class="absolute left-0 top-full z-40 min-w-52 rounded-xl bg-white p-2 shadow-xl ring-1 ring-black/5">
                            @foreach ($link['children'] as $child)
                                <a href="{{ $child['url'] }}" class="block rounded-lg px-3 py-2 text-sm hover:bg-black/5">{{ $child['label'] }}</a>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach
        </nav>
        <div x-show="open" x-cloak class="fixed inset-0 z-50 md:hidden">
            <div class="absolute inset-0 bg-black/40" @click="open = false"></div>
            <nav class="absolute inset-y-0 left-0 flex w-80 max-w-[85vw] flex-col overflow-y-auto bg-white p-6 shadow-xl" aria-label="Menu mobile">
                <button type="button" class="mb-6 self-end p-1" @click="open = false" aria-label="Fermer le menu"><flux:icon.x-mark class="size-6" /></button>
                @foreach ($links as $link)
                    <a href="{{ $link['url'] }}" class="border-b border-black/5 py-3 text-lg">{{ $link['label'] }}</a>
                    @foreach ($link['children'] ?? [] as $child)
                        <a href="{{ $child['url'] }}" class="border-b border-black/5 py-2.5 pl-4 text-black/70">{{ $child['label'] }}</a>
                    @endforeach
                @endforeach
            </nav>
        </div>
    </div>
@endif
