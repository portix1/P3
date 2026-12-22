// Images de la galerie des thèmes (var/admin/theme-previews). À lancer sur une installation de
// démonstration jetable, jamais en production. Chaque thème est essayé (« Essayer sur mon site »),
// donc la configuration du site n'est pas modifiée.
//   PREVIEW_URL=http://127.0.0.1:8765 PREVIEW_USER=alice PREVIEW_PASSWORD=... node tools/build_theme_previews.cjs
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const fs = require('node:fs');
const path = require('node:path');
const base = (process.env.PREVIEW_URL || '').replace(/\/$/, '');
if (!/^http:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(base)) throw new Error('PREVIEW_URL must be a disposable localhost installation');
const out = path.join(__dirname, '..', 'var', 'admin', 'theme-previews');
(async () => {
  const browser = await chromium.launch({headless: true, executablePath: process.env.CHROMIUM_EXECUTABLE, args: ['--no-sandbox']});
  try {
    const context = await browser.newContext({viewport: {width: 1280, height: 800}});
    await context.route(/^(?!http:\/\/(127\.0\.0\.1|localhost))/, route => route.abort());
    const page = await context.newPage();
    await page.goto(base + '/login.html');
    await page.fill('input[name=pseudo]', process.env.PREVIEW_USER || '');
    await page.fill('input[name=pass]', process.env.PREVIEW_PASSWORD || '');
    await Promise.all([page.waitForNavigation(), page.press('input[name=pass]', 'Enter')]);
    await page.goto(base + '/Admin-config-themes.html');
    const ids = await page.$$eval('.theme-card', cards => cards.map(card => ({id: card.id.replace(/^theme-/, ''), active: !card.querySelector('input[value=try]')})));
    if (!ids.length) throw new Error('No theme card');
    fs.mkdirSync(out, {recursive: true});
    const shrink = await context.newPage();
    for (const {id, active} of ids) {
      await page.goto(base + '/Admin-config-themes.html');
      if (active) {
        await page.goto(base + '/');
      } else {
        await Promise.all([page.waitForNavigation(), page.click(`#theme-${id} input[value=try] ~ button`)]);
      }
      await page.addStyleTag({content: '.p3-theme-preview,a[href^="Admin"],form[action*="disconnect"]{display:none!important}'}).catch(() => {});
      await page.waitForLoadState('networkidle');
      const png = (await page.screenshot({type: 'png'})).toString('base64');
      const webp = await shrink.evaluate(async data => {
        const image = new Image();
        image.src = 'data:image/png;base64,' + data;
        await image.decode();
        const canvas = document.createElement('canvas');
        canvas.width = 640; canvas.height = 400;
        const context = canvas.getContext('2d');
        context.imageSmoothingQuality = 'high';
        context.drawImage(image, 0, 0, 640, 400);
        return canvas.toDataURL('image/webp', 0.82).split(',')[1];
      }, png);
      fs.writeFileSync(path.join(out, id + '.webp'), Buffer.from(webp, 'base64'));
      console.log(id);
    }
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exit(1); });
