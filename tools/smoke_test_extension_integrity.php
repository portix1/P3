<?php
declare(strict_types=1);

// P3 1.6.0 : catalogue signé (signature, anti-retour, cache, états) et contrôle des archives envoyées.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';

use Portix\Maintenance\ExtensionCatalogue;
use Portix\Maintenance\ExtensionUpdates;
use Portix\Maintenance\ReleaseSignature;
use Portix\Module\ModuleManifest;

function integrityCheck(bool $ok, string $description): void
{
    if (!$ok) {
        throw new RuntimeException($description);
    }
}

function integrityRefuses(callable $action, string $description): string
{
    try {
        $action();
    } catch (RuntimeException | JsonException $error) {
        return $error->getMessage();
    }
    throw new RuntimeException('Refus attendu : ' . $description);
}

$root = sys_get_temp_dir() . '/p3-catalogue-' . bin2hex(random_bytes(6));
mkdir($root . '/var/sys', 0770, true);
try {
    // A throwaway publisher key: a local key takes precedence over the bundled official one.
    $private = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $public = openssl_pkey_get_details($private)['key'];
    file_put_contents($root . '/var/sys/core-release-public.pem', $public);
    file_put_contents($root . '/VERSION', "1.6.0\n");

    $archive = $root . '/archive.zip';
    $bytes = 'test de contenu de paquet officiel';
    file_put_contents($archive, $bytes);
    $package = static fn (string $kind, string $id, string $version, array $more = []): array => $more + [
        'kind' => $kind, 'id' => $id, 'name' => ucfirst($id), 'version' => $version,
        'file' => ExtensionCatalogue::fileName($kind, $id, $version), 'size' => strlen($bytes),
        'sha256' => hash('sha256', $bytes), 'p3_min' => '1.6.0', 'php_min' => '8.2',
    ];
    $sign = static function (array $payload, ?string $line = null) use ($private): string {
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        openssl_sign($line ?? hash('sha256', $json) . '  P3-catalogue-' . $payload['serial'] . ".json\n", $signature, $private, OPENSSL_ALGO_SHA256);
        return json_encode(['format' => 1, 'payload' => $json, 'signature' => base64_encode($signature)], JSON_THROW_ON_ERROR);
    };
    $list = static fn (int $serial, array $packages): array =>
        ['schema' => 2, 'serial' => $serial, 'published_at' => '2026-12-24', 'packages' => $packages];

    $packages = [
        $package('module', 'demo', '1.1.0'),
        $package('module', 'demo', '1.2.0'),
        $package('module', 'demo', '2.0.0', ['p3_min' => '1.7.0']),
        $package('module', 'ancien', '2.0.0', ['p3_max' => '1.5.9']),
        $package('theme', 'theme-demo', '2.0.0'),
        $package('module', 'attente', '3.0.0', ['p3_min' => '1.7.0']),
    ];
    $good = $sign($list(5, $packages));
    integrityCheck(ExtensionCatalogue::open($good, $public)['serial'] === 5, 'Catalogue signé accepté');
    $outer = json_decode($good, true);
    foreach ([
        'contenu modifié' => ['payload' => str_replace('1.2.0', '1.2.1', $outer['payload'])] + $outer,
        'signature absente' => ['signature' => ''] + $outer,
        'format inconnu' => ['format' => 2] + $outer,
    ] as $label => $altered) {
        integrityRefuses(static fn () => ExtensionCatalogue::open(json_encode($altered), $public), $label);
    }
    $payload = json_encode($list(5, $packages));
    integrityRefuses(static fn () => ExtensionCatalogue::open($sign($list(5, $packages), hash('sha256', $payload) . "  P3-1.6.0.zip\n"), $public),
        'Signature de moteur présentée pour un catalogue');
    integrityRefuses(static fn () => ExtensionCatalogue::open($sign($list(5, [$package('module', 'x', '1.0.0', ['file' => '../x.zip'])])), $public),
        'Nom de fichier libre');
    integrityRefuses(static fn () => ExtensionCatalogue::open($sign($list(5, [$packages[0], $packages[0]])), $public), 'Doublon');
    integrityRefuses(static fn () => ReleaseSignature::verifyCatalogue($public, 0, str_repeat('a', 64), str_repeat('x', 384)), 'Numéro nul');

    // Cache, delays, anti-rollback: a fake network and a fake clock.
    $now = 1000000;
    $served = $good;
    $calls = 0;
    $reader = new ExtensionCatalogue($root, static function () use (&$served, &$calls): string {
        $calls++;
        if ($served === null) { throw new RuntimeException('extension_updates_failed'); }
        return $served;
    }, static fn (): string => '1.6.1', static function () use (&$now): int { return $now; });
    ExtensionUpdates::useSource($reader);

    $read = $reader->read();
    integrityCheck($read['fresh'] && $calls === 1, 'Première lecture');
    $reader->read();
    $reader->read(true);
    integrityCheck($calls === 1, 'Une seule demande dans la minute et copie réutilisée');
    $now += 61;
    $reader->read(true);
    integrityCheck($calls === 2, 'Vérification demandée après une minute');
    $served = null;
    $now += ExtensionCatalogue::TTL + 1;
    $read = $reader->read();
    integrityCheck(!$read['fresh'] && $read['catalogue'] !== null && $read['error'] === 'extension_updates_failed',
        'Copie ancienne affichable mais jamais « à jour »');
    integrityCheck(ExtensionUpdates::dashboard($root, [], [['id' => 'theme-demo', 'name' => 'T', 'version' => '1.0.0']]) === [],
        'Aucune mise à jour annoncée depuis une copie ancienne');
    $reader->read();
    integrityCheck($calls === 3, 'Pas de nouvel essai avant dix minutes');
    $now += ExtensionCatalogue::RETRY;
    $served = $sign($list(4, $packages));
    $read = $reader->read();
    integrityCheck($read['error'] === 'extension_updates_catalogue_untrusted' && $read['catalogue']['serial'] === 5, 'Numéro inférieur refusé');
    $now += ExtensionCatalogue::RETRY;
    $served = $sign($list(5, [$packages[0]]));
    integrityCheck($reader->read()['error'] === 'extension_updates_catalogue_untrusted', 'Même numéro, autre contenu refusé');
    $now += ExtensionCatalogue::RETRY;
    $served = $sign($list(6, $packages));
    integrityCheck($reader->read()['catalogue']['serial'] === 6, 'Liste suivante acceptée');
    file_put_contents($root . '/var/private/extension-catalogue/catalogue.json', str_replace('1.2.0', '9.9.9', $served));
    $served = null;
    integrityCheck($reader->read()['catalogue'] === null, 'Copie sur disque revérifiée à chaque lecture');
    $now += ExtensionCatalogue::RETRY;
    $served = $sign($list(6, $packages));
    integrityCheck($reader->read()['fresh'], 'Copie altérée remplacée');

    // Tableau de bord : une réponse de six heures ne suffit pas pour annoncer « à jour ».
    $now += ExtensionCatalogue::DASHBOARD - 1;
    $before = $calls;
    ExtensionUpdates::refresh($root, false);
    integrityCheck($calls === $before, 'Réponse de moins d’un quart d’heure réutilisée');
    $now += 1;
    ExtensionUpdates::refresh($root, false);
    integrityCheck($calls === $before + 1, 'Liste redemandée après un quart d’heure');
    $now += 61;
    ExtensionUpdates::refresh($root, true);
    integrityCheck($calls === $before + 2, 'Liste redemandée à la connexion');
    $served = null;
    $now += 61;
    ExtensionUpdates::refresh($root, true);
    integrityCheck(!ExtensionUpdates::catalogueKnown($root), 'Échec à la connexion : jamais « à jour »');
    $now += 61;
    ExtensionUpdates::refresh($root, false);
    integrityCheck($calls === $before + 3, 'Pendant une panne, pas de nouvel essai à chaque visite');
    $served = $sign($list(6, $packages));
    $now += ExtensionCatalogue::RETRY;
    ExtensionUpdates::refresh($root, false);
    integrityCheck(ExtensionUpdates::catalogueKnown($root), 'Vérification reprise après la panne');

    // Une version de P3 publiée après la dernière demande est annoncée, sans attendre six heures.
    $published = '1.6.1';
    ExtensionUpdates::useSource(new ExtensionCatalogue($root, static function () use (&$served): string { return $served; },
        static function () use (&$published): string { return $published; }, static function () use (&$now): int { return $now; }));
    $now += ExtensionCatalogue::DASHBOARD;
    ExtensionUpdates::refresh($root, false);
    integrityCheck(ExtensionUpdates::core('1.6.1', $root) === '', 'Moteur à jour');
    $published = '1.6.2';
    $now += 3600;
    integrityCheck(ExtensionUpdates::core('1.6.1', $root) === '', 'Hors tableau de bord, la réponse reste gardée six heures');
    ExtensionUpdates::refresh($root, false);
    integrityCheck(ExtensionUpdates::core('1.6.1', $root) === '1.6.2', 'Le tableau de bord annonce la nouvelle version');
    (new ExtensionCatalogue($root))->forgetCoreVersion();
    ExtensionUpdates::useSource($reader);

    integrityCheck(ExtensionUpdates::core('1.6.0', $root) === '1.6.1' && !ExtensionUpdates::coreCheckFailed($root), 'Version du moteur');
    integrityCheck(ExtensionUpdates::core('1.6.1', $root) === '', 'Moteur à jour');

    $updates = ExtensionUpdates::available($packages, [
        'module' => [
            'demo' => ['version' => '1.0.0', 'name' => 'Demo'],
            'ancien' => ['version' => '1.0.0', 'name' => 'Ancien'],
            'attente' => ['version' => '1.0.0', 'name' => 'Attente'],
        ],
        'theme' => ['theme-demo' => ['version' => '1.0.0', 'name' => 'Theme Demo']],
    ], '1.6.0');
    $byId = array_column($updates, null, 'id');
    integrityCheck(array_keys($byId) === ['demo', 'attente', 'theme-demo'], 'Mises à jour retenues');
    integrityCheck($byId['demo']['version'] === '1.2.0' && $byId['demo']['needs_p3'] === '1.7.0' && !$byId['demo']['blocked'],
        'La plus récente compatible est proposée');
    integrityCheck($byId['attente']['blocked'] && $byId['attente']['url'] === '' && $byId['attente']['needs_p3'] === '1.7.0',
        'Version qui demande un P3 plus récent sans bouton');
    integrityCheck($byId['demo']['url'] === ExtensionCatalogue::BASE_URL . 'archives/P3-module-demo-1.2.0.zip', 'Adresse construite par le moteur');

    integrityCheck(ExtensionUpdates::verifyUploadedArchive('module', 'P3-module-demo-1.1.0.zip', $archive, $root), 'Archive officielle conforme');
    integrityCheck(!ExtensionUpdates::verifyUploadedArchive('module', 'custom.zip', $archive, $root), 'Import manuel non vérifié');
    integrityRefuses(static fn () => ExtensionUpdates::verifyUploadedArchive('theme', 'P3-module-demo-1.1.0.zip', $archive, $root), 'Autre type');
    file_put_contents($archive, 'archive modifiée');
    integrityRefuses(static fn () => ExtensionUpdates::verifyUploadedArchive('module', 'P3-module-demo-1.1.0.zip', $archive, $root), 'Empreinte modifiée');

    $installed = ['prefix' => 'demo', 'path' => 'demo', 'type' => 'module', 'version' => '1.1.0'];
    $candidate = $installed;
    ModuleManifest::assertUpgrade($candidate, $installed); // Réinstallation autorisée.
    $candidate['version'] = '1.2.0';
    ModuleManifest::assertUpgrade($candidate, $installed);
    foreach (['1.0.9', ''] as $lower) {
        $candidate['version'] = $lower;
        integrityRefuses(static fn () => ModuleManifest::assertUpgrade($candidate, $installed), 'Rétrogradation');
    }
    foreach (['path' => 'other', 'prefix' => 'other', 'type' => 'plugin'] as $key => $value) {
        $different = $installed;
        $different[$key] = $value;
        integrityRefuses(static fn () => ModuleManifest::assertUpgrade($different, $installed), 'Usurpation : ' . $key);
    }
    echo "Catalogue signé : signature, anti-retour, cache, compatibilité et archives : OK\n";
} finally {
    ExtensionUpdates::useSource(null);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);
}
