<?php
declare(strict_types=1);

namespace Portix\Theme;

use Portix\Support\Translator;

/**
 * 1.5.9 : « Essayer sur mon site ». Un administrateur voit son vrai site avec un autre thème, lui seul.
 * Rien n'est écrit dans la configuration : le choix vit dans la session et s'arrête avec elle.
 */
final class ThemePreview
{
    public const KEY = 'p3_theme_preview';
    /** 1.7.0 : l'essai montre le brouillon de l'éditeur, et non la version en ligne. */
    public const DRAFT_KEY = 'p3_theme_preview_draft';

    /** Thème installé, complet et compatible : le seul qu'on accepte d'essayer. */
    public static function accepts(string $root, string $p3Version, string $id): bool
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,62}$/D', $id) !== 1
            || !is_file($root . '/var/templates/' . $id . '/index.tpl')) {
            return false;
        }
        $entry = (new ThemeCatalog($root, $p3Version))->inspect($id);
        return $entry['kind'] === 'theme' && $entry['compatible'] !== false;
    }

    /**
     * Thème essayé par cette personne, ou null. La session seule ne suffit pas : le compte doit encore
     * être un administrateur, avec la même version d'authentification.
     */
    public static function current(string $root, string $p3Version, ?object $account): ?string
    {
        $id = $_SESSION[self::KEY] ?? null;
        if (!is_string($id) || empty($_SESSION['authenticated']) || $account === null
            || !$account->isAdmin()
            || (int) ($_SESSION['auth_version'] ?? -1) !== $account->authVersion()
            || !self::accepts($root, $p3Version, $id)) {
            return null;
        }
        return $id;
    }

    /**
     * Image de la carte d'un thème : celle déclarée par le thème (clé « preview » de theme.json),
     * sinon celle livrée avec le moteur, sinon rien.
     */
    public static function image(string $root, string $id): string
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,62}$/D', $id) !== 1) {
            return '';
        }
        try {
            $manifest = ThemeManifest::load($root . '/var/templates/' . $id);
        } catch (\Throwable) {
            $manifest = null;
        }
        $own = $manifest['preview'] ?? null;
        if (is_string($own) && is_file($root . '/var/templates/' . $id . '/' . $own)) {
            return 'var/templates/' . $id . '/' . $own;
        }
        $engine = 'var/admin/theme-previews/' . $id . '.webp';
        return is_file($root . '/' . $engine) ? $engine : '';
    }

    /**
     * Bandeau ajouté à l'affichage, sans toucher aux gabarits des thèmes installés.
     */
    public static function banner(string $html, string $themeName, string $csrfToken, Translator $translator, ?string $editorId = null): string
    {
        if (preg_match('~<body\b[^>]*>~i', $html, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return $html;
        }
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $banner = "\n" . '<aside class="p3-theme-preview" role="status" style="position:relative;z-index:2147483000;display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;justify-content:center;padding:.75rem 1rem;background:#fff3c4;color:#1f1a00;border-bottom:2px solid #a67c00;font:600 1rem/1.4 system-ui,sans-serif">'
            . '<span>' . $e(sprintf($translator->text($editorId === null ? 'theme_preview_banner' : 'theme_editor_try_banner'), $themeName)) . '</span>'
            . '<a href="' . ($editorId === null ? 'Admin-config-themes.html' : 'Admin-config-themes-editeur-' . $e($editorId) . '.html') . '" style="color:#1f1a00;text-decoration:underline">'
            . $e($translator->text($editorId === null ? 'theme_preview_choose' : 'theme_editor_try_back')) . '</a>'
            . '<form method="post" action="Admin-config-themes.html" style="margin:0">'
            . '<input type="hidden" name="csrf_token" value="' . $e($csrfToken) . '">'
            . '<input type="hidden" name="themes_action" value="stop_try">'
            . '<button type="submit" style="font:inherit;padding:.25rem .75rem;border:1px solid #1f1a00;border-radius:.4rem;background:#fff;color:#1f1a00;cursor:pointer">'
            . $e($translator->text('theme_preview_stop')) . '</button></form></aside>' . "\n";
        $offset = $match[0][1] + strlen($match[0][0]);
        return substr($html, 0, $offset) . $banner . substr($html, $offset);
    }
}
