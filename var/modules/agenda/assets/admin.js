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
    function newRow() {
        var holder = document.createElement('div');
        holder.innerHTML = template.innerHTML.split('__key__').join(String(next++));
        var row = holder.firstElementChild;
        list.appendChild(row);
        return row;
    }
    add.addEventListener('click', function () {
        var previous = list.querySelector('[data-agenda-date]:last-child input[type="time"]');
        var row = newRow();
        if (previous) {
            row.querySelector('input[type="time"]').value = previous.value;
        }
        showRemove();
        row.querySelector('input[type="date"]').focus();
    });
    // Séances qui reviennent : calculées ici, puis enregistrées comme des séances ordinaires.
    var repeat = form.querySelector('[data-agenda-repeat]');
    var MAXIMUM = 100;

    function dateInput(row) {
        return row.querySelector('input[type="date"]');
    }

    function firstRow() {
        var found = null;
        list.querySelectorAll('[data-agenda-date]').forEach(function (row) {
            var value = dateInput(row).value;
            if (value && (!found || value < dateInput(found).value)) {
                found = row;
            }
        });
        return found;
    }

    function parse(value) {
        var parts = value.split('-').map(Number);
        return new Date(Date.UTC(parts[0], parts[1] - 1, parts[2]));
    }

    function iso(date) {
        return date.toISOString().slice(0, 10);
    }

    function rank(date) {
        return Math.ceil(date.getUTCDate() / 7);
    }

    // Le n-ième (ou le dernier, n = 0) jour de semaine d'un mois.
    function weekdayOfMonth(year, month, weekday, n) {
        if (n === 0) {
            var last = new Date(Date.UTC(year, month + 1, 0));
            last.setUTCDate(last.getUTCDate() - (last.getUTCDay() - weekday + 7) % 7);
            return last;
        }
        var first = new Date(Date.UTC(year, month, 1));
        first.setUTCDate(1 + (weekday - first.getUTCDay() + 7) % 7 + (n - 1) * 7);
        return first;
    }

    function occurrences(start, every, until) {
        var found = [];
        var day = start.getUTCDate();
        var weekday = start.getUTCDay();
        var n = rank(start) > 4 ? 0 : rank(start);
        for (var step = 1; step <= 600; step++) {
            var next;
            if (every === 'week' || every === 'fortnight') {
                next = new Date(start.getTime() + step * (every === 'week' ? 7 : 14) * 86400000);
            } else if (every === 'month_day') {
                next = new Date(Date.UTC(start.getUTCFullYear(), start.getUTCMonth() + step, day));
            } else {
                next = weekdayOfMonth(start.getUTCFullYear(), start.getUTCMonth() + step, weekday, every === 'month_last' ? 0 : n);
            }
            if (next > until) {
                break;
            }
            // Un mois sans 31 (ou sans 30) est passé.
            if (every !== 'month_day' || next.getUTCDate() === day) {
                found.push(iso(next));
            }
        }
        return found;
    }

    // Écrit « chaque mois, le 2e mardi » d'après la première date saisie.
    function describe() {
        var row = firstRow();
        var date = row ? parse(dateInput(row).value) : null;
        var ranks = repeat.getAttribute('data-ranks').split('|');
        var weekday = date ? date.toLocaleDateString(document.documentElement.lang || 'fr', { weekday: 'long', timeZone: 'UTC' }) : '…';
        repeat.querySelectorAll('option').forEach(function (option) {
            option.textContent = option.getAttribute('data-label')
                .replace('{day}', weekday)
                .replace('{rank}', date ? ranks[Math.min(rank(date), 4) - 1] : '…')
                .replace('{number}', date ? String(date.getUTCDate()) : '…');
        });
        var every = repeat.querySelector('[data-repeat-every]');
        var fifth = date !== null && rank(date) > 4;
        every.querySelector('option[value="month_weekday"]').disabled = fifth;
        var isLast = date !== null && new Date(date.getTime() + 7 * 86400000).getUTCMonth() !== date.getUTCMonth();
        every.querySelector('option[value="month_last"]').disabled = date !== null && !isLast;
        if (every.selectedOptions[0].disabled) {
            every.value = 'week';
        }
    }

    function apply() {
        var status = repeat.querySelector('[data-repeat-status]');
        var model = firstRow();
        var until = repeat.querySelector('[data-repeat-until]').value;
        if (!model || !until) {
            status.textContent = repeat.getAttribute('data-none');
            return;
        }
        var known = {};
        list.querySelectorAll('[data-agenda-date]').forEach(function (row) {
            known[dateInput(row).value] = true;
            if (!dateInput(row).value && !row.querySelector('input[type="time"]').value) {
                row.remove();
            }
        });
        var time = model.querySelector('input[type="time"]').value;
        var note = model.querySelector('input[name$="[note]"]').value;
        var added = 0;
        var full = false;
        occurrences(parse(dateInput(model).value), repeat.querySelector('[data-repeat-every]').value, parse(until)).forEach(function (day) {
            if (known[day] || full) {
                return;
            }
            if (list.querySelectorAll('[data-agenda-date]').length >= MAXIMUM) {
                full = true;
                return;
            }
            var row = newRow();
            dateInput(row).value = day;
            row.querySelector('input[type="time"]').value = time;
            row.querySelector('input[name$="[note]"]').value = note;
            added++;
        });
        showRemove();
        status.textContent = (added ? repeat.getAttribute('data-added').replace('%d', String(added)) : repeat.getAttribute('data-nothing'))
            + (full ? ' ' + repeat.getAttribute('data-full') : '');
    }

    repeat.hidden = false;
    repeat.addEventListener('toggle', describe);
    list.addEventListener('change', describe);
    repeat.querySelector('[data-repeat-apply]').addEventListener('click', apply);
    describe();
    list.addEventListener('click', function (event) {
        var button = event.target.closest('[data-agenda-remove]');
        if (button) {
            button.closest('[data-agenda-date]').remove();
        }
    });
    showRemove();
})();
