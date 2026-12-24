/*
 * P3 1.7.0 : dans l'aperçu de l'éditeur de thème seulement. Reçoit les réglages de l'éditeur,
 * les montre sans recharger la page, et signale la partie cliquée. Chaque message est contrôlé :
 * même origine et envoyé par la fenêtre parente.
 */
(() => {
    'use strict';
    if (window.parent === window) return;
    const origin = window.location.origin;
    const token = new URLSearchParams(window.location.search).get('p3_editor') || '';
    const before = new URLSearchParams(window.location.search).get('p3_before') === '1';
    const root = document.documentElement;
    const body = document.body;
    const send = (message) => window.parent.postMessage(Object.assign({ p3: 'page' }, message), origin);
    let zones = [];
    let mode = 'edit';
    let selected = '';
    let origins = false;
    let applied = [];
    let appliedAttributes = [];

    const style = document.createElement('style');
    style.textContent = '.site-user-name,.site-logout-form,.site-header-actions .action-content,a[href^="Admin"]{display:none!important}.p3e-edit *{cursor:pointer!important}.p3e-box{position:absolute;z-index:2147483000;pointer-events:none;border:3px solid #6b3fd4;display:none}'
        + '.p3e-box b{position:absolute;left:-3px;top:-28px;background:#6b3fd4;color:#fff;font:600 13px/1.2 system-ui,sans-serif;padding:6px 10px;white-space:nowrap}'
        + '.p3e-box.is-hover{border-style:dashed}.p3e-box.is-inside b{top:-3px}.p3e-origin{position:absolute;z-index:2147482000;pointer-events:none;border:3px solid;box-sizing:border-box}'
        + '.p3e-origin b{position:absolute;right:0;top:0;color:#fff;font:600 13px/1.2 system-ui,sans-serif;padding:5px 9px}';
    document.head.append(style);
    const box = (name) => { const d = document.createElement('div'); d.className = 'p3e-box ' + name; d.setAttribute('aria-hidden', 'true'); d.append(document.createElement('b')); body.append(d); return d; };
    const hover = box('is-hover');
    const chosen = box('is-chosen');

    function place(target, element, label) {
        const rect = element && element.getClientRects().length ? element.getBoundingClientRect() : null;
        if (!rect) { target.style.display = 'none'; return; }
        const left = Math.max(0, rect.left + window.scrollX);
        target.style.display = 'block';
        target.style.left = left + 'px';
        target.style.top = (rect.top + window.scrollY) + 'px';
        target.style.width = Math.min(rect.width, root.clientWidth - Math.max(0, rect.left)) + 'px';
        target.style.height = rect.height + 'px';
        target.firstChild.textContent = label;
        target.classList.toggle('is-inside', rect.top + window.scrollY < 30);
    }
    const zoneOf = (element) => {
        const found = element && element.closest ? element.closest('[data-p3e-zone]') : null;
        return found ? zones.find((zone) => zone.id === found.getAttribute('data-p3e-zone')) || null : null;
    };
    const elementOf = (id) => document.querySelector('[data-p3e-zone="' + CSS.escape(id) + '"]');

    function mark() {
        document.querySelectorAll('[data-p3e-zone]').forEach((e) => e.removeAttribute('data-p3e-zone'));
        zones.forEach((zone) => {
            document.querySelectorAll(zone.selector).forEach((e) => { if (!e.hasAttribute('data-p3e-zone')) e.setAttribute('data-p3e-zone', zone.id); });
        });
    }
    function redraw() {
        const zone = zones.find((z) => z.id === selected);
        place(chosen, mode === 'edit' && zone ? elementOf(zone.id) : null, zone ? zone.label : '');
        document.querySelectorAll('.p3e-origin').forEach((e) => e.remove());
        if (!origins) return;
        zones.forEach((zone) => {
            const element = elementOf(zone.id);
            if (!element || !element.getClientRects().length) return;
            const rect = element.getBoundingClientRect();
            const label = document.createElement('div');
            label.className = 'p3e-origin';
            label.setAttribute('aria-hidden', 'true');
            label.style.cssText = 'left:' + (rect.left + window.scrollX) + 'px;top:' + (rect.top + window.scrollY) + 'px;width:' + rect.width + 'px;height:' + rect.height + 'px;border-color:' + zone.color;
            const b = document.createElement('b');
            b.textContent = zone.origin;
            b.style.background = zone.color;
            label.append(b);
            body.append(label);
        });
    }

    function apply(data) {
        // Les réglages déjà écrits par le serveur sont remplacés par ceux de l'éditeur.
        const server = document.getElementById('p3-theme-version');
        if (server) server.remove();
        applied.forEach((name) => root.style.removeProperty(name));
        applied = Object.keys(data.variables || {});
        applied.forEach((name) => root.style.setProperty(name, data.variables[name]));
        Array.from(body.attributes).map((a) => a.name).filter((n) => n.startsWith('data-p3-')).forEach((n) => body.removeAttribute(n));
        appliedAttributes = Object.keys(data.attributes || {});
        appliedAttributes.forEach((name) => body.setAttribute(name, data.attributes[name]));
        (data.fonts || []).forEach((font) => {
            const href = 'var/editor/fonts/' + font + '.css';
            if (!document.querySelector('link[href="' + href + '"]')) {
                const link = document.createElement('link');
                link.rel = 'stylesheet';
                link.href = href;
                link.addEventListener('load', redraw);
                document.head.append(link);
            }
        });
        root.classList.toggle('p3e-edit', data.mode === 'edit');
    }

    window.addEventListener('message', (event) => {
        if (event.origin !== origin || event.source !== window.parent || !event.data || event.data.p3 !== 'editor') return;
        const data = event.data;
        if (Array.isArray(data.zones)) { zones = data.zones; mark(); }
        mode = data.mode === 'nav' ? 'nav' : 'edit';
        selected = String(data.selected || '');
        origins = !!data.origins;
        if (!before) apply(data); else root.classList.toggle('p3e-edit', mode === 'edit');
        if (mode !== 'edit') hover.style.display = 'none';
        if (typeof data.scrollY === 'number') window.scrollTo(0, data.scrollY);
        if (data.reveal && selected && elementOf(selected)) elementOf(selected).scrollIntoView({ block: 'center' });
        requestAnimationFrame(redraw);
        window.setTimeout(redraw, 350);
    });

    function follow(link) {
        const url = new URL(link.href, document.baseURI);
        if (url.origin !== origin || !/^https?:$/.test(url.protocol) || link.hasAttribute('download')) return;
        if (/disconnect|login|Admin|personnal/i.test(url.pathname)) return;
        url.searchParams.set('p3_editor', token);
        if (before) url.searchParams.set('p3_before', '1');
        window.location.assign(url.href);
    }
    document.addEventListener('submit', (event) => event.preventDefault(), true);
    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;
        const link = target.closest('a[href]');
        if (mode === 'nav') {
            if (link) {
                event.preventDefault();
                if ((link.getAttribute('href') || '').startsWith('#')) window.scrollTo(0, 0); else follow(link);
            }
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        const zone = zoneOf(target);
        send({ do: 'pick', zone: zone ? zone.id : '' });
    }, true);
    document.addEventListener('mouseover', (event) => {
        const zone = mode === 'edit' && event.target instanceof Element ? zoneOf(event.target) : null;
        place(hover, zone ? elementOf(zone.id) : null, zone ? zone.label : '');
    });
    document.addEventListener('mouseleave', () => { hover.style.display = 'none'; });
    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && /^[zy]$/i.test(event.key)) {
            event.preventDefault();
            send({ do: /y/i.test(event.key) || event.shiftKey ? 'redo' : 'undo' });
        }
    });
    window.addEventListener('resize', redraw);
    window.addEventListener('scroll', () => send({ do: 'scroll', y: window.scrollY }), { passive: true });
    window.addEventListener('load', () => {
        redraw();
        const rubric = document.querySelector('a[href^="articles-categorie-"]');
        const article = document.querySelector('.home-item h3 a[href], .article-toc a[href], .article-toc-pictures a[href]');
        send({ do: 'loaded', rubric: rubric ? rubric.getAttribute('href') : '', article: article ? article.getAttribute('href') : '' });
    });
    send({ do: 'ready' });
})();
