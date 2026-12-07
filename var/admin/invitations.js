/* "Copier le lien" button of the invitation screen. */
(function () {
    'use strict';
    document.querySelectorAll('[data-copy-target]').forEach(function (button) {
        button.addEventListener('click', function () {
            var field = document.getElementById(button.getAttribute('data-copy-target'));
            if (!field) { return; }
            field.focus();
            field.select();
            var done = function () { button.textContent = button.getAttribute('data-copied'); };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(field.value).then(done, function () { document.execCommand('copy'); done(); });
            } else {
                document.execCommand('copy');
                done();
            }
        });
    });
})();
