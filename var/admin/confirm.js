// P3 1.5.0 : confirmation du mot de passe pour les actions sensibles de la Configuration.
// P3 1.5.1 : ne sert plus qu'à « Valider les tâches restantes » (voir actionFor) et à P3Confirm.request().
// Un formulaire marqué data-p3-confirm="<action>" (ou, sur une page de la Configuration, tout formulaire
// qui envoie des données et n'est pas marqué data-p3-confirm="none") ouvre une fenêtre qui demande le mot
// de passe. Le mot de passe part en arrière-plan vers Admin-confirm.html ; s'il est bon, le formulaire est
// envoyé tel quel (fichiers compris) avec le jeton reçu ; sinon la fenêtre reste ouverte et la saisie du
// formulaire n'est pas touchée.
(function () {
  'use strict';
  var dialog = document.getElementById('p3-confirm-dialog');
  if (!dialog || typeof dialog.showModal !== 'function') { return; }
  var field = dialog.querySelector('#p3-confirm-password');
  var errorBox = dialog.querySelector('[data-p3-confirm-error]');
  var okButton = dialog.querySelector('[data-p3-confirm-ok]');
  var cancelButton = dialog.querySelector('[data-p3-confirm-cancel]');
  var dialogForm = dialog.querySelector('form');
  var pending = null; // {action, resolve, reject}

  function setError(message) {
    errorBox.textContent = message || '';
    errorBox.hidden = !message;
  }

  function ask(action) {
    return new Promise(function (resolve, reject) {
      pending = {action: action, resolve: resolve, reject: reject};
      field.value = '';
      setError('');
      dialog.showModal();
      field.focus();
    });
  }

  function close(result) {
    var current = pending;
    pending = null;
    if (dialog.open) { dialog.close(); }
    field.value = '';
    if (current) { result ? current.resolve(result) : current.reject(new Error('cancelled')); }
  }

  dialogForm.addEventListener('submit', function (event) {
    event.preventDefault();
    if (!pending || field.value === '') { return; }
    okButton.disabled = true;
    var body = new URLSearchParams();
    body.set('csrf_token', dialog.dataset.csrf || '');
    body.set('confirm_action', pending.action);
    body.set('pass', field.value);
    fetch('Admin-confirm.html', {method: 'POST', credentials: 'same-origin', body: body,
      headers: {'Accept': 'application/json'}})
      .then(function (response) { return response.json().catch(function () { return {ok: false, message: ''}; }); })
      .then(function (answer) {
        okButton.disabled = false;
        if (answer && answer.ok && answer.token) { close(answer.token); return; }
        setError((answer && answer.message) || dialog.dataset.failed || 'Mot de passe incorrect.');
        field.value = '';
        field.focus();
      })
      .catch(function () {
        okButton.disabled = false;
        setError(dialog.dataset.failed || 'Mot de passe incorrect.');
      });
  });
  cancelButton.addEventListener('click', function () { close(null); });
  dialog.addEventListener('cancel', function (event) { event.preventDefault(); close(null); });

  // data-p3-confirm-if="role=admin" : la fenêtre ne s'ouvre que si ce champ a cette valeur ;
  // data-p3-confirm-if="!is_admin" : seulement si cette case est décochée.
  function conditionMet(form) {
    var rule = form.getAttribute('data-p3-confirm-if');
    if (!rule) { return true; }
    if (rule.charAt(0) === '!') {
      var box = form.elements[rule.slice(1)];
      return !!box && !box.checked;
    }
    var parts = rule.split('=');
    var checked = form.querySelector('[name="' + parts[0] + '"]:checked');
    return !!checked && checked.value === parts[1];
  }

  // P3 1.5.1 : les actions protégées ne demandent plus le mot de passe au moment du geste ; le serveur les met
  // en file. Seule la validation des tâches en attente (récapitulatif) ouvre la fenêtre.
  var IMMEDIATE = ['settings.apply'];
  function actionFor(form) {
    var named = form.getAttribute('data-p3-confirm');
    if (!named || IMMEDIATE.indexOf(named) === -1) { return ''; }
    return conditionMet(form) ? named : '';
  }

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement) || (form.method || '').toLowerCase() !== 'post') { return; }
    var action = actionFor(form);
    if (!action) { return; }
    // Le mot de passe vient d'être confirmé pour ce formulaire (un autre script peut le renvoyer, par exemple
    // après sa propre confirmation) : pas de seconde demande pendant la durée de validité du jeton.
    if (form.dataset.p3ConfirmedAt && Date.now() - Number(form.dataset.p3ConfirmedAt) < 110000) { return; }
    event.preventDefault();
    var submitter = event.submitter || null;
    ask(action).then(function (token) {
      var input = form.querySelector('input[name="p3_confirm"]');
      if (!input) {
        input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'p3_confirm';
        form.appendChild(input);
      }
      input.value = token;
      form.dataset.p3ConfirmedAt = String(Date.now());
      if (typeof form.requestSubmit === 'function') { form.requestSubmit(submitter || undefined); } else { form.submit(); }
    }, function () { /* annulé : le formulaire reste tel quel */ });
  }, true);

  window.P3Confirm = {request: ask};
})();
