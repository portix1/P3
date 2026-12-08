<?php
declare(strict_types=1);

// Lecture et écriture du menu et de l'affichage des articles pour l'assistant de configuration
// (contrat d'extension 1.2, attribut store du panneau) : mêmes règles que la page du module.
require_once __DIR__ . '/ArticleRepository.php';

use PortixModule\Articles\ArticleRepository;

return [
    'read' => static function (PDO $pdo, string $root): array {
        $repository = new ArticleRepository($pdo);
        return $repository->menuSettings() + $repository->displaySettings();
    },
    'write' => static function (PDO $pdo, string $root, array $values): void {
        $repository = new ArticleRepository($pdo);
        $menu = $repository->menuSettings();
        $display = $repository->displaySettings();
        $flag = static fn (string $key, bool $current): bool => array_key_exists($key, $values) ? (bool) $values[$key] : $current;
        if (array_intersect(['header_enabled', 'show_articles', 'navigation_mode'], array_keys($values)) !== []) {
            $repository->saveMenuSettings($flag('header_enabled', (bool) $menu['header_enabled']), $flag('show_articles', (bool) $menu['show_articles']),
                (string) ($values['navigation_mode'] ?? $menu['navigation_mode']));
        }
        if (array_intersect(['show_author', 'show_published', 'show_updated'], array_keys($values)) !== []) {
            $repository->saveDisplaySettings($flag('show_author', (bool) $display['show_author']), $flag('show_published', (bool) $display['show_published']),
                $flag('show_updated', (bool) $display['show_updated']));
        }
    },
];
