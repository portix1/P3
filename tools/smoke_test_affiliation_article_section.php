<?php
declare(strict_types=1);
// P3 1.5.1 — choix des produits affiliés depuis l'éditeur d'article (ArticleEditorSection, Affiliation 1.1.7).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
$root = dirname(__DIR__);
chdir($root);
require $root . '/bootstrap/autoload.php';
require $root . '/includes/class/security.class.php';
require_once $root . '/includes/class/settings.class.php';
require $root . '/var/modules/articles/src/ArticleRepository.php';
require $root . '/var/modules/articles/src/ArticleAdminController.php';
require_once $root . '/var/modules/affiliation/src/AffiliationRepository.php';

function sectionAssert(bool $ok, string $label): void { if (!$ok) { throw new RuntimeException('Échec : ' . $label); } }

$db = new Portix\Infrastructure\Database(':memory:');
(new Portix\Infrastructure\Migrator($db))->migrate();
$modulesRepository = new Portix\Repository\ModuleRepository($db->connection());
$installer = new Portix\Module\ModuleInstaller($db, $modulesRepository);
$installer->installDirectory($root . '/var/modules/articles');
$installer->installDirectory($root . '/var/modules/affiliation');
$pdo = $db->connection();

// Manifeste : le nouveau champ est lu et contrôlé.
$manifest = Portix\Module\ModuleManifest::fromXml($root . '/var/modules/affiliation/desc.xml', 'affiliation');
sectionAssert($manifest['article_editor_section'] === 'article-editor.php', 'ArticleEditorSection lu dans le manifeste');

$articles = new PortixModule\Articles\ArticleRepository($pdo);
$category = $articles->createCategory('Guitares', 'guitares', null);
$article = $articles->createArticle($category, 'Choisir sa guitare', 'choisir-sa-guitare', '<p>Texte</p>', 'draft', 'writer', null, '2026-01-01');
$other = $articles->createArticle($category, 'Autre article', 'autre-article', '<p>Texte</p>', 'published', 'admin', '2026-01-01', '2026-01-01');

$affiliation = new PortixModule\Affiliation\AffiliationRepository($pdo);
$shop = $affiliation->savePartner(null, 'Boutique A', 'https://boutique.example', true);
$p1 = $affiliation->saveProduct(null, 'Accordeur', '', '', true, [$other]);
$p2 = $affiliation->saveProduct(null, 'Capodastre', '', '', true, []);
$p3 = $affiliation->saveProduct(null, 'Cordes', '', '', true, []);
$off = $affiliation->saveProduct(null, 'Produit retiré', '', '', false, []);
$affiliation->saveOffer(null, $p1, $shop, 'https://boutique.example/a?ref=1', '', true);

$_LANG = [];
require $root . '/var/lang/fr.php';
require $root . '/var/modules/articles/lang/fr.php';
$enabledModules = $modulesRepository->allOrdered();
$sections = Portix\Module\ArticleEditorSections::load($root, $enabledModules, $pdo, 'fr', $_LANG);
sectionAssert(count($sections) === 1 && $sections[0] instanceof PortixModule\Affiliation\AffiliationArticleSection, 'section chargée pour le module activé');
$disabled = array_map(static fn (array $m): array => ($m['prefix'] ?? '') === 'affiliation' ? array_replace($m, ['enabled' => 0]) : $m, $enabledModules);
sectionAssert(Portix\Module\ArticleEditorSections::load($root, $disabled, $pdo, 'fr', $_LANG) === [], 'aucune section si Affiliation est désactivé');

$writer = new Portix\Domain\UserAccount(['pseudo' => 'writer', 'is_admin' => false, 'is_redactor' => true, 'article_permissions' => '{}']);
$admin = new Portix\Domain\UserAccount(['pseudo' => 'admin', 'is_admin' => true, 'is_redactor' => false]);
$section = $sections[0];

// Choix enregistré dans l'ordre demandé, depuis l'article (rédacteur).
$affiliation->saveArticleProducts($article, []);
$post = ['affiliation_products_present' => '1', 'affiliation_products' => [(string) $p3, (string) $p1], 'affiliation_positions' => [$p1 => '1', $p3 => '0', $p2 => '2']];
$section->validate($post, $article, $writer);
$section->save($article, $post, $writer);
sectionAssert($affiliation->articleProductIds($article) === [$p3, $p1], 'ordre choisi conservé');
sectionAssert($affiliation->articleProductIds($other) === [$p1], 'les autres articles ne changent pas');

// Un envoi sans la section (ancien gabarit) ne touche à rien ; un produit désactivé non choisi est refusé.
$section->save($article, [], $writer);
sectionAssert($affiliation->articleProductIds($article) === [$p3, $p1], 'envoi sans section : rien ne change');
$refused = false;
try { $section->validate(['affiliation_products_present' => '1', 'affiliation_products' => [(string) $off]], $article, $writer); } catch (RuntimeException $e) { $refused = $e->getMessage() === 'affiliation_article_section_invalid'; }
sectionAssert($refused, 'produit désactivé non choisi refusé');
$refused = false;
try { $section->validate(['affiliation_products_present' => '1', 'affiliation_products' => ['abc']], $article, $writer); } catch (RuntimeException $e) { $refused = true; }
sectionAssert($refused, 'identifiant mal formé refusé');

