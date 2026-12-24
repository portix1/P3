(function () {
    'use strict';
    var base = 'var/templates/p3-vitrine/assets/habit-';
    var habits = document.querySelector('[data-habits]');
    if (habits) {
        var image = habits.querySelector('[data-habit-image]');
        var buttons = habits.querySelectorAll('[data-habit]');
        buttons.forEach(function (button) {
            button.addEventListener('pointerenter', function () { new Image().src = base + button.dataset.habit + '.webp'; }, { once: true });
            button.addEventListener('click', function () {
                buttons.forEach(function (other) { other.setAttribute('aria-pressed', other === button ? 'true' : 'false'); });
                image.src = base + button.dataset.habit + '.webp';
                image.alt = 'Le site d’exemple « Terre & Four », habillé avec le thème ' + button.textContent.trim();
                habits.classList.add('was-used');
            });
        });
    }

    var root = document.documentElement;
    var tuner = document.querySelector('[data-tuner]');
    if (tuner) {
        var apply = function () {
            var data = new FormData(tuner);
            root.style.setProperty('--brand', data.get('brand'));
            root.style.setProperty('--radius', data.get('radius') + 'px');
            if (data.get('font')) { root.style.setProperty('--display', data.get('font')); } else { root.style.removeProperty('--display'); }
        };
        tuner.addEventListener('input', apply);
        tuner.addEventListener('submit', function (event) { event.preventDefault(); });
        tuner.addEventListener('reset', function () {
            ['--brand', '--radius', '--display'].forEach(function (name) { root.style.removeProperty(name); });
        });
    }

    // Sommaire du guide ouvert d'office quand il a sa colonne.
    var parts = document.querySelector('.article-series details');
    if (parts && window.matchMedia('(min-width: 1080px)').matches) { parts.open = true; }
}());
