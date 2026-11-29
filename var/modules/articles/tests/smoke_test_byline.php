<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__, 4) . '/bootstrap/autoload.php';
require dirname(__DIR__) . '/src/ArticleRepository.php';
require dirname(__DIR__) . '/src/ArticleByline.php';

use PortixModule\Articles\ArticleByline as Byline;

$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$all = ['show_author' => true, 'show_published' => true, 'show_updated' => true];

// Author: the article field first, then the fallback (default SEO author or site name).
$line = Byline::build(['author_name' => 'Marc', 'published_at' => '2026-10-12 08:00:00'], $all, 'Univers Guitare', 'fr');
$check($line['author'] === 'Marc' && $line['published'] === '12 octobre 2026' && $line['published_iso'] === '2026-10-12', 'Auteur et date de publication');
$check(Byline::build(['author_name' => '  ', 'published_at' => '2026-10-12'], $all, 'Univers Guitare', 'fr')['author'] === 'Univers Guitare',
    'Auteur de repli');
$check(Byline::format('2026-11-01', 'fr') === '1er novembre 2026' && Byline::format('2026-11-01', 'en') === 'November 1, 2026', 'Format des dates');

// Update date: only a signalled update after the publication day.
$check(Byline::build(['published_at' => '2026-10-12', 'content_updated_at' => null], $all, '', 'fr')['updated'] === '', 'Sans mise à jour signalée');
$check(Byline::build(['published_at' => '2026-10-12 08:00:00', 'content_updated_at' => '2026-10-12 18:00:00'], $all, '', 'fr')['updated'] === '',
    'Mise à jour le jour même ignorée');
$updated = Byline::build(['published_at' => '2026-10-12', 'content_updated_at' => '2026-11-03 10:00:00'], $all, '', 'fr');
$check($updated['updated'] === '3 novembre 2026' && $updated['updated_iso'] === '2026-11-03', 'Mise à jour affichée');
$check(Byline::modifiedForReaders(['published_at' => '2026-10-12 08:00:00', 'content_updated_at' => null]) === '2026-10-12 08:00:00'
    && Byline::modifiedForReaders(['published_at' => '2026-10-12', 'content_updated_at' => '2026-11-03 10:00:00']) === '2026-11-03 10:00:00',
    'Date de modification transmise aux moteurs');

// Settings hide each part independently; nothing visible means no line at all.
$none = ['show_author' => false, 'show_published' => false, 'show_updated' => false];
$hidden = Byline::build(['author_name' => 'Marc', 'published_at' => '2026-10-12', 'content_updated_at' => '2026-11-03'], $none, 'Site', 'fr');
$check($hidden['visible'] === '0' && $hidden['author'] === '' && $hidden['published'] === '' && $hidden['updated'] === '', 'Tout masqué');
$onlyDates = Byline::build(['author_name' => 'Marc', 'published_at' => '2026-10-12'], ['show_author' => false] + $all, 'Site', 'fr');
$check($onlyDates['visible'] === '1' && $onlyDates['author'] === '' && $onlyDates['published'] !== '', 'Auteur masqué seul');

// Repository: settings default to visible, persist, and the signalled update is stored apart.
$database = new \Portix\Infrastructure\Database(':memory:');
(new \Portix\Module\ModuleSchemaInstaller($database))->install('articles', dirname(__DIR__) . '/database');
$repository = new \PortixModule\Articles\ArticleRepository($database->connection());
$check($repository->displaySettings() === $all, 'Réglages par défaut');
$repository->saveDisplaySettings(false, true, false);
$check($repository->displaySettings() === ['show_author' => false, 'show_published' => true, 'show_updated' => false], 'Réglages enregistrés');
$id = $repository->createArticle(null, 'Essai', 'essai', '<p>Texte</p>', 'published', 'redac', '2026-10-12 08:00:00', '2026-10-12 08:00:00');
$check(($repository->find($id)['content_updated_at'] ?? null) === null, 'Pas de date de mise à jour à la création');
$repository->markContentUpdated($id, '2026-11-03 10:00:00');
$row = $repository->find($id);
$check($row['content_updated_at'] === '2026-11-03 10:00:00' && $row['updated_at'] === '2026-10-12 08:00:00', 'Mise à jour signalée distincte de la date technique');

echo "Articles : auteur, dates de publication et de mise à jour, réglages d'affichage vérifiés.\n";
