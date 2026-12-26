(function () {
    'use strict';
    document.querySelectorAll('[data-newsletter-width]').forEach(function (button) {
        button.addEventListener('click', function () {
            var frame = document.querySelector('.newsletter-preview');
            if (frame) { frame.style.width = button.getAttribute('data-newsletter-width') + 'px'; }
        });
    });
    // L'écran de suivi fait avancer l'envoi tant qu'il reste ouvert, puis se recharge.
    var tick = document.querySelector('[data-newsletter-tick]');
    if (!tick) { return; }
    var run = function () {
        var body = new URLSearchParams({ csrf_token: tick.getAttribute('data-newsletter-tick') });
        fetch('Admin-newsletter-tick.html', { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (result) {
                if (result.changed) { window.location.reload(); return; }
                window.setTimeout(run, 30000);
            })
            .catch(function () { window.setTimeout(run, 60000); });
    };
    window.setTimeout(run, 2000);
}());
