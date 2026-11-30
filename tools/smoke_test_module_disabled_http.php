<?php
declare(strict_types=1);

// Un module désactivé ne contribue plus à rien (pages, administration, recherche, plan du site, llms.txt, flux, accueil), sur une copie jetable (serveur PHP intégré).
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';
require $source . '/includes/class/settings.class.php';
require $source . '/includes/class/security.class.php';

$fixture = sys_get_temp_dir() . '/p3-disabled-http-' . bin2hex(random_bytes(6));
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
    mkdir($fixture . '/var/modules/exemple', 0770, true);
    $copy($source . '/tools/fixtures/modules/exemple', $fixture . '/var/modules/exemple');
    // « database » est ignoré par la copie du site : le module d'exemple a besoin du sien.
    mkdir($fixture . '/var/modules/exemple/database/example_notes', 0770, true);
    copy($source . '/tools/fixtures/modules/exemple/database/example_notes/desc.csv', $fixture . '/var/modules/exemple/database/example_notes/desc.csv');
    @mkdir($fixture . '/var/private', 0770, true);
    @mkdir($fixture . '/var/sys', 0770, true);
    $db = new Portix\Infrastructure\Database($fixture . '/database/disabled-test.sqlite');
    (new Portix\Infrastructure\Migrator($db))->migrate();
    $repos = new Portix\Repository\RepositoryRegistry($db);
    $installer = new Portix\Module\ModuleInstaller($db, $repos->modules());
    foreach (glob($fixture . '/var/modules/*/desc.xml') ?: [] as $file) {
        $manifest = Portix\Module\ModuleManifest::fromXml($file, basename(dirname($file)));
        if ($manifest['schema_format'] === 'desc-csv' && !is_dir(dirname($file) . '/database')) { mkdir(dirname($file) . '/database', 0770, true); }
        $installer->installDirectory(dirname($file));
    }
    $installer->installDirectory($fixture . '/var/modules/exemple');
    $repos->users()->create('admin', password_hash('test-disabled-password', PASSWORD_DEFAULT), 'admin@example.test', 'Test', 'admin', true, true);
    (new Portix\Installation\DefaultContentSeeder())->seed($db->connection(), 'admin', gmdate('Y-m-d H:i:s'));
    $config = Portix\Configuration\SiteConfiguration::load($fixture);
    $config->update(['database_file' => 'disabled-test.sqlite', 'defaultpage' => 'articles', 'template' => 'six-cordes-ux-clair', 'title' => 'Modmgr test', 'debug' => true]);
    PortixSettings::write('insights', ['mode' => 'minimal'], $fixture);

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


    $pdo = $db->connection();
    $login = $request('/login.html');
    preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi', implode("\n", $login[2]), $cookie);
    preg_match('/name="csrf_token" value="([^"]+)"/', $login[1], $token);
    $auth = ['Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . ($cookie[1] ?? '')];
    $logged = $request('/login.html', 'POST', http_build_query(['pseudo' => 'admin', 'pass' => 'test-disabled-password', 'csrf_token' => $token[1] ?? '']), $auth);
    if (preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi', implode("\n", $logged[2]), $cookie)) { $auth[1] = 'Cookie: ' . $cookie[1]; }
    $page = static function () use ($request, $auth): array { return $request('/Admin-config-modules.html', 'GET', '', $auth); };
    $csrf = static function (string $html): string { preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m); return $m[1] ?? ''; };
    $post = static function (array $fields) use ($request, $auth, $page, $csrf): array {
        return $request('/Admin-config-modules.html', 'POST', http_build_query(['csrf_token' => $csrf($page()[1])] + $fields), $auth);
    };
    $upload = static function (string $archive) use ($request, $auth, $page, $csrf): array {
        $boundary = 'p3test' . bin2hex(random_bytes(6));
        $body = '';
        foreach (['csrf_token' => $csrf($page()[1]), 'module_action' => 'upload'] as $name => $value) {
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
        }
        $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"userfile\"; filename=\"module.zip\"\r\nContent-Type: application/zip\r\n\r\n" . file_get_contents($archive) . "\r\n--$boundary--\r\n";
        return $request('/Admin-config-modules.html', 'POST', $body, ['Content-Type: multipart/form-data; boundary=' . $boundary, $auth[1]]);
    };
    $makeZip = static function (string $name, callable $mutate) use ($source, $fixture): string {
        $directory = $fixture . '/zip-' . $name;
        mkdir($directory, 0770, true);
        $module = $directory . '/exemple';
        mkdir($module, 0770, true);
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source . '/tools/fixtures/modules/exemple', FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $entry) {
            $target = $module . '/' . substr($entry->getPathname(), strlen($source . '/tools/fixtures/modules/exemple') + 1);
            $entry->isDir() ? mkdir($target, 0770, true) : copy($entry->getPathname(), $target);
        }
        $mutate($module);
        $archive = $directory . '.zip';
        $zip = new ZipArchive();
        $zip->open($archive, ZipArchive::CREATE);
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($module, FilesystemIterator::SKIP_DOTS)) as $file) {
            $zip->addFile($file->getPathname(), 'exemple/' . substr($file->getPathname(), strlen($module) + 1));
        }
        $zip->close();
        return $archive;
    };

    $article = (string) $pdo->query("SELECT slug FROM articles WHERE status = 'published' ORDER BY id LIMIT 1")->fetchColumn();
    $title = explode(' ', (string) $pdo->query('SELECT title FROM articles WHERE slug = ' . $pdo->quote($article))->fetchColumn())[0];
    $news = (string) $pdo->query("SELECT slug FROM news WHERE status = 'published' ORDER BY id LIMIT 1")->fetchColumn();
    $check($article !== '' && $news !== '', 'Contenu de démonstration attendu.');
    $surfaces = static function (string $slug) use ($request): array {
        $sitemap = $request('/sitemap.xml')[1];
        return [
            'page' => $request('/' . $slug . '.html')[0],
            'sitemap' => str_contains($sitemap, $slug), 'llms' => str_contains($request('/llms.txt')[1], $slug),
            'feed' => str_contains($request('/feed.xml')[1], $slug), 'home' => str_contains($request('/')[1], $slug),
        ];
    };
    $searches = static fn (string $slug): bool => str_contains($request('/search.html?q=' . rawurlencode($GLOBALS['searchTerm']))[1], $slug);
    $GLOBALS['searchTerm'] = $title;

    // Articles : actif, il apparaît partout ; désactivé, il disparaît partout.
    $on = $surfaces($article);
    $check($on['page'] === 200 && $on['sitemap'] && $on['llms'] && $on['feed'] && $searches($article), 'Article attendu partout lorsque le module est actif.');
    $repos->modules()->setEnabled('articles', false);
    $off = $surfaces($article);
    $check($off['page'] === 404, 'Page d\'article servie alors que le module est désactivé.');
    $check(!$off['sitemap'] && !$off['llms'] && !$off['feed'] && !$off['home'], 'Article encore présent dans le plan du site, llms.txt, le flux ou l\'accueil : ' . json_encode($off));
    $check(!$searches($article), 'Article encore trouvé par la recherche alors que le module Articles est désactivé.');
    $check($request('/Admin-articles.html', 'GET', '', $auth)[0] === 403, 'Administration des articles accessible alors que le module est désactivé.');
    $repos->modules()->setEnabled('articles', true);
    $check($searches($article), 'Article à nouveau trouvé après réactivation.');

    // Actualités.
    $check($surfaces($news)['sitemap'], 'Actualité attendue dans le plan du site.');
    $repos->modules()->setEnabled('news', false);
    $off = $surfaces($news);
    $check($off['page'] === 404 && !$off['sitemap'] && !$off['llms'], 'Actualité encore exposée alors que le module est désactivé : ' . json_encode($off));
    $repos->modules()->setEnabled('news', true);

    // Pages publiques et administration de chaque module : fermées quand le module est désactivé.
    foreach ($repos->modules()->allOrdered() as $module) {
        $prefix = (string) $module['prefix'];
        $path = (string) $module['path'];
        if ($prefix === 'USR' || $prefix === 'articles') { continue; }
        $repos->modules()->setEnabled($prefix, true);
        $adminOn = $request('/Admin-' . $path . '.html', 'GET', '', $auth)[0];
        $publicOn = $request('/' . $path . '.html')[0];
        $repos->modules()->setEnabled($prefix, false);
        if ($adminOn === 200) { $check($request('/Admin-' . $path . '.html', 'GET', '', $auth)[0] !== 200, 'Administration de « ' . $prefix . ' » accessible alors que le module est désactivé.'); }
        if ($publicOn === 200) { $check($request('/' . $path . '.html')[0] !== 200, 'Page publique de « ' . $prefix . ' » servie alors que le module est désactivé.'); }
        $repos->modules()->setEnabled($prefix, true);
    }

    echo "Module désactivé : pages, administration, recherche, plan du site, llms.txt, flux et accueil ne l'exposent plus : OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Test HTTP des modules désactivés : ÉCHEC - ' . $error->getMessage() . ' (' . $error->getLine() . ")\n");
    $status = 1;
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    $removeTree($fixture);
}
exit($status);
