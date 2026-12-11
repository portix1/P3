<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';
require_once dirname(__DIR__) . '/var/modules/articles/src/ArticleRepository.php';

use PortixModule\Articles\ArticleRepository;

/**
 * Accueil « Que voulez-vous faire ? » (P3 1.4.3, lot 2) : brouillons et articles renvoyés
 * d'un rédacteur, gabarit de l'accueil et de Santé du site.
 */
function homeCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('ÉCHEC - ' . $message);
    }
}

$root = dirname(__DIR__);
$status = 1;
try {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE articles (id INTEGER PRIMARY KEY, title TEXT, status TEXT, created_by TEXT, review_note TEXT, updated_at TEXT)");
    $rows = [
        [1, 'Ancien brouillon', 'draft', 'lea', null, '2026-12-01 10:00:00'],
        [2, 'Brouillon récent', 'draft', 'lea', '', '2026-12-10 10:00:00'],
        [3, 'Renvoyé', 'draft', 'lea', 'Ajoutez une photo.', '2026-11-20 10:00:00'],
        [4, 'Publié', 'published', 'lea', null, '2026-12-09 10:00:00'],
        [5, 'En relecture', 'pending', 'lea', null, '2026-12-09 10:00:00'],
        [6, 'Brouillon d’un autre', 'draft', 'sam', 'Note', '2026-12-10 11:00:00'],
    ];
    $insert = $pdo->prepare('INSERT INTO articles VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($rows as $row) {
        $insert->execute($row);
    }
    $repository = new ArticleRepository($pdo);
    $drafts = $repository->draftsBy('lea', 5);
    homeCheck(array_column($drafts, 'id') === [3, 2, 1], 'brouillons de la personne : renvoyé d’abord, puis du plus récent au plus ancien');
    homeCheck($drafts[0]['review_note'] === 'Ajoutez une photo.' && $drafts[2]['review_note'] === '', 'note de relecture transmise (vide si absente)');
    homeCheck(count($repository->draftsBy('lea', 2)) === 2, 'limite respectée');
    homeCheck($repository->countReturnedTo('lea') === 1 && $repository->countReturnedTo('sam') === 1 && $repository->countReturnedTo('zoe') === 0, 'articles renvoyés comptés par personne');

    $dashboard = (string) file_get_contents($root . '/var/admin/templates/dashboard.tpl');
    $engine = (string) file_get_contents($root . '/includes/engine.php');
    foreach (['home_question', 'home_tasks', 'home_extra_tasks', 'home_todo_visible', 'dashboard_review_visible', 'home_status_items', 'is-{{ item.state }}', 'home_fix_visible', 'home_drafts', '<details class="home-more-tasks">'] as $needle) {
        homeCheck(str_contains($dashboard, $needle), 'accueil : ' . $needle);
    }
    homeCheck(!str_contains($dashboard, 'portix_version') && !str_contains($dashboard, 'admin_public_theme'), 'les cartes techniques détaillées restent dans Santé du site');
    homeCheck(str_contains($dashboard, 'home_status_visible') && str_contains($dashboard, 'href="Admin-diagnostics.html"'), 'bande « État du site » de l’accueil, avec lien vers Santé du site');
    homeCheck(str_contains($engine, "['ok', ") && str_contains($engine, "['unknown', ") && str_contains($engine, "['update', "), 'trois états : à jour, mise à jour, vérification impossible');
    $health = (string) file_get_contents($root . '/var/admin/templates/diagnostics.tpl');
    homeCheck(str_contains($health, 'portix_version') && str_contains($health, 'admin_public_theme') && str_contains($health, 'admin_module_updates'), 'état technique dans Santé du site');
    homeCheck(substr_count($engine, '$p3SiteStatus()') === 2, 'état du site préparé pour l’accueil et pour Santé du site');
    foreach (['fr', 'en'] as $language) {
        $messages = (static function (string $file): array { $_LANG = []; require $file; return $_LANG; })($root . '/var/lang/' . $language . '.php');
        foreach (['home_question', 'home_more_tasks', 'home_todo', 'home_status', 'home_status_ok', 'home_status_update_one', 'home_status_update_many', 'home_status_core_update', 'home_todo_update_check_failed', 'home_todo_fix_one', 'home_todo_fix_many', 'home_my_drafts', 'ui_admin_home', 'health_status_heading'] as $key) {
            homeCheck(trim((string) ($messages[$key] ?? '')) !== '', "texte $key ($language)");
        }
        homeCheck($messages['ui_dashboard'] !== $messages['ui_admin_home'], 'le lien public des thèmes garde son libellé (' . $language . ')');
    }
    echo "Accueil « Que voulez-vous faire ? » : brouillons, renvois, gabarits et Santé du site OK\n";
    $status = 0;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
}
exit($status);
