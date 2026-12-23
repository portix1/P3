<?php
declare(strict_types=1);

namespace Portix\Repository;

use PDO;
use Portix\Module\ArticleTrashParticipant;
use RuntimeException;

final class ContentSafetyRepository
{
    public const TRASH_TYPES = ['article', 'news', 'article_category', 'article_series'];

    /** @var list<ArticleTrashParticipant> */
    private array $participants = [];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Modules qui gardent des données rattachées à un article (produits affiliés, par exemple).
     *
     * @param list<mixed> $participants
     */
    public function usingParticipants(array $participants): self
    {
        $this->participants = array_values(array_filter(
            $participants,
            static fn (mixed $p): bool => $p instanceof ArticleTrashParticipant
        ));
        return $this;
    }

    /** @return array{trash_retention_days:int,trash_never_auto:bool,revision_limit:int,last_trash_purge_day:string} */
    public function settings(): array
    {
        $raw = \PortixSettings::read('content_safety', [
            'trash_retention_days' => 30,
            'trash_never_auto' => false,
            'revision_limit' => 20,
            'last_trash_purge_day' => '',
        ]);
        return [
            'trash_retention_days' => max(1, min(90, (int) ($raw['trash_retention_days'] ?? 30))),
            'trash_never_auto' => !empty($raw['trash_never_auto']),
            'revision_limit' => max(1, min(100, (int) ($raw['revision_limit'] ?? 20))),
            'last_trash_purge_day' => (string) ($raw['last_trash_purge_day'] ?? ''),
        ];
    }

    /** @param array<string,mixed> $settings */
    public function saveSettings(array $settings): void
    {
        \PortixSettings::write('content_safety', [
            'trash_retention_days' => max(1, min(90, (int) ($settings['trash_retention_days'] ?? 30))),
            'trash_never_auto' => !empty($settings['trash_never_auto']),
            'revision_limit' => max(1, min(100, (int) ($settings['revision_limit'] ?? 20))),
            'last_trash_purge_day' => (string) ($settings['last_trash_purge_day'] ?? ''),
        ]);
    }

