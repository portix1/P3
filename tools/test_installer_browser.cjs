/**
 * The installer in a real browser, keyboard only, on a computer and on a phone width.
 * Started by smoke_test_standalone_installer.php (P3_BROWSER=1), which serves an empty folder.
 */
const { chromium } = require('playwright');
const fs = require('node:fs');
const path = require('node:path');

const [computerUrl, phoneUrl] = process.argv.slice(2);
const shots = process.env.P3_SCREENSHOTS || '';
if (shots) fs.mkdirSync(shots, { recursive: true });

function check(condition, label) {
  if (!condition) throw new Error(label);
}

async function run(browser, name, url, viewport, language) {
  const context = await browser.newContext({ viewport, locale: language === 'fr' ? 'fr-FR' : 'en-GB', deviceScaleFactor: shots ? 2 : 1 });
  const page = await context.newPage();
  const problems = [];
  page.on('pageerror', (error) => problems.push(error.message));
  page.on('console', (message) => { if (/Content Security Policy/i.test(message.text())) problems.push(message.text()); });

  let number = 0;
  async function screen(title) {
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    check(overflow <= 0, `${name} ${title}: no horizontal scrolling (${overflow}px).`);
    if (shots) await page.screenshot({ path: path.join(shots, `${name}-${++number}-${title}.png`), fullPage: true });
  }
  // Tab until the wanted element has the focus: proves it can be reached without a mouse.
  async function focus(selector) {
    for (let i = 0; i < 60; i++) {
      if (await page.evaluate((s) => !!document.activeElement && document.activeElement.matches(s), selector)) return;
      await page.keyboard.press('Tab');
    }
    throw new Error(`${name}: ${selector} cannot be reached with the keyboard.`);
  }
  async function press(selector) {
    await focus(selector);
    await Promise.all([page.waitForLoadState('load'), page.keyboard.press('Enter')]);
  }

  await page.goto(url);
  await screen('langue');
  await press(`button[lang="${language}"]`);
  await page.locator('ul.checks').waitFor();
  await screen('controles');
  // Caught half-way: the bar moves while the server is still working.
  async function halfway(id, title) {
    await page.waitForFunction((box) => {
      const bar = document.querySelector(`#${box}:not([hidden]) progress`);
      return !!bar && bar.hasAttribute('value') && bar.value > 15 && bar.value < 90;
    }, id, { timeout: 30000, polling: 50 });
    await screen(title);
  }
  await focus('#prepare button');
  await page.keyboard.press('Enter');
  await halfway('download', 'telechargement-de-p3');
  await page.locator('.themes').waitFor();
  await focus('input[value="contact"]');
  check(await page.locator('input[value="contact"]').isChecked(), `${name}: contact preselected.`);
  await screen('choix');
  await press('input[name="theme"]');
  await page.locator('#site').waitFor();

  const type = async (field, value) => { await focus(`input[name="${field}"]`); await page.keyboard.type(value); };
  await type('title', language === 'fr' ? 'Mon nouveau site' : 'My new website');
  await type('admin_pseudo', 'admin');
  await type('admin_email', 'admin@example.test');
  await type('admin_password', 'essai-installation-12');
  await type('admin_password2', 'essai-installation-13');
  await focus('#go');
  await page.keyboard.press('Enter');
  await page.locator('#error').waitFor({ state: 'visible' });
  await screen('mots-de-passe-differents');
  await page.locator('input[name="admin_password2"]').fill('essai-installation-12');
  await screen('site');
  await focus('#go');
  await page.keyboard.press('Enter');
  await halfway('download', 'telechargement-des-choix');
  await halfway('install', 'installation');
  await page.locator('#done').waitFor({ state: 'visible', timeout: 60000 });
  check(await page.locator('#done p').count() === 1, `${name}: nothing left to do by hand.`);
  await screen('termine');
  await Promise.all([page.waitForLoadState('load'), page.locator('#done a').first().click()]);
  await page.locator('body').waitFor();
  await screen('site-cree');
  check(problems.length === 0, `${name}: ${problems.join(' | ')}`);
  await context.close();
}

(async () => {
  const browser = await chromium.launch();
  try {
    await run(browser, 'ordinateur', computerUrl, { width: 1280, height: 800 }, 'fr');
    await run(browser, 'telephone', phoneUrl, { width: 360, height: 740 }, 'en');
    console.log('Installer in the browser: OK');
  } finally {
    await browser.close();
  }
})().catch((error) => { console.error(error.message); process.exit(1); });
