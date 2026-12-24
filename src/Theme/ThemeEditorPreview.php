<?php
declare(strict_types=1);

namespace Portix\Theme;

/**
 * 1.7.0 : jeton de l'aperçu de l'éditeur. Seule une page demandée avec ce jeton, par l'administrateur qui
 * l'a reçu, peut être affichée dans un cadre du même site.
 */
final class ThemeEditorPreview
{
    public const KEY = 'p3_theme_editor';

    public static function token(string $theme): string
    {
        $entry = $_SESSION[self::KEY][$theme] ?? null;
        if (!is_string($entry) || strlen($entry) !== 32) {
            $entry = $_SESSION[self::KEY][$theme] = bin2hex(random_bytes(16));
        }
        return $entry;
    }

    /** Thème prévisualisé par cette requête, ou null. */
    public static function current(mixed $token, string $method, ?object $account): ?string
    {
        if (!is_string($token) || strlen($token) !== 32 || !in_array($method, ['GET', 'HEAD'], true)
            || empty($_SESSION['authenticated']) || $account === null || !$account->isAdmin()
            || (int) ($_SESSION['auth_version'] ?? -1) !== $account->authVersion()) {
            return null;
        }
        foreach ((array) ($_SESSION[self::KEY] ?? []) as $theme => $expected) {
            if (is_string($expected) && hash_equals($expected, $token)) { return (string) $theme; }
        }
        return null;
    }
}
