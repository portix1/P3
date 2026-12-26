/* Galerie : envoi des images, éditeur d'album et aperçu. */
(function () {
    'use strict';
    var root = document.querySelector('.galerie-admin');
    if (!root) { return; }
    var labels = JSON.parse(root.getAttribute('data-galerie-labels') || '{}');
    var csrf = root.getAttribute('data-galerie-csrf');

    document.addEventListener('submit', function (event) {
        var message = event.target.getAttribute('data-galerie-confirm');
        if (message && !window.confirm(message)) { event.preventDefault(); }
    });

    function el(tag, attributes, children) {
        var node = document.createElement(tag);
        Object.keys(attributes || {}).forEach(function (name) {
            if (name === 'text') { node.textContent = attributes[name]; } else { node.setAttribute(name, attributes[name]); }
        });
        (children || []).forEach(function (child) { node.appendChild(child); });
        return node;
    }
    function button(label, onclick, extra) {
        var node = el('button', { type: 'button', 'class': 'button button-quiet ' + (extra || ''), text: label });
        node.addEventListener('click', onclick);
        return node;
    }
    function send(url, fields) {
        var data = new FormData();
        data.append('csrf_token', csrf);
        Object.keys(fields).forEach(function (name) { data.append(name, fields[name]); });
        return fetch(url, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (response) { return response.json(); })
            .then(function (result) {
                if (!result.ok) { throw new Error(result.error); }
                return result;
            });
    }

    // Envoi : une requête par image ; une image envoyée entre aussitôt dans la photothèque.
    var queue = [], sending = false, total = 0, done = 0;
    var drop = root.querySelector('[data-galerie-drop]');
    var progress = root.querySelector('[data-galerie-progress]');
    var failures = root.querySelector('[data-galerie-failures]');
    var onImage = null, onIdle = null;
    function next() {
        if (sending) { return; }
        var file = queue.shift();
        if (!file) {
            if (total) { progress.textContent = labels.sent.replace('%d', String(done)); }
            total = 0; done = 0;
            if (onIdle && !failures.children.length) { onIdle(); }
            return;
        }
        sending = true;
        progress.textContent = labels.sending.replace('%1$d', String(total - queue.length)).replace('%2$d', String(total));
        var prepared = window.p3PrepareImage ? window.p3PrepareImage(file) : Promise.resolve(file);
        prepared.then(function (ready) { return send('Admin-galerie-upload.html', { image: ready }); }).then(function (result) {
            done += 1;
            if (onImage) { onImage(result.image); }
        }).catch(function (error) {
            var line = el('li', { text: labels.failed.replace('%1$s', file.name).replace('%2$s', error.message || '') + ' ' });
            line.appendChild(button(labels.retry, function () { line.remove(); add([file]); }));
            failures.appendChild(line);
        }).then(function () { sending = false; next(); });
    }
    function add(files) {
        Array.prototype.forEach.call(files, function (file) { queue.push(file); total += 1; });
        next();
    }
    if (drop) {
        var input = drop.querySelector('[data-galerie-files]');
        input.addEventListener('change', function () { add(input.files); input.value = ''; });
        ['dragenter', 'dragover'].forEach(function (name) {
            drop.addEventListener(name, function (event) { event.preventDefault(); drop.classList.add('is-over'); });
        });
        ['dragleave', 'drop'].forEach(function (name) {
            drop.addEventListener(name, function (event) { event.preventDefault(); drop.classList.remove('is-over'); });
        });
        drop.addEventListener('drop', function (event) { add(event.dataTransfer.files); });
        if (drop.hasAttribute('data-galerie-library')) { onIdle = function () { window.location.reload(); }; }
    }

    var form = root.querySelector('[data-galerie-editor]');
    if (!form) { return; }
    var field = form.querySelector('[data-galerie-json]');
    var state = JSON.parse(field.value);
    var items = state.items.map(function (item) {
        item.title_value = item.own ? item.own_title : item.title;
        item.text_value = item.own ? item.own_text : item.text;
        return item;
    });
    var cover = state.cover_id;
    var list = form.querySelector('[data-galerie-items]');
    var preview = form.querySelector('[data-galerie-preview]');
    var dirty = false, dragged = null;

    function changed() { dirty = true; drawPreview(); }
    function value(name) {
        var checked = form.querySelector('input[name="' + name + '"]:checked');
        return checked ? checked.value : '';
    }
    function move(from, to) {
        if (to < 0 || to >= items.length) { return; }
        items.splice(to, 0, items.splice(from, 1)[0]);
        draw(); changed();
    }
    function captionFields(item) {
        var box = el('div', { 'class': 'galerie-caption' });
        var shared = item.others.length > 0;
        var title = el('input', { type: 'text', maxlength: '150' });
        var text = el('textarea', { rows: '2', maxlength: '2000' });
        var alt = el('input', { type: 'text', maxlength: '150' });
        title.value = item.title_value; text.value = item.text_value; alt.value = item.alt;
        function lock() {
            var locked = !item.own && (shared || !item.editable);
            title.readOnly = locked; text.readOnly = locked; alt.readOnly = !item.editable;
        }
        if (shared) {
            var own = el('input', { type: 'checkbox' });
            own.checked = item.own;
            own.addEventListener('change', function () {
                item.own = own.checked;
                if (!item.own) { item.title_value = title.value = item.title; item.text_value = text.value = item.text; }
                lock(); changed();
            });
            box.appendChild(el('p', { 'class': 'galerie-meta', text: labels.other_albums.replace('%s', item.others.join(', ')) }));
            box.appendChild(el('label', { 'class': 'galerie-check' }, [own, document.createTextNode(' ' + labels.own_caption)]));
        }
        title.addEventListener('input', function () { item.title_value = title.value; changed(); });
        text.addEventListener('input', function () { item.text_value = text.value; changed(); });
        alt.addEventListener('input', function () { item.alt = alt.value; changed(); });
        lock();
        box.appendChild(el('label', { text: labels.caption_title }, [title]));
        box.appendChild(el('label', { text: labels.caption_text }, [text]));
        box.appendChild(el('details', {}, [el('summary', { text: labels.alt }), alt, el('small', { text: labels.alt_help })]));
        return box;
    }
    function draw() {
        list.replaceChildren.apply(list, items.map(function (item, index) {
            var image = el('img', { src: item.thumb, alt: '', loading: 'lazy', title: labels.focus });
            image.style.objectPosition = item.focus_x + '% ' + item.focus_y + '%';
            // Un clic sur la vignette choisit la partie qui reste visible quand l'image est recadrée.
            image.addEventListener('click', function (event) {
                var box = image.getBoundingClientRect();
                item.focus_x = Math.round(100 * (event.clientX - box.left) / box.width);
                item.focus_y = Math.round(100 * (event.clientY - box.top) / box.height);
                image.style.objectPosition = item.focus_x + '% ' + item.focus_y + '%';
                changed();
            });
            var handle = el('span', { 'class': 'galerie-handle', draggable: 'true', title: labels.drag, 'aria-hidden': 'true', text: '⠿' });
            var tools = el('div', { 'class': 'galerie-actions' }, [
                button(labels.up, function () { move(index, index - 1); }),
                button(labels.down, function () { move(index, index + 1); }),
                button(labels.rotate, function () {
                    send('Admin-galerie-rotate.html', { id: item.id }).then(function (result) {
                        item.thumb = result.image.thumb; item.large = result.image.large;
                        item.width = result.image.width; item.height = result.image.height;
                        draw(); drawPreview();
                        if (result.albums.length > 1) { window.alert(labels.other_albums.replace('%s', result.albums.join(', '))); }
                    }).catch(function (error) { window.alert(error.message); });
                }),
                button(cover === item.id ? labels.is_cover : labels.cover, function () { cover = item.id; draw(); changed(); }),
                button(labels.remove, function () {
                    items.splice(index, 1);
                    if (cover === item.id) { cover = null; }
                    draw(); changed();
                }, 'button-danger')
            ]);
            var row = el('li', { 'class': 'galerie-item' }, [handle, image, el('div', {}, [captionFields(item), tools])]);
            handle.addEventListener('dragstart', function (event) {
                dragged = index;
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', String(index));
                event.dataTransfer.setDragImage(row, 10, 10);
            });
            row.addEventListener('dragover', function (event) { if (dragged !== null) { event.preventDefault(); } });
            row.addEventListener('drop', function (event) {
                if (dragged === null) { return; }
                event.preventDefault();
                var from = dragged; dragged = null;
                move(from, index);
            });
            handle.addEventListener('dragend', function () { dragged = null; });
            return row;
        }));
    }
    function drawPreview() {
        var sort = value('sort');
        var shown = items.slice();
        if (sort === 'added') { shown.sort(function (a, b) { return b.id - a.id; }); }
        if (sort === 'title') { shown.sort(function (a, b) { return a.title_value.localeCompare(b.title_value); }); }
        var captions = value('captions');
        var grid = el('ul', { 'class': 'p3-gallery is-' + value('crop') + ' is-' + value('size') + ' is-captions-' + captions });
        shown.forEach(function (item) {
            var image = el('img', { src: item.thumb, alt: '' });
            image.style.objectPosition = item.focus_x + '% ' + item.focus_y + '%';
            var figure = el('figure', {}, [image]);
            if (captions === 'below' && (item.title_value || item.text_value)) {
                figure.appendChild(el('figcaption', {}, [el('strong', { text: item.title_value }), el('span', { text: item.text_value })]));
            }
            grid.appendChild(el('li', {}, [figure]));
        });
        preview.replaceChildren(grid);
    }

    onImage = function (image) {
        if (items.some(function (item) { return item.id === image.id; })) { return; }
        image.focus_x = 50; image.focus_y = 50; image.own = false; image.others = image.others || []; image.editable = true;
        image.title_value = image.title; image.text_value = image.text;
        items.push(image);
        draw(); changed();
    };

    form.querySelectorAll('[data-galerie-preset]').forEach(function (node) {
        node.addEventListener('click', function () {
            var values = node.getAttribute('data-galerie-preset').split(',');
            ['crop', 'size', 'captions'].forEach(function (name, index) {
                form.querySelector('input[name="' + name + '"][value="' + values[index] + '"]').checked = true;
            });
            changed();
        });
    });
    form.querySelectorAll('[data-galerie-device]').forEach(function (node) {
        node.addEventListener('click', function () {
            preview.classList.toggle('is-phone', node.getAttribute('data-galerie-device') === 'phone');
            form.querySelectorAll('[data-galerie-device]').forEach(function (other) { other.setAttribute('aria-pressed', String(other === node)); });
        });
    });
    form.addEventListener('change', function (event) {
        dirty = true;
        if (event.target.name === 'people') { form.querySelector('[data-galerie-rights]').hidden = !event.target.checked; }
        drawPreview();
    });
    form.addEventListener('input', function () { dirty = true; });
    form.addEventListener('submit', function () {
        dirty = false;
        field.value = JSON.stringify({
            cover_id: cover,
            items: items.map(function (item) {
                return { image_id: item.id, focus_x: item.focus_x, focus_y: item.focus_y, own: item.own,
                    title: item.title_value, text: item.text_value, alt: item.alt, library: item.editable };
            })
        });
    });
    window.addEventListener('beforeunload', function (event) {
        if (dirty) { event.preventDefault(); event.returnValue = labels.leave; }
    });

    var picker = root.querySelector('[data-galerie-picker]');
    var pickerList = picker.querySelector('[data-galerie-picker-list]');
    var pickerMore = picker.querySelector('[data-galerie-picker-more]');
    var pickerSearch = picker.querySelector('[data-galerie-picker-search]');
    var page = 1, chosen = {}, timer = null;
    function load(reset) {
        if (reset) { page = 1; }
        send('Admin-galerie-picker.html', { q: pickerSearch.value, page: page }).then(function (result) {
            if (reset) { pickerList.replaceChildren(); }
            result.images.forEach(function (image) {
                var box = el('input', { type: 'checkbox' });
                box.checked = !!chosen[image.id];
                box.disabled = items.some(function (item) { return item.id === image.id; });
                box.addEventListener('change', function () { if (box.checked) { chosen[image.id] = image; } else { delete chosen[image.id]; } });
                pickerList.appendChild(el('li', {}, [el('label', {}, [el('img', { src: image.thumb, alt: image.title || image.name }), box])]));
            });
            pickerMore.hidden = result.page >= result.pages;
        }).catch(function (error) { window.alert(error.message); });
    }
    form.querySelector('[data-galerie-pick]').addEventListener('click', function () { chosen = {}; picker.showModal(); load(true); });
    pickerSearch.addEventListener('input', function () { window.clearTimeout(timer); timer = window.setTimeout(function () { load(true); }, 250); });
    pickerMore.addEventListener('click', function () { page += 1; load(false); });
    picker.querySelector('[data-galerie-picker-add]').addEventListener('click', function () {
        Object.keys(chosen).forEach(function (id) { onImage(chosen[id]); });
        picker.close();
    });
    picker.querySelector('[data-galerie-picker-close]').addEventListener('click', function () { picker.close(); });

    draw();
    drawPreview();
}());
