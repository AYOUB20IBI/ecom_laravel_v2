{{-- Constructeur de pages (GrapesJS), plein écran. --}}
<!DOCTYPE html>
<html lang="fr" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Constructeur — {{ $target['title'] }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/page-builder.js'])
</head>
<body class="admin-ui h-full overflow-hidden bg-[#f1f1f1] text-[#303030] antialiased">
    <div class="flex h-full flex-col">
        <header class="flex h-14 shrink-0 items-center gap-2 border-b border-[#e3e3e3] bg-white px-3">
            <a href="{{ $target['backUrl'] }}" class="inline-flex size-8 items-center justify-center rounded-lg hover:bg-[#f1f1f1]" aria-label="Retour à la page" title="Retour">
                <flux:icon.arrow-left variant="micro" class="size-4" />
            </a>
            <div class="min-w-0">
                <div class="flex min-w-0 items-center" id="pb-name">
                    <button type="button" class="group inline-flex min-w-0 max-w-72 items-center gap-1.5 rounded-md px-1 -mx-1 text-sm font-semibold hover:bg-[#f1f1f1]" data-rename title="Renommer" aria-label="Renommer : {{ $target['title'] }}">
                        <span class="truncate" data-name>{{ $target['title'] }}</span>
                        <flux:icon.pencil variant="micro" class="size-3.5 shrink-0 text-[#8a8a8a] group-hover:text-[#303030]" />
                    </button>
                    <input type="text" hidden class="h-7 w-64 rounded-md border border-[#1a1a1a] px-2 text-sm font-semibold outline-none ring-[3px] ring-black/10" maxlength="120" aria-label="Nouveau nom" data-name-input>
                </div>
                <p class="text-xs text-[#616161]">Constructeur · {{ $target['subtitle'] }}</p>
            </div>

            <div class="mx-auto flex items-center gap-0.5 rounded-lg bg-[#f1f1f1] p-0.5" role="group" aria-label="Appareil">
                @foreach (['desktop' => ['computer-desktop', 'Ordinateur'], 'tablet' => ['device-tablet', 'Tablette'], 'mobile' => ['device-phone-mobile', 'Mobile']] as $device => [$icon, $label])
                    <button type="button" data-device="{{ $device }}" title="{{ $label }}" aria-label="{{ $label }}"
                            class="pb-device inline-flex size-8 items-center justify-center rounded-md text-[#616161] hover:text-[#1a1a1a] aria-pressed:bg-white aria-pressed:text-[#1a1a1a] aria-pressed:shadow-sm"
                            aria-pressed="{{ $device === 'desktop' ? 'true' : 'false' }}">
                        <flux:icon :name="$icon" variant="micro" class="size-4" />
                    </button>
                @endforeach
            </div>

            <div class="flex items-center gap-1">
                <button type="button" data-action="undo" class="inline-flex size-8 items-center justify-center rounded-lg hover:bg-[#f1f1f1]" title="Annuler" aria-label="Annuler"><flux:icon.arrow-uturn-left variant="micro" class="size-4" /></button>
                <button type="button" data-action="redo" class="inline-flex size-8 items-center justify-center rounded-lg hover:bg-[#f1f1f1]" title="Rétablir" aria-label="Rétablir"><flux:icon.arrow-uturn-right variant="micro" class="size-4" /></button>
                <span class="mx-1 h-5 w-px bg-[#e3e3e3]"></span>
                <button type="button" data-action="code" class="h-8 rounded-lg px-3 text-sm font-semibold hover:bg-[#f1f1f1]">Code</button>
                <details class="relative" id="pb-more">
                    <summary class="inline-flex h-8 cursor-pointer list-none items-center gap-1 rounded-lg px-3 text-sm font-semibold hover:bg-[#f1f1f1]">Modèles <flux:icon.chevron-down variant="micro" class="size-4" /></summary>
                    <div class="absolute right-0 top-full z-[60] mt-1 w-60 rounded-xl bg-white p-1.5 shadow-[0_8px_24px_rgba(0,0,0,.16)] ring-1 ring-black/5">
                        <button type="button" data-action="templates" class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-[#f1f1f1]">Insérer un modèle</button>
                        <button type="button" data-action="save-template" class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-[#f1f1f1]">Enregistrer comme modèle</button>
                        <button type="button" data-action="import" class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-[#f1f1f1]">Importer (page ou section JSON)</button>
                        <a href="{{ $target['exportUrl'] }}" class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-[#f1f1f1]">Exporter en JSON</a>
                    </div>
                </details>
                <input type="file" id="pb-import-file" accept="application/json,.json" class="hidden">

                @if ($target['previewUrl'])
                    <a href="{{ $target['previewUrl'] }}" target="_blank" class="inline-flex h-8 items-center gap-1 rounded-lg px-3 text-sm font-semibold hover:bg-[#f1f1f1]">
                        Voir <flux:icon.arrow-top-right-on-square variant="micro" class="size-3.5" />
                    </a>
                @endif
                <button type="button" data-action="save" class="ml-1 inline-flex h-8 items-center rounded-lg bg-[#303030] px-3 text-sm font-semibold text-white shadow-[inset_0_-1px_0_#000] hover:bg-[#1a1a1a] disabled:opacity-60">Enregistrer</button>
            </div>
        </header>

        <div id="gjs" class="min-h-0 flex-1"></div>
    </div>

    <div id="pb-toast" role="status" aria-live="polite" class="pointer-events-none fixed bottom-6 left-1/2 z-[100] -translate-x-1/2 rounded-xl bg-[#1a1a1a] px-4 py-2.5 text-sm font-medium text-white opacity-0 shadow-lg transition-opacity"></div>

    <script type="application/json" id="page-builder-config">@json($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP)</script>
</body>
</html>
