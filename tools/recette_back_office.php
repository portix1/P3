<?php
// Recette automatique du back-office P3 (campagne du 11 décembre 2026, demandée par Marc).
// Travaille sur une COPIE : code du dépôt + base, réglages et images d'un site existant.
// Usage : php tools/recette_back_office.php <dossier d'un site P3> <rapport.json> [all-modules]
// Le dossier source n'est jamais modifié. Comptes d'essai ajoutés dans la copie : « red » (rédacteur)
// et « auto » (rédacteur autonome) ; tous les mots de passe de la copie deviennent « recette-mot-de-passe ».
// Captures : node tools/recette_visuel.cjs <copie> <dossier> <rapport.json> (Playwright).
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';
$data = rtrim($argv[1] ?? '', '/');
$reportFile = $argv[2] ?? '';
if ($data === '' || $reportFile === '' || !is_file($data . '/var/sys/config.json')) { fwrite(STDERR, "Usage : php tools/recette_back_office.php <dossier d'un site P3> <rapport.json> [all-modules]\n"); exit(2); }
$site = sys_get_temp_dir() . '/p3-recette-' . bin2hex(random_bytes(4));
[$dbName, $adminPseudo] = (static function () use ($data, $site): array {

$source = dirname(__DIR__);



exec('rm -rf ' . escapeshellarg($site));
mkdir($site, 0770, true);
$skip = ['.git', 'database', 'sessions', 'tmp', 'dist', 'var/sys', 'var/uploads', 'var/cache'];
$copy = static function (string $from, string $to, string $relative = '') use (&$copy, $skip): void {
    foreach (scandir($from) ?: [] as $name) {
        if ($name === '.' || $name === '..') { continue; }
        $rel = ltrim($relative . '/' . $name, '/');
        if (in_array($rel, $skip, true) || is_link($from . '/' . $name)) { continue; }
        if (is_dir($from . '/' . $name)) { @mkdir($to . '/' . $name, 0770, true); $copy($from . '/' . $name, $to . '/' . $name, $rel); }
        else { copy($from . '/' . $name, $to . '/' . $name); }
    }
};
$copy($source, $site);
foreach (['database', 'sessions', 'tmp', 'var/sys', 'var/uploads/images', 'var/cache'] as $dir) { @mkdir($site . '/' . $dir, 0770, true); }
$dataConfig = json_decode((string) file_get_contents($data . '/var/sys/config.json'), true) ?: [];
$dbName = basename((string) ($dataConfig['database_file'] ?? ''));
if ($dbName === '' || !is_file($data . '/database/' . $dbName)) { throw new RuntimeException('Base introuvable dans ' . $data); }
copy($data . '/database/' . $dbName, $site . '/database/' . $dbName);
foreach (glob($data . '/var/sys/*') as $f) { copy($f, $site . '/var/sys/' . basename($f)); }
foreach (glob($data . '/var/uploads/images/*') as $f) { copy($f, $site . '/var/uploads/images/' . basename($f)); }
if (is_file($source . '/var/uploads/images/.htaccess')) { copy($source . '/var/uploads/images/.htaccess', $site . '/var/uploads/images/.htaccess'); }
$config = json_decode((string) file_get_contents($site . '/var/sys/config.json'), true);
$config['debug'] = true;
file_put_contents($site . '/var/sys/config.json', json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$db = new Portix\Infrastructure\Database($site . '/database/' . $dbName);
(new Portix\Infrastructure\Migrator($db))->migrate();
$pdo = $db->connection();
$hash = password_hash('recette-mot-de-passe', PASSWORD_DEFAULT);
$pdo->prepare('UPDATE users SET password_hash = ? ')->execute([$hash]);
$repos = new Portix\Repository\RepositoryRegistry($db);
foreach (['auto' => Portix\Domain\UserRole::AUTONOMOUS, 'red' => Portix\Domain\UserRole::REDACTOR] as $pseudo => $role) {
    if ($repos->users()->find($pseudo) === null) {
        $repos->users()->create($pseudo, $hash, $pseudo . '@example.test', ucfirst($pseudo), 'Essai', false, true);
    }
    $values = Portix\Domain\UserRole::apply($role);
    $pdo->prepare('UPDATE users SET is_admin = ?, is_redactor = 1, article_permissions = ? WHERE pseudo = ?')->execute([$values['is_admin'], $values['article_permissions'], $pseudo]);
}
$pdo->exec('DELETE FROM rate_limits');
file_put_contents($site . '/router.php', '<?php $p=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH); if($p!=="/" && is_file(__DIR__.$p) && !str_ends_with($p, ".php")) { return false; } require __DIR__."/index.php";');
$adminPseudo = (string) $pdo->query("SELECT pseudo FROM users WHERE is_admin = 1 ORDER BY pseudo LIMIT 1")->fetchColumn();
$pdo = null; $db = null;
return [$dbName, $adminPseudo];

})();

$allModules = ($argv[3] ?? '') === 'all-modules';
$dbFile = $site . '/database/' . $dbName;
$password = 'recette-mot-de-passe';

$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
if ($allModules) { $pdo->exec('UPDATE modules SET enabled = 1'); }
$pdo->exec('DELETE FROM rate_limits');
$pdo = null;
$pristine = $dbFile . '.pristine';
copy($dbFile, $pristine);
$sysPristine = [];
foreach (glob($site . '/var/sys/*.json') as $f) { $sysPristine[$f] = file_get_contents($f); }
$restore = static function () use ($dbFile, $pristine, $sysPristine): void {
    copy($pristine, $dbFile);
    @unlink($dbFile . '-wal'); @unlink($dbFile . '-shm');
    foreach ($sysPristine as $f => $c) { file_put_contents($f, $c); }
};

// ---------- serveur ----------
$socket = stream_socket_server('tcp://127.0.0.1:0');
$address = stream_socket_get_name($socket, false); fclose($socket);
$base = 'http://' . $address;
$server = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-d', 'error_reporting=E_ALL', '-S', $address, '-t', $site, $site . '/router.php'],
    [['pipe', 'r'], ['file', $site . '/server.log', 'w'], ['file', $site . '/server.log', 'a']], $pipes, $site);
