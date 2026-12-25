<?php
declare(strict_types=1);

namespace PortixModule\Flux;

use PDO;

final class FluxRepository
{
    public const MAX_SOURCES = 10;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function sources(): array
    {
        return $this->pdo->query('SELECT s.*, (SELECT COUNT(*) FROM flux_items i WHERE i.source_id = s.id) AS items FROM flux_sources s ORDER BY s.name COLLATE NOCASE, s.id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM flux_sources WHERE id = :id');
        $statement->execute(['id' => $id]);
        return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return list<array<string, mixed>> les plus récentes d'abord, tous sites confondus */
    public function latest(int $limit): array
    {
        $statement = $this->pdo->prepare('SELECT i.*, s.name AS source FROM flux_items i JOIN flux_sources s ON s.id = i.source_id ORDER BY i.sort_at DESC, i.id LIMIT :limit');
        $statement->bindValue('limit', max(0, $limit), PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function add(string $name, string $siteUrl, array $answer, array $items): int
    {
        $exists = $this->pdo->prepare('SELECT 1 FROM flux_sources WHERE feed_url = :url');
        $exists->execute(['url' => $answer['url']]);
        if ($exists->fetchColumn() !== false) {
            throw new FluxException('flux_error_duplicate');
        }
        if ((int) $this->pdo->query('SELECT COUNT(*) FROM flux_sources')->fetchColumn() >= self::MAX_SOURCES) {
            throw new FluxException('flux_error_limit');
        }
        return $this->transaction(function () use ($name, $siteUrl, $answer, $items): int {
            $this->pdo->prepare('INSERT INTO flux_sources (name, site_url, feed_url, created_at) VALUES (:name, :site, :feed, :now)')
                ->execute(['name' => self::name($name), 'site' => $siteUrl, 'feed' => $answer['url'], 'now' => gmdate('Y-m-d H:i:s')]);
            $id = (int) $this->pdo->lastInsertId();
            $this->replaceItems($id, $answer, $items);
            return $id;
        });
    }

    public function rename(int $id, string $name): void
    {
        $this->pdo->prepare('UPDATE flux_sources SET name = :name WHERE id = :id')->execute(['name' => self::name($name), 'id' => $id]);
    }

    public function remove(int $id): void
    {
        $this->transaction(function () use ($id): int {
            $this->pdo->prepare('DELETE FROM flux_items WHERE source_id = :id')->execute(['id' => $id]);
            $this->pdo->prepare('DELETE FROM flux_sources WHERE id = :id')->execute(['id' => $id]);
            return $id;
        });
    }

    /** Un site à relire, réservé pour cette visite : deux visites simultanées ne le lisent pas deux fois. */
    public function claimDue(int $now, int $hold): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM flux_sources WHERE next_check <= :now ORDER BY next_check, id LIMIT 1');
        $statement->execute(['now' => $now]);
        $source = $statement->fetch(PDO::FETCH_ASSOC);
        $statement->closeCursor();
        if (!$source) {
            return null;
        }
        $claim = $this->pdo->prepare('UPDATE flux_sources SET next_check = :hold WHERE id = :id AND next_check = :seen');
        $claim->execute(['hold' => $now + $hold, 'id' => $source['id'], 'seen' => $source['next_check']]);
        return $claim->rowCount() === 1 ? $source : null;
    }

    public function hasDue(int $now): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM flux_sources WHERE next_check <= :now LIMIT 1');
        $statement->execute(['now' => $now]);
        return $statement->fetchColumn() !== false;
    }

    public function store(int $id, array $answer, array $items): void
    {
        $this->transaction(function () use ($id, $answer, $items): int {
            $this->replaceItems($id, $answer, $items);
            return $id;
        });
    }

    public function unchanged(int $id): void
    {
        $this->pdo->prepare('UPDATE flux_sources SET last_success = :now, next_check = :next, failures = 0, last_error = NULL WHERE id = :id')
            ->execute(['now' => time(), 'next' => time() + Flux::INTERVAL, 'id' => $id]);
    }

    /** Les actualités déjà lues restent ; les essais s'espacent, jusqu'à un par jour. */
    public function failed(int $id, string $error): void
    {
        $failures = min(20, (int) ($this->find($id)['failures'] ?? 0) + 1);
        $this->pdo->prepare('UPDATE flux_sources SET failures = :failures, last_error = :error, next_check = :next WHERE id = :id')
            ->execute(['failures' => $failures, 'error' => $error, 'next' => time() + min(86400, Flux::INTERVAL * 2 ** ($failures - 1)), 'id' => $id]);
    }

    private function replaceItems(int $id, array $answer, array $items): void
    {
        // Le site a pu être retiré pendant la lecture.
        if ($this->find($id) === null) {
            return;
        }
        $known = $this->pdo->prepare('SELECT item_key, sort_at FROM flux_items WHERE source_id = :id');
        $known->execute(['id' => $id]);
        $seen = $known->fetchAll(PDO::FETCH_KEY_PAIR);
        $this->pdo->prepare('DELETE FROM flux_items WHERE source_id = :id')->execute(['id' => $id]);
        $insert = $this->pdo->prepare('INSERT INTO flux_items (source_id, item_key, title, url, summary, published_at, sort_at) VALUES (:source, :key, :title, :url, :summary, :date, :sort)');
        foreach ($items as $item) {
            // Sans date, une actualité se range au moment où P3 l'a vue pour la première fois.
            $insert->execute([
                'source' => $id, 'key' => $item['key'], 'title' => $item['title'], 'url' => $item['url'], 'summary' => $item['summary'],
                'date' => $item['date'], 'sort' => $item['date'] ?? $seen[$item['key']] ?? gmdate('Y-m-d H:i:s'),
            ]);
        }
        $this->pdo->prepare('UPDATE flux_sources SET etag = :etag, modified = :modified WHERE id = :id')
            ->execute(['etag' => $answer['etag'], 'modified' => $answer['modified'], 'id' => $id]);
        $this->unchanged($id);
    }

    private static function name(string $name): string
    {
        $name = mb_substr(FluxParser::plain($name), 0, 120);
        if ($name === '') {
            throw new FluxException('flux_error_name');
        }
        return $name;
    }

    private function transaction(callable $work): int
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
    }
}
