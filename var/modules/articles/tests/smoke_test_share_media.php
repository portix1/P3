<?php
declare(strict_types=1);

/**
 * Média de partage des articles (og:video / og:audio), Articles 1.6.0.
 * Règle permanente sur la base : le champ doit atteindre un site existant. On part donc d'une base
 * dans l'état de la version publiée précédente (sans la colonne share_media), on applique le
 * rattrapage automatique d'une mise à jour du moteur, puis on vérifie l'écriture réelle.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__, 4);
require $root . '/bootstrap/autoload.php';
require_once $root . '/var/modules/articles/src/ArticleRepository.php';

use Portix\Infrastructure\Database;
use Portix\Infrastructure\Migrator;
use Portix\Module\BundledModuleSynchronizer;
use Portix\Module\ModuleInstaller;
use Portix\Repository\ModuleRepository;
use PortixModule\Articles\ArticleRepository;

function mediaCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('ÉCHEC - ' . $message);
    }
}

function mediaCopy(string $source, string $destination): void
{
    mkdir($destination, 0770, true);
    foreach (new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    ) as $entry) {
        $target = $destination . '/' . substr($entry->getPathname(), strlen($source) + 1);
        $entry->isDir() ? mkdir($target, 0770, true) : copy($entry->getPathname(), $target);
    }
}

function mediaRemove(string $directory): void
{
    if (!is_dir($directory)) { return; }
    foreach (new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    ) as $entry) {
        $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($directory);
}

/** @return list<string> */
function mediaColumns(PDO $pdo): array
{
    $columns = [];
    foreach ($pdo->query('PRAGMA table_info(articles)')->fetchAll() as $row) {
        $columns[] = strtolower((string) $row['name']);
    }
    return $columns;
}

$site = sys_get_temp_dir() . '/p3-share-media-' . bin2hex(random_bytes(6));
mkdir($site . '/var/sys', 0770, true);
mkdir($site . '/var/private', 0770, true);
mediaCopy($root . '/var/modules/articles', $site . '/var/modules/articles');
$descriptor = $site . '/var/modules/articles/database/articles/desc.csv';
$current = (string) file_get_contents($descriptor);