register_shutdown_function(static function () use (&$server) { if (is_resource($server)) { proc_terminate($server); } });

$request = static function (string $path, string $method = 'GET', array $fields = [], string $cookie = '', array $extra = []) use ($base): array {
    $headers = ['Accept: text/html'];
    if ($cookie !== '') { $headers[] = 'Cookie: ' . $cookie; }
    $body = '';
    if ($method === 'POST') { $headers[] = 'Content-Type: application/x-www-form-urlencoded'; $body = http_build_query($fields); }
    $ctx = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", array_merge($headers, $extra)), 'content' => $body, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]]);
    for ($i = 0; $i < 3; $i++) {
        $t0 = microtime(true);
        $text = @file_get_contents($base . '/' . ltrim($path, '/'), false, $ctx);
        $h = $http_response_header ?? [];
        preg_match('~HTTP/\S+ (\d+)~', $h[0] ?? '', $m);
        if (isset($m[1])) {
            $loc = preg_match('/^Location:\s*(\S+)/mi', implode("\n", $h), $l) ? $l[1] : '';
            $set = preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi', implode("\n", $h), $c) ? $c[1] : '';
            return ['code' => (int) $m[1], 'html' => $text === false ? '' : $text, 'location' => $loc, 'cookie' => $set, 'ms' => (int) ((microtime(true) - $t0) * 1000)];
        }
        usleep(200000);
    }
    return ['code' => 0, 'html' => '', 'location' => '', 'cookie' => '', 'ms' => 0];
};
for ($i = 0; $i < 50 && $request('login.html')['code'] === 0; $i++) { usleep(100000); }

