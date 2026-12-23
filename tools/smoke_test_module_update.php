<?php
declare(strict_types=1);

// P3 1.6.0 : mise à jour d'un module depuis une archive, sauvegarde et retour à la version précédente.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';

use Portix\Infrastructure\Database;
use Portix\Infrastructure\Migrator;
use Portix\Module\ModulePackageManager;
use Portix\Repository\ModuleRepository;

function updateCheck(bool $ok, string $label): void { if (!$ok) { throw new RuntimeException('Mise à jour de module : ' . $label); } }
function updateRefuses(callable $action, string $label): string
{
    try { $action(); } catch (Throwable $error) { return $error->getMessage(); }
    throw new RuntimeException('Refus attendu : ' . $label);
}
function updateRemove(string $directory): void
{
    if (!is_dir($directory)) { return; }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($directory);
}

$root = sys_get_temp_dir() . '/p3-module-update-' . bin2hex(random_bytes(6));
mkdir($root . '/var/sys', 0770, true);
mkdir($root . '/var/modules', 0770, true);
$fixture = $source . '/tools/fixtures/modules/exemple';
$archive = static function (string $version, array $extra = [], ?string $desc = null) use ($root, $fixture): string {
    $path = $root . '/a-' . bin2hex(random_bytes(4)) . '.zip';
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS)) as $file) {
        $name = str_replace('\\', '/', substr($file->getPathname(), strlen($fixture) + 1));
        $bytes = (string) file_get_contents($file->getPathname());
        if ($name === 'desc.xml') { $bytes = $desc ?? preg_replace('~<Version>[^<]*</Version>~', "<Version>$version</Version>", $bytes); }
        if ($name === 'MODULE-VERSION') { $bytes = $version . "\n"; }
        $zip->addFromString('exemple/' . $name, $bytes);
    }
    foreach ($extra as $name => $bytes) { $zip->addFromString('exemple/' . $name, $bytes); }
    $zip->close();
    return $path;
};
try {
    $database = new Database($root . '/test.sqlite');
    (new Migrator($database, $root))->migrate();
    $modules = new ModuleRepository($database->connection());
    $manager = new ModulePackageManager($database, $modules, $root);
    $version = static fn (): string => Portix\Module\ModuleManifest::fromXml($root . '/var/modules/exemple/desc.xml', 'exemple')['version'];

    $first = $manager->install($archive('1.0.0'));
    updateCheck($first['previous'] === '' && $manager->previousVersion('exemple') === '', 'première installation sans version précédente');
    $database->connection()->exec("INSERT INTO example_notes (note_key, note_value) VALUES ('k', 'gardé')");
    foreach (['1.1.0', '1.2.0', '1.3.0', '1.4.0'] as $next) { $manager->install($archive($next, ["new-$next.php" => '<?php'])); }
    updateCheck($version() === '1.4.0' && $manager->previousVersion('exemple') === '1.3.0', 'version précédente proposée');
    updateCheck(count(glob($root . '/var/private/module-packages/backup-*') ?: []) === ModulePackageManager::KEPT_BACKUPS, 'trois sauvegardes gardées');
    updateRefuses(static fn () => $manager->install($archive('1.0.0')), 'retour en arrière par archive');

    updateCheck($manager->rollback('exemple') === '1.3.0' && $version() === '1.3.0', 'retour appliqué');
    updateCheck(is_file($root . '/var/modules/exemple/new-1.3.0.php') && !is_file($root . '/var/modules/exemple/new-1.4.0.php'), 'fichiers de la version précédente');
    updateCheck((string) $database->connection()->query("SELECT note_value FROM example_notes WHERE note_key = 'k'")->fetchColumn() === 'gardé', 'données conservées');
    updateCheck($manager->previousVersion('exemple') === '1.2.0', 'retour suivant proposé');

    file_put_contents($root . '/var/modules/exemple/retouche.php', '<?php');
    updateCheck($manager->previousVersion('exemple') === '', 'fichiers modifiés : plus de retour');
    updateCheck(updateRefuses(static fn () => $manager->rollback('exemple'), 'retour sur fichiers modifiés') === 'modules_rollback_unavailable', 'message du refus');
    unlink($root . '/var/modules/exemple/retouche.php');
    mkdir($root . '/var/modules/exemple/cache');
    file_put_contents($root . '/var/modules/exemple/cache/x', 'x');
    updateCheck($manager->previousVersion('exemple') === '1.2.0', 'données écrites par le module ignorées');

    updateRefuses(static fn () => $manager->install($archive('2.0.0', [], str_replace('</modules>', '', (string) file_get_contents($fixture . '/desc.xml')))), 'manifeste cassé');
    updateCheck($version() === '1.3.0' && is_file($root . '/var/modules/exemple/new-1.3.0.php'), 'archive refusée sans rien remplacer');

    $lock = fopen($root . '/var/sys/core-update.lock', 'c');
    flock($lock, LOCK_EX);
    updateCheck(updateRefuses(static fn () => $manager->install($archive('1.5.0')), 'mise à jour simultanée') === 'modules_busy', 'verrou commun');
    flock($lock, LOCK_UN);
    fclose($lock);
    updateCheck((glob($root . '/var/private/module-packages/stage-*') ?: []) === [], 'aucun dossier temporaire laissé');
    echo "Mise à jour de module : sauvegarde, retour, refus et verrou : OK\n";
} finally {
    updateRemove($root);
}
