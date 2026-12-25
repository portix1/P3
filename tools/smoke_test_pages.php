<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
// Pages (P3 1.7.2) : second type de contenu d'Articles. Base antérieure, listes, flux et affichage public.
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';
require $source . '/includes/class/settings.class.php';
require __DIR__ . '/fixtures/site_copy.php';

use PortixModule\Articles\ArticleRepository;
use PortixModule\Articles\EditorialRepository;

$check = static function (bool $value, string $message): void {
    if (!$value) { throw new RuntimeException($message); }
};
$site = null;
$status = 0;
try {
    $site = p3TestSite($source, 'pages');
    require_once $source . '/var/modules/articles/src/ArticleRepository.php';
    $pdo = $site->db->connection();

    // Une base 1.7.1 : sans la colonne, avec un article déjà publié.
    $pdo->exec('ALTER TABLE articles DROP COLUMN kind');
    $pdo->exec('DELETE FROM schema_migrations WHERE version >= 28');
    $pdo->exec("INSERT INTO schema_migrations (version, applied_at) VALUES (27, '2026-12-01 00:00:00')");
    $now = gmdate('Y-m-d H:i:s');
    $pdo->prepare('INSERT INTO articles (category_id, title, slug, summary, body, status, position, created_by, published_at, created_at, updated_at) '
        . "VALUES (NULL, 'Ancien article', 'ancien-article', '', '<p>Texte ancien</p>', 'published', 1, 'admin', ?, ?, ?)")->execute([$now, $now, $now]);
    (new Portix\Infrastructure\Migrator($site->db))->migrate();
    $columns = array_column($pdo->query('PRAGMA table_info(articles)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    $check(in_array('kind', $columns, true), 'migration 28 : colonne kind ajoutée');
    $articles = new ArticleRepository($pdo);
    $old = $articles->findPublishedBySlug('ancien-article');
    $check($old !== null && !ArticleRepository::isPage($old), 'une ancienne ligne reste un article');
    $check(in_array('ancien-article', array_column($articles->published(), 'slug'), true), 'l’ancien article reste dans la liste');

    $category = $articles->createCategory('Rubrique', 'rubrique', null);
    $articleId = $articles->createArticle($category, 'Article courant', 'article-courant', '<p>Un article sur la mandoline.</p>', 'published', 'admin', $now, $now, 'Signature');
    $pageId = $articles->createArticle($category, 'Horaires et accès', 'horaires', '<p>Ouvert le mercredi, mot-repère clavecin.</p>', 'published', 'admin', $now, $now, 'Signature', '', '', '', 'page');
    $page = $articles->find($pageId);
    $check(ArticleRepository::isPage($page) && $page['category_id'] === null && $page['author_name'] === '', 'une page n’a ni rubrique ni auteur');
    $articles->updateArticle($pageId, $category, 'Horaires et accès', 'horaires', (string) $page['body'], 'published', $now, $now, 'Autre');
    $page = $articles->find($pageId);
    $check(ArticleRepository::isPage($page) && $page['category_id'] === null && $page['author_name'] === '', 'l’enregistrement garde la page');

    foreach ([$articles->published(), $articles->published(null, true, false), $articles->allForOrganization(), $articles->relatedArticleCandidates()] as $list) {
        $check(!in_array($pageId, array_map('intval', array_column($list, 'id')), true), 'la page n’est dans aucune liste d’articles');
    }
    $editorial = $articles->editorial();
    foreach ([static fn () => $editorial->saveReading($articleId, false, [$pageId]),
        static fn () => $editorial->saveSeries(null, 'Série', '', true, [$pageId])] as $refused) {
        try { $refused(); $check(false, 'une page ne doit entrer ni dans une série ni dans les liens'); }
        catch (RuntimeException $error) { $check(str_starts_with($error->getMessage(), 'articles_'), $error->getMessage()); }
    }
    $editorial->saveReading($pageId, true, [$articleId]);
    $check($editorial->reading($pageId)['related'] === [], 'une page n’a pas d’articles liés');

    $site->start();
    [$code, $html] = $site->request('/horaires.html');
    $check($code === 200 && str_contains($html, 'clavecin'), 'page publiée lisible à son adresse');
    $check(!str_contains($html, 'article-byline"') && !str_contains($html, 'article-sequential-navigation') && !str_contains($html, 'article-related'), 'page sans signature, ni voisins, ni liens');
    preg_match('~<nav class="site-breadcrumb[^>]*>.*?</nav>~s', $html, $trail);
    $check(isset($trail[0]) && !str_contains($trail[0], 'articles.html'), 'fil d’Ariane sans « Articles »');
    $check(!str_contains($html, 'TechArticle') && str_contains($html, 'property="og:type" content="website"'), 'métadonnées d’une page de site');
    [$code, $html] = $site->request('/article-courant.html');
    $check($code === 200 && str_contains($html, 'article-byline') && str_contains($html, 'TechArticle'), 'un article garde sa présentation');
    foreach (['/articles.html' => false, '/feed.xml' => false, '/atom.xml' => false, '/feed.json' => false, '/sitemap.xml' => true, '/llms.txt' => true] as $path => $listed) {
        [$code, $html] = $site->request($path);
        $check($code === 200, $path . ' répond');
        $check(str_contains($html, 'article-courant'), $path . ' contient l’article');
        $check(str_contains($html, 'horaires') === $listed, $path . ($listed ? ' contient' : ' ne contient pas') . ' la page');
    }
    [$code, $html] = $site->request('/search.html?q=clavecin');
    $check($code === 200 && str_contains($html, 'horaires.html'), 'la recherche trouve la page');

    $articles->updateArticleStatus($pageId, 'draft', gmdate('Y-m-d H:i:s'));
    [$code] = $site->request('/horaires.html');
    $check($code === 404, 'page en brouillon invisible');
    foreach (['/sitemap.xml', '/llms.txt'] as $path) {
        $check(!str_contains($site->request($path)[1], 'horaires'), $path . ' oublie le brouillon');
    }
    echo "Pages : OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n" . ($site === null ? '' : $site->log()));
    $status = 1;
} finally {
    $site?->close();
}
exit($status);
