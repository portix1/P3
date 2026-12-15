/*
 * P3 — sélecteur de pages commun du back-office (1.5.3, lot 4).
 *
 * Tout <input data-p3-page-picker> garde sa saisie libre (une adresse tapée,
 * y compris celle d'un autre site) et reçoit un bouton « Choisir une page »
 * qui ouvre la liste des pages du site (fonctions, catégories, articles), avec
 * une recherche. Le catalogue est fourni par la page dans #p3-page-catalog
 * (attribut data-catalog, JSON). Sans JavaScript, le champ reste un champ texte.
 *
 * data-p3-page-label="sélecteur" : si ce champ (cherché dans l'élément
 * [data-p3-page-scope] le plus proche, sinon dans la page) est vide, il reçoit
 * le titre de la page choisie.
 */
(() => {
    'use strict';

    const holder = document.getElementById('p3-page-catalog');
    if (!holder) return;
    let catalog = null;
    try { catalog = JSON.parse(holder.getAttribute('data-catalog') || ''); } catch (error) { catalog = null; }
    if (!catalog || !Array.isArray(catalog.groups)) return;
    const labels = catalog.labels || {};

    function setValue(input, value) {
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function fillLabel(input, title) {
        const selector = input.getAttribute('data-p3-page-label');
        if (!selector) return;
        const scope = input.closest('[data-p3-page-scope]') || document;
        const target = scope.querySelector(selector);
        if (target && target.value.trim() === '') setValue(target, title);
    }

    function openPicker(input) {
        const dialog = document.createElement('dialog');
        dialog.className = 'image-field-dialog page-picker-dialog';
        const heading = document.createElement('h2');
        heading.textContent = labels.title || 'Choisir une page du site';
        const search = document.createElement('input');
        search.type = 'search';
        search.placeholder = labels.search || 'Rechercher une page';
        search.setAttribute('aria-label', search.placeholder);
        const list = document.createElement('div');
        list.className = 'page-picker-list';
        const help = document.createElement('p');
        help.className = 'field-help';
        help.textContent = labels.other || '';
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'button-quiet';
        close.textContent = labels.close || 'Fermer';
        close.addEventListener('click', () => dialog.close());

        function render() {
            const needle = search.value.trim().toLowerCase();
            list.textContent = '';
            let shown = 0;
            catalog.groups.forEach((group) => {
                const items = group.items.filter((item) => needle === '' || item.label.toLowerCase().includes(needle) || item.url.toLowerCase().includes(needle));
                if (items.length === 0) return;
                const title = document.createElement('h3');
                title.textContent = group.label;
                list.appendChild(title);
                // Les articles sont nombreux : sans recherche, seuls les plus récents s'affichent.
                const limit = needle === '' && group.collapsed ? group.collapsed : 60;
                items.slice(0, limit).forEach((item) => {
                    const choice = document.createElement('button');
                    choice.type = 'button';
                    choice.className = 'button-quiet page-picker-choice';
                    choice.textContent = item.label;
                    choice.title = item.url;
                    choice.addEventListener('click', () => {
                        setValue(input, item.url);
                        fillLabel(input, item.label);
                        dialog.close();
                        input.focus();
                    });
                    list.appendChild(choice);
                    shown += 1;
                });
                if (items.length > limit) {
                    const more = document.createElement('p');
                    more.className = 'field-help';
                    more.textContent = (labels.more || 'Tapez quelques lettres pour trouver les autres pages.');
                    list.appendChild(more);
                }
            });
            if (shown === 0) {
                const none = document.createElement('p');
                none.textContent = labels.none || 'Aucune page ne correspond.';
                list.appendChild(none);
            }
        }

        search.addEventListener('input', render);
        dialog.addEventListener('close', () => dialog.remove());
        dialog.append(heading, search, list, help, close);
        document.body.appendChild(dialog);
        render();
        dialog.showModal();
        search.focus();
    }

    function enhance(input) {
        if (input.hasAttribute('data-p3-page-ready')) return;
        input.setAttribute('data-p3-page-ready', '1');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'button-quiet page-picker-button';
        button.textContent = labels.button || 'Choisir une page';
        button.addEventListener('click', () => openPicker(input));
        input.insertAdjacentElement('afterend', button);
    }

    function scan(root) {
        if (root.matches && root.matches('input[data-p3-page-picker]')) enhance(root);
        if (root.querySelectorAll) root.querySelectorAll('input[data-p3-page-picker]').forEach(enhance);
    }

    scan(document);
    // Les liens ajoutés à la volée (pied de page) sont des copies d'un <template> : on les enrichit à leur arrivée.
    new MutationObserver((mutations) => {
        mutations.forEach((mutation) => mutation.addedNodes.forEach((node) => { if (node.nodeType === 1) scan(node); }));
    }).observe(document.body, { childList: true, subtree: true });
})();
