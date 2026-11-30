<?php
declare(strict_types=1);

// Partage social : essai de bout en bout sur une copie jetable (serveur PHP intégré).
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';
require $source . '/includes/class/settings.class.php';
require $source . '/includes/class/security.class.php';

$fixture = sys_get_temp_dir() . '/p3-share-http-' . bin2hex(random_bytes(6));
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
$removeTree = static function (string $directory) use (&$removeTree): void {
    foreach (scandir($directory) ?: [] as $name) {
        if ($name === '.' || $name === '..') { continue; }
        $path = $directory . '/' . $name;
        is_dir($path) && !is_link($path) ? $removeTree($path) : @unlink($path);
    }
    @rmdir($directory);
};

$server = null;
$status = 0;
try {
    $check = static function (bool $value, string $message): void {
        if (!$value) { throw new RuntimeException($message); }
    };
    $copy($source, $fixture);
    $db = new Portix\Infrastructure\Database($fixture . '/database/share-test.sqlite');
    (new Portix\Infrastructure\Migrator($db))->migrate();
    $repos = new Portix\Repository\RepositoryRegistry($db);
    $installer = new Portix\Module\ModuleInstaller($db, $repos->modules());
    foreach (glob($fixture . '/var/modules/*/desc.xml') ?: [] as $file) {
        $manifest = Portix\Module\ModuleManifest::fromXml($file, basename(dirname($file)));
        if ($manifest['schema_format'] === 'desc-csv' && !is_dir(dirname($file) . '/database')) { mkdir(dirname($file) . '/database', 0770, true); }
        $installer->installDirectory(dirname($file));
    }
    $repos->users()->create('admin', password_hash('test-share-password', PASSWORD_DEFAULT), 'admin@example.test', 'Test', 'admin', true, true);
    (new Portix\Installation\DefaultContentSeeder())->seed($db->connection(), 'admin', gmdate('Y-m-d H:i:s'));
    $config = Portix\Configuration\SiteConfiguration::load($fixture);
    $config->update(['database_file' => 'share-test.sqlite', 'defaultpage' => 'articles', 'template' => 'six-cordes-ux-clair', 'title' => 'Share test', 'debug' => true]);
    PortixSettings::write('insights', ['mode' => 'minimal'], $fixture);

    $module = $repos->modules()->findByPrefix('share');
    $check($module !== null, 'Module share non installé.');
    $check((int) ($module['enabled'] ?? 1) === 0, 'Le module doit être installé désactivé.');

    $pdo = $db->connection();
    $article = $pdo->query("SELECT slug FROM articles WHERE status = 'published' ORDER BY id LIMIT 1")->fetchColumn();
    $news = $pdo->query("SELECT slug FROM news WHERE status = 'published' ORDER BY id LIMIT 1")->fetchColumn();
    $check(is_string($article) && $article !== '', 'Aucun article publié dans le contenu de départ.');

    file_put_contents($fixture . '/router.php', '<?php $p=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH); if($p!=="/" && is_file(__DIR__.$p)) { return false; } require __DIR__."/index.php";');
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (!$socket) { throw new RuntimeException($error); }
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $base = 'http://' . $address;
    $server = proc_open([PHP_BINARY, '-S', $address, '-t', $fixture, $fixture . '/router.php'], [['pipe', 'r'], ['file', $fixture . '/server.log', 'a'], ['file', $fixture . '/server.log', 'a']], $pipes, $fixture);
    if (!is_resource($server)) { throw new RuntimeException('Serveur de test indisponible.'); }
    fclose($pipes[0]);
    $request = static function (string $path, string $method = 'GET', string $body = '', array $headers = []) use ($base): array {
        $context = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15]]);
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
    for ($attempt = 0; $attempt < 40; $attempt++) { if ($request('/')[0] !== 0) { break; } usleep(100000); }

    // 1. Module désactivé : aucune trace sur la page.
    $page = $request('/' . $article . '.html');
    $check($page[0] === 200, 'Article inaccessible (' . $page[0] . ').');
    $check(!str_contains($page[1], 'data-p3-share') && !str_contains($page[1], 'share.js'), 'Partage visible alors que le module est désactivé.');

    // 2. Activation puis réglages par la page d'administration.
    $repos->modules()->setEnabled('share', true);
    $page = $request('/' . $article . '.html');
    $check($page[0] === 200 && str_contains($page[1], 'data-p3-share'), 'Boutons absents après activation (types par défaut : articles).');
    $check(substr_count($page[1], 'share.js') === 1 && substr_count($page[1], 'share.css') === 1, 'Ressources du module chargées plusieurs fois.');
    $check(str_contains($page[1], 'p3-share-inline') && preg_match('~</h1>.*?p3-share-inline~s', $page[1]) === 1, 'Bouton compact attendu à côté du titre (réglage par défaut).');
    $check(str_contains($page[1], 'rel="noopener noreferrer"') && str_contains($page[1], 'sharer.php'), 'Liens de partage attendus absents.');
    $check(preg_match('~data-share-url="([^"]+)"~', $page[1], $url) === 1 && str_starts_with(html_entity_decode($url[1]), 'http'), 'Adresse canonique absente du bloc.');
    $check(!str_contains($page[1], 'noindex'), 'Page publique marquée noindex.');
    foreach (['/articles.html', '/'] as $listing) {
        $list = $request($listing);
        $check(!str_contains($list[1], 'data-p3-share'), 'Boutons affichés sur ' . $listing);
    }
    $missing = $request('/page-qui-n-existe-pas-xyz.html');
    $check(!str_contains($missing[1], 'data-p3-share'), 'Boutons affichés sur une page d\'erreur.');
    $check(!str_contains($request('/Admin-share.html')[1], 'share_admin_networks'), 'Page d\'administration servie sans connexion.');

    // 3. Page d'administration réservée à l'administrateur, avec CSRF.
    $anonymous = $request('/Admin-share.html');
    $check(!str_contains($anonymous[1], 'name="share_action"'), 'Formulaire d\'administration visible sans connexion.');
    $login = $request('/login.html');
    preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi', implode("\n", $login[2]), $cookie);
    preg_match('/name="csrf_token" value="([^"]+)"/', $login[1], $token);
    $auth = ['Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . ($cookie[1] ?? '')];
    $logged = $request('/login.html', 'POST', http_build_query(['pseudo' => 'admin', 'pass' => 'test-share-password', 'csrf_token' => $token[1] ?? '']), $auth);
    if (preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi', implode("\n", $logged[2]), $cookie)) { $auth[1] = 'Cookie: ' . $cookie[1]; }
    $admin = $request('/Admin-share.html', 'GET', '', $auth);
    $check($admin[0] === 200 && str_contains($admin[1], 'name="share_action"'), 'Page de réglages inaccessible pour l\'administrateur (' . $admin[0] . ').');
    preg_match('/name="csrf_token" value="([^"]+)"/', $admin[1], $adminToken);
    $form = [
        'csrf_token' => $adminToken[1] ?? '', 'share_action' => 'save',
        'types' => ['articles', 'news'], 'places' => ['title', 'before', 'after'],
        'style' => 'icons', 'colors' => 'mono', 'size' => 'large',
        'network' => ['x' => ['enabled' => '1', 'position' => '1'], 'mastodon' => ['enabled' => '1', 'position' => '2'], 'copy' => ['enabled' => '1', 'position' => '3']],
    ];
    $noToken = $request('/Admin-share.html', 'POST', http_build_query(['csrf_token' => 'faux'] + $form), $auth);
    $check(!str_contains($noToken[1], 'share-saved') && (string) $pdo->query("SELECT setting_value FROM share_settings WHERE setting_key = 'style'")->fetchColumn() !== 'icons', 'Enregistrement accepté avec un jeton CSRF faux.');
    $saved = $request('/Admin-share.html', 'POST', http_build_query($form), $auth);
    $check($saved[0] === 200 || $saved[0] === 302, 'Enregistrement refusé (' . $saved[0] . ').');
    $check((string) $pdo->query("SELECT setting_value FROM share_settings WHERE setting_key = 'style'")->fetchColumn() === 'icons', 'Réglage non enregistré.');

    // 4. Rendu avec les nouveaux réglages : deux blocs, un seul chargement des ressources.
    $page = $request('/' . $article . '.html');
    $check(substr_count($page[1], 'data-p3-share ') === 3, 'Trois blocs attendus (titre, avant, après).');
    $check(substr_count($page[1], 'share.js') === 1, 'Script chargé plusieurs fois avec deux blocs.');
    $check(str_contains($page[1], 'x.com/intent/tweet') && !str_contains($page[1], 'sharer.php'), 'Réseaux choisis non respectés.');
    $check(str_contains($page[1], 'data-share-action="mastodon"') && str_contains($page[1], 'data-share-action="copy"'), 'Boutons JavaScript absents.');
    if (is_string($news) && $news !== '') {
        $newsPage = $request('/news-' . $news . '.html');
        if ($newsPage[0] === 200) { $check(str_contains($newsPage[1], 'data-p3-share'), 'Boutons absents sur une actualité.'); }
    }
    foreach (['assets/share.css', 'assets/share.js'] as $asset) {
        $response = $request('/var/modules/share/' . $asset);
        $check($response[0] === 200 && strlen($response[1]) > 200, 'Ressource introuvable : ' . $asset);
    }
    $log = (string) @file_get_contents($fixture . '/server.log');
    $check(!str_contains($log, 'PublicPageHook'), 'Erreur du crochet dans le journal : ' . substr($log, 0, 300));

    echo "Partage social HTTP : activation, réglages, CSRF, exclusions et rendu vérifiés.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Échec : ' . $exception->getMessage() . "\n");
    $status = 1;
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    $removeTree($fixture);
}
exit($status);
