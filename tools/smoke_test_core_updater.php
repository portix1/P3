<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';

use Portix\Maintenance\CoreUpdater;
use Portix\Maintenance\UpdateSafety;

function coreTestAssert(bool $condition, string $label): void {
    if (!$condition) { throw new RuntimeException('Mise à jour du noyau : ' . $label); }
}
function coreTestRemove(string $directory): void {
    if (!is_dir($directory)) { return; }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $entry) {
        if ($entry->isDir() && !$entry->isLink()) { @rmdir($entry->getPathname()); }
        else { @unlink($entry->getPathname()); }
    }
    @rmdir($directory);
}
function coreTestWrite(string $root, string $file, string $bytes): void {
    $path = $root . '/' . $file;
    if (!is_dir(dirname($path))) { mkdir(dirname($path), 0770, true); }
    file_put_contents($path, $bytes);
}
function coreTestZip(string $name, array $entries): void {
    $zip = new ZipArchive();
    if ($zip->open($name, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Impossible de construire le ZIP de test');
    }
    foreach ($entries as $path => $bytes) { $zip->addFromString($path, $bytes); }
    $zip->close();
}

$site = sys_get_temp_dir() . '/p3-core-updater-test-' . bin2hex(random_bytes(5));
try {
    coreTestWrite($site, 'VERSION', "0.9.2\n");
    coreTestWrite($site, 'index.php', '<?php echo "old";');
    coreTestWrite($site, 'includes/engine.php', '<?php // old engine');
    coreTestWrite($site, 'src/Core/Application.php', '<?php // old application');
    coreTestWrite($site, 'var/admin/templates/dashboard.tpl', 'before update');
    coreTestWrite($site, 'var/modules/articles/database/articles/desc.csv', 'old schema');
    coreTestWrite($site, 'var/templates/custom/style.css', 'custom theme');
    coreTestWrite($site, 'var/sys/config.json', "{\"database_file\":\"test.sqlite\"}\n");
    coreTestWrite($site, '.htaccess', 'LWS production rewrite');
    coreTestWrite($site, 'robots.txt', 'local rules');
    coreTestWrite($site, 'var/uploads/images/local.webp', 'local image');
    coreTestWrite($site, 'var/private/sample.bin', 'private data');
    // Les copies de sécurité des modules sont déjà des sauvegardes : elles n'entrent pas dans le point de restauration.
    coreTestWrite($site, 'var/private/module-data/20261201-100000-share.sqlite', 'copie de module');
    if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        throw new RuntimeException('PDO_SQLITE est requis pour ce test');
    }
    mkdir($site . '/database', 0770, true);
    $pdo = new PDO('sqlite:' . $site . '/database/test.sqlite');
    $pdo->exec('CREATE TABLE proof (value TEXT)');
    $pdo->exec("INSERT INTO proof VALUES ('original')");
    $pdo = null;

    $work = $site . '/var/private/test-work';
    mkdir($work, 0700, true);
    $archive = $work . '/test.zip';
    $managedRules = [
        'P3/database/.htaccess' => 'Require all denied',
        'P3/sessions/.htaccess' => 'Require all denied',
        'P3/tmp/.htaccess' => 'Require all denied',
        'P3/var/sys/.htaccess' => 'Require all denied',
        'P3/var/uploads/images/.htaccess' => 'Options -Indexes',
    ];
    coreTestWrite($site, 'web.config', 'local IIS routing');
    coreTestWrite($site, 'var/modules/articles/.htaccess', 'local module policy');
    coreTestWrite($site, 'var/modules/articles/web.config', 'local module IIS policy');
    coreTestWrite($site, 'src/Maintenance/core-release-public.pem', 'existing bundled anchor');
    coreTestWrite($site, 'var/sys/core-release-public.pem', 'existing local anchor');
    $normal = [
        'P3/VERSION' => "0.9.3\n",
        'P3/src/Maintenance/core-release-public.pem' => 'replacement refused',
        'P3/var/sys/core-release-public.pem' => 'replacement refused',
        'P3/index.php' => '<?php echo "new";',
        'P3/includes/engine.php' => '<?php // new engine',
        'P3/src/Core/Application.php' => '<?php // new application',
        'P3/var/admin/templates/dashboard.tpl' => 'after update',
        'P3/var/modules/articles/database/articles/desc.csv' => 'new schema',
        'P3/.htaccess' => 'do not replace hosting rules',
        'P3/web.config' => 'do not replace local IIS routing',
        'P3/var/modules/articles/.htaccess' => 'do not replace local module policy',
        'P3/var/modules/articles/web.config' => 'do not replace local IIS policy',
        'P3/var/private/.htaccess' => 'Require all denied',
        'P3/robots.txt' => 'do not replace local rules',
        'P3/var/templates/custom/style.css' => 'do not replace custom theme',
        'P3/var/sys/config.json' => 'do not replace local config',
        'P3/var/uploads/images/local.webp' => 'do not replace media',
        'P3/database/test.sqlite' => 'do not replace SQLite',
    ];
    coreTestZip($archive, $normal + $managedRules);
    $point = CoreUpdater::applyVerifiedArchive($site, $archive, '0.9.3', $work);
    coreTestAssert(trim((string)file_get_contents($site . '/VERSION')) === '0.9.3', 'version installée');
    coreTestAssert(file_get_contents($site . '/src/Maintenance/core-release-public.pem') === 'existing bundled anchor', 'clé intégrée conservée');
    coreTestAssert(file_get_contents($site . '/var/sys/core-release-public.pem') === 'existing local anchor', 'clé locale conservée');
    coreTestAssert(file_get_contents($site . '/var/admin/templates/dashboard.tpl') === 'after update', 'écran actualisé');
    coreTestAssert(file_get_contents($site . '/var/modules/articles/database/articles/desc.csv') === 'new schema', 'schéma du module actualisé');
    coreTestAssert(file_get_contents($site . '/.htaccess') === 'LWS production rewrite', 'règles LWS conservées');
    foreach ($managedRules as $entry => $bytes) {
        coreTestAssert(file_get_contents($site . '/' . substr($entry, 3)) === $bytes, 'protection installée : ' . $entry);
    }
    coreTestAssert(file_get_contents($site . '/web.config') === 'local IIS routing', 'règles IIS locales conservées');
    coreTestAssert(file_get_contents($site . '/var/modules/articles/.htaccess') === 'local module policy', 'règles module conservées');
    coreTestAssert(file_get_contents($site . '/var/modules/articles/web.config') === 'local module IIS policy', 'règles IIS module conservées');
    coreTestAssert(file_get_contents($site . '/robots.txt') === 'local rules', 'robots personnalisé conservé');
    coreTestAssert(file_get_contents($site . '/var/templates/custom/style.css') === 'custom theme', 'thème personnalisé conservé');
    coreTestAssert(file_get_contents($site . '/var/uploads/images/local.webp') === 'local image', 'médias conservés');
    coreTestAssert(file_get_contents($site . '/var/private/.htaccess') === 'Require all denied', 'protection privée installée');
    coreTestAssert(file_get_contents($site . '/var/private/sample.bin') === 'private data', 'données privées conservées');
    coreTestAssert(file_get_contents($site . '/var/sys/config.json') === "{\"database_file\":\"test.sqlite\"}\n", 'configuration conservée');
    $pdo = new PDO('sqlite:' . $site . '/database/test.sqlite');
    coreTestAssert($pdo->query('SELECT value FROM proof')->fetchColumn() === 'original', 'SQLite préservée');
    $pdo = null;
    coreTestAssert(is_file($site . '/var/private/update-backups/' . $point . '/manifest.json'), 'point de restauration créé');
    coreTestAssert(!file_exists($site . '/var/private/update-backups/' . $point . '/var/private/module-data'), 'copies de modules exclues du point de restauration');
    coreTestAssert(is_file($site . '/var/private/module-data/20261201-100000-share.sqlite'), 'copies de modules conservées sur le site');
    coreTestAssert(!is_file($site . '/var/sys/maintenance.lock'), 'maintenance désactivée');
    // Windows/XAMPP denies copying a file opened and locked by the updater.
    // The lock must remain in place but never be included in a snapshot.
    $activeLock = fopen($site . '/var/sys/core-update.lock', 'c');
    coreTestAssert(is_resource($activeLock), 'verrou ouvert pour le test Windows');
    try {
        coreTestAssert(flock($activeLock, LOCK_EX | LOCK_NB), 'verrou pris pour le test Windows');
        $autoBackup = UpdateSafety::createBackup($site, '0.9.4');
        coreTestAssert(is_file($autoBackup . '/manifest.json'), 'sauvegarde automatique possible avec verrou ouvert');
        coreTestAssert(!file_exists($autoBackup . '/var/sys/core-update.lock'),
            'verrou de mise à jour absent de la sauvegarde automatique');
        coreTestAssert(is_file($autoBackup . '/var/sys/config.json'),
            'configuration conservée dans la sauvegarde automatique');
        $manualPoint = UpdateSafety::createRollbackPoint($site);
        coreTestAssert(is_file($manualPoint . '/manifest.json'), 'point manuel possible avec verrou ouvert');
        coreTestAssert(!file_exists($manualPoint . '/var/sys/core-update.lock'),
            'verrou de mise à jour absent du point manuel');
        coreTestAssert(is_file($manualPoint . '/var/sys/config.json'),
            'configuration conservée dans le point manuel');
        coreTestAssert(is_file($site . '/var/sys/core-update.lock'),
            'verrou actif non supprimé pendant la sauvegarde');
    } finally {
        flock($activeLock, LOCK_UN);
        fclose($activeLock);
    }


    foreach ([
        ['P3/VERSION' => '0.9.4', 'P3/../../attack.php' => 'unsafe', 'P3/index.php' => 'bad', 'P3/includes/engine.php' => 'bad', 'P3/src/Core/Application.php' => 'bad'],
        ['P3/VERSION' => '0.9.4', 'P3/index.php' => 'bad', 'P3/includes/engine.php' => 'bad', 'P3/src/Core/Application.php' => 'bad'],
    ] as $i => $candidate) {
        $candidate['P3/var/private/.htaccess'] = 'Require all denied';
        if ($i === 1) { $candidate['P3/VERSION'] = '0.9.1'; }
        coreTestZip($archive, $candidate + $managedRules);
        try {
            CoreUpdater::applyVerifiedArchive($site, $archive, '0.9.4', $work);
            throw new RuntimeException('Archive interdite acceptée');
        } catch (RuntimeException $error) {
            if ($error->getMessage() === 'Archive interdite acceptée') { throw $error; }
        }
        coreTestAssert(trim((string)file_get_contents($site . '/VERSION')) === '0.9.3',
            'archive refusée sans modifier la version');
    }

    // Simulate a destination conflict AFTER several core files were changed.
    coreTestWrite($site, 'var/admin/templates/dashboard.tpl', 'preserve after failed install');
    mkdir($site . '/var/modules/safety/obstacle.php', 0770, true);
    $broken = [
        'P3/index.php' => 'unexpected new content',
        'P3/includes/engine.php' => 'unexpected new engine',
        'P3/src/Core/Application.php' => 'unexpected new app',
        'P3/var/admin/templates/dashboard.tpl' => 'unexpected new dashboard',
        'P3/var/private/.htaccess' => 'new protection',
        'P3/var/modules/safety/obstacle.php' => 'destination is a directory',
        'P3/VERSION' => '0.9.4',
    ];
    coreTestZip($archive, $broken + $managedRules);
    try {
        CoreUpdater::applyVerifiedArchive($site, $archive, '0.9.4', $work);
        throw new RuntimeException('Destination incompatible acceptée');
    } catch (RuntimeException $error) {
        if ($error->getMessage() === 'Destination incompatible acceptée') { throw $error; }
    }
    coreTestAssert(trim((string)file_get_contents($site . '/VERSION')) === '0.9.3', 'version restaurée après échec');
    coreTestAssert(file_get_contents($site . '/includes/engine.php') === '<?php // new engine', 'moteur restauré après échec');
    coreTestAssert(file_get_contents($site . '/var/admin/templates/dashboard.tpl') === 'preserve after failed install', 'interface restaurée après échec');
    coreTestAssert(file_get_contents($site . '/var/private/.htaccess') === 'Require all denied', 'protection privée restaurée');
    coreTestAssert(!is_file($site . '/var/sys/maintenance.lock'), 'maintenance coupée après échec');
    // Cached release states are distinct and do not require network access.
    $_SESSION['p3_core_release'] = ['version'=>'0.9.4','error'=>'','expires'=>time()+60];
    coreTestAssert(\Portix\Maintenance\ExtensionUpdates::core('0.9.3')==='0.9.4','new release available');
    coreTestAssert(\Portix\Maintenance\ExtensionUpdates::core('0.9.4')==='' && !\Portix\Maintenance\ExtensionUpdates::coreCheckFailed(),'installed release current');
    $_SESSION['p3_core_release'] = ['version'=>'','error'=>'extension_updates_failed','expires'=>time()+60];
    coreTestAssert(\Portix\Maintenance\ExtensionUpdates::core('0.9.3')==='' && \Portix\Maintenance\ExtensionUpdates::coreCheckFailed(),'release check unavailable');
    foreach ([
        ['version'=>'0.9.4','expires'=>time()+60],
        ['version'=>'invalid','error'=>'','expires'=>time()+60],
        ['version'=>'0.9.4','error'=>'','expires'=>time()-1],
        ['version'=>'0.9.4','error'=>'extension_updates_failed','expires'=>time()+60],
        ['version'=>'','error'=>'','expires'=>time()+60],
        'invalid',
    ] as $invalid) {
        $_SESSION['p3_core_release'] = $invalid;
        coreTestAssert(\Portix\Maintenance\ExtensionUpdates::coreCheckFailed(), 'invalid or expired cache cannot imply current version');
    }
    unset($_SESSION['p3_core_release']);
    coreTestAssert(\Portix\Maintenance\ExtensionUpdates::coreCheckFailed(), 'missing cache cannot imply current version');
    // A rollback to a pre-bundled-key release must keep the currently trusted key.
    $official = file_get_contents($source . '/src/Maintenance/core-release-public.pem');
    unlink($site . '/var/sys/core-release-public.pem');
    unlink($site . '/src/Maintenance/core-release-public.pem');
    $oldPoint = basename(UpdateSafety::createRollbackPoint($site));
    coreTestWrite($site, 'src/Maintenance/core-release-public.pem', $official);
    $lock = fopen($site . '/var/sys/core-update.lock', 'c');
    coreTestAssert(is_resource($lock) && flock($lock, LOCK_EX | LOCK_NB), 'verrou de mise à jour acquis');
    try {
        $blocked = false;
        try { UpdateSafety::restoreRollbackPoint($site, $oldPoint); }
        catch (RuntimeException $error) { $blocked = str_contains($error->getMessage(), 'déjà en cours'); }
        coreTestAssert($blocked, 'restauration concurrente refusée');
        coreTestAssert(is_file($site . '/src/Maintenance/core-release-public.pem'), 'application intacte pendant le refus');
    } finally { flock($lock, LOCK_UN); fclose($lock); }
    $damagedPoint = UpdateSafety::createRollbackPoint($site);
    file_put_contents($damagedPoint . '/database/portix2.sqlite', 'not a SQLite database');
    $refused = false;
    try { UpdateSafety::restoreRollbackPoint($site, basename($damagedPoint)); }
    catch (RuntimeException $error) { $refused = true; }
    coreTestAssert($refused, 'snapshot SQLite corrompu refusé');
    coreTestAssert(file_get_contents($site . '/includes/engine.php') === '<?php // new engine', 'moteur intact après refus');
    coreTestAssert(!is_file($site . '/var/sys/maintenance.lock'), 'site ouvert après refus préventif');

    // Force a write error after application files have been copied.
    coreTestWrite($damagedPoint, 'database/portix2.sqlite',
        file_get_contents($site . '/var/private/update-backups/' . $oldPoint . '/database/portix2.sqlite'));
    mkdir($site . '/index.php.obstacle', 0700);
    $manifestPath = $damagedPoint . '/manifest.json';
    $manifest = json_decode(file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
    $manifest['root_files'][] = 'index.php.obstacle';
    file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));
    coreTestWrite($damagedPoint, 'application/index.php.obstacle', 'file cannot replace directory');
    $failed = false;
    try { @UpdateSafety::restoreRollbackPoint($site, basename($damagedPoint)); }
    catch (RuntimeException $error) { $failed = str_contains($error->getMessage(), 'reste en maintenance'); }
    coreTestAssert($failed && is_file($site . '/var/sys/maintenance.lock'), 'restauration partielle maintenue hors ligne');
    rmdir($site . '/index.php.obstacle');

    // Reproduce the on-disk state after the process stops before its cleanup.
    UpdateSafety::enableMaintenance($site, '0.9.4');
    coreTestWrite($site, 'includes/engine.php', '<?php // partially replaced engine');
    coreTestWrite($site, 'var/templates/custom/style.css', 'altered theme');
    unlink($site . '/var/uploads/images/local.webp');
    coreTestWrite($site, '.htaccess', 'updated LWS canonical redirect');
    coreTestWrite($site, 'web.config', 'updated IIS routing');
    $pdo = new PDO('sqlite:' . $site . '/database/test.sqlite');
    $pdo->exec("UPDATE proof SET value = 'changed'");
    $pdo = null;
    UpdateSafety::restoreRollbackPoint($site, $oldPoint);
    coreTestAssert(file_get_contents($site . '/includes/engine.php') === '<?php // new engine', 'moteur restauré après interruption');
    coreTestAssert(file_get_contents($site . '/var/templates/custom/style.css') === 'custom theme', 'thème personnalisé restauré');
    coreTestAssert(file_get_contents($site . '/var/uploads/images/local.webp') === 'local image', 'média restauré');
    coreTestAssert(file_get_contents($site . '/.htaccess') === 'updated LWS canonical redirect', 'redirection LWS actuelle préservée');
    coreTestAssert(file_get_contents($site . '/web.config') === 'updated IIS routing', 'règles IIS actuelles préservées');
    coreTestAssert(!is_file($site . '/var/sys/maintenance.lock'), 'maintenance levée après restauration');
    $pdo = new PDO('sqlite:' . $site . '/database/test.sqlite');
    coreTestAssert($pdo->query('PRAGMA integrity_check')->fetchColumn() === 'ok', 'base restaurée intègre');
    coreTestAssert($pdo->query('SELECT value FROM proof')->fetchColumn() === 'original', 'contenu SQLite restauré');
    $pdo = null;
    coreTestAssert(file_get_contents($site . '/var/sys/core-release-public.pem') === $official, 'clé officielle persistée avant restauration ancienne');
    coreTestAssert(\Portix\Maintenance\ReleaseSignature::trustedKey($site) === $official, 'confiance conservée après restauration');
    echo "Mise à jour P3 : sauvegarde, installation, données conservées, ZIP hostile et retour arrière : OK\n";
} finally {
    coreTestRemove($site);
}
