<?php
declare(strict_types=1);

require_once __DIR__ . '/src/SearchRepository.php';

use PortixModule\Search\SearchRepository;

PortixSecurity::requireRole($user, 'admin');

$searchSources = [];
if (class_exists(\Portix\Module\SearchSources::class)) {
    $searchSources = \Portix\Module\SearchSources::load(dirname(__DIR__, 3), $modules ?? [], $database->connection(),
        basename((string) ($CONFIG['lang'] ?? 'fr')), $_LANG ?? []);
}
$repository = new SearchRepository(
    $database->connection(),
    __DIR__ . '/data/search.sqlite',
    null,
    $searchSources
);
$message = '';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST'
        && (string) ($_POST['search_action'] ?? '') === 'reindex') {
        PortixSecurity::requirePostWithCsrf();
        $sync = $repository->sync(true);
        $message = sprintf(
            $translator->text('search_admin_reindexed', 'Index reconstruit : %d contenus.'),
            (int) $sync['articles'] + (int) $sync['news'] + ($sync['mode'] === 'fts5' ? max(0, (int) $sync['indexed'] - (int) $sync['articles'] - (int) $sync['news']) : 0)
        );
    } else {
        $repository->sync();
    }
    $stats = $repository->stats();
    if ($repository->indexFailure() !== null) {
        $message = $translator->text('search_index_' . $repository->indexFailure(), 'Index indisponible. Recherche en mode compatibilité.');
    }
} catch (Throwable $error) {
    error_log('Search admin: ' . $error->getMessage());
    $stats = [
        'mode' => 'error',
        'indexed' => 0,
        'articles' => 0,
        'news' => 0,
        'last_sync' => '',
    ];
    $message = $translator->text('search_admin_error', 'Impossible de préparer l’index de recherche.');
}

$defaults = [
    'search_admin_eyebrow' => 'Recherche publique',
    'search_admin_title' => 'Moteur de recherche',
    'search_admin_help' => 'La recherche indexe les articles, les actualités et les événements publiés. L’index se resynchronise automatiquement lorsque les contenus changent.',
    'search_admin_mode_label' => 'Moteur',
    'search_admin_mode_fts5' => 'Recherche rapide',
    'search_admin_mode_fallback' => 'Recherche simple (mode compatibilité)',
    'search_admin_mode_error' => 'Indisponible',
    'search_admin_indexed_label' => 'Contenus indexés',
    'search_admin_articles_label' => 'Articles publiés',
    'search_admin_news_label' => 'Actualités publiées',
    'search_admin_last_sync_label' => 'Dernière synchronisation',
    'search_admin_never' => 'Jamais',
    'search_admin_reindex' => 'Réindexer maintenant',
    'search_admin_reindexed' => 'Index reconstruit : %d contenus.',
    'search_admin_error' => 'Impossible de préparer l’index de recherche.',
];
foreach ($defaults as $key => $fallback) {
    $template->set($key, $translator->text($key, $fallback));
}

$modeKey = 'search_admin_mode_' . $stats['mode'];
$template->set(
    'search_admin_mode',
    $translator->text($modeKey, ucfirst((string) $stats['mode']))
);
$template->set('search_admin_indexed', (string) $stats['indexed']);
$template->set('search_admin_articles', (string) $stats['articles']);
$template->set('search_admin_news', (string) $stats['news']);
$template->set(
    'search_admin_last_sync',
    $stats['last_sync'] !== ''
        ? \Portix\Support\HumanDate::format((string) $stats['last_sync'], $translator)
        : $translator->text('search_admin_never', 'Jamais')
);
$template->set('search_admin_message', $message);
$template->setSlot('main', __DIR__ . '/templates/admin.tpl');
