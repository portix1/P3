<?php
declare(strict_types=1);

namespace PortixModule\Agenda;

use PDO;
use Portix\Module\SearchSource;
use Portix\Support\Translator;

/** Les événements publiés dans la recherche du site (P3 1.6.5) : ceux à venir avant les anciens. */
final class AgendaSearchSource implements SearchSource
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly AgendaRepository $repository,
        private readonly Agenda $agenda,
        private readonly Translator $t,
        private readonly ?string $today = null,
    ) {
    }

    public function label(): string
    {
        return $this->t->text('agenda_search_filter');
    }

    public function kindLabel(): string
    {
        return $this->t->text('agenda_search_kind');
    }

    public function state(): array
    {
        $rows = [];
        foreach ([
            "SELECT id, updated_at, slug FROM agenda_events WHERE status = 'published' AND deleted_at IS NULL ORDER BY id",
            'SELECT id, name, address FROM agenda_places ORDER BY id',
            'SELECT id, name FROM agenda_categories ORDER BY id',
        ] as $sql) {
            $rows[] = $this->pdo->query($sql)->fetchAll(PDO::FETCH_NUM);
        }
        return ['count' => count($rows[0]), 'stamp' => hash('sha256', (string) json_encode($rows))];
    }

    public function documents(): array
    {
        $documents = [];
        $ids = $this->pdo->query("SELECT id FROM agenda_events WHERE status = 'published' AND deleted_at IS NULL ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            $event = $this->repository->find((int) $id);
            if ($event === null) {
                continue;
            }
            $place = trim((string) ($event['place_name'] ?? '') . ', ' . (string) ($event['place_address'] ?? ''), ', ');
            $documents[] = [
                'id' => (string) $event['id'],
                'title' => (string) $event['title'],
                'summary' => (string) $event['summary'],
                'category' => implode(' · ', array_filter([(string) ($event['category_name'] ?? ''), $this->agenda->span($event)])),
                'body' => (string) $event['body'] . '<p>' . htmlspecialchars($place) . '</p>',
                'url' => 'agenda-' . $event['slug'] . '.html',
            ];
        }
        return $documents;
    }

    public function arrange(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $today = $this->today ?? Agenda::today();
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->pdo->prepare(
            "SELECT e.id, e.mode, e.period_end, "
            . "(SELECT MIN(d.day) FROM agenda_dates d WHERE d.event_id = e.id AND d.day >= ? AND d.cancelled = 0) AS next_day, "
            . '(SELECT MAX(d.day) FROM agenda_dates d WHERE d.event_id = e.id) AS last_day '
            . "FROM agenda_events e WHERE e.id IN ({$marks})"
        );
        $statement->execute(array_merge([$today], $ids));
        $keys = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $period = $row['mode'] === 'period';
            $next = $period
                ? ((string) $row['period_end'] >= $today ? (string) $row['period_end'] : '')
                : (string) ($row['next_day'] ?? '');
            // À venir : le plus proche d'abord. Passés (ou entièrement annulés) : le plus récent d'abord.
            $keys[(string) $row['id']] = [$next !== '' ? 0 : 1, $next !== '' ? $next : (string) ($period ? $row['period_end'] : $row['last_day'])];
        }
        usort($ids, static function (string $a, string $b) use ($keys): int {
            [$groupA, $dayA] = $keys[$a] ?? [2, ''];
            [$groupB, $dayB] = $keys[$b] ?? [2, ''];
            return $groupA <=> $groupB ?: ($groupA === 0 ? strcmp($dayA, $dayB) : strcmp($dayB, $dayA));
        });
        return $ids;
    }
}