$tokenOf = static fn (string $html): string => preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m) ? $m[1] : '';
$login = static function (string $pseudo) use ($request, $tokenOf, $password, $dbFile): string {
    $p = new PDO('sqlite:' . $dbFile); $p->exec('DELETE FROM rate_limits'); $p = null;
    $page = $request('login.html');
    $cookie = $page['cookie'];
    $r = $request('login.html', 'POST', ['pseudo' => $pseudo, 'pass' => $password, 'csrf_token' => $tokenOf($page['html'])], $cookie);
    if ($r['code'] !== 302) { throw new RuntimeException("connexion impossible pour $pseudo ({$r['code']})"); }
    return $r['cookie'] ?: $cookie;
};
$openIntervention = static function (string &$cookie) use ($request, $tokenOf, $password): void {
    $gate = $request('Admin-intervention.html', 'GET', [], $cookie);
    $r = $request('Admin-intervention.html', 'POST', ['csrf_token' => $tokenOf($gate['html']), 'intervention_action' => 'open', 'pass' => $password, 'retour' => 'Admin.html'], $cookie);
    if ($r['cookie'] !== '') { $cookie = $r['cookie']; }
    if ($r['code'] !== 303) { throw new RuntimeException('ouverture du mode intervention impossible (' . $r['code'] . ')'); }
};
$dom = static function (string $html): DOMXPath { $d = new DOMDocument(); @$d->loadHTML('<?xml encoding="utf-8"?>' . $html); return new DOMXPath($d); };
$text = static fn (?DOMNode $n): string => $n === null ? '' : trim(preg_replace('/\s+/u', ' ', $n->textContent));

// ---------- instantané des données ----------
$volatileTables = '/^(audit_logs|application_logs|rate_limits|analytics_.*|schema_migrations|module_sync_state|article_autosaves|indexnow_queue|content_revisions|sqlite_sequence)$/';
$snapshot = static function () use ($dbFile, $site, $volatileTables): array {
    $p = new PDO('sqlite:' . $dbFile);
    $out = [];
    foreach ($p->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN) as $t) {
        if (preg_match($volatileTables, $t)) { continue; }
        $rows = [];
        foreach ($p->query('SELECT * FROM "' . $t . '"')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            foreach ($row as $k => $v) { if (preg_match('/(_at|_on|date|expires|last_login)$/i', (string) $k)) { unset($row[$k]); } }
            $rows[] = json_encode($row, JSON_UNESCAPED_UNICODE);
        }
        sort($rows);
        $out['db:' . $t] = $rows;
    }
    foreach (glob($site . '/var/sys/*.json') as $f) {
        $j = json_decode((string) file_get_contents($f), true);
        if (is_array($j)) { array_walk_recursive($j, static function (&$v, $k) { if (preg_match('/(_at|time|last_run|expires)$/i', (string) $k)) { $v = '*'; } }); }
        $out['sys:' . basename($f)] = [json_encode($j, JSON_UNESCAPED_UNICODE)];
    }
    return $out;
};
$diff = static function (array $a, array $b): array {
    $changes = [];
    foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) {
        $x = $a[$k] ?? []; $y = $b[$k] ?? [];
        if ($x !== $y) {
            $removed = array_values(array_diff($x, $y)); $added = array_values(array_diff($y, $x));
            $changes[$k] = ['-' => array_slice($removed, 0, 3), '+' => array_slice($added, 0, 3), 'n' => count($removed) + count($added)];
        }
    }
    return $changes;
};

$findings = [];
$add = static function (string $severity, string $category, string $where, string $what, array $extra = []) use (&$findings): void {
    $findings[] = ['severity' => $severity, 'category' => $category, 'where' => $where, 'what' => $what] + $extra;
};
$mutating = '/(delete|remove|purge|uninstall|empty|restore|rollback|revoke|resend|disconnect|logout|reset|cancel|close|toggle|publish|approve|reject|status|duplicate|move|up\b|down\b|install|apply|invite|send)/i';

// ---------- 1. parcours GET par rôle ----------
$catalog = Portix\Navigation\AdminNavigation::taskCatalog();
$_LANG = []; include $site . '/var/lang/fr.php'; $translator = new Portix\Support\Translator($_LANG);
$menuLabels = [];
foreach ($catalog as $items) { foreach ($items as $url => [, $key]) { $menuLabels[$url] = $translator->text($key); } }
$seeds = array_merge(['Admin.html', 'Admin-writing.html', 'Admin-management.html', 'Admin-configuration.html', 'Admin-assistant.html', 'personnal.html',
    'Admin-articles-new.html', 'Admin-news-new.html', 'Admin-users-invite.html', 'Admin-assistant-all.html', 'Admin-assistant-summary.html', 'Admin-assistant-handover.html'], array_keys($menuLabels));
foreach (Portix\Navigation\AdminNavigation::GROUPS as $area => $groups) { foreach (array_keys($groups) as $g) { $seeds[] = "Admin-$area-$g.html"; } }

