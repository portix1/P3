<?php
declare(strict_types=1);

namespace PortixModule\Agenda;

use PDO;
use Portix\Support\Slugger;
use RuntimeException;

/** Accès aux quatre tables de l'agenda. Les dates saisies sont locales et ne sont jamais converties. */
final class AgendaRepository
{
    private const RESERVED = ['archives', 'calendrier', 'preview', 'categorie'];
    private const DEFAULT_CATEGORIES = ['Concert', 'Théâtre', 'Exposition', 'Humour', 'Atelier'];

    private const COLUMNS = 'e.*, c.name AS category_name, c.slug AS category_slug, '
        . 'p.name AS place_name, p.address AS place_address, p.map_url AS place_map_url, p.is_default AS place_is_default';

    private const FROM = 'FROM agenda_events e LEFT JOIN agenda_categories c ON c.id = e.category_id '
        . 'LEFT JOIN agenda_places p ON p.id = e.place_id ';

    private const SELECT = 'SELECT ' . self::COLUMNS . ' ' . self::FROM;

    private const LIVE = "e.status = 'published' AND e.deleted_at IS NULL";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Catégories de départ, une seule fois, à la première ouverture de l'écran d'administration. */
    public function seedCategories(): void
    {
        if ((int) $this->pdo->query('SELECT COUNT(*) FROM agenda_categories')->fetchColumn() > 0
            || (int) $this->pdo->query('SELECT COUNT(*) FROM agenda_events')->fetchColumn() > 0) {
            return;
        }
        foreach (self::DEFAULT_CATEGORIES as $name) {
            $this->saveCategory(null, $name);
        }
    }

