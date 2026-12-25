<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';
require $source . '/includes/class/settings.class.php';

use Portix\Theme\ThemeEditorSchema;
use Portix\Theme\ThemeEditorService;
use Portix\Theme\ThemeVersion;

$fixture = sys_get_temp_dir() . '/p3-theme-editor-' . bin2hex(random_bytes(6));
mkdir($fixture, 0770, true);
$skip = ['.git', 'database', 'sessions', 'tmp', 'dist', 'var/private', 'var/sys', 'var/uploads', 'var/cache'];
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
$throws = static function (callable $work, string $expected): bool {
    try { $work(); } catch (Throwable $error) { return str_contains($error->getMessage(), $expected); }
    return false;
};
$server = null; $db = null; $status = 0;
try {
    // 1. Le bloc « editor » des thèmes livrés est valide ; les valeurs sont filtrées.
    foreach (['carnet', 'six-cordes-ux-clair-v018'] as $theme) {
        $schema = ThemeEditorSchema::forTheme($source, $theme);
        $check($schema !== null && $schema['settings'] !== [] && $schema['zones'] !== [], 'bloc editor : ' . $theme);
    }
    $schema = ThemeEditorSchema::forTheme($source, 'carnet');
    $check(ThemeEditorSchema::forTheme($source, '../carnet') === null && ThemeEditorSchema::forTheme($source, 'modern') === null, 'thème non réglable');
    $check($throws(static fn () => ThemeEditorSchema::normalize(['schema' => 1, 'settings' => ['x' => ['type' => 'css']]]), 'réglage'), 'type inconnu refusé');
    $check($throws(static fn () => ThemeEditorSchema::normalize(['schema' => 1, 'zones' => [['id' => 'a', 'selector' => 'a{}body']]]), 'partie'), 'sélecteur piégé refusé');
    $values = ThemeVersion::settings($schema, ['head-bg' => 'red;}body{', 'menu-bg' => '#ABCDEF', 'radius' => '999', 'ratio' => '9-9',
        'logo' => 'var/uploads/images/../../config.json', 'head-img' => 'https://exemple.test/a.png', 'inconnu' => '1', 'search' => '1', 'menu-sticky' => '1']);
    $check($values === ['menu-bg' => '#abcdef', 'menu-sticky' => '1'], 'valeurs piégées ou d’origine ignorées : ' . json_encode($values));
    $texts = ThemeVersion::texts($schema, ['tagline' => "  A\n\nB\x00 ", 'announce' => str_repeat('é', 500), 'footnote' => '', 'ui_menu' => '']);
    $check($texts['tagline'] === 'A B' && mb_strlen($texts['announce']) === 160 && !isset($texts['footnote'], $texts['ui_menu']), 'textes nettoyés');
    $page = ThemeVersion::of($source, $schema, ['head-bg' => '#112233', 'menu-pos' => 'above', 'title-font' => 'fraunces'], ['tagline' => '<script>x</script>'])
        ->apply('<html><head></head><body class="a"></body></html>', '');
    $check(str_contains($page, '--p3-head-bg:#112233') && str_contains($page, 'data-p3-menu-pos="above"')
        && str_contains($page, 'var/editor/fonts/fraunces.css') && !str_contains($page, '<script>'), 'réglages écrits dans la page');
    $untouched = '<html><head></head><body></body></html>';
    $check(ThemeVersion::of($source, $schema, [], [])->apply($untouched, '') === $untouched, 'sans réglage, page inchangée');
    $check(ThemeEditorSchema::contrast('#000000', '#ffffff') > 20.9 && ThemeEditorService::unreadable($schema, ['ink' => '#fefefe']) !== []
        && ThemeEditorService::unreadable($schema, []) === [], 'contraste');
    $conflicts = ThemeEditorService::conflicts($schema, ['settings' => ['brand' => '#000001'], 'texts' => [], 'originals' => ['brand' => '#000002']]);
    $check(count($conflicts) === 1 && $conflicts[0]['theirs'] === $schema['settings']['brand']['default'], 'conflit signalé après une mise à jour du thème');

    // 2. Site complet.
    $copy($source, $fixture);
    $db = new Portix\Infrastructure\Database($fixture . '/database/editor-test.sqlite');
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
    $repos->users()->create('bob', $hash, 'bob@example.test', 'Martin', 'Bob', false, true);
    (new Portix\Installation\DefaultContentSeeder())->seed($db->connection(), 'alice', gmdate('Y-m-d H:i:s'));
    Portix\Configuration\SiteConfiguration::load($fixture)->update(['database_file' => 'editor-test.sqlite', 'defaultpage' => 'home', 'template' => 'modern', 'title' => 'Editor test', 'debug' => true]);
    file_put_contents($fixture . '/router.php', '<?php $p=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH); if($p!=="/" && is_file(__DIR__.$p)) { return false; } require __DIR__."/index.php";');
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (!$socket) { throw new RuntimeException($error); }
    $address = stream_socket_get_name($socket, false); fclose($socket);
    $server = proc_open([PHP_BINARY, '-S', $address, '-t', $fixture, $fixture . '/router.php'],
        [['pipe', 'r'], ['file', $fixture . '/server.log', 'a'], ['file', $fixture . '/server.log', 'a']], $pipes, $fixture);
    if (!is_resource($server)) { throw new RuntimeException('Test server unavailable'); }
    fclose($pipes[0]);
    $request = static function (string $path, string $method = 'GET', string $body = '', array $headers = []) use ($address): array {
        $context = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15]]);
        $text = @file_get_contents('http://' . $address . $path, false, $context);
        $responseHeaders = $http_response_header ?? [];
        preg_match('~HTTP/\S+ (\d+)~', $responseHeaders[0] ?? '', $match);
        return [(int) ($match[1] ?? 0), $text === false ? '' : $text, implode("\n", $responseHeaders)];
    };
    for ($i = 0; $i < 40; $i++) { if ($request('/')[0] !== 0) { break; } usleep(100000); }
    $cookieOf = static fn (array $response, string $fallback): string => preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi', $response[2], $m) ? $m[1] : $fallback;
    $tokenOf = static function (string $html): string { preg_match('/(?:name="csrf_token" value|data-csrf)="([^"]+)"/', $html, $m); return $m[1] ?? ''; };
    $signIn = static function (string $pseudo) use ($request, $cookieOf, $tokenOf): string {
        $page = $request('/login.html');
        $cookie = $cookieOf($page, '');
        $answer = $request('/login.html', 'POST', http_build_query(['pseudo' => $pseudo, 'pass' => 'un-mot-de-passe-solide', 'csrf_token' => $tokenOf($page[1])]),
            ['Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . $cookie]);
        return $cookieOf($answer, $cookie);
    };
    $get = static fn (string $path, string $cookie = ''): array => $request($path, 'GET', '', $cookie === '' ? [] : ['Cookie: ' . $cookie]);
    $post = static function (string $path, array $fields, string $cookie, string $token) use ($request): array {
        return $request($path, 'POST', http_build_query(['csrf_token' => $token] + $fields), ['Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . $cookie, 'Accept: application/json']);
    };
    $alice = $signIn('alice');
    $bob = $signIn('bob');
    $editorUrl = '/Admin-config-themes-editeur-carnet.html';

    // 3. Droits : l'éditeur et ses envois sont réservés aux administrateurs.
    $editor = $get($editorUrl, $alice);
    $check($editor[0] === 200 && str_contains($editor[1], 'id="theme-editor"') && str_contains($editor[2], "frame-src 'self'"), 'éditeur ouvert : ' . $editor[0]);
    preg_match('/data-state="([^"]*)"/', $editor[1], $match);
    $state = json_decode(html_entity_decode($match[1] ?? '', ENT_QUOTES | ENT_HTML5), true);
    $token = (string) ($state['token'] ?? '');
    $csrf = (string) ($state['csrf'] ?? '');
    $check(strlen($token) === 32 && $state['p3Texts']['search_placeholder_short']['default'] !== 'search_placeholder_short', 'état de l’éditeur');
    $check(!str_contains($get($editorUrl, $bob)[1], 'id="theme-editor"') && !str_contains($get($editorUrl)[1], 'id="theme-editor"'), 'éditeur refusé au rédacteur et au visiteur');
    $draft = ['themes_action' => 'draft', 'theme_id' => 'carnet', 'version_settings' => '{"head-bg":"#112233","ink":"#111111"}', 'version_texts' => '{"tagline":"Ligne essai"}', 'expected' => ''];
    $answer = $post('/Admin-config-themes.html', $draft, $bob, $tokenOf($get('/Admin.html', $bob)[1]));
    $check((int) $db->connection()->query('SELECT COUNT(*) FROM theme_versions')->fetchColumn() === 0 && $answer[0] !== 200 || !str_contains($answer[1], '"ok":true'), 'brouillon refusé au rédacteur');
    $check(!str_contains($post('/Admin-config-themes.html', $draft, $alice, 'faux')[1], '"ok":true'), 'brouillon refusé sans jeton');

    // 4. Brouillon : sans effet sur le site public, visible dans le seul aperçu encadrable.
    $answer = json_decode($post('/Admin-config-themes.html', $draft, $alice, $csrf)[1], true);
    $check(($answer['ok'] ?? false) === true, 'brouillon enregistré');
    $conflict = json_decode($post('/Admin-config-themes.html', $draft, $alice, $csrf)[1], true);
    $check(($conflict['ok'] ?? true) === false, 'deux onglets : le second n’écrase pas');
    $preview = $get('/contact.html?p3_editor=' . $token, $alice);
    $check(str_contains($preview[1], '--p3-head-bg:#112233') && str_contains($preview[1], 'Ligne essai') && str_contains($preview[1], 'theme-editor-agent.js')
        && str_contains($preview[2], "frame-ancestors 'self'") && str_contains($preview[2], 'SAMEORIGIN') && str_contains($preview[1], 'noindex'), 'aperçu');
    $before = $get('/contact.html?p3_before=1&p3_editor=' . $token, $alice);
    $check(!str_contains($before[1], '--p3-head-bg') && str_contains($before[1], 'theme-editor-agent.js'), 'aperçu « Avant »');
    foreach (['' => 'visiteur', $bob => 'rédacteur'] as $cookie => $who) {
        $other = $get('/contact.html?p3_editor=' . $token, (string) $cookie);
        $check(!str_contains($other[1], 'Ligne essai') && !str_contains($other[1], 'theme-editor-agent.js') && str_contains($other[2], "frame-ancestors 'none'"), 'aperçu refusé : ' . $who);
    }
    $check(!str_contains($get('/contact.html', $alice)[1], 'Ligne essai'), 'site public inchangé');

    // 5. Publier : en file d'abord, puis en ligne après le mot de passe.
    $publish = ['themes_action' => 'publish_version', 'theme_id' => 'carnet', 'version_settings' => $draft['version_settings'],
        'version_texts' => $draft['version_texts'], 'activate' => '1', 'theme_name' => 'Carnet', 'summary' => 'Fond'];
    $queued = $post('/Admin-config-themes.html', $publish, $alice, $csrf);
    $check(str_contains($queued[1], '"queued":true'), 'publication mise en attente');
    $post('/Admin-config-themes.html', $publish, $alice, $csrf);
    $check((int) $db->connection()->query("SELECT COUNT(*) FROM pending_tasks")->fetchColumn() === 1, 'une seule publication en attente par thème');
    $check(!str_contains($get('/contact.html')[1], 'Ligne essai'), 'rien avant validation');
    // Comme dans le navigateur : mot de passe, validation, puis chaque tâche rejouée (var/admin/pending-tasks.js).
    $apply = static function () use ($get, $post, $alice, $tokenOf, $db): void {
        $db->connection()->exec('DELETE FROM rate_limits');
        $csrf = $tokenOf($get('/Admin.html', $alice)[1]);
        $confirm = json_decode($post('/Admin-confirm.html', ['confirm_action' => 'settings.apply', 'pass' => 'un-mot-de-passe-solide'], $alice, $csrf)[1], true);
        $page = $post('/Admin-config-pending.html', ['pending_action' => 'apply', 'p3_confirm' => (string) ($confirm['token'] ?? '')], $alice, $csrf)[1];
        preg_match_all('/<li[^>]*data-task="([^"]+)"[^>]*data-url="([^"]+)"/', $page, $tasks, PREG_SET_ORDER);
        foreach ($tasks as $task) { $post('/' . html_entity_decode($task[2]), ['p3_task' => $task[1]], $alice, $csrf); }
    };
    $apply();
    $public = $get('/contact.html')[1];
    $check($get('/contact.html')[0] === 200, 'page publique');
    $check(str_contains($public, '--p3-head-bg:#112233') && str_contains($public, 'Ligne essai') && !str_contains($public, 'theme-editor-agent.js'), 'version publiée');
    $check((string) Portix\Configuration\SiteConfiguration::load($fixture)->get('template') === 'carnet', 'thème activé par la publication');

    // 6. Illisible : refusé. Retour au thème d'origine.
    $service = new ThemeEditorService($fixture, $db->connection());
    $check($throws(static fn () => $service->publish('carnet', ['ink' => '#fdfdfd'], [], 'alice'), 'theme_editor_contrast'), 'contraste refusé');
    $service->publish('carnet', ['head-bg' => '#445566'], [], 'alice');
    $service->revertPrevious('carnet', 'alice');
    $check(($service->versions()->published('carnet')['settings']['head-bg'] ?? '') === '#112233', 'version précédente');
    $post('/Admin-config-themes.html', ['themes_action' => 'revert_origin', 'theme_id' => 'carnet', 'theme_name' => 'Carnet'], $alice, $csrf);
    $apply();
    $check($service->versions()->published('carnet') === null && !str_contains($get('/contact.html')[1], 'p3-theme-version'), 'retour au thème d’origine');

    // 7. Pannes : ligne abîmée, image disparue, table absente, theme.json illisible.
    $db->connection()->exec("INSERT INTO theme_versions (theme_id, state, settings, texts, originals, theme_version, created_by, created_at, updated_at, published_at)
        VALUES ('carnet', 'published', '{cassé', '[1,2]', '', 'x', 'alice', '', '', '')");
    $check($get('/contact.html')[0] === 200, 'ligne abîmée');
    $db->connection()->exec("UPDATE theme_versions SET settings = '{\"logo\":\"var/uploads/images/absente.png\"}' WHERE state = 'published'");
    $broken = $get('/contact.html');
    $check($broken[0] === 200 && !str_contains($broken[1], 'absente.png'), 'image supprimée');
    $db->connection()->exec('DROP TABLE theme_versions');
    $check($get('/contact.html')[0] === 200, 'table absente');

    // 8. Base ancienne : la migration 26 recrée la table.
    $db->connection()->exec('DELETE FROM schema_migrations WHERE version >= 26');
    $db->connection()->exec("INSERT OR IGNORE INTO schema_migrations (version, applied_at) VALUES (25, '2026-12-01 00:00:00')");
    (new Portix\Infrastructure\Migrator($db))->migrate();
    $check((int) $db->connection()->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'theme_versions'")->fetchColumn() === 1, 'migration 26');
    file_put_contents($fixture . '/var/templates/carnet/theme.json', '{cassé');
    $check(ThemeVersion::load($fixture, 'carnet', $db->connection()) === null && $get('/contact.html')[0] === 200, 'theme.json illisible : la page reste affichée');
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    $status = 1;
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    $db = $repos = null;
    $remove = static function (string $path) use (&$remove): void {
        foreach (scandir($path) ?: [] as $name) {
            if ($name === '.' || $name === '..') { continue; }
            is_dir($path . '/' . $name) && !is_link($path . '/' . $name) ? $remove($path . '/' . $name) : @unlink($path . '/' . $name);
        }
        @rmdir($path);
    };
    if (getenv('P3_KEEP')) { fwrite(STDERR, (string) @file_get_contents($fixture . '/server.log')); } else { $remove($fixture); }
}
if ($status === 0) { echo "Éditeur de thème : valeurs filtrées, brouillon invisible, aperçu réservé à l’administrateur, publication avec mot de passe, retour arrière, pannes et migration 26 OK.\n"; }
exit($status);
