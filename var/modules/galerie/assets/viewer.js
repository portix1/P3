/* Visionneuse de la galerie : précédent, suivant, flèches et glissement au doigt. */
(function () {
    'use strict';
    var dialog, image, title, text, count, previous, next, group = [], index = 0, opener = null;

    function node(tag, className, parent) {
        var element = document.createElement(tag);
        if (className) { element.className = className; }
        if (parent) { parent.appendChild(element); }
        return element;
    }
    function control(label, symbol, parent, action) {
        var button = node('button', '', parent);
        button.type = 'button';
        button.textContent = symbol;
        button.setAttribute('aria-label', label);
        button.addEventListener('click', action);
        return button;
    }
    function build(labels) {
        dialog = node('dialog', 'p3-viewer', document.body);
        var bar = node('div', 'p3-viewer-bar', dialog);
        count = node('span', '', bar);
        count.setAttribute('aria-live', 'polite');
        var tools = node('div', '', bar);
        previous = control(labels.getAttribute('data-prev'), '←', tools, function () { show(index - 1); });
        next = control(labels.getAttribute('data-next'), '→', tools, function () { show(index + 1); });
        control(labels.getAttribute('data-close'), '✕', tools, function () { dialog.close(); });
        var stage = node('div', 'p3-viewer-stage', dialog);
        image = node('img', '', stage);
        var caption = node('div', 'p3-viewer-caption', dialog);
        title = node('strong', '', caption);
        text = node('span', '', caption);
        dialog.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowLeft') { event.preventDefault(); show(index - 1); }
            if (event.key === 'ArrowRight') { event.preventDefault(); show(index + 1); }
        });
        var startX = null, startY = 0;
        stage.addEventListener('pointerdown', function (event) { startX = event.isPrimary ? event.clientX : null; startY = event.clientY; });
        stage.addEventListener('pointerup', function (event) {
            if (startX === null) { return; }
            var x = event.clientX - startX, y = event.clientY - startY;
            startX = null;
            if (Math.abs(x) > 50 && Math.abs(x) > Math.abs(y)) { show(index + (x < 0 ? 1 : -1)); }
        });
        dialog.addEventListener('close', function () { if (opener) { opener.focus(); } });
    }
    function show(position) {
        if (position < 0 || position >= group.length) { return; }
        index = position;
        var link = group[index];
        var thumb = link.querySelector('img');
        image.src = link.href;
        image.alt = thumb ? thumb.alt : '';
        title.textContent = link.getAttribute('data-title') || '';
        text.textContent = link.getAttribute('data-text') || '';
        count.textContent = dialog.labels.replace('%1$d', String(index + 1)).replace('%2$d', String(group.length));
        previous.disabled = index === 0;
        next.disabled = index === group.length - 1;
        // Seules les deux voisines sont préparées à l'avance.
        [index - 1, index + 1].forEach(function (near) { if (group[near]) { new Image().src = group[near].href; } });
    }
    document.addEventListener('click', function (event) {
        var link = event.target.closest ? event.target.closest('a[data-p3-gallery]') : null;
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || !window.HTMLDialogElement) { return; }
        event.preventDefault();
        var labels = link.closest('.p3-gallery');
        if (!dialog) { build(labels); }
        dialog.labels = labels.getAttribute('data-count');
        dialog.setAttribute('aria-label', labels.getAttribute('data-label'));
        group = Array.prototype.slice.call(document.querySelectorAll('a[data-p3-gallery="' + link.getAttribute('data-p3-gallery') + '"]'));
        opener = link;
        dialog.showModal();
        show(group.indexOf(link));
    });
}());
