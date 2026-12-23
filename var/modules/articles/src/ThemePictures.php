<?php
declare(strict_types=1);

namespace PortixModule\Articles;

/**
 * Article pictures shown only by themes that ask for them in theme.json ("features").
 * Other themes receive exactly the same page as before.
 */
final class ThemePictures
{
    public static function supports(string $root, string $theme, string $feature): bool
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/D', $theme) !== 1) {
            return false;
        }
        $file = $root . '/var/templates/' . $theme . '/theme.json';
        if (!is_file($file) || filesize($file) > 131072) {
            return false;
        }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) && is_array($data['features'] ?? null) && in_array($feature, $data['features'], true);
    }

    /** An <img> for a picture uploaded on the site, or an empty string. No remote address is ever used. */
    public static function image(string $root, string $theme, string $value, string $sizes = ''): string
    {
        $path = ltrim(trim($value), '/');
        if (str_starts_with($path, './')) {
            $path = substr($path, 2);
        }
        if (preg_match('~^var/uploads/images/[A-Za-z0-9_/-]+\.(?:webp|png|jpe?g)$~D', $path) !== 1
            || !is_file($root . '/' . $path)) {
            return '';
        }
        $html = '<img src="' . htmlspecialchars($path, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" alt=""'
            . ($sizes !== '' ? ' sizes="' . htmlspecialchars($sizes, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"' : '') . '>';
        return \Portix\Media\ResponsiveImages::enhance($html, $root, $theme);
    }

    /** A picture in a list of articles: loaded only when it gets close to the screen, never while hidden. */
    public static function listing(string $root, string $theme, string $value): string
    {
        return str_replace('<img ', '<img loading="lazy" ', self::image($root, $theme, $value, '(max-width: 640px) 100vw, 400px'));
    }

    /** The cover of an article, unless its text already shows the same picture. */
    public static function cover(string $root, string $theme, string $value, string $body): string
    {
        if (!self::supports($root, $theme, 'article-cover')
            || ($value !== '' && str_contains($body, basename($value)))) {
            return '';
        }
        $image = self::image($root, $theme, $value, '(max-width: 900px) 100vw, 640px');
        return $image === '' ? '' : '<figure class="article-cover">' . $image . '</figure>';
    }
}