$crawl = static function (string $role, string $cookie, int $limit) use ($request, $dom, $text, $seeds, $mutating, $add, $menuLabels): array {
    $queue = $seeds; $seen = []; $pages = []; $skipped = [];
    while ($queue !== [] && count($pages) < $limit) {
        $url = array_shift($queue);
        $key = preg_replace('/([?&])(csrf_token|t)=[^&]*/', '$1', $url);
        $shape = preg_replace('/-\d+(\.html)/', '-N$1', preg_replace('/\?.*$/', '', $key));
        if (isset($seen[$key])) { continue; }
        $seen[$key] = true;
        // Au plus deux variantes de la même forme d'adresse (fiches numérotées, filtres).
        $variants = count(array_filter(array_keys($pages), static fn ($u) => preg_replace('/-\d+(\.html)/', '-N$1', preg_replace('/\?.*$/', '', $u)) === $shape));
        if ($variants >= 2) { continue; }
        if (preg_match($mutating, basename(preg_replace('/\?.*$/', '', $url))) && !in_array($url, $seeds, true)) { $skipped[$url] = true; continue; }
        $r = $request($url, 'GET', [], $cookie);
        $pages[$url] = ['code' => $r['code'], 'location' => $r['location'], 'ms' => $r['ms']];
        if ($r['code'] >= 500 || $r['code'] === 0) { $add('bloquant', 'erreur serveur', "$role $url", 'code ' . $r['code']); continue; }
        if ($r['code'] !== 200) { continue; }
        $html = $r['html'];
        if (preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)\b[^<]{0,200}/', $html, $m)) { $add('important', 'erreur PHP visible', "$role $url", trim(strip_tags($m[0]))); }
        $stripped = preg_replace('~<(textarea|script)\b.*?</\1>|<div[^>]*(?:ql-editor|portix-editor|article-body)[^>]*>.*?</div>~s', '', $html);
        if (preg_match('/\{\{[^}]{0,60}\}\}|\{%[^%]{0,60}%\}/', $stripped, $m)) { $add('important', 'balise de gabarit visible', "$role $url", $m[0]); }
        $x = $dom($html);
        $main = $x->query('//main[@id="admin-content"]')->item(0) ?? $x->query('//main')->item(0);
        $h1s = $main ? $x->query('.//h1', $main) : $x->query('//h1');
        if ($h1s->length === 0) { $add('mineur', 'titre absent', "$role $url", 'aucun titre principal'); }
        elseif ($h1s->length > 1) { $add('mineur', 'plusieurs titres', "$role $url", $h1s->length . ' titres principaux'); }
        $h1 = $text($h1s->item(0));
        $pages[$url]['h1'] = $h1;
        $pages[$url]['title'] = $text($x->query('//title')->item(0));
        if (isset($menuLabels[$url]) && $h1 !== $menuLabels[$url]) { $add('mineur', 'titre différent du menu', "$role $url", "titre « $h1 », menu « {$menuLabels[$url]} »"); }
        $visible = $main ? $text($main) : '';
        foreach (['bénévole', 'Bénévole', 'association', 'Lorem', 'TODO', 'FIXME', 'undefined', 'Array', 'NaN'] as $word) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/u', $visible)) { $add('mineur', 'texte suspect', "$role $url", "« $word » dans la page"); }
        }
        foreach ($x->query('//a[@href]') as $a) {
            $href = html_entity_decode($a->getAttribute('href'));
            if (preg_match('~^(https?:|mailto:|tel:|#|javascript:)~', $href) || $href === '' || $href === './' || $href === '/') { continue; }
            $href = ltrim(preg_replace('~^\./~', '', $href), '/');
            $pages[$url]['links'][] = ['href' => $href, 'label' => $text($a)];
            if (preg_match('~^(Admin[-A-Za-z0-9_]*\.html|personnal\.html)(\?[^#]*)?~', $href, $m)) { $queue[] = $m[0]; }
        }
        foreach ($x->query('//img[@src]') as $img) {
            $src = $img->getAttribute('src');
            if (preg_match('~^(data:|https?:)~', $src)) { continue; }
            $pages[$url]['images'][] = ltrim($src, './');
        }
        $pages[$url]['forms'] = [];
        foreach ($x->query('//form') as $form) {
            $method = strtolower($form->getAttribute('method') ?: 'get');
            $action = $form->getAttribute('action') ?: $url;
            $fields = []; $buttons = []; $hasFile = false; $required = [];
            foreach ($x->query('.//input|.//select|.//textarea|.//button', $form) as $f) {
                $name = $f->getAttribute('name'); $type = strtolower($f->getAttribute('type'));
                if ($f->nodeName === 'button' || $type === 'submit') { if ($name !== '') { $buttons[] = [$name, $f->getAttribute('value'), $text($f)]; } else { $buttons[] = ['', '', $text($f)]; } continue; }
                if ($name === '') { continue; }
                if ($type === 'file') { $hasFile = true; continue; }
                if ($f->hasAttribute('required')) { $required[] = $name; }
                if ($f->nodeName === 'select') {
                    $sel = $x->query('.//option[@selected]', $f); $first = $x->query('.//option', $f)->item(0); $opts = $sel->length ? $sel : ($first ? [$first] : []);
                    $vals = []; foreach ($opts as $o) { $vals[] = $o->getAttribute('value'); }
                    if ($f->hasAttribute('multiple')) { $n = rtrim($name, '[]'); foreach ($sel as $o) { $fields[$n][] = $o->getAttribute('value'); } } else { $fields[$name] = $vals[0] ?? ''; }
                } elseif (in_array($type, ['checkbox', 'radio'], true)) {
                    if ($f->hasAttribute('checked')) { if (str_ends_with($name, '[]')) { $fields[substr($name, 0, -2)][] = $f->getAttribute('value') ?: 'on'; } else { $fields[$name] = $f->getAttribute('value') ?: 'on'; } }
                } elseif (str_ends_with($name, '[]')) {
                    $fields[substr($name, 0, -2)][] = $f->nodeName === 'textarea' ? $f->textContent : $f->getAttribute('value');
                } else {
                    $fields[$name] = $f->nodeName === 'textarea' ? $f->textContent : $f->getAttribute('value');
                }
            }
            $pages[$url]['forms'][] = ['method' => $method, 'action' => $action, 'fields' => $fields, 'buttons' => $buttons, 'file' => $hasFile, 'required' => $required, 'class' => $form->getAttribute('class')];
        }
    }
    return ['pages' => $pages, 'skipped' => array_keys($skipped)];
};

