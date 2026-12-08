/* Live check of a "new password" form (invitation and password reset pages): the button stays disabled
   until the password has 12 characters or more and both fields match. Without JavaScript the button
   works and the server checks the same rules. Colours are set here so they work with every theme. */
(function () {
    'use strict';
    var form = document.querySelector('[data-password-form]');
    if (!form) { return; }
    var first = form.querySelector('input[name="pass1"]');
    var second = form.querySelector('input[name="pass2"]');
    var out = form.querySelector('[data-password-match]');
    var submit = form.querySelector('button[type="submit"]');
    if (!first || !second || !out || !submit) { return; }
    var MIN = 12;
    var STYLES = {
        bad: {color: '#8a1c1c', backgroundColor: '#fdeaea', borderColor: '#d64545'},
        ok: {color: '#14532d', backgroundColor: '#e6f6ec', borderColor: '#2f9e5a'}
    };
    function show(text, kind) {
        out.textContent = text;
        out.className = 'password-match' + (kind ? ' is-' + kind : '');
        out.style.color = kind ? STYLES[kind].color : '';
        out.style.backgroundColor = kind ? STYLES[kind].backgroundColor : '';
        out.style.border = kind ? '1px solid ' + STYLES[kind].borderColor : '';
        out.style.borderRadius = kind ? '4px' : '';
        out.style.padding = kind ? '.35em .6em' : '';
        out.style.fontWeight = kind ? '600' : '';
    }
    function check() {
        var a = first.value, b = second.value, ok = false;
        if (a === '' && b === '') {
            show('', '');
        } else if (a.length < MIN) {
            show(form.getAttribute('data-short'), 'bad');
        } else if (b === '') {
            show('', '');
        } else if (a === b) {
            show(form.getAttribute('data-same'), 'ok');
            ok = true;
        } else {
            show(form.getAttribute('data-different'), 'bad');
        }
        submit.disabled = !ok;
        return ok;
    }
    first.addEventListener('input', check);
    second.addEventListener('input', check);
    form.addEventListener('submit', function (event) {
        if (!check()) { event.preventDefault(); (first.value.length < MIN ? first : second).focus(); }
    });
    check();
})();
