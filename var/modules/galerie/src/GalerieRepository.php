<?php
declare(strict_types=1);

namespace PortixModule\Galerie;

use PDO;
use Portix\Support\Slugger;
use RuntimeException;

/** Accès aux quatre tables de la galerie. */
final class GalerieRepository
{
    public const MAX_ITEMS = 300;
    public const MAX_TITLE = 150;
    public const MAX_TEXT = 2000;
    public const PER_PAGE = 24;
    public const LIBRARY_PAGE = 60;
    public const RETENTION_DAYS = 30;
    public const CHOICES = [
        'crop' => ['whole', 'square', 'portrait', 'landscape'],
        'size' => ['small', 'medium', 'large'],
        'captions' => ['below', 'zoom', 'none'],
        'sort' => ['manual', 'added', 'title'],
    ];
    private const LIVE = "status = 'published' AND deleted_at IS NULL";

    public function __construct(private readonly PDO $pdo)
    {
    }

    private function rows(string $sql, array $values = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($values);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function row(string $sql, array $values = []): ?array
    {
        return $this->rows($sql, $values)[0] ?? null;
    }

    private function run(string $sql, array $values = []): void
    {
        $this->pdo->prepare($sql)->execute($values);
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
    }

    private static function text(mixed $value, int $max): string
    {
        $value = trim(str_replace("\r\n", "\n", is_string($value) ? $value : ''));
        $value = (string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $value);
        if (mb_strlen($value) > $max) {
            throw new RuntimeException('galerie_error_too_long');
        }
        return $value;
    }

    // ---------------------------------------------------------------- Images

    public function image(int $id): ?array
    {
        return $this->row('SELECT * FROM galerie_images WHERE id = ?', [$id]);
    }

    public function addImage(array $stored, string $originalName, string $author): array
    {
        $now = self::now();
        $name = mb_substr((string) preg_replace('/[\x00-\x1F\x7F]/u', '', basename($originalName)), 0, 150);
        $this->run('INSERT INTO galerie_images (file, original_name, width, height, size_bytes, title, "text", alt, created_by, created_at, updated_at) '
            . "VALUES (?, ?, ?, ?, ?, '', '', '', ?, ?, ?)",
            [$stored['file'], $name, $stored['width'], $stored['height'], $stored['size_bytes'], $author, $now, $now]);
        return $this->image((int) $this->pdo->lastInsertId()) ?? [];
    }

    public function saveCaption(int $id, mixed $title, mixed $text, mixed $alt): void
    {
        $this->run('UPDATE galerie_images SET title = ?, "text" = ?, alt = ?, updated_at = ? WHERE id = ?',
            [self::text($title, self::MAX_TITLE), self::text($text, self::MAX_TEXT), self::text($alt, self::MAX_TITLE), self::now(), $id]);
    }

    public function replaceFile(int $id, array $stored): void
    {
        $this->run('UPDATE galerie_images SET file = ?, width = ?, height = ?, size_bytes = ?, updated_at = ? WHERE id = ?',
            [$stored['file'], $stored['width'], $stored['height'], $stored['size_bytes'], self::now(), $id]);
    }

    /** Albums (non supprimés) qui emploient une image. */
    public function imageAlbums(int $imageId): array
    {
        return $this->rows('SELECT a.id, a.title, a.created_by FROM galerie_items i JOIN galerie_albums a ON a.id = i.album_id '
            . 'WHERE i.image_id = ? AND a.deleted_at IS NULL ORDER BY a.title', [$imageId]);
    }

    public function deleteImage(int $id): void
    {
        $this->run('UPDATE galerie_images SET deleted_at = ? WHERE id = ?', [self::now(), $id]);
    }

    public function restoreImage(int $id): void
    {
        $this->run('UPDATE galerie_images SET deleted_at = NULL WHERE id = ?', [$id]);
    }

    /** @return array{images:list<array>,total:int,page:int,pages:int} */
    public function library(string $search = '', string $filter = '', int $page = 1, bool $deleted = false): array
    {
        $where = $deleted ? 'i.deleted_at IS NOT NULL' : 'i.deleted_at IS NULL';
        $values = [];
        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $where .= " AND (i.title LIKE ? ESCAPE '\\' OR i.\"text\" LIKE ? ESCAPE '\\' OR i.original_name LIKE ? ESCAPE '\\')";
            array_push($values, $like, $like, $like);
        }
        if ($filter === 'none') {
            $where .= ' AND NOT EXISTS (SELECT 1 FROM galerie_items t JOIN galerie_albums a ON a.id = t.album_id WHERE t.image_id = i.id AND a.deleted_at IS NULL)';
        } elseif (ctype_digit($filter)) {
            $where .= ' AND EXISTS (SELECT 1 FROM galerie_items t WHERE t.image_id = i.id AND t.album_id = ?)';
            $values[] = (int) $filter;
        }
        $total = (int) ($this->row("SELECT COUNT(*) AS n FROM galerie_images i WHERE $where", $values)['n'] ?? 0);
        $pages = max(1, (int) ceil($total / self::LIBRARY_PAGE));
        $page = max(1, min($pages, $page));
        $images = $this->rows("SELECT i.* FROM galerie_images i WHERE $where ORDER BY i.created_at DESC, i.id DESC LIMIT "
            . self::LIBRARY_PAGE . ' OFFSET ' . (($page - 1) * self::LIBRARY_PAGE), $values);
        return ['images' => $images, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public function knownFiles(): array
    {
        return array_flip(array_column($this->rows('SELECT file FROM galerie_images'), 'file'));
    }

    // ---------------------------------------------------------------- Albums

    public function album(int $id): ?array
    {
        return $this->row('SELECT * FROM galerie_albums WHERE id = ?', [$id]);
    }

    public function publishedBySlug(string $slug): ?array
    {
        return $this->row('SELECT * FROM galerie_albums WHERE slug = ? AND ' . self::LIVE, [$slug]);
    }

    /** Ordre choisi par l'administrateur, puis du plus récent au plus ancien. */
    private const ORDER = 'ORDER BY position, COALESCE(published_at, created_at) DESC, id DESC';

    public function albums(bool $deleted = false): array
    {
        return $this->rows('SELECT a.*, (SELECT COUNT(*) FROM galerie_items t JOIN galerie_images i ON i.id = t.image_id '
            . 'WHERE t.album_id = a.id AND i.deleted_at IS NULL) AS count FROM galerie_albums a WHERE '
            . ($deleted ? 'deleted_at IS NOT NULL ORDER BY deleted_at DESC' : 'deleted_at IS NULL ' . self::ORDER));
    }

    public function published(bool $inGalleryOnly = true): array
    {
        return $this->rows('SELECT * FROM galerie_albums WHERE ' . self::LIVE . ($inGalleryOnly ? ' AND in_gallery = 1' : '') . ' ' . self::ORDER);
    }

    public function latest(int $limit): array
    {
        return $this->rows('SELECT * FROM galerie_albums WHERE ' . self::LIVE . ' AND in_gallery = 1 ORDER BY published_at DESC, id DESC LIMIT ' . max(0, $limit));
    }

    /**
     * Images d'un album dans l'ordre choisi ; « title » et « text » sont la légende qui s'applique.
     *
     * @return list<array>
     */
    public function items(array $album): array
    {
        $order = match ((string) $album['sort']) {
            'added' => 'i.created_at DESC, i.id DESC',
            'title' => 'COALESCE(t.title, i.title) COLLATE NOCASE, t.position',
            default => 't.position, t.id',
        };
        $rows = $this->rows('SELECT i.*, t.image_id, t.focus_x, t.focus_y, t.title AS own_title, t."text" AS own_text '
            . 'FROM galerie_items t JOIN galerie_images i ON i.id = t.image_id WHERE t.album_id = ? AND i.deleted_at IS NULL '
            . 'ORDER BY ' . $order, [(int) $album['id']]);
        return array_map(static function (array $row): array {
            $row['library_title'] = (string) $row['title'];
            $row['library_text'] = (string) $row['text'];
            $row['own'] = $row['own_title'] !== null || $row['own_text'] !== null;
            if ($row['own']) {
                $row['title'] = (string) $row['own_title'];
                $row['text'] = (string) $row['own_text'];
            }
            return $row;
        }, $rows);
    }

    public function freeSlug(string $title, int $exceptId = 0): string
    {
        $base = Slugger::editorial($title, 'album', null);
        if ($base === 'preview' || preg_match('/^page-\d+$/D', $base) === 1) {
            $base = 'album-' . $base;
        }
        for ($slug = $base, $n = 2; $this->row('SELECT 1 FROM galerie_albums WHERE slug = ? AND id <> ?', [$slug, $exceptId]) !== null; $n++) {
            $slug = $base . '-' . $n;
        }
        return $slug;
    }

    /**
     * Contrôle l'envoi de l'éditeur : champs connus seulement, réglages dans une liste fermée,
     * images vérifiées en base.
     *
     * @return array{data:array<string,mixed>,items:list<array<string,mixed>>}
     */
    public function validate(array $post, bool $publish): array
    {
        $data = [
            'title' => self::text($post['title'] ?? '', self::MAX_TITLE),
            'intro' => self::text($post['intro'] ?? '', self::MAX_TEXT),
            'day' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) (is_string($post['day'] ?? null) ? $post['day'] : '')) === 1 ? $post['day'] : '',
        ];
        foreach (self::CHOICES as $key => $choices) {
            $value = $post[$key] ?? '';
            $data[$key] = in_array($value, $choices, true) ? $value : ['crop' => 'square', 'size' => 'medium', 'captions' => 'zoom', 'sort' => 'manual'][$key];
        }
        foreach (['in_gallery', 'people', 'hidden'] as $key) {
            $data[$key] = empty($post[$key]) ? 0 : 1;
        }
        $submitted = is_array($post['items'] ?? null) ? $post['items'] : [];
        if (count($submitted) > self::MAX_ITEMS) {
            throw new RuntimeException('galerie_error_too_many');
        }
        $items = [];
        $exists = $this->pdo->prepare('SELECT 1 FROM galerie_images WHERE id = ? AND deleted_at IS NULL');
        foreach ($submitted as $item) {
            $id = is_array($item) ? (int) ($item['image_id'] ?? 0) : 0;
            $exists->execute([$id]);
            if ($id < 1 || isset($items[$id]) || $exists->fetchColumn() === false) {
                continue;
            }
            $own = !empty($item['own']);
            $items[$id] = [
                'image_id' => $id,
                'focus_x' => max(0, min(100, (int) ($item['focus_x'] ?? 50))),
                'focus_y' => max(0, min(100, (int) ($item['focus_y'] ?? 50))),
                'title' => $own ? self::text($item['title'] ?? '', self::MAX_TITLE) : null,
                'text' => $own ? self::text($item['text'] ?? '', self::MAX_TEXT) : null,
            ];
        }
        $cover = (int) ($post['cover_id'] ?? 0);
        $data['cover_id'] = isset($items[$cover]) ? $cover : null;
        if ($data['title'] === '') {
            throw new RuntimeException('galerie_error_title');
        }
        if ($publish && $items === []) {
            throw new RuntimeException('galerie_error_no_image');
        }
        return ['data' => $data, 'items' => array_values($items)];
    }

