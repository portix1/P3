<?php
declare(strict_types=1);

namespace Portix\Module;

use PDO;
use Throwable;

/**
 * Adresses partagées entre un module facultatif et un contenu (P3 1.6.4). Un module reçoit toute
 * adresse qui commence par son préfixe ; un article ou une actualité déjà publié à l'adresse exacte
 * garde la priorité, et un module ne s'active pas si un contenu occupe sa page principale.
 */
final class AddressConflicts
{
    /** Titre du contenu publié à l'adresse exacte « $slug.html », ou null. */
    public static function publishedTitle(PDO $pdo, string $slug, bool $articles = true, bool $news = true): ?string
    {
        foreach (['articles' => $articles, 'news' => $news] as $table => $active) {
            if (!$active) {
                continue;
            }
            try {
                $query = $pdo->prepare("SELECT title FROM {$table} WHERE slug = :slug AND status = 'published'");
                $query->execute(['slug' => strtolower($slug)]);
                $title = $query->fetchColumn();
                if ($title !== false) {
                    return (string) $title;
                }
            } catch (Throwable) {
                // Table absente : aucun contenu à protéger.
            }
        }
        return null;
    }
}
