/*
 * P3 1.7.0 : écran de l'éditeur de thème. L'état ne contient que les différences avec le thème ;
 * le serveur revérifie tout à l'enregistrement et à la publication.
 */
(() => {
    'use strict';
    const host = document.getElementById('theme-editor');
    if (!host) return;
    const state = JSON.parse(host.dataset.state);
    const themeId = state.theme.id;
    const themeName = host.dataset.themeName || state.theme.name;
    const schema = state.schema;
    const lang = state.lang === 'en' ? 1 : 0;
    const T = (fr, en) => (lang ? en : fr);
    const L = (entry, fallback) => (entry && (lang ? entry.label_en : entry.label_fr)) || fallback;

    const PARTS = { header: T('En-tête', 'Header'), menu: T('Menu', 'Menu'), hero: T('Grande image', 'Large picture'), lists: T('Listes d’articles', 'Article lists'), rubrics: T('Rubriques', 'Sections'), article: T('Article', 'Article'), footer: T('Pied de page', 'Footer') };
    const GROUPS = { colors: T('Couleurs', 'Colours'), type: T('Polices', 'Fonts'), shape: T('Formes et espacement', 'Shapes and spacing') };
    const OPTIONS = {
        'density:s': T('Serré', 'Tight'), 'density:n': T('Normal', 'Normal'), 'density:l': T('Aéré', 'Airy'),
        'head-h:s': T('Basse', 'Low'), 'head-h:n': T('Normale', 'Normal'), 'head-h:l': T('Haute', 'Tall'),
        'hero-height:s': T('Basse', 'Low'), 'hero-height:n': T('Normale', 'Normal'), 'hero-height:l': T('Haute', 'Tall'),
        'head-layout:left': T('Nom à gauche', 'Name left'), 'head-layout:center': T('Nom au centre', 'Name centred'), 'head-layout:right': T('Nom à droite', 'Name right'),
        'menu-align:left': T('À gauche', 'Left'), 'menu-align:center': T('Au centre', 'Centred'), 'menu-align:right': T('À droite', 'Right'),
        'menu-style:plain': T('Simple', 'Plain'), 'menu-style:line': T('Souligné', 'Underlined'), 'menu-style:pill': T('Pastilles', 'Pills'), 'menu-style:caps': T('Capitales', 'Capitals'),
        'menu-pos:below': T('Sous l’en-tête', 'Below header'), 'menu-pos:above': T('Au-dessus', 'Above'),
        'hero-align:left': T('Gauche', 'Left'), 'hero-align:center': T('Centre', 'Centre'),
        'foot-layout:cols': T('Colonnes', 'Columns'), 'foot-layout:center': T('Centré', 'Centred'),
        'ratio:auto': T('Selon le thème', 'As in theme'), 'ratio:16-9': T('Large', 'Wide'), 'ratio:3-2': T('Photo', 'Photo'), 'ratio:1-1': T('Carré', 'Square'), 'ratio:4-5': T('Portrait', 'Portrait'),
        'rub-cols:auto': T('Selon le thème', 'As in theme'),
    };
    const P3_LABELS = {
        ui_menu: T('Bouton du menu sur téléphone', 'Menu button on phones'),
        ui_skip_content: T('Lien « Aller au contenu » (clavier)', '"Skip to content" link (keyboard)'),
        ui_home: T('Mot « Accueil »', 'The word "Home"'),
        search_placeholder_short: T('Invite du champ de recherche', 'Search field prompt'),
        articles_byline_published: T('« Publié le » sous le titre d’un article', '"Published on" under an article title'),
        home_all: T('Lien vers la catégorie, sur l’accueil', 'Category link on the home page'),
    };
    const ORIGINS = {
        home: ['Admin-home.html', T('Composer l’accueil', 'Compose the home page'), T('Le texte, les images et l’ordre de ces zones se changent dans « Composer l’accueil ».', 'The text, pictures and order of these areas are set in "Compose the home page".'), '0,120,60'],
        identity: ['Admin-config.html', T('Identité du site', 'Site identity'), T('Le nom du site vient de l’identité du site.', 'The site name comes from the site identity.'), '0,120,140'],
        menu: ['Admin-menu.html', T('Menu du site', 'Site menu'), T('Les entrées du menu se gèrent dans « Menu ».', 'Menu entries are managed in "Menu".'), '190,90,0'],
        footmenu: ['Admin-footer.html', T('Pied de page', 'Footer'), T('Les colonnes de liens se remplissent dans « Pied de page ».', 'The link columns are filled in "Footer".'), '190,90,0'],
        content: ['Admin-articles.html', T('Vos articles', 'Your articles'), T('Ces mots appartiennent aux articles.', 'These words belong to your articles.'), '0,120,60'],
    };
    const PALETTES = [
        [T('Origine', 'Original'), null],
        [T('Encre', 'Ink'), '#1c2540', '#ffffff', '#f7f8fb', '#e7eaf3', '#1c2233', '#565f78', '#2f4fb5', '#c93f2b', '#2f4fb5'],
        [T('Forêt', 'Forest'), '#17352b', '#ffffff', '#fbfaf4', '#e7ecdf', '#1f2a24', '#56645b', '#226046', '#226046', '#17352b'],
        [T('Terre cuite', 'Terracotta'), '#8d3a1f', '#ffffff', '#fffaf5', '#f7e4d6', '#33211a', '#70574c', '#9c3f20', '#1f4a4f', '#1f4a4f'],
        [T('Craie', 'Chalk'), '#ffffff', '#16181d', '#ffffff', '#f1f1f1', '#16181d', '#5a5e68', '#b3261e', '#16181d', '#16181d'],
    ];
    const paletteValues = (p) => {
        const [, head, headInk, page, soft, ink, muted, brand, btn, band] = p;
        return { 'head-bg': head, 'head-ink': headInk, 'menu-bg': head, 'menu-ink': headInk, 'menu-on': head === '#ffffff' ? brand : '#ffd08a',
            'foot-bg': head, 'foot-ink': headInk, 'page-bg': page, soft, ink, muted, brand, btn, 'btn-ink': '#ffffff', band, 'band-ink': '#ffffff' };
    };

    const clone = (v) => JSON.parse(JSON.stringify(v));
    let values = { settings: Object.assign({}, state.values.settings), texts: Object.assign({}, state.values.texts) };
    const published = { settings: state.published.settings, texts: state.published.texts };
    const history = [[], []];
    let lastTag = ['', 0];
    let keep = [];
    let tab = 'zone';
    let zone = '';
    let device = window.innerWidth < 700 ? 'phone' : 'desktop';
    let previewPage = './';
    let pages = { rubric: '', article: '' };
    let before = false;
    let origins = false;
    let agentReady = false;
    let scrollY = 0;
    let restoreScroll = null;
    let conflicts = state.conflicts.slice();
    let expected = state.draftDate;
    let saving = Promise.resolve();
    let saveTimer = 0;
    let reloadAfterSave = false;
    let dirty = false;
    let failed = false;

    const el = (tag, attributes, ...children) => {
        const node = document.createElement(tag);
        Object.entries(attributes || {}).forEach(([name, value]) => {
            if (value === false || value === null || value === undefined) return;
            if (name === 'class') node.className = value;
            else if (name.startsWith('on')) node.addEventListener(name.slice(2), value);
            else node.setAttribute(name, value === true ? '' : value);
        });
        node.append(...children.flat().filter((c) => c !== null && c !== undefined && c !== false));
        return node;
    };
    const button = (label, attributes) => el('button', Object.assign({ type: 'button' }, attributes), label);

    /* ---------- Valeurs ---------- */
    const current = (key) => (key in values.settings ? values.settings[key] : schema.settings[key].default);
    const isText = (key) => key in schema.texts;
    const textValue = (key) => (key in values.texts ? values.texts[key] : (isText(key) ? schema.texts[key].default : ''));
    const luminance = (hex) => {
        const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255).map((c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    const contrast = (a, b) => { const [x, y] = [luminance(a), luminance(b)].sort((m, n) => n - m); return (x + 0.05) / (y + 0.05); };
    const badPairs = () => schema.contrast
        .filter(([f, b]) => f in values.settings || b in values.settings)
        .map(([front, back]) => ({ front, back, ratio: contrast(current(front), current(back)) }))
        .filter((p) => p.ratio < 4.5);

    function variables() {
        const result = {};
        Object.entries(values.settings).forEach(([key, value]) => {
            const s = schema.settings[key];
            if (s.type === 'color') result['--p3-' + key] = value;
            if (s.type === 'range') result['--p3-' + key] = value + s.unit;
            if (s.type === 'font') result['--p3-' + key] = '"' + state.fonts[value] + '",' + (['literata', 'fraunces', 'georgia'].includes(value) ? 'Georgia,serif' : 'system-ui,sans-serif');
            if (s.type === 'image' && value) result['--p3-' + key] = 'url("' + new URL(value, document.baseURI).href + '")';
        });
        return result;
    }
    function attributes() {
        const result = {};
        Object.entries(values.settings).forEach(([key, value]) => {
            const type = schema.settings[key].type;
            if (type === 'choice' || type === 'toggle') result['data-p3-' + key] = value;
            if (type === 'image' && value) result['data-p3-' + key] = 'custom';
        });
        return result;
    }

    function change(mutate, tag) {
        const now = Date.now();
        if (!(tag && lastTag[0] === tag && now - lastTag[1] < 900)) history[0].push(clone(values));
        lastTag = [tag || '', now];
        history[1].length = 0;
        const textsBefore = JSON.stringify(values.texts);
        mutate(values);
        Object.keys(values.settings).forEach((key) => { if (values.settings[key] === schema.settings[key].default) delete values.settings[key]; });
        Object.keys(values.texts).forEach((key) => {
            const v = values.texts[key];
            if (isText(key) ? (v === schema.texts[key].default || (v === '' && !schema.texts[key].optional)) : v === '') delete values.texts[key];
        });
        changed(JSON.stringify(values.texts) !== textsBefore);
    }
    function travel(direction) {
        if (!history[direction].length) return;
        const textsBefore = JSON.stringify(values.texts);
        history[1 - direction].push(clone(values));
        values = history[direction].pop();
        lastTag = ['', 0];
        changed(JSON.stringify(values.texts) !== textsBefore);
        renderPanel();
    }
    function changed(textsChanged) {
        if (before) { before = false; load(); }
        reloadAfterSave = reloadAfterSave || textsChanged;
        dirty = true;
        renderBar();
        renderWarnings();
        push();
        window.clearTimeout(saveTimer);
        saveTimer = window.setTimeout(save, textsChanged ? 700 : 400);
    }

    /* ---------- Enregistrement du brouillon ---------- */
    function payload(action) {
        const data = new FormData();
        data.set('csrf_token', state.csrf);
        data.set('themes_action', action);
        data.set('theme_id', themeId);
        data.set('version_settings', JSON.stringify(values.settings));
        data.set('version_texts', JSON.stringify(values.texts));
        data.set('keep', JSON.stringify(keep));
        return data;
    }
    function save() {
        window.clearTimeout(saveTimer);
        saving = saving.then(async () => {
            if (!dirty || failed) return;
            dirty = false;
            const data = payload('draft');
            data.set('expected', expected);
            const reload = reloadAfterSave;
            reloadAfterSave = false;
            status(T('Enregistrement du brouillon…', 'Saving draft…'));
            try {
                const response = await fetch('Admin-config-themes.html', { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } });
                const answer = await response.json();
                if (!answer.ok) throw new Error(answer.message);
                expected = answer.updated_at;
                keep = [];
                status(T('Brouillon enregistré.', 'Draft saved.'));
                if (reload) load();
            } catch (error) {
                failed = true;
                status((error && error.message) || T('Le brouillon n’a pas pu être enregistré.', 'The draft could not be saved.'), true);
            }
        });
        return saving;
    }

    /* ---------- Aperçu ---------- */
    const frame = el('iframe', { class: 'te-frame', title: T('Aperçu de votre site', 'Preview of your site') });
    const view = el('div', { class: 'te-view' }, frame);
    function previewUrl() {
        const url = new URL(previewPage, document.baseURI);
        url.searchParams.set('p3_editor', state.token);
        if (before) url.searchParams.set('p3_before', '1');
        return url.href;
    }
    function load() {
        agentReady = false;
        restoreScroll = scrollY;
        frame.src = previewUrl();
    }
    function push(reveal) {
        if (!agentReady || !frame.contentWindow) return;
        const message = {
            p3: 'editor', variables: variables(), attributes: attributes(),
            fonts: Object.entries(values.settings).filter(([k]) => schema.settings[k].type === 'font').map(([, v]) => v).filter((v) => v !== 'georgia'),
            zones: schema.zones.map((z) => {
                const origin = ORIGINS[z.content];
                return { id: z.id, selector: z.selector, label: L(z, z.id), origin: origin ? origin[1] : T('Thème', 'Theme'), color: 'rgb(' + (origin ? origin[3] : '107,63,212') + ')' };
            }),
            mode: before ? 'nav' : 'edit', selected: zone, origins: origins && !before, reveal: !!reveal,
        };
        if (restoreScroll !== null) { message.scrollY = restoreScroll; restoreScroll = null; }
        frame.contentWindow.postMessage(message, window.location.origin);
    }
    window.addEventListener('message', (event) => {
        if (event.origin !== window.location.origin || event.source !== frame.contentWindow || !event.data || event.data.p3 !== 'page') return;
        const data = event.data;
        if (data.do === 'ready') { agentReady = true; push(); }
        if (data.do === 'scroll') scrollY = Number(data.y) || 0;
        if (data.do === 'loaded') { pages = { rubric: pages.rubric || data.rubric, article: pages.article || data.article }; renderBar(); push(); }
        if (data.do === 'pick') { zone = data.zone; tab = 'zone'; renderPanel(); push(); }
        if (data.do === 'undo') travel(0);
        if (data.do === 'redo') travel(1);
    });
    const WIDTHS = { desktop: 1280, tablet: 820, phone: 390 };
    function fit() {
        const rect = view.getBoundingClientRect();
        if (!rect.width) return;
        const width = device === 'desktop' ? Math.max(WIDTHS.desktop, rect.width) : WIDTHS[device];
        const scale = Math.min(1, rect.width / width);
        frame.style.width = width + 'px';
        frame.style.height = (rect.height / scale) + 'px';
        frame.style.transform = 'scale(' + scale + ')';
        frame.style.left = Math.max(0, (rect.width - width * scale) / 2) + 'px';
    }
    new ResizeObserver(fit).observe(view);

    /* ---------- Barre ---------- */
    const bar = el('div', { class: 'te-bar' });
    const statusLine = el('p', { class: 'te-status', role: 'status' });
    function status(message, error) { statusLine.textContent = message; statusLine.classList.toggle('is-error', !!error); }
    const differs = () => JSON.stringify([sorted(values.settings), sorted(values.texts)]) !== JSON.stringify([sorted(published.settings), sorted(published.texts)]);
    const sorted = (object) => Object.keys(object).sort().map((k) => [k, object[k]]);
    function goTo(url) { previewPage = url || './'; scrollY = 0; load(); renderBar(); }
    function segment(label, entries, selected, onpick) {
        return el('div', { class: 'te-seg', role: 'group', 'aria-label': label },
            entries.map(([key, text]) => button(text, { 'aria-pressed': String(key === selected), onclick: () => onpick(key) })));
    }
    function renderBar() {
        const count = Object.keys(values.settings).length + Object.keys(values.texts).length;
        const pageEntries = [['./', T('Accueil', 'Home')]];
        if (pages.article) pageEntries.push([pages.article, T('Article', 'Article')]);
        if (pages.rubric) pageEntries.push([pages.rubric, T('Rubrique', 'Category')]);
        const state_ = !differs() ? (state.hasPublished ? T('Publiée', 'Published') : T('Identique au thème d’origine', 'Same as the original theme'))
            : T('Brouillon, ' + count + ' changement' + (count > 1 ? 's' : ''), 'Draft, ' + count + ' change' + (count > 1 ? 's' : ''));
        bar.replaceChildren(
            el('div', { class: 'te-name' }, el('h1', {}, T('Ma version de ', 'My version of ') + themeName), el('p', {}, state_)),
            segment(T('Page montrée', 'Page shown'), pageEntries, previewPage, goTo),
            segment(T('Taille d’écran', 'Screen size'), [['desktop', T('Ordinateur', 'Desktop')], ['tablet', T('Tablette', 'Tablet')], ['phone', T('Téléphone', 'Phone')]], device,
                (key) => { device = key; fit(); renderBar(); }),
            el('div', { class: 'te-group' },
                button(T('Annuler', 'Undo'), { onclick: () => travel(0), disabled: !history[0].length }),
                button(T('Rétablir', 'Redo'), { onclick: () => travel(1), disabled: !history[1].length }),
                button(T('Avant', 'Before'), { 'aria-pressed': String(before), title: T('Voir le site tel qu’il est en ligne', 'See the site as it is online'), onclick: () => { before = !before; load(); renderBar(); } })),
            el('div', { class: 'te-group' },
                button(T('Essayer', 'Try'), { onclick: tryIt }),
                button(T('Publier', 'Publish'), { class: 'button te-publish', onclick: publishDialog, disabled: !differs() })),
        );
    }

    /* ---------- Panneau ---------- */
    const tabs = el('div', { class: 'te-tabs', role: 'group', 'aria-label': T('Réglages', 'Settings') });
    const warnings = el('div', { class: 'te-warnings', 'aria-live': 'polite' });
    const panelBody = el('div', { class: 'te-body' });
    const panel = el('div', { class: 'te-panel' }, tabs, el('div', { class: 'te-scroll' }, warnings, panelBody));
    const settingLabel = (key) => L(schema.settings[key], key);
    const textLabel = (key) => (isText(key) ? L(schema.texts[key], key) : P3_LABELS[key] || key);
    const niceValue = (key, value) => {
        const s = schema.settings[key];
        if (s.type === 'choice') return OPTIONS[key + ':' + value] || value;
        if (s.type === 'toggle') return value === '1' ? T('Oui', 'Yes') : T('Non', 'No');
        if (s.type === 'font') return state.fonts[value] || value;
        if (s.type === 'image') return value ? T('Votre image', 'Your picture') : T('Celle du thème', 'The theme’s');
        return value + (s.unit || '');
    };

    function resetButton(label, onclick) {
        return button(T('Remettre', 'Reset'), { class: 'te-reset', 'aria-label': T('Remettre « ' + label + ' » comme à l’origine', 'Reset "' + label + '"'), onclick });
    }
    function field(key) {
        const s = schema.settings[key];
        const label = settingLabel(key);
        const id = 'te-' + key;
        const changedNow = key in values.settings;
        const set = (value, tag) => change((v) => { v.settings[key] = String(value); }, tag);
        const head = el('div', { class: 'te-head' });
        const wrap = el('div', { class: 'te-field' });
        const refreshHead = () => {
            head.replaceChildren(
                el(['color', 'range', 'font', 'toggle', 'image'].includes(s.type) ? 'label' : 'span', { for: id, id: id + '-label' }, label),
                key in values.settings ? resetButton(label, () => { change((v) => { delete v.settings[key]; }); renderPanel(); }) : '');
        };
        refreshHead();
        let control;
        if (s.type === 'color') {
            control = el('input', { type: 'color', id, value: current(key), oninput: (e) => { set(e.target.value, key); refreshHead(); } });
        } else if (s.type === 'range') {
            const output = el('output', { for: id }, current(key) + s.unit);
            control = el('div', { class: 'te-range' }, el('input', { type: 'range', id, min: s.min, max: s.max, step: s.step, value: current(key), oninput: (e) => { set(e.target.value, key); output.textContent = e.target.value + s.unit; refreshHead(); } }), output);
        } else if (s.type === 'font') {
            control = el('select', { id, onchange: (e) => { set(e.target.value); refreshHead(); } },
                Object.entries(state.fonts).map(([value, name]) => el('option', { value, selected: value === current(key) }, name)));
        } else if (s.type === 'choice') {
            control = el('div', { class: 'te-choice', role: 'group', 'aria-labelledby': id + '-label' },
                s.options.map((value) => button(OPTIONS[key + ':' + value] || value, { 'aria-pressed': String(value === current(key)), onclick: (e) => { set(value); Array.from(e.target.parentNode.children).forEach((b) => b.setAttribute('aria-pressed', String(b === e.target))); refreshHead(); } })));
        } else if (s.type === 'toggle') {
            control = el('input', { type: 'checkbox', id, checked: current(key) === '1', onchange: (e) => { set(e.target.checked ? '1' : '0'); refreshHead(); } });
        } else {
            control = el('input', { type: 'text', id, value: current(key), 'data-p3-image-field': '', 'data-p3-image-local': '1', readonly: false, placeholder: 'var/uploads/images/…' });
            control.addEventListener('change', () => {
                const value = control.value.trim();
                if (value !== '' && !/^var\/uploads\/images\/[A-Za-z0-9_\/-]+\.(webp|png|jpe?g)$/i.test(value)) {
                    status(T('Choisissez une image du site (JPEG, PNG ou WebP).', 'Choose a picture from the site (JPEG, PNG or WebP).'), true);
                    return;
                }
                if (value !== current(key)) { set(value); refreshHead(); }
            });
        }
        wrap.append(head, control);
        if (s.type === 'image' && window.P3ImageField) window.setTimeout(() => window.P3ImageField.enhance(control), 0);
        return wrap;
    }
    function textField(key) {
        const declared = isText(key) ? schema.texts[key] : null;
        const label = textLabel(key);
        const id = 'te-t-' + key;
        const original = declared ? declared.default : state.p3Texts[key].default;
        const head = el('div', { class: 'te-head' });
        const refreshHead = () => head.replaceChildren(el('label', { for: id }, label),
            key in values.texts ? resetButton(label, () => { change((v) => { delete v.texts[key]; }); renderPanel(); }) : '');
        refreshHead();
        const input = el('input', { type: 'text', id, maxlength: declared ? declared.max : state.p3Texts[key].max, value: textValue(key),
            placeholder: declared && declared.optional && !original ? T('Rien n’est affiché', 'Nothing is shown') : original,
            oninput: (e) => { change((v) => { v.texts[key] = e.target.value; }, 'text-' + key); refreshHead(); } });
        return el('div', { class: 'te-field' }, head, input);
    }
    function originBox(content) {
        const origin = ORIGINS[content];
        if (!origin) return null;
        return el('div', { class: 'te-note' }, el('p', {}, origin[2]), el('a', { class: 'button-link', href: origin[0], target: '_blank', rel: 'noopener' }, origin[1] + T(' (nouvel onglet)', ' (new tab)')));
    }

    function renderWarnings() {
        const items = [];
        conflicts = conflicts.filter((c) => (c.kind === 'setting' ? c.name in values.settings : c.name in values.texts));
        conflicts.forEach((c) => {
            const name = c.kind === 'setting' ? settingLabel(c.name) : textLabel(c.name);
            const show = (v) => (c.kind === 'setting' ? niceValue(c.name, v) : '« ' + v + ' »');
            items.push(el('div', { class: 'te-note is-warning' },
                el('p', {}, T('Le thème a changé « ' + name + ' » depuis votre version. La vôtre : ' + show(c.mine) + ' ; la nouvelle : ' + show(c.theirs) + '.',
                    'The theme changed "' + name + '" since your version. Yours: ' + show(c.mine) + '; new: ' + show(c.theirs) + '.')),
                button(T('Garder la mienne', 'Keep mine'), { onclick: () => { keep.push(c.name); conflicts = conflicts.filter((x) => x !== c); changed(false); } }),
                button(T('Prendre la nouvelle', 'Take the new one'), { onclick: () => { conflicts = conflicts.filter((x) => x !== c); change((v) => { delete v[c.kind === 'setting' ? 'settings' : 'texts'][c.name]; }); renderPanel(); } })));
        });
        badPairs().forEach((p) => {
            const name = settingLabel(p.front) + ' / ' + settingLabel(p.back);
            const unreadable = p.ratio < 3;
            items.push(el('div', { class: 'te-note is-warning' },
                el('p', {}, el('strong', {}, name + T(' : ', ': ') + (unreadable ? T('illisible', 'unreadable') : T('difficile à lire', 'hard to read')) + '. '),
                    T('Contraste ' + p.ratio.toFixed(1).replace('.', ',') + ' ; il faut au moins 4,5.', 'Contrast ' + p.ratio.toFixed(1) + '; 4.5 or more is needed.')),
                button(T('Corriger la couleur du texte', 'Fix the text colour'), { onclick: () => {
                    const best = contrast('#ffffff', current(p.back)) >= contrast('#111111', current(p.back)) ? '#ffffff' : '#111111';
                    change((v) => { v.settings[p.front] = best; });
                    renderPanel();
                } })));
        });
        if (state.removed.length) {
            items.push(el('div', { class: 'te-note is-warning' }, el('p', {}, T('Le thème ne propose plus ces réglages, ils sont ignorés : ', 'The theme no longer offers these settings, they are ignored: ') + state.removed.join(', ') + '.')));
        }
        warnings.replaceChildren(...items);
    }
    function zoneList() {
        return el('div', { class: 'te-zones' }, schema.zones.map((z) => {
            const n = z.settings.filter((k) => k in values.settings).length + z.texts.filter((k) => k in values.texts).length;
            return button(L(z, z.id) + (n ? ' (' + n + ')' : ''), { onclick: () => { zone = z.id; renderPanel(); push(true); } });
        }));
    }
    function renderPanel() {
        tabs.replaceChildren(...[['zone', T('Cette page', 'This page')], ['style', T('Style général', 'General style')], ['texts', T('Textes', 'Texts')]]
            .map(([k, text]) => button(text, { 'aria-pressed': String(tab === k), onclick: () => { tab = k; renderPanel(); push(); } })));
        const content = [];
        const chosen = schema.zones.find((z) => z.id === zone);
        if (tab === 'style') {
            content.push(el('h2', {}, T('Style général', 'General style')),
                el('div', { class: 'te-palettes' }, PALETTES.map((p) => button(
                    [el('span', { class: 'te-swatch', 'aria-hidden': 'true' }, ...(p[1] ? [p[1], p[7], p[4]] : ['head-bg', 'brand', 'soft'].filter((k) => k in schema.settings).map((k) => schema.settings[k].default)).map((c) => { const i = el('i'); i.style.background = c; return i; })), p[0]],
                    { onclick: () => {
                        change((v) => {
                            if (!p[1]) { Object.keys(paletteValues(PALETTES[1])).forEach((k) => delete v.settings[k]); return; }
                            Object.entries(paletteValues(p)).forEach(([k, value]) => { if (k in schema.settings) v.settings[k] = value; });
                        });
                        renderPanel();
                    } }))));
            Object.entries(GROUPS).forEach(([group, title]) => {
                const keys = Object.keys(schema.settings).filter((k) => schema.settings[k].group === group);
                if (keys.length) content.push(el('h3', {}, title), ...keys.map(field));
            });
        } else if (tab === 'texts') {
            content.push(el('h2', {}, T('Textes', 'Texts')));
            if (Object.keys(schema.texts).length) content.push(el('h3', {}, T('Écrits dans le thème', 'Written in the theme')), ...Object.keys(schema.texts).map(textField));
            content.push(el('h3', {}, T('Écrits par P3', 'Written by P3')), ...Object.keys(state.p3Texts).map(textField),
                el('p', { class: 'te-muted' }, T('Les autres mots viennent de vos articles, de l’accueil, du menu ou de l’identité du site.', 'Other words come from your articles, home page, menu or site identity.')));
        } else if (chosen) {
            content.push(button(T('Toutes les parties', 'All parts'), { onclick: () => { zone = ''; renderPanel(); push(); } }), el('h2', {}, L(chosen, chosen.id)),
                ...chosen.texts.map(textField), ...chosen.settings.map(field), originBox(chosen.content));
        } else {
            const published_ = [];
            if (state.hasPublished) published_.push(button(T('Revenir au thème d’origine', 'Back to the original theme'), { onclick: () => revert('revert_origin') }));
            if (state.hasPrevious) published_.push(button(T('Revenir à la version précédente', 'Back to the previous version'), { onclick: () => revert('revert_previous') }));
            content.push(el('h2', {}, T('Cliquez sur la page', 'Click on the page')),
                el('p', { class: 'te-muted' }, T('Un clic sur l’en-tête, le menu ou un article ouvre ses réglages. Ou choisissez ici :', 'Click the header, the menu or an article to open its settings, or choose here:')),
                zoneList(),
                button(T('Voir d’où vient chaque partie', 'Show where each part comes from'), { 'aria-pressed': String(origins), onclick: () => { origins = !origins; renderPanel(); push(); } }),
                el('div', { class: 'te-actions' }, published_,
                    button(T('Abandonner le brouillon', 'Discard draft'), { onclick: discard, disabled: !expected && !dirty })));
        }
        panelBody.replaceChildren(...content.filter(Boolean));
    }

    /* ---------- Essayer, publier, revenir ---------- */
    function postForm(data) {
        const form = el('form', { method: 'post', action: 'Admin-config-themes.html', 'data-p3-confirm': 'none', hidden: true });
        data.forEach((value, name) => form.append(el('input', { type: 'hidden', name, value })));
        document.body.append(form);
        form.submit();
    }
    async function tryIt() {
        await save();
        if (failed) return;
        postForm(payload('try_draft'));
    }
    async function queue(data) {
        const response = await fetch('Admin-config-themes.html', { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } });
        let answer = null;
        try { answer = await response.json(); } catch (error) { answer = null; }
        if (answer && answer.queued) { window.location.assign('Admin-config-pending.html'); return; }
        if (!response.ok) throw new Error(T('La publication n’a pas pu être préparée.', 'Publishing could not be prepared.'));
        window.location.assign('Admin-config-themes.html');
    }
    function dialog(title, content, confirmLabel, onconfirm, blocked) {
        const box = el('dialog', { class: 'te-dialog', 'aria-labelledby': 'te-dialog-title' });
        const error = el('p', { class: 'te-error', role: 'alert' });
        box.append(el('h2', { id: 'te-dialog-title' }, title), ...content.filter(Boolean), error, el('div', { class: 'te-actions' },
            onconfirm ? button(confirmLabel, { class: 'button', disabled: !!blocked, onclick: async (e) => {
                e.target.disabled = true;
                try { await onconfirm(); } catch (failure) { error.textContent = failure.message; e.target.disabled = false; }
            } }) : '', button(T('Fermer', 'Close'), { onclick: () => box.close() })));
        box.addEventListener('close', () => box.remove());
        document.body.append(box);
        box.showModal();
    }
    function changes() {
        const rows = [];
        new Set([...Object.keys(published.settings), ...Object.keys(values.settings)]).forEach((key) => {
            const s = schema.settings[key];
            if (!s) return;
            const from = published.settings[key] ?? s.default;
            const to = current(key);
            if (from !== to) rows.push([(PARTS[s.group] ? PARTS[s.group] + ', ' : '') + settingLabel(key), niceValue(key, from) + ' → ' + niceValue(key, to)]);
        });
        new Set([...Object.keys(published.texts), ...Object.keys(values.texts)]).forEach((key) => {
            if (published.texts[key] !== values.texts[key]) rows.push([textLabel(key), '« ' + (textValue(key) || T('texte d’origine', 'original text')) + ' »']);
        });
        return rows;
    }
    function publishDialog() {
        const rows = changes();
        const unreadable = badPairs().filter((p) => p.ratio < 3);
        if (unreadable.length) {
            dialog(T('Un texte serait illisible', 'A text would be unreadable'), [el('p', {}, T('P3 ne publie pas une page que les visiteurs ne pourraient pas lire. Corrigez d’abord : ', 'P3 does not publish a page visitors could not read. Fix first: ')
                + unreadable.map((p) => settingLabel(p.front) + ' / ' + settingLabel(p.back)).join(', ') + '.')]);
            return;
        }
        const notice = state.theme.active ? null : el('p', {}, T('Publier mettra aussi ce thème en service à la place du thème actuel.', 'Publishing will also put this theme in use instead of the current one.'));
        dialog(T('Publier votre version', 'Publish your version'), [
            el('p', {}, T('Ces changements seront mis en ligne après votre mot de passe :', 'These changes go online after your password:')),
            el('ul', { class: 'te-changes' }, rows.map(([name, value]) => el('li', {}, el('strong', {}, name + T(' : ', ': ')), value))), notice,
        ], T('Préparer la publication', 'Prepare publication'), async () => {
            await save();
            const data = payload('publish_version');
            data.set('theme_name', themeName);
            data.set('summary', rows.map(([name]) => name).join(', ').slice(0, 300));
            if (!state.theme.active) data.set('activate', '1');
            await queue(data);
        });
    }
    function revert(action) {
        dialog(action === 'revert_origin' ? T('Revenir au thème d’origine', 'Back to the original theme') : T('Revenir à la version précédente', 'Back to the previous version'),
            [el('p', {}, T('Le changement sera mis en ligne après votre mot de passe. Votre brouillon sera abandonné.', 'The change goes online after your password. Your draft will be discarded.'))],
            T('Préparer', 'Prepare'), async () => {
                await saving;
                const data = payload(action);
                data.set('theme_name', themeName);
                await queue(data);
            });
    }
    function discard() {
        dialog(T('Abandonner le brouillon', 'Discard draft'), [el('p', {}, T('Vos changements non publiés seront perdus.', 'Your unpublished changes will be lost.'))], T('Abandonner', 'Discard'), async () => {
            window.clearTimeout(saveTimer);
            await saving;
            dirty = false;
            const response = await fetch('Admin-config-themes.html', { method: 'POST', body: payload('discard_draft'), credentials: 'same-origin', headers: { Accept: 'application/json' } });
            const answer = await response.json();
            if (!answer.ok) throw new Error(answer.message);
            window.location.reload();
        });
    }

    document.addEventListener('keydown', (e) => {
        if (!(e.ctrlKey || e.metaKey) || !/^[zy]$/i.test(e.key) || /^(INPUT|TEXTAREA)$/.test(e.target.tagName) && e.target.type === 'text') return;
        e.preventDefault();
        travel(/y/i.test(e.key) || e.shiftKey ? 1 : 0);
    });
    window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    host.append(bar, statusLine, el('div', { class: 'te-work' }, panel, view));
    renderBar();
    renderPanel();
    renderWarnings();
    fit();
    load();
})();
