<?php
declare(strict_types=1);

namespace Portix\Installation;

use PDO;

/**
 * Les guides de P3 (1.7.2) : lus dans « Aide », et retirables d'un site existant tant qu'ils sont
 * restés tels que livrés. Un guide modifié par le site n'est jamais proposé au retrait.
 */
final class BundledGuides
{
    /** Guides du mode d'emploi, dans l'ordre de lecture. Le rédacteur ne lit que le sien. */
    private const ADMIN = ['installation', 'administration-de-portix-3', 'guide-du-redacteur-portix-3', 'diagnostics-de-portix-3'];
    private const REDACTOR = ['guide-du-redacteur-portix-3'];
    /** Pages des développeurs : lues sur le site de P3. */
    public const DEVELOPER_URL = 'https://p3.universguitare.be/articles-categorie-guide-du-developpeur.html';

    /** @return array<string,array{title:string,body:string}> guides visibles pour ce rôle, par adresse */
    public static function forRole(bool $isAdmin): array
    {
        $content = self::content('default-content.json');
        $byslug = array_column((array) ($content['articles'] ?? []), null, 'slug');
        $guides = [];
        foreach ($isAdmin ? self::ADMIN : self::REDACTOR as $slug) {
            if (isset($byslug[$slug])) {
                $guides[$slug] = ['title' => (string) $byslug[$slug]['title'], 'body' => (string) $byslug[$slug]['body']];
            }
        }
        return $guides;
    }

    /**
     * Contenus initiaux de P3 encore présents et jamais modifiés.
     *
     * @return list<array{type:string,id:int,title:string}>
     */
    public static function untouched(PDO $pdo): array
    {
        $history = self::content('default-content-history.json');
        $current = [self::content('default-content.json'), self::content('default-content.en.json')];
        $found = [];
        foreach (['articles' => ['title', 'body'], 'news' => ['title', 'intro', 'body']] as $table => $fields) {
            $known = [];
            foreach ((array) ($history[$table] ?? []) as $slug => $prints) {
                $known[$slug] = (array) $prints;
            }
            foreach ($current as $content) {
                foreach ((array) ($content[$table] ?? []) as $item) {
                    $known[(string) $item['slug']][] = DefaultContentRefresher::fingerprint(
                        array_map(static fn (string $field): string => (string) ($item[$field] ?? ''), $fields)
                    );
                }
            }
            $find = $pdo->prepare('SELECT id, ' . implode(', ', $fields) . ' FROM ' . $table . ' WHERE slug = ?');
            foreach ($known as $slug => $prints) {
                $find->execute([(string) $slug]);
                $row = $find->fetch(PDO::FETCH_ASSOC);
                if ($row !== false && in_array(DefaultContentRefresher::fingerprint(
                    array_map(static fn (string $field): string => (string) $row[$field], $fields)
                ), $prints, true)) {
                    $found[] = ['type' => $table === 'articles' ? 'article' : 'news', 'id' => (int) $row['id'], 'title' => (string) $row['title']];
                }
            }
        }
        return $found;
    }

    /** Les catégories des guides, une fois vides, sont masquées (jamais supprimées). */
    public static function hideEmptiedCategories(PDO $pdo): void
    {
        foreach ([self::content('default-content.json'), self::content('default-content.en.json')] as $content) {
            // Les sous-catégories d'abord : une catégorie parente reste visible tant qu'un enfant l'est.
            foreach (array_reverse((array) ($content['categories'] ?? [])) as $category) {
                $pdo->prepare(
                    'UPDATE article_categories SET is_visible = 0 WHERE slug = ? '
                    . 'AND NOT EXISTS (SELECT 1 FROM articles a WHERE a.category_id = article_categories.id) '
                    . 'AND NOT EXISTS (SELECT 1 FROM article_categories c WHERE c.parent_id = article_categories.id AND c.is_visible = 1)'
                )->execute([(string) $category['slug']]);
            }
        }
    }

    /** @return array<string,mixed> */
    private static function content(string $file): array
    {
        $data = json_decode((string) file_get_contents(__DIR__ . '/' . $file), true, 512, JSON_THROW_ON_ERROR);
        return is_array($data) ? $data : [];
    }
}
