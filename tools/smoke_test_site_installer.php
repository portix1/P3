<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';

$temporary = sys_get_temp_dir() . '/p3-site-installer-' . bin2hex(random_bytes(6));
mkdir($temporary, 0770, true);

function siteCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** A site as the stand-alone installer leaves it before creation: core modules only, chosen themes. */
function siteCopy(string $source, string $target, array $modulesLeftOut = [], array $themesLeftOut = [], string $relative = ''): void
{
    $excluded = ['.git', 'dist', 'database', 'sessions', 'tmp', 'var/private', 'var/sys', 'var/uploads', 'var/cache', 'tools', 'docs'];
    foreach (scandir($source) ?: [] as $name) {
        $path = ltrim($relative . '/' . $name, '/');
        if ($name === '.' || $name === '..' || in_array($path, $excluded, true) || is_link($source . '/' . $name)) {
            continue;
        }
        if ($relative === 'var/modules' && in_array($name, $modulesLeftOut, true)) {
            continue;
        }
        if ($relative === 'var/templates' && in_array($name, $themesLeftOut, true)) {
            continue;
        }
        if (is_dir($source . '/' . $name)) {
            @mkdir($target . '/' . $name, 0770, true);
            siteCopy($source . '/' . $name, $target . '/' . $name, $modulesLeftOut, $themesLeftOut, $path);
        } else {
            copy($source . '/' . $name, $target . '/' . $name);
        }
    }
}

function siteNew(string $source, string $temporary, array $modulesLeftOut = [], array $themesLeftOut = []): string
{
    $root = $temporary . '/site-' . bin2hex(random_bytes(4));
    mkdir($root, 0770, true);
    siteCopy($source, $root, $modulesLeftOut, $themesLeftOut);
    foreach (Portix\Installation\EnvironmentPreflight::writableDirectories() as $directory) {
        @mkdir($root . '/' . $directory, 0770, true);
    }
    return $root;
}

function siteZip(string $directory, string $archive): string
{
    $zip = new ZipArchive();
    siteCheck($zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'zip');
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $zip->addFile($file->getPathname(), basename($directory) . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1)));
    }
    $zip->close();
    return $archive;
}

function siteRequest(array $overrides = []): array
{
    return array_replace([
        'title' => 'Essai', 'admin_pseudo' => 'admin', 'admin_email' => 'admin@example.test',
        'admin_password' => 'essai-installation-12', 'theme' => 'modern',
    ], $overrides);
}

function sitePdo(string $root): PDO
{
    $config = json_decode((string) file_get_contents($root . '/var/sys/config.json'), true, 32, JSON_THROW_ON_ERROR);
    return new PDO('sqlite:' . $root . '/database/' . $config['database_file']);
}

function siteColumn(PDO $pdo, string $sql): array
{
    return $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
}

