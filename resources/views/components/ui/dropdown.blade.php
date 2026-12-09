{{-- Popover menu. <x-ui.dropdown><x-slot:trigger>…</x-slot:trigger> <x-ui.dropdown.item>…</x-ui.dropdown.item></x-ui.dropdown> --}}
{{-- The menu is position: fixed (placed from the trigger), so tables and cards with overflow never cut it. --}}
@props(['align' => 'right', 'width' => 'w-56'])

<div class="relative" x-data="{
        open: false,
        style: '',
        align: @js($align),
        toggle() {
            this.open = ! this.open;
            if (this.open) this.$nextTick(() => this.place());
        },
        place() {
            if (! this.open) return;
            const r = this.$refs.trigger.getBoundingClientRect();
            const m = this.$refs.menu;
            const gap = 4, edge = 8;
            const below = window.innerHeight - r.bottom;
            // Not enough room below: open upwards.
            const up = below < m.offsetHeight + gap + edge && r.top > below;
            const top = up ? r.top - m.offsetHeight - gap : r.bottom + gap;
            const left = this.align === 'right' ? r.right - m.offsetWidth : r.left;
            this.style = `top:${Math.max(edge, top)}px;left:${Math.max(edge, Math.min(left, window.innerWidth - m.offsetWidth - edge))}px`;
        },
        init() {
            const reposition = () => this.place();
            window.addEventListener('scroll', reposition, { capture: true, passive: true });
            window.addEventListener('resize', reposition);
        },
    }" @click.outside="open = false" @keydown.escape="open = false">
    <div x-ref="trigger" @click="toggle()">{{ $trigger }}</div>
    <div x-ref="menu" x-show="open" x-cloak x-transition.opacity.duration.100ms @click="open = false" :style="style"
         @class(['fixed z-[60] max-h-[calc(100vh-16px)] overflow-y-auto rounded-xl bg-white p-1.5 shadow-popover', $width])>
        {{ $slot }}
    </div>
</div>
