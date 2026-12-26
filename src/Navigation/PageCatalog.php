<?php

declare(strict_types=1);

namespace Portix\Navigation;

use PDO;
use Throwable;

/**
 * Pages du site proposées dans le sélecteur de pages du back-office (P3 1.5.3, lot 4) : fonctions des modules
 * actifs, catégories d'articles, puis les articles publiés les plus récents. Le sélecteur écrit l'adresse
 * dans le champ habituel ; « une autre adresse » reste à taper.
 */
final class PageCatalog
{
    private const MAX_ARTICLES = 2000;

    /** prefix du module => [adresse, clé de traduction] */
    private const FUNCTIONS = [
        'articles' => ['articles.html', 'pp_fn_articles'],
        'news' => ['news.html', 'pp_fn_news'],
        'contact' => ['contact.html', 'pp_fn_contact'],
        'search' => ['search.html', 'pp_fn_search'],
        'dwl' => ['dwl.html', 'pp_fn_dwl'],
        'home' => ['home.html', 'pp_fn_composed'],
        'agenda' => ['agenda.html', 'pp_fn_agenda'],
        'flux' => ['flux.html', 'pp_fn_flux'],
        'galerie' => ['galerie.html', 'pp_fn_galerie'],
    ];

    /**
     * @param callable(string): bool $moduleEnabled vrai si le module de ce préfixe est actif
     * @param callable(string): string $text traduction d'une clé
     * @param list<array{label: string, items: list<array{label: string, url: string}>}> $moduleGroups pages déclarées par les modules (1.7.4)
     * @return array{labels: array<string, string>, groups: list<array{label: string, items: list<array{label: string, url: string}>, collapsed?: int}>}
     */
    public static function build(PDO $pdo, callable $moduleEnabled, callable $text, array $moduleGroups = []): array
    {
        $groups = [];

        // 1.5.4 : « Page d'accueil » (accueil.html ouvre toujours l'accueil configuré), proposée en premier.
        $functions = [['label' => $text('pp_fn_home'), 'url' => 'accueil.html']];
        foreach (self::FUNCTIONS as $prefix => [$url, $key]) {
            if ($moduleEnabled($prefix)) {
                $functions[] = ['label' => $text($key), 'url' => $url];
            }
        }
        if ($functions !== []) {
            $groups[] = ['label' => $text('pp_group_functions'), 'items' => $functions];
        }

        if ($moduleEnabled('articles')) {
            try {
                $categories = [];
                foreach ($pdo->query('SELECT name, slug FROM article_categories WHERE is_visible = 1 ORDER BY position, name') ?: [] as $row) {
                    $categories[] = ['label' => (string) $row['name'], 'url' => 'articles-categorie-' . (string) $row['slug'] . '.html'];
                }
                if ($categories !== []) {
                    $groups[] = ['label' => $text('pp_group_categories'), 'items' => $categories];
                }
                // 1.5.3 puis 1.7.2 : les pages d'abord, brouillons compris (le lien reste caché jusqu'à la publication).
                $pages = [];
                foreach ($pdo->query("SELECT title, slug, status FROM articles WHERE kind = 'page' ORDER BY title COLLATE NOCASE, id") ?: [] as $row) {
                    $pages[] = ['label' => (string) $row['title'] . ($row['status'] === 'published' ? '' : ' (' . $text('pp_unpublished') . ')'),
                        'url' => (string) $row['slug'] . '.html'];
                }
                if ($pages !== []) {
                    $groups[] = ['label' => $text('pp_group_pages'), 'items' => $pages];
                }
                $articles = [];
                $statement = $pdo->query(
                    "SELECT title, slug FROM articles WHERE status = 'published' AND COALESCE(kind, 'article') <> 'page' ORDER BY COALESCE(published_at, created_at) DESC LIMIT " . self::MAX_ARTICLES
                );
                foreach ($statement ?: [] as $row) {
                    $articles[] = ['label' => (string) $row['title'], 'url' => (string) $row['slug'] . '.html'];
                }
                if ($articles !== []) {
                    // « collapsed » : le sélecteur n'en montre que les plus récents tant qu'on ne cherche rien.
                    $groups[] = ['label' => $text('pp_group_articles'), 'items' => $articles, 'collapsed' => 8];
                }
            } catch (Throwable) {
                // Tables absentes : le sélecteur propose seulement les fonctions.
            }
        }

        array_push($groups, ...$moduleGroups);

        return [
            'labels' => [
                'button' => $text('pp_button'), 'title' => $text('pp_title'), 'search' => $text('pp_search'),
                'close' => $text('pp_close'), 'none' => $text('pp_none'), 'other' => $text('pp_other'),
                'more' => $text('pp_more'),
            ],
            'groups' => $groups,
        ];
    }

    /**
     * Adresses des pages (1.7.2) pas encore publiées : le menu et le pied de page taisent leurs liens.
     *
     * @return array<string,true>
     */
    public static function unpublishedPages(PDO $pdo): array
    {
        try {
            $statement = $pdo->query("SELECT slug FROM articles WHERE kind = 'page' AND status <> 'published'");
            $slugs = [];
            foreach ($statement ?: [] as $row) {
                $slugs[strtolower((string) $row['slug']) . '.html'] = true;
            }
            return $slugs;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Vrai seulement quand on est sûr qu'un lien interne ne mène plus à rien : une catégorie ou un article
     * qui n'existe plus ou n'est plus publié. Dans le doute (fonction d'un module, adresse inconnue), faux.
     *
     * @param callable(string): bool $moduleEnabled
     */
    public static function isMissing(PDO $pdo, callable $moduleEnabled, string $url): bool
    {
        $url = trim($url);
        if ($url === '' || preg_match('~^[a-z][a-z0-9+.-]*:|^//|^/~i', $url) === 1 || preg_match('/^([A-Za-z0-9._~%\-]+)\.html$/', $url, $match) !== 1) {
            return false;
        }
        $slug = $match[1];
        try {
            if (str_starts_with($slug, 'articles-categorie-')) {
                if (!$moduleEnabled('articles')) {
                    return false;
                }
                $statement = $pdo->prepare('SELECT 1 FROM article_categories WHERE slug = :slug');
                $statement->execute(['slug' => substr($slug, strlen('articles-categorie-'))]);
                return $statement->fetchColumn() === false;
            }
            foreach (self::FUNCTIONS as $prefix => [$functionUrl]) {
                if ($url === $functionUrl || str_starts_with($slug, $prefix . '-')) {
                    return false;
                }
            }
            if (in_array(strtolower($slug), ['home', 'accueil'], true) || $moduleEnabled(strtolower((string) strtok($slug, '-')))) {
                return false;
            }
            foreach (['articles' => 'articles', 'news' => 'news'] as $prefix => $table) {
                if (!$moduleEnabled($prefix)) {
                    continue;
                }
                $statement = $pdo->prepare('SELECT 1 FROM ' . $table . " WHERE slug = :slug AND status = 'published'");
                $statement->execute(['slug' => $slug]);
                if ($statement->fetchColumn() !== false) {
                    return false;
                }
            }
            // Aucun module de contenu actif : on ne peut rien affirmer.
            return $moduleEnabled('articles') || $moduleEnabled('news');
        } catch (Throwable) {
            return false;
        }
    }

    public static function json(array $catalog): string
    {
        return json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
