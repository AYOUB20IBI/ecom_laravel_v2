/*
 * Constructeur de pages (GrapesJS) b7al Elementor: pages, sections, en-têtes et pieds de page.
 * Config injected by resources/views/admin/page-builder.blade.php. Everything saved here
 * is sanitized again on the server (PageBuilder::cleanHtml / cleanCss); custom JS is owner-only.
 */
import grapesjs from 'grapesjs';
import 'grapesjs/dist/css/grapes.min.css';
import blocksBasic from 'grapesjs-blocks-basic';
import fr from 'grapesjs/locale/fr';
import '../css/page-builder.css';

const cfg = JSON.parse(document.getElementById('page-builder-config').textContent);
const csrf = document.querySelector('meta[name="csrf-token"]').content;

const icon = (path) => `<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">${path}</svg>`;
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const opts = (list) => list.map((o) => ({ id: o.id, value: o.id, label: o.label, name: o.label }));

/* ---------- Toast + requests ---------- */
const toastEl = document.getElementById('pb-toast');
let toastTimer;
function toast(message, error = false) {
    toastEl.textContent = message;
    toastEl.style.background = error ? '#8e0b21' : '#1a1a1a';
    toastEl.style.opacity = '1';
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => (toastEl.style.opacity = '0'), 3000);
}

