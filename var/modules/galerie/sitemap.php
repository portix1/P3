<?php
declare(strict_types=1);

return static function (\PDO $pdo): array {
    $entries = [['path' => 'galerie.html', 'lastmod' => null]];
    $rows = $pdo->query("SELECT slug, updated_at FROM galerie_albums WHERE status = 'published' AND deleted_at IS NULL AND hidden = 0 ORDER BY slug")->fetchAll();
    foreach ($rows as $row) {
        $entries[] = ['path' => 'galerie-' . $row['slug'] . '.html', 'lastmod' => (string) ($row['updated_at'] ?? '')];
    }
    return $entries;
};
