<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';
require $source . '/includes/class/settings.class.php';

$fixture = sys_get_temp_dir() . '/p3-assistant-walk-' . bin2hex(random_bytes(6));
mkdir($fixture, 0770, true);
$skip = ['.git', 'database', 'sessions', 'tmp', 'dist', 'var/private', 'var/sys', 'var/uploads', 'var/cache', 'var/modules/home'];
$copy = static function (string $from, string $to, string $relative = '') use (&$copy, $skip): void {
    foreach (scandir($from) ?: [] as $name) {
        if ($name === '.' || $name === '..') { continue; }
        $rel = ltrim($relative . '/' . $name, '/');
        if (in_array($rel, $skip, true) || is_link($from . '/' . $name)) { continue; }
        if (is_dir($from . '/' . $name)) { @mkdir($to . '/' . $name, 0770, true); $copy($from . '/' . $name, $to . '/' . $name, $rel); }
        else { copy($from . '/' . $name, $to . '/' . $name); }
    }
};
$check = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$server = null; $db = null; $repos = null; $status = 0;
try {
    $copy($source, $fixture);
    $db = new Portix\Infrastructure\Database($fixture . '/database/flow-test.sqlite');
    (new Portix\Infrastructure\Migrator($db))->migrate();
    $repos = new Portix\Repository\RepositoryRegistry($db);
    $installer = new Portix\Module\ModuleInstaller($db, $repos->modules());
    foreach (glob($fixture . '/var/modules/*/desc.xml') ?: [] as $file) {
        $manifest = Portix\Module\ModuleManifest::fromXml($file, basename(dirname($file)));
        if ($manifest['schema_format'] === 'desc-csv' && !is_dir(dirname($file) . '/database')) { mkdir(dirname($file) . '/database', 0770, true); }
        $installer->installDirectory(dirname($file));
    }
    $hash = password_hash('un-mot-de-passe-solide', PASSWORD_DEFAULT);
    $repos->users()->create('alice', $hash, 'alice@example.test', 'Durand', 'Alice', true, true);
    (new Portix\Installation\DefaultContentSeeder())->seed($db->connection(), 'alice', gmdate('Y-m-d H:i:s'));
    Portix\Configuration\SiteConfiguration::load($fixture)->update(['database_file' => 'flow-test.sqlite', 'defaultpage' => 'home', 'template' => 'six-cordes-ux-clair', 'title' => 'Flow test', 'debug' => true]);
    file_put_contents($fixture . '/router.php', '<?php $p=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH); if($p!=="/" && is_file(__DIR__.$p)) { return false; } require __DIR__."/index.php";');
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (!$socket) { throw new RuntimeException($error); }
    $address = stream_socket_get_name($socket, false); fclose($socket);
    $base = 'http://' . $address;
    $server = proc_open([PHP_BINARY, '-S', $address, '-t', $fixture, $fixture . '/router.php'],
        [['pipe', 'r'], ['file', $fixture . '/server.log', 'a'], ['file', $fixture . '/server.log', 'a']], $pipes, $fixture);
    if (!is_resource($server)) { throw new RuntimeException('Test server unavailable'); }
    fclose($pipes[0]);
    $request = static function (string $path, string $method = 'GET', string $body = '', array $headers = []) use ($base): array {
        $context = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10]]);
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $text = @file_get_contents($base . $path, false, $context);
            $responseHeaders = $http_response_header ?? [];
            preg_match('~HTTP/\S+ (\d+)~', $responseHeaders[0] ?? '', $match);
            $code = (int) ($match[1] ?? 0);
            if ($code !== 0 || $method !== 'GET' || $attempt === 2) { return [$code, $text === false ? '' : $text, $responseHeaders]; }
            usleep(150000 * ($attempt + 1));
        }
        throw new RuntimeException('Réponse HTTP absente.');
    };
    for ($i = 0; $i < 40; $i++) { if ($request('/')[0] !== 0) { break; } usleep(100000); }

    // Parcours complet de l'assistant « Me guider » (revue demandée par Marc le 11 décembre 2026).
    $good = 'un-mot-de-passe-solide';
    $cookieOf = static function (array $headers): string { return preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi', implode("\n", $headers), $m) ? $m[1] : ''; };
    $tokenOf = static function (string $html): string { return preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m) ? $m[1] : ''; };
    $locationOf = static function (array $headers): string { return preg_match('/^Location:\s*(\S+)/mi', implode("\n", $headers), $m) ? $m[1] : ''; };
    $form = ['Content-Type: application/x-www-form-urlencoded'];
    $page = $request('/login.html');
    $auth = array_merge($form, ['Cookie: ' . $cookieOf($page[2])]);
    $logged = $request('/login.html', 'POST', http_build_query(['pseudo' => 'alice', 'pass' => $good, 'csrf_token' => $tokenOf($page[1])]), $auth);
    $auth[1] = 'Cookie: ' . ($cookieOf($logged[2]) ?: substr($auth[1], 8));
    $problems = [];
    $note = static function (string $where, string $what) use (&$problems): void { $problems[] = $where . ' : ' . $what; };
    $dom = static function (string $html): DOMXPath { $d = new DOMDocument(); @$d->loadHTML('<?xml encoding="utf-8"?>' . $html); return new DOMXPath($d); };
    $badText = static fn (string $html): bool => (bool) preg_match('/(Warning|Notice|Fatal error|Deprecated)\b.*\.php/i', $html) || str_contains($html, '{{') || str_contains($html, '{%');

    $list = $request('/Admin-assistant.html', 'GET', '', $auth);
    $check($list[0] === 200, 'sommaire de l’assistant');
    if ($badText($list[1])) { $note('sommaire', 'texte technique ou balise de gabarit visible'); }
    preg_match_all('~href="(Admin-assistant-([a-z0-9_]+)\.html)"~', $list[1], $m);
    $panels = array_values(array_unique(array_diff($m[2], ['summary', 'handover', 'all'])));
    $check(count($panels) >= 10, 'au moins dix écrans listés (' . count($panels) . ')');
    $seenLinks = [];
    $filled = [];
    $walk = [];
    foreach ($panels as $panel) {
        $url = '/Admin-assistant-' . $panel . '.html';
        $answer = $request($url, 'GET', '', $auth);
        if ($answer[0] !== 200) { $note($panel, 'code ' . $answer[0]); continue; }
        if ($badText($answer[1])) { $note($panel, 'texte technique ou balise de gabarit visible'); }
        $x = $dom($answer[1]);
        $h1 = trim((string) $x->query('//main//h1')->item(0)?->textContent);
        if ($h1 === '') { $note($panel, 'pas de titre'); }
        if ($x->query('//main//h1')->length !== 1) { $note($panel, 'nombre de titres principaux : ' . $x->query('//main//h1')->length); }
        foreach ($x->query('//main//a[@href][not(ancestor::nav[contains(@class,"ux-breadcrumb")])]') as $link) {
            $href = $link->getAttribute('href');
            $label = trim(preg_replace('/\s+/', ' ', $link->textContent));
            if (preg_match('~^(https?:|mailto:|#)~', $href)) { continue; }
            if (!isset($seenLinks[$href])) {
                $target = $request('/' . ltrim($href, '/'), 'GET', '', $auth);
                $seenLinks[$href] = $target[0];
            }
            $code = $seenLinks[$href];
            if (!in_array($code, [200, 303, 302], true)) { $note($panel, "lien « $label » → $href : code $code"); }
            if ($label === 'Voir tous les réglages' && !str_starts_with($href, 'Admin-assistant-all.html')) { $note($panel, "« Voir tous les réglages » sort de l’assistant ($href)"); }
            if (!str_starts_with($href, 'Admin-assistant') && !in_array($label, ['Ouvrir la page', 'Ouvrir la page complète', 'Voir et valider', 'récapitulatif'], true)
                && $x->query('//main//form[contains(@class,"settings-form")]')->length > 0) {
                $note($panel, "sortie de l’assistant par « $label » → $href");
            }
        }
        $formNode = $x->query('//main//form[contains(@class,"settings-form")]')->item(0);
        $previous = '';
        foreach ($x->query('//main//a') as $link) { if (trim($link->textContent) === 'Écran précédent') { $previous = $link->getAttribute('href'); } }
        $walk[$panel] = ['title' => $h1, 'previous' => $previous, 'next' => ''];
        if ($formNode === null) { continue; }
        $fields = [];
        foreach ($x->query('.//input|.//select|.//textarea', $formNode) as $field) {
            $name = $field->getAttribute('name');
            if ($name === '') { continue; }
            $type = strtolower($field->getAttribute('type'));
            if ($field->nodeName === 'select') {
                $selected = $x->query('.//option[@selected]', $field)->item(0) ?? $x->query('.//option', $field)->item(0);
                $value = $selected?->getAttribute('value') ?? '';
                if ($field->hasAttribute('multiple')) { $fields[$name][] = $value; continue; }
                $fields[$name] = $value;
            } elseif (in_array($type, ['checkbox', 'radio'], true)) {
                if ($field->hasAttribute('checked')) {
                    if (str_ends_with($name, '[]')) { $fields[substr($name, 0, -2)][] = $field->getAttribute('value'); } else { $fields[$name] = $field->getAttribute('value') ?: '1'; }
                }
            } elseif ($type !== 'submit' && $type !== 'button' && $type !== 'file') {
                $value = $field->nodeName === 'textarea' ? $field->textContent : $field->getAttribute('value');
                // Un champ obligatoire encore vide est rempli comme le ferait une personne.
                if ($value === '' && $field->hasAttribute('required')) {
                    $value = $type === 'email' ? 'contact@example.test' : ($type === 'url' ? 'https://example.test' : 'Essai');
                    $filled[] = $panel . '.' . $name;
                }
                $fields[$name] = $value;
            }
        }
        $posted = $request($url, 'POST', http_build_query($fields), $auth);
        $next = $locationOf($posted[2]);
        if (!in_array($posted[0], [302, 303], true)) {
            $x2 = $dom($posted[1]);
            $errors = [];
            foreach ($x2->query('//*[contains(@class,"field-error") or contains(@class,"setting-error") or @role="alert"]') as $error) { $errors[] = trim($error->textContent); }
            $note($panel, 'les valeurs déjà présentes sont refusées (code ' . $posted[0] . ') : ' . implode(' / ', array_filter($errors)));
        } else {
            $walk[$panel]['next'] = $next;
        }
    }
    // Enchaînement : « Suivant » d'un écran = écran suivant de la liste ; « Précédent » = écran d'avant.
    // L'ordre est celui du sommaire, écrans d'information compris ; « Précédent » remonte d'un cran.
    $order = array_keys($walk);
    $wizard = array_keys(array_filter($walk, static fn (array $step): bool => $step['next'] !== ''));
    foreach ($order as $index => $panel) {
        if ($walk[$panel]['next'] !== '') {
            $expectedNext = isset($order[$index + 1]) ? 'Admin-assistant-' . $order[$index + 1] . '.html' : 'Admin-assistant-summary.html';
            if (basename($walk[$panel]['next']) !== $expectedNext) { $note($panel, 'Suivant mène à ' . $walk[$panel]['next'] . ' au lieu de ' . $expectedNext); }
        }
        $expectedPrevious = $index === 0 ? 'Admin-assistant.html' : 'Admin-assistant-' . $order[$index - 1] . '.html';
        if ($walk[$panel]['previous'] !== '' && basename($walk[$panel]['previous']) !== $expectedPrevious) {
            $note($panel, 'Précédent mène à ' . $walk[$panel]['previous'] . ' au lieu de ' . $expectedPrevious);
        }
    }
    $all = $request('/Admin-assistant-all.html?retour=' . ($wizard[1] ?? $wizard[0]), 'GET', '', $auth);
    if ($all[0] !== 200 || !str_contains($all[1], 'Revenir à l’écran en cours') || substr_count($all[1], '<section class="assistant-all-section">') !== count($wizard)) {
        $note('tous les réglages', 'page incomplète (code ' . $all[0] . ', ' . substr_count($all[1], '<section class="assistant-all-section">') . ' sections pour ' . count($wizard) . ' écrans)');
    }
    $summary = $request('/Admin-assistant-summary.html', 'GET', '', $auth);
    if ($summary[0] !== 303) { $note('récapitulatif', 'renvoi attendu vers le récapitulatif commun, code ' . $summary[0]); }
    $summary = $request('/Admin-config-pending.html', 'GET', '', $auth);
    if ($summary[0] !== 200 || $badText($summary[1])) { $note('récapitulatif commun', 'code ' . $summary[0]); }
    $handover = $request('/Admin-assistant-handover.html', 'GET', '', $auth);
    if ($handover[0] !== 200 || $badText($handover[1])) { $note('fiche de passation', 'code ' . $handover[0]); }
    if ($filled !== []) { echo 'Champs obligatoires vides complétés : ' . implode(', ', $filled) . "\n"; }
    echo 'ÉCRANS : ' . implode(' → ', array_map(static fn (string $p): string => $p . ' (' . $walk[$p]['title'] . ')', array_keys($walk))) . "\n";
    if ($problems !== []) {
        echo "PROBLÈMES :\n- " . implode("\n- ", $problems) . "\n";
        $status = 1;
    } else {
        echo "Assistant « Me guider » : tous les écrans, liens, formulaires et enchaînements vérifiés OK\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    $status = 1;
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
}
exit($status);
