<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';

/**
 * P3 1.4.4 — correctifs de première utilisation (audit UI/UX du 11 décembre 2026) :
 * messages de confirmation (B2), vocabulaire corbeille (B4), « Me guider » visible (G2),
 * dernière visite, compteurs de rédacteurs et dates locales (X1, X2, X4), libellés de l'éditeur (X5).
 */
$check = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException('ÉCHEC - ' . $message); } };
$fixture = sys_get_temp_dir() . '/p3-first-use-' . bin2hex(random_bytes(6));
mkdir($fixture, 0770, true);
$status = 1;
try {
    // B2 : message flash unique, borné, lu une seule fois.
    ini_set('session.save_path', $fixture);
    @session_start();
    $_SESSION = [];
    $check(session_status() === PHP_SESSION_ACTIVE, 'session de test active');
    \Portix\Support\Flash::set('Bonjour');
    $check(\Portix\Support\Flash::pull() === 'Bonjour', 'le message flash est restitué');
    $check(\Portix\Support\Flash::pull() === '', 'le message flash n’est lu qu’une fois');
    \Portix\Support\Flash::set(str_repeat('é', 400));
    $check(mb_strlen(\Portix\Support\Flash::pull()) <= 300, 'le message flash est borné à 300 caractères');

    // Textes : chaque clé nouvelle existe en français et en anglais.
    $keys = [
        'var/lang/fr.php' => ['news_flash_draft_saved', 'news_flash_published', 'news_flash_trashed', 'editor_direction', 'editor_code', 'editor_code_block', 'editor_video', 'editor_formula'],
        'var/modules/articles/lang/fr.php' => ['articles_delete_confirm_trash', 'articles_flash_draft_saved', 'articles_flash_published', 'articles_flash_review', 'articles_flash_back_to_draft', 'articles_flash_trashed', 'articles_flash_deleted'],
        'var/modules/home/lang/fr.php' => ['home_is_default', 'home_not_default', 'home_not_default_title', 'home_not_default_link'],
        'var/lang/settings/fr.php' => ['assistant_open_page'],
    ];
    foreach ($keys as $file => $names) {
        foreach ([$file, str_replace('fr.php', 'en.php', $file)] as $path) {
            $text = (string) file_get_contents($source . '/' . $path);
            foreach ($names as $name) { $check(str_contains($text, "'" . $name . "'"), $path . ' contient ' . $name); }
        }
    }
    $news = (string) file_get_contents($source . '/var/lang/fr.php');
    $check(!str_contains($news, "'news_admin_delete_confirm' => 'Supprimer définitivement"), 'les actualités vont à la corbeille, plus de « définitivement »');

    // G1 : connexion → tableau de bord pour les personnes qui gèrent le site.
    $login = (string) file_get_contents($source . '/var/modules/UserZone/index.php');
    $check(str_contains($login, "'Admin.html' : './'"), 'la connexion mène à Admin.html pour admin et rédacteur');

    // G2 : le guide pas à pas est la première carte de l’accueil, dans les cartes visibles.
    $engine = (string) file_get_contents($source . '/includes/engine.php');
    $check(str_contains($engine, '$index < 7'), 'sept cartes visibles');
    $nav = (string) file_get_contents($source . '/src/Navigation/AdminNavigation.php');
    $check(strpos($nav, "'task_guide'") < strpos($nav, "'task_write_article'"), 'le guide précède les autres cartes');

    // X2 / X4 : dernière visite renvoyée par la liste, administrateur non compté comme rédacteur.
    $db = new Portix\Infrastructure\Database($fixture . '/test.sqlite');
    (new Portix\Infrastructure\Migrator($db))->migrate();
    $repos = new Portix\Repository\RepositoryRegistry($db);
    $hash = password_hash('un-mot-de-passe-solide', PASSWORD_DEFAULT);
    $repos->users()->create('alice', $hash, 'alice@example.test', 'Durand', 'Alice', true, true);
    $repos->users()->create('bob', $hash, 'bob@example.test', 'Martin', 'Bob', false, true);
    $repos->users()->recordLogin('bob');
    $rows = $repos->users()->searchForAdministration();
    $byPseudo = [];
    foreach ($rows as $row) { $byPseudo[(string) $row['pseudo']] = $row; }
    $check(trim((string) ($byPseudo['bob']['last_login_at'] ?? '')) !== '', 'la liste fournit la dernière visite (X2)');
    $check(trim((string) ($byPseudo['alice']['last_login_at'] ?? '')) === '', 'jamais connectée : colonne vide');
    $check($repos->users()->countRedactors() === 1, 'un administrateur n’est pas compté comme rédacteur (X4)');
    $onlyRedactors = $repos->users()->searchForAdministration('', 'redactor');
    $check(count($onlyRedactors) === 1 && (string) $onlyRedactors[0]['pseudo'] === 'bob', 'le filtre Rédacteurs exclut les administrateurs (X4)');

    // X1 : les dates UTC sont converties au fuseau du site.
    $previousZone = (string) ini_get('date.timezone');
    ini_set('date.timezone', 'Europe/Brussels');
    $translator = new Portix\Support\Translator([]);
    $local = \Portix\Support\HumanDate::format('2026-12-11 23:30:00', $translator);
    ini_set('date.timezone', $previousZone);
    $check($local === '12 décembre 2026 à 00:30', 'une date UTC est affichée à l’heure locale, ici ' . $local . ' (X1)');

    // X5 : l’éditeur nomme ses boutons en français.
    $editor = (string) file_get_contents($source . '/var/editor/portix-editor.js');
    foreach (['.ql-direction', '.ql-code-block', '.ql-video', '.ql-formula'] as $selector) {
        $check(str_contains($editor, "['" . $selector . "'"), 'bouton ' . $selector . ' nommé');
    }
    echo "P3 1.4.4 — première utilisation : messages, corbeille, guide visible, dernière visite, compteurs, dates, éditeur OK\n";
    $status = 0;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
}
foreach (glob($fixture . '/*') ?: [] as $file) { @unlink($file); }
@rmdir($fixture);
exit($status);
