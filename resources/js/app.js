
/*
 * Calendriers de l'admin (français, semaine du lundi).
 * datePicker: une date `Y-m-d` (x-modelable="value").  dateRange: période du / au.
 */
const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const MONTHS_SHORT = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

const pad = (n) => String(n).padStart(2, '0');
const toIso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const parseIso = (s) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s || '');
    return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null;
};
const formatIso = (s) => {
    const d = parseIso(s);
    return d ? `${d.getDate()} ${MONTHS_SHORT[d.getMonth()]} ${d.getFullYear()}` : '';
};

function calendarBase({ min = null, max = null } = {}) {
    const now = new Date();
    return {
        min,
        max,
        year: now.getFullYear(),
        month: now.getMonth(),
        today: toIso(now),
        weekdays: ['L', 'M', 'M', 'J', 'V', 'S', 'D'],
        monthTitle() {
            return `${MONTHS[this.month]} ${this.year}`;
        },
        days() {
            const offset = (new Date(this.year, this.month, 1).getDay() + 6) % 7;
            const inMonth = new Date(this.year, this.month + 1, 0).getDate();
            const count = Math.ceil((offset + inMonth) / 7) * 7;
            return Array.from({ length: count }, (_, i) => {
                const d = new Date(this.year, this.month, 1 - offset + i);
                return { iso: toIso(d), day: d.getDate(), outside: d.getMonth() !== this.month };
            });
        },
        shift(step) {
            const d = new Date(this.year, this.month + step, 1);
            this.year = d.getFullYear();
            this.month = d.getMonth();
        },
        show(iso) {
            const d = parseIso(iso) || new Date();
            this.year = d.getFullYear();
            this.month = d.getMonth();
        },
        isDisabled(iso) {
            return (this.min && iso < this.min) || (this.max && iso > this.max);
        },
        format: formatIso,
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('datePicker', (options = {}) => ({
        ...calendarBase(options),
        value: '',
        open: false,
        pos: '',
        label() {
            return formatIso(this.value);
        },
        toggle() {
            this.open ? this.close() : this.openAt();
        },
        openAt() {
            this.show(this.value);
            this.open = true;
            this.place();
        },
        close() {
            this.open = false;
        },
        // Fixed position so the calendar is never clipped by a card or a modal.
        place() {
            if (!this.open) return;
            const r = this.$refs.trigger.getBoundingClientRect();
            const width = 288;
            const height = 340;
            const left = Math.max(8, Math.min(r.left, window.innerWidth - width - 8));
            const top = r.bottom + height + 8 > window.innerHeight && r.top > height ? r.top - height - 4 : r.bottom + 4;
            this.pos = `top:${top}px;left:${left}px;width:${width}px`;
        },
        pick(iso) {
            if (this.isDisabled(iso)) return;
            this.value = iso;
            this.close();
            this.$refs.trigger.focus();
        },
        clear() {
            this.value = '';
            this.close();
        },
        pickToday() {
            this.pick(this.today);
        },
    }));

    window.Alpine.data('dateRange', ({ from = '', to = '', ...options } = {}) => ({
        ...calendarBase(options),
        from,
        to,
        hover: '',
        init() {
            this.show(this.to || this.from);
        },
        pick(iso) {
            if (this.isDisabled(iso)) return;
            if (!this.from || this.to) {
                this.from = iso;
                this.to = '';
            } else if (iso < this.from) {
                this.from = iso;
            } else {
                this.to = iso;
            }
        },
        end() {
            return this.to || (this.from && this.hover >= this.from ? this.hover : '');
        },
        isEdge(iso) {
            return iso === this.from || iso === this.end();
        },
        inRange(iso) {
            const end = this.end();
            return this.from && end && iso > this.from && iso < end;
        },
        ready() {
            return Boolean(this.from);
        },
    }));
});

/*
 * Copier dans le presse-papiers. navigator.clipboard n'existe qu'en HTTPS (ou localhost) :
 * sinon (http://boutique.test, adresse IP du réseau…) on passe par une zone de texte cachée.
 * Alpine : x-on:click="$copy(texte)" (toast « Copié »), ou copied = await $copy(texte).
 */
window.copyText = async (text) => {
    text = String(text ?? '');
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
            return true;
        }
    } catch (e) {
        // falls back below
    }
    const area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.style.cssText = 'position:fixed;top:0;left:0;opacity:0;pointer-events:none';
    document.body.appendChild(area);
    area.select();
    area.setSelectionRange(0, text.length);
    let ok = false;
    try {
        ok = document.execCommand('copy');
    } catch (e) {
        ok = false;
    }
    area.remove();
    return ok;
};

document.addEventListener('alpine:init', () => {
    window.Alpine.magic('copy', () => async (text, message = 'Copié') => {
        const ok = await window.copyText(text);
        window.dispatchEvent(new CustomEvent('toast', {
            detail: ok ? { message } : { message: 'Copie impossible : sélectionnez le texte puis Ctrl+C', tone: 'critical' },
        }));
        return ok;
    });
});

