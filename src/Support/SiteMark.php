<?php
declare(strict_types=1);

namespace Portix\Support;

use Portix\Media\LocalImage;

/**
 * 1.7.3 : ce qui distingue un site d'un autre dans le back-office et son onglet. L'image est celle
 * choisie dans « Identité du site », sinon le favicon.ico déposé à la racine ; à défaut, l'initiale
 * du site sur une couleur tirée de son adresse et de son nom.
 */
final class SiteMark
{
    /** Couleurs assez foncées pour une lettre blanche, et assez différentes entre elles. */
    private const COLORS = ['#b91c1c', '#c2410c', '#a16207', '#15803d', '#0f766e', '#0369a1', '#6d28d9', '#be185d'];

    /** @return array{image:string,initial:string,color:string,class:string,favicon:string} */
    public static function describe(string $root, string $icon, string $title, string $siteUrl): array
    {
        $initial = preg_match('/[\p{L}\p{N}]/u', $title, $found) === 1 ? mb_strtoupper($found[0]) : 'P';
        $index = crc32($siteUrl . '|' . $title) % count(self::COLORS);
        $color = self::COLORS[$index];
        $image = self::localFile($root, trim($icon));
        if ($image === '') {
            $image = self::localFile($root, 'favicon.ico', true);
        }
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="' . $color . '"/>'
            . '<text x="32" y="45" font-family="system-ui,sans-serif" font-size="38" font-weight="700" text-anchor="middle" fill="#fff">'
            . htmlspecialchars($initial, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</text></svg>';

        return [
            'image' => $image,
            'initial' => $initial,
            'color' => $color,
            // La feuille de style porte les mêmes couleurs : aucun style écrit dans la page.
            'class' => 'site-mark-' . $index,
            'favicon' => $image !== '' ? $image : 'data:image/svg+xml,' . rawurlencode($svg),
        ];
    }

    /** Adresse relative d'une image présente sur le site ; vide sinon. */
    private static function localFile(string $root, string $value, bool $ico = false): string
    {
        if ($value === '' || (!$ico && !LocalImage::isAllowed($value))) {
            return '';
        }
        $path = ltrim((string) strtok($value, '?'), '/');
        $file = rtrim($root, '/\\') . '/' . $path;

        return is_file($file) && filesize($file) > 0 ? ltrim($value, '/') : '';
    }
}
