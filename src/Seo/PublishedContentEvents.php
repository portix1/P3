<?php
declare(strict_types=1);

namespace Portix\Seo;

use Throwable;

/**
 * Annonce qu'une adresse publique vient de changer (publication, modification, retrait).
 * Les dépôts d'articles et d'actualités l'appellent ; le moteur y branche, selon les réglages,
 * IndexNow. Une annonce ne peut jamais faire échouer un enregistrement.
 */
final class PublishedContentEvents
{
    /** @var list<callable(string): void> */
    private static array $listeners = [];

    public static function listen(callable $listener): void
    {
        self::$listeners[] = $listener;
    }

    public static function reset(): void
    {
        self::$listeners = [];
    }

    /** @param string $publicPath adresse relative au site, par exemple « mon-article.html » */
    public static function announce(string $publicPath): void
    {
        foreach (self::$listeners as $listener) {
            try {
                $listener($publicPath);
            } catch (Throwable) {
                // Un abonné en défaut ne doit pas empêcher d'enregistrer un contenu.
            }
        }
    }
}