$snap0 = $snapshot();
$adminCookie = $login($adminPseudo);
// Règle du mode intervention : sans le mode, chaque page de Configuration renvoie au mode, et rien d'autre.
$noIntervention = $crawl('admin-sans-mode', $adminCookie, 400);
$openIntervention($adminCookie);
$admin = $crawl('admin', $adminCookie, 500);
$snapAfterGet = $snapshot();
foreach ($diff($snap0, $snapAfterGet) as $k => $c) { $add('important', 'donnée modifiée par une simple visite', $k, json_encode($c, JSON_UNESCAPED_UNICODE)); }

// Liens cassés et images manquantes (côté administrateur)
$status = [];
foreach ($admin['pages'] as $u => $p) { $status[preg_replace('/\?.*$/', '', $u)] = $p['code']; }
foreach ($admin['pages'] as $u => $p) {
    foreach ($p['links'] ?? [] as $l) {
        $target = preg_replace('/[?#].*$/', '', $l['href']);
        if ($target === '' ) { continue; }
        if (!isset($status[$target])) { $r = $request($target, 'GET', [], $adminCookie); $status[$target] = $r['code']; }
        if (in_array($status[$target], [404, 500, 0], true)) { $add('important', 'lien cassé', "admin $u", "« {$l['label']} » → {$l['href']} (code {$status[$target]})"); }
    }
    foreach ($p['images'] ?? [] as $src) {
        if (!isset($status['img:' . $src])) { $status['img:' . $src] = $request($src)['code']; }
        if ($status['img:' . $src] !== 200) { $add('mineur', 'image manquante', "admin $u", "$src (code {$status['img:' . $src]})"); }
    }
}

