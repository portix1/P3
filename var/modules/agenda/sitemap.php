<?php
declare(strict_types=1);

return static function (\PDO $pdo): array {
    $entries = [['path' => 'agenda.html', 'lastmod' => null]];
    $rows = $pdo->query("SELECT slug, updated_at FROM agenda_events WHERE status = 'published' AND deleted_at IS NULL ORDER BY slug")->fetchAll();
    foreach ($rows as $row) {
        $entries[] = ['path' => 'agenda-' . $row['slug'] . '.html', 'lastmod' => (string) ($row['updated_at'] ?? '')];
    }
    return $entries;
};