    public function save(?int $id, array $data, array $items, string $status, string $expected, string $author): int
    {
        $now = self::now();
        $this->pdo->beginTransaction();
        try {
            $existing = $id === null ? null : $this->album($id);
            if ($id !== null && ($existing === null || (string) $existing['updated_at'] !== $expected)) {
                throw new RuntimeException($existing === null ? 'galerie_error_missing' : 'galerie_error_conflict');
            }
            $slug = $existing !== null && $existing['published_at'] !== null ? (string) $existing['slug'] : $this->freeSlug($data['title'], $id ?? 0);
            $publishedAt = $existing['published_at'] ?? null;
            if ($status === 'published' && $publishedAt === null) {
                $publishedAt = $now;
            }
            $record = $data + ['slug' => $slug, 'status' => $status, 'updated_at' => $now, 'published_at' => $publishedAt];
            if ($id === null) {
                $record += ['created_by' => $author, 'created_at' => $now];
                $this->run('INSERT INTO galerie_albums (' . implode(', ', array_keys($record)) . ') VALUES ('
                    . implode(', ', array_fill(0, count($record), '?')) . ')', array_values($record));
                $id = (int) $this->pdo->lastInsertId();
            } else {
                $this->run('UPDATE galerie_albums SET ' . implode(' = ?, ', array_keys($record)) . ' = ? WHERE id = ?',
                    [...array_values($record), $id]);
            }
            $this->run('DELETE FROM galerie_items WHERE album_id = ?', [$id]);
            foreach ($items as $position => $item) {
                $this->run('INSERT INTO galerie_items (album_id, image_id, position, focus_x, focus_y, title, "text") VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$id, $item['image_id'], $position, $item['focus_x'], $item['focus_y'], $item['title'], $item['text']]);
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        return $id;
    }

    public function reorder(array $ids): void
    {
        foreach (array_values($ids) as $position => $id) {
            $this->run('UPDATE galerie_albums SET position = ? WHERE id = ?', [$position + 1, (int) $id]);
        }
    }

    public function deleteAlbum(int $id): void
    {
        $this->run('UPDATE galerie_albums SET deleted_at = ? WHERE id = ?', [self::now(), $id]);
    }

    public function restoreAlbum(int $id): void
    {
        $this->run('UPDATE galerie_albums SET deleted_at = NULL WHERE id = ?', [$id]);
    }

    /** Efface pour de bon ce qui est supprimé depuis plus de 30 jours. */
    public function purge(GalerieFiles $files): void
    {
        $limit = gmdate('Y-m-d H:i:s', time() - self::RETENTION_DAYS * 86400);
        foreach ($this->rows('SELECT id FROM galerie_albums WHERE deleted_at IS NOT NULL AND deleted_at < ?', [$limit]) as $album) {
            $this->run('DELETE FROM galerie_items WHERE album_id = ?', [$album['id']]);
            $this->run('DELETE FROM galerie_pages WHERE album_id = ?', [$album['id']]);
            $this->run('DELETE FROM galerie_albums WHERE id = ?', [$album['id']]);
        }
        foreach ($this->rows('SELECT id, file FROM galerie_images WHERE deleted_at IS NOT NULL AND deleted_at < ?', [$limit]) as $image) {
            $this->run('DELETE FROM galerie_items WHERE image_id = ?', [$image['id']]);
            $this->run('UPDATE galerie_albums SET cover_id = NULL WHERE cover_id = ?', [$image['id']]);
            $this->run('DELETE FROM galerie_images WHERE id = ?', [$image['id']]);
            $files->delete((string) $image['file']);
        }
    }

    // ---------------------------------------------------------------- Albums sous une page

    /** @return list<int> */
    public function attachedIds(int $articleId): array
    {
        return array_map('intval', array_column($this->rows('SELECT album_id FROM galerie_pages WHERE article_id = ? ORDER BY position, id', [$articleId]), 'album_id'));
    }

    public function attach(int $articleId, array $albumIds): void
    {
        $this->run('DELETE FROM galerie_pages WHERE article_id = ?', [$articleId]);
        foreach (array_values($albumIds) as $position => $albumId) {
            $this->run('INSERT INTO galerie_pages (article_id, album_id, position) VALUES (?, ?, ?)', [$articleId, (int) $albumId, $position]);
        }
    }

    public function attachedPublished(int $articleId): array
    {
        return $this->rows('SELECT a.* FROM galerie_pages p JOIN galerie_albums a ON a.id = p.album_id '
            . "WHERE p.article_id = ? AND a.status = 'published' AND a.deleted_at IS NULL ORDER BY p.position, p.id", [$articleId]);
    }

    /** Titres des pages et articles qui affichent un album. */
    public function usedOn(int $albumId): array
    {
        return array_column($this->rows('SELECT a.title FROM galerie_pages p JOIN articles a ON a.id = p.article_id WHERE p.album_id = ? ORDER BY a.title', [$albumId]), 'title');
    }
}
