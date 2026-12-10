/*
 * P3 — champ image commun du back-office (1.4.2).
 *
 * Tout <input data-p3-image-field> garde sa saisie libre (adresse d'une image)
 * et reçoit, quand la Médiathèque est active, deux boutons : « Importer depuis
 * mon ordinateur » et « Choisir dans la médiathèque ». Les deux passent par
 * l'API existante Admin-media-api.html (opérations « upload » et « list »),
 * avec les mêmes contrôles côté serveur que l'éditeur d'articles. Le champ
 * reste un simple champ texte : sans JavaScript ou sans Médiathèque, on tape
 * l'adresse comme avant.
 *
 * data-p3-image-local="1" : le champ n'accepte que les images du site
 * (var/uploads/images/…), par exemple les zones de l'accueil.
 */
(() => {
    'use strict';

    const body = document.body;
    if (!body) return;
    const text = (key, fallback) => body.getAttribute('data-image-field-' + key) || fallback;
    const mediaActive = body.getAttribute('data-portix-media') === '1';
    const localImage = /^var\/uploads\/images\/[^?#]+\.(?:jpe?g|png|webp)$/i;

    async function api(operation, fields, file) {
        const token = body.getAttribute('data-media-csrf') || '';
        if (!token) throw new Error(text('unavailable', 'Médiathèque indisponible.'));
        const data = new FormData();
        data.set('csrf_token', token);
        data.set('operation', operation);
        Object.keys(fields || {}).forEach((key) => data.set(key, fields[key]));
        if (file) data.set('file', file, file.name);
        const response = await fetch(new URL('Admin-media-api.html', document.baseURI), {
            method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' }
        });
        let payload = null;
        try { payload = await response.json(); } catch (error) { payload = null; }
        if (!response.ok || !payload || !payload.ok) {
            throw new Error((payload && payload.error) || text('unavailable', 'Médiathèque indisponible.'));
        }
        return payload.result;
    }

    function button(label, icon) {
        const element = document.createElement('button');
        element.type = 'button';
        element.className = 'button-quiet';
        element.textContent = label;
        element.title = label;
        element.setAttribute('data-admin-icon', icon);
        return element;
    }

    function setValue(input, value) {
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function openLibrary(onPick) {
        const dialog = document.createElement('dialog');
        dialog.className = 'image-field-dialog';
        const heading = document.createElement('h2');
        heading.textContent = text('dialog-title', 'Choisir une image');
        const search = document.createElement('input');
        search.type = 'search';
        search.placeholder = text('search', 'Rechercher une image');
        search.setAttribute('aria-label', search.placeholder);
        const status = document.createElement('p');
        status.setAttribute('role', 'status');
        const grid = document.createElement('div');
        grid.className = 'image-field-grid';
        const close = button(text('close', 'Fermer'), 'circle-x');
        close.addEventListener('click', () => dialog.close());
        dialog.append(heading, search, status, grid, close);
        document.body.append(dialog);
        dialog.addEventListener('close', () => dialog.remove(), { once: true });
        let serial = 0;
        let timer;
        async function load() {
            const current = ++serial;
            status.textContent = text('loading', 'Chargement…');
            try {
                const rows = await api('list', { family: 'image', search: search.value });
                if (current !== serial || !dialog.open) return;
                grid.replaceChildren();
                rows.filter((row) => row.family === 'image' && localImage.test(String(row.public_path || ''))).forEach((row) => {
                    const card = document.createElement('button');
                    card.type = 'button';
                    card.className = 'image-field-card';
                    card.title = row.original_name;
                    card.setAttribute('aria-label', text('choose', 'Choisir') + ' ' + row.original_name);
                    const img = document.createElement('img');
                    img.src = new URL(row.public_path, document.baseURI).href;
                    img.alt = '';
                    img.loading = 'lazy';
                    const name = document.createElement('span');
                    name.textContent = row.original_name;
                    card.append(img, name);
                    card.addEventListener('click', () => { onPick(row.public_path); dialog.close(); });
                    grid.append(card);
                });
                status.textContent = grid.children.length
                    ? text('select', 'Cliquez sur une image pour la choisir.')
                    : text('empty', 'Aucune image trouvée.');
            } catch (error) {
                if (current === serial && dialog.open) status.textContent = error.message;
            }
        }
        search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(load, 300); });
        dialog.addEventListener('close', () => { clearTimeout(timer); serial++; });
        dialog.showModal();
        search.focus();
        load();
    }

    function enhance(input) {
        if (input.dataset.p3ImageReady === '1') return;
        input.dataset.p3ImageReady = '1';
        const localOnly = input.getAttribute('data-p3-image-local') === '1';
        const tools = document.createElement('span');
        tools.className = 'image-field-tools';
        const preview = document.createElement('img');
        preview.className = 'image-field-preview';
        preview.alt = '';
        preview.hidden = true;
        const actions = document.createElement('span');
        actions.className = 'image-field-actions';
        const status = document.createElement('small');
        status.className = 'image-field-status';
        status.setAttribute('role', 'status');
        const clear = button(text('clear', 'Retirer l’image'), 'circle-x');
        clear.addEventListener('click', () => { setValue(input, ''); status.textContent = ''; input.focus(); });

        if (mediaActive) {
            const file = document.createElement('input');
            file.type = 'file';
            file.accept = '.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp';
            file.hidden = true;
            file.tabIndex = -1;
            file.setAttribute('aria-hidden', 'true');
            const upload = button(text('upload', 'Importer depuis mon ordinateur'), 'upload');
            const library = button(text('library', 'Choisir dans la médiathèque'), 'images');
            upload.addEventListener('click', () => file.click());
            file.addEventListener('change', async () => {
                if (!file.files || !file.files.length) return;
                const form = input.form;
                upload.disabled = true;
                library.disabled = true;
                if (form) form.setAttribute('aria-busy', 'true');
                status.textContent = text('uploading', 'Envoi de l’image…');
                try {
                    const row = await api('upload', {}, file.files[0]);
                    if (!row || !localImage.test(String(row.public_path || ''))) {
                        throw new Error(text('refused', 'Ce fichier n’est pas une image JPEG, PNG ou WebP.'));
                    }
                    setValue(input, row.public_path);
                    status.textContent = text('uploaded', 'Image importée et ajoutée à la médiathèque.');
                } catch (error) {
                    status.textContent = error.message;
                } finally {
                    file.value = '';
                    upload.disabled = false;
                    library.disabled = false;
                    if (form) form.removeAttribute('aria-busy');
                }
            });
            library.addEventListener('click', () => openLibrary((path) => {
                setValue(input, path);
                status.textContent = text('picked', 'Image choisie.');
            }));
            actions.append(upload, library, file);
        }
        actions.append(clear);
        tools.append(preview, actions, status);
        input.insertAdjacentElement('afterend', tools);

        const hint = document.createElement('small');
        hint.className = 'image-field-hint';
        hint.textContent = localOnly
            ? text('hint-local', 'Tapez le chemin d’une image du site (var/uploads/images/…), ou utilisez les boutons.')
            : text('hint', 'Tapez ou collez l’adresse d’une image, ou utilisez les boutons.');
        tools.append(hint);

        function refresh() {
            const value = input.value.trim();
            clear.hidden = value === '';
            // La politique de sécurité du back-office n'affiche que les images
            // du site : pas d'aperçu pour une adresse extérieure.
            const local = value.replace(/^\/+/, '').replace(/\?.*$/, '');
            if (localImage.test(local) || /^var\/templates\/[^?#]+\.(?:jpe?g|png|webp|svg)$/i.test(local)) {
                preview.src = new URL(local, document.baseURI).href;
                preview.hidden = false;
            } else {
                preview.hidden = true;
                preview.removeAttribute('src');
            }
        }
        preview.addEventListener('error', () => { preview.hidden = true; });
        input.addEventListener('input', refresh);
        input.addEventListener('change', refresh);
        refresh();
    }

    // Exécuté avant DOMContentLoaded (script « defer ») : les icônes des
    // boutons sont posées ensuite par icons.js.
    document.querySelectorAll('input[data-p3-image-field]').forEach(enhance);
    window.P3ImageField = { enhance };
})();
