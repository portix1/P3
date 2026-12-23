<?php
declare(strict_types=1);

/**
 * Checks a sealed catalogue with the engine's own code, before anything is published:
 * signature, format, and every archive against its size and fingerprint.
 *
 *   php tools/check_catalogue.php <catalogue folder> [public key file, default: the bundled official key]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__);
require $root . '/bootstrap/autoload.php';

try {
    $folder = rtrim((string) ($argv[1] ?? ''), '/\\');
    $key = (string) file_get_contents($argv[2] ?? $root . '/src/Maintenance/core-release-public.pem');
    $catalogue = \Portix\Maintenance\ExtensionCatalogue::open((string) file_get_contents($folder . '/catalogue.json'), $key);
    foreach ($catalogue['packages'] as $package) {
        $archive = $folder . '/archives/' . $package['file'];
        if (!is_file($archive) || filesize($archive) !== $package['size']
            || hash_file('sha256', $archive) !== $package['sha256']) {
            throw new RuntimeException('Archive absente ou différente : ' . $package['file']);
        }
    }
    $listed = array_column($catalogue['packages'], 'file');
    foreach (glob($folder . '/archives/*.zip') ?: [] as $archive) {
        if (!in_array(basename($archive), $listed, true)) {
            throw new RuntimeException('Archive non déclarée : ' . basename($archive));
        }
    }
    echo 'Catalogue ' . $catalogue['serial'] . ' : signature et ' . count($listed) . " archive(s) : OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Catalogue refusé : ' . $error->getMessage() . "\n");
    exit(1);
}
