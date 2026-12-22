/* P3 : agrandir les images des articles (affichage seulement, le contenu enregistré n'est pas modifié). */
(function () {
 'use strict';
 var script = document.currentScript;
 if (!script) return;
 var text = script.dataset;
 var enabled = text.enabled !== '0';
 var dialogSupported = !!(window.HTMLDialogElement && window.HTMLDialogElement.prototype.showModal);
 var RATIO = 1.3;
 var selector = '.news-body.news-rich-text img, .news-intro.news-rich-text img';
 var imageFile = /\.(?:avif|gif|jpe?g|png|svg|webp)(?:[?#]|$)/i;
 var items = [];

 // Les anciens thèmes Six Cordes installés sur un site portent leur propre popup, attachée à chaque
 // image. Une copie de l'élément ne garde aucun écouteur : un clic n'ouvre ainsi qu'une seule popup.
 function detach(img) {
  var copy = img.cloneNode(true);
  if (copy.classList.contains('reading-zoomable')) {
   copy.classList.remove('reading-zoomable');
   ['tabindex', 'role', 'aria-label'].forEach(function (name) { copy.removeAttribute(name); });
  }
  img.parentNode.replaceChild(copy, img);
  return copy;
 }

 var found = document.querySelectorAll(selector);
 for (var i = 0; i < found.length; i++) {
  var link = found[i].closest('a');
  // Une image placée dans un lien vers une page garde son lien.
  if (link && (link.hasAttribute('download') || !imageFile.test(link.getAttribute('href') || ''))) continue;
  var image = detach(found[i]);
  // Le rédacteur peut refuser l'agrandissement d'une image.
  if (enabled && dialogSupported && !image.closest('[data-zoom="off"]')) items.push({ img: image, link: link, badge: null, active: false });
 }
 if (!items.length) return;

 function path(url) {
  try { return new URL(url, document.baseURI).pathname; } catch (e) { return url; }
 }
 // Largeur de l'original sans le télécharger : le plus grand candidat du srcset, sinon l'image chargée.
 function originalWidth(item) {
  var img = item.img, best = 0;
  (img.getAttribute('srcset') || '').split(',').forEach(function (candidate) {
   var match = /\s(\d+)w\s*$/.exec(candidate);
   if (match) best = Math.max(best, parseInt(match[1], 10));
  });
  return best || (img.complete ? img.naturalWidth : 0);
 }
 function eligible(item) {
  var width = item.img.getBoundingClientRect().width;
  if (!width) return item.active;
  // Lien vers un autre fichier image : la version liée est voulue par l'auteur.
  if (item.link && path(item.link.href) !== path(item.img.getAttribute('src'))) return true;
  return originalWidth(item) >= width * RATIO;
 }

 var layer = document.createElement('div');
 layer.className = 'p3-zoom-badges';
 layer.setAttribute('aria-hidden', 'true');
 document.body.appendChild(layer);
 var icon = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5 21 21M10.5 7.5v6M7.5 10.5h6"/></svg>';

 function setActive(item, active) {
  if (item.active === active) return;
  item.active = active;
  var img = item.img;
  img.classList.toggle('p3-zoomable', active);
  if (!item.link) {
   if (active) {
    img.tabIndex = 0;
    img.setAttribute('role', 'button');
    img.setAttribute('aria-haspopup', 'dialog');
    img.setAttribute('aria-label', (img.alt ? img.alt + ' — ' : '') + text.enlarge);
   } else {
    ['tabindex', 'role', 'aria-haspopup', 'aria-label'].forEach(function (name) { img.removeAttribute(name); });
   }
  }
  if (active && !item.badge) {
   item.badge = document.createElement('span');
   item.badge.className = 'p3-zoom-badge';
   item.badge.innerHTML = icon;
   layer.appendChild(item.badge);
  }
  if (!active && item.badge) item.badge.hidden = true;
 }

 function place(item) {
  if (!item.badge || !item.active) return;
  var box = item.img.getBoundingClientRect();
  var scroller = item.img.closest('.article-table-scroll, .portix-table-scroll');
  var limit = scroller && scroller.getBoundingClientRect();
  var hidden = !box.width || !box.height || (limit && (box.right > limit.right + 1 || box.right < limit.left + 30));
  item.badge.hidden = !!hidden;
  if (hidden) return;
  var origin = layer.getBoundingClientRect();
  item.badge.style.left = (box.right - origin.left - 32) + 'px';
  item.badge.style.top = (box.bottom - origin.top - 32) + 'px';
 }

 var pending = false;
 function refresh() {
  if (pending) return;
  pending = true;
  window.requestAnimationFrame(function () {
   pending = false;
   items.forEach(function (item) { setActive(item, eligible(item)); });
   items.forEach(place);
  });
 }

 var dialog, stage, view, closeButton, caption, openLink, current, natural, zoomed = false, previousOverflow;

 function element(tag, className, parent) {
  var node = document.createElement(tag);
  node.className = className;
  if (parent) parent.appendChild(node);
  return node;
 }

 function createDialog() {
  dialog = element('dialog', 'p3-zoom', document.body);
  dialog.setAttribute('aria-label', text.title);
  var bar = element('div', 'p3-zoom-bar', dialog);
  openLink = element('a', 'p3-zoom-open', bar);
  openLink.textContent = text.open;
  openLink.target = '_blank';
  openLink.rel = 'noopener';
  closeButton = element('button', 'p3-zoom-close', bar);
  closeButton.type = 'button';
  closeButton.textContent = text.close;
  closeButton.addEventListener('click', close);
  stage = element('div', 'p3-zoom-stage', dialog);
  view = element('img', 'p3-zoom-image', stage);
  view.draggable = false;
  view.tabIndex = 0;
  view.setAttribute('role', 'button');
  caption = element('p', 'p3-zoom-caption', dialog);
  dialog.addEventListener('close', restore);
  dialog.addEventListener('cancel', function (event) { event.preventDefault(); close(); });
  var dragged = false, drag = null;
  dialog.addEventListener('click', function (event) {
   if (dragged) { dragged = false; return; }
   if (event.target === view) toggleZoom(event);
   else if (event.target === stage || event.target === dialog) close();
  });
  view.addEventListener('keydown', function (event) {
   if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); toggleZoom(); return; }
   var step = { ArrowLeft: [-80, 0], ArrowRight: [80, 0], ArrowUp: [0, -80], ArrowDown: [0, 80] }[event.key];
   if (step) { event.preventDefault(); stage.scrollLeft += step[0]; stage.scrollTop += step[1]; }
  });
  // Déplacement à la souris ; au doigt, le défilement natif du cadre suffit.
  view.addEventListener('pointerdown', function (event) {
   dragged = false;
   if (event.pointerType !== 'mouse' || event.button !== 0) return;
   event.preventDefault();
   drag = { x: event.clientX, y: event.clientY, left: stage.scrollLeft, top: stage.scrollTop };
   view.setPointerCapture(event.pointerId);
  });
  view.addEventListener('pointermove', function (event) {
   if (!drag) return;
   var x = event.clientX - drag.x, y = event.clientY - drag.y;
   if (Math.abs(x) + Math.abs(y) > 4) dragged = true;
   stage.scrollLeft = drag.left - x;
   stage.scrollTop = drag.top - y;
  });
  ['pointerup', 'pointercancel'].forEach(function (type) {
   view.addEventListener(type, function () { drag = null; });
  });
 }

 // Image ajustée à la fenêtre, sans dépasser l'original, jamais plus petite que dans l'article si la largeur le permet.
 function fittedWidth() {
  var width = stage.clientWidth, height = stage.clientHeight;
  var fit = Math.min(natural.width, width, height * natural.width / natural.height);
  return Math.max(fit, Math.min(current.shown, width, natural.width));
 }
 function layout() {
  if (!dialog || !dialog.open) return;
  var fitted = fittedWidth();
  var zoomable = natural.width > fitted + 1;
  if (!zoomable) zoomed = false;
  var width = zoomed ? natural.width : fitted;
  view.style.width = width + 'px';
  view.style.height = (width * natural.height / natural.width) + 'px';
  view.classList.toggle('is-zoomed', zoomed);
  view.classList.toggle('is-zoomable', zoomable);
  view.setAttribute('aria-label', (view.alt ? view.alt + ' — ' : '') + (zoomed ? text.fit : text.actual));
  if (zoomable) view.setAttribute('aria-pressed', zoomed ? 'true' : 'false');
  else view.removeAttribute('aria-pressed');
 }
 function toggleZoom(event) {
  if (!view.classList.contains('is-zoomable')) return;
  var box = view.getBoundingClientRect(), frame = stage.getBoundingClientRect();
  var pointer = event && event.clientX !== undefined && event.detail !== 0;
  var x = pointer ? (event.clientX - box.left) / box.width : 0.5;
  var y = pointer ? (event.clientY - box.top) / box.height : 0.5;
  zoomed = !zoomed;
  layout();
  var after = view.getBoundingClientRect();
  stage.scrollLeft += after.left + x * after.width - (pointer ? event.clientX : frame.left + frame.width / 2);
  stage.scrollTop += after.top + y * after.height - (pointer ? event.clientY : frame.top + frame.height / 2);
 }

 function open(item) {
  if (!dialog) createDialog();
  var img = item.img;
  var original = item.link ? item.link.href : img.src;
  var placeholder = img.currentSrc || img.src;
  var ratio = img.naturalWidth && img.naturalHeight ? img.naturalHeight / img.naturalWidth
   : img.offsetHeight / Math.max(1, img.offsetWidth);
  var width = originalWidth(item) || img.offsetWidth;
  current = { item: item, shown: img.getBoundingClientRect().width };
  natural = { width: width, height: width * ratio };
  zoomed = false;
  var figure = img.closest('figure'), legend = figure && figure.querySelector('figcaption');
  caption.textContent = (legend ? legend.textContent : img.alt).trim();
  caption.hidden = !caption.textContent;
  view.alt = img.alt;
  view.src = placeholder;
  openLink.href = original;
  previousOverflow = document.documentElement.style.overflow;
  document.documentElement.style.overflow = 'hidden';
  dialog.showModal();
  layout();
  stage.scrollTop = 0;
  stage.scrollLeft = 0;
  closeButton.focus({ preventScroll: true });
  // L'original n'est demandé qu'ici ; la version déjà chargée reste affichée en attendant.
  var full = new Image();
  full.onload = function () {
   if (!current || current.item !== item || !dialog.open) return;
   view.src = original;
   natural = { width: full.naturalWidth || natural.width, height: full.naturalHeight || natural.height };
   layout();
  };
  full.src = original;
 }
 function close() {
  if (dialog && dialog.open) dialog.close();
  restore();
 }
 function restore() {
  if (!current || (dialog && dialog.open)) return;
  var item = current.item;
  current = null;
  document.documentElement.style.overflow = previousOverflow;
  (item.link || item.img).focus({ preventScroll: true });
 }

 items.forEach(function (item) {
  var trigger = item.link || item.img;
  trigger.addEventListener('click', function (event) {
   if (!item.active || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
   event.preventDefault();
   open(item);
  });
  if (!item.link) {
   item.img.addEventListener('keydown', function (event) {
    if (item.active && (event.key === 'Enter' || event.key === ' ')) { event.preventDefault(); open(item); }
   });
  }
  if (!item.img.complete) item.img.addEventListener('load', refresh);
 });
 window.addEventListener('resize', function () { refresh(); layout(); });
 window.addEventListener('load', refresh);
 document.addEventListener('scroll', function (event) { if (event.target !== document) refresh(); }, true);
 if (window.ResizeObserver) {
  var observer = new ResizeObserver(refresh);
  observer.observe(document.body);
  items.forEach(function (item) { observer.observe(item.img); });
 }
 refresh();
})();