// Rendu : choisis en tête dans l'ordre, produit désactivé absent, lien de gestion réservé à l'administrateur.
$html = $section->render($article, null, $writer);
sectionAssert(str_contains($html, 'name="affiliation_products_present"') && str_contains($html, 'data-article-picker'), 'section rendue avec le sélecteur');
sectionAssert(strpos($html, 'value="' . $p3 . '" checked') < strpos($html, 'value="' . $p1 . '" checked'), 'choisis en tête, dans l’ordre');
sectionAssert(!str_contains($html, 'Produit retiré'), 'produit désactivé non proposé');
sectionAssert(!str_contains($html, 'Admin-affiliation.html'), 'pas de lien de gestion pour le rédacteur');
sectionAssert(str_contains($section->render($article, null, $admin), 'Admin-affiliation.html'), 'lien de gestion pour l’administrateur');
sectionAssert(str_contains($html, 'aucun lien actif'), 'produit sans lien signalé');

// La fiche produit garde la place du produit dans les articles qui restent cochés.
$affiliation->saveProduct($p1, 'Accordeur', '', '', true, [$other, $article]);
sectionAssert($affiliation->articleProductIds($article) === [$p3, $p1], 'fiche produit : ordre de l’article conservé');
$affiliation->saveProduct($p2, 'Capodastre', '', '', true, [$article]);
sectionAssert($affiliation->articleProductIds($article) === [$p3, $p1, $p2], 'fiche produit : nouvel article à la fin');

// Formulaire d'article complet : la section apparaît, un envoi invalide n'enregistre rien et garde la saisie.
session_start();
$_SESSION['csrf_token'] = str_repeat('a', 64);
$template = new Portix\View\Template($root . '/var/modules/articles/templates/admin-form.tpl');
foreach ($_LANG as $k => $v) { $template->set($k, $v); }
$template->set('asset_version', 'fixture');
$template->set('csrf_token', $_SESSION['csrf_token']);
$controller = (new PortixModule\Articles\ArticleAdminController($articles, $root, new Portix\Support\Translator($_LANG)))->usingEditorSections($sections);
$_SERVER['REQUEST_METHOD'] = 'GET'; $_POST = [];
$controller->handle($template, ['Admin', 'articles', 'edit', (string) $article], $writer);
$page = $template->render();
sectionAssert(str_contains($page, 'Produits affiliés') && str_contains($page, 'affiliation_positions['), 'section dans le formulaire d’article');

$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['csrf_token' => $_SESSION['csrf_token'], 'title' => 'Choisir sa guitare (modifié)', 'category_id' => (string) $category, 'status' => 'draft', 'content' => '<p>Texte</p>',
    'affiliation_products_present' => '1', 'affiliation_products' => [(string) $p2, (string) $off], 'affiliation_positions' => [$p2 => '0', $off => '1']];
$template = new Portix\View\Template($root . '/var/modules/articles/templates/admin-form.tpl');
foreach ($_LANG as $k => $v) { $template->set($k, $v); }
$template->set('asset_version', 'fixture');
$template->set('csrf_token', $_SESSION['csrf_token']);
$controller->handle($template, ['Admin', 'articles', 'edit', (string) $article], $writer);
sectionAssert((string) $articles->find($article)['title'] === 'Choisir sa guitare', 'envoi invalide : article non enregistré');
sectionAssert($affiliation->articleProductIds($article) === [$p3, $p1, $p2], 'envoi invalide : produits inchangés');
$page = $template->render();
sectionAssert(str_contains($page, 'Le choix des produits affiliés est invalide'), 'message d’erreur affiché');

// Envoi valide de bout en bout : le contrôleur enregistre puis redirige (exit) ; contrôle à l'arrêt.
$_POST = ['csrf_token' => $_SESSION['csrf_token'], 'title' => 'Choisir sa guitare', 'category_id' => (string) $category, 'status' => 'draft', 'content' => '<p>Texte</p>',
    'affiliation_products_present' => '1', 'affiliation_products' => [(string) $p1, (string) $p2], 'affiliation_positions' => [$p1 => '1', $p2 => '0']];
register_shutdown_function(static function () use ($affiliation, $article, $p1, $p2): void {
    if ($affiliation->articleProductIds($article) !== [$p2, $p1]) {
        fwrite(STDERR, "Échec : enregistrement de l'article avec ses produits\n");
        exit(1);
    }
    echo "Affiliation article section: manifest, enabled-only loading, chosen order, redactor access, admin-only management link, invalid choice rejected without saving, product form keeps article order, full article save PASS\n";
});
$template = new Portix\View\Template($root . '/var/modules/articles/templates/admin-form.tpl');
$controller->handle($template, ['Admin', 'articles', 'edit', (string) $article], $writer);
fwrite(STDERR, "Échec : l'enregistrement n'a pas redirigé\n");
exit(1);
