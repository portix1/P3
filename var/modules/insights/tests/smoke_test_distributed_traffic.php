<?php
declare(strict_types=1);

/**
 * Robot réparti sur plusieurs adresses (Statistiques 2.2.2) : jugé à la clôture du jour, il sort de
 * tous les compteurs sans toucher aux autres visiteurs.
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


$site = sys_get_temp_dir() . '/p3-distributed-' . bin2hex(random_bytes(6));
mkdir($site . '/var/sys', 0770, true);
mkdir($site . '/var/private', 0770, true);
autoCopy($root . '/var/modules/insights', $site . '/var/modules/insights');
$retention = ['analytics_retention_days' => 90, 'application_retention_days' => 90, 'audit_retention_days' => 90];
$start = strtotime('2026-11-01 00:00:00 UTC');
$number = 0;

try {
    $database = new Database($site . '/test.sqlite');
    (new Migrator($database, $site))->migrate();
    $pdo = $database->connection();
    (new ModuleInstaller($database, new ModuleRepository($pdo), $site))->installDirectory($site . '/var/modules/insights');
    $audience = new DailyAudience($database);

    // Une visite : une adresse neuve à chaque appel, des pages espacées d'une minute.
    $visit = static function (int $day, array $pages, string $referrer = 'internal', ?string $utm = null) use ($audience, $retention, $start, &$number): void {
        $number++;
        $ip = '10.' . intdiv($number, 256) . '.' . ($number % 256) . '.1';
        foreach ($pages as $rank => $page) {
            $audience->record('p' . $page . '.html', 'Page ' . $page, 'p' . $page, $referrer, $ip, 'Firefox', $retention,
                $start + $day * 86400 + 600 + $rank * 60, null, $utm);
        }
    };
    // Journée ordinaire : 20 entrées internes, 80 directes.
    $ordinary = static function (int $day) use ($visit): void {
        for ($i = 0; $i < 20; $i++) { $visit($day, [$i]); }
        for ($i = 0; $i < 80; $i++) { $visit($day, [$i % 30], 'direct'); }
    };
    $name = static fn (int $day): string => gmdate('Y-m-d', $start + $day * 86400);
    $snapshot = static function (int $day) use ($pdo, $name): array {
        $d = $name($day);
        return [
            $pdo->query("SELECT views, visitors FROM analytics_v2_daily WHERE day = '$d'")->fetch(PDO::FETCH_ASSOC),
            $pdo->query("SELECT kind, dimension, total FROM analytics_v2_counts WHERE day = '$d' AND kind <> 'automated' ORDER BY kind, dimension")->fetchAll(PDO::FETCH_ASSOC),
            $pdo->query("SELECT route, views FROM analytics_pages WHERE day = '$d' ORDER BY route")->fetchAll(PDO::FETCH_ASSOC),
        ];
    };
    $automated = static function (int $day) use ($pdo, $name): array {
        return $pdo->query("SELECT dimension, total FROM analytics_v2_counts WHERE day = '" . $name($day) . "' AND kind = 'automated' ORDER BY dimension")
            ->fetchAll(PDO::FETCH_KEY_PAIR);
    };
    $close = static fn (int $day) => $audience->purge(90, $start + ($day + 1) * 86400);
    $bot = static function (int $day, int $size, int $pages = 145) use ($visit): void {
        for ($i = 0; $i < $size; $i++) { $visit($day, [100 + $i % $pages]); }
    };

    // 1. Moins de sept jours de référence : aucune décision.
    for ($day = 0; $day < 6; $day++) { $ordinary($day); $close($day); }
    $ordinary(6); $bot(6, 150); $close(6);
    autoCheck($automated(6) === [], 'aucune décision avec six jours de référence');
    // Le jour 6, non signalé, fait partie de la référence : la médiane reste celle des jours ordinaires.
    for ($day = 7; $day < 10; $day++) { $ordinary($day); $close($day); }

    // 2. Le cas du 20 décembre : retiré exactement, les autres visiteurs intacts.
    $ordinary(10);
    for ($i = 0; $i < 5; $i++) { $visit(10, [200, 201, 202]); }            // trois pages : lecteurs
    for ($i = 0; $i < 3; $i++) { $visit(10, [210 + $i], 'internal', 'lettre'); } // lien marqué
    // Les 20 entrées ordinaires d'une page sont indiscernables du robot.
    $keptViews = 80 + 15 + 3;
    $keptVisitors = 80 + 5 + 3;
    for ($i = 0; $i < 140; $i++) { $visit(10, [100 + $i]); }
    for ($i = 0; $i < 6; $i++) { $visit(10, [240 + $i, 250 + $i]); }        // deux pages
    autoCheck((int) $pdo->query('SELECT COUNT(*) FROM analytics_v2_seen WHERE path IS NOT NULL')->fetchColumn() === 166,
        'parcours gardés pour les seules entrées internes courtes sans utm');
    $close(10);
    [$totals, $counts, $articles] = $snapshot(10);
    autoCheck($totals == ['views' => $keptViews, 'visitors' => $keptVisitors], 'totaux du jour sans le robot');
    autoCheck($automated(10) == ['distributed' => 166, 'pages' => 172, 'visitors' => 166], 'visites reportées en trafic automatisé');
    $byKind = [];
    foreach ($counts as $row) { $byKind[$row['kind']][$row['dimension']] = (int) $row['total']; }
    autoCheck($byKind['source'] == ['direct' => 80, 'internal' => 8], 'provenances corrigées');
    autoCheck($byKind['referrer'] == ['direct' => 80, 'internal' => 8], 'référents corrigés');
    autoCheck(array_sum($byKind['entry']) === $keptVisitors && array_sum($byKind['entry_source']) === $keptVisitors, 'pages d’entrée corrigées');
    autoCheck(array_sum($byKind['article']) === $keptViews && !isset($byKind['entry']['p100.html']), 'compteurs d’articles corrigés');
    autoCheck(array_sum(array_column($articles, 'views')) == $keptViews, 'compteurs d’Accueil corrigés');
    autoCheck((int) $pdo->query('SELECT COUNT(*) FROM analytics_v2_seen')->fetchColumn() === 0, 'visiteurs du jour effacés après la clôture');
    $logs = $pdo->query("SELECT context_json FROM application_logs WHERE event = 'insights.distributed_traffic'")->fetchAll(PDO::FETCH_COLUMN);
    autoCheck(count($logs) === 1 && !str_contains($logs[0], '10.') && !str_contains($logs[0], 'Firefox'), 'un seul journal, sans adresse ni navigateur');
    $before = [$snapshot(10), $automated(10)];
    $close(10);
    autoCheck($before === [$snapshot(10), $automated(10)], 'clôture appliquée une seule fois');

    // 3. Vraie affluence : toutes les provenances montent.
    for ($i = 0; $i < 5; $i++) { $ordinary(11); }
    $close(11);
    autoCheck($automated(11) === [], 'affluence réelle non signalée');
    // 4. Article très partagé.
    $ordinary(12);
    for ($i = 0; $i < 150; $i++) { $visit(12, [999]); }
    for ($i = 0; $i < 25; $i++) { $visit(12, [300 + $i]); }
    $close(12);
    autoCheck($automated(12) === [], 'article très partagé non signalé');
    // 5. Jour ordinaire.
    $ordinary(13); $close(13);
    autoCheck($automated(13) === [], 'jour ordinaire non signalé');

    // 6. La clôture se fait aussi au premier passage mesuré du lendemain.
    $ordinary(14); $bot(14, 150);
    $visit(15, [1], 'direct');
    autoCheck(($automated(14)['distributed'] ?? 0) === 170, 'clôture au premier passage du lendemain');

    // 7. Visites sans parcours enregistré (mise à jour en cours de journée) : aucune erreur, rien à retirer.
    $ordinary(16); $bot(16, 150);
    $pdo->exec('UPDATE analytics_v2_seen SET path = NULL');
    $close(16);
    autoCheck($automated(16) === [], 'sans parcours, les compteurs restent tels quels');

    echo "Statistiques : robot réparti sur plusieurs adresses (référence, seuils, retrait des compteurs, clôture unique) OK\n";
    $status = 0;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    $status = 1;
}
autoRemove($site);
exit($status);
