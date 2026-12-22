'use strict';
// Encadrés : ouvrir puis enregistrer conserve les titres personnalisés et la séparation
// entre encadrés voisins ; aller-retour par le nettoyage HTML du serveur (PHP).
const fs = require('fs'), path = require('path'), http = require('http'), assert = require('assert/strict'), { spawnSync } = require('child_process');
const root = path.resolve(__dirname, '..');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');

function sanitize(html) {
    const code = 'require $argv[1]."/includes/class/html_sanitizer.class.php"; echo PortixHtmlSanitizer::clean(stream_get_contents(STDIN));';
    const r = spawnSync(process.env.PHP_EXECUTABLE || 'php', ['-r', code, root], { input: html, encoding: 'utf8' });
    if (r.status !== 0) { throw new Error(r.stdout + r.stderr); }
    return r.stdout;
}
const image = 'var/uploads/images/0123456789abcdef0123456789abcdef.png';
function box(type, label, body) {
    return '<div class="portix-callout portix-callout-' + type + '"><p class="portix-callout-label">' + label + '</p>' + body + '</div>';
}
let saved = '';
function fixture() {
    return '<!doctype html><html><head><meta charset="utf-8"></head><body><form><div class="portix-editor" data-portix-editor><textarea class="portix-editor-source" name="content">'
        + saved.replace(/&/g, '&amp;').replace(/</g, '&lt;') + '</textarea><div class="portix-editor-surface"></div></div><button id="save">Enregistrer</button></form>'
        + '<script>document.querySelector("form").addEventListener("submit",e=>{e.preventDefault();window.submitted=document.querySelector("textarea").value;});</script>'
        + '<script src="/var/editor/portix-editor.js?v=fixture"></script></body></html>';
}
const server = http.createServer((req, res) => {
    const u = new URL(req.url, 'http://localhost');
    if (u.pathname === '/article') { res.setHeader('Content-Type', 'text/html; charset=utf-8'); return res.end(fixture()); }
    if (u.pathname === '/' + image) { res.setHeader('Content-Type', 'image/svg+xml'); return res.end('<svg xmlns="http://www.w3.org/2000/svg" width="100" height="60"/>'); }
    const file = path.join(root, u.pathname);
    if (!u.pathname.startsWith('/var/editor/') || u.pathname.includes('..') || !fs.existsSync(file)) { res.statusCode = 404; return res.end(); }
    res.setHeader('Content-Type', file.endsWith('.css') ? 'text/css' : 'text/javascript');
    res.end(fs.readFileSync(file));
});