async function send(url, method, body) {
    const res = await fetch(url, {
        method,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
        throw new Error(first || (res.status === 419 ? 'Session expirée, rechargez la page.' : 'Une erreur est survenue.'));
    }
    return data;
}

/* ---------- Editor ---------- */
const editor = grapesjs.init({
    container: '#gjs',
    height: '100%',
    width: 'auto',
    fromElement: false,
    storageManager: false,
    telemetry: false,
    cssIcons: '', // no CDN: panel icons are inline SVG (see panelIcons below)
    protectedCss: '',
    projectData: cfg.project || { pages: [{ component: cfg.html || '' }] },
    i18n: { locale: 'fr', detectLocale: false, localeFallback: 'fr', messages: { fr } },
    canvas: { styles: cfg.canvasStyles },
    deviceManager: {
        default: 'desktop',
        devices: [
            { id: 'desktop', name: 'Ordinateur', width: '' },
            { id: 'tablet', name: 'Tablette', width: '768px', widthMedia: '992px' },
            { id: 'mobile', name: 'Mobile', width: '375px', widthMedia: '480px' },
        ],
    },
    assetManager: {
        assets: cfg.assets,
        upload: cfg.uploadUrl,
        uploadName: 'files',
        multiUpload: true,
        autoAdd: true,
        headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
        credentials: 'same-origin',
    },
    plugins: [
        (ed) => (blocksBasic.default || blocksBasic)(ed, {
            blocks: ['column1', 'column2', 'column3', 'column3-7', 'text', 'link', 'image'],
            flexGrid: true,
            category: 'Mise en page',
            labelColumn1: '1 colonne',
            labelColumn2: '2 colonnes',
            labelColumn3: '3 colonnes',
            labelColumn37: '2 colonnes 3/7',
            labelText: 'Texte',
            labelLink: 'Lien',
            labelImage: 'Image',
        }),
    ],
});

/* Panel buttons: inline SVG instead of Font Awesome from a CDN (CSP). */
const svg = (d) => `<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">${d}</svg>`;
const panelIcons = {
    'sw-visibility': ['Afficher les contours', '<rect x="4" y="4" width="16" height="16" rx="1" stroke-dasharray="3 2"/>'],
    preview: ['Aperçu', '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>'],
    fullscreen: ['Plein écran', '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>'],
    'export-template': ['Voir le code', '<path d="M8 8l-4 4 4 4M16 8l4 4-4 4"/>'],
    'open-sm': ['Styles', '<path d="M12 3a9 9 0 1 0 0 18c1 0 1.5-.8 1.5-1.5 0-.9-.7-1.2-.7-2 0-.8.7-1.5 1.5-1.5H16a5 5 0 0 0 5-5c0-4.4-4-8-9-8z"/><circle cx="7.5" cy="11" r="1"/><circle cx="10" cy="7" r="1"/><circle cx="15" cy="7.5" r="1"/>'],
    'open-tm': ['Réglages', '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>'],
    'open-layers': ['Calques', '<path d="M12 3l9 5-9 5-9-5 9-5z"/><path d="M3 13l9 5 9-5"/>'],
    'open-blocks': ['Blocs', '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>'],
};
editor.Panels.getPanels().forEach((panel) => panel.get('buttons').forEach((btn) => {
    const meta = panelIcons[btn.id];
    if (meta) btn.set({ className: 'pb-icon', label: svg(meta[1]), attributes: { title: meta[0], 'aria-label': meta[0] } });
}));
editor.Panels.removePanel('devices-c');

editor.on('asset:upload:error', () => toast("L'image n'a pas pu être envoyée (JPG, PNG, WebP ou GIF, 5 Mo max).", true));

/* ---------- Dynamic widgets (rendered by the server, live preview in the canvas) ---------- */
const o = cfg.options;
const columnsTrait = { type: 'select', name: 'data-ce-columns', label: 'Colonnes', options: opts([1, 2, 3, 4, 5, 6].map((n) => ({ id: String(n), label: String(n) }))) };
const limitTrait = (max = 12) => ({ type: 'number', name: 'data-ce-limit', label: 'Nombre', min: 1, max, step: 1 });

const WIDGETS = {
    products: {
        label: 'Produits', attrs: { 'data-ce-source': 'latest', 'data-ce-limit': '4', 'data-ce-columns': '4' },
        traits: [
            { type: 'select', name: 'data-ce-source', label: 'Source', options: opts(o.sources) },
            { type: 'select', name: 'data-ce-collection', label: 'Collection', options: opts([{ id: '', label: '—' }, ...o.collections]) },
            limitTrait(), columnsTrait,
        ],
    },
    product: { label: 'Produit', attrs: { 'data-ce-product': o.products[0]?.id || '' }, traits: [{ type: 'select', name: 'data-ce-product', label: 'Produit', options: opts(o.products) }] },
    collections: { label: 'Liste de collections', attrs: { 'data-ce-limit': '3', 'data-ce-columns': '3' }, traits: [limitTrait(), columnsTrait] },
    posts: { label: 'Articles de blog', attrs: { 'data-ce-limit': '3', 'data-ce-columns': '3' }, traits: [limitTrait(), columnsTrait] },
    newsletter: {
        label: 'Newsletter', attrs: { 'data-ce-heading': 'Inscrivez-vous à notre newsletter', 'data-ce-text': 'Recevez nos offres en avant-première.' },
        traits: [{ type: 'text', name: 'data-ce-heading', label: 'Titre' }, { type: 'text', name: 'data-ce-text', label: 'Texte' }],
    },
    menu: {
        label: 'Menu', attrs: { 'data-ce-handle': 'main-menu', 'data-ce-layout': 'horizontal' },
        traits: [
            { type: 'select', name: 'data-ce-handle', label: 'Menu', options: opts(o.menus.length ? o.menus : [{ id: 'main-menu', label: 'Menu principal' }]) },
            { type: 'select', name: 'data-ce-layout', label: 'Disposition', options: opts([{ id: 'horizontal', label: 'Horizontale' }, { id: 'vertical', label: 'Verticale' }]) },
        ],
    },
    logo: { label: 'Logo', attrs: {}, traits: [] },
    icons: { label: 'Recherche, compte, panier', attrs: {}, traits: [] },
    search: { label: 'Barre de recherche', attrs: {}, traits: [] },
    store: { label: 'Infos boutique', attrs: { 'data-ce-field': 'name' }, traits: [{ type: 'select', name: 'data-ce-field', label: 'Information', options: opts(o.storeFields) }] },
    copyright: { label: 'Copyright', attrs: {}, traits: [] },
    announcement: { label: "Barre d'annonce", attrs: {}, traits: [] },
};

const previews = new Map();
function preview(type, attrs) {
    const params = {};
    Object.entries(attrs).forEach(([k, v]) => {
        if (k.startsWith('data-ce-') && k !== 'data-ce-widget') params[k.slice(8)] = String(v ?? '');
    });
    const key = JSON.stringify([type, params]);
    if (!previews.has(key)) {
        previews.set(key, send(cfg.widgetUrl, 'POST', { type, params }).then((d) => d.html).catch(() => {
            previews.delete(key);
            return '';
        }));
    }
    return previews.get(key);
}

editor.DomComponents.addType('ce-widget', {
    isComponent: (el) => (el?.getAttribute && (el.getAttribute('data-ce-widget') != null || el.getAttribute('data-ce-collection') != null) ? { type: 'ce-widget' } : false),
    model: {
        defaults: { tagName: 'div', droppable: false, editable: false, components: '' },
        init() {
            const attrs = this.getAttributes();
            if (!attrs['data-ce-widget']) {
                // Older "products of a collection" block.
                this.addAttributes({ 'data-ce-widget': 'products', 'data-ce-source': 'collection' });
            }
            if (this.getAttributes()['data-ce-widget'] === 'loop') {
                initLoopWidget(this);
                return;
            }
            const def = WIDGETS[this.getAttributes()['data-ce-widget']] || WIDGETS.products;
            this.set({ name: def.label, traits: def.traits });
        },
    },
    view: {
        init() {
            this.listenTo(this.model, 'change:attributes', () => {
                clearTimeout(this.t);
                this.t = setTimeout(() => this.render(), 250);
            });
        },
        onRender() {
            const attrs = this.model.getAttributes();
            const type = attrs['data-ce-widget'] || 'products';
            const label = WIDGETS[type]?.label || type;
            this.el.style.minHeight = '24px';
            this.el.innerHTML = `<div style="padding:12px;font:500 12px system-ui;color:#8a8a8a">${esc(label)}…</div>`;
            preview(type, attrs).then((html) => {
                this.el.innerHTML = html.trim()
                    ? `<div style="pointer-events:none">${html}</div>`
                    : `<div style="padding:12px;border:1px dashed #c9c9c9;border-radius:8px;font:500 12px system-ui;color:#8a8a8a">${esc(label)} : rien à afficher pour le moment</div>`;
            });
        },
    },
});

const widgetBlock = (type) => ({ type: 'ce-widget', attributes: { 'data-ce-widget': type, ...WIDGETS[type].attrs } });

/* ---------- Grille / Carrousel de boucle (b7al Elementor Pro "Loop Grid") ---------- */
const L = o.loop;
const pairs = (obj) => Object.entries(obj).map(([id, label]) => ({ id, label }));
const numberOpts = (from, to) => opts(Array.from({ length: to - from + 1 }, (_, i) => ({ id: String(from + i), label: String(from + i) })));

// Section title inside the settings panel.
editor.TraitManager.addType('ce-heading', {
    noLabel: true,
    createInput({ trait }) {
        const el = document.createElement('div');
        el.className = 'pb-trait-heading';
        el.textContent = trait.get('text');

        return el;
    },
});
editor.TraitManager.addType('ce-help', {
    noLabel: true,
    createInput({ trait }) {
        const el = document.createElement('p');
        el.className = 'pb-help';
        el.textContent = trait.get('text');

        return el;
    },
});
const heading = (name, text) => ({ type: 'ce-heading', name: `h-${name}`, text, changeProp: true });
const check = (name, label) => ({ type: 'checkbox', name, label, valueTrue: 'true', valueFalse: 'false' });

function loopTraits(attrs) {
    const source = attrs['data-ce-source'] in L.sources ? attrs['data-ce-source'] : 'products';
    const carousel = attrs['data-ce-layout'] === 'carousel';
    const cards = L.cards.filter((c) => c.source === source);
    const traits = [
        heading('layout', 'Mise en page'),
        { type: 'select', name: 'data-ce-layout', label: 'Affichage', options: opts([{ id: 'grid', label: 'Grille' }, { id: 'carousel', label: 'Carrousel' }]) },
        { type: 'select', name: 'data-ce-source', label: 'Contenu', options: opts(pairs(L.sources)) },
        { type: 'select', name: 'data-ce-template', label: 'Modèle de carte', options: opts([{ id: '', label: 'Carte par défaut' }, ...cards]) },
        { type: 'button', name: 'ce-new-card', text: 'Créer ou modifier un modèle de carte', full: true, command: () => window.open(cfg.cardsUrl, '_blank', 'noopener') },
        heading('query', 'Requête'),
    ];
    if (source === 'products') {
        traits.push({ type: 'select', name: 'data-ce-query', label: 'Produits', options: opts(pairs(L.queries)) });
        if (attrs['data-ce-query'] === 'collection') {
            traits.push({ type: 'select', name: 'data-ce-collection', label: 'Collection', options: opts([{ id: '', label: '— Choisir —' }, ...o.collections]) });
        }
    }
    if (!(source === 'products' && ['best', 'latest'].includes(attrs['data-ce-query']))) {
        traits.push({ type: 'select', name: 'data-ce-sort', label: 'Trier par', options: opts(pairs(L.sorts[source])) });
    }
    traits.push(
        { type: 'number', name: 'data-ce-limit', label: carousel ? 'Nombre d’éléments' : 'Éléments par page', min: 1, max: 24, step: 1 },
        { type: 'number', name: 'data-ce-offset', label: 'Ignorer les premiers (décalage)', min: 0, max: 100, step: 1 },
        heading('columns', carousel ? 'Éléments visibles' : 'Colonnes'),
        { type: 'select', name: 'data-ce-columns', label: 'Ordinateur', options: numberOpts(1, 6) },
        { type: 'select', name: 'data-ce-columns-tablet', label: 'Tablette', options: numberOpts(1, 4) },
        { type: 'select', name: 'data-ce-columns-mobile', label: 'Mobile', options: numberOpts(1, 3) },
        { type: 'number', name: 'data-ce-gap', label: 'Espacement (px)', min: 0, max: 80, step: 4 },
    );
    if (carousel) {
        traits.push(
            heading('nav', 'Navigation'),
            check('data-ce-arrows', 'Flèches'),
            check('data-ce-dots', 'Points de pagination'),
            check('data-ce-autoplay', 'Défilement automatique'),
        );
        if (attrs['data-ce-autoplay'] === 'true') traits.push({ type: 'number', name: 'data-ce-interval', label: 'Intervalle (secondes)', min: 2, max: 20, step: 1 });
    } else {
        traits.push(heading('pages', 'Pagination'), { type: 'select', name: 'data-ce-pagination', label: 'Pagination', options: opts(pairs(L.pagination)) });
    }
    traits.push({ type: 'text', name: 'data-ce-empty', label: 'Message si aucun résultat', placeholder: 'Aucun produit pour le moment' });

    return traits;
}

/* ---------- Méga menu + header behaviour (sticky, transparent, top bar) ---------- */
WIDGETS.megamenu = {
    label: 'Méga menu', attrs: { 'data-ce-handle': 'main-menu', 'data-ce-layout': 'bar' },
    traits: [
        { type: 'select', name: 'data-ce-handle', label: 'Menu', options: opts(o.menus.length ? o.menus : [{ id: 'main-menu', label: 'Menu principal' }]) },
        { type: 'select', name: 'data-ce-layout', label: 'Affichage', options: opts([{ id: 'bar', label: 'Barre + méga menu (ordinateur)' }, { id: 'drawer', label: 'Bouton menu (mobile et tablette)' }]) },
        { type: 'button', name: 'ce-menus', text: 'Gérer les menus et méga menus', full: true, command: () => window.open(cfg.menusUrl, '_blank', 'noopener') },
    ],
};

editor.DomComponents.addType('ce-header-root', {
    isComponent: (el) => (el?.getAttribute && ['data-ce-sticky', 'data-ce-transparent', 'data-ce-topbar-hide'].some((a) => el.hasAttribute(a)) ? { type: 'ce-header-root' } : false),
    model: {
        defaults: {
            name: 'En-tête',
            traits: [
                heading('header', "Comportement de l'en-tête"),
                { type: 'select', name: 'data-ce-transparent', label: 'Transparent (sur la première image)', options: opts([{ id: 'none', label: 'Jamais' }, { id: 'home', label: "Page d'accueil uniquement" }, { id: 'all', label: 'Toutes les pages' }]) },
                check('data-ce-sticky', 'En-tête collant (reste visible au défilement)'),
                check('data-ce-topbar-hide', 'Masquer la barre du haut au défilement'),
                { type: 'ce-help', name: 'h-header-help', text: 'Transparent : texte et logo en blanc sur la première section, fond blanc au survol et au défilement.', changeProp: true },
            ],
        },
    },
});

const LOOP_DEFAULTS = {
    'data-ce-layout': 'grid', 'data-ce-source': 'products', 'data-ce-template': '', 'data-ce-query': 'all', 'data-ce-sort': 'newest',
    'data-ce-limit': '8', 'data-ce-columns': '4', 'data-ce-columns-tablet': '2', 'data-ce-columns-mobile': '1', 'data-ce-gap': '24',
    'data-ce-pagination': 'none', 'data-ce-arrows': 'true', 'data-ce-dots': 'false', 'data-ce-autoplay': 'false', 'data-ce-interval': '5',
};
WIDGETS.loop = { label: 'Grille de boucle', attrs: LOOP_DEFAULTS, traits: [] };
const LOOP_RELAYOUT = ['data-ce-source', 'data-ce-layout', 'data-ce-query', 'data-ce-autoplay'];

editor.on('component:update:attributes', (c) => {
    if (c.get('type') !== 'ce-widget' || c.getAttributes()['data-ce-widget'] !== 'loop') return;
    const attrs = c.getAttributes();
    const prev = c.get('ce-loop-keys') || '';
    const keys = LOOP_RELAYOUT.map((k) => attrs[k]).join('|');
    if (keys === prev) return;
    // Source changed: a card made for another source does not apply.
    const card = L.cards.find((x) => x.id === attrs['data-ce-template']);
    if (card && card.source !== (attrs['data-ce-source'] || 'products')) c.addAttributes({ 'data-ce-template': '' });
    const sorts = L.sorts[attrs['data-ce-source']] || L.sorts.products;
    if (attrs['data-ce-sort'] && !(attrs['data-ce-sort'] in sorts)) c.addAttributes({ 'data-ce-sort': Object.keys(sorts)[0] });
    c.set({ 'ce-loop-keys': keys, name: attrs['data-ce-layout'] === 'carousel' ? 'Carrousel de boucle' : 'Grille de boucle', traits: loopTraits(c.getAttributes()) });
});

function initLoopWidget(c) {
    const attrs = c.getAttributes();
    c.set({
        'ce-loop-keys': LOOP_RELAYOUT.map((k) => attrs[k]).join('|'),
        name: attrs['data-ce-layout'] === 'carousel' ? 'Carrousel de boucle' : 'Grille de boucle',
        traits: loopTraits(attrs),
    });
}

/* ---------- Card templates: dynamic data fields (data-ce-bind) ---------- */
const cardSource = cfg.cardSource || 'products';
const cardFields = L.fields[cardSource] || L.fields.products;
const sample = cfg.cardSample || {};
// Fiche produit / Page collection: blocks rendered by the store (galerie, panier, grille…).
const layoutBlocks = cfg.layoutBlocks || [];
const isLayoutBlock = (field) => layoutBlocks.includes(field);

editor.DomComponents.addType('ce-bind', {
    isComponent: (el) => (el?.getAttribute?.('data-ce-bind') ? { type: 'ce-bind' } : false),
    model: {
        defaults: {
            name: 'Donnée dynamique',
            traits: [
                heading('bind', 'Donnée dynamique'),
                { type: 'select', name: 'data-ce-bind', label: 'Afficher', options: opts(pairs(cardFields)) },
            ],
        },
        init() {
            const sync = () => {
                const field = this.getAttributes()['data-ce-bind'];
                this.set('name', `${cardFields[field] || 'Donnée'} (dynamique)`);
                // Text fields are filled by the server: not editable here. A link keeps its content.
                if (field !== 'url' && this.get('tagName') !== 'img') this.set({ editable: false, droppable: false });
                if (isLayoutBlock(field)) this.set({ name: `${cardFields[field] || 'Bloc'} (bloc de la boutique)` });
                // A link never goes inside another link (the browser would split them).
                if (field === 'url') this.set({ droppable: ':not(a):not([data-ce-bind="url"])', name: this.getClasses().includes('ce-card__cover') ? 'Zone cliquable de la carte' : 'Lien (dynamique)' });
            };
            sync();
            this.on('change:attributes:data-ce-bind', () => {
                sync();
                this.view?.render();
            });
        },
    },
    view: {
        onRender() {
            const field = this.model.getAttributes()['data-ce-bind'];
            const value = sample[field];
            this.el.classList.add('pb-bound');
            if (isLayoutBlock(field)) {
                // Placeholder only in the editor: the storefront puts the real block here.
                this.el.innerHTML = `<div style="display:flex;align-items:center;justify-content:center;min-height:${field === 'gallery' ? 360 : (field === 'products' || field === 'similar' ? 220 : 64)}px;padding:12px;border:1px dashed rgba(0,91,211,.5);border-radius:12px;background:rgba(0,91,211,.04);color:#005bd3;font:600 13px/1.4 system-ui;text-align:center">${esc(cardFields[field] || field)}</div>`;
            } else if (this.el.tagName === 'IMG') {
                // No sample picture: a light placeholder instead of the browser's broken-image icon.
                this.el.src = value || "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 4 5'%3E%3Crect width='4' height='5' fill='%23ececec'/%3E%3C/svg%3E";
            } else if (field !== 'url' && value) {
                this.el.textContent = value;
            }
        },
    },
});

const bindBlock = (field, tag, extra = '') => {
    const label = cardFields[field];
    if (!label) return null;
    const html = tag === 'img'
        ? `<img data-ce-bind="${field}" src="" alt="" style="width:100%;aspect-ratio:1;object-fit:cover;border-radius:12px"${extra}>`
        : `<${tag} data-ce-bind="${field}"${extra}>${esc(label)}</${tag}>`;

    return [`bind-${field}-${tag}`, label, 'Données dynamiques', html];
};
const CARD_BLOCKS = [
    bindBlock('title', 'h3', ' style="margin:8px 0 0;font-size:16px;font-weight:600"'),
    bindBlock('image', 'img'),
    bindBlock('price', 'span', ' style="font-weight:600"'),
    bindBlock('compare_price', 's', ' style="margin-left:6px;color:rgba(0,0,0,.45)"'),
    bindBlock('badge', 'span', ' style="display:inline-block;padding:4px 10px;border-radius:999px;background-color:var(--store-accent);color:#fff;font-size:11px;font-weight:600"'),
    bindBlock('vendor', 'p', ' style="margin:0;font-size:11px;letter-spacing:.14em;text-transform:uppercase;color:rgba(0,0,0,.45)"'),
    bindBlock('type', 'p', ' style="margin:0;font-size:12px;color:rgba(0,0,0,.5)"'),
    bindBlock('count', 'span'),
    bindBlock('date', 'p', ' style="margin:0;font-size:12px;color:rgba(0,0,0,.5)"'),
    bindBlock('excerpt', 'p', ' style="margin:6px 0 0;font-size:14px;color:rgba(0,0,0,.6)"'),
    ['bind-url-button', 'Bouton « Voir »', 'Données dynamiques', '<a data-ce-bind="url" href="#" style="display:inline-block;margin-top:12px;padding:10px 22px;border-radius:999px;background-color:var(--store-primary);color:#fff;font-size:14px;font-weight:600;text-decoration:none">Voir le produit</a>'],
    ['bind-url-box', 'Lien (conteneur)', 'Données dynamiques', '<a data-ce-bind="url" href="#" style="display:block;min-height:60px;padding:8px;color:inherit;text-decoration:none"></a>'],
    ['bind-url-cover', 'Carte cliquable', 'Données dynamiques', '<a class="ce-card__cover" data-ce-bind="url" href="#" style="position:absolute;top:0;left:0;width:100%;height:100%;z-index:1"></a>'],
].filter(Boolean);
const layoutBlock = (field) => (cardFields[field] ? [`bind-${field}-block`, cardFields[field], 'Données dynamiques', `<div data-ce-bind="${field}"></div>`] : null);
const LAYOUT_BLOCKS = [
    bindBlock('title', 'h1', ' style="margin:8px 0 0;font-size:36px;font-weight:700;line-height:1.15"'),
    bindBlock('vendor', 'p', ' style="margin:0;font-size:12px;letter-spacing:.16em;text-transform:uppercase;color:rgba(0,0,0,.5)"'),
    bindBlock('type', 'p', ' style="margin:0;font-size:13px;color:rgba(0,0,0,.5)"'),
    bindBlock('sku', 'p', ' style="margin:0;font-size:13px;color:rgba(0,0,0,.5)"'),
    bindBlock('count', 'span', ' style="font-size:14px;color:rgba(0,0,0,.5)"'),
    bindBlock('image', 'img'),
    ...layoutBlocks.map(layoutBlock),
].filter(Boolean);


/* ---------- Media picker (b7al Elementor): Médiathèque · Téléverser · Lien externe ---------- */
const isWebUrl = (v) => /^(https?:\/\/|\/(?!\/))/i.test(String(v || '').trim());
const isPlaceholder = (src) => !isWebUrl(src); // GrapesJS puts an inline <svg> (or data:) in empty images
const MEDIA_GROUPS = [['all', 'Tout'], ['files', 'Fichiers'], ['products', 'Produits'], ['collections', 'Collections']];
const library = (cfg.assets || []).map((a) => ({ group: 'files', ...a }));
const uploadIcon = svg('<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>');

async function uploadImages(files) {
    const body = new FormData();
    [...files].slice(0, 10).forEach((f) => body.append('files[]', f));
    const res = await fetch(cfg.uploadUrl, { method: 'POST', body, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } });
    if (!res.ok) throw new Error('upload');
    const added = (await res.json()).data.map((a) => ({ ...a, group: 'files' }));
    library.unshift(...added);
    editor.Assets.add(added);

    return added;
}

