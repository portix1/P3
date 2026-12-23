<?php
declare(strict_types=1);

// P3 1.6.0 : d'un clic sur « Mettre à jour » à l'installation : tâches, téléchargement contrôlé, refus.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';

use Portix\Configuration\PendingTasks;
use Portix\Infrastructure\Database;
use Portix\Infrastructure\Migrator;
use Portix\Maintenance\CatalogueInstaller;
use Portix\Maintenance\CatalogueTasks;
use Portix\Maintenance\ExtensionCatalogue;
use Portix\Maintenance\ExtensionUpdates;
use Portix\Repository\ModuleRepository;
use Portix\Support\Translator;

function catalogueCheck(bool $ok, string $label): void { if (!$ok) { throw new RuntimeException('Mise à jour en un clic : ' . $label); } }
function catalogueRefuses(callable $action, string $label): string
{
    try { $action(); } catch (Throwable $error) { return $error->getMessage(); }
    throw new RuntimeException('Refus attendu : ' . $label);
}

$root = sys_get_temp_dir() . '/p3-catalogue-update-' . bin2hex(random_bytes(6));
foreach (['var/sys', 'var/modules', 'var/templates', 'var/private', 'tmp'] as $directory) { mkdir("$root/$directory", 0770, true); }
file_put_contents("$root/VERSION", "1.6.0\n");
try {
    $private = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    file_put_contents("$root/var/sys/core-release-public.pem", openssl_pkey_get_details($private)['key']);

    $archives = [];
    $fixture = "$source/tools/fixtures/modules/exemple";
    foreach (['1.0.0', '1.1.0'] as $version) {
        $path = "$root/tmp/exemple-$version.zip";
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS)) as $file) {
            $name = str_replace('\\', '/', substr($file->getPathname(), strlen($fixture) + 1));
            $bytes = (string) file_get_contents($file->getPathname());
            if ($name === 'desc.xml') { $bytes = preg_replace('~<Version>[^<]*</Version>~', "<Version>$version</Version>", $bytes); }
            if ($name === 'MODULE-VERSION') { $bytes = "$version\n"; }
            $zip->addFromString("exemple/$name", $bytes);
        }
        $zip->close();
        $archives[$version] = (string) file_get_contents($path);
    }
    $package = static fn (string $version, string $bytes): array => [
        'kind' => 'module', 'id' => 'example', 'name' => 'Exemple', 'version' => $version,
        'file' => ExtensionCatalogue::fileName('module', 'example', $version), 'size' => strlen($bytes),
        'sha256' => hash('sha256', $bytes), 'p3_min' => '1.6.0', 'php_min' => '8.2', 'notes' => '',
    ];
    $payload = json_encode(['schema' => 2, 'serial' => 1, 'published_at' => '2026-12-24',
        'packages' => [$package('1.1.0', $archives['1.1.0'])]], JSON_THROW_ON_ERROR);
    openssl_sign(hash('sha256', $payload) . "  P3-catalogue-1.json\n", $signature, $private, OPENSSL_ALGO_SHA256);
    $envelope = json_encode(['format' => 1, 'payload' => $payload, 'signature' => base64_encode($signature)], JSON_THROW_ON_ERROR);
    // Aperçu d'un thème non installé : seulement une image WebP portée par la liste signée.
    catalogueCheck(ExtensionCatalogue::preview(['preview' => base64_encode("RIFF\0\0\0\0WEBPVP8 ")]) !== '', 'aperçu accepté');
    catalogueCheck(ExtensionCatalogue::preview(['preview' => base64_encode('<svg onload=x>')]) === ''
        && ExtensionCatalogue::preview(['preview' => 'https://exemple.test/x.webp']) === '' && ExtensionCatalogue::preview([]) === '', 'autre contenu refusé');
    $online = true;
    ExtensionUpdates::useSource(new ExtensionCatalogue($root, static function () use (&$online, $envelope): string {
        if (!$online) { throw new RuntimeException('extension_updates_failed'); }
        return $envelope;
    }));

    $database = new Database("$root/test.sqlite");
    (new Migrator($database, $root))->migrate();
    $modules = new ModuleRepository($database->connection());
    $served = $archives['1.0.0'];
    $asked = [];
    $installer = new CatalogueInstaller($database, $modules, $root, static function (string $url) use (&$served, &$asked): string {
        $asked[] = $url;
        return $served;
    });
    $sha = hash('sha256', $archives['1.1.0']);
    (new \Portix\Module\ModulePackageManager($database, $modules, $root))->install("$root/tmp/exemple-1.0.0.zip");

    $store = new PendingTasks($database->connection(), $root);
    $translator = new Translator(['tasks_d_catalogue_update' => 'Mettre à jour %s (%s → %s)', 'tasks_d_catalogue_install' => 'Installer %s %s']);
    $queue = static fn (array $post): array => CatalogueTasks::queue($store, 'marc', 'Admin-config-updates',
        'Admin-config-updates.html', 'config.post', $translator, $root, $modules, $post);
    $one = ['catalogue_install' => '1', 'kind' => 'module', 'id' => 'example', 'version' => '1.1.0', 'sha256' => $sha];
    $described = $queue($one);
    catalogueCheck(count($described) === 1 && str_contains($described[0], '(1.0.0 → 1.1.0)'), 'description de la tâche');
    $queue($one);
    $queue(['catalogue_update_all' => '1']);
    catalogueCheck(count($store->allForRoute('marc', 'Admin-config-updates')) === 1, 'jamais deux tâches pour la même fonction');
    catalogueCheck($asked === [], 'rien téléchargé avant la validation');
    catalogueCheck(catalogueRefuses(static fn () => $queue(['sha256' => str_repeat('0', 64)] + $one), 'paquet inventé') === 'catalogue_package_gone', 'paquet inconnu refusé');

    catalogueCheck(catalogueRefuses(static fn () => $installer->install('module', 'example', '1.1.0', $sha), 'mauvaise archive') === 'extension_updates_checksum_failed', 'archive différente refusée');
    $installed = static fn (): string => \Portix\Module\ModuleManifest::fromXml("$root/var/modules/exemple/desc.xml", 'exemple')['version'];
    catalogueCheck($installed() === '1.0.0', 'rien remplacé');
    $served = $archives['1.1.0'];
    $done = $installer->install('module', 'example', '1.1.0', $sha);
    catalogueCheck($done['version'] === '1.1.0' && $installed() === '1.1.0', 'installation');
    catalogueCheck(end($asked) === ExtensionCatalogue::BASE_URL . 'archives/P3-module-example-1.1.0.zip', 'adresse construite par le moteur');
    catalogueCheck((glob("$root/tmp/catalogue-*") ?: []) === [], 'aucun fichier temporaire laissé');
    catalogueCheck(catalogueRefuses(static fn () => $installer->install('module', 'example', '9.0.0', $sha), 'version absente') === 'catalogue_package_gone', 'version absente');
    // Après une mise à jour du moteur, la liste en cache est redemandée sans clic.
    $asks = 0;
    $counting = new ExtensionCatalogue($root, static function () use (&$asks, $envelope): string { $asks++; return $envelope; },
        static function () use (&$asks): string { $asks++; return '1.6.9'; });
    file_put_contents("$root/VERSION", "1.6.2\n");
    $counting->read();
    $counting->read();
    catalogueCheck($asks === 1, 'liste gardée tant que la version ne change pas');
    file_put_contents("$root/VERSION", "1.6.3\n");
    $counting->read();
    catalogueCheck($asks === 2, 'liste redemandée après une mise à jour de P3');
    catalogueCheck($counting->coreVersion(true)['version'] === '1.6.9' && $asks === 3, 'version de P3 demandée au clic');
    echo "Mise à jour en un clic : tâches, téléchargement contrôlé et refus : OK\n";
} finally {
    ExtensionUpdates::useSource(null);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
    }
    @rmdir($root);
}
