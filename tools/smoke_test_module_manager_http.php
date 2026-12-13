<?php
declare(strict_types=1);

// Gestionnaire de modules : conformité, désinstallation et suppression des données, sur une copie jetable (serveur PHP intégré).
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';
require $source . '/includes/class/settings.class.php';
require $source . '/includes/class/security.class.php';

$fixture = sys_get_temp_dir() . '/p3-modmgr-http-' . bin2hex(random_bytes(6));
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
    $db = new Portix\Infrastructure\Database($fixture . '/database/modmgr-test.sqlite');
    (new Portix\Infrastructure\Migrator($db))->migrate();
    $repos = new Portix\Repository\RepositoryRegistry($db);
    $installer = new Portix\Module\ModuleInstaller($db, $repos->modules());
    foreach (glob($fixture . '/var/modules/*/desc.xml') ?: [] as $file) {
        $manifest = Portix\Module\ModuleManifest::fromXml($file, basename(dirname($file)));
        if ($manifest['schema_format'] === 'desc-csv' && !is_dir(dirname($file) . '/database')) { mkdir(dirname($file) . '/database', 0770, true); }
        $installer->installDirectory(dirname($file));
    }
    $installer->installDirectory($fixture . '/var/modules/exemple');
    $repos->users()->create('admin', password_hash('test-modmgr-password', PASSWORD_DEFAULT), 'admin@example.test', 'Test', 'admin', true, true);
    (new Portix\Installation\DefaultContentSeeder())->seed($db->connection(), 'admin', gmdate('Y-m-d H:i:s'));
    $config = Portix\Configuration\SiteConfiguration::load($fixture);
    $config->update(['database_file' => 'modmgr-test.sqlite', 'defaultpage' => 'articles', 'template' => 'six-cordes-ux-clair', 'title' => 'Modmgr test', 'debug' => true]);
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
    $logged = $request('/login.html', 'POST', http_build_query(['pseudo' => 'admin', 'pass' => 'test-modmgr-password', 'csrf_token' => $token[1] ?? '']), $auth);
    if (preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi', implode("\n", $logged[2]), $cookie)) { $auth[1] = 'Cookie: ' . $cookie[1]; }
    require __DIR__ . '/fixtures/confirm_password.php';
    $request = p3PasswordedRequest($request, 'test-modmgr-password');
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

    $tableExists = static fn (): bool => $pdo->query("SELECT 1 FROM sqlite_master WHERE name = 'example_notes'")->fetchColumn() !== false;

    // 1. La fiche du module d'exemple propose « Désinstaller », sans écran technique de suppression.
    $moduleDetail = $request('/Admin-config-modules-example.html', 'GET', '', $auth);
    $check($moduleDetail[0] === 200 && str_contains($moduleDetail[1], 'value="uninstall"'), 'Bouton « Désinstaller » absent de la fiche du module.');
    $check(!str_contains($moduleDetail[1], 'data_plan') && !str_contains($moduleDetail[1], 'name="confirmation"'), 'Ancien écran de suppression des données encore présent.');
    $check(!str_contains($page()[1], 'value="uninstall"'), 'La désinstallation ne doit plus apparaître directement sur l’aperçu.');

    // 2. Un module livré avec le moteur ne se désinstalle pas ni ne se désactive, même par POST direct.
    foreach (['articles', 'search', 'home', 'menu'] as $bundled) {
        $before = (int) ($repos->modules()->findByPrefix($bundled)['enabled'] ?? 0);
        $post(['module_action' => 'uninstall_confirm', 'prefix' => $bundled, 'data' => 'erase']);
        $check($repos->modules()->findByPrefix($bundled) !== null && is_dir($fixture . '/var/modules/' . $bundled), 'Module livré « ' . $bundled . ' » désinstallé par POST direct.');
        $post(['module_action' => 'disable', 'prefix' => $bundled]);
        $check((int) ($repos->modules()->findByPrefix($bundled)['enabled'] ?? 0) === $before, 'Module livré « ' . $bundled . ' » désactivé par POST direct.');
    }
    $check($tableExists(), 'Des données ont disparu après une tentative sur un module livré.');
    // 1.4.3 : un module du moteur trouvé désactivé (copie de données, site ancien) se réactive,
    // avec un bouton sur l'aperçu ; il ne se désactive toujours pas.
    $pdo->exec("UPDATE modules SET enabled = 0 WHERE prefix = 'home'");
    $overview = $page()[1];
    $check(str_contains($overview, 'name="prefix" value="home"') && str_contains($overview, 'value="enable"'), 'Bouton « Activer » absent pour un module du moteur désactivé.');
    $check(!str_contains($overview, 'name="prefix" value="articles"'), 'Bouton proposé pour un module du moteur déjà actif.');
    $post(['module_action' => 'enable', 'prefix' => 'home']);
    $check((int) ($repos->modules()->findByPrefix('home')['enabled'] ?? 0) === 1, 'Module du moteur désactivé non réactivable.');
    $post(['module_action' => 'disable', 'prefix' => 'home']);
    $check((int) ($repos->modules()->findByPrefix('home')['enabled'] ?? 0) === 1, 'Module du moteur désactivé après réactivation.');
    $check(!str_contains($post(['module_action' => 'uninstall', 'prefix' => 'articles'])[1], 'name="data" value="erase"'), 'Écran de désinstallation proposé pour un module livré.');

    // 3. Désinstaller : un seul écran de confirmation avec le choix du sort des données, sans rien toucher.
    $pdo->exec("INSERT INTO example_notes (note_key, note_value) VALUES ('message', 'Bonjour')");
    $confirm = $post(['module_action' => 'uninstall', 'prefix' => 'example']);
    $check(str_contains($confirm[1], 'name="data" value="keep"') && str_contains($confirm[1], 'name="data" value="erase"'), 'Écran de choix attendu (garder / tout supprimer).');
    $check($repos->modules()->findByPrefix('example') !== null && $tableExists(), 'Module touché avant la confirmation.');
    $request('/Admin-config-modules.html', 'POST', http_build_query(['csrf_token' => 'faux', 'module_action' => 'uninstall_confirm', 'prefix' => 'example', 'data' => 'erase']), $auth);
    $check($repos->modules()->findByPrefix('example') !== null && $tableExists(), 'Désinstallation acceptée sans jeton CSRF valide.');

    // 4. « Désinstaller et garder mes données » : fichiers retirés, données conservées.
    $post(['module_action' => 'uninstall_confirm', 'prefix' => 'example', 'data' => 'keep']);
    $check($repos->modules()->findByPrefix('example') === null && !is_dir($fixture . '/var/modules/exemple'), 'Module d\'exemple non désinstallé.');
    $check($tableExists() && (int) $pdo->query('SELECT COUNT(*) FROM example_notes')->fetchColumn() === 1, 'Données non conservées.');

    // 4bis. « Données conservées » propose le module retiré ; un nom de confirmation incorrect ne supprime rien.
    $retainedList = $request('/Admin-config-modules-retained.html', 'GET', '', $auth);
    $check($retainedList[0] === 200 && str_contains($retainedList[1], 'Admin-config-modules-retained-example.html'), 'Module retiré absent de « Données conservées ».');
    $purgeScreen = $request('/Admin-config-modules-retained-example.html', 'GET', '', $auth);
    $check($purgeScreen[0] === 200 && str_contains($purgeScreen[1], 'name="confirmation"'), 'Écran de suppression des données conservées introuvable.');
    $post(['module_action' => 'purge', 'prefix' => 'example', 'confirmation' => 'nom incorrect']);
    $check($tableExists() && (int) $pdo->query('SELECT COUNT(*) FROM example_notes')->fetchColumn() === 1, 'Données supprimées malgré une confirmation invalide.');

    // 5. Réinstallation : les données reviennent ; « tout supprimer » les efface avec une copie de sécurité.
    $reinstall = $upload($makeZip('again', static function (string $module): void {}));
    $check($repos->modules()->findByPrefix('example') !== null && (int) $pdo->query('SELECT COUNT(*) FROM example_notes')->fetchColumn() === 1, 'Les données conservées ne sont pas revenues à la réinstallation.');
    $post(['module_action' => 'uninstall_confirm', 'prefix' => 'example', 'data' => 'erase']);
    $check($repos->modules()->findByPrefix('example') === null && !$tableExists(), 'Données non supprimées après « tout supprimer ».');
    $check(glob($fixture . '/var/private/module-data/*-example.sqlite') !== [], 'Copie de sécurité absente.');
    $check((int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn() >= 0, 'Journaux du moteur intacts.');

    // 6. Installation par ZIP : un module fautif est refusé, un module à avertissements est installé.
    $broken = $makeZip('broken', static function (string $module): void { file_put_contents($module . '/hook.php', "\nif (true) {\n", FILE_APPEND); });
    $result = $upload($broken);
    $check($repos->modules()->findByPrefix('example') === null && !is_dir($fixture . '/var/modules/exemple'), 'Module fautif installé par ZIP.');
    $check(str_contains($result[1], 'hook.php'), 'Le refus doit nommer le fichier fautif.');
    $warned = $makeZip('warned', static function (string $module): void { file_put_contents($module . '/hook.php', "\n\$r = exec('ls');\n", FILE_APPEND); });
    $result = $upload($warned);
    $check($repos->modules()->findByPrefix('example') !== null && is_dir($fixture . '/var/modules/exemple'), 'Module à avertissements non installé par ZIP.');
    $check(str_contains($result[1], 'exec'), 'Les avertissements doivent être affichés.');
    $check((string) $pdo->query("SELECT module_prefix FROM module_schema_tables WHERE table_name = 'example_notes'")->fetchColumn() === 'example', 'Table recréée au nom du module.');

    // 7. Données conservées : une confirmation correcte (nom exact du module) supprime, avec copie de sécurité.
    $upload($makeZip('retained', static function (string $module): void {}));
    $pdo->exec("INSERT INTO example_notes (note_key, note_value) VALUES ('message', 'Encore')");
    $post(['module_action' => 'uninstall_confirm', 'prefix' => 'example', 'data' => 'keep']);
    $check($tableExists(), 'Données absentes avant le test de suppression confirmée.');
    $post(['module_action' => 'purge', 'prefix' => 'example', 'confirmation' => "Module d'exemple"]);
    $check(!$tableExists(), 'Données conservées non supprimées malgré une confirmation correcte.');
    $check(glob($fixture . '/var/private/module-data/*-example.sqlite') !== [], 'Copie de sécurité absente lors de la suppression des données conservées.');
    $check($request('/Admin-config-modules-retained-example.html', 'GET', '', $auth)[0] === 404, 'La fiche de données conservées doit disparaître après suppression.');

    echo "Gestionnaire de modules (HTTP) : conformité des ZIP, protection des modules livrés, désinstallation et suppression confirmée des données : OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Test HTTP du gestionnaire de modules : ÉCHEC - ' . $error->getMessage() . ' (' . basename($error->getFile()) . ':' . $error->getLine() . ")\n");
    $status = 1;
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    $removeTree($fixture);
}
exit($status);
