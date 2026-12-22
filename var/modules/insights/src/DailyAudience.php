<?php
declare(strict_types=1);

namespace Portix\Insights;

require_once __DIR__ . '/TrafficSources.php';

use PDO;
use Portix\Infrastructure\Database;
use Portix\Observability\EventLogger;

final class DailyAudience
{
    /** Pages par jour au-delà desquelles un visiteur est jugé automatisé (réglable). */
    public const AUTOMATED_PAGES = 50;
    /** Une rafale : au moins ce nombre de pages, à moins de AUTOMATED_INTERVAL secondes en moyenne. */
    public const AUTOMATED_BURST_PAGES = 10;
    public const AUTOMATED_INTERVAL = 5;
    /** Pages conservées, dans l'ordre, pour un visiteur signalé comme automatisé. */
    public const AUTOMATED_PATH = 20;

    /**
     * Robot réparti sur plusieurs adresses (2.2.2), jugé à la clôture du jour sur les entrées par lien
     * interne. Voir docs/statistiques-robot-reparti.md. Toutes les conditions doivent être réunies.
     */
    public const DISTRIBUTED_ENTRIES = 40;
    public const DISTRIBUTED_GROWTH = 3;
    public const DISTRIBUTED_SHARE_GROWTH = 2;
    public const DISTRIBUTED_PAGES = 20;
    public const DISTRIBUTED_TOP_PAGE = 0.2;
    /** Jours de référence : les derniers jours mesurés non signalés, dans la limite de 60 jours. */
    public const DISTRIBUTED_HISTORY = 14;
    public const DISTRIBUTED_HISTORY_MIN = 7;
    public const DISTRIBUTED_HISTORY_DAYS = 60;
    /** Seuls les visiteurs de ce nombre de pages au plus sont écartés. */
    public const DISTRIBUTED_VISIT_PAGES = 2;

    public function __construct(private readonly Database $database)
    {
    }

