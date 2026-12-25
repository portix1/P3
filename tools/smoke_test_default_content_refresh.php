<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';

use Portix\Infrastructure\Database;
use Portix\Infrastructure\Migrator;
use Portix\Installation\DefaultContentRefresher;

/**
 * Guides intégrés (P3 1.4.3) : un guide resté tel que livré par une version publiée est mis à jour,
 * un guide modifié par le site ou supprimé n'est pas touché ; la migration 16 l'applique aux sites existants.
 */
function dcCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('ÉCHEC - ' . $message);
    }
}

$dir = sys_get_temp_dir() . '/p3-default-content-' . bin2hex(random_bytes(6));
mkdir($dir, 0770, true);
$status = 1;
try {
    $database = new Database(':memory:');
    (new Migrator($database))->migrate();
    $pdo = $database->connection();
    // Table du module Articles (créée par son installation, absente du schéma du moteur).
    $pdo->exec('CREATE TABLE IF NOT EXISTS articles (id INTEGER PRIMARY KEY, category_id INTEGER, title TEXT, slug TEXT UNIQUE, summary TEXT, body TEXT, status TEXT, position INTEGER, created_by TEXT, published_at TEXT, created_at TEXT, updated_at TEXT, content_updated_at TEXT)');
    $insert = $pdo->prepare("INSERT INTO articles (title, slug, summary, body, status, position, created_by, published_at, created_at, updated_at) VALUES (:title, :slug, '', :body, 'published', 0, 'admin', '2026-01-01 00:00:00', '2026-01-01 00:00:00', '2026-01-01 00:00:00')");
    $insert->execute(['title' => 'Guide', 'slug' => 'guide-livre', 'body' => "<p>Allez dans Administration → Accueil.</p>\r\n"]);
    $insert->execute(['title' => 'Guide', 'slug' => 'guide-modifie', 'body' => '<p>Notre propre texte.</p>']);
    $insert->execute(['title' => 'Guide à jour', 'slug' => 'guide-a-jour', 'body' => '<p>Déjà à jour.</p>']);
    $pdo->prepare("INSERT INTO news (title, slug, created_by, intro, body, status, published_at, created_at, updated_at) VALUES ('Bienvenue', 'bienvenue', 'admin', '<p>Ancien</p>', '', 'published', '2026-01-01 00:00:00', '2026-01-01 00:00:00', '2026-01-01 00:00:00')")->execute();

    $content = ['categories' => [], 'articles' => [
        ['slug' => 'guide-livre', 'title' => 'Guide', 'body' => '<p>Allez dans Préparer l’accueil.</p>'],
        ['slug' => 'guide-modifie', 'title' => 'Guide', 'body' => '<p>Nouveau texte.</p>'],
        ['slug' => 'guide-a-jour', 'title' => 'Guide à jour', 'body' => '<p>Déjà à jour.</p>'],
        ['slug' => 'guide-supprime', 'title' => 'Guide', 'body' => '<p>Nouveau.</p>'],
    ], 'news' => [['slug' => 'bienvenue', 'title' => 'Bienvenue', 'intro' => '<p>Nouveau</p>', 'body' => '']]];
    $history = [
        'articles' => [
            'guide-livre' => [DefaultContentRefresher::fingerprint(['Guide', '<p>Allez dans Administration → Accueil.</p>'])],
            'guide-modifie' => [DefaultContentRefresher::fingerprint(['Guide', '<p>Ancien texte livré.</p>'])],
            'guide-a-jour' => [DefaultContentRefresher::fingerprint(['Guide à jour', '<p>Déjà à jour.</p>'])],
            'guide-supprime' => [DefaultContentRefresher::fingerprint(['Guide', '<p>Ancien.</p>'])],
        ],
        'news' => ['bienvenue' => [DefaultContentRefresher::fingerprint(['Bienvenue', '<p>Ancien</p>', ''])]],
    ];
    file_put_contents($dir . '/content.json', json_encode($content, JSON_UNESCAPED_UNICODE));
    file_put_contents($dir . '/history.json', json_encode($history, JSON_UNESCAPED_UNICODE));

    $refresher = new DefaultContentRefresher($dir . '/content.json', $dir . '/history.json');
    $count = $refresher->refresh($pdo, '2026-12-11 12:00:00');
    $body = static fn (string $slug): string => (string) $pdo->query("SELECT body FROM articles WHERE slug = '" . $slug . "'")->fetchColumn();
    dcCheck($count === 2, 'deux guides mis à jour (article livré et actualité), obtenu ' . $count);
    dcCheck($body('guide-livre') === '<p>Allez dans Préparer l’accueil.</p>', 'guide livré mis à jour (fins de ligne Windows comprises)');
    dcCheck($body('guide-modifie') === '<p>Notre propre texte.</p>', 'guide modifié par le site conservé');
    dcCheck((string) $pdo->query("SELECT content_updated_at FROM articles WHERE slug = 'guide-livre'")->fetchColumn() === '2026-12-11 12:00:00', 'date de mise à jour du contenu');
    dcCheck((string) $pdo->query("SELECT updated_at FROM articles WHERE slug = 'guide-a-jour'")->fetchColumn() === '2026-01-01 00:00:00', 'guide déjà à jour non réécrit');
    dcCheck((int) $pdo->query("SELECT COUNT(*) FROM articles WHERE slug = 'guide-supprime'")->fetchColumn() === 0, 'guide supprimé non recréé');
    dcCheck((string) $pdo->query("SELECT intro FROM news WHERE slug = 'bienvenue'")->fetchColumn() === '<p>Nouveau</p>', 'actualité livrée mise à jour');
    dcCheck($refresher->refresh($pdo, '2026-12-12 12:00:00') === 0, 'deuxième passage sans effet');

    // Un guide nouveau rejoint sa catégorie, une seule fois, si un guide voisin est resté tel que livré.
    $pdo->exec("INSERT INTO articles (category_id, title, slug, summary, body, status, position, created_by, created_at, updated_at) VALUES (7, 'Module', 'module', '', '<p>Ancien.</p>', 'draft', 0, 'admin', '2026-01-01', '2026-01-01'), (8, 'Autre', 'autre', '', '<p>Texte du site.</p>', 'published', 0, 'admin', '2026-01-01', '2026-01-01')");
    file_put_contents($dir . '/content.json', json_encode(['articles' => [
        ['category_slug' => 'dev', 'slug' => 'module', 'title' => 'Module', 'body' => '<p>Nouveau.</p>'],
        ['category_slug' => 'dev', 'slug' => 'theme', 'title' => 'Thème', 'body' => '<p>Thème.</p>', 'position' => 1],
        ['category_slug' => 'libre', 'slug' => 'autre', 'title' => 'Autre', 'body' => '<p>Nouveau.</p>'],
        ['category_slug' => 'libre', 'slug' => 'non-ajoute', 'title' => 'Non', 'body' => '<p>Non.</p>'],
    ]], JSON_UNESCAPED_UNICODE));
    $newHistory = ['articles' => [
        'module' => [DefaultContentRefresher::fingerprint(['Module', '<p>Ancien.</p>'])],
        'autre' => [DefaultContentRefresher::fingerprint(['Autre', '<p>Ancien.</p>'])],
    ]];
    file_put_contents($dir . '/history.json', json_encode($newHistory, JSON_UNESCAPED_UNICODE));
    dcCheck($refresher->refresh($pdo, '2026-12-25 12:00:00') === 2, 'guide voisin mis à jour et guide nouveau ajouté');
    $new = $pdo->query("SELECT category_id, status, published_at FROM articles WHERE slug = 'theme'")->fetch(PDO::FETCH_ASSOC);
    dcCheck($new !== false && (int) $new['category_id'] === 7 && $new['status'] === 'draft' && $new['published_at'] === null, 'le guide nouveau reprend la catégorie et l’état de son voisin');
    dcCheck($body('non-ajoute') === '' && $body('autre') === '<p>Texte du site.</p>', 'aucun ajout quand le site a réécrit ses guides');
    dcCheck($refresher->refresh($pdo, '2026-12-26 12:00:00') === 0, 'ajout fait une seule fois');
    $pdo->exec("DELETE FROM articles WHERE slug = 'theme'");
    $newHistory['articles']['theme'] = [DefaultContentRefresher::fingerprint(['Thème', '<p>Thème.</p>'])];
    file_put_contents($dir . '/history.json', json_encode($newHistory, JSON_UNESCAPED_UNICODE));
    dcCheck($refresher->refresh($pdo, '2026-12-27 12:00:00') === 0, 'guide publié puis supprimé par le site : non recréé');

    // Les fichiers livrés : chaque guide actuel a ses empreintes historiques.
    $realContent = json_decode((string) file_get_contents(dirname(__DIR__) . '/src/Installation/default-content.json'), true);
    $realHistory = json_decode((string) file_get_contents(dirname(__DIR__) . '/src/Installation/default-content-history.json'), true);
    foreach (['articles', 'news'] as $kind) {
        foreach ($realContent[$kind] as $item) {
            // Guides nouveaux, absents de la dernière version publiée : à retirer d'ici à la suivante.
            if (in_array($item['slug'], ['reference-d-un-module', 'creer-un-theme'], true)) { continue; }
            dcCheck(isset($realHistory[$kind][$item['slug']]) && $realHistory[$kind][$item['slug']] !== [], 'empreintes historiques de ' . $item['slug']);
        }
    }

    // Migration 16 sur une base existante en version 15 : elle s'exécute sans erreur.
    $old = new Database(':memory:');
    (new Migrator($old))->migrate();
    $oldPdo = $old->connection();
    $oldPdo->exec("INSERT INTO schema_migrations (version, applied_at) VALUES (15, '2026-12-10 00:00:00')");
    $oldPdo->exec('DELETE FROM schema_migrations WHERE version = 16');
    $oldPdo->exec('PRAGMA user_version = 15');
    (new Migrator($old))->migrate();
    dcCheck((int) $oldPdo->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn() === 27, 'dernière migration appliquée');

    echo 'Guides intégrés : OK — mise à jour des guides restés tels que livrés, guides modifiés conservés.' . PHP_EOL;
    $status = 0;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
} finally {
    foreach (glob($dir . '/*') ?: [] as $file) { @unlink($file); }
    @rmdir($dir);
}
exit($status);