    /** @param array<string,mixed> $snapshot */
    public function captureRevision(string $type, int $contentId, array $snapshot, string $actor): void
    {
        $this->assertRevisionType($type);
        $json = $this->encode($snapshot);
        $statement = $this->pdo->prepare(
            'INSERT INTO content_revisions (content_type, content_id, title, snapshot_json, created_by, created_at) '
            . 'VALUES (:type, :content_id, :title, :snapshot, :actor, :created_at)'
        );
        $statement->execute([
            'type' => $type,
            'content_id' => $contentId,
            'title' => (string) ($snapshot['title'] ?? ''),
            'snapshot' => $json,
            'actor' => $actor,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->pruneRevisions($type, $contentId, $this->settings()['revision_limit']);
    }

    /**
     * Met un contenu à la corbeille : copie complète, données rattachées, versions mises de côté et
     * suppression réelle, dans une seule transaction.
     *
     * @param callable():void $delete suppression réelle du contenu
     * @return int numéro de l'entrée de corbeille
     */
    public function trashContent(string $type, int $id, string $actor, callable $delete): int
    {
        $this->assertTrashType($type);
        return $this->transaction(function () use ($type, $id, $actor, $delete): int {
            $snapshot = $this->fullSnapshot($type, $id);
            $title = (string) ($snapshot['title'] ?? $snapshot['name'] ?? '');
            $trashId = $this->moveToTrash($type, $id, $title, $snapshot, $actor);
            if ($type === 'article' || $type === 'news') {
                $aside = $this->pdo->prepare('UPDATE content_revisions SET content_type = :aside WHERE content_type = :type AND content_id = :id');
                $aside->execute(['aside' => $type . '@' . $trashId, 'type' => $type, 'id' => $id]);
            }
            if ($type === 'article') {
                foreach ($this->participants as $participant) {
                    $participant->forget($id);
                }
            }
            $delete();
            return $trashId;
        });
    }

    /** @param array<string,mixed> $snapshot */
    public function moveToTrash(string $type, int $originalId, string $title, array $snapshot, string $actor): int
    {
        $this->assertTrashType($type);
        $statement = $this->pdo->prepare(
            'INSERT INTO content_trash (content_type, original_id, title, snapshot_json, deleted_by, deleted_at) '
            . 'VALUES (:type, :original_id, :title, :snapshot, :actor, :deleted_at)'
        );
        $statement->execute([
            'type' => $type,
            'original_id' => $originalId,
            'title' => $title,
            'snapshot' => $this->encode($snapshot),
            'actor' => $actor,
            'deleted_at' => gmdate('Y-m-d H:i:s'),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string,mixed> */
    private function fullSnapshot(string $type, int $id): array
    {
        if ($type === 'article_category') {
            return $this->categorySnapshot($id);
        }
        $table = ['article' => 'articles', 'news' => 'news', 'article_series' => 'article_series'][$type];
        $row = $this->row($table, $id);
        if ($row === null) {
            throw new RuntimeException('safety_content_not_found');
        }
        if ($type === 'news') {
            $row['is_pinned'] = $this->tableExists('news_pins')
                && $this->fetchValue('SELECT 1 FROM news_pins WHERE news_id = :id', $id) !== null ? 1 : 0;
        } elseif ($type === 'article_series') {
            $row['_parts'] = $this->column('SELECT article_id FROM article_series_parts WHERE series_id = :id ORDER BY position, id', $id);
        } else {
            if ($this->tableExists('article_series_parts')) {
                $part = $this->pdo->prepare('SELECT series_id, position FROM article_series_parts WHERE article_id = :id');
                $part->execute(['id' => $id]);
                $series = $part->fetch();
                if (is_array($series)) {
                    $row['_series'] = ['id' => (int) $series['series_id'], 'position' => (int) $series['position']];
                }
            }
            if ($this->tableExists('article_relations')) {
                $row['_related'] = $this->column('SELECT target_id FROM article_relations WHERE article_id = :id ORDER BY position, id', $id);
                $from = $this->pdo->prepare('SELECT article_id, position FROM article_relations WHERE target_id = :id ORDER BY id');
                $from->execute(['id' => $id]);
                $row['_related_from'] = array_map(static fn (array $r): array => ['id' => (int) $r['article_id'], 'position' => (int) $r['position']], $from->fetchAll());
            }
            if ($this->tableExists('article_reading_options')) {
                $toc = $this->fetchValue('SELECT toc_enabled FROM article_reading_options WHERE article_id = :id', $id);
                if ($toc !== null) {
                    $row['_reading'] = ['toc_enabled' => (int) $toc];
                }
            }
            foreach ($this->participants as $participant) {
                $row['_participants'][get_class($participant)] = $participant->snapshot($id);
            }
        }
        return $row;
    }

    /** @return list<array<string,mixed>> */
    public function trash(): array
    {
        return $this->pdo->query('SELECT * FROM content_trash ORDER BY id DESC')->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function trashEntry(int $trashId): ?array
    {
        return $this->row('content_trash', $trashId);
    }

    /** @return array<string,mixed> */
    public function snapshotOf(array $entry): array
    {
        return $this->decode((string) $entry['snapshot_json']);
    }

    /** @return list<array<string,mixed>> */
    public function revisions(int $limit = 200): array
    {
        $statement = $this->pdo->prepare(
            "SELECT * FROM content_revisions WHERE content_type NOT LIKE '%@%' ORDER BY id DESC LIMIT :limit"
        );
        $statement->bindValue(':limit', max(1, min(1000, $limit)), PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll();
    }

    /** @return list<array<string,mixed>> versions précédentes d'un contenu, la plus récente d'abord */
    public function revisionsFor(string $type, int $contentId): array
    {
        $this->assertRevisionType($type);
        $statement = $this->pdo->prepare('SELECT * FROM content_revisions WHERE content_type = :type AND content_id = :id ORDER BY id DESC');
        $statement->execute(['type' => $type, 'id' => $contentId]);
        return $statement->fetchAll();
    }

    /** @return array<string,mixed>|null une version, seulement si elle appartient au contenu demandé */
    public function revisionOf(string $type, int $contentId, int $revisionId): ?array
    {
        $this->assertRevisionType($type);
        $statement = $this->pdo->prepare('SELECT * FROM content_revisions WHERE id = :rev AND content_type = :type AND content_id = :id');
        $statement->execute(['rev' => $revisionId, 'type' => $type, 'id' => $contentId]);
        $row = $statement->fetch();
        if (!is_array($row)) {
            return null;
        }
        $row['snapshot'] = $this->decode((string) $row['snapshot_json']);
        return $row;
    }

    public function purgeTrashIfDue(): int
    {
        $settings = $this->settings();
        $today = gmdate('Y-m-d');
        if ($settings['trash_never_auto'] || $settings['last_trash_purge_day'] === $today) {
            return 0;
        }
        $deleted = $this->purgeTrash($settings['trash_retention_days']);
        $settings['last_trash_purge_day'] = $today;
        $this->saveSettings($settings);
        return $deleted;
    }

    public function purgeTrash(int $days): int
    {
        $cutoff = gmdate('Y-m-d H:i:s', strtotime('-' . max(1, min(90, $days)) . ' days'));
        $statement = $this->pdo->prepare('SELECT id, content_type FROM content_trash WHERE deleted_at < :cutoff');
        $statement->execute(['cutoff' => $cutoff]);
        $rows = $statement->fetchAll();
        foreach ($rows as $row) {
            $this->erase($row);
        }
        return count($rows);
    }

    public function deleteTrashPermanently(int $trashId): void
    {
        $row = $this->trashEntry($trashId);
        if ($row !== null) {
            $this->erase($row);
        }
    }

    /** Efface les entrées présentes au moment du geste, pas celles ajoutées ensuite. */
    public function emptyTrash(int $maxId): int
    {
        $statement = $this->pdo->prepare('SELECT id, content_type FROM content_trash WHERE id <= :max');
        $statement->execute(['max' => $maxId]);
        $rows = $statement->fetchAll();
        foreach ($rows as $row) {
            $this->erase($row);
        }
        return count($rows);
    }

    /** @param array<string,mixed> $entry */
    private function erase(array $entry): void
    {
        $this->transaction(function () use ($entry): void {
            $versions = $this->pdo->prepare('DELETE FROM content_revisions WHERE content_type = :aside');
            $versions->execute(['aside' => $entry['content_type'] . '@' . (int) $entry['id']]);
            $delete = $this->pdo->prepare('DELETE FROM content_trash WHERE id = :id');
            $delete->execute(['id' => (int) $entry['id']]);
        });
    }

    /**
     * Récupère un contenu. Il revient dans son état d'avant, ou en brouillon si la personne ne peut pas
     * publier. Si son numéro ou son adresse est pris, il en reçoit un autre.
     *
     * @return array{type:string,id:int,title:string,status:string,slug:string,slugChanged:bool}
     */
    public function restoreTrash(int $trashId, bool $mayPublish = true): array
    {
        $row = $this->trashEntry($trashId);
        if ($row === null) {
            throw new RuntimeException('safety_trash_not_found');
        }
        $snapshot = $this->decode((string) $row['snapshot_json']);
        $type = (string) $row['content_type'];
        $this->assertTrashType($type);
        $snapshot = $this->restoredState($type, $snapshot, $mayPublish);
        $result = $this->transaction(function () use ($type, $trashId, $snapshot): array {
            [$id, $slug] = match ($type) {
                'article' => $this->restoreArticle($snapshot),
                'news' => $this->restoreNews($snapshot),
                'article_category' => $this->restoreCategory($snapshot),
                'article_series' => $this->restoreSeries($snapshot),
            };
            if ($type === 'article' || $type === 'news') {
                $back = $this->pdo->prepare('UPDATE content_revisions SET content_type = :type, content_id = :id WHERE content_type = :aside');
                $back->execute(['type' => $type, 'id' => $id, 'aside' => $type . '@' . $trashId]);
            }
            $delete = $this->pdo->prepare('DELETE FROM content_trash WHERE id = :id');
            $delete->execute(['id' => $trashId]);
            return [
                'type' => $type, 'id' => $id, 'slug' => $slug,
                'title' => (string) ($snapshot['title'] ?? $snapshot['name'] ?? ''),
                'status' => (string) ($snapshot['status'] ?? ''),
                'slugChanged' => $slug !== '' && $slug !== (string) ($snapshot['slug'] ?? ''),
            ];
        });
        if (in_array($type, ['article', 'news'], true) && $result['status'] === 'published') {
            \Portix\Seo\PublishedContentEvents::announce($result['slug'] . '.html');
        }
        return $result;
    }

    /**
     * État dans lequel le contenu reviendra.
     *
     * @param array<string,mixed> $snapshot
     * @return array<string,mixed>
     */
    public function restoredState(string $type, array $snapshot, bool $mayPublish): array
    {
        if (!in_array($type, ['article', 'news'], true)) {
            return $snapshot;
        }
        $status = (string) ($snapshot['status'] ?? 'draft');
        if ($status === 'pending' || ($status === 'published' && !$mayPublish)) {
            $snapshot['status'] = 'draft';
            $snapshot['published_at'] = null;
        }
        // 1.5.9 : pas de parution surprise. Une date passée est effacée ; une date à venir n'est gardée
        // que si la personne qui récupère peut publier.
        if (!empty($snapshot['review_requested_at'])) {
            $snapshot['review_requested_at'] = null;
        }
        $scheduled = (string) ($snapshot['publish_at'] ?? '');
        if ($scheduled !== '' && (!$mayPublish || $scheduled <= gmdate('Y-m-d H:i:s'))) {
            $snapshot['publish_at'] = null;
        }
        return $snapshot;
    }

    /**
     * Restaure le contenu d'une version précédente. Seuls le texte et les images reviennent : état,
     * adresse, catégorie, position, auteur et dates de publication restent ceux d'aujourd'hui.
     * Un article en attente de relecture repasse en brouillon, comme après une modification.
     */
    public function restoreRevision(int $revisionId, string $actor): void
    {
        $statement = $this->pdo->prepare('SELECT * FROM content_revisions WHERE id = :id');
        $statement->execute(['id' => $revisionId]);
        $revision = $statement->fetch();
        if (!is_array($revision)) {
            throw new RuntimeException('safety_revision_not_found');
        }
        $type = (string) $revision['content_type'];
        $contentId = (int) $revision['content_id'];
        $snapshot = $this->decode((string) $revision['snapshot_json']);
        $current = $this->currentSnapshot($type, $contentId);
        if ($current === null) {
            throw new RuntimeException('safety_content_not_found');
        }
        $fields = $type === 'article' ? ['title', 'summary', 'body', 'featured_image', 'share_media'] : ['title', 'intro', 'body', 'featured_image'];
        $this->transaction(function () use ($type, $contentId, $current, $snapshot, $fields, $actor): void {
            $this->captureRevision($type, $contentId, $current, $actor);
            $values = ['id' => $contentId, 'updated_at' => gmdate('Y-m-d H:i:s')];
            $set = ['updated_at = :updated_at'];
            foreach ($fields as $field) {
                if (array_key_exists($field, $snapshot)) {
                    $set[] = $field . ' = :' . $field;
                    $values[$field] = $snapshot[$field];
                }
            }
            if ($type === 'article' && ($current['status'] ?? '') === 'pending') {
                $set[] = "status = 'draft'";
            }
            $table = $type === 'article' ? 'articles' : 'news';
            $update = $this->pdo->prepare('UPDATE ' . $table . ' SET ' . implode(', ', $set) . ' WHERE id = :id');
            $update->execute($values);
        });
        if (($current['status'] ?? '') === 'published') {
            \Portix\Seo\PublishedContentEvents::announce((string) $current['slug'] . '.html');
        }
    }

    /** @return array<string,mixed>|null */
    public function currentSnapshot(string $type, int $id): ?array
    {
        $this->assertRevisionType($type);
        $table = $type === 'article' ? 'articles' : 'news';
        $statement = $this->pdo->prepare('SELECT * FROM ' . $table . ' WHERE id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed> */
    public function categorySnapshot(int $id): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM article_categories WHERE id = :id');
        $statement->execute(['id' => $id]);
        $category = $statement->fetch();
        if (!is_array($category)) {
            throw new RuntimeException('articles_category_not_found');
        }
        $articles = $this->pdo->prepare('SELECT id FROM articles WHERE category_id = :id ORDER BY id');
        $articles->execute(['id' => $id]);
        $children = $this->pdo->prepare('SELECT id FROM article_categories WHERE parent_id = :id ORDER BY id');
        $children->execute(['id' => $id]);
        $category['_article_ids'] = array_map('intval', array_column($articles->fetchAll(), 'id'));
        $category['_child_ids'] = array_map('intval', array_column($children->fetchAll(), 'id'));
        return $category;
    }

    private function pruneRevisions(string $type, int $contentId, int $limit): void
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM content_revisions WHERE content_type = :type AND content_id = :content_id '
            . 'AND id NOT IN (SELECT id FROM content_revisions WHERE content_type = :type2 '
            . 'AND content_id = :content_id2 ORDER BY id DESC LIMIT :limit)'
        );
        $statement->bindValue(':type', $type);
        $statement->bindValue(':content_id', $contentId, PDO::PARAM_INT);
        $statement->bindValue(':type2', $type);
        $statement->bindValue(':content_id2', $contentId, PDO::PARAM_INT);
        $statement->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $statement->execute();
    }

    /**
     * @param array<string,mixed> $s
     * @return array{0:int,1:string}
     */
    private function restoreArticle(array $s): array
    {
        if (($s['category_id'] ?? null) !== null && !$this->idExists('article_categories', (int) $s['category_id'])) {
            $s['category_id'] = null;
        }
        $s['slug'] = $this->freeSlug('articles', (string) $s['slug']);
        $id = $this->insertRow('articles', $s);
        $series = $s['_series'] ?? null;
        if (is_array($series) && $this->tableExists('article_series_parts') && $this->idExists('article_series', (int) $series['id'])) {
            $part = $this->pdo->prepare('INSERT OR IGNORE INTO article_series_parts (series_id, article_id, position) VALUES (?, ?, ?)');
            $part->execute([(int) $series['id'], $id, (int) $series['position']]);
        }
        if ($this->tableExists('article_relations')) {
            $relation = $this->pdo->prepare('INSERT OR IGNORE INTO article_relations (article_id, target_id, position) VALUES (?, ?, ?)');
            foreach (array_values((array) ($s['_related'] ?? [])) as $position => $target) {
                if ((int) $target !== $id && $this->idExists('articles', (int) $target)) {
                    $relation->execute([$id, (int) $target, $position]);
                }
            }
            foreach ((array) ($s['_related_from'] ?? []) as $source) {
                if ((int) $source['id'] !== $id && $this->idExists('articles', (int) $source['id'])) {
                    $relation->execute([(int) $source['id'], $id, (int) $source['position']]);
                }
            }
        }
        if (isset($s['_reading']) && $this->tableExists('article_reading_options')) {
            $toc = $this->pdo->prepare('INSERT OR REPLACE INTO article_reading_options (article_id, toc_enabled) VALUES (?, ?)');
            $toc->execute([$id, (int) ($s['_reading']['toc_enabled'] ?? 0)]);
        }
        foreach ($this->participants as $participant) {
            $data = $s['_participants'][get_class($participant)] ?? null;
            if (is_array($data)) {
                $participant->restore($id, $data);
            }
        }
        return [$id, (string) $s['slug']];
    }

    /**
     * @param array<string,mixed> $s
     * @return array{0:int,1:string}
     */
    private function restoreNews(array $s): array
    {
        $s['slug'] = $this->freeSlug('news', (string) $s['slug']);
        $id = $this->insertRow('news', $s);
        // L'épingle vit dans news_pins, effacée à la suppression ; une ancienne entrée sans la clé reste non épinglée.
        if (!empty($s['is_pinned'])) {
            (new NewsRepository($this->pdo))->setPinned($id, true);
        }
        return [$id, (string) $s['slug']];
    }

    /**
     * @param array<string,mixed> $s
     * @return array{0:int,1:string}
     */
    private function restoreCategory(array $s): array
    {
        if (($s['parent_id'] ?? null) !== null && !$this->idExists('article_categories', (int) $s['parent_id'])) {
            $s['parent_id'] = null;
        }
        $s['slug'] = $this->freeSlug('article_categories', (string) $s['slug']);
        $id = $this->insertRow('article_categories', $s);
        $attach = $this->pdo->prepare('UPDATE articles SET category_id = :category WHERE id = :id AND category_id IS NULL');
        foreach (($s['_article_ids'] ?? []) as $articleId) {
            $attach->execute(['category' => $id, 'id' => (int) $articleId]);
        }
        $child = $this->pdo->prepare('UPDATE article_categories SET parent_id = :category WHERE id = :id AND parent_id IS NULL');
        foreach (($s['_child_ids'] ?? []) as $childId) {
            if ((int) $childId !== $id) {
                $child->execute(['category' => $id, 'id' => (int) $childId]);
            }
        }
        return [$id, (string) $s['slug']];
    }

    /**
     * @param array<string,mixed> $s
     * @return array{0:int,1:string}
     */
    private function restoreSeries(array $s): array
    {
        $id = $this->insertRow('article_series', $s);
        $part = $this->pdo->prepare('INSERT OR IGNORE INTO article_series_parts (series_id, article_id, position) VALUES (?, ?, ?)');
        foreach (array_values((array) ($s['_parts'] ?? [])) as $position => $articleId) {
            // Un article disparu ou passé dans une autre série (article_id est unique) est ignoré.
            if ($this->idExists('articles', (int) $articleId)) {
                $part->execute([$id, (int) $articleId, $position]);
            }
        }
        return [$id, ''];
    }

    /**
     * Réinsère la ligne avec toutes les colonnes présentes dans la base et dans la copie ; une ancienne copie
     * sans une colonne récente laisse la valeur par défaut. Le numéro d'origine est repris s'il est libre.
     *
     * @param array<string,mixed> $s
     */
    private function insertRow(string $table, array $s): int
    {
        $columns = array_column($this->pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
        $fields = array_values(array_filter($columns, static fn (string $c): bool => array_key_exists($c, $s)));
        if (isset($s['id']) && $this->idExists($table, (int) $s['id'])) {
            $fields = array_values(array_diff($fields, ['id']));
        }
        $statement = $this->pdo->prepare('INSERT INTO ' . $table . ' (' . implode(',', $fields) . ') VALUES (:' . implode(',:', $fields) . ')');
        $statement->execute($this->pick($s, $fields));
        return in_array('id', $fields, true) ? (int) $s['id'] : (int) $this->pdo->lastInsertId();
    }

    /** Adresse d'origine, ou la suivante libre (-2, -3…). Articles et actualités partagent les mêmes adresses. */
    private function freeSlug(string $table, string $slug): string
    {
        $tables = $table === 'article_categories' ? [$table] : ['articles', 'news'];
        $candidate = $slug;
        for ($suffix = 2; ; $suffix++) {
            $taken = false;
            foreach ($tables as $name) {
                if ($this->tableExists($name)) {
                    $statement = $this->pdo->prepare('SELECT 1 FROM ' . $name . ' WHERE slug = :slug');
                    $statement->execute(['slug' => $candidate]);
                    $taken = $taken || $statement->fetchColumn() !== false;
                }
            }
            if (!$taken) {
                return $candidate;
            }
            $candidate = substr($slug, 0, 170) . '-' . $suffix;
        }
    }

    private function idExists(string $table, int $id): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM ' . $table . ' WHERE id = :id');
        $statement->execute(['id' => $id]);
        return $statement->fetchColumn() !== false;
    }

    private function tableExists(string $table): bool
    {
        $statement = $this->pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :name");
        $statement->execute(['name' => $table]);
        return $statement->fetchColumn() !== false;
    }

    /** @return array<string,mixed>|null */
    private function row(string $table, int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM ' . $table . ' WHERE id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();
        return is_array($row) ? $row : null;
    }

    private function fetchValue(string $sql, int $id): mixed
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute(['id' => $id]);
        $value = $statement->fetchColumn();
        return $value === false ? null : $value;
    }

    /** @return list<int> */
    private function column(string $sql, int $id): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute(['id' => $id]);
        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    private function transaction(callable $work): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $work();
        }
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    /** @param array<string,mixed> $source @param list<string> $keys @return array<string,mixed> */
    private function pick(array $source, array $keys): array
    {
        $out=[];
        foreach ($keys as $key) { $out[$key] = $source[$key] ?? null; }
        return $out;
    }

    /** @param array<string,mixed> $value */
    private function encode(array $value): string
    {
        $json = json_encode($value, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($json)) { throw new RuntimeException('safety_snapshot_failed'); }
        return $json;
    }

    /** @return array<string,mixed> */
    private function decode(string $json): array
    {
        $value=json_decode($json,true);
        if (!is_array($value)) { throw new RuntimeException('safety_snapshot_invalid'); }
        return $value;
    }

    private function assertRevisionType(string $type): void
    {
        if (!in_array($type,['article','news'],true)) { throw new RuntimeException('safety_invalid_type'); }
    }
    private function assertTrashType(string $type): void
    {
        if (!in_array($type,self::TRASH_TYPES,true)) { throw new RuntimeException('safety_invalid_type'); }
    }
}