(async () => {
    await new Promise(r => server.listen(0, '127.0.0.1', r));
    const origin = 'http://127.0.0.1:' + server.address().port;
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_EXECUTABLE });
    const errors = [];
    try {
        const page = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
        page.on('pageerror', e => errors.push(e.message));
        async function open(html) {
            saved = html;
            await page.goto(origin + '/article');
            await page.locator('.is-enhanced').waitFor();
            await page.waitForFunction(() => document.querySelector('link[data-portix-editor-style="portix"]')?.sheet);
        }
        async function save() {
            await page.locator('#save').click();
            saved = sanitize(await page.evaluate(() => window.submitted));
            assert(!/data-portix/.test(saved), 'aucun repère interne enregistré');
            return saved;
        }
        // Ajouter puis retirer une espace, comme dans la reproduction signalée.
        async function touch() {
            await page.locator('.ql-editor > p').first().click();
            await page.keyboard.press('End');
            await page.keyboard.type(' ');
            await page.keyboard.press('Backspace');
        }
        const titles = () => [...saved.matchAll(/portix-callout-label">([^<]*)/g)].map(m => m[1]);
        const boxes = () => page.evaluate(html => {
            const t = document.createElement('template'); t.innerHTML = html;
            return Array.from(t.content.querySelectorAll('div.portix-callout')).map(b => ({
                type: b.className.replace('portix-callout portix-callout-', ''),
                title: b.querySelector('.portix-callout-label').textContent,
                body: Array.from(b.children).slice(1).map(n => n.tagName + ':' + n.textContent.trim())
            }));
        }, saved);
        const preview = () => page.evaluate(() => Array.from(document.querySelectorAll('.ql-editor [class*="portix-callout-"]'))
            .map(n => getComputedStyle(n, '::before').content).filter(c => c !== 'none').map(c => c.slice(1, -1)));
        async function stable(name, html, expected) {
            await open(html); await touch(); await save();
            assert.deepEqual(await boxes(), expected, name);
            const once = saved;
            await open(once); await touch(); await save();
            assert.equal(saved, once, name + ' : deux enregistrements sans dérive');
            console.log('PASS ' + name);
        }

        await stable('titre personnalisé conservé', '<p>Avant</p>' + box('advice', 'En bref', '<p>Résumé</p><p>Suite</p>') + '<p>Après</p>',
            [{ type: 'advice', title: 'En bref', body: ['P:Résumé', 'P:Suite'] }]);
        await stable('deux encadrés voisins du même type', '<p>Avant</p>' + box('advice', 'En bref', '<p>Un</p>') + box('advice', 'Passer à la pratique', '<p>Deux</p>'),
            [{ type: 'advice', title: 'En bref', body: ['P:Un'] }, { type: 'advice', title: 'Passer à la pratique', body: ['P:Deux'] }]);
        assert.deepEqual(await preview(), ['En bref', 'Passer à la pratique'], 'aperçu : titres réels');
        await stable('deux encadrés voisins standard', '<p>Avant</p>' + box('note', 'Note', '<p>Un</p>') + box('note', 'Note', '<p>Deux</p>'),
            [{ type: 'note', title: 'Note', body: ['P:Un'] }, { type: 'note', title: 'Note', body: ['P:Deux'] }]);
        await stable('encadré avec une liste', '<p>Avant</p>' + box('advice', 'Comprendre avant d’intervenir', '<p>Points</p><ul><li>Premier</li><li>Second</li></ul>') + box('advice', 'En bref', '<ol><li>Autre</li></ol>'),
            [{ type: 'advice', title: 'Comprendre avant d’intervenir', body: ['P:Points', 'UL:PremierSecond'] }, { type: 'advice', title: 'En bref', body: ['OL:Autre'] }]);
        await stable('encadré avec une image', '<p>Avant</p>' + box('warning', 'Attention aux vis', '<p>Texte</p><figure class="portix-image-figure portix-image-size-50"><img src="' + image + '" alt="Vis"><figcaption>Une vis</figcaption></figure><p>Fin</p>'),
            [{ type: 'warning', title: 'Attention aux vis', body: ['P:Texte', 'FIGURE:Une vis', 'P:Fin'] }]);
        await stable('encadré commençant par une image', '<p>Avant</p>' + box('advice', 'En bref', '<figure class="portix-image-figure portix-image-size-50"><img src="' + image + '" alt="Vis"></figure>') + box('advice', 'Ensuite', '<p>Fin</p>'),
            [{ type: 'advice', title: 'En bref', body: ['FIGURE:'] }, { type: 'advice', title: 'Ensuite', body: ['P:Fin'] }]);
        await stable('encadré standard inchangé', '<p>Avant</p>' + box('advice', 'Conseil', '<p class="portix-callout-title">Sous-titre</p><p>Corps</p>'),
            [{ type: 'advice', title: 'Conseil', body: ['P:Sous-titre', 'P:Corps'] }]);
        assert.deepEqual(await preview(), ['Conseil']);

        // Outil « Insérer ou modifier un encadré ».
        const toggle = page.locator('.portix-callout-toggle'), input = page.locator('.portix-callout-tools input'), select = page.locator('.portix-callout-tools select');
        const command = name => page.locator('[data-callout-command="' + name + '"]').click();
        const line = text => page.locator('.ql-editor p', { hasText: text });
        await open('<p>Alpha</p><p>Bravo</p>');
        await line('Alpha').click(); await toggle.click();
        assert.equal(await input.getAttribute('placeholder'), 'Conseil');
        await select.selectOption('note'); assert.equal(await input.getAttribute('placeholder'), 'Note');
        await select.selectOption('advice'); await input.fill('En bref'); await command('apply');
        await line('Bravo').click(); await toggle.click(); assert.equal(await input.inputValue(), ''); await command('apply');
        assert.deepEqual(await preview(), ['En bref', 'Conseil']);
        await save(); assert.deepEqual(titles(), ['En bref', 'Conseil']);
        // Modifier puis effacer le titre ; la touche Entrée reste dans le même encadré.
        await line('Alpha').click(); await page.keyboard.press('End'); await page.keyboard.press('Enter'); await page.keyboard.type('Charlie');
        await toggle.click(); assert.equal(await input.inputValue(), 'En bref'); await input.fill('L’essentiel <b>'); await command('apply');
        await save(); assert.deepEqual(titles(), ['L’essentiel &lt;b&gt;', 'Conseil']);
        assert.deepEqual((await boxes()).map(b => b.body), [['P:Alpha', 'P:Charlie'], ['P:Bravo']]);
        await line('Charlie').click(); await toggle.click(); await input.fill(''); await input.press('Enter');
        await save(); assert.deepEqual(titles(), ['Conseil', 'Conseil']);
        assert.equal((await boxes()).length, 2);
        // Changer le type ne déborde pas sur le voisin.
        await line('Bravo').click(); await toggle.click(); await select.selectOption('warning'); await command('apply');
        await save(); assert.deepEqual(titles(), ['Conseil', 'Avertissement']);
        await line('Bravo').click(); await toggle.click(); await command('remove');
        await save(); assert.deepEqual(titles(), ['Conseil']);
        console.log('PASS outil encadré : saisie, modification, effacement du titre');
        assert.deepEqual(errors, []);
    } finally { await browser.close(); server.close(); }
})().catch(e => { console.error(e.message || e); process.exit(1); });
