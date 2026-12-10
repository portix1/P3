<?php
declare(strict_types=1);

namespace Portix\Insights;

require_once __DIR__ . '/TrafficSources.php';

use PDO;
use Portix\Infrastructure\Database;

final class DailyAudience
{
    public function __construct(private readonly Database $database)
    {
    }

    public function record(
        string $page,
        string $title,
        ?string $article,
        string $referrer,
        string $ip,
        string $agent,
        array $retention,
        ?int $now = null,
        ?string $sourceCategory = null,
        ?string $utmSource = null,
        ?string $utmLabel = null,
        ?string $socialNetwork = null
    ): void {
        $now ??= time();
        $sourceCategory ??= TrafficSources::category($referrer, $utmSource);
        $day = gmdate('Y-m-d', $now);
        $network = @inet_pton($ip);
        if ($network !== false) {
            if (str_starts_with($network, str_repeat("\0", 10) . "\xff\xff")) {
                $network = substr($network, 12);
            }
            $network = substr($network, 0, strlen($network) === 4 ? 3 : 6);
        }

        $this->database->transaction(function (PDO $pdo) use ($day, $now, $page, $title, $article, $referrer, $network, $agent, $retention, $sourceCategory, $utmSource, $utmLabel, $socialNetwork): void {
            $this->openDay($pdo, $day, $now, $retention);
            $newVisitor = false;
            if ($network !== false && $agent !== '') {
                $query = $pdo->prepare('SELECT secret FROM analytics_v2_daily WHERE day = ?');
                $query->execute([$day]);
                $secret = $query->fetchColumn();
                if (is_string($secret) && $secret !== '') {
                    $fingerprint = hash_hmac('sha256', bin2hex($network) . '|' . $agent, $secret);
                    $seen = $pdo->prepare('INSERT OR IGNORE INTO analytics_v2_seen (entry_key, day) VALUES (?, ?)');
                    $seen->execute([$day . '|' . $fingerprint, $day]);
                    $newVisitor = $seen->rowCount() === 1;
                }
            }

            $pdo->prepare('UPDATE analytics_v2_daily SET views = views + 1, visitors = visitors + ? WHERE day = ?')
                ->execute([(int) $newVisitor, $day]);

            $counts = [];
            if ($article !== null) {
                $counts[] = ['article', $article, $title];
                // Feed the existing Home module's article popularity counters.
                $pdo->prepare(
                    'INSERT INTO analytics_pages (entry_key, day, route, title, views) VALUES (?, ?, ?, ?, 1)
                    ON CONFLICT(entry_key) DO UPDATE SET views = views + 1, title = excluded.title'
                )->execute([$day . '|' . hash('sha256', $article), $day, $article, $title]);
            }
            if ($newVisitor) {
                $counts[] = ['entry', $page, $title];
                $counts[] = ['referrer', $referrer, ''];
                $counts[] = ['source', $sourceCategory, ''];
                $counts[] = ['entry_source', $sourceCategory . '|' . $page, $title];
                if ($utmSource !== null) {
                    $counts[] = ['utm', $utmLabel ?? $utmSource, ''];
                }
                if ($socialNetwork !== null) {
                    $counts[] = ['social', $socialNetwork, ''];
                }
            }
            if ($counts !== []) {
                $this->incrementCounts($pdo, $day, $counts);
            }
        });
    }

    /**
     * Compte le passage d'un robot reconnu, à part des lecteurs.
     * Ni empreinte, ni page vue, ni compteur d'Accueil.
     */
    public function recordRobot(string $page, string $title, string $category, array $retention, ?int $now = null): void
    {
        $now ??= time();
        $day = gmdate('Y-m-d', $now);
        $this->database->transaction(function (PDO $pdo) use ($day, $now, $page, $title, $category, $retention): void {
            $this->openDay($pdo, $day, $now, $retention);
            $this->incrementCounts($pdo, $day, [
                ['robot', $category, ''],
                ['robot_page', $category . '|' . $page, $title],
            ]);
        });
    }

