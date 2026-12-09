{{--
    Minimal rich text editor (bold, italic, headings, lists, links).
    <x-ui.rich-editor wire:model="description" label="Description" />
    HTML is sanitized on the server before save (App\Support\Html::clean).
--}}
@props(['label' => null, 'minHeight' => 'min-h-40'])

@php $model = $attributes->whereStartsWith('wire:model')->first(); @endphp

<div class="space-y-1">
    @if ($label)<span class="block text-sm text-ink">{{ $label }}</span>@endif
    <div wire:ignore
         x-data="{
            html: $wire.entangle(@js($model)),
            init() { this.$refs.editor.innerHTML = this.html ?? '' },
            exec(cmd, arg = null) { this.$refs.editor.focus(); document.execCommand(cmd, false, arg); this.sync() },
            link() { const url = prompt('Adresse du lien (https://…)'); if (url) this.exec('createLink', url) },
            sync() { this.html = this.$refs.editor.innerHTML },
         }"
         class="field-box overflow-hidden">
        <div class="flex flex-wrap items-center gap-0.5 border-b border-line bg-surface-subdued px-1.5 py-1">
            @foreach ([['bold', 'B', 'font-bold', 'Gras'], ['italic', 'I', 'italic', 'Italique'], ['underline', 'U', 'underline', 'Souligné']] as [$cmd, $txt, $cls, $title])
                <button type="button" @click="exec('{{ $cmd }}')" title="{{ $title }}" class="flex size-7 items-center justify-center rounded-md text-sm hover:bg-black/5 {{ $cls }}">{{ $txt }}</button>
            @endforeach
            <span class="mx-1 h-5 w-px bg-line"></span>
            <button type="button" @click="exec('formatBlock', 'h2')" title="Titre" class="h-7 rounded-md px-2 text-xs font-semibold hover:bg-black/5">Titre</button>
            <button type="button" @click="exec('formatBlock', 'p')" title="Paragraphe" class="h-7 rounded-md px-2 text-xs hover:bg-black/5">Texte</button>
            <span class="mx-1 h-5 w-px bg-line"></span>
            <button type="button" @click="exec('insertUnorderedList')" title="Liste à puces" class="flex size-7 items-center justify-center rounded-md hover:bg-black/5"><flux:icon.list-bullet variant="micro" class="size-4" /></button>
            <button type="button" @click="exec('insertOrderedList')" title="Liste numérotée" class="flex size-7 items-center justify-center rounded-md hover:bg-black/5"><flux:icon.numbered-list variant="micro" class="size-4" /></button>
            <button type="button" @click="link()" title="Lien" class="flex size-7 items-center justify-center rounded-md hover:bg-black/5"><flux:icon.link variant="micro" class="size-4" /></button>
            <button type="button" @click="exec('removeFormat')" title="Effacer la mise en forme" class="flex size-7 items-center justify-center rounded-md hover:bg-black/5"><flux:icon.x-mark variant="micro" class="size-4" /></button>
        </div>
        <div x-ref="editor" contenteditable="true" @input="sync()" @blur="sync()"
             class="{{ $minHeight }} max-h-[480px] overflow-y-auto px-3 py-2 text-sm leading-relaxed text-ink outline-none [&_a]:text-ink-link [&_a]:underline [&_h2]:my-2 [&_h2]:text-base [&_h2]:font-semibold [&_ol]:list-decimal [&_ol]:pl-5 [&_p]:my-1 [&_ul]:list-disc [&_ul]:pl-5"></div>
    </div>
</div>