/*
 * Score SEO en direct (carte « Référencement (SEO) »). Mêmes règles que App\Support\Seo\SeoScore :
 * titre 20, méta-description 20, contenu 20, mots du titre dans le contenu 15, image 15, URL 10.
 * Lit les champs Livewire ($wire) pendant la saisie, sans requête.
 */
const seoText = (html) => {
    const cleaned = String(html || '')
        .replace(/<(script|style)\b[^>]*>[\s\S]*?<\/\1>/gi, ' ')
        .replace(/</g, ' <')
        .replace(/<[^>]*>/g, ' ');
    const area = document.createElement('textarea');
    area.innerHTML = cleaned;
    return area.value.replace(/\s+/g, ' ').trim();
};
const seoWords = (text) => String(text || '').toLowerCase().split(/[^\p{L}\p{N}]+/u).filter(Boolean);

export function seoAnalyze({ title = '', seoTitle = '', seoDescription = '', content = '', slug = '', hasImage = false }) {
    const checks = [];
    const add = (key, points, max, message) => checks.push({ key, points, max, message, status: points >= max ? 'good' : (points > 0 ? 'warning' : 'critical') });

    const t = String(seoTitle || title || '').trim();
    const d = String(seoDescription || '').trim();
    const text = seoText(content);
    const words = text === '' ? 0 : seoWords(text).length;
    const s = String(slug || '');

    let n = [...t].length;
    if (n === 0) add('title', 0, 20, 'Ajoutez un titre.');
    else if (n < 30) add('title', 10, 20, `Titre court (${n} caractères) : visez 30 à 60.`);
    else if (n > 60) add('title', 10, 20, `Titre long (${n} caractères) : Google le coupe après 60 environ.`);
    else add('title', 20, 20, `Titre de bonne longueur (${n} caractères).`);

    n = [...d].length;
    if (n === 0 && words > 0) add('description', 5, 20, 'Pas de méta-description : Google prendra un extrait du texte. Écrivez-en une (70 à 160 caractères).');
    else if (n === 0) add('description', 0, 20, 'Ajoutez une méta-description (70 à 160 caractères).');
    else if (n < 70) add('description', 10, 20, `Méta-description courte (${n} caractères) : visez 70 à 160.`);
    else if (n > 160) add('description', 10, 20, `Méta-description longue (${n} caractères) : Google la coupe après 160 environ.`);
    else add('description', 20, 20, `Méta-description de bonne longueur (${n} caractères).`);

    if (words >= 100) add('content', 20, 20, `Contenu suffisant (${words} mots).`);
    else if (words >= 30) add('content', 10, 20, `Contenu court (${words} mots) : visez au moins 100 mots.`);
    else add('content', 0, 20, `Contenu trop court (${words} mots) : décrivez davantage (100 mots ou plus).`);

    const keywords = [...new Set(seoWords(t).filter((w) => [...w].length >= 4))];
    if (keywords.length === 0) {
        add('keyword', 15, 15, 'Mots du titre : rien à vérifier.');
    } else {
        const haystack = new Set(seoWords(`${text} ${d}`));
        const found = keywords.filter((w) => haystack.has(w)).length;
        if (found / keywords.length >= 0.5) add('keyword', 15, 15, 'Les mots du titre se retrouvent dans le contenu.');
        else if (found > 0) add('keyword', 7, 15, 'Peu de mots du titre dans le contenu : reprenez-les dans le texte.');
        else add('keyword', 0, 15, 'Les mots du titre n\'apparaissent pas dans le contenu.');
    }

    if (hasImage) add('image', 15, 15, 'Image de partage présente.');
    else add('image', 0, 15, 'Ajoutez une image : elle s\'affiche dans Google Images et lors des partages.');

    if (s === '') add('slug', 0, 10, 'Ajoutez un identifiant d\'URL.');
    else if ([...s].length > 60) add('slug', 5, 10, 'URL longue : raccourcissez l\'identifiant (60 caractères max).');
    else if (!/^[a-z0-9]+(-[a-z0-9]+)*$/.test(s)) add('slug', 5, 10, 'URL avec des caractères à éviter : minuscules, chiffres et tirets.');
    else add('slug', 10, 10, 'URL courte et lisible.');

    return { score: checks.reduce((sum, c) => sum + c.points, 0), checks };
}
window.seoAnalyze = seoAnalyze;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('seoScore', ({ titleField = 'title', contentFields = ['description'], autoImage = false } = {}) => ({
        titleField,
        get analysis() {
            const w = this.$wire;
            return seoAnalyze({
                title: w[titleField],
                seoTitle: w.seoTitle,
                seoDescription: w.seoDescription,
                content: contentFields.map((f) => w[f] || '').join(' '),
                slug: w.slug,
                hasImage: Boolean(w.seoImagePath || w.seoImageUpload || autoImage),
            });
        },
        get score() {
            return this.analysis.score;
        },
        get checks() {
            return this.analysis.checks;
        },
        excerpt() {
            const text = seoText(contentFields.map((f) => this.$wire[f] || '').join(' '));
            return text.length > 160 ? `${text.slice(0, 157)}…` : text;
        },
    }));
});
