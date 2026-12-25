<?php
declare(strict_types=1);

// Site de départ (1.7.2) : site neuf en attente, écran de choix, création, page publique, reprise.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';
require dirname(__DIR__) . '/includes/class/settings.class.php';
require __DIR__ . '/fixtures/site_copy.php';

$check = static function (bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};
$site = p3TestSite(dirname(__DIR__), 'starter');
try {
    $config = static fn () => Portix\Configuration\SiteConfiguration::load($site->root);
    $config()->update(['starter' => 'pending', 'defaultpage' => 'news']);
    $site->start();

    [$status, $html] = $site->request('/');
    $check($status === 200 && str_contains($html, 'Ce site est en préparation'), 'accueil en préparation ' . $status);

    $admin = $site->login('admin');
    [$status, , $headers] = $site->request('/Admin.html', 'GET', '', $admin);
    $check($status === 303 && str_contains(implode("\n", $headers), 'Admin-starter.html'), 'première connexion : redirection');
    [$status, $html] = $site->request('/Admin.html', 'GET', '', $admin);
    $check($status === 200 && str_contains($html, 'Admin-starter.html'), 'ensuite : rappel dans « À faire »');
    [$status, $html] = $site->request('/Admin-starter.html', 'GET', '', $admin);
    $check($status === 200 && str_contains($html, 'value="club"') && str_contains($html, 'value="other"'), 'six choix ' . $status . substr($html, (int) strpos($html, '<main'), 2500) . $site->log());
    [$status] = $site->request('/Admin-starter.html', 'GET', '', $site->login('editor'));
    $check($status === 403, 'réservé à l’administrateur');
    [$status, $html] = $site->request('/Admin-starter.html?activity=club', 'GET', '', $admin);
    $check($status === 200 && str_contains($html, 'Entraînements et accès') && str_contains($html, 'name="p3_confirm_password"'), 'aperçu');
    preg_match('/name="csrf_token" value="([^"]+)"/', $html, $token);
    $post = static fn (array $data) => $site->request('/Admin-starter.html', 'POST', http_build_query($data + ['csrf_token' => $token[1]]), $admin);
    $pages = static fn (): array => $site->db->connection()->query("SELECT title, status, slug FROM articles WHERE kind = 'page' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);

    $post(['starter_action' => 'apply', 'activity' => 'club', 'p3_confirm_password' => 'faux']);
    $check($pages() === [] && $config()->get('starter') === 'pending', 'mauvais mot de passe : rien');
    sleep(2);
    [$status, $html, $headers] = $post(['starter_action' => 'apply', 'activity' => 'club', 'p3_confirm_password' => 'test-home-password']);
    $check($status === 303, 'création ' . $status . ' ' . substr(strip_tags($html), -900) . $site->log());
    $created = $pages();
    $check(count($created) === 6 && array_unique(array_column($created, 'status')) === ['draft'], 'six brouillons ' . json_encode($created));
    $check($config()->get('starter') === 'done' && $config()->get('defaultpage') === 'home', 'configuration');
    $menu = $site->db->connection()->query('SELECT url FROM menu_items ORDER BY position, id')->fetchAll(PDO::FETCH_COLUMN);
    $check(array_search('le-club.html', $menu, true) < array_search('agenda.html', $menu, true), 'menu ' . json_encode($menu));
    $footer = $site->db->connection()->query("SELECT url FROM footer_menu_links")->fetchAll(PDO::FETCH_COLUMN);
    $check(in_array('mentions-legales.html', $footer, true), 'pied de page ' . json_encode($footer));

    [$status, $html] = $site->request('/');
    $check($status === 200 && !str_contains($html, 'en préparation') && !str_contains($html, 'le-club.html') && str_contains($html, 'Site d’essai'), 'accueil composé, rien vers les brouillons ' . $status);
    $site->db->connection()->exec("UPDATE articles SET status = 'published' WHERE slug = 'le-club'");
    [, $html] = $site->request('/');
    $check(str_contains($html, 'le-club.html'), 'bouton et menu après publication');

    [$status] = $site->request('/Admin-starter.html', 'GET', '', $admin);
    $check($status === 303, 'déjà fait');
    [, $html] = $site->request('/Admin.html', 'GET', '', $admin);
    $check(str_contains($html, 'pages à compléter') && !str_contains($html, 'Admin-starter.html'), 'pages à compléter');

    // Reprise après un échec : rien n'est doublé.
    $count = static fn (string $table): int => (int) $site->db->connection()->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    $before = [$count('articles'), $count('menu_items'), $count('footer_menu_links')];
    $config()->update(['starter' => 'pending']);
    require_once $site->root . '/includes/class/html_sanitizer.class.php';
    require_once $site->root . '/var/modules/articles/src/ArticleRepository.php';
    require_once $site->root . '/var/modules/articles/src/PageTemplates.php';
    $starter = new Portix\Installation\StarterSite($site->root, $site->db, 'fr');
    $starter->apply($config(), 'club', 'admin', ['agenda' => 'Agenda', 'news' => 'Actualités', 'events' => 'Prochains événements']);
    $check([$count('articles'), $count('menu_items'), $count('footer_menu_links')] === $before, 'aucun doublon');

    // Toutes les activités, dans les deux langues, sont lisibles.
    foreach (['fr', 'en'] as $language) {
        $check(count((new Portix\Installation\StarterSite($site->root, $site->db, $language))->activities()) === 6, $language);
    }

    // « Je construis mon site moi-même ».
    $config()->update(['starter' => 'pending']);
    $post(['starter_action' => 'skip']);
    $check($config()->get('starter') === 'skipped', 'refus mémorisé');
    echo "Site de départ : OK\n";
} finally {
    $site->close();
}