    public function categories(): array
    {
        return $this->pdo->query('SELECT * FROM agenda_categories ORDER BY position, name')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function saveCategory(?int $id, string $name): int
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80) {
            throw new RuntimeException('agenda_error_category_name');
        }
        $base = Slugger::editorial($name, 'categorie', null);
        $slug = $base;
        $check = $this->pdo->prepare('SELECT 1 FROM agenda_categories WHERE slug = ? AND id <> ?');
        for ($n = 2; ; $n++) {
            $check->execute([$slug, $id ?? 0]);
            if ($check->fetchColumn() === false) {
                break;
            }
            $slug = $base . '-' . $n;
        }
        if ($id === null) {
            $position = (int) $this->pdo->query('SELECT COALESCE(MAX(position), 0) + 1 FROM agenda_categories')->fetchColumn();
            $this->pdo->prepare('INSERT INTO agenda_categories (name, slug, position) VALUES (?, ?, ?)')->execute([$name, $slug, $position]);
            return (int) $this->pdo->lastInsertId();
        }
        $this->pdo->prepare('UPDATE agenda_categories SET name = ?, slug = ? WHERE id = ?')->execute([$name, $slug, $id]);
        return $id;
    }

    public function deleteCategory(int $id): void
    {
        $this->pdo->prepare('UPDATE agenda_events SET category_id = NULL WHERE category_id = ?')->execute([$id]);
        $this->pdo->prepare('DELETE FROM agenda_categories WHERE id = ?')->execute([$id]);
    }

    public function places(): array
    {
        return $this->pdo->query('SELECT p.*, (SELECT COUNT(*) FROM agenda_events e WHERE e.place_id = p.id) AS uses '
            . 'FROM agenda_places p ORDER BY p.is_default DESC, p.position, p.name')->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param array{name:string,address:string,map_url:string} $place */
    public function savePlace(?int $id, array $place, bool $default = false): int
    {
        $name = trim($place['name']);
        $address = trim($place['address']);
        $map = trim($place['map_url']);
        if ($name === '' || mb_strlen($name) > 160 || mb_strlen($address) > 300) {
            throw new RuntimeException('agenda_error_place_name');
        }
        if ($map !== '' && !Agenda::isWebUrl($map, true)) {
            throw new RuntimeException('agenda_error_map_url');
        }
        if ($id === null) {
            $position = (int) $this->pdo->query('SELECT COALESCE(MAX(position), 0) + 1 FROM agenda_places')->fetchColumn();
            // Le premier lieu encodé est celui proposé par défaut.
            $default = $default || $position === 1;
            $this->pdo->prepare('INSERT INTO agenda_places (name, address, map_url, is_default, position) VALUES (?, ?, ?, 0, ?)')
                ->execute([$name, $address, $map, $position]);
            $id = (int) $this->pdo->lastInsertId();
        } else {
            $this->pdo->prepare('UPDATE agenda_places SET name = ?, address = ?, map_url = ? WHERE id = ?')->execute([$name, $address, $map, $id]);
        }
        if ($default) {
            $this->pdo->prepare('UPDATE agenda_places SET is_default = CASE WHEN id = ? THEN 1 ELSE 0 END')->execute([$id]);
        }
        return $id;
    }

    public function deletePlace(int $id): void
    {
        $used = $this->pdo->prepare('SELECT COUNT(*) FROM agenda_events WHERE place_id = ?');
        $used->execute([$id]);
        if ((int) $used->fetchColumn() > 0) {
            throw new RuntimeException('agenda_error_place_used');
        }
        $this->pdo->prepare('DELETE FROM agenda_places WHERE id = ?')->execute([$id]);
    }

    public function find(int $id): ?array
    {
        $q = $this->pdo->prepare(self::SELECT . 'WHERE e.id = ?');
        $q->execute([$id]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        return $row ? $row + ['dates' => $this->dates((int) $row['id'])] : null;
    }

    public function findPublished(string $slug): ?array
    {
        $q = $this->pdo->prepare(self::SELECT . 'WHERE e.slug = ? AND ' . self::LIVE);
        $q->execute([strtolower($slug)]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        return $row ? $row + ['dates' => $this->dates((int) $row['id'])] : null;
    }

    public function dates(int $eventId): array
    {
        $q = $this->pdo->prepare('SELECT * FROM agenda_dates WHERE event_id = ? ORDER BY day, time, id');
        $q->execute([$eventId]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Séance publiée, pour le fichier calendrier. @return array{event:array,date:array}|null */
    public function publishedDate(int $dateId): ?array
    {
        $q = $this->pdo->prepare('SELECT * FROM agenda_dates WHERE id = ?');
        $q->execute([$dateId]);
        $date = $q->fetch(PDO::FETCH_ASSOC);
        if (!$date) {
            return null;
        }
        $event = $this->find((int) $date['event_id']);
        return $event !== null && $event['status'] === 'published' && $event['deleted_at'] === null ? ['event' => $event, 'date' => $date] : null;
    }

    /** Une ligne par séance à venir, et une par période non terminée. */
    public function upcoming(string $today, ?int $categoryId = null): array
    {
        $category = $categoryId === null ? '' : ' AND e.category_id = ' . $categoryId;
        $dates = $this->pdo->prepare('SELECT d.id AS date_id, d.day, d.time, d.note, d.sold_out, d.cancelled, d.postponed_from, x.* FROM agenda_dates d JOIN ('
            . self::SELECT . 'WHERE ' . self::LIVE . " AND e.mode = 'dates'" . $category
            . ') x ON x.id = d.event_id WHERE d.day >= ? ORDER BY d.day, d.time, x.title');
        $dates->execute([$today]);
        $periods = $this->pdo->prepare(self::SELECT . 'WHERE ' . self::LIVE . " AND e.mode = 'period' AND e.period_end >= ?"
            . $category . ' ORDER BY e.period_start, e.title');
        $periods->execute([$today]);
        return ['dates' => $dates->fetchAll(PDO::FETCH_ASSOC), 'periods' => $periods->fetchAll(PDO::FETCH_ASSOC)];
    }

    /**
     * Événements terminés, avec leur dernier jour ; du plus récent au plus ancien.
     * $month (AAAA-MM) limite à un mois ; $search et $categoryId filtrent.
     */
    public function past(string $today, ?string $month = null, string $search = '', ?int $categoryId = null, int $limit = 500): array
    {
        $last = "CASE WHEN e.mode = 'period' THEN e.period_end ELSE (SELECT MAX(d.day) FROM agenda_dates d WHERE d.event_id = e.id) END";
        $sql = 'SELECT * FROM (SELECT ' . self::COLUMNS . ', ' . $last . ' AS last_day ' . self::FROM . 'WHERE ' . self::LIVE
            . ($categoryId === null ? '' : ' AND e.category_id = ' . $categoryId) . ') WHERE last_day < :today';
        $params = ['today' => $today];
        if ($month !== null) {
            $sql .= ' AND substr(last_day, 1, 7) = :month';
            $params['month'] = $month;
        }
        if ($search !== '') {
            $sql .= " AND title LIKE :search ESCAPE '\\'";
            $params['search'] = '%' . addcslashes($search, '%_\\') . '%';
        }
        $q = $this->pdo->prepare($sql . ' ORDER BY last_day DESC, title LIMIT ' . $limit);
        $q->execute($params);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<string, int> mois (AAAA-MM) => nombre d'événements terminés, du plus récent au plus ancien */
    public function pastMonths(string $today): array
    {
        $q = $this->pdo->prepare('SELECT substr(last_day, 1, 7) AS month, COUNT(*) FROM (SELECT '
            . "CASE WHEN e.mode = 'period' THEN e.period_end ELSE (SELECT MAX(d.day) FROM agenda_dates d WHERE d.event_id = e.id) END AS last_day "
            . 'FROM agenda_events e WHERE ' . self::LIVE . ') WHERE last_day < ? GROUP BY month ORDER BY month DESC');
        $q->execute([$today]);
        return array_map('intval', $q->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /** Liste d'administration. $tab : upcoming, past, drafts ou deleted. */
    public function adminList(string $tab, string $today, string $search = ''): array
    {
        $last = "COALESCE(CASE WHEN e.mode = 'period' THEN e.period_end ELSE (SELECT MAX(d.day) FROM agenda_dates d WHERE d.event_id = e.id) END, '')";
        $where = match ($tab) {
            'past' => self::LIVE . " AND {$last} < :today",
            'drafts' => "e.status = 'draft' AND e.deleted_at IS NULL",
            'deleted' => 'e.deleted_at IS NOT NULL',
            default => self::LIVE . " AND {$last} >= :today",
        };
        $params = str_contains($where, ':today') ? ['today' => $today] : [];
        if ($search !== '') {
            $where .= " AND e.title LIKE :search ESCAPE '\\'";
            $params['search'] = '%' . addcslashes($search, '%_\\') . '%';
        }
        $next = "COALESCE(CASE WHEN e.mode = 'period' THEN e.period_start ELSE (SELECT MIN(d.day) FROM agenda_dates d WHERE d.event_id = e.id AND d.day >= :from) END, {$last})";
        $order = match ($tab) {
            'upcoming' => $next . ' ASC',
            'past' => $last . ' DESC',
            default => 'e.updated_at DESC',
        };
        if ($tab === 'upcoming') {
            $params['from'] = $today;
        }
        $q = $this->pdo->prepare(self::SELECT . 'WHERE ' . $where . ' ORDER BY ' . $order . ', e.id LIMIT 300');
        $q->execute($params);
        return array_map(fn (array $row): array => $row + ['dates' => $this->dates((int) $row['id'])], $q->fetchAll(PDO::FETCH_ASSOC));
    }

    public function deletedCount(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM agenda_events WHERE deleted_at IS NOT NULL')->fetchColumn();
    }

    public function uniqueSlug(string $title, ?int $exceptId, ?string $current = null): string
    {
        $base = Slugger::editorial($title, 'evenement', $current);
        $base = substr($base, 0, 150);
        foreach (self::RESERVED as $reserved) {
            if ($base === $reserved || str_starts_with($base, $reserved . '-')) {
                $base = 'evenement-' . $base;
            }
        }
        $check = $this->pdo->prepare('SELECT 1 FROM agenda_events WHERE slug = ? AND id <> ?');
        $slug = $base;
        for ($n = 2; ; $n++) {
            $check->execute([$slug, $exceptId ?? 0]);
            if ($check->fetchColumn() === false) {
                return $slug;
            }
            $slug = $base . '-' . $n;
        }
    }

    /**
     * Enregistre l'événement, ses dates et, s'il y en a un, son nouveau lieu, d'un bloc.
     * $expected est la date de dernière modification lue à l'ouverture du formulaire.
     *
     * @param array<string, mixed> $data colonnes de agenda_events
     * @param list<array<string, mixed>> $dates
     */
    public function save(?int $id, array $data, array $dates, ?array $newPlace, string $expected, string $user): int
    {
        $this->pdo->beginTransaction();
        try {
            $existing = null;
            if ($id !== null) {
                $existing = $this->find($id);
                if ($existing === null || $existing['deleted_at'] !== null) {
                    throw new RuntimeException('agenda_error_missing');
                }
                if ($existing['updated_at'] !== $expected) {
                    throw new RuntimeException('agenda_error_changed');
                }
            }
            if ($newPlace !== null) {
                $data['place_id'] = $this->savePlace(null, $newPlace);
            }
            $now = gmdate('Y-m-d H:i:s');
            // Toujours différent du précédent, même pour deux enregistrements dans la même seconde.
            if ($existing !== null && $now <= $existing['updated_at']) {
                $now = gmdate('Y-m-d H:i:s', strtotime($existing['updated_at'] . ' UTC') + 1);
            }
            // L'adresse d'un événement publié ne change plus : les liens partagés restent bons.
            $data['slug'] = $existing !== null && $existing['published_at'] !== null
                ? $existing['slug']
                : $this->uniqueSlug((string) $data['title'], $id, $existing['slug'] ?? null);
            $data['updated_at'] = $now;
            $data['published_at'] = $existing['published_at'] ?? ($data['status'] === 'published' ? $now : null);
            if ($id === null) {
                $data += ['created_at' => $now, 'created_by' => $user];
                $this->pdo->prepare('INSERT INTO agenda_events (' . implode(', ', array_keys($data)) . ') VALUES (:' . implode(', :', array_keys($data)) . ')')->execute($data);
                $id = (int) $this->pdo->lastInsertId();
            } else {
                $set = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", array_keys($data)));
                $this->pdo->prepare("UPDATE agenda_events SET {$set} WHERE id = :id")->execute($data + ['id' => $id]);
            }
            $this->saveDates($id, $dates);
            $this->pdo->commit();
            return $id;
        } catch (\Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
    }

    /** Les séances gardent leur numéro : il identifie l'entrée dans l'agenda des visiteurs. */
    private function saveDates(int $eventId, array $dates): void
    {
        $known = array_column($this->dates($eventId), 'id');
        $insert = $this->pdo->prepare('INSERT INTO agenda_dates (event_id, day, time, note, sold_out, cancelled, postponed_from) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $update = $this->pdo->prepare('UPDATE agenda_dates SET day = ?, time = ?, note = ?, sold_out = ?, cancelled = ?, postponed_from = ? WHERE id = ? AND event_id = ?');
        $kept = [];
        foreach ($dates as $date) {
            $values = [$date['day'], $date['time'], $date['note'], $date['sold_out'], $date['cancelled'], $date['postponed_from']];
            $dateId = (int) ($date['id'] ?? 0);
            if ($dateId > 0 && in_array($dateId, array_map('intval', $known), true) && !in_array($dateId, $kept, true)) {
                $update->execute([...$values, $dateId, $eventId]);
                $kept[] = $dateId;
            } else {
                $insert->execute([$eventId, ...$values]);
                $kept[] = (int) $this->pdo->lastInsertId();
            }
        }
        $delete = $this->pdo->prepare('DELETE FROM agenda_dates WHERE id = ?');
        foreach (array_diff(array_map('intval', $known), $kept) as $gone) {
            $delete->execute([$gone]);
        }
    }

    public function setStatus(int $id, string $status): void
    {
        $this->pdo->prepare('UPDATE agenda_events SET status = ?, updated_at = ? WHERE id = ?')->execute([$status, gmdate('Y-m-d H:i:s'), $id]);
    }

    public function softDelete(int $id): void
    {
        $this->pdo->prepare('UPDATE agenda_events SET deleted_at = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL')
            ->execute([gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s'), $id]);
    }

    /** Un événement récupéré revient en brouillon. */
    public function restore(int $id): void
    {
        $this->pdo->prepare("UPDATE agenda_events SET deleted_at = NULL, status = 'draft', updated_at = ? WHERE id = ? AND deleted_at IS NOT NULL")
            ->execute([gmdate('Y-m-d H:i:s'), $id]);
    }

    public function purge(int $id): void
    {
        $this->pdo->prepare('DELETE FROM agenda_dates WHERE event_id IN (SELECT id FROM agenda_events WHERE id = ? AND deleted_at IS NOT NULL)')->execute([$id]);
        $this->pdo->prepare('DELETE FROM agenda_events WHERE id = ? AND deleted_at IS NOT NULL')->execute([$id]);
    }
}
