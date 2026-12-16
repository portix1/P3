/*
 * P3 — Partage social 1.1.0.
 * JavaScript natif, sans dépendance, sans appel réseau : rien n'est envoyé à une plateforme avant
 * le clic du visiteur. Les liens ordinaires fonctionnent sans ce script ; il ajoute le partage natif
 * du système, la copie du lien et le partage vers l'instance Mastodon choisie par le visiteur.
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'p3-share-mastodon-instance';
    var INSTANCE_PATTERN = /^(?=.{4,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})$/;

    /**
     * Retourne le nom de domaine d'une instance saisie par le visiteur, ou null si la saisie n'est pas
     * un nom de domaine sûr. Accepte « mastodon.social », « https://mastodon.social/@nom » ou
     * « @nom@mastodon.social ». Refuse les ports, les adresses IP, « localhost » et tout schéma autre
     * que http(s) : l'adresse finale est toujours reconstruite en https, sans reprendre la saisie.
     */
    function normaliseInstance(value) {
        var text = String(value === undefined || value === null ? '' : value).trim().toLowerCase();
        if (text === '') { return null; }
        if (/^[a-z][a-z0-9+.-]*:\/\//.test(text)) {
            if (!/^https?:\/\//.test(text)) { return null; }
            text = text.replace(/^https?:\/\//, '');
        }
        text = text.split(/[\/?#]/)[0];
        if (text.indexOf('@') !== -1) { text = text.slice(text.lastIndexOf('@') + 1); }
        text = text.replace(/\.$/, '');
        if (text === '' || text.indexOf(':') !== -1 || /\s/.test(text)) { return null; }
        var host;
        try { host = new URL('https://' + text).hostname; } catch (error) { return null; }
        return INSTANCE_PATTERN.test(host) ? host : null;
    }

    /** Adresse de partage Mastodon : le texte contient le titre puis l'adresse de la page. */
    function mastodonUrl(instance, title, url) {
        return 'https://' + instance + '/share?text=' + encodeURIComponent((title ? title + '\n' : '') + url);
    }

    function openExternal(href) {
        var link = document.createElement('a');
        link.href = href;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        link.style.display = 'none';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }

    function readStorage() {
        try { return window.localStorage.getItem(STORAGE_KEY) || ''; } catch (error) { return ''; }
    }

    function writeStorage(value) {
        try { window.localStorage.setItem(STORAGE_KEY, value); } catch (error) { /* stockage indisponible : sans conséquence */ }
    }

    function init(root) {
        if (root.getAttribute('data-ready') === '1') { return; }
        root.setAttribute('data-ready', '1');

        var url = root.getAttribute('data-share-url') || '';
        // Adresse marquée (utm) propre à chaque moyen ; à défaut, l'adresse canonique.
        function urlFor(action) { return root.getAttribute('data-share-url-' + action) || url; }
        var title = root.getAttribute('data-share-title') || '';
        var status = root.querySelector('[data-share-status]');
        var fallback = root.querySelector('[data-share-fallback]');
        var form = root.querySelector('[data-share-mastodon]');
        var menu = root.querySelector('details.p3-share-menu');
        var clearTimer = 0;
        var inline = root.classList.contains('p3-share-inline');

        // Dans le bouton compact, le menu se referme dès qu'un choix est fait : le panneau d'état prend sa place.
        function closeInlineMenu() { if (inline && menu) { menu.open = false; } }

        function message(name) { return root.getAttribute('data-msg-' + name) || ''; }

        function setStatus(text) {
            if (!status) { return; }
            window.clearTimeout(clearTimer);
            status.textContent = '';
            if (text === '') { return; }
            // Un court délai garantit que le lecteur d'écran annonce aussi un message répété.
            window.setTimeout(function () { status.textContent = text; }, 30);
            clearTimer = window.setTimeout(function () { status.textContent = ''; }, 8000);
        }

        function copyDone() {
            if (fallback) { fallback.hidden = true; }
            setStatus(message('copy-ok'));
        }

        function copyManually() {
            setStatus(message('copy-fail') + ' ' + message('copy-manual') + '.');
            if (!fallback) { return; }
            fallback.hidden = false;
            var field = fallback.querySelector('input');
            if (field) { field.focus(); field.select(); }
        }

        function copyWithSelection() {
            var area = document.createElement('textarea');
            area.value = urlFor('copy');
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.top = '-1000px';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            area.setSelectionRange(0, area.value.length);
            var copied = false;
            try { copied = document.execCommand('copy'); } catch (error) { copied = false; }
            document.body.removeChild(area);
            if (copied) { copyDone(); } else { copyManually(); }
        }

        function copyLink() {
            closeInlineMenu();
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function' && window.isSecureContext) {
                navigator.clipboard.writeText(urlFor('copy')).then(copyDone, copyWithSelection);
            } else {
                copyWithSelection();
            }
        }

        function nativeShare() {
            closeInlineMenu();
            navigator.share({ title: title, url: urlFor('native') }).catch(function (error) {
                if (error && error.name === 'AbortError') { return; }
                setStatus(message('share-fail'));
            });
        }

        function showInstanceForm(trigger) {
            if (!form) { return; }
            var field = form.querySelector('input[name="instance"]');
            closeInlineMenu();
            form.hidden = false;
            form.dataset.opener = trigger ? '1' : '';
            if (field) {
                if (field.value === '') { field.value = readStorage(); }
                field.removeAttribute('aria-invalid');
                field.focus();
            }
        }

        function hideInstanceForm() {
            if (!form) { return; }
            form.hidden = true;
            var opener = inline && menu ? menu.querySelector('summary') : root.querySelector('[data-share-action="mastodon"]');
            if (opener) { opener.focus(); }
        }

        // Les moyens qui exigent JavaScript restent masqués tant qu'ils ne sont pas utilisables.
        root.querySelectorAll('[data-share-action]').forEach(function (button) {
            var action = button.getAttribute('data-share-action');
            if (action === 'native') {
                var canShare = typeof navigator.share === 'function' && window.isSecureContext
                    && (typeof navigator.canShare !== 'function' || navigator.canShare({ url: urlFor('native') }));
                if (!canShare) { return; }
            }
            button.hidden = false;
        });

        root.addEventListener('click', function (event) {
            var button = event.target.closest ? event.target.closest('[data-share-action]') : null;
            if (!button || !root.contains(button)) { return; }
            var action = button.getAttribute('data-share-action');
            if (action === 'copy') { copyLink(); }
            else if (action === 'native') { nativeShare(); }
            else if (action === 'mastodon') { showInstanceForm(true); }
        });

        if (form) {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                var field = form.querySelector('input[name="instance"]');
                var instance = normaliseInstance(field ? field.value : '');
                if (instance === null) {
                    if (field) { field.setAttribute('aria-invalid', 'true'); field.focus(); }
                    setStatus(message('mastodon-invalid'));
                    return;
                }
                writeStorage(instance);
                setStatus('');
                form.hidden = true;
                openExternal(mastodonUrl(instance, title, urlFor('mastodon')));
            });
            var cancel = form.querySelector('[data-share-cancel]');
            if (cancel) { cancel.addEventListener('click', hideInstanceForm); }
            form.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { event.stopPropagation(); hideInstanceForm(); }
            });
        }

        if (menu) {
            root.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && menu.open) {
                    menu.open = false;
                    var summary = menu.querySelector('summary');
                    if (summary) { summary.focus(); }
                }
            });
            document.addEventListener('click', function (event) {
                if (menu.open && !menu.contains(event.target)) { menu.open = false; }
            });
        }
    }

    function start() {
        document.querySelectorAll('[data-p3-share]').forEach(init);
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { normaliseInstance: normaliseInstance, mastodonUrl: mastodonUrl };
        return;
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
}());
