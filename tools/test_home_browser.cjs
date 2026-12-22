// Run against a disposable seeded installation, never production.
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const visitorOptions = {userAgent: 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'};
const base = process.env.HOME_TEST_URL;
if (!base || !/^http:\/\/(127\.0\.0\.1|localhost):\d+\/?$/.test(base)) throw new Error('HOME_TEST_URL must identify a disposable localhost installation');
(async () => {
  const browser = await chromium.launch({headless: true, executablePath: process.env.CHROMIUM_EXECUTABLE, args: ['--no-sandbox']});
  try {
    const context = await browser.newContext(visitorOptions);
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    // The disposable PHP server sometimes closes a connection while the
    // headless browser establishes its first session. Retry only that transient
    // transport error; HTTP errors, missing content and page errors still fail.
    let response;
    for (let attempt = 0; attempt < 3; attempt++) {
      try {
        response = await page.goto(base, {waitUntil: 'load', timeout: 15000});
        break;
      } catch (error) {
        const transient = /ERR_EMPTY_RESPONSE|ERR_CONNECTION_RESET/.test(String(error.message));
        if (!transient || attempt === 2) throw error;
        await page.waitForTimeout(350 * (attempt + 1));
      }
    }
    assert(response, 'Browser did not receive an HTTP response');
    assert.equal(response.status(), 200);
    await page.locator('.home-zone').first().waitFor();
    assert((await page.locator('.home-zone').count()) >= 2);
    assert.equal(await page.locator('.p3-home h1').count(), 0, 'No general title above home zones');
    for (const width of [1280, 1920, 375, 320]) {
      await page.setViewportSize({width, height: 900});
      await page.waitForTimeout(150);
      if (process.env.HOME_SCREENSHOT_DIR) {
        fs.mkdirSync(process.env.HOME_SCREENSHOT_DIR, {recursive:true});
        await page.screenshot({path: path.join(process.env.HOME_SCREENSHOT_DIR, `home-${width}.png`), fullPage:true});
      }
      assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `No horizontal overflow at ${width}`);
      await page.locator('.home-thumbnail img').first().evaluate(image => image.decode());
      const thumbnail = await page.locator('.home-thumbnail').first().evaluate(node => {
        const box=node.getBoundingClientRect();
        return {height:box.height,lineHeight:parseFloat(getComputedStyle(node).lineHeight),float:getComputedStyle(node).cssFloat,fit:getComputedStyle(node.querySelector('img')).objectFit,ratio:box.width/box.height,naturalRatio:node.querySelector('img').naturalWidth/node.querySelector('img').naturalHeight};
      });
      assert.equal(thumbnail.float, 'left', 'Thumbnail floats left');
      assert(Math.abs(thumbnail.height-thumbnail.lineHeight*3)<1, `Thumbnail height follows three text lines at ${width}`);
      assert.equal(thumbnail.fit, 'contain', 'Image proportions preserved');
      assert(Math.abs(thumbnail.ratio-thumbnail.naturalRatio)<.025, 'Thumbnail width follows its natural aspect ratio, not a square box');
      const wraps = await page.locator('.home-items').first().evaluate(node => {
        const probe=document.createElement('article');probe.className='home-item';
        const thumb=document.createElement('span');thumb.className='home-thumbnail';
        const image=document.createElement('img');image.src=document.querySelector('.home-thumbnail img').src;thumb.append(image);
        const paragraph=document.createElement('p');paragraph.textContent='Readable text flows beside the picture then returns below it. '.repeat(15);
        probe.append(thumb,paragraph);node.append(probe);
        try {
          const bounds=probe.getBoundingClientRect(), picture=thumb.getBoundingClientRect();
          const range=document.createRange();range.setStart(paragraph.firstChild,0);range.setEnd(paragraph.firstChild,1);const first=range.getBoundingClientRect();
          let below=false;
          for(let i=0;i<paragraph.textContent.length;i++) {
            range.setStart(paragraph.firstChild,i);range.setEnd(paragraph.firstChild,i+1);const box=range.getBoundingClientRect();
            if(box.y>=picture.bottom && Math.abs(box.x-bounds.x)<2){below=true;break;}
          }
          return first.x>=picture.right && Math.abs(picture.x-bounds.x)<1 && below;
        } finally {probe.remove();}
      });
      assert(wraps, `Text wraps beside and below the left thumbnail at ${width}`);
      const grid = await page.locator('.home-zones').evaluate(node => {
        const zones = [...node.querySelectorAll(':scope > .home-zone:not(.home-kind-text)')];
        return {columns:getComputedStyle(node).gridTemplateColumns.split(' ').length,
          boxes:zones.slice(0,3).map(zone => ({x:zone.getBoundingClientRect().x,y:zone.getBoundingClientRect().y})),
          width:node.getBoundingClientRect().width};
      });
      if (width <= 640) {
        assert.equal(grid.columns, 1, `Single mobile column at ${width}`);
        assert(Math.abs(grid.boxes[0].x-grid.boxes[1].x)<1, 'Mobile zones align in one column');
        assert(grid.boxes[1].y>grid.boxes[0].y, 'Mobile zones retain reading order');
      } else {
        assert(grid.columns>=2 && grid.columns<=3, `${width}: two or three desktop columns (content width ${grid.width})`);
        assert(grid.boxes[1].x>grid.boxes[0].x, 'Desktop zones sit next to one another');
        assert(Math.abs(grid.boxes[1].y-grid.boxes[0].y)<1, 'First desktop row aligns');
      }
    }
    for (const [imageWidth,imageHeight] of [[200,100],[100,200],[100,100]]) {
      const dimensions=await page.locator('.home-items').first().evaluate(async (node,size) => {
        const item=document.createElement('article');item.className='home-item';
        const frame=document.createElement('span');frame.className='home-thumbnail';
        const image=document.createElement('img');image.src='data:image/svg+xml,'+encodeURIComponent(`<svg xmlns="http://www.w3.org/2000/svg" width="${size[0]}" height="${size[1]}"></svg>`);
        frame.append(image);item.append(frame);node.append(item);
        try {await image.decode();const box=image.getBoundingClientRect();return {width:box.width,height:box.height,line:parseFloat(getComputedStyle(image).lineHeight)};}
        finally {item.remove();}
      },[imageWidth,imageHeight]);
      assert(Math.abs(dimensions.height-3*dimensions.line)<1, 'Height follows three lines for portrait, landscape and square images');
      assert(Math.abs(dimensions.width/dimensions.height-imageWidth/imageHeight)<.025, 'Natural image ratio sets thumbnail width');
    }
    await page.setViewportSize({width:1920,height:900});
    for (const [contentWidth,expected] of [[700,2],[1040,3]]) {
      const previous = await page.locator('.p3-home').getAttribute('style');
      await page.locator('.p3-home').evaluate((node,width) => {node.style.width=width+'px';node.style.maxWidth='none';},contentWidth);
      await page.waitForTimeout(50);
      assert.equal(await page.locator('.home-zones').evaluate(node => getComputedStyle(node).gridTemplateColumns.split(' ').length),expected, `${contentWidth}px content: ${expected} columns`);
      await page.locator('.p3-home').evaluate((node,style) => {if(style===null)node.removeAttribute('style');else node.setAttribute('style',style);},previous);
    }
    await page.waitForTimeout(1500);
    assert.equal((await context.cookies()).some(cookie => /^(?:P3SID[a-f0-9]{24}|PHPSESSID)$/.test(cookie.name)), false, 'Measurement must not create a PHP session');
    const direct = await page.locator('[data-home-slot] h3 a').first().getAttribute('href');
    assert(!direct.includes('home-events'), 'Article links remain direct');
    const ticket = await page.locator('[data-home-page]').getAttribute('data-home-ticket');
    assert(ticket.length > 64, 'Human-like visitor receives a measurement ticket');
    const invalid = await context.request.post(base + '/home-events.html', {data: {ticket: ticket + 'bad', page: 'a'.repeat(32), events: [{kind: 'page'}]}});
    assert.equal(invalid.status(), 422);
    const methods = await context.request.get(base + '/home-events.html');
    assert.equal(methods.status(), 405);
    await page.locator('[data-home-slot] h3 a').first().click();
    await page.waitForURL(url => url.pathname !== '/');
    // #68 : sans menu latéral, la carte « Connexion requise » occupe une largeur lisible.
    for (const width of [1280, 320]) {
      await page.setViewportSize({width, height: 800});
      assert.equal((await page.goto(base + '/Admin-home.html')).status(), 403);
      const card = await page.locator('.login-required').evaluate(node => {
        const heading = node.querySelector('h1');
        return {width: node.getBoundingClientRect().width, headingFits: heading.scrollWidth <= heading.clientWidth + 1,
          headingLines: Math.round(heading.getBoundingClientRect().height / parseFloat(getComputedStyle(heading).lineHeight))};
      });
      assert(card.width >= Math.min(560, width - 40), 'Login card width at ' + width + ': ' + JSON.stringify(card));
      assert(card.headingFits && card.headingLines <= 2, 'Login heading readable at ' + width + ': ' + JSON.stringify(card));
      assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Login page fits at ' + width);
      assert(/^Connexion requise — /.test(await page.title()), 'Login page title: ' + await page.title());
    }
    const denied = await context.request.get(base + '/Admin-home.html');
    assert([200,403].includes(denied.status()));
    assert(!(await denied.text()).includes('home_action'), 'Anonymous sees no composition controls');
    assert.deepEqual(errors, []);
    await context.close();
    for (const actor of ['editor', 'publisher', 'admin']) {
      const ctx = await browser.newContext(visitorOptions); const tab = await ctx.newPage();
      await tab.goto(base + '/login.html');
      const csrf = await tab.locator('input[name="csrf_token"]').first().inputValue();
      await ctx.request.post(base + '/login.html', {form: {pseudo: actor, pass: 'test-home-password', csrf_token: csrf}});
      if (actor === 'admin') {
        // 1.5.0 : toute la Configuration se consulte librement ; seul un envoi demande le mot de passe.
        const menu = await ctx.request.get(base + '/Admin-configuration.html', {maxRedirects: 0});
        assert.equal(menu.status(), 200, 'The Configuration menu opens freely');
        const open = await ctx.request.get(base + '/Admin-config.html', {maxRedirects: 0});
        assert.equal(open.status(), 200, 'Configuration pages can be read without any password');
        // Enregistrer met en attente sans rien demander ; la fenêtre de mot de passe s'ouvre à la validation.
        await tab.goto(base + '/Admin-config-mail.html');
        await tab.fill('input[name=mail_sender_name]', 'Atelier du test');
        await Promise.all([tab.waitForNavigation(), tab.locator('main form button[type=submit]').first().click()]);
        assert.equal(await tab.locator('#p3-confirm-dialog[open]').count(), 0, 'Saving a setting opens no password window');
        assert.equal(await tab.inputValue('input[name=mail_sender_name]'), 'Atelier du test', 'The pending value stays in the field');
        assert((await tab.locator('.pending-banner').count()) === 1, 'The pending banner is shown');
        await tab.goto(base + '/Admin-config-pending.html');
        await tab.click('form[data-p3-confirm="settings.apply"] button[type=submit]');
        await tab.waitForSelector('#p3-confirm-dialog[open]');
        await tab.fill('#p3-confirm-password', 'faux');
        await tab.click('[data-p3-confirm-ok]');
        await tab.waitForFunction(() => !document.querySelector('[data-p3-confirm-error]').hidden);
        assert(await tab.evaluate(() => document.getElementById('p3-confirm-dialog').open), 'A wrong password keeps the window open');
        await tab.evaluate(() => fetch('Admin.html')); // laisse passer le délai éventuel du limiteur
        await tab.waitForTimeout(1500);
        await tab.fill('#p3-confirm-password', 'test-home-password');
        await Promise.all([tab.waitForNavigation(), tab.click('[data-p3-confirm-ok]')]);
        await tab.goto(base + '/Admin-config-mail.html');
        assert.equal(await tab.inputValue('input[name=mail_sender_name]'), 'Atelier du test', 'The confirmed setting was applied');
        assert.equal(await tab.locator('.pending-banner').count(), 0, 'No banner once everything is confirmed');
      }
      await tab.setViewportSize({width: 320, height: 800});
      const pages = actor === 'admin'
        ? ['/Admin.html', '/Admin-writing.html', '/Admin-management.html', '/Admin-configuration.html']
        : ['/Admin.html', '/Admin-writing.html'];
      for (const url of pages) {
        assert.equal((await tab.goto(base + url)).status(), 200);
        assert(await tab.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), url + ' fits at 320 px');
        // #70 : chaque espace a son propre titre d'onglet.
        const expectedTitle = {'/Admin.html': 'Accueil', '/Admin-writing.html': 'Rédaction',
          '/Admin-management.html': 'Administration', '/Admin-configuration.html': 'Configuration'}[url];
        const pageTitle = await tab.title();
        assert(pageTitle.startsWith(expectedTitle + ' — '), url + ' title: ' + pageTitle);
        if (url === '/Admin.html') {
          // 1.4.3 (lot 2) : « Que voulez-vous faire ? », tâches selon le rôle.
          assert.equal(await tab.locator('main h1').textContent(), 'Que voulez-vous faire ?');
          const tasks = await tab.locator('main .home-tasks .management-card strong').allTextContents();
          assert.equal(tasks[0], actor === 'admin' ? 'Régler le site pas à pas' : 'Écrire un article', actor + ' starts with the guide (administrators) or writing');
          assert(tasks.length <= 7, 'At most seven visible tasks (1.4.4)');
          assert.equal(tasks.some(task => task.startsWith('Lire les messages reçus')), actor === 'admin', '1.5.2 : messages among the visible tasks for administrators: ' + tasks.join('|'));
          assert.equal(tasks.includes('Inviter quelqu’un'), false, '1.5.2 : inviting moves to other tasks');
          if (actor === 'admin') {
            const extra = await tab.locator('main details.home-more-tasks .management-card strong').allTextContents();
            assert(extra.includes('Inviter quelqu’un'), 'Only administrators are offered to invite');
            assert(await tab.locator('main .home-tasks .management-card span').first().count() > 0, 'Tasks carry a description');
          }
          assert.equal(await tab.locator('main details.home-more-tasks').count(), actor === 'admin' ? 1 : 0, 'Other tasks folded for administrators');
          assert.equal(await tab.locator('main a[href="Admin-writing.html"], main a[href="Admin-configuration.html"]').count(), 0, 'Spaces leave the home screen');
          assert.equal(await tab.locator('main .home-status-item').count(), actor === 'admin' ? 3 : 0, 'Site status band (P3, features, theme) for administrators only');
          if (actor === 'admin') {
            const states = await tab.locator('main .home-status-item').evaluateAll(nodes => nodes.map(node => node.className));
            assert(states.every(name => /is-(ok|update|unknown)/.test(name)), 'Each status line has a state');
          }
          if (process.env.HOME_SCREENSHOT_DIR) {
            await tab.setViewportSize({width: 1280, height: 900});
            await tab.screenshot({path: path.join(process.env.HOME_SCREENSHOT_DIR, 'accueil-' + actor + '.png'), fullPage: true});
            await tab.setViewportSize({width: 320, height: 800});
          }
        }
        const toggle = tab.locator('.admin-nav-toggle');
        await toggle.press('Enter');
        assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
        assert(await tab.evaluate(() => !!document.activeElement.closest('#admin-sidebar')), 'Focus moved to the sidebar');
        if (url === '/Admin.html') {
          assert.equal(await tab.locator('#admin-sidebar a[href="Admin.html"]').getAttribute('aria-current'), 'page');
        }
        await tab.keyboard.press('Escape');
        assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
        assert(await toggle.evaluate(button => button === document.activeElement), 'Escape returns focus to the menu button');
        await tab.locator('.skip-link').press('Enter');
        assert.equal(await tab.evaluate(() => document.activeElement.id), 'admin-content');
      }
      if (actor !== 'admin') {
        for (const url of ['/Admin-management.html', '/Admin-configuration.html']) {
          assert.equal((await ctx.request.get(base + url)).status(), 403);
        }
      }
      if (actor === 'admin') {
        await tab.goto(base + '/Admin-management.html');
        // 1.4.3 : groupes par tâche, libellés en verbes.
        assert.equal(await tab.locator('main a[href="Admin-management-articles.html"]').count(), 1);
        assert.equal(await tab.locator('#admin-sidebar a[href="Admin-management-articles.html"]').count(), 1);
        assert.equal(await tab.locator('main a[href="Admin-articles-categories.html"]').count(), 1, '1.5.2 : functions are listed on the workspace page');
        assert((await tab.locator('main a[href="Admin-articles-categories.html"] span').textContent()).length > 5, '1.5.2 : each card has a description');
        await tab.locator('main').getByRole('link', {name: 'Organiser les articles', exact: true}).press('Enter');
        await tab.waitForURL('**/Admin-management-articles.html');
        await tab.locator('main .management-card svg').first().waitFor();
        for (const width of [1280, 375, 320]) {
          await tab.setViewportSize({width, height: 850});
          assert.equal(await tab.locator('main .management-card').count(), 3);
          assert.equal(await tab.locator('main .management-card svg').count(), 3);
          assert(await tab.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
          if (process.env.HOME_SCREENSHOT_DIR) {
            await tab.screenshot({path: path.join(process.env.HOME_SCREENSHOT_DIR, 'management-articles-' + width + '.png'), fullPage: true});
          }
        }
        await tab.locator('main a[href="Admin-articles-categories.html"]').press('Enter');
        await tab.waitForURL('**/Admin-articles-categories.html');
        assert.equal(await tab.locator('#admin-sidebar a[href="Admin-management-articles.html"]').getAttribute('aria-current'), 'location');
        await tab.locator('.ux-breadcrumb a[href="Admin-management-articles.html"]').press('Enter');
        await tab.waitForURL('**/Admin-management-articles.html');
        await tab.goto(base + '/Admin-configuration.html');
        const configurationCards = tab.locator('main .area-group-title a');
        const componentUrls = await configurationCards.evaluateAll(nodes => nodes.map(node => node.getAttribute('href')));
        assert.equal(componentUrls.length, new Set(componentUrls).size, 'Configuration has unique component entries');
        assert(await tab.locator('main .management-card').count() > 5, '1.5.2 : Configuration lists all its functions');
        assert.deepEqual(componentUrls, ['Admin-configuration-site.html', 'Admin-configuration-presentation.html',
          'Admin-configuration-services.html', 'Admin-configuration-protection.html', 'Admin-configuration-upkeep.html'], 'Configuration lists its five task groups');
        await tab.locator('main a[href="Admin-configuration-presentation.html"]').press('Enter');
        await tab.waitForURL('**/Admin-configuration-presentation.html');
        assert.equal(await tab.locator('main a[href="Admin-home-settings.html"]').count(), 1, 'Home settings appear once in Present the site');
        await tab.locator('main a[href="Admin-home-settings.html"]').press('Enter');
        await tab.waitForURL('**/Admin-home-settings.html');
        assert.equal(await tab.locator('#admin-sidebar a[href="Admin-configuration-presentation.html"]').getAttribute('aria-current'), 'location');
        await tab.goto(base + '/Admin-management.html');
        // 1.5.0 (G4) : plus de groupe « Préparer l'accueil » ; composer l'accueil est dans « Présenter le site ».
        assert.equal(await tab.locator('main a[href="Admin-management-home.html"]').count(), 0, 'No Prepare-the-home group in Administration');
        assert.equal((await tab.goto(base + '/Admin-configuration-presentation.html')).status(), 200);
        assert.equal(await tab.locator('main a[href="Admin-home.html"]').count(), 1, 'Home composition appears once in Present the site');
        await tab.goto(base + '/Admin-management-follow.html');
        assert.equal(await tab.locator('main a[href="Admin-home-report.html"]').count(), 1, 'Home results appear once in Follow the site');
        await tab.goto(base + '/Admin-home.html');
        assert.equal(await tab.locator('main a[href="Admin-home-report.html"]').count(), 1, 'Composition links to the results');
        await tab.goto(base + '/Admin-home-report.html');
        assert.equal(await tab.locator('main a[href="Admin-home.html"]').count(), 1, 'Results link to the composition');
        for (const [url, count] of [
          ['Admin-management-follow.html', 3],
          ['Admin-configuration-site.html', 4],
          ['Admin-configuration-upkeep.html', 2]
        ]) {
          for (const width of [1280, 375, 320]) {
            await tab.setViewportSize({width, height: 850});
            assert.equal((await tab.goto(base + '/' + url)).status(), 200);
            assert.equal(await tab.locator('main .management-card').count(), count, url + ' lists its functions');
            assert.equal(await tab.locator('main .management-card svg').count(), count, url + ' gives each action an icon');
            assert.equal(await tab.locator('main h1').count(), 1, 'Module menu has one main heading');
            assert(await tab.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), url + ' fits at ' + width);
            if (process.env.HOME_SCREENSHOT_DIR) {
              await tab.screenshot({path: path.join(process.env.HOME_SCREENSHOT_DIR, url + '-' + width + '.png'), fullPage: true});
            }
          }
        }
        await tab.setViewportSize({width: 320, height: 800});
        for (const url of ['/Admin-users.html', '/Admin-users-new.html', '/Admin-users-edit-editor.html',
          '/Admin-config-modules.html', '/Admin-config-updates.html']) {
          assert.equal((await tab.goto(base + url)).status(), 200, url + ' is accessible');
          assert.equal(await tab.locator('main h1').count(), 1, url + ' has one main heading');
          assert(await tab.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), url + ' fits at 320 px');
        }
        await tab.goto(base + '/Admin-users-edit-editor.html');
        // Les droits détaillés sont rangés dans « Réglages avancés » (replié par défaut depuis la 1.4.0).
        await tab.locator('details.advanced-settings > summary', {hasText: 'droits détaillés'}).click();
        const reviewChoice = tab.locator('input[name=permission_publication][value=review]');
        assert(await reviewChoice.isChecked(), 'Review is the default publication choice');
        await reviewChoice.press('ArrowRight');
        assert(await tab.locator('input[name=permission_publication][value=direct]').isChecked(), 'Publication choices are keyboard operable');
      }
      if (actor === 'admin') {
        for (const [url, selector] of [
          ['/Admin-diagnostics.html', '.diagnostics-table-wrap'],
          ['/Admin-config-themes.html', '.table-scroll']
        ]) {
          assert.equal((await tab.goto(base + url)).status(), 200);
          // 1.5.9 : le tableau des thèmes est replié dans le bloc du webmaster.
          await tab.evaluate(() => document.querySelectorAll('details.theme-webmaster').forEach(d => { d.open = true; }));
          const region = tab.locator(selector).first();
          const label = await region.getAttribute('aria-labelledby');
          assert(label && (await tab.locator('#' + label).innerText()).trim());
          const heading = tab.locator('#' + label);
          await heading.evaluate(element => { element.tabIndex = -1; element.focus(); });
          await tab.keyboard.press('Tab');
          assert(await region.evaluate(element => document.activeElement === element), url + ' scroll region reached with Tab');
          assert.equal(await region.evaluate(element => getComputedStyle(element).outlineStyle), 'solid');
          assert(await region.evaluate(element => element.getBoundingClientRect().right <= innerWidth + 1), url + ' table stays within viewport');
        }
      }
      const articleResponse = await tab.goto(base + '/Admin-articles-new.html');
      assert.equal(articleResponse.status(), 200);
      const body = tab.locator('.portix-editor .ql-editor[role="textbox"]').first();
      await body.waitFor();
      assert.equal(await body.getAttribute('aria-describedby'), 'article-body-help');
      assert.equal(await tab.locator('button[name=status][value=published]').count() > 0, actor !== 'editor');
      await body.focus();
      await tab.keyboard.press('Tab');
      assert.equal(await tab.evaluate(() => document.activeElement.getAttribute('name')), 'featured_image', 'Tab leaves the editor for the next visible field');
      assert(await tab.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Article form fits at 320 px');
      if (actor !== 'admin') {
        const title = 'Article clavier ' + actor;
        await tab.locator('input[name=title]').fill(title);
        await body.fill('Un article de test rédigé au clavier.');
        const save = tab.locator('.news-editor-form .form-actions button[type=submit]').first();
        await Promise.all([tab.waitForURL(/Admin-articles\.html/), save.press('Enter')]);
        const row = tab.locator('.news-admin-row').filter({has: tab.getByRole('heading', {name: title, exact: true})});
        const targetStatus = actor === 'editor' ? 'pending' : 'published';
        const action = row.locator('.inline-action').filter({has: tab.locator('input[name=status][value=' + targetStatus + ']')});
        const submit = action.getByRole('button');
        await Promise.all([tab.waitForNavigation(), submit.press('Enter')]);
        const expectedLabel = actor === 'editor' ? 'En attente de relecture' : 'Publié';
        assert((await row.innerText()).includes(expectedLabel), 'Article status after keyboard submission');
        const slug = (await row.locator('code').innerText()).trim();
        const visitor = await browser.newContext(visitorOptions);
        const publicResponse = await visitor.request.get(base + '/' + slug);
        await visitor.close();
        assert.equal(publicResponse.status(), actor === 'editor' ? 404 : 200, 'Only direct publication makes the article public');
      }
      await tab.setViewportSize({width: 1280, height: 900});
      const adminResponse = await tab.goto(base + '/Admin-home.html');
      assert.equal(adminResponse.status(), actor === 'admin' ? 200 : 403, `${actor}: Home composition permissions`);
      if (actor === 'admin') {
        const rows=()=>tab.locator('[data-home-order-item]');
        // 1.5.1 : chaque enregistrement protégé est mis en file ; on valide le récapitulatif puis on suit le rejeu des tâches.
        const settle = async () => {
          await tab.goto(base + '/Admin-config-pending.html');
          const apply = tab.locator('form[data-p3-confirm="settings.apply"] button[type=submit]');
          assert.equal(await apply.count(), 1, 'A queued task can be approved from the summary');
          await apply.click(); // le script ci-dessous remplit et valide la fenêtre de mot de passe
          await tab.waitForSelector('[data-p3-task-replay]');
          await tab.waitForFunction(() => { const box = document.querySelector('[data-task-summary]'); return box && box.textContent.trim() !== ''; });
          return tab.locator('[data-p3-task-replay] li').allTextContents();
        };
        const queued = async (click) => {
          await Promise.all([tab.waitForNavigation({waitUntil:'networkidle'}), click()]);
          assert((await tab.locator('.tasks-banner').count()) === 1, 'The red banner announces the waiting task');
          assert.match(await tab.locator('.tasks-banner').innerText(), /tâche en attente de validation/);
        };
        // 1.5.0 (G4) : Composer l'accueil est une page de la Configuration ; chaque enregistrement demande le mot de passe.
        await tab.addInitScript(() => {
          // Remplit et valide la fenêtre de mot de passe dès qu'elle s'ouvre (comme le ferait l'administrateur).
          const watch = () => {
            const dialog = document.getElementById('p3-confirm-dialog');
            if (!dialog) { return false; }
            new MutationObserver(() => {
              if (dialog.open && !dialog.dataset.autofilled) {
                dialog.dataset.autofilled = '1';
                document.getElementById('p3-confirm-password').value = 'test-home-password';
                dialog.querySelector('[data-p3-confirm-ok]').click();
              } else if (!dialog.open) { delete dialog.dataset.autofilled; }
            }).observe(dialog, {attributes: true, attributeFilter: ['open']});
            return true;
          };
          document.addEventListener('DOMContentLoaded', () => { watch(); });
        });
        const before = await rows().count();
        const rejected = await ctx.request.post(base + '/Admin-home.html', {form: {home_action:'delete',id:'1',confirm_delete:'1',csrf_token:'wrong'}});
        assert.equal(rejected.status(), 403);
        await tab.reload(); assert.equal(await rows().count(), before);

        // Reorder on the overview: move the first row down, publish directly (no preview step).
        const firstId = await rows().first().getAttribute('data-home-order-id');
        await rows().first().locator('[data-home-move="down"]').click();
        assert.equal(await rows().nth(1).getAttribute('data-home-order-id'), firstId, 'Move-down button changes the DOM order');
        await queued(() => tab.getByRole('button',{name:'Enregistrer l’organisation'}).click());
        const reorderRun = await settle();
        assert(/Effectuée/.test(reorderRun.join(' ')), 'The queued reorder ran: ' + reorderRun.join(' | '));
        await tab.goto(base + '/Admin-home.html');
        assert.equal(await rows().nth(1).getAttribute('data-home-order-id'), firstId, 'Reorder is published');

        // Edit a zone: content, layout and image picker live on their own page.
        await tab.locator(`[data-home-order-item][data-home-order-id="${firstId}"] a.button-quiet`).click();
        await tab.waitForURL(new RegExp('Admin-home-edit-' + firstId + '\\.html'));
        await tab.locator('[name=title]').fill('Draft browser edit');
        await tab.route('**/Admin-media-api.html',route=>route.fulfill({json:{ok:true,result:[{family:'image',public_path:'var/uploads/images/home-test.webp',original_name:'Home test image'}]}}));
        // 1.4.2 : champ image commun (adresse tapée, import, médiathèque).
        await tab.getByRole('button',{name:'Choisir dans la médiathèque',exact:true}).click();
        await tab.getByRole('button',{name:'Choisir Home test image',exact:true}).click();
        assert.equal(await tab.locator('[name=image_path]').inputValue(),'var/uploads/images/home-test.webp');
        assert.equal(await tab.getByRole('button',{name:'Importer depuis mon ordinateur',exact:true}).count(),1,'Upload button next to the image field');
        await tab.getByRole('button',{name:'Retirer l’image',exact:true}).click();
        assert.equal(await tab.locator('[name=image_path]').inputValue(),'');
        await tab.locator('[name=image_path]').fill('var/uploads/images/typed.webp');
        assert.equal(await tab.locator('[name=image_path]').inputValue(),'var/uploads/images/typed.webp','Image path can still be typed');
        await tab.locator('[name=image_path]').fill('');
        await queued(() => tab.getByRole('button',{name:'Enregistrer',exact:true}).click());
        assert(/Effectuée/.test((await settle()).join(' ')), 'The queued zone edit ran');
        await tab.goto(base + '/Admin-home.html');
        assert.equal(await tab.locator('[data-home-order-item] >> text=Draft browser edit').count(), 1, 'Edited title appears back on the overview');

        // A failed save keeps the submitted values and shows the error, on the same page.
        await tab.locator(`[data-home-order-item][data-home-order-id="${firstId}"] a.button-quiet`).click();
        await tab.waitForURL(new RegExp('Admin-home-edit-' + firstId + '\\.html'));
        await tab.locator('[name=title]').fill('Should not persist');
        await tab.locator('[name=category_id]').selectOption({index: 0});
        await tab.locator('[name=kind]').selectOption('articles');
        await queued(() => tab.getByRole('button',{name:'Enregistrer',exact:true}).click());
        const failedRun = (await settle()).join(' ');
        assert(/Non effectuée/.test(failedRun), 'An invalid queued save is reported as not done: ' + failedRun);
        await tab.goto(base + '/Admin-home.html');
        assert.equal(await tab.locator('[data-home-order-item] >> text=Should not persist').count(), 0, 'Invalid save changes nothing');

        // Add a new zone; selecting "Derniers articles" sets the default item count.
        await tab.goto(base + '/Admin-home.html');
        await tab.getByRole('link',{name:'Ajouter une zone'}).click();
        await tab.waitForURL(base + '/Admin-home-new.html');
        await tab.locator('[name=kind]').selectOption('latest');
        assert.equal(await tab.locator('[name=item_count]').inputValue(),'3');
        await tab.locator('[name=title]').fill('Latest browser articles');
        await queued(() => tab.getByRole('button',{name:'Enregistrer',exact:true}).click());
        assert(/Effectuée/.test((await settle()).join(' ')), 'The queued new zone ran');
        await tab.goto(base + '/Admin-home.html');
        assert.equal(await rows().count(), before + 1, 'New zone persisted');
        assert.equal(await tab.locator('[data-home-order-item] >> text=Latest browser articles').count(), 1);

        for(const width of [1280,375,320]) {
          await tab.setViewportSize({width,height:900});
          assert(await tab.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Composer fits narrow viewport');
          if(process.env.HOME_SCREENSHOT_DIR)await tab.screenshot({path:path.join(process.env.HOME_SCREENSHOT_DIR,`composer-${width}.png`),fullPage:true});
        }

      } else {
        assert.equal(await tab.locator('form[action="Admin-home.html"]').count(), 0, 'Editor cannot see structural forms');
        const rejected = await ctx.request.post(base + '/Admin-home.html', {form: {home_action:'save',title:'Denied',kind:'text',csrf_token:'wrong'}});
        assert.equal(rejected.status(), 403, 'Editor cannot submit structural changes');
      }
      for (const route of ['Admin-home-settings.html', 'Admin-home-report.html', 'Admin-menu.html', 'Admin-footer.html']) {
        const result = await ctx.request.get(base + '/' + route);
        assert.equal(result.status(), actor === 'admin' ? 200 : 403, `${actor}: ${route}`);
      }
      await tab.goto(base);
      assert.equal(await tab.locator('script[src*="home/assets/home.js"]').count(), 0, 'Staff excluded from measurement');
      if (actor === 'admin') {
        await tab.goto(base + '/Admin-home-settings.html');
        const toggle = tab.locator('label').filter({has: tab.locator('input[name="tracking"]')});
        for (const width of [1280, 320]) {
          await tab.setViewportSize({width, height:900});
          assert(await toggle.evaluate(label => {
            const checkbox = label.querySelector('input').getBoundingClientRect();
            const text = [...label.childNodes].find(node => node.nodeType === Node.TEXT_NODE && node.textContent.trim());
            const range = document.createRange();
            range.selectNodeContents(text);
            const firstLine = range.getClientRects()[0];
            return firstLine.left >= checkbox.right && firstLine.top < checkbox.bottom && checkbox.top < firstLine.bottom;
          }), `Checkbox precedes its label at ${width}px`);
        }
        await tab.goto(base + '/Admin-home-report.html');
        assert((await tab.locator('main').innerText()).includes('Pages d’accueil observées'));
      }
      await ctx.close();
    }
    console.log('Home browser: desktop/mobile, direct links, anonymous/staff, roles, CSRF and telemetry endpoint OK');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