function openMediaPicker({ title = 'Sélectionner une image', current = '', onSelect }) {
    const state = { tab: 'library', group: 'all', q: '', picked: isPlaceholder(current) ? '' : current };
    const box = document.createElement('div');
    box.className = 'pb-media';
    box.innerHTML = `
        <div class="pb-tabs" role="tablist">
            <button type="button" role="tab" data-tab="library">Médiathèque</button>
            <button type="button" role="tab" data-tab="upload">Téléverser</button>
            <button type="button" role="tab" data-tab="url">Lien externe</button>
        </div>
        <div class="pb-media__body">
            <section data-panel="library">
                <div class="pb-media__bar">
                    <input type="search" class="pb-input pb-media__search" placeholder="Rechercher une image" maxlength="100" aria-label="Rechercher une image">
                    <div class="pb-seg">${MEDIA_GROUPS.map(([id, l]) => `<button type="button" data-group="${id}">${l}</button>`).join('')}</div>
                </div>
                <div class="pb-media__grid" role="listbox" aria-label="Images"></div>
            </section>
            <section data-panel="upload" hidden>
                <label class="pb-drop">
                    <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple hidden>
                    <span class="pb-drop__icon">${uploadIcon}</span>
                    <strong>Glissez-déposez vos images ici</strong>
                    <span class="pb-btn">Choisir des fichiers</span>
                    <span class="pb-muted">JPG, PNG, WebP ou GIF · 5 Mo max · 10 images à la fois</span>
                </label>
                <p class="pb-drop__status pb-muted" aria-live="polite"></p>
            </section>
            <section data-panel="url" hidden>
                <label class="pb-label">URL de l'image
                    <input type="url" class="pb-input pb-media__url" placeholder="https://exemple.com/image.jpg" maxlength="2000">
                </label>
                <p class="pb-muted">L'image reste hébergée sur l'autre site : s'il la supprime, elle disparaît de votre page.</p>
                <div class="pb-media__preview"></div>
            </section>
        </div>
        <footer class="pb-media__foot">
            <span class="pb-media__picked"></span>
            <div class="pb-media__btns">
                <button type="button" class="pb-btn" data-cancel>Annuler</button>
                <button type="button" class="pb-btn pb-btn--primary" data-insert>Insérer l'image</button>
            </div>
        </footer>`;

    const $ = (sel) => box.querySelector(sel);
    const grid = $('.pb-media__grid');
    const insertBtn = $('[data-insert]');
    const urlInput = $('.pb-media__url');

    const insert = (src = state.picked) => {
        if (!src) return;
        editor.Modal.close();
        onSelect?.(src);
    };

    const refresh = () => {
        box.querySelectorAll('[data-tab]').forEach((b) => b.setAttribute('aria-selected', String(b.dataset.tab === state.tab)));
        box.querySelectorAll('[data-panel]').forEach((p) => (p.hidden = p.dataset.panel !== state.tab));
        box.querySelectorAll('[data-group]').forEach((b) => b.classList.toggle('is-on', b.dataset.group === state.group));
        insertBtn.disabled = !state.picked;
        const name = library.find((a) => a.src === state.picked)?.name;
        $('.pb-media__picked').innerHTML = state.picked
            ? `<img src="${esc(state.picked)}" alt=""><span>${esc(name || state.picked)}</span>`
            : '<span class="pb-muted">Aucune image sélectionnée</span>';
    };

    const renderGrid = () => {
        const q = state.q.toLowerCase();
        const items = library.filter((a) => (state.group === 'all' || a.group === state.group) && (!q || String(a.name || '').toLowerCase().includes(q)));
        grid.innerHTML = items.length
            ? items.map((a) => `
                <button type="button" class="pb-media__item${a.src === state.picked ? ' is-picked' : ''}" data-src="${esc(a.src)}" role="option" aria-selected="${a.src === state.picked}" title="${esc(a.name)}">
                    <span class="pb-media__thumb"><img src="${esc(a.src)}" alt="" loading="lazy"></span>
                    <span class="pb-media__name">${esc(a.name || 'Image')}</span>
                    ${a.width ? `<span class="pb-media__size">${a.width} × ${a.height}</span>` : ''}
                </button>`).join('')
            : `<div class="pb-media__empty"><strong>Aucune image</strong><span class="pb-muted">Téléversez une image ou changez de filtre.</span></div>`;
    };

    box.addEventListener('click', (e) => {
        const tab = e.target.closest('[data-tab]');
        if (tab) {
            state.tab = tab.dataset.tab;
            if (state.tab === 'url') urlInput.focus();
        }
        const group = e.target.closest('[data-group]');
        if (group) {
            state.group = group.dataset.group;
            renderGrid();
        }
        const item = e.target.closest('.pb-media__item');
        if (item) {
            state.picked = item.dataset.src;
            renderGrid();
        }
        if (e.target.closest('[data-cancel]')) editor.Modal.close();
        if (e.target.closest('[data-insert]')) insert();
        refresh();
    });
    grid.addEventListener('dblclick', (e) => {
        const item = e.target.closest('.pb-media__item');
        if (item) insert(item.dataset.src);
    });
    $('.pb-media__search').addEventListener('input', (e) => {
        state.q = e.target.value.slice(0, 100);
        renderGrid();
    });
    urlInput.addEventListener('input', () => {
        const url = urlInput.value.trim();
        const ok = isWebUrl(url);
        state.picked = ok ? url : '';
        $('.pb-media__preview').innerHTML = ok
            ? `<img src="${esc(url)}" alt="Aperçu">`
            : (url ? '<span class="pb-error">L\'URL doit commencer par https:// ou /</span>' : '');
        refresh();
    });
    urlInput.addEventListener('keydown', (e) => e.key === 'Enter' && insert());

    // Upload: click or drag & drop.
    const drop = $('.pb-drop');
    const status = $('.pb-drop__status');
    const handleFiles = async (files) => {
        if (!files?.length) return;
        status.textContent = 'Envoi en cours…';
        drop.classList.add('is-busy');
        try {
            const added = await uploadImages(files);
            status.textContent = '';
            state.picked = added[0]?.src || state.picked;
            state.tab = 'library';
            state.group = 'all';
            renderGrid();
            toast(added.length > 1 ? `${added.length} images ajoutées à la médiathèque.` : 'Image ajoutée à la médiathèque.');
        } catch {
            status.textContent = "L'image n'a pas pu être envoyée (JPG, PNG, WebP ou GIF, 5 Mo max).";
        } finally {
            drop.classList.remove('is-busy');
            refresh();
        }
    };
    drop.querySelector('input').addEventListener('change', (e) => handleFiles(e.target.files));
    ['dragenter', 'dragover'].forEach((ev) => drop.addEventListener(ev, (e) => {
        e.preventDefault();
        drop.classList.add('is-over');
    }));
    ['dragleave', 'drop'].forEach((ev) => drop.addEventListener(ev, (e) => {
        e.preventDefault();
        drop.classList.remove('is-over');
    }));
    drop.addEventListener('drop', (e) => handleFiles(e.dataTransfer?.files));

    renderGrid();
    refresh();
    editor.Modal.open({ title, content: box, attributes: { class: 'pb-media-modal' } });
    setTimeout(() => $('.pb-media__search').focus(), 50);
}

// Every "open-assets" (image double-click, style manager background…) uses the picker above.
editor.Commands.add('open-assets', {
    run(ed, sender, options = {}) {
        const target = options.target;
        openMediaPicker({
            current: target?.get?.('src') || '',
            onSelect: (src) => {
                if (typeof options.select === 'function') {
                    options.select(ed.Assets.add({ src, type: 'image' }), true);
                } else if (typeof options.onSelect === 'function') {
                    options.onSelect(src);
                } else {
                    target?.set?.('src', src);
                }
            },
        });
    },
});