// Mode intervention : comparaison avec la règle de l'inventaire
$modules = (new PDO('sqlite:' . $dbFile))->query('SELECT * FROM modules')->fetchAll(PDO::FETCH_ASSOC);
foreach ($noIntervention['pages'] as $u => $p) {
    $args = explode('-', preg_replace('/(\.html)?(\?.*)?$/', '', $u));
    if ($args[0] !== 'Admin') { continue; }
    $sections = Portix\Navigation\AdminNavigation::sections($site, $modules, true, true, $args, $translator);
    $expected = Portix\Navigation\AdminNavigation::requiresIntervention($sections['configuration'], $args, 'GET');
    $got = $p['code'] === 303 && str_contains($p['location'], 'Admin-intervention.html');
    if ($expected !== $got) { $add('important', 'mode intervention', "admin-sans-mode $u", $expected ? 'devrait demander le mode intervention, ne le fait pas (code ' . $p['code'] . ')' : 'demande le mode intervention sans raison'); }
}

// ---------- 2. formulaires : enregistrer sans rien changer ----------
$formsTried = 0; $formsSkipped = [];
foreach ($admin['pages'] as $u => $p) {
    foreach ($p['forms'] ?? [] as $i => $f) {
        if ($f['method'] !== 'post') { continue; }
        $label = "$u #$i";
        $chosen = null;
        $save = '/^(Enregistrer|Sauvegarder|Suivant|Mettre à jour les réglages|Enregistrer les réglages)/u';
        $danger = '/(Supprimer|Désactiver|Activer|brouillon|Publier|Renvoyer|Accepter|Restaurer|Vider|Retirer|Envoyer|Désinstaller|Archiver|Déplacer|Appliquer|Lui envoyer|Quitter|Annuler|Fermer|Tests|Suite de tests|Importer|Installer|Créer un point|Vérifier|Exporter|Inviter|mot de passe|[↑↓☰])/u';
        foreach ($f['buttons'] as $b) { if (preg_match($save, $b[2]) && !preg_match($danger, $b[2])) { $chosen = $b; break; } }
        $hidden = implode(' ', array_map(static fn ($k, $v) => is_array($v) ? $k : "$k=$v", array_keys($f['fields']), $f['fields']));
        $emptyRequired = array_filter($f['required'], static fn ($n) => ($f['fields'][$n] ?? '') === '');
        if ($chosen === null || $f['file'] || $emptyRequired !== [] || preg_match('/(intervention|disconnect|login)/', $f['action'])) {
            $formsSkipped[] = "$label (boutons : " . implode(', ', array_column($f['buttons'], 2)) . ($emptyRequired ? ' ; champs vides obligatoires : ' . implode(', ', $emptyRequired) : '') . ')';
            continue;
        }
        $fields = $f['fields'];
        if ($chosen !== null && $chosen[0] !== '') { $fields[$chosen[0]] = $chosen[1]; }
        $page = $request($u, 'GET', [], $adminCookie);
        if (isset($fields['csrf_token'])) { $fields['csrf_token'] = $tokenOf($page['html']); }
        $before = $snapshot();
        $r = $request($f['action'], 'POST', $fields, $adminCookie);
        $after = $snapshot();
        $formsTried++;
        $btn = $chosen[2] ?? '(sans bouton)';
        if ($r['code'] >= 500 || $r['code'] === 0) { $add('bloquant', 'formulaire en erreur', $label, "bouton « $btn » : code {$r['code']}"); }
        if (preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)\b[^<]{0,200}/', $r['html'], $m)) { $add('important', 'erreur PHP visible', "POST $label", trim(strip_tags($m[0]))); }
        if (in_array($r['code'], [403, 404, 405], true)) { $add('important', 'formulaire refusé', $label, "bouton « $btn » : code {$r['code']} pour l'administrateur"); }
        if ($r['code'] === 200) {
            $x = $dom($r['html']);
            $errs = [];
            foreach ($x->query('//*[contains(@class,"field-error") or contains(@class,"setting-error") or @role="alert" or contains(@class,"warning") or contains(@class,"error")]') as $e) { $t = $text($e); if ($t !== '') { $errs[] = $t; } }
            $errs = array_unique($errs);
            if ($errs !== []) { $add('important', 'valeurs présentes refusées', $label, "bouton « $btn » : " . mb_substr(implode(' | ', $errs), 0, 300)); }
        }
        $changes = $diff($before, $after);
        // Clé par clé pour les fichiers de réglages : une valeur existante qui change est un défaut ;
        // une valeur par défaut simplement écrite pour la première fois ne l'est pas.
        $real = []; $defaults = [];
        foreach ($changes as $k => $c) {
            if (str_starts_with($k, 'sys:')) {
                $old = json_decode($before[$k][0] ?? 'null', true) ?: []; $new = json_decode($after[$k][0] ?? 'null', true) ?: [];
                foreach ($new as $key => $value) {
                    if (!array_key_exists($key, $old)) { $defaults[] = "$k.$key"; }
                    elseif ($old[$key] !== $value) { $real[] = "$k.$key : " . json_encode($old[$key], JSON_UNESCAPED_UNICODE) . ' → ' . json_encode($value, JSON_UNESCAPED_UNICODE); }
                }
                foreach ($old as $key => $value) { if (!array_key_exists($key, $new)) { $real[] = "$k.$key supprimé"; } }
            } elseif ($c['-'] === []) {
                $defaults[] = "$k (+{$c['n']} lignes)";
            } else {
                // Lignes appariées par leur première colonne : seules les colonnes changées sont citées.
                $oldRows = []; foreach (array_diff($before[$k], $after[$k]) as $j) { $r0 = json_decode($j, true); $oldRows[(string) reset($r0)] = $r0; }
                $parts = [];
                foreach (array_diff($after[$k], $before[$k]) as $j) {
                    $r1 = json_decode($j, true); $id = (string) reset($r1);
                    if (!isset($oldRows[$id])) { $parts[] = "ligne $id ajoutée"; continue; }
                    foreach ($r1 as $col => $v) { if (($oldRows[$id][$col] ?? null) !== $v) { $o = $oldRows[$id][$col] ?? null; $parts[] = "$id.$col : " . mb_substr(json_encode($o, JSON_UNESCAPED_UNICODE), 0, 80) . ' → ' . mb_substr(json_encode($v, JSON_UNESCAPED_UNICODE), 0, 80); } }
                    unset($oldRows[$id]);
                }
                foreach (array_keys($oldRows) as $id) { $parts[] = "ligne $id supprimée"; }
                $onlyNullToEmpty = $parts !== [] && array_reduce($parts, static fn ($ok, $x) => $ok && str_ends_with($x, ': null → ""'), true);
                if ($onlyNullToEmpty) { $defaults[] = "$k (" . implode(', ', $parts) . ')'; } else { $real[] = "$k : " . implode(' ; ', array_slice($parts, 0, 8)); }
            }
        }
        if ($real !== []) { $add('important', 'enregistrement sans changement qui modifie des données', $label, "bouton « $btn » : " . implode(' ; ', $real)); }
        if ($defaults !== []) { $add('info', 'valeurs par défaut écrites au premier enregistrement', $label, implode(', ', $defaults)); }
        $restore();
        $adminCookie = $login($adminPseudo);
        $openIntervention($adminCookie);
    }
}

