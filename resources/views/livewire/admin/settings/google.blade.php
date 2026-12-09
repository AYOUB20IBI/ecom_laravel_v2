<x-admin.settings-shell title="Google, SEO et IA">
    <x-ui.save-bar save="save" />

    <form wire:submit="save" class="space-y-4"
          x-data="{
              opened: false,
              login(url) {
                  const popup = window.open(url, 'google-login', 'popup,width=520,height=720');
                  if (! popup && @js($oauth)) { window.location.href = url; return; }
                  if (! popup) { window.open(url, '_blank', 'noopener'); }
                  this.opened = true;
              },
          }"
          x-on:storage.window="if ($event.key === 'integration-connected') window.location.reload()">

        @if ($isPrivate)
            <p class="rounded-xl bg-attention-bg px-4 py-3 text-sm text-attention-ink">
                La boutique est privée : Google ne peut pas la lire (robots.txt bloque tout et le sitemap est fermé). Rendez-la publique dans Boutique en ligne avant de la valider.
            </p>
        @endif

        {{-- Compte Google --}}
        <x-ui.card title="Compte Google">
            @if ($this->account->isConnected())
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-success-bg px-4 py-3">
                    <div class="text-sm">
                        <p class="font-semibold text-success-ink">Connecté avec Google</p>
                        <p class="text-ink">{{ $this->account->account_name }}</p>
                    </div>
                    <x-ui.button size="sm" variant="tertiary" wire:click="disconnect" wire:confirm="Déconnecter le compte Google ? Les balises et identifiants enregistrés restent en place.">Déconnecter</x-ui.button>
                </div>
            @else
                <div class="rounded-xl border border-line px-4 py-5 text-center">
                    <x-ui.button variant="primary" icon="arrow-top-right-on-square" data-login-url="{{ $loginUrl }}" x-on:click="login($el.dataset.loginUrl)">Se connecter avec Google</x-ui.button>
                    <p class="mt-3 text-sm text-ink-subdued" x-show="! opened">
                        @if ($oauth)
                            Une fenêtre Google s'ouvre : choisissez votre compte et autorisez la boutique. Ensuite, validation du site, sitemap et Analytics se font en un clic.
                        @else
                            Une fenêtre Google Search Console s'ouvre : connectez-vous, puis copiez les identifiants ci-dessous.
                        @endif
                    </p>
                    <p class="mt-3 text-sm font-medium text-ink" x-show="opened" x-cloak>
                        @if ($oauth)
                            Terminez la connexion dans la fenêtre Google. Cette page se met à jour toute seule.
                        @else
                            Dans Search Console : « Préfixe de l'URL » › <span class="font-mono text-xs">{{ $siteUrl }}</span> › méthode « Balise HTML », puis collez la balise ci-dessous.
                        @endif
                    </p>
                </div>
                @unless ($oauth)
                    <p class="mt-3 text-xs text-ink-subdued">
                        Connexion en un clic : créez un « ID client OAuth » (Application Web) dans Google Cloud › API et services › Identifiants, avec l'URI de redirection
                        <span class="font-mono">{{ $redirectUri }}</span>, puis ajoutez GOOGLE_CLIENT_ID et GOOGLE_CLIENT_SECRET au fichier .env.
                    </p>
                @endunless
            @endif

            @if ($googleError)
                <p class="mt-4 rounded-xl bg-critical-bg px-4 py-3 text-sm text-critical-ink">{{ $googleError }}</p>
            @endif
        </x-ui.card>

        {{-- Search Console --}}
        <x-ui.card title="Google Search Console">
            <x-slot:actions>
                @if ($google['site_verified_at'])
                    <x-ui.badge tone="success">Site validé</x-ui.badge>
                @elseif ($google['verification'])
                    <x-ui.badge tone="attention">Balise en place</x-ui.badge>
                @endif
            </x-slot:actions>
            <p class="mb-4 text-sm text-ink-subdued">Pour apparaître dans les résultats Google et suivre clics, positions et erreurs d'indexation.</p>
            <div class="space-y-4">
                @if ($this->account->isConnected())
                    <div class="flex flex-wrap items-center gap-3">
                        <x-ui.button variant="primary" wire:click="verifySite" loading="verifySite">Valider le site et envoyer le sitemap</x-ui.button>
                        <span class="text-xs text-ink-subdued">{{ $siteUrl }}</span>
                    </div>
                @endif
                <x-ui.input label="Balise de validation" wire:model="verification" maxlength="500" autocomplete="off"
                            placeholder='<meta name="google-site-verification" content="…" />'
                            help="Collez la balise HTML (ou son code) donnée par Search Console. Elle est ajoutée à toutes les pages de la boutique." />
                <div>
                    <p class="text-sm font-medium">Sitemap</p>
                    <div class="mt-1 flex items-center gap-2">
                        <code class="min-w-0 flex-1 truncate rounded-lg bg-surface-subdued px-3 py-2 text-xs">{{ $sitemapUrl }}</code>
                        <x-ui.button size="sm" icon="clipboard" x-on:click="$copy(@js($sitemapUrl), 'Adresse du sitemap copiée')">Copier</x-ui.button>
                    </div>
                    <p class="mt-1 text-xs text-ink-subdued">Mis à jour tout seul : accueil, collections, produits actifs et pages publiées. Le robots.txt l'annonce aussi.</p>
                </div>
                <a href="https://search.google.com/search-console" target="_blank" rel="noopener" class="inline-flex text-sm font-medium text-ink-link hover:underline">Ouvrir Search Console ↗</a>
            </div>
        </x-ui.card>

        {{-- Analytics --}}
        <x-ui.card title="Google Analytics 4">
            <p class="mb-4 text-sm text-ink-subdued">Visites, provenance des clients et parcours d'achat.</p>
            <div class="space-y-4">
                <div class="flex flex-wrap items-end gap-3">
                    <div class="min-w-0 flex-1">
                        <x-ui.input label="ID de mesure" wire:model="gaId" maxlength="20" placeholder="G-AB12CD34EF" autocomplete="off"
                                    help="Analytics › Administration › Flux de données › votre flux Web." />
                    </div>
                    @if ($this->account->isConnected())
                        <x-ui.button wire:click="loadStreams" loading="loadStreams" class="mb-6">Choisir dans mon compte</x-ui.button>
                    @endif
                </div>
                @if ($streams)
                    <ul class="divide-y divide-line rounded-xl border border-line">
                        @foreach ($streams as $id => $label)
                            <li wire:key="stream-{{ $id }}">
                                <button type="button" wire:click="chooseStream(@js($id))" class="flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left text-sm hover:bg-surface-hover">
                                    <span class="min-w-0 truncate">{{ $label }}</span>
                                    @if ($gaId === $id)<flux:icon.check variant="micro" class="size-4 text-success-ink" />@endif
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <x-ui.checkbox wire:model="trackEcommerce" label="Envoyer les événements e-commerce"
                               help="Fiche produit vue (view_item), collection vue (view_item_list) et recherche (search), aussi pour Tag Manager." />
            </div>
        </x-ui.card>

        {{-- Tag Manager --}}
        <x-ui.card title="Google Tag Manager">
            <div class="max-w-sm">
                <x-ui.input label="ID du conteneur" wire:model="gtmId" maxlength="20" placeholder="GTM-AB12CD3" autocomplete="off"
                            help="Facultatif : pour gérer Google Ads et d'autres balises sans toucher au code." />
            </div>
        </x-ui.card>

        {{-- Merchant Center --}}
        <x-ui.card title="Google Merchant Center (Shopping)">
            <p class="mb-4 text-sm text-ink-subdued">
                Vos produits dans l'onglet Shopping et les annonces Google. Dans Merchant Center › Produits › Sources de données › Ajouter › « Fichier » › « Récupération planifiée », collez cette URL.
            </p>
            <div class="space-y-4">
                <div>
                    <p class="text-sm font-medium">URL du flux produits</p>
                    <div class="mt-1 flex items-center gap-2">
                        <code class="min-w-0 flex-1 truncate rounded-lg bg-surface-subdued px-3 py-2 text-xs">{{ $feedUrl }}</code>
                        <x-ui.button size="sm" icon="clipboard" x-on:click="$copy(@js($feedUrl), 'URL du flux copiée')">Copier</x-ui.button>
                    </div>
                    <p class="mt-1 text-xs text-ink-subdued">
                        Une ligne par variante (prix, prix barré, stock, images, code-barres). L'adresse contient une clé secrète.
                        <button type="button" class="font-medium text-ink-link hover:underline" wire:click="regenerateFeedKey" wire:confirm="Créer une nouvelle URL ? L'ancienne ne fonctionnera plus.">Nouvelle URL</button>
                    </p>
                </div>
                <div class="max-w-sm">
                    <x-ui.input label="ID marchand" wire:model="merchantId" maxlength="20" inputmode="numeric" placeholder="123456789"
                                help="Facultatif : affiché en haut de Merchant Center." />
                </div>
                <a href="{{ $merchantId ? 'https://merchants.google.com/mc/overview?a='.$merchantId : 'https://merchants.google.com/' }}" target="_blank" rel="noopener"
                   class="inline-flex text-sm font-medium text-ink-link hover:underline">Ouvrir Merchant Center ↗</a>
            </div>
        </x-ui.card>

        {{-- Intelligence artificielle --}}
        <x-ui.card title="Intelligence artificielle (ChatGPT, Claude, Gemini…)">
            <p class="mb-4 text-sm text-ink-subdued">
                Le fichier llms.txt présente la boutique aux assistants IA en texte simple : ce que vous vendez, vos collections, vos produits avec leurs prix et vos pages. Il se met à jour tout seul.
            </p>
            <div class="space-y-4">
                <x-ui.checkbox wire:model="llmsEnabled" label="Publier llms.txt" />
                <div>
                    <p class="text-sm font-medium">Adresse</p>
                    <div class="mt-1 flex items-center gap-2">
                        <code class="min-w-0 flex-1 truncate rounded-lg bg-surface-subdued px-3 py-2 text-xs">{{ $llmsUrl }}</code>
                        <x-ui.button size="sm" icon="clipboard" x-on:click="$copy(@js($llmsUrl), 'Adresse copiée')">Copier</x-ui.button>
                        <x-ui.button size="sm" icon="arrow-top-right-on-square" href="{{ $llmsUrl }}" target="_blank">Voir</x-ui.button>
                    </div>
                </div>
                <x-ui.input label="Présentation de la boutique" wire:model="llmsSummary" multiline rows="3" maxlength="1000"
                            placeholder="Artisanat marocain fait main : caftans, babouches et décoration, livrés partout au Maroc."
                            help="Une ou deux phrases en haut du fichier : ce que vous vendez, pour qui, où vous livrez." />
                <x-ui.checkbox wire:model="blockAiTraining" label="Bloquer l'entraînement des IA"
                               help="Ajoute GPTBot, ClaudeBot, Google-Extended, CCBot… au robots.txt : ils ne collectent plus vos pages pour entraîner leurs modèles. Google Search et les réponses avec sources ne sont pas touchés." />
            </div>
        </x-ui.card>

        <div class="flex justify-end">
            <x-ui.button type="submit" variant="primary" loading="save">Enregistrer</x-ui.button>
        </div>
    </form>
</x-admin.settings-shell>
