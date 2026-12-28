// Interrupteurs du back-office : rappelle qu'un changement n'est pas encore enregistré.
// L'apparence vient de style.css ; ce script n'ajoute que la mention, retirée si l'on revient en arrière.
(() => {
  'use strict';
  const text = document.body.dataset.switchUnsaved;
  if (!text) return;
  const switches = 'input[type="checkbox"]:not([name$="[]"], [name^="confirm"], [required], [data-contact-all], .keep-checkbox)';

  const refresh = (input) => {
    const place = input.closest('label') || input.parentElement;
    const note = place.querySelector('.switch-unsaved');
    if (input.checked === input.defaultChecked) {
      if (note) note.remove();
    } else if (!note) {
      const added = document.createElement('small');
      added.className = 'switch-unsaved';
      added.setAttribute('role', 'status');
      // Libellé après l'interrupteur : la mention le suit. Libellé avant : elle se place sous l'interrupteur.
      const next = input.nextElementSibling;
      if (next?.matches('span')) next.append(added); else input.after(added);
      added.textContent = text;
    }
  };

  document.addEventListener('change', (event) => {
    if (event.target.matches?.(switches) && event.target.form?.method === 'post') refresh(event.target);
  });
  // « Annuler » d'un formulaire remet les valeurs d'origine juste après l'évènement.
  document.addEventListener('reset', (event) => {
    setTimeout(() => event.target.querySelectorAll(switches).forEach(refresh));
  });
})();