    public static function looksAutomated(int $views, int $firstAt, int $now, int $maxPages): bool
    {
        if ($views > max(10, $maxPages)) {
            return true;
        }
        return $views >= self::AUTOMATED_BURST_PAGES
            && ($now - $firstAt) / ($views - 1) < self::AUTOMATED_INTERVAL;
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
                    $entryKey = $day . '|' . $fingerprint;
                    $seen = $pdo->prepare(
                        'INSERT OR IGNORE INTO analytics_v2_seen (entry_key, day, views, first_at, last_at, flagged) VALUES (?, ?, 0, ?, ?, 0)'
                    );
                    $seen->execute([$entryKey, $day, $now, $now]);
                    $newVisitor = $seen->rowCount() === 1;
                    $pdo->prepare('UPDATE analytics_v2_seen SET views = views + 1, last_at = ? WHERE entry_key = ?')
                        ->execute([$now, $entryKey]);
                    if ($this->countAutomated($pdo, $entryKey, $day, $now, $page, $retention)) {
                        return;
                    }
                    $candidate = $referrer === 'internal' && $sourceCategory === TrafficSources::INTERNAL && $utmSource === null;
                    $this->followVisit($pdo, $entryKey, $newVisitor, $candidate, $page, $article);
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
     * Visiteur du jour qui dépasse le seuil de pages ou enchaîne les pages trop vite : il ne compte
     * plus comme lecteur. Ses pages vues déjà ajoutées aux totaux du jour en sont retirées et passent
     * dans « trafic automatisé probable ». Après le signalement, ses 20 premières pages sont gardées
     * dans l'ordre (et seulement les siennes) pour le journal technique.
     *
     * Limite assumée : les compteurs par article et la provenance déjà comptés avant le signalement
     * ne sont pas retirés (aucun parcours n'est conservé pour les lecteurs ordinaires).
     *
     * @return bool vrai si cette page vue ne doit pas être comptée comme lecture
     */
    private function countAutomated(PDO $pdo, string $entryKey, string $day, int $now, string $page, array $retention): bool
    {
        $state = $pdo->prepare('SELECT views, first_at, flagged, path FROM analytics_v2_seen WHERE entry_key = ?');
        $state->execute([$entryKey]);
        $row = $state->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return false;
        }
        $views = (int) $row['views'];
        $maxPages = (int) ($retention['automated_pages'] ?? self::AUTOMATED_PAGES);
        if ((int) $row['flagged'] === 1) {
            $this->addCount($pdo, $day, 'automated', 'pages', 1);
            $path = json_decode((string) ($row['path'] ?? '[]'), true);
            $path = is_array($path) ? $path : [];
            if (count($path) < self::AUTOMATED_PATH) {
                $path[] = $page;
                $pdo->prepare('UPDATE analytics_v2_seen SET path = ? WHERE entry_key = ?')
                    ->execute([json_encode($path, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $entryKey]);
                if (count($path) === self::AUTOMATED_PATH) {
                    (new EventLogger($pdo))->application('info', 'insights.automated_path',
                        'Statistiques : parcours d’un visiteur jugé automatisé.', [
                            'day' => $day, 'pages' => $path,
                            'from' => gmdate('H:i:s', $now), 'category' => 'browser',
                        ]);
                }
            }
            return true;
        }
        if (!self::looksAutomated($views, (int) $row['first_at'], $now, $maxPages)) {
            return false;
        }
        // Premier signalement : on retire des totaux du jour les pages déjà comptées et le visiteur.
        $pdo->prepare('UPDATE analytics_v2_seen SET flagged = 1, path = ? WHERE entry_key = ?')
            ->execute([json_encode([$page], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $entryKey]);
        $pdo->prepare(
            'UPDATE analytics_v2_daily SET views = MAX(0, views - :pages), visitors = MAX(0, visitors - 1) WHERE day = :day'
        )->execute(['pages' => $views - 1, 'day' => $day]);
        $this->addCount($pdo, $day, 'automated', 'pages', $views);
        $this->addCount($pdo, $day, 'automated', 'visitors', 1);
        (new EventLogger($pdo))->application('info', 'insights.automated_traffic',
            'Statistiques : un visiteur est jugé automatisé et exclu des totaux.', [
                'day' => $day, 'pages' => $views,
                'started' => gmdate('H:i:s', (int) $row['first_at']), 'flagged' => gmdate('H:i:s', $now),
                'seconds_per_page' => round(($now - (int) $row['first_at']) / max(1, $views - 1), 1),
                'rule' => $views > max(10, $maxPages) ? 'pages_per_day' : 'burst',
            ]);
        return true;
    }

    /**
     * Garde les deux premières pages d'un visiteur entré par un lien interne, jusqu'à la clôture du
     * jour, pour pouvoir les retirer si la journée est signalée. À la troisième page, elles sont effacées.
     */
    private function followVisit(PDO $pdo, string $entryKey, bool $newVisitor, bool $candidate, string $page, ?string $article): void
    {
        if ($newVisitor) {
            if ($candidate) {
                $this->savePath($pdo, $entryKey, [[$page, $article]]);
            }
            return;
        }
        $state = $pdo->prepare('SELECT views, path FROM analytics_v2_seen WHERE entry_key = ? AND flagged = 0 AND path IS NOT NULL');
        $state->execute([$entryKey]);
        $row = $state->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return;
        }
        $path = json_decode((string) $row['path'], true);
        if ((int) $row['views'] > self::DISTRIBUTED_VISIT_PAGES || !is_array($path)) {
            $this->savePath($pdo, $entryKey, null);
            return;
        }
        $path[] = [$page, $article];
        $this->savePath($pdo, $entryKey, $path);
    }

    private function savePath(PDO $pdo, string $entryKey, ?array $path): void
    {
        $pdo->prepare('UPDATE analytics_v2_seen SET path = ? WHERE entry_key = ?')->execute([
            $path === null ? null : json_encode($path, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $entryKey,
        ]);
    }

    /** Juge les journées terminées dont les visiteurs sont encore connus, avant de les effacer. */
    private function closeDays(PDO $pdo, string $today): void
    {
        $days = $pdo->prepare('SELECT DISTINCT day FROM analytics_v2_seen WHERE day < ? ORDER BY day');
        $days->execute([$today]);
        foreach ($days->fetchAll(PDO::FETCH_COLUMN) as $day) {
            $this->closeDay($pdo, (string) $day);
        }
    }

    private function closeDay(PDO $pdo, string $day): void
    {
        $entries = $this->internalEntries($pdo, $day);
        if ($entries < self::DISTRIBUTED_ENTRIES) {
            return;
        }
        $done = $pdo->prepare("SELECT 1 FROM analytics_v2_counts WHERE day = ? AND kind = 'automated' AND dimension = 'distributed'");
        $done->execute([$day]);
        $query = $pdo->prepare('SELECT visitors FROM analytics_v2_daily WHERE day = ?');
        $query->execute([$day]);
        $visitors = (int) $query->fetchColumn();
        if ($done->fetchColumn() !== false || $visitors <= 0) {
            return;
        }
        $pages = $pdo->prepare(
            "SELECT COUNT(*) AS pages, COALESCE(MAX(total), 0) AS top FROM analytics_v2_counts
            WHERE day = ? AND kind = 'entry_source' AND substr(dimension, 1, 9) = 'internal|'"
        );
        $pages->execute([$day]);
        $spread = $pages->fetch(PDO::FETCH_ASSOC);
        if ((int) $spread['pages'] < self::DISTRIBUTED_PAGES || (int) $spread['top'] > self::DISTRIBUTED_TOP_PAGE * $entries) {
            return;
        }

        $reference = $pdo->prepare(
            "SELECT day, visitors FROM analytics_v2_daily AS d WHERE day < ? AND day >= ? AND visitors > 0
            AND NOT EXISTS (SELECT 1 FROM analytics_v2_counts AS c
                WHERE c.day = d.day AND c.kind = 'automated' AND c.dimension = 'distributed')
            ORDER BY day DESC LIMIT " . self::DISTRIBUTED_HISTORY
        );
        $first = gmdate('Y-m-d', (int) strtotime($day . ' UTC') - self::DISTRIBUTED_HISTORY_DAYS * 86400);
        $reference->execute([$day, $first]);
        $counts = [];
        $shares = [];
        foreach ($reference->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $internal = $this->internalEntries($pdo, (string) $row['day']);
            $counts[] = $internal;
            $shares[] = $internal / (int) $row['visitors'];
        }
        if (count($counts) < self::DISTRIBUTED_HISTORY_MIN) {
            return;
        }
        $usual = self::median($counts);
        if ($entries < self::DISTRIBUTED_GROWTH * $usual
            || $entries / $visitors < self::DISTRIBUTED_SHARE_GROWTH * self::median($shares)) {
            return;
        }
        $removed = $this->removeVisits($pdo, $day);
        if ($removed['visitors'] === 0) {
            return;
        }
        $this->addCount($pdo, $day, 'automated', 'visitors', $removed['visitors']);
        $this->addCount($pdo, $day, 'automated', 'pages', $removed['pages']);
        $this->addCount($pdo, $day, 'automated', 'distributed', $removed['visitors']);
        (new EventLogger($pdo))->application('info', 'insights.distributed_traffic',
            'Statistiques : des visites réparties sur plusieurs adresses sont jugées automatisées et exclues des totaux.', [
                'day' => $day, 'internal_entries' => $entries, 'usual_internal_entries' => $usual,
                'share' => round($entries / $visitors, 2), 'entry_pages' => (int) $spread['pages'],
                'visitors' => $removed['visitors'], 'pages' => $removed['pages'], 'category' => 'browser',
            ]);
    }

    /** Retire de tous les compteurs du jour les visites courtes entrées par un lien interne. */
    private function removeVisits(PDO $pdo, string $day): array
    {
        $query = $pdo->prepare('SELECT path FROM analytics_v2_seen WHERE day = ? AND flagged = 0 AND path IS NOT NULL');
        $query->execute([$day]);
        $visitors = 0;
        $pages = 0;
        $counts = [];
        $articles = [];
        $add = static function (string $kind, string $dimension, int $amount) use (&$counts): void {
            $counts[$kind][$dimension] = ($counts[$kind][$dimension] ?? 0) + $amount;
        };
        foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $json) {
            $path = json_decode((string) $json, true);
            if (!is_array($path) || !isset($path[0][0])) {
                continue;
            }
            $visitors++;
            $pages += count($path);
            $add('entry', (string) $path[0][0], 1);
            $add('entry_source', TrafficSources::INTERNAL . '|' . $path[0][0], 1);
            $add('referrer', 'internal', 1);
            $add('source', TrafficSources::INTERNAL, 1);
            foreach ($path as [, $article]) {
                if (is_string($article)) {
                    $add('article', $article, 1);
                    $articles[$article] = ($articles[$article] ?? 0) + 1;
                }
            }
        }
        $pdo->prepare('UPDATE analytics_v2_daily SET views = MAX(0, views - ?), visitors = MAX(0, visitors - ?) WHERE day = ?')
            ->execute([$pages, $visitors, $day]);
        $lower = $pdo->prepare('UPDATE analytics_v2_counts SET total = total - ? WHERE entry_key = ?');
        foreach ($counts as $kind => $dimensions) {
            foreach ($dimensions as $dimension => $amount) {
                $lower->execute([$amount, $day . '|' . $kind . '|' . hash('sha256', (string) $dimension)]);
            }
        }
        $pdo->prepare('DELETE FROM analytics_v2_counts WHERE day = ? AND total <= 0')->execute([$day]);
        // Compteurs d'articles utilisés par la sélection pondérée de l'accueil.
        $lowerArticle = $pdo->prepare('UPDATE analytics_pages SET views = views - ? WHERE entry_key = ?');
        foreach ($articles as $article => $amount) {
            $lowerArticle->execute([$amount, $day . '|' . hash('sha256', (string) $article)]);
        }
        $pdo->prepare('DELETE FROM analytics_pages WHERE day = ? AND views <= 0')->execute([$day]);
        return ['visitors' => $visitors, 'pages' => $pages];
    }

    private function internalEntries(PDO $pdo, string $day): int
    {
        $query = $pdo->prepare("SELECT total FROM analytics_v2_counts WHERE entry_key = ?");
        $query->execute([$day . '|source|' . hash('sha256', TrafficSources::INTERNAL)]);
        return (int) $query->fetchColumn();
    }

    /** @param non-empty-list<int|float> $values */
    private static function median(array $values): float
    {
        sort($values);
        $middle = intdiv(count($values), 2);
        return count($values) % 2 === 1 ? (float) $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }

    private function addCount(PDO $pdo, string $day, string $kind, string $dimension, int $amount): void
    {
        $pdo->prepare(
            'INSERT INTO analytics_v2_counts (entry_key, day, kind, dimension, title, total) VALUES (?, ?, ?, ?, ?, ?) '
            . 'ON CONFLICT(entry_key) DO UPDATE SET total = total + excluded.total'
        )->execute([$day . '|' . $kind . '|' . hash('sha256', $dimension), $day, $kind, $dimension, '', $amount]);
    }

    /** Trafic automatisé probable, jour par jour : visiteurs et pages vues retirés des totaux. */
    public function automatedDaily(int $days): array
    {
        $query = $this->database->connection()->prepare(
            "SELECT day, SUM(CASE WHEN dimension = 'visitors' THEN total ELSE 0 END) AS visitors, "
            . "SUM(CASE WHEN dimension = 'pages' THEN total ELSE 0 END) AS pages "
            . "FROM analytics_v2_counts WHERE kind = 'automated' AND day >= ? GROUP BY day ORDER BY day DESC"
        );
        $query->execute([gmdate('Y-m-d', time() - ($days - 1) * 86400)]);
        return $query->fetchAll();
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
        $this->database->transaction(function (PDO $pdo) use ($day): void {
            $this->closeDays($pdo, $day);
            $pdo->prepare('DELETE FROM analytics_v2_seen WHERE day < ?')->execute([$day]);
        });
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
