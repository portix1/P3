/* Display-only enhancement; original editorial links and media stay intact. */
(function () {
 'use strict';
 var mobile = window.matchMedia('(max-width: 900px), (hover: none) and (pointer: coarse)');
 function listen(query, fn) {
  if (query.addEventListener) query.addEventListener('change', fn);
  else if (query.addListener) query.addListener(fn);
 }
 // The shared engine may use a narrower breakpoint: keep the same navigation
 // interaction on wide touch screens without running two click handlers.
 var toggle = document.querySelector('.nav-toggle');
 var nav = document.getElementById('main-navigation');
 if (toggle && nav) {
  toggle.addEventListener('click', function (event) {
   if (!mobile.matches) return;
   event.preventDefault(); event.stopImmediatePropagation();
   var opened = nav.classList.toggle('is-open');
   toggle.setAttribute('aria-expanded', opened ? 'true' : 'false');
  }, true);
  function closeNavigation(restoreFocus) {
   nav.classList.remove('is-open');
   toggle.setAttribute('aria-expanded', 'false');
   if (nav) nav.querySelectorAll('.is-submenu-open').forEach(function (e) { e.classList.remove('is-submenu-open'); });
   if (nav) nav.querySelectorAll('[data-submenu-toggle]').forEach(function (e) { e.setAttribute('aria-expanded','false'); });
   if (restoreFocus) toggle.focus();
  }
  document.addEventListener('keydown', function (event) {
   if (event.key === 'Escape' && nav.classList.contains('is-open') && !nav.querySelector('.is-submenu-open')) closeNavigation(true);
  });
  document.addEventListener('click', function (event) {
   if (nav.classList.contains('is-open') && !nav.contains(event.target) && !toggle.contains(event.target)) closeNavigation(false);
  });
  listen(mobile, function () { if (!mobile.matches) closeNavigation(false); });
 }
 // Menus de rubriques : clic sur le titre = navigation ; clic sur la flèche = déploiement.
 // Garde une seule branche ouverte par niveau et protège contre les gestionnaires globaux P3.
 if (nav) {
  function childrenMenu(parent) {
   return Array.prototype.find.call(parent.children, function (child) {
    return child.classList && child.classList.contains('navigation-submenu');
   });
  }
  function collapse(branch) {
   branch.classList.remove('is-submenu-open');
   var row = Array.prototype.find.call(branch.children, function (child) {
    return child.classList && child.classList.contains('navigation-link-row');
   });
   var button = row && row.querySelector('[data-submenu-toggle]');
   if (button) button.setAttribute('aria-expanded', 'false');
   var nested = childrenMenu(branch);
   if (nested) nested.querySelectorAll('.has-submenu').forEach(collapse);
  }
  function closeAllSubmenus() {
   nav.querySelectorAll('.has-submenu').forEach(collapse);
  }
  nav.addEventListener('click', function (event) {
   var button = event.target.closest('[data-submenu-toggle]');
   if (!button || !nav.contains(button)) return;
   var branch = button.closest('.has-submenu');
   if (!branch) return;
   var isOpen = branch.classList.contains('is-submenu-open');
   var siblings = branch.parentElement;
   if (siblings) Array.prototype.forEach.call(siblings.children, function (other) {
    if (other !== branch && other.classList && other.classList.contains('has-submenu')) collapse(other);
   });
   if (isOpen) collapse(branch);
   else {
    branch.classList.add('is-submenu-open');
    button.setAttribute('aria-expanded', 'true');
   }
   event.preventDefault();
   event.stopImmediatePropagation();
  }, true);
  document.addEventListener('click', function (event) {
   if (!nav.contains(event.target)) closeAllSubmenus();
  });
  document.addEventListener('keydown', function (event) {
   if (event.key !== 'Escape') return;
   var opened = Array.prototype.filter.call(nav.querySelectorAll('.is-submenu-open'), function (e) {
    return e.classList.contains('has-submenu');
   });
   if (!opened.length) return;
   var deepest = opened[opened.length - 1];
   var button = deepest.querySelector('.navigation-link-row > [data-submenu-toggle]');
   collapse(deepest);
   if (button && (!mobile.matches || !nav.classList.contains('is-open'))) button.focus();
   event.preventDefault();
  });
  listen(mobile, closeAllSubmenus);
 }
 var root = document.querySelector('.article-reading');
 if (!root) return;
 if (mobile.matches) {
  root.querySelectorAll('.article-heading-toc details, .article-series details').forEach(function (d) { d.open = false; });
 }
 root.querySelectorAll('.news-rich-text table').forEach(function (table) {
  if (table.closest('.article-table-scroll')) return;
  var wrap = document.createElement('div');
  wrap.className = 'article-table-scroll'; wrap.tabIndex = 0;
  wrap.setAttribute('role', 'region');
  wrap.setAttribute('aria-label', table.caption && table.caption.textContent.trim() || 'Tableau — défilement horizontal');
  table.parentNode.insertBefore(wrap, table); wrap.appendChild(table);
 });
 // Les images s’agrandissent avec la fonction commune de P3 (var/editor/image-zoom.js).
})();
