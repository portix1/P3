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
    require_once $source . '/var/modules/articles/src/ArticleReviewPolicy.php';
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

    // Écrans d'administration.
    $admin = $site->login('admin');
    require __DIR__ . '/fixtures/confirm_password.php';
    $request = p3PasswordedRequest([$site, 'request'], 'test-home-password');
    $get = static fn (string $path, ?array $as = null): array => $site->request($path, 'GET', '', $as ?? $admin);
    $token = static function (string $html) use ($check): string {
        $check(preg_match('/name="csrf_token" value="([^"]+)"/', $html, $found) === 1, 'jeton absent');
        return $found[1];
    };
    $post = static fn (string $path, array $fields, ?array $as = null): array => $request($path, 'POST', http_build_query($fields), $as ?? $admin);

    [$code, $html] = $get('/Admin-articles-pages.html');
    $check($code === 200 && str_contains($html, 'Nouvelle page') && str_contains($html, 'horaires.html') && !str_contains($html, 'article-courant.html'), 'liste des pages');
    $check(!str_contains($get('/Admin-articles.html')[1], 'horaires.html'), 'la liste des articles ignore les pages');
    [$code, $html] = $get('/Admin-articles-pages-new.html');
    $check($code === 200 && str_contains($html, '?template=team') && str_contains($html, '?template=privacy'), 'choix d’un modèle');
    [$code, $html] = $get('/Admin-articles-pages-new.html?template=legal');
    $check($code === 200 && str_contains($html, '[À compléter') && str_contains($html, 'pas un avis juridique') && !str_contains($html, 'name="category_id"')
        && !str_contains($html, 'name="author_name"') && !str_contains($html, 'name="related[]"'), 'formulaire de page depuis un modèle');
    $body = '<p>[À compléter : adresse]</p>';
    $fields = ['csrf_token' => $token($html), 'title' => 'Mentions légales', 'content' => $body, 'status' => 'published'];
    [$code, $html] = $post('/Admin-articles-pages-new.html', $fields);
    $check($code === 200 && str_contains($html, 'Publier quand même') && str_contains($html, '[À compléter : adresse]'), 'publication retenue tant qu’il reste à compléter');
    $check($articles->findPublishedBySlug('mentions-legales') === null, 'rien n’est publié');
    $fields['status'] = 'draft';
    $fields['status_anyway'] = 'published';
    [$code] = $post('/Admin-articles-pages-new.html', $fields);
    $legal = $articles->findPublishedBySlug('mentions-legales');
    $check($code === 303 && $legal !== null && ArticleRepository::isPage($legal), '« Publier quand même » publie la page');
    $legalId = (int) $legal['id'];

    // Depuis la liste : un brouillon incomplet demande confirmation.
    $articles->updateArticleStatus($legalId, 'draft', gmdate('Y-m-d H:i:s'));
    $version = PortixModule\Articles\ArticleReviewPolicy::version($articles->find($legalId));
    $csrf = $token($get('/Admin-articles-pages.html')[1]);
    [$code, $html] = $post('/Admin-articles-status-' . $legalId . '.html', ['csrf_token' => $csrf, 'article_version' => $version, 'status' => 'published']);
    $check($code === 200 && str_contains($html, 'name="publish_incomplete"') && $articles->find($legalId)['status'] === 'draft', 'confirmation depuis la liste');
    [$code] = $post('/Admin-articles-status-' . $legalId . '.html', ['csrf_token' => $csrf, 'article_version' => $version, 'status' => 'published', 'publish_incomplete' => '1']);
    $check($articles->find($legalId)['status'] === 'published', 'publication confirmée');

    // Conversion dans les deux sens, adresse inchangée, version gardée.
    [$code, $html] = $get('/Admin-articles-edit-' . $articleId . '.html');
    $check($code === 200 && str_contains($html, 'En faire une page'), 'conversion proposée');
    $version = PortixModule\Articles\ArticleReviewPolicy::version($articles->find($articleId));
    [$code] = $post('/Admin-articles-convert-' . $articleId . '.html', ['csrf_token' => $token($html), 'article_version' => $version]);
    $converted = $articles->find($articleId);
    $check($code === 303 && ArticleRepository::isPage($converted) && $converted['category_id'] === null && $converted['slug'] === 'article-courant', 'article devenu page');
    $check((int) $pdo->query("SELECT COUNT(*) FROM content_revisions WHERE content_type = 'article' AND content_id = " . $articleId)->fetchColumn() === 1, 'version gardée');
    [$code] = $get('/Admin-articles-edit-' . $articleId . '.html');
    $check($code === 302, 'l’ancienne adresse d’édition mène à l’écran des pages');
    $version = PortixModule\Articles\ArticleReviewPolicy::version($converted);
    $post('/Admin-articles-convert-' . $articleId . '.html', ['csrf_token' => $csrf, 'article_version' => $version]);
    $check(!ArticleRepository::isPage($articles->find($articleId)), 'page redevenue article');

    // Corbeille : la page revient page.
    [$code, , $headers] = $post('/Admin-articles-delete-' . $legalId . '.html', ['csrf_token' => $csrf]);
    $check($code === 302 && str_contains(implode("\n", $headers), 'Admin-articles-pages.html') && $articles->find($legalId) === null, 'page à la corbeille');
    [$code, $html] = $get('/Admin-trash.html');
    $check(preg_match('~Mentions légales.{0,400}?Page~su', $html) === 1, 'la corbeille dit « Page »');

    // Aperçu : sans signature.
    [$code, , $headers] = $post('/Admin-articles-pages-preview.html', ['csrf_token' => $csrf, 'title' => 'Aperçu', 'content' => '<p>Essai</p>']);
    $check($code === 302 && preg_match('/Location: (articles-preview-[^\r\n]+)/', implode("\n", $headers), $found) === 1, 'aperçu de page');
    [$code, $html] = $get('/' . $found[1]);
    $check($code === 200 && !str_contains($html, 'article-byline"'), 'aperçu sans signature');

    // Sauvegarde automatique : une page neuve n'écrase pas un article neuf.
    $post('/Admin-articles-pages-autosave.html', ['csrf_token' => $csrf, 'title' => 'Page en cours', 'content' => '<p>a</p>', 'base_updated_at' => '']);
    $check($articles->autosaves()->load('admin', 0) === null && $articles->autosaves()->load("admin\npage", 0) !== null, 'copies de récupération distinctes');

    // Un rédacteur limité à une rubrique n'écrit pas de pages.
    $site->repositories->users()->saveArticlePermissions('editor', ['create' => true, 'all_categories' => false, 'categories' => [$category]]);
    $editor = $site->login('editor');
    foreach (['/Admin-articles-pages.html', '/Admin-articles-pages-new.html', '/Admin-articles-pages-edit-' . $pageId . '.html'] as $path) {
        $check($get($path, $editor)[0] === 403, 'refusé au rédacteur limité : ' . $path);
    }
    $site->repositories->users()->saveArticlePermissions('publisher', ['create' => true, 'publish' => true, 'edit_published' => true, 'all_categories' => true]);
    $publisher = $site->login('publisher');
    $check($get('/Admin-articles-pages.html', $publisher)[0] === 200 && str_contains($get('/Admin.html', $publisher)[1], 'Admin-articles-pages-new.html'), 'rédacteur autorisé');


    // Menu et pied de page : le lien vers une page attend sa publication.
    $menu = $site->repositories->menu();
    $menu->create('Nos horaires', '', 'horaires.html');
    $menu->create('Nos articles', '', 'articles.html');
    require_once $source . '/var/modules/footer-menu/src/FooterMenuRepository.php';
    $footer = new PortixModule\FooterMenu\FooterMenuRepository($pdo);
    $footer->ensureDefaults();
    $footerColumn = (int) $footer->publicColumns()[0]['id'];
    $pdo->prepare("INSERT INTO footer_menu_links (column_id, label, url, position, target_blank, enabled) VALUES (?, 'Pied horaires', 'horaires.html', 99, 0, 1)")->execute([$footerColumn]);
    $home = $site->request('/article-courant.html')[1];
    $check(!str_contains($home, 'Nos horaires') && !str_contains($home, 'Pied horaires') && str_contains($home, 'Nos articles'), 'liens vers un brouillon cachés');
    $check(str_contains($get('/Admin-menu.html')[1], 'jusqu’à sa publication'), 'le menu l’explique');
    $check(str_contains($get('/Admin-footer.html')[1], 'jusqu’à sa publication'), 'le pied de page l’explique');
    $articles->updateArticleStatus($pageId, 'published', gmdate('Y-m-d H:i:s'));
    $html = $site->request('/horaires.html')[1];
    $check(str_contains($html, 'Nos horaires') && str_contains($html, 'Pied horaires'), 'liens montrés après publication');
    preg_match_all('~<a[^>]*class="[^"]*is-current[^"]*"[^>]*>.*?</a>|<li[^>]*is-current[^>]*>.*?</li>~s', $html, $current);
    $current = implode(' ', $current[0]);
    $check(str_contains($current, 'horaires.html') && !str_contains($current, 'articles.html'), 'entrée courante : la page, pas « Articles »');
    $pageList = $get('/Admin-articles-pages.html')[1];
    $check(!str_contains($pageList, 'add=horaires.html'), 'déjà au menu : pas de bouton');
    $menu->delete('Nos horaires');
    $check(str_contains($get('/Admin-articles-pages.html')[1], 'Admin-menu.html?add=horaires.html'), '« Ajouter au menu »');
    $check(preg_match('/name="newurl"[^>]*value="horaires.html"/', $get('/Admin-menu.html?add=horaires.html&label=Horaires')[1]) === 1, 'menu prérempli');
    $catalog = Portix\Navigation\PageCatalog::build($pdo, static fn (string $prefix): bool => true, static fn (string $key): string => $key);
    $labels = array_column($catalog['groups'], 'label');
    $check(array_search('pp_group_pages', $labels, true) < array_search('pp_group_articles', $labels, true), 'sélecteur : les pages avant les articles');


    // Aide : les guides, hors du site public, et leur retrait tant qu'ils sont intacts.
    (new Portix\Installation\DefaultContentSeeder())->seed($pdo, 'admin', gmdate('Y-m-d H:i:s'));
    [$code, $html] = $get('/Admin-help.html');
    $check($code === 200 && str_contains($html, 'Admin-help-administration-de-portix-3.html') && str_contains($html, 'Retirer les guides'), 'aide de l’administrateur');
    [$code, $html] = $get('/Admin-help-installation.html');
    $check($code === 200 && str_contains($html, 'Installation de P3'), 'lecture d’un guide');
    $check($get('/Admin-help-creer-un-theme.html')[0] === 404, 'pas de guide développeur dans l’aide');
    [$code, $html] = $get('/Admin-help.html', $publisher);
    $check($code === 200 && str_contains($html, 'guide-du-redacteur') && !str_contains($html, 'Admin-help-installation') && !str_contains($html, 'remove_guides'), 'aide du rédacteur');
    $check($get('/Admin-help-installation.html', $publisher)[0] === 404, 'guide d’administration refusé au rédacteur');
    $pdo->exec("UPDATE articles SET body = body || '<p>Notre ajout</p>' WHERE slug = 'installation'");
    $csrf = $token($get('/Admin-help.html')[1]);
    [$code] = $post('/Admin-help.html', ['csrf_token' => $csrf, 'help_action' => 'remove_guides'], $publisher);
    $check($articles->findPublishedBySlug('presentation') !== null, 'le rédacteur ne retire rien');
    [$code] = $post('/Admin-help.html', ['csrf_token' => $csrf, 'help_action' => 'remove_guides']);
    $check($code === 303 && $articles->findPublishedBySlug('presentation') === null && $articles->findPublishedBySlug('installation') !== null, 'seuls les guides intacts partent');
    $check((int) $pdo->query("SELECT COUNT(*) FROM content_trash WHERE content_type = 'news'")->fetchColumn() === 2, 'les actualités d’origine aussi, à la corbeille');
    $check((int) $pdo->query("SELECT is_visible FROM article_categories WHERE slug = 'guide-du-developpeur'")->fetchColumn() === 0
        && (int) $pdo->query("SELECT is_visible FROM article_categories WHERE slug = 'mode-d-emploi'")->fetchColumn() === 1, 'seule la catégorie vidée est masquée');

    echo "Pages : OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n" . ($site === null ? '' : $site->log()));
    $status = 1;
} finally {
    $site?->close();
}
exit($status);
