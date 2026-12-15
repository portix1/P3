// P3 1.5.1 : après « Valider les tâches restantes », chaque tâche en file est rejouée par sa propre page, dans
// l'ordre, une à la fois. Le serveur n'accepte que les tâches du lot que le mot de passe vient d'autoriser et
// répond par un compte rendu (JSON) ; une tâche refusée n'arrête pas les suivantes.
(function () {
  'use strict';
  var box = document.querySelector('[data-p3-task-replay]');
  if (!box) { return; }
  var items = Array.prototype.slice.call(box.querySelectorAll('li[data-task]'));
  var summary = box.querySelector('[data-task-summary]');
  var failures = 0;

  function show(item, ok, message) {
    item.classList.add(ok ? 'is-done' : 'is-failed');
    var result = item.querySelector('[data-task-result]');
    var label = ok ? (box.dataset.done || 'Effectuée') : (box.dataset.failed || 'Non effectuée');
    result.textContent = message ? label + ' : ' + message : label;
  }

  function next(index) {
    if (index >= items.length) {
      if (summary) { summary.textContent = box.dataset.finished || ''; }
      return;
    }
    var item = items[index];
    var body = new URLSearchParams();
    body.set('csrf_token', box.dataset.csrf || '');
    body.set('p3_task', item.dataset.task);
    fetch(new URL(item.dataset.url, document.baseURI), {method: 'POST', credentials: 'same-origin', body: body,
      headers: {'Accept': 'application/json'}})
      .then(function (response) {
        return response.json().then(function (answer) { return answer; }, function () { return {ok: response.ok, message: ''}; });
      })
      .then(function (answer) {
        if (!answer.ok) { failures++; }
        show(item, !!answer.ok, answer.message || '');
      }, function () { failures++; show(item, false, ''); })
      .then(function () { next(index + 1); });
  }
  next(0);
})();
