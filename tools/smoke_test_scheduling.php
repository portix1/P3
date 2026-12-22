<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';
require dirname(__DIR__) . '/includes/class/settings.class.php';
require_once dirname(__DIR__) . '/var/modules/articles/src/ArticleRepository.php';

use Portix\Content\ScheduledPublication;
use Portix\Infrastructure\Database;
use Portix\Infrastructure\Migrator;
use Portix\Repository\ContentSafetyRepository;
use Portix\Support\SiteTime;

$check = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/p3-scheduling-' . bin2hex(random_bytes(5));
mkdir($tmp . '/var/sys', 0777, true);
$status = 0;
try {
    // Heure du site, passage à l'heure d'été compris (dernier dimanche de mars).
    SiteTime::configure('Europe/Brussels');
    $check(SiteTime::fromLocalInput('2027-03-27T09:00') === '2027-03-27 08:00:00', 'heure d’hiver');
    $check(SiteTime::fromLocalInput('2027-03-29T09:00') === '2027-03-29 07:00:00', 'heure d’été');
    $check(SiteTime::toLocalInput('2027-03-29 07:00:00') === '2027-03-29T09:00', 'retour à l’heure du site');
    $check(SiteTime::fromLocalInput('2027-02-31T09:00') === null && SiteTime::fromLocalInput('demain') === null, 'date impossible ou illisible refusée');
    SiteTime::configure('Zone/Inconnue');
    $check(SiteTime::zone()->getName() !== 'Zone/Inconnue', 'fuseau inconnu ignoré');

    $db = new Database($tmp . '/test.sqlite');
    (new Migrator($db))->migrate();
    $pdo = $db->connection();
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/var/modules/articles', FilesystemIterator::SKIP_DOTS)) as $file) {
        $target = $tmp . '/var/modules/articles' . substr($file->getPathname(), strlen($root . '/var/modules/articles'));
        is_dir(dirname($target)) || mkdir(dirname($target), 0777, true);
        copy($file->getPathname(), $target);
    }
    $installer = new Portix\Module\ModuleInstaller($db, new Portix\Repository\ModuleRepository($pdo), $tmp);
    $installer->installDirectory($tmp . '/var/modules/articles');

    // Mise à jour depuis la 1.5.7 (schéma 19) : les colonnes reviennent et s'écrivent.
    foreach (['idx_news_schedule'] as $index) { $pdo->exec('DROP INDEX ' . $index); }
    foreach (['review_requested_at', 'review_note', 'publish_at'] as $column) { $pdo->exec('ALTER TABLE news DROP COLUMN ' . $column); }
    foreach ($pdo->query("SELECT name FROM sqlite_master WHERE type='index' AND tbl_name='articles' AND sql LIKE '%publish_at%'")->fetchAll(PDO::FETCH_COLUMN) as $index) { $pdo->exec('DROP INDEX "' . $index . '"'); }
    $pdo->exec('ALTER TABLE articles DROP COLUMN publish_at');
    $pdo->exec('DELETE FROM schema_migrations');
    $pdo->exec("INSERT INTO schema_migrations (version, applied_at) VALUES (19, '2026-01-01 00:00:00')");
    $pdo->exec('PRAGMA user_version = 19');
    (new Migrator($db))->migrate();
    $installer->installDirectory($tmp . '/var/modules/articles');
    $pdo->exec("INSERT INTO news (title, slug, created_by, intro, body, status, created_at, updated_at, publish_at, review_note) VALUES ('N', 'n', 'alice', '', '', 'draft', '2026-01-01', '2026-01-01', '2026-02-01 08:00:00', 'x')");
    $pdo->exec("INSERT INTO articles (title, slug, summary, body, status, position, created_by, created_at, updated_at, publish_at) VALUES ('A', 'a', '', '', 'draft', 1, 'alice', '2026-01-01', '2026-01-01', '2026-02-01 09:00:00')");

    // Parution : à l'heure, une seule fois, et seulement si la fonction est active.
    $announced = [];
    Portix\Seo\PublishedContentEvents::listen(static function (string $path) use (&$announced): void { $announced[] = $path; });
    $publication = new ScheduledPublication($pdo);
    $check($publication->run(true, true, '2026-02-01 07:59:59') === 0, 'rien avant l’heure');
    $check($publication->run(false, false, '2026-03-01 00:00:00') === 0, 'module désactivé : rien ne paraît');
    $check($publication->run(true, true, '2026-02-01 09:00:00') === 2, 'parution');
    $check($publication->run(true, true, '2026-02-01 09:00:00') === 0, 'une seule fois');
    $article = $pdo->query("SELECT * FROM articles WHERE slug = 'a'")->fetch();
    $check($article['status'] === 'published' && $article['published_at'] === '2026-02-01 09:00:00' && $article['publish_at'] === null, 'article daté de l’heure prévue');
    sort($announced);
    $check($announced === ['a.html', 'n.html'], 'adresses annoncées');

    // Corbeille : une date passée est effacée, une date à venir n'est gardée qu'avec le droit de publier.
    $safety = new ContentSafetyRepository($pdo);
    $restored = $safety->restoredState('article', ['status' => 'draft', 'publish_at' => '2020-01-01 00:00:00'], true);
    $check($restored['publish_at'] === null, 'date passée effacée au retour');
    $future = ['status' => 'draft', 'publish_at' => '2099-01-01 00:00:00', 'review_requested_at' => '2026-01-01 00:00:00'];
    $check($safety->restoredState('news', $future, true)['publish_at'] === '2099-01-01 00:00:00', 'date à venir gardée');
    $check($safety->restoredState('news', $future, false)['publish_at'] === null, 'date retirée sans droit de publier');
    $check($safety->restoredState('news', $future, true)['review_requested_at'] === null, 'relecture annulée au retour');
    echo "Publication programmée : heure du site, migration depuis le schéma 19, parution unique et corbeille : OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Test publication programmée : ÉCHEC - ' . $error->getMessage() . "\n");
    $status = 1;
} finally {
    Portix\Seo\PublishedContentEvents::reset();
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) { $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); }
    rmdir($tmp);
}
exit($status);
