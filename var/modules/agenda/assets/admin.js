(function () {
    'use strict';
    // Effacement définitif : demander confirmation avant l'envoi.
    document.addEventListener('submit', function (event) {
        var message = event.target.getAttribute('data-agenda-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
        }
    });

    var form = document.querySelector('.agenda-form');
    if (!form) {
        return;
    }

    // N'affiche que les champs utiles au choix fait. Sans script, tout reste visible.
    function refresh() {
        form.querySelectorAll('[data-show-for]').forEach(function (block) {
            var rule = block.getAttribute('data-show-for').split('=');
            var field = form.elements[rule[0]];
            var value = field ? field.value : '';
            block.hidden = rule[1].split('|').indexOf(value) === -1;
        });
    }
    form.addEventListener('change', refresh);
    refresh();

    var list = form.querySelector('[data-agenda-dates]');
    var template = form.querySelector('[data-agenda-template]');
    var add = form.querySelector('[data-agenda-add]');
    var next = list.querySelectorAll('[data-agenda-date]').length;

    function showRemove() {
        form.querySelectorAll('[data-agenda-remove]').forEach(function (button) {
            button.hidden = false;
        });
    }
    add.hidden = false;
    add.addEventListener('click', function () {
        var holder = document.createElement('div');
        holder.innerHTML = template.innerHTML.split('__key__').join(String(next++));
        var row = holder.firstElementChild;
        var previous = list.querySelector('[data-agenda-date]:last-child input[type="time"]');
        list.appendChild(row);
        if (previous) {
            row.querySelector('input[type="time"]').value = previous.value;
        }
        showRemove();
        row.querySelector('input[type="date"]').focus();
    });
    list.addEventListener('click', function (event) {
        var button = event.target.closest('[data-agenda-remove]');
        if (button) {
            button.closest('[data-agenda-date]').remove();
        }
    });
    showRemove();
})();