// ---------- 3. droits : rédacteur, rédacteur autonome, visiteur ----------
$writing = '~^(Admin(-writing|-articles(-new|-edit-\d+|-preview)?|-news(-new|-edit-\d+)?|-media.*)?\.html|personnal\.html)(\?.*)?$~';
foreach (['red' => 'rédacteur', 'auto' => 'rédacteur autonome', '' => 'visiteur'] as $pseudo => $roleName) {
    $cookie = $pseudo === '' ? '' : $login($pseudo);
    $roleCrawl = $pseudo === '' ? ['pages' => []] : $crawl($roleName, $cookie, 200);
    foreach ($admin['pages'] as $u => $p) {
        if ($p['code'] !== 200) { continue; }
        $allowed = $pseudo !== '' && preg_match($writing, $u);
        if ($allowed) { continue; }
        $r = $request($u, 'GET', [], $cookie);
        $refused = in_array($r['code'], [302, 303, 401, 403, 404], true) || str_contains($r['html'], 'name="pass"') || preg_match('/(Accès refusé|Connexion requise|introuvable)/u', $r['html']);
        if (!$refused) { $add('bloquant', 'accès non autorisé', "$roleName $u", "page d'administration ouverte (code {$r['code']}, titre « " . ($dom($r['html'])->query('//main//h1')->item(0)?->textContent ?? '') . ' »)'); }
    }
    // Les formulaires de l'administrateur rejoués avec la session de ce rôle
    foreach ($admin['pages'] as $u => $p) {
        foreach ($p['forms'] ?? [] as $f) {
            if ($f['method'] !== 'post' || preg_match($writing, $f['action']) && $pseudo !== '' || preg_match('/(login|disconnect|personnal)/', $f['action'])) { continue; }
            $fields = $f['fields'];
            if (isset($fields['csrf_token'])) { $fields['csrf_token'] = $pseudo === '' ? '' : $tokenOf($request('Admin.html', 'GET', [], $cookie)['html']); }
            foreach ($f['buttons'] as $b) { if ($b[0] !== '') { $fields[$b[0]] = $b[1]; break; } }
            $before = $snapshot();
            $r = $request($f['action'], 'POST', $fields, $cookie);
            $changes = $diff($before, $snapshot());
            if ($changes !== []) { $add('bloquant', 'action interdite exécutée', "$roleName POST {$f['action']}", mb_substr(json_encode($changes, JSON_UNESCAPED_UNICODE), 0, 400)); $restore(); }
        }
    }
    // Ce que le rôle voit : pages en erreur dans son propre parcours
    foreach ($roleCrawl['pages'] as $u => $p) {
        if ($p['code'] === 200 && !preg_match($writing, $u) && !in_array($u, ['Admin.html'], true)) {
            $add('important', 'page hors Rédaction visible', "$roleName $u", 'atteinte depuis ses propres liens (titre « ' . ($p['h1'] ?? '') . ' »)');
        }
        foreach ($p['links'] ?? [] as $l) {
            $t = preg_replace('/[?#].*$/', '', $l['href']);
            if (preg_match('~^Admin-(management|configuration|config|users|menu|footer|home|insights|contact|affiliation|dwl|safety|search|share|diagnostics|assistant|intervention)~', $t)) {
                $add('important', 'lien vers une zone interdite', "$roleName $u", "« {$l['label']} » → {$l['href']}");
            }
        }
    }
}

