{{-- Default storefront footer (used when no footer template is active). --}}
    <footer class="mt-20 border-t border-black/[.06]">
        <div class="mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:px-6 md:grid-cols-4">
            <div class="md:col-span-2">
                <p class="font-heading text-lg font-bold">{{ $store['name'] }}</p>
                @if ($store['address'])<p class="mt-3 max-w-sm text-sm leading-relaxed text-black/60">{{ $store['address'] }}</p>@endif
            </div>
            @if ($footerMenu)
                <nav aria-label="Pied de page">
                    <p class="mb-3 text-xs font-semibold uppercase tracking-[.14em] text-black/50">Liens</p>
                    <ul class="space-y-2 text-sm">
                        @foreach ($footerMenu as $link)
                            <li><a href="{{ $link['url'] }}" class="text-black/70 hover:text-black hover:underline">{{ $link['label'] }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endif
            <div class="space-y-2 text-sm text-black/70">
                <p class="mb-3 text-xs font-semibold uppercase tracking-[.14em] text-black/50">Contact</p>
                @if ($store['email'])<p><a href="mailto:{{ $store['email'] }}" class="hover:underline">{{ $store['email'] }}</a></p>@endif
                @if ($store['phone'])<p><a href="tel:{{ preg_replace('/\s+/', '', $store['phone']) }}" class="hover:underline">{{ $store['phone'] }}</a></p>@endif
            </div>
        </div>
        <div class="border-t border-black/[.06] py-5 text-center text-xs text-black/45">© {{ date('Y') }} {{ $store['name'] }}</div>
    </footer>

