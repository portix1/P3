<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';
require_once dirname(__DIR__) . '/includes/class/settings.class.php';
require_once dirname(__DIR__) . '/var/modules/home/src/Image.php';
require_once dirname(__DIR__) . '/var/modules/home/src/HomeRepository.php';

use Portix\Infrastructure\Database;
use Portix\Infrastructure\Migrator;
use Portix\Repository\ContentSafetyRepository;
use Portix\Repository\NewsRepository;
use PortixModule\Home\HomeRepository;

/**
 * Image principale des actualités (P3 1.6.3) : un site en version 23 reçoit la colonne sans
 * perdre ses actualités, l'image se modifie, se restaure et arrive dans l'accueil.
 * Le parcours complet par le navigateur est dans smoke_test_home_http.php.
 */
function newsImageCheck(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException('ÉCHEC - ' . $message); }
}

$image = 'var/uploads/images/une.webp';
$database = new Database(':memory:');
(new Migrator($database))->migrate();
$pdo = $database->connection();
$columns = static fn (): array => array_column($pdo->query('PRAGMA table_info(news)')->fetchAll(PDO::FETCH_ASSOC), 'name');
newsImageCheck(in_array('featured_image', $columns(), true), 'colonne présente sur un site neuf');

// Site existant : base de la version publiée précédente (schéma 23), avec une actualité.
$pdo->exec('ALTER TABLE news DROP COLUMN featured_image');
$pdo->exec("INSERT INTO news (title,slug,created_by,intro,body,status,published_at,created_at,updated_at) VALUES ('Ancienne','ancienne','marc','<p>Intro</p>','<p>Corps</p>','published','2026-12-01 08:00:00','2026-12-01 08:00:00','2026-12-01 08:00:00')");
$pdo->exec("INSERT INTO modules (name,prefix,type,priority,default_language,enabled,path) VALUES ('Actualités','news','module',4,'fr',1,'news')");
$pdo->exec(homeTables());
$pdo->exec("INSERT INTO home_sections (kind,layout,title,category_id,image_path,image_alt,body,item_count,descendants,weighted,position,enabled) VALUES ('news','cards','',0,'','','',3,0,0,0,1)");
$home = new HomeRepository($pdo);
$settings = ['days' => 28, 'exploration' => 50, 'refresh_minutes' => 60];
$items = static fn (): array => $home->selection($settings, time(), true)[0]['items'];
newsImageCheck($items()[0]['image'] === '', 'Accueil installé avant le moteur 1.6.3 : pas d’erreur, pas d’image');

$pdo->exec('DELETE FROM schema_migrations WHERE version > 23');
$pdo->exec("INSERT OR IGNORE INTO schema_migrations (version, applied_at) VALUES (23, '2026-12-23 00:00:00')");
(new Migrator($database))->migrate();
newsImageCheck(in_array('featured_image', $columns(), true), 'colonne ajoutée au site existant');
$news = new NewsRepository($pdo);
$old = $news->findPublishedBySlug('ancienne');
newsImageCheck($old !== null && $old['title'] === 'Ancienne' && $old['featured_image'] === '', 'actualité existante conservée, sans image');

$save = static function (?string $picture) use ($news, $old): void {
    $news->update((int) $old['id'], 'Ancienne', 'ancienne', '<p>Intro</p>', '<p>Corps</p>', 'published', '2026-12-01 08:00:00', '2026-12-23 08:00:00', $picture);
};
$current = static fn (): string => (string) $news->find((int) $old['id'])['featured_image'];
$save($image);
newsImageCheck($current() === $image, 'image enregistrée');
$save(null);
newsImageCheck($current() === $image, 'enregistrement sans le paramètre : image conservée');
newsImageCheck($items()[0]['image'] === $image, 'image transmise à l’accueil');

$safety = new ContentSafetyRepository($pdo);
$safety->captureRevision('news', (int) $old['id'], $news->find((int) $old['id']), 'marc');
$revision = (int) $pdo->query('SELECT MAX(id) FROM content_revisions')->fetchColumn();
$save('');
newsImageCheck($current() === '', 'image retirée');
$safety->restoreRevision($revision, 'marc');
newsImageCheck($current() === $image, 'version précédente restaurée avec son image');

echo "Image principale des actualités : OK — site existant, enregistrement, versions, accueil.\n";

/** Tables de l'accueil, lues dans les descriptions livrées. */
function homeTables(): string
{
    $sql = '';
    foreach (['home_sections', 'analytics_home_cache', 'analytics_home_events', 'analytics_home_metrics'] as $table) {
        $fields = [];
        foreach (file(dirname(__DIR__) . '/var/modules/home/database/' . $table . '/desc.csv', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $name = trim(explode(';', $line)[0]);
            $fields[] = $name === 'id' ? 'id INTEGER PRIMARY KEY' : $name;
        }
        $sql .= 'CREATE TABLE ' . $table . ' (' . implode(',', $fields) . ');';
    }
    return $sql;
}
