// Captures du back-office pour la recette visuelle : 1280 px et 320 px, administrateur et rédacteur.
const { chromium } = require(process.env.PLAYWRIGHT_MODULE);
const { spawn } = require('child_process');
const fs = require('fs');
const path = require('path');
const site = process.argv[2];
const out = process.argv[3];
const report = JSON.parse(fs.readFileSync(process.argv[4], 'utf8'));
fs.mkdirSync(out, { recursive: true });
const port = 18000 + Math.floor(Math.random() * 1000);
const server = spawn('php', ['-S', '127.0.0.1:' + port, '-t', site, site + '/router.php'], { cwd: site, stdio: 'ignore' });
const base = 'http://127.0.0.1:' + port + '/';
const sleep = ms => new Promise(r => setTimeout(r, ms));
(async () => {
  await sleep(800);
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_EXECUTABLE });
  const results = [];
  const roles = [[process.env.P3_RECETTE_ADMIN || 'marc', 'admin', Object.keys(report.pages).filter(u => report.pages[u].code === 200)],
                 ['red', 'redacteur', ['Admin.html', 'Admin-writing.html', 'Admin-articles.html', 'Admin-articles-new.html', 'Admin-news.html', 'Admin-news-new.html', 'Admin-media.html', 'personnal.html']]];
  for (const [pseudo, role, urls] of roles) {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const page = await ctx.newPage();
    await page.goto(base + 'login.html');
    await page.fill('input[name=pseudo]', pseudo);
    await page.fill('input[name=pass]', 'recette-mot-de-passe');
    await Promise.all([page.waitForNavigation(), page.locator('form:has(input[name=pass]) [type=submit]').first().click()]);
    if (role === 'admin') {
      await page.goto(base + 'Admin-intervention.html');
      await page.fill('input[name=pass]', 'recette-mot-de-passe');
      await Promise.all([page.waitForNavigation(), page.locator('form:has(input[name=pass]) [type=submit]').first().click()]);
    }
    const consoleErrors = [];
    page.on('pageerror', e => consoleErrors.push(String(e)));
    page.on('console', m => { if (m.type() === 'error') consoleErrors.push(m.text()); });
    for (const url of urls) {
      if (/export|disconnect/.test(url)) continue;
      for (const width of [1280, 320]) {
        consoleErrors.length = 0;
        await page.setViewportSize({ width, height: width === 320 ? 740 : 900 });
        let status = 0;
        try { const r = await page.goto(base + url, { waitUntil: 'load', timeout: 20000 }); status = r ? r.status() : 0; } catch (e) { status = -1; }
        await sleep(150);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        const wide = await page.evaluate(() => [...document.querySelectorAll('main *')].filter(el => { const r = el.getBoundingClientRect(); return r.right > window.innerWidth + 2 && r.width > 0 && getComputedStyle(el).position !== 'fixed'; }).slice(0, 3).map(el => el.tagName.toLowerCase() + (el.className && typeof el.className === 'string' ? '.' + el.className.split(' ')[0] : '')));
        const name = (role + '_' + width + '_' + url.replace(/[^A-Za-z0-9_.-]+/g, '_')).slice(0, 120) + '.jpg';
        await page.screenshot({ path: path.join(out, name), fullPage: width === 1280, type: 'jpeg', quality: 60 });
        results.push({ role, url, width, status, overflow, wide, errors: [...new Set(consoleErrors)].slice(0, 3), file: name });
      }
    }
    await ctx.close();
  }
  fs.writeFileSync(path.join(out, 'visuel.json'), JSON.stringify(results, null, 1));
  await browser.close();
  server.kill();
  console.log('captures : ' + results.length);
})().catch(e => { console.error(e); server.kill(); process.exit(1); });
