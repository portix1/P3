<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';

use Portix\Infrastructure\Database;
use Portix\Infrastructure\Migrator;
use Portix\Module\ModuleInstaller;
use Portix\Module\ModuleLifecycle;
use Portix\Repository\ModuleRepository;

function lifecycleCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function lifecycleRefuses(callable $action, string $expected, string $message): void
{
    try { $action(); } catch (RuntimeException $error) {
        lifecycleCheck($error->getMessage() === $expected, $message . ' : message ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('Refus attendu : ' . $message);
}
function lifecycleCopy(string $source, string $destination): void
{
    mkdir($destination, 0770, true);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $entry) {
        $target = $destination . '/' . substr($entry->getPathname(), strlen($source) + 1);
        $entry->isDir() ? mkdir($target, 0770, true) : copy($entry->getPathname(), $target);
    }
}
function lifecycleRemove(string $directory): void
{
    if (!is_dir($directory)) { return; }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($directory);
}

$source = dirname(__DIR__);
$root = sys_get_temp_dir() . '/p3-lifecycle-' . bin2hex(random_bytes(6));
mkdir($root . '/var/sys', 0770, true);
mkdir($root . '/var/private', 0770, true);
lifecycleCopy($source . '/tools/fixtures/modules/exemple', $root . '/var/modules/exemple');
try {
    $database = new Database($root . '/test.sqlite');
    (new Migrator($database, $root))->migrate();
    $modules = new ModuleRepository($database->connection());
    $installer = new ModuleInstaller($database, $modules, $root);
    $lifecycle = new ModuleLifecycle($database, $modules, $root);
    $pdo = $database->connection();

    $installer->installDirectory($root . '/var/modules/exemple');
    $pdo->exec("INSERT INTO example_notes (note_key, note_value) VALUES ('message', 'Bonjour')");
    file_put_contents($root . '/var/sys/example.json', '{"a":1}');
    $modules->setEnabled('example', true);

    // Règles de protection.
    lifecycleCheck($lifecycle->canUninstall($modules->findByPrefix('example')), 'Un module ordinaire se désinstalle');
    foreach (['articles', 'home', 'search', 'menu'] as $bundled) {
        lifecycleCheck(!$lifecycle->canUninstall(['prefix' => $bundled, 'path' => $bundled]), $bundled . ' livré avec le moteur : non désinstallable');
    }
    mkdir($root . '/var/modules/protege');
    file_put_contents($root . '/var/modules/protege/AUTH', '');
    lifecycleCheck(!$lifecycle->canUninstall(['prefix' => 'prot', 'path' => 'protege']), 'Un module protégé par AUTH ne se désinstalle pas');
    lifecycleRefuses(static fn () => $lifecycle->uninstall('articles'), 'modules_uninstall_unavailable', 'Désinstaller un module livré avec le moteur');
    lifecycleRefuses(static fn () => $lifecycle->dataPlan('core'), 'modules_data_unavailable', 'Les données du moteur ne se suppriment pas');
    lifecycleRefuses(static fn () => $lifecycle->dataPlan('example'), 'modules_data_enabled', 'Supprimer les données d\'un module qui fonctionne');
    $modules->setEnabled('example', false);

    // Le plan ne touche à rien.
    $plan = $lifecycle->dataPlan('example');
    lifecycleCheck($plan['tables'] === [['name' => 'example_notes', 'rows' => 1]] && $plan['settings'] === ['example'] && $plan['installed'] === true, 'Plan de suppression');
    lifecycleCheck((int) $pdo->query('SELECT COUNT(*) FROM example_notes')->fetchColumn() === 1, 'Le plan ne supprime rien');

    // Désinstallation : fichiers retirés, données conservées.
    $lifecycle->uninstall('example');
    lifecycleCheck(!is_dir($root . '/var/modules/exemple') && $modules->findByPrefix('example') === null, 'Fichiers et enregistrement retirés');
    lifecycleCheck((int) $pdo->query('SELECT COUNT(*) FROM example_notes')->fetchColumn() === 1 && is_file($root . '/var/sys/example.json'), 'Tables et réglages conservés');
    $retained = $lifecycle->retainedData();
    lifecycleCheck(count($retained) === 1 && $retained[0]['prefix'] === 'example' && $retained[0]['tables'] === 1 && $retained[0]['settings'] === 1, 'Données conservées listées');

    // Réinstallation : les données reviennent, plus rien n'est « conservé ».
    lifecycleCopy($source . '/tools/fixtures/modules/exemple', $root . '/var/modules/exemple');
    $installer->installDirectory($root . '/var/modules/exemple');
    lifecycleCheck((string) $pdo->query("SELECT note_value FROM example_notes WHERE note_key = 'message'")->fetchColumn() === 'Bonjour', 'Données retrouvées après réinstallation');
    lifecycleCheck($lifecycle->retainedData() === [], 'Plus de données conservées après réinstallation');

    // Suppression des données : confirmation, tables étrangères, copie de la base.
    $modules->setEnabled('example', false);
    $lifecycle->uninstall('example');
    $pdo->exec('CREATE TABLE outsider (id INTEGER PRIMARY KEY, note TEXT REFERENCES example_notes(note_key))');
    $pdo->exec("INSERT INTO module_schema_tables (module_prefix, table_name, installed_at) VALUES ('outsider', 'outsider', '2026-11-30')");
    lifecycleRefuses(static fn () => $lifecycle->purgeData('example', 'Module d\'exemple'), 'modules_data_referenced', 'Table utilisée par un autre module');
    lifecycleCheck((int) $pdo->query('SELECT COUNT(*) FROM example_notes')->fetchColumn() === 1, 'Rien supprimé quand une table est utilisée ailleurs');
    $pdo->exec('DROP TABLE outsider');
    $pdo->exec("DELETE FROM module_schema_tables WHERE table_name = 'outsider'");

    $pdo->exec("INSERT INTO audit_logs (created_at, actor, action, target, context_json, request_id) VALUES ('2026-11-30 10:00:00', 'a', 'x', 't', '{}', 'r')");
    lifecycleRefuses(static fn () => $lifecycle->purgeData('example', 'mauvais nom'), 'modules_data_confirmation', 'Mauvaise confirmation');
    lifecycleCheck((int) $pdo->query('SELECT COUNT(*) FROM example_notes')->fetchColumn() === 1, 'Rien supprimé sans bonne confirmation');
    $report = $lifecycle->purgeData('example', '  module d\'EXEMPLE ');
    lifecycleCheck($report['tables'] === ['example_notes'] && $report['settings'] === ['example'], 'Rapport de suppression');
    lifecycleCheck(is_file($root . '/' . $report['backup']), 'Copie de la base faite avant la suppression');
    $copy = new PDO('sqlite:' . $root . '/' . $report['backup']);
    lifecycleCheck((int) $copy->query('SELECT COUNT(*) FROM example_notes')->fetchColumn() === 1, 'La copie contient encore les données');
    lifecycleCheck($pdo->query("SELECT 1 FROM sqlite_master WHERE name = 'example_notes'")->fetchColumn() === false, 'Table supprimée');
    lifecycleCheck(!is_file($root . '/var/sys/example.json'), 'Réglages supprimés');
    lifecycleCheck((int) $pdo->query("SELECT COUNT(*) FROM module_schema_tables WHERE module_prefix = 'example'")->fetchColumn() === 0, 'Registre nettoyé');
    lifecycleCheck((int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn() === 1, 'Le journal d\'audit du moteur n\'est pas touché');
    lifecycleCheck($lifecycle->retainedData() === [], 'Plus rien de conservé');
    lifecycleRefuses(static fn () => $lifecycle->purgeData('example', 'Module d\'exemple'), 'modules_data_unavailable', 'Module inconnu');

    // Audit du 1er décembre 2026 : un module installé avant le contrôle de propriété réclame la
    // configuration du site, les réglages d'un autre module et la table des actualités.
    // « Tout supprimer » ne doit retirer que ce qui lui appartient vraiment.
    file_put_contents($root . '/var/sys/config.json', '{"title":"Site"}');
    file_put_contents($root . '/var/sys/insights.json', '{"secret":"x"}');
    file_put_contents($root . '/var/sys/intrus.json', '{"a":1}');
    $pdo->exec("INSERT INTO modules (name, prefix, type, priority, default_language, enabled, path) VALUES ('Statistiques', 'insights', 'plugin', 50, 'fr', 1, 'insights')");
    mkdir($root . '/var/modules/intrus', 0770, true);
    file_put_contents($root . '/var/modules/intrus/desc.xml', '<?xml version="1.0" encoding="UTF-8"?><modules><Name>Intrus</Name><Version>1.0.0</Version><Prefix>intrus</Prefix><Type>plugin</Type><Priority>50</Priority><DefLang>fr</DefLang><Path>intrus</Path><Enabled>0</Enabled><AdminAccess>admin</AdminAccess><Settings>config,insights,retired_modules</Settings><OwnedTables>news,search_fts</OwnedTables></modules>');
    $pdo->exec("INSERT INTO modules (name, prefix, type, priority, default_language, enabled, path) VALUES ('Intrus', 'intrus', 'plugin', 50, 'fr', 0, 'intrus')");
    $newsBefore = (int) $pdo->query('SELECT COUNT(*) FROM news')->fetchColumn();
    lifecycleRefuses(static fn () => $installer->conformity($root . '/var/modules/intrus'), 'modules_conformity_refused', 'Le contrôle refuse désormais un tel module');
    $plan = $lifecycle->dataPlan('intrus', false);
    lifecycleCheck($plan['tables'] === [] && $plan['settings'] === ['intrus'], 'L\'écran n\'annonce que les réglages du module : ' . json_encode($plan));
    // Audit du 1er décembre 2026 : seules les dernières copies de sécurité sont gardées.
    @mkdir($root . '/var/private/module-data', 0700, true);
    foreach (['20200101-000001', '20200101-000002', '20200101-000003', '20200101-000004'] as $stamp) {
        file_put_contents($root . '/var/private/module-data/' . $stamp . '-ancien.sqlite', 'x');
        file_put_contents($root . '/var/private/module-data/' . $stamp . '-ancien-ancien.json', '{}');
    }
    $lifecycle->uninstall('intrus');
    $plan = $lifecycle->dataPlan('intrus');
    $report = $lifecycle->purgeData('intrus', $plan['name']);
    lifecycleCheck($report['tables'] === [] && $report['settings'] === ['intrus'], 'Seuls les réglages du module sont supprimés');
    lifecycleCheck(is_file($root . '/var/sys/config.json') && is_file($root . '/var/sys/insights.json'), 'Configuration du site et réglages de Statistiques intacts');
    lifecycleCheck($pdo->query("SELECT 1 FROM sqlite_master WHERE name = 'news'")->fetchColumn() !== false
        && (int) $pdo->query('SELECT COUNT(*) FROM news')->fetchColumn() === $newsBefore, 'Table des actualités intacte');
    lifecycleCheck(!is_file($root . '/var/sys/intrus.json'), 'Les réglages du module sont bien supprimés');
    lifecycleCheck(is_file($root . '/' . substr($report['backup'], 0, -strlen('.sqlite')) . '-intrus.json'), 'Les réglages supprimés sont copiés avec la base');
    $kept = glob($root . '/var/private/module-data/*.sqlite') ?: [];
    lifecycleCheck(count($kept) === ModuleLifecycle::KEPT_BACKUPS && in_array($root . '/' . $report['backup'], $kept, true),
        'Seules les ' . ModuleLifecycle::KEPT_BACKUPS . ' dernières copies sont gardées, la nouvelle comprise : ' . json_encode(array_map('basename', $kept)));
    lifecycleCheck(!is_file($root . '/var/private/module-data/20200101-000001-ancien-ancien.json')
        && is_file($root . '/var/private/module-data/20200101-000004-ancien-ancien.json'), 'Les réglages des copies retirées partent avec elles');

    echo "Cycle de vie des modules : désinstallation, données conservées, réinstallation, suppression confirmée avec copie de la base : OK\n";
} finally {
    lifecycleRemove($root);
}
