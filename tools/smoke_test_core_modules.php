<?php
declare(strict_types=1);

// P3 1.6.0 : une mise à jour du moteur ne touche qu'aux modules du socle, sans jamais les faire reculer.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';

use Portix\Maintenance\CoreUpdater;

function coreModulesCheck(bool $ok, string $label): void { if (!$ok) { throw new RuntimeException('Modules et mise à jour du moteur : ' . $label); } }
function coreModulesWrite(string $root, string $file, string $bytes): void
{
    $path = $root . '/' . $file;
    if (!is_dir(dirname($path))) { mkdir(dirname($path), 0770, true); }
    file_put_contents($path, $bytes);
}
function coreModulesDesc(string $folder, string $prefix, string $version): string
{
    return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<modules><Name>$folder</Name><Prefix>$prefix</Prefix><Version>$version</Version>"
        . "<Type>module</Type><Path>$folder</Path><AdminAccess>none</AdminAccess></modules>";
}
function coreModulesRemove(string $directory): void
{
    if (!is_dir($directory)) { return; }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($directory);
}

$site = sys_get_temp_dir() . '/p3-core-modules-' . bin2hex(random_bytes(5));
try {
    coreModulesWrite($site, 'VERSION', "1.5.9\n");
    coreModulesWrite($site, 'var/sys/config.json', "{\"database_file\":\"test.sqlite\"}\n");
    mkdir($site . '/database', 0770, true);
    (new PDO('sqlite:' . $site . '/database/test.sqlite'))->exec('CREATE TABLE t (v TEXT)');

    // Sur le site : Accueil plus récent, Menu égal, Articles plus ancien, Actualités cassées, Partage retiré, Contact installé.
    foreach (['home' => ['home', '1.3.0'], 'menu' => ['menu', '1.0.3'], 'articles' => ['articles', '1.0.0'], 'contact' => ['contact', '1.0.0']] as $folder => [$prefix, $version]) {
        coreModulesWrite($site, "var/modules/$folder/desc.xml", coreModulesDesc($folder, $prefix, $version));
        coreModulesWrite($site, "var/modules/$folder/code.php", 'site');
    }
    coreModulesWrite($site, 'var/modules/news/desc.xml', '<modules><broken');
    coreModulesWrite($site, 'var/modules/news/code.php', 'site');
    $sharedManifest = static function (string $css): string {
        return (string) json_encode(['schema' => 1, 'id' => 'shared', 'name' => 'Ressources communes', 'version' => '0.1.0', 'kind' => 'shared',
            'p3_min' => '0.8.1', 'php_min' => '8.2', 'contract' => '1', 'requires' => [],
            'files' => ['breadcrumb.tpl' => hash('sha256', $css)]]);
    };
    coreModulesWrite($site, 'var/templates/shared/breadcrumb.tpl', 'ancien');
    coreModulesWrite($site, 'var/templates/shared/theme.json', $sharedManifest('ancien'));

    $entries = ['VERSION' => "1.6.0\n", 'index.php' => '<?php', 'src/Core/Application.php' => '<?php', 'includes/engine.php' => '<?php',
        'database/.htaccess' => 'd', 'sessions/.htaccess' => 'd', 'tmp/.htaccess' => 'd', 'var/sys/.htaccess' => 'd',
        'var/private/.htaccess' => 'd', 'var/uploads/images/.htaccess' => 'd',
        'var/templates/shared/breadcrumb.tpl' => 'nouveau', 'var/templates/shared/theme.json' => $sharedManifest('nouveau'),
        'var/templates/modern/style.css' => 'theme'];
    foreach (['home' => ['home', '1.2.8'], 'menu' => ['menu', '1.0.3'], 'articles' => ['articles', '1.6.8'], 'news' => ['news', '1.0.2'],
        'share' => ['share', '1.0.3'], 'contact' => ['contact', '1.1.5'], 'safety' => ['safety', '1.0.3']] as $folder => [$prefix, $version]) {
        $entries["var/modules/$folder/desc.xml"] = coreModulesDesc($folder, $prefix, $version);
        $entries["var/modules/$folder/code.php"] = 'release';
    }
    $apply = static function (string $version, array $entries) use ($site): array {
        $work = $site . '/var/private/work-' . bin2hex(random_bytes(4));
        mkdir($work, 0700, true);
        $zip = new ZipArchive();
        $zip->open($work . '/a.zip', ZipArchive::CREATE);
        foreach ($entries as $path => $bytes) { $zip->addFromString('P3/' . $path, $bytes); }
        $zip->close();
        $report = [];
        CoreUpdater::applyVerifiedArchive($site, $work . '/a.zip', $version, $work, $report);
        return $report;
    };
    $read = static fn (string $file): string => (string) @file_get_contents($site . '/' . $file);

    $report = $apply('1.6.0', $entries);
    coreModulesCheck($read('var/modules/home/code.php') === 'site' && str_contains($read('var/modules/home/desc.xml'), '1.3.0'), 'module du socle plus récent gardé en entier');
    coreModulesCheck($report['kept_modules'] === ['home 1.3.0'], 'module gardé signalé');
    coreModulesCheck($read('var/modules/menu/code.php') === 'release' && $read('var/modules/articles/code.php') === 'release', 'version égale ou plus ancienne remplacée');
    coreModulesCheck($read('var/modules/news/code.php') === 'release', 'module du socle illisible réparé');
    coreModulesCheck($read('var/modules/safety/code.php') === 'release', 'module du socle absent ajouté');
    coreModulesCheck($read('var/modules/contact/code.php') === 'site', 'module facultatif installé non modifié');
    coreModulesCheck(!is_dir($site . '/var/modules/share'), 'module facultatif retiré non remis');
    coreModulesCheck($read('var/templates/shared/breadcrumb.tpl') === 'nouveau' && !$report['shared_kept'], 'ressources communes intactes remplacées');
    coreModulesCheck(!is_file($site . '/var/templates/modern/style.css'), 'thèmes jamais touchés');

    coreModulesWrite($site, 'var/templates/shared/breadcrumb.tpl', 'retouché par le site');
    $entries['VERSION'] = "1.6.1\n";
    $entries['var/templates/shared/breadcrumb.tpl'] = 'encore plus neuf';
    $report = $apply('1.6.1', $entries);
    coreModulesCheck($read('var/templates/shared/breadcrumb.tpl') === 'retouché par le site' && $report['shared_kept'], 'ressources communes modifiées gardées et signalées');
    echo "Mise à jour du moteur : modules du socle protégés, facultatifs intacts, ressources communes : OK\n";
} finally {
    coreModulesRemove($site);
}