    /** Crée la clé du jour et applique les durées de conservation au premier passage. */
    private function openDay(PDO $pdo, string $day, int $now, array $retention): void
    {
        // Start with a write so concurrent first requests share the same daily key.
        $insert = $pdo->prepare(
            'INSERT OR IGNORE INTO analytics_v2_daily (day, secret) '
            . 'SELECT :day, lower(hex(randomblob(32))) '
            . 'WHERE NOT EXISTS (SELECT 1 FROM analytics_v2_daily WHERE day = :day)'
        );
        $insert->execute(['day' => $day]);
        if ($insert->rowCount() === 1) {
            $this->purge((int) $retention['analytics_retention_days'], $now);
            $logs = [
                'application_logs' => (int) $retention['application_retention_days'],
                'audit_logs' => (int) $retention['audit_retention_days'],
            ];
            foreach ($logs as $table => $days) {
                $pdo->prepare("DELETE FROM $table WHERE created_at < ?")
                    ->execute([gmdate('Y-m-d H:i:s', $now - max(1, $days) * 86400)]);
            }
        }
    }

    /** @param list<array{string, string, string}> $counts */
    private function incrementCounts(PDO $pdo, string $day, array $counts): void
    {
        $values = implode(', ', array_fill(0, count($counts), '(?, ?, ?, ?, ?, 1)'));
        $parameters = [];
        foreach ($counts as [$kind, $value, $title]) {
            array_push($parameters, $day . '|' . $kind . '|' . hash('sha256', $value), $day, $kind, $value, $title);
        }
        $pdo->prepare(
            'INSERT INTO analytics_v2_counts (entry_key, day, kind, dimension, title, total) VALUES ' . $values
            . ' ON CONFLICT(entry_key) DO UPDATE SET total = total + 1, title = excluded.title'
        )->execute($parameters);
    }

    public function purge(int $retention, ?int $now = null): void
    {
        $now ??= time();
        $day = gmdate('Y-m-d', $now);
        $cutoff = gmdate('Y-m-d', $now - (max(1, $retention) - 1) * 86400);
        $pdo = $this->database->connection();
        $pdo->prepare('DELETE FROM analytics_v2_seen WHERE day < ?')->execute([$day]);
        $pdo->prepare('UPDATE analytics_v2_daily SET secret = NULL WHERE day < ? AND secret IS NOT NULL')->execute([$day]);
        $pdo->prepare('DELETE FROM analytics_v2_daily WHERE day < ?')->execute([$cutoff]);
        $pdo->prepare('DELETE FROM analytics_v2_counts WHERE day < ?')->execute([$cutoff]);
        $pdo->prepare('DELETE FROM analytics_pages WHERE day < ?')->execute([$cutoff]);
    }

    public function daily(int $days): array
    {
        $query = $this->database->connection()->prepare(
            'SELECT day, views, visitors FROM analytics_v2_daily WHERE day >= ? ORDER BY day DESC'
        );
        $query->execute([gmdate('Y-m-d', time() - ($days - 1) * 86400)]);
        return $query->fetchAll();
    }

    /** Détail par jour pour l'export : jour, type de mesure, élément, titre, total. */
    public function details(int $days): array
    {
        $query = $this->database->connection()->prepare(
            'SELECT day, kind, dimension, title, total FROM analytics_v2_counts
            WHERE day >= ? ORDER BY day DESC, kind, total DESC, dimension'
        );
        $query->execute([gmdate('Y-m-d', time() - ($days - 1) * 86400)]);
        return $query->fetchAll();
    }

    public function ranking(string $kind, int $days, int $limit = 20, string $prefix = ''): array
    {
        $query = $this->database->connection()->prepare(
            'SELECT dimension, MAX(title) AS title, SUM(total) AS total FROM analytics_v2_counts
            WHERE kind = ? AND day >= ? AND substr(dimension, 1, ?) = ?
            GROUP BY dimension ORDER BY total DESC, dimension LIMIT ' . max(1, min(200, $limit))
        );
        $query->execute([$kind, gmdate('Y-m-d', time() - ($days - 1) * 86400), strlen($prefix), $prefix]);
        return $query->fetchAll();
    }
}
