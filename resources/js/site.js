// Storefront only (admin pages get Alpine from Livewire).
import Alpine from 'alpinejs';

window.Alpine = Alpine;

/* Carrousel de boucle (constructeur de pages): arrows, dots, autoplay on a scroll-snap track. */
function initCarousel(root) {
    const track = root.querySelector('.ce-loop__track');
    const items = [...track.children];
    const prev = root.querySelector('[data-ce-prev]');
    const next = root.querySelector('[data-ce-next]');
    const dots = root.querySelector('[data-ce-dots]');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const step = () => (items[1] ? items[1].offsetLeft - items[0].offsetLeft : track.clientWidth);
    const perView = () => Math.max(1, Math.round(track.clientWidth / step()));
    const pages = () => Math.max(1, Math.ceil((items.length - perView()) / perView()) + 1);
    const atEnd = () => track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
    const go = (dir) => track.scrollBy({ left: dir * step() * perView() });

    const update = () => {
        if (prev) prev.disabled = track.scrollLeft <= 4;
        if (next) next.disabled = atEnd();
        if (!dots) return;
        const count = pages();
        if (dots.children.length !== count) {
            dots.innerHTML = '';
            for (let i = 0; i < count; i++) {
                const b = document.createElement('button');
                b.type = 'button';
                b.setAttribute('aria-label', `Aller à la page ${i + 1}`);
                b.addEventListener('click', () => track.scrollTo({ left: i * step() * perView() }));
                dots.appendChild(b);
            }
        }
        const current = atEnd() ? count - 1 : Math.round(track.scrollLeft / (step() * perView()));
        [...dots.children].forEach((b, i) => b.setAttribute('aria-current', String(i === current)));
    };

    prev?.addEventListener('click', () => go(-1));
    next?.addEventListener('click', () => go(1));
    track.addEventListener('scroll', update, { passive: true });
    // Sizes are only known once the stylesheet and images are in: watch the track itself.
    new ResizeObserver(update).observe(track);
    window.addEventListener('load', update);
    update();

    const delay = Number(root.dataset.ceAutoplay || 0);
    if (delay && !reduced) {
        let paused = false;
        ['mouseenter', 'focusin', 'touchstart'].forEach((e) => root.addEventListener(e, () => (paused = true), { passive: true }));
        ['mouseleave', 'focusout'].forEach((e) => root.addEventListener(e, () => (paused = false)));
        setInterval(() => {
            if (paused || document.hidden) return;
            atEnd() ? track.scrollTo({ left: 0 }) : go(1);
        }, delay);
    }
}

/* Méga menu (barre): hover intent on desktop, tap to open on touch, Escape / X to close. */
Alpine.data('ceMegaMenu', () => ({
    open: null,
    timer: null,
    init() {
        // A transparent header turns solid while a panel is open (touch screens have no hover).
        this.$watch('open', (value) => this.$root.closest('.ce-header')?.classList.toggle('has-menu-open', value !== null));
    },
    hover(i) {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => (this.open = i), this.open === null ? 120 : 0);
    },
    leave() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => (this.open = null), 200);
    },
    tap(i, event) {
        // First tap opens the panel (touch screens); a second one follows the link.
        if (this.open !== i) {
            event.preventDefault();
            clearTimeout(this.timer);
            this.open = i;
        }
    },
    close() {
        clearTimeout(this.timer);
        this.open = null;
    },
}));

/* En-tête du constructeur: options on the template root (data-ce-sticky / -transparent / -topbar-hide). */
function initHeader(header) {
    const options = header.querySelector('[data-ce-sticky], [data-ce-transparent], [data-ce-topbar-hide]');
    if (!options) return;
    const mode = options.dataset.ceTransparent || 'none';
    header.classList.toggle('is-sticky', options.dataset.ceSticky === 'true');
    header.classList.toggle('is-transparent', mode === 'all' || (mode === 'home' && document.body.dataset.page === 'home'));
    header.classList.toggle('hides-topbar', options.dataset.ceTopbarHide === 'true');
    const onScroll = () => header.classList.toggle('is-scrolled', window.scrollY > 10);
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.ce-header').forEach(initHeader);
    document.querySelectorAll('[data-ce-carousel]').forEach(initCarousel);
    Alpine.start();
});
