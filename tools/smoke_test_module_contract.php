<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';

use Portix\Module\ModuleManifest;

function contractCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function contractRefuses(callable $action, string $message): void
{
    try { $action(); } catch (RuntimeException) { return; }
    throw new RuntimeException('Refus attendu : ' . $message);
}

$directory = sys_get_temp_dir() . '/p3-contract-' . bin2hex(random_bytes(6)) . '/demo';
mkdir($directory, 0770, true);
$base = '<modules><Name>Demo</Name><Version>1.0.0</Version><Prefix>demo</Prefix><Type>module</Type><Path>demo</Path>%s</modules>';
$read = static function (string $extra) use ($directory, $base): array {
    file_put_contents($directory . '/desc.xml', sprintf($base, $extra));
    return ModuleManifest::fromXml($directory . '/desc.xml', 'demo');
};
try {
    // Un manifeste ancien, sans aucune déclaration du contrat 1.1, reste valide.
    $legacy = $read('');
    contractCheck($legacy['extension_contract'] === 1 && $legacy['bundled'] === false
        && $legacy['owned_tables'] === [] && $legacy['settings'] === [], 'Valeurs par défaut du contrat');

    $full = $read('<ExtensionContract>1</ExtensionContract><Bundled>1</Bundled><OwnedTables>demo_cache, demo_cache, demo_log</OwnedTables><Settings>demo, demo-extra</Settings>');
    contractCheck($full['bundled'] === true && $full['owned_tables'] === ['demo_cache', 'demo_log']
        && $full['settings'] === ['demo', 'demo-extra'], 'Déclarations lues et dédoublonnées');

    foreach ([
        '<ExtensionContract>0</ExtensionContract>', '<ExtensionContract>abc</ExtensionContract>',
        '<OwnedTables>1table</OwnedTables>', '<OwnedTables>demo;DROP</OwnedTables>',
        '<Settings>../etc</Settings>', '<Settings>Demo</Settings>',
        '<OwnedTables>' . implode(',', array_map(static fn (int $i): string => 't' . $i, range(1, 33))) . '</OwnedTables>',
    ] as $bad) {
        contractRefuses(static fn () => $read($bad), 'Déclaration invalide : ' . $bad);
    }

    // Un module qui vise un contrat plus récent que le moteur est refusé avant toute installation.
    $future = $read('<ExtensionContract>2</ExtensionContract>');
    contractRefuses(static fn () => ModuleManifest::assertCompatible($future, '1.1.0'), 'Contrat plus récent que le moteur');
    ModuleManifest::assertCompatible($full, '1.1.0');

    foreach (['articles', 'home', 'search', 'menu', 'Articles', 'news', 'media', 'footer', 'footer-menu', 'safety', 'USR', 'UserZone'] as $prefix) {
        contractCheck(ModuleManifest::isBundled($prefix), $prefix . ' est livré avec le moteur');
    }
    foreach (['demo', 'contact', 'share', 'download', 'dwl', 'insights', 'affiliation'] as $prefix) {
        contractCheck(!ModuleManifest::isBundled($prefix), $prefix . ' n\'est pas protégé');
    }
    contractCheck(ModuleManifest::isAlwaysEnabled('menu') && !ModuleManifest::isAlwaysEnabled('news'), 'Désactivables ou non');
    contractCheck(ModuleManifest::isCorePair('footer-menu', 'footer') && !ModuleManifest::isCorePair('footer', 'footer'), 'Dossier et préfixe du socle');

    // Tous les manifestes fournis restent lisibles.
    foreach (glob(dirname(__DIR__) . '/var/modules/*/desc.xml') ?: [] as $file) {
        ModuleManifest::fromXml($file, basename(dirname($file)));
    }
    echo "Contrat d'extension : déclarations facultatives, compatibilité du contrat et modules livrés : OK\n";
} finally {
    @unlink($directory . '/desc.xml'); @rmdir($directory); @rmdir(dirname($directory));
}
