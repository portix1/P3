<?php
declare(strict_types=1);

// Pages proposées dans le sélecteur de menu et les liens (contrat d'extension 1.5).
return static function (\PDO $pdo, \Portix\Support\Translator $translator): array {
    $pages = [];
    foreach ($pdo->query("SELECT title, slug FROM galerie_albums WHERE status = 'published' AND deleted_at IS NULL ORDER BY title")->fetchAll() as $row) {
        $pages[] = ['title' => (string) $row['title'], 'url' => 'galerie-' . $row['slug'] . '.html'];
    }
    return ['label' => $translator->text('galerie_albums'), 'pages' => $pages];
};
