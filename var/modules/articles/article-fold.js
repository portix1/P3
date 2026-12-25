/* Réponses repliables : un lien direct ouvre la réponse, l'impression les ouvre toutes. */
(function () {
    'use strict';
    function openTarget() {
        var id = window.location.hash.slice(1);
        try { id = decodeURIComponent(id); } catch (error) { return; }
        var target = id ? document.getElementById(id) : null;
        var details = target ? target.closest('details.p3-fold') : null;
        if (details && !details.open) { details.open = true; target.scrollIntoView(); }
    }
    window.addEventListener('hashchange', openTarget);
    window.addEventListener('beforeprint', function () {
        document.querySelectorAll('details.p3-fold:not([open])').forEach(function (node) {
            node.open = true;
            node.setAttribute('data-p3-print', '');
        });
    });
    window.addEventListener('afterprint', function () {
        document.querySelectorAll('details[data-p3-print]').forEach(function (node) {
            node.open = false;
            node.removeAttribute('data-p3-print');
        });
    });
    openTarget();
}());