try {
    // 1. Site existant : desc.csv d'Articles 1.5.1 (sans share_media), module déjà installé.
    $old = preg_replace('/^share_media;.*\R/m', '', $current);
    mediaCheck(is_string($old) && $old !== $current && !str_contains($old, 'share_media'), 'desc.csv de la version précédente reconstitué');
    file_put_contents($descriptor, $old);
    $database = new Database($site . '/test.sqlite');
    (new Migrator($database, $site))->migrate();
    $pdo = $database->connection();
    (new ModuleInstaller($database, new ModuleRepository($pdo), $site))->installDirectory($site . '/var/modules/articles');
    $synchronizer = new BundledModuleSynchronizer($site, $database);
    $synchronizer->synchronizeIfNeeded('1.3.1');
    mediaCheck(!in_array('share_media', mediaColumns($pdo), true), 'base de départ sans la colonne share_media');
    $repository = new ArticleRepository($pdo);
    // Article écrit par la version précédente (requête de l'ancien code, sans share_media).
    $pdo->prepare('INSERT INTO articles (title, slug, summary, body, status, position, created_by, published_at, created_at, updated_at) '
        . "VALUES ('Ancien article', 'ancien-article', '', '<p>Corps</p>', 'published', 1, 'marc', '2026-11-01 08:00:00', '2026-11-01 08:00:00', '2026-11-01 08:00:00')")->execute();
    $id = (int) $pdo->lastInsertId();
    mediaCheck($id > 0, 'article existant avant la mise à jour');

    // 2. Mise à jour du moteur : le desc.csv livré (avec share_media) est rattrapé sans migration dédiée.
    file_put_contents($descriptor, $current);
    $synchronizer->synchronizeIfNeeded('1.3.2');
    mediaCheck(in_array('share_media', mediaColumns($pdo), true), 'colonne share_media rattrapée sur le site existant');
    $existing = $repository->find($id);
    mediaCheck(is_array($existing) && ($existing['title'] ?? '') === 'Ancien article' && (string) ($existing['share_media'] ?? '') === '', 'article existant conservé, média vide');

    // 3. Écriture réelle : création, modification, conservation quand le paramètre est omis, effacement.
    $newId = $repository->createArticle(null, 'Avec son', 'avec-son', '<p>Corps</p>', 'published', 'marc', '2026-12-01 08:00:00', '2026-12-01 08:00:00', '', '', '', 'var/uploads/media/son.mp3');
    mediaCheck((string) ($repository->find($newId)['share_media'] ?? '') === 'var/uploads/media/son.mp3', 'création : média enregistré');
    $repository->updateArticle($newId, null, 'Avec son', 'avec-son', '<p>Corps modifié</p>', 'published', '2026-12-01 08:00:00', '2026-12-02 08:00:00');
    mediaCheck((string) ($repository->find($newId)['share_media'] ?? '') === 'var/uploads/media/son.mp3', 'mise à jour sans le paramètre : média conservé');
    $repository->updateArticle($newId, null, 'Avec son', 'avec-son', '<p>Corps</p>', 'published', '2026-12-01 08:00:00', '2026-12-03 08:00:00', '', '', null, 'https://cdn.example.test/clip.mp4');
    mediaCheck((string) ($repository->find($newId)['share_media'] ?? '') === 'https://cdn.example.test/clip.mp4', 'mise à jour : média remplacé');
    $repository->updateArticle($newId, null, 'Avec son', 'avec-son', '<p>Corps</p>', 'published', '2026-12-01 08:00:00', '2026-12-04 08:00:00', '', '', null, '');
    mediaCheck((string) ($repository->find($newId)['share_media'] ?? '') === '', 'mise à jour : média effacé explicitement');

    // 4. Les pages publiques transmettent le champ au moteur (appel define() des deux pages).
    $index = (string) file_get_contents($root . '/var/modules/articles/index.php');
    mediaCheck(substr_count($index, "['share_media'] ?? ''") === 2, 'article public et aperçu transmettent share_media au moteur');

    // 5. L'éditeur propose le champ, et la sauvegarde automatique le conserve.
    $form = (string) file_get_contents($root . '/var/modules/articles/templates/admin-form.tpl');
    mediaCheck(str_contains($form, 'name="share_media"') && str_contains($form, '{{ articles_share_media_value }}'), 'champ dans le formulaire de l’éditeur');
    $script = (string) file_get_contents($root . '/var/modules/articles/article-autosave.js');
    mediaCheck(str_contains($script, "'share_media'"), 'brouillon automatique restaure le champ');
    $controller = (string) file_get_contents($root . '/var/modules/articles/src/ArticleAdminController.php');
    mediaCheck(str_contains($controller, "'featured_image', 'share_media'] as \$key"), 'brouillon automatique enregistre le champ');
    foreach (['fr', 'en'] as $language) {
        $lang = (string) file_get_contents($root . '/var/modules/articles/lang/' . $language . '.php');
        mediaCheck(str_contains($lang, "'articles_field_share_media'") && str_contains($lang, "'articles_field_share_media_help'"), 'libellés ' . $language);
    }

    // 6. Les copies de sécurité d'un article (historique, corbeille) contiennent le champ.
    $safety = (string) file_get_contents($root . '/src/Repository/ContentSafetyRepository.php');
    // 1.5.9 : la récupération réinsère toutes les colonnes de la table (vérifié dans smoke_test_content_safety).
    mediaCheck(str_contains($safety, 'PRAGMA table_info') && str_contains($safety, "'featured_image', 'share_media'"), 'historique et corbeille : le média est restauré avec l’article');

    echo "Média de partage des articles : rattrapage d'un site existant, écriture, conservation et éditeur OK\n";
    $status = 0;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    $status = 1;
}
mediaRemove($site);
exit($status);
