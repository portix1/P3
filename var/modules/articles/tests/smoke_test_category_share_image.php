<?php
declare(strict_types=1);

/**
 * Image de partage par rubrique, Articles 1.6.2.
 * Règle permanente sur la base : le champ doit atteindre un site existant. On part donc d'une base
 * dans l'état de la version publiée précédente (sans la colonne share_image), on applique le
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

function catCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('ÉCHEC - ' . $message);
    }
}

function catCopy(string $source, string $destination): void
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

function catRemove(string $directory): void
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

$site = sys_get_temp_dir() . '/p3-category-image-' . bin2hex(random_bytes(6));
mkdir($site . '/var/sys', 0770, true);
mkdir($site . '/var/private', 0770, true);
catCopy($root . '/var/modules/articles', $site . '/var/modules/articles');
$descriptor = $site . '/var/modules/articles/database/article_categories/desc.csv';
$current = (string) file_get_contents($descriptor);

function catColumns(PDO $pdo): array
{
    $columns = [];
    foreach ($pdo->query('PRAGMA table_info(article_categories)')->fetchAll() as $row) {
        $columns[] = strtolower((string) $row['name']);
    }
    return $columns;
}

try {
    // 1. Site existant : desc.csv d'Articles 1.6.1 (sans share_image), module déjà installé, rubrique existante.
    $old = preg_replace('/^share_image;.*\R/m', '', $current);
    catCheck(is_string($old) && $old !== $current && !str_contains($old, 'share_image'), 'desc.csv de la version précédente reconstitué');
    file_put_contents($descriptor, $old);
    $database = new Database($site . '/test.sqlite');
    (new Migrator($database, $site))->migrate();
    $pdo = $database->connection();
    (new ModuleInstaller($database, new ModuleRepository($pdo), $site))->installDirectory($site . '/var/modules/articles');
    $synchronizer = new BundledModuleSynchronizer($site, $database);
    $synchronizer->synchronizeIfNeeded('1.4.0');
    catCheck(!in_array('share_image', catColumns($pdo), true), 'base de départ sans la colonne share_image');
    $pdo->prepare("INSERT INTO article_categories (name, slug, position, is_visible) VALUES ('Guitares', 'guitares', 1, 1)")->execute();
    $parent = (int) $pdo->lastInsertId();

    // 2. Mise à jour du moteur : colonne rattrapée, rubrique existante conservée.
    file_put_contents($descriptor, $current);
    $synchronizer->synchronizeIfNeeded('1.4.1');
    catCheck(in_array('share_image', catColumns($pdo), true), 'colonne share_image rattrapée sur le site existant');
    $repository = new ArticleRepository($pdo);
    catCheck(($repository->findCategory($parent)['name'] ?? '') === 'Guitares', 'rubrique existante conservée');
    catCheck($repository->categoryShareImage($parent) === '', 'sans image : chaîne vide (le moteur prend l’image du site)');

    // 3. Écriture réelle et repli sur la rubrique parente.
    $child = $repository->createCategory('Électriques', 'electriques', $parent);
    $grandChild = $repository->createCategory('Solid-body', 'solid-body', $child);
    $repository->setCategoryShareImage($parent, 'var/uploads/images/guitares.webp');
    catCheck(($repository->findCategory($parent)['share_image'] ?? '') === 'var/uploads/images/guitares.webp', 'image de rubrique enregistrée');
    catCheck($repository->categoryShareImage($parent) === 'var/uploads/images/guitares.webp', 'image de la rubrique elle-même');
    catCheck($repository->categoryShareImage($grandChild) === 'var/uploads/images/guitares.webp', 'repli sur l’image de la rubrique parente la plus proche');
    $repository->setCategoryShareImage($child, 'https://cdn.example.test/electriques.jpg');
    catCheck($repository->categoryShareImage($grandChild) === 'https://cdn.example.test/electriques.jpg', 'la rubrique la plus proche l’emporte');
    $repository->updateCategory($child, 'Électriques', 'electriques', $parent, true, 'Description');
    catCheck($repository->categoryShareImage($child) === 'https://cdn.example.test/electriques.jpg', 'modifier la rubrique conserve son image');
    $repository->setCategoryShareImage($child, '');
    catCheck($repository->categoryShareImage($grandChild) === 'var/uploads/images/guitares.webp', 'image effacée : retour à la rubrique parente');

    // 4. Les pages publiques et le formulaire utilisent le champ.
    $index = (string) file_get_contents($root . '/var/modules/articles/index.php');
    catCheck(substr_count($index, 'categoryShareImage(') === 2, 'article et liste de rubrique utilisent l’image de rubrique');
    $form = (string) file_get_contents($root . '/var/modules/articles/templates/admin-category-form.tpl');
    catCheck(str_contains($form, 'name="share_image"') && str_contains($form, '{{ articles_category_share_image_value }}'), 'champ dans le formulaire de rubrique');
    foreach (['fr', 'en'] as $language) {
        $lang = (string) file_get_contents($root . '/var/modules/articles/lang/' . $language . '.php');
        foreach (['articles_category_share_image', 'articles_category_share_image_help', 'articles_category_invalid_share_image'] as $key) {
            catCheck(str_contains($lang, "'" . $key . "'"), 'libellé ' . $key . ' (' . $language . ')');
        }
    }

    echo "Image de partage par rubrique : rattrapage d'un site existant, écriture, repli parent et formulaire OK\n";
    $status = 0;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    $status = 1;
}
catRemove($site);
exit($status);
