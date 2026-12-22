// 1.5.9 : description vide, les premières phrases du texte sont proposées. Rien n'est écrit sans « Reprendre ».
(function () {
  'use strict';
  var box = document.querySelector('[data-summary-suggestion]');
  var summary = document.getElementById('article-summary');
  var body = document.getElementById('article-body');
  if (!box || !summary || !body) { return; }
  var quote = box.querySelector('q');
  var button = box.querySelector('button');

  function plainText() {
    var surface = body.parentNode.querySelector('.portix-editor-surface');
    var html = surface && surface.innerHTML.trim() !== '' ? surface.innerHTML : body.value;
    var doc = new DOMParser().parseFromString(html.replace(/<\/(p|h[1-6]|li|div)>|<br\s*\/?>/gi, '$& '), 'text/html');
    return (doc.body.textContent || '').replace(/\s+/g, ' ').trim();
  }

  function suggestion() {
    var text = plainText();
    var limit = summary.maxLength > 0 ? summary.maxLength : 170;
    var sentences = text.match(/[^.!?…]+[.!?…]+(\s|$)/g) || [];
    var result = '';
    for (var i = 0; i < sentences.length; i++) {
      if ((result + sentences[i]).trim().length > limit) { break; }
      result += sentences[i];
    }
    result = result.trim();
    if (result === '' && text !== '') {
      result = text.length <= limit ? text : text.slice(0, limit - 1).replace(/\s+\S*$/, '') + '…';
    }
    return result;
  }

  function refresh() {
    var proposal = summary.value.trim() === '' ? suggestion() : '';
    quote.textContent = proposal;
    box.hidden = proposal === '';
  }

  var options = summary.closest('details');
  if (options) { options.addEventListener('toggle', refresh); }
  summary.addEventListener('input', refresh);
  button.addEventListener('click', function () {
    summary.value = quote.textContent;
    summary.dispatchEvent(new Event('input', {bubbles: true}));
    summary.focus();
  });
  window.addEventListener('load', refresh);
}());
