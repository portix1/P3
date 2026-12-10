<?php
declare(strict_types=1);

namespace Portix\Media;

/**
 * Champs image du back-office (P3 1.4.2) : seules les images hébergées par le
 * site sont acceptées. La politique de sécurité (img-src 'self' data:) n'affiche
 * de toute façon aucune image d'un autre site ; décision de Marc du
 * 10 décembre 2026 : pas d'images externes. Une valeur déjà enregistrée reste
 * acceptée tant qu'elle n'est pas modifiée, pour ne bloquer aucun site existant.
 */
final class LocalImage
{
    public static function isAllowed(string $value): bool
    {
        $value = trim($value);
        if ($value === '') {
            return true;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $value) === 1 || str_starts_with($value, '//')
            || str_contains($value, '..') || str_contains($value, '\\')) {
            return false;
        }
        return preg_match('#^/?[A-Za-z0-9_][A-Za-z0-9_./-]*\.(?:jpe?g|png|webp|gif|svg|avif)(?:\?[A-Za-z0-9=&_-]*)?$#i', $value) === 1;
    }

    /** Une valeur inchangée est toujours acceptée (sites existants). */
    public static function allowedChange(string $value, string $current): bool
    {
        return trim($value) === trim($current) || self::isAllowed($value);
    }
}
