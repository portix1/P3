// Met en place le contenu du site vitrine depuis une page du site où l'on est déjà connecté.
// Aucun mot de passe ici : les réglages sont déposés dans « Tâches en attente », à valider par un administrateur.
window.vitrine = (source, base = '/') => {
  const log = [];
  const parse = (text) => new DOMParser().parseFromString(text, 'text/html');
  const page = async (path) => parse(await (await fetch(base + path, {cache: 'no-store'})).text());
  const message = (doc) => [...doc.querySelectorAll('main [role=alert], main [role=status], main .status-message, main .message, main .error')]
    .map((node) => node.textContent.replace(/\s+/g, ' ').trim()).filter(Boolean).slice(0, 3).join(' / ');

  /** Reprend un formulaire tel que le site l'affiche, change les champs demandés et l'envoie. */
  const submit = async (path, find, values = {}, files = {}) => {
    const doc = await page(path);
    const form = [...doc.querySelectorAll('form')].find((item) => find(item));
    if (!form) throw new Error('Formulaire introuvable : ' + path + ' ' + message(doc));
    const data = new FormData(form);
    for (const [name, value] of Object.entries(values)) {
      data.delete(name);
      for (const item of [value].flat()) if (item !== null) data.append(name, item);
    }
    for (const [name, file] of Object.entries(files)) data.set(name, file, file.name);
    const answer = await fetch(base + (form.getAttribute('action') || path), {method: 'POST', body: data});
    const result = parse(await answer.text());
    const note = `${answer.status} ${path} ${message(result)}`;
    log.push(note);
    if (!answer.ok) throw new Error(note);
    return result;
  };
  const has = (name, value) => (form) => [...form.elements].some((item) => item.name === name && (value === undefined || item.value === value));
  const content = async () => (await fetch(source + 'content.json', {cache: 'no-store'})).json();
  const blob = async (path, type) => new File([await (await fetch(source + path, {cache: 'no-store'})).arrayBuffer()], path.split('/').pop(), {type});
  const options = (doc, name) => Object.fromEntries([...doc.querySelectorAll(`select[name="${name}"] option`)].map((item) => [item.textContent.replace(/^[—\s]+/, '').trim(), item.value]));

  /** Envoie les images absentes de cette session ; `only` limite l'envoi à certains noms. */
  const images = async (only = null) => {
    const saved = JSON.parse(sessionStorage.getItem('vitrineImages') || '{}');
    const {images: list} = await content();
    const token = (await page('Admin-media.html')).querySelector('[name=csrf_token]').value;
    for (const [name, alt] of Object.entries(list)) {
      if (saved[name] || (only && !only.includes(name))) continue;
      const call = async (fields) => {
        const data = new FormData();
        data.set('csrf_token', token);
        for (const [key, value] of Object.entries(fields)) data.set(key, value);
        const answer = await (await fetch(base + 'Admin-media-api.html', {method: 'POST', body: data})).json();
        if (!answer.ok) throw new Error(name + ' ' + JSON.stringify(answer));
        return answer.result;
      };
      const item = await call({operation: 'upload', file: await blob(`images/${name}.webp`, 'image/webp')});
      const media = item.item || item;
      saved[name] = media.public_path || media.path;
      sessionStorage.setItem('vitrineImages', JSON.stringify(saved));
      await call({operation: 'set_accessibility', id: String(media.id), alt_text: alt});
    }
    return saved;
  };

  const categoryIds = async () => options(await page('Admin-articles-new.html'), 'category_id');
  const category = async (name, slug, parent, description) => {
    const ids = await categoryIds();
    if (!ids[name]) ids[name] = ids[name.replace('’', "'")];
    const path = ids[name] ? `Admin-articles-category-edit-${ids[name]}.html` : 'Admin-articles-category-new.html';
    await submit(path, has('parent_id'), {name, slug, description, parent_id: parent ? (await categoryIds())[parent] : ''});
  };
  const categories = async () => {
    await category('Mode d’emploi', 'mode-d-emploi', '', 'Apprendre P3 image par image : écrire, publier, gérer le site.');
    await category('Rédiger', 'rediger', 'Mode d’emploi', 'De la première connexion à l’article publié, à la page et aux albums d’images, en dix étapes.');
    await category('Administrer', 'administrer', 'Mode d’emploi', 'Installer P3, le régler, l’habiller et l’entretenir, en douze étapes.');
    await category('Guide du développeur', 'guide-du-developpeur', 'Mode d’emploi', 'Comprendre P3, écrire un module, créer un thème.');
    return categoryIds();
  };

  /** L'identifiant de chaque article, lu dans le formulaire de série : il les liste tous. */
  const articleIds = async () => {
    const doc = await page('Admin-articles-series-new.html');
    return Object.fromEntries([...doc.querySelectorAll('[name="parts[]"]')].map((box) => {
      const text = (box.closest('label') || box.parentElement).textContent.replace(/\s+/g, ' ').trim();
      return [text, box.value];
    }));
  };
  const idOf = (ids, title) => (Object.entries(ids).filter(([text]) => text.startsWith(title)).sort(([a], [b]) => a.length - b.length)[0] || [])[1];

  const articles = async (from = 0, to = 99) => {
    const {articles: list} = await content();
    const used = list.slice(from, to).flatMap((item) => [item.cover, ...[...item.body.matchAll(/@@([a-z0-9-]+)@@/g)].map((found) => found[1])]);
    const paths = await images(used);
    const ids = await categoryIds();
    const known = await articleIds();
    for (const item of list.slice(from, to)) {
      const id = idOf(known, item.title);
      const body = item.body.replace(/@@([a-z0-9-]+)@@/g, (all, name) => paths[name]);
      await submit(id ? `Admin-articles-edit-${id}.html` : 'Admin-articles-new.html', has('content'), {
        title: item.title, slug: item.slug, summary: item.summary, category_id: item.category ? ids[item.category] : '', content: body,
        featured_image: paths[item.cover], author_name: 'P3', status: 'published', toc_enabled: null,
      });
    }
    return log.slice(-list.length);
  };

  const series = async () => {
    const {articles: list} = await content();
    const ids = await articleIds();
    const existing = await page('Admin-articles-series.html');
    for (const [title, name] of [['Rédiger avec P3', 'Rédiger'], ['Administrer P3', 'Administrer'], ['Développer pour P3', 'Guide du développeur']]) {
      const parts = list.filter((item) => item.category === name).map((item) => idOf(ids, item.title));
      const link = [...existing.querySelectorAll('a[href*="series-edit"]')].find((node) => (node.closest('tr,li,article') || node).textContent.includes(title));
      const values = {title, 'parts[]': parts};
      parts.forEach((id, index) => { values[`positions[${id}]`] = String(index + 1); });
      await submit(link ? link.getAttribute('href') : 'Admin-articles-series-new.html', has('parts[]'), values);
    }
  };

  /** Les pages d'origine que ce guide remplace passent en brouillon : rien n'est supprimé. */
  const retire = async (titles) => {
    const ids = await articleIds();
    for (const title of titles) {
      const id = idOf(ids, title);
      if (id) await submit(`Admin-articles-edit-${id}.html`, has('content'), {status: 'draft'});
    }
  };

  /** Réglages : ils attendent une validation par mot de passe dans Admin-config-pending.html. */
  const settings = async (packages, identity, menu) => {
    await submit('Admin-config-modules.html', has('userfile'), {}, {userfile: await blob('paquets/' + packages.module, 'application/zip')});
    await submit('Admin-config-themes.html', has('theme_archive'), {}, {theme_archive: await blob('paquets/' + packages.theme, 'application/zip')});
    await submit('Admin-config.html', has('conftitle'), identity);
    await submit('Admin-menu.html', has('menu_action', 'save'), menu);
  };
  /** L'ordre d'affichage du menu et ce qu'il contient, en gardant les liens déjà présents. */
  const menuValues = async (remove, added) => {
    const doc = await page('Admin-menu.html');
    const names = [...doc.querySelectorAll('[name="name[]"]')].map((item) => item.value);
    const drop = names.filter((name) => remove.includes(name));
    return {'delete[]': drop.length ? drop : null, ...(names.includes(added.newname) ? {} : added)};
  };
  const hideCategory = async (name) => submit(`Admin-articles-category-edit-${(await categoryIds())[name]}.html`, has('parent_id'), {is_visible: null});
  const retireNews = async () => {
    const doc = await page('Admin-news.html');
    const links = new Set([...doc.querySelectorAll('a[href*="Admin-news-edit-"]')].map((node) => node.getAttribute('href')));
    for (const link of links) await submit(link, has('title'), {status: 'draft'});
    return links.size;
  };
  const everything = async () => {
    const version = await (await fetch(source + 'paquets/versions.json', {cache: 'no-store'})).json();
    await images(); await categories(); await articles(); await series();
    await retire(['Présentation', 'Installation', 'Administration', 'Guide du rédacteur', 'Diagnostics']);
    if ((await categoryIds()).P3) await hideCategory('P3');
    await retireNews();
    await settings(version, {
      conftitle: 'P3', site_url: location.origin, defpage: 'home.html',
      site_description: 'P3 est un logiciel libre et gratuit pour créer un site web, écrire dedans et le faire vivre à plusieurs, sans connaissances techniques.',
    }, await menuValues(['Téléchargements'], {newname: 'Nouveautés', newurl: 'nouveautes.html', newdescription: 'Les dernières versions de P3, de ses fonctions et de ses thèmes'}));
    return log;
  };
  /** Les pages pour développeurs seules, sans toucher aux réglages ni au reste du site. */
  const developers = async () => {
    const {articles: list} = await content();
    const first = list.findIndex((item) => item.category === 'Guide du développeur');
    const count = list.filter((item) => item.category === 'Guide du développeur').length;
    await categories(); await articles(first, first + count); await series();
    return log;
  };
  return {everything, developers, hideCategory, retireNews, menuValues, log, page, submit, has, message, images, categories, articles, series, retire, settings, articleIds, categoryIds};
};
