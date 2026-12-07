/* Live comparison of the two password fields on the invitation page. The server checks again. */
(function () {
    'use strict';
    var form = document.querySelector('[data-invitation-form]');
    if (!form) { return; }
    var first = form.querySelector('#invitation-pass1');
    var second = form.querySelector('#invitation-pass2');
    var out = form.querySelector('[data-invitation-match]');
    var submit = form.querySelector('button[type="submit"]');
    function check() {
        var a = first.value, b = second.value, text = '', ok = false;
        if (b !== '') {
            if (a.length < 12) { text = form.getAttribute('data-short'); }
            else if (a === b) { text = form.getAttribute('data-same'); ok = true; }
            else { text = form.getAttribute('data-different'); }
        }
        out.textContent = text;
        out.className = 'invitation-match ' + (b === '' ? '' : (ok ? 'is-ok' : 'is-bad'));
        submit.disabled = b !== '' && !ok;
    }
    first.addEventListener('input', check);
    second.addEventListener('input', check);
    form.addEventListener('submit', function (event) {
        if (first.value !== second.value) { event.preventDefault(); check(); second.focus(); }
    });
})();