// Image trait: preview tile + "Choisir / Changer".
editor.TraitManager.addType('ce-media', {
    createInput({ component }) {
        const el = document.createElement('div');
        el.className = 'pb-pick';
        el.innerHTML = `
            <button type="button" class="pb-pick__tile" data-open aria-label="Choisir une image"><img alt=""><span class="pb-pick__empty">${uploadIcon}<span>Choisir une image</span></span></button>
            <div class="pb-pick__row"><button type="button" class="pb-btn" data-open>Médiathèque</button><button type="button" class="pb-btn" data-upload>Téléverser</button></div>`;
        el.addEventListener('click', (e) => {
            if (!e.target.closest('[data-open], [data-upload]')) return;
            openMediaPicker({ current: component.get('src'), onSelect: (src) => component.set('src', src) });
            if (e.target.closest('[data-upload]')) el.ownerDocument.querySelector('.pb-media [data-tab="upload"]')?.click();
        });
        paintPick(el, component.get('src'));

        return el;
    },
    onUpdate({ elInput, component }) {
        paintPick(elInput, component.get('src'));
    },
});

function paintPick(el, src) {
    const img = el.querySelector('img');
    const empty = isPlaceholder(src);
    img.hidden = empty;
    if (empty) img.removeAttribute('src');
    else img.src = src;
    el.querySelector('.pb-pick__empty').hidden = !empty;
}

/* ---------- Background (b7al Elementor): couleur, image, dégradé, vidéo + superposition ---------- */
const BG_PROPS = ['background-color', 'background-image', 'background-size', 'background-position', 'background-repeat', 'background-attachment'];
const BG_FILL = 'position:absolute;top:0;left:0;width:100%;height:100%;border:0;pointer-events:none;';
const BG_CSS = `.ce-bg-host{position:relative;isolation:isolate;overflow:hidden}.ce-bg-media{${BG_FILL}object-fit:cover;z-index:-2}iframe.ce-bg-media{top:50%;left:50%;width:max(100%,177.78vh);height:max(100%,56.25vw);transform:translate(-50%,-50%)}.ce-bg-overlay{${BG_FILL}z-index:-1}`;
const BG_CHILD = { selectable: false, hoverable: false, highlightable: false, draggable: false, droppable: false, copyable: false, layerable: false, removable: false, badgable: false };

editor.DomComponents.addType('ce-bg-media', {
    isComponent: (el) => (el?.classList?.contains('ce-bg-media') ? { type: 'ce-bg-media' } : false),
    model: { defaults: { name: "Vidéo d'arrière-plan", ...BG_CHILD } },
});
editor.DomComponents.addType('ce-bg-overlay', {
    isComponent: (el) => (el?.classList?.contains('ce-bg-overlay') ? { type: 'ce-bg-overlay' } : false),
    model: { defaults: { name: 'Superposition', tagName: 'div', classes: ['ce-bg-overlay'], ...BG_CHILD } },
});

const NO_BG = ['image', 'ce-video', 'ce-map', 'ce-html', 'ce-widget', 'ce-bg-media', 'ce-bg-overlay', 'textnode', 'video', 'iframe', 'link'];
const canHaveBg = (c) => c && c !== editor.getWrapper() && !NO_BG.includes(c.get('type'));
const canHaveMedia = (c) => canHaveBg(c) && !['text', 'ce-bind'].includes(c.get('type'));
const bgChild = (c, type) => c.components().find((child) => child.get('type') === type);
const bgMode = new WeakMap();

function patchStyle(c, patch) {
    const style = { ...c.getStyle() };
    Object.entries(patch).forEach(([k, v]) => (v === '' || v == null ? delete style[k] : (style[k] = v)));
    c.setStyle(style);
}

function syncHost(c) {
    const needs = Boolean(bgChild(c, 'ce-bg-media') || bgChild(c, 'ce-bg-overlay'));
    needs ? c.addClass('ce-bg-host') : c.removeClass('ce-bg-host');
}

function backgroundVideoHtml(url) {
    const s = String(url || '').trim();
    const yt = s.match(/(?:youtube\.com\/(?:watch\?v=|shorts\/|embed\/)|youtu\.be\/)([\w-]{6,20})/);
    if (yt) return `<iframe class="ce-bg-media" src="https://www.youtube-nocookie.com/embed/${yt[1]}?autoplay=1&mute=1&loop=1&playlist=${yt[1]}&controls=0&playsinline=1&rel=0" title="Vidéo d'arrière-plan" allow="autoplay; encrypted-media" loading="lazy"></iframe>`;
    const vimeo = s.match(/vimeo\.com\/(?:video\/)?(\d{5,12})/);
    if (vimeo) return `<iframe class="ce-bg-media" src="https://player.vimeo.com/video/${vimeo[1]}?background=1" title="Vidéo d'arrière-plan" allow="autoplay" loading="lazy"></iframe>`;
    if (isWebUrl(s) && /\.(mp4|webm|ogg)(\?.*)?$/i.test(s)) return `<video class="ce-bg-media" src="${esc(s)}" autoplay muted loop playsinline preload="metadata"></video>`;

    return null;
}

function videoSourceOf(c) {
    const media = bgChild(c, 'ce-bg-media');
    if (!media) return '';
    const src = media.getAttributes().src || '';
    const yt = src.match(/youtube-nocookie\.com\/embed\/([\w-]+)/);
    if (yt) return `https://youtu.be/${yt[1]}`;
    const vimeo = src.match(/player\.vimeo\.com\/video\/(\d+)/);

    return vimeo ? `https://vimeo.com/${vimeo[1]}` : src;
}

function setBackgroundVideo(c, url) {
    bgChild(c, 'ce-bg-media')?.remove();
    if (url) {
        const html = backgroundVideoHtml(url);
        if (!html) {
            toast('Lien vidéo non reconnu : YouTube, Vimeo ou fichier MP4 / WebM en https://', true);
        } else {
            c.components().add(html, { at: 0 });
        }
    }
    syncHost(c);
}

function setOverlay(c, color, opacity) {
    let overlay = bgChild(c, 'ce-bg-overlay');
    if (!color) {
        overlay?.remove();
    } else {
        if (!overlay) overlay = c.components().add({ type: 'ce-bg-overlay' }, { at: bgChild(c, 'ce-bg-media') ? 1 : 0 });
        overlay.setStyle({ 'background-color': color, opacity: String(opacity) });
    }
    syncHost(c);
}

