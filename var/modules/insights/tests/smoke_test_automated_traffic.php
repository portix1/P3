<?php
declare(strict_types=1);

/**
 * Trafic automatisé probable (Statistiques 2.2.0) : un visiteur du jour qui dépasse le seuil de pages
 * ou enchaîne les pages en rafale sort des totaux et passe dans « trafic automatisé probable ».
 * Règle permanente sur la base : on part d'une base de la version précédente (sans les compteurs de
 * visiteur), on applique le rattrapage d'une mise à jour du moteur, puis on vérifie l'écriture réelle.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__, 4);
require $root . '/bootstrap/autoload.php';
require_once $root . '/var/modules/insights/src/DailyAudience.php';

use Portix\Infrastructure\Database;
use Portix\Infrastructure\Migrator;
use Portix\Insights\DailyAudience;
use Portix\Module\BundledModuleSynchronizer;
use Portix\Module\ModuleInstaller;
use Portix\Repository\ModuleRepository;

function autoCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('ÉCHEC - ' . $message);
    }
}

function autoCopy(string $source, string $destination): void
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

function autoRemove(string $directory): void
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
function autoColumns(PDO $pdo): array
{
    $columns = [];
    foreach ($pdo->query('PRAGMA table_info(analytics_v2_seen)')->fetchAll() as $row) {
        $columns[] = strtolower((string) $row['name']);
    }
    return $columns;
}

$site = sys_get_temp_dir() . '/p3-automated-' . bin2hex(random_bytes(6));
mkdir($site . '/var/sys', 0770, true);
mkdir($site . '/var/private', 0770, true);
autoCopy($root . '/var/modules/insights', $site . '/var/modules/insights');
$descriptor = $site . '/var/modules/insights/database/analytics_v2_seen/desc.csv';
$current = (string) file_get_contents($descriptor);

try {
    // 1. Site existant : desc.csv de Statistiques 2.1.2 (sans les compteurs de visiteur).
    $old = preg_replace('/^(views|first_at|last_at|flagged|path);.*\R/m', '', $current);
    autoCheck(is_string($old) && $old !== $current && !str_contains($old, 'flagged'), 'desc.csv de la version précédente reconstitué');
    file_put_contents($descriptor, $old);
    $database = new Database($site . '/test.sqlite');
    (new Migrator($database, $site))->migrate();
    $pdo = $database->connection();
    (new ModuleInstaller($database, new ModuleRepository($pdo), $site))->installDirectory($site . '/var/modules/insights');
    $synchronizer = new BundledModuleSynchronizer($site, $database);
    $synchronizer->synchronizeIfNeeded('1.4.0');
    autoCheck(!in_array('flagged', autoColumns($pdo), true), 'base de départ sans la colonne flagged');
    file_put_contents($descriptor, $current);
    $synchronizer->synchronizeIfNeeded('1.4.1');
    foreach (['views', 'first_at', 'last_at', 'flagged', 'path'] as $column) {
        autoCheck(in_array($column, autoColumns($pdo), true), 'colonne ' . $column . ' rattrapée sur le site existant');
    }

    $audience = new DailyAudience($database);
    $retention = ['analytics_retention_days' => 30, 'application_retention_days' => 7, 'audit_retention_days' => 30];
    $day = strtotime('today UTC');
    $daily = static fn (): array => $pdo->query('SELECT views, visitors FROM analytics_v2_daily')->fetch(PDO::FETCH_ASSOC);
    $automated = static function () use ($audience): array {
        $result = ['pages' => 0, 'visitors' => 0];
        foreach ($audience->automatedDaily(1) as $row) {
            $result = ['pages' => (int) $row['pages'], 'visitors' => (int) $row['visitors']];
        }
        return $result;
    };

    // 2. Lecteur ordinaire : douze pages en six minutes, jamais signalé.
    for ($page = 1; $page <= 12; $page++) {
        $audience->record('page-' . $page . '.html', 'Page', 'page-' . $page, 'direct', '192.0.2.10', 'Firefox', $retention, $day + $page * 30);
    }
    autoCheck($daily() == ['views' => 12, 'visitors' => 1], 'lecteur ordinaire compté normalement');
    autoCheck($automated() === ['pages' => 0, 'visitors' => 0], 'aucun trafic automatisé pour un lecteur ordinaire');

    // 3. Rafale : une page toutes les deux secondes, signalée à la dixième.
    for ($page = 1; $page <= 9; $page++) {
        $audience->record('rafale-' . $page . '.html', 'Rafale', 'rafale-' . $page, 'direct', '198.51.100.9', 'Chrome', $retention, $day + 1000 + $page * 2);
    }
    autoCheck($daily() == ['views' => 21, 'visitors' => 2], 'neuf pages rapides comptées avant le signalement');
    $audience->record('rafale-10.html', 'Rafale', 'rafale-10', 'direct', '198.51.100.9', 'Chrome', $retention, $day + 1020);
    autoCheck($daily() == ['views' => 12, 'visitors' => 1], 'rafale retirée des totaux du jour, visiteur compris');
    autoCheck($automated() === ['pages' => 10, 'visitors' => 1], 'rafale comptée dans le trafic automatisé probable');
    for ($page = 11; $page <= 40; $page++) {
        $audience->record('rafale-' . $page . '.html', 'Rafale', 'rafale-' . $page, 'direct', '198.51.100.9', 'Chrome', $retention, $day + 1000 + $page * 2);
    }
    autoCheck($daily() == ['views' => 12, 'visitors' => 1], 'les pages suivantes ne sont plus comptées comme lectures');
    autoCheck($automated() === ['pages' => 40, 'visitors' => 1], 'toutes les pages du visiteur automatisé sont comptées à part');
    $articlePages = (int) $pdo->query("SELECT COALESCE(SUM(views), 0) FROM analytics_pages WHERE route LIKE 'rafale-%'")->fetchColumn();
    autoCheck($articlePages === 9, 'après le signalement, les compteurs d’Accueil ne bougent plus');

    // 4. Journal : un signalement, puis le parcours des 20 premières pages suivantes.
    $logs = $pdo->query("SELECT event, context_json FROM application_logs WHERE event LIKE 'insights.automated%' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    autoCheck(count($logs) === 2 && $logs[0]['event'] === 'insights.automated_traffic' && $logs[1]['event'] === 'insights.automated_path', 'journal : signalement et parcours');
    $context = json_decode((string) $logs[0]['context_json'], true);
    autoCheck(($context['pages'] ?? 0) === 10 && ($context['rule'] ?? '') === 'burst', 'journal : nombre de pages et règle');
    $path = json_decode((string) $logs[1]['context_json'], true)['pages'] ?? [];
    autoCheck(count($path) === DailyAudience::AUTOMATED_PATH && $path[0] === 'rafale-10.html' && $path[1] === 'rafale-11.html', 'journal : parcours dans l’ordre, limité à 20 pages');
    autoCheck(!str_contains(implode('', array_column($logs, 'context_json')), '198.51.100.9') && !str_contains(implode('', array_column($logs, 'context_json')), 'Chrome'),
        'journal : ni adresse IP ni signature du navigateur');
    $pathHolders = (int) $pdo->query('SELECT COUNT(*) FROM analytics_v2_seen WHERE path IS NOT NULL')->fetchColumn();
    autoCheck($pathHolders === 1, 'aucun parcours conservé pour les lecteurs ordinaires');

    // 5. Seuil de pages par jour, réglable : vingt pages espacées d'une minute.
    $limited = $retention + ['automated_pages' => 15];
    for ($page = 1; $page <= 20; $page++) {
        $audience->record('lent-' . $page . '.html', 'Lent', null, 'direct', '203.0.113.20', 'Safari', $limited, $day + 5000 + $page * 60);
    }
    autoCheck($automated() === ['pages' => 60, 'visitors' => 2], 'seuil de pages par jour appliqué (20 pages avec un seuil de 15)');
    autoCheck($daily() == ['views' => 12, 'visitors' => 1], 'visiteur au-delà du seuil retiré des totaux');
    autoCheck(DailyAudience::looksAutomated(50, $day, $day + 86000, 50) === false, 'cinquante pages dans la journée restent un lecteur');
    autoCheck(DailyAudience::looksAutomated(51, $day, $day + 86000, 50) === true, 'cinquante et une pages dans la journée sont signalées');
    autoCheck(DailyAudience::looksAutomated(9, $day, $day + 9, 50) === false, 'moins de dix pages ne forment jamais une rafale');

    // 6. L'export détaillé et l'écran lisent le même compteur.
    $kinds = array_unique(array_column($audience->details(1), 'kind'));
    autoCheck(in_array('automated', $kinds, true), 'export détaillé avec le trafic automatisé');
    $dashboard = (string) file_get_contents($root . '/var/modules/insights/templates/dashboard.tpl');
    autoCheck(str_contains($dashboard, 'insightautomated'), 'écran des statistiques : trafic automatisé probable à part');

    echo "Statistiques : trafic automatisé probable (seuil, rafale, retrait des totaux, journal, rattrapage d'un site existant) OK\n";
    $status = 0;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    $status = 1;
}
autoRemove($site);
exit($status);