/** One process per installation, as on a real server: each site loads its own engine services. */
function siteInstall(string $root, array $request): string
{
    $code = 'require ' . var_export(dirname(__DIR__) . '/bootstrap/autoload.php', true) . '; '
        . 'try { (new Portix\\Installation\\SiteInstaller())->install($argv[1], json_decode($argv[2], true)); } '
        . 'catch (RuntimeException $error) { echo $error->getMessage(); }';
    $process = proc_open([PHP_BINARY, '-r', $code, '--', $root, json_encode($request, JSON_THROW_ON_ERROR)],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    $exit = proc_close($process);
    siteCheck($exit === 0, 'Installation process crashed: ' . $errors . $output);
    return trim($output);
}

$optional = ['affiliation', 'contact', 'download', 'insights', 'share'];
$status = 0;
try {
    // Complete archive: every module present, French site.
    $root = siteNew($source, $temporary);
    siteCheck(siteInstall($root, siteRequest()) === '', 'Installation succeeds.');
    $pdo = sitePdo($root);
    siteCheck(siteColumn($pdo, 'SELECT url FROM menu_items ORDER BY position') === ['accueil.html', 'contact.html', 'dwl.html'], 'Full menu.');
    siteCheck((int) $pdo->query('SELECT COUNT(*) FROM articles')->fetchColumn() === 0, 'A new site has no sample content.');
    siteCheck(json_decode((string) file_get_contents($root . '/var/sys/config.json'), true)['starter'] === 'pending', 'The starter site is proposed.');
    siteCheck(siteInstall($root, siteRequest()) === 'install_already_configured', 'A configured site is refused.');
    unlink($root . '/var/sys/config.json');
    siteCheck(siteInstall($root, siteRequest()) === 'install_existing_site', 'A lost configuration never reopens installation.');

    // Core only, no Modern on disk.
    $root = siteNew($source, $temporary, $optional, ['modern']);
    siteCheck(siteInstall($root, siteRequest()) === 'install_theme_invalid', 'An absent theme is refused before anything is created.');
    siteCheck((glob($root . '/database/*.sqlite') ?: []) === [], 'No database after a refusal.');
    siteCheck(siteInstall($root, siteRequest(['theme' => 'valve'])) === '', 'Installation succeeds.');
    $pdo = sitePdo($root);
    siteCheck(siteColumn($pdo, 'SELECT url FROM menu_items') === ['accueil.html'], 'No dead menu link.');
    siteCheck(!is_dir($root . '/var/modules/contact'), 'Absent features stay absent.');
    siteCheck(json_decode((string) file_get_contents($root . '/var/sys/config.json'), true)['template'] === 'valve', 'Chosen theme is active.');

    // Features and theme given as archives, English site.
    $root = siteNew($source, $temporary, $optional, ['valve']);
    $packages = [];
    foreach (['contact' => 'contact', 'download' => 'dwl'] as $folder => $prefix) {
        $version = (string) simplexml_load_file($source . '/var/modules/' . $folder . '/desc.xml')->Version;
        $packages[] = ['kind' => 'module', 'id' => $prefix, 'version' => trim($version),
            'path' => siteZip($source . '/var/modules/' . $folder, $temporary . '/' . $folder . '.zip')];
    }
    $themeVersion = json_decode((string) file_get_contents($source . '/var/templates/valve/theme.json'), true)['version'];
    $packages[] = ['kind' => 'theme', 'id' => 'valve', 'version' => $themeVersion,
        'path' => siteZip($source . '/var/templates/valve', $temporary . '/valve.zip')];

    // A failure leaves the folder ready for a second attempt.
    $wrong = $packages;
    $wrong[1]['version'] = '9.9.9';
    siteCheck(siteInstall($root, siteRequest(['theme' => 'valve', 'packages' => $wrong, 'language' => 'en'])) !== '', 'A wrong package is refused.');
    siteCheck(!is_dir($root . '/var/modules/contact') && !is_dir($root . '/var/templates/valve'), 'Additions are removed after a failure.');
    siteCheck((glob($root . '/database/*.sqlite') ?: []) === [], 'Database is removed after a failure.');
    siteCheck(!is_file($root . '/var/sys/config.json') && !is_file($root . '/var/sys/contact.json'), 'No settings left after a failure.');

    siteCheck(siteInstall($root, siteRequest(['theme' => 'valve', 'packages' => $packages, 'language' => 'en'])) === '', 'Installation succeeds.');
    $pdo = sitePdo($root);
    siteCheck(siteColumn($pdo, 'SELECT name FROM menu_items ORDER BY position') === ['Home', 'Contact', 'Downloads'], 'English menu.');
    siteCheck((int) $pdo->query('SELECT COUNT(*) FROM articles')->fetchColumn() === 0, 'No French guide on an English site.');
    siteCheck(siteColumn($pdo, 'SELECT slug FROM news') === [], 'No sample news.');
    siteCheck(is_file($root . '/var/templates/valve/index.tpl') && is_dir($root . '/var/modules/download'), 'Packages are in place.');

    // Input checks.
    $root = siteNew($source, $temporary);
    foreach ([
        'install_account_invalid' => ['admin_password' => 'court'],
        'install_identity_invalid' => ['admin_pseudo' => 'a b'],
        'install_language_invalid' => ['language' => 'de'],
        'install_database_name_invalid' => ['database_name' => '../x'],
        'install_theme_invalid' => ['theme' => '../x'],
    ] as $code => $change) {
        siteCheck(siteInstall($root, siteRequest($change)) === $code, $code);
    }

    $protocol = json_decode((string) file_get_contents($source . '/src/Installation/install-protocol.json'), true);
    siteCheck(($protocol['protocol'] ?? null) === Portix\Installation\SiteInstaller::PROTOCOL, 'Protocol file matches the engine.');

    echo "Création de site (SiteInstaller) : OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Création de site : ÉCHEC - ' . $error->getMessage() . "\n" . $error->getTraceAsString() . "\n");
    $status = 1;
} finally {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($temporary);
}
exit($status);