function currentMode(c) {
    if (bgMode.has(c)) return bgMode.get(c);
    const s = c.getStyle();
    if (bgChild(c, 'ce-bg-media')) return 'video';
    if (/gradient\(/i.test(s['background-image'] || '')) return 'gradient';
    if (/url\(/i.test(s['background-image'] || '')) return 'image';
    if (s['background-color']) return 'color';

    return 'none';
}

const urlOf = (bgImage) => (String(bgImage || '').match(/url\(\s*['"]?(.*?)['"]?\s*\)/i) || [])[1] || '';
const hex = (v, fallback) => (/^#[0-9a-f]{6}$/i.test(String(v || '').trim()) ? String(v).trim() : fallback);
const BG_TYPES = [
    ['none', 'Aucun', '<circle cx="12" cy="12" r="8"/><path d="M6.5 17.5l11-11"/>'],
    ['color', 'Couleur', '<path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11z"/>'],
    ['image', 'Image', '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="M21 16l-5-5-9 8"/>'],
    ['gradient', 'Dégradé', '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M3 15L15 3M9 21L21 9"/>'],
    ['video', 'Vidéo', '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="M16 10l5-3v10l-5-3z"/>'],
];
const POSITIONS = ['top left', 'top center', 'top right', 'center left', 'center center', 'center right', 'bottom left', 'bottom center', 'bottom right'];
const seg = (name, value, items) => `<div class="pb-seg pb-seg--full" data-seg="${name}">${items.map(([v, l]) => `<button type="button" data-v="${v}" class="${v === value ? 'is-on' : ''}">${l}</button>`).join('')}</div>`;
const field = (label, html) => `<div class="pb-field"><span class="pb-field__label">${label}</span>${html}</div>`;
const colorField = (name, value) => `<div class="pb-color"><input type="color" data-color="${name}" value="${hex(value, '#000000')}" aria-label="Couleur"><input type="text" class="pb-input" data-color-text="${name}" value="${esc(value || '')}" placeholder="#ffffff" maxlength="40"></div>`;

const inspector = document.createElement('div');
inspector.className = 'pb-inspector';

function renderBackground(c) {
    if (!canHaveBg(c)) {
        inspector.hidden = true;
        return;
    }
    inspector.hidden = false;
    const s = c.getStyle();
    const mode = currentMode(c);
    const types = BG_TYPES.filter(([id]) => id !== 'video' || canHaveMedia(c));
    const overlay = bgChild(c, 'ce-bg-overlay');
    const ov = overlay?.getStyle() || {};
    const pos = s['background-position'] || 'center center';
    const img = urlOf(s['background-image']);
    const grad = String(s['background-image'] || '').match(/(linear|radial)-gradient\((?:(\d+)deg,\s*)?(?:circle,\s*)?(#[0-9a-f]{6})[^,]*,\s*(#[0-9a-f]{6})/i) || [];

    let body = '';
    if (mode === 'color' || mode === 'image' || mode === 'video') body += field(mode === 'color' ? 'Couleur' : 'Couleur de fond', colorField('background-color', s['background-color']));
    if (mode === 'image') {
        body += field('Image', `
            <button type="button" class="pb-pick__tile" data-bg-pick>${img ? `<img src="${esc(img)}" alt="">` : `<span class="pb-pick__empty">${uploadIcon}<span>Choisir une image</span></span>`}</button>
            <div class="pb-pick__row"><button type="button" class="pb-btn" data-bg-pick>${img ? 'Changer' : 'Médiathèque'}</button>${img ? '<button type="button" class="pb-btn" data-bg-clear>Retirer</button>' : ''}</div>`);
        body += field('Image externe (URL)', `<input type="url" class="pb-input" data-bg-url value="${esc(img.startsWith('http') ? img : '')}" placeholder="https://…" maxlength="2000">`);
        body += field('Position', `<div class="pb-pos">${POSITIONS.map((p) => `<button type="button" data-pos="${p}" class="${p === pos ? 'is-on' : ''}" aria-label="${p}"></button>`).join('')}</div>`);
        body += field('Taille', seg('background-size', s['background-size'] || 'cover', [['cover', 'Couvrir'], ['contain', 'Contenir'], ['auto', 'Réelle']]));
        body += field('Répétition', seg('background-repeat', s['background-repeat'] || 'no-repeat', [['no-repeat', 'Non'], ['repeat', 'Mosaïque'], ['repeat-x', 'Horizontale']]));
        body += `<label class="pb-check"><input type="checkbox" data-bg-fixed ${s['background-attachment'] === 'fixed' ? 'checked' : ''}> Effet parallaxe (fond fixe)</label>`;
    }
    if (mode === 'gradient') {
        const kind = (grad[1] || 'linear').toLowerCase();
        body += field('Type', seg('gradient-kind', kind, [['linear', 'Linéaire'], ['radial', 'Radial']]));
        body += field('Couleur 1', colorField('grad-a', grad[3] || '#f6d365'));
        body += field('Couleur 2', colorField('grad-b', grad[4] || '#fda085'));
        if (kind === 'linear') body += field(`Angle <output>${grad[2] || 135}°</output>`, `<input type="range" class="pb-range" data-grad-angle min="0" max="360" step="5" value="${grad[2] || 135}">`);
    }
    if (mode === 'video') {
        body += field('Lien de la vidéo', `<input type="url" class="pb-input" data-bg-video value="${esc(videoSourceOf(c))}" placeholder="https://youtu.be/… ou https://…/video.mp4" maxlength="2000">`);
        body += '<p class="pb-help">YouTube, Vimeo ou fichier MP4 / WebM. La vidéo est muette, en boucle, sans contrôles. La couleur s\'affiche pendant le chargement.</p>';
    }
    if ((mode === 'image' || mode === 'video') && canHaveMedia(c)) {
        const opacity = Math.round(Number(ov.opacity ?? 0.4) * 100);
        body += `<div class="pb-sub">Superposition</div>`;
        body += `<label class="pb-check"><input type="checkbox" data-ov-on ${overlay ? 'checked' : ''}> Assombrir ou teinter le fond</label>`;
        if (overlay) {
            body += field('Couleur', colorField('overlay', ov['background-color'] || '#000000'));
            body += field(`Opacité <output>${opacity} %</output>`, `<input type="range" class="pb-range" data-ov-opacity min="0" max="100" step="5" value="${opacity}">`);
        }
    }

    inspector.innerHTML = `
        <details class="pb-section" open>
            <summary>Arrière-plan</summary>
            <div class="pb-section__body">
                <div class="pb-bgtypes" role="radiogroup" aria-label="Type d'arrière-plan">
                    ${types.map(([id, label, d]) => `<button type="button" role="radio" aria-checked="${id === mode}" data-bg-type="${id}" title="${label}">${svg(d)}<span>${label}</span></button>`).join('')}
                </div>
                ${body}
            </div>
        </details>`;
}

function setMode(c, mode) {
    bgMode.set(c, mode);
    const s = c.getStyle();
    const clearImage = { 'background-image': '', 'background-size': '', 'background-position': '', 'background-repeat': '', 'background-attachment': '' };
    if (mode === 'none') {
        patchStyle(c, Object.fromEntries(BG_PROPS.map((p) => [p, ''])));
        setBackgroundVideo(c, '');
        setOverlay(c, '');
    }
    if (mode === 'color') {
        patchStyle(c, { ...clearImage, 'background-color': s['background-color'] || '#f6f6f7' });
        setBackgroundVideo(c, '');
        setOverlay(c, '');
    }
    if (mode === 'image') {
        if (!/url\(/i.test(s['background-image'] || '')) patchStyle(c, clearImage);
        setBackgroundVideo(c, '');
    }
    if (mode === 'gradient') {
        if (!/gradient\(/i.test(s['background-image'] || '')) patchStyle(c, { ...clearImage, 'background-image': 'linear-gradient(135deg, #f6d365 0%, #fda085 100%)' });
        setBackgroundVideo(c, '');
        setOverlay(c, '');
    }
    if (mode === 'video') patchStyle(c, clearImage);
}

function readGradient() {
    const kind = inspector.querySelector('[data-seg="gradient-kind"] .is-on')?.dataset.v || 'linear';
    const a = inspector.querySelector('[data-color="grad-a"]').value;
    const b = inspector.querySelector('[data-color="grad-b"]').value;
    const angle = inspector.querySelector('[data-grad-angle]')?.value || 135;

    return kind === 'radial' ? `radial-gradient(circle, ${a} 0%, ${b} 100%)` : `linear-gradient(${angle}deg, ${a} 0%, ${b} 100%)`;
}

function setBackgroundImage(c, src) {
    const s = c.getStyle();
    patchStyle(c, {
        'background-image': src ? `url("${src}")` : '',
        'background-size': s['background-size'] || 'cover',
        'background-position': s['background-position'] || 'center center',
        'background-repeat': s['background-repeat'] || 'no-repeat',
    });
}

function applyColor(c, name, value) {
    if (name === 'background-color') patchStyle(c, { 'background-color': value });
    if (name === 'overlay') setOverlay(c, value, Number(inspector.querySelector('[data-ov-opacity]')?.value ?? 40) / 100);
    if (name === 'grad-a' || name === 'grad-b') patchStyle(c, { 'background-image': readGradient() });
}

inspector.addEventListener('click', (e) => {
    const c = editor.getSelected();
    if (!c) return;
    const type = e.target.closest('[data-bg-type]');
    if (type) setMode(c, type.dataset.bgType);
    if (e.target.closest('[data-bg-pick]')) {
        openMediaPicker({ current: urlOf(c.getStyle()['background-image']), onSelect: (src) => {
            setBackgroundImage(c, src);
            renderBackground(c);
        } });
        return;
    }
    if (e.target.closest('[data-bg-clear]')) setBackgroundImage(c, '');
    const pos = e.target.closest('[data-pos]');
    if (pos) patchStyle(c, { 'background-position': pos.dataset.pos });
    const segBtn = e.target.closest('[data-seg] [data-v]');
    if (segBtn) {
        const name = segBtn.closest('[data-seg]').dataset.seg;
        if (name === 'gradient-kind') {
            segBtn.parentElement.querySelectorAll('[data-v]').forEach((b) => b.classList.toggle('is-on', b === segBtn));
            patchStyle(c, { 'background-image': readGradient() });
        } else {
            patchStyle(c, { [name]: segBtn.dataset.v });
        }
    }
    if (type || pos || segBtn || e.target.closest('[data-bg-clear]')) renderBackground(c);
});

inspector.addEventListener('input', (e) => {
    const c = editor.getSelected();
    if (!c) return;
    const t = e.target;
    if (t.dataset.color) {
        inspector.querySelector(`[data-color-text="${t.dataset.color}"]`).value = t.value;
        applyColor(c, t.dataset.color, t.value);
    }
    if (t.dataset.gradAngle !== undefined) {
        t.closest('.pb-field').querySelector('output').textContent = `${t.value}°`;
        patchStyle(c, { 'background-image': readGradient() });
    }
    if (t.dataset.ovOpacity !== undefined) {
        t.closest('.pb-field').querySelector('output').textContent = `${t.value} %`;
        setOverlay(c, inspector.querySelector('[data-color="overlay"]').value, Number(t.value) / 100);
    }
});

inspector.addEventListener('change', (e) => {
    const c = editor.getSelected();
    if (!c) return;
    const t = e.target;
    if (t.dataset.colorText) {
        const v = t.value.trim();
        if (v && !/^(#[0-9a-f]{3,8}|rgba?\([\d\s.,%]+\)|transparent)$/i.test(v)) {
            toast('Couleur invalide : utilisez #rrggbb ou rgba(…)', true);
            return;
        }
        applyColor(c, t.dataset.colorText, v);
        renderBackground(c);
    }
    if (t.dataset.bgUrl !== undefined) {
        const url = t.value.trim();
        if (url && !isWebUrl(url)) {
            toast("L'URL de l'image doit commencer par https:// ou /", true);
            return;
        }
        setBackgroundImage(c, url);
        renderBackground(c);
    }
    if (t.dataset.bgFixed !== undefined) patchStyle(c, { 'background-attachment': t.checked ? 'fixed' : '' });
    if (t.dataset.bgVideo !== undefined) {
        setBackgroundVideo(c, t.value);
        renderBackground(c);
    }
    if (t.dataset.ovOn !== undefined) {
        setOverlay(c, t.checked ? '#000000' : '', 0.4);
        renderBackground(c);
    }
});

/* ---------- Settings panel opens on selection (b7al Elementor) ---------- */
function mountInspector() {
    const traits = document.querySelector('.gjs-traits-label');
    if (traits && inspector.parentElement !== traits.parentElement) traits.parentElement.appendChild(inspector);
}

function showSettings(c) {
    const label = document.querySelector('.gjs-traits-label');
    if (label && c) label.textContent = `Modifier · ${c.getName()}`;
    mountInspector();
    renderBackground(c);
}

editor.on('component:selected', (c) => {
    if (!c) return;
    const views = editor.Panels.getPanel('views')?.get('buttons');
    const styling = views?.find((b) => b.get('active'))?.id === 'open-sm';
    if (!styling) editor.Panels.getButton('views', 'open-tm')?.set('active', true);
    showSettings(c);
});
editor.on('run:open-tm', () => showSettings(editor.getSelected()));

/* ---------- Image settings (b7al Elementor): media, upload, external URL, dynamic, link ---------- */
const imageChoices = [{ id: '', label: 'Aucune (image fixe)' }, ...o.images];
const linkChoices = [{ id: '', label: '— Choisir —' }, { id: '@dynamic', label: "Page de l'image dynamique" }, ...o.links];

editor.DomComponents.addType('image', {
    model: {
        defaults: {
            traits: [
                { type: 'ce-media', name: 'src', label: 'Image', changeProp: true },
                { type: 'text', name: 'ce-external', label: 'Image externe (URL)', placeholder: 'https://…', changeProp: true },
                { type: 'text', name: 'alt', label: 'Texte alternatif', placeholder: 'Décrivez l’image' },
                { type: 'select', name: 'data-ce-image', label: 'Image dynamique', options: opts(imageChoices) },
                { type: 'text', name: 'data-ce-link', label: 'Lien au clic', placeholder: '/collections/… ou https://…' },
                { type: 'select', name: 'ce-link-pick', label: 'Lier à', changeProp: true, options: opts(linkChoices) },
                { type: 'checkbox', name: 'data-ce-link-blank', label: 'Ouvrir dans un nouvel onglet', valueTrue: 'true', valueFalse: '' },
            ],
        },
        init() {
            this.on('change:attributes:data-ce-image', () => {
                const choice = o.images.find((i) => i.id === this.getAttributes()['data-ce-image']);
                if (choice?.src) this.set('src', choice.src);
            });
            this.on('change:ce-link-pick', () => {
                const url = this.get('ce-link-pick');
                if (url) this.addAttributes({ 'data-ce-link': url });
            });
            // « Image externe »: shows the current web URL, never the editor's placeholder SVG.
            const syncExternal = () => this.set('ce-external', isWebUrl(this.get('src')) ? this.get('src') : '', { silent: true });
            syncExternal();
            this.on('change:src', syncExternal);
            this.on('change:ce-external', () => {
                const url = String(this.get('ce-external') || '').trim();
                if (!url) return;
                if (!isWebUrl(url)) {
                    toast("L'URL de l'image doit commencer par https:// ou /", true);
                    return;
                }
                this.set('src', url);
            });
        },
    },
});

/* ---------- Video, map and HTML widgets ---------- */
function videoEmbed(url) {
    const s = String(url || '').trim();
    let m = s.match(/(?:youtube\.com\/(?:watch\?v=|shorts\/|embed\/)|youtu\.be\/)([\w-]{6,20})/);
    if (m) return `https://www.youtube-nocookie.com/embed/${m[1]}`;
    m = s.match(/vimeo\.com\/(?:video\/)?(\d{5,12})/);
    if (m) return `https://player.vimeo.com/video/${m[1]}`;
    return '';
}
const mapEmbed = (address) => `https://www.google.com/maps?q=${encodeURIComponent(String(address || 'Casablanca, Maroc').slice(0, 200))}&output=embed`;
const iframeTag = (src, title) => (src ? `<iframe src="${esc(src)}" title="${esc(title)}" loading="lazy" allow="accelerometer; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>` : '');

editor.DomComponents.addType('ce-video', {
    isComponent: (el) => (el?.classList?.contains('ce-video') ? { type: 'ce-video' } : false),
    model: {
        defaults: {
            name: 'Vidéo', tagName: 'div', classes: ['ce-video'], droppable: false,
            attributes: { 'data-ce-video-url': '' },
            traits: [{ type: 'text', name: 'data-ce-video-url', label: 'Lien YouTube ou Vimeo', placeholder: 'https://youtu.be/…' }],
        },
        init() {
            this.on('change:attributes:data-ce-video-url', () => this.components(iframeTag(videoEmbed(this.getAttributes()['data-ce-video-url']), 'Vidéo')));
        },
    },
});

editor.DomComponents.addType('ce-map', {
    isComponent: (el) => (el?.classList?.contains('ce-map') ? { type: 'ce-map' } : false),
    model: {
        defaults: {
            name: 'Carte', tagName: 'div', classes: ['ce-map'], droppable: false,
            attributes: { 'data-ce-map-address': 'Casablanca, Maroc' },
            traits: [{ type: 'text', name: 'data-ce-map-address', label: 'Adresse' }],
        },
        init() {
            this.on('change:attributes:data-ce-map-address', () => this.components(iframeTag(mapEmbed(this.getAttributes()['data-ce-map-address']), 'Carte')));
        },
    },
});

function openHtmlEditor(model) {
    if (!model) return;
    const box = document.createElement('div');
    box.className = 'pb-modal';
    box.innerHTML = `
        <textarea class="pb-code" spellcheck="false" rows="14"></textarea>
        <p class="pb-muted">Les balises &lt;script&gt;, les attributs on…= et les liens javascript: sont retirés à l'enregistrement. Pour du JavaScript, utilisez Code › JavaScript (propriétaire).</p>
        <div class="pb-actions"><button type="button" class="pb-btn pb-btn--primary">Appliquer</button></div>`;
    const area = box.querySelector('textarea');
    area.value = model.getInnerHTML();
    box.querySelector('button').addEventListener('click', () => {
        model.components(area.value);
        editor.Modal.close();
    });
    editor.Modal.open({ title: 'Code HTML', content: box });
    area.focus();
}

editor.DomComponents.addType('ce-html', {
    isComponent: (el) => (el?.classList?.contains('ce-html') ? { type: 'ce-html' } : false),
    model: {
        defaults: {
            name: 'Code HTML', tagName: 'div', classes: ['ce-html'],
            traits: [{ type: 'button', text: 'Modifier le code HTML', full: true, command: (ed) => openHtmlEditor(ed.getSelected()) }],
        },
    },
    view: {
        events: { dblclick: 'edit' },
        edit() {
            openHtmlEditor(this.model);
        },
    },
});

/* ---------- Blocks ---------- */
const BTN_CSS = '<style>.ce-btn{display:inline-block;padding:12px 28px;border-radius:999px;background-color:var(--store-primary);color:#fff;font-weight:600;text-decoration:none}</style>';
const WRAP = 'max-width:1200px;margin:0 auto;padding:64px 24px';
const I = {
    section: '<rect x="3" y="5" width="18" height="14" rx="2"/>',
    heading: '<path d="M6 5v14M18 5v14M6 12h12"/>',
    button: '<rect x="3" y="8" width="18" height="8" rx="4"/>',
    hero: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 10h10M9 14h6"/>',
    split: '<rect x="3" y="5" width="8" height="14" rx="1"/><path d="M14 8h7M14 12h7M14 16h4"/>',
    dots: '<circle cx="6" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="18" cy="12" r="2"/>',
    grid: '<rect x="3" y="4" width="7" height="7" rx="1"/><rect x="14" y="4" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    spacer: '<path d="M12 4v16M8 8l4-4 4 4M8 16l4 4 4-4"/>',
    line: '<path d="M3 12h18"/>',
    quote: '<path d="M7 7h4v4H7zM13 7h4v4h-4zM7 11c0 3-1 5-3 6M13 11c0 3-1 5-3 6"/>',
    list: '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M4 6l1 1 2-2M4 12l1 1 2-2M4 18l1 1 2-2"/>',
    faq: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.7M12 17h0"/>',
    star: '<path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9L12 3z"/>',
    number: '<path d="M4 9h16M4 15h16M10 3L8 21M16 3l-2 18"/>',
    cta: '<rect x="3" y="6" width="18" height="12" rx="2"/><path d="M8 12h8"/>',
    gallery: '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/>',
    video: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M10 9l5 3-5 3z"/>',
    map: '<path d="M12 21s-7-6.2-7-11a7 7 0 1 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
    code: '<path d="M8 8l-4 4 4 4M16 8l4 4-4 4M14 5l-4 14"/>',
    table: '<rect x="3" y="4" width="18" height="16" rx="1"/><path d="M3 10h18M3 15h18M9 4v16"/>',
    tag: '<path d="M3 12V4h8l10 10-8 8L3 12z"/><circle cx="7.5" cy="8.5" r="1.5"/>',
    bag: '<path d="M6 7h12l1 13H5L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/>',
    blog: '<path d="M5 4h14v16H5z"/><path d="M8 8h8M8 12h8M8 16h5"/>',
    mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
    menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
    logo: '<circle cx="12" cy="12" r="8"/><path d="M9 12h6"/>',
    search: '<circle cx="11" cy="11" r="6"/><path d="M20 20l-4-4"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h0"/>',
    copy: '<circle cx="12" cy="12" r="9"/><path d="M14.5 9.5a3.5 3.5 0 1 0 0 5"/>',
    bell: '<path d="M6 16V11a6 6 0 1 1 12 0v5l2 2H4l2-2z"/>',
    header: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18"/>',
    footer: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 15h18"/>',
};

const HEADER_HTML = `<div class="ce-header-bar"><div data-ce-widget="menu" data-ce-handle="main-menu" data-ce-layout="horizontal"></div><div data-ce-widget="logo"></div><div data-ce-widget="icons"></div></div>
<style>.ce-header-bar{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:16px;max-width:1280px;margin:0 auto;padding:12px 24px;background-color:var(--store-bg);border-bottom:1px solid rgba(0,0,0,.06)}</style>`;
const FOOTER_HTML = `<div class="ce-footer-grid"><div class="ce-footer-col"><div data-ce-widget="logo"></div><div data-ce-widget="store" data-ce-field="address"></div></div><div class="ce-footer-col"><h3 class="ce-footer-title">Liens</h3><div data-ce-widget="menu" data-ce-handle="footer" data-ce-layout="vertical"></div></div><div class="ce-footer-col"><h3 class="ce-footer-title">Contact</h3><div data-ce-widget="store" data-ce-field="email"></div><div data-ce-widget="store" data-ce-field="phone"></div></div></div><div class="ce-footer-bottom"><div data-ce-widget="copyright"></div></div>
<style>.ce-footer-grid{display:flex;flex-wrap:wrap;gap:40px;max-width:1280px;margin:0 auto;padding:56px 24px;font-size:14px;color:rgba(0,0,0,.7)}.ce-footer-col{flex:1 1 220px;display:flex;flex-direction:column;gap:8px}.ce-footer-title{margin:0 0 4px;font-size:12px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:rgba(0,0,0,.5)}.ce-footer-bottom{border-top:1px solid rgba(0,0,0,.06);padding:20px;text-align:center;font-size:12px;color:rgba(0,0,0,.45)}</style>`;

const blocks = [
    // Mise en page
    ['ce-section', 'Section', 'Mise en page', I.section, `<section class="ce-section"></section><style>.ce-section{min-height:120px;${WRAP}}</style>`],
    ['ce-spacer', 'Espace', 'Mise en page', I.spacer, '<div class="ce-spacer"></div><style>.ce-spacer{height:48px}</style>'],
    ['ce-divider', 'Séparateur', 'Mise en page', I.line, '<hr class="ce-divider"><style>.ce-divider{border:0;border-top:1px solid #e3e3e3;margin:24px auto;max-width:1200px}</style>'],
    // De base
    ['ce-heading', 'Titre', 'De base', I.heading, '<h2 class="ce-heading">Votre titre</h2><style>.ce-heading{margin:0;padding:24px;font-size:32px;font-weight:700;text-align:center}</style>'],
    ['ce-button', 'Bouton', 'De base', I.button, `<a class="ce-btn" href="/collections/all">Découvrir</a>${BTN_CSS}`],
    ['ce-list', 'Liste à puces', 'De base', I.list, '<ul class="ce-list"><li>Livraison partout au Maroc</li><li>Paiement à la livraison</li><li>Retours sous 14 jours</li></ul><style>.ce-list{max-width:640px;margin:0 auto;padding:24px 24px 24px 44px;line-height:2}</style>'],
    ['ce-quote', 'Citation', 'De base', I.quote, '<blockquote class="ce-quote">« Une citation qui inspire vos clients. »</blockquote><style>.ce-quote{max-width:720px;margin:32px auto;padding:8px 24px;border-left:4px solid var(--store-primary);font-size:22px;font-style:italic}</style>'],
    ['ce-table', 'Tableau', 'De base', I.table, '<table class="ce-table"><thead><tr><th>Taille</th><th>Poitrine</th><th>Longueur</th></tr></thead><tbody><tr><td>S</td><td>88 cm</td><td>68 cm</td></tr><tr><td>M</td><td>94 cm</td><td>70 cm</td></tr><tr><td>L</td><td>100 cm</td><td>72 cm</td></tr></tbody></table><style>.ce-table{width:100%;max-width:720px;margin:24px auto;border-collapse:collapse;font-size:15px}.ce-table th,.ce-table td{padding:10px 14px;border-bottom:1px solid #e3e3e3;text-align:left}</style>'],
    ['ce-video', 'Vidéo', 'De base', I.video, { type: 'ce-video' }],
    ['ce-map', 'Carte', 'De base', I.map, { type: 'ce-map', components: iframeTag(mapEmbed('Casablanca, Maroc'), 'Carte') }],
    ['ce-html', 'Code HTML', 'De base', I.code, { type: 'ce-html', components: '<p>Double-cliquez pour modifier le code HTML.</p>' }],
    // Sections
    ['ce-hero', 'Bannière', 'Sections', I.hero,
        `<section class="ce-hero"><div class="ce-hero__inner"><h1 class="ce-hero__title">Titre de la bannière</h1><p class="ce-hero__text">Présentez votre collection ou une offre en quelques mots.</p><a class="ce-btn" href="/collections/all">Découvrir</a></div></section>${BTN_CSS}
        <style>.ce-hero{padding:96px 24px;background-color:#f3f3f3;text-align:center}.ce-hero__inner{max-width:720px;margin:0 auto}.ce-hero__title{margin:0;font-size:44px;line-height:1.1;font-weight:700;letter-spacing:-.02em}.ce-hero__text{margin:16px 0 28px;font-size:18px;color:rgba(0,0,0,.7)}</style>`],
    ['ce-image-text', 'Image avec texte', 'Sections', I.split,
        `<section class="ce-split"><div class="ce-split__media"><img class="ce-split__img" src="" alt=""></div><div class="ce-split__body"><h2 class="ce-split__title">Notre histoire</h2><p>Racontez ce qui rend votre marque unique.</p><a class="ce-btn" href="/pages/a-propos">En savoir plus</a></div></section>${BTN_CSS}
        <style>.ce-split{display:flex;flex-wrap:wrap;align-items:center;gap:48px;${WRAP}}.ce-split__media,.ce-split__body{flex:1 1 320px}.ce-split__img{width:100%;min-height:240px;border-radius:14px;object-fit:cover;background-color:#f1f1f1}.ce-split__title{margin:0 0 12px;font-size:32px;font-weight:700}</style>`],
    ['ce-features', 'Avantages', 'Sections', I.dots,
        `<section class="ce-features"><div class="ce-feature"><h3 class="ce-feature__title">Livraison rapide</h3><p>Partout au Maroc en 24 à 72 h.</p></div><div class="ce-feature"><h3 class="ce-feature__title">Paiement à la livraison</h3><p>Payez en toute confiance.</p></div><div class="ce-feature"><h3 class="ce-feature__title">Retours faciles</h3><p>14 jours pour changer d'avis.</p></div></section>
        <style>.ce-features{display:flex;flex-wrap:wrap;gap:24px;max-width:1200px;margin:0 auto;padding:48px 24px;text-align:center}.ce-feature{flex:1 1 240px;padding:24px;border-radius:14px;background-color:#f7f7f7}.ce-feature__title{margin:0 0 8px;font-size:18px;font-weight:600}</style>`],
    ['ce-gallery', "Galerie d'images", 'Sections', I.gallery,
        `<section class="ce-gallery"><img class="ce-gallery__img" src="" alt=""><img class="ce-gallery__img" src="" alt=""><img class="ce-gallery__img" src="" alt=""><img class="ce-gallery__img" src="" alt=""></section>
        <style>.ce-gallery{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;${WRAP}}.ce-gallery__img{width:100%;aspect-ratio:1;object-fit:cover;border-radius:14px;background-color:#f1f1f1}</style>`],
    ['ce-testimonials', 'Témoignages', 'Sections', I.star,
        `<section class="ce-testimonials"><figure class="ce-testimonial"><blockquote>« Qualité au top, livraison rapide à Casablanca. »</blockquote><figcaption>— Salma, Casablanca</figcaption></figure><figure class="ce-testimonial"><blockquote>« Service client très réactif, je recommande. »</blockquote><figcaption>— Youssef, Rabat</figcaption></figure><figure class="ce-testimonial"><blockquote>« Exactement comme sur les photos. »</blockquote><figcaption>— Imane, Marrakech</figcaption></figure></section>
        <style>.ce-testimonials{display:flex;flex-wrap:wrap;gap:24px;${WRAP}}.ce-testimonial{flex:1 1 260px;margin:0;padding:28px;border:1px solid #ebebeb;border-radius:14px}.ce-testimonial blockquote{margin:0 0 12px;font-size:17px}.ce-testimonial figcaption{font-size:14px;color:rgba(0,0,0,.55)}</style>`],
    ['ce-faq', 'FAQ (accordéon)', 'Sections', I.faq,
        `<section class="ce-faq"><h2 class="ce-faq__title">Questions fréquentes</h2><details class="ce-faq__item"><summary>Quels sont les délais de livraison ?</summary><p>24 à 72 h selon votre ville.</p></details><details class="ce-faq__item"><summary>Puis-je payer à la livraison ?</summary><p>Oui, partout au Maroc.</p></details><details class="ce-faq__item"><summary>Comment faire un retour ?</summary><p>Contactez-nous sous 14 jours.</p></details></section>
        <style>.ce-faq{max-width:760px;margin:0 auto;padding:64px 24px}.ce-faq__title{margin:0 0 24px;font-size:30px;font-weight:700;text-align:center}.ce-faq__item{border-bottom:1px solid #e3e3e3;padding:16px 0}.ce-faq__item summary{cursor:pointer;font-weight:600}.ce-faq__item p{margin:10px 0 0;color:rgba(0,0,0,.65)}</style>`],
    ['ce-stats', 'Chiffres clés', 'Sections', I.number,
        `<section class="ce-stats"><div class="ce-stat"><p class="ce-stat__value">10 000+</p><p>Clients satisfaits</p></div><div class="ce-stat"><p class="ce-stat__value">48 h</p><p>Livraison moyenne</p></div><div class="ce-stat"><p class="ce-stat__value">4,9/5</p><p>Note moyenne</p></div></section>
        <style>.ce-stats{display:flex;flex-wrap:wrap;gap:24px;${WRAP};text-align:center}.ce-stat{flex:1 1 200px}.ce-stat p{margin:0;color:rgba(0,0,0,.6)}.ce-stat .ce-stat__value{font-size:40px;font-weight:700;color:#1a1a1a}</style>`],
    ['ce-cta', "Appel à l'action", 'Sections', I.cta,
        `<section class="ce-cta"><h2 class="ce-cta__title">Prêt à découvrir la collection ?</h2><p>Livraison offerte dès 500 MAD.</p><a class="ce-btn" href="/collections/all">Acheter maintenant</a></section>${BTN_CSS}
        <style>.ce-cta{max-width:1000px;margin:48px auto;padding:56px 24px;border-radius:20px;background-color:#f3f3f3;text-align:center}.ce-cta__title{margin:0 0 8px;font-size:30px;font-weight:700}.ce-cta p{margin:0 0 24px;color:rgba(0,0,0,.65)}</style>`],
    // Boutique (dynamique)
    ['w-products', 'Produits', 'Boutique (dynamique)', I.tag, widgetBlock('products')],
    ['w-product', 'Produit', 'Boutique (dynamique)', I.bag, widgetBlock('product')],
    ['w-loop-grid', 'Grille de boucle', 'Boutique (dynamique)', '<rect x="3" y="3" width="7" height="8" rx="1.5"/><rect x="14" y="3" width="7" height="8" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>', widgetBlock('loop')],
    ['w-loop-carousel', 'Carrousel de boucle', 'Boutique (dynamique)', '<rect x="6" y="5" width="12" height="14" rx="1.5"/><path d="M2 8v8M22 8v8"/><circle cx="10" cy="22" r=".6"/><circle cx="12" cy="22" r=".6"/><circle cx="14" cy="22" r=".6"/>', { type: 'ce-widget', attributes: { 'data-ce-widget': 'loop', ...LOOP_DEFAULTS, 'data-ce-layout': 'carousel', 'data-ce-limit': '10' } }],
    ['w-collections', 'Liste de collections', 'Boutique (dynamique)', I.grid, widgetBlock('collections')],
    ['w-posts', 'Articles de blog', 'Boutique (dynamique)', I.blog, widgetBlock('posts')],
    ['w-newsletter', 'Newsletter', 'Boutique (dynamique)', I.mail, widgetBlock('newsletter')],
    // En-tête et pied de page
    ['w-header', 'En-tête complet', 'En-tête et pied de page', I.header, HEADER_HTML],
    ['w-footer', 'Pied de page complet', 'En-tête et pied de page', I.footer, FOOTER_HTML],
    ['w-menu', 'Menu', 'En-tête et pied de page', I.menu, widgetBlock('menu')],
    ['w-logo', 'Logo', 'En-tête et pied de page', I.logo, widgetBlock('logo')],
    ['w-icons', 'Recherche, compte, panier', 'En-tête et pied de page', I.bag, widgetBlock('icons')],
    ['w-search', 'Barre de recherche', 'En-tête et pied de page', I.search, widgetBlock('search')],
    ['w-store', 'Infos boutique', 'En-tête et pied de page', I.info, widgetBlock('store')],
    ['w-copyright', 'Copyright', 'En-tête et pied de page', I.copy, widgetBlock('copyright')],
    ['w-announcement', "Barre d'annonce", 'En-tête et pied de page', I.bell, widgetBlock('announcement')],
    ['w-megamenu', 'Méga menu', 'En-tête et pied de page', '<path d="M3 5h18M3 9h18"/><rect x="3" y="12" width="18" height="8" rx="1.5"/><path d="M7 15h4M7 17.5h3M14 15h4"/>', widgetBlock('megamenu')],
    ['w-megamenu-drawer', 'Menu mobile', 'En-tête et pied de page', '<path d="M4 7h16M4 12h16M4 17h16"/>', { type: 'ce-widget', attributes: { 'data-ce-widget': 'megamenu', 'data-ce-handle': 'main-menu', 'data-ce-layout': 'drawer' } }],
    ['b-topbar', 'Barre du haut', 'En-tête et pied de page', '<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M3 13h18M3 17h12"/>', '<div class="ce-hdr__top" style="background-color:var(--store-primary);color:#fff;text-align:center;font-size:13px"><p class="ce-hdr__top-text" style="margin:0;padding:9px 16px">Livraison offerte dès 500 MAD</p></div>'],
];

const isCard = cfg.kind === 'card';
const isLayout = ['product', 'collection'].includes(cfg.kind);
blocks.filter(([id]) => !(isCard && id.startsWith('w-loop'))).forEach(([id, label, category, media, content]) => editor.Blocks.add(id, { label, category, media: icon(media), content }));
// Card template: dynamic data first (titre, image, prix…).
const bindIcon = '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 9h6M7 13h10M7 17h4"/><circle cx="17" cy="9" r="1.5"/>';
if (isCard) CARD_BLOCKS.forEach(([id, label, category, content]) => editor.Blocks.add(id, { label, category, media: icon(bindIcon), content }));
if (isLayout) LAYOUT_BLOCKS.forEach(([id, label, category, content]) => editor.Blocks.add(id, { label, category, media: icon(bindIcon), content }));

// Video / map embeds share one style.
const EMBED_CSS = '.ce-video,.ce-map{max-width:1000px;margin:24px auto;padding:0 24px}.ce-video iframe{width:100%;aspect-ratio:16/9;border:0;border-radius:14px}.ce-map iframe{width:100%;height:400px;border:0;border-radius:14px}';

/* ---------- Custom code (CSS for everyone, JS for the owner) ---------- */
let customCss = cfg.customCss || '';
let customJs = cfg.customJs || '';

function applyCustomCss() {
    const doc = editor.Canvas.getDocument();
    if (!doc) return;
    let el = doc.getElementById('pb-custom-css');
    if (!el) {
        el = doc.createElement('style');
        el.id = 'pb-custom-css';
        doc.head.appendChild(el);
    }
    el.textContent = customCss;
}

function openCode() {
    const box = document.createElement('div');
    box.className = 'pb-modal';
    box.innerHTML = `
        <label class="pb-label">CSS personnalisé<textarea name="css" class="pb-code" spellcheck="false" rows="9" placeholder=".mon-bloc { color: #1a1a1a; }"></textarea></label>
        <label class="pb-label">JavaScript personnalisé
            <textarea name="js" class="pb-code" spellcheck="false" rows="7" placeholder="console.log('Bonjour');" ${cfg.canEditJs ? '' : 'disabled'}></textarea>
        </label>
        <p class="pb-muted">${cfg.canEditJs
            ? 'Le JavaScript est exécuté sur la boutique pour tous les visiteurs. Ajoutez uniquement du code de confiance.'
            : 'Seul le propriétaire de la boutique peut modifier le JavaScript.'} Il n'est pas exécuté dans l'éditeur.</p>
        <div class="pb-actions"><button type="button" class="pb-btn pb-btn--primary">Appliquer</button></div>`;
    box.querySelector('[name=css]').value = customCss;
    box.querySelector('[name=js]').value = customJs;
    box.querySelector('button').addEventListener('click', () => {
        customCss = box.querySelector('[name=css]').value;
        if (cfg.canEditJs) customJs = box.querySelector('[name=js]').value;
        applyCustomCss();
        dirty = true;
        editor.Modal.close();
        toast('Code appliqué — pensez à enregistrer');
    });
    editor.Modal.open({ title: 'Code personnalisé', content: box });
}

/* ---------- Templates ---------- */
// A project written by hand (or imported) may carry its CSS only as a string.
const hasStyles = (project) => Array.isArray(project?.styles) ? project.styles.length > 0 : Boolean(project?.styles);
function loadProject(project, css) {
    editor.loadProjectData(project);
    if (!hasStyles(project) && css) editor.Css.addRules(css);
}

function insertHtml(html, css) {
    if (css) editor.Css.addRules(css);
    editor.addComponents(html || '');
}

function addTemplateBlock(t) {
    if (t.kind === 'page') return;
    editor.Blocks.add(`tpl-${t.id}`, {
        label: t.name,
        category: 'Modèles',
        media: icon(t.kind === 'header' ? I.header : t.kind === 'footer' ? I.footer : '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18"/>'),
        content: `${t.html}<style>${t.css}</style>`,
    });
}
cfg.templates.forEach(addTemplateBlock);

function applyTemplate(t) {
    if (t.kind !== 'page') {
        insertHtml(t.html, t.css);
        toast('Section insérée');
    } else {
        if (!confirm('Remplacer le contenu par ce modèle ?')) return;
        if (t.project?.pages) {
            loadProject(t.project, t.css);
        } else {
            editor.setComponents(t.html || '');
            editor.setStyle(t.css || '');
        }
        toast('Modèle appliqué');
    }
    editor.Modal.close();
}

const KIND_LABELS = { page: 'Pages entières', section: 'Sections', header: 'En-têtes', footer: 'Pieds de page' };

function openTemplates() {
    const box = document.createElement('div');
    box.className = 'pb-modal';
    box.innerHTML = Object.entries(KIND_LABELS).map(([kind, title]) => {
        const items = cfg.templates.filter((t) => t.kind === kind);
        if (!items.length && kind !== 'page' && kind !== 'section') return '';
        const action = kind === 'page' ? 'Appliquer' : 'Insérer';
        return `<h3 class="pb-modal__h">${title}</h3>` + (items.length
            ? `<ul class="pb-list">${items.map((t) => `<li><span>${esc(t.name)}</span><button type="button" class="pb-btn" data-tpl="${t.id}">${action}</button></li>`).join('')}</ul>`
            : '<p class="pb-muted">Aucun modèle pour le moment.</p>');
    }).join('') + '<p class="pb-muted">Gérez, importez et exportez vos modèles dans Boutique en ligne › Modèles.</p>';
    box.addEventListener('click', (e) => {
        const id = e.target.closest('[data-tpl]')?.dataset.tpl;
        const t = cfg.templates.find((x) => String(x.id) === id);
        if (t) applyTemplate(t);
    });
    editor.Modal.open({ title: 'Modèles', content: box });
}

function openSaveTemplate() {
    const selected = editor.getSelected();
    const box = document.createElement('form');
    box.className = 'pb-modal';
    box.innerHTML = `
        <label class="pb-label">Nom du modèle<input name="name" maxlength="120" required class="pb-input" placeholder="Ex. : Page d'accueil été"></label>
        <fieldset class="pb-fieldset"><legend class="pb-label">Enregistrer</legend>
            <label class="pb-radio"><input type="radio" name="kind" value="page" checked> Tout le contenu (page)</label>
            <label class="pb-radio"><input type="radio" name="kind" value="section" ${selected ? '' : 'disabled'}> L'élément sélectionné (section)${selected ? '' : ' — sélectionnez d’abord un élément'}</label>
            <label class="pb-radio"><input type="radio" name="kind" value="header"> Tout le contenu comme en-tête</label>
            <label class="pb-radio"><input type="radio" name="kind" value="footer"> Tout le contenu comme pied de page</label>
        </fieldset>
        <div class="pb-actions"><button type="submit" class="pb-btn pb-btn--primary">Enregistrer le modèle</button></div>`;
    box.addEventListener('submit', async (e) => {
        e.preventDefault();
        const form = new FormData(box);
        const kind = form.get('kind');
        const payload = { name: form.get('name'), kind };
        if (kind === 'section' && selected) {
            payload.html = selected.toHTML();
            payload.css = editor.getCss({ component: selected });
        } else {
            payload.project = editor.getProjectData();
            payload.html = editor.getWrapper().getInnerHTML();
            payload.css = editor.getCss();
        }
        try {
            const data = await send(cfg.templateUrl, 'POST', payload);
            cfg.templates.unshift(data.template);
            addTemplateBlock(data.template);
            editor.Modal.close();
            toast(data.message);
        } catch (err) {
            toast(err.message, true);
        }
    });
    // Wrapped: the modal treats a bare <form> as the list of its fields.
    const wrap = document.createElement('div');
    wrap.appendChild(box);
    editor.Modal.open({ title: 'Enregistrer comme modèle', content: wrap });
    box.querySelector('input[name=name]').focus();
}

/* ---------- Import (page, section, header, footer JSON) ---------- */
const importInput = document.getElementById('pb-import-file');
importInput.addEventListener('change', async () => {
    const file = importInput.files[0];
    importInput.value = '';
    if (!file) return;
    if (file.size > 3_000_000) {
        toast('Fichier trop volumineux (3 Mo max).', true);
        return;
    }
    try {
        const data = await send(cfg.importUrl, 'POST', { json: await file.text() });
        if (data.kind === 'page' && confirm(`Remplacer tout le contenu par « ${data.name} » ?\nAnnuler = l'insérer à la fin.`)) {
            loadProject(data.project, data.css);
            customCss = data.custom_css || '';
            if (cfg.canEditJs && data.custom_js) customJs = data.custom_js;
        } else {
            insertHtml(data.html, data.css);
            if (data.custom_css) customCss = `${customCss}\n${data.custom_css}`.trim();
            if (cfg.canEditJs && data.custom_js) customJs = `${customJs}\n${data.custom_js}`.trim();
        }
        applyCustomCss();
        dirty = true;
        toast(`« ${data.name} » importé — pensez à enregistrer`);
    } catch (err) {
        toast(err.message, true);
    }
});

/* ---------- Save ---------- */
let dirty = false;
let saving = false;
const saveBtn = document.querySelector('[data-action="save"]');

async function save() {
    if (saving) return;
    saving = true;
    saveBtn.disabled = true;
    saveBtn.textContent = 'Enregistrement…';
    try {
        const payload = {
            project: editor.getProjectData(),
            html: editor.getWrapper().getInnerHTML(),
            css: editor.getCss(),
            custom_css: customCss,
        };
        if (cfg.canEditJs) payload.custom_js = customJs;
        const data = await send(cfg.saveUrl, 'PUT', payload);
        dirty = false;
        toast(data.message);
    } catch (err) {
        toast(err.message, true);
    } finally {
        saving = false;
        saveBtn.disabled = false;
        saveBtn.textContent = 'Enregistrer';
    }
}

/* ---------- Rename (page title / template name) from the top bar ---------- */
(() => {
    const box = document.getElementById('pb-name');
    if (!box || !cfg.renameUrl) return;
    const button = box.querySelector('[data-rename]');
    const label = box.querySelector('[data-name]');
    const input = box.querySelector('[data-name-input]');
    let busy = false;

    const close = () => {
        input.hidden = true;
        button.hidden = false;
    };
    button.addEventListener('click', () => {
        input.value = label.textContent.trim();
        button.hidden = true;
        input.hidden = false;
        input.focus();
        input.select();
    });
    const commit = async () => {
        const name = input.value.trim();
        if (busy || input.hidden) return;
        if (!name || name === label.textContent.trim()) return close();
        busy = true;
        try {
            const data = await send(cfg.renameUrl, 'PATCH', { name });
            label.textContent = data.name;
            button.setAttribute('aria-label', `Renommer : ${data.name}`);
            document.title = `Constructeur — ${data.name}`;
            toast(data.message);
            close();
        } catch (e) {
            toast(e.message, true);
            input.focus();
        } finally {
            busy = false;
        }
    };
    input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') commit();
        if (e.key === 'Escape') close();
    });
    input.addEventListener('blur', commit);
})();

/* ---------- Toolbar ---------- */
document.querySelectorAll('[data-device]').forEach((btn) => btn.addEventListener('click', () => {
    editor.setDevice(btn.dataset.device);
    document.querySelectorAll('[data-device]').forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
}));

const actions = {
    undo: () => editor.UndoManager.undo(),
    redo: () => editor.UndoManager.redo(),
    code: openCode,
    templates: openTemplates,
    'save-template': openSaveTemplate,
    import: () => importInput.click(),
    save,
};
document.querySelectorAll('[data-action]').forEach((btn) => btn.addEventListener('click', () => {
    document.getElementById('pb-more')?.removeAttribute('open');
    actions[btn.dataset.action]?.();
}));
document.addEventListener('click', (e) => {
    if (!e.target.closest('#pb-more')) document.getElementById('pb-more')?.removeAttribute('open');
});

document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
        e.preventDefault();
        save();
    }
});
window.addEventListener('beforeunload', (e) => {
    if (dirty) e.preventDefault();
});

editor.on('load', () => {
    // Store variables (colours, fonts) inside the canvas, like the storefront layout.
    const doc = editor.Canvas.getDocument();
    const style = doc.createElement('style');
    style.textContent = cfg.canvasCss;
    doc.head.appendChild(style);

    // Templates created from HTML only (new header / footer) carry their CSS separately.
    if (!hasStyles(cfg.project) && cfg.css) editor.Css.addRules(cfg.css);
    if (!editor.Css.getRule('.ce-video')) editor.Css.addRules(EMBED_CSS);
    editor.Css.addRules(BG_CSS); // unused rules are dropped on save: always re-add them
    applyCustomCss();

    // A saved project carries its own (often empty) asset list: always offer the media library.
    editor.Assets.add(cfg.assets);

    editor.Panels.getButton('views', 'open-blocks')?.set('active', true);
    if (isCard) {
        // A card is edited at the width it has in a grid.
        const cardStyle = doc.createElement('style');
        cardStyle.textContent = 'body{max-width:340px;margin:40px auto!important;background:#fff}.pb-bound{outline:1px dashed rgba(0,91,211,.45);outline-offset:2px}.ce-card__cover{pointer-events:none}';
        doc.head.appendChild(cardStyle);
        editor.Blocks.getCategories().forEach((cat) => cat.set('open', cat.get('id') === 'Données dynamiques'));
    }
    if (isLayout) {
        const layoutStyle = doc.createElement('style');
        layoutStyle.textContent = '.pb-bound{outline:1px dashed rgba(0,91,211,.45);outline-offset:2px}';
        doc.head.appendChild(layoutStyle);
        editor.Blocks.getCategories().forEach((cat) => cat.set('open', cat.get('id') === 'Données dynamiques'));
    }
    editor.on('update', () => (dirty = true));
});

window.pageBuilder = editor;