// ---------- 4. modules désactivés un par un ----------
$p = new PDO('sqlite:' . $dbFile);
$prefixes = $p->query("SELECT prefix FROM modules WHERE enabled = 1 AND prefix NOT IN ('USR','articles','home','search','menu')")->fetchAll(PDO::FETCH_COLUMN);
$p = null;
foreach ($prefixes as $prefix) {
    $p = new PDO('sqlite:' . $dbFile); $p->prepare('UPDATE modules SET enabled = 0 WHERE prefix = ?')->execute([$prefix]); $p = null;
    foreach (['Admin.html', 'Admin-writing.html', 'Admin-management.html', 'Admin-configuration.html'] as $u) {
        $r = $request($u, 'GET', [], $adminCookie);
        if ($r['code'] >= 500) { $add('bloquant', 'module désactivé', "$prefix $u", 'code ' . $r['code']); continue; }
        foreach ($dom($r['html'])->query('//a[@href]') as $a) {
            $h = $a->getAttribute('href');
            if (preg_match('~^Admin-' . preg_quote($prefix, '~') . '(-|\.html)~', $h)) { $add('important', 'module désactivé encore proposé', "$prefix $u", "lien « " . trim($a->textContent) . " » → $h"); }
        }
    }
    $r = $request('Admin-' . $prefix . '.html', 'GET', [], $adminCookie);
    if ($r['code'] === 200 && !preg_match('/(introuvable|désactivé)/u', $r['html'])) { $add('important', 'module désactivé encore ouvert', "Admin-$prefix.html", 'la page répond 200'); }
    $restore();
}

file_put_contents($reportFile, json_encode(['findings' => $findings, 'pages' => array_map(static fn ($p) => array_intersect_key($p, array_flip(['code', 'location', 'h1', 'title', 'ms'])), $admin['pages']),
    'skipped_get' => $admin['skipped'], 'forms_tried' => $formsTried, 'forms_skipped' => $formsSkipped, 'no_intervention' => array_map(static fn ($p) => $p['code'] . ' ' . $p['location'], $noIntervention['pages'])], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo 'Pages administrateur : ' . count($admin['pages']) . ' ; formulaires essayés : ' . $formsTried . ' ; ignorés : ' . count($formsSkipped) . ' ; constats : ' . count($findings) . "\n";
proc_terminate($server);
echo 'Copie de travail : ' . $site . "\n";
