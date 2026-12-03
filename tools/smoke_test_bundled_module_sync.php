<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';

use Portix\Infrastructure\Database;
use Portix\Infrastructure\Migrator;
use Portix\Module\BundledModuleSynchronizer;
use Portix\Module\ModuleInstaller;
use Portix\Repository\ModuleRepository;

/**
 * Généralisation du correctif de la 1.1.1 (content_updated_at sur Articles) : un desc.csv modifié
 * dans un module était appliqué à son installation, jamais relu sur un site déjà en place. Ce test
 * reproduit le même scénario avec un module quelconque déjà installé et vérifie que
 * BundledModuleSynchronizer::synchronizeIfNeeded(), maintenant appelé par Application::migrate() à
 * chaque requête, rattrape la colonne manquante une fois la version du moteur changée, sans refaire
 * le travail tant qu'elle ne change pas — et sans jamais installer un module qui ne l'est pas encore
 * (comme « home », laissé optionnel : voir smoke_test_home.php).
 */
function syncAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('ÉCHEC - ' . $message);
    }
}

function syncCopy(string $source, string $destination): void
{
    mkdir($destination, 0770, true);
    foreach (new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    ) as $entry) {
        $target = $destination . '/' . substr($entry->getPathname(), strlen($source) + 1);
        $entry->isDir() ? mkdir($target, 0770, true) : copy($entry->getPathname(), $target);
    }
}

function syncRemove(string $directory): void
{
    if (!is_dir($directory)) { return; }
    foreach (new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    ) as $entry) {
        $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($directory);
}

/** @return list<string> */
function syncColumns(PDO $pdo, string $table): array
{
    $columns = [];
    foreach ($pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll() as $row) {
        $columns[] = strtolower((string) $row['name']);
    }
    return $columns;
}

$source = dirname(__DIR__);
$root = sys_get_temp_dir() . '/p3-bundled-sync-' . bin2hex(random_bytes(6));
mkdir($root . '/var/sys', 0770, true);
mkdir($root . '/var/private', 0770, true);
syncCopy($source . '/tools/fixtures/modules/exemple', $root . '/var/modules/exemple');
// Un second module présent sur le disque (comme tout module optionnel livré dans var/modules) mais
// jamais installé : il doit rester totalement ignoré par le rattrapage.
syncCopy($source . '/tools/fixtures/modules/exemple', $root . '/var/modules/non-installe');
file_put_contents(
    $root . '/var/modules/non-installe/desc.xml',
    str_replace('<Prefix>example</Prefix>', '<Prefix>notinst</Prefix>', file_get_contents($source . '/tools/fixtures/modules/exemple/desc.xml'))
);
$descriptor = $root . '/var/modules/exemple/database/example_notes/desc.csv';

try {
    $database = new Database($root . '/test.sqlite');
    (new Migrator($database, $root))->migrate();
    $pdo = $database->connection();
    $modules = new ModuleRepository($pdo);
    $synchronizer = new BundledModuleSynchronizer($root, $database);

    // Installation explicite par l'administrateur (version 1.0.0 simulée), comme le ferait l'écran
    // « Gestion des modules ». Le second module reste sur le disque, mais n'est jamais installé.
    (new ModuleInstaller($database, $modules, $root))->installDirectory($root . '/var/modules/exemple');
    $synchronizer->synchronizeIfNeeded('1.0.0');
    syncAssert(
        (int) $pdo->query("SELECT COUNT(*) FROM modules WHERE prefix = 'example'")->fetchColumn() === 1,
        'module installé explicitement reste enregistré'
    );
    syncAssert(
        (int) $pdo->query("SELECT COUNT(*) FROM modules WHERE prefix = 'notinst'")->fetchColumn() === 0,
        'un module présent dans var/modules mais jamais installé n\'est pas installé par le rattrapage'
    );
    $columns = syncColumns($pdo, 'example_notes');
    syncAssert(in_array('note_key', $columns, true) && !in_array('note_extra', $columns, true),
        'table créée avec les seules colonnes du desc.csv d\'origine');
    syncAssert(
        (string) $pdo->query('SELECT engine_version FROM module_sync_state WHERE id = 1')->fetchColumn() === '1.0.0',
        'version du moteur enregistrée après synchronisation'
    );

    // Une mise à jour du moteur livre un desc.csv modifié pour ce module déjà installé (comme
    // content_updated_at ajouté à Articles en 1.0.2, jamais relu avant la 1.1.1).
    file_put_contents($descriptor, "note_extra; text; ; ; ; ; ; ;\n", FILE_APPEND);

    // Même version du moteur (aucune mise à jour réelle) : aucune nouvelle lecture, gratuit.
    $synchronizer->synchronizeIfNeeded('1.0.0');
    syncAssert(
        !in_array('note_extra', syncColumns($pdo, 'example_notes'), true),
        'desc.csv modifié non relu tant que la version du moteur ne change pas'
    );

    // Version suivante du moteur (mise à jour réelle, comme 1.0.2 → 1.1.1) : la colonne manquante
    // doit atteindre le site déjà installé, sans intervention ponctuelle dans le moteur.
    $synchronizer->synchronizeIfNeeded('1.1.0');
    syncAssert(
        in_array('note_extra', syncColumns($pdo, 'example_notes'), true),
        'colonne ajoutée au desc.csv d\'un module livré désormais appliquée à un site existant après mise à jour'
    );
    syncAssert(
        (string) $pdo->query('SELECT engine_version FROM module_sync_state WHERE id = 1')->fetchColumn() === '1.1.0',
        'version du moteur mise à jour après la nouvelle synchronisation'
    );
    syncAssert(
        (int) $pdo->query("SELECT COUNT(*) FROM modules WHERE prefix = 'notinst'")->fetchColumn() === 0,
        'le module jamais installé reste ignoré même après une mise à jour du moteur'
    );

    echo "Synchronisation des modules livrés : rattrapage des desc.csv modifiés sur un site existant, "
        . "gratuit tant que la version du moteur ne change pas : OK" . PHP_EOL;
} finally {
    if (isset($pdo)) { $pdo = null; }
    if (isset($database)) { $database->close(); }
    syncRemove($root);
}
