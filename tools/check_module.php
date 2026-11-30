<?php
declare(strict_types=1);
/**
 * Contrôle de conformité d'un module (docs/contrat-modules.md).
 * Usage : php tools/check_module.php [--engine] <dossier-du-module | archive.zip>
 * Code de sortie : 0 conforme (avertissements possibles), 1 refusé, 2 erreur d'usage.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';
require_once dirname(__DIR__) . '/includes/class/zip.class.php';

use Portix\Module\ModuleConformity;
use Portix\Support\Translator;

$arguments = array_slice($argv, 1);
$engine = in_array('--engine', $arguments, true);
$arguments = array_values(array_filter($arguments, static fn (string $a): bool => $a !== '--engine'));
if (count($arguments) !== 1) {
    fwrite(STDERR, "Usage : php tools/check_module.php [--engine] <dossier | archive.zip>\n");
    exit(2);
}
$target = $arguments[0];
$root = dirname(__DIR__);
$_LANG = [];
require $root . '/var/lang/fr.php';
$translator = new Translator($_LANG);

$cleanup = null;
if (is_file($target) && strtolower(pathinfo($target, PATHINFO_EXTENSION)) === 'zip') {
    $staging = sys_get_temp_dir() . '/p3-check-' . bin2hex(random_bytes(6));
    mkdir($staging, 0770, true);
    try {
        $folder = PortixZip::extractSingleRoot($target, $staging);
    } catch (Throwable $error) {
        fwrite(STDERR, 'Archive refusée : ' . $error->getMessage() . "\n");
        exit(1);
    }
    $target = $staging . '/' . $folder;
    $cleanup = $staging;
}
if (!is_dir($target)) {
    fwrite(STDERR, "Dossier introuvable.\n");
    exit(2);
}

$findings = (new ModuleConformity([], $engine, $root))->check($target);
foreach ($findings as $finding) {
    echo ($finding['level'] === ModuleConformity::REFUSE ? 'REFUS         ' : 'AVERTISSEMENT ')
        . ModuleConformity::message($finding, $translator) . "\n";
}
$refused = ModuleConformity::hasRefusal($findings);
echo $refused ? "Résultat : refusé.\n" : (($findings === [] ? "Résultat : conforme.\n" : "Résultat : conforme, avec avertissements.\n"));
if ($cleanup !== null) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cleanup, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) { $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname()); }
    rmdir($cleanup);
}
exit($refused ? 1 : 0);
