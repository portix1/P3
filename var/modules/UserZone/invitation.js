/* Invitation page: the button stays disabled until the password has 12 characters or more and both
   fields match. Without JavaScript the button works and the server checks the same rules. */
(function () {
    'use strict';
    var form = document.querySelector('[data-invitation-form]');
    if (!form) { return; }
    var first = form.querySelector('#invitation-pass1');
    var second = form.querySelector('#invitation-pass2');
    var out = form.querySelector('[data-invitation-match]');
    var submit = form.querySelector('button[type="submit"]');
    var MIN = 12;
    var touched = false;
    function check() {
        var a = first.value, b = second.value, text = '', ok = false;
        if (a.length < MIN) {
            // Do not scold while the first password is still being typed.
            if (a !== '' && (touched || b !== '')) { text = form.getAttribute('data-short'); }
        } else if (b === '') {
            text = '';
        } else if (a === b) {
            text = form.getAttribute('data-same');
            ok = true;
        } else {
            text = form.getAttribute('data-different');
        }
        out.textContent = text;
        out.className = 'invitation-match ' + (text === '' ? '' : (ok ? 'is-ok' : 'is-bad'));
        submit.disabled = !ok;
        return ok;
    }
    first.addEventListener('input', check);
    second.addEventListener('input', check);
    first.addEventListener('blur', function () { touched = true; check(); });
    form.addEventListener('submit', function (event) {
        if (!check()) { event.preventDefault(); (first.value.length < MIN ? first : second).focus(); }
    });
    check();
})();
